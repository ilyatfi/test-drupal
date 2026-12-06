<?php

declare(strict_types=1);

namespace Drupal\lab_core\Form;

use Drupal\Core\Form\FormStateInterface;
use Drupal\lab_core\Entity\LabResource;

/**
 * Add and edit form for resources; shows only the fields of the bundle.
 */
class LabResourceForm extends LabEntityForm {

  /**
   * Fields grouped under "Booking rules".
   */
  protected const BOOKING_FIELDS = ['service_status', 'requires_approval', 'min_duration', 'max_duration', 'buffer'];

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    foreach (LabResource::fieldsHiddenFor($this->entity->bundle()) as $field) {
      $form[$field]['#access'] = FALSE;
    }
    // shows the asterisk; the LabResourceSettings constraint enforces it
    $form['equipment_type']['widget']['#required'] = TRUE;
    $form['booking'] = [
      '#type' => 'details',
      '#title' => $this->t('Booking rules'),
      '#open' => TRUE,
      '#weight' => 11,
    ];
    foreach (self::BOOKING_FIELDS as $field) {
      $form[$field]['#group'] = 'booking';
    }
    return $form;
  }

}
