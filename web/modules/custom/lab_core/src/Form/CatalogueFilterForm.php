<?php

declare(strict_types=1);

namespace Drupal\lab_core\Form;

use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Url;
use Drupal\lab_core\CatalogueFilters;

/**
 * Filters of the resource catalogue, submitted as GET query parameters.
 */
class CatalogueFilterForm extends FormBase {

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly PathMatcherInterface $pathMatcher,
    protected readonly EntityRepositoryInterface $entityRepository,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'lab_core_catalogue_filter';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $kind = CatalogueFilters::kind($this->getRequest()->query->all());
    $values = CatalogueFilters::forKind($this->getRequest()->query->all(), $kind);
    $offered = array_flip(CatalogueFilters::NAMES[$kind]);
    $form['#method'] = 'get';
    $form['#token'] = FALSE;
    $form['#attributes']['class'][] = 'lab-filters';
    $form['#after_build'][] = [static::class, 'removeFormIds'];
    $form['#attached']['library'][] = 'lab_core/catalogue';

    $form['q'] = [
      '#type' => 'search',
      '#title' => $this->t('Search'),
      '#placeholder' => $this->t('e.g. spectrometer'),
      '#default_value' => $values['q'] ?? '',
      '#size' => 24,
    ];
    $form['lab'] = $this->select($this->t('Laboratory'), $this->options('lab', ['status' => 1]), $this->t('All laboratories'), $values['lab'] ?? NULL);
    // each tab offers only the filters of its kind
    if (isset($offered['type'])) {
      $form['type'] = $this->select($this->t('Equipment type'), $this->options('lab_equipment_type'), $this->t('Any type'), $values['type'] ?? NULL);
    }
    if (isset($offered['feature'])) {
      $form['feature'] = $this->select($this->t('Room feature'), $this->options('taxonomy_term', ['vid' => 'lab_room_feature']), $this->t('Any feature'), $values['feature'] ?? NULL);
    }
    if (isset($offered['seats'])) {
      $form['seats'] = [
        '#type' => 'number',
        '#title' => $this->t('Seats at least'),
        '#min' => 1,
        '#default_value' => $values['seats'] ?? '',
      ];
    }
    if ($kind) {
      // keeps the tab when the filters are submitted
      $form['kind'] = ['#type' => 'hidden', '#value' => $kind];
    }
    $form['actions'] = ['#type' => 'actions'];
    // with JavaScript the filters apply as they change, so the button is hidden
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Filter'),
      '#name' => '',
      '#attributes' => ['class' => ['js-hide']],
    ];
    $form['actions']['reset'] = [
      '#type' => 'link',
      '#title' => $this->t('Reset'),
      // the front page keeps its own address
      '#url' => Url::fromRoute($this->pathMatcher->isFrontPage() ? '<front>' : '<current>', [], [
        'query' => $kind ? ['kind' => $kind] : [],
      ]),
      '#attributes' => ['class' => ['button', 'lab-filters__reset']],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // the browser sends the values as a GET query, the controller reads them
  }

  /**
   * Keeps internal form fields out of the shareable GET query string.
   */
  public static function removeFormIds(array $form): array {
    unset($form['form_build_id'], $form['form_id']);
    return $form;
  }

  /**
   * Builds a select element with an "all" option.
   */
  protected function select(\Stringable $title, array $options, \Stringable $empty, ?string $default): array {
    return [
      '#type' => 'select',
      '#title' => $title,
      '#options' => $options,
      '#empty_option' => $empty,
      '#default_value' => $default,
    ];
  }

  /**
   * Returns entity labels keyed by ID, sorted by label.
   */
  protected function options(string $entity_type_id, array $conditions = []): array {
    $entities = $this->entityTypeManager->getStorage($entity_type_id)->loadByProperties($conditions);
    $options = array_map(fn($entity) => $this->entityRepository->getTranslationFromContext($entity)->label(), $entities);
    natcasesort($options);
    return $options;
  }

}
