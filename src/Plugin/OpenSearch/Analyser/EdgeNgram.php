<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Plugin\OpenSearch\Analyser;

use Drupal\search_api_opensearch\Analyser\AnalyserBase;
use Drupal\search_api_opensearch\Annotation\OpenSearchAnalyser;

/**
 * Defines an Edge N-gram analyser.
 *
 * @OpenSearchAnalyser(
 *   id = \Drupal\search_api_opensearch\Plugin\OpenSearch\Analyser\EdgeNgram::PLUGIN_ID,
 *   label = @Translation("Edge N-gram analyzer"),
 * )
 */
final class EdgeNgram extends AnalyserBase {

  /**
   * The plugin ID.
   */
  public const PLUGIN_ID = 'edge_ngram_analyzer';

  /**
   * The tokenizer ID.
   */
  public const TOKENIZER_ID = 'edge_ngram_tokenizer';

  /**
   * {@inheritdoc}
   */
  public function getSettings(): array {
    return [
      'analysis' => [
        'tokenizer' => [
          self::TOKENIZER_ID => [
            'type' => 'edge_ngram',
            'min_gram' => 1,
            'max_gram' => 20,
            'token_chars' => [
              'letter',
              'digit',
              'punctuation',
              'symbol',
            ],
          ],
        ],
        'analyzer' => [
          self::PLUGIN_ID => [
            'type' => 'custom',
            'tokenizer' => self::TOKENIZER_ID,
            'filter' => ['lowercase', 'asciifolding'],
          ],
        ],
      ],
    ];
  }

}
