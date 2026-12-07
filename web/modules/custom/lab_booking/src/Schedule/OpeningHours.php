<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Schedule;

/**
 * The faculty's weekly opening hours, expanded into intervals.
 */
final readonly class OpeningHours {

  /**
   * Builds the schedule.
   *
   * @param array<int, array{open: string, close: string}> $week
   *   Seven rows, Monday first, times as "HH:MM"; empty times mean closed.
   * @param \DateTimeZone $timezone
   *   The local time zone the times are given in.
   */
  public function __construct(
    private array $week,
    private \DateTimeZone $timezone,
  ) {}

  /**
   * Returns the opening periods inside the range.
   *
   * Days are stepped in local time, so a period stays 08:00–20:00 on the
   * clock even on the days when daylight saving time starts or ends.
   */
  public function between(Interval $range): IntervalSet {
    $periods = [];
    $day = (new \DateTimeImmutable('@' . $range->start))->setTimezone($this->timezone)->setTime(0, 0);
    while ($day->getTimestamp() < $range->end) {
      $hours = $this->week[(int) $day->format('N') - 1] ?? [];
      if (!empty($hours['open']) && !empty($hours['close'])) {
        $periods[] = new Interval($this->at($day, $hours['open']), $this->at($day, $hours['close']));
      }
      $day = $day->modify('+1 day');
    }
    return (new IntervalSet(...$periods))->clip($range);
  }

  /**
   * Returns the earliest opening and the latest closing time of the week.
   *
   * @return array{0: string, 1: string}|null
   *   Both as "HH:MM"; NULL when the faculty is closed every day.
   */
  public function span(): ?array {
    $open = array_filter(array_column($this->week, 'open'));
    $close = array_filter(array_column($this->week, 'close'));
    // "HH:MM" strings sort like the times they stand for
    return $open && $close ? [min($open), max($close)] : NULL;
  }

  /**
   * Converts a local "HH:MM" time on the given day into a timestamp.
   */
  private function at(\DateTimeImmutable $day, string $time): int {
    [$hours, $minutes] = array_map('intval', explode(':', $time));
    // "24:00" rolls over to the next midnight, which is what it means
    return $day->setTime($hours, $minutes)->getTimestamp();
  }

}
