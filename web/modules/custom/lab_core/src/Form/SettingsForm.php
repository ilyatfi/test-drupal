<?php

declare(strict_types=1);

namespace Drupal\lab_core\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configures the faculty-wide opening hours used for booking.
 */
class SettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'lab_core_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['lab_core.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $hours = $this->config('lab_core.settings')->get('opening_hours');
    $form['opening_hours'] = [
      '#type' => 'table',
      '#caption' => $this->t('Opening hours of the faculty. Reservations must fit inside them. Leave both times empty on closed days.'),
      '#header' => [$this->t('Day'), $this->t('Opens'), $this->t('Closes')],
    ];
    foreach ($this->dayNames() as $day => $name) {
      $form['opening_hours'][$day] = [
        'day' => ['#plain_text' => $name],
        'open' => $this->timeSelect($this->t('Opens on @day', ['@day' => $name]), $hours[$day]['open'] ?? ''),
        'close' => $this->timeSelect($this->t('Closes on @day', ['@day' => $name]), $hours[$day]['close'] ?? ''),
      ];
    }
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    foreach ($form_state->getValue('opening_hours') as $day => $row) {
      // a day is either closed (both empty) or open for a positive period
      if (($row['open'] === '') !== ($row['close'] === '')) {
        $form_state->setErrorByName("opening_hours][$day][close", $this->t('Set both times or none for @day.', ['@day' => $this->dayNames()[$day]]));
      }
      elseif ($row['open'] !== '' && $row['open'] >= $row['close']) {
        $form_state->setErrorByName("opening_hours][$day][close", $this->t('On @day the closing time must be later than the opening time.', ['@day' => $this->dayNames()[$day]]));
      }
    }
    parent::validateForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $hours = array_map(
      fn(array $row) => ['open' => $row['open'], 'close' => $row['close']],
      $form_state->getValue('opening_hours'),
    );
    $this->config('lab_core.settings')->set('opening_hours', array_values($hours))->save();
    parent::submitForm($form, $form_state);
  }

  /**
   * Returns the weekday names, Monday first (index 0).
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup[]
   *   The day names.
   */
  protected function dayNames(): array {
    return [
      $this->t('Monday'),
      $this->t('Tuesday'),
      $this->t('Wednesday'),
      $this->t('Thursday'),
      $this->t('Friday'),
      $this->t('Saturday'),
      $this->t('Sunday'),
    ];
  }

  /**
   * Builds a select list of times in 30-minute steps.
   */
  protected function timeSelect(\Stringable $title, string $default): array {
    $options = [];
    for ($minutes = 0; $minutes <= 24 * 60; $minutes += 30) {
      $time = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
      $options[$time] = $time;
    }
    return [
      '#type' => 'select',
      '#title' => $title,
      '#title_display' => 'invisible',
      '#options' => $options,
      '#empty_option' => $this->t('Closed'),
      '#empty_value' => '',
      '#default_value' => $default,
    ];
  }

}
