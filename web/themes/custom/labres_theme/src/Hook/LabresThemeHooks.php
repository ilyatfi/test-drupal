<?php

declare(strict_types=1);

namespace Drupal\labres_theme\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageManager;

/**
 * Hook implementations of the LabRes theme.
 */
class LabresThemeHooks {

  /**
   * Implements hook_preprocess_HOOK() for links__language_block.
   *
   * Shortens the language switcher to codes such as "LV" and "EN". The full
   * name is kept for screen readers and as a tooltip, written in the language
   * itself, so visitors find their language whatever the page's language.
   */
  #[Hook('preprocess_links__language_block')]
  public function preprocessLanguageLinks(array &$variables): void {
    $names = LanguageManager::getStandardLanguageList();
    foreach ($variables['links'] as $langcode => &$item) {
      $name = $names[$langcode][1] ?? $langcode;
      $item['link']['#title'] = [
        'code' => ['#markup' => strtoupper($langcode), '#prefix' => '<span aria-hidden="true">', '#suffix' => '</span>'],
        'name' => ['#markup' => $name, '#prefix' => '<span class="visually-hidden">', '#suffix' => '</span>'],
      ];
      $item['link']['#options']['attributes']['lang'] = $langcode;
      $item['link']['#options']['attributes']['title'] = $name;
    }
  }

}
