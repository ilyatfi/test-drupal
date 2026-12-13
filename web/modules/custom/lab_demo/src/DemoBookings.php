<?php

declare(strict_types=1);

namespace Drupal\lab_demo;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_booking\AuditLog;
use Drupal\lab_booking\Entity\Reservation;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Event\ReservationEvent;
use Drupal\lab_booking\Policy\PolicyResolver;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Schedule\ScheduleRepository;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationValidator;
use Drupal\lab_booking\Workflow\ReservationStateMachine as Action;
use Drupal\lab_core\Entity\LabResourceInterface;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Creates demo blackouts and reservations around the current day.
 *
 * The records of the previous run are removed first, so the demo always
 * shows a fresh week before and after today. Every reservation is placed in
 * a free period (algorithm A3) and passes the same rules as a real booking;
 * its history goes to the audit log without dispatching events, so no mail
 * is sent.
 */
class DemoBookings {

  use StringTranslationTrait;

  /**
   * How many reservations a run creates.
   */
  public const COUNT = 50;

  /**
   * How many days before and after today the reservations cover.
   */
  public const DAYS = 7;

  /**
   * State key of the IDs of the generated records, keyed by entity type.
   */
  public const STATE_KEY = 'lab_demo.generated';

  public function __construct(
    protected readonly DemoCatalogue $catalogue,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly ScheduleRepository $schedule,
    protected readonly ReservationValidator $validator,
    protected readonly PolicyResolver $policies,
    protected readonly AuditLog $auditLog,
    protected readonly StateInterface $state,
    protected readonly TimeInterface $time,
  ) {}

  /**
   * Replaces the generated blackouts and reservations with new ones.
   *
   * Needs the demo catalogue to be built first.
   *
   * @param int $seed
   *   Seed of the random choices: the same seed on the same day and site
   *   gives the same reservations.
   *
   * @return array<int, array{string, int|string, string, int|string}>
   *   Rows of item, created, an empty "kept" column and removed.
   */
  public function build(int $seed): array {
    $removed = $this->removePrevious();
    $random = new Randomizer(new Mt19937($seed));
    $blackouts = $this->blackouts();
    $reservations = $this->reservations($random);
    $this->state->set(self::STATE_KEY, [
      'lab_blackout' => array_map(fn($blackout) => (int) $blackout->id(), $blackouts),
      'lab_reservation' => array_map(fn($reservation) => (int) $reservation->id(), $reservations),
    ]);
    $rows = [
      ['Blackouts', count($blackouts), '', $removed['lab_blackout'] ?? 0],
      ['Reservations', count($reservations), '', $removed['lab_reservation'] ?? 0],
    ];
    $statuses = array_count_values(array_map(fn(ReservationInterface $reservation) => $reservation->getStatus(), $reservations));
    foreach (array_keys(Reservation::statusOptions()) as $status) {
      $rows[] = ['  ' . $status, $statuses[$status] ?? 0, '', ''];
    }
    return $rows;
  }

  /**
   * Deletes the records of the previous run and their history.
   *
   * @return array<string, int>
   *   The numbers of deleted records, keyed by entity type.
   */
  protected function removePrevious(): array {
    $previous = $this->state->get(self::STATE_KEY, []);
    $removed = [];
    foreach ($previous as $entity_type_id => $ids) {
      $storage = $this->entityTypeManager->getStorage($entity_type_id);
      $entities = $storage->loadMultiple($ids);
      $storage->delete($entities);
      $removed[$entity_type_id] = count($entities);
    }
    $this->auditLog->forget($previous['lab_reservation'] ?? []);
    $this->state->delete(self::STATE_KEY);
    return $removed;
  }

  /**
   * Creates the blackouts of the demo content.
   *
   * @return \Drupal\lab_core\Entity\Blackout[]
   *   The new blackouts.
   */
  protected function blackouts(): array {
    $storage = $this->entityTypeManager->getStorage('lab_blackout');
    $blackouts = [];
    foreach ($this->catalogue->data()['blackouts'] as $item) {
      $lab = $this->catalogue->lab($item['lab']);
      $day = $this->openDay($this->catalogue->today()->modify(sprintf('%+d days', $item['day'])));
      /** @var \Drupal\lab_core\Entity\Blackout $blackout */
      $blackout = $storage->create([
        'lab' => $lab->id(),
        'resource' => isset($item['resource']) ? $this->catalogue->resource($item['lab'], $item['resource'])->id() : NULL,
        'reason' => $item['reason'],
        'start' => $day->modify($item['start'])->getTimestamp(),
        'end' => $day->modify($item['end'])->getTimestamp(),
        'uid' => $lab->getManagerIds()[0] ?? NULL,
      ]);
      $blackout->save();
      // the manager who closed it also wrote the English reason
      $this->catalogue->translate($blackout, $item['en'] + ['uid' => $blackout->getOwnerId()]);
      $blackouts[] = $blackout;
    }
    return $blackouts;
  }

  /**
   * Creates reservations of random users and resources on random days.
   *
   * A proposal that breaks a rule is dropped and another one is made, up to
   * a limit of attempts.
   *
   * @return \Drupal\lab_booking\Entity\ReservationInterface[]
   *   The new reservations.
   */
  protected function reservations(Randomizer $random): array {
    $now = $this->time->getRequestTime();
    $requesters = array_values(array_filter(
      $this->catalogue->users(),
      fn(AccountInterface $user) => (bool) array_intersect($user->getRoles(), ['student', 'researcher']),
    ));
    $resources = [];
    foreach ($this->catalogue->resources() as $code => $lab_resources) {
      foreach (array_filter($lab_resources, fn(LabResourceInterface $resource) => $resource->isBookable()) as $resource) {
        $resources[] = [$code, $resource];
      }
    }
    // the time left until the start only matters when booking
    $past_rules = array_diff($this->validator->ruleIds(), ['lab_booking.rule.lead_time']);
    $reservations = [];
    for ($attempt = 0; count($reservations) < self::COUNT && $attempt < self::COUNT * 20; $attempt++) {
      [$code, $resource] = $this->pick($resources, $random);
      $day = $this->catalogue->today()->modify(sprintf('%+d days', $random->getInt(-self::DAYS, self::DAYS)));
      $request = $this->propose($this->pick($requesters, $random), $resource, $day, $random);
      if ($request && !$this->validator->validate($request, $request->interval->start < $now ? $past_rules : NULL)) {
        $reservations[] = $this->reserve($request, $code, $random);
      }
    }
    return $reservations;
  }

  /**
   * Proposes a reservation on the day, in one of the resource's free periods.
   *
   * @return \Drupal\lab_booking\Validation\ReservationRequest|null
   *   The proposal, or NULL when nothing fits that day.
   */
  protected function propose(AccountInterface $account, LabResourceInterface $resource, \DateTimeImmutable $day, Randomizer $random): ?ReservationRequest {
    $quantity = $random->getInt(1, min(3, $resource->getQuantity()));
    // whole half hours within the limits of the resource and the policy, at
    // most three hours
    $longest = min($resource->getMaxDuration(), ($this->policies->applicableLimits($account, $resource)->maxDurationHours ?? 24) * 60, 180);
    [$shortest, $longest] = [(int) ceil($resource->getMinDuration() / 30), intdiv($longest, 30)];
    if ($shortest > $longest) {
      return NULL;
    }
    $duration = $random->getInt($shortest, $longest) * 1800;
    $free = $this->schedule->free($resource, new Interval($day->getTimestamp(), $day->modify('+1 day')->getTimestamp()), $quantity);
    $periods = $free->withMinDuration($duration)->toArray();
    if (!$periods) {
      return NULL;
    }
    // start on a half hour inside the period
    $period = $this->pick($periods, $random);
    $first = (int) ceil($period->start / 1800);
    $last = intdiv($period->end - $duration, 1800);
    if ($first > $last) {
      return NULL;
    }
    $start = $random->getInt($first, $last) * 1800;
    $seats = (int) $resource->get('capacity')->value;
    $participants = $resource->isRoom() ? $random->getInt(1, max(1, min(12, $seats))) : NULL;
    return new ReservationRequest($resource, $account, new Interval($start, $start + $duration), $quantity, $participants);
  }

  /**
   * Saves the reservation and writes its made-up history to the audit log.
   */
  protected function reserve(ReservationRequest $request, string $code, Randomizer $random): ReservationInterface {
    $notes = $this->catalogue->data()['notes'];
    $purposes = $this->catalogue->data()['labs'][$code]['purposes'][$request->resource->bundle()];
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $reservation */
    $reservation = Reservation::create([
      'resource' => $request->resource->id(),
      'uid' => $request->account->id(),
      'start' => $request->interval->start,
      'end' => $request->interval->end,
      'quantity' => $request->quantity,
      'participants' => $request->participants,
      'purpose' => $this->pick($purposes, $random),
    ]);
    $steps = DemoHistory::steps(
      $request->interval,
      $this->time->getRequestTime(),
      $this->policies->needsApproval($request->account, $request->resource),
      $this->policies->changeDeadline($reservation),
      $this->schedule->openingHours(),
      $random,
    );
    $reservation->set('created', $steps[0][1]);
    $status = Action::NEW;
    foreach ($steps as [$action, $time]) {
      $actor = match ($action) {
        Action::APPROVE, Action::REJECT => $this->manager($code, $random),
        Action::EXPIRE => new AnonymousUserSession(),
        default => $request->account,
      };
      $note = match ($action) {
        // a third of the approvals come with a note
        Action::APPROVE => $random->getInt(1, 3) === 1 ? $this->pick($notes['approve'], $random) : NULL,
        Action::REJECT => $this->pick($notes['reject'], $random),
        Action::EXPIRE => (string) $this->t('Not decided in time.'),
        default => NULL,
      };
      $from = $status;
      $status = Action::target($action, $from);
      $reservation->set('status', $status);
      if (!in_array($action, [Action::SUBMIT, Action::AUTO_APPROVE], TRUE)) {
        // the latest decision, as the workflow keeps it
        $reservation->set('decided_by', $actor->id() ?: NULL)->set('decision_note', $note);
      }
      $reservation->save();
      $this->auditLog->write(new ReservationEvent($reservation, $action, $from, $actor, $note), $time);
    }
    return $reservation;
  }

  /**
   * Returns a random manager of a demo laboratory.
   */
  protected function manager(string $code, Randomizer $random): AccountInterface {
    // a lab entered by hand may have no manager; the administrator decides then
    $ids = $this->catalogue->lab($code)->getManagerIds() ?: [1];
    /** @var \Drupal\user\UserInterface $manager */
    $manager = $this->entityTypeManager->getStorage('user')->load($this->pick($ids, $random));
    return $manager;
  }

  /**
   * Returns the day itself if the faculty is open then, else the next open day.
   *
   * @throws \RuntimeException
   *   When the opening hours have no open day at all.
   */
  protected function openDay(\DateTimeImmutable $day): \DateTimeImmutable {
    $open = $this->schedule->openingHours()->openDays() ?: throw new \RuntimeException('The opening hours have no open day.');
    while (!isset($open[(int) $day->format('N')])) {
      $day = $day->modify('+1 day');
    }
    return $day;
  }

  /**
   * Returns a random item of a list.
   */
  protected function pick(array $items, Randomizer $random): mixed {
    return $items[$random->pickArrayKeys($items, 1)[0]];
  }

}
