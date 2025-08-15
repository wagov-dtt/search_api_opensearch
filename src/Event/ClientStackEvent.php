<?php

namespace Drupal\search_api_opensearch\Event;

use GuzzleHttp\HandlerStack;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Provides a class for events that alter client stack configuration.
 */
class ClientStackEvent extends Event {

  public function __construct(
    protected readonly HandlerStack $handlerStack,
    protected array $config = [],
  ) {
  }

  /**
   * Gets the client configuration.
   *
   * @return array<string, mixed>
   *   The client configuration.
   */
  public function getConfig(): array {
    return $this->config;
  }

  /**
   * Gets the Guzzle handler stack.
   *
   * @return \GuzzleHttp\HandlerStack
   *   The Guzzle handler stack.
   */
  public function getStack(): HandlerStack {
    return $this->handlerStack;
  }

}
