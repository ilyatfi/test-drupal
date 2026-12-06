<?php

declare(strict_types=1);

namespace Drupal\lab_core\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItem;
use Drupal\lab_core\CertificationListBuilder;
use Drupal\lab_core\Form\LabEntityForm;
use Drupal\user\EntityOwnerInterface;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines a certification that allows a user to book an equipment type.
 */
#[ContentEntityType(
  id: 'lab_certification',
  label: new TranslatableMarkup('Certification'),
  label_collection: new TranslatableMarkup('Certifications'),
  label_singular: new TranslatableMarkup('certification'),
  label_plural: new TranslatableMarkup('certifications'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'owner' => 'uid',
  ],
  handlers: [
    'list_builder' => CertificationListBuilder::class,
    'form' => [
      'default' => LabEntityForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  links: [
    'add-form' => '/admin/labres/certifications/add',
    'edit-form' => '/admin/labres/certifications/{lab_certification}/edit',
    'delete-form' => '/admin/labres/certifications/{lab_certification}/delete',
    'collection' => '/admin/labres/certifications',
  ],
  admin_permission: 'manage certifications',
  base_table: 'lab_certification',
  label_count: [
    'singular' => '@count certification',
    'plural' => '@count certifications',
  ],
)]
class Certification extends ContentEntityBase implements EntityOwnerInterface {

  use EntityOwnerTrait;

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    return (string) new TranslatableMarkup('@user: @type', [
      '@user' => $this->get('user')->entity?->label() ?? '?',
      '@type' => $this->get('equipment_type')->entity?->label() ?? '?',
    ]);
  }

  /**
   * Checks whether the certification is valid on the given day.
   *
   * @param string $date
   *   The day in Y-m-d format.
   */
  public function isValidOn(string $date): bool {
    $until = $this->get('valid_until')->value;
    return $until === NULL || $until >= $date;
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    /** @var \Drupal\Core\Field\BaseFieldDefinition[] $fields */
    $fields = parent::baseFieldDefinitions($entity_type) + static::ownerBaseFieldDefinitions($entity_type);

    $fields['user'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('User'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'user')
      ->setSetting('handler_settings', ['include_anonymous' => FALSE])
      ->setDisplayOptions('form', ['type' => 'entity_reference_autocomplete', 'weight' => 0]);

    $fields['equipment_type'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Equipment type'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'lab_equipment_type')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 1]);

    $fields['valid_until'] = BaseFieldDefinition::create('datetime')
      ->setLabel(new TranslatableMarkup('Valid until'))
      ->setDescription(new TranslatableMarkup('Leave empty if the certification does not expire.'))
      ->setSetting('datetime_type', DateTimeItem::DATETIME_TYPE_DATE)
      ->setDisplayOptions('form', ['type' => 'datetime_default', 'weight' => 2]);

    $fields['note'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Note'))
      ->setDescription(new TranslatableMarkup('For example the training course or instructor.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 3]);

    $fields['uid']->setLabel(new TranslatableMarkup('Granted by'));

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Granted on'));

    return $fields;
  }

}
