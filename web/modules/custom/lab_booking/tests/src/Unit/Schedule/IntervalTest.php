<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Unit\Schedule;

use Drupal\lab_booking\Schedule\Interval;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the half-open interval.
 */
#[CoversClass(Interval::class)]
#[Group('lab_booking')]
class IntervalTest extends UnitTestCase {

  /**
   * An interval must end after it starts.
   */
  public function testRejectsEmptyInterval(): void {
    $this->expectException(\InvalidArgumentException::class);
    new Interval(10, 10);
  }

  /**
   * Checks overlap, including intervals that only touch.
   */
  #[DataProvider('overlapCases')]
  public function testOverlaps(int $start, int $end, bool $expected): void {
    $interval = new Interval(10, 20);
    $other = new Interval($start, $end);
    $this->assertSame($expected, $interval->overlaps($other));
    $this->assertSame($expected, $other->overlaps($interval));
  }

  /**
   * Provides intervals compared with [10, 20).
   */
  public static function overlapCases(): array {
    return [
      'before' => [0, 5, FALSE],
      'touches start' => [0, 10, FALSE],
      'crosses start' => [5, 15, TRUE],
      'inside' => [12, 18, TRUE],
      'same' => [10, 20, TRUE],
      'around' => [0, 30, TRUE],
      'crosses end' => [15, 25, TRUE],
      'touches end' => [20, 30, FALSE],
    ];
  }

  /**
   * Checks containment, intersection, widening and duration.
   */
  public function testOperations(): void {
    $interval = new Interval(10, 20);
    $this->assertSame(10, $interval->duration());
    $this->assertTrue($interval->contains(new Interval(10, 20)));
    $this->assertTrue($interval->contains(new Interval(12, 18)));
    $this->assertFalse($interval->contains(new Interval(5, 15)));
    $this->assertEquals(new Interval(15, 20), $interval->intersect(new Interval(15, 30)));
    $this->assertNull($interval->intersect(new Interval(20, 30)));
    $this->assertEquals(new Interval(5, 23), $interval->widen(5, 3));
  }

}
