<?php

declare(strict_types=1);

namespace Drupal\lab_core\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Controls access to laboratories.
 *
 * Everyone with "view lab resources" sees active laboratories. Only
 * administrators create and delete them; their managers may edit them.
 */
class LabAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    /** @var \Drupal\lab_core\Entity\LabInterface $entity */
    $admin = AccessResult::allowedIfHasPermission($account, 'administer lab resources');
    $manager = AccessResult::allowedIf($account->hasPermission('manage own lab resources') && $entity->isManagedBy($account))
      ->cachePerPermissions()
      ->cachePerUser()
      ->addCacheableDependency($entity);

    return match ($operation) {
      'view' => $entity->isPublished()
        ? AccessResult::allowedIfHasPermission($account, 'view lab resources')->addCacheableDependency($entity)
        : $admin->orIf($manager),
      'update' => $admin->orIf($manager),
      default => $admin,
    };
  }

}
