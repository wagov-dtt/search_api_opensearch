<?php

namespace Drupal\search_api_opensearch\Event;

use Drupal\Component\EventDispatcher\Event;
use Drupal\search_api\Item\FieldInterface;

/**
 * Event triggered when a field is mapped.
 */
class FieldMappingEvent extends Event {

  public function __construct(
    protected FieldInterface $field,
    protected array $param,
  ) {
  }

  /**
   * Gets the field.
   *
   * @return \Drupal\search_api\Item\FieldInterface
   *   The field.
   */
  public function getField(): FieldInterface {
    return $this->field;
  }

  /**
   * Gets the param.
   *
   * @return array
   *   The param.
   */
  public function getParam(): array {
    return $this->param;
  }

  /**
   * Sets the param.
   *
   * @param array $param
   *   The param.
   *
   * @return $this
   *   The current object.
   */
  public function setParam(array $param): FieldMappingEvent {
    $this->param = $param;
    return $this;
  }

}
