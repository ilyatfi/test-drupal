<?php

declare(strict_types=1);

namespace Drupal\lab_core;

use Drupal\lab_core\Entity\LabResourceInterface;

/**
 * Splits the GET filters of the resource catalogue by resource kind.
 *
 * The "all" tab offers only the filters every resource has; the room and
 * equipment tabs add their own, so a filter of one kind never hides the
 * other kind.
 */
final class CatalogueFilters {

  /**
   * The filters of each tab, keyed by kind ('' for all kinds).
   */
  public const NAMES = [
    '' => ['q', 'lab'],
    LabResourceInterface::ROOM => ['q', 'lab', 'feature', 'seats'],
    LabResourceInterface::EQUIPMENT => ['q', 'lab', 'type'],
  ];

  /**
   * Returns the kind chosen in the query, or '' for all kinds.
   */
  public static function kind(array $query): string {
    $kind = $query['kind'] ?? '';
    return is_string($kind) && isset(self::NAMES[$kind]) ? $kind : '';
  }

  /**
   * Returns the filled-in filters of the query that belong to a tab.
   *
   * @param array $query
   *   The GET query of the catalogue.
   * @param string $kind
   *   The kind of the tab, or '' for all kinds.
   *
   * @return array<string, string>
   *   The kind (unless all) followed by the tab's non-empty filters.
   */
  public static function forKind(array $query, string $kind): array {
    // anything but a plain value, such as a forged array, is ignored
    $filters = array_filter(
      array_intersect_key($query, array_flip(self::NAMES[$kind])),
      fn($value) => is_string($value) && $value !== '',
    );
    return ($kind === '' ? [] : ['kind' => $kind]) + $filters;
  }

}
