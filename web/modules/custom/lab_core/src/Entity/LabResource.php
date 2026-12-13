<?php

declare(strict_types=1);

namespace Drupal\lab_core\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\lab_core\Access\LabOwnedAccessControlHandler;
use Drupal\lab_core\Form\LabResourceForm;
use Drupal\lab_core\LabResourceListBuilder;
use Drupal\lab_core\LabResourceViewBuilder;

/**
 * Defines the bookable resource entity with the bundles room and equipment.
 */
#[ContentEntityType(
  id: 'lab_resource',
  label: new TranslatableMarkup('Resource'),
  label_collection: new TranslatableMarkup('Resources'),
  label_singular: new TranslatableMarkup('resource'),
  label_plural: new TranslatableMarkup('resources'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'bundle' => 'type',
    'langcode' => 'langcode',
    'label' => 'name',
  ],
  handlers: [
    'view_builder' => LabResourceViewBuilder::class,
    'list_builder' => LabResourceListBuilder::class,
    'access' => LabOwnedAccessControlHandler::class,
    'form' => [
      'default' => LabResourceForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  links: [
    'canonical' => '/resource/{lab_resource}',
    'add-page' => '/admin/labres/resources/add',
    'add-form' => '/admin/labres/resources/add/{type}',
    'edit-form' => '/admin/labres/resources/{lab_resource}/edit',
    'delete-form' => '/admin/labres/resources/{lab_resource}/delete',
    'collection' => '/admin/labres/resources',
  ],
  admin_permission: 'administer lab resources',
  collection_permission: 'manage own lab resources',
  bundle_label: new TranslatableMarkup('Resource kind'),
  base_table: 'lab_resource',
  data_table: 'lab_resource_field_data',
  translatable: TRUE,
  label_count: [
    'singular' => '@count resource',
    'plural' => '@count resources',
  ],
  constraints: ['LabResourceSettings' => []],
)]
class LabResource extends ContentEntityBase implements LabResourceInterface {

  use EntityChangedTrait;
  use TranslatedReferenceTrait;

  /**
   * Fields that only make sense for one bundle, keyed by bundle.
   */
  public const BUNDLE_FIELDS = [
    self::ROOM => ['capacity', 'features'],
    self::EQUIPMENT => ['equipment_type', 'quantity', 'inventory_number', 'manufacturer', 'model'],
  ];

  /**
   * Returns the names of fields that do not apply to the given bundle.
   *
   * @return string[]
   *   The field names.
   */
  public static function fieldsHiddenFor(string $bundle): array {
    $other = array_diff_key(self::BUNDLE_FIELDS, [$bundle => TRUE]);
    return array_merge(...array_values($other));
  }

  /**
   * Returns the labels of the service status values.
   *
   * Used as allowed_values_function so the labels are translated at runtime.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The labels keyed by status.
   */
  public static function serviceStatusOptions(): array {
    return [
      self::AVAILABLE => new TranslatableMarkup('Available'),
      self::MAINTENANCE => new TranslatableMarkup('In maintenance'),
      self::OUT_OF_ORDER => new TranslatableMarkup('Out of order'),
      self::RETIRED => new TranslatableMarkup('Retired'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage): void {
    parent::preSave($storage);
    // a room is always a single unit
    if ($this->isRoom()) {
      $this->set('quantity', 1);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getLab(): ?LabInterface {
    /** @var \Drupal\lab_core\Entity\LabInterface|null */
    return $this->translatedReference('lab');
  }

  /**
   * {@inheritdoc}
   */
  public function isRoom(): bool {
    return $this->bundle() === self::ROOM;
  }

  /**
   * {@inheritdoc}
   */
  public function getServiceStatus(): string {
    return (string) $this->get('service_status')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function isBookable(): bool {
    return $this->getServiceStatus() === self::AVAILABLE && (bool) $this->getLab()?->isPublished();
  }

  /**
   * {@inheritdoc}
   */
  public function requiresApproval(): bool {
    return (bool) $this->get('requires_approval')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getQuantity(): int {
    return max(1, (int) $this->get('quantity')->value);
  }

  /**
   * {@inheritdoc}
   */
  public function getMinDuration(): int {
    return (int) $this->get('min_duration')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getMaxDuration(): int {
    return (int) $this->get('max_duration')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getBuffer(): int {
    return (int) $this->get('buffer')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getEquipmentType(): ?EquipmentTypeInterface {
    /** @var \Drupal\lab_core\Entity\EquipmentTypeInterface|null */
    return $this->get('equipment_type')->entity;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    /** @var \Drupal\Core\Field\BaseFieldDefinition[] $fields */
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields['type']->setLabel(new TranslatableMarkup('Kind'));

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Name'))
      ->setRequired(TRUE)
      ->setTranslatable(TRUE)
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 0]);

    $fields['lab'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Laboratory'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'lab')
      ->setSetting('handler', 'lab_managed')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 1])
      ->setDisplayOptions('view', ['type' => 'entity_reference_label', 'label' => 'inline', 'weight' => 1]);

    $fields['location'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Location'))
      ->setDescription(new TranslatableMarkup('Room number or place where the equipment is kept.'))
      ->setTranslatable(TRUE)
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 2])
      ->setDisplayOptions('view', ['label' => 'inline', 'weight' => 2]);

    $fields['equipment_type'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Equipment type'))
      ->setSetting('target_type', 'lab_equipment_type')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 3])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_label',
        'label' => 'inline',
        'weight' => 3,
        'settings' => ['link' => FALSE],
      ]);

    $fields['capacity'] = static::integerField(new TranslatableMarkup('Seats'), 4)
      ->setDescription(new TranslatableMarkup('How many people the room holds.'));

    $fields['quantity'] = static::integerField(new TranslatableMarkup('Units'), 4)
      ->setDescription(new TranslatableMarkup('Number of identical units that can be booked at the same time (a pool).'))
      ->setSetting('min', 1)
      ->setDefaultValue(1);

    $fields['features'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Features'))
      ->setCardinality(BaseFieldDefinition::CARDINALITY_UNLIMITED)
      ->setSetting('target_type', 'taxonomy_term')
      ->setSetting('handler_settings', ['target_bundles' => ['lab_room_feature' => 'lab_room_feature']])
      ->setDisplayOptions('form', ['type' => 'options_buttons', 'weight' => 5])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_label',
        'label' => 'inline',
        'weight' => 5,
        'settings' => ['link' => FALSE],
      ]);

    $fields['inventory_number'] = static::shortText(new TranslatableMarkup('Inventory number'), 6);
    $fields['manufacturer'] = static::shortText(new TranslatableMarkup('Manufacturer'), 7);
    $fields['model'] = static::shortText(new TranslatableMarkup('Model'), 8);

    $fields['description'] = BaseFieldDefinition::create('text_long')
      ->setLabel(new TranslatableMarkup('Description'))
      ->setTranslatable(TRUE)
      ->setDisplayOptions('form', ['type' => 'text_textarea', 'weight' => 9])
      ->setDisplayOptions('view', ['label' => 'hidden', 'weight' => 20]);

    $fields['photo'] = BaseFieldDefinition::create('image')
      ->setLabel(new TranslatableMarkup('Photo'))
      ->setTranslatable(TRUE)
      ->setSetting('file_directory', 'labres/resources')
      ->setSetting('file_extensions', 'png jpg jpeg webp')
      ->setSetting('alt_field_required', FALSE)
      ->setDisplayOptions('form', ['type' => 'image_image', 'weight' => 10])
      ->setDisplayOptions('view', [
        'type' => 'image',
        'label' => 'hidden',
        'weight' => 0,
        'settings' => ['image_style' => 'lab_photo'],
      ]);

    // the status and the approval are shown as badges, not as fields
    $fields['service_status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Service status'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values_function', [static::class, 'serviceStatusOptions'])
      ->setDefaultValue(self::AVAILABLE)
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 11]);

    $fields['requires_approval'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Requires approval'))
      ->setDescription(new TranslatableMarkup('Reservations wait for a lab manager to approve them.'))
      ->setDefaultValue(FALSE)
      ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 12]);

    $fields['min_duration'] = static::durationField(new TranslatableMarkup('Shortest reservation'), 13)
      ->setRequired(TRUE)
      ->setSetting('min', 5)
      ->setDefaultValue(30);

    $fields['max_duration'] = static::durationField(new TranslatableMarkup('Longest reservation'), 14)
      ->setRequired(TRUE)
      ->setSetting('min', 5)
      ->setDefaultValue(240);

    $fields['buffer'] = static::durationField(new TranslatableMarkup('Buffer after a reservation'), 15)
      ->setDescription(new TranslatableMarkup('Time kept free after each reservation for cleaning or setup.'))
      ->setSetting('min', 0)
      ->setDefaultValue(0);

    $fields['path'] = BaseFieldDefinition::create('path')
      ->setLabel(new TranslatableMarkup('URL alias'))
      ->setComputed(TRUE)
      ->setTranslatable(TRUE)
      ->setDisplayOptions('form', ['type' => 'path', 'weight' => 30]);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'));

    return $fields;
  }

  /**
   * Builds an integer field shown with an optional suffix.
   */
  protected static function integerField(TranslatableMarkup $label, int $weight, string $suffix = ''): BaseFieldDefinition {
    return BaseFieldDefinition::create('integer')
      ->setLabel($label)
      ->setSetting('unsigned', TRUE)
      ->setSetting('suffix', $suffix)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => $weight])
      ->setDisplayOptions('view', ['label' => 'inline', 'weight' => $weight]);
  }

  /**
   * Builds a field of minutes, shown as hours and minutes.
   */
  protected static function durationField(TranslatableMarkup $label, int $weight): BaseFieldDefinition {
    return static::integerField($label, $weight, ' min')
      ->setDisplayOptions('view', ['type' => 'lab_duration', 'label' => 'inline', 'weight' => $weight]);
  }

  /**
   * Builds a short single-line text field.
   */
  protected static function shortText(TranslatableMarkup $label, int $weight): BaseFieldDefinition {
    return BaseFieldDefinition::create('string')
      ->setLabel($label)
      ->setSetting('max_length', 64)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => $weight])
      ->setDisplayOptions('view', ['label' => 'inline', 'weight' => $weight]);
  }

}
