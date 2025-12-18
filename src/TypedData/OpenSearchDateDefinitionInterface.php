<?php

namespace Drupal\search_api_opensearch\TypedData;

use Drupal\Core\TypedData\DataDefinitionInterface;

/**
 * Defines an interface for OpenSearch date definitions.
 */
interface OpenSearchDateDefinitionInterface extends DataDefinitionInterface {

  const DATA_TYPE_ID = 'opensearch_date';

}
