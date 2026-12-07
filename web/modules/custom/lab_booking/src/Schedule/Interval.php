<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Schedule;

/**
 * A half-open time interval [start, end) in Unix timestamps.
 *
 * Half-open means the end moment is not part of the interval, so a booking
 * that ends at 10:00 and one that starts at 10:00 do not overlap.
 */
final readonly class Interval {

  public function __construct(
    public int $start,
    public int $end,
  ) {
    if ($end <= $start) {
      throw new \InvalidArgumentException("An interval must end after it starts ($start, $end).");
    }
  }

  /**
   * Returns the length in seconds.
   */
  public function duration(): int {
    return $this->end - $this->start;
  }

  /**
   * Checks whether the two intervals share at least one moment.
   */
  public function overlaps(Interval $other): bool {
    return $this->start < $other->end && $other->start < $this->end;
  }

  /**
   * Checks whether the other interval lies completely inside this one.
   */
  public function contains(Interval $other): bool {
    return $this->start <= $other->start && $other->end <= $this->end;
  }

  /**
   * Returns the common part of both intervals, or NULL if they do not overlap.
   */
  public function intersect(Interval $other): ?Interval {
    return $this->overlaps($other)
      ? new Interval(max($this->start, $other->start), min($this->end, $other->end))
      : NULL;
  }

  /**
   * Returns the interval widened by the given seconds before and after.
   */
  public function widen(int $before, int $after): Interval {
    return new Interval($this->start - $before, $this->end + $after);
  }

}
