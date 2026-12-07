<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Kernel;

use Drupal\lab_booking\Entity\Policy;
use Drupal\lab_booking\Policy\BookingLimits;
use Drupal\lab_booking\Policy\PolicyResolver;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests which limits apply to whom and who needs approval.
 */
#[Group('lab_booking')]
#[RunTestsInSeparateProcesses]
class PolicyResolverTest extends BookingKernelTestBase {

  /**
   * The resolver under test.
   */
  protected PolicyResolver $policies;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->policies = $this->container->get(PolicyResolver::class);
  }

  /**
   * Limits come from the user's roles, the most generous one wins.
   */
  public function testLimits(): void {
    $student = new BookingLimits(14, 2, 4, 10, 2, FALSE);
    $researcher = new BookingLimits(90, 1, 8, 30, 1, TRUE);
    $this->assertEquals($student, $this->policies->limits($this->createUserWithRoles('student')));
    $this->assertEquals($researcher, $this->policies->limits($this->createUserWithRoles('student', 'researcher')));
    $this->assertNull($this->policies->limits($this->createUser(['book lab resources'])));
  }

  /**
   * Administrators are exempt everywhere, lab managers only in their labs.
   */
  public function testExemptionAndApproval(): void {
    $student = $this->createUserWithRoles('student');
    $researcher = $this->createUserWithRoles('researcher');
    $manager = $this->createUserWithRoles('lab_manager');
    $admin = $this->createUser(['administer lab resources']);
    $own = $this->createResource($this->createLab(['managers' => [$manager->id()]]), ['requires_approval' => TRUE]);
    $foreign = $this->createResource($this->createLab(), ['requires_approval' => TRUE]);
    $open = $this->createResource($this->createLab());

    $this->assertTrue($this->policies->isExempt($admin, $foreign));
    $this->assertTrue($this->policies->isExempt($manager, $own));
    $this->assertFalse($this->policies->isExempt($manager, $foreign));
    $this->assertFalse($this->policies->isExempt($student, $own));
    $this->assertNull($this->policies->applicableLimits($manager, $own));
    $this->assertNotNull($this->policies->applicableLimits($manager, $foreign));

    $this->assertTrue($this->policies->needsApproval($student, $own));
    $this->assertTrue($this->policies->needsApproval($manager, $foreign));
    $this->assertFalse($this->policies->needsApproval($manager, $own));
    $this->assertFalse($this->policies->needsApproval($researcher, $foreign));
    $this->assertFalse($this->policies->needsApproval($admin, $foreign));
    $this->assertFalse($this->policies->needsApproval($student, $open));
  }

  /**
   * A policy depends on its role and is deleted together with it.
   */
  public function testRoleDependency(): void {
    $this->assertSame(['config' => ['user.role.student']], Policy::load('student')->getDependencies());
    Role::load('student')->delete();
    $this->assertNull(Policy::load('student'));
  }

}
