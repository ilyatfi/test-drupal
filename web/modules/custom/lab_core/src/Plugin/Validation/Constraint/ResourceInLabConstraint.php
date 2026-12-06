<?php

declare(strict_types=1);

namespace Drupal\lab_core\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Checks that the referenced resource belongs to the referenced laboratory.
 */
#[Constraint(
  id: 'ResourceInLab',
  label: new TranslatableMarkup('Resource belongs to the laboratory', [], ['context' => 'Validation']),
  type: 'entity',
)]
class ResourceInLabConstraint extends SymfonyConstraint {

  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $message = 'The resource %resource does not belong to the laboratory %lab.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
