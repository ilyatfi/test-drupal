<?php

declare(strict_types=1);

namespace Drupal\lab_core;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Answers which laboratories a user may manage.
 */
class ManagedLabs {

  /**
   * Laboratory IDs per user ID, filled on first use.
   *
   * @var array<int, int[]>
   */
  protected array $cache = [];

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Checks whether the account manages every laboratory.
   */
  public function managesAll(AccountInterface $account): bool {
    return $account->hasPermission('administer lab resources');
  }

  /**
   * Returns the IDs of the laboratories the account is a manager of.
   *
   * @return int[]
   *   The laboratory IDs.
   */
  public function ids(AccountInterface $account): array {
    $uid = (int) $account->id();
    if (!isset($this->cache[$uid])) {
      $ids = !$account->hasPermission('manage own lab resources') ? [] : $this->entityTypeManager->getStorage('lab')
        ->getQuery()
        ->accessCheck(FALSE)
        ->condition('managers', $uid)
        ->execute();
      $this->cache[$uid] = array_map('intval', array_values($ids));
    }
    return $this->cache[$uid];
  }

  /**
   * Limits an entity query to the laboratories the account manages.
   *
   * @param \Drupal\Core\Entity\Query\QueryInterface $query
   *   The query to restrict.
   * @param string $field
   *   The field holding the laboratory ID ("id" for laboratories themselves).
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The user the query runs for.
   */
  public function restrictQuery(QueryInterface $query, string $field, AccountInterface $account): void {
    if (!$this->managesAll($account)) {
      // [0] never matches, so a user without labs gets an empty result
      $query->condition($field, $this->ids($account) ?: [0], 'IN');
    }
  }

}
