<?php

declare(strict_types=1);

namespace Drupal\lab_booking;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\lab_booking\Entity\Reservation;
use Drupal\lab_booking\Entity\ReservationInterface;

/**
 * Formats the time and the status of reservations for display.
 */
class ReservationFormatter {

  /**
   * Badge style of each status, matching the theme's lab-badge classes.
   */
  protected const BADGES = [
    ReservationInterface::PENDING => 'warn',
    ReservationInterface::APPROVED => 'ok',
    ReservationInterface::REJECTED => 'danger',
    ReservationInterface::CANCELLED => 'muted',
  ];

  public function __construct(
    protected readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * Formats the date and the times, such as "14.12.2026 10:00–12:00".
   *
   * A reservation never spans midnight (it must fit in one opening period),
   * so the date is given once.
   */
  public function period(ReservationInterface $reservation): string {
    $interval = $reservation->getInterval();
    return $this->dateFormatter->format($interval->start, 'custom', 'd.m.Y H:i') . '–' . $this->dateFormatter->format($interval->end, 'custom', 'H:i');
  }

  /**
   * Builds the status badge.
   */
  public function status(ReservationInterface $reservation): array {
    $status = $reservation->getStatus();
    return [
      '#type' => 'html_tag',
      '#tag' => 'span',
      '#value' => Reservation::statusOptions()[$status] ?? $status,
      '#attributes' => ['class' => ['lab-badge', 'lab-badge--' . (self::BADGES[$status] ?? 'muted')]],
    ];
  }

}
