<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_core\Kernel;

use Drupal\Core\Entity\EntityReferenceSelection\SelectionInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\lab_core\Entity\LabInterface;
use Drupal\lab_core\Entity\LabResourceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests who may view and manage laboratories and their resources.
 */
#[Group('lab_core')]
#[RunTestsInSeparateProcesses]
class LabAccessTest extends LabKernelTestBase {

  /**
   * User with the "administer lab resources" permission.
   */
  protected AccountInterface $admin;

  /**
   * Manager of laboratory A.
   */
  protected AccountInterface $managerA;

  /**
   * Manager of laboratory B.
   */
  protected AccountInterface $managerB;

  /**
   * User who may only browse the catalogue.
   */
  protected AccountInterface $student;

  /**
   * Laboratory managed by manager A.
   */
  protected LabInterface $labA;

  /**
   * Laboratory managed by manager B.
   */
  protected LabInterface $labB;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->admin = $this->createUser(['administer lab resources']);
    $this->managerA = $this->createUser(['manage own lab resources', 'view lab resources']);
    $this->managerB = $this->createUser(['manage own lab resources', 'view lab resources']);
    $this->student = $this->createUser(['view lab resources']);
    $this->labA = $this->createLab(['managers' => [$this->managerA->id()]]);
    $this->labB = $this->createLab(['managers' => [$this->managerB->id()]]);
  }

  /**
   * Tests access to laboratories.
   */
  public function testLabAccess(): void {
    $this->assertTrue($this->labA->access('view', $this->student));
    $this->assertFalse($this->labA->access('update', $this->student));

    $this->assertTrue($this->labA->access('update', $this->managerA));
    $this->assertFalse($this->labB->access('update', $this->managerA));
    $this->assertFalse($this->labA->access('delete', $this->managerA));
    $this->assertTrue($this->labA->access('delete', $this->admin));

    $inactive = $this->createLab(['status' => FALSE, 'managers' => [$this->managerA->id()]]);
    $this->assertFalse($inactive->access('view', $this->student));
    $this->assertTrue($inactive->access('view', $this->managerA));
    $this->assertFalse($inactive->access('view', $this->managerB));
  }

  /**
   * Tests access to resources, which follows the laboratory they belong to.
   */
  public function testResourceAccess(): void {
    $resource = $this->createResource($this->labA);
    $this->assertTrue($resource->access('view', $this->student));
    $this->assertFalse($resource->access('update', $this->student));
    $this->assertTrue($resource->access('update', $this->managerA));
    $this->assertTrue($resource->access('delete', $this->managerA));
    $this->assertFalse($resource->access('update', $this->managerB));
    $this->assertTrue($resource->access('update', $this->admin));

    // retired resources and resources of inactive labs leave the catalogue
    $retired = $this->createResource($this->labA, ['service_status' => LabResourceInterface::RETIRED]);
    $this->assertFalse($retired->access('view', $this->student));
    $this->assertTrue($retired->access('view', $this->managerA));
    $hidden = $this->createResource($this->createLab(['status' => FALSE]));
    $this->assertFalse($hidden->access('view', $this->student));

    $handler = $this->container->get('entity_type.manager')->getAccessControlHandler('lab_resource');
    $this->assertFalse($handler->createAccess(LabResourceInterface::ROOM, $this->student));
    $this->assertTrue($handler->createAccess(LabResourceInterface::ROOM, $this->managerA));
  }

  /**
   * Tests that reference fields offer and accept only managed laboratories.
   */
  public function testManagedLabSelection(): void {
    $resourceA = $this->createResource($this->labA);
    $resourceB = $this->createResource($this->labB);
    $labs = [$this->labA->id(), $this->labB->id()];
    $resources = [$resourceA->id(), $resourceB->id()];

    $this->assertEqualsCanonicalizing([$this->labA->id()], $this->referenceable('lab', $labs, $this->managerA));
    $this->assertEqualsCanonicalizing([$resourceA->id()], $this->referenceable('lab_resource', $resources, $this->managerA));
    $this->assertEqualsCanonicalizing($labs, $this->referenceable('lab', $labs, $this->admin));
    $this->assertEmpty($this->referenceable('lab', $labs, $this->student));
  }

  /**
   * Returns which of the given IDs the "lab_managed" selection accepts.
   */
  protected function referenceable(string $target_type, array $ids, AccountInterface $account): array {
    $this->setCurrentUser($account);
    $selection = $this->container->get('plugin.manager.entity_reference_selection')
      ->getInstance(['target_type' => $target_type, 'handler' => 'lab_managed']);
    $this->assertInstanceOf(SelectionInterface::class, $selection);
    return array_values($selection->validateReferenceableEntities($ids));
  }

}
