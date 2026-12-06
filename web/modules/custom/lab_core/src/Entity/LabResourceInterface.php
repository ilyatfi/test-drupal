<?php

declare(strict_types=1);

namespace Drupal\lab_core\Entity;

use Drupal\Core\Entity\EntityChangedInterface;

/**
 * Provides an interface for bookable resources (rooms and equipment).
 */
interface LabResourceInterface extends LabOwnedInterface, EntityChangedInterface {

  /**
   * Bundle of rooms.
   */
  public const ROOM = 'room';

  /**
   * Bundle of equipment items and pools.
   */
  public const EQUIPMENT = 'equipment';

  /**
   * Service status: in normal use.
   */
  public const AVAILABLE = 'available';

  /**
   * Service status: temporarily in maintenance.
   */
  public const MAINTENANCE = 'maintenance';

  /**
   * Service status: broken, waiting for repair.
   */
  public const OUT_OF_ORDER = 'out_of_order';

  /**
   * Service status: permanently withdrawn.
   */
  public const RETIRED = 'retired';

  /**
   * Checks whether the resource is a room.
   */
  public function isRoom(): bool;

  /**
   * Returns the service status (one of the status constants).
   */
  public function getServiceStatus(): string;

  /**
   * Checks whether the resource can be booked right now.
   */
  public function isBookable(): bool;

  /**
   * Checks whether reservations need a manager's approval.
   */
  public function requiresApproval(): bool;

  /**
   * Returns the number of identical units (1 for rooms and single items).
   */
  public function getQuantity(): int;

  /**
   * Returns the shortest allowed reservation in minutes.
   */
  public function getMinDuration(): int;

  /**
   * Returns the longest allowed reservation in minutes.
   */
  public function getMaxDuration(): int;

  /**
   * Returns the buffer kept free after each reservation, in minutes.
   */
  public function getBuffer(): int;

  /**
   * Returns the equipment type, if the resource is equipment.
   */
  public function getEquipmentType(): ?EquipmentTypeInterface;

}
