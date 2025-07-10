<?php

namespace Drupal\search_api_opensearch\SearchAPI\Query;

use Drupal\search_api\Query\QueryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Provides a facet result parser.
 */
class FacetResultParser {

  public function __construct(
    #[Autowire(service: 'logger.channel.search_api_opensearch')]
    protected LoggerInterface $logger,
  ) {
  }

  /**
   * Parse the facet result.
   *
   * @param \Drupal\search_api\Query\QueryInterface $query
   *   The query.
   * @param array $response
   *   The response.
   *
   * @return array
   *   The facet data in the format expected by facets module.
   */
  public function parseFacetResult(QueryInterface $query, array $response): array {
    $facetData = [];
    $facets = $query->getOption('search_api_facets', []);
    if (empty($facets) || empty($response['aggregations'])) {
      return $facetData;
    }

    foreach ($facets as $facet_id => $facet) {
      $field = $facet['field'];
      if (!isset($query->getIndex()->getFields()[$field])) {
        $this->logger->warning('Unknown facet field: %field', ['%field' => $field]);
        continue;
      }

      $type = $query->getIndex()->getField($field)->getType();

      // Skip if facet not found in response.
      if (!isset($response['aggregations'][$facet_id])) {
        $this->logger->debug('Facet %facet_id not found in aggregations', ['%facet_id' => $facet_id]);
        continue;
      }
      // Extract buckets based on facet operator.
      $buckets = [];
      if (isset($facet['operator']) && $facet['operator'] === 'or') {
        // For OR facets, check for the global aggregation first.
        if (isset($response['aggregations'][$facet_id . '_global'][$facet_id][$facet_id]['buckets'])) {
          // Use global aggregation results which include all possible values.
          $buckets = $response['aggregations'][$facet_id . '_global'][$facet_id][$facet_id]['buckets'];
        }
        // Fallback to the nested structure we created earlier.
        elseif (isset($response['aggregations'][$facet_id][$facet_id]['buckets'])) {
          $buckets = $response['aggregations'][$facet_id][$facet_id]['buckets'];
        }
        // Fallback to standard structure as a last resort.
        elseif (isset($response['aggregations'][$facet_id]['buckets'])) {
          $buckets = $response['aggregations'][$facet_id]['buckets'];
        }
        else {
          $this->logger->debug('Could not find buckets for OR facet %facet_id in any expected location', [
            '%facet_id' => $facet_id,
            'aggregation_keys' => array_keys($response['aggregations']),
          ]);
        }
      }
      else {
        // Standard structure for AND operator.
        if (isset($response['aggregations'][$facet_id]['buckets'])) {
          $buckets = $response['aggregations'][$facet_id]['buckets'];
        }
      }

      // Process the buckets if we found any.
      if (!empty($buckets)) {
        $facetData[$field] = $this->getFacetValues($buckets, $type);
      }
      else {
        $this->logger->debug('No buckets found for facet %facet_id', ['%facet_id' => $facet_id]);
      }
    }

    return $facetData;
  }

  /**
   * Transform the aggregation response into an array of values for Facets.
   *
   * @param array $buckets
   *   The buckets from aggregation result.
   * @param string $type
   *   The field type.
   *
   * @return array
   *   The facet values.
   */
  protected function getFacetValues(array $buckets, string $type): array {
    $terms = [];
    foreach ($buckets as $bucket) {
      if (!isset($bucket['key'])) {
        continue;
      }

      if ($type === 'date') {
        // key_as_string is an ISO 8601 date with millisecond precision.
        if (!isset($bucket['key_as_string'])) {
          continue;
        }
        $datetime = new \DateTimeImmutable($bucket['key_as_string']);
        $filter = $datetime->getTimestamp();
      }
      else {
        $filter = $bucket['key'];
      }

      $terms[] = [
        'count' => $bucket['doc_count'],
        'filter' => '"' . $filter . '"',
      ];
    }
    return $terms;
  }

}
