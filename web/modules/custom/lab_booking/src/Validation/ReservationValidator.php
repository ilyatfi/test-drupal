<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Validation;

/**
 * Checks a reservation request against all booking rules.
 */
class ReservationValidator {

  /**
   * The rules keyed by service ID, in priority order.
   *
   * @var array<string, \Drupal\lab_booking\Validation\ReservationRuleInterface>
   */
  protected array $rules = [];

  /**
   * Adds a rule; called by the service collector.
   */
  public function addRule(ReservationRuleInterface $rule, string $id): void {
    $this->rules[$id] = $rule;
  }

  /**
   * Returns the broken rules with their messages.
   *
   * @return array<string, \Stringable[]>
   *   Messages keyed by rule service ID; empty when the request is valid.
   */
  public function validate(ReservationRequest $request): array {
    return array_filter(array_map(fn(ReservationRuleInterface $rule) => $rule->check($request), $this->rules));
  }

}
