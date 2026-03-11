<?php

namespace Drupal\search_api_opensearch\SearchAPI\Query;

use Drupal\Core\TypedData\ComplexDataDefinitionInterface;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinition;
use Drupal\search_api\Utility\Utility;
use Drupal\search_api_opensearch\Plugin\search_api\datasource\OpenSearchDocument;
use Drupal\search_api\Query\QueryInterface;
use Drupal\search_api\Query\ResultSetInterface;
use Drupal\search_api\Utility\FieldsHelperInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Provides a result set parser.
 */
class QueryResultParser {

  public function __construct(
    #[Autowire(service: 'search_api.fields_helper')]
    protected FieldsHelperInterface $fieldsHelper,
    protected FacetResultParser $facetResultParser,
    protected SpellCheckResultParser $spellCheckResultParser,
  ) {
  }

  /**
   * Parse a OpenSearch response into a ResultSetInterface.
   *
   * @todo Add excerpt handling.
   *
   * @param \Drupal\search_api\Query\QueryInterface $query
   *   Search API query.
   * @param array $response
   *   Raw response array back from OpenSearch.
   *
   * @return \Drupal\search_api\Query\ResultSetInterface
   *   The results of the search.
   */
  public function parseResult(QueryInterface $query, array $response): ResultSetInterface {
    $index = $query->getIndex();

    // Set up the results array.
    $results = $query->getResults();
    $results->setExtraData('opensearch_response', $response);
    $results->setResultCount($response['hits']['total']['value']);
    /** @var \Drupal\search_api\Utility\FieldsHelper $fields_helper */
    $fields_helper = \Drupal::getContainer()->get('search_api.fields_helper');

    $datasources = $index->getDatasources();
    $is_combined_id = FALSE;
    $field_definitions = [];
    foreach ($datasources as $datasource) {
      if ($datasource instanceof OpenSearchDocument) {
        /** @var \Drupal\search_api_opensearch\OpenSearchFieldManagerInterface $field_manager */
        $field_manager = \Drupal::service('search_api_opensearch.field_manager');
        /** @var \Drupal\search_api_opensearch\Plugin\search_api\datasource\OpenSearchDocument $datasource */
        $field_definitions = $field_manager->getFieldDefinitions($index, $datasource->getClusterName(), $datasource->getIndexName());
        $is_combined_id = $datasource->getConfiguration()['combined_id'];
      }

      // Add each search result to the results array.
      if (!empty($response['hits']['hits'])) {
        foreach ($response['hits']['hits'] as $result) {
          $result_datasource = Utility::splitCombinedId($result['_id'])[0];
          // Set item when datasource in OS document and config combined id
          // is selected.
          if ($datasource->getPluginId() == 'opensearch_document' && $result_datasource && $is_combined_id) {
            $item_id = $result['_id'];
          }
          // Create combined id when datasource OS document and combined id is
          // not selected.
          elseif ($datasource->getPluginId() == 'opensearch_document' && !$is_combined_id) {
            $item_id = Utility::createCombinedId($datasource->getPluginId(), $result['_id']);
          }
          else {
            $item_id = $result['_id'];
          }

          $result_item = $fields_helper->createItem($index, $item_id, $datasource);
          $result_item->setScore($result['_score']);
          $result_item->setExtraData('opensearch_result', $result);

          // Set each item in _source as a field in Search API.
          foreach ($result['_source'] as $source_id => $source_value) {
            $field = $fields_helper->createField($index, $source_id);
            $field->setPropertyPath($source_id);

            $field_definition = $field_definitions ? $field_definitions[$source_id] : NULL;
            if ($field_definition) {
              $field->setDataDefinition($field_definition);
            }

            $field->setValues(static::parseResultValue($source_value, $field_definition));
            $result_item->setField($source_id, $field);
          }

          $results->addResultItem($result_item);
        }
      }

      if (!empty($response['aggregations'])) {
        $facets = $this->facetResultParser->parseFacetResult($query, $response);
        $results->setExtraData('search_api_facets', $facets);
      }

      if (!empty($response['suggest'])) {
        $candidates = $this->spellCheckResultParser->parseSpellCheckResult($query, $response);
        // Set under the search_api_spellcheck->suggestions key.
        $results->setExtraData('search_api_spellcheck', [
          'suggestions' => $candidates,
        ]);
      }

    }
    return $results;
  }

  /**
   * Parse result values to match with the field data definition.
   *
   * @param $source_value
   *   The result value from an Elasticsearch query response.
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $field_definition
   *   (optional) The field definition if available.
   *
   * @return array
   *   The parsed value.
   */
  public static function parseResultValue($source_value, DataDefinitionInterface $field_definition = NULL) {
    // All fields are multi-value (item list). Wrap scalar and associative
    // arrays into sequential arrays.
    if (!is_array($source_value)
      || (count($source_value) && !array_key_exists('0', $source_value))) {
      $source_value = [$source_value];
    }

    $parsed_value = NULL;

    if ($field_definition) {
      // Parse map properties values recursively.
      $field_item_definition = $field_definition instanceof ListDataDefinition
        ? $field_definition->getItemDefinition()
        : $field_definition;
      if ($field_item_definition instanceof ComplexDataDefinitionInterface) {
        foreach ($source_value as $delta => $item_value) {
          if (!is_array($item_value)) {
            if ($main_property_name = $field_item_definition->getMainPropertyName()) {
              $parsed_value[$delta][$main_property_name] = [$item_value];
            }
            if (is_string($item_value) && $field_item_definition->getPropertyDefinition('keyword')) {
              $parsed_value[$delta]['keyword'] = [$item_value];
            }
          }
          else {
            foreach ($item_value as $property_id => $property_value) {
              $parsed_value[$delta][$property_id] = static::parseResultValue($property_value, $field_item_definition->getPropertyDefinition($property_id));
            }
          }
        }
      }
    }

    return $parsed_value ? $parsed_value : $source_value;
  }
}
