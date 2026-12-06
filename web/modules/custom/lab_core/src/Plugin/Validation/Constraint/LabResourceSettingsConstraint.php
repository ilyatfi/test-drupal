<?php

declare(strict_types=1);

namespace Drupal\lab_core\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Checks the booking settings of a resource for consistency.
 */
#[Constraint(
  id: 'LabResourceSettings',
  label: new TranslatableMarkup('Consistent resource settings', [], ['context' => 'Validation']),
  type: 'entity:lab_resource',
)]
class LabResourceSettingsConstraint extends SymfonyConstraint {

  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $durationMessage = 'The longest reservation must not be shorter than the shortest one.',
    public string $typeMessage = 'Choose the equipment type.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
