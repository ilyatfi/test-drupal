<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Validation;

use Drupal\Core\Session\AccountInterface;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_core\Entity\LabResourceInterface;

/**
 * A reservation to be checked: who wants which resource, when and how much.
 */
final readonly class ReservationRequest {

  /**
   * Builds the request.
   *
   * @param \Drupal\lab_core\Entity\LabResourceInterface $resource
   *   The resource to book.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The user the reservation is for.
   * @param \Drupal\lab_booking\Schedule\Interval $interval
   *   The requested time.
   * @param int $quantity
   *   Units of an equipment pool.
   * @param int|null $participants
   *   People who will use a room, if given.
   * @param int|null $reservationId
   *   The reservation being changed; it is left out of conflict and quota
   *   checks so it does not collide with itself.
   */
  public function __construct(
    public LabResourceInterface $resource,
    public AccountInterface $account,
    public Interval $interval,
    public int $quantity = 1,
    public ?int $participants = NULL,
    public ?int $reservationId = NULL,
  ) {}

  /**
   * Builds the request from a new or changed reservation.
   */
  public static function fromReservation(ReservationInterface $reservation): self {
    $participants = $reservation->get('participants')->value;
    return new self(
      $reservation->getResource(),
      $reservation->getOwner(),
      $reservation->getInterval(),
      $reservation->getQuantity(),
      $participants === NULL || $participants === '' ? NULL : (int) $participants,
      $reservation->isNew() ? NULL : (int) $reservation->id(),
    );
  }

}
