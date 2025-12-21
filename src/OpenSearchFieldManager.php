<?php

namespace Drupal\search_api_opensearch;

use Drupal\Component\Utility\Unicode;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\UseCacheBackendTrait;
use Drupal\Core\Logger\LoggerChannelTrait;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\ListDataDefinition;
use Drupal\search_api_opensearch\Plugin\OpenSearch\Connector\OpenSearchEndpointConnector;
use Drupal\search_api_opensearch\TypedData\OpenSearchDateDefinitionInterface;
use Drupal\search_api_opensearch\TypedData\OpenSearchMapDefinition;
use Drupal\search_api_opensearch\TypedData\OpenSearchMapDefinitionInterface;
use Drupal\search_api\Entity\Server;
use Exception;

/**
 * Manages the discovery of OpenSearch fields.
 */
class OpenSearchFieldManager implements OpenSearchFieldManagerInterface {

  use UseCacheBackendTrait;
  use StringTranslationTrait;
  use LoggerChannelTrait;

  /**
   * Static cache of field definitions per OpenSearch cluster.
   *
   * @var array
   */
  protected $fieldDefinitions;

  /**
   * Constructs a new OpenSearchFieldManager.
   *
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_backend
   *   The cache backend.
   */
  public function __construct(CacheBackendInterface $cache_backend) {
    $this->cacheBackend = $cache_backend;
  }

  /**
   * {@inheritdoc}
   *
   * @throws \Drupal\search_api\SearchApiException
   */
  public function getFieldDefinitions($index, $cluster_name, $index_name) {
    // We need to prevent the use of the field definition cache when we are
    // about to save changes, or the property check in Index::presave will work
    // with stale cached data and remove newly added property definitions.
    // We take the presence of $index->original as indicator that the config
    // entity is being saved.
    if (!empty($index->original)) {
      return $this->buildFieldDefinitions($cluster_name, $index_name);
    }

    $index_id = $index->id();
    if (!isset($this->fieldDefinitions[$index_id])) {
      // Not prepared, try to load from cache.
      $cid = 'opensearch_field_definitions:' . $index_id;
      if ($cache = $this->cacheGet($cid)) {
        $field_definitions = $cache->data;
      }
      else {
        $field_definitions = $this->buildFieldDefinitions($cluster_name, $index_name);
        $this->cacheSet($cid, $field_definitions, Cache::PERMANENT, $index->getCacheTagsToInvalidate());
      }

      $this->fieldDefinitions[$index_id] = $field_definitions;
    }

    return $this->fieldDefinitions[$index_id];
  }

  /**
   * Builds the field definitions for an OpenSearch server.
   *
   * @param string $cluster_name
   *   The cluster name.
   * @param string $index_name
   *   The index name.
   *
   * @return \Drupal\Core\TypedData\DataDefinitionInterface[]
   *   The array of field definitions for the server, keyed by field name.
   *
   * @throws \InvalidArgumentException
   */
  protected function buildFieldDefinitions($cluster_name, $index_name) {
    $fields = [];
    try {
      // Get the list of the fields in index directly from opensearch.
      //****TODO: Get clusters and clients for clusters.
      $server = Server::load($cluster_name);

      if ($server) {
        $backend = $server->getBackend();

        $connector = $backend->getConnector($backend->getConfiguration()['connector'], $backend->getConfiguration()['connector_config']);

        if ($connector instanceof OpenSearchEndpointConnector) {
          $index_mapping = $connector->getOpenSearchFields($index_name);
          $fields = $this->buildFieldDefinitionsFromIndexMapping($index_mapping[$index_name]['mappings']['properties']);
          $fields['_id'] = DataDefinition::create('string')
            ->setLabel('OpenSearch ID');
        }

      }
    }
    catch (Exception $e) {
      // Log the exception.
      $context = [
        '@index' => $index_name,
        '@exception' => get_class($e),
        '@message' => $e->getMessage() ?: $this->t('- No message -'),
      ];
      $this->getLogger('search_api_opensearch')
        ->error('Unable to build field definitions for index @index. OpenSearch exception @exception (@message)', $context);
    }

    return $fields;
  }

  /**
   * Build field definition from index mapping.
   *
   * @param array $index_mapping
   *   The index mapping.
   * @param \Drupal\search_api_opensearch\TypedData\OpenSearchMapDefinition|null $parent_map_definition
   *   (optional) The parent map definition the found properties belong to.
   *
   * @return array
   */
  protected function buildFieldDefinitionsFromIndexMapping(array $index_mapping, OpenSearchMapDefinition $parent_map_definition = NULL) {
    $field_definitions = [];
    foreach ($index_mapping as $field_name => $field_info) {
      $field_definition = NULL;

      if (empty($field_info['type'])) {
        // Map.
        if (isset($field_info['properties'])) {
          $map_definition = OpenSearchMapDefinition::create();
          $this->buildFieldDefinitionsFromIndexMapping($field_info['properties'], $map_definition);
          $field_definition = ListDataDefinition::create(OpenSearchMapDefinitionInterface::DATA_TYPE_ID);
          $field_definition->setItemDefinition($map_definition);
        }
      }
      else {
        // Scalar.
        switch ($field_info['type']) {
          case 'date':
            $field_definition = ListDataDefinition::create(OpenSearchDateDefinitionInterface::DATA_TYPE_ID);
            break;

          case 'boolean':
            $field_definition = ListDataDefinition::create('boolean');
            break;

          case 'text':
            $field_definition = ListDataDefinition::create('search_api_text');
            break;

          case 'keyword':
            $field_definition = ListDataDefinition::create('string');
            break;

          // Handle numeric filter type.
          case 'short':
          case 'byte':
          case 'integer':
          case 'long':
            $field_definition = ListDataDefinition::create('integer');
            break;

          case 'float':
          case 'double':
          case 'half_float':
          case 'scaled_float':
            $field_definition = ListDataDefinition::create('float');
            break;
        }
      }

      if ($field_definition) {
        $label = Unicode::ucfirst(trim(str_replace('_', ' ', $field_name)));
        $field_definition->setLabel($label);

        if (isset($field_info['fields'])) {
          // Multi-field. Mapped as property map, with the field value as the
          // main property.
          $map_definition = OpenSearchMapDefinition::create();
          // The main value is not a list.
          $map_definition->setPropertyDefinition('_value', $field_definition->getItemDefinition());
          $map_definition->setMainPropertyName('_value');

          // Build the rest of sub-fields as map properties.
          $this->buildFieldDefinitionsFromIndexMapping($field_info['fields'], $map_definition);
          $field_definition = ListDataDefinition::create(OpenSearchMapDefinitionInterface::DATA_TYPE_ID);
          $field_definition->setItemDefinition($map_definition);
          $field_definition->setLabel($label);
        }

        if ($parent_map_definition) {
          $parent_map_definition->setPropertyDefinition($field_name, $field_definition);
        }

        $field_definitions[$field_name] = $field_definition;
      }
    }

    return $field_definitions;
  }

}
