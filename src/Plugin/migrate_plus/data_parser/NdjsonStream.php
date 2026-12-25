<?php

declare(strict_types=1);

namespace Drupal\migration_ndjson\Plugin\migrate_plus\data_parser;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\migrate\MigrateException;
use Drupal\migrate_plus\Attribute\DataParser;
use Sunaoka\Ndjson\NDJSON as NdjsonFile;

/**
 * Reads newline-delimited JSON (NDJSON) from local files, line by line.
 *
 * Only one record is in memory at a time, so the size of the file does not
 * matter. A malformed line is only found when it is reached: in strict mode,
 * earlier records have been imported by then.
 *
 * The data fetcher is not used.
 */
#[DataParser(
  id: 'ndjson_stream',
  title: new TranslatableMarkup('NDJSON (Streaming)')
)]
class NdjsonStream extends Ndjson {

  /**
   * The open file, or NULL if it has been read to the end.
   */
  protected ?NdjsonFile $file = NULL;

  /**
   * The address of the open file.
   */
  protected string $fileUrl = '';

  /**
   * The number of the line that was read last.
   */
  protected int $lineNumber = 0;

  /**
   * {@inheritdoc}
   */
  protected function openSourceUrl(string $url): bool {
    $path = $this->getFilePath($url);
    try {
      $this->file = new NdjsonFile($path, 'r');
    }
    // A directory gives a LogicException, other problems a RuntimeException.
    catch (\RuntimeException | \LogicException $e) {
      throw new MigrateException(sprintf('Could not open the NDJSON file %s: %s', $url, $e->getMessage()), 0, $e);
    }
    $this->fileUrl = $url;
    $this->lineNumber = 0;
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  protected function fetchNextRow(): void {
    $record = $this->readRecord();
    // The parent class takes the fields from the current item of its iterator.
    $this->iterator = new \ArrayIterator($record === NULL ? [] : [$record]);
    parent::fetchNextRow();
  }

  /**
   * Reads lines up to and including the next record.
   *
   * @return array|null
   *   The record, or NULL at the end of the file.
   */
  protected function readRecord(): ?array {
    while ($this->file && !$this->file->eof()) {
      $this->lineNumber++;
      $record = $this->parseLine($this->file->fgets(), $this->lineNumber, $this->fileUrl);
      if ($record !== NULL) {
        return $record;
      }
    }
    // This closes the file.
    $this->file = NULL;
    return NULL;
  }

  /**
   * Returns the path to open for a source address.
   *
   * @param string $url
   *   A path, a file:// address, or an address in one of Drupal's local file
   *   systems, such as public://.
   *
   * @throws \Drupal\migrate\MigrateException
   *   If the address is not that of a local file.
   */
  protected function getFilePath(string $url): string {
    if (str_starts_with($url, 'file://')) {
      return substr($url, 7);
    }
    $scheme = strstr($url, '://', TRUE);
    if ($scheme !== FALSE && !(in_array($scheme, stream_get_wrappers(), TRUE) && stream_is_local($url))) {
      throw new MigrateException(sprintf('The ndjson_stream parser can only read local files, not %s. Use the ndjson parser instead.', $url));
    }
    return $url;
  }

}
