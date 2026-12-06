<?php

declare(strict_types=1);

namespace Drupal\lab_core\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\lab_core\Entity\LabResourceInterface;

/**
 * Controls access to entities that belong to a laboratory.
 *
 * Administrators manage everything, lab managers manage the entities of
 * their own laboratories, and bookable resources are public.
 */
class LabOwnedAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    /** @var \Drupal\lab_core\Entity\LabOwnedInterface $entity */
    $lab = $entity->getLab();
    $manage = AccessResult::allowedIfHasPermission($account, 'administer lab resources')
      ->orIf(AccessResult::allowedIf($lab && $account->hasPermission('manage own lab resources') && $lab->isManagedBy($account))
        ->cachePerPermissions()
        ->cachePerUser())
      ->addCacheableDependency($entity);
    if ($lab) {
      $manage->addCacheableDependency($lab);
    }

    $public = $entity instanceof LabResourceInterface
      && $lab?->isPublished()
      && $entity->getServiceStatus() !== LabResourceInterface::RETIRED;
    if ($operation === 'view' && $public) {
      return AccessResult::allowedIfHasPermission($account, 'view lab resources')
        ->addCacheableDependency($entity)
        ->addCacheableDependency($lab)
        ->orIf($manage);
    }
    return $manage;
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    return AccessResult::allowedIfHasPermissions($account, ['administer lab resources', 'manage own lab resources'], 'OR');
  }

}
