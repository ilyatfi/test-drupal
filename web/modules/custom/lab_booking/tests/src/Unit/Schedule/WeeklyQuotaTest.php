<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Unit\Schedule;

use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Schedule\WeeklyQuota;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests counting booked time per calendar week (algorithm A7).
 */
#[CoversClass(WeeklyQuota::class)]
#[Group('lab_booking')]
class WeeklyQuotaTest extends UnitTestCase {

  use ScheduleTestTrait;

  /**
   * A booking from Sunday night to Monday morning touches two ISO weeks.
   */
  public function testWeeksAcrossSundayMidnight(): void {
    $booking = new Interval(self::riga('2026-12-13 22:00'), self::riga('2026-12-14 02:00'));
    $weeks = WeeklyQuota::weeks($booking, new \DateTimeZone('Europe/Riga'));

    // on a Sunday "monday this week" must go back, not forward
    $this->assertSame(['2026-W50', '2026-W51'], array_keys($weeks));
    $this->assertEquals(new Interval(self::riga('2026-12-07 00:00'), self::riga('2026-12-14 00:00')), $weeks['2026-W50']);
    $this->assertSame(2 * 3600, WeeklyQuota::used($weeks['2026-W50'], [$booking]));
    $this->assertSame(2 * 3600, WeeklyQuota::used($weeks['2026-W51'], [$booking]));
  }

  /**
   * Only the parts inside the week count.
   */
  public function testUsed(): void {
    $week = new Interval(self::riga('2026-12-07 00:00'), self::riga('2026-12-14 00:00'));
    $bookings = [
      new Interval(self::riga('2026-12-06 10:00'), self::riga('2026-12-06 12:00')),
      new Interval(self::riga('2026-12-07 10:00'), self::riga('2026-12-07 13:00')),
      new Interval(self::riga('2026-12-09 08:00'), self::riga('2026-12-09 09:30')),
    ];
    $this->assertSame((int) (4.5 * 3600), WeeklyQuota::used($week, $bookings));
  }

  /**
   * The week in which the clock moves forward has 167 hours.
   */
  public function testDaylightSavingWeek(): void {
    $weeks = WeeklyQuota::weeks(new Interval(self::riga('2026-03-28 10:00'), self::riga('2026-03-28 11:00')), new \DateTimeZone('Europe/Riga'));
    $this->assertSame(167 * 3600, $weeks['2026-W13']->duration());
  }

}
