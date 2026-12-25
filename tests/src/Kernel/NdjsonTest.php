<?php

declare(strict_types=1);

namespace Drupal\Tests\migration_ndjson\Kernel;

use Drupal\migrate\Plugin\MigrationInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the parser that reads whole files.
 */
#[Group('migration_ndjson')]
#[RunTestsInSeparateProcesses]
class NdjsonTest extends NdjsonTestBase {

  /**
   * Tests that nothing is imported if a line is malformed.
   */
  public function testStrictMode(): void {
    $this->assertSame(
      [MigrationInterface::RESULT_FAILED, []],
      $this->import('ndjson', [$this->fixture('invalid.ndjson')]),
    );
    $this->assertCount(1, $this->messages);
    $this->assertStringContainsString('Malformed NDJSON at line 2 in ', $this->messages[0]);
  }

  /**
   * Tests that a missing file stops the migration.
   */
  public function testMissingFile(): void {
    $url = 'file://' . $this->directory . '/missing.ndjson';
    $this->assertSame([MigrationInterface::RESULT_FAILED, []], $this->import('ndjson', [$url]));
    $this->assertStringContainsString('could not retrieve data from ' . $url, $this->messages[0]);
  }

}
