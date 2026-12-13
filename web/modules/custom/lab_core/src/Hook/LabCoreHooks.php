<?php

declare(strict_types=1);

namespace Drupal\lab_core\Hook;

use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_core\Entity\LabResourceInterface;
use Drupal\user\UserInterface;

/**
 * Entity and user hook implementations for lab_core.
 */
class LabCoreHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_entity_bundle_info().
   */
  #[Hook('entity_bundle_info')]
  public function entityBundleInfo(): array {
    return [
      'lab_resource' => [
        LabResourceInterface::ROOM => ['label' => $this->t('Room')],
        LabResourceInterface::EQUIPMENT => ['label' => $this->t('Equipment')],
      ],
    ];
  }

  /**
   * Implements hook_entity_type_alter().
   *
   * Content translation adds its pages only under an entity's own page, which
   * blackout periods do not have, so theirs go under the list of blackouts.
   */
  #[Hook('entity_type_alter')]
  public function entityTypeAlter(array &$entity_types): void {
    $path = '/admin/labres/blackouts/{lab_blackout}/translations';
    $entity_types['lab_blackout']
      ->setLinkTemplate('drupal:content-translation-overview', $path)
      ->setLinkTemplate('drupal:content-translation-add', "$path/add/{source}/{target}")
      ->setLinkTemplate('drupal:content-translation-edit', "$path/edit/{language}")
      ->setLinkTemplate('drupal:content-translation-delete', "$path/delete/{language}")
      ->set('translation', ['content_translation' => ['access_callback' => 'content_translation.manager:access']]);
  }

  /**
   * Implements hook_entity_base_field_info().
   *
   * Adds the person's full name to user accounts, because lab staff and
   * students know each other by name, not by login.
   */
  #[Hook('entity_base_field_info')]
  public function entityBaseFieldInfo(EntityTypeInterface $entity_type): array {
    if ($entity_type->id() !== 'user') {
      return [];
    }
    $fields['full_name'] = BaseFieldDefinition::create('string')
      ->setLabel($this->t('Full name'))
      ->setDescription($this->t('Shown to other users instead of the user name.'))
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -10]);
    return $fields;
  }

  /**
   * Implements hook_user_format_name_alter().
   */
  #[Hook('user_format_name_alter')]
  public function userFormatNameAlter(string &$name, AccountInterface $account): void {
    if ($account instanceof UserInterface && $account->hasField('full_name') && ($full_name = $account->get('full_name')->value)) {
      $name = $full_name;
    }
  }

}
