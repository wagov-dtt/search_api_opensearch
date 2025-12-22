<?php

namespace Drupal\search_api_opensearch\Plugin\OpenSearch\Connector;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use GuzzleHttp\Exception\ClientException;
use OpenSearch\Client;
use OpenSearch\ClientFactoryInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a connector for an OpenSearch Cloud Endpoint.
 *
 * @OpenSearchConnector(
 *   id = "opensearch_cloud_endpoint",
 *   label = @Translation("Open Search Endpoint"),
 *   description = @Translation("Connect to Open Search Cloud with an Opensearch endpoint and API key."),
 * )
 */
class OpenSearchEndpointConnector extends BasicAuthConnector {

  /**
   * A logging channel to use when 'enable_debug_logging' is enabled.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface
   */
  protected LoggerChannelInterface $logger;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get(ClientFactoryInterface::class),
      $container->get(EventDispatcherInterface::class)
    );
    $instance->logger = $container->get('logger.channel.search_api_opensearch_client');

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return parent::defaultConfiguration() + [
      'real_opensearch_search_id' => '',
      'enable_debug_logging' => FALSE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildConfigurationForm($form, $form_state);

    $form['real_opensearch_search_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('OpenSearch id'),
      '#description' => $this->t("OpenSearch id for this endpoint."),
      '#default_value' => $this->configuration['real_opensearch_search_id'] ?? '',
    ];

    $form['enable_debug_logging'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable debugging mode: log OpenSearch network traffic'),
      '#description' => $this->t("This will write requests, responses, and response-time information to Drupal's log, which may help you diagnose problems with Drupal's connection to OpenSearch.<p><strong>Warning</strong>: This setting will result in poor performance and may log a user’s personally identifiable information. This setting is only intended for temporary use and should be disabled when you finish debugging. Logs written while this mode is active will remain in the log until you clear them or the logs are rotated.</p>"),
      '#default_value' => $this->configuration['enable_debug_logging'] ?? FALSE,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $this->configuration['real_opensearch_search_id'] = \trim($form_state->getValue('real_opensearch_search_id') ?? '');
    $this->configuration['enable_debug_logging'] = (bool) $form_state->getValue('enable_debug_logging');
    parent::submitConfigurationForm($form, $form_state);
  }

  /**
   * @param $index_name
   * @return array
   */
  public function getOpenSearchFields($index_name = NULL): array {
    try {
      // We cannot get $index_name from config because this is called during the save of the datasource. If index name
      // changes we can be searching for the old configured value vs what we want - the new value.
      $open_search_id = $index_name ?? $this->getConfiguration()['real_opensearch_search_id'];
      $client = $this->getClient();
      $indices = $client->indices();
      return $indices->getMapping(['index' => $open_search_id]);
    } catch (ClientException $e) {
      $this->logger->error($e->getMessage());
    }

    return [];
  }
}
