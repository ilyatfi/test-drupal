<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Access;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityHandlerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\lab_booking\Policy\PolicyResolver;
use Drupal\lab_booking\Workflow\ReservationStateMachine as Action;
use Drupal\lab_core\Access\LabOwnedAccessControlHandler;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Controls access to reservations.
 *
 * Requesters see their reservations and may change or cancel them until the
 * deadline of their policy. Lab managers (in their own labs) and
 * administrators see every reservation, decide on pending ones and may cancel
 * any reservation that has not ended. Nobody deletes reservations, so the
 * audit log stays complete.
 */
final class ReservationAccessControlHandler extends LabOwnedAccessControlHandler implements EntityHandlerInterface {

  public function __construct(
    EntityTypeInterface $entity_type,
    protected readonly PolicyResolver $policies,
    protected readonly TimeInterface $time,
  ) {
    parent::__construct($entity_type);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static($entity_type, $container->get(PolicyResolver::class), $container->get('datetime.time'));
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $entity */
    $manage = parent::checkAccess($entity, $operation, $account);
    // reservations of deleted users belong to the anonymous user, who is
    // nobody's own
    $own = AccessResult::allowedIf($account->isAuthenticated() && (int) $entity->getOwnerId() === (int) $account->id())
      ->cachePerUser()
      ->addCacheableDependency($entity);
    $now = $this->time->getRequestTime();
    // the status must allow the action, and the time must be right
    $possible = fn(string $action, bool $in_time = TRUE) => AccessResult::allowedIf($in_time && Action::can($action, $entity->getStatus()))
      // the answer changes with the clock, so it is never cached
      ->setCacheMaxAge(0);
    $before_deadline = fn() => $now < $this->policies->changeDeadline($entity);
    $interval = $entity->getInterval();

    return match ($operation) {
      'view' => $own->orIf($manage),
      'update' => $own->andIf($possible(Action::CHANGE, $before_deadline())),
      'cancel' => $own->andIf($possible(Action::CANCEL, $before_deadline()))
        ->orIf($manage->andIf($possible(Action::CANCEL, $now < $interval->end))),
      'approve' => $manage->andIf($possible(Action::APPROVE, $now < $interval->start)),
      'reject' => $manage->andIf($possible(Action::REJECT)),
      default => AccessResult::neutral(),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    return AccessResult::allowedIfHasPermission($account, 'book lab resources');
  }

}
