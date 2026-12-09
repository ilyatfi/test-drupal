<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_core\Kernel;

use Drupal\lab_core\Controller\CatalogueController;
use Drupal\lab_core\Entity\LabResourceInterface;
use Drupal\taxonomy\Entity\Term;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the kind tabs and the filters of the resource catalogue.
 */
#[CoversClass(CatalogueController::class)]
#[Group('lab_core')]
#[RunTestsInSeparateProcesses]
class CatalogueTest extends LabKernelTestBase {

  /**
   * IDs of the resources, keyed by a short name.
   *
   * @var array<string, int>
   */
  protected array $ids = [];

  /**
   * ID of the room feature "Projector".
   */
  protected int $projector;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('taxonomy_term');
    $this->setUpCurrentUser([], ['view lab resources']);
    $term = Term::create(['vid' => 'lab_room_feature', 'name' => 'Projector']);
    $term->save();
    $this->projector = (int) $term->id();
    $lab = $this->createLab();
    $resources = [
      'hall' => ['capacity' => 20, 'features' => [$this->projector]],
      'office' => ['capacity' => 4],
      'scope' => ['type' => LabResourceInterface::EQUIPMENT],
      'retired' => ['type' => LabResourceInterface::EQUIPMENT, 'service_status' => LabResourceInterface::RETIRED],
    ];
    foreach ($resources as $name => $values) {
      $this->ids[$name] = (int) $this->createResource($lab, $values)->id();
    }
  }

  /**
   * Checks the counts, links and filters of the room tab.
   */
  public function testRoomTab(): void {
    // a stale equipment filter stays out of the room tab
    $build = $this->catalogue(['kind' => 'room', 'feature' => (string) $this->projector, 'type' => 'generic']);
    $this->assertSame([$this->ids['hall']], $this->cards($build));
    // each count is what its tab would show; the retired one is never listed
    $tabs = $build['tabs'];
    $this->assertSame([3, 1, 1], [
      $tabs['all']['#title']['count']['#value'],
      $tabs['room']['#title']['count']['#value'],
      $tabs['equipment']['#title']['count']['#value'],
    ]);
    $this->assertSame('page', $tabs['room']['#attributes']['aria-current']);
    $this->assertArrayNotHasKey('aria-current', $tabs['all']['#attributes']);
    // switching tabs keeps only the filters the other tab offers
    $this->assertSame([], $tabs['all']['#url']->getOption('query'));
    $this->assertSame(['kind' => 'equipment', 'type' => 'generic'], $tabs['equipment']['#url']->getOption('query'));
    // the form offers the room filters and keeps the tab
    $form = $build['filters'];
    $this->assertArrayHasKey('feature', $form);
    $this->assertArrayHasKey('seats', $form);
    $this->assertArrayNotHasKey('type', $form);
    $this->assertSame('room', $form['kind']['#value']);
  }

  /**
   * Checks the "all" tab and an empty result.
   */
  public function testAllAndEmpty(): void {
    // room and equipment filters do not apply to all resources
    $build = $this->catalogue(['seats' => '10', 'type' => 'other']);
    $this->assertEqualsCanonicalizing([$this->ids['hall'], $this->ids['office'], $this->ids['scope']], $this->cards($build));
    $this->assertSame('page', $build['tabs']['all']['#attributes']['aria-current']);
    $this->assertArrayNotHasKey('seats', $build['filters']);
    $this->assertArrayNotHasKey('kind', $build['filters']);

    $build = $this->catalogue(['kind' => 'room', 'seats' => '50']);
    $this->assertArrayNotHasKey('count', $build['results']);
    $this->assertStringContainsString('lab-empty', (string) $build['results']['cards']['#markup']);
  }

  /**
   * Builds the catalogue page for a GET query.
   */
  protected function catalogue(array $query): array {
    $request = Request::create('/', 'GET', $query);
    // the form builder needs the session of the test's request
    $request->setSession($this->container->get('request_stack')->getCurrentRequest()->getSession());
    $this->container->get('request_stack')->push($request);
    return CatalogueController::create($this->container)->resources($request);
  }

  /**
   * Returns the IDs of the resource cards on a catalogue page.
   *
   * @return int[]
   *   The resource IDs in page order.
   */
  protected function cards(array $build): array {
    return array_values(array_filter(array_keys($build['results']['cards']), 'is_int'));
  }

}
