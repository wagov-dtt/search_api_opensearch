<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Plugin\OpenSearch\Analyzer;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\search_api_opensearch\Analyzer\AnalyzerBase;
use Drupal\search_api_opensearch\Attribute\OpenSearchAnalyzer;

/**
 * Defines an Edge N-gram analyzer.
 */
#[OpenSearchAnalyzer(
  id: EdgeNgram::PLUGIN_ID,
  label: new TranslatableMarkup("Edge N-gram analyzer"),
)]
final class EdgeNgram extends AnalyzerBase {

  /**
   * The plugin ID.
   */
  public const PLUGIN_ID = 'edge_ngram_analyzer';

  /**
   * The filter ID.
   */
  public const FILTER_ID = 'edge_ngram_filter';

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
