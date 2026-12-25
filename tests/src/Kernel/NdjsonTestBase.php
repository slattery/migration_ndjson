<?php

declare(strict_types=1);

namespace Drupal\Tests\migration_ndjson\Kernel;

use Drupal\Core\Logger\RfcLogLevel;
use Drupal\KernelTests\KernelTestBase;
use Drupal\migrate\MigrateExecutable;
use Drupal\migrate\MigrateMessageInterface;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\migrate_plus\DataParserPluginInterface;
use Symfony\Component\ErrorHandler\BufferingLogger;

/**
 * Base class for tests that read NDJSON files with the module's parsers.
 */
abstract class NdjsonTestBase extends KernelTestBase implements MigrateMessageInterface {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'migrate',
    'migrate_plus',
    'migration_ndjson',
  ];

  /**
   * The migrations in these tests write to configuration without a schema.
   *
   * @var bool
   */
  protected $strictConfigSchema = FALSE;

  /**
   * Collects what the module logs.
   */
  protected BufferingLogger $logger;

  /**
   * The messages that the migrations showed.
   *
   * @var string[]
   */
  protected array $messages = [];

  /**
   * A directory on disk for the source files.
   */
  protected string $directory;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->logger = new BufferingLogger();
    $this->container->get('logger.factory')->get('migration_ndjson')->addLogger($this->logger);
    $this->directory = sys_get_temp_dir() . '/' . $this->randomMachineName(16);
    mkdir($this->directory);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    // The logger complains if it still has messages when it is destroyed.
    $this->logger->cleanLogs();
    array_map('unlink', glob($this->directory . '/*'));
    rmdir($this->directory);
    parent::tearDown();
  }

  /**
   * {@inheritdoc}
   */
  public function display($message, $type = 'status'): void {
    $this->messages[] = html_entity_decode(strip_tags((string) $message));
  }

  /**
   * Writes a source file and returns its address.
   */
  protected function writeFile(string $name, string $content): string {
    file_put_contents($this->directory . '/' . $name, $content);
    return 'file://' . $this->directory . '/' . $name;
  }

  /**
   * Returns the address of one of the module's fixtures.
   */
  protected function fixture(string $name): string {
    return 'file://' . dirname(__DIR__, 2) . '/fixtures/' . $name;
  }

  /**
   * Returns the source configuration of a migration.
   *
   * @param string $parser
   *   The ID of the data parser.
   * @param string[] $urls
   *   The addresses of the source files.
   * @param array $settings
   *   Other source settings.
   */
  protected function source(string $parser, array $urls, array $settings = []): array {
    return $settings + [
      'plugin' => 'url',
      'data_fetcher_plugin' => 'file',
      'data_parser_plugin' => $parser,
      'urls' => $urls,
      'fields' => [
        ['name' => 'id', 'selector' => 'id'],
      ],
      'ids' => ['id' => ['type' => 'integer']],
    ];
  }

  /**
   * Creates a data parser.
   */
  protected function createParser(string $parser, array $urls, array $settings = []): DataParserPluginInterface {
    return $this->container->get('plugin.manager.migrate_plus.data_parser')
      ->createInstance($parser, $this->source($parser, $urls, $settings));
  }

  /**
   * Returns all rows that a data parser reads.
   */
  protected function readRows(string $parser, array $urls, array $settings = []): array {
    return iterator_to_array($this->createParser($parser, $urls, $settings), FALSE);
  }

  /**
   * Runs a migration.
   *
   * @return array
   *   The result, a MigrationInterface::RESULT_* constant, and the source IDs
   *   that were imported.
   */
  protected function import(string $parser, array $urls, array $settings = []): array {
    $migration = $this->container->get('plugin.manager.migration')->createStubMigration([
      'id' => 'ndjson_test',
      'source' => $this->source($parser, $urls, $settings),
      'process' => ['value' => 'id'],
      'destination' => [
        'plugin' => 'config',
        'config_name' => 'migration_ndjson_test.result',
      ],
    ]);
    $this->assertInstanceOf(MigrationInterface::class, $migration);
    $result = (new MigrateExecutable($migration, $this))->import();

    $id_map = $migration->getIdMap();
    $ids = [];
    // This creates the map table, if the migration stopped before that.
    $id_map->getDatabase();
    for ($id_map->rewind(); $id_map->valid(); $id_map->next()) {
      $ids[] = (int) $id_map->currentSource()['id'];
    }
    return [$result, $ids];
  }

  /**
   * Returns the warnings and errors that the module logged.
   *
   * @return string[]
   *   The messages, with their placeholders filled in.
   */
  protected function loggedMessages(): array {
    $messages = [];
    foreach ($this->logger->cleanLogs() as [$level, $message, $context]) {
      if ($level <= RfcLogLevel::WARNING) {
        $placeholders = array_filter($context, fn($key) => str_starts_with($key, '@'), ARRAY_FILTER_USE_KEY);
        $messages[] = strtr($message, $placeholders);
      }
    }
    return $messages;
  }

}
