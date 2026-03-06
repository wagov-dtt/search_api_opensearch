<?php

namespace Drupal\search_api_opensearch\SearchAPI;

use Drupal\Component\Utility\NestedArray;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Utility\Error;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Query\QueryInterface;
use Drupal\search_api\Query\ResultSetInterface;
use Drupal\search_api\SearchApiException;
use Drupal\search_api\Utility\FieldsHelperInterface;
use Drupal\search_api_opensearch\Analyser\AnalyserInterface;
use Drupal\search_api_opensearch\Analyser\AnalyserManager;
use Drupal\search_api_opensearch\Event\AlterSettingsEvent;
use Drupal\search_api_opensearch\Event\BeforeIndexCreateEvent;
use Drupal\search_api_opensearch\Event\IndexCreatedEvent;
use Drupal\search_api_opensearch\SearchAPI\Query\QueryParamBuilder;
use Drupal\search_api_opensearch\SearchAPI\Query\QueryResultParser;
use OpenSearch\Client;
use OpenSearch\Exception\OpenSearchExceptionInterface;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Provides an OpenSearch Search API client.
 */
class BackendClient implements BackendClientInterface {

  /**
   * Is blue green active.
   */
  protected bool $isBlueGreenActive = FALSE;

  use DependencySerializationTrait {
    __sleep as traitSleep;
  }

  /**
   * {@inheritdoc}
   */
  public function isAvailable() {
    try {
      return $this->client->ping();
    }
    catch (\Exception $e) {
      $this->logger->error('%type: @message in %function (line %line of %file).', Error::decodeException($e));
      return FALSE;
    }
  }

  /**
   * Constructs a new BackendClient.
   *
   * @param \Drupal\search_api_opensearch\SearchAPI\Query\QueryParamBuilder $queryParamBuilder
   *   The query param builder.
   * @param \Drupal\search_api_opensearch\SearchAPI\Query\QueryResultParser $resultParser
   *   The query result parser.
   * @param \Drupal\search_api_opensearch\SearchAPI\DeleteParamBuilder $deleteParamBuilder
   *   The delete param builder.
   * @param \Drupal\search_api_opensearch\SearchAPI\IndexParamBuilder $indexParamBuilder
   *   The index param builder.
   * @param \Drupal\search_api\Utility\FieldsHelperInterface $fieldsHelper
   *   The fields helper.
   * @param \Drupal\search_api_opensearch\SearchAPI\FieldMapper $fieldParamsBuilder
   *   THe field mapper.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   * @param \OpenSearch\Client $client
   *   The OpenSearch client.
   * @param \Drupal\search_api_opensearch\Analyser\AnalyserManager $analyserManager
   *   Analyser manager.
   * @param \Symfony\Contracts\EventDispatcher\EventDispatcherInterface $eventDispatcher
   *   The event dispatcher.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state.
   * @param array $settings
   *   The settings.
   */
  public function __construct(
    protected QueryParamBuilder $queryParamBuilder,
    protected QueryResultParser $resultParser,
    protected DeleteParamBuilder $deleteParamBuilder,
    protected IndexParamBuilder $indexParamBuilder,
    #[Autowire(service: 'search_api.fields_helper')]
    protected FieldsHelperInterface $fieldsHelper,
    protected FieldMapper $fieldParamsBuilder,
    protected LoggerInterface $logger,
    protected Client $client,
    protected AnalyserManager $analyserManager,
    protected EventDispatcherInterface $eventDispatcher,
    protected StateInterface $state,
    protected array $settings = [],
  ) {
    $this->isBlueGreenActive = !empty($settings['blue_green']) && $settings['blue_green'] == TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function indexItems(IndexInterface $index, array $items): array {
    // Check if we need to swap.
    $this->checkForSwap($index);

    if (empty($items)) {
      return [];
    }

    if ($this->isBlueGreenActive) {
      $indexId = $this->getActiveIndexId($index);
      if (!$this->indexExistsById($indexId)) {
        $this->createIndexById($index, $indexId);
      }

      $this->indexItemsByIndexId($indexId, $index, $items);

      // If dirty is set, index on the inactive index as well.
      if ($this->isIndexDirty($index)) {
        $inactiveIndexId = $this->getInactiveIndexId($index);
        if (!$this->indexExistsById($inactiveIndexId)) {
          $this->createIndexById($index, $inactiveIndexId);
        }
        $this->indexItemsByIndexId($inactiveIndexId, $index, $items);
      }
    }
    else {
      if (!$this->indexExists($index)) {
        $this->addIndex($index);
      }

      $indexId = $this->getIndexId($index);
      $this->indexItemsByIndexId($indexId, $index, $items);
    }

    // Check if we need to swap.
    $this->checkForSwap($index, count($items));

    return array_keys($items);
  }

  /**
   * Index items using index Id.
   */
  private function indexItemsByIndexId(string $indexId, IndexInterface $index, array $items): array {
    if (empty($items)) {
      return [];
    }

    $params = $this->indexParamBuilder->buildIndexParams($indexId, $index, $items);

    try {
      $response = $this->client->bulk($params);
      // If there were any errors, log them and throw an exception.
      if (!empty($response['errors'])) {
        foreach ($response['items'] as $item) {
          if (!empty($item['index']['status']) && $item['index']['status'] >= 400) {
            $this->logger->error('%reason %caused_by for id: %id. Status code: %code', [
              '%reason' => $item['index']['error']['reason'],
              '%caused_by' => $item['index']['error']['caused_by']['reason'] ?? '',
              '%id' => $item['index']['_id'],
              '%code' => $item['index']['status'],
            ]);
          }
        }
        throw new SearchApiException('An error occurred indexing items.');
      }
    }
    catch (OpenSearchExceptionInterface | ClientExceptionInterface $e) {
      throw new SearchApiException(sprintf('%s when indexing items in index %s.', $e->getMessage(), $indexId), 0, $e);
    }

    return array_keys($items);
  }

  /**
   * {@inheritdoc}
   */
  public function deleteItems(IndexInterface $index, array $item_ids): void {
    if (empty($item_ids)) {
      return;
    }

    $indexId = $this->getIndexId($index);
    if ($this->isBlueGreenActive) {
      foreach ($this->getBlueGreenIndexIds($index) as $realIndexId) {
        if ($this->indexExistsById($realIndexId)) {
          $this->deleteItemsByIndexId($realIndexId, $item_ids);
        }
      }
    }
    else {
      if ($this->indexExists($index)) {
        $this->deleteItemsByIndexId($indexId, $item_ids);
      }
    }
  }

  /**
   * Delete items by index Id.
   */
  private function deleteItemsByIndexId(string $indexId, array $item_ids): void {
    if (empty($item_ids)) {
      return;
    }

    $params = $this->deleteParamBuilder->buildDeleteParams($indexId, $item_ids);
    try {
      $this->client->bulk($params);
    }
    catch (OpenSearchExceptionInterface | ClientExceptionInterface $e) {
      throw new SearchApiException(sprintf('An error occurred deleting items from the index %s.', $indexId), 0, $e);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function search(QueryInterface $query): ResultSetInterface {
    $resultSet = $query->getResults();
    $index = $query->getIndex();
    $indexId = $this->getIndexId($index);
    $params = [
      'index' => $indexId,
    ];

    if ($this->isBlueGreenActive) {
      $indexId = $this->getActiveIndexId($index);
      $params['index'] = $indexId;
    }

    try {
      // Check index exists.
      if (!$this->client->indices()->exists($params)) {
        $this->logger->warning('Index "%index" does not exist.', ["%index" => $indexId]);
        return $resultSet;
      }
    }
    catch (OpenSearchExceptionInterface | ClientExceptionInterface $e) {
      throw new SearchApiException(sprintf('Network error: %s', $e->getMessage()), 0, $e);
    }

    // Build OpenSearch query.
    $params = $this->queryParamBuilder->buildQueryParams($indexId, $query, $this->settings);

    try {
      // When set to true the search response will always track the number of
      // hits that match the query accurately.
      $params['track_total_hits'] = TRUE;

      // Do search.
      $response = $this->client->search($params);
      $resultSet = $this->resultParser->parseResult($query, $response);

      return $resultSet;
    }
    catch (OpenSearchExceptionInterface | ClientExceptionInterface $e) {
      throw new SearchApiException(sprintf('Error querying index %s', $indexId), 0, $e);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function removeIndex($index): void {
    $indexId = $this->getIndexId($index);
    if ($this->isBlueGreenActive) {
      foreach ($this->getBlueGreenIndexIds($index) as $realIndexId) {
        if ($this->indexExistsById($realIndexId)) {
          $this->deleteIndexById($realIndexId);
        }
      }

      // Remove alias if it exists.
      if ($this->aliasExistsById($indexId)) {
        try {
          $this->client->indices()->deleteAlias([
            'name' => $indexId,
            'index' => '*',
          ]);
        }
        catch (OpenSearchExceptionInterface | ClientExceptionInterface $e) {
          throw new SearchApiException(sprintf('An error occurred removing alias for index %s.', $index->id()), 0, $e);
        }
      }

      return;
    }
    else {
      if ($this->indexExistsById($indexId)) {
        $this->deleteIndexById($indexId);
      }
    }
  }

  /**
   * Delete index by Id.
   */
  private function deleteIndexById(string $indexId): void {
    try {
      $this->client->indices()->delete([
        'index' => [$indexId],
      ]);
    }
    catch (OpenSearchExceptionInterface | ClientExceptionInterface $e) {
      throw new SearchApiException(sprintf('An error occurred removing the index %s.', $indexId), 0, $e);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function addIndex(IndexInterface $index): void {
    $indexId = $this->getIndexId($index);

    if ($this->isBlueGreenActive) {
      foreach ($this->getBlueGreenIndexIds($index) as $realIndexId) {
        if (!$this->indexExistsById($realIndexId)) {
          $this->createIndexById($index, $realIndexId);
        }
      }

      // Make sure alias exists and points to the correct index.
      $aliasExists = $this->aliasExistsById($indexId);
      if (!$aliasExists) {
        $this->createAlias($index);
      }

      // Set active index in state if not set.
      if (!$this->state->get('search_api_opensearch_active_index_' . $indexId, NULL)) {
        $this->setActiveIndex($index, $this->getActiveIndexId($index));
      }
    }
    elseif (!$this->indexExists($index)) {
      $this->createIndexById($index, $indexId);
    }
  }

  /**
   * Create a new index.
   */
  private function createIndexById(IndexInterface $index, string $indexId): void {
    if ($this->indexExistsById($indexId)) {
      return;
    }

    // Handle settings that can only be set on index creation.
    $settings = [];
    $event = new BeforeIndexCreateEvent($settings, $index);
    $this->eventDispatcher->dispatch($event);
    $settings = $event->getSettings();

    try {
      $params = ['index' => $indexId];
      if (!empty($settings)) {
        $params['body']['settings'] = $settings;
      }
      $this->client->indices()->create($params);

      $this->updateSettingsById($index, $indexId);
      $this->updateFieldMappingById($index, $indexId);
      $event = new IndexCreatedEvent($index);
      $this->eventDispatcher->dispatch($event);
    }
    catch (OpenSearchExceptionInterface | ClientExceptionInterface $e) {
      throw new SearchApiException(sprintf('An error occurred creating the index %s.', $indexId), 0, $e);
    }
  }

  /**
   * Check if an alias exists.
   */
  private function aliasExistsById(string $aliasName): bool {
    try {
      return $this->client->indices()->existsAlias(['name' => $aliasName]);
    }
    catch (OpenSearchExceptionInterface | ClientExceptionInterface $e) {
      throw new SearchApiException(sprintf('An error occurred checking if the alias %s exists.', $aliasName), 0, $e);
    }
  }

  /**
   * Create an alias for the index pointing to the active index.
   */
  private function createAlias(IndexInterface $index): void {
    try {
      $this->client->indices()->putAlias([
        'index' => $this->getActiveIndexId($index),
        'name' => $this->getIndexId($index),
      ]);
    }
    catch (OpenSearchExceptionInterface | ClientExceptionInterface $e) {
      throw new SearchApiException(sprintf('An error occurred creating alias for index %s.', $index->id()), 0, $e);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function updateIndex(IndexInterface $index): void {
    if (!$this->indexExists($index)) {
      $this->addIndex($index);
    }

    $needsClearing = $this->indexNeedsClearing($index);

    if ($this->isBlueGreenActive) {
      if (!$needsClearing) {
        foreach ($this->getBlueGreenIndexIds($index) as $realIndexId) {
          $this->updateSettingsById($index, $realIndexId);
          $this->updateFieldMappingById($index, $realIndexId);
        }
      }
      else {
        // Clear the inactive index, update settings and mappings.
        $inactiveIndexId = $this->getInactiveIndexId($index);

        if ($this->indexExistsById($inactiveIndexId)) {
          $this->deleteIndexById($inactiveIndexId);
        }

        $this->createIndexById($index, $inactiveIndexId);
        $this->markIndexAsDirty($index);

      }

      // Re-index all items to the new index.
      $index->reindex();
    }
    else {
      if ($needsClearing) {
        $index->clear();
      }
      $this->updateSettings($index);
      $this->updateFieldMapping($index);
      if (!$needsClearing) {
        $index->reindex();
      }
    }
  }

  /**
   * Updates the field mappings for an index.
   *
   * @param \Drupal\search_api\IndexInterface $index
   *   The index.
   *
   * @throws \Drupal\search_api\SearchApiException
   *   Thrown when an underlying OpenSearch error occurs.
   */
  public function updateFieldMapping(IndexInterface $index): void {
    $indexId = $this->getIndexId($index);
    $this->updateFieldMappingById($index, $indexId);
  }

  /**
   * Updates the field mappings for an index.
   *
   * @param \Drupal\search_api\IndexInterface $index
   *   The index.
   * @param string $indexId
   *   The index ID.
   *
   * @throws \Drupal\search_api\SearchApiException
   *   Thrown when an underlying OpenSearch error occurs.
   */
  private function updateFieldMappingById(IndexInterface $index, string $indexId): void {
    try {
      $params = $this->fieldParamsBuilder->mapFieldParams($indexId, $index);
      $this->client->indices()->putMapping($params);
    }
    catch (OpenSearchExceptionInterface | ClientExceptionInterface $e) {
      throw new SearchApiException(sprintf('An error occurred updating field mappings for index %s.', $indexId), 0, $e);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function clearIndex(IndexInterface $index, ?string $datasource_id = NULL): void {
    $this->removeIndex($index);
    $this->addIndex($index);
  }

  /**
   * {@inheritdoc}
   */
  public function indexExists(IndexInterface $index): bool {
    if ($this->isBlueGreenActive) {
      $blueIndexId = $this->getIndexId($index) . '_blue';
      $greenIndexId = $this->getIndexId($index) . '_green';

      // Make sure alias exists as well.
      $aliasExists = $this->client->indices()->existsAlias(['name' => $this->getIndexId($index)]);
      if ($this->indexExistsById($blueIndexId) && $this->indexExistsById($greenIndexId) && !$aliasExists) {
        $this->createAlias($index);
      }

      return $this->indexExistsById($blueIndexId) && $this->indexExistsById($greenIndexId) && $aliasExists;
    }

    $indexId = $this->getIndexId($index);
    return $this->indexExistsById($indexId);
  }

  /**
   * Checks if an index exists by its ID.
   *
   * @param string $indexId
   *   The index ID.
   *
   * @return bool
   *   TRUE if the index exists, FALSE otherwise.
   */
  public function indexExistsById(string $indexId): bool {
    try {
      return $this->client->indices()->exists([
        'index' => $indexId,
      ]);
    }
    catch (OpenSearchExceptionInterface | ClientExceptionInterface $e) {
      throw new SearchApiException(sprintf('An error occurred checking if the index %s exists.', $indexId), 0, $e);
    }
  }

  /**
   * Gets the index ID.
   *
   * @param \Drupal\search_api\IndexInterface $index
   *   The index.
   *
   * @return string
   *   The index ID.
   */
  public function getIndexId(IndexInterface $index) {
    return $this->settings['prefix'] . $index->id();
  }

  /**
   * {@inheritdoc}
   *
   * Make sure that the client does not get serialized.
   */
  public function __sleep() {
    $vars = $this->traitSleep();
    unset($vars[array_search('client', $vars)]);
    return $vars;
  }

  /**
   * Updates index settings.
   *
   * @param \Drupal\search_api\IndexInterface $index_param
   *   Index.
   */
  public function updateSettings(IndexInterface $index_param): void {
    $indexId = $this->getIndexId($index_param);
    $this->updateSettingsById($index_param, $indexId);
  }

  /**
   * Updates index settings using IndexId.
   *
   * @param \Drupal\search_api\IndexInterface $index_param
   *   Index.
   * @param string $indexId
   *   Index ID.
   */
  public function updateSettingsById(IndexInterface $index_param, string $indexId): void {
    $params = $this->fieldParamsBuilder->mapFieldParams($indexId, $index_param);
    $analyzers = array_reduce($params['body']['properties'], function (array $carry, array $field_definition) {
      if (isset($field_definition['analyzer'])) {
        $carry[$field_definition['analyzer']] = $field_definition['analyzer_settings'] ?? [];
      }
      return $carry;
    }, []);
    $settings = [];
    foreach ($analyzers as $analyzer_id => $configuration) {
      $analyser = $this->analyserManager->createInstance($analyzer_id, $configuration);
      assert($analyser instanceof AnalyserInterface);
      $settings = NestedArray::mergeDeep($settings, $analyser->getSettings());
    }

    $backendConfig = $index_param->getServerInstance()->getBackendConfig();

    $settings['max_ngram_diff'] = $backendConfig['advanced']['max_ngram_diff'] ?? 1;

    $event = new AlterSettingsEvent($settings, $backendConfig);
    $this->eventDispatcher->dispatch($event);
    $settings = $event->getSettings();

    if (!$settings) {
      // Nothing to push.
      return;
    }

    try {
      $index_param = [
        'index' => $indexId,
      ];
      $this->client->indices()->close($index_param);
      $this->client->indices()->putSettings($index_param + [
        'body' => $settings,
      ]);
    }
    catch (OpenSearchExceptionInterface | ClientExceptionInterface $e) {
      throw new SearchApiException(sprintf('An error occurred updating settings for index %s.', $indexId), 0, $e);
    }
    finally {
      $this->client->indices()->open($index_param);
    }
  }

  /**
   * Determine whether the index needs clearing.
   *
   * OpenSearch does not allow changing existing field
   * mappings with data but does allow adding new fields.
   * OpenSearch has dynamic mappings which means it will automatically
   * add types to fields based on the indexed data if no mapping
   * is explicitly provided. It will also override the mapping
   * if it is wrong, e.g. if you provide a string type but
   * the indexed data for the field is a float it will override the
   * mapping. In order to make sure the index is not cleared for minor
   * changes It's important to make sure the types for fields are correct
   * and that any custom fields are explicitly mapped.
   */
  private function indexNeedsClearing(IndexInterface $index): bool {
    $indexId = $this->getIndexId($index);
    if ($this->isBlueGreenActive) {
      $indexId = $this->getActiveIndexId($index);
    }

    try {
      $openSearchMapping = $this->client->indices()->getMapping([
        'index' => $indexId,
      ]);
    }
    catch (OpenSearchExceptionInterface | ClientExceptionInterface) {
      // If we can't get mappings for some reason, then return early.
      return TRUE;
    }
    $drupalMapping = $this->fieldParamsBuilder->mapFieldParams($indexId, $index);

    // If mappings have yet to be set no need to clear.
    if (!isset($openSearchMapping[$indexId]['mappings']['properties'])) {
      return FALSE;
    }
    // Recursively check for differences in the mappings between the
    // $openSearchMapping and $drupalMapping arrays. Before comparing,
    // convert $drupalMapping to a json format returned as an
    // associative array, so it is in the same format as the openSearchMapping.
    // For example the putMappings method on the OS client expects an empty
    // object but getMapping returns an empty array. Ensure float values are
    // preserved as json_encode doesn't preserve them by default.
    return $this->mappingsHaveDifferences(
      $openSearchMapping[$indexId]['mappings']['properties'],
      json_decode(
        json_encode($drupalMapping['body']['properties'], JSON_PRESERVE_ZERO_FRACTION),
        TRUE
      )
    );
  }

  /**
   * Recursively diff an associative array to find differences.
   *
   * If any difference is found bail early.
   */
  private function mappingsHaveDifferences(array $array1, array $array2): bool {
    foreach ($array1 as $key => $value) {
      if (is_array($value)) {
        if (!isset($array2[$key]) || !is_array($array2[$key])) {
          return TRUE;
        }
        else {
          $newDiff = $this->mappingsHaveDifferences($value, $array2[$key]);
          if (!empty($newDiff)) {
            return TRUE;
          }
        }
      }
      elseif (!array_key_exists($key, $array2) || $array2[$key] !== $value) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Get active index.
   */
  public function getActiveIndexId(IndexInterface $index): ?string {
    if (!$this->isBlueGreenActive) {
      return $index->id();
    }

    $activeIndex = $this->state->get('search_api_opensearch_active_index_' . $index->id(), $index->id() . '_blue');
    return $activeIndex;
  }

  /**
   * Get inactive index.
   */
  public function getInactiveIndexId(IndexInterface $index): ?string {
    if (!$this->isBlueGreenActive) {
      return NULL;
    }

    $activeIndex = $this->state->get('search_api_opensearch_active_index_' . $index->id(), $index->id() . '_blue');
    $inactiveIndex = $activeIndex === $index->id() . '_blue' ? $index->id() . '_green' : $index->id() . '_blue';
    return $inactiveIndex;
  }

  /**
   * Set active index.
   */
  public function setActiveIndex(IndexInterface $index, string $activeIndex): void {
    if (!$this->isBlueGreenActive) {
      return;
    }

    $this->state->set('search_api_opensearch_active_index_' . $index->id(), $activeIndex);
  }

  /**
   * Check if index is dirty.
   */
  public function isIndexDirty(IndexInterface $index): bool {
    if (!$this->isBlueGreenActive) {
      return FALSE;
    }

    return $this->state->get('search_api_opensearch_dirty_index_' . $index->id(), FALSE);
  }

  /**
   * Mark index as dirty.
   */
  public function markIndexAsDirty(IndexInterface $index): void {
    if (!$this->isBlueGreenActive) {
      return;
    }

    $this->state->set('search_api_opensearch_dirty_index_' . $index->id(), TRUE);
  }

  /**
   * Mark index as clean.
   */
  public function markIndexAsClean(IndexInterface $index): void {
    if (!$this->isBlueGreenActive) {
      return;
    }

    $this->state->set('search_api_opensearch_dirty_index_' . $index->id(), FALSE);
  }

  /**
   * Swap index alias to point to the other index in blue-green setup.
   */
  private function swapAlias(IndexInterface $index): void {
    if (!$this->isBlueGreenActive) {
      return;
    }

    $indexId = $this->getIndexId($index);
    $inactiveIndex = $this->getInactiveIndexId($index);

    try {
      $this->client->indices()->updateAliases([
        'body' => [
          'actions' => [
            ['remove' => ['index' => '*', 'alias' => $indexId]],
            ['add' => ['index' => $inactiveIndex, 'alias' => $indexId]],
          ],
        ],
      ]);

      $this->setActiveIndex($index, $inactiveIndex);
    }
    catch (OpenSearchExceptionInterface | ClientExceptionInterface $e) {
      throw new SearchApiException(sprintf('An error occurred swapping alias for index %s.', $index->id()), 0, $e);
    }
  }

  /**
   * Get blue green indexes for an index.
   */
  public function getBlueGreenIndexIds(IndexInterface $index): array {
    if (!$this->isBlueGreenActive) {
      return [
        $this->getIndexId($index),
      ];
    }

    return [
      $this->getActiveIndexId($index),
      $this->getInactiveIndexId($index),
    ];
  }

  /**
   * Check if Drupal reindex is complete and swap if ready.
   *
   * @param \Drupal\search_api\IndexInterface $index
   *   The index.
   * @param int $items_count
   *   The number of items processed.
   */
  protected function checkForSwap(IndexInterface $index, int $items_count = 0): void {
    if (!$this->isBlueGreenActive) {
      return;
    }

    if (!$this->isIndexDirty($index)) {
      return;
    }

    try {
      // Check if there are still items to index in the tracker.
      $remaining = $index->getTrackerInstance()->getRemainingItemsCount();

      // If no items remaining to index, we're done. Swap!
      if ($remaining - $items_count <= 0) {
        $this->swapAlias($index);
        $this->markIndexAsClean($index);
      }
    }
    catch (\Exception $e) {
      $this->logger->error('Error checking Drupal reindex completion: @message', [
        '@message' => $e->getMessage(),
      ]);
    }
  }

}
