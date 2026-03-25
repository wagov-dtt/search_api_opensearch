<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Event;

use MakinaCorpus\Lucene\Query;
use MakinaCorpus\Lucene\TermQuery;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Event triggered for each search string term.
 */
class SearchStringTermEvent extends Event {

  public function __construct(
    protected Query $query,
    protected TermQuery $termQuery,
    protected string $key,
    protected ?string $fuzziness,
  ) {
  }

  /**
   * Get the query.
   */
  public function getQuery(): Query {
    return $this->query;
  }

  /**
   * Get the term query.
   */
  public function getTermQuery(): TermQuery {
    return $this->termQuery;
  }

  /**
   * Get the search key.
   */
  public function getKey(): string {
    return $this->key;
  }

  /**
   * Get the fuzziness.
   */
  public function getFuzziness(): ?string {
    return $this->fuzziness;
  }

}
