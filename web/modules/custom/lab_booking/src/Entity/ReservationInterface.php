<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Entity;

use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_core\Entity\LabOwnedInterface;
use Drupal\lab_core\Entity\LabResourceInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Provides an interface for reservations of one resource.
 */
interface ReservationInterface extends LabOwnedInterface, EntityOwnerInterface, EntityChangedInterface {

  /**
   * Status: waiting for a lab manager's decision.
   */
  public const PENDING = 'pending';

  /**
   * Status: confirmed.
   */
  public const APPROVED = 'approved';

  /**
   * Status: declined by a lab manager.
   */
  public const REJECTED = 'rejected';

  /**
   * Status: withdrawn by the user or a manager.
   */
  public const CANCELLED = 'cancelled';

  /**
   * Statuses that keep the time slot occupied.
   */
  public const ACTIVE = [self::PENDING, self::APPROVED];

  /**
   * Returns the booked resource.
   */
  public function getResource(): ?LabResourceInterface;

  /**
   * Returns the booked time.
   */
  public function getInterval(): Interval;

  /**
   * Returns the number of units booked from the resource's pool.
   */
  public function getQuantity(): int;

  /**
   * Returns the status (one of the status constants).
   */
  public function getStatus(): string;

  /**
   * Checks whether the reservation still occupies its time slot.
   */
  public function isActive(): bool;

}
