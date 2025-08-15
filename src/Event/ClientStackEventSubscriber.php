<?php

namespace Drupal\search_api_opensearch\Event;

use GuzzleLogMiddleware\LogMiddleware;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
* Event subscriber to log all HTTP requests and responses.
*/
class ClientStackEventSubscriber implements EventSubscriberInterface {

  public function __construct(
    #[Autowire(service: 'logger.channel.search_api_opensearch_client')]
    protected LoggerInterface $logger,
  ) {
  }

  /**
   * Event handler for ClientStackEvent. Attaches debug-log middleware.
   *
   * @param \Drupal\search_api_opensearch\Event\ClientStackEvent $event
   *   The event which has invoked this callback.
   */
  public function onClientStack(ClientStackEvent $event): void {
    if (class_exists(LogMiddleware::class)) {
      $event->getStack()->push(new LogMiddleware($this->logger));
    }
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ClientStackEvent::class => ['onClientStack'],
    ];
  }
}
