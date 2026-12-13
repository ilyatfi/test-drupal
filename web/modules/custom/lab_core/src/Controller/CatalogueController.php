<?php

declare(strict_types=1);

namespace Drupal\lab_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Url;
use Drupal\lab_core\CatalogueFilters;
use Drupal\lab_core\Entity\LabResourceInterface;
use Drupal\lab_core\Form\CatalogueFilterForm;
use Symfony\Component\HttpFoundation\Request;

/**
 * Public pages that list laboratories and bookable resources.
 */
class CatalogueController extends ControllerBase {

  /**
   * Number of resources per catalogue page.
   */
  protected const PAGE_SIZE = 12;

  public function __construct(
    protected readonly PathMatcherInterface $pathMatcher,
    protected readonly EntityRepositoryInterface $entityRepository,
  ) {}

  /**
   * Shows the filterable resource catalogue.
   */
  public function resources(Request $request): array {
    $query = $request->query->all();
    $kind = CatalogueFilters::kind($query);
    // what each tab would show with the filters it keeps
    $counts = [];
    foreach (array_keys(CatalogueFilters::NAMES) as $tab) {
      $counts[$tab] = (int) $this->filteredQuery(CatalogueFilters::forKind($query, $tab))->count()->execute();
    }
    $ids = $this->filteredQuery(CatalogueFilters::forKind($query, $kind))
      // by the names the page shows; untranslated resources come first,
      // sorted by their original names
      ->sort('name', 'ASC', $this->languageManager()->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId())
      ->sort('name')
      ->pager(self::PAGE_SIZE)
      ->execute();

    $results = [
      '#type' => 'container',
      '#attributes' => ['class' => ['lab-catalogue-results']],
      // the count heads the cards, so the heading levels follow the page title
      'count' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->formatPlural($counts[$kind], 'Found 1 resource.', 'Found @count resources.'),
        '#attributes' => ['class' => ['lab-result-count']],
      ],
      'cards' => $this->cardGrid(array_map(
        fn($resource) => ['#theme' => 'lab_resource_card', '#resource' => $resource],
        $this->entityTypeManager()->getStorage('lab_resource')->loadMultiple($ids),
      )),
      'pager' => ['#type' => 'pager'],
    ];
    if (!$counts[$kind]) {
      unset($results['count']);
      $results['cards'] = ['#markup' => '<p class="lab-empty">' . $this->t('No resources match the filters.') . '</p>'];
    }
    return [
      '#cache' => [
        // the tabs link to "/" while the catalogue is the front page
        'contexts' => ['url.query_args', 'url.path.is_front', 'user.permissions'],
        'tags' => ['lab_resource_list', 'lab_list'],
      ],
      'intro' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Find a laboratory room or a piece of equipment, check when it is free and book it.'),
        '#attributes' => ['class' => ['lab-intro']],
      ],
      'tabs' => $this->kindTabs($query, $kind, $counts),
      'filters' => $this->formBuilder()->getForm(CatalogueFilterForm::class),
      'results' => $results,
    ];
  }

  /**
   * Shows all active laboratories.
   */
  public function labs(): array {
    $labs = array_map(
      $this->entityRepository->getTranslationFromContext(...),
      $this->entityTypeManager()->getStorage('lab')->loadByProperties(['status' => 1]),
    );
    uasort($labs, fn($a, $b) => strnatcasecmp($a->label(), $b->label()));
    $counts = $this->resourceCounts();
    $cards = [];
    foreach ($labs as $id => $lab) {
      $cards[$id] = [
        '#theme' => 'lab_card',
        '#lab' => $lab,
        '#rooms' => $counts[$id][LabResourceInterface::ROOM] ?? 0,
        '#equipment' => $counts[$id][LabResourceInterface::EQUIPMENT] ?? 0,
      ];
    }
    return $this->cardGrid($cards) + [
      '#cache' => ['tags' => ['lab_list', 'lab_resource_list']],
    ];
  }

  /**
   * Builds the links that switch between all resources, rooms and equipment.
   *
   * @param array $query
   *   The GET query of the catalogue.
   * @param string $active
   *   The kind shown now, or '' for all kinds.
   * @param array<string, int> $counts
   *   The number of results of each tab, keyed by kind.
   */
  protected function kindTabs(array $query, string $active, array $counts): array {
    $labels = [
      '' => $this->t('All', [], ['context' => 'Resource kind']),
      LabResourceInterface::ROOM => $this->t('Rooms', [], ['context' => 'Resource kind']),
      LabResourceInterface::EQUIPMENT => $this->t('Equipment', [], ['context' => 'Resource kind']),
    ];
    $tabs = [
      '#type' => 'html_tag',
      '#tag' => 'nav',
      '#attributes' => ['class' => ['lab-kind-tabs'], 'aria-label' => $this->t('Resource kind')],
    ];
    foreach ($labels as $kind => $label) {
      $tabs[$kind ?: 'all'] = [
        '#type' => 'link',
        '#title' => [
          'label' => ['#plain_text' => $label],
          'count' => [
            '#type' => 'html_tag',
            '#tag' => 'span',
            '#value' => $counts[$kind],
            '#attributes' => ['class' => ['lab-kind-tab__count']],
          ],
        ],
        '#url' => Url::fromRoute($this->pathMatcher->isFrontPage() ? '<front>' : '<current>', [], [
          'query' => CatalogueFilters::forKind($query, $kind),
        ]),
        '#attributes' => ['class' => ['lab-kind-tab']] + ($kind === $active ? ['aria-current' => 'page'] : []),
      ];
    }
    return $tabs;
  }

  /**
   * Builds the catalogue query from the filters of one tab.
   *
   * @param array<string, string> $filters
   *   Filled-in filters, as returned by CatalogueFilters::forKind().
   */
  protected function filteredQuery(array $filters): QueryInterface {
    $query = $this->entityTypeManager()->getStorage('lab_resource')->getQuery()
      ->accessCheck(TRUE)
      ->condition('lab.entity:lab.status', 1)
      ->condition('service_status', LabResourceInterface::RETIRED, '<>');
    // every filter is an entity query condition, so input is always a bound
    // placeholder and never part of the SQL text
    $fields = [
      'q' => ['name', 'CONTAINS'],
      'lab' => ['lab', '='],
      'kind' => ['type', '='],
      'type' => ['equipment_type', '='],
      'feature' => ['features', '='],
      'seats' => ['capacity', '>='],
    ];
    foreach (array_intersect_key($filters, $fields) as $name => $value) {
      $query->condition($fields[$name][0], $value, $fields[$name][1]);
    }
    return $query;
  }

  /**
   * Counts the non-retired resources per laboratory and kind.
   *
   * @return array<int, array<string, int>>
   *   Counts keyed by laboratory ID and bundle.
   */
  protected function resourceCounts(): array {
    $rows = $this->entityTypeManager()->getStorage('lab_resource')->getAggregateQuery()
      ->accessCheck(FALSE)
      ->condition('service_status', LabResourceInterface::RETIRED, '<>')
      ->groupBy('lab')
      ->groupBy('type')
      ->aggregate('id', 'COUNT')
      ->execute();
    $counts = [];
    foreach ($rows as $row) {
      $counts[(int) $row['lab']][$row['type']] = (int) $row['id_count'];
    }
    return $counts;
  }

  /**
   * Wraps card render arrays in the grid container.
   */
  protected function cardGrid(array $cards): array {
    return ['#type' => 'container', '#attributes' => ['class' => ['lab-card-grid']]] + $cards;
  }

}
