<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_core\Unit;

use Drupal\lab_core\Plugin\Field\FieldFormatter\DurationFormatter;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests how reservation lengths are shown.
 */
#[CoversClass(DurationFormatter::class)]
#[Group('lab_core')]
class DurationFormatterTest extends UnitTestCase {

  /**
   * Checks minutes, whole hours and both together.
   */
  #[DataProvider('durations')]
  public function testFormat(int $minutes, string $expected): void {
    $this->assertSame($expected, DurationFormatter::format($minutes));
  }

  /**
   * Provides minutes and their expected text.
   */
  public static function durations(): array {
    return [
      'no pause' => [0, '0 min'],
      'minutes only' => [45, '45 min'],
      'one hour' => [60, '1 h'],
      'hours and minutes' => [90, '1 h 30 min'],
      'a working day' => [480, '8 h'],
    ];
  }

}
