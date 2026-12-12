<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Hook;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\lab_booking\Workflow\ReservationStateMachine as Action;
use Drupal\lab_booking\Workflow\ReservationWorkflow;
use Drupal\lab_core\Entity\LabResourceInterface;
use Drupal\user\UserInterface;

/**
 * Cron, resource page, resource access and user deletion hooks of lab_booking.
 */
class LabBookingHooks {

  use StringTranslationTrait;

  public function __construct(
    protected readonly ReservationWorkflow $workflow,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly AccountInterface $currentUser,
    protected readonly TimeInterface $time,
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
   * Adds the booking button to the resource page, or for visitors a login
   * button that leads back to the page.
   */
  #[Hook('lab_resource_view')]
  public function labResourceView(array &$build, LabResourceInterface $resource, EntityViewDisplayInterface $display, string $view_mode): void {
    if ($view_mode !== 'full' || !$resource->isBookable()) {
      return;
    }
    $url = Url::fromRoute('lab_booking.book', ['lab_resource' => $resource->id()]);
    $access = $url->access(NULL, TRUE);
    $build['book'] = $access->isAllowed() ? [
      '#title' => $this->t('Reserve'),
      '#url' => $url,
      '#attributes' => ['class' => ['button', 'button--primary', 'lab-book-button']],
      '#access' => $access,
    ] : [
      '#title' => $this->t('Log in to reserve'),
      '#url' => Url::fromRoute('user.login', [], ['query' => ['destination' => $resource->toUrl()->toString()]]),
      '#attributes' => ['class' => ['button', 'lab-book-button']],
      '#access' => AccessResult::allowedIf($this->currentUser->isAnonymous())
        ->addCacheContexts(['user.roles:anonymous'])
        ->inheritCacheability($access),
    ];
    $build['book'] += ['#type' => 'link', '#weight' => -100];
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

  /**
   * Implements hook_ENTITY_TYPE_predelete() for user.
   *
   * The deleted user's reservations that have not ended are cancelled, so
   * their time is free again. All of them stay in the history and pass to
   * the anonymous user, as core does with comments.
   */
  #[Hook('user_predelete')]
  public function userPredelete(UserInterface $account): void {
    $storage = $this->entityTypeManager->getStorage('lab_reservation');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('uid', $account->id())->execute();
    $system = new AnonymousUserSession();
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $reservation */
    foreach ($storage->loadMultiple($ids) as $reservation) {
      $reservation->set('uid', 0);
      if ($reservation->isActive() && $reservation->getInterval()->end > $this->time->getRequestTime()) {
        $this->workflow->apply($reservation, Action::CANCEL, $system, (string) $this->t('The account was deleted.'));
      }
      else {
        $reservation->save();
      }
    }
  }

}
