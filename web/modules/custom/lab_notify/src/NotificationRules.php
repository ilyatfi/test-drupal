<?php

declare(strict_types=1);

namespace Drupal\lab_notify;

use Drupal\lab_booking\Workflow\ReservationStateMachine as Action;

/**
 * Decides which e-mails a reservation event sends and when to remind.
 *
 * Pure functions without Drupal services, so the rules are unit tested.
 */
final class NotificationRules {

  /**
   * Audience: the user who made the reservation.
   */
  public const REQUESTER = 'requester';

  /**
   * Audience: the managers of the reservation's laboratory.
   */
  public const MANAGERS = 'managers';

  /**
   * How long before the start the reminder is due, in seconds.
   */
  public const REMINDER_AHEAD = 86400;

  /**
   * Returns the e-mails an action sends.
   *
   * The requester hears how each request ends and what others decide;
   * managers hear about the requests that wait for them.
   *
   * @param string $action
   *   The state machine action.
   * @param bool $by_requester
   *   Whether the requester took the action.
   *
   * @return array<string, string>
   *   Audiences keyed by mail key.
   */
  public static function mails(string $action, bool $by_requester): array {
    return match ($action) {
      Action::SUBMIT => ['new_request' => self::MANAGERS],
      Action::RESUBMIT => ['resubmitted' => self::REQUESTER, 'changed_request' => self::MANAGERS],
      Action::AUTO_APPROVE => ['auto_approved' => self::REQUESTER],
      Action::APPROVE => ['approved' => self::REQUESTER],
      Action::REJECT, Action::EXPIRE => ['rejected' => self::REQUESTER],
      // the requester knows about their own cancellation
      Action::CANCEL => $by_requester ? [] : ['cancelled' => self::REQUESTER],
      default => [],
    };
  }

  /**
   * Checks whether an approved reservation is due for its reminder.
   *
   * The reminder goes out once within 24 hours before the start, and again
   * if the start moves. A reservation made less than 24 hours before its
   * start gets none: its confirmation has just arrived.
   *
   * @param int $now
   *   The current time.
   * @param int $start
   *   The start of the reservation.
   * @param int $created
   *   When the reservation was made.
   * @param int|null $reminded_start
   *   The start the last reminder was sent for, if any.
   */
  public static function reminderDue(int $now, int $start, int $created, ?int $reminded_start): bool {
    return $start > $now
      && $start - $now <= self::REMINDER_AHEAD
      && $start - $created >= self::REMINDER_AHEAD
      && $reminded_start !== $start;
  }

}
