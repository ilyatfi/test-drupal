<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Form;

use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\user\RoleInterface;

/**
 * Add and edit form for booking policies.
 */
class PolicyForm extends EntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    /** @var \Drupal\lab_booking\Entity\Policy $policy */
    $policy = $this->entity;

    if ($policy->isNew()) {
      // the core title "Add @entity-type" gets the wrong case in Latvian
      $form['#title'] = $this->t('Add booking policy');
      $form['id'] = [
        '#type' => 'select',
        '#title' => $this->t('Role'),
        '#options' => $this->rolesWithoutPolicy(),
        '#required' => TRUE,
      ];
    }
    $form['max_advance_days'] = $this->number($this->t('Book ahead at most'), $policy->get('max_advance_days'), $this->t('days'), 0);
    $form['min_notice_hours'] = $this->number($this->t('Book at least this long before the start'), $policy->get('min_notice_hours'), $this->t('h'), 0);
    $form['max_duration_hours'] = $this->number($this->t('Longest reservation'), $policy->get('max_duration_hours'), $this->t('h'), 1);
    $form['max_duration_hours']['#description'] = $this->t('A resource can set a shorter limit of its own.');
    $form['weekly_hours'] = $this->number($this->t('Hours per week'), $policy->get('weekly_hours'), $this->t('h'), 1);
    $form['weekly_hours']['#description'] = $this->t('Total length of the active reservations of one user in a calendar week (Monday to Sunday).');
    $form['cancel_hours'] = $this->number($this->t('Cancel at the latest'), $policy->get('cancel_hours'), $this->t('h before the start'), 0);
    $form['auto_approve'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Approve automatically'),
      '#description' => $this->t('Reservations of resources that require approval are confirmed without waiting for a lab manager.'),
      '#default_value' => $policy->get('auto_approve'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\lab_booking\Entity\Policy $policy */
    $policy = $this->entity;
    $policy->set('label', $this->entityTypeManager->getStorage('user_role')->load($policy->id())?->label());
    $status = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('Saved %label.', ['%label' => $policy->label()]));
    $form_state->setRedirectUrl($policy->toUrl('collection'));
    return $status;
  }

  /**
   * Builds a required number element with a unit suffix.
   */
  protected function number(\Stringable $title, mixed $default, \Stringable $unit, int $min): array {
    return [
      '#type' => 'number',
      '#title' => $title,
      '#default_value' => $default,
      '#field_suffix' => $unit,
      '#min' => $min,
      '#required' => TRUE,
    ];
  }

  /**
   * Returns the roles a policy can still be created for.
   *
   * Administrators skip all limits, and the anonymous and authenticated roles
   * cannot book, so they are left out.
   *
   * @return array<string, string>
   *   Role labels keyed by role ID.
   */
  protected function rolesWithoutPolicy(): array {
    /** @var \Drupal\user\RoleInterface[] $roles */
    $roles = $this->entityTypeManager->getStorage('user_role')->loadMultiple();
    $taken = $this->entityTypeManager->getStorage('lab_policy')->getQuery()->accessCheck(FALSE)->execute();
    $free = array_diff_key($roles, $taken, [RoleInterface::ANONYMOUS_ID => 0, RoleInterface::AUTHENTICATED_ID => 0]);
    return array_map(
      fn(RoleInterface $role) => (string) $role->label(),
      array_filter($free, fn(RoleInterface $role) => !$role->isAdmin()),
    );
  }

}
