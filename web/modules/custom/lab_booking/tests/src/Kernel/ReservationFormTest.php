<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_booking\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteMatch;
use Drupal\lab_booking\Entity\Reservation;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_core\Entity\LabResourceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Routing\Route;

/**
 * Tests submitting the booking form.
 */
#[Group('lab_booking')]
#[RunTestsInSeparateProcesses]
class ReservationFormTest extends BookingKernelTestBase {

  /**
   * A room for 10 people that needs approval.
   */
  protected LabResourceInterface $room;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->setCurrentUser($this->createUserWithRoles('student'));
    $this->room = $this->createResource($this->createLab(), ['requires_approval' => TRUE, 'capacity' => 10]);
  }

  /**
   * Submits the form for a new reservation of the room.
   */
  protected function submit(array $when, int $participants = 5): FormStateInterface {
    $form = $this->container->get('entity_type.manager')->getFormObject('lab_reservation', 'default')
      ->setEntity(Reservation::create(['resource' => $this->room->id()]));
    $form_state = (new FormState())->setValues([
      'when' => $when,
      'participants' => [['value' => $participants]],
      'purpose' => [['value' => 'Lab work']],
      'op' => 'Reserve',
    ]);
    $this->container->get('form_builder')->submitForm($form, $form_state);
    return $form_state;
  }

  /**
   * A valid booking is saved with the chosen time and waits for approval.
   */
  public function testBooking(): void {
    $this->assertSame([], $this->submit(['date' => '2026-12-08', 'start' => '10:00', 'end' => '12:30'])->getErrors());
    $reservations = Reservation::loadMultiple();
    $this->assertCount(1, $reservations);
    $reservation = reset($reservations);
    $this->assertEquals(new Interval(self::riga('2026-12-08 10:00'), self::riga('2026-12-08 12:30')), $reservation->getInterval());
    $this->assertSame(ReservationInterface::PENDING, $reservation->getStatus());
    $this->assertSame('5', (string) $reservation->get('participants')->value);
    $this->assertEquals($this->container->get('current_user')->id(), $reservation->getOwnerId());
  }

  /**
   * Broken rules are shown at their fields and nothing is saved.
   */
  public function testErrors(): void {
    // Sunday is closed, and 20 people do not fit
    $errors = $this->submit(['date' => '2026-12-13', 'start' => '10:00', 'end' => '12:00'], 20)->getErrors();
    $this->assertEqualsCanonicalizing(['when', 'participants'], array_keys($errors));

    $errors = $this->submit(['date' => '2026-12-08', 'start' => '12:00', 'end' => '10:00'])->getErrors();
    $this->assertSame(['when][end'], array_keys($errors));

    $errors = $this->submit(['date' => '2026-02-31', 'start' => '10:00', 'end' => '12:00'])->getErrors();
    $this->assertSame(['when][end'], array_keys($errors));
    $this->assertSame([], Reservation::loadMultiple());
  }

  /**
   * A time selected in the calendar fills in the form; an invalid one does not.
   */
  public function testCalendarTime(): void {
    $query = $this->container->get('request_stack')->getCurrentRequest()->query;
    $route_match = new RouteMatch('lab_booking.book', new Route('/resource/{lab_resource}/book'), ['lab_resource' => $this->room]);
    $form_object = $this->container->get('entity_type.manager')->getFormObject('lab_reservation', 'default');
    $form = fn() => $this->container->get('entity.form_builder')->getForm($form_object->getEntityFromRouteMatch($route_match, 'lab_reservation'));

    $query->replace(['date' => '2026-12-08', 'start' => '10:00', 'end' => '12:30']);
    $built = $form();
    $this->assertSame(['2026-12-08', '10:00', '12:30'], [
      $built['when']['date']['#default_value'],
      $built['when']['start']['#default_value'],
      $built['when']['end']['#default_value'],
    ]);
    // the availability panel already checks the time
    $this->assertArrayHasKey('check', $built['availability']);

    $query->replace(['date' => '2026-12-08', 'start' => '12:30', 'end' => '10:00']);
    $this->assertNull($form()['when']['date']['#default_value']);
  }

}
