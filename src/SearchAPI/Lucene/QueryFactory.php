<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\SearchAPI\Lucene;

use MakinaCorpus\Lucene\Query;

/**
 * Provides a factory for creating a Lucene Query object.
 *
 * This allows the opportunity for other modules to override this service and
 * provide their own class that extends Query for building search strings.
 */
class QueryFactory {

  /**
   * Creates a new Lucene Query object.
   */
  public function create(): Query {
    return new Query();
  }

}
