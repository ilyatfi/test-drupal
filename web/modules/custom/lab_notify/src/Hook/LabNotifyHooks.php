<?php

declare(strict_types=1);

namespace Drupal\lab_notify\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\lab_notify\Notifier;
use Drupal\lab_notify\ReservationMail;

/**
 * Mail and cron hooks of lab_notify.
 */
class LabNotifyHooks {

  public function __construct(
    protected readonly Notifier $notifier,
    protected readonly ReservationMail $reservationMail,
  ) {}

  /**
   * Implements hook_mail().
   */
  #[Hook('mail')]
  public function mail(string $key, array &$message, array $params): void {
    $this->reservationMail->build($key, $message, $params);
  }

  /**
   * Implements hook_cron().
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->notifier->queueReminders();
  }

}
