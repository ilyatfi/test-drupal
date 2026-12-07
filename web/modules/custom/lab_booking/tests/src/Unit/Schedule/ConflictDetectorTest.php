<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Unit\Schedule;

use Drupal\lab_booking\Schedule\BookedInterval;
use Drupal\lab_booking\Schedule\ConflictDetector;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests conflict detection with buffers (algorithm A1).
 */
#[CoversClass(ConflictDetector::class)]
#[Group('lab_booking')]
class ConflictDetectorTest extends UnitTestCase {

  /**
   * Checks which bookings collide with the request [20, 30).
   *
   * @param int $buffer
   *   The buffer.
   * @param string[] $expected
   *   Keys of the colliding bookings.
   */
  #[DataProvider('bufferCases')]
  public function testCollisions(int $buffer, array $expected): void {
    $bookings = [
      'before' => new BookedInterval(new Interval(10, 20)),
      'same' => new BookedInterval(new Interval(20, 30)),
      'after' => new BookedInterval(new Interval(40, 50)),
    ];
    $collisions = ConflictDetector::collisions(new Interval(20, 30), $bookings, $buffer);
    $this->assertSame($expected, array_keys($collisions));
  }

  /**
   * Provides buffers and the bookings that collide with them.
   */
  public static function bufferCases(): array {
    return [
      // touching bookings do not collide
      'no buffer' => [0, ['same']],
      // the earlier booking now keeps the resource until 25
      'buffer 5' => [5, ['before', 'same']],
      // the request keeps it until 40, exactly when the later one starts
      'buffer 10' => [10, ['before', 'same']],
      'buffer 11' => [11, ['before', 'same', 'after']],
    ];
  }

}
