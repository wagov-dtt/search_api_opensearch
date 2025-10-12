<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Plugin\OpenSearch\Analyser;

use Drupal\search_api_opensearch\Analyser\AnalyserBase;

/**
 * Defines an Edge N-gram analyser.
 *
 * @OpenSearchAnalyser(
 *   id = \Drupal\search_api_opensearch\Plugin\OpenSearch\Analyser\EdgeNgram::PLUGIN_ID,
 *   label = @Translation("Edge N-gram analyzer"),
 * )
 *
 * @deprecated in search_api_opensearch:2.0.0 and is removed from
 *   search_api_opensearch:3.0.0. Use the SearchAsYouType data type instead.
 *
 * @see https://www.drupal.org/node/3380590
 */
final class EdgeNgram extends AnalyserBase {

  /**
   * The plugin ID.
   */
  public const PLUGIN_ID = 'edge_ngram_analyzer';

  /**
   * The filter ID.
   */
  public const FILTER_ID = 'edge_ngram_filter';

  /**
   * Constructs an EdgeNgram object.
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

  /**
   * {@inheritdoc}
   */
  public function getSettings(): array {
    return [
      'analysis' => [
        'filter' => [
          self::FILTER_ID => [
            'type' => 'edge_ngram',
            'min_gram' => 1,
            'max_gram' => 20,
          ],
        ],
        'analyzer' => [
          self::PLUGIN_ID => [
            'type' => 'custom',
            'tokenizer' => 'standard',
            'filter' => ['lowercase', 'asciifolding', self::FILTER_ID],
          ],
        ],
      ],
    ];
  }

}
