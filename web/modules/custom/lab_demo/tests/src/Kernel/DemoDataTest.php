<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_demo\Kernel;

use Drupal\lab_booking\AuditLog;
use Drupal\lab_booking\Entity\Reservation;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationValidator;
use Drupal\lab_booking\Workflow\ReservationStateMachine as Action;
use Drupal\lab_core\Entity\Blackout;
use Drupal\lab_core\Entity\EquipmentType;
use Drupal\lab_core\Entity\Lab;
use Drupal\lab_demo\DemoBookings;
use Drupal\lab_demo\DemoCatalogue;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\Tests\lab_booking\Kernel\BookingKernelTestBase;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the demo data generator.
 *
 * "Now" is Monday 07.12.2026 09:00, so the reservations cover 30.11–14.12.
 */
#[Group('lab_demo')]
#[RunTestsInSeparateProcesses]
class DemoDataTest extends BookingKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['lab_demo'];

  /**
   * The catalogue under test.
   */
  protected DemoCatalogue $catalogue;

  /**
   * The reservation generator under test.
   */
  protected DemoBookings $bookings;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('taxonomy_term');
    // the site configuration the demo content refers to
    foreach (['spectrometer' => TRUE, 'oscilloscope' => FALSE, 'printer_3d' => TRUE] as $id => $certification) {
      EquipmentType::create(['id' => $id, 'label' => $id, 'requires_certification' => $certification])->save();
    }
    $this->catalogue = $this->container->get(DemoCatalogue::class);
    $this->bookings = $this->container->get(DemoBookings::class);
  }

  /**
   * Tests that the catalogue is created once and keeps existing records.
   */
  public function testCatalogue(): void {
    // a lab entered by hand is found by its code and kept as it is
    $chemistry = $this->createLab(['code' => 'KIM-1', 'name' => 'Chemistry']);
    $this->assertSame([
      ['Room features', 5, 0, ''],
      ['Users', 14, 0, ''],
      ['Laboratories', 2, 1, ''],
      ['Resources', 14, 0, ''],
      // the test site does not translate content
      ['English translations', 0, 0, ''],
      ['Certifications', 12, 0, ''],
    ], $this->catalogue->build());
    $this->assertSame('Chemistry', Lab::load($chemistry->id())->label());
    $this->assertCount(4, $this->catalogue->resources()['KIM-1']);

    // a second run finds everything
    $this->assertSame([5, 14, 3, 14, 0, 12], array_column($this->catalogue->build(), 2));

    $users = $this->catalogue->users();
    $this->assertSame('Līga Kalniņa', $users['liga.students']->getDisplayName());
    $this->assertSame(['authenticated', 'student'], $users['liga.students']->getRoles());
    // demo users log in only with one-time links
    $this->assertNull(User::load($users['liga.students']->id())->getPassword());
  }

  /**
   * Tests that the reservations are valid and have a possible history.
   */
  public function testBookings(): void {
    $this->catalogue->build();
    $rows = $this->bookings->build(1);
    $this->assertSame([['Blackouts', 3, '', 0], ['Reservations', DemoBookings::COUNT, '', 0]], array_slice($rows, 0, 2));

    $now = $this->container->get('datetime.time')->getRequestTime();
    $window = new Interval(self::riga('2026-11-30 00:00'), self::riga('2026-12-15 00:00'));
    $validator = $this->container->get(ReservationValidator::class);
    $past_rules = array_diff($validator->ruleIds(), ['lab_booking.rule.lead_time']);
    $audit_log = $this->container->get(AuditLog::class);
    $requests = [];
    foreach (Reservation::loadMultiple() as $reservation) {
      $interval = $reservation->getInterval();
      $this->assertTrue($window->contains($interval));
      $status = $reservation->getStatus();
      // only a request still ahead may wait for a decision
      if ($status === ReservationInterface::PENDING) {
        $this->assertGreaterThan($now, $interval->start);
      }
      // active reservations keep every rule, the past ones all but the notice
      if (in_array($status, ReservationInterface::ACTIVE, TRUE)) {
        $rules = $interval->start < $now ? $past_rules : NULL;
        $this->assertSame([], $validator->validate(ReservationRequest::fromReservation($reservation), $rules));
      }
      // the history starts with the request, ends in the status and is over
      $history = $audit_log->history((int) $reservation->id());
      $last = $history[count($history) - 1];
      $requests[$history[0]->action] = TRUE;
      $this->assertSame((int) $reservation->get('created')->value, (int) $history[0]->created);
      $this->assertSame($status, $last->to_status);
      $this->assertLessThanOrEqual($now, (int) $last->created);
    }
    // the policies decide which requests wait for a manager; the endings are
    // tested in DemoHistoryTest
    $this->assertEqualsCanonicalizing([Action::SUBMIT, Action::AUTO_APPROVE], array_keys($requests));
    // the blackouts are 2 and 3 days ahead and 2 days back, all open days
    $starts = array_map(fn(Blackout $blackout) => (int) $blackout->get('start')->value, Blackout::loadMultiple());
    $this->assertSame([self::riga('2026-12-09 10:00'), self::riga('2026-12-10 12:00'), self::riga('2026-12-05 10:00')], array_values($starts));
  }

  /**
   * Tests that a second run replaces only the generated records.
   */
  public function testRerun(): void {
    $this->catalogue->build();
    $by_hand = $this->reserve($this->catalogue->resource('IT-1', 'Seminārtelpa 310'), $this->catalogue->users()['marta.sile'], '2026-12-08 10:00', '2026-12-08 12:00');
    $this->bookings->build(7);
    $first = $this->generated();
    $first_ids = array_diff(array_keys(Reservation::loadMultiple()), [$by_hand->id()]);

    $rows = $this->bookings->build(7);
    $this->assertSame([['Blackouts', 3, '', 3], ['Reservations', DemoBookings::COUNT, '', DemoBookings::COUNT]], array_slice($rows, 0, 2));
    // the old records and their history are gone, the one made by hand stays
    $this->assertSame([], array_intersect($first_ids, array_keys(Reservation::loadMultiple())));
    $this->assertSame([], $this->container->get(AuditLog::class)->history((int) reset($first_ids)));
    $this->assertNotNull(Reservation::load($by_hand->id()));
    $this->assertCount(3, Blackout::loadMultiple());
    // the same seed on the same day gives the same reservations
    $this->assertSame($first, $this->generated());
  }

  /**
   * Tests that a Latvian site with English gets the English texts once.
   */
  public function testTranslations(): void {
    $this->enableModules(['language', 'content_translation']);
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('lv')->save();
    $this->container->get('language.default')->set(ConfigurableLanguage::load('lv'));
    $this->container->get('language_manager')->reset();
    $bundles = [
      ['taxonomy_term', 'lab_room_feature'],
      ['lab', 'lab'],
      ['lab_resource', 'room'],
      ['lab_resource', 'equipment'],
      ['lab_blackout', 'lab_blackout'],
    ];
    foreach ($bundles as [$entity_type_id, $bundle]) {
      $this->container->get('content_translation.manager')->setEnabled($entity_type_id, $bundle, TRUE);
    }

    // 5 features, 3 laboratories and 14 resources
    $this->assertContains(['English translations', 22, 0, ''], $this->catalogue->build());
    $this->assertContains(['English translations', 0, 22, ''], $this->catalogue->build());
    $this->bookings->build(1);

    $lab = $this->catalogue->lab('KIM-1');
    $this->assertSame('Ķīmijas laboratorija', $lab->label());
    $this->assertSame('Chemistry laboratory', $lab->getTranslation('en')->label());
    $blackout = Blackout::load(1);
    $this->assertSame('Safety briefing', $blackout->getTranslation('en')->get('reason')->value);
    // the manager who closed the laboratory is the author of both texts
    $this->assertSame($blackout->getOwnerId(), $blackout->getTranslation('en')->getOwnerId());
  }

  /**
   * Describes the generated reservations: resource, user, start and status.
   *
   * @return array<int, array{int, int, int, string}>
   *   One row per reservation, in creation order.
   */
  protected function generated(): array {
    $ids = $this->container->get('state')->get(DemoBookings::STATE_KEY)['lab_reservation'];
    return array_values(array_map(fn(ReservationInterface $reservation) => [
      (int) $reservation->getResource()->id(),
      (int) $reservation->getOwnerId(),
      $reservation->getInterval()->start,
      $reservation->getStatus(),
    ], Reservation::loadMultiple($ids)));
  }

}
