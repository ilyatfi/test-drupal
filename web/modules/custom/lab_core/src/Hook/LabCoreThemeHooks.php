<?php

declare(strict_types=1);

namespace Drupal\lab_core\Hook;

use Drupal\Component\Utility\Unicode;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;
use Drupal\Core\Routing\AdminContext;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_core\Entity\LabInterface;
use Drupal\lab_core\Entity\LabResource;
use Drupal\lab_core\Entity\LabResourceInterface;

/**
 * Theme hook implementations for lab_core.
 */
class LabCoreThemeHooks {

  use StringTranslationTrait;

  public function __construct(
    protected readonly AdminContext $adminContext,
    protected readonly EntityRepositoryInterface $entityRepository,
  ) {}

  /**
   * Implements hook_preprocess_html().
   *
   * Keeps the admin sidebar on the admin pages: on the public site it would
   * squeeze the header, and managers reach the admin pages from its menu.
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    // the page is cached per route, so the decision needs no cache context
    if (!$this->adminContext->isAdminRoute()) {
      unset($variables['page_top']['navigation']);
    }
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'lab' => [
        'render element' => 'elements',
        'initial preprocess' => static::class . ':preprocessLab',
      ],
      'lab_resource' => [
        'render element' => 'elements',
        'initial preprocess' => static::class . ':preprocessLabResource',
      ],
      'lab_resource_card' => [
        'variables' => ['resource' => NULL],
        'initial preprocess' => static::class . ':preprocessLabResourceCard',
      ],
      'lab_card' => [
        'variables' => ['lab' => NULL, 'rooms' => 0, 'equipment' => 0],
        'initial preprocess' => static::class . ':preprocessLabCard',
      ],
    ];
  }

  /**
   * Implements hook_theme_suggestions_HOOK() for lab_resource.
   */
  #[Hook('theme_suggestions_lab_resource')]
  public function themeSuggestionsLabResource(array $variables): array {
    return ['lab_resource__' . $variables['elements']['#lab_resource']->bundle()];
  }

  /**
   * Prepares variables for lab.html.twig.
   */
  public function preprocessLab(array &$variables): void {
    $variables['lab'] = $variables['elements']['#lab'];
    $this->moveChildrenToContent($variables);
  }

  /**
   * Prepares variables for lab-resource.html.twig.
   */
  public function preprocessLabResource(array &$variables): void {
    /** @var \Drupal\lab_core\Entity\LabResourceInterface $resource */
    $resource = $variables['elements']['#lab_resource'];
    $variables['resource'] = $resource;
    $variables['kind'] = $resource->bundle();
    $variables['badges'] = $this->badges($resource);
    $this->moveChildrenToContent($variables);
  }

  /**
   * Prepares variables for lab-resource-card.html.twig.
   */
  public function preprocessLabResourceCard(array &$variables): void {
    /** @var \Drupal\lab_core\Entity\LabResourceInterface $resource */
    $resource = $this->entityRepository->getTranslationFromContext($variables['resource']);
    $facts = [$resource->get('location')->value];
    if ($resource->isRoom()) {
      $seats = (int) $resource->get('capacity')->value;
      $facts[] = $seats ? $this->formatPlural($seats, '1 seat', '@count seats') : NULL;
    }
    else {
      $facts[] = $resource->getEquipmentType()?->label();
      $quantity = $resource->getQuantity();
      $facts[] = $quantity > 1 ? $this->formatPlural($quantity, '1 unit', '@count units') : NULL;
    }
    $variables += [
      'url' => $resource->toUrl()->toString(),
      'name' => $resource->label(),
      'kind' => $resource->bundle(),
      'kind_label' => $resource->isRoom() ? $this->t('Room') : $this->t('Equipment'),
      'lab' => $resource->getLab()?->label(),
      'photo' => $this->photo($resource),
      'facts' => array_filter($facts),
      'badges' => $this->badges($resource),
    ];
  }

  /**
   * Prepares variables for lab-card.html.twig.
   */
  public function preprocessLabCard(array &$variables): void {
    /** @var \Drupal\lab_core\Entity\LabInterface $lab */
    $lab = $this->entityRepository->getTranslationFromContext($variables['lab']);
    $variables += [
      'url' => $lab->toUrl()->toString(),
      'name' => $lab->label(),
      'code' => $lab->getCode(),
      'building' => $lab->get('building')->value,
      'photo' => $this->photo($lab),
      'summary' => Unicode::truncate(strip_tags((string) $lab->get('description')->value), 180, TRUE, TRUE),
      // zero counts are left out
      'facts' => array_filter([
        $variables['rooms'] ? $this->formatPlural($variables['rooms'], '1 room', '@count rooms') : NULL,
        $variables['equipment'] ? $this->formatPlural($variables['equipment'], '1 equipment item', '@count equipment items') : NULL,
      ]),
    ];
  }

  /**
   * Copies render children into "content", as in core entity templates.
   */
  protected function moveChildrenToContent(array &$variables): void {
    $variables['view_mode'] = $variables['elements']['#view_mode'];
    $variables['content'] = [];
    foreach (Element::children($variables['elements']) as $key) {
      $variables['content'][$key] = $variables['elements'][$key];
    }
  }

  /**
   * Builds the card photo of a laboratory or resource, if it has one.
   */
  protected function photo(LabInterface|LabResourceInterface $entity): ?array {
    if ($entity->get('photo')->isEmpty()) {
      return NULL;
    }
    return $entity->get('photo')->view([
      'label' => 'hidden',
      'type' => 'image',
      'settings' => ['image_style' => 'lab_card'],
    ]);
  }

  /**
   * Returns the status badges of a resource.
   *
   * @return array<int, array{type: string, label: mixed}>
   *   Badges with a CSS modifier and a label.
   */
  protected function badges(LabResourceInterface $resource): array {
    $badges = [];
    if ($resource->getServiceStatus() !== LabResourceInterface::AVAILABLE) {
      $badges[] = ['type' => 'danger', 'label' => LabResource::serviceStatusOptions()[$resource->getServiceStatus()]];
    }
    if ($resource->requiresApproval()) {
      $badges[] = ['type' => 'warn', 'label' => $this->t('Requires approval')];
    }
    if ($type = $resource->getEquipmentType()) {
      if ($type->requiresCertification()) {
        $badges[] = ['type' => 'info', 'label' => $this->t('Certification needed')];
      }
    }
    return $badges;
  }

}
