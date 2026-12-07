<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Kernel;

use Drupal\lab_booking\Entity\Reservation;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Schedule\Interval;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the reservation entity: storage and validation.
 *
 * Access is tested in ReservationAccessTest.
 */
#[Group('lab_booking')]
#[RunTestsInSeparateProcesses]
class ReservationTest extends BookingKernelTestBase {

  /**
   * A reservation is stored and read back with its interval and status.
   */
  public function testStorage(): void {
    $resource = $this->createResource($this->createLab());
    $saved = Reservation::create([
      'resource' => $resource->id(),
      'uid' => $this->createUserWithRoles('student')->id(),
      'start' => self::riga('2026-12-08 10:00'),
      'end' => self::riga('2026-12-08 12:00'),
      'purpose' => 'Lab work',
    ]);
    $saved->save();

    $reservation = Reservation::load($saved->id());
    $this->assertEquals(new Interval(self::riga('2026-12-08 10:00'), self::riga('2026-12-08 12:00')), $reservation->getInterval());
    // a new reservation waits for approval unless told otherwise
    $this->assertSame(ReservationInterface::PENDING, $reservation->getStatus());
    $this->assertTrue($reservation->isActive());
    $this->assertSame(1, $reservation->getQuantity());
    $this->assertEquals($resource->getLab()->id(), $reservation->getLab()->id());

    $reservation->set('status', ReservationInterface::CANCELLED);
    $this->assertFalse($reservation->isActive());
  }

  /**
   * The end must come after the start.
   */
  public function testIntervalConstraint(): void {
    $reservation = Reservation::create([
      'resource' => $this->createResource($this->createLab())->id(),
      'uid' => $this->createUserWithRoles('student')->id(),
      'start' => self::riga('2026-12-08 10:00'),
      'end' => self::riga('2026-12-08 10:00'),
      'purpose' => 'Lab work',
    ]);
    $violations = $reservation->validate();
    $this->assertCount(1, $violations);
    $this->assertSame('end', $violations[0]->getPropertyPath());
  }

}
