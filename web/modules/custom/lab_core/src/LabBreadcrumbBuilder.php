<?php

declare(strict_types=1);

namespace Drupal\lab_core;

use Drupal\Core\Breadcrumb\Breadcrumb;
use Drupal\Core\Breadcrumb\BreadcrumbBuilderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Link;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_core\Entity\LabResourceInterface;

/**
 * Places laboratories and their resources under the list of laboratories.
 *
 * Their URL aliases (/laboratorijas/…, /resursi/…) do not start with the
 * paths of the lists, so core's path-based breadcrumb shows only "Home".
 */
class LabBreadcrumbBuilder implements BreadcrumbBuilderInterface {

  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public function applies(RouteMatchInterface $route_match, ?CacheableMetadata $cacheable_metadata = NULL): bool {
    $cacheable_metadata?->addCacheContexts(['route']);
    return in_array($route_match->getRouteName(), ['entity.lab.canonical', 'entity.lab_resource.canonical'], TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function build(RouteMatchInterface $route_match): Breadcrumb {
    $breadcrumb = new Breadcrumb();
    $breadcrumb->addCacheContexts(['route']);
    $breadcrumb->addLink(Link::createFromRoute($this->t('Home'), '<front>'));
    $breadcrumb->addLink(Link::createFromRoute($this->t('Laboratories'), 'lab_core.labs'));
    $resource = $route_match->getParameter('lab_resource');
    if ($resource instanceof LabResourceInterface && ($lab = $resource->getLab())) {
      $breadcrumb->addLink($lab->toLink());
      $breadcrumb->addCacheableDependency($lab);
    }
    return $breadcrumb;
  }

}
