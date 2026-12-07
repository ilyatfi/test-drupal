<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Policy;

/**
 * The booking limits that apply to a user.
 */
final readonly class BookingLimits {

  public function __construct(
    public int $maxAdvanceDays,
    public int $minNoticeHours,
    public int $maxDurationHours,
    public int $weeklyHours,
    public int $cancelHours,
    public bool $autoApprove,
  ) {}

  /**
   * Merges the limits of several roles, taking the most generous of each.
   *
   * Returns NULL when there is nothing to merge (no policy applies).
   */
  public static function mostGenerous(BookingLimits ...$limits): ?BookingLimits {
    if (!$limits) {
      return NULL;
    }
    return new BookingLimits(
      max(array_column($limits, 'maxAdvanceDays')),
      min(array_column($limits, 'minNoticeHours')),
      max(array_column($limits, 'maxDurationHours')),
      max(array_column($limits, 'weeklyHours')),
      min(array_column($limits, 'cancelHours')),
      in_array(TRUE, array_column($limits, 'autoApprove'), TRUE),
    );
  }

}
