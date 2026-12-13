<?php

declare(strict_types=1);

namespace Drupal\lab_core;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Language\LanguageInterface;
use Drupal\lab_core\Entity\LabResourceInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders laboratories; the full view also lists the lab's resources.
 */
class LabViewBuilder extends EntityViewBuilder {

  /**
   * The resource storage.
   */
  protected EntityStorageInterface $resourceStorage;

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    $instance = parent::createInstance($container, $entity_type);
    $instance->resourceStorage = $container->get('entity_type.manager')->getStorage('lab_resource');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function alterBuild(array &$build, EntityInterface $entity, EntityViewDisplayInterface $display, $view_mode): void {
    parent::alterBuild($build, $entity, $display, $view_mode);
    if ($view_mode !== 'full') {
      return;
    }
    $ids = $this->resourceStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('lab', $entity->id())
      ->condition('service_status', LabResourceInterface::RETIRED, '<>')
      ->sort('type', 'DESC')
      // by the names the cards show, as in the catalogue
      ->sort('name', 'ASC', $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId())
      ->sort('name')
      ->execute();
    $build['resources'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['lab-card-grid']],
      '#weight' => 50,
      '#cache' => ['tags' => ['lab_resource_list']],
    ];
    foreach ($this->resourceStorage->loadMultiple($ids) as $id => $resource) {
      $build['resources'][$id] = ['#theme' => 'lab_resource_card', '#resource' => $resource];
    }
  }

}
