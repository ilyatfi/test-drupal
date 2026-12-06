<?php

declare(strict_types=1);

namespace Drupal\lab_core\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Add and edit form for the LabRes content entities.
 */
class LabEntityForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $status = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('Saved %label.', ['%label' => $this->entity->label()]));
    $route = $this->entity->hasLinkTemplate('canonical') ? 'canonical' : 'collection';
    $form_state->setRedirectUrl($this->entity->toUrl($route));
    return $status;
  }

}
