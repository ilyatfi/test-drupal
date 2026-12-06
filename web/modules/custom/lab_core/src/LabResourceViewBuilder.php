<?php

declare(strict_types=1);

namespace Drupal\lab_core;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\lab_core\Entity\LabResource;

/**
 * Renders resources without the fields of the other bundle.
 */
class LabResourceViewBuilder extends EntityViewBuilder {

  /**
   * {@inheritdoc}
   */
  protected function alterBuild(array &$build, EntityInterface $entity, EntityViewDisplayInterface $display, $view_mode): void {
    parent::alterBuild($build, $entity, $display, $view_mode);
    foreach (LabResource::fieldsHiddenFor($entity->bundle()) as $field) {
      unset($build[$field]);
    }
  }

}
