<?php

declare(strict_types=1);

namespace Drupal\lab_demo;

use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Schedule\IntervalSet;
use Drupal\lab_booking\Schedule\OpeningHours;
use Drupal\lab_booking\Workflow\ReservationStateMachine as Action;
use Random\Randomizer;

/**
 * Makes up a believable history for a demo reservation.
 *
 * Every history follows the reservation state machine and ends before "now".
 * People act before the reservation starts and managers decide while the
 * faculty is open. A request nobody decided is rejected by cron after the
 * start, so only a future request may still wait.
 */
final class DemoHistory {

  /**
   * Returns the actions of a reservation with their times, oldest first.
   *
   * @param \Drupal\lab_booking\Schedule\Interval $slot
   *   The reserved time.
   * @param int $now
   *   The current time.
   * @param bool $needs_approval
   *   Whether the request waits for a manager's decision.
   * @param int $cancel_by
   *   The policy's deadline for the owner's cancellation.
   * @param \Drupal\lab_booking\Schedule\OpeningHours $hours
   *   The opening hours, in which managers decide.
   * @param \Random\Randomizer $random
   *   The source of the random choices.
   *
   * @return array<int, array{string, int}>
   *   Pairs of action and time.
   */
  public static function steps(Interval $slot, int $now, bool $needs_approval, int $cancel_by, OpeningHours $hours, Randomizer $random): array {
    // the last moment a person can still act
    $deadline = min($slot->start, $now);
    // requested 3 to 96 hours before that, on a whole minute
    $requested = intdiv($deadline, 60) * 60 - $random->getInt(3 * 60, 96 * 60) * 60;
    $steps = [[$needs_approval ? Action::SUBMIT : Action::AUTO_APPROVE, $requested]];
    if ($needs_approval) {
      // a manager decides 10–90 % of the way through the opening hours
      // between the request and the start, so requests for the coming days
      // often still wait
      $decided = self::pointAt($hours->between(new Interval($requested, $slot->start)), $random->getInt(1, 9));
      $outcome = $random->getInt(1, 100);
      if ($decided === NULL || $decided >= $now || $outcome <= 5) {
        // undecided: still waiting, or rejected by cron within an hour after
        // the start
        if ($slot->start <= $now) {
          $steps[] = [Action::EXPIRE, min($now, $slot->start + $random->getInt(0, 59) * 60)];
        }
        return $steps;
      }
      // 15 % of the decisions are rejections
      $steps[] = [$outcome <= 20 ? Action::REJECT : Action::APPROVE, $decided];
      if ($outcome <= 20) {
        return $steps;
      }
    }
    // some approved reservations are cancelled by their owners, before the
    // policy's deadline
    $last = end($steps)[1];
    $minutes = intdiv(min($cancel_by, $now) - $last, 60);
    if ($random->getInt(1, 100) <= 15 && $minutes > 1) {
      $steps[] = [Action::CANCEL, $last + $random->getInt(1, $minutes - 1) * 60];
    }
    return $steps;
  }

  /**
   * Returns the time the given tenths of the way through the periods.
   *
   * @return int|null
   *   A whole minute, or NULL when there are no periods.
   */
  private static function pointAt(IntervalSet $periods, int $tenths): ?int {
    $offset = intdiv($periods->duration() * $tenths, 600) * 60;
    foreach ($periods as $period) {
      if ($offset < $period->duration()) {
        return $period->start + $offset;
      }
      $offset -= $period->duration();
    }
    return NULL;
  }

}
