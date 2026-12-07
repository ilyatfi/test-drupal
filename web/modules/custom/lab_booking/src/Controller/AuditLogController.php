<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\lab_booking\AuditLog;

/**
 * Shows the audit log of all reservations.
 */
class AuditLogController extends ControllerBase {

  /**
   * Log entries per page.
   */
  protected const PAGE_SIZE = 50;

  public function __construct(
    protected readonly AuditLog $auditLog,
  ) {}

  /**
   * Builds the log page, newest entries first.
   */
  public function page(): array {
    return [
      'log' => $this->auditLog->table($this->auditLog->latest(self::PAGE_SIZE), TRUE),
      'pager' => ['#type' => 'pager'],
      // every log entry comes with a saved reservation
      '#cache' => ['tags' => ['lab_reservation_list']],
    ];
  }

}
