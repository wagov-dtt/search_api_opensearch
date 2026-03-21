<?php

declare(strict_types=1);

namespace Drupal\Tests\search_api_opensearch\Unit\SearchAPI\Query;

use Drupal\search_api_opensearch\Event\SearchStringEvent;
use Drupal\search_api_opensearch\Event\SearchStringTermEvent;
use Drupal\search_api_opensearch\SearchAPI\Lucene\QueryFactory;
use Drupal\search_api_opensearch\SearchAPI\Lucene\TermQueryFactory;
use Drupal\Tests\UnitTestCase;
use Drupal\search_api\Entity\Server;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Item\Field;
use Drupal\search_api\Query\QueryInterface;
use Drupal\search_api_opensearch\Plugin\search_api\backend\OpenSearchBackend;
use Drupal\search_api_opensearch\SearchAPI\Query\SearchParamBuilder;
use MakinaCorpus\Lucene\Query;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Tests the search param builder.
 *
 * @coversDefaultClass \Drupal\search_api_opensearch\SearchAPI\Query\SearchParamBuilder
 * @group search_api_opensearch
 */
class SearchParamBuilderTest extends UnitTestCase {

  use ProphecyTrait;

  /**
   * @covers ::buildSearchParams
   */
  public function testBuildSearchParams() {

    $backend = $this->prophesize(OpenSearchBackend::class);
    $backend->getFuzziness()
      ->willReturn('auto');

    $server = $this->prophesize(Server::class);
    $server->getBackend()
      ->willReturn($backend->reveal());

    $indexId = "foo";
    $index = $this->prophesize(IndexInterface::class);
    $index->id()
      ->willReturn($indexId);
    $index->getProcessors()
      ->willReturn([]);
    $index->getFulltextFields()
      ->willReturn(['foo', 'bar', 'baz']);
    $index->getServerInstance()
      ->willReturn($server->reveal());

    $eventDispatcher = $this->prophesize(EventDispatcherInterface::class);
    $eventDispatcher->dispatch(Argument::type(SearchStringEvent::class))
      ->shouldBeCalled()
      ->willReturnArgument();
    $eventDispatcher->dispatch(Argument::type(SearchStringTermEvent::class))
      ->shouldBeCalled()
      ->willReturnArgument();

    $queryFactory = new QueryFactory();
    $termQueryFactory = new TermQueryFactory();
    $builder = new SearchParamBuilder(
      $eventDispatcher->reveal(),
      $queryFactory,
      $termQueryFactory,
    );

    $query = $this->createMock(QueryInterface::class);
    $query->expects($this->once())
      ->method('getIndex')
      ->willReturn($index->reveal());
    $query->expects($this->once())
      ->method('getKeys')
      ->willReturn(['bar']);
    $query->expects($this->once())
      ->method('getFulltextFields')
      ->willReturn(['foo']);

    $field1 = $this->prophesize(Field::class);
    $field1->getFieldIdentifier()
      ->willReturn('foo');
    $field1->getBoost()
      ->willReturn(NULL);

    $indexFields = ['foo' => $field1->reveal()];

    $settings = ['fuzziness' => 'auto'];
    $searchParams = $builder->buildSearchParams($query, $indexFields, $settings);

    $expected = [
      'query_string' => [
        'query' => 'bar~',
        'fields' => ['foo^'],
      ],
    ];

    $this->assertEquals($expected, $searchParams);

  }

  /**
   * @covers ::buildSearchString
   * @dataProvider buildSearchStringDataProvider
   */
  public function testBuildSearchString($keys, $fuzziness, $expected) {

    $eventDispatcher = $this->prophesize(EventDispatcherInterface::class);
    $eventDispatcher->dispatch(Argument::type(SearchStringEvent::class))
      ->shouldBeCalled()
      ->willReturnArgument();
    $eventDispatcher->dispatch(Argument::type(SearchStringTermEvent::class))
      ->shouldBeCalled()
      ->willReturnArgument();

    $queryFactory = new QueryFactory();
    $termQueryFactory = new TermQueryFactory();
    $searchStringBuilder = new SearchParamBuilder(
      $eventDispatcher->reveal(),
      $queryFactory,
      $termQueryFactory,
    );

    $output = $searchStringBuilder->buildSearchString($keys, $fuzziness);
    $this->assertEquals($expected, (string) $output);
  }

  /**
   * PHPUnit data provider for tests.
   *
   * @return array
   *   The data.
   */
  public static function buildSearchStringDataProvider(): array {
    // @codingStandardsIgnoreStart
    return [
      'normal keywords' => [
        'keys' => [
          'foo',
          'bar',
          '#conjunction' => Query::OP_AND,
        ],
        "fuzziness" => "auto",
        'expected' => '(foo~ AND bar~)',
      ],
      'quoted phrase' => [
        'keys' => [
          'cogito ergo sum',
        ],
        "fuzziness" => "auto",
        'expected' => '"cogito ergo sum"~',
      ],
      'single-word quotes' => [
        'keys' => [
          'foo',
        ],
        "fuzziness" => "auto",
        'expected' => 'foo~',
      ],
      'negated keyword' => [
        'keys' => [
          [
            '#negation' => TRUE,
            'foo',
          ],
        ],
        "fuzziness" => NULL,
        'expected' => '-foo',
      ],
      'negated phrase' => [
        'keys' => [
          [
            '#negation' => TRUE,
            'cogito ergo sum',
          ],
        ],
        "fuzziness" => NULL,
        'expected' => '-"cogito ergo sum"',
      ],
      'keywords with stand-alone dash' => [
        'keys' => [
          'foo - bar',
        ],
        "fuzziness" => NULL,
        'expected' => '"foo \- bar"',
      ],
      'really complicated search' => [
        'keys' => [
          '#conjunction' => Query::OP_AND,
          'pos',
          [
            '#negation' => TRUE,
            'neg',
          ],
          'quoted pos with -minus',
          [
            '#negation' => TRUE,
            'quoted neg',
          ],
        ],
        "fuzziness" => NULL,
        'expected' => '(pos AND -neg AND "quoted pos with \-minus" AND -"quoted neg")',
      ],
      'multi-byte space' => [
        'keys' => [
          '#conjunction' => Query::OP_AND,
          '神奈川県',
          '連携',
        ],
        "fuzziness" => NULL,
        'expected' => '(神奈川県 AND 連携)',
      ],
      'nested search' => [
        'keys' => [
          '#conjunction' => Query::OP_AND,
          'foo',
          'whizbang' => [
            'keys' => [
              'whiz',
              [
                'bang',
                '#negation' => TRUE,
              ],
            ],
          ],
        ],
        "fuzziness" => NULL,
        'expected' => '(foo AND (whiz OR -bang))',
      ],
    ];
    // @codingStandardsIgnoreEnd
  }

  /**
   * @covers ::buildSearchString
   */
  public function testBuildSearchStringEvents() {
    $eventDispatcher = $this->prophesize(EventDispatcherInterface::class);

    $keys = [
      0 => 'foo',
      1 => 'bar',
      '#conjunction' => Query::OP_AND,
    ];

    // Simulate an event subscriber altering the conjunction.
    $eventDispatcher->dispatch(Argument::type(SearchStringEvent::class))
      ->shouldBeCalled()
      ->will(function ($args) {
        /** @var \Drupal\search_api_opensearch\Event\SearchStringEvent $event */
        $event = $args[0];
        $eventKeys = $event->getKeys();
        $eventKeys['#conjunction'] = Query::OP_OR;
        $event->setKeys($eventKeys);
        return $event;
      });

    // Simulate an event subscriber overriding the fuzziness for one term.
    $eventDispatcher->dispatch(Argument::type(SearchStringTermEvent::class))
      ->shouldBeCalled()
      ->will(function ($args) {
        /** @var \Drupal\search_api_opensearch\Event\SearchStringTermEvent $event */
        $event = $args[0];
        $key = $event->getKey();
        if ($key === 'foo') {
          $event->getTermQuery()->setFuzzyness('2');
        }
        return $event;
      });

    $queryFactory = new QueryFactory();
    $termQueryFactory = new TermQueryFactory();
    $searchStringBuilder = new SearchParamBuilder(
      $eventDispatcher->reveal(),
      $queryFactory,
      $termQueryFactory,
    );

    $output = $searchStringBuilder->buildSearchString($keys);
    $this->assertEquals('(foo~2 OR bar~)', (string) $output);
  }

}
