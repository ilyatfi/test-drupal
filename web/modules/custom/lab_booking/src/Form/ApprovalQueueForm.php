<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Form;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\ReservationFormatter;
use Drupal\lab_booking\Workflow\ReservationStateMachine as Action;
use Drupal\lab_booking\Workflow\ReservationWorkflow;
use Drupal\lab_core\ManagedLabs;

/**
 * Lists the pending reservations of the user's labs for bulk decisions.
 */
class ApprovalQueueForm extends FormBase {

  /**
   * Reservations per page.
   */
  protected const PAGE_SIZE = 50;

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly ManagedLabs $managedLabs,
    protected readonly ReservationWorkflow $workflow,
    protected readonly ReservationFormatter $formatter,
    protected readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'lab_booking_approval_queue';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    // requests whose start has passed wait for cron to reject them
    $query = $this->storage()->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', ReservationInterface::PENDING)
      ->condition('start', $this->time->getRequestTime(), '>')
      ->sort('start')
      ->pager(self::PAGE_SIZE);
    $this->managedLabs->restrictQuery($query, 'resource.entity:lab_resource.lab', $this->currentUser());

    $options = [];
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $reservation */
    foreach ($this->storage()->loadMultiple($query->execute()) as $id => $reservation) {
      $resource = $reservation->getResource();
      $options[$id] = [
        'time' => $this->formatter->period($reservation),
        'resource' => $resource?->toLink(),
        'requester' => $reservation->getOwner()->getDisplayName(),
        'purpose' => $reservation->toLink(),
        'size' => $resource?->isRoom() ? ($reservation->get('participants')->value ?? '–') : $reservation->getQuantity(),
      ];
    }
    $form['reservations'] = [
      '#type' => 'tableselect',
      '#header' => [
        'time' => $this->t('Time'),
        'resource' => $this->t('Resource'),
        'requester' => $this->t('Requested by'),
        'purpose' => $this->t('Purpose'),
        'size' => $this->t('Units or people'),
      ],
      '#options' => $options,
      '#empty' => $this->t('No reservations are waiting for approval.'),
    ];
    $form['pager'] = ['#type' => 'pager'];
    $form['#cache']['max-age'] = 0;
    if (!$options) {
      return $form;
    }
    $form['note'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Note to the requesters'),
      '#description' => $this->t('Optional when approving, required when rejecting.'),
      '#rows' => 2,
    ];
    $form['actions'] = [
      '#type' => 'actions',
      'approve' => [
        '#type' => 'submit',
        '#value' => $this->t('Approve selected'),
        '#action' => Action::APPROVE,
        '#button_type' => 'primary',
      ],
      'reject' => ['#type' => 'submit', '#value' => $this->t('Reject selected'), '#action' => Action::REJECT],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!array_filter($form_state->getValue('reservations') ?? [])) {
      $form_state->setErrorByName('reservations', $this->t('Select at least one reservation.'));
    }
    if ($form_state->getTriggeringElement()['#action'] === Action::REJECT && trim((string) $form_state->getValue('note')) === '') {
      $form_state->setErrorByName('note', $this->t('Give a reason for the rejection.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $action = $form_state->getTriggeringElement()['#action'];
    $note = trim((string) $form_state->getValue('note'));
    $done = 0;
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $reservation */
    foreach ($this->storage()->loadMultiple(array_filter($form_state->getValue('reservations'))) as $reservation) {
      // the list may be out of date, so each reservation is checked again
      $problems = $action === Action::APPROVE ? $this->workflow->approvalProblems($reservation) : [];
      if ($problems || !$reservation->access($action)) {
        $this->messenger()->addWarning($this->t('The reservation of %resource on @time was skipped.', [
          '%resource' => $reservation->getResource()?->label(),
          '@time' => $this->formatter->period($reservation),
        ]));
        foreach ($problems as $problem) {
          $this->messenger()->addWarning($problem);
        }
        continue;
      }
      $this->workflow->apply($reservation, $action, $this->currentUser(), $note === '' ? NULL : $note);
      $done++;
    }
    if ($done) {
      $this->messenger()->addStatus($action === Action::APPROVE
        ? $this->formatPlural($done, 'Approved 1 reservation.', 'Approved @count reservations.')
        : $this->formatPlural($done, 'Rejected 1 reservation.', 'Rejected @count reservations.'));
    }
  }

  /**
   * Returns the reservation storage.
   */
  protected function storage(): EntityStorageInterface {
    return $this->entityTypeManager->getStorage('lab_reservation');
  }

}
