<?php

declare(strict_types=1);

namespace Drupal\Tests\search_api_opensearch\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\search_api\DataType\DataTypePluginManager;

/**
 * Tests the data types.
 *
 * @group search_api_opensearch
 */
class DataTypeTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['search_api', 'search_api_opensearch'];

  /**
   * The data type plugin manager.
   *
   * @var \Drupal\search_api\DataType\DataTypePluginManager
   */
  protected DataTypePluginManager $pluginManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->pluginManager = $this->container->get('plugin.manager.search_api.data_type');
  }

  /**
   * Tests the data types.
   */
  public function testHasObjectDataType() {
    $definitions = $this->pluginManager->getDefinitions();
    $this->assertArrayHasKey('object', $definitions);
    $definition = $definitions['object'];
    $this->assertEquals('object', $definition['id']);
    $this->assertEquals('search_api_opensearch', $definition['provider']);
  }

  /**
   * Tests the date range type is found.
   */
  public function testHasDateRangeDataType() {
    $definitions = $this->pluginManager->getDefinitions();
    $this->assertArrayHasKey('search_api_opensearch_date_range', $definitions);
    $definition = $definitions['search_api_opensearch_date_range'];
    $this->assertEquals('search_api_opensearch_date_range', $definition['id']);
    $this->assertEquals('search_api_opensearch', $definition['provider']);
  }

  /**
   * Tests the search as you type data type is found.
   */
  public function testHasSearchAsYouTypeDataType() {
    $definitions = $this->pluginManager->getDefinitions();
    $this->assertArrayHasKey('search_api_opensearch_search_as_you_type', $definitions);
    $definition = $definitions['search_api_opensearch_search_as_you_type'];
    $this->assertEquals('search_api_opensearch_search_as_you_type', $definition['id']);
    $this->assertEquals('search_api_opensearch', $definition['provider']);
  }

}
