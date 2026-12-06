<?php

declare(strict_types=1);

namespace Drupal\lab_core\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the LabResourceSettings constraint.
 */
class LabResourceSettingsConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $resource, Constraint $constraint): void {
    assert($constraint instanceof LabResourceSettingsConstraint);
    /** @var \Drupal\lab_core\Entity\LabResourceInterface $resource */
    if ($resource->getMaxDuration() < $resource->getMinDuration()) {
      $this->context->buildViolation($constraint->durationMessage)
        ->atPath('max_duration')
        ->addViolation();
    }
    if (!$resource->isRoom() && $resource->get('equipment_type')->isEmpty()) {
      $this->context->buildViolation($constraint->typeMessage)
        ->atPath('equipment_type')
        ->addViolation();
    }
  }

}
