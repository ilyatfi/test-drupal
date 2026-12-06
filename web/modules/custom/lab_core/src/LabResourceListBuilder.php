<?php

declare(strict_types=1);

namespace Drupal\lab_core;

use Drupal\Core\Entity\EntityInterface;
use Drupal\lab_core\Entity\LabResource;

/**
 * Lists resources in the administration area.
 */
class LabResourceListBuilder extends LabEntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'name' => $this->t('Name'),
      'kind' => $this->t('Kind'),
      'lab' => $this->t('Laboratory'),
      'status' => $this->t('Service status'),
      'approval' => $this->t('Requires approval'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\lab_core\Entity\LabResourceInterface $entity */
    $statuses = LabResource::serviceStatusOptions();
    return [
      'name' => $entity->toLink(),
      'kind' => $entity->isRoom() ? $this->t('Room') : $this->t('Equipment'),
      'lab' => $entity->getLab()?->label(),
      'status' => $statuses[$entity->getServiceStatus()] ?? '',
      'approval' => $entity->requiresApproval() ? $this->t('Yes') : $this->t('No'),
    ] + parent::buildRow($entity);
  }

}
