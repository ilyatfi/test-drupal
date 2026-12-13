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
use Drupal\lab_core\Access\LabOwnedAccessControlHandler;
use Drupal\lab_core\BlackoutListBuilder;
use Drupal\lab_core\Form\LabEntityForm;
use Drupal\user\EntityOwnerInterface;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines a blackout period when a laboratory or a resource cannot be booked.
 */
#[ContentEntityType(
  id: 'lab_blackout',
  label: new TranslatableMarkup('Blackout period'),
  label_collection: new TranslatableMarkup('Blackout periods'),
  label_singular: new TranslatableMarkup('blackout period'),
  label_plural: new TranslatableMarkup('blackout periods'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'langcode' => 'langcode',
    'label' => 'reason',
    'owner' => 'uid',
  ],
  handlers: [
    'list_builder' => BlackoutListBuilder::class,
    'access' => LabOwnedAccessControlHandler::class,
    'form' => [
      'default' => LabEntityForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  links: [
    'add-form' => '/admin/labres/blackouts/add',
    'edit-form' => '/admin/labres/blackouts/{lab_blackout}/edit',
    'delete-form' => '/admin/labres/blackouts/{lab_blackout}/delete',
    'collection' => '/admin/labres/blackouts',
  ],
  admin_permission: 'administer lab resources',
  collection_permission: 'manage own lab resources',
  base_table: 'lab_blackout',
  data_table: 'lab_blackout_field_data',
  translatable: TRUE,
  label_count: [
    'singular' => '@count blackout period',
    'plural' => '@count blackout periods',
  ],
  constraints: [
    'LabInterval' => [],
    'ResourceInLab' => [],
  ],
)]
class Blackout extends ContentEntityBase implements LabOwnedInterface, EntityOwnerInterface {

  use EntityOwnerTrait;
  use TranslatedReferenceTrait;

  /**
   * {@inheritdoc}
   */
  public function getLab(): ?LabInterface {
    /** @var \Drupal\lab_core\Entity\LabInterface|null */
    return $this->translatedReference('lab');
  }

  /**
   * Returns the blocked resource, or NULL when the whole laboratory is closed.
   */
  public function getResource(): ?LabResourceInterface {
    /** @var \Drupal\lab_core\Entity\LabResourceInterface|null */
    return $this->translatedReference('resource');
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    /** @var \Drupal\Core\Field\BaseFieldDefinition[] $fields */
    $fields = parent::baseFieldDefinitions($entity_type) + static::ownerBaseFieldDefinitions($entity_type);

    $fields['reason'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Reason'))
      ->setDescription(new TranslatableMarkup('For example: holidays, renovation, open day.'))
      ->setRequired(TRUE)
      ->setTranslatable(TRUE)
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 0]);

    $fields['lab'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Laboratory'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'lab')
      ->setSetting('handler', 'lab_managed')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 1]);

    $fields['resource'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Resource'))
      ->setDescription(new TranslatableMarkup('Leave empty to close the whole laboratory.'))
      ->setSetting('target_type', 'lab_resource')
      ->setSetting('handler', 'lab_managed')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 2]);

    $fields['start'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(new TranslatableMarkup('Start'))
      ->setRequired(TRUE)
      ->setDisplayOptions('form', ['type' => 'datetime_timestamp', 'weight' => 3]);

    $fields['end'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(new TranslatableMarkup('End'))
      ->setRequired(TRUE)
      ->setDisplayOptions('form', ['type' => 'datetime_timestamp', 'weight' => 4]);

    $fields['uid']->setLabel(new TranslatableMarkup('Created by'));

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'));

    return $fields;
  }

}
