<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Validation\Rule;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_booking\Policy\PolicyResolver;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationRuleInterface;

/**
 * Checks how far from now the reservation starts.
 *
 * Nobody can book the past; the policy sets the minimum notice and how many
 * days ahead one can book.
 */
class LeadTimeRule implements ReservationRuleInterface {

  use StringTranslationTrait;

  public function __construct(
    protected readonly PolicyResolver $policies,
    protected readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function check(ReservationRequest $request): array {
    $start = $request->interval->start;
    $now = $this->time->getRequestTime();
    if ($start < $now) {
      return [$this->t('The reservation cannot start in the past.')];
    }
    $limits = $this->policies->applicableLimits($request->account, $request->resource);
    if ($limits && $start < $now + $limits->minNoticeHours * 3600) {
      return [$this->formatPlural($limits->minNoticeHours, 'Book at least 1 hour before the start.', 'Book at least @count hours before the start.')];
    }
    if ($limits && $start > $now + $limits->maxAdvanceDays * 86400) {
      return [$this->formatPlural($limits->maxAdvanceDays, 'You can book at most 1 day ahead.', 'You can book at most @count days ahead.')];
    }
    return [];
  }

}
