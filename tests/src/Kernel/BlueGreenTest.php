<?php

declare(strict_types=1);

namespace Drupal\Tests\search_api_opensearch\Kernel;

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
   * Test without blue/green.
   */
  public function testWithBlueGreenEnabled(): void {
    $server = Server::load($this->serverId);
    /** @var \Drupal\search_api_opensearch\Plugin\search_api\backend\OpenSearchBackend $backend */
    $backend = $server->getBackend();
    $osClient = $backend->getClient();

    // Remove the index created by the parent setup, as it won't be in the correct blue/green state.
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

}
