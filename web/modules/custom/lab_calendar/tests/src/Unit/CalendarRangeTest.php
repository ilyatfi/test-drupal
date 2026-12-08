<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_calendar\Unit;

use Drupal\lab_calendar\CalendarRange;
use Drupal\Tests\lab_booking\Unit\Schedule\ScheduleTestTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests reading the range of days a calendar view asks events for.
 */
#[CoversClass(CalendarRange::class)]
#[Group('lab_calendar')]
class CalendarRangeTest extends UnitTestCase {

  use ScheduleTestTrait;

  /**
   * A valid range becomes whole local days.
   */
  #[DataProvider('validRanges')]
  public function testValid(string $start, string $end, string $first, string $last): void {
    $range = CalendarRange::parse($start, $end, new \DateTimeZone('Europe/Riga'));
    $this->assertSame([self::riga($first), self::riga($last)], [$range?->start, $range?->end]);
  }

  /**
   * Provides valid ranges and the local midnights they stand for.
   */
  public static function validRanges(): array {
    return [
      'week view' => ['2026-12-07T00:00:00', '2026-12-14T00:00:00', '2026-12-07 00:00', '2026-12-14 00:00'],
      'offset ignored' => [
        '2026-12-07T00:00:00+02:00',
        '2026-12-08T00:00:00+02:00',
        '2026-12-07 00:00',
        '2026-12-08 00:00',
      ],
      'month view, six weeks' => ['2026-11-30', '2027-01-11', '2026-11-30 00:00', '2027-01-11 00:00'],
      // the clock goes back on 25.10.2026, so these 42 days have 1009 hours
      'six weeks over a clock change' => ['2026-10-05', '2026-11-16', '2026-10-05 00:00', '2026-11-16 00:00'],
    ];
  }

  /**
   * An invalid range is refused.
   */
  #[DataProvider('invalidRanges')]
  public function testInvalid(string $start, string $end): void {
    $this->assertNull(CalendarRange::parse($start, $end, new \DateTimeZone('Europe/Riga')));
  }

  /**
   * Provides invalid ranges.
   */
  public static function invalidRanges(): array {
    return [
      'missing' => ['', ''],
      'not a date' => ['monday', '2026-12-14'],
      'no such day' => ['2026-02-31', '2026-03-07'],
      'end before start' => ['2026-12-14', '2026-12-07'],
      'empty' => ['2026-12-07', '2026-12-07'],
      'longer than six weeks' => ['2026-11-30', '2027-01-12'],
    ];
  }

}
