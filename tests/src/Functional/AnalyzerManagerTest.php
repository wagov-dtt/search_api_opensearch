<?php

declare(strict_types=1);

namespace Drupal\Tests\search_api_opensearch\Functional;

use Drupal\search_api\Entity\Index;
use Drupal\search_api_opensearch\Plugin\search_api\backend\OpenSearchBackend;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\search_api\Functional\ExampleContentTrait;

/**
 * Test that we can assign a custom analyzer to a field.
 *
 * @group search_api_opensearch
 */
class AnalyzerManagerTest extends BrowserTestBase {
  use ExampleContentTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['search_api_opensearch_test'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The index we will use during this test.
   *
   * @var \Drupal\search_api\Entity\Index
   */
  protected Index $index;

  /**
   * The Search API Server backend we will use during this test.
   *
   * @var \Drupal\search_api_opensearch\Plugin\search_api\backend\OpenSearchBackend
   */
  protected OpenSearchBackend $serverBackend;

  /**
   * Test that an analyzer plugin's settings are added to the index's settings.
   */
  public function testAnalyzerDefinitionAddedToIndexSettings(): void {
    // Setup: Set up the example content structure and add some example content.
    $this->setUpExampleStructure();
    $this->insertExampleContent();

    // Setup: Re-index content in the test index.
    $numberIndexed = $this->indexItems('test_opensearch_index');
    $this->assertEquals(\count($this->entities), $numberIndexed, 'The number of items indexed should match the number of items inserted.');

    // Setup: Prepare the Search API Index and Server Backend for the test.
    $this->index = Index::load('test_opensearch_index');
    $backend = $this->index->getServerInstance()->getBackend();
    $this->assertInstanceOf(OpenSearchBackend::class, $backend);
    $this->serverBackend = $backend;

    // SUT: Load the index mappings.
    $indexMappings = $this->serverBackend->getClient()->indices()->getMapping(['index' => 'test_test_opensearch_index']);

    // Assert: The 'edge_ngram_analyzer' analyzer should be attached to the
    // 'keywords_edge_ngram' field.
    $this->assertEquals('edge_ngram_analyzer', $indexMappings['test_test_opensearch_index']['mappings']['properties']['keywords_edge_ngram']['analyzer']);

    // SUT: Load the index settings.
    $indexSettings = $this->serverBackend->getClient()->indices()->getSettings(['index' => 'test_test_opensearch_index']);

    // Assert: The edge ngram filter should have been added to the index's
    // settings by the AnalyzerManager because the 'keywords_edge_ngram' field
    // is configured to use it.
    $this->assertEquals('edge_ngram', $indexSettings['test_test_opensearch_index']['settings']['index']['analysis']['filter']['edge_ngram_filter']['type']);

    // Assert: The edge ngram analyzer should have been added to the index's
    // settings by the AnalyzerManager because the 'keywords_edge_ngram' field
    // is configured to use it.
    $this->assertContains('edge_ngram_filter', $indexSettings['test_test_opensearch_index']['settings']['index']['analysis']['analyzer']['edge_ngram_analyzer']['filter']);
  }

}
