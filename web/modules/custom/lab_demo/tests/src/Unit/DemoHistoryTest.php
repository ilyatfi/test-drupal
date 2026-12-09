<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_demo\Unit;

use Drupal\lab_booking\Entity\ReservationInterface as Status;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Schedule\OpeningHours;
use Drupal\lab_booking\Workflow\ReservationStateMachine as Action;
use Drupal\lab_demo\DemoHistory;
use Drupal\Tests\lab_booking\Unit\Schedule\ScheduleTestTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Tests the made-up histories of demo reservations.
 *
 * "Now" is Monday 07.12.2026 09:00; each case checks the histories of the
 * same two-hour reservation with 200 different seeds.
 */
#[CoversClass(DemoHistory::class)]
#[Group('lab_demo')]
class DemoHistoryTest extends UnitTestCase {

  use ScheduleTestTrait;

  /**
   * Returns the reservations and the statuses their histories may end in.
   */
  public static function cases(): array {
    $decided = [Status::APPROVED, Status::REJECTED, Status::CANCELLED];
    return [
      'past, needs approval' => ['2026-12-03 10:00', TRUE, $decided],
      'in progress, needs approval' => ['2026-12-07 08:00', TRUE, $decided],
      'starts soon, needs approval' => ['2026-12-07 10:00', TRUE, [...$decided, Status::PENDING]],
      'future, needs approval' => ['2026-12-10 10:00', TRUE, [...$decided, Status::PENDING]],
      'past, approved automatically' => ['2026-12-03 10:00', FALSE, [Status::APPROVED, Status::CANCELLED]],
      'future, approved automatically' => ['2026-12-10 10:00', FALSE, [Status::APPROVED, Status::CANCELLED]],
    ];
  }

  /**
   * Checks that every history is possible and the endings are as expected.
   */
  #[DataProvider('cases')]
  public function testSteps(string $start, bool $needs_approval, array $endings): void {
    $now = self::riga('2026-12-07 09:00');
    $slot = new Interval(self::riga($start), self::riga($start) + 7200);
    // the default week: shorter Friday and Saturday, closed on Sunday
    $week = [
      ...array_fill(0, 4, ['open' => '08:00', 'close' => '20:00']),
      ['open' => '08:00', 'close' => '18:00'],
      ['open' => '10:00', 'close' => '16:00'],
      ['open' => '', 'close' => ''],
    ];
    $hours = new OpeningHours($week, new \DateTimeZone('Europe/Riga'));
    // the owner may cancel until two hours before the start
    $cancel_by = $slot->start - 7200;
    $seen = [];
    for ($seed = 1; $seed <= 200; $seed++) {
      $steps = DemoHistory::steps($slot, $now, $needs_approval, $cancel_by, $hours, new Randomizer(new Mt19937($seed)));
      $this->assertSame($needs_approval ? Action::SUBMIT : Action::AUTO_APPROVE, $steps[0][0]);
      $status = Action::NEW;
      $previous = 0;
      foreach ($steps as [$action, $time]) {
        // each action is allowed in the status it starts from
        $status = Action::target($action, $status);
        $this->assertNotNull($status);
        // in time order and not later than now
        $this->assertGreaterThan($previous, $time);
        $this->assertLessThanOrEqual($now, $time);
        // cron rejects after the start, people act before it
        $action === Action::EXPIRE ? $this->assertGreaterThanOrEqual($slot->start, $time) : $this->assertLessThan($slot->start, $time);
        // managers decide while the faculty is open
        if (in_array($action, [Action::APPROVE, Action::REJECT], TRUE)) {
          $this->assertSame(60, $hours->between(new Interval($time, $time + 60))->duration());
        }
        if ($action === Action::CANCEL) {
          $this->assertLessThan($cancel_by, $time);
        }
        $previous = $time;
      }
      $seen[$status] = TRUE;
    }
    $this->assertEqualsCanonicalizing($endings, array_keys($seen));
  }

}
