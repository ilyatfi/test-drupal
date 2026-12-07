<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Validation\Rule;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_booking\Policy\PolicyResolver;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationRuleInterface;

/**
 * Rejects users who are not exempt and whose roles have no booking policy.
 */
class PolicyRule implements ReservationRuleInterface {

  use StringTranslationTrait;

  public function __construct(
    protected readonly PolicyResolver $policies,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function check(ReservationRequest $request): array {
    if ($this->policies->isExempt($request->account, $request->resource) || $this->policies->limits($request->account)) {
      return [];
    }
    return [$this->t('None of your roles has a booking policy, so you cannot book.')];
  }

}
