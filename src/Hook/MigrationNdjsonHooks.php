<?php

declare(strict_types=1);

namespace Drupal\migration_ndjson\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Hook implementations for migration_ndjson.
 */
class MigrationNdjsonHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name !== 'help.page.migration_ndjson') {
      return NULL;
    }
    $topic = Url::fromRoute('help.help_topic', ['id' => 'migration_ndjson.reading_ndjson']);
    return '<h2>' . $this->t('About') . '</h2>'
      . '<p>' . $this->t('The Migration NDJSON module lets migrations read newline-delimited JSON (NDJSON) files. See <a href=":topic">Importing NDJSON files with a migration</a> for details.', [':topic' => $topic->toString()]) . '</p>';
  }

}
