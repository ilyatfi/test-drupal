<?php

declare(strict_types=1);

namespace Drupal\lab_booking;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_core\ManagedLabs;

/**
 * Finds the reservations that wait for a user's decision.
 */
class ApprovalQueue {

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly ManagedLabs $managedLabs,
    protected readonly TimeInterface $time,
  ) {}

  /**
   * Builds the query of the pending reservations in the user's labs.
   */
  public function query(AccountInterface $account): QueryInterface {
    // requests whose start has passed wait for cron to reject them
    $query = $this->entityTypeManager->getStorage('lab_reservation')->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', ReservationInterface::PENDING)
      ->condition('start', $this->time->getRequestTime(), '>');
    $this->managedLabs->restrictQuery($query, 'resource.entity:lab_resource.lab', $account);
    return $query;
  }

  /**
   * Counts the pending reservations in the user's labs.
   */
  public function count(AccountInterface $account): int {
    return (int) $this->query($account)->count()->execute();
  }

}
