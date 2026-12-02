<?php

declare(strict_types=1);

namespace Drupal\Tests\neo_color\Kernel;

use Drupal\Core\Utility\UpdateException;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The 2.0 update moves a site from the `base` palette to `neutral`.
 *
 * The site is built as a 1.x site stores it: a `base` palette, schemes with a
 * `base` role, the shipped `neutral` fixed-gray palette disabled, and color
 * element values such as `base-900` in another module's settings.
 *
 * @see neo_color_update_20001()
 * @see \Drupal\neo_color\NeutralRename
 */
#[Group('neo_color')]
final class NeutralRenameUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'neo_build', 'neo_color'];

  /**
   * The 1.x config uses keys the 2.0 schema no longer describes.
   *
   * @var bool
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('module_handler')->loadInclude('neo_color', 'install');
    $this->palette('base', TRUE, 'base');
    $this->palette('neutral', FALSE, 'base');
    $this->palette('primary', TRUE, 'base');
    $this->palette('gold', TRUE, 'primary');
    $this->scheme('default', ['base' => 'base', 'primary' => 'primary', 'secondary' => 'primary', 'accent' => 'gold']);
    $this->scheme('primary_solid', [
      'base' => 'primary',
      'primary' => 'base',
      'secondary' => 'primary',
      'accent' => 'gold',
    ]);
    $this->config('neo_loader.settings')->setData([
      'color' => 'base-900',
      'other' => [
        'ink' => 'base-0-content',
        'class' => 'base-line',
        'size' => 'base-1000',
        'bare' => 'base-content',
        'rgb' => 'rgb(var(--color-base-500) / 50)',
        'other_var' => 'var(--color-baseline)',
      ],
    ])->save();
  }

  /**
   * The palette, the scheme roles and stored colors all become `neutral`.
   */
  public function testRenamesTheSite(): void {
    $message = neo_color_update_20001();

    $this->assertTrue($this->config('neo_color.neo_pallet.base')->isNew());
    $neutral = $this->config('neo_color.neo_pallet.neutral');
    $this->assertSame('neutral', $neutral->get('id'));
    $this->assertSame('Neutral', $neutral->get('label'));
    $this->assertTrue($neutral->get('status'), 'It is the old base palette, not the retired one.');
    $this->assertSame('#123456', $neutral->get('shades.500.color'));
    $this->assertSame('neutral', $neutral->get('content.pallet'));

    $default = $this->config('neo_color.neo_scheme.default')->getRawData();
    $this->assertSame(
      ['id', 'label', 'neutral', 'primary', 'secondary', 'accent'],
      array_keys($default),
      'The role key is renamed in place.',
    );
    $this->assertSame('neutral', $default['neutral']);
    $this->assertSame('gold', $default['accent']);

    $solid = $this->config('neo_color.neo_scheme.primary_solid')->getRawData();
    $this->assertSame('primary', $solid['neutral']);
    $this->assertSame('neutral', $solid['primary'], 'A role pointing at the base palette follows it.');

    $this->assertSame('neutral', $this->config('neo_color.neo_pallet.primary')->get('content.pallet'));
    $this->assertSame('primary', $this->config('neo_color.neo_pallet.gold')->get('content.pallet'));

    $loader = $this->config('neo_loader.settings');
    $this->assertSame('neutral-900', $loader->get('color'));
    $this->assertSame('neutral-0-content', $loader->get('other.ink'));
    $this->assertSame('base-line', $loader->get('other.class'), 'Only shade values are rewritten.');
    $this->assertSame('base-1000', $loader->get('other.size'), 'Only real shades are rewritten.');
    $this->assertSame('neutral-content', $loader->get('other.bare'));
    $this->assertSame('rgb(var(--color-neutral-500) / 50)', $loader->get('other.rgb'), 'The rgb format is rewritten too.');
    $this->assertSame('var(--color-baseline)', $loader->get('other.other_var'));

    $this->assertStringContainsString('neo_loader.settings', $message);
    $this->assertStringContainsString('Rebuild', $message);

    $scheme = $this->container->get('entity_type.manager')
      ->getStorage('neo_scheme')
      ->load('default');
    $this->assertSame('neutral', $scheme->getNeutral());
  }

  /**
   * Running it again changes nothing.
   */
  public function testRunsOnce(): void {
    neo_color_update_20001();
    $before = $this->config('neo_color.neo_scheme.default')->getRawData();

    $this->assertStringContainsString('nothing to rename', neo_color_update_20001());
    $this->assertSame($before, $this->config('neo_color.neo_scheme.default')->getRawData());
  }

  /**
   * An enabled `neutral` palette stops the update before anything changes.
   */
  public function testEnabledNeutralStops(): void {
    $this->config('neo_color.neo_pallet.neutral')->set('status', TRUE)->save();

    $this->assertStops('own enabled `neutral` palette');
  }

  /**
   * A scheme using the old `neutral` palette stops the update too.
   */
  public function testSchemeUsingNeutralStops(): void {
    $this->config('neo_color.neo_scheme.default')->set('accent', 'neutral')->save();

    $this->assertStops('scheme default uses the existing `neutral` palette');
  }

  /**
   * Asserts the update stops with a message and leaves the site unchanged.
   */
  private function assertStops(string $message): void {
    try {
      neo_color_update_20001();
      $this->fail('The update ran.');
    }
    catch (UpdateException $e) {
      $this->assertStringContainsString($message, $e->getMessage());
    }
    $this->assertFalse($this->config('neo_color.neo_pallet.base')->isNew());
    $this->assertSame('base', $this->config('neo_color.neo_scheme.default')->get('base'));
    $this->assertSame('base-900', $this->config('neo_loader.settings')->get('color'));
  }

  /**
   * Writes a 1.x palette.
   */
  private function palette(string $id, bool $status, string $content): void {
    $this->config("neo_color.neo_pallet.$id")->setData([
      'langcode' => 'en',
      'status' => $status,
      'dependencies' => [],
      'id' => $id,
      'label' => ucfirst($id),
      'specific' => TRUE,
      'shades' => ['500' => ['color' => '#123456', 'dark' => '0']],
      'content' => ['pallet' => $content, 'light' => '50', 'dark' => '950'],
    ])->save();
  }

  /**
   * Writes a 1.x scheme.
   */
  private function scheme(string $id, array $roles): void {
    $this->config("neo_color.neo_scheme.$id")
      ->setData(['id' => $id, 'label' => ucfirst($id)] + $roles)
      // Trusted, so the 2.0 schema does not re-sort the 1.x keys.
      ->save(TRUE);
  }

}
