<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Unit\Schedule;

use Drupal\lab_booking\Schedule\IntervalSet;

/**
 * Helpers for readable schedule assertions.
 */
trait ScheduleTestTrait {

  /**
   * Returns the timestamp of a local time in Riga, e.g. "2026-12-07 08:00".
   */
  protected static function riga(string $time): int {
    return (new \DateTimeImmutable($time, new \DateTimeZone('Europe/Riga')))->getTimestamp();
  }

  /**
   * Returns the set as [start, end] pairs.
   *
   * @return array<int, array{int, int}>
   *   The pairs.
   */
  protected static function pairs(IntervalSet $set): array {
    return array_map(fn($interval) => [$interval->start, $interval->end], $set->toArray());
  }

}
