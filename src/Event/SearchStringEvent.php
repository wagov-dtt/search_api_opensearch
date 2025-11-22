<?php

declare(strict_types=1);

namespace Drupal\search_api_opensearch\Event;

use MakinaCorpus\Lucene\Query;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Event triggered when a search string is built.
 */
class SearchStringEvent extends Event {

  /**
   * Creates a new SearchStringEvent.
   *
   * @param \MakinaCorpus\Lucene\Query $query
   *   The query object.
   * @param array $keys
   *   Search keys, in the format described by
   *   \Drupal\search_api\ParseMode\ParseModeInterface::parseInput().
   */
  public function __construct(
    protected Query $query,
    protected array $keys,
  ) {
  }

  /**
   * Get the query.
   */
  public function getQuery(): Query {
    return $this->query;
  }

  /**
   * Get the search keys.
   */
  public function getKeys(): array {
    return $this->keys;
  }

  /**
   * Alter the search keys.
   *
   * @param array $keys
   *   Search keys, in the format described by
   *   \Drupal\search_api\ParseMode\ParseModeInterface::parseInput().
   */
  public function setKeys(array $keys): void {
    $this->keys = $keys;
  }

}
