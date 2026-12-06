<?php

declare(strict_types=1);

namespace Drupal\lab_core\Plugin\EntityReferenceSelection;

use Drupal\Core\Entity\Attribute\EntityReferenceSelection;
use Drupal\Core\Entity\Plugin\EntityReferenceSelection\DefaultSelection;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\lab_core\ManagedLabs;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Offers only laboratories (or their resources) the current user manages.
 *
 * Reference validation uses the same query, so a lab manager cannot attach
 * an entity to another laboratory even by crafting the form submission.
 */
#[EntityReferenceSelection(
  id: 'lab_managed',
  label: new TranslatableMarkup('Managed laboratories'),
  entity_types: ['lab', 'lab_resource'],
  group: 'lab_managed',
  weight: 0,
)]
class ManagedLabSelection extends DefaultSelection {

  /**
   * The managed laboratories service.
   */
  protected ManagedLabs $managedLabs;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->managedLabs = $container->get(ManagedLabs::class);
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['sort' => ['field' => 'name', 'direction' => 'ASC']] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  protected function buildEntityQuery($match = NULL, $match_operator = 'CONTAINS') {
    $query = parent::buildEntityQuery($match, $match_operator);
    $field = $this->configuration['target_type'] === 'lab' ? 'id' : 'lab';
    $this->managedLabs->restrictQuery($query, $field, $this->currentUser);
    return $query;
  }

}
