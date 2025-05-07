<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Plugin\search_api\data_type;

use Drupal\search_api\Plugin\search_api\data_type\TextDataType;

/**
 * Defines a class for a shingle data type.
 *
 * @SearchApiDataType(
 *   id = "search_api_opensearch_shingle",
 *   label = @Translation("Shingle"),
 *   description = @Translation("Shingles are a sequence of words in order. This data type is useful for phrase matching."),
 *   fallback_type = "text",
 * )
 */
final class ShingleDataType extends TextDataType {

}
