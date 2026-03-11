<?php

namespace Drupal\search_api_opensearch\TypedData;

use Drupal\Core\TypedData\MapDataDefinition;

/**
 * Defines a class for OpenSearch map definitions.
 */
class OpenSearchMapDefinition extends MapDataDefinition implements OpenSearchMapDefinitionInterface {

  /**
   * {@inheritdoc}
   */
  public static function create($type = OpenSearchMapDefinitionInterface::DATA_TYPE_ID) {
    return parent::create($type);
  }

  /**
   * {@inheritdoc}
   */
  public function __sleep(): array
  {
    // Do not serialize the typed data manager but allow to cache property
    // definitions as required by our field manager.
    $vars = get_object_vars($this);
    unset($vars['typedDataManager']);
    return array_keys($vars);
  }

}
