<?php

namespace Drupal\search_api_opensearch\Plugin\search_api\datasource;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\PluginFormInterface;
use Drupal\Core\TypedData\ComplexDataInterface;
use Drupal\search_api\Utility\Utility;
use Drupal\search_api_opensearch\OpenSearchFieldManagerInterface;
use Drupal\search_api_opensearch\TypedData\OpenSearchDocumentDefinitionInterface;
use Drupal\search_api\Datasource\DatasourcePluginBase;
use Drupal\search_api\LoggerTrait;
use Drupal\search_api\Plugin\PluginFormTrait;
use Drupal\search_api\SearchApiException;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Represents a datasource which exposes external OpenSearch Documents.
 *
 * @SearchApiDatasource(
 *   id = "opensearch_document",
 *   label = @Translation("OpenSearch Document"),
 *   description = @Translation("Search through external OpenSearch content. (Only works if this index is attached to a OpenSearch-based server.)"),
 * )
 */
class OpenSearchDocument extends DatasourcePluginBase implements PluginFormInterface {

  use PluginFormTrait;
  use LoggerTrait;

  /**
   * @var \Drupal\search_api_opensearch\OpenSearchFieldManagerInterface
   *
   * The OpenSearch field manager.
   */
  protected $fieldManager;

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $plugin = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $index = $configuration['#index'];
    $plugin->setFieldManager($container->get('search_api_opensearch.field_manager'), $index);

    return $plugin;
  }

  /**
   * Sets the open search connector field manager.
   *
   * @param \Drupal\search_api_opensearch\OpenSearchFieldManagerInterface $field_manager
   *   The open search connector field manager.
   *
   * @return $this
   */
  public function setFieldManager(OpenSearchFieldManagerInterface $field_manager, $index) {
    $this->index = $index;
    $this->fieldManager = $field_manager;

    return $this;
  }

  /**
   * Retrieves the open search connector field manager.
   *
   * @return \Drupal\search_api_opensearch\OpenSearchFieldManagerInterface|mixed
   *   The open search connector field manager.
   */
  public function getFieldManager() {
    if (!$this->fieldManager) {
      $this->fieldManager = \Drupal::service('search_api_opensearch.field_manager');
    }

    return $this->fieldManager;
  }

  /**
   * Retrieves the OpenSearch cluster name.
   *
   * @return string
   *   The OpenSearch cluster name this backend connects to.
   */
  public function getClusterName() {
    return $this->index->getServerId();
  }

  /**
   * Retrieves the OpenSearch index name.
   *
   * @return string
   *   The OpenSearch index name this backend connects to.
   */
  public function getIndexName() {
    return !empty($this->configuration['real_opensesarchcloud_index_id']) ? $this->configuration['real_opensesarchcloud_index_id'] : $this->index->id();
  }

  /**
   * {@inheritdoc}
   */
  public function getItemId(ComplexDataInterface $item) {
    return $item->get('_id')->getValue();
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    $config = parent::defaultConfiguration();
    $config['real_opensesarchcloud_index_id'] = '';
    $config['label_field'] = '';
    $config['url_field'] = '';
    $config['combined_id'] = FALSE;

    return $config;
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    // Get the available fields from the server (if a server has already been
    // set).
    $fields = [];
    foreach ($this->getPropertyDefinitions() as $name => $property) {
      $fields[$name] = $property->getLabel();
    }

    $form['advanced']['real_opensesarchcloud_index_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Real OpenSearch Index ID'),
      '#description' => $this->t('Enter the real index id for your instance.'),
      '#default_value' => $this->configuration['real_opensesarchcloud_index_id'],
    ];
    $form['advanced']['label_field'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label field'),
      '#description' => $this->t('Enter the name of the field from your OpenSearch schema that should be considered the label (if any).'),
      '#default_value' => $this->configuration['label_field'],
    ];
    $form['advanced']['url_field'] = [
      '#type' => 'textfield',
      '#title' => $this->t('URL field'),
      '#description' => $this->t('Enter the name of the field from your OpenSearch schema that should be considered the URL (if any).'),
      '#default_value' => $this->configuration['url_field'],
    ];

    // If there is already a valid server, we can transform the text fields into
    // select boxes.
    if (!empty($fields)) {
      foreach ($form['advanced'] as $key => &$field) {
        if ($key === 'real_opensesarchcloud_index_id') {
          continue;
        }
        $field['#type'] = 'select';
        $field['#options'] = $fields;
        $field['#empty_option'] = $this->t('- None -');
      }
      $form['advanced']['label_field']['#description'] = $this->t('Select the OpenSearch index field that should be considered the label (if any).');
      $form['advanced']['url_field']['#description'] = $this->t("Select the OpenSearch index field that contains the document's URL (if any).");
    }
    $form['advanced']['combined_id'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('ID already contains datasource separator ("/")'),
      '#description' => $this->t('In case datasource uses index created by search_api module, the id already contains Drupal datasource separator. You need to enable this checkbox in this case.'),
      '#default_value' => $this->configuration['combined_id'],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    // We want the form fields displayed inside an "Advanced configuration"
    // fieldset, but we don't want them to be actually stored inside a nested
    // "advanced" key. (This could also be done via "#parents", but that's
    // pretty tricky to get right in a subform.)
    $values = &$form_state->getValues();
    $values += $values['advanced'];
    unset($values['advanced']);
  }

  /**
   * {@inheritdoc}
   */
  public function getPropertyDefinitions() {
    return $this->getFieldManager()->getFieldDefinitions($this->index, $this->getClusterName(), $this->getIndexName());
  }

  /**
   * {@inheritdoc}
   */
  public function loadMultiple(array $ids) {
    $documents = [];

    if ($this->configuration['combined_id']) {
      foreach ($ids as $key => $id) {
        $ids[$key] = Utility::createCombinedId($this->pluginId, $id);
      }
    }

    try {
      // Query the index for the OpenSearch documents.
      $results = $this->index->query()->addCondition('_id', $ids, 'IN')->range(0, count($ids))->execute()->getResultItems();

      $datatype_plugin = \Drupal::typedDataManager()->getDefinition(OpenSearchDocumentDefinitionInterface::DATA_TYPE_ID)['class'];
      foreach ($results as $result) {
        /** @var \Drupal\search_api_opensearch\Plugin\DataType\OpenSearchDocument $document */
        $document = $datatype_plugin::createFromItem($result);
        $result_key =  $this->configuration['combined_id'] ? Utility::splitCombinedId($result->getExtraData('opensearch_result')['_id'])[1] : $result->getExtraData('opensearch_result')['_id'];
        $documents[$result_key] = $document;

      }
    }

    catch (SearchApiException $e) {
      // Couldn't load items from server, return an empty array.
      $this->logException($e);
    }

    return $documents;
  }

}
