<?php

namespace Drupal\search_api_opensearch\SearchAPI\Query;

use Drupal\search_api\Query\QueryInterface;
use MakinaCorpus\Lucene\Query;
use MakinaCorpus\Lucene\TermQuery;

/**
 * Provides a search param builder.
 */
class SearchParamBuilder {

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
    $conjunction = $keys['#conjunction'] ?? Query::OP_OR;
    $negation = !empty($keys['#negation']);

    // Filter out top level properties beginning with '#'.
    $keys = array_filter($keys, function (string $key) {
      return $key[0] !== '#';
    }, ARRAY_FILTER_USE_KEY);

    // Create a CollectionQuery with the above values.
    $query = (new Query())->setOperator($conjunction);
    if ($negation) {
      $query->setExclusion(Query::OP_PROHIBIT);
    }

    // Add a TermQuery for each key, recurse on arrays.
    foreach ($keys as $key) {
      $termQuery = NULL;

      if (is_array($key)) {
        $termQuery = $this->buildSearchString($key, $fuzziness);
      }
      elseif (is_string($key)) {
        $termQuery = (new TermQuery())->setValue($key);
        if (!empty($fuzziness)) {
          $termQuery->setFuzzyness($fuzziness);
        }
      }

      if (!empty($termQuery)) {
        $query->add($termQuery);
      }
    }
    return $query;
  }

}
