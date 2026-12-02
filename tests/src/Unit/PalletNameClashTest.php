<?php

declare(strict_types=1);

namespace Drupal\Tests\neo_color\Unit;

use Drupal\neo_color\PalletNameClash;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins which palette names collide with Tailwind utilities.
 *
 * @see \Drupal\neo_color\PalletNameClash
 */
#[Group('neo_color')]
class PalletNameClashTest extends UnitTestCase {

  /**
   * None of the palettes neo_color ships collides with a utility.
   *
   * `base` did (`text-base`), which is why 2.0 ships it as `neutral`.
   */
  public function testShippedPalettesAreFree(): void {
    $dir = dirname(__DIR__, 3) . '/config/install';
    $ids = array_map(
      fn (string $file) => substr(basename($file, '.yml'), strlen('neo_color.neo_pallet.')),
      glob($dir . '/neo_color.neo_pallet.*.yml') ?: [],
    );
    $this->assertNotEmpty($ids, 'Premise: the shipped palettes are found.');
    $clashing = array_values(array_filter($ids, fn (string $id) => PalletNameClash::find($id) !== NULL));
    $this->assertContains('neutral', $ids);
    $this->assertNotContains('base', $ids);
    $this->assertSame([], $clashing);
  }

  /**
   * The 2.0 name for `base`, `neutral`, is not reserved.
   */
  public function testNeutralIsFree(): void {
    $this->assertNull(PalletNameClash::find('neutral'));
  }

  /**
   * Utility names are refused, with what they collide with.
   */
  #[DataProvider('clashingNames')]
  public function testClashingNames(string $name, string $utility): void {
    $this->assertStringContainsString($utility, (string) PalletNameClash::find($name));
  }

  /**
   * Names and the utility each collides with.
   */
  public static function clashingNames(): array {
    return [
      'font size' => ['lg', 'text-lg'],
      'the motivating case' => ['base', 'text-base'],
      'shadow size' => ['md', 'shadow-md'],
      'alignment' => ['center', 'text-center'],
      'line style' => ['dashed', 'border-dashed'],
      'background' => ['cover', 'bg-cover'],
      'side' => ['x', 'border-x'],
      'keyword' => ['current', 'text-current'],
      'width' => ['2', 'border-2'],
    ];
  }

  /**
   * Ordinary color names stay free.
   */
  public function testFreeNames(): void {
    foreach (['brand', 'gold', 'surface', 'primary', 'neutral', 'lg2', 'xl-brand'] as $name) {
      $this->assertNull(PalletNameClash::find($name), $name);
    }
  }

}
