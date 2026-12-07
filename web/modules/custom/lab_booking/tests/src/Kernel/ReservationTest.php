<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Kernel;

use Drupal\lab_booking\Entity\Reservation;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Schedule\Interval;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the reservation entity: storage, validation and access.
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

  /**
   * Requesters see their own reservations, managers those of their labs.
   */
  public function testAccess(): void {
    $owner = $this->createUserWithRoles('student');
    $other = $this->createUserWithRoles('student');
    $manager = $this->createUserWithRoles('lab_manager');
    $foreign_manager = $this->createUserWithRoles('lab_manager');
    $admin = $this->createUser(['administer lab resources']);
    $resource = $this->createResource($this->createLab(['managers' => [$manager->id()]]));
    $reservation = $this->reserve($resource, $owner, '2026-12-08 10:00', '2026-12-08 12:00');

    $this->assertTrue($reservation->access('view', $owner));
    $this->assertFalse($reservation->access('update', $owner));
    $this->assertFalse($reservation->access('view', $other));
    $this->assertTrue($reservation->access('update', $manager));
    $this->assertFalse($reservation->access('view', $foreign_manager));
    $this->assertTrue($reservation->access('delete', $admin));

    $handler = $this->container->get('entity_type.manager')->getAccessControlHandler('lab_reservation');
    $this->assertTrue($handler->createAccess(NULL, $owner));
    $this->assertFalse($handler->createAccess(NULL, $this->createUser(['view lab resources'])));
  }

}
