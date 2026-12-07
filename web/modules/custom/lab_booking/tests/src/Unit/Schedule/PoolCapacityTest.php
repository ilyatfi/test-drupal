<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Unit\Schedule;

use Drupal\lab_booking\Schedule\BookedInterval;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Schedule\PoolCapacity;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the sweep line over the units of a pool (algorithm A2).
 */
#[CoversClass(PoolCapacity::class)]
#[Group('lab_booking')]
class PoolCapacityTest extends UnitTestCase {

  use ScheduleTestTrait;

  /**
   * Returns bookings of 1, 2 and 1 units that overlap in pairs.
   *
   * @return \Drupal\lab_booking\Schedule\BookedInterval[]
   *   The bookings.
   */
  protected static function bookings(): array {
    return [
      new BookedInterval(new Interval(0, 10), 1),
      new BookedInterval(new Interval(5, 15), 2),
      new BookedInterval(new Interval(10, 20), 1),
    ];
  }

  /**
   * The peak counts units, not bookings, and only inside the window.
   */
  public function testPeak(): void {
    $this->assertSame(3, PoolCapacity::peak(new Interval(0, 20), self::bookings()));
    $this->assertSame(1, PoolCapacity::peak(new Interval(15, 20), self::bookings()));
    $this->assertSame(0, PoolCapacity::peak(new Interval(20, 30), self::bookings()));
  }

  /**
   * Units given back at a moment can be taken again at the same moment.
   */
  public function testTouchingBookingsDoNotAddUp(): void {
    $bookings = [
      new BookedInterval(new Interval(10, 20), 2),
      new BookedInterval(new Interval(0, 10), 2),
    ];
    $this->assertSame(2, PoolCapacity::peak(new Interval(0, 20), $bookings));
  }

  /**
   * Returns the periods with more units in use than the limit.
   */
  public function testSaturated(): void {
    $this->assertSame([[5, 15]], self::pairs(PoolCapacity::saturated(self::bookings(), 2)));
    $this->assertSame([[0, 20]], self::pairs(PoolCapacity::saturated(self::bookings(), 0)));
    $this->assertSame([], self::pairs(PoolCapacity::saturated(self::bookings(), 3)));
  }

}
