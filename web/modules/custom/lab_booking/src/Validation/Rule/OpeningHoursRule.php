<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Validation\Rule;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_booking\Schedule\ScheduleRepository;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationRuleInterface;

/**
 * Requires the whole reservation to fit inside the faculty's opening hours.
 */
class OpeningHoursRule implements ReservationRuleInterface {

  use StringTranslationTrait;

  public function __construct(
    protected readonly ScheduleRepository $schedule,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function check(ReservationRequest $request): array {
    $interval = $request->interval;
    if ($this->schedule->openingHours()->between($interval)->covers($interval)) {
      return [];
    }
    return [$this->t('The faculty is closed during this time or a part of it.')];
  }

}
