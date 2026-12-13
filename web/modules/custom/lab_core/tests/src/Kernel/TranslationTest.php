<?php

declare(strict_types=1);

namespace Drupal\Tests\lab_core\Kernel;

use Drupal\lab_core\Entity\Blackout;
use Drupal\lab_core\Entity\TranslatedReferenceTrait;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that laboratories and resources show in the language of the page.
 *
 * The test site is English, with Latvian added as the second language.
 */
#[CoversTrait(TranslatedReferenceTrait::class)]
#[Group('lab_core')]
#[RunTestsInSeparateProcesses]
class TranslationTest extends LabKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('taxonomy_term');
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('lv')->save();
    $this->setUpCurrentUser([], ['view lab resources', 'administer lab resources']);
  }

  /**
   * References give the translation in the page's language, if there is one.
   */
  public function testReferences(): void {
    $lab = $this->createLab(['name' => 'Chemistry lab']);
    $lab->addTranslation('lv', ['name' => 'Ķīmijas laboratorija'])->save();
    $room = $this->createResource($lab, ['name' => 'Room 214']);
    $blackout = Blackout::create(['lab' => $lab->id(), 'resource' => $room->id(), 'reason' => 'Repairs']);
    $labels = fn() => [$room->getLab()->label(), $blackout->getLab()->label(), $blackout->getResource()->label()];
    $this->assertSame(['Chemistry lab', 'Chemistry lab', 'Room 214'], $labels());

    $this->setPageLanguage('lv');
    // the room is not translated, so it keeps its original name
    $this->assertSame(['Ķīmijas laboratorija', 'Ķīmijas laboratorija', 'Room 214'], $labels());
  }

  /**
   * The catalogue and the admin list sort by the names the page shows.
   */
  public function testOrder(): void {
    $lab = $this->createLab();
    $ids = [];
    foreach (['Alpha' => 'Zeta', 'Beta' => 'Alfa', 'Gamma' => NULL] as $name => $latvian) {
      $resource = $this->createResource($lab, ['name' => $name]);
      if ($latvian) {
        $resource->addTranslation('lv', ['name' => $latvian])->save();
      }
      $ids[$name] = (int) $resource->id();
    }
    $list = fn() => array_map(
      fn($resource) => $resource->label(),
      $this->container->get('entity_type.manager')->getListBuilder('lab_resource')->load(),
    );
    $this->assertSame([$ids['Alpha'], $ids['Beta'], $ids['Gamma']], $this->cards($this->catalogue([])));
    $this->assertSame(['Alpha', 'Beta', 'Gamma'], array_values($list()));

    $this->setPageLanguage('lv');
    // the untranslated resource is grouped before the translated ones
    $this->assertSame([$ids['Gamma'], $ids['Beta'], $ids['Alpha']], $this->cards($this->catalogue([])));
    $this->assertSame(['Gamma', 'Alfa', 'Zeta'], array_values($list()));
  }

  /**
   * Makes a language the language of the page, as core's own tests do.
   */
  protected function setPageLanguage(string $langcode): void {
    // without negotiation, the page is in the default language
    $this->container->get('language.default')->set(ConfigurableLanguage::load($langcode));
    $this->container->get('language_manager')->reset();
  }

}
