<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Validation\Rule;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_booking\Policy\PolicyResolver;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationRuleInterface;

/**
 * Checks the length against the resource's settings and the user's policy.
 */
class DurationRule implements ReservationRuleInterface {

  use StringTranslationTrait;

  public function __construct(
    protected readonly PolicyResolver $policies,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function check(ReservationRequest $request): array {
    $resource = $request->resource;
    $seconds = $request->interval->duration();
    $args = ['%resource' => $resource->label()];
    $errors = [];
    if ($seconds < $resource->getMinDuration() * 60) {
      $errors[] = $this->t('%resource can be booked for at least @count min.', $args + ['@count' => $resource->getMinDuration()]);
    }
    if ($seconds > $resource->getMaxDuration() * 60) {
      $errors[] = $this->t('%resource can be booked for at most @count min.', $args + ['@count' => $resource->getMaxDuration()]);
    }
    $limits = $this->policies->applicableLimits($request->account, $resource);
    if ($limits && $seconds > $limits->maxDurationHours * 3600) {
      $errors[] = $this->formatPlural($limits->maxDurationHours, 'You can book at most 1 hour at a time.', 'You can book at most @count hours at a time.');
    }
    return $errors;
  }

}
