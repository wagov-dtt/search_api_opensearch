<?php

namespace Drupal\search_api_opensearch_location\EventSubscriber;

use Drupal\search_api_opensearch\Event\QueryParamsEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * A QueryParamsEvent subscriber.
 *
 * Adds the query params to populate the derived distance fields defined in
 * OpenSearchBackend::getBackendDefinedFields().
 */
class LocationQueryParamsEventSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      QueryParamsEvent::class => 'addDistanceParams',
    ];
  }

  /**
   * Add params to populate derived distance fields to the query.
   *
   * @param \Drupal\search_api_opensearch\Event\QueryParamsEvent $event
   *   Query params event.
   */
  public function addDistanceParams(QueryParamsEvent $event): void {

    // Check we have location data to use. Exit early if not.
    $locationFields = $event->getQuery()->getOption('search_api_location');
    if (!is_array($locationFields) || $locationFields === []) {
      return;
    }

    $params = $event->getParams();

    if (!isset($params['body']['derived'])) {
      $params['body']['derived'] = [];
    }

    foreach ($locationFields as $location) {

      // There's $location['radius'] present too.
      $lat = $location['lat'];
      $lon = $location['lon'];
      $locationField = $location['field'];
      $derivedFieldName = $locationField . '__distance';

      // Define a derived field. Its value will be the calculated Arc Distance
      // from the given location to the corresponding location field.
      $params['body']['derived'][$derivedFieldName] = [
        'type' => 'double',
        'script' => [
          'source' => 'if (doc.containsKey("' . $locationField . '") && !doc["' . $locationField . '"].empty) { emit(doc["' . $locationField . '"].arcDistance(' . $lat . ',' . $lon . ')) }',
        ],
      ];

      // Add the field to the query.
      if (!isset($params['body']['fields'])) {
        $params['body']['fields'] = [];
      }
      $params['body']['fields'][] = $derivedFieldName;
    }

    $event->setParams($params);
  }

}
