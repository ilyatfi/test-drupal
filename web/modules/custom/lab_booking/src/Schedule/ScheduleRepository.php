<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Schedule;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_core\Entity\Blackout;
use Drupal\lab_core\Entity\LabResourceInterface;

/**
 * Loads the schedule data the algorithms work on.
 *
 * The algorithms in this namespace only see timestamps; this class is the one
 * place that turns configuration and entities into those timestamps.
 */
class ScheduleRepository {

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Returns the site's time zone, in which days and weeks are counted.
   */
  public function timezone(): \DateTimeZone {
    return new \DateTimeZone($this->configFactory->get('system.date')->get('timezone.default') ?: 'UTC');
  }

  /**
   * Returns the faculty's opening hours.
   */
  public function openingHours(): OpeningHours {
    return new OpeningHours($this->configFactory->get('lab_core.settings')->get('opening_hours') ?? [], $this->timezone());
  }

  /**
   * Returns the blackouts of the resource and of its whole laboratory.
   *
   * Only the blackouts that overlap the window are returned.
   */
  public function blackouts(LabResourceInterface $resource, Interval $window): IntervalSet {
    return new IntervalSet(...array_map(
      fn(Blackout $blackout) => new Interval((int) $blackout->get('start')->value, (int) $blackout->get('end')->value),
      $this->loadBlackouts((int) $resource->get('lab')->target_id, $window, (int) $resource->id()),
    ));
  }

  /**
   * Loads the blackouts of a laboratory that overlap the window.
   *
   * @param int $lab_id
   *   The laboratory.
   * @param \Drupal\lab_booking\Schedule\Interval $window
   *   The time of interest.
   * @param int|null $resource_id
   *   If given, only the blackouts of the whole laboratory and of this
   *   resource; otherwise also those of every other resource.
   *
   * @return \Drupal\lab_core\Entity\Blackout[]
   *   The blackouts, sorted by start.
   */
  public function loadBlackouts(int $lab_id, Interval $window, ?int $resource_id = NULL): array {
    $query = $this->overlapping('lab_blackout', $window)
      ->condition('lab', $lab_id)
      ->sort('start');
    if ($resource_id) {
      $query->condition($query->orConditionGroup()->notExists('resource')->condition('resource', $resource_id));
    }
    /** @var \Drupal\lab_core\Entity\Blackout[] $blackouts */
    $blackouts = $this->entityTypeManager->getStorage('lab_blackout')->loadMultiple($query->execute());
    return array_values($blackouts);
  }

  /**
   * Loads the active reservations of the resources that overlap the window.
   *
   * @param int[] $resource_ids
   *   The resources.
   * @param \Drupal\lab_booking\Schedule\Interval $window
   *   The time of interest.
   *
   * @return \Drupal\lab_booking\Entity\ReservationInterface[]
   *   The reservations, sorted by start.
   */
  public function loadReservations(array $resource_ids, Interval $window): array {
    if (!$resource_ids) {
      return [];
    }
    return $this->load($this->activeReservations($window, NULL)->condition('resource', $resource_ids, 'IN')->sort('start'));
  }

  /**
   * Returns the active bookings of the resource that can affect the window.
   *
   * A booking keeps the resource busy for one buffer after its end, and a new
   * booking needs one buffer before the next one, so bookings up to a buffer
   * away from the window are included.
   *
   * @param \Drupal\lab_core\Entity\LabResourceInterface $resource
   *   The resource.
   * @param \Drupal\lab_booking\Schedule\Interval $window
   *   The time of interest.
   * @param int|null $exclude
   *   A reservation to leave out, such as the one being changed.
   *
   * @return \Drupal\lab_booking\Schedule\BookedInterval[]
   *   The bookings.
   */
  public function bookings(LabResourceInterface $resource, Interval $window, ?int $exclude = NULL): array {
    $query = $this->activeReservations($window->widen($resource->getBuffer() * 60, $resource->getBuffer() * 60), $exclude)
      ->condition('resource', $resource->id());
    return array_map(
      fn(ReservationInterface $reservation) => new BookedInterval($reservation->getInterval(), $reservation->getQuantity()),
      $this->load($query),
    );
  }

  /**
   * Returns the times of the user's active reservations in the window.
   *
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The user.
   * @param \Drupal\lab_booking\Schedule\Interval $window
   *   The time of interest.
   * @param int|null $exclude
   *   A reservation to leave out, such as the one being changed.
   *
   * @return \Drupal\lab_booking\Schedule\Interval[]
   *   The reservation times.
   */
  public function userBookings(AccountInterface $account, Interval $window, ?int $exclude = NULL): array {
    $query = $this->activeReservations($window, $exclude)->condition('uid', $account->id());
    return array_map(fn(ReservationInterface $reservation) => $reservation->getInterval(), $this->load($query));
  }

  /**
   * Returns the periods in which the resource can still be booked.
   *
   * @param \Drupal\lab_core\Entity\LabResourceInterface $resource
   *   The resource.
   * @param \Drupal\lab_booking\Schedule\Interval $range
   *   The time to search.
   * @param int $needed
   *   Units of the pool that must be free.
   * @param int|null $exclude
   *   A reservation to treat as free, such as the one being changed.
   */
  public function free(LabResourceInterface $resource, Interval $range, int $needed = 1, ?int $exclude = NULL): IntervalSet {
    return Availability::free(
      $this->openingHours()->between($range),
      $this->blackouts($resource, $range),
      $this->bookings($resource, $range, $exclude),
      $resource->getQuantity(),
      $resource->getBuffer() * 60,
      $resource->getMinDuration() * 60,
      $needed,
    );
  }

  /**
   * Starts a query for entities whose start and end overlap the window.
   */
  protected function overlapping(string $entity_type_id, Interval $window): QueryInterface {
    return $this->entityTypeManager->getStorage($entity_type_id)->getQuery()
      // schedules are checked for everyone, not only for what the user may see
      ->accessCheck(FALSE)
      ->condition('start', $window->end, '<')
      ->condition('end', $window->start, '>');
  }

  /**
   * Starts a query for the pending and approved reservations in the window.
   */
  protected function activeReservations(Interval $window, ?int $exclude): QueryInterface {
    $query = $this->overlapping('lab_reservation', $window)
      ->condition('status', ReservationInterface::ACTIVE, 'IN');
    if ($exclude) {
      $query->condition('id', $exclude, '<>');
    }
    return $query;
  }

  /**
   * Loads the reservations a query finds.
   *
   * @return \Drupal\lab_booking\Entity\ReservationInterface[]
   *   The reservations, as a list.
   */
  protected function load(QueryInterface $query): array {
    /** @var \Drupal\lab_booking\Entity\ReservationInterface[] $reservations */
    $reservations = $this->entityTypeManager->getStorage('lab_reservation')->loadMultiple($query->execute());
    return array_values($reservations);
  }

}
