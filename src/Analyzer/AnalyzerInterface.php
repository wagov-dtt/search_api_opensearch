<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Analyzer;

use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\Core\Plugin\PluginFormInterface;

/**
 * Defines an interface for analyzer plugins.
 */
interface AnalyzerInterface extends PluginFormInterface, ConfigurableInterface, PluginInspectionInterface {

  /**
   * Gets the analyzer label.
   *
   * @return string
   *   The label.
   */
  public function getLabel(): string;

  /**
   * Gets the analyzer settings.
   *
   * @return array
   *   Analyzer settings.
   */
  public function getSettings(): array;

}
