<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_core\Kernel;

use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\lab_core\Entity\Blackout;
use Drupal\lab_core\Entity\Lab;
use Drupal\lab_core\Entity\LabResource;
use Drupal\lab_core\Entity\LabResourceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the validation rules of laboratories, resources and blackouts.
 */
#[Group('lab_core')]
#[RunTestsInSeparateProcesses]
class LabValidationTest extends LabKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // reference fields accept only labs the current user manages
    $this->setUpCurrentUser([], ['administer lab resources']);
  }

  /**
   * Tests that laboratory codes are unique.
   */
  public function testLabCode(): void {
    $this->createLab(['code' => 'CHEM-1']);
    $this->assertSame(['code'], $this->violations(Lab::create(['name' => 'Copy', 'code' => 'CHEM-1'])));
    $this->assertSame([], $this->violations(Lab::create(['name' => 'Other', 'code' => 'PHYS-1'])));
  }

  /**
   * Tests the booking settings of a resource.
   */
  public function testResourceSettings(): void {
    $lab = $this->createLab();
    $room = ['type' => LabResourceInterface::ROOM, 'name' => 'Room', 'lab' => $lab->id()];
    $this->assertSame([], $this->violations(LabResource::create($room)));
    $short_max = LabResource::create(['min_duration' => 60, 'max_duration' => 30] + $room);
    $this->assertSame(['max_duration'], $this->violations($short_max));

    $equipment = ['type' => LabResourceInterface::EQUIPMENT, 'name' => 'Microscope', 'lab' => $lab->id()];
    $this->assertSame(['equipment_type'], $this->violations(LabResource::create($equipment)));

    // a room is always booked as a whole
    $this->assertSame(1, $this->createResource($lab, ['quantity' => 5])->getQuantity());
  }

  /**
   * Tests the interval and the resource of a blackout period.
   */
  public function testBlackout(): void {
    $lab = $this->createLab();
    $other = $this->createResource($this->createLab());
    $values = ['reason' => 'Holidays', 'lab' => $lab->id(), 'start' => 1000, 'end' => 2000];
    $this->assertSame([], $this->violations(Blackout::create($values)));
    $this->assertSame(['end'], $this->violations(Blackout::create(['end' => 1000] + $values)));
    $this->assertSame(['resource'], $this->violations(Blackout::create(['resource' => $other->id()] + $values)));
  }

  /**
   * Tests that a manager cannot attach a blackout to someone else's lab.
   */
  public function testForeignLabRejected(): void {
    $own = $this->createLab();
    $foreign = $this->createLab();
    $this->setUpCurrentUser([], ['manage own lab resources']);
    $own->set('managers', [$this->container->get('current_user')->id()])->save();

    $values = ['reason' => 'Renovation', 'start' => 1000, 'end' => 2000];
    $this->assertSame([], $this->violations(Blackout::create(['lab' => $own->id()] + $values)));
    $this->assertSame(['lab.0.target_id'], $this->violations(Blackout::create(['lab' => $foreign->id()] + $values)));
  }

  /**
   * Returns the property paths of the entity's validation violations.
   */
  protected function violations(FieldableEntityInterface $entity): array {
    return array_map(fn($violation) => $violation->getPropertyPath(), iterator_to_array($entity->validate()));
  }

}
