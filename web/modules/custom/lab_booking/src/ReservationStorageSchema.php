<?php

declare(strict_types=1);

namespace Drupal\lab_booking;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;

/**
 * Adds the indexes the scheduling queries need to the reservation table.
 */
class ReservationStorageSchema extends SqlContentEntityStorageSchema {

  /**
   * {@inheritdoc}
   */
  protected function getEntitySchema(ContentEntityTypeInterface $entity_type, $reset = FALSE) {
    $schema = parent::getEntitySchema($entity_type, $reset);
    $schema['lab_reservation']['indexes'] += [
      // conflict search (A1): bookings of a resource around a time
      'lab_reservation__resource_time' => ['resource', 'start', 'end'],
      // weekly quota (A7): bookings of a user around a time
      'lab_reservation__uid_time' => ['uid', 'start'],
    ];
    return $schema;
  }

}
