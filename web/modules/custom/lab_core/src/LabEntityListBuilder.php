<?php

declare(strict_types=1);

namespace Drupal\lab_core;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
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
   * The entity repository.
   */
  protected EntityRepositoryInterface $entityRepository;

  /**
   * The language manager.
   */
  protected LanguageManagerInterface $languageManager;

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    $instance = parent::createInstance($container, $entity_type);
    $instance->managedLabs = $container->get(ManagedLabs::class);
    $instance->currentUser = $container->get('current_user');
    $instance->dateFormatter = $container->get('date.formatter');
    $instance->entityRepository = $container->get('entity.repository');
    $instance->languageManager = $container->get('language_manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function load(): array {
    // every row is in the language of the page, as far as it is translated
    return array_map($this->entityRepository->getTranslationFromContext(...), parent::load());
  }

  /**
   * {@inheritdoc}
   */
  protected function getEntityIds(): array {
    [$field, $direction] = $this->sort;
    $query = $this->getStorage()->getQuery()->accessCheck(TRUE);
    // labels are translated, so they are sorted as the page shows them
    if ($field === $this->entityType->getKey('label')) {
      $query->sort($field, $direction, $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId());
    }
    $query->sort($field, $direction)->pager($this->limit);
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
