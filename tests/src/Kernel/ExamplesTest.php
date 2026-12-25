<?php

declare(strict_types=1);

namespace Drupal\Tests\migration_ndjson\Kernel;

use Drupal\Component\Serialization\Yaml;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Tests the example migrations.
 */
#[Group('migration_ndjson')]
#[RunTestsInSeparateProcesses]
class ExamplesTest extends NdjsonTestBase {

  /**
   * Tests that an example reads the kind of file that it describes.
   */
  #[TestWith(['example_01_basic', 'valid.ndjson', 3])]
  #[TestWith(['example_02_permissive', 'invalid.ndjson', 2])]
  #[TestWith(['example_03_nested', 'nested.ndjson', 3])]
  #[TestWith(['example_04_streaming', 'valid.ndjson', 3])]
  public function testExample(string $example, string $fixture, int $count): void {
    $migration = Yaml::decode(file_get_contents(dirname(__DIR__, 3) . "/examples/migrations/$example.yml"));
    $migration['source']['urls'] = [$this->fixture($fixture)];

    $source = $this->container->get('plugin.manager.migration')->createStubMigration($migration)->getSourcePlugin();
    $rows = 0;
    foreach ($source as $row) {
      $rows++;
      foreach ($migration['process'] as $field) {
        $this->assertNotEmpty($row->getSourceProperty($field));
      }
    }
    $this->assertSame($count, $rows);
  }

}
