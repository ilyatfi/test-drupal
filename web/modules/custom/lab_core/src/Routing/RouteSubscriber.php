<?php

declare(strict_types=1);

namespace Drupal\lab_core\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\lab_core\Controller\AccessDeniedController;
use Drupal\lab_core\Entity\LabResourceInterface;
use Symfony\Component\Routing\RouteCollection;

/**
 * Adjusts core and generated routes.
 *
 * Core builds add-form titles like "Add @entity-type", which cannot be
 * inflected correctly in Latvian, so every add page gets its own full
 * sentence. The access denied page also offers visitors to log in.
 */
class RouteSubscriber extends RouteSubscriberBase {

  /**
   * Page titles keyed by route name.
   */
  protected const TITLES = [
    'entity.lab.add_form' => 'Add laboratory',
    'entity.lab_resource.add_page' => 'Add resource',
    'entity.lab_blackout.add_form' => 'Add blackout period',
    'entity.lab_certification.add_form' => 'Grant certification',
    'entity.lab_equipment_type.add_form' => 'Add equipment type',
  ];

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    foreach (self::TITLES as $name => $title) {
      if ($route = $collection->get($name)) {
        $defaults = $route->getDefaults();
        unset($defaults['_title_callback']);
        $route->setDefaults(['_title' => $title] + $defaults);
      }
    }
    $collection->get('entity.lab_resource.add_form')
      ?->setDefault('_title_callback', static::class . '::resourceAddTitle');
    $collection->get('system.403')
      ?->setDefault('_controller', AccessDeniedController::class . '::page');
  }

  /**
   * Returns the title of the add form of a resource bundle.
   */
  public static function resourceAddTitle(string $type): TranslatableMarkup {
    return $type === LabResourceInterface::ROOM
      ? new TranslatableMarkup('Add room')
      : new TranslatableMarkup('Add equipment');
  }

}
