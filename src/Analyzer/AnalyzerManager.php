<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Analyzer;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\search_api_opensearch\Annotation\OpenSearchAnalyzer as OpenSearchAnalyzerAnnotation;
use Drupal\search_api_opensearch\Attribute\OpenSearchAnalyzer as OpenSearchAnalyzerAttribute;

/**
 * Defines a plugin manager for analyzer plugins.
 */
final class AnalyzerManager extends DefaultPluginManager {

  public function __construct(\Traversable $namespaces, CacheBackendInterface $cache_backend, ModuleHandlerInterface $module_handler) {
    $this->alterInfo('opensearch_analyzer_info');
    $this->setCacheBackend($cache_backend, 'opensearch_analyzer_plugins');

    parent::__construct(
      'Plugin/OpenSearch/Analyzer',
      $namespaces,
      $module_handler,
      AnalyzerInterface::class,
      OpenSearchAnalyzerAttribute::class,
      OpenSearchAnalyzerAnnotation::class
    );
  }

}
