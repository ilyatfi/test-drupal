<?php

declare(strict_types=1);

namespace Drupal\lab_calendar;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_booking\Entity\Reservation;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Schedule\ScheduleRepository;
use Drupal\lab_core\Entity\Blackout;
use Drupal\lab_core\Entity\LabInterface;
use Drupal\lab_core\Entity\LabResourceInterface;

/**
 * Builds the events of the availability calendars in FullCalendar's format.
 *
 * Times are local wall-clock times without an offset, which FullCalendar
 * shows as they are in the site's time zone. Other people's reservations
 * only show that the time is taken: the requester and a link are given to
 * those who may view the reservation, i.e. its owner, the lab's managers
 * and administrators.
 */
class CalendarFeed {

  use StringTranslationTrait;

  public function __construct(
    protected readonly ScheduleRepository $schedule,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly TimeInterface $time,
    protected readonly EntityRepositoryInterface $entityRepository,
  ) {}

  /**
   * Returns the free periods, blackouts and reservations of a resource.
   *
   * @return array<int, array<string, mixed>>
   *   The events.
   */
  public function resourceEvents(LabResourceInterface $resource, Interval $range, AccountInterface $account): array {
    $events = [];
    $now = $this->time->getRequestTime();
    // free periods (algorithm A3) are shown only where a booking can start
    if ($resource->isBookable() && $range->end > $now) {
      foreach ($this->schedule->free($resource, new Interval(max($range->start, $now), $range->end)) as $period) {
        // the calendar lets users select a time only inside this group
        $events[] = $this->background($period, 'free') + ['groupId' => 'free'];
      }
    }
    foreach ($this->blackouts((int) $resource->get('lab')->target_id, $range, (int) $resource->id()) as $blackout) {
      $events[] = $this->background($this->period($blackout), 'closed') + ['title' => $blackout->label()];
    }
    foreach ($this->schedule->loadReservations([(int) $resource->id()], $range) as $reservation) {
      $events[] = $this->reservation($reservation, $account);
    }
    return $events;
  }

  /**
   * Returns the blackouts and reservations of all resources of a laboratory.
   *
   * @return array<int, array<string, mixed>>
   *   The events.
   */
  public function labEvents(LabInterface $lab, Interval $range, AccountInterface $account): array {
    $events = [];
    foreach ($this->blackouts((int) $lab->id(), $range) as $blackout) {
      $resource = $blackout->getResource();
      // a closed lab shades the whole calendar, a closed resource is a block
      $events[] = $resource
        ? $this->block($this->period($blackout), [$resource->label(), $blackout->label()], ['lab-cal-closed'])
        : $this->background($this->period($blackout), 'closed') + ['title' => $blackout->label()];
    }
    $resource_ids = $this->entityTypeManager->getStorage('lab_resource')->getQuery()
      // the calendar shows the lab's whole schedule
      ->accessCheck(FALSE)
      ->condition('lab', $lab->id())
      ->execute();
    foreach ($this->schedule->loadReservations(array_map('intval', $resource_ids), $range) as $reservation) {
      $events[] = $this->reservation($reservation, $account, TRUE);
    }
    return $events;
  }

  /**
   * Builds the event of a reservation, with as much detail as the user may see.
   *
   * @param \Drupal\lab_booking\Entity\ReservationInterface $reservation
   *   The reservation.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The user who looks at the calendar.
   * @param bool $with_resource
   *   Whether the title starts with the resource, as in the lab's calendar.
   */
  protected function reservation(ReservationInterface $reservation, AccountInterface $account, bool $with_resource = FALSE): array {
    $resource = $reservation->getResource();
    $mine = $account->isAuthenticated() && (int) $reservation->getOwnerId() === (int) $account->id();
    $visible = $reservation->access('view', $account);
    $status = $reservation->getStatus();
    $event = $this->block($reservation->getInterval(), [
      $with_resource ? $resource->label() : NULL,
      match (TRUE) {
        $mine => $this->t('My reservation'),
        // a user's label is the display name; the account may be deleted
        $visible => $reservation->get('uid')->entity?->label() ?? $this->t('Deleted user'),
        default => $this->t('Reserved'),
      },
      $resource->getQuantity() > 1 ? $this->formatPlural($reservation->getQuantity(), '1 unit', '@count units') : NULL,
      // the colour is not the only sign of a pending request
      $status === ReservationInterface::PENDING ? Reservation::statusOptions()[$status] : NULL,
    ], ['lab-cal-booking', 'lab-cal-booking--' . $status]);
    if ($mine) {
      $event['classNames'][] = 'lab-cal-booking--mine';
    }
    if ($visible) {
      $event['url'] = $reservation->toUrl()->toString();
    }
    return $event;
  }

  /**
   * Builds an ordinary event; the title joins the non-empty parts.
   */
  protected function block(Interval $period, array $parts, array $classes): array {
    return [
      'title' => implode(' · ', array_filter(array_map('strval', $parts))),
      'start' => $this->local($period->start),
      'end' => $this->local($period->end),
      'classNames' => $classes,
    ];
  }

  /**
   * Builds an event that colours the background, such as a free period.
   *
   * A period of whole days is given as dates, which FullCalendar treats as
   * an all-day event; only those are shown in the month view, too.
   */
  protected function background(Interval $period, string $kind): array {
    $whole_days = $this->local($period->start, 'H:i') === '00:00' && $this->local($period->end, 'H:i') === '00:00';
    $format = $whole_days ? 'Y-m-d' : 'Y-m-d\TH:i:s';
    return [
      'start' => $this->local($period->start, $format),
      'end' => $this->local($period->end, $format),
      'display' => 'background',
      'classNames' => ['lab-cal-' . $kind],
    ];
  }

  /**
   * Loads the blackouts in the language of the page.
   *
   * @return \Drupal\lab_core\Entity\Blackout[]
   *   The blackouts, as ScheduleRepository::loadBlackouts() returns them.
   */
  protected function blackouts(int $lab_id, Interval $range, ?int $resource_id = NULL): array {
    return array_map($this->entityRepository->getTranslationFromContext(...), $this->schedule->loadBlackouts($lab_id, $range, $resource_id));
  }

  /**
   * Returns the time of a blackout.
   */
  protected function period(Blackout $blackout): Interval {
    return new Interval((int) $blackout->get('start')->value, (int) $blackout->get('end')->value);
  }

  /**
   * Formats a timestamp in the site's time zone, by default as date and time.
   */
  protected function local(int $timestamp, string $format = 'Y-m-d\TH:i:s'): string {
    return (new \DateTimeImmutable('@' . $timestamp))->setTimezone($this->schedule->timezone())->format($format);
  }

}
