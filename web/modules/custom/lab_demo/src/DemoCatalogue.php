<?php

declare(strict_types=1);

namespace Drupal\lab_demo;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\lab_booking\Schedule\ScheduleRepository;
use Drupal\lab_core\Entity\LabInterface;
use Drupal\lab_core\Entity\LabResourceInterface;

/**
 * Creates the demo users, laboratories, resources and certifications.
 *
 * The content comes from data/demo.yml. Records are found by their natural
 * keys, so existing ones are kept as they are and a second run creates
 * nothing; this also keeps the data people have entered by hand.
 */
class DemoCatalogue {

  /**
   * Labels of the counted records, in the order they are built.
   */
  protected const LABELS = [
    'taxonomy_term' => 'Room features',
    'user' => 'Users',
    'lab' => 'Laboratories',
    'lab_resource' => 'Resources',
    'translation' => 'English translations',
    'lab_certification' => 'Certifications',
  ];

  /**
   * The parsed demo content.
   */
  protected array $data;

  /**
   * Created and kept records, keyed by entity type.
   *
   * @var array<string, array{int, int}>
   */
  protected array $counts = [];

  /**
   * The demo users, keyed by name.
   *
   * @var array<string, \Drupal\user\UserInterface>
   */
  protected array $users = [];

  /**
   * The demo laboratories, keyed by code.
   *
   * @var array<string, \Drupal\lab_core\Entity\LabInterface>
   */
  protected array $labs = [];

  /**
   * The demo resources, keyed by lab code and name.
   *
   * @var array<string, array<string, \Drupal\lab_core\Entity\LabResourceInterface>>
   */
  protected array $resources = [];

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly LanguageManagerInterface $languageManager,
    protected readonly ScheduleRepository $schedule,
    protected readonly TimeInterface $time,
  ) {}

  /**
   * Returns the demo content.
   */
  public function data(): array {
    return $this->data ??= Yaml::decode((string) file_get_contents(dirname(__DIR__) . '/data/demo.yml'));
  }

  /**
   * Returns the start of the current day in the site's time zone.
   */
  public function today(): \DateTimeImmutable {
    return (new \DateTimeImmutable('@' . $this->time->getRequestTime()))->setTimezone($this->schedule->timezone())->setTime(0, 0);
  }

  /**
   * Finds or creates every record of the demo content.
   *
   * @return array<int, array{string, int, int, string}>
   *   Rows of item, created, kept and an empty "removed" column.
   *
   * @throws \RuntimeException
   *   When a role or equipment type the content needs is not configured.
   */
  public function build(): array {
    $data = $this->data();
    $this->counts = array_fill_keys(array_keys(self::LABELS), [0, 0]);
    $features = [];
    foreach ($data['features'] as $name => $english) {
      $features[$name] = $this->ensure('taxonomy_term', ['vid' => 'lab_room_feature', 'name' => $name], []);
      $this->translate($features[$name], ['name' => $english]);
    }
    foreach ($data['users'] as $name => $user) {
      $this->requireConfig('user_role', $user['role']);
      /** @var \Drupal\user\UserInterface $account */
      $account = $this->ensure('user', ['name' => $name], [
        'mail' => $name . '@labres.test',
        'full_name' => $user['full_name'],
        'roles' => [$user['role']],
        'status' => TRUE,
        'preferred_langcode' => $this->languageManager->getDefaultLanguage()->getId(),
      ]);
      $this->users[$name] = $account;
    }
    foreach ($data['labs'] as $code => $values) {
      /** @var \Drupal\lab_core\Entity\LabInterface $lab */
      $lab = $this->ensure('lab', ['code' => $code], [
        'name' => $values['name'],
        'building' => $values['building'],
        'email' => $values['email'],
        'managers' => $this->userIds($values['managers']),
        'description' => $this->html($values['description']),
        'status' => TRUE,
      ]);
      $this->translate($lab, ['description' => $this->html($values['en']['description'])] + $values['en']);
      $this->labs[$code] = $lab;
      foreach ($values['resources'] as $name => $resource) {
        if (isset($resource['equipment_type'])) {
          $this->requireConfig('lab_equipment_type', $resource['equipment_type']);
        }
        $english = $resource['en'];
        unset($resource['en']);
        /** @var \Drupal\lab_core\Entity\LabResourceInterface $entity */
        $entity = $this->ensure('lab_resource', ['lab' => $lab->id(), 'name' => $name], [
          'features' => array_map(fn(string $feature) => $features[$feature]->id(), $resource['features'] ?? []),
          'description' => $this->html($resource['description']),
        ] + $resource);
        $this->translate($entity, ['description' => $this->html($english['description'])] + $english);
        $this->resources[$code][$name] = $entity;
      }
    }
    foreach ($data['certifications'] as $certification) {
      $this->ensure('lab_certification', [
        'user' => $this->users[$certification['user']]->id(),
        'equipment_type' => $certification['equipment_type'],
      ], [
        'valid_until' => $this->today()->modify(sprintf('%+d days', $certification['days']))->format('Y-m-d'),
        'uid' => $this->users[$certification['by']]->id(),
      ]);
    }
    $rows = [];
    foreach (self::LABELS as $entity_type_id => $label) {
      $rows[] = [$label, ...$this->counts[$entity_type_id], ''];
    }
    return $rows;
  }

  /**
   * Returns the demo users, keyed by name.
   *
   * @return array<string, \Drupal\user\UserInterface>
   *   The users found or created by build().
   */
  public function users(): array {
    return $this->users;
  }

  /**
   * Returns a demo laboratory.
   */
  public function lab(string $code): LabInterface {
    return $this->labs[$code];
  }

  /**
   * Returns the demo resources, keyed by lab code and name.
   *
   * @return array<string, array<string, \Drupal\lab_core\Entity\LabResourceInterface>>
   *   The resources found or created by build().
   */
  public function resources(): array {
    return $this->resources;
  }

  /**
   * Returns a demo resource.
   */
  public function resource(string $code, string $name): LabResourceInterface {
    return $this->resources[$code][$name];
  }

  /**
   * Adds the English translation of a record, unless it already has one.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The record, in Latvian.
   * @param array $values
   *   English values of its translatable fields.
   */
  public function translate(ContentEntityInterface $entity, array $values): void {
    // only a site that translates this content into English gets the texts
    if (!$entity->isTranslatable() || !$this->languageManager->getLanguage('en')) {
      return;
    }
    $exists = $entity->hasTranslation('en');
    if (!$exists) {
      $entity->addTranslation('en', $values)->save();
    }
    $this->counts['translation'][$exists ? 1 : 0]++;
  }

  /**
   * Loads the entity with the key values, or creates it with the other values.
   */
  protected function ensure(string $entity_type_id, array $keys, array $values): ContentEntityInterface {
    $storage = $this->entityTypeManager->getStorage($entity_type_id);
    $found = $storage->loadByProperties($keys);
    /** @var \Drupal\Core\Entity\ContentEntityInterface $entity */
    $entity = reset($found) ?: $storage->create($keys + $values);
    // counted as created or kept
    $this->counts[$entity_type_id][$entity->isNew() ? 0 : 1]++;
    if ($entity->isNew()) {
      $entity->save();
    }
    return $entity;
  }

  /**
   * Checks that a configuration entity the content refers to exists.
   *
   * @throws \RuntimeException
   *   When it does not.
   */
  protected function requireConfig(string $entity_type_id, string $id): void {
    if (!$this->entityTypeManager->getStorage($entity_type_id)->load($id)) {
      throw new \RuntimeException(sprintf('The %s "%s" is missing; import the site configuration first.', $entity_type_id, $id));
    }
  }

  /**
   * Returns the IDs of demo users.
   *
   * @param string[] $names
   *   The user names.
   *
   * @return int[]
   *   The IDs.
   */
  protected function userIds(array $names): array {
    return array_map(fn(string $name) => (int) $this->users[$name]->id(), $names);
  }

  /**
   * Turns a sentence into the value of a formatted text field.
   */
  protected function html(string $text): array {
    return ['value' => '<p>' . Html::escape($text) . '</p>', 'format' => 'basic_html'];
  }

}
