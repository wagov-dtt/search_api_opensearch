<?php

namespace Drupal\search_api_opensearch\SearchAPI\Query;

use Drupal\search_api\Query\QueryInterface;
use Drupal\search_api_opensearch\Event\SearchStringEvent;
use Drupal\search_api_opensearch\Event\SearchStringTermEvent;
use Drupal\search_api_opensearch\SearchAPI\Lucene\QueryFactory;
use Drupal\search_api_opensearch\SearchAPI\Lucene\TermQueryFactory;
use MakinaCorpus\Lucene\Query;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Provides a search param builder.
 */
class SearchParamBuilder {

  public function __construct(
    protected ?EventDispatcherInterface $eventDispatcher = NULL,
    protected ?QueryFactory $queryFactory = NULL,
    protected ?TermQueryFactory $termQueryFactory = NULL,
  ) {
    if ($eventDispatcher === NULL) {
      @trigger_error('Calling ' . __CLASS__ . ' constructor without the $eventDispatcher argument is deprecated in search_api_opensearch:2.5.1 and it will be required in search_api_opensearch:3.0.0. See https://www.drupal.org/project/search_api_opensearch/issues/3559140', E_USER_DEPRECATED);
      /** @phpstan-ignore globalDrupalDependencyInjection.useDependencyInjection */
      $this->eventDispatcher = \Drupal::service(EventDispatcherInterface::class);
    }
    if ($queryFactory === NULL) {
      @trigger_error('Calling ' . __CLASS__ . ' constructor without the $queryFactory argument is deprecated in search_api_opensearch:2.5.1 and it will be required in search_api_opensearch:3.0.0. See https://www.drupal.org/project/search_api_opensearch/issues/3559140', E_USER_DEPRECATED);
      /** @phpstan-ignore globalDrupalDependencyInjection.useDependencyInjection */
      $this->queryFactory = \Drupal::service(QueryFactory::class);
    }
    if ($termQueryFactory === NULL) {
      @trigger_error('Calling ' . __CLASS__ . ' constructor without the $termQueryFactory argument is deprecated in search_api_opensearch:2.5.1 and it will be required in search_api_opensearch:3.0.0. See https://www.drupal.org/project/search_api_opensearch/issues/3559140', E_USER_DEPRECATED);
      /** @phpstan-ignore globalDrupalDependencyInjection.useDependencyInjection */
      $this->termQueryFactory = \Drupal::service(TermQueryFactory::class);
    }
  }

  /**
   * Builds the search params for the query.
   *
   * @param \Drupal\search_api\Query\QueryInterface $query
   *   The query.
   * @param \Drupal\search_api\Item\FieldInterface[] $indexFields
   *   The index fields.
   * @param array $settings
   *   The settings.
   *
   * @return array
   *   An associative array with keys:
   *   - query: the search string
   *   - fields: the query fields
   *
   * @throws \Drupal\search_api\SearchApiException
   *   Thrown if there is an underlying Search API error.
   */
  public function buildSearchParams(QueryInterface $query, array $indexFields, array $settings): array {
    $index = $query->getIndex();
    // Full text search.
    $keys = $query->getKeys();

    if (empty($keys)) {
      return [];
    }

    // Ensure $keys are an array.
    if (is_string($keys)) {
      $keys = [$keys];
    }

    // Get the fulltext fields to search on.
    $fulltextFieldIds = $query->getFulltextFields();
    if (!empty($fulltextFieldIds)) {
      // Make sure the fields exists within the indexed fields.
      $fulltextFieldIds = array_intersect($index->getFulltextFields(), $fulltextFieldIds);
    }
    else {
      // Default to all index fulltext fields.
      $fulltextFieldIds = $index->getFulltextFields();
    }

    $queryFields = [];
    foreach ($fulltextFieldIds as $fieldId) {
      $field = $indexFields[$fieldId];
      $queryFields[] = $field->getFieldIdentifier() . '^' . $field->getBoost();
    }

    // Query string.
    $luceneQuery = $this->buildSearchString($keys, $settings['fuzziness']);

    $params = [];
    if (!$luceneQuery->isEmpty()) {
      $finalQuery = (string) $luceneQuery;

      $matchingMode = $index->get('options')['opensearch']['partial_match_mode'] ?? '';
      if ($matchingMode) {
        // Check parse mode. Lucene doesn't support wildcards in phrase queries.
        // @see https://lucene.apache.org/core/8_10_0/queryparser/org/apache/lucene/queryparser/classic/package-summary.html#Wildcard_Searches
        if ($luceneQuery->count() > 1) {
          $keywords = array_diff_key($keys, ['#conjunction' => TRUE]);
          $keywordsWithWildcards = array_map(fn($word) => $matchingMode === 'starts_with' ? $word . '*' : '*' . $word . '*', $keywords);
          $operator = $luceneQuery->getOperator();
          $finalQuery = '(' . implode(" $operator ", $keywordsWithWildcards) . ')';
        }
        else {
          // Phrase queries are quoted. Check if the query starts with a quote.
          if (!str_starts_with($finalQuery, '"')) {
            // Add wildcards only if the query is not a phrase query.
            $finalQuery = $matchingMode === 'starts_with' ? $finalQuery . '*' : '*' . $finalQuery . '*';
          }
        }
      }

      $params['query_string']['query'] = $finalQuery;
      $params['query_string']['fields'] = $queryFields;
    }

    return $params;

  }

  /**
   * Builds the search string.
   *
   * @param array $keys
   *   Search keys, in the format described by
   *   \Drupal\search_api\ParseMode\ParseModeInterface::parseInput().
   * @param string|null $fuzziness
   *   (optional) The fuzziness. Defaults to "auto".
   *
   * @return \MakinaCorpus\Lucene\Query
   *   The lucene query.
   */
  public function buildSearchString(array $keys, ?string $fuzziness = "auto"): Query {
    $query = $this->queryFactory->create();

    // Allow other modules to modify the query and keys.
    $event = new SearchStringEvent($query, $keys);
    $this->eventDispatcher->dispatch($event);
    $keys = $event->getKeys();

    // Set options on the query.
    $conjunction = $keys['#conjunction'] ?? Query::OP_OR;
    $query->setOperator($conjunction);
    if (!empty($keys['#negation'])) {
      $query->setExclusion(Query::OP_PROHIBIT);
    }

    // Filter out top level properties beginning with '#'.
    $keys = array_filter($keys, function (string $key) {
      return $key[0] !== '#';
    }, ARRAY_FILTER_USE_KEY);

    // Add a TermQuery for each key, recurse on arrays.
    foreach ($keys as $key) {
      $termQuery = NULL;

      if (is_array($key)) {
        $termQuery = $this->buildSearchString($key, $fuzziness);
      }
      elseif (is_string($key)) {
        $termQuery = $this->termQueryFactory->create()->setValue($key);
        if (!empty($fuzziness)) {
          $termQuery->setFuzzyness($fuzziness);
        }
        $event = new SearchStringTermEvent($query, $termQuery, $key, $fuzziness);
        $this->eventDispatcher->dispatch($event);
      }

      if (!empty($termQuery)) {
        $query->add($termQuery);
      }
    }
    return $query;
  }

}
