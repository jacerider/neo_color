<?php

declare(strict_types=1);

namespace Drupal\neo_color;

use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Sql\SqlEntityStorageInterface;

/**
 * Moves a site's or a package's source from `base` utilities to `neutral`.
 *
 * Backs `drush neo:color:migrate-neutral`. Files are rewritten by
 * NeutralClassRewriter; exported config and component tree props in the
 * database are only reported, since a site fixes those by hand.
 *
 * @see \Drupal\neo_color\NeutralClassRewriter
 */
final class NeutralCodemod {

  /**
   * The file extensions it reads.
   */
  public const EXTENSIONS = [
    'twig',
    'html',
    'css',
    'scss',
    'ts',
    'tsx',
    'js',
    'mjs',
    'php',
    'module',
    'theme',
    'inc',
    'install',
    'yml',
    'yaml',
    'md',
  ];

  /**
   * Directories it never enters: built output and third-party code.
   */
  private const SKIP = ['node_modules', 'dist', 'vendor', 'lib', '.git'];

  /**
   * The component tree field type, from neo_alchemist.
   */
  private const TREE = 'neo_component_tree';

  public function __construct(
    private readonly string $root,
    private readonly NeutralClassRewriter $rewriter,
    private readonly StorageInterface $syncStorage,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly Connection $database,
  ) {}

  /**
   * The site's own code: its themes and custom modules.
   *
   * @return string[]
   *   Every directory in `themes/` except `contrib`, and `modules/custom`
   *   and `profiles/custom` when they exist.
   */
  public function defaultPaths(): array {
    $paths = [];
    foreach (glob($this->root . '/themes/*', GLOB_ONLYDIR) ?: [] as $dir) {
      if (basename($dir) !== 'contrib') {
        $paths[] = $dir;
      }
    }
    foreach (['modules/custom', 'profiles/custom'] as $dir) {
      if (is_dir($this->root . '/' . $dir)) {
        $paths[] = $this->root . '/' . $dir;
      }
    }
    return $paths;
  }

  /**
   * Lists the files in scope under some paths.
   *
   * @param string[] $paths
   *   Directories or files.
   *
   * @return string[]
   *   Absolute file paths, sorted. The module's own files are never in
   *   scope: they name `base` on purpose, to explain the rename.
   */
  public function files(array $paths): array {
    $own = realpath(dirname(__DIR__));
    $files = [];
    foreach ($paths as $path) {
      $path = realpath($path);
      if ($path === FALSE) {
        continue;
      }
      if (is_file($path)) {
        if ($this->inScope($path)) {
          $files[$path] = $path;
        }
        continue;
      }
      $directories = new \RecursiveCallbackFilterIterator(
        new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
        fn (\SplFileInfo $file) => !$file->isDir()
          || !in_array($file->getFilename(), self::SKIP, TRUE),
      );
      foreach (new \RecursiveIteratorIterator($directories) as $file) {
        $real = $file->getRealPath();
        if ($real !== FALSE && $this->inScope($real)) {
          $files[$real] = $real;
        }
      }
    }
    if ($own !== FALSE) {
      $files = array_filter(
        $files,
        fn ($file) => !str_starts_with($file, $own . DIRECTORY_SEPARATOR),
      );
    }
    sort($files);
    return $files;
  }

  /**
   * Rewrites, or reports what it would rewrite, in the files under paths.
   *
   * @param string[] $paths
   *   Directories or files.
   * @param bool $write
   *   TRUE to write the changes; FALSE for a dry run.
   *
   * @return array{rows: list<array>, files: int}
   *   One row per change, kept `text-base` or reported item, with the file
   *   relative to the project root; and how many files changed (or would).
   */
  public function migrateFiles(array $paths, bool $write): array {
    $rows = [];
    $changed = 0;
    foreach ($this->files($paths) as $file) {
      $source = file_get_contents($file);
      if ($source === FALSE) {
        continue;
      }
      $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
      $result = $this->rewriter->rewrite($source, $extension);
      $relative = $this->relative($file);
      if ($this->isGenerated($source)) {
        // Rewriting it is pointless: its generator writes it back.
        if ($result['contents'] !== $source) {
          $rows[] = [
            'file' => $relative,
            'status' => NeutralClassRewriter::MANUAL,
            'line' => 1,
            'change' => count($result['rows']) . ' `base` token(s)',
            'note' => 'Generated file: rebuild it once its source is migrated.',
            'leftover' => TRUE,
          ];
        }
        continue;
      }
      if ($result['contents'] !== $source) {
        $changed++;
        if ($write) {
          file_put_contents($file, $result['contents']);
        }
      }
      foreach ($result['rows'] as $row) {
        $rows[] = ['file' => $relative] + $row;
      }
    }
    return ['rows' => $rows, 'files' => $changed];
  }

  /**
   * Reports `base` color tokens in the exported config. Read-only.
   *
   * @return list<array>
   *   One row per value, the config name as the file and its key path as
   *   the line.
   */
  public function scanConfig(): array {
    $rows = [];
    foreach ($this->syncStorage->listAll() as $name) {
      $data = $this->syncStorage->read($name);
      if (!is_array($data)) {
        continue;
      }
      foreach ($this->walk($data) as $path => $tokens) {
        $rows[] = $this->manualRow(
          "config: $name",
          $path,
          $tokens,
          'Exported config: fix it by hand and import.',
        );
      }
    }
    return $rows;
  }

  /**
   * Reports `base` color tokens in component tree props. Read-only.
   *
   * @return list<array>
   *   One row per prop value, the entity as the file and the prop's path in
   *   the field's props as the line.
   */
  public function scanContent(): array {
    $rows = [];
    $map = $this->entityFieldManager->getFieldMapByFieldType(self::TREE);
    foreach ($map as $entityTypeId => $fields) {
      $storage = $this->entityTypeManager->getStorage($entityTypeId);
      if (!$storage instanceof SqlEntityStorageInterface) {
        continue;
      }
      $mapping = $storage->getTableMapping();
      $definitions = $this->entityFieldManager
        ->getFieldStorageDefinitions($entityTypeId);
      foreach (array_keys($fields) as $fieldName) {
        $definition = $definitions[$fieldName] ?? NULL;
        if ($definition === NULL) {
          continue;
        }
        $table = $mapping->getFieldTableName($fieldName);
        $column = $mapping->getFieldColumnName($definition, 'props');
        $id = $mapping->requiresDedicatedTableStorage($definition)
          ? 'entity_id'
          : $storage->getEntityType()->getKey('id');
        $records = $this->database->select($table, 't')
          ->fields('t', [$id, $column])
          ->condition($column, '%base%', 'LIKE')
          ->execute();
        foreach ($records as $record) {
          $props = json_decode((string) $record->{$column}, TRUE);
          if (!is_array($props)) {
            continue;
          }
          foreach ($this->walk($props) as $path => $tokens) {
            $rows[] = $this->manualRow(
              "$entityTypeId {$record->{$id}}: $fieldName",
              $path,
              $tokens,
              'Component prop: edit the placement.',
            );
          }
        }
      }
    }
    return $rows;
  }

  /**
   * Whether a file is one the codemod reads.
   */
  private function inScope(string $file): bool {
    $name = basename($file);
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    return in_array($extension, self::EXTENSIONS, TRUE)
      && !str_contains($name, '.min.')
      && !$this->isHistory($file);
  }

  /**
   * Whether a file records history, which keeps the names it was written in.
   *
   * A changelog entry or an architecture decision record describes what was
   * true when it was written; rewriting it to `neutral` would falsify it.
   */
  private function isHistory(string $file): bool {
    return (bool) preg_match('/^changelog/i', basename($file))
      || str_contains($file, DIRECTORY_SEPARATOR . 'adr' . DIRECTORY_SEPARATOR);
  }

  /**
   * Whether a file says it is generated (`Do NOT edit`, `@generated`).
   */
  private function isGenerated(string $source): bool {
    return (bool) preg_match('/do not edit|@generated/i', substr($source, 0, 512));
  }

  /**
   * Finds the string values holding `base` color tokens in nested data.
   *
   * @return array<string, string[]>
   *   The tokens found, keyed by the value's dotted key path.
   */
  private function walk(array $data, string $prefix = ''): array {
    $found = [];
    foreach ($data as $key => $value) {
      $path = $prefix === '' ? (string) $key : "$prefix.$key";
      if (is_array($value)) {
        $found += $this->walk($value, $path);
      }
      elseif (is_string($value) && str_contains($value, 'base')) {
        $tokens = $this->rewriter->find($value);
        if ($tokens) {
          $found[$path] = $tokens;
        }
      }
    }
    return $found;
  }

  /**
   * Builds a report row for a stored value.
   */
  private function manualRow(string $where, string $path, array $tokens, string $note): array {
    return [
      'file' => $where,
      'status' => NeutralClassRewriter::MANUAL,
      'line' => $path,
      'change' => implode(' ', array_unique($tokens)),
      'note' => $note,
      'leftover' => TRUE,
    ];
  }

  /**
   * Returns a path relative to the project root (above the web root).
   */
  private function relative(string $file): string {
    $project = dirname($this->root) . DIRECTORY_SEPARATOR;
    return str_starts_with($file, $project)
      ? substr($file, strlen($project))
      : $file;
  }

}
