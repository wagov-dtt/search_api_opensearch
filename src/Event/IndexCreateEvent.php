<?php

namespace Drupal\search_api_opensearch\Event;

use Drupal\search_api\IndexInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Event fired before an index is created.
 */
class IndexCreateEvent extends Event {

  /**
   * Constructor for IndexCreatedEvent.
   *
   * @param \Drupal\search_api\IndexInterface $index
   *   The index to be created.
   * @param array $params
   *   Params array.
   */
  public function __construct(private IndexInterface $index, private array $params) {}

  /**
   * Get the index.
   */
  public function getIndex(): IndexInterface {
    return $this->index;
  }

  /**
   * Get params.
   */
  public function getParams(): array {
    return $this->params;
  }

  /**
   * Set params.
   */
  public function setParams(array $params): void {
    $this->params = $params;
  }

}
