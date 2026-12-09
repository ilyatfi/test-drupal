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
   * Returns the service IDs of the rules, in priority order.
   *
   * @return string[]
   *   The IDs.
   */
  public function ruleIds(): array {
    return array_keys($this->rules);
  }

  /**
   * Returns the broken rules with their messages.
   *
   * @param \Drupal\lab_booking\Validation\ReservationRequest $request
   *   The request to check.
   * @param string[]|null $only
   *   Service IDs of the rules to check; NULL checks all of them.
   *
   * @return array<string, \Drupal\Component\Render\MarkupInterface[]>
   *   Messages keyed by rule service ID; empty when the request is valid.
   */
  public function validate(ReservationRequest $request, ?array $only = NULL): array {
    $rules = $only === NULL ? $this->rules : array_intersect_key($this->rules, array_flip($only));
    return array_filter(array_map(fn(ReservationRuleInterface $rule) => $rule->check($request), $rules));
  }

}
