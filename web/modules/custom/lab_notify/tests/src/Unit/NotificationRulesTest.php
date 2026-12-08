<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_notify\Unit;

use Drupal\lab_booking\Workflow\ReservationStateMachine as Action;
use Drupal\lab_notify\NotificationRules as Rules;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests who is mailed about what, and when reminders are due.
 */
#[CoversClass(Rules::class)]
#[Group('lab_notify')]
class NotificationRulesTest extends UnitTestCase {

  /**
   * Each action mails its audience; some actions mail nobody.
   */
  #[DataProvider('actions')]
  public function testMails(string $action, bool $by_requester, array $mails): void {
    $this->assertSame($mails, Rules::mails($action, $by_requester));
  }

  /**
   * Returns actions, whether the requester took them, and the mails.
   */
  public static function actions(): array {
    return [
      'request' => [Action::SUBMIT, TRUE, ['new_request' => Rules::MANAGERS]],
      'request approved automatically' => [Action::AUTO_APPROVE, TRUE, ['auto_approved' => Rules::REQUESTER]],
      'change keeping the status' => [Action::CHANGE, TRUE, []],
      'change back to approval' => [
        Action::RESUBMIT,
        TRUE,
        ['resubmitted' => Rules::REQUESTER, 'changed_request' => Rules::MANAGERS],
      ],
      'approve' => [Action::APPROVE, FALSE, ['approved' => Rules::REQUESTER]],
      'reject' => [Action::REJECT, FALSE, ['rejected' => Rules::REQUESTER]],
      'reject by cron' => [Action::EXPIRE, FALSE, ['rejected' => Rules::REQUESTER]],
      'cancel by the requester' => [Action::CANCEL, TRUE, []],
      'cancel by a manager' => [Action::CANCEL, FALSE, ['cancelled' => Rules::REQUESTER]],
      'unknown action' => ['delete', FALSE, []],
    ];
  }

  /**
   * A reminder is due once within the last 24 hours before the start.
   *
   * Times are hours from now.
   */
  #[DataProvider('reminders')]
  public function testReminderDue(int $start, int $created, ?int $reminded_start, bool $due): void {
    $now = 1_000_000;
    $at = fn(?int $hours) => $hours === NULL ? NULL : $now + $hours * 3600;
    $this->assertSame($due, Rules::reminderDue($now, $at($start), $at($created), $at($reminded_start)));
  }

  /**
   * Returns the start, creation and last reminded start, and whether due.
   */
  public static function reminders(): array {
    return [
      'starts in 20 hours' => [20, -48, NULL, TRUE],
      'starts in exactly 24 hours' => [24, -48, NULL, TRUE],
      'starts in 25 hours' => [25, -48, NULL, FALSE],
      'already started' => [0, -48, NULL, FALSE],
      'already reminded' => [20, -48, 20, FALSE],
      'moved since the reminder' => [20, -48, 30, TRUE],
      'made exactly 24 hours ahead' => [20, -4, NULL, TRUE],
      'made less than 24 hours ahead' => [20, -3, NULL, FALSE],
    ];
  }

}
