<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Analyser;

@trigger_error('\Drupal\search_api_opensearch\Analyser\AnalyserInterface is deprecated in search_api_opensearch:2.5.1 and is removed from search_api_opensearch:3.0.0. Use \Drupal\search_api_opensearch\Analyzer\AnalyzerInterface instead. See https://www.drupal.org/project/search_api_opensearch/issues/3587756', E_USER_DEPRECATED);

use Drupal\search_api_opensearch\Analyzer\AnalyzerInterface;

/**
 * Defines an interface for analyser plugins.
 *
 * @deprecated in search_api_opensearch:2.5.1 and is removed from search_api_opensearch:3.0.0. Use \Drupal\search_api_opensearch\Analyzer\AnalyzerInterface instead.
 * @see https://www.drupal.org/project/search_api_opensearch/issues/3587756
 */
interface AnalyserInterface extends AnalyzerInterface {}
