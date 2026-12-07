<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Schedule;

/**
 * Measures how many units of a pool are in use over time (algorithm A2).
 *
 * Both methods use a sweep line: every booking becomes a "take" event at its
 * start and a "give back" event at its end, the events are sorted by time and
 * a running total of units in use is kept while walking through them.
 */
final class PoolCapacity {

  /**
   * Returns the most units in use at the same moment inside the window.
   *
   * @param \Drupal\lab_booking\Schedule\Interval $window
   *   The time to look at.
   * @param \Drupal\lab_booking\Schedule\BookedInterval[] $bookings
   *   Bookings of the pool.
   */
  public static function peak(Interval $window, array $bookings): int {
    $clipped = [];
    foreach ($bookings as $booking) {
      if ($part = $booking->interval->intersect($window)) {
        $clipped[] = new BookedInterval($part, $booking->quantity);
      }
    }
    $peak = $current = 0;
    foreach (self::events($clipped) as [, $change]) {
      $current += $change;
      $peak = max($peak, $current);
    }
    return $peak;
  }

  /**
   * Returns the periods when more than the given number of units are in use.
   *
   * @param \Drupal\lab_booking\Schedule\BookedInterval[] $bookings
   *   Bookings of the pool.
   * @param int $limit
   *   The number of units that may be in use without the pool counting as full.
   */
  public static function saturated(array $bookings, int $limit): IntervalSet {
    $periods = [];
    $current = 0;
    $since = NULL;
    foreach (self::events($bookings) as [$time, $change]) {
      $current += $change;
      if ($current > $limit && $since === NULL) {
        $since = $time;
      }
      elseif ($current <= $limit && $since !== NULL) {
        $periods[] = new Interval($since, $time);
        $since = NULL;
      }
    }
    return new IntervalSet(...$periods);
  }

  /**
   * Turns bookings into time-sorted [time, change in units] events.
   *
   * @param \Drupal\lab_booking\Schedule\BookedInterval[] $bookings
   *   The bookings.
   *
   * @return array<int, array{int, int}>
   *   The events.
   */
  private static function events(array $bookings): array {
    $events = [];
    foreach ($bookings as $booking) {
      $events[] = [$booking->interval->start, $booking->quantity];
      $events[] = [$booking->interval->end, -$booking->quantity];
    }
    // at the same moment units are given back before new ones are taken,
    // because intervals are half-open
    usort($events, fn(array $a, array $b) => $a <=> $b);
    return $events;
  }

}
