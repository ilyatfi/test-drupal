<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Kernel;

use Drupal\lab_booking\Entity\Policy;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests which roles the policy form offers.
 */
#[Group('lab_booking')]
#[RunTestsInSeparateProcesses]
class PolicyFormTest extends BookingKernelTestBase {

  /**
   * Only roles without a policy are offered; admin and built-in roles never.
   */
  public function testRoleOptions(): void {
    $this->createRole(['book lab resources'], 'guest_lecturer', 'Guest lecturer');
    $this->createAdminRole('admin', 'Admin');
    $this->createRole([], 'anonymous');
    $this->createRole([], 'authenticated');

    $form = $this->container->get('entity.form_builder')->getForm(Policy::create(), 'default');
    // the empty "- Select -" option comes from the required select element
    $this->assertSame(['', 'guest_lecturer'], array_keys($form['id']['#options']));
  }

}
