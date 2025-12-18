<?php

namespace Drupal\search_api_opensearch\Plugin\DataType;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\Attribute\DataType;
use Drupal\Core\TypedData\Plugin\DataType\Timestamp;
use Drupal\search_api_opensearch\TypedData\OpenSearchDateDefinition;

/**
 * Defines the OpenSearch date data type.
 */
#[DataType(
  id: 'opensearch_date',
  label: new TranslatableMarkup('OpenSearch date'),
  definition_class: OpenSearchDateDefinition::class,
)]
class OpenSearchDate extends Timestamp {

  /**
   * {@inheritdoc}
   */
  public function setValue($value, $notify = TRUE) {
    // Ensure we store a numeric timestamp value.
    if (!empty($value) && is_string($value) && !is_numeric($value)) {
      $value = strtotime($value);
    }
    parent::setValue($value, $notify);
  }

}
