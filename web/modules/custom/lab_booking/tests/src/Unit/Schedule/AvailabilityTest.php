<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Unit\Schedule;

use Drupal\lab_booking\Schedule\Availability;
use Drupal\lab_booking\Schedule\BookedInterval;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Schedule\IntervalSet;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the search for free periods (algorithm A3).
 */
#[CoversClass(Availability::class)]
#[Group('lab_booking')]
class AvailabilityTest extends UnitTestCase {

  use ScheduleTestTrait;

  /**
   * One unit: blackouts, bookings with buffer and short gaps are left out.
   */
  public function testSingleUnit(): void {
    $free = Availability::free(
      new IntervalSet(new Interval(0, 100)),
      new IntervalSet(new Interval(40, 50)),
      [new BookedInterval(new Interval(10, 20))],
      units: 1,
      buffer: 5,
      min_duration: 10,
    );
    // [5, 25) is blocked: 5 before the booking for the new booking's own
    // buffer, 5 after it for the booking's buffer; [0, 5) is too short
    $this->assertSame([[25, 40], [50, 100]], self::pairs($free));
  }

  /**
   * A pool is only blocked where too few units are left.
   */
  public function testPool(): void {
    $open = new IntervalSet(new Interval(0, 100));
    $bookings = [
      new BookedInterval(new Interval(10, 30)),
      new BookedInterval(new Interval(20, 40)),
    ];
    $one = Availability::free($open, new IntervalSet(), $bookings, units: 2, buffer: 0, min_duration: 1);
    $two = Availability::free($open, new IntervalSet(), $bookings, units: 2, buffer: 0, min_duration: 1, needed: 2);
    $this->assertSame([[0, 20], [30, 100]], self::pairs($one));
    $this->assertSame([[0, 10], [40, 100]], self::pairs($two));
  }

}
