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
