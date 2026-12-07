<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\lab_booking\Entity\Reservation;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Form\ApprovalQueueForm;
use Drupal\lab_core\Entity\Blackout;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the approval queue: what it lists and its bulk decisions.
 */
#[Group('lab_booking')]
#[RunTestsInSeparateProcesses]
class ApprovalQueueFormTest extends BookingKernelTestBase {

  /**
   * Returns the IDs the queue lists for the current user, in order.
   *
   * @return int[]
   *   The reservation IDs.
   */
  protected function queue(): array {
    $form = $this->container->get('form_builder')->getForm(ApprovalQueueForm::class);
    return array_keys($form['reservations']['#options']);
  }

  /**
   * Submits the queue with the given reservations selected.
   */
  protected function submitQueue(array $ids, string $button, string $note = ''): FormStateInterface {
    $form_state = (new FormState())->setValues([
      'reservations' => array_combine($ids, $ids),
      'note' => $note,
      'op' => $button,
    ]);
    $this->container->get('form_builder')->submitForm(ApprovalQueueForm::class, $form_state);
    return $form_state;
  }

  /**
   * Managers see the future requests of their labs, soonest first.
   */
  public function testListing(): void {
    $manager = $this->createUserWithRoles('lab_manager');
    $student = $this->createUserWithRoles('student');
    $own = $this->createResource($this->createLab(['managers' => [$manager->id()]]));
    $foreign = $this->createResource($this->createLab());
    $pending = ['status' => ReservationInterface::PENDING];
    $later = $this->reserve($own, $student, '2026-12-09 10:00', '2026-12-09 11:00', $pending);
    $sooner = $this->reserve($own, $student, '2026-12-08 10:00', '2026-12-08 11:00', $pending);
    $elsewhere = $this->reserve($foreign, $student, '2026-12-08 12:00', '2026-12-08 13:00', $pending);
    // started already, or decided: not in the queue
    $this->reserve($own, $student, '2026-12-07 08:00', '2026-12-07 10:00', $pending);
    $this->reserve($own, $student, '2026-12-10 10:00', '2026-12-10 11:00');

    $this->setCurrentUser($manager);
    $this->assertEquals([$sooner->id(), $later->id()], $this->queue());
    $this->setCurrentUser($this->createUser(['administer lab resources']));
    $this->assertEquals([$sooner->id(), $elsewhere->id(), $later->id()], $this->queue());
  }

  /**
   * Bulk approval skips what is no longer possible; a rejection needs a reason.
   */
  public function testBulkDecisions(): void {
    $manager = $this->createUserWithRoles('lab_manager');
    $student = $this->createUserWithRoles('student');
    $room = $this->createResource($this->createLab(['managers' => [$manager->id()]]));
    $pending = ['status' => ReservationInterface::PENDING];
    $free = (int) $this->reserve($room, $student, '2026-12-08 10:00', '2026-12-08 11:00', $pending)->id();
    $blocked = (int) $this->reserve($room, $student, '2026-12-09 10:00', '2026-12-09 11:00', $pending)->id();
    Blackout::create([
      'reason' => 'Repairs',
      'lab' => $room->getLab()->id(),
      'resource' => $room->id(),
      'start' => self::riga('2026-12-09 08:00'),
      'end' => self::riga('2026-12-09 20:00'),
    ])->save();
    $this->setCurrentUser($manager);

    $this->assertArrayHasKey('note', $this->submitQueue([$free, $blocked], 'Reject selected')->getErrors());

    $this->assertSame([], $this->submitQueue([$free, $blocked], 'Approve selected')->getErrors());
    $this->assertSame(ReservationInterface::APPROVED, Reservation::load($free)->getStatus());
    $this->assertSame(ReservationInterface::PENDING, Reservation::load($blocked)->getStatus());
    // one warning names the skipped reservation, one gives the reason
    $this->assertCount(2, $this->container->get('messenger')->messagesByType('warning'));

    $this->submitQueue([$blocked], 'Reject selected', 'The room is under repair.');
    $blocked = Reservation::load($blocked);
    $this->assertSame(ReservationInterface::REJECTED, $blocked->getStatus());
    $this->assertSame('The room is under repair.', $blocked->get('decision_note')->value);
  }

}
