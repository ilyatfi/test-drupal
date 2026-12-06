<?php

declare(strict_types=1);

namespace Drupal\lab_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\lab_core\Entity\LabResourceInterface;
use Drupal\lab_core\Form\CatalogueFilterForm;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;

/**
 * Public pages that list laboratories and bookable resources.
 */
class CatalogueController extends ControllerBase {

  /**
   * Number of resources per catalogue page.
   */
  protected const PAGE_SIZE = 12;

  /**
   * Shows the filterable resource catalogue.
   */
  public function resources(Request $request): array {
    $storage = $this->entityTypeManager()->getStorage('lab_resource');
    $total = (int) $this->filteredQuery($request->query)->count()->execute();
    $ids = $this->filteredQuery($request->query)
      ->sort('name')
      ->pager(self::PAGE_SIZE)
      ->execute();

    $build = [
      '#cache' => [
        'contexts' => ['url.query_args', 'user.permissions'],
        'tags' => ['lab_resource_list', 'lab_list'],
      ],
      'intro' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Find a laboratory room or a piece of equipment, check when it is free and book it.'),
        '#attributes' => ['class' => ['lab-intro']],
      ],
      'filters' => $this->formBuilder()->getForm(CatalogueFilterForm::class),
      'count' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->formatPlural($total, 'Found 1 resource.', 'Found @count resources.'),
        '#attributes' => ['class' => ['lab-result-count']],
      ],
      'results' => $this->cardGrid(array_map(
        fn($resource) => ['#theme' => 'lab_resource_card', '#resource' => $resource],
        $storage->loadMultiple($ids),
      )),
      'pager' => ['#type' => 'pager'],
    ];
    if (!$total) {
      unset($build['count']);
      $build['results'] = ['#markup' => '<p class="lab-empty">' . $this->t('No resources match the filters.') . '</p>'];
    }
    return $build;
  }

  /**
   * Shows all active laboratories.
   */
  public function labs(): array {
    $labs = $this->entityTypeManager()->getStorage('lab')->loadByProperties(['status' => 1]);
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
   * Builds the catalogue query from the GET filters.
   */
  protected function filteredQuery(InputBag $filters): QueryInterface {
    $query = $this->entityTypeManager()->getStorage('lab_resource')->getQuery()
      ->accessCheck(TRUE)
      ->condition('lab.entity:lab.status', 1)
      ->condition('service_status', LabResourceInterface::RETIRED, '<>');
    // every filter is an entity query condition, so input is always a bound
    // placeholder and never part of the SQL text
    $conditions = [
      'name' => [$filters->get('q'), 'CONTAINS'],
      'lab' => [$filters->get('lab'), '='],
      'type' => [$filters->get('kind'), '='],
      'equipment_type' => [$filters->get('type'), '='],
      'features' => [$filters->get('feature'), '='],
      'capacity' => [$filters->get('seats'), '>='],
    ];
    foreach ($conditions as $field => [$value, $operator]) {
      if ($value !== NULL && $value !== '') {
        $query->condition($field, $value, $operator);
      }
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
