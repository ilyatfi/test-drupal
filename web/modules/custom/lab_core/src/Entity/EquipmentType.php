<?php

declare(strict_types=1);

namespace Drupal\lab_core\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\lab_core\EquipmentTypeListBuilder;
use Drupal\lab_core\Form\EquipmentTypeForm;

/**
 * Defines the equipment type configuration entity.
 */
#[ConfigEntityType(
  id: 'lab_equipment_type',
  label: new TranslatableMarkup('Equipment type'),
  label_collection: new TranslatableMarkup('Equipment types'),
  label_singular: new TranslatableMarkup('equipment type'),
  label_plural: new TranslatableMarkup('equipment types'),
  config_prefix: 'equipment_type',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
  ],
  handlers: [
    'list_builder' => EquipmentTypeListBuilder::class,
    'form' => [
      'default' => EquipmentTypeForm::class,
      'delete' => EntityDeleteForm::class,
    ],
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  links: [
    'add-form' => '/admin/labres/equipment-types/add',
    'edit-form' => '/admin/labres/equipment-types/{lab_equipment_type}',
    'delete-form' => '/admin/labres/equipment-types/{lab_equipment_type}/delete',
    'collection' => '/admin/labres/equipment-types',
  ],
  admin_permission: 'administer lab resources',
  label_count: [
    'singular' => '@count equipment type',
    'plural' => '@count equipment types',
  ],
  config_export: [
    'id',
    'label',
    'description',
    'requires_certification',
  ],
)]
class EquipmentType extends ConfigEntityBase implements EquipmentTypeInterface {

  /**
   * The machine name.
   */
  protected ?string $id = NULL;

  /**
   * The human-readable name.
   */
  protected ?string $label = NULL;

  /**
   * The description.
   */
  protected string $description = '';

  /**
   * Whether booking requires a valid certification.
   */
  protected bool $requires_certification = FALSE;

  /**
   * {@inheritdoc}
   */
  public function getDescription(): string {
    return $this->description;
  }

  /**
   * {@inheritdoc}
   */
  public function requiresCertification(): bool {
    return $this->requires_certification;
  }

}
