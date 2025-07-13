<?php

declare(strict_types=1);

namespace Drupal\Tests\search_api_opensearch\Unit\SearchAPI\Query;

use Drupal\Tests\UnitTestCase;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Item\Field;
use Drupal\search_api\Item\Item;
use Drupal\search_api\Query\QueryInterface;
use Drupal\search_api\Query\ResultSet;
use Drupal\search_api\Utility\FieldsHelperInterface;
use Drupal\search_api_opensearch\SearchAPI\Query\FacetResultParser;
use Drupal\search_api_opensearch\SearchAPI\Query\QueryResultParser;
use Drupal\search_api_opensearch\SearchAPI\Query\SpellCheckResultParser;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

/**
 * Tests the query result parser.
 *
 * @coversDefaultClass \Drupal\search_api_opensearch\SearchAPI\Query\QueryResultParser
 * @group search_api_opensearch
 */
class QueryResultParserTest extends UnitTestCase {

  use ProphecyTrait;

  /**
   * @covers ::parseResult
   */
  public function testParseResult() {

    $indexId = "index_" . $this->randomMachineName();
    $index = $this->prophesize(IndexInterface::class);
    $index->id()->willReturn($indexId);

    $item1Id = "item_" . $this->randomMachineName();
    $item1 = new Item($index->reveal(), $item1Id);

    $item2Id = "item_" . $this->randomMachineName();
    $item2 = new Item($index->reveal(), $item2Id);

    $field1Id = "field_" . $this->randomMachineName();
    $field1 = (new Field($index->reveal(), $field1Id))
      ->setType("string")
      ->setValues(["foo"])
      ->setDatasourceId('entity');

    $field2Id = "field_" . $this->randomMachineName();
    $field2 = (new Field($index->reveal(), $field2Id))
      ->setType("string")
      ->setValues(["bar"])
      ->setDatasourceId('entity');

    $fieldsHelper = $this->prophesize(FieldsHelperInterface::class);
    $fieldsHelper->createItem(Argument::any(), Argument::any())
      ->willReturn($item1, $item2);
    $fieldsHelper->createField(Argument::any(), Argument::any(), Argument::cetera())
      ->willReturn($field1, $field2);

    $query = $this->prophesize(QueryInterface::class);
    $results = new ResultSet($query->reveal());

    $query->getIndex()->willReturn($index->reveal());
    $query->getResults()->willReturn($results);
    $query->getOption('search_api_location')->willReturn(NULL);

    $response = [
      "hits" => [
        "total" => [
          "value" => 2,
        ],
        "hits" => [
          [
            "_id" => $item1Id,
            "_score" => 1.333,
            "_source" => [$field1Id => "foo"],
          ],
          [
            "_id" => $item2Id,
            "_score" => 1.0,
            "_source" => [$field2Id => "bar"],
          ],
        ],
      ],
    ];

    $facetResultParser = $this->prophesize(FacetResultParser::class);
    $spellCheckResultParser = $this->prophesize(SpellCheckResultParser::class);

    $parser = new QueryResultParser($fieldsHelper->reveal(), $facetResultParser->reveal(), $spellCheckResultParser->reveal());

    $results = $parser->parseResult($query->reveal(), $response);

    $this->assertNotNull($results);
    $this->assertEquals($response, $results->getExtraData("opensearch_response"));
    $this->assertEquals(2, $results->getResultCount());

    $items = $results->getResultItems();
    $this->assertCount(2, $items);

    $foundItem1 = $items[$item1Id];
    $foundFields1 = $foundItem1->getFields(FALSE);
    $this->assertCount(1, $foundFields1);

    $this->assertNotNull($foundFields1[$field1Id]);

    $foundField1 = $foundFields1[$field1Id];
    $values1 = $foundField1->getValues();
    $this->assertCount(1, $values1);
    $this->assertEquals("foo", $values1[0]);

  }

  /**
   * Tests distance results for location fields.
   *
   * @covers ::parseResult
   */
  public function testParseDistanceResult() {

    $searchLat = 51.4932339;
    $searchLon = -0.223546;
    $searchRadius = 1000;

    $result1Lat = 51.4932339;
    $result1Lon = -0.223546;
    $result1Distance = 0.0;

    $result2Lat = 51.493248;
    $result2Lon = -0.226283;
    $result2Distance = 189.48811865749786;

    $indexId = "index_" . $this->randomMachineName();
    $index = $this->prophesize(IndexInterface::class);
    $index->id()->willReturn($indexId);

    $item1Id = "item_" . $this->randomMachineName();
    $item1 = new Item($index->reveal(), $item1Id);
    $item2Id = "item_" . $this->randomMachineName();
    $item2 = new Item($index->reveal(), $item2Id);

    $fieldId = "field_location";
    $field1 = (new Field($index->reveal(), $fieldId))
      ->setType("location")
      ->setValues(["{$result1Lat},{$result1Lon}"])
      ->setDatasourceId('entity');
    $field2 = (new Field($index->reveal(), $fieldId))
      ->setType("location")
      ->setValues(["{$result2Lat},{$result2Lon}"])
      ->setDatasourceId('entity');

    $fieldsHelper = $this->prophesize(FieldsHelperInterface::class);
    $fieldsHelper->createItem(Argument::any(), Argument::any())
      ->willReturn($item1, $item2);
    $fieldsHelper->createField(Argument::any(), Argument::any(), Argument::cetera())
      ->willReturn($field1, $field2);

    $query = $this->prophesize(QueryInterface::class);
    $results = new ResultSet($query->reveal());

    $query->getIndex()->willReturn($index->reveal());
    $query->getResults()->willReturn($results);
    $query->getOption('search_api_location')->willReturn([
      [
        'field' => 'field_location',
        'lat' => $searchLat,
        'lon' => $searchLon,
        'radius' => $searchRadius,
      ],
    ]);

    $response = [
      "hits" => [
        "total" => [
          "value" => 1,
        ],
        "hits" => [
          [
            "_id" => $item1Id,
            "_score" => 1.0,
            "_source" => [
              'field_location' => [
                "{$result1Lat},{$result1Lon}",
              ],
            ],
            "fields" => [
              'field_location__distance' => [
                $result1Distance,
              ],
            ],
          ],
          [
            "_id" => $item2Id,
            "_score" => 0.9,
            "_source" => [
              'field_location' => [
                "{$result2Lat},{$result2Lon}",
              ],
            ],
            "fields" => [
              'field_location__distance' => [
                $result2Distance,
              ],
            ],
          ],
        ],
      ],
    ];

    $facetResultParser = $this->prophesize(FacetResultParser::class);
    $spellCheckResultParser = $this->prophesize(SpellCheckResultParser::class);

    $parser = new QueryResultParser($fieldsHelper->reveal(), $facetResultParser->reveal(), $spellCheckResultParser->reveal());

    $resultItems = $parser->parseResult($query->reveal(), $response)->getResultItems();
    $this->assertCount(2, $resultItems);

    $item1Fields = $resultItems[$item1Id]->getFields(FALSE);
    $item2Fields = $resultItems[$item2Id]->getFields(FALSE);

    $this->assertArrayHasKey('field_location', $item1Fields);
    $this->assertArrayHasKey('field_location__distance', $item1Fields);
    $this->assertArrayHasKey('field_location', $item2Fields);
    $this->assertArrayHasKey('field_location__distance', $item2Fields);

    $this->assertSame($item1Fields['field_location']->getValues(), ["{$result1Lat},{$result1Lon}"]);
    $this->assertSame($item1Fields['field_location__distance']->getValues(), [$result1Distance]);
    $this->assertSame($item2Fields['field_location']->getValues(), ["{$result2Lat},{$result2Lon}"]);
    $this->assertSame($item2Fields['field_location__distance']->getValues(), [$result2Distance]);
  }

}
