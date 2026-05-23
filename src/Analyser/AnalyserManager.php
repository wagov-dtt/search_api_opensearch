<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Analyser;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\search_api_opensearch\Annotation\OpenSearchAnalyser as OpenSearchAnalyserAnnotation;
use Drupal\search_api_opensearch\Attribute\OpenSearchAnalyser as OpenSearchAnalyserAttribute;

/**
 * Defines a plugin manager for analyser plugins.
 *
 * @deprecated in search_api_opensearch:2.5.1 and is removed from search_api_opensearch:3.0.0. Use \Drupal\search_api_opensearch\Analyzer\AnalyzerManager instead.
 * @see https://www.drupal.org/project/search_api_opensearch/issues/3587756
 */
final class AnalyserManager extends DefaultPluginManager {

  public function __construct(\Traversable $namespaces, CacheBackendInterface $cache_backend, ModuleHandlerInterface $module_handler) {
    $this->alterInfo('opensearch_analyser_info');
    $this->setCacheBackend($cache_backend, 'opensearch_analyser_plugins');

    @trigger_error(__CLASS__ . ' is deprecated in search_api_opensearch:2.5.1 and is removed from search_api_opensearch:3.0.0. Use \Drupal\search_api_opensearch\Analyzer\AnalyzerManager instead. See https://www.drupal.org/project/search_api_opensearch/issues/3587756', E_USER_DEPRECATED);

    parent::__construct(
      'Plugin/OpenSearch/Analyser',
      $namespaces,
      $module_handler,
      AnalyserInterface::class,
      OpenSearchAnalyserAttribute::class,
      OpenSearchAnalyserAnnotation::class
    );
  }

}
