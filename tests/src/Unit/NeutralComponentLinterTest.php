<?php

declare(strict_types=1);

namespace Drupal\Tests\neo_color\Unit;

use Drupal\neo_color\Alchemist\NeutralComponentLinter;
use Drupal\neo_color\NeutralClassRewriter;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The validate warning on `base` colors left in a component.
 *
 * @see \Drupal\neo_color\Alchemist\NeutralComponentLinter
 */
#[Group('neo_color')]
final class NeutralComponentLinterTest extends UnitTestCase {

  /**
   * The fake component directory.
   */
  private string $directory;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->directory = sys_get_temp_dir() . '/neutral-linter-' . uniqid();
    mkdir($this->directory);
    file_put_contents($this->directory . '/card.component.yml', "name: Card\n");
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    array_map('unlink', glob($this->directory . '/*'));
    rmdir($this->directory);
    parent::tearDown();
  }

  /**
   * Each leftover is named with its replacement, file and line.
   */
  public function testWarnsOnLeftovers(): void {
    file_put_contents($this->directory . '/card.twig', "<div class=\"text-base\">\n<p class=\"bg-base-100\">");
    file_put_contents($this->directory . '/card.css', '.c { color: rgb(var(--color-base-900)); }');

    $findings = $this->lint();

    $this->assertCount(1, $findings);
    $this->assertSame('warning', $findings[0]['severity']);
    $message = $findings[0]['message'];
    $this->assertStringContainsString('`bg-base-100 → bg-neutral-100` (card.twig:2)', $message);
    $this->assertStringContainsString('`--color-base → --color-neutral` (card.css:1)', $message);
    $this->assertStringContainsString('drush neo:color:migrate-neutral ' . $this->directory . ' --write', $message);
    $this->assertStringNotContainsString('text-base →', $message, 'Bare text-base is the 1rem size in 2.0.');
  }

  /**
   * A migrated component, bare `text-base` included, has nothing to report.
   */
  public function testMigratedComponentIsClean(): void {
    file_put_contents($this->directory . '/card.twig', '<p class="bg-neutral-100 text-base btn-base-text">');

    $this->assertSame([], $this->lint());
  }

  /**
   * A long list is cut short and counted.
   */
  public function testSumsUpLongLists(): void {
    file_put_contents($this->directory . '/card.twig', str_repeat("<p class=\"bg-base-100\">\n", 10));

    $this->assertStringEndsWith(
      'and 2 more. Run `drush neo:color:migrate-neutral ' . $this->directory . ' --write`.',
      $this->lint()[0]['message'],
    );
  }

  /**
   * Lints the fake component.
   */
  private function lint(): array {
    return (new NeutralComponentLinter(new NeutralClassRewriter()))->lint('front:card', [
      '_discovered_file_path' => $this->directory . '/card.component.yml',
    ]);
  }

}
