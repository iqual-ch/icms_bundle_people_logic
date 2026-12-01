<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_bundle_people_logic\Kernel;

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\paragraphs\Entity\ParagraphsType;
use PHPUnit\Framework\Attributes\Group;

/**
 * Update 11002 adds the sorting option to people listings (ICMS-584).
 *
 * Sites that had the bundle before the option existed get the field storage,
 * the field on the listing paragraph, its form widget and the GraphQL
 * exposure from the update. The storage may already exist because another
 * listing paragraph of the site has the same field.
 */
#[Group('icms_bundle_people')]
class SortingUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'text',
    'options',
    'node',
    'entity_reference_revisions',
    'paragraphs',
  ];

  /**
   * {@inheritdoc}
   *
   * The GraphQL server config the update edits has no schema in this test.
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('paragraph');
    $this->installConfig(['system']);
    require_once dirname(__DIR__, 3) . '/icms_bundle_people_logic.install';

    ParagraphsType::create(['id' => 'icms_layout_people', 'label' => 'People'])->save();
    EntityFormDisplay::create([
      'targetEntityType' => 'paragraph',
      'bundle' => 'icms_layout_people',
      'mode' => 'default',
      'status' => TRUE,
    ])->save();
  }

  /**
   * Missing storage, field and widget are created.
   */
  public function testCreatesStorageFieldAndWidget(): void {
    $message = icms_bundle_people_logic_update_11002();

    $storage = FieldStorageConfig::loadByName('paragraph', 'field_icms_sorting');
    $this->assertNotNull($storage, 'The storage is created.');
    $this->assertSame('list_string', $storage->getType());
    $this->assertSame(['default', 'alphabetical', 'weight'], array_keys($storage->getSetting('allowed_values')), 'The storage offers the options the frontend switches on.');

    $field = FieldConfig::loadByName('paragraph', 'icms_layout_people', 'field_icms_sorting');
    $this->assertNotNull($field, 'The field is created on the listing paragraph.');
    $this->assertSame('default', $field->getDefaultValueLiteral()[0]['value'] ?? NULL, 'New listings sort by default.');

    $display = $this->container->get('entity_type.manager')->getStorage('entity_form_display')->loadOverrideFree('paragraph.icms_layout_people.default');
    $this->assertSame('options_select', $display->getComponent('field_icms_sorting')['type'] ?? NULL, 'The field is on the form.');

    $this->assertStringContainsString('Created field_icms_sorting storage.', $message);
    $this->assertStringContainsString('Created field_icms_sorting on icms_layout_people.', $message);
    $this->assertStringContainsString('Added field_icms_sorting to the form display.', $message);
  }

  /**
   * An existing storage (shared with another listing paragraph) is kept.
   */
  public function testKeepsExistingSharedStorage(): void {
    $storage = FieldStorageConfig::create([
      'field_name' => 'field_icms_sorting',
      'entity_type' => 'paragraph',
      'type' => 'list_string',
      'settings' => ['allowed_values' => ['custom' => 'Custom'], 'allowed_values_function' => ''],
    ]);
    $storage->save();
    $uuid = $storage->uuid();
    ParagraphsType::create(['id' => 'icms_layout_listing', 'label' => 'Listing'])->save();
    FieldConfig::create([
      'field_name' => 'field_icms_sorting',
      'entity_type' => 'paragraph',
      'bundle' => 'icms_layout_listing',
      'label' => 'Sorting',
    ])->save();

    $message = icms_bundle_people_logic_update_11002();

    $reloaded = FieldStorageConfig::loadByName('paragraph', 'field_icms_sorting');
    $this->assertSame($uuid, $reloaded->uuid(), 'The existing storage is not replaced.');
    $this->assertSame(['custom'], array_keys($reloaded->getSetting('allowed_values')), 'The existing storage keeps its options.');
    $this->assertNotNull(FieldConfig::loadByName('paragraph', 'icms_layout_people', 'field_icms_sorting'), 'The people listing gets the field.');
    $this->assertStringNotContainsString('storage', $message);
    $this->assertNotNull(FieldConfig::loadByName('paragraph', 'icms_layout_listing', 'field_icms_sorting'), 'The other listing keeps its field.');
  }

  /**
   * A second run changes nothing.
   */
  public function testIsIdempotent(): void {
    icms_bundle_people_logic_update_11002();
    $storage_uuid = FieldStorageConfig::loadByName('paragraph', 'field_icms_sorting')->uuid();
    $field_uuid = FieldConfig::loadByName('paragraph', 'icms_layout_people', 'field_icms_sorting')->uuid();

    $message = icms_bundle_people_logic_update_11002();

    $this->assertSame('Nothing to do.', $message);
    $this->assertSame($storage_uuid, FieldStorageConfig::loadByName('paragraph', 'field_icms_sorting')->uuid());
    $this->assertSame($field_uuid, FieldConfig::loadByName('paragraph', 'icms_layout_people', 'field_icms_sorting')->uuid());
  }

  /**
   * The field is exposed in the GraphQL schema where a server exists.
   */
  public function testExposesTheFieldInTheGraphqlServer(): void {
    $this->config('graphql.graphql_servers.graphql')->set('schema_configuration.core_composable.fields.paragraph', [])->save();

    icms_bundle_people_logic_update_11002();

    $this->assertSame('field_icms_sorting', $this->config('graphql.graphql_servers.graphql')->get('schema_configuration.core_composable.fields.paragraph.field_icms_sorting'));
  }

}
