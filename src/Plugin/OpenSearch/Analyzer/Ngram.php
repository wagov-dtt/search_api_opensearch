<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Plugin\OpenSearch\Analyzer;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\search_api_opensearch\Analyzer\AnalyzerBase;
use Drupal\search_api_opensearch\Attribute\OpenSearchAnalyzer;

/**
 * Defines an N-gram analyzer.
 */
#[OpenSearchAnalyzer(
  id: Ngram::PLUGIN_ID,
  label: new TranslatableMarkup("N-gram analyzer"),
)]
final class Ngram extends AnalyzerBase {

  /**
   * The plugin ID.
   */
  public const PLUGIN_ID = 'ngram_analyzer';

  /**
   * The filter ID.
   */
  public const FILTER_ID = 'ngram_filter';

  /**
   * {@inheritdoc}
   */
  public function getSettings(): array {
    return [
      'analysis' => [
        'filter' => [
          self::FILTER_ID => [
            'type' => 'ngram',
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
