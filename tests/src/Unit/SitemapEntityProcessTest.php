<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_bundle_people_logic\Unit;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Field\FieldItemList;
use Drupal\simple_sitemap\Exception\SkipElementException;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the sitemap hook that hides "listed only" people.
 *
 * "Listed only" people appear in listings without a link and are not
 * reachable by direct link, so the sitemap must not advertise them.
 */
#[Group('icms_bundle_people')]
class SitemapEntityProcessTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    require_once dirname(__DIR__, 3) . '/icms_bundle_people_logic.module';
  }

  /**
   * Builds an entity mock.
   *
   * @param string $entity_type
   *   The entity type id.
   * @param string $bundle
   *   The bundle.
   * @param bool $has_field
   *   Whether the entity has field_icms_listed_only.
   * @param mixed $listed_only
   *   The field's value.
   */
  private function entity(string $entity_type, string $bundle, bool $has_field, mixed $listed_only = NULL): ContentEntityInterface {
    $list = $this->createMock(FieldItemList::class);
    $list->method('__get')->with('value')->willReturn($listed_only);
    $entity = $this->createMock(ContentEntityInterface::class);
    $entity->method('getEntityTypeId')->willReturn($entity_type);
    $entity->method('bundle')->willReturn($bundle);
    $entity->method('hasField')->with('field_icms_listed_only')->willReturn($has_field);
    $entity->method('get')->with('field_icms_listed_only')->willReturn($list);
    return $entity;
  }

  /**
   * A "listed only" person is skipped.
   *
   * @param mixed $value
   *   The stored value of the field (the database returns strings).
   */
  #[DataProvider('listedOnlyValues')]
  public function testListedOnlyPersonIsSkipped(mixed $value): void {
    $this->expectException(SkipElementException::class);
    icms_bundle_people_logic_simple_sitemap_entity_process($this->entity('node', 'icms_people', TRUE, $value));
  }

  /**
   * Values that mean "listed only".
   */
  public static function listedOnlyValues(): array {
    return ['integer' => [1], 'string' => ['1'], 'boolean' => [TRUE]];
  }

  /**
   * Everything else is left alone.
   *
   * @param string $entity_type
   *   The entity type id.
   * @param string $bundle
   *   The bundle.
   * @param bool $has_field
   *   Whether the entity has the field.
   * @param mixed $value
   *   The field's value.
   */
  #[DataProvider('untouchedEntities')]
  public function testOtherEntitiesAreNotSkipped(string $entity_type, string $bundle, bool $has_field, mixed $value): void {
    icms_bundle_people_logic_simple_sitemap_entity_process($this->entity($entity_type, $bundle, $has_field, $value));
    $this->addToAssertionCount(1);
  }

  /**
   * Entities the hook must not skip.
   */
  public static function untouchedEntities(): array {
    return [
      'a normal person' => ['node', 'icms_people', TRUE, 0],
      'a normal person, stored as string' => ['node', 'icms_people', TRUE, '0'],
      'a person without a value' => ['node', 'icms_people', TRUE, NULL],
      'a person type without the field' => ['node', 'icms_people', FALSE, NULL],
      'another bundle with the flag set' => ['node', 'icms_page', TRUE, 1],
      'another entity type with the flag set' => ['taxonomy_term', 'icms_people', TRUE, 1],
    ];
  }

}
