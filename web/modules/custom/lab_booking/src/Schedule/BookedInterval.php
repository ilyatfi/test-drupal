<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Schedule;

/**
 * The time of one reservation and how many units of the resource it uses.
 */
final readonly class BookedInterval {

  public function __construct(
    public Interval $interval,
    public int $quantity = 1,
  ) {}

  /**
   * Returns the booking with its end moved by the buffer (in seconds).
   */
  public function extend(int $buffer): BookedInterval {
    return new BookedInterval($this->interval->widen(0, $buffer), $this->quantity);
  }

}
