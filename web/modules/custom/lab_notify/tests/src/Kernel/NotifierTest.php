<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_notify\Kernel;

use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Test\AssertMailTrait;
use Drupal\lab_booking\Entity\Reservation;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Workflow\ReservationStateMachine as Action;
use Drupal\lab_booking\Workflow\ReservationWorkflow;
use Drupal\lab_core\Entity\LabResource;
use Drupal\lab_core\Entity\LabResourceInterface;
use Drupal\lab_notify\Notifier;
use Drupal\lab_notify\ReservationMail;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\Tests\lab_booking\Kernel\BookingKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the e-mails about reservations, from the event to the sent mail.
 */
#[Group('lab_notify')]
#[RunTestsInSeparateProcesses]
class NotifierTest extends BookingKernelTestBase {

  use AssertMailTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['lab_notify'];

  /**
   * The workflow service.
   */
  protected ReservationWorkflow $workflow;

  /**
   * The notifier.
   */
  protected Notifier $notifier;

  /**
   * A room that needs approval.
   */
  protected LabResourceInterface $room;

  /**
   * A student, a researcher (auto-approved) and the room's two managers.
   *
   * @var array<string, \Drupal\Core\Session\AccountInterface>
   */
  protected array $users;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->config('system.mail')->set('interface.default', 'test_mail_collector')->save();
    $this->workflow = $this->container->get(ReservationWorkflow::class);
    $this->notifier = $this->container->get(Notifier::class);
    $this->users = [
      'student' => $this->createUserWithRoles('student'),
      'researcher' => $this->createUserWithRoles('researcher'),
      'manager' => $this->createUserWithRoles('lab_manager'),
      // blocked, so never mailed
      'former manager' => $this->createUser([], NULL, FALSE, ['roles' => ['lab_manager'], 'status' => 0]),
    ];
    $lab = $this->createLab(['managers' => [$this->users['manager']->id(), $this->users['former manager']->id()]]);
    $this->room = $this->createResource($lab, ['name' => 'Room 214', 'requires_approval' => TRUE]);
  }

  /**
   * A request goes to the active managers, decisions go to the requester.
   */
  public function testRequestsAndDecisions(): void {
    $student = $this->users['student'];
    $manager = $this->users['manager'];
    $reservation = $this->request($student);
    $mails = $this->send();
    $this->assertSame([$manager->getEmail()], array_keys($mails));
    $mail = $mails[$manager->getEmail()];
    $this->assertSame('New reservation request: Room 214', $mail['subject']);
    $this->assertStringContainsString($student->getDisplayName() . ' has requested a reservation', $mail['body']);
    $this->assertStringContainsString('Time: 08.12.2026 10:00–11:00', $mail['body']);
    $this->assertStringContainsString($reservation->toUrl('canonical', ['absolute' => TRUE])->toString(), $mail['body']);

    $this->workflow->apply($reservation, Action::REJECT, $manager, 'The room is closed.');
    $mail = $this->send()[$student->getEmail()];
    $this->assertSame('Reservation rejected: Room 214', $mail['subject']);
    $this->assertStringContainsString($manager->getDisplayName() . ' has rejected your reservation.', $mail['body']);
    $this->assertStringContainsString('Reason: The room is closed.', $mail['body']);

    // nobody decides on the next request before it starts
    $this->request($student);
    $this->send();
    $this->container->get('request_stack')->getCurrentRequest()->server->set('REQUEST_TIME', self::riga('2026-12-08 10:00'));
    $this->workflow->expireOverdue();
    $mail = $this->send()[$student->getEmail()];
    $this->assertStringContainsString('System has rejected your reservation.', $mail['body']);
    $this->assertStringContainsString('Reason: Not decided in time.', $mail['body']);
  }

  /**
   * Requesters hear about their own actions only when the outcome is new.
   */
  public function testChangesAndCancellations(): void {
    ['student' => $student, 'researcher' => $researcher, 'manager' => $manager] = $this->users;
    $confirmed = $this->request($researcher);
    $mails = $this->send();
    $this->assertSame([$researcher->getEmail()], array_keys($mails));
    $this->assertSame('Reservation confirmed: Room 214', $mails[$researcher->getEmail()]['subject']);

    // a new time needs a new approval
    $reservation = $this->reserve($this->room, $student, '2026-12-08 12:00', '2026-12-08 13:00');
    $reservation->set('end', self::riga('2026-12-08 14:00'));
    $this->workflow->change($reservation, $student);
    $mails = $this->send();
    $this->assertSame('Reservation waits for approval again: Room 214', $mails[$student->getEmail()]['subject']);
    $this->assertSame('Changed reservation request: Room 214', $mails[$manager->getEmail()]['subject']);

    $this->workflow->apply($reservation, Action::CANCEL, $student);
    $mails = $this->send();
    $this->assertSame([], $mails);

    $this->workflow->apply($confirmed, Action::CANCEL, $manager, 'Maintenance.');
    $mail = $this->send()[$researcher->getEmail()];
    $this->assertSame('Reservation cancelled: Room 214', $mail['subject']);
    $this->assertStringContainsString('Reason: Maintenance.', $mail['body']);
  }

  /**
   * A status change that is rolled back leaves no mail behind.
   */
  public function testRollback(): void {
    $queue = $this->container->get('queue')->get(Notifier::QUEUE);
    $transaction = $this->container->get('database')->startTransaction();
    $this->request($this->users['student']);
    // one per manager; the blocked one is skipped only when sending
    $this->assertSame(2, $queue->numberOfItems());
    $transaction->rollBack();
    $this->assertSame(0, $queue->numberOfItems());
    $this->assertSame([], $this->send());
  }

  /**
   * Special characters reach the mail as typed, whichever plugin sends it.
   */
  public function testPlainText(): void {
    $reservation = $this->reserve($this->room, $this->users['student'], '2026-12-08 12:00', '2026-12-08 13:00', ['purpose' => 'R&D <draft>']);
    $message = ['langcode' => 'en'];
    $this->container->get(ReservationMail::class)->build('approved', $message, [
      'reservation' => $reservation,
      'account' => $this->users['student'],
      'actor' => $this->users['manager']->id(),
      'note' => 'Bring "goggles" & gloves.',
    ]);
    [$php_mail, $symfony_mailer] = array_map(
      fn($plugin) => $this->container->get('plugin.manager.mail')->createInstance($plugin)->format($message)['body'],
      ['php_mail', 'symfony_mailer'],
    );
    $this->assertSame($php_mail, $symfony_mailer);
    $this->assertStringContainsString("Purpose: R&D <draft>\nNote: Bring \"goggles\" & gloves.\n\nOpen the reservation:", $php_mail);
  }

  /**
   * The resource and its lab are named in the recipient's language.
   */
  public function testTranslatedNames(): void {
    $this->enableModules(['language']);
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('lv')->save();
    // the container was rebuilt, so the room is loaded again
    $room = LabResource::load($this->room->id());
    $room->addTranslation('lv', ['name' => 'Telpa 214'])->save();
    $room->getLab()->addTranslation('lv', ['name' => 'Ķīmijas laboratorija'])->save();
    $reservation = $this->reserve($room, $this->users['student'], '2026-12-08 12:00', '2026-12-08 13:00');
    $names = [
      'en' => ['Room 214', $room->getLab()->label()],
      'lv' => ['Telpa 214', 'Ķīmijas laboratorija'],
    ];
    foreach ($names as $langcode => [$resource, $laboratory]) {
      $message = ['langcode' => $langcode];
      $this->container->get(ReservationMail::class)->build('approved', $message, [
        'reservation' => $reservation,
        'account' => $this->users['student'],
        'actor' => $this->users['manager']->id(),
        'note' => '',
      ]);
      $this->assertStringEndsWith(": $resource", $message['subject']);
      $this->assertStringContainsString("Laboratory: $laboratory\n", (string) $message['body'][0]);
    }
  }

  /**
   * The reminder goes out once, again after a move, and not for late bookings.
   */
  public function testReminders(): void {
    $student = $this->users['student'];
    $made_early = ['created' => self::riga('2026-12-04 12:00')];
    // tomorrow morning, 23 hours from now
    $reservation = $this->reserve($this->room, $student, '2026-12-08 08:00', '2026-12-08 09:00', $made_early);
    // made just now, less than 24 hours before its start
    $this->reserve($this->room, $student, '2026-12-08 08:30', '2026-12-08 09:30');
    // still waiting for approval
    $this->reserve($this->room, $student, '2026-12-08 12:00', '2026-12-08 13:00', $made_early + ['status' => ReservationInterface::PENDING]);
    // the day after tomorrow
    $this->reserve($this->room, $student, '2026-12-09 10:00', '2026-12-09 11:00', $made_early);

    $this->assertSame(1, $this->notifier->queueReminders());
    $mails = $this->send();
    $this->assertSame('Reminder: Room 214, 08.12.2026 08:00–09:00', $mails[$student->getEmail()]['subject']);
    $this->assertSame(0, $this->notifier->queueReminders());

    // a new start, exactly 24 hours from now, needs a new reminder
    $reservation->set('start', self::riga('2026-12-08 09:00'))->set('end', self::riga('2026-12-08 10:00'))->save();
    $this->assertSame(1, $this->notifier->queueReminders());
  }

  /**
   * Submits a request for the room, tomorrow 10:00–11:00.
   */
  protected function request(AccountInterface $account): ReservationInterface {
    $reservation = Reservation::create([
      'resource' => $this->room->id(),
      'uid' => $account->id(),
      'start' => self::riga('2026-12-08 10:00'),
      'end' => self::riga('2026-12-08 11:00'),
      'purpose' => 'Lab work',
    ]);
    $this->workflow->submit($reservation, $account);
    return $reservation;
  }

  /**
   * Sends the queued mails as at the end of a request.
   *
   * @return array<string, array>
   *   The sent mails keyed by recipient address.
   */
  protected function send(): array {
    $this->notifier->destruct();
    $mails = array_column($this->getMails(), NULL, 'to');
    $this->container->get('state')->set('system.test_mail_collector', []);
    return $mails;
  }

}
