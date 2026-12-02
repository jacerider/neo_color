<?php

declare(strict_types=1);

namespace Drupal\Tests\neo_color\Unit;

use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\neo_color\NeutralClassRewriter;
use Drupal\neo_color\NeutralCodemod;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Which files the codemod reads and writes.
 *
 * @see \Drupal\neo_color\NeutralCodemod
 */
#[Group('neo_color')]
final class NeutralCodemodFilesTest extends UnitTestCase {

  /**
   * The fake project root, holding `web/`.
   */
  private string $project;

  /**
   * The codemod, rooted at the fake site.
   */
  private NeutralCodemod $codemod;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->project = sys_get_temp_dir() . '/neutral-codemod-' . uniqid();
    $files = [
      'web/themes/front/components/a/a.twig' => '<p class="bg-base-100">',
      'web/themes/front/src/a.css' => '.a { @apply border-base-200; }',
      'web/themes/front/src/generated.css' => "/* Do NOT edit. */\n.a { color: var(--color-base-0); }",
      'web/themes/front/notes.txt' => 'bg-base-100',
      'web/themes/front/src/a.min.js' => '"bg-base-100"',
      'web/themes/front/node_modules/x/x.js' => '"bg-base-100"',
      'web/themes/front/dist/front.css' => '.bg-base-100{}',
      'web/themes/front/lib/vendor.js' => '"bg-base-100"',
      'web/themes/custom/b/b.theme' => "\$c = 'text-base-500';",
      'web/themes/contrib/neo_theme/c.twig' => '<p class="bg-base-100">',
      'web/modules/custom/m/m.module' => "'bg-base-0'",
      'web/modules/custom/m/README.md' => 'Use `bg-base-0` for the page.',
      'web/modules/custom/m/CHANGELOG.md' => 'Pages used `bg-base-0`.',
      'web/modules/custom/m/docs/adr/0001-x.md' => 'We chose `bg-base-0`.',
    ];
    foreach ($files as $path => $contents) {
      $file = $this->project . '/' . $path;
      if (!is_dir(dirname($file))) {
        mkdir(dirname($file), 0777, TRUE);
      }
      file_put_contents($file, $contents);
    }
    $this->codemod = new NeutralCodemod(
      $this->project . '/web',
      new NeutralClassRewriter(),
      $this->createMock(StorageInterface::class),
      $this->createMock(EntityTypeManagerInterface::class),
      $this->createMock(EntityFieldManagerInterface::class),
      $this->createMock(Connection::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $items = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($this->project, \FilesystemIterator::SKIP_DOTS),
      \RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($items as $item) {
      $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($this->project);
    parent::tearDown();
  }

  /**
   * The default paths are the site's own themes and custom modules.
   */
  public function testDefaultPaths(): void {
    $paths = array_map(
      fn ($path) => substr($path, strlen($this->project) + 1),
      $this->codemod->defaultPaths(),
    );
    sort($paths);
    $this->assertSame([
      'web/modules/custom',
      'web/themes/custom',
      'web/themes/front',
    ], $paths);
  }

  /**
   * Built output, third-party code and other file types are out of scope.
   */
  public function testFilesInScope(): void {
    $files = array_map(
      fn ($path) => substr($path, strlen(realpath($this->project)) + 1),
      $this->codemod->files($this->codemod->defaultPaths()),
    );
    $this->assertSame([
      'web/modules/custom/m/README.md',
      'web/modules/custom/m/m.module',
      'web/themes/custom/b/b.theme',
      'web/themes/front/components/a/a.twig',
      'web/themes/front/src/a.css',
      'web/themes/front/src/generated.css',
    ], $files);
  }

  /**
   * A dry run writes nothing; --write writes only what is in scope.
   */
  public function testWrite(): void {
    $paths = $this->codemod->defaultPaths();
    $before = $this->snapshot();

    $dry = $this->codemod->migrateFiles($paths, FALSE);
    $this->assertSame(5, $dry['files']);
    $this->assertSame($before, $this->snapshot(), 'A dry run writes nothing.');

    $written = $this->codemod->migrateFiles($paths, TRUE);
    $this->assertSame($dry['rows'], $written['rows']);
    $after = $this->snapshot();
    $this->assertSame('<p class="bg-neutral-100">', $after['web/themes/front/components/a/a.twig']);
    $this->assertSame("\$c = 'text-neutral-500';", $after['web/themes/custom/b/b.theme']);
    $this->assertSame("'bg-neutral-0'", $after['web/modules/custom/m/m.module']);
    $this->assertSame('Use `bg-neutral-0` for the page.', $after['web/modules/custom/m/README.md']);

    $untouched = [
      'web/themes/front/src/generated.css',
      'web/themes/front/notes.txt',
      'web/themes/front/src/a.min.js',
      'web/themes/front/node_modules/x/x.js',
      'web/themes/front/dist/front.css',
      'web/themes/front/lib/vendor.js',
      'web/themes/contrib/neo_theme/c.twig',
    ];
    foreach ($untouched as $path) {
      $this->assertSame($before[$path], $after[$path], $path);
    }

    $generated = array_values(array_filter(
      $written['rows'],
      fn ($row) => $row['file'] === 'web/themes/front/src/generated.css',
    ));
    $this->assertCount(1, $generated);
    $this->assertSame(NeutralClassRewriter::MANUAL, $generated[0]['status']);

    $again = $this->codemod->migrateFiles($paths, TRUE);
    $this->assertSame(0, $again['files'], 'A second run changes nothing.');
    $this->assertSame($after, $this->snapshot());
  }

  /**
   * An explicit path covers just that path, contrib included.
   */
  public function testExplicitPath(): void {
    $path = $this->project . '/web/themes/contrib/neo_theme';
    $result = $this->codemod->migrateFiles([$path], FALSE);
    $this->assertSame(1, $result['files']);
    $this->assertSame('web/themes/contrib/neo_theme/c.twig', $result['rows'][0]['file']);
  }

  /**
   * Reads every file under the fake project.
   *
   * @return array<string, string>
   *   Contents keyed by path relative to the project.
   */
  private function snapshot(): array {
    $snapshot = [];
    $items = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($this->project, \FilesystemIterator::SKIP_DOTS),
    );
    foreach ($items as $item) {
      $path = substr($item->getPathname(), strlen($this->project) + 1);
      $snapshot[$path] = file_get_contents($item->getPathname());
    }
    ksort($snapshot);
    return $snapshot;
  }

}
