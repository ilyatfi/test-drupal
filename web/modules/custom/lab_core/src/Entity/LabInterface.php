<?php

declare(strict_types=1);

namespace Drupal\lab_core\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Provides an interface for laboratory entities.
 */
interface LabInterface extends ContentEntityInterface, EntityChangedInterface, EntityPublishedInterface {

  /**
   * Returns the short unique code of the laboratory.
   */
  public function getCode(): string;

  /**
   * Returns the IDs of the users who manage the laboratory.
   *
   * @return int[]
   *   The user IDs.
   */
  public function getManagerIds(): array;

  /**
   * Checks whether the given account is one of the laboratory managers.
   */
  public function isManagedBy(AccountInterface $account): bool;

}
