<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Kernel;

use Drupal\Core\Session\AccountInterface;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationValidator;
use Drupal\lab_core\Entity\Blackout;
use Drupal\lab_core\Entity\Certification;
use Drupal\lab_core\Entity\EquipmentType;
use Drupal\lab_core\Entity\LabResourceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the booking rules together, as the booking form will use them.
 *
 * "Now" is Monday 07.12.2026 09:00; the default opening hours are Monday to
 * Thursday 08–20, Friday 08–18, Saturday 10–16, closed on Sunday.
 */
#[Group('lab_booking')]
#[RunTestsInSeparateProcesses]
class ReservationValidatorTest extends BookingKernelTestBase {

  /**
   * The validator under test.
   */
  protected ReservationValidator $validator;

  /**
   * A student.
   */
  protected AccountInterface $student;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->validator = $this->container->get(ReservationValidator::class);
    $this->student = $this->createUserWithRoles('student');
  }

  /**
   * Validates a request and returns the messages keyed by short rule ID.
   *
   * @return array<string, string[]>
   *   The messages of the broken rules.
   */
  protected function check(LabResourceInterface $resource, AccountInterface $account, string $start, string $end, int $quantity = 1, ?int $participants = NULL, ?int $id = NULL): array {
    $interval = new Interval(self::riga($start), self::riga($end));
    $result = [];
    foreach ($this->validator->validate(new ReservationRequest($resource, $account, $interval, $quantity, $participants, $id)) as $rule => $messages) {
      $result[substr($rule, strlen('lab_booking.rule.'))] = array_map('strval', $messages);
    }
    return $result;
  }

  /**
   * Returns the short IDs of the broken rules.
   *
   * @return string[]
   *   The rule IDs in the order the rules ran.
   */
  protected function broken(mixed ...$args): array {
    return array_keys($this->check(...$args));
  }

  /**
   * A normal request passes, and the rules run in priority order.
   */
  public function testValidRequestAndOrder(): void {
    $room = $this->createResource($this->createLab());
    $this->assertSame([], $this->check($room, $this->student, '2026-12-08 10:00', '2026-12-08 12:00'));
    $this->assertSame([], $this->check($room, $this->createUserWithRoles('researcher'), '2026-12-08 10:00', '2026-12-08 12:00'));

    // out of service, too short, in the past and on a Sunday
    $broken = $this->createResource($this->createLab(), ['service_status' => LabResourceInterface::MAINTENANCE]);
    $this->assertSame(['bookable', 'duration', 'lead_time', 'opening_hours'], $this->broken($broken, $this->student, '2026-12-06 10:00', '2026-12-06 10:15'));
  }

  /**
   * Resources out of service or in hidden labs, and users without a policy.
   */
  public function testBookableAndPolicy(): void {
    $times = ['2026-12-08 10:00', '2026-12-08 12:00'];
    $retired = $this->createResource($this->createLab(), ['service_status' => LabResourceInterface::RETIRED]);
    $hidden = $this->createResource($this->createLab(['status' => FALSE]));
    $this->assertSame(['bookable'], $this->broken($retired, $this->student, ...$times));
    $this->assertSame(['bookable'], $this->broken($hidden, $this->student, ...$times));

    $room = $this->createResource($this->createLab());
    $this->assertSame(
      ['policy' => ['None of your roles has a booking policy, so you cannot book.']],
      $this->check($room, $this->createUser(['book lab resources']), ...$times),
    );
    // administrators need no policy
    $this->assertSame([], $this->check($room, $this->createUser(['administer lab resources']), ...$times));
  }

  /**
   * Length limits of the resource apply to all, of the policy to non-exempt.
   */
  public function testDuration(): void {
    $manager = $this->createUserWithRoles('lab_manager');
    $room = $this->createResource($this->createLab(['managers' => [$manager->id()]]), ['max_duration' => 480]);
    $this->assertSame(['duration'], $this->broken($room, $this->student, '2026-12-08 10:00', '2026-12-08 10:20'));
    $this->assertSame(
      ['duration' => ['You can book at most 4 hours at a time.']],
      $this->check($room, $this->student, '2026-12-08 10:00', '2026-12-08 15:00'),
    );
    $this->assertSame([], $this->check($room, $this->createUserWithRoles('researcher'), '2026-12-08 10:00', '2026-12-08 15:00'));
    $this->assertSame([], $this->check($room, $manager, '2026-12-08 10:00', '2026-12-08 15:00'));
    // 9 hours is over the resource's own limit of 8, even for the manager
    $this->assertSame(['duration'], $this->broken($room, $manager, '2026-12-08 10:00', '2026-12-08 19:00'));
  }

  /**
   * Units of a pool and seats of a room.
   */
  public function testCapacity(): void {
    $lab = $this->createLab();
    $pool = $this->createResource($lab, [
      'type' => LabResourceInterface::EQUIPMENT,
      'name' => 'Microscope',
      'quantity' => 3,
    ]);
    $room = $this->createResource($lab, ['capacity' => 10]);
    $this->assertSame(
      ['capacity' => ['<em class="placeholder">Microscope</em> has only 3 units.']],
      $this->check($pool, $this->student, '2026-12-08 10:00', '2026-12-08 12:00', 4),
    );
    $this->assertSame(['capacity'], $this->broken($room, $this->student, '2026-12-08 10:00', '2026-12-08 12:00', 1, 12));
    $this->assertSame([], $this->check($room, $this->student, '2026-12-08 10:00', '2026-12-08 12:00', 1, 10));
  }

  /**
   * Nobody books the past; notice and booking ahead depend on the policy.
   */
  public function testLeadTime(): void {
    $room = $this->createResource($this->createLab());
    $researcher = $this->createUserWithRoles('researcher');
    $past = ['lead_time' => ['The reservation cannot start in the past.']];
    $this->assertSame($past, $this->check($room, $this->student, '2026-12-07 08:00', '2026-12-07 10:00'));
    $this->assertSame($past, $this->check($room, $this->createUser(['administer lab resources']), '2026-12-07 08:00', '2026-12-07 10:00'));

    $this->assertSame(
      ['lead_time' => ['Book at least 2 hours before the start.']],
      $this->check($room, $this->student, '2026-12-07 10:00', '2026-12-07 11:00'),
    );
    $this->assertSame([], $this->check($room, $researcher, '2026-12-07 10:00', '2026-12-07 11:00'));

    $this->assertSame(
      ['lead_time' => ['You can book at most 14 days ahead.']],
      $this->check($room, $this->student, '2026-12-22 10:00', '2026-12-22 12:00'),
    );
    $this->assertSame([], $this->check($room, $researcher, '2026-12-22 10:00', '2026-12-22 12:00'));
  }

  /**
   * The reservation must lie completely inside the opening hours.
   */
  public function testOpeningHours(): void {
    $room = $this->createResource($this->createLab());
    $this->assertSame(['opening_hours'], $this->broken($room, $this->student, '2026-12-13 10:00', '2026-12-13 12:00'));
    $this->assertSame(['opening_hours'], $this->broken($room, $this->student, '2026-12-08 19:00', '2026-12-08 21:00'));
    $this->assertSame([], $this->check($room, $this->student, '2026-12-08 18:00', '2026-12-08 20:00'));
    $this->assertSame([], $this->check($room, $this->student, '2026-12-12 10:00', '2026-12-12 12:00'));
  }

  /**
   * A certification must be valid on the day of the reservation, for everyone.
   */
  public function testCertification(): void {
    EquipmentType::create(['id' => 'laser', 'label' => 'Laser', 'requires_certification' => TRUE])->save();
    $laser = $this->createResource($this->createLab(), [
      'type' => LabResourceInterface::EQUIPMENT,
      'equipment_type' => 'laser',
    ]);
    $times = ['2026-12-08 10:00', '2026-12-08 12:00'];
    $this->assertSame(['certification'], $this->broken($laser, $this->student, ...$times));
    $this->assertSame(['certification'], $this->broken($laser, $this->createUser(['administer lab resources']), ...$times));

    $certify = fn(AccountInterface $account, ?string $until) => Certification::create([
      'user' => $account->id(),
      'equipment_type' => 'laser',
      'valid_until' => $until,
    ])->save();
    $certify($this->student, '2026-12-07');
    $this->assertSame(['certification'], $this->broken($laser, $this->student, ...$times));
    $certify($this->student, '2026-12-08');
    $this->assertSame([], $this->check($laser, $this->student, ...$times));

    $other = $this->createUserWithRoles('student');
    $certify($other, NULL);
    $this->assertSame([], $this->check($laser, $other, ...$times));
  }

  /**
   * Bookings with a buffer, statuses, the reservation itself and blackouts.
   */
  public function testConflict(): void {
    $lab = $this->createLab();
    $room = $this->createResource($lab, ['buffer' => 15]);
    $other = $this->createUserWithRoles('student');
    $booking = $this->reserve($room, $other, '2026-12-08 10:00', '2026-12-08 12:00');
    $this->reserve($room, $other, '2026-12-08 14:00', '2026-12-08 15:00', ['status' => ReservationInterface::PENDING]);
    $this->reserve($room, $other, '2026-12-08 16:00', '2026-12-08 17:00', ['status' => ReservationInterface::REJECTED]);

    $this->assertSame(['conflict'], $this->broken($room, $this->student, '2026-12-08 11:00', '2026-12-08 12:00'));
    // the room is kept free for 15 minutes after a booking, and before one
    $this->assertSame(['conflict'], $this->broken($room, $this->student, '2026-12-08 12:00', '2026-12-08 13:00'));
    $this->assertSame([], $this->check($room, $this->student, '2026-12-08 12:15', '2026-12-08 13:00'));
    $this->assertSame(['conflict'], $this->broken($room, $this->student, '2026-12-08 09:00', '2026-12-08 10:00'));
    $this->assertSame([], $this->check($room, $this->student, '2026-12-08 09:00', '2026-12-08 09:45'));
    // pending reservations block the time, rejected ones do not
    $this->assertSame(['conflict'], $this->broken($room, $this->student, '2026-12-08 14:30', '2026-12-08 15:00'));
    $this->assertSame([], $this->check($room, $this->student, '2026-12-08 16:00', '2026-12-08 17:00'));
    // a reservation being changed does not collide with itself
    $this->assertSame([], $this->check($room, $other, '2026-12-08 10:00', '2026-12-08 12:00', 1, NULL, (int) $booking->id()));

    Blackout::create([
      'reason' => 'Open day',
      'lab' => $lab->id(),
      'start' => self::riga('2026-12-09 08:00'),
      'end' => self::riga('2026-12-09 12:00'),
    ])->save();
    $this->assertSame(['conflict'], $this->broken($room, $this->student, '2026-12-09 11:00', '2026-12-09 13:00'));
  }

  /**
   * A pool is taken only when too few units are left.
   */
  public function testPoolConflict(): void {
    $pool = $this->createResource($this->createLab(), [
      'type' => LabResourceInterface::EQUIPMENT,
      'name' => 'Pipette',
      'quantity' => 2,
    ]);
    $other = $this->createUserWithRoles('student');
    $this->reserve($pool, $other, '2026-12-08 10:00', '2026-12-08 12:00');

    $this->assertSame([], $this->check($pool, $this->student, '2026-12-08 11:00', '2026-12-08 13:00'));
    $this->assertSame(
      ['conflict' => ['Only 1 unit of <em class="placeholder">Pipette</em> is free at this time.']],
      $this->check($pool, $this->student, '2026-12-08 11:00', '2026-12-08 13:00', 2),
    );
    $this->reserve($pool, $other, '2026-12-08 11:30', '2026-12-08 12:30');
    $this->assertSame(['conflict'], $this->broken($pool, $this->student, '2026-12-08 11:00', '2026-12-08 13:00'));
    // both units are free again at 12:30
    $this->assertSame([], $this->check($pool, $this->student, '2026-12-08 12:30', '2026-12-08 13:00', 2));
  }

  /**
   * The weekly hours count all active reservations of the user.
   */
  public function testQuota(): void {
    $manager = $this->createUserWithRoles('lab_manager');
    $own = $this->createResource($this->createLab(['managers' => [$manager->id()]]));
    $room = $this->createResource($this->createLab());
    foreach ([$this->student, $manager] as $account) {
      $this->reserve($room, $account, '2026-12-08 08:00', '2026-12-08 12:00');
      $this->reserve($own, $account, '2026-12-09 08:00', '2026-12-09 12:00');
    }

    // 8 booked hours + 3 is over the limit of 10, + 2 is not
    $this->assertSame(
      ['quota' => ['You can book at most 10 hours in the week starting 07.12.2026.']],
      $this->check($room, $this->student, '2026-12-10 08:00', '2026-12-10 11:00'),
    );
    $this->assertSame([], $this->check($room, $this->student, '2026-12-10 08:00', '2026-12-10 10:00'));
    $this->assertSame([], $this->check($room, $this->student, '2026-12-14 08:00', '2026-12-14 11:00'));
    // the manager is exempt in their own lab only
    $this->assertSame([], $this->check($own, $manager, '2026-12-10 08:00', '2026-12-10 11:00'));
    $this->assertSame(['quota'], $this->broken($room, $manager, '2026-12-10 08:00', '2026-12-10 11:00'));
  }

}
