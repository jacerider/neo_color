<?php

declare(strict_types=1);

namespace Drupal\neo_color;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\neo_color\Alchemist\NeutralComponentLinter;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Registers what implements another module's interface, while it is enabled.
 *
 * - neo_alchemist: the leftover `base` color check in
 *   `drush neo:alchemist:validate`.
 *
 * It is not a dependency, so it cannot be a plain service.
 */
class NeoColorServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    $modules = $container->getParameter('container.modules');
    if (isset($modules['neo_alchemist'])) {
      $container->register('neo_color.neutral_component_linter', NeutralComponentLinter::class)
        ->addArgument(new Reference('neo_color.neutral_class_rewriter'))
        ->addTag('neo_alchemist.component_linter');
    }
  }

}
