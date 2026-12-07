<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Form;

use Drupal\Core\Entity\ContentEntityConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\ReservationFormatter;
use Drupal\lab_booking\Workflow\ReservationStateMachine as Action;
use Drupal\lab_booking\Workflow\ReservationWorkflow;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Confirms approving, rejecting or cancelling a reservation.
 *
 * One class serves the three form operations; each operation has the name
 * of its state machine action.
 */
class ReservationActionForm extends ContentEntityConfirmFormBase {

  /**
   * The reservation workflow.
   */
  protected ReservationWorkflow $workflow;

  /**
   * The reservation formatter.
   */
  protected ReservationFormatter $formatter;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $form = parent::create($container);
    $form->workflow = $container->get(ReservationWorkflow::class);
    $form->formatter = $container->get(ReservationFormatter::class);
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    $args = ['@resource' => $this->reservation()->getResource()?->label()];
    return match ($this->getOperation()) {
      Action::APPROVE => $this->t('Approve the reservation of @resource?', $args),
      Action::REJECT => $this->t('Reject the reservation of @resource?', $args),
      default => $this->t('Cancel the reservation of @resource?', $args),
    };
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): TranslatableMarkup {
    $reservation = $this->reservation();
    return $this->t('Time: @time. Requested by: @name. Purpose: @purpose.', [
      '@time' => $this->formatter->period($reservation),
      '@name' => $reservation->getOwner()->getDisplayName(),
      '@purpose' => $reservation->label(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText(): TranslatableMarkup {
    return match ($this->getOperation()) {
      Action::APPROVE => $this->t('Approve'),
      Action::REJECT => $this->t('Reject'),
      default => $this->t('Cancel reservation'),
    };
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelText(): TranslatableMarkup {
    // "Cancel" would be confused with cancelling the reservation
    return $this->t('Back');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return $this->entity->toUrl();
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildForm($form, $form_state);
    $required = $this->workflow->requiresNote($this->reservation(), $this->getOperation(), $this->currentUser());
    $form['note'] = [
      '#type' => 'textarea',
      '#title' => $required ? $this->t('Reason') : $this->t('Note'),
      '#description' => $this->t('The requester sees it with the reservation.'),
      '#required' => $required,
      '#rows' => 3,
      // below the description, above the buttons
      '#weight' => 10,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * An approval checks again what may have changed while the request waited.
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $reservation = parent::validateForm($form, $form_state);
    if ($this->getOperation() === Action::APPROVE && ($problems = $this->workflow->approvalProblems($this->reservation()))) {
      // a form keeps one error per element, so the messages (safe markup)
      // are joined into one
      $form_state->setErrorByName('', Markup::create(implode(' ', $problems)));
    }
    return $reservation;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $reservation = $this->reservation();
    $note = trim((string) $form_state->getValue('note'));
    $this->workflow->apply($reservation, $this->getOperation(), $this->currentUser(), $note === '' ? NULL : $note);
    $this->messenger()->addStatus(match ($this->getOperation()) {
      Action::APPROVE => $this->t('The reservation is approved.'),
      Action::REJECT => $this->t('The reservation is rejected.'),
      default => $this->t('The reservation is cancelled.'),
    });
    $form_state->setRedirectUrl($reservation->toUrl());
  }

  /**
   * Returns the form's reservation.
   */
  protected function reservation(): ReservationInterface {
    /** @var \Drupal\lab_booking\Entity\ReservationInterface */
    return $this->entity;
  }

}
