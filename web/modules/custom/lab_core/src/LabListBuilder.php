<?php

declare(strict_types=1);

namespace Drupal\lab_core;

use Drupal\Core\Entity\EntityInterface;

/**
 * Lists laboratories in the administration area.
 */
class LabListBuilder extends LabEntityListBuilder {

  /**
   * {@inheritdoc}
   */
  protected string $labField = 'id';

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'name' => $this->t('Name'),
      'code' => $this->t('Code'),
      'building' => $this->t('Building and floor'),
      'managers' => $this->t('Managers'),
      'status' => $this->t('Status'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\lab_core\Entity\LabInterface $entity */
    $managers = array_map(fn($user) => $user->label(), $entity->get('managers')->referencedEntities());
    return [
      'name' => $entity->toLink(),
      'code' => $entity->getCode(),
      'building' => $entity->get('building')->value,
      'managers' => implode(', ', $managers),
      'status' => $entity->isPublished() ? $this->t('Active', [], ['context' => 'Laboratory']) : $this->t('Inactive', [], ['context' => 'Laboratory']),
    ] + parent::buildRow($entity);
  }

}
