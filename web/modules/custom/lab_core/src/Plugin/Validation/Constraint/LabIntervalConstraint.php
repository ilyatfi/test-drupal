<?php

declare(strict_types=1);

namespace Drupal\lab_core\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Checks that an entity's end time is later than its start time.
 */
#[Constraint(
  id: 'LabInterval',
  label: new TranslatableMarkup('Valid time interval', [], ['context' => 'Validation']),
  type: 'entity',
)]
class LabIntervalConstraint extends SymfonyConstraint {

  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $startField = 'start',
    public string $endField = 'end',
    public string $message = 'The end must be later than the start.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
