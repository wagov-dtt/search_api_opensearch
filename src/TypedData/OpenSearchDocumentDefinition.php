<?php

namespace Drupal\search_api_opensearch\TypedData;

use Drupal\Core\TypedData\ComplexDataDefinitionBase;
use Drupal\search_api\Entity\Index;

/**
 * A typed data definition class for describing OpenSearch documents.
 */
class OpenSearchDocumentDefinition extends ComplexDataDefinitionBase implements OpenSearchDocumentDefinitionInterface {

  /**
   * Creates a new OpenSearch document definition.
   *
   * @param string $index_id
   *   The Search Api index the OpenSearch document definition belongs to.
   *
   * @return static
   */
  public static function create($index_id = NULL) {
    $definition['type'] = $index_id
      ? OpenSearchDocumentDefinitionInterface::DATA_TYPE_ID . ':' . $index_id
      : OpenSearchDocumentDefinitionInterface::DATA_TYPE_ID;
    $document_definition = new static($definition);
    if ($index_id) {
      $document_definition->setIndexId($index_id);
    }
    return $document_definition;
  }

  /**
   * {@inheritdoc}
   */
  public static function createFromDataType($data_type) {
    // The data type should be in the form of "opensearch_document:INDEX_ID".
    $parts = explode(':', $data_type, 2);
    if ($parts[0] != OpenSearchDocumentDefinitionInterface::DATA_TYPE_ID) {
      throw new \InvalidArgumentException('Data type must be in the form of "opensearch_document:INDEX_ID".');
    }

    return self::create($parts[1]);
  }

  /**
   * {@inheritdoc}
   */
  public function getIndexId() {
    return isset($this->definition['constraints']['Index']) ? $this->definition['constraints']['Index'] : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function setIndexId(string $index_id) {
    return $this->addConstraint('Index', $index_id);
  }

  /**
   * {@inheritdoc}
   */
  public function getPropertyDefinitions() {
    if (!isset($this->propertyDefinitions)) {
      $this->propertyDefinitions = [];
      if (!empty($this->getIndexId())) {
        $index = Index::load($this->getIndexId());
        /** @var \Drupal\search_api_opensearch\OpenSearchFieldManagerInterface $field_manager */
        $field_manager = \Drupal::getContainer()->get('opensearch_connector.field_manager');
        $this->propertyDefinitions = $field_manager->getFieldDefinitions($index);
      }
    }

    return $this->propertyDefinitions;
  }

}
