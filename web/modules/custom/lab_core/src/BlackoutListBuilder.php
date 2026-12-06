<?php

declare(strict_types=1);

namespace Drupal\lab_core;

use Drupal\Core\Entity\EntityInterface;

/**
 * Lists blackout periods, the latest first.
 */
class BlackoutListBuilder extends LabEntityListBuilder {

  /**
   * {@inheritdoc}
   */
  protected array $sort = ['start', 'DESC'];

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'reason' => $this->t('Reason'),
      'lab' => $this->t('Laboratory'),
      'resource' => $this->t('Resource'),
      'start' => $this->t('Start'),
      'end' => $this->t('End'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\lab_core\Entity\Blackout $entity */
    return [
      'reason' => $entity->label(),
      'lab' => $entity->getLab()?->label(),
      'resource' => $entity->getResource()?->label() ?? $this->t('Whole laboratory'),
      'start' => $this->formatTime($entity->get('start')->value),
      'end' => $this->formatTime($entity->get('end')->value),
    ] + parent::buildRow($entity);
  }

}
