<?php

declare(strict_types=1);

namespace Drupal\lab_booking;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\lab_booking\Entity\ReservationInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists the current user's reservations ("My reservations").
 *
 * Its operations (change, cancel, approve, reject) are also the action
 * buttons on the reservation page.
 */
class ReservationListBuilder extends EntityListBuilder {

  /**
   * Past reservations per page.
   */
  protected const PAST_PAGE_SIZE = 20;

  /**
   * The reservation formatter.
   */
  protected ReservationFormatter $formatter;

  /**
   * The user whose reservations are listed.
   */
  protected AccountInterface $currentUser;

  /**
   * The time service.
   */
  protected TimeInterface $time;

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    $builder = parent::createInstance($container, $entity_type);
    $builder->formatter = $container->get(ReservationFormatter::class);
    $builder->currentUser = $container->get('current_user');
    $builder->time = $container->get('datetime.time');
    return $builder;
  }

  /**
   * {@inheritdoc}
   */
  public function render(): array {
    $now = $this->time->getRequestTime();
    $query = fn() => $this->getStorage()->getQuery()
      ->accessCheck(TRUE)
      ->condition('uid', $this->currentUser->id());
    $upcoming = $query()
      ->condition('end', $now, '>')
      ->condition('status', ReservationInterface::ACTIVE, 'IN');
    // cancelled and rejected requests go to the history before their time
    $past = $query();
    $past->condition($past->orConditionGroup()
      ->condition('end', $now, '<=')
      ->condition('status', ReservationInterface::ACTIVE, 'NOT IN'));
    return [
      'book' => [
        '#type' => 'link',
        '#title' => $this->t('Book a resource'),
        '#url' => Url::fromRoute('lab_core.catalogue'),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
      'upcoming' => $this->table(
        $this->t('Upcoming'),
        $upcoming->sort('start')->execute(),
        $this->t('You have no upcoming reservations.'),
      ),
      'past' => $this->table(
        $this->t('Past and cancelled'),
        $past->sort('start', 'DESC')->pager(self::PAST_PAGE_SIZE)->execute(),
        $this->t('You have no past or cancelled reservations.'),
      ),
      'pager' => ['#type' => 'pager'],
      // what is upcoming and what may still be cancelled changes with the clock
      '#cache' => ['contexts' => ['user'], 'tags' => ['lab_reservation_list'], 'max-age' => 0],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'time' => $this->t('Time'),
      'resource' => $this->t('Resource'),
      'purpose' => $this->t('Purpose'),
      'status' => $this->t('Status'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $entity */
    return [
      'time' => $this->formatter->period($entity),
      'resource' => $entity->getResource()?->toLink(),
      'purpose' => $entity->toLink(),
      'status' => ['data' => $this->formatter->status($entity)],
    ] + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   *
   * Each operation is offered only while the access handler allows it.
   */
  protected function getDefaultOperations(EntityInterface $entity, ?CacheableMetadata $cacheability = NULL): array {
    // decisions first, cancelling last
    $actions = [
      'approve' => ['approve-form', $this->t('Approve')],
      'reject' => ['reject-form', $this->t('Reject')],
      'update' => ['edit-form', $this->t('Change')],
      'cancel' => ['cancel-form', $this->t('Cancel reservation')],
    ];
    $operations = [];
    foreach ($actions as $operation => [$rel, $title]) {
      $access = $entity->access($operation, NULL, TRUE);
      $cacheability?->addCacheableDependency($access);
      if ($access->isAllowed()) {
        $operations[$operation] = ['title' => $title, 'url' => $entity->toUrl($rel)];
      }
    }
    return $operations;
  }

  /**
   * Builds a table of reservations.
   *
   * @param \Stringable $caption
   *   The table caption.
   * @param array<int|string> $ids
   *   The reservation IDs, in display order.
   * @param \Stringable $empty
   *   The text shown when there are none.
   */
  protected function table(\Stringable $caption, array $ids, \Stringable $empty): array {
    return [
      '#type' => 'table',
      '#caption' => $caption,
      '#header' => $this->buildHeader(),
      '#rows' => array_map($this->buildRow(...), $this->getStorage()->loadMultiple($ids)),
      '#empty' => $empty,
      '#attributes' => ['class' => ['lab-reservations']],
    ];
  }

}
