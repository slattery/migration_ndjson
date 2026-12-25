<?php

declare(strict_types=1);

namespace Drupal\Tests\migration_ndjson\Kernel;

use Drupal\migrate\Plugin\MigrationInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Tests what both parsers have in common.
 */
#[Group('migration_ndjson')]
#[RunTestsInSeparateProcesses]
class ParserTest extends NdjsonTestBase {

  /**
   * Tests reading and importing a valid file.
   */
  #[TestWith(['ndjson'])]
  #[TestWith(['ndjson_stream'])]
  public function testValidFile(string $parser): void {
    $urls = [$this->fixture('valid.ndjson')];
    $fields = [
      ['name' => 'id', 'selector' => 'id'],
      ['name' => 'name', 'selector' => 'name'],
      ['name' => 'missing', 'selector' => 'missing'],
    ];
    $rows = [
      ['id' => 1, 'name' => 'First Record', 'missing' => ''],
      ['id' => 2, 'name' => 'Second Record', 'missing' => ''],
      ['id' => 3, 'name' => 'Third Record', 'missing' => ''],
    ];
    $plugin = $this->createParser($parser, $urls, ['fields' => $fields]);
    $this->assertSame($rows, iterator_to_array($plugin, FALSE));
    // It can be read again, which Migrate does to count the records.
    $this->assertCount(3, $plugin);
    $this->assertSame($rows, iterator_to_array($plugin, FALSE));

    $this->assertSame([MigrationInterface::RESULT_COMPLETED, [1, 2, 3]], $this->import($parser, $urls));
    $this->assertSame([], $this->messages);
    $this->assertSame([], $this->loggedMessages());
  }

  /**
   * Tests the item selector.
   */
  #[TestWith(['ndjson'])]
  #[TestWith(['ndjson_stream'])]
  public function testItemSelector(string $parser): void {
    $urls = [$this->fixture('nested.ndjson')];
    $settings = [
      'fields' => [['name' => 'author', 'selector' => 'author']],
      'ids' => ['author' => ['type' => 'string']],
    ];
    $expected = [['author' => 'John'], ['author' => 'Jane'], ['author' => 'Bob']];
    foreach (['data', '/data', '/data/'] as $selector) {
      $this->assertSame($expected, $this->readRows($parser, $urls, ['item_selector' => $selector] + $settings));
    }

    $settings['fields'][0]['selector'] = 'data/author';
    foreach (['', '/'] as $selector) {
      $this->assertSame($expected, $this->readRows($parser, $urls, ['item_selector' => $selector] + $settings));
    }

    // Lines without the item, or with an empty one, are left out.
    $url = $this->writeFile('deep.ndjson', <<<'NDJSON'
      {"a": {"b": {"id": 1}}}
      {"a": {"c": 1}}
      {"a": 5}
      {"a": {"b": null}}
      {"a": {"b": ""}}
      {"a": {"b": {"id": 6}}}
      NDJSON);
    $this->assertSame([['id' => 1], ['id' => 6]], $this->readRows($parser, [$url], ['item_selector' => '/a/b']));
    $this->assertSame([], $this->loggedMessages());
  }

  /**
   * Tests blank lines, Windows line endings and empty records.
   */
  #[TestWith(['ndjson'])]
  #[TestWith(['ndjson_stream'])]
  public function testBlankLines(string $parser): void {
    $url = $this->writeFile('blank.ndjson', "\n{\"id\": 1}\r\n\r\n  \n {\"id\": 2} \n{}\nnull\n\n{\"id\": 3}");
    $this->assertSame([['id' => 1], ['id' => 2], ['id' => 3]], $this->readRows($parser, [$url]));
    $this->assertSame([], $this->loggedMessages());
  }

  /**
   * Tests several files, one of them empty.
   */
  #[TestWith(['ndjson'])]
  #[TestWith(['ndjson_stream'])]
  public function testSeveralFiles(string $parser): void {
    $urls = [
      $this->writeFile('one.ndjson', "{\"id\": 1}\n{\"id\": 2}\n"),
      $this->writeFile('empty.ndjson', ''),
      $this->writeFile('three.ndjson', "{\"id\": 3}\n"),
    ];
    $this->assertSame([['id' => 1], ['id' => 2], ['id' => 3]], $this->readRows($parser, $urls));
    $this->assertSame([], $this->readRows($parser, [$urls[1]]));
  }

  /**
   * Tests that malformed lines are skipped and logged without strict mode.
   */
  #[TestWith(['ndjson'])]
  #[TestWith(['ndjson_stream'])]
  public function testPermissiveMode(string $parser): void {
    $url = $this->fixture('invalid.ndjson');
    $this->assertSame(
      [MigrationInterface::RESULT_COMPLETED, [1, 3]],
      $this->import($parser, [$url], ['strict_mode' => FALSE]),
    );
    $this->assertSame([], $this->messages);
    $this->assertSame(["Skipped malformed NDJSON at line 2 in $url: Syntax error"], $this->loggedMessages());
  }

  /**
   * Tests that a line that isn't an object counts as malformed.
   *
   * The rest of the file used to be ignored, or there was a PHP error.
   */
  #[TestWith(['ndjson', ''])]
  #[TestWith(['ndjson', '/data'])]
  #[TestWith(['ndjson_stream', ''])]
  #[TestWith(['ndjson_stream', '/data'])]
  public function testLineWithoutObject(string $parser, string $selector): void {
    $url = $selector === ''
      ? $this->writeFile('number.ndjson', "{\"id\": 1}\n5\n{\"id\": 3}\n")
      : $this->writeFile('number.ndjson', "{\"data\": {\"id\": 1}}\n5\n{\"data\": {\"id\": 3}}\n{\"data\": \"text\"}\n");
    $this->assertSame(
      [['id' => 1], ['id' => 3]],
      $this->readRows($parser, [$url], ['item_selector' => $selector, 'strict_mode' => FALSE]),
    );
    $logged = $this->loggedMessages();
    $this->assertSame("Skipped malformed NDJSON at line 2 in $url: Not a JSON object", $logged[0]);
    $this->assertCount($selector === '' ? 1 : 2, $logged);

    [$result] = $this->import($parser, [$url], ['item_selector' => $selector]);
    $this->assertSame(MigrationInterface::RESULT_FAILED, $result);
    $this->assertStringContainsString("Malformed NDJSON at line 2 in $url: Not a JSON object", $this->messages[0]);
  }

  /**
   * Tests that messages name the right file if there are several.
   */
  #[TestWith(['ndjson'])]
  #[TestWith(['ndjson_stream'])]
  public function testMessageNamesFile(string $parser): void {
    $urls = [$this->fixture('valid.ndjson'), $this->fixture('invalid.ndjson')];
    $this->import($parser, $urls);
    $this->assertCount(1, $this->messages);
    $this->assertStringContainsString("Malformed NDJSON at line 2 in $urls[1]: Syntax error", $this->messages[0]);
  }

}
