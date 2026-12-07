<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Schedule;

/**
 * Computes when a resource can still be booked (algorithm A3).
 */
final class Availability {

  /**
   * Returns the periods in which a new booking fits.
   *
   * Opening hours minus blackouts minus the times when the pool is full,
   * keeping only periods long enough for the shortest allowed reservation.
   * A new booking also needs its own buffer free before the next booking, so
   * every full period is widened backwards by the buffer.
   *
   * @param \Drupal\lab_booking\Schedule\IntervalSet $open
   *   Opening hours inside the range of interest.
   * @param \Drupal\lab_booking\Schedule\IntervalSet $closed
   *   Blackout periods.
   * @param \Drupal\lab_booking\Schedule\BookedInterval[] $bookings
   *   Active bookings of the resource.
   * @param int $units
   *   Size of the pool (1 for rooms and single items).
   * @param int $buffer
   *   Seconds kept free after each booking.
   * @param int $min_duration
   *   Shortest allowed reservation in seconds.
   * @param int $needed
   *   Units the new booking needs.
   */
  public static function free(IntervalSet $open, IntervalSet $closed, array $bookings, int $units, int $buffer, int $min_duration, int $needed = 1): IntervalSet {
    $extended = array_map(fn(BookedInterval $booking) => $booking->extend($buffer), $bookings);
    $full = PoolCapacity::saturated($extended, $units - $needed)->toArray();
    $blocked = new IntervalSet(...array_map(fn(Interval $period) => $period->widen($buffer, 0), $full));
    return $open->subtract($closed)->subtract($blocked)->withMinDuration($min_duration);
  }

}
