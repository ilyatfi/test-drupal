<?php

declare(strict_types=1);

namespace Drupal\lab_calendar;

use Drupal\lab_booking\Schedule\Interval;

/**
 * Reads the range of days a calendar view asks events for.
 */
final class CalendarRange {

  /**
   * The longest range in days: the six weeks of the month view.
   */
  public const MAX_DAYS = 42;

  /**
   * Turns the first and the last date into an interval of whole local days.
   *
   * FullCalendar sends local midnights such as "2026-12-07T00:00:00"; only
   * the date part is read, in the given time zone.
   *
   * @param string $start
   *   The first day of the view.
   * @param string $end
   *   The day after the last day of the view.
   * @param \DateTimeZone $timezone
   *   The site's time zone.
   *
   * @return \Drupal\lab_booking\Schedule\Interval|null
   *   The interval from midnight to midnight; NULL if a date is not valid,
   *   the end is not after the start or the range is longer than six weeks.
   */
  public static function parse(string $start, string $end, \DateTimeZone $timezone): ?Interval {
    $first = self::day($start, $timezone);
    $last = self::day($end, $timezone);
    if (!$first || !$last || $last <= $first || $first->diff($last)->days > self::MAX_DAYS) {
      return NULL;
    }
    return new Interval($first->getTimestamp(), $last->getTimestamp());
  }

  /**
   * Parses the date at the start of the value as local midnight.
   */
  private static function day(string $value, \DateTimeZone $timezone): ?\DateTimeImmutable {
    $date = substr($value, 0, 10);
    $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, $timezone);
    // 2026-02-31 would roll over to March, so the date must read back the same
    return $day && $day->format('Y-m-d') === $date ? $day : NULL;
  }

}
