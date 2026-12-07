<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\lab_booking\Workflow\ReservationWorkflow;
use Drupal\lab_core\Entity\LabResourceInterface;

/**
 * Cron, resource page and resource access hooks of lab_booking.
 */
class LabBookingHooks {

  use StringTranslationTrait;

  public function __construct(
    protected readonly ReservationWorkflow $workflow,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_cron().
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->workflow->expireOverdue();
  }

  /**
   * Implements hook_ENTITY_TYPE_view() for lab_resource.
   *
   * Adds the booking button to the resource page.
   */
  #[Hook('lab_resource_view')]
  public function labResourceView(array &$build, LabResourceInterface $resource, EntityViewDisplayInterface $display, string $view_mode): void {
    if ($view_mode !== 'full' || !$resource->isBookable()) {
      return;
    }
    $url = Url::fromRoute('lab_booking.book', ['lab_resource' => $resource->id()]);
    $build['book'] = [
      '#type' => 'link',
      '#title' => $this->t('Reserve'),
      '#url' => $url,
      '#attributes' => ['class' => ['button', 'button--primary', 'lab-book-button']],
      '#access' => $url->access(NULL, TRUE),
      '#weight' => -100,
    ];
  }

  /**
   * Implements hook_ENTITY_TYPE_access() for lab_resource.
   *
   * A resource with reservations cannot be deleted, only retired, so that
   * no reservation loses its resource.
   */
  #[Hook('lab_resource_access')]
  public function labResourceAccess(LabResourceInterface $resource, string $operation, AccountInterface $account): AccessResultInterface {
    if ($operation !== 'delete') {
      return AccessResult::neutral();
    }
    $booked = (bool) $this->entityTypeManager->getStorage('lab_reservation')->getQuery()
      ->accessCheck(FALSE)
      ->condition('resource', $resource->id())
      ->count()
      ->execute();
    return AccessResult::forbiddenIf($booked, 'The resource has reservations.')->addCacheTags(['lab_reservation_list']);
  }

}
