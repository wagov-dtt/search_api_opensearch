<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines an OpenSearch analyzer plugin attribute.
 *
 * @deprecated in search_api_opensearch:2.5.1 and is removed from search_api_opensearch:3.0.0. Use \Drupal\search_api_opensearch\Attribute\OpenSearchAnalyzer instead.
 * @see https://www.drupal.org/project/search_api_opensearch/issues/3587756
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class OpenSearchAnalyser extends Plugin {

  public function __construct(
    public readonly string $id,
    public readonly TranslatableMarkup $label,
  ) {
    @trigger_error(__CLASS__ . ' is deprecated in search_api_opensearch:2.5.1 and is removed from search_api_opensearch:3.0.0. Use \Drupal\search_api_opensearch\Attribute\OpenSearchAnalyzer instead. See https://www.drupal.org/project/search_api_opensearch/issues/3587756', E_USER_DEPRECATED);
  }

}
