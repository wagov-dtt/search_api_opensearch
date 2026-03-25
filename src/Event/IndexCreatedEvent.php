<?php

namespace Drupal\search_api_opensearch\Event;

use Drupal\search_api\IndexInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Event fired after an index is created.
 */
class IndexCreatedEvent extends Event {

  public function __construct(
    protected IndexInterface $index,
  ) {}

  /**
   * Get the index.
   */
  public function getIndex(): IndexInterface {
    return $this->index;
  }

}
