<?php

declare(strict_types=1);

namespace Drupal\lab_core\Entity;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Provides an interface for equipment type entities.
 */
interface EquipmentTypeInterface extends ConfigEntityInterface {

  /**
   * Returns the description of the equipment type.
   */
  public function getDescription(): string;

  /**
   * Checks whether users need a valid certification to book this type.
   */
  public function requiresCertification(): bool;

}
