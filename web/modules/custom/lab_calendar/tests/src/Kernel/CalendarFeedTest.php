<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_calendar\Kernel;

use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_calendar\CalendarFeed;
use Drupal\lab_calendar\Controller\CalendarController;
use Drupal\lab_core\Entity\Blackout;
use Drupal\lab_core\Entity\LabInterface;
use Drupal\lab_core\Entity\LabResourceInterface;
use Drupal\Tests\lab_booking\Kernel\BookingKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Tests the events of the availability calendars.
 *
 * "Now" is Monday 07.12.2026 09:00; the calendars show that week.
 */
#[Group('lab_calendar')]
#[RunTestsInSeparateProcesses]
class CalendarFeedTest extends BookingKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['lab_calendar'];

  /**
   * The feed under test.
   */
  protected CalendarFeed $feed;

  /**
   * A student who has booked the room and the oscilloscopes.
   */
  protected AccountInterface $owner;

  /**
   * The lab's manager.
   */
  protected AccountInterface $manager;

  /**
   * The lab, open on Thursday only after noon.
   */
  protected LabInterface $lab;

  /**
   * A room, booked on Tuesday 10:00–12:00.
   */
  protected LabResourceInterface $room;

  /**
   * A pool of three oscilloscopes, being calibrated on Friday morning.
   */
  protected LabResourceInterface $pool;

  /**
   * The week the calendars show.
   */
  protected Interval $week;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->feed = $this->container->get(CalendarFeed::class);
    $this->owner = $this->createUserWithRoles('student');
    $this->manager = $this->createUserWithRoles('lab_manager');
    $this->lab = $this->createLab(['managers' => [$this->manager->id()]]);
    $this->room = $this->createResource($this->lab, ['name' => 'Room 214']);
    $this->pool = $this->createResource($this->lab, [
      'name' => 'Oscilloscope',
      'type' => LabResourceInterface::EQUIPMENT,
      'quantity' => 3,
    ]);
    $this->reserve($this->room, $this->owner, '2026-12-08 10:00', '2026-12-08 12:00');
    $this->reserve($this->pool, $this->owner, '2026-12-09 14:00', '2026-12-09 15:00', [
      'quantity' => 2,
      'status' => ReservationInterface::PENDING,
    ]);
    $this->blackout('Open day', NULL, '2026-12-10 08:00', '2026-12-10 12:00');
    $this->blackout('Calibration', $this->pool, '2026-12-11 08:00', '2026-12-11 10:00');
    $this->week = new Interval(self::riga('2026-12-07 00:00'), self::riga('2026-12-14 00:00'));
  }

  /**
   * Saves a blackout of the lab, or only of one of its resources.
   */
  protected function blackout(string $reason, ?LabResourceInterface $resource, string $start, string $end): void {
    Blackout::create([
      'reason' => $reason,
      'lab' => $this->lab->id(),
      'resource' => $resource?->id(),
      'start' => self::riga($start),
      'end' => self::riga($end),
    ])->save();
  }

  /**
   * Returns the events that have the class, as a list.
   */
  protected static function only(array $events, string $class): array {
    return array_values(array_filter($events, fn(array $event) => in_array($class, $event['classNames'], TRUE)));
  }

  /**
   * Others see only that the time is taken; owner and manager see more.
   */
  public function testPrivacy(): void {
    $viewers = [
      'owner' => $this->owner,
      'other student' => $this->createUserWithRoles('student'),
      'manager' => $this->manager,
      'anonymous' => new AnonymousUserSession(),
    ];
    $seen = [];
    foreach ($viewers as $viewer => $account) {
      [$event] = self::only($this->feed->resourceEvents($this->room, $this->week, $account), 'lab-cal-booking');
      $mine = in_array('lab-cal-booking--mine', $event['classNames'], TRUE);
      $seen[$viewer] = [$event['title'], isset($event['url']), $mine];
    }
    $this->assertSame([
      'owner' => ['My reservation', TRUE, TRUE],
      'other student' => ['Reserved', FALSE, FALSE],
      'manager' => [$this->owner->getDisplayName(), TRUE, FALSE],
      'anonymous' => ['Reserved', FALSE, FALSE],
    ], $seen);
  }

  /**
   * A resource's calendar shows its free periods from now on and its closures.
   */
  public function testResourceEvents(): void {
    $this->blackout('Inventory', $this->room, '2026-12-12 00:00', '2026-12-13 00:00');
    $events = $this->feed->resourceEvents($this->room, $this->week, $this->owner);
    $free = self::only($events, 'lab-cal-free');
    // opening hours minus the past, the reservation, the open day and the
    // inventory; the pool's calibration does not matter, Sunday is closed
    $this->assertSame([
      '2026-12-07T09:00:00 2026-12-07T20:00:00',
      '2026-12-08T08:00:00 2026-12-08T10:00:00',
      '2026-12-08T12:00:00 2026-12-08T20:00:00',
      '2026-12-09T08:00:00 2026-12-09T20:00:00',
      '2026-12-10T12:00:00 2026-12-10T20:00:00',
      '2026-12-11T08:00:00 2026-12-11T18:00:00',
    ], array_map(fn(array $event) => "$event[start] $event[end]", $free));
    $this->assertSame(['background', 'free'], [$free[0]['display'], $free[0]['groupId']]);

    // a closure of whole days is given as dates
    $this->assertSame([
      ['Open day', '2026-12-10T08:00:00', '2026-12-10T12:00:00'],
      ['Inventory', '2026-12-12', '2026-12-13'],
    ], array_map(fn(array $event) => [$event['title'], $event['start'], $event['end']], self::only($events, 'lab-cal-closed')));
  }

  /**
   * A lab's calendar names the resource of every event and has no free time.
   */
  public function testLabEvents(): void {
    $events = $this->feed->labEvents($this->lab, $this->week, $this->manager);
    $name = $this->owner->getDisplayName();
    $this->assertSame([
      'Open day',
      'Oscilloscope · Calibration',
      "Room 214 · $name",
      "Oscilloscope · $name · 2 units · Waiting for approval",
    ], array_column($events, 'title'));
    // the closed lab shades the calendar, the closed resource is a block
    $this->assertSame('background', $events[0]['display']);
    $this->assertArrayNotHasKey('display', $events[1]);
    $this->assertSame(['lab-cal-booking', 'lab-cal-booking--pending'], $events[3]['classNames']);
    $this->assertSame([], self::only($events, 'lab-cal-free'));
  }

  /**
   * The routes check access, are not cached and refuse a wrong range.
   */
  public function testController(): void {
    $access = $this->container->get('access_manager');
    $parameters = ['lab_resource' => $this->room->id()];
    $this->assertTrue($access->checkNamedRoute('lab_calendar.resource_events', $parameters, $this->createUser(['view lab resources'])));
    $this->assertFalse($access->checkNamedRoute('lab_calendar.resource_events', $parameters, $this->createUser()));
    $route = $this->container->get('router.route_provider')->getRouteByName('lab_calendar.lab_events');
    $this->assertTrue($route->getOption('no_cache'));

    $controller = CalendarController::create($this->container);
    $week = ['start' => '2026-12-07T00:00:00', 'end' => '2026-12-14T00:00:00'];
    $events = json_decode($controller->lab($this->lab, Request::create('/', 'GET', $week))->getContent(), TRUE);
    $this->assertCount(4, $events);
    $this->expectException(BadRequestHttpException::class);
    $controller->resource($this->room, Request::create('/', 'GET', ['start' => '2026-12-07', 'end' => '2027-02-01']));
  }

}
