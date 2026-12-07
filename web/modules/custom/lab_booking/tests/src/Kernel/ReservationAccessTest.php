<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Kernel;

use Drupal\lab_booking\Entity\ReservationInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests who may see, change, cancel, approve and reject reservations, when.
 *
 * "Now" is Monday 07.12.2026 09:00; students may change and cancel until
 * 2 hours before the start.
 */
#[Group('lab_booking')]
#[RunTestsInSeparateProcesses]
class ReservationAccessTest extends BookingKernelTestBase {

  /**
   * Checks the expected answers, keyed "operation:user".
   *
   * @param \Drupal\lab_booking\Entity\ReservationInterface $reservation
   *   The reservation.
   * @param array<string, \Drupal\Core\Session\AccountInterface> $users
   *   The users by name.
   * @param array<string, bool> $expected
   *   The expected access by "operation:user".
   */
  protected function assertAccess(ReservationInterface $reservation, array $users, array $expected): void {
    foreach ($expected as $key => $allowed) {
      [$operation, $user] = explode(':', $key);
      $this->assertSame($allowed, $reservation->access($operation, $users[$user]), "$key on {$reservation->label()}");
    }
  }

  /**
   * Each operation follows the role, the status and the clock.
   */
  public function testOperations(): void {
    $users = [
      'owner' => $this->createUserWithRoles('student'),
      'other' => $this->createUserWithRoles('student'),
      'manager' => $this->createUserWithRoles('lab_manager'),
      'foreign' => $this->createUserWithRoles('lab_manager'),
      'admin' => $this->createUser(['administer lab resources']),
    ];
    $room = $this->createResource($this->createLab(['managers' => [$users['manager']->id()]]));
    $owner = $users['owner'];
    $pending = ['status' => ReservationInterface::PENDING];

    $tomorrow = $this->reserve($room, $owner, '2026-12-08 10:00', '2026-12-08 12:00', ['purpose' => 'tomorrow']);
    $this->assertAccess($tomorrow, $users, [
      'view:owner' => TRUE,
      'view:other' => FALSE,
      'view:manager' => TRUE,
      'view:foreign' => FALSE,
      'view:admin' => TRUE,
      'update:owner' => TRUE,
      'update:manager' => FALSE,
      'update:admin' => FALSE,
      'cancel:owner' => TRUE,
      'cancel:other' => FALSE,
      'cancel:manager' => TRUE,
      'cancel:foreign' => FALSE,
      'approve:manager' => FALSE,
      'reject:manager' => FALSE,
      'delete:admin' => FALSE,
    ]);

    // the owner's deadline (08:30) has passed, the start (10:30) has not
    $soon = $this->reserve($room, $owner, '2026-12-07 10:30', '2026-12-07 12:00', $pending + ['purpose' => 'soon']);
    $this->assertAccess($soon, $users, [
      'update:owner' => FALSE,
      'cancel:owner' => FALSE,
      'cancel:manager' => TRUE,
      'approve:manager' => TRUE,
      'approve:foreign' => FALSE,
      'approve:admin' => TRUE,
      'reject:manager' => TRUE,
      'reject:other' => FALSE,
    ]);

    $running = $this->reserve($room, $owner, '2026-12-07 08:00', '2026-12-07 10:00', ['purpose' => 'running']);
    $this->assertAccess($running, $users, ['cancel:manager' => TRUE, 'cancel:owner' => FALSE]);

    // a request whose start has passed can only be rejected
    $missed = $this->reserve($room, $owner, '2026-12-07 07:00', '2026-12-07 08:30', $pending + ['purpose' => 'missed']);
    $this->assertAccess($missed, $users, [
      'approve:manager' => FALSE,
      'reject:manager' => TRUE,
      'cancel:manager' => FALSE,
    ]);

    $cancelled = $this->reserve($room, $owner, '2026-12-09 10:00', '2026-12-09 12:00', [
      'status' => ReservationInterface::CANCELLED,
      'purpose' => 'cancelled',
    ]);
    $this->assertAccess($cancelled, $users, [
      'view:owner' => TRUE,
      'update:owner' => FALSE,
      'cancel:owner' => FALSE,
      'cancel:manager' => FALSE,
    ]);

    // a manager is exempt in the own lab, so the deadline is the start
    $own = $this->reserve($room, $users['manager'], '2026-12-07 09:30', '2026-12-07 10:00', ['purpose' => 'own']);
    $this->assertAccess($own, $users, ['update:manager' => TRUE]);
  }

  /**
   * Booking needs the permission; a booked resource cannot be deleted.
   */
  public function testCreateAndResourceDelete(): void {
    $student = $this->createUserWithRoles('student');
    $handler = $this->container->get('entity_type.manager')->getAccessControlHandler('lab_reservation');
    $this->assertTrue($handler->createAccess(NULL, $student));
    $this->assertFalse($handler->createAccess(NULL, $this->createUser(['view lab resources'])));

    $admin = $this->createUser(['administer lab resources']);
    $lab = $this->createLab();
    $booked = $this->createResource($lab);
    $free = $this->createResource($lab);
    $this->reserve($booked, $student, '2026-12-08 10:00', '2026-12-08 12:00', ['status' => ReservationInterface::CANCELLED]);
    $this->assertFalse($booked->access('delete', $admin));
    $this->assertTrue($free->access('delete', $admin));
  }

}
