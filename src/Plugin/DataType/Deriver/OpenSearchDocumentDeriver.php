<?php

namespace Drupal\search_api_opensearch\Plugin\DataType\Deriver;

use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Drupal\search_api_opensearch\Plugin\search_api\backend\OpenSearchBackend;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides data type plugins for each index.
 */
class OpenSearchDocumentDeriver extends DeriverBase implements ContainerDeriverInterface {

  /**
   * The base plugin ID this derivative is for.
   *
   * @var string
   */
  protected $basePluginId;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, $base_plugin_id) {
    return new static(
      $base_plugin_id,
      $container->get('entity_type.manager')
    );
  }

  /**
   * OpenSearchDocumentDeriver constructor.
   *
   * @param string $base_plugin_id
   *    Base plugin ID.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *    Entity type manager.
   */
  public function __construct($base_plugin_id, EntityTypeManagerInterface $entity_type_manager) {
    $this->basePluginId = $base_plugin_id;
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   *
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   *   Thrown if the entity type doesn't exist.
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   *   Thrown if the storage handler couldn't be loaded.
   * @throws \Drupal\search_api\SearchApiException
   */
  public function getDerivativeDefinitions($base_plugin_definition) {
    // Keep the 'OpenSearch_document' defined without any index.
    $this->derivatives[''] = $base_plugin_definition;

    // Load all indexes and filter out search_api_opensearch-based.
    if ($this->entityTypeManager->hasDefinition('search_api_index')) {
      $indexes = $this->entityTypeManager->getStorage('search_api_index')
        ->loadMultiple();
      /* @var \Drupal\search_api\IndexInterface $index */
      foreach ($indexes as $index_id => $entity) {
        $server = $entity->getServerInstance();
        if (
          $server &&
          $server->getBackend() instanceof OpenSearchBackend
        ) {
          $this->derivatives[$index_id] = [
              'label' => $base_plugin_definition['label'] . ':' . $entity->label(),
            ]
            + $base_plugin_definition;
        }
      }
    }

    return $this->derivatives;
  }

}
