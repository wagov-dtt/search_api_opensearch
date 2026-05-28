<?php

namespace Drupal\search_api_opensearch\SearchAPI\Query;

use Drupal\search_api\Query\QueryInterface;
use Drupal\search_api\Query\ConditionGroupInterface;
use Drupal\search_api\Query\ConditionGroup;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Builds facet params.
 */
class FacetParamBuilder {

  /**
   * The default facet size.
   */
  protected const DEFAULT_FACET_SIZE = 10;

  /**
   * The unlimited facet size.
   *
   * By default, OpenSearch does not generate more than 10,000 buckets.
   */
  protected const UNLIMITED_FACET_SIZE = 10000;

  public function __construct(
    #[Autowire(service: 'logger.channel.search_api_opensearch')]
    protected LoggerInterface $logger,
    protected FilterBuilder $filterBuilder,
  ) {
  }

  /**
   * Fill the aggregation array of the request.
   *
   * @param \Drupal\search_api\Query\QueryInterface $query
   *   Search API query.
   * @param array $indexFields
   *   The index field, keyed by field identifier.
   * @param array $searchParams
   *   (optional) Query parameters for the main query.
   *
   * @return array
   *   The facets params.
   */
  public function buildFacetParams(QueryInterface $query, array $indexFields, array $searchParams = []) {
    $params = [];
    $facets = $query->getOption('search_api_facets', []);
    if (empty($facets)) {
      return $params;
    }

    foreach ($facets as $facet_id => $facet) {
      $field = $facet['field'];
      if (!isset($indexFields[$field])) {
        $this->logger->warning('Unknown facet field: %field', ['%field' => $field]);
        continue;
      }
      // Default to term bucket aggregation.
      $params += $this->buildTermBucketAgg($query, $facet_id, $facet, $searchParams);
    }

    return $params;
  }

  /**
   * Builds a bucket aggregation.
   *
   * @param \Drupal\search_api\Query\QueryInterface $query
   *   The query.
   * @param string $facet_id
   *   The key.
   * @param array $facet
   *   The facet.
   * @param array $searchParams
   *   (optional) Query parameters for the main query.
   *
   * @return array
   *   The bucket aggregation.
   */
  protected function buildTermBucketAgg(QueryInterface $query, string $facet_id, array $facet, array $searchParams = []): array {
    $terms_agg = [
      'terms' => ['field' => $facet['field']],
    ];

    $size = $facet['limit'] ?? self::DEFAULT_FACET_SIZE;
    $size = (int) $size;

    // Facets uses zero in its configuration form to mean 'No limit'.
    if ($size === 0) {
      $size = self::UNLIMITED_FACET_SIZE;
    }

    // Only set size if it is not the default.
    if ($size !== self::DEFAULT_FACET_SIZE) {
      $terms_agg['terms']['size'] = $size;
    }

    // Basic aggregation parameters.
    $param = [
      $facet_id => $terms_agg,
    ];

    // We need a special handling that respects other filters for OR operator.
    if (isset($facet['operator']) && $facet['operator'] === 'or') {
      try {
        // Clone the condition group to avoid modifying the original.
        $conditionGroup = clone $query->getConditionGroup();

        // Remove conditions related to this facet's field.
        $filteredConditionGroup = $this->removeFieldCondition($conditionGroup, $facet['field']);

        // Build filters with all conditions except for this facet's.
        $index_fields = $query->getIndex()->getFields();

        // Do not add special fields as they don't have the expected methods,
        // just use the existing index fields as they are.
        $allOtherFilters = $this->filterBuilder->buildFilters($filteredConditionGroup, $index_fields);

        if (!empty($allOtherFilters)) {
          $globalAggFilters = [
            'filter' => ['bool' => ['filter' => $allOtherFilters]],
            'aggs' => [
              $facet_id => $terms_agg,
            ],
          ];

          // If there is a query string in the main query, filter the global
          // aggregation by that same query string.
          if (!empty($searchParams)) {
            $globalAggFilters['filter']['bool']['must'] = $searchParams;
          }

          // Create a global aggregation to keep all options visible.
          $param = [
            // Keep the standard aggregation to maintain BC.
            $facet_id => $terms_agg,
            // Add a global aggregation that ignores current facet selections.
            $facet_id . '_global' => [
              'global' => (object) [],
              'aggs' => [
                $facet_id => $globalAggFilters,
              ],
            ],
          ];
        }
      }
      catch (\Exception $e) {
        $this->logger->error('Error building OR facet aggregation: @message', ['@message' => $e->getMessage()]);
      }
    }

    return $param;
  }

  /**
   * Creates a new condition group with conditions for a specific field removed.
   *
   * @param \Drupal\search_api\Query\ConditionGroupInterface $conditionGroup
   *   The original condition group.
   * @param string $field
   *   The field name to remove conditions for.
   *
   * @return \Drupal\search_api\Query\ConditionGroupInterface
   *   A new condition group with the field conditions removed.
   */
  protected function removeFieldCondition(ConditionGroupInterface $conditionGroup, $field): ConditionGroupInterface {
    $newGroup = new ConditionGroup($conditionGroup->getConjunction());

    $conditions = $conditionGroup->getConditions();
    foreach ($conditions as $condition) {
      if ($condition instanceof ConditionGroupInterface) {
        // Recursively process nested condition groups.
        $newGroup->addConditionGroup($this->removeFieldCondition($condition, $field));
      }
      else {
        try {
          $condition_field = $condition->getField();

          // Skip only the target field and problematic field and keep language
          // field to maintain language filtering.
          $problematic_fields = ['search_api_datasource'];

          if ($condition_field !== $field && !in_array($condition_field, $problematic_fields)) {
            $newGroup->addCondition($condition->getField(), $condition->getValue(), $condition->getOperator());
          }
        }
        catch (\Exception $e) {
          $this->logger->warning('Error processing condition: @message', ['@message' => $e->getMessage()]);
        }
      }
    }

    return $newGroup;
  }

}
