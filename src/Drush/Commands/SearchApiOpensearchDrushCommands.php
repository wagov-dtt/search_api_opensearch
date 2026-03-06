<?php

namespace Drupal\search_api_opensearch\Drush\Commands;

use Drupal\search_api\Entity\Server;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for Search API OpenSearch.
 */
final class SearchApiOpensearchDrushCommands extends DrushCommands {

  /**
   * Converts a search server to blue-green indexing.
   *
   * @param string $serverId
   *   The machine name of a server.
   *
   * @throws \Drupal\search_api\ConsoleException
   *   Thrown if the server couldn't be loaded.
   * @throws \Drupal\Core\Entity\EntityStorageException
   *   Thrown if an internal error occurred when saving the server.
   *
   * @command search-api-opensearch:server-blue-green
   *
   * @usage drush search-api-opensearch:server-blue-green my_server
   *   Convert the opensearch search server to blue-green indexing.
   */
  #[CLI\Command(name: 'search-api-opensearch:server-blue-green')]
  #[CLI\Help(description: 'Converts an opensearch search server to blue-green indexing.')]
  #[CLI\Argument(name: 'serverId', description: 'The ID of the search server')]
  #[CLI\Usage(name: 'drush search-api-opensearch:server-blue-green my_server', description: 'Convert the my_server search server to blue-green indexing.')]
  public function serverToBlueGreen(string $serverId): void {
    if (empty($serverId)) {
      $this->logger->error('No search server ID provided.');
      return;
    }

    $server = Server::load($serverId);
    if (!$server) {
      $this->logger->error(strtr('Search server with ID %id not found.', ['%id' => $serverId]));
      return;
    }

    $backendId = $server->getBackendId();
    if ($backendId !== 'opensearch') {
      $this->logger->error(strtr('Search server with ID %id is not an OpenSearch server.', ['%id' => $serverId]));
      return;
    }

    $config = $server->getBackendConfig();
    if (isset($config['advanced']['blue_green']) && !empty($config['advanced']['blue_green'])) {
      $this->logger->error(strtr('Search server with ID %id is already configured for blue-green indexing.', ['%id' => $serverId]));
      return;
    }

    $backend = $server->getBackend();
    /** @var \OpenSearch\Client $rawClient */
    $rawClient = $backend->getClient();

    // Loop all indexes and convert them.
    foreach ($server->getIndexes() as $index) {
      $indexId = $index->id();

      $settings = $rawClient->indices()->getSettings(['index' => $indexId])[$indexId]['settings']['index'];
      $mappings = $rawClient->indices()->getMapping(['index' => $indexId])[$indexId]['mappings'];

      // Remove auto generated properties.
      unset($settings['provided_name']);
      unset($settings['uuid']);
      unset($settings['version']);

      $rawClient->indices()->create([
        'index' => $indexId . '_blue',
        'body' => [
          'settings' => $settings,
          'mappings' => $mappings,
        ],
      ]);

      $rawClient->indices()->create([
        'index' => $indexId . '_green',
        'body' => [
          'settings' => $settings,
          'mappings' => $mappings,
        ],
      ]);

      // Re-index to blue.
      $rawClient->reindex([
        'body' => [
          'source' => ['index' => $indexId],
          'dest' => ['index' => $indexId . '_blue'],
        ],
      ]);

      // Delete the old index.
      $rawClient->indices()->delete(['index' => $indexId]);

      // Create an alias pointing to the blue index.
      $rawClient->indices()->updateAliases([
        'body' => [
          'actions' => [
            [
              'add' => [
                'index' => $indexId . '_blue',
                'alias' => $indexId,
              ],
            ],
          ],
        ],
      ]);

      $this->logger->info(strtr('Index with ID %id has been converted to blue-green indexing.', ['%id' => $index->id()]));
    }

    // Enable blue-green indexing.
    $config = $server->getBackendConfig();
    $config['advanced']['blue_green'] = TRUE;
    $server->setBackendConfig($config);
    $server->save();

    $this->logger->info(strtr('Search server with ID %id has been converted to blue-green indexing.', ['%id' => $serverId]));
  }

}
