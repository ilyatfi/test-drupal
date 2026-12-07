<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Workflow;

use Drupal\lab_booking\Entity\ReservationInterface as Status;

/**
 * Defines which actions move a reservation from one status to another.
 *
 * The transition table is the whole life cycle: an action that has no entry
 * for the current status is not possible in it.
 */
final class ReservationStateMachine {

  /**
   * Pseudo-status of a reservation that has not been saved yet.
   */
  public const NEW = 'new';

  public const SUBMIT = 'submit';
  public const AUTO_APPROVE = 'auto_approve';
  public const CHANGE = 'change';
  public const RESUBMIT = 'resubmit';
  public const APPROVE = 'approve';
  public const REJECT = 'reject';
  public const EXPIRE = 'expire';
  public const CANCEL = 'cancel';

  /**
   * Target status of each action, keyed by the statuses it starts from.
   */
  private const TRANSITIONS = [
    self::SUBMIT => [self::NEW => Status::PENDING],
    self::AUTO_APPROVE => [self::NEW => Status::APPROVED],
    self::CHANGE => [Status::PENDING => Status::PENDING, Status::APPROVED => Status::APPROVED],
    self::RESUBMIT => [Status::APPROVED => Status::PENDING],
    self::APPROVE => [Status::PENDING => Status::APPROVED],
    self::REJECT => [Status::PENDING => Status::REJECTED],
    self::EXPIRE => [Status::PENDING => Status::REJECTED],
    self::CANCEL => [Status::PENDING => Status::CANCELLED, Status::APPROVED => Status::CANCELLED],
  ];

  /**
   * Returns the status the action leads to; NULL if it is not possible.
   */
  public static function target(string $action, string $from): ?string {
    return self::TRANSITIONS[$action][$from] ?? NULL;
  }

  /**
   * Checks whether the action is possible in the status.
   */
  public static function can(string $action, string $from): bool {
    return self::target($action, $from) !== NULL;
  }

  /**
   * Returns the actions possible in the status.
   *
   * @return string[]
   *   The action names.
   */
  public static function actions(string $from): array {
    return array_keys(array_filter(self::TRANSITIONS, fn(array $moves) => isset($moves[$from])));
  }

}
