<?php

declare(strict_types=1);

namespace Drupal\lab_booking;

use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;

/**
 * Lists the booking policies with their limits.
 */
class PolicyListBuilder extends ConfigEntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'role' => $this->t('Role'),
      'ahead' => $this->t('Book ahead at most'),
      'notice' => $this->t('Minimum notice'),
      'longest' => $this->t('Longest reservation'),
      'weekly' => $this->t('Hours per week'),
      'cancel' => $this->t('Cancel until'),
      'approval' => $this->t('Approve automatically'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\lab_booking\Entity\PolicyInterface $entity */
    $limits = $entity->toLimits();
    return [
      'role' => $entity->label(),
      'ahead' => $this->formatPlural($limits->maxAdvanceDays, '1 day', '@count days'),
      'notice' => $this->t('@count h', ['@count' => $limits->minNoticeHours]),
      'longest' => $this->t('@count h', ['@count' => $limits->maxDurationHours]),
      'weekly' => $this->t('@count h', ['@count' => $limits->weeklyHours]),
      'cancel' => $this->t('@count h before', ['@count' => $limits->cancelHours]),
      'approval' => $limits->autoApprove ? $this->t('Yes') : $this->t('No'),
    ] + parent::buildRow($entity);
  }

}
