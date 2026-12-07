<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Entity;

use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\lab_booking\Policy\BookingLimits;

/**
 * Provides an interface for booking policies (one per user role).
 */
interface PolicyInterface extends ConfigEntityInterface {

  /**
   * Returns the limits defined by the policy.
   */
  public function toLimits(): BookingLimits;

}
