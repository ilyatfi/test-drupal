<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Workflow;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Event\ReservationEvent;
use Drupal\lab_booking\Policy\PolicyResolver;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationValidator;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Moves reservations through their life cycle.
 *
 * Every step follows the state machine, saves the reservation and dispatches
 * a ReservationEvent in one database transaction, so a status never changes
 * without its audit log entry. Who may take a step is decided by the access
 * handler; this class only keeps the steps consistent.
 */
class ReservationWorkflow {

  use StringTranslationTrait;

  /**
   * Fields whose change needs a new approval when a new booking would.
   */
  protected const SCHEDULE_FIELDS = ['start', 'end', 'quantity', 'participants'];

  /**
   * Fields compared when a reservation is changed.
   */
  protected const TRACKED_FIELDS = [...self::SCHEDULE_FIELDS, 'purpose'];

  /**
   * Rules checked again on approval: what can change while a request waits.
   */
  protected const APPROVAL_RULES = ['lab_booking.rule.bookable', 'lab_booking.rule.conflict'];

  public function __construct(
    protected readonly PolicyResolver $policies,
    protected readonly ReservationValidator $validator,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly EventDispatcherInterface $eventDispatcher,
    protected readonly Connection $database,
    protected readonly TimeInterface $time,
  ) {}

  /**
   * Saves a new reservation: pending, or approved when no approval is needed.
   */
  public function submit(ReservationInterface $reservation, AccountInterface $actor): void {
    $action = $this->needsApproval($reservation) ? ReservationStateMachine::SUBMIT : ReservationStateMachine::AUTO_APPROVE;
    $this->move($reservation, $action, ReservationStateMachine::NEW, $actor);
  }

  /**
   * Saves the changes the requester made to an active reservation.
   *
   * A new time, number of units or participants sends an approved
   * reservation back for approval if a new booking would need one.
   */
  public function change(ReservationInterface $reservation, AccountInterface $actor): void {
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $original */
    $original = $this->entityTypeManager->getStorage('lab_reservation')->loadUnchanged($reservation->id());
    $changes = [];
    foreach (self::TRACKED_FIELDS as $field) {
      // values come as integers or strings, empty ones as NULL or "", so
      // they are compared (and logged) as strings or NULL
      [$old, $new] = array_map(
        fn($value) => $value === NULL || $value === '' ? NULL : (string) $value,
        [$original->get($field)->value, $reservation->get($field)->value],
      );
      if ($old !== $new) {
        $changes[$field] = [$old, $new];
      }
    }
    if (!$changes) {
      return;
    }
    $from = $original->getStatus();
    $resubmit = array_intersect_key($changes, array_flip(self::SCHEDULE_FIELDS))
      && ReservationStateMachine::can(ReservationStateMachine::RESUBMIT, $from)
      && $this->needsApproval($reservation);
    if ($resubmit) {
      // the earlier approval does not cover the new time
      $reservation->set('decided_by', NULL)->set('decision_note', NULL);
    }
    $action = $resubmit ? ReservationStateMachine::RESUBMIT : ReservationStateMachine::CHANGE;
    $this->move($reservation, $action, $from, $actor, NULL, $changes);
  }

  /**
   * Approves, rejects, expires or cancels a reservation.
   *
   * The actor and the note are kept on the reservation as its latest
   * decision; the audit log keeps all of them.
   */
  public function apply(ReservationInterface $reservation, string $action, AccountInterface $actor, ?string $note = NULL): void {
    $reservation->set('decided_by', $actor->id() ?: NULL)->set('decision_note', $note);
    $this->move($reservation, $action, $reservation->getStatus(), $actor, $note);
  }

  /**
   * Rejects the pending reservations whose start has passed; run by cron.
   *
   * @return int
   *   The number of rejected reservations.
   */
  public function expireOverdue(): int {
    $storage = $this->entityTypeManager->getStorage('lab_reservation');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', ReservationInterface::PENDING)
      ->condition('start', $this->time->getRequestTime(), '<=')
      ->execute();
    $system = new AnonymousUserSession();
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $reservation */
    foreach ($storage->loadMultiple($ids) as $reservation) {
      $this->apply($reservation, ReservationStateMachine::EXPIRE, $system, (string) $this->t('Not decided in time.'));
    }
    return count($ids);
  }

  /**
   * Returns the reasons why a pending reservation cannot be approved now.
   *
   * @return \Drupal\Component\Render\MarkupInterface[]
   *   The messages; empty when nothing stands in the way.
   */
  public function approvalProblems(ReservationInterface $reservation): array {
    $errors = $this->validator->validate(ReservationRequest::fromReservation($reservation), self::APPROVAL_RULES);
    return array_merge(...array_values($errors));
  }

  /**
   * Checks whether the action needs a note.
   *
   * A rejection always needs a reason, and so does a cancellation by
   * somebody other than the requester.
   */
  public function requiresNote(ReservationInterface $reservation, string $action, AccountInterface $actor): bool {
    return $action === ReservationStateMachine::REJECT
      || ($action === ReservationStateMachine::CANCEL && (int) $reservation->getOwnerId() !== (int) $actor->id());
  }

  /**
   * Checks whether the reservation, as it is now, needs a manager's approval.
   */
  protected function needsApproval(ReservationInterface $reservation): bool {
    return $this->policies->needsApproval($reservation->getOwner(), $reservation->getResource());
  }

  /**
   * Moves the reservation to the action's target status and announces it.
   *
   * @throws \LogicException
   *   When the state machine does not allow the action.
   */
  protected function move(ReservationInterface $reservation, string $action, string $from, AccountInterface $actor, ?string $note = NULL, array $changes = []): void {
    $to = ReservationStateMachine::target($action, $from)
      ?? throw new \LogicException(sprintf('A %s reservation cannot be moved by "%s".', $from, $action));
    $transaction = $this->database->startTransaction();
    try {
      $reservation->set('status', $to)->save();
      $this->eventDispatcher->dispatch(new ReservationEvent($reservation, $action, $from, $actor, $note, $changes), ReservationEvent::NAME);
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      throw $e;
    }
  }

}
