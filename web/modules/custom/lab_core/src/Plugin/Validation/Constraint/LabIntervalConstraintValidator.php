<?php

declare(strict_types=1);

namespace Drupal\lab_core\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the LabInterval constraint.
 */
class LabIntervalConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $entity, Constraint $constraint): void {
    assert($constraint instanceof LabIntervalConstraint);
    $start = $entity->get($constraint->startField)->value;
    $end = $entity->get($constraint->endField)->value;
    // missing values are reported by the required-field check
    if ($start !== NULL && $end !== NULL && (int) $end <= (int) $start) {
      $this->context->buildViolation($constraint->message)
        ->atPath($constraint->endField)
        ->addViolation();
    }
  }

}
