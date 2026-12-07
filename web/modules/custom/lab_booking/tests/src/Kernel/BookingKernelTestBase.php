<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Kernel;

use Drupal\Core\Session\AccountInterface;
use Drupal\lab_booking\Entity\Policy;
use Drupal\lab_booking\Entity\Reservation;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_core\Entity\LabResourceInterface;
use Drupal\Tests\lab_booking\Unit\Schedule\ScheduleTestTrait;
use Drupal\Tests\lab_core\Kernel\LabKernelTestBase;

/**
 * Base class for kernel tests of reservations.
 *
 * The site runs in Riga time and "now" is frozen at Monday 07.12.2026 09:00,
 * so every date in the tests is fixed. The three booking roles get the
 * policies agreed for the project.
 */
abstract class BookingKernelTestBase extends LabKernelTestBase {

  use ScheduleTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['lab_booking'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('lab_reservation');
    $this->installEntitySchema('lab_certification');
    $this->installSchema('lab_booking', ['lab_audit_log']);
    $this->config('system.date')->set('timezone.default', 'Europe/Riga')->save();
    // the rules read "now" from the request time
    $this->container->get('request_stack')->getCurrentRequest()->server->set('REQUEST_TIME', self::riga('2026-12-07 09:00'));

    $this->createRole(['book lab resources'], 'student');
    $this->createRole(['book lab resources'], 'researcher');
    $this->createRole(['book lab resources', 'manage own lab resources'], 'lab_manager');
    $limits = [
      'student' => [14, 2, 4, 10, 2, FALSE],
      'researcher' => [90, 1, 8, 30, 1, TRUE],
      'lab_manager' => [14, 2, 4, 10, 2, FALSE],
    ];
    foreach ($limits as $role => [$days, $notice, $longest, $weekly, $cancel, $auto]) {
      Policy::create([
        'id' => $role,
        'label' => $role,
        'max_advance_days' => $days,
        'min_notice_hours' => $notice,
        'max_duration_hours' => $longest,
        'weekly_hours' => $weekly,
        'cancel_hours' => $cancel,
        'auto_approve' => $auto,
      ])->save();
    }
  }

  /**
   * Creates a user with the given roles.
   */
  protected function createUserWithRoles(string ...$roles): AccountInterface {
    return $this->createUser([], NULL, FALSE, ['roles' => $roles]);
  }

  /**
   * Creates and saves an approved reservation; times are local Riga times.
   */
  protected function reserve(LabResourceInterface $resource, AccountInterface $account, string $start, string $end, array $values = []): ReservationInterface {
    $reservation = Reservation::create($values + [
      'resource' => $resource->id(),
      'uid' => $account->id(),
      'start' => self::riga($start),
      'end' => self::riga($end),
      'purpose' => $this->randomMachineName(),
      'status' => ReservationInterface::APPROVED,
    ]);
    $reservation->save();
    return $reservation;
  }

}
