<?php

declare(strict_types=1);

namespace Drupal\Tests\migration_ndjson\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the module's help page and help topic.
 */
#[Group('migration_ndjson')]
#[RunTestsInSeparateProcesses]
class HelpTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'help',
    'migrate',
    'migrate_plus',
    'migration_ndjson',
  ];

  /**
   * Tests that the help page links to the help topic, and that both work.
   */
  public function testHelp(): void {
    $this->installEntitySchema('user');
    $this->installConfig(['system', 'user']);
    $this->setUpCurrentUser([], ['access help pages']);

    $this->assertStringContainsString(
      'href="/admin/help/topic/migration_ndjson.reading_ndjson"',
      $this->getPage('/admin/help/migration_ndjson'),
    );
    $html = $this->getPage('/admin/help/topic/migration_ndjson.reading_ndjson');
    $this->assertStringContainsString('Importing NDJSON files with a migration', $html);
    $this->assertStringContainsString('ndjson_stream', $html);
  }

  /**
   * Requests a page and returns its HTML.
   */
  protected function getPage(string $path): string {
    $response = $this->container->get('http_kernel')->handle(Request::create($path));
    $this->assertSame(200, $response->getStatusCode());
    return (string) $response->getContent();
  }

}
