<?php

declare(strict_types=1);

namespace Drupal\lab_core\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the ResourceInLab constraint.
 */
class ResourceInLabConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $entity, Constraint $constraint): void {
    assert($constraint instanceof ResourceInLabConstraint);
    /** @var \Drupal\lab_core\Entity\Blackout $entity */
    $resource = $entity->getResource();
    $lab_id = $entity->get('lab')->target_id;
    if ($resource && $lab_id && (int) $resource->get('lab')->target_id !== (int) $lab_id) {
      $this->context->buildViolation($constraint->message)
        ->setParameter('%resource', $resource->label())
        ->setParameter('%lab', (string) $entity->getLab()?->label())
        ->atPath('resource')
        ->addViolation();
    }
  }

}
