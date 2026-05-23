<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Annotation;

use Drupal\Component\Annotation\Plugin;
use Drupal\Core\Annotation\Translation;

/**
 * Defines an annotation for open search analyzer plugins.
 *
 * @deprecated in search_api_opensearch:2.5.1 and is removed from search_api_opensearch:3.0.0. Use \Drupal\search_api_opensearch\Annotation\OpenSearchAnalyzer instead.
 * @see https://www.drupal.org/project/search_api_opensearch/issues/3587756
 *
 * @Annotation
 */
class OpenSearchAnalyser extends Plugin {

  public function __construct($values) {
    @trigger_error(__CLASS__ . ' is deprecated in search_api_opensearch:2.5.1 and is removed from search_api_opensearch:3.0.0. Use \Drupal\search_api_opensearch\Annotation\OpenSearchAnalyzer instead. See https://www.drupal.org/project/search_api_opensearch/issues/3587756', E_USER_DEPRECATED);
    parent::__construct($values);
  }

  /**
   * Plugin ID.
   */
  public string $id;

  /**
   * Plugin label.
   */
  public string|Translation $label;

}
