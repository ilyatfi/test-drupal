<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Policy;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_core\Entity\LabResourceInterface;

/**
 * Decides which booking limits apply to a user and a resource.
 */
class PolicyResolver {

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Checks whether the user skips the policy limits for the resource.
   *
   * Administrators skip them everywhere, lab managers in their own labs.
   */
  public function isExempt(AccountInterface $account, LabResourceInterface $resource): bool {
    return $account->hasPermission('administer lab resources')
      || ($account->hasPermission('manage own lab resources') && (bool) $resource->getLab()?->isManagedBy($account));
  }

  /**
   * Returns the merged limits of the user's roles; NULL if none has a policy.
   */
  public function limits(AccountInterface $account): ?BookingLimits {
    /** @var \Drupal\lab_booking\Entity\PolicyInterface[] $policies */
    $policies = $this->entityTypeManager->getStorage('lab_policy')->loadMultiple($account->getRoles(TRUE));
    return BookingLimits::mostGenerous(...array_map(fn($policy) => $policy->toLimits(), array_values($policies)));
  }

  /**
   * Returns the limits the user must keep when booking the resource.
   *
   * NULL means no limits apply: the user is exempt or has no policy at all
   * (the policy rule rejects the second case).
   */
  public function applicableLimits(AccountInterface $account, LabResourceInterface $resource): ?BookingLimits {
    return $this->isExempt($account, $resource) ? NULL : $this->limits($account);
  }

  /**
   * Returns the time until which the requester may change or cancel.
   *
   * It is the start minus the cancellation hours of the requester's policy;
   * exempt users may change their reservations until the start.
   */
  public function changeDeadline(ReservationInterface $reservation): int {
    $limits = $this->applicableLimits($reservation->getOwner(), $reservation->getResource());
    return $reservation->getInterval()->start - ($limits->cancelHours ?? 0) * 3600;
  }

  /**
   * Checks whether a new reservation must wait for a manager's approval.
   */
  public function needsApproval(AccountInterface $account, LabResourceInterface $resource): bool {
    return $resource->requiresApproval()
      && !$this->isExempt($account, $resource)
      && !$this->limits($account)?->autoApprove;
  }

}
