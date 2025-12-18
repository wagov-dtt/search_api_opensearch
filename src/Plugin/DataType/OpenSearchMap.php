<?php

namespace Drupal\search_api_opensearch\Plugin\DataType;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\Attribute\DataType;
use Drupal\Core\TypedData\Plugin\DataType\Map;
use Drupal\search_api_opensearch\TypedData\OpenSearchMapDefinition;

/**
 * Defines the OpenSearch map data type.
 *
 * Required just to override the Map::setValue() since this method does not
 * update properties values.
 */
#[DataType(
  id: 'opensearch_map',
  label: new TranslatableMarkup('OpenSearch map'),
  description: new TranslatableMarkup('Property map from a OpenSearch document.'),
  definition_class: OpenSearchMapDefinition::class,
)]
class OpenSearchMap extends Map {

  /**
   * {@inheritdoc}
   */
  public function setValue($values, $notify = TRUE) {
    if (isset($values) && !is_array($values)) {
      throw new \InvalidArgumentException("Invalid values given. Values must be represented as an associative array.");
    }

    // Reset the values to be re-created from the given values.
    $this->values = [];

    // Remove existing properties value if not set in the new values.
    $property_keys = array_keys($this->properties) + array_keys($values);
    foreach ($property_keys as $property_key) {
      $this->writePropertyValue($property_key, isset($values[$property_key]) ? $values[$property_key] : NULL);
    }

    // Notify the parent of any changes.
    if ($notify && isset($this->parent)) {
      $this->parent->onChange($this->name);
    }
  }

}
