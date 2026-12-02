<?php

declare(strict_types=1);

namespace Drupal\Tests\neo_color\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\neo_build\Event\NeoBuildEvent;
use Drupal\neo_build\Event\NeoBuildInlineEvent;
use Drupal\neo_build\NeoBuildCollection;
use Drupal\neo_build\Scope;
use Drupal\neo_color\Entity\Scheme;
use Drupal\neo_color\SchemeInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Each scheme role has a fixed twin that no scheme re-scopes.
 *
 * Numbered role shades follow the scheme on purpose: inside a dark scheme
 * `accent-500` is a different color. A brand color that must look the same
 * everywhere (gold over a photo) uses `accent-fixed-500` instead, which reads
 * the root ramp and still follows the palette when it changes.
 */
#[Group('neo_color')]
final class FixedRoleColorsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'neo_build', 'neo_color'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['neo_color']);
  }

  /**
   * At root, every fixed var equals the role var it mirrors.
   */
  public function testFixedVarsMirrorTheRootRamp(): void {
    $root = $this->inlineData()[':root'];
    foreach (SchemeInterface::PALLETS as $role) {
      $mirrored = 0;
      foreach ($root as $key => $value) {
        if (!str_starts_with($key, "--color-$role-") && $key !== "--color-$role") {
          continue;
        }
        if (str_starts_with($key, "--color-$role-fixed")) {
          continue;
        }
        $fixedKey = "--color-$role-fixed" . substr($key, strlen("--color-$role"));
        $this->assertSame($value, $root[$fixedKey] ?? NULL, $fixedKey);
        $mirrored++;
      }
      $this->assertGreaterThan(20, $mirrored, "$role has a full fixed ramp.");
    }
    $this->assertArrayNotHasKey('--color-shadow-fixed-500', $root);
    $this->assertArrayNotHasKey('--color-info-fixed-500', $root, 'Only scheme roles get a fixed twin.');
  }

  /**
   * A scheme re-scopes the role vars and leaves the fixed ones alone.
   */
  public function testSchemesDoNotTouchFixedVars(): void {
    $data = $this->inlineData();
    $dark = '.' . Scheme::load('dark')->getSelector();
    $this->assertArrayHasKey($dark, $data);
    $changed = array_filter(
      $data[$dark],
      fn ($value, $key) => str_starts_with($key, '--color-accent-') && ($data[':root'][$key] ?? NULL) !== $value,
      ARRAY_FILTER_USE_BOTH,
    );
    $this->assertNotEmpty($changed, 'The dark scheme re-scopes accent shades, or this test proves nothing.');
    foreach ($data as $group => $vars) {
      if ($group === ':root') {
        continue;
      }
      $fixed = array_filter(
        array_keys($vars),
        fn ($key) => str_contains($key, '-fixed'),
      );
      $this->assertSame([], array_values($fixed), "$group re-scopes a fixed var.");
    }
  }

  /**
   * Tailwind gets `{role}-fixed` colors reading the fixed vars.
   */
  public function testTailwindThemeHasFixedColors(): void {
    $collection = new NeoBuildCollection(3000, FALSE, '/app', '/app/web', '/app/web/modules/contrib/neo');
    $this->container->get('neo_color.neo_build_event_subscriber')
      ->onBuild(new NeoBuildEvent($collection));
    $colors = $collection->getTailwindTheme()['colors'];

    $this->assertSame('rgb(var(--color-accent-fixed-500))', $colors['accent-fixed'][500]);
    $this->assertSame('rgb(var(--color-accent-fixed-500-content))', $colors['accent-fixed']['500-content']);
    $this->assertSame('rgb(var(--color-accent-fixed))', $colors['accent-fixed']['DEFAULT']);
    $this->assertSame('rgb(var(--color-neutral-fixed-950))', $colors['neutral-fixed'][950]);
    $this->assertArrayNotHasKey('info-fixed', $colors);
  }

  /**
   * Runs the inline build and returns its CSS data by group.
   */
  private function inlineData(): array {
    $event = new NeoBuildInlineEvent(Scope::Front, FALSE);
    $this->container->get('neo_color.neo_build_inline_event_subscriber')
      ->onInlineBuild($event);
    return $event->getData();
  }

}
