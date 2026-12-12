<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Form;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Policy\PolicyResolver;
use Drupal\lab_booking\Schedule\Interval;
use Drupal\lab_booking\Schedule\ScheduleRepository;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationValidator;
use Drupal\lab_booking\Workflow\ReservationWorkflow;
use Drupal\lab_core\Entity\LabResourceInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Books a resource or changes a reservation, with a live availability check.
 *
 * The day and the times are separate fields, the times in 15-minute steps.
 * Whenever one of them changes, an Ajax request shows the free periods of
 * the day and whether the chosen time passes all booking rules.
 */
class ReservationForm extends ContentEntityForm {

  /**
   * Step of the time lists in minutes.
   */
  protected const STEP = 15;

  /**
   * The reservation workflow.
   */
  protected ReservationWorkflow $workflow;

  /**
   * The booking rules.
   */
  protected ReservationValidator $validator;

  /**
   * The schedule data: time zone, opening hours, free periods.
   */
  protected ScheduleRepository $schedule;

  /**
   * The booking policies.
   */
  protected PolicyResolver $policies;

  /**
   * The date formatter.
   */
  protected DateFormatterInterface $dateFormatter;

  /**
   * The lock backend.
   */
  protected LockBackendInterface $lock;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $form = parent::create($container);
    $form->workflow = $container->get(ReservationWorkflow::class);
    $form->validator = $container->get(ReservationValidator::class);
    $form->schedule = $container->get(ScheduleRepository::class);
    $form->policies = $container->get(PolicyResolver::class);
    $form->dateFormatter = $container->get('date.formatter');
    $form->lock = $container->get('lock');
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * A new reservation takes its resource from the booking route and the time
   * selected in the availability calendar from the query string ("date",
   * "start" and "end"), if that is a valid time.
   */
  public function getEntityFromRouteMatch(RouteMatchInterface $route_match, $entity_type_id): EntityInterface {
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $entity */
    $entity = parent::getEntityFromRouteMatch($route_match, $entity_type_id);
    $resource = $route_match->getParameter('lab_resource');
    if ($entity->isNew() && $resource instanceof LabResourceInterface) {
      $entity->set('resource', $resource);
      $query = $this->getRequest()->query;
      $interval = $this->interval([
        'date' => (string) $query->get('date'),
        'start' => (string) $query->get('start'),
        'end' => (string) $query->get('end'),
      ]);
      if ($interval) {
        $entity->set('start', $interval->start)->set('end', $interval->end);
      }
    }
    return $entity;
  }

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    $reservation = $this->reservation();
    $resource = $reservation->getResource();
    $args = ['@resource' => $resource->label()];
    $form['#title'] = $reservation->isNew() ? $this->t('Book @resource', $args) : $this->t('Change the reservation of @resource', $args);

    $when = $this->initialWhen($reservation);
    $times = $this->timeOptions();
    $refresh = [
      'callback' => '::refresh',
      'wrapper' => 'lab-availability',
      'event' => 'change',
      'disable-refocus' => TRUE,
    ];
    $form['when'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Time'),
      '#tree' => TRUE,
      '#attributes' => ['class' => ['lab-when']],
      '#weight' => -10,
      'date' => [
        '#type' => 'date',
        '#title' => $this->t('Date'),
        '#required' => TRUE,
        '#default_value' => $when['date'] ?? NULL,
        '#attributes' => ['min' => $this->local($this->time->getRequestTime(), 'Y-m-d')],
        '#ajax' => $refresh,
      ],
      'start' => [
        '#type' => 'select',
        '#title' => $this->t('From'),
        '#options' => $times,
        '#required' => TRUE,
        '#default_value' => $when['start'] ?? NULL,
        '#ajax' => $refresh,
      ],
      'end' => [
        '#type' => 'select',
        '#title' => $this->t('Until'),
        '#options' => $times,
        '#required' => TRUE,
        '#default_value' => $when['end'] ?? NULL,
        '#ajax' => $refresh,
      ],
    ];
    $form['availability'] = $this->availability($reservation, $when) + ['#weight' => -5];
    // units only matter for equipment pools, participants only for rooms
    $form['quantity']['#access'] = $resource->getQuantity() > 1;
    $form['participants']['#access'] = $resource->isRoom();
    $form['quantity']['widget'][0]['value']['#ajax'] = $refresh;
    $form['participants']['widget'][0]['value']['#ajax'] = $refresh;
    return $form;
  }

  /**
   * Ajax callback: returns the availability panel for the current input.
   */
  public function refresh(array $form, FormStateInterface $form_state): array {
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $reservation */
    $reservation = $this->buildEntity($form, $form_state);
    return $this->availability($reservation, $form_state->getValue('when') ?? []);
  }

  /**
   * {@inheritdoc}
   */
  protected function copyFormValuesToEntity(EntityInterface $entity, array $form, FormStateInterface $form_state): void {
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $entity */
    parent::copyFormValuesToEntity($entity, $form, $form_state);
    if ($interval = $this->interval($form_state->getValue('when') ?? [])) {
      $entity->set('start', $interval->start)->set('end', $interval->end);
    }
  }

  /**
   * {@inheritdoc}
   *
   * Runs every booking rule and shows its messages at the fields concerned.
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $reservation */
    $reservation = parent::validateForm($form, $form_state);
    // Ajax refreshes show the rules in the availability panel instead
    if (!$form_state->isSubmitted() || $form_state->hasAnyErrors()) {
      return $reservation;
    }
    if (!$this->interval($form_state->getValue('when'))) {
      $form_state->setErrorByName('when][end', $this->t('The end must be later than the start.'));
      return $reservation;
    }
    $resource = $reservation->getResource();
    // another request could take the same time between the rules and the
    // save, so bookings of a resource are checked one at a time; save()
    // releases the lock, the end of the request at the latest
    $lock = $this->lockName();
    if (!$this->lock->acquire($lock)) {
      $this->lock->wait($lock, 5);
      if (!$this->lock->acquire($lock)) {
        $form_state->setErrorByName('when', $this->t('Someone else is booking %resource right now. Try again.', ['%resource' => $resource->label()]));
        return $reservation;
      }
    }
    $messages = [];
    foreach ($this->validator->validate(ReservationRequest::fromReservation($reservation)) as $rule => $errors) {
      // capacity is about the numbers, every other rule about the time
      $element = $rule !== 'lab_booking.rule.capacity' ? 'when' : ($resource->isRoom() ? 'participants' : 'quantity');
      $messages[$element] = [...($messages[$element] ?? []), ...$errors];
    }
    foreach ($messages as $element => $errors) {
      // a form keeps one error per element, so the messages (safe markup)
      // are joined into one
      $form_state->setErrorByName($element, Markup::create(implode(' ', $errors)));
    }
    return $reservation;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $reservation = $this->reservation();
    $new = $reservation->isNew();
    $before = $reservation->getStatus();
    if ($new) {
      $this->workflow->submit($reservation, $this->currentUser());
    }
    else {
      $this->workflow->change($reservation, $this->currentUser());
    }
    $this->lock->release($this->lockName());
    $pending = $reservation->getStatus() === ReservationInterface::PENDING;
    $args = ['%resource' => $reservation->getResource()->label()];
    $this->messenger()->addStatus(match (TRUE) {
      $new && $pending => $this->t('Your reservation of %resource is waiting for approval.', $args),
      $new => $this->t('Your reservation of %resource is confirmed.', $args),
      $pending && $before !== ReservationInterface::PENDING => $this->t('The changes are saved; the reservation is waiting for approval again.'),
      default => $this->t('The changes are saved.'),
    });
    $form_state->setRedirectUrl($reservation->toUrl());
    return $new ? SAVED_NEW : SAVED_UPDATED;
  }

  /**
   * {@inheritdoc}
   */
  protected function actions(array $form, FormStateInterface $form_state): array {
    $actions = parent::actions($form, $form_state);
    $actions['submit']['#value'] = $this->reservation()->isNew() ? $this->t('Reserve') : $this->t('Save changes');
    return $actions;
  }

  /**
   * Builds the panel with the free periods of the day and the rule check.
   *
   * @param \Drupal\lab_booking\Entity\ReservationInterface $reservation
   *   The reservation as entered so far.
   * @param array $when
   *   The chosen date, start and end, as in the "when" fieldset.
   */
  protected function availability(ReservationInterface $reservation, array $when): array {
    $panel = [
      '#type' => 'container',
      '#attributes' => ['id' => 'lab-availability', 'class' => ['lab-availability'], 'aria-live' => 'polite'],
    ];
    $day = $this->day($when['date'] ?? NULL);
    if (!$day) {
      $panel['hint'] = $this->paragraph($this->t('Choose a date to see when the resource is free.'));
      return $panel;
    }
    $resource = $reservation->getResource();
    $whole_day = new Interval($day->getTimestamp(), $day->modify('+1 day')->getTimestamp());
    $free = $this->schedule->free($resource, $whole_day, $reservation->getQuantity(), $reservation->isNew() ? NULL : (int) $reservation->id());
    $panel['free'] = [
      '#theme' => 'item_list',
      '#title' => $this->t('Free on @date', ['@date' => $day->format('d.m.Y')]),
      '#items' => array_map(fn(Interval $period) => $this->local($period->start, 'H:i') . '–' . $this->local($period->end, 'H:i'), $free->toArray()),
      '#empty' => $this->t('Nothing is free on this day.'),
      '#attributes' => ['class' => ['lab-free-periods']],
    ];
    if (!$this->interval($when)) {
      return $panel;
    }
    $errors = $this->validator->validate(ReservationRequest::fromReservation($reservation));
    if ($errors) {
      $panel['check'] = [
        '#theme' => 'item_list',
        '#title' => $this->t('The chosen time cannot be booked'),
        '#items' => array_merge(...array_values($errors)),
        '#attributes' => ['class' => ['lab-check', 'lab-check--error']],
      ];
    }
    else {
      $message = $this->policies->needsApproval($reservation->getOwner(), $resource)
        ? $this->t('The chosen time is free. The reservation will wait for approval by the lab manager.')
        : $this->t('The chosen time is free.');
      $panel['check'] = $this->paragraph($message, ['lab-check', 'lab-check--ok']);
    }
    return $panel;
  }

  /**
   * Returns the date and times the form starts with.
   *
   * @return array<string, string>
   *   The "when" values of the reservation; empty if it has no time yet.
   */
  protected function initialWhen(ReservationInterface $reservation): array {
    if ($reservation->get('start')->isEmpty()) {
      return [];
    }
    $interval = $reservation->getInterval();
    return [
      'date' => $this->local($interval->start, 'Y-m-d'),
      'start' => $this->local($interval->start, 'H:i'),
      'end' => $this->local($interval->end, 'H:i'),
    ];
  }

  /**
   * Turns the chosen date and times into an interval; NULL if incomplete.
   */
  protected function interval(array $when): ?Interval {
    $day = $this->day($when['date'] ?? NULL);
    $times = $this->timeOptions();
    [$start, $end] = [(string) ($when['start'] ?? ''), (string) ($when['end'] ?? '')];
    // "HH:MM" strings compare like the times they stand for
    if (!$day || !isset($times[$start], $times[$end]) || $end <= $start) {
      return NULL;
    }
    return new Interval($this->at($day, $start), $this->at($day, $end));
  }

  /**
   * Parses a "Y-m-d" date as local midnight; NULL if it is not a real date.
   */
  protected function day(mixed $date): ?\DateTimeImmutable {
    $day = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $date, $this->schedule->timezone());
    // 2026-02-31 would roll over to March, so the date must read back the same
    return $day && $day->format('Y-m-d') === $date ? $day : NULL;
  }

  /**
   * Returns the timestamp of a local "HH:MM" time on the day.
   */
  protected function at(\DateTimeImmutable $day, string $time): int {
    [$hours, $minutes] = array_map('intval', explode(':', $time));
    return $day->setTime($hours, $minutes)->getTimestamp();
  }

  /**
   * Returns the times from the earliest opening to the latest closing.
   *
   * @return array<string, string>
   *   "HH:MM" times keyed by themselves.
   */
  protected function timeOptions(): array {
    [$first, $last] = $this->schedule->openingHours()->span() ?? ['08:00', '20:00'];
    $minutes = fn(string $time) => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    $times = [];
    for ($minute = $minutes($first); $minute <= $minutes($last); $minute += self::STEP) {
      $time = sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
      $times[$time] = $time;
    }
    return $times;
  }

  /**
   * Formats a timestamp in the site's time zone.
   */
  protected function local(int $time, string $format): string {
    return $this->dateFormatter->format($time, 'custom', $format, $this->schedule->timezone()->getName());
  }

  /**
   * Builds a paragraph render element.
   */
  protected function paragraph(\Stringable $text, array $classes = []): array {
    return ['#type' => 'html_tag', '#tag' => 'p', '#value' => $text, '#attributes' => ['class' => $classes]];
  }

  /**
   * Returns the name of the lock for bookings of the form's resource.
   */
  protected function lockName(): string {
    return 'lab_booking.resource.' . $this->reservation()->getResource()->id();
  }

  /**
   * Returns the form's reservation.
   */
  protected function reservation(): ReservationInterface {
    /** @var \Drupal\lab_booking\Entity\ReservationInterface */
    return $this->entity;
  }

}
