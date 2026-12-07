<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Validation\Rule;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_booking\Policy\PolicyResolver;
use Drupal\lab_booking\Schedule\ScheduleRepository;
use Drupal\lab_booking\Schedule\WeeklyQuota;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationRuleInterface;

/**
 * Keeps the user's booked hours per calendar week within the policy (A7).
 *
 * All active reservations of the user count, whatever the resource.
 */
class QuotaRule implements ReservationRuleInterface {

  use StringTranslationTrait;

  public function __construct(
    protected readonly PolicyResolver $policies,
    protected readonly ScheduleRepository $schedule,
    protected readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function check(ReservationRequest $request): array {
    $limits = $this->policies->applicableLimits($request->account, $request->resource);
    if (!$limits) {
      return [];
    }
    $timezone = $this->schedule->timezone();
    $errors = [];
    foreach (WeeklyQuota::weeks($request->interval, $timezone) as $week) {
      $bookings = $this->schedule->userBookings($request->account, $week, $request->reservationId);
      $bookings[] = $request->interval;
      if (WeeklyQuota::used($week, $bookings) > $limits->weeklyHours * 3600) {
        $errors[] = $this->formatPlural($limits->weeklyHours,
          'You can book at most 1 hour in the week starting @monday.',
          'You can book at most @count hours in the week starting @monday.',
          ['@monday' => $this->dateFormatter->format($week->start, 'custom', 'd.m.Y', $timezone->getName())],
        );
      }
    }
    return $errors;
  }

}
