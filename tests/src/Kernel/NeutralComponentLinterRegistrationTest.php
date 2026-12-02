<?php

declare(strict_types=1);

namespace Drupal\Tests\neo_color\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The validate check exists only while neo_alchemist is enabled.
 *
 * The neo_alchemist module is not a dependency, so the linter that implements
 * its interface cannot be a plain service.
 *
 * @see \Drupal\neo_color\NeoColorServiceProvider
 */
#[Group('neo_color')]
final class NeutralComponentLinterRegistrationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'neo_build', 'neo_color'];

  /**
   * Without neo_alchemist there is no linter service.
   */
  public function testAbsentWithoutAlchemist(): void {
    $this->assertFalse($this->container->has('neo_color.neutral_component_linter'));
  }

}
