<?php

declare(strict_types=1);

namespace Drupal\lab_core\Entity;

use Drupal\Core\Entity\EntityInterface;

/**
 * Gives referenced entities in the language of the page.
 *
 * A reference field loads the original, so without this the names of
 * laboratories and resources would stay Latvian on English pages.
 */
trait TranslatedReferenceTrait {

  /**
   * Returns the entity a reference field points to, in the page's language.
   */
  protected function translatedReference(string $field_name): ?EntityInterface {
    $entity = $this->get($field_name)->entity;
    return $entity ? \Drupal::service('entity.repository')->getTranslationFromContext($entity) : NULL;
  }

}
