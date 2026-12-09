<?php

declare(strict_types=1);

namespace Drupal\lab_booking;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\lab_booking\Entity\Reservation;
use Drupal\lab_booking\Event\ReservationEvent;
use Drupal\lab_booking\Workflow\ReservationStateMachine as Action;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Keeps the audit log: one row for every reservation event.
 *
 * The log is a plain table rather than an entity type, because its rows are
 * only ever added and read in time order, never edited.
 */
class AuditLog implements EventSubscriberInterface {

  use StringTranslationTrait;

  public function __construct(
    protected readonly Connection $database,
    protected readonly TimeInterface $time,
    protected readonly DateFormatterInterface $dateFormatter,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly EntityFieldManagerInterface $entityFieldManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [ReservationEvent::NAME => 'record'];
  }

  /**
   * Returns the labels of the logged actions.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The labels keyed by action.
   */
  public static function actionLabels(): array {
    return [
      Action::SUBMIT => new TranslatableMarkup('Submitted'),
      Action::AUTO_APPROVE => new TranslatableMarkup('Submitted and approved automatically'),
      Action::CHANGE => new TranslatableMarkup('Edited'),
      Action::RESUBMIT => new TranslatableMarkup('Edited, waiting for approval again'),
      Action::APPROVE => new TranslatableMarkup('Approved'),
      Action::REJECT => new TranslatableMarkup('Rejected'),
      Action::EXPIRE => new TranslatableMarkup('Rejected automatically'),
      Action::CANCEL => new TranslatableMarkup('Cancelled'),
    ];
  }

  /**
   * Adds the event to the log.
   */
  public function record(ReservationEvent $event): void {
    $this->write($event, $this->time->getRequestTime());
  }

  /**
   * Adds an event to the log with the time it happened.
   *
   * The status after the event is read from the reservation, so a past
   * history is written step by step while the reservation moves through it.
   */
  public function write(ReservationEvent $event, int $time): void {
    $this->database->insert('lab_audit_log')
      ->fields([
        'reservation_id' => $event->reservation->id(),
        'action' => $event->action,
        'from_status' => $event->from,
        'to_status' => $event->reservation->getStatus(),
        'uid' => $event->actor->id(),
        'note' => $event->note,
        'changes' => $event->changes ? json_encode($event->changes) : NULL,
        'created' => $time,
      ])
      ->execute();
  }

  /**
   * Removes the entries of deleted reservations.
   *
   * @param int[] $reservation_ids
   *   The IDs of the reservations.
   */
  public function forget(array $reservation_ids): void {
    if ($reservation_ids) {
      $this->database->delete('lab_audit_log')->condition('reservation_id', $reservation_ids, 'IN')->execute();
    }
  }

  /**
   * Returns the entries of one reservation, oldest first.
   *
   * @return object[]
   *   The log rows.
   */
  public function history(int $reservation_id): array {
    return $this->select()->condition('reservation_id', $reservation_id)->orderBy('id')->execute()->fetchAll();
  }

  /**
   * Returns one page of the latest entries of all reservations.
   *
   * @return object[]
   *   The log rows, newest first.
   */
  public function latest(int $limit): array {
    /** @var \Drupal\Core\Database\Query\PagerSelectExtender $query */
    $query = $this->select()->extend(PagerSelectExtender::class);
    return $query->limit($limit)->orderBy('id', 'DESC')->execute()->fetchAll();
  }

  /**
   * Builds a table of log entries.
   *
   * @param object[] $entries
   *   Rows from history() or latest().
   * @param bool $link
   *   Whether to add a column linking to each reservation.
   */
  public function table(array $entries, bool $link = FALSE): array {
    $users = $this->entityTypeManager->getStorage('user')->loadMultiple(array_filter(array_column($entries, 'uid')));
    $actions = self::actionLabels();
    $statuses = Reservation::statusOptions();
    $rows = [];
    foreach ($entries as $entry) {
      $user = $users[$entry->uid] ?? NULL;
      $by = $entry->uid ? ($user?->getDisplayName() ?? $this->t('Deleted user')) : $this->t('System');
      $rows[] = array_filter([
        $this->dateFormatter->format((int) $entry->created, 'custom', 'd.m.Y H:i'),
        $link ? Link::createFromRoute('#' . $entry->reservation_id, 'entity.lab_reservation.canonical', ['lab_reservation' => $entry->reservation_id]) : NULL,
        $actions[$entry->action] ?? $entry->action,
        $statuses[$entry->to_status] ?? $entry->to_status,
        $by,
        ['data' => ['#theme' => 'item_list', '#items' => $this->details($entry)]],
      ]);
    }
    return [
      '#type' => 'table',
      '#header' => array_filter([
        $this->t('Time'),
        $link ? $this->t('Reservation') : NULL,
        $this->t('Action'),
        $this->t('Status'),
        $this->t('Done by'),
        $this->t('Details'),
      ]),
      '#rows' => $rows,
      '#empty' => $this->t('The log is empty.'),
      '#attributes' => ['class' => ['lab-audit-log']],
    ];
  }

  /**
   * Starts a query for log rows.
   */
  protected function select(): SelectInterface {
    return $this->database->select('lab_audit_log', 'l')->fields('l');
  }

  /**
   * Describes the changed values and the note of a log entry.
   *
   * @return array<int, \Stringable|string>
   *   Lines of text; the note is plain text and gets escaped when rendered.
   */
  protected function details(object $entry): array {
    $lines = [];
    $fields = $this->entityFieldManager->getBaseFieldDefinitions('lab_reservation');
    foreach (json_decode((string) $entry->changes, TRUE) ?: [] as $field => [$old, $new]) {
      $lines[] = $this->t('@field: @old → @new', [
        '@field' => $fields[$field]->getLabel(),
        '@old' => $this->formatValue($field, $old),
        '@new' => $this->formatValue($field, $new),
      ]);
    }
    if ((string) $entry->note !== '') {
      $lines[] = $entry->note;
    }
    return $lines;
  }

  /**
   * Formats a changed field value for people.
   */
  protected function formatValue(string $field, mixed $value): string {
    if ($value === NULL || $value === '') {
      return '–';
    }
    return in_array($field, ['start', 'end'], TRUE) ? $this->dateFormatter->format((int) $value, 'custom', 'd.m.Y H:i') : (string) $value;
  }

}
