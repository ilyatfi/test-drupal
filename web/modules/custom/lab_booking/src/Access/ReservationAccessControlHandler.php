<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\lab_core\Access\LabOwnedAccessControlHandler;

/**
 * Controls access to reservations.
 *
 * Lab managers and administrators manage the reservations of their labs
 * (inherited rules); requesters also see their own reservations.
 */
class ReservationAccessControlHandler extends LabOwnedAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $entity */
    $manage = parent::checkAccess($entity, $operation, $account);
    if ($operation !== 'view') {
      return $manage;
    }
    return AccessResult::allowedIf((int) $entity->getOwnerId() === (int) $account->id())
      ->cachePerUser()
      ->addCacheableDependency($entity)
      ->orIf($manage);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    return AccessResult::allowedIfHasPermission($account, 'book lab resources');
  }

}
