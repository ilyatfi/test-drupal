<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Kernel;

use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Schedule\ScheduleRepository;
use Drupal\lab_core\Entity\Blackout;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests loading the schedule data from entities and configuration.
 */
#[Group('lab_booking')]
#[RunTestsInSeparateProcesses]
class ScheduleRepositoryTest extends BookingKernelTestBase {

  /**
   * The repository under test.
   */
  protected ScheduleRepository $schedule;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->schedule = $this->container->get(ScheduleRepository::class);
  }

  /**
   * Returns an interval between two local Riga times.
   */
  protected static function between(string $start, string $end): Interval {
    return new Interval(self::riga($start), self::riga($end));
  }

  /**
   * Only active bookings of the resource near the window are returned.
   */
  public function testBookings(): void {
    $user = $this->createUserWithRoles('student');
    $lab = $this->createLab();
    $resource = $this->createResource($lab, ['buffer' => 15]);
    $this->reserve($resource, $user, '2026-12-08 08:00', '2026-12-08 09:50');
    $pending = $this->reserve($resource, $user, '2026-12-08 12:10', '2026-12-08 13:00', ['status' => ReservationInterface::PENDING]);
    $this->reserve($resource, $user, '2026-12-08 11:00', '2026-12-08 11:30', ['status' => ReservationInterface::CANCELLED]);
    $this->reserve($resource, $user, '2026-12-08 08:00', '2026-12-08 09:00');
    $other = $this->createResource($lab);
    $this->reserve($other, $user, '2026-12-08 10:00', '2026-12-08 12:00');

    // 09:50 and 12:10 are within the 15 minute buffer of 10:00–12:00
    $window = self::between('2026-12-08 10:00', '2026-12-08 12:00');
    $this->assertCount(2, $this->schedule->bookings($resource, $window));
    $this->assertCount(1, $this->schedule->bookings($resource, $window, (int) $pending->id()));
    // the user's active bookings of the day, on any resource
    $day = self::between('2026-12-08 00:00', '2026-12-09 00:00');
    $this->assertCount(4, $this->schedule->userBookings($user, $day));
    // the active reservations of both resources, sorted by start
    $reservations = $this->schedule->loadReservations([(int) $resource->id(), (int) $other->id()], $day);
    $this->assertSame(
      array_map(self::riga(...), ['2026-12-08 08:00', '2026-12-08 08:00', '2026-12-08 10:00', '2026-12-08 12:10']),
      array_map(fn(ReservationInterface $reservation) => $reservation->getInterval()->start, $reservations),
    );
    $this->assertSame([], $this->schedule->loadReservations([], $day));
  }

  /**
   * Blackouts of the whole lab and of the resource itself apply.
   */
  public function testBlackouts(): void {
    $lab = $this->createLab();
    $resource = $this->createResource($lab);
    $blackouts = [
      [$lab, NULL, '2026-12-24 00:00', '2026-12-27 00:00'],
      [$lab, $resource, '2026-12-09 08:00', '2026-12-09 12:00'],
      [$lab, $this->createResource($lab), '2026-12-10 08:00', '2026-12-10 12:00'],
      [$this->createLab(), NULL, '2026-12-11 08:00', '2026-12-11 12:00'],
    ];
    foreach ($blackouts as [$owner, $target, $start, $end]) {
      Blackout::create([
        'reason' => $this->randomMachineName(),
        'lab' => $owner->id(),
        'resource' => $target?->id(),
        'start' => self::riga($start),
        'end' => self::riga($end),
      ])->save();
    }

    $month = self::between('2026-12-01 00:00', '2027-01-01 00:00');
    $this->assertSame([
      [self::riga('2026-12-09 08:00'), self::riga('2026-12-09 12:00')],
      [self::riga('2026-12-24 00:00'), self::riga('2026-12-27 00:00')],
    ], self::pairs($this->schedule->blackouts($resource, $month)));
    $this->assertCount(0, $this->schedule->blackouts($resource, self::between('2026-12-09 12:00', '2026-12-09 14:00')));
    // without a resource: all the lab's blackouts, sorted by start
    $this->assertSame(
      array_map(self::riga(...), ['2026-12-09 08:00', '2026-12-10 08:00', '2026-12-24 00:00']),
      array_map(fn(Blackout $blackout) => (int) $blackout->get('start')->value, $this->schedule->loadBlackouts((int) $lab->id(), $month)),
    );
  }

  /**
   * Free periods combine opening hours, blackouts, bookings and the buffer.
   */
  public function testFree(): void {
    $lab = $this->createLab();
    $resource = $this->createResource($lab, ['buffer' => 15]);
    $this->reserve($resource, $this->createUserWithRoles('student'), '2026-12-08 10:00', '2026-12-08 12:00');
    Blackout::create([
      'reason' => 'Seminar',
      'lab' => $lab->id(),
      'start' => self::riga('2026-12-08 16:00'),
      'end' => self::riga('2026-12-08 17:00'),
    ])->save();

    $free = $this->schedule->free($resource, self::between('2026-12-08 00:00', '2026-12-09 00:00'));
    $this->assertSame([
      [self::riga('2026-12-08 08:00'), self::riga('2026-12-08 09:45')],
      [self::riga('2026-12-08 12:15'), self::riga('2026-12-08 16:00')],
      [self::riga('2026-12-08 17:00'), self::riga('2026-12-08 20:00')],
    ], self::pairs($free));
  }

}
