<?php

namespace Drupal\search_api_opensearch;

/**
 * Defines an interface for an Opensearch field manager.
 */
interface OpenSearchFieldManagerInterface {

  /**
   * Gets the field definitions for an Elasticsearch server.
   *
   * @param \Drupal\search_api\IndexInterface $index
   *   The Search Api index.
   * @param string $cluster_name
   *   The Elasticsearch cluster name.
   * @param string $index_name
   *   The Elasticsearch index name.
   *
   * @return \Drupal\Core\TypedData\DataDefinitionInterface[]
   *   The array of field definitions for the server, keyed by field name.
   */
  public function getFieldDefinitions($index, $cluster_name, $index_name);

}
