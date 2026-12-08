<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Unit\Schedule;

use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Schedule\OpeningHours;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests expanding the weekly opening hours into intervals.
 */
#[CoversClass(OpeningHours::class)]
#[Group('lab_booking')]
class OpeningHoursTest extends UnitTestCase {

  use ScheduleTestTrait;

  /**
   * Returns opening hours with the same times every day.
   */
  protected static function daily(string $open, string $close): OpeningHours {
    return new OpeningHours(array_fill(0, 7, ['open' => $open, 'close' => $close]), new \DateTimeZone('Europe/Riga'));
  }

  /**
   * The default week: shorter Friday and Saturday, closed on Sunday.
   */
  public function testDefaultWeek(): void {
    $week = [
      ...array_fill(0, 4, ['open' => '08:00', 'close' => '20:00']),
      ['open' => '08:00', 'close' => '18:00'],
      ['open' => '10:00', 'close' => '16:00'],
      ['open' => '', 'close' => ''],
    ];
    $hours = new OpeningHours($week, new \DateTimeZone('Europe/Riga'));
    $periods = $hours->between(new Interval(self::riga('2026-12-07 00:00'), self::riga('2026-12-14 00:00')));

    $this->assertCount(6, $periods);
    $this->assertSame((4 * 12 + 10 + 6) * 3600, $periods->duration());
    $this->assertSame([self::riga('2026-12-12 10:00'), self::riga('2026-12-12 16:00')], self::pairs($periods)[5]);
  }

  /**
   * The result is clipped to the range.
   */
  public function testClipsToRange(): void {
    $range = new Interval(self::riga('2026-12-07 10:00'), self::riga('2026-12-08 09:00'));
    $this->assertSame([
      [self::riga('2026-12-07 10:00'), self::riga('2026-12-07 20:00')],
      [self::riga('2026-12-08 08:00'), self::riga('2026-12-08 09:00')],
    ], self::pairs(self::daily('08:00', '20:00')->between($range)));
  }

  /**
   * On daylight saving days the hours stay the same on the clock.
   */
  public function testDaylightSavingTime(): void {
    $hours = self::daily('08:00', '20:00');
    // Latvia moves the clock forward on 29.03.2026 and back on 25.10.2026
    foreach (['2026-03-29', '2026-10-25'] as $day) {
      $periods = $hours->between(new Interval(self::riga("$day 00:00"), self::riga("$day 23:59")));
      $this->assertSame([[self::riga("$day 08:00"), self::riga("$day 20:00")]], self::pairs($periods));
    }
  }

  /**
   * Open days are keyed by ISO day number; a day without both times is closed.
   */
  public function testOpenDays(): void {
    $week = [
      ['open' => '09:00', 'close' => '17:00'],
      ['open' => '09:00', 'close' => ''],
      ...array_fill(0, 4, ['open' => '', 'close' => '']),
      ['open' => '10:00', 'close' => '14:00'],
    ];
    $this->assertSame([
      1 => ['open' => '09:00', 'close' => '17:00'],
      7 => ['open' => '10:00', 'close' => '14:00'],
    ], (new OpeningHours($week, new \DateTimeZone('Europe/Riga')))->openDays());
  }

  /**
   * The span runs from the earliest opening to the latest closing.
   */
  public function testSpan(): void {
    $week = [
      ['open' => '09:00', 'close' => '17:00'],
      ['open' => '08:00', 'close' => '16:00'],
      ...array_fill(0, 5, ['open' => '', 'close' => '']),
    ];
    $this->assertSame(['08:00', '17:00'], (new OpeningHours($week, new \DateTimeZone('Europe/Riga')))->span());
    $this->assertNull(self::daily('', '')->span());
  }

  /**
   * Closing at "24:00" ends at the next midnight, giving 23 h and 25 h days.
   */
  public function testMidnightClosing(): void {
    $hours = self::daily('00:00', '24:00');
    $spring = $hours->between(new Interval(self::riga('2026-03-29 00:00'), self::riga('2026-03-30 00:00')));
    $autumn = $hours->between(new Interval(self::riga('2026-10-25 00:00'), self::riga('2026-10-26 00:00')));
    $this->assertSame(23 * 3600, $spring->duration());
    $this->assertSame(25 * 3600, $autumn->duration());
  }

}
