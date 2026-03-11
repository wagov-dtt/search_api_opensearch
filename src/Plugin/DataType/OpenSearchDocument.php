<?php

namespace Drupal\search_api_opensearch\Plugin\DataType;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\Attribute\DataType;
use Drupal\Core\TypedData\ComplexDataInterface;
use Drupal\Core\TypedData\Exception\MissingDataException;
use Drupal\Core\TypedData\TypedData;
use Drupal\search_api_opensearch\Plugin\DataType\Deriver\OpenSearchDocumentDeriver;
use Drupal\search_api_opensearch\TypedData\OpenSearchDocumentDefinition;
use Drupal\search_api\Item\ItemInterface;

/**
 * Defines the "OpenSearch document" data type.
 *
 * Instances of this class wrap Search API Item objects and allow to deal with
 * items based upon the Typed Data API.
 */
#[DataType(
  id: 'opensearch_document',
  label: new TranslatableMarkup('"OpenSearch document"'),
  description: new TranslatableMarkup('Records from a OpenSearch index.'),
  definition_class: OpenSearchDocumentDefinition::class,
  deriver: OpenSearchDocumentDeriver::class,
)]
class OpenSearchDocument extends TypedData implements \IteratorAggregate, ComplexDataInterface {

  /**
   * The wrapped Search API Item.
   *
   * @var \Drupal\search_api\Item\ItemInterface|null
   */
  protected $item;

  /**
   * Creates an instance wrapping the given Item.
   *
   * @param \Drupal\search_api\Item\ItemInterface|null $item
   *   The Item object to wrap.
   *
   * @return static
   *
   * @throws \Drupal\Core\TypedData\Exception\ReadOnlyException
   */
  public static function createFromItem(ItemInterface $item) {
    $definition = OpenSearchDocumentDefinition::create($item->getIndex()->id());
    $instance = new static($definition);
    $instance->setValue($item);
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getValue() {
    return $this->item;
  }

  /**
   * {@inheritdoc}
   */
  public function setValue($value, $notify = TRUE) {
    $this->item = $value;
  }

  /**
   * {@inheritdoc}
   */
  public function get($property_name) {
    if (!isset($this->item)) {
      throw new MissingDataException("Unable to get OpenSearch field $property_name as no item has been provided.");
    }

    // First, verify that this field actually exists in the OpenSearch
    // server. If we can't get a definition for it, it doesn't exist.
    $field_manager = \Drupal::getContainer()->get('search_api_opensearch.field_manager');

    $index = $this->item->getIndex();
    /** @var \Drupal\search_api_opensearch\Plugin\search_api\datasource\OpenSearchDocument $datasource */
    $datasource = $index->getDatasource($this->item->getDatasourceId());
    $field_definitions = $field_manager->getFieldDefinitions($this->item->getIndex(), $datasource->getClusterName(), $datasource->getIndexName());
    if (empty($field_definitions[$property_name])) {
      throw new \InvalidArgumentException("The OpenSearch field $property_name could not be found on the server.");
    }

    // Find its values.
    $property_value = NULL;
    // Look at the field values contained in the result item.
    $fields = $this->item->getFields(FALSE);
    if (isset($fields[$property_name])
      && $fields[$property_name]->getPropertyPath() === $property_name) {
      $property_value = $fields[$property_name]->getValues();
    }
    else {
      foreach ($fields as $field) {
        if (
          $field->getDatasourceId() === 'OpenSearch_document' &&
          $field->getPropertyPath() === $property_name
        ) {
          $property_value = $field->getValues();
          break;
        }
      }
    }

    if ($property_value === NULL) {
      // Try to get the field from the raw OpenSearch result.
      $result = $this->item->getExtraData('OpenSearch_result');
      if (isset($result[$property_name])) {
        $property_value = $result[$property_name];
      }
    }

    // Create a new typed data object from the item's field data.
    return $this->getTypedDataManager()->create(
      $field_definitions[$property_name],
      $property_value,
      $property_name,
      $this
    );
  }

  /**
   * {@inheritdoc}
   */
  public function set($property_name, $value, $notify = TRUE) {
    // Do nothing because we treat OpenSearch documents as read-only.
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getProperties($include_computed = FALSE) {
    // @todo Implement this.
  }

  /**
   * {@inheritdoc}
   */
  public function toArray() {
    // @todo Implement this.
  }

  /**
   * {@inheritdoc}
   */
  public function isEmpty() {
    return !isset($this->item);
  }

  /**
   * {@inheritdoc}
   */
  public function onChange($name) {
    // Do nothing.  Unlike content entities, we don't need to be notified of
    // changes.
  }

  /**
   * {@inheritdoc}
   */
  public function getIterator(): \Traversable {
    return isset($this->item) ? $this->item->getIterator() : new \ArrayIterator([]);
  }

}
