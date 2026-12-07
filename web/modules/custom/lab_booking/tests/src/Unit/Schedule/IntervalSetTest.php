<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Unit\Schedule;

use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Schedule\IntervalSet;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the sorted, merged set of intervals.
 */
#[CoversClass(IntervalSet::class)]
#[Group('lab_booking')]
class IntervalSetTest extends UnitTestCase {

  use ScheduleTestTrait;

  /**
   * Builds a set from [start, end] pairs.
   */
  protected static function set(array ...$pairs): IntervalSet {
    return new IntervalSet(...array_map(fn(array $pair) => new Interval(...$pair), $pairs));
  }

  /**
   * Overlapping and touching intervals are merged, and the result is sorted.
   */
  public function testMergesAndSorts(): void {
    $set = self::set([30, 40], [10, 20], [20, 25], [35, 50]);
    $this->assertSame([[10, 25], [30, 50]], self::pairs($set));
    $this->assertCount(2, $set);
    $this->assertSame(35, $set->duration());
  }

  /**
   * Subtraction cuts holes, trims edges and drops what is fully covered.
   */
  public function testSubtract(): void {
    $open = self::set([0, 100], [200, 300]);
    $cuts = self::set([-10, 5], [10, 20], [50, 60], [90, 210], [250, 260]);
    $this->assertSame([[5, 10], [20, 50], [60, 90], [210, 250], [260, 300]], self::pairs($open->subtract($cuts)));
    $this->assertSame([], self::pairs($open->subtract(self::set([0, 300]))));
    $this->assertSame(self::pairs($open), self::pairs($open->subtract(new IntervalSet())));
  }

  /**
   * Checks clipping, covering and the minimum duration filter.
   */
  public function testClipCoversAndMinDuration(): void {
    $set = self::set([0, 10], [20, 50], [60, 65]);
    $this->assertSame([[5, 10], [20, 30]], self::pairs($set->clip(new Interval(5, 30))));
    $this->assertTrue($set->covers(new Interval(25, 50)));
    // the gap between two intervals is not covered
    $this->assertFalse($set->covers(new Interval(5, 25)));
    $this->assertSame([[0, 10], [20, 50]], self::pairs($set->withMinDuration(10)));
  }

}
