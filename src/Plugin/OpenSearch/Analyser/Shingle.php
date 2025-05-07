<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Plugin\OpenSearch\Analyser;

use Drupal\search_api_opensearch\Analyser\AnalyserBase;

/**
 * Defines a Shingle analyser.
 *
 * Shingles are like n-grams, but for words instead of characters.
 *
 * @OpenSearchAnalyser(
 *   id = \Drupal\search_api_opensearch\Plugin\OpenSearch\Analyser\Shingle::PLUGIN_ID,
 *   label = @Translation("Shingle analyzer"),
 * )
 */
final class Shingle extends AnalyserBase {

  /**
   * The plugin ID.
   */
  public const PLUGIN_ID = 'shingle_analyzer';

  /**
   * The filter ID.
   */
  public const FILTER_ID = 'shingle_filter';

  /**
   * {@inheritdoc}
   */
  public function getSettings(): array {
    return [
      'analysis' => [
        'filter' => [
          self::FILTER_ID => [
            'type' => 'shingle',
            'min_shingle_size' => 2,
            'max_shingle_size' => 3,
          ],
        ],
        'char_filter' => [
          'html_filter' => [
            'type' => 'html_strip',
          ],
        ],
        'analyzer' => [
          self::PLUGIN_ID => [
            'type' => 'custom',
            'tokenizer' => 'standard',
            'char_filter' => ['html_filter'],
            'filter' => ['lowercase', 'asciifolding', self::FILTER_ID],
          ],
        ],
      ],
    ];
  }

}
