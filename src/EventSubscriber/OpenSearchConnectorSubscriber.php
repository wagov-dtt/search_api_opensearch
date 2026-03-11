<?php

namespace Drupal\search_api_opensearch\EventSubscriber;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\search_api_opensearch\TypedData\OpenSearchDateDefinitionInterface;
use Drupal\search_api_opensearch\TypedData\OpenSearchMapDefinitionInterface;
use Drupal\search_api\Event\MappingFieldTypesEvent;
use Drupal\search_api\Event\MappingViewsFieldHandlersEvent;
use Drupal\search_api\Event\SearchApiEvents;
use Drupal\views\Plugin\ViewsHandlerManager;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * OpenSearch Connector event subscriber.
 */
class OpenSearchConnectorSubscriber implements EventSubscriberInterface {

  /**
   * The module handler.
   *
   * @var \Drupal\Core\Extension\ModuleHandlerInterface
   */
  protected $moduleHandler;

  /**
   * The views field plugin manager.
   *
   * @var \Drupal\views\Plugin\ViewsHandlerManager
   */
  protected $viewsFieldPluginManager;

  /**
   * Constructs event subscriber.
   *
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler.
   * @param \Drupal\views\Plugin\ViewsHandlerManager $views_field_plugin_manager
   *   The views field plugin manager.
   */
  public function __construct(ModuleHandlerInterface $module_handler, ViewsHandlerManager $views_field_plugin_manager) {
    $this->moduleHandler = $module_handler;
    $this->viewsFieldPluginManager = $views_field_plugin_manager;
  }

  /**
   * Search API mapping views handlers event subscriber.
   *
   * @param \Drupal\search_api\Event\MappingViewsFieldHandlersEvent $event
   *   Search API views field handlers mapping event.
   */
  public function onSearchApiMappingViewsHandlers(MappingViewsFieldHandlersEvent $event) {
    $mappings = &$event->getFieldHandlerMapping();

    // Add mapping for custom data types.
    $mappings[OpenSearchDateDefinitionInterface::DATA_TYPE_ID] = [
      'id' => 'search_api_date',
    ];
    $mappings[OpenSearchMapDefinitionInterface::DATA_TYPE_ID] = [
      // @todo Remove conditional assigment when search_api_text were added to
      // Search API, @see https://www.drupal.org/node/2874641
      'id' => $this->viewsFieldPluginManager->hasDefinition('search_api_text') ? 'search_api_text' : 'search_api',
    ];
  }

  /**
   * Search API field type mapping event subscriber.
   *
   * @param \Drupal\search_api\Event\MappingFieldTypesEvent $event
   *   Search API field type mapping event.
   */
  public function onSearchApiMappingFieldTypes(MappingFieldTypesEvent $event) {
    $mappings = &$event->getFieldTypeMapping();

    // Add mapping for custom data types.
    $mappings[OpenSearchDateDefinitionInterface::DATA_TYPE_ID] = 'date';
    $mappings[OpenSearchMapDefinitionInterface::DATA_TYPE_ID] = 'object';
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents() {
    $events = [];
    if (class_exists('\Drupal\search_api\Event\SearchApiEvents')) {
      $events[SearchApiEvents::MAPPING_VIEWS_FIELD_HANDLERS][] = ['onSearchApiMappingViewsHandlers'];
      $events[SearchApiEvents::MAPPING_FIELD_TYPES][] = ['onSearchApiMappingFieldTypes'];
    }

    return $events;
  }

}
