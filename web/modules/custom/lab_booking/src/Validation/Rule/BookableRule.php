<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Validation\Rule;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationRuleInterface;

/**
 * Rejects resources out of service or in an unpublished laboratory.
 */
class BookableRule implements ReservationRuleInterface {

  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public function check(ReservationRequest $request): array {
    if ($request->resource->isBookable()) {
      return [];
    }
    return [$this->t('%resource cannot be booked at the moment.', ['%resource' => $request->resource->label()])];
  }

}
