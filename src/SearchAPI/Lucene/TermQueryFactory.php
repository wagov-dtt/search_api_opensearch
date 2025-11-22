<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\SearchAPI\Lucene;

use MakinaCorpus\Lucene\TermQuery;

/**
 * Provides a factory for creating a Lucene TermQuery object.
 *
 * This allows the opportunity for other modules to override this service and
 * provide their own class that extends TermQuery for building search keys.
 */
class TermQueryFactory {

  /**
   * Creates a new Lucene TermQuery object.
   */
  public function create(): TermQuery {
    return new TermQuery();
  }

}
