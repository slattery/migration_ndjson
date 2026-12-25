<?php

declare(strict_types=1);

namespace Drupal\migration_ndjson\Plugin\migrate_plus\data_parser;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\migrate\MigrateException;
use Drupal\migrate_plus\Attribute\DataParser;
use Drupal\migrate_plus\Plugin\migrate_plus\data_parser\Json;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Reads newline-delimited JSON (NDJSON) from any data fetcher.
 *
 * Each line must be a complete JSON object. All records of a source are read
 * and checked before the first one is imported.
 */
#[DataParser(
  id: 'ndjson',
  title: new TranslatableMarkup('NDJSON')
)]
class Ndjson extends Json {

  /**
   * The module's log channel.
   */
  protected LoggerInterface $logger;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): self {
    $parser = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    assert($parser instanceof self);
    $parser->logger = $container->get('logger.factory')->get('migration_ndjson');
    return $parser;
  }

  /**
   * {@inheritdoc}
   */
  protected function openSourceUrl(string $url): bool {
    $response = $this->getDataFetcherPlugin()->getResponseContent($url);
    // Migrate Plus does not look for a next page after an empty one.
    if ($response === '') {
      return FALSE;
    }

    $records = [];
    foreach (explode("\n", $response) as $index => $line) {
      $record = $this->parseLine($line, $index + 1, $url);
      if ($record !== NULL) {
        $records[] = $record;
      }
    }
    $this->iterator = new \ArrayIterator($records);
    return TRUE;
  }

  /**
   * Reads the record on one line.
   *
   * @param string $line
   *   The line.
   * @param int $line_number
   *   The line number, for messages.
   * @param string $url
   *   The address of the source, for messages.
   *
   * @return array|null
   *   The record, or the part of it that the item selector points to. NULL if
   *   there is none, or if the line is malformed and strict mode is off.
   *
   * @throws \Drupal\migrate\MigrateException
   *   If the line is malformed and strict mode is on.
   */
  protected function parseLine(string $line, int $line_number, string $url): ?array {
    $line = trim($line, " \n\r\t\v\0");
    if ($line === '') {
      return NULL;
    }

    try {
      $item = $this->selectItem(json_decode($line, TRUE, flags: JSON_THROW_ON_ERROR), (string) $this->itemSelector);
      if (empty($item)) {
        return NULL;
      }
      // Migrate Plus stops reading the source at a record that isn't an array.
      if (!is_array($item)) {
        throw new \JsonException('Not a JSON object');
      }
      return $item;
    }
    catch (\JsonException $e) {
      if ($this->configuration['strict_mode'] ?? TRUE) {
        throw new MigrateException(sprintf('Malformed NDJSON at line %d in %s: %s', $line_number, $url, $e->getMessage()), 0, $e);
      }
      $this->logger->warning('Skipped malformed NDJSON at line @line in @url: @error', [
        '@line' => $line_number,
        '@url' => $url,
        '@error' => $e->getMessage(),
      ]);
      return NULL;
    }
  }

  /**
   * Returns the part of a record that a selector points to.
   *
   * @param mixed $data
   *   The decoded JSON of one line.
   * @param string $selector
   *   Property names separated by slashes, such as "/data/results". The whole
   *   record is returned if it is empty or "/".
   *
   * @return mixed
   *   The selected item, or NULL if there is none.
   */
  protected function selectItem(mixed $data, string $selector): mixed {
    // A record that isn't an object is malformed, whatever the selector is.
    $selector = trim($selector, '/');
    if (empty($selector) || !is_array($data)) {
      return $data;
    }

    foreach (explode('/', $selector) as $part) {
      if (!is_array($data) || !isset($data[$part])) {
        return NULL;
      }
      $data = $data[$part];
    }
    return $data;
  }

}
