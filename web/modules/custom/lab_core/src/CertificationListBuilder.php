<?php

declare(strict_types=1);

namespace Drupal\lab_core;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

/**
 * Lists certifications, the newest first.
 */
class CertificationListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  protected $limit = 25;

  /**
   * {@inheritdoc}
   */
  protected function getEntityIds(): array {
    return $this->getStorage()->getQuery()
      ->accessCheck(TRUE)
      ->sort('created', 'DESC')
      ->pager($this->limit)
      ->execute();
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'user' => $this->t('User'),
      'type' => $this->t('Equipment type'),
      'valid_until' => $this->t('Valid until'),
      'granted_by' => $this->t('Granted by'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\lab_core\Entity\Certification $entity */
    return [
      'user' => $entity->get('user')->entity?->label(),
      'type' => $entity->get('equipment_type')->entity?->label(),
      'valid_until' => $entity->get('valid_until')->value ?? $this->t('No expiry'),
      'granted_by' => $entity->get('uid')->entity?->label(),
    ] + parent::buildRow($entity);
  }

}
