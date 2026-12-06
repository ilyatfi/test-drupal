<?php

declare(strict_types=1);

namespace Drupal\lab_core;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists laboratory entities, limited to the labs the current user manages.
 */
abstract class LabEntityListBuilder extends EntityListBuilder {

  /**
   * The field that holds the laboratory ID.
   */
  protected string $labField = 'lab';

  /**
   * The field and direction to sort by.
   */
  protected array $sort = ['name', 'ASC'];

  /**
   * {@inheritdoc}
   */
  protected $limit = 25;

  /**
   * The managed laboratories service.
   */
  protected ManagedLabs $managedLabs;

  /**
   * The current user.
   */
  protected AccountInterface $currentUser;

  /**
   * The date formatter.
   */
  protected DateFormatterInterface $dateFormatter;

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    $instance = parent::createInstance($container, $entity_type);
    $instance->managedLabs = $container->get(ManagedLabs::class);
    $instance->currentUser = $container->get('current_user');
    $instance->dateFormatter = $container->get('date.formatter');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function getEntityIds(): array {
    $query = $this->getStorage()->getQuery()
      ->accessCheck(TRUE)
      ->sort(...$this->sort)
      ->pager($this->limit);
    $this->managedLabs->restrictQuery($query, $this->labField, $this->currentUser);
    return $query->execute();
  }

  /**
   * Formats a timestamp field value for a table cell.
   */
  protected function formatTime(int|string|null $timestamp): string {
    return $timestamp ? $this->dateFormatter->format((int) $timestamp, 'short') : '';
  }

}
