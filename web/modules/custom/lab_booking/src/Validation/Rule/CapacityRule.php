<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Validation\Rule;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationRuleInterface;

/**
 * Checks the units and participants against the size of the resource.
 */
class CapacityRule implements ReservationRuleInterface {

  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public function check(ReservationRequest $request): array {
    $resource = $request->resource;
    $args = ['%resource' => $resource->label()];
    $errors = [];
    if ($request->quantity > $resource->getQuantity()) {
      $errors[] = $this->formatPlural($resource->getQuantity(), '%resource has only 1 unit.', '%resource has only @count units.', $args);
    }
    // rooms without a known number of seats are not checked
    $seats = (int) $resource->get('capacity')->value;
    if ($seats && $request->participants > $seats) {
      $errors[] = $this->formatPlural($seats, '%resource holds only 1 person.', '%resource holds only @count people.', $args);
    }
    return $errors;
  }

}
