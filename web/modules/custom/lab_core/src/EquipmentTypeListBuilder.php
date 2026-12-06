<?php

declare(strict_types=1);

namespace Drupal\lab_core;

use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;

/**
 * Lists equipment types.
 */
class EquipmentTypeListBuilder extends ConfigEntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'label' => $this->t('Name'),
      'certification' => $this->t('Requires certification'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\lab_core\Entity\EquipmentTypeInterface $entity */
    return [
      'label' => $entity->label(),
      'certification' => $entity->requiresCertification() ? $this->t('Yes') : $this->t('No'),
    ] + parent::buildRow($entity);
  }

}
