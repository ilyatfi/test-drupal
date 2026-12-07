<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Validation\Rule;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_booking\Schedule\BookedInterval;
use Drupal\lab_booking\Schedule\ConflictDetector;
use Drupal\lab_booking\Schedule\PoolCapacity;
use Drupal\lab_booking\Schedule\ScheduleRepository;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationRuleInterface;

/**
 * Rejects blackout periods and times when the resource is already taken.
 *
 * Conflict detection (A1) finds the bookings that touch the request; for a
 * pool the sweep line (A2) then counts how many units they hold at the busiest
 * moment.
 */
class ConflictRule implements ReservationRuleInterface {

  use StringTranslationTrait;

  public function __construct(
    protected readonly ScheduleRepository $schedule,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function check(ReservationRequest $request): array {
    $resource = $request->resource;
    $interval = $request->interval;
    $args = ['%resource' => $resource->label()];
    if (count($this->schedule->blackouts($resource, $interval))) {
      return [$this->t('%resource is closed at this time (blackout period).', $args)];
    }

    $buffer = $resource->getBuffer() * 60;
    $collisions = ConflictDetector::collisions($interval, $this->schedule->bookings($resource, $interval, $request->reservationId), $buffer);
    if (!$collisions) {
      return [];
    }
    $units = $resource->getQuantity();
    $extended = array_map(fn(BookedInterval $booking) => $booking->extend($buffer), $collisions);
    $taken = PoolCapacity::peak($interval->widen(0, $buffer), $extended);
    if ($taken + $request->quantity <= $units) {
      return [];
    }
    if ($units === 1) {
      return [$this->t('%resource is already booked at this time.', $args)];
    }
    return [$this->formatPlural(max(0, $units - $taken), 'Only 1 unit of %resource is free at this time.', 'Only @count units of %resource are free at this time.', $args)];
  }

}
