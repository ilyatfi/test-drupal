<?php

declare(strict_types=1);

namespace Drupal\lab_core\Entity;

use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Provides an interface for entities that belong to a laboratory.
 *
 * Access to such entities follows the managers of the owning laboratory.
 */
interface LabOwnedInterface extends ContentEntityInterface {

  /**
   * Returns the owning laboratory, if set.
   */
  public function getLab(): ?LabInterface;

}
