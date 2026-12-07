<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Unit\Workflow;

use Drupal\lab_booking\Entity\ReservationInterface as Status;
use Drupal\lab_booking\Workflow\ReservationStateMachine as Machine;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the transition table of the reservation life cycle.
 */
#[CoversClass(Machine::class)]
#[Group('lab_booking')]
class ReservationStateMachineTest extends UnitTestCase {

  /**
   * Each action leads to its status, and impossible moves lead nowhere.
   */
  #[DataProvider('transitions')]
  public function testTarget(string $action, string $from, ?string $to): void {
    $this->assertSame($to, Machine::target($action, $from));
    $this->assertSame($to !== NULL, Machine::can($action, $from));
  }

  /**
   * Returns actions with their start and target status.
   */
  public static function transitions(): array {
    return [
      'request' => [Machine::SUBMIT, Machine::NEW, Status::PENDING],
      'request approved automatically' => [Machine::AUTO_APPROVE, Machine::NEW, Status::APPROVED],
      'approve' => [Machine::APPROVE, Status::PENDING, Status::APPROVED],
      'reject' => [Machine::REJECT, Status::PENDING, Status::REJECTED],
      'expire' => [Machine::EXPIRE, Status::PENDING, Status::REJECTED],
      'cancel a request' => [Machine::CANCEL, Status::PENDING, Status::CANCELLED],
      'cancel an approved reservation' => [Machine::CANCEL, Status::APPROVED, Status::CANCELLED],
      'change keeps the status' => [Machine::CHANGE, Status::APPROVED, Status::APPROVED],
      'change back to approval' => [Machine::RESUBMIT, Status::APPROVED, Status::PENDING],
      'approve twice' => [Machine::APPROVE, Status::APPROVED, NULL],
      'reject an approved reservation' => [Machine::REJECT, Status::APPROVED, NULL],
      'cancel twice' => [Machine::CANCEL, Status::CANCELLED, NULL],
      'change a rejected reservation' => [Machine::CHANGE, Status::REJECTED, NULL],
      'resubmit a request' => [Machine::RESUBMIT, Status::PENDING, NULL],
      'submit a saved reservation' => [Machine::SUBMIT, Status::PENDING, NULL],
      'unknown action' => ['delete', Status::PENDING, NULL],
    ];
  }

  /**
   * Active statuses list their actions; rejected and cancelled are final.
   */
  public function testActions(): void {
    $this->assertSame([Machine::SUBMIT, Machine::AUTO_APPROVE], Machine::actions(Machine::NEW));
    $this->assertSame([Machine::CHANGE, Machine::APPROVE, Machine::REJECT, Machine::EXPIRE, Machine::CANCEL], Machine::actions(Status::PENDING));
    $this->assertSame([Machine::CHANGE, Machine::RESUBMIT, Machine::CANCEL], Machine::actions(Status::APPROVED));
    $this->assertSame([], Machine::actions(Status::REJECTED));
    $this->assertSame([], Machine::actions(Status::CANCELLED));
  }

}
