<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\lab_booking\Access\ReservationAccessControlHandler;
use Drupal\lab_booking\ReservationStorageSchema;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_core\Entity\LabInterface;
use Drupal\lab_core\Entity\LabResourceInterface;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines a reservation of one resource (and a quantity of its units).
 */
#[ContentEntityType(
  id: 'lab_reservation',
  label: new TranslatableMarkup('Reservation'),
  label_collection: new TranslatableMarkup('Reservations'),
  label_singular: new TranslatableMarkup('reservation'),
  label_plural: new TranslatableMarkup('reservations'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'purpose',
    'owner' => 'uid',
  ],
  handlers: [
    'access' => ReservationAccessControlHandler::class,
    'storage_schema' => ReservationStorageSchema::class,
  ],
  admin_permission: 'administer lab resources',
  base_table: 'lab_reservation',
  label_count: [
    'singular' => '@count reservation',
    'plural' => '@count reservations',
  ],
  constraints: [
    'LabInterval' => [],
  ],
)]
class Reservation extends ContentEntityBase implements ReservationInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * Returns the status labels keyed by status.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The labels.
   */
  public static function statusOptions(): array {
    return [
      self::PENDING => new TranslatableMarkup('Waiting for approval'),
      self::APPROVED => new TranslatableMarkup('Approved'),
      self::REJECTED => new TranslatableMarkup('Rejected'),
      self::CANCELLED => new TranslatableMarkup('Cancelled'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getResource(): ?LabResourceInterface {
    /** @var \Drupal\lab_core\Entity\LabResourceInterface|null */
    return $this->get('resource')->entity;
  }

  /**
   * {@inheritdoc}
   */
  public function getLab(): ?LabInterface {
    return $this->getResource()?->getLab();
  }

  /**
   * {@inheritdoc}
   */
  public function getInterval(): Interval {
    return new Interval((int) $this->get('start')->value, (int) $this->get('end')->value);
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
  public function getStatus(): string {
    return (string) $this->get('status')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function isActive(): bool {
    return in_array($this->getStatus(), self::ACTIVE, TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    /** @var \Drupal\Core\Field\BaseFieldDefinition[] $fields */
    $fields = parent::baseFieldDefinitions($entity_type) + static::ownerBaseFieldDefinitions($entity_type);

    $fields['resource'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Resource'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'lab_resource');

    $fields['start'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(new TranslatableMarkup('Start'))
      ->setRequired(TRUE);

    $fields['end'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(new TranslatableMarkup('End'))
      ->setRequired(TRUE);

    $fields['quantity'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Units'))
      ->setDescription(new TranslatableMarkup('How many units of an equipment pool are needed.'))
      ->setSetting('unsigned', TRUE)
      ->setSetting('min', 1)
      ->setDefaultValue(1);

    $fields['participants'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Participants'))
      ->setDescription(new TranslatableMarkup('How many people will use the room.'))
      ->setSetting('unsigned', TRUE);

    $fields['purpose'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Purpose'))
      ->setDescription(new TranslatableMarkup('For example: course, laboratory work or research project.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255);

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Status'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values_function', [static::class, 'statusOptions'])
      ->setDefaultValue(self::PENDING);

    $fields['uid']->setLabel(new TranslatableMarkup('Requested by'));

    $fields['decided_by'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Decided by'))
      ->setSetting('target_type', 'user');

    $fields['decision_note'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Decision note'));

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'));

    return $fields;
  }

}
