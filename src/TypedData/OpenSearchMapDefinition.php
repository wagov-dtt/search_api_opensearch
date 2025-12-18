<?php

namespace Drupal\search_api_opensearch\TypedData;

use Drupal\Core\TypedData\ComplexDataDefinitionInterface;

/**
 * Defines an interface for OpenSearch map definitions.
 */
interface OpenSearchMapDefinition extends ComplexDataDefinitionInterface {

  const DATA_TYPE_ID = 'opensearch_map';

}
