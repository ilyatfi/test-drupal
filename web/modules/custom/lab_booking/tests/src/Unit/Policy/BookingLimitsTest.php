<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Unit\Policy;

use Drupal\lab_booking\Policy\BookingLimits;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests merging the limits of several roles.
 */
#[CoversClass(BookingLimits::class)]
#[Group('lab_booking')]
class BookingLimitsTest extends UnitTestCase {

  /**
   * Without any policy there are no limits to merge.
   */
  public function testNothingToMerge(): void {
    $this->assertNull(BookingLimits::mostGenerous());
  }

  /**
   * Each limit is taken from the role that is most generous in it.
   */
  public function testMostGenerous(): void {
    $student = new BookingLimits(14, 2, 4, 10, 2, FALSE);
    $other = new BookingLimits(7, 4, 6, 5, 0, FALSE);
    $researcher = new BookingLimits(90, 1, 8, 30, 1, TRUE);

    $this->assertEquals(new BookingLimits(14, 2, 6, 10, 0, FALSE), BookingLimits::mostGenerous($student, $other));
    $this->assertEquals($researcher, BookingLimits::mostGenerous($student, $researcher));
    $this->assertEquals($student, BookingLimits::mostGenerous($student));
  }

}
