<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Analyser;

@trigger_error('\Drupal\search_api_opensearch\Analyser\AnalyserInterface is deprecated in search_api_opensearch:2.5.1 and is removed from search_api_opensearch:3.0.0. Use \Drupal\search_api_opensearch\Analyzer\AnalyzerInterface instead. See https://www.drupal.org/project/search_api_opensearch/issues/3587756', E_USER_DEPRECATED);

use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\Core\Plugin\PluginFormInterface;

/**
 * Defines an interface for analyser plugins.
 *
 * @deprecated in search_api_opensearch:2.5.1 and is removed from search_api_opensearch:3.0.0. Use \Drupal\search_api_opensearch\Analyzer\AnalyzerInterface instead.
 * @see https://www.drupal.org/project/search_api_opensearch/issues/3587756
 */
interface AnalyserInterface extends PluginFormInterface, ConfigurableInterface, PluginInspectionInterface {

  /**
   * Gets the analyser label.
   *
   * @return string
   *   The label.
   */
  public function getLabel(): string;

  /**
   * Gets the analyser settings.
   *
   * @return array
   *   Analyser settings.
   */
  public function getSettings(): array;

}
