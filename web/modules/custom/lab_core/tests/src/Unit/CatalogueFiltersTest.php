<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_core\Unit;

use Drupal\lab_core\CatalogueFilters;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests how the catalogue's filters are split by resource kind.
 */
#[CoversClass(CatalogueFilters::class)]
#[Group('lab_core')]
class CatalogueFiltersTest extends UnitTestCase {

  /**
   * A query with every filter of both kinds and the pager.
   */
  protected const QUERY = [
    'kind' => 'room',
    'q' => 'telpa',
    'lab' => '2',
    'feature' => '5',
    'seats' => '',
    'type' => 'spectrometer',
    'page' => '1',
  ];

  /**
   * Checks the kind read from the query.
   */
  public function testKind(): void {
    $this->assertSame('room', CatalogueFilters::kind(self::QUERY));
    $this->assertSame('equipment', CatalogueFilters::kind(['kind' => 'equipment']));
    $this->assertSame('', CatalogueFilters::kind([]));
    $this->assertSame('', CatalogueFilters::kind(['kind' => 'lab']));
    $this->assertSame('', CatalogueFilters::kind(['kind' => ['room']]));
  }

  /**
   * Checks that each tab keeps only its own filled-in filters.
   */
  public function testForKind(): void {
    // the pager and empty filters are dropped, the kind goes first
    $this->assertSame(['kind' => 'room', 'q' => 'telpa', 'lab' => '2', 'feature' => '5'], CatalogueFilters::forKind(self::QUERY, 'room'));
    // the room filters do not follow to the equipment tab and vice versa
    $this->assertSame(['kind' => 'equipment', 'q' => 'telpa', 'lab' => '2', 'type' => 'spectrometer'], CatalogueFilters::forKind(self::QUERY, 'equipment'));
    $this->assertSame(['q' => 'telpa', 'lab' => '2'], CatalogueFilters::forKind(self::QUERY, ''));
    // a forged array is not a filter
    $this->assertSame([], CatalogueFilters::forKind(['q' => ['x'], 'lab' => ['1']], ''));
  }

}
