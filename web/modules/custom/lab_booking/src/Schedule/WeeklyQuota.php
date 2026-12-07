<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Schedule;

/**
 * Counts booked time per calendar week (algorithm A7).
 */
final class WeeklyQuota {

  /**
   * Returns the ISO weeks (Monday 00:00 to Monday 00:00) the interval touches.
   *
   * @return array<string, \Drupal\lab_booking\Schedule\Interval>
   *   The weeks in local time, keyed like "2026-W50".
   */
  public static function weeks(Interval $interval, \DateTimeZone $timezone): array {
    $weeks = [];
    $monday = (new \DateTimeImmutable('@' . $interval->start))
      ->setTimezone($timezone)
      ->modify('monday this week')
      ->setTime(0, 0);
    while ($monday->getTimestamp() < $interval->end) {
      $next = $monday->modify('+1 week');
      $weeks[$monday->format('o-\WW')] = new Interval($monday->getTimestamp(), $next->getTimestamp());
      $monday = $next;
    }
    return $weeks;
  }

  /**
   * Returns how many seconds of the bookings fall inside the week.
   *
   * A booking that crosses midnight from Sunday to Monday counts in both
   * weeks, each with its own part.
   *
   * @param \Drupal\lab_booking\Schedule\Interval $week
   *   The week.
   * @param \Drupal\lab_booking\Schedule\Interval[] $bookings
   *   The user's bookings.
   */
  public static function used(Interval $week, array $bookings): int {
    return array_sum(array_map(
      fn(Interval $booking) => $booking->intersect($week)?->duration() ?? 0,
      $bookings,
    ));
  }

}
