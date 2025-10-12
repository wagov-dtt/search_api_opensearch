<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Plugin\search_api\data_type;

use Drupal\search_api\Plugin\search_api\data_type\TextDataType;

/**
 * Defines a class for n-gram data type.
 *
 * @SearchApiDataType(
 *   id = "search_api_opensearch_edge_ngram",
 *   label = @Translation("Edge N-gram"),
 *   description = @Translation("Edge ngram"),
 *   fallback_type = "text",
 * )
 *
 * @deprecated in search_api_opensearch:2.0.0 and is removed from
 *   search_api_opensearch:3.0.0. Use the SearchAsYouType data type instead.
 *
 * @see https://www.drupal.org/node/3380590
 */
final class EdgeNgramDataType extends TextDataType {

  /**
   * Constructs a EdgeNgramDataType object.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    @trigger_error(__CLASS__ . ' is deprecated in search_api_opensearch:2.0.0 and is removed from search_api_opensearch:3.0.0. Use the SearchAsYouType data type instead. See https://www.drupal.org/node/3380590', E_USER_DEPRECATED);
  }

}
