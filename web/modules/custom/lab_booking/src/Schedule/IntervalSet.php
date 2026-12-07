<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Schedule;

/**
 * A sorted list of disjoint intervals, the working structure of A3.
 *
 * @implements \IteratorAggregate<int, \Drupal\lab_booking\Schedule\Interval>
 */
final readonly class IntervalSet implements \IteratorAggregate, \Countable {

  /**
   * The intervals, sorted by start, never overlapping or touching.
   *
   * @var \Drupal\lab_booking\Schedule\Interval[]
   */
  private array $intervals;

  /**
   * Builds the set; overlapping and touching intervals are merged.
   */
  public function __construct(Interval ...$intervals) {
    usort($intervals, fn(Interval $a, Interval $b) => $a->start <=> $b->start);
    $merged = [];
    foreach ($intervals as $interval) {
      $last = count($merged) - 1;
      if ($last >= 0 && $interval->start <= $merged[$last]->end) {
        $merged[$last] = new Interval($merged[$last]->start, max($merged[$last]->end, $interval->end));
      }
      else {
        $merged[] = $interval;
      }
    }
    $this->intervals = $merged;
  }

  /**
   * Returns the parts of this set that the other set does not cover.
   *
   * Both lists are sorted, so one pass with two pointers is enough.
   */
  public function subtract(IntervalSet $other): IntervalSet {
    $cuts = $other->intervals;
    $result = [];
    $i = 0;
    foreach ($this->intervals as $interval) {
      // cuts that end before this interval also end before all later ones
      while (isset($cuts[$i]) && $cuts[$i]->end <= $interval->start) {
        $i++;
      }
      $start = $interval->start;
      for ($j = $i; isset($cuts[$j]) && $cuts[$j]->start < $interval->end; $j++) {
        if ($cuts[$j]->start > $start) {
          $result[] = new Interval($start, $cuts[$j]->start);
        }
        $start = max($start, $cuts[$j]->end);
      }
      if ($start < $interval->end) {
        $result[] = new Interval($start, $interval->end);
      }
    }
    return new IntervalSet(...$result);
  }

  /**
   * Returns the parts of the set that fall inside the window.
   */
  public function clip(Interval $window): IntervalSet {
    return new IntervalSet(...array_filter(array_map(
      fn(Interval $interval) => $interval->intersect($window),
      $this->intervals,
    )));
  }

  /**
   * Checks whether one interval of the set contains the given interval.
   */
  public function covers(Interval $interval): bool {
    foreach ($this->intervals as $candidate) {
      if ($candidate->contains($interval)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Keeps only the intervals that last at least the given seconds.
   */
  public function withMinDuration(int $seconds): IntervalSet {
    return new IntervalSet(...array_filter(
      $this->intervals,
      fn(Interval $interval) => $interval->duration() >= $seconds,
    ));
  }

  /**
   * Returns the total length of all intervals in seconds.
   */
  public function duration(): int {
    return array_sum(array_map(fn(Interval $interval) => $interval->duration(), $this->intervals));
  }

  /**
   * Returns the intervals as a list.
   *
   * @return \Drupal\lab_booking\Schedule\Interval[]
   *   The sorted intervals.
   */
  public function toArray(): array {
    return $this->intervals;
  }

  /**
   * {@inheritdoc}
   */
  public function getIterator(): \ArrayIterator {
    return new \ArrayIterator($this->intervals);
  }

  /**
   * {@inheritdoc}
   */
  public function count(): int {
    return count($this->intervals);
  }

}
