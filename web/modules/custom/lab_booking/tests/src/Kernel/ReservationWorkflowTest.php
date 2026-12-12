<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Kernel;

use Drupal\lab_booking\AuditLog;
use Drupal\lab_booking\Entity\Reservation;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Workflow\ReservationStateMachine as Action;
use Drupal\lab_booking\Workflow\ReservationWorkflow;
use Drupal\lab_core\Entity\Blackout;
use Drupal\lab_core\Entity\LabResourceInterface;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the reservation workflow and the audit log it writes.
 */
#[Group('lab_booking')]
#[RunTestsInSeparateProcesses]
class ReservationWorkflowTest extends BookingKernelTestBase {

  /**
   * The workflow service.
   */
  protected ReservationWorkflow $workflow;

  /**
   * The audit log.
   */
  protected AuditLog $log;

  /**
   * A room that needs approval, in a lab managed by $manager.
   */
  protected LabResourceInterface $room;

  /**
   * Users: a student, a researcher (auto-approved) and the lab's manager.
   *
   * @var array<string, \Drupal\Core\Session\AccountInterface>
   */
  protected array $users;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->workflow = $this->container->get(ReservationWorkflow::class);
    $this->log = $this->container->get(AuditLog::class);
    $this->users = [
      'student' => $this->createUserWithRoles('student'),
      'researcher' => $this->createUserWithRoles('researcher'),
      'manager' => $this->createUserWithRoles('lab_manager'),
    ];
    $lab = $this->createLab(['managers' => [$this->users['manager']->id()]]);
    $this->room = $this->createResource($lab, ['requires_approval' => TRUE]);
  }

  /**
   * A new request waits for approval unless the policy or resource skips it.
   */
  public function testSubmit(): void {
    $plain_room = $this->createResource($this->room->getLab());
    $cases = [
      // requester, resource, expected status, logged action
      ['student', $this->room, ReservationInterface::PENDING, Action::SUBMIT],
      ['researcher', $this->room, ReservationInterface::APPROVED, Action::AUTO_APPROVE],
      ['manager', $this->room, ReservationInterface::APPROVED, Action::AUTO_APPROVE],
      ['student', $plain_room, ReservationInterface::APPROVED, Action::AUTO_APPROVE],
    ];
    foreach ($cases as [$who, $resource, $status, $action]) {
      $reservation = Reservation::create([
        'resource' => $resource->id(),
        'uid' => $this->users[$who]->id(),
        'start' => self::riga('2026-12-08 10:00'),
        'end' => self::riga('2026-12-08 11:00'),
        'purpose' => 'Lab work',
      ]);
      $this->workflow->submit($reservation, $this->users[$who]);
      $this->assertSame($status, Reservation::load($reservation->id())->getStatus(), "$who: status");
      $history = $this->log->history((int) $reservation->id());
      $this->assertCount(1, $history);
      $this->assertSame([$action, Action::NEW, $status, (string) $this->users[$who]->id()], [
        $history[0]->action,
        $history[0]->from_status,
        $history[0]->to_status,
        (string) $history[0]->uid,
      ], "$who: log");
    }
  }

  /**
   * A new time sends an approved request back; other edits keep the status.
   */
  public function testChange(): void {
    $student = $this->users['student'];
    $reservation = $this->reserve($this->room, $student, '2026-12-08 10:00', '2026-12-08 12:00', [
      'decided_by' => $this->users['manager']->id(),
      'decision_note' => 'OK',
    ]);

    $reservation->set('purpose', 'Course work');
    $this->workflow->change($reservation, $student);
    $this->assertSame(ReservationInterface::APPROVED, $reservation->getStatus());

    $reservation->set('start', self::riga('2026-12-08 11:00'));
    $this->workflow->change($reservation, $student);
    $reservation = Reservation::load($reservation->id());
    $this->assertSame(ReservationInterface::PENDING, $reservation->getStatus());
    // the earlier decision no longer applies
    $this->assertTrue($reservation->get('decided_by')->isEmpty());
    $this->assertTrue($reservation->get('decision_note')->isEmpty());

    // saving without changes logs nothing
    $this->workflow->change($reservation, $student);

    $history = $this->log->history((int) $reservation->id());
    $this->assertSame([Action::CHANGE, Action::RESUBMIT], array_column($history, 'action'));
    $purpose = json_decode($history[0]->changes, TRUE);
    $this->assertSame(['purpose'], array_keys($purpose));
    $this->assertSame('Course work', $purpose['purpose'][1]);
    $start = [(string) self::riga('2026-12-08 10:00'), (string) self::riga('2026-12-08 11:00')];
    $this->assertSame(['start' => $start], json_decode($history[1]->changes, TRUE));

    // a researcher's change stays approved: the policy approves it again
    $researchers = $this->reserve($this->room, $this->users['researcher'], '2026-12-09 10:00', '2026-12-09 12:00');
    $researchers->set('end', self::riga('2026-12-09 13:00'));
    $this->workflow->change($researchers, $this->users['researcher']);
    $this->assertSame(ReservationInterface::APPROVED, $researchers->getStatus());
  }

  /**
   * A decision keeps its author and note; impossible moves are refused.
   */
  public function testApply(): void {
    $manager = $this->users['manager'];
    $reservation = $this->reserve($this->room, $this->users['student'], '2026-12-08 10:00', '2026-12-08 12:00', [
      'status' => ReservationInterface::PENDING,
    ]);
    $this->workflow->apply($reservation, Action::APPROVE, $manager, 'See you there');

    $reservation = Reservation::load($reservation->id());
    $this->assertSame(ReservationInterface::APPROVED, $reservation->getStatus());
    $this->assertEquals($manager->id(), $reservation->get('decided_by')->target_id);
    $this->assertSame('See you there', $reservation->get('decision_note')->value);
    $entry = $this->log->history((int) $reservation->id())[0];
    $this->assertSame([Action::APPROVE, ReservationInterface::PENDING, ReservationInterface::APPROVED, 'See you there'], [
      $entry->action,
      $entry->from_status,
      $entry->to_status,
      $entry->note,
    ]);

    $this->expectException(\LogicException::class);
    $this->workflow->apply($reservation, Action::APPROVE, $manager);
  }

  /**
   * The status change and its log entry are saved together or not at all.
   */
  public function testTransaction(): void {
    $reservation = $this->reserve($this->room, $this->users['student'], '2026-12-08 10:00', '2026-12-08 12:00', [
      'status' => ReservationInterface::PENDING,
    ]);
    // without the log table the log entry cannot be written
    $this->container->get('database')->schema()->dropTable('lab_audit_log');
    try {
      $this->workflow->apply($reservation, Action::REJECT, $this->users['manager'], 'No');
      $this->fail('The missing log table was not noticed.');
    }
    catch (\Exception) {
      /** @var \Drupal\lab_booking\Entity\ReservationInterface $stored */
      $stored = $this->container->get('entity_type.manager')->getStorage('lab_reservation')->loadUnchanged($reservation->id());
      $this->assertSame(ReservationInterface::PENDING, $stored->getStatus());
    }
  }

  /**
   * Cron rejects the requests whose start has passed, in the system's name.
   */
  public function testExpireOverdue(): void {
    $pending = ['status' => ReservationInterface::PENDING];
    $late = $this->reserve($this->room, $this->users['student'], '2026-12-07 08:00', '2026-12-07 10:00', $pending);
    $future = $this->reserve($this->room, $this->users['student'], '2026-12-08 08:00', '2026-12-08 10:00', $pending);

    $this->assertSame(1, $this->workflow->expireOverdue());
    $late = Reservation::load($late->id());
    $this->assertSame(ReservationInterface::REJECTED, $late->getStatus());
    $this->assertSame('Not decided in time.', $late->get('decision_note')->value);
    $this->assertTrue($late->get('decided_by')->isEmpty());
    $entry = $this->log->history((int) $late->id())[0];
    $this->assertSame([Action::EXPIRE, '0'], [$entry->action, (string) $entry->uid]);
    $this->assertSame(ReservationInterface::PENDING, Reservation::load($future->id())->getStatus());
    $this->assertSame(0, $this->workflow->expireOverdue());
  }

  /**
   * A deleted user's upcoming reservations are cancelled, the history kept.
   */
  public function testDeletedUser(): void {
    $this->installSchema('user', ['users_data']);
    // a real site has the anonymous user from its installation
    User::create(['uid' => 0, 'status' => 0, 'name' => ''])->save();
    $student = $this->users['student'];
    $past = $this->reserve($this->room, $student, '2026-12-04 10:00', '2026-12-04 12:00');
    $pending = $this->reserve($this->room, $student, '2026-12-08 10:00', '2026-12-08 12:00', [
      'status' => ReservationInterface::PENDING,
    ]);
    User::load($student->id())->delete();

    $past = Reservation::load($past->id());
    $pending = Reservation::load($pending->id());
    $this->assertSame([ReservationInterface::APPROVED, 0], [$past->getStatus(), (int) $past->getOwnerId()]);
    $this->assertSame([ReservationInterface::CANCELLED, 0], [$pending->getStatus(), (int) $pending->getOwnerId()]);
    $this->assertSame('The account was deleted.', $pending->get('decision_note')->value);
    // the pages of the reservation still work, and visitors do not own it
    $this->assertTrue($pending->access('view', $this->users['manager']));
    $this->assertFalse($pending->access('update', $this->users['manager']));
    $this->assertFalse($past->access('view', User::getAnonymousUser()));
  }

  /**
   * An approval sees blackouts and service changes made after the request.
   */
  public function testApprovalProblems(): void {
    $reservation = $this->reserve($this->room, $this->users['student'], '2026-12-08 10:00', '2026-12-08 12:00', [
      'status' => ReservationInterface::PENDING,
    ]);
    $this->assertCount(0, $this->workflow->approvalProblems($reservation));

    Blackout::create([
      'reason' => 'Inspection',
      'lab' => $this->room->getLab()->id(),
      'start' => self::riga('2026-12-08 11:00'),
      'end' => self::riga('2026-12-08 15:00'),
    ])->save();
    $this->assertCount(1, $this->workflow->approvalProblems($reservation));

    $this->room->set('service_status', LabResourceInterface::MAINTENANCE)->save();
    // a fresh copy, as a later request would load it
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $reservation */
    $reservation = $this->container->get('entity_type.manager')->getStorage('lab_reservation')->loadUnchanged($reservation->id());
    $this->assertCount(2, $this->workflow->approvalProblems($reservation));
  }

  /**
   * Rejections and cancellations by others need a reason.
   */
  public function testRequiresNote(): void {
    $reservation = $this->reserve($this->room, $this->users['student'], '2026-12-08 10:00', '2026-12-08 12:00');
    $this->assertTrue($this->workflow->requiresNote($reservation, Action::REJECT, $this->users['manager']));
    $this->assertTrue($this->workflow->requiresNote($reservation, Action::CANCEL, $this->users['manager']));
    $this->assertFalse($this->workflow->requiresNote($reservation, Action::CANCEL, $this->users['student']));
    $this->assertFalse($this->workflow->requiresNote($reservation, Action::APPROVE, $this->users['manager']));
  }

}
