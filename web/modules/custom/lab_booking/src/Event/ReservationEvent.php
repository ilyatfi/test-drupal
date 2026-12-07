<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Event;

use Drupal\Component\EventDispatcher\Event;
use Drupal\Core\Session\AccountInterface;
use Drupal\lab_booking\Entity\ReservationInterface;

/**
 * Announces that a reservation was created, changed or got a new status.
 */
final class ReservationEvent extends Event {

  /**
   * The event name.
   */
  public const NAME = 'lab_booking.reservation';

  /**
   * Builds the event.
   *
   * @param \Drupal\lab_booking\Entity\ReservationInterface $reservation
   *   The saved reservation, already in its new status.
   * @param string $action
   *   The state machine action that happened.
   * @param string $from
   *   The status before; ReservationStateMachine::NEW for a new reservation.
   * @param \Drupal\Core\Session\AccountInterface $actor
   *   Who did it; the anonymous user (ID 0) stands for the system.
   * @param string|null $note
   *   The note given with the action, if any.
   * @param array<string, array{0: mixed, 1: mixed}> $changes
   *   Old and new values of the changed fields, keyed by field name.
   */
  public function __construct(
    public readonly ReservationInterface $reservation,
    public readonly string $action,
    public readonly string $from,
    public readonly AccountInterface $actor,
    public readonly ?string $note = NULL,
    public readonly array $changes = [],
  ) {}

}
