<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Schedule;

/**
 * Finds the bookings that collide with a requested time (algorithm A1).
 */
final class ConflictDetector {

  /**
   * Returns the bookings that collide with the request.
   *
   * A booking keeps the resource busy until its end plus the buffer (time for
   * cleaning or setup), so two bookings collide when their intervals, each
   * extended by the buffer, overlap.
   *
   * @param \Drupal\lab_booking\Schedule\Interval $request
   *   The requested time.
   * @param \Drupal\lab_booking\Schedule\BookedInterval[] $bookings
   *   Existing bookings of the same resource.
   * @param int $buffer
   *   The resource's buffer in seconds.
   *
   * @return \Drupal\lab_booking\Schedule\BookedInterval[]
   *   The colliding bookings, with their original keys.
   */
  public static function collisions(Interval $request, array $bookings, int $buffer): array {
    $occupied = $request->widen(0, $buffer);
    return array_filter(
      $bookings,
      fn(BookedInterval $booking) => $booking->interval->widen(0, $buffer)->overlaps($occupied),
    );
  }

}
