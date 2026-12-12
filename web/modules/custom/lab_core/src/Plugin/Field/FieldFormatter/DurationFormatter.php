<?php

declare(strict_types=1);

namespace Drupal\lab_core\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Shows a number of minutes as hours and minutes, such as "1 h 30 min".
 */
#[FieldFormatter(
  id: 'lab_duration',
  label: new TranslatableMarkup('Duration'),
  field_types: ['integer'],
)]
class DurationFormatter extends FormatterBase {

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $elements = [];
    foreach ($items->getValue() as $delta => $item) {
      $elements[$delta] = ['#markup' => static::format((int) $item['value'])];
    }
    return $elements;
  }

  /**
   * Formats minutes with the SI symbols, which Latvian uses as well.
   */
  public static function format(int $minutes): string {
    $hours = intdiv($minutes, 60);
    $rest = $minutes % 60;
    if (!$hours) {
      return "$rest min";
    }
    return $rest ? "$hours h $rest min" : "$hours h";
  }

}
