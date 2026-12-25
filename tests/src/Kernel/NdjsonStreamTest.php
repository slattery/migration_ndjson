<?php

declare(strict_types=1);

namespace Drupal\Tests\migration_ndjson\Kernel;

use Drupal\migrate\MigrateException;
use Drupal\migrate\Plugin\MigrationInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Tests the parser that reads local files line by line.
 */
#[Group('migration_ndjson')]
#[RunTestsInSeparateProcesses]
class NdjsonStreamTest extends NdjsonTestBase {

  /**
   * Tests that the migration fails when it reaches a malformed line.
   *
   * Migrate reads one record ahead, so the record before the malformed line is
   * not imported either.
   */
  public function testStrictMode(): void {
    $url = $this->writeFile('late.ndjson', "{\"id\": 1}\n{\"id\": 2}\n{\"id\": 3}\n{oops\n{\"id\": 5}\n");
    $this->assertSame([MigrationInterface::RESULT_FAILED, [1, 2]], $this->import('ndjson_stream', [$url]));
    $this->assertCount(1, $this->messages);
    $this->assertStringContainsString("Malformed NDJSON at line 4 in $url: Syntax error", $this->messages[0]);
  }

  /**
   * Tests that memory use does not depend on the size of the file.
   */
  public function testMemory(): void {
    $line = json_encode(['id' => 1, 'text' => str_repeat('x', 1000)]) . "\n";
    $url = $this->writeFile('big.ndjson', str_repeat($line, 10000));
    $parser = $this->createParser('ndjson_stream', [$url]);
    unset($line);

    gc_collect_cycles();
    memory_reset_peak_usage();
    $before = memory_get_usage();
    $this->assertCount(10000, $parser);
    // The file is 10 MB.
    $this->assertLessThan(500000, memory_get_peak_usage() - $before);
  }

  /**
   * Tests that the migration fails if it can't open a source.
   */
  #[TestWith(['file:///no/such/file.ndjson', 'Could not open the NDJSON file file:///no/such/file.ndjson'])]
  #[TestWith(['/no/such/file.ndjson', 'Could not open the NDJSON file /no/such/file.ndjson'])]
  #[TestWith(['public://no/such/file.ndjson', 'Could not open the NDJSON file public://no/such/file.ndjson'])]
  #[TestWith(['/', 'Could not open the NDJSON file /'])]
  #[TestWith(['http://example.com/a.ndjson', 'can only read local files, not http://example.com/a.ndjson'])]
  #[TestWith(['private://a.ndjson', 'can only read local files, not private://a.ndjson'])]
  public function testUnavailableSource(string $url, string $message): void {
    // The private file system is not set up in this test.
    $urls = [$url, $this->fixture('valid.ndjson')];
    $this->assertSame([MigrationInterface::RESULT_FAILED, []], $this->import('ndjson_stream', $urls));
    $this->assertStringContainsString($message, $this->messages[0]);
  }

  /**
   * Tests the kinds of addresses that can be read.
   */
  public function testAddresses(): void {
    $path = substr($this->fixture('valid.ndjson'), 7);
    copy($path, 'public://valid.ndjson');
    foreach ([$path, "file://$path", 'public://valid.ndjson'] as $url) {
      $this->assertCount(3, $this->readRows('ndjson_stream', [$url]));
    }
  }

  /**
   * Tests that reading can start again halfway through, or after an error.
   */
  public function testReadAgain(): void {
    $parser = $this->createParser('ndjson_stream', [$this->fixture('invalid.ndjson')]);
    for ($i = 0; $i < 2; $i++) {
      $parser->rewind();
      $this->assertSame(['id' => 1], $parser->current());
      try {
        $parser->next();
        $this->fail('The malformed line was not reported.');
      }
      catch (MigrateException $e) {
        $this->assertStringContainsString('at line 2 in ', $e->getMessage());
      }
    }
  }

}
