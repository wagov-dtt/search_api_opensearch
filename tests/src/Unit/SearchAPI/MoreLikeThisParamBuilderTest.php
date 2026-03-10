<?php

declare(strict_types=1);

namespace Drupal\Tests\search_api_opensearch\Unit\SearchAPI;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\TypedData\ComplexDataInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\search_api\Datasource\DatasourceInterface;
use Drupal\search_api\IndexInterface;
use Drupal\search_api_opensearch\SearchAPI\MoreLikeThisParamBuilder;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Log\LoggerInterface;

/**
 * Tests the More Like This param builder.
 *
 * @group search_api_opensearch
 * @coversDefaultClass \Drupal\search_api_opensearch\SearchAPI\MoreLikeThisParamBuilder
 */
class MoreLikeThisParamBuilderTest extends UnitTestCase {

  use ProphecyTrait;

  /**
   * @covers ::buildMoreLikeThisQuery
   */
  public function testBuildMoreLikeThisQuery() {

    $typedData = $this->prophesize(ComplexDataInterface::class);

    $entity = $this->prophesize(EntityInterface::class);
    $entity->getTypedData()->willReturn($typedData->reveal());

    $entityTypeStorage = $this->prophesize(EntityStorageInterface::class);
    $entityTypeStorage->load(Argument::any())->willReturn($entity->reveal());

    $entityTypeManager = $this->prophesize(EntityTypeManagerInterface::class);
    $entityTypeManager->getStorage('foo')
      ->willReturn($entityTypeStorage->reveal());

    $logger = $this->prophesize(LoggerInterface::class);
    $builder = new MoreLikeThisParamBuilder($entityTypeManager->reveal());
    $builder->setLogger($logger->reveal());

    $itemId = "item_" . $this->randomMachineName();
    $options = [
      "id" => $itemId,
      "fields" => ["*"],
    ];

    $expectedParams = [
      'more_like_this' =>
        [
          'fields' => ['*'],
          'max_query_terms' => 1,
          'min_doc_freq' => 1,
          'min_term_freq' => 1,
          'like' => [
            ['_id' => 'test/123'],
          ],
        ],
    ];

    $datasource = $this->prophesize(DatasourceInterface::class);
    $datasource->getEntityTypeId()->willReturn("foo");
    $datasource->getPluginId()->willReturn("test");

    $datasource->getItemId(Argument::any())->willReturn("123");
    $datasources = [$datasource->reveal()];

    $index = $this->prophesize(IndexInterface::class);
    $index->getDatasources()->willReturn($datasources);

    $params = $builder->buildMoreLikeThisQuery($options, $index->reveal());

    $this->assertEquals($expectedParams, $params);
  }

  /**
   * @covers ::buildMoreLikeThisQuery
   */
  public function testValidate(): void {
    $entityTypeManager = $this->prophesize(EntityTypeManagerInterface::class);
    $logger = $this->prophesize(LoggerInterface::class);
    $logger->warning(Argument::containingString("Missing required keys"), Argument::any());
    $builder = new MoreLikeThisParamBuilder($entityTypeManager->reveal());
    $builder->setLogger($logger->reveal());

    $index = $this->prophesize(IndexInterface::class);
    $params = $builder->buildMoreLikeThisQuery([], $index->reveal());
    $this->assertEmpty($params);
  }

  /**
   * Tests that NULL entities are handled when index has multiple entity types.
   *
   * This test reproduces the bug where an index contains multiple entity
   * types (e.g., nodes and files) with independent ID namespaces. When
   * trying to load an ID that exists for one entity type but not another,
   * the load() method returns NULL. Without the fix, calling getTypedData()
   * on NULL causes a fatal error.
   *
   * @covers ::buildMoreLikeThisQuery
   */
  public function testMultipleEntityTypesWithNullEntity(): void {
    $typedData = $this->prophesize(ComplexDataInterface::class);

    // Entity that exists (e.g., a node with ID 123).
    $existingEntity = $this->prophesize(EntityInterface::class);
    $existingEntity->getTypedData()->willReturn($typedData->reveal());

    // Storage for nodes - returns entity for ID 123.
    $nodeStorage = $this->prophesize(EntityStorageInterface::class);
    $nodeStorage->load(123)->willReturn($existingEntity->reveal());

    // Storage for files - returns NULL for ID 123 (file 123 doesn't exist).
    $fileStorage = $this->prophesize(EntityStorageInterface::class);
    $fileStorage->load(123)->willReturn(NULL);

    $entityTypeManager = $this->prophesize(EntityTypeManagerInterface::class);
    $entityTypeManager->getStorage('node')->willReturn($nodeStorage->reveal());
    $entityTypeManager->getStorage('file')->willReturn($fileStorage->reveal());

    $logger = $this->prophesize(LoggerInterface::class);
    $builder = new MoreLikeThisParamBuilder($entityTypeManager->reveal(), $logger->reveal());

    $options = [
      'id' => 123,
      'fields' => ['title', 'body'],
    ];

    // Datasource 1: Node datasource (entity exists).
    $nodeDatasource = $this->prophesize(DatasourceInterface::class);
    $nodeDatasource->getEntityTypeId()->willReturn('node');
    $nodeDatasource->getPluginId()->willReturn('entity:node');
    $nodeDatasource->getItemId(Argument::any())->willReturn('123');

    // Datasource 2: File datasource (entity does NOT exist for this ID).
    $fileDatasource = $this->prophesize(DatasourceInterface::class);
    $fileDatasource->getEntityTypeId()->willReturn('file');
    $fileDatasource->getPluginId()->willReturn('entity:file');
    // getItemId should not be called for NULL entity.
    $fileDatasource->getItemId(Argument::any())->shouldNotBeCalled();

    $datasources = [
      $nodeDatasource->reveal(),
      $fileDatasource->reveal(),
    ];

    $index = $this->prophesize(IndexInterface::class);
    $index->getDatasources()->willReturn($datasources);

    // Execute the method - should not throw an error.
    $params = $builder->buildMoreLikeThisQuery($options, $index->reveal());

    // Verify the result contains only the node datasource entry.
    $this->assertArrayHasKey('more_like_this', $params);
    $this->assertArrayHasKey('like', $params['more_like_this']);
    // Should have only 1 entry (node), not 2 (file should be skipped).
    $this->assertCount(1, $params['more_like_this']['like']);
    $this->assertEquals(['_id' => 'entity:node/123'], $params['more_like_this']['like'][0]);
  }

}
