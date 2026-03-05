<?php

declare(strict_types=1);

namespace Drupal\Tests\search_api_opensearch\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\Entity\Server;
use Drupal\Tests\search_api\Functional\ExampleContentTrait;
use Drupal\Tests\search_api\Kernel\BackendTestBase;

/**
 * Tests the AliasManager service for OpenSearch alias management.
 */
class BlueGreenTest extends BackendTestBase {

  use ExampleContentTrait;
  use OpenSearchTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'search_api_opensearch',
    'search_api_opensearch_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected $serverId = 'opensearch_server';

  /**
   * {@inheritdoc}
   */
  protected $indexId = 'test_opensearch_index';

  /**
   * The index prefix.
   */
  protected string $prefix = 'test_';

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    parent::setUp();
    $this->installConfig([
      'search_api_opensearch',
      'search_api_opensearch_test',
    ]);
  }

  /**
   * Disable parent test.
   */
  public function testBackend() {
  }

  /**
   * Test without blue/green.
   */
  public function testWithBlueGreenDisabled(): void {
    $server = Server::load($this->serverId);
    /** @var \Drupal\search_api_opensearch\Plugin\search_api\backend\OpenSearchBackend $backend */
    $backend = $server->getBackend();
    $osClient = $backend->getClient();

    $this->recreateIndex();
    $this->insertExampleContent();
    $this->indexItems($this->indexId);
    $this->refreshIndices();

    // Check that all our items are indexed both
    // by tracker and on server.
    $index = Index::load($this->indexId);
    $tracker = $index->getTrackerInstance();
    $this->assertEquals(5, $tracker->getIndexedItemsCount());
    $result = $this->queryAllResults($osClient);
    $this->assertEquals(5, $result['hits']['total']['value']);
  }

  /**
   * Test with blue/green.
   */
  public function testWithBlueGreenEnabled(): void {
    $server = Server::load($this->serverId);
    /** @var \Drupal\search_api_opensearch\Plugin\search_api\backend\OpenSearchBackend $backend */
    $backend = $server->getBackend();
    $osClient = $backend->getClient();

    // Remove the index created by the parent setup.
    $index = $this->getIndex();
    if (!isset($index)) {
      $this->fail("Failed to load index");
    }
    $client = $backend->getBackendClient();
    if ($client->indexExists($index)) {
      $client->removeIndex($index);
    }

    \Drupal::state()->set('search_api_opensearch_blue_green_active', TRUE);

    $client->addIndex($index);
    $this->assertEquals(\Drupal::state()->get('search_api_opensearch_active_index_' . $this->indexId), 'test_opensearch_index_blue');

    $this->insertExampleContent();
    $this->indexItems($this->indexId);
    $this->refreshIndices();

    // Check that all our items are indexed both
    // by tracker and on server.
    $index = Index::load($this->indexId);
    $tracker = $index->getTrackerInstance();
    $this->assertEquals(5, $tracker->getIndexedItemsCount());
    $result = $this->queryAllResults($osClient);
    $this->assertEquals(5, $result['hits']['total']['value']);

    // Add a new field to the index.
    FieldStorageConfig::create([
      'field_name' => 'new_field',
      'entity_type' => 'entity_test_mulrev_changed',
      'type' => 'string',
    ])->save();
    FieldConfig::create([
      'entity_type' => 'entity_test_mulrev_changed',
      'field_name' => 'new_field',
      'bundle' => 'item',
    ])->save();
    /** @var \Drupal\search_api\Utility\FieldsHelperInterface $fieldsHelper */
    $fieldsHelper = \Drupal::getContainer()->get('search_api.fields_helper');
    $field = $fieldsHelper->createField($index, 'new_field', [
      'label' => 'New field',
      'type' => 'string',
      'property_path' => 'new_field',
      'datasource_id' => 'entity:entity_test_mulrev_changed',
    ]);
    $index->addField($field);
    $index->save();

    // Now check that the tracker is reset but items remain on
    // server.
    $this->assertEquals(5, $tracker->getIndexedItemsCount());
    $result = $this->queryAllResults($osClient);
    $this->assertEquals(5, $result['hits']['total']['value']);

    // Re-index the items for next test.
    $this->indexItems($this->indexId);
    $this->refreshIndices();
    $this->assertEquals(5, $tracker->getIndexedItemsCount());
    $result = $this->queryAllResults($osClient);
    $this->assertEquals(5, $result['hits']['total']['value']);

    // Changing the fields type should clear the index completely
    // as OS doesn't allow changes to existing fields with data.
    $field = $index->getField('new_field');
    $field->setType('text');
    $index->addField($field);
    $index->save();
    $this->assertEquals(\Drupal::state()->get('search_api_opensearch_active_index_' . $this->indexId), 'test_opensearch_index_blue');
    $result = $this->queryAllResults($osClient);
    $this->assertEquals(5, $result['hits']['total']['value']);

    // Re-index the items for next test.
    $this->indexItems($this->indexId);
    $this->refreshIndices();
    $this->assertEquals(5, $tracker->getIndexedItemsCount());
    $result = $this->queryAllResults($osClient);
    $this->assertEquals(5, $result['hits']['total']['value']);
    $this->assertEquals(\Drupal::state()->get('search_api_opensearch_active_index_' . $this->indexId), 'test_opensearch_index_green');
  }

}
