<?php

declare(strict_types=1);

namespace Drupal\neo_color\Alchemist;

use Drupal\neo_alchemist\Lint\ComponentLinterInterface;
use Drupal\neo_color\NeutralClassRewriter;

/**
 * Warns, in `drush neo:alchemist:validate`, on `base` colors left behind.
 *
 * Release 2.0 renamed the `base` palette to `neutral` with no aliases, so a
 * leftover `bg-base-100` generates nothing and the element silently loses
 * its color. This reads the component's own files and names each leftover
 * with its replacement. Bare `text-base` is not one: in 2.0 it is
 * Tailwind's 1rem size.
 *
 * Registered only while neo_alchemist is enabled (NeoColorServiceProvider).
 */
final class NeutralComponentLinter implements ComponentLinterInterface {

  /**
   * The component files read, by extension.
   */
  private const EXTENSIONS = ['twig', 'css', 'yml', 'js', 'ts'];

  /**
   * How many leftovers the message names before summing up the rest.
   */
  private const LISTED = 8;

  public function __construct(
    private readonly NeutralClassRewriter $rewriter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function lint(string $component, array $definition): array {
    $directory = $this->directory($definition);
    if ($directory === NULL) {
      return [];
    }
    $found = [];
    foreach (scandir($directory) ?: [] as $name) {
      $file = $directory . '/' . $name;
      $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
      if (!is_file($file) || !in_array($extension, self::EXTENSIONS, TRUE)) {
        continue;
      }
      $result = $this->rewriter->rewrite((string) file_get_contents($file), $extension);
      foreach ($result['rows'] as $row) {
        if ($row['leftover']) {
          $found[] = sprintf('`%s` (%s:%d)', $row['change'], $name, $row['line']);
        }
      }
    }
    if (!$found) {
      return [];
    }
    $listed = array_slice($found, 0, self::LISTED);
    $more = count($found) - count($listed);
    return [
      [
        'severity' => 'warning',
        'message' => sprintf(
          'Uses `base` colors that neo_color 2.0 no longer generates (renamed `neutral`): %s%s. Run `drush neo:color:migrate-neutral %s --write`.',
          implode(', ', $listed),
          $more ? sprintf(' and %d more', $more) : '',
          $directory,
        ),
      ],
    ];
  }

  /**
   * The component's directory, from its definition.
   */
  private function directory(array $definition): ?string {
    $file = $definition['_discovered_file_path'] ?? NULL;
    $directory = $file ? dirname($file) : ($definition['path'] ?? NULL);
    return is_string($directory) && is_dir($directory) ? $directory : NULL;
  }

}
