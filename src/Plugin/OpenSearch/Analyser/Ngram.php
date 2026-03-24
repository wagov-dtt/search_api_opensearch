<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Plugin\OpenSearch\Analyser;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\search_api_opensearch\Analyser\AnalyserBase;
use Drupal\search_api_opensearch\Attribute\OpenSearchAnalyser;

/**
 * Defines an N-gram analyser.
 */
#[OpenSearchAnalyser(
  id: Ngram::PLUGIN_ID,
  label: new TranslatableMarkup("N-gram analyzer"),
)]
final class Ngram extends AnalyserBase {

  /**
   * The plugin ID.
   */
  public const PLUGIN_ID = 'ngram_analyzer';

  /**
   * The tokenizer ID.
   */
  public const TOKENIZER_ID = 'ngram_tokenizer';

  /**
   * {@inheritdoc}
   */
  public function getSettings(): array {
    return [
      'analysis' => [
        'tokenizer' => [
          self::TOKENIZER_ID => [
            'type' => 'ngram',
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
