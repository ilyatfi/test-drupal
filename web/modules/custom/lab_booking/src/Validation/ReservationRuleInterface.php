<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Validation;

/**
 * One business rule a reservation must keep.
 *
 * Rules are services tagged "lab_booking.reservation_rule".
 */
interface ReservationRuleInterface {

  /**
   * Checks the request.
   *
   * @return \Drupal\Component\Render\MarkupInterface[]
   *   Translated messages for the user; empty when the rule is kept.
   */
  public function check(ReservationRequest $request): array;

}
