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

  /**
   * Creates a new SearchStringTermEvent.
   *
   * @param \MakinaCorpus\Lucene\Query $query
   *   The query object.
   * @param \MakinaCorpus\Lucene\TermQuery $termQuery
   *   The term query object.
   * @param string $key
   *   The search key value that was set on the term query. Event subscribers
   *   can alter this by calling $event->getTermQuery()->setValue($value).
   * @param string|null $fuzziness
   *   The fuzziness that was set on the term query. Event subscribers can alter
   *   this by calling $event->getTermQuery()->setFuzzyness($value).
   */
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
