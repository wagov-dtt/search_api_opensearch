<?php
namespace Drupal\search_api_opensearch\TypedData;

use Drupal\Core\TypedData\ComplexDataDefinitionInterface;

/**
 * Defines an interface for OpenSearch date definitions.
 */
interface OpenSearchDocumentDefinitionInterface  extends ComplexDataDefinitionInterface {

  const DATA_TYPE_ID = 'elasticsearch_document';

  /**
   * Gets the Search API index ID.
   *
   * @return string|null
   *   The Index ID, or NULL if the index is unknown.
   */
  public function getIndexId();

  /**
   * Sets the Search API index ID.
   *
   * @param string $index_id
   *   The index ID to set.
   *
   * @return $this
   */
  public function setIndexId(string $index_id);

}
