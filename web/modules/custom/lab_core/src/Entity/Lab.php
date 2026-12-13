<?php

declare(strict_types=1);

namespace Drupal\lab_core\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityPublishedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\lab_core\Access\LabAccessControlHandler;
use Drupal\lab_core\Form\LabEntityForm;
use Drupal\lab_core\LabListBuilder;
use Drupal\lab_core\LabViewBuilder;

/**
 * Defines the laboratory entity.
 */
#[ContentEntityType(
  id: 'lab',
  label: new TranslatableMarkup('Laboratory'),
  label_collection: new TranslatableMarkup('Laboratories'),
  label_singular: new TranslatableMarkup('laboratory'),
  label_plural: new TranslatableMarkup('laboratories'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'langcode' => 'langcode',
    'label' => 'name',
    'published' => 'status',
  ],
  handlers: [
    'view_builder' => LabViewBuilder::class,
    'list_builder' => LabListBuilder::class,
    'access' => LabAccessControlHandler::class,
    'form' => [
      'default' => LabEntityForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  links: [
    'canonical' => '/lab/{lab}',
    'add-form' => '/admin/labres/labs/add',
    'edit-form' => '/admin/labres/labs/{lab}/edit',
    'delete-form' => '/admin/labres/labs/{lab}/delete',
    'collection' => '/admin/labres/labs',
  ],
  admin_permission: 'administer lab resources',
  collection_permission: 'manage own lab resources',
  base_table: 'lab',
  data_table: 'lab_field_data',
  translatable: TRUE,
  label_count: [
    'singular' => '@count laboratory',
    'plural' => '@count laboratories',
  ],
)]
class Lab extends ContentEntityBase implements LabInterface {

  use EntityChangedTrait;
  use EntityPublishedTrait;

  /**
   * {@inheritdoc}
   */
  public function getCode(): string {
    return (string) $this->get('code')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getManagerIds(): array {
    return array_map('intval', array_column($this->get('managers')->getValue(), 'target_id'));
  }

  /**
   * {@inheritdoc}
   */
  public function isManagedBy(AccountInterface $account): bool {
    return in_array((int) $account->id(), $this->getManagerIds(), TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    /** @var \Drupal\Core\Field\BaseFieldDefinition[] $fields */
    $fields = parent::baseFieldDefinitions($entity_type) + static::publishedBaseFieldDefinitions($entity_type);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Name'))
      ->setRequired(TRUE)
      ->setTranslatable(TRUE)
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 0]);

    $fields['code'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Code'))
      ->setDescription(new TranslatableMarkup('Short unique code, for example CHEM-1.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 16)
      ->addConstraint('UniqueField')
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 1, 'settings' => ['size' => 16]])
      ->setDisplayOptions('view', ['label' => 'inline', 'weight' => 1]);

    $fields['building'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Building and floor'))
      ->setTranslatable(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 2])
      ->setDisplayOptions('view', ['label' => 'inline', 'weight' => 2]);

    $fields['email'] = BaseFieldDefinition::create('email')
      ->setLabel(new TranslatableMarkup('Contact e-mail'))
      ->setDisplayOptions('form', ['type' => 'email_default', 'weight' => 3])
      ->setDisplayOptions('view', ['type' => 'email_mailto', 'label' => 'inline', 'weight' => 3]);

    $fields['managers'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Managers'))
      ->setDescription(new TranslatableMarkup('Lab managers who approve reservations and maintain the resources of this laboratory.'))
      ->setCardinality(BaseFieldDefinition::CARDINALITY_UNLIMITED)
      ->setSetting('target_type', 'user')
      ->setSetting('handler', 'default:user')
      ->setSetting('handler_settings', [
        'include_anonymous' => FALSE,
        'filter' => ['type' => 'role', 'role' => ['lab_manager' => 'lab_manager']],
      ])
      ->setDisplayOptions('form', ['type' => 'options_buttons', 'weight' => 4])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_label',
        'label' => 'inline',
        'weight' => 4,
        'settings' => ['link' => FALSE],
      ]);

    $fields['description'] = BaseFieldDefinition::create('text_long')
      ->setLabel(new TranslatableMarkup('Description'))
      ->setTranslatable(TRUE)
      ->setDisplayOptions('form', ['type' => 'text_textarea', 'weight' => 5])
      ->setDisplayOptions('view', ['label' => 'hidden', 'weight' => 5]);

    $fields['photo'] = BaseFieldDefinition::create('image')
      ->setLabel(new TranslatableMarkup('Photo'))
      ->setTranslatable(TRUE)
      ->setSetting('file_directory', 'labres/labs')
      ->setSetting('file_extensions', 'png jpg jpeg webp')
      ->setSetting('alt_field_required', FALSE)
      ->setDisplayOptions('form', ['type' => 'image_image', 'weight' => 6])
      ->setDisplayOptions('view', [
        'type' => 'image',
        'label' => 'hidden',
        'weight' => 0,
        'settings' => ['image_style' => 'lab_photo'],
      ]);

    $fields['path'] = BaseFieldDefinition::create('path')
      ->setLabel(new TranslatableMarkup('URL alias'))
      ->setComputed(TRUE)
      ->setTranslatable(TRUE)
      ->setDisplayOptions('form', ['type' => 'path', 'weight' => 20]);

    // a laboratory works in every language or in none
    $fields['status']
      ->setTranslatable(FALSE)
      ->setLabel(new TranslatableMarkup('Active', [], ['context' => 'Laboratory']))
      ->setDescription(new TranslatableMarkup('Inactive laboratories are hidden from the catalogue.'))
      ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 10]);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'));

    return $fields;
  }

}
