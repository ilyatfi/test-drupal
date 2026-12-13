<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_core\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\lab_core\Controller\CatalogueController;
use Drupal\lab_core\Entity\EquipmentType;
use Drupal\lab_core\Entity\Lab;
use Drupal\lab_core\Entity\LabInterface;
use Drupal\lab_core\Entity\LabResource;
use Drupal\lab_core\Entity\LabResourceInterface;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * Base class for kernel tests that need laboratories and resources.
 */
abstract class LabKernelTestBase extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'datetime',
    'field',
    'file',
    'filter',
    'image',
    'lab_core',
    'options',
    'path',
    'path_alias',
    'system',
    'taxonomy',
    'text',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected bool $usesSuperUserAccessPolicy = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'path_alias', 'lab', 'lab_resource', 'lab_blackout'] as $entity_type_id) {
      $this->installEntitySchema($entity_type_id);
    }
    // also proves that the module's default config matches its schema
    $this->installConfig(['lab_core']);
  }

  /**
   * Creates and saves an active laboratory.
   */
  protected function createLab(array $values = []): LabInterface {
    $lab = Lab::create($values + [
      'name' => $this->randomMachineName(),
      'code' => $this->randomMachineName(8),
      'status' => TRUE,
    ]);
    $lab->save();
    return $lab;
  }

  /**
   * Creates and saves a resource; equipment gets a type automatically.
   */
  protected function createResource(LabInterface $lab, array $values = []): LabResourceInterface {
    $values += ['type' => LabResourceInterface::ROOM];
    if ($values['type'] === LabResourceInterface::EQUIPMENT) {
      $values += ['equipment_type' => $this->equipmentType()->id()];
    }
    $resource = LabResource::create($values + [
      'name' => $this->randomMachineName(),
      'lab' => $lab->id(),
    ]);
    $resource->save();
    return $resource;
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

  /**
   * Returns a saved equipment type, creating it on first use.
   */
  protected function equipmentType(): EquipmentType {
    $type = EquipmentType::load('generic');
    if (!$type) {
      $type = EquipmentType::create(['id' => 'generic', 'label' => 'Generic']);
      $type->save();
    }
    return $type;
  }

}
