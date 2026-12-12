<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Plugin\Menu;

use Drupal\Core\Menu\MenuLinkDefault;
use Drupal\Core\Session\AccountInterface;
use Drupal\lab_booking\ApprovalQueue;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The approval queue link, with the number of reservations waiting.
 */
class ApprovalQueueMenuLink extends MenuLinkDefault {

  /**
   * The approval queue.
   */
  protected ApprovalQueue $approvalQueue;

  /**
   * The user who sees the link.
   */
  protected AccountInterface $currentUser;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $link = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $link->approvalQueue = $container->get(ApprovalQueue::class);
    $link->currentUser = $container->get('current_user');
    return $link;
  }

  /**
   * {@inheritdoc}
   */
  public function getTitle() {
    $count = $this->approvalQueue->count($this->currentUser);
    return $count ? parent::getTitle() . " ($count)" : parent::getTitle();
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts() {
    return ['user'];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags() {
    return ['lab_reservation_list'];
  }

}
