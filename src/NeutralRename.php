<?php

declare(strict_types=1);

namespace Drupal\neo_color;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Utility\UpdateException;

/**
 * Renames the `base` palette and scheme role to `neutral` in stored config.
 *
 * A palette's machine name becomes a Tailwind color, so `base` made
 * `text-base` a color and took Tailwind's 1rem font size away. neo_color 2.0
 * calls the palette and the role `neutral`. This moves a site's config over:
 *
 * - the retired `neutral` palette (Tailwind's fixed grays) is deleted, unless
 *   the site uses it, in which case nothing changes and the update stops;
 * - the `base` palette becomes `neutral`, keeping its shades and settings;
 * - every scheme's `base` role becomes `neutral`, and a role pointing at the
 *   `base` palette points at `neutral`;
 * - a palette whose content color comes from `base` takes it from `neutral`;
 * - a stored color element value anywhere in config moves over: `base-900`
 *   becomes `neutral-900`, `base-content` `neutral-content`, and the rgb
 *   format's `rgb(var(--color-base-900))` reads `--color-neutral-900`.
 *
 * Templates and CSS are not touched: `drush neo:color:migrate-neutral` does
 * those, and the site's assets must be rebuilt afterwards.
 */
final class NeutralRename {

  /**
   * A color element value naming a base color: `base-900`, `base-content`.
   */
  private const SHADE_VALUE = '/^base-((0|50|[1-9]00|950)(-content)?|content|hover(-content)?)$/';

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Runs the rename.
   *
   * @return string[]
   *   What changed, one line per kind of change.
   *
   * @throws \Drupal\Core\Utility\UpdateException
   *   When the site uses the retired `neutral` palette.
   */
  public function run(): array {
    $base = $this->configFactory->getEditable('neo_color.neo_pallet.base');
    if ($base->isNew()) {
      return ['No `base` palette: nothing to rename.'];
    }
    $this->assertNeutralIsUnused();

    $messages = [];
    $old = $this->configFactory->getEditable('neo_color.neo_pallet.neutral');
    if (!$old->isNew()) {
      $old->delete();
      $messages[] = 'Deleted the retired `neutral` palette (fixed grays, disabled).';
    }

    $this->configFactory->rename('neo_color.neo_pallet.base', 'neo_color.neo_pallet.neutral');
    $palette = $this->configFactory->getEditable('neo_color.neo_pallet.neutral');
    $palette->set('id', 'neutral');
    if ($palette->get('label') === 'Base') {
      $palette->set('label', 'Neutral');
    }
    $palette->save(TRUE);
    $messages[] = 'Renamed the `base` palette to `neutral`.';

    $schemes = $this->renameSchemeRoles();
    $messages[] = sprintf('Moved the `base` role to `neutral` in %d scheme(s).', $schemes);

    $palettes = $this->renameContentPallets();
    if ($palettes) {
      $messages[] = sprintf('%d palette(s) now take their content color from `neutral`.', $palettes);
    }

    $values = $this->renameShadeValues();
    if ($values) {
      $messages[] = 'Rewrote stored `base-*` colors to `neutral-*` in: ' . implode(', ', $values) . '.';
    }

    foreach (['neo_pallet', 'neo_scheme'] as $entity_type) {
      $this->entityTypeManager->getStorage($entity_type)->resetCache();
    }
    Cache::invalidateTags(['config:neo_pallet_list', 'config:neo_scheme_list']);

    $messages[] = 'Rebuild the theme assets (`npm run deploy`, or `drush neo:build` per scope), and run `drush neo:color:migrate-neutral` over themes and custom modules: `base-*` utilities no longer generate.';
    return $messages;
  }

  /**
   * Stops when the site relies on the retired `neutral` palette.
   *
   * Renaming `base` over it would silently recolor whatever uses it.
   */
  private function assertNeutralIsUnused(): void {
    $neutral = $this->configFactory->get('neo_color.neo_pallet.neutral');
    if ($neutral->isNew()) {
      return;
    }
    if ($neutral->get('status')) {
      throw new UpdateException('neo_color 2.0 renames the `base` palette to `neutral`, but this site has its own enabled `neutral` palette. Rename or disable that palette (and move anything using `neutral-*` classes to the new name) before running this update.');
    }
    foreach ($this->configFactory->listAll('neo_color.neo_scheme.') as $name) {
      $scheme = $this->configFactory->get($name);
      foreach (SchemeInterface::PALLETS as $role) {
        $key = $role === 'neutral' ? 'base' : $role;
        if ($scheme->get($key) === 'neutral') {
          throw new UpdateException(sprintf('neo_color 2.0 renames the `base` palette to `neutral`, but scheme %s uses the existing `neutral` palette for its %s role. Point that role at another palette before running this update.', $scheme->get('id'), $key));
        }
      }
    }
  }

  /**
   * Moves each scheme's `base` key to `neutral`, keeping the key order.
   *
   * @return int
   *   The number of schemes changed.
   */
  private function renameSchemeRoles(): int {
    $count = 0;
    foreach ($this->configFactory->listAll('neo_color.neo_scheme.') as $name) {
      $config = $this->configFactory->getEditable($name);
      $data = $config->getRawData();
      if (!array_key_exists('base', $data)) {
        continue;
      }
      $renamed = [];
      foreach ($data as $key => $value) {
        if (in_array($key, ['base', ...SchemeInterface::PALLETS], TRUE) && $value === 'base') {
          $value = 'neutral';
        }
        $renamed[$key === 'base' ? 'neutral' : $key] = $value;
      }
      $config->setData($renamed)->save(TRUE);
      $count++;
    }
    return $count;
  }

  /**
   * Points palettes whose content color comes from `base` at `neutral`.
   *
   * @return int
   *   The number of palettes changed.
   */
  private function renameContentPallets(): int {
    $count = 0;
    foreach ($this->configFactory->listAll('neo_color.neo_pallet.') as $name) {
      $config = $this->configFactory->getEditable($name);
      if ($config->get('content.pallet') === 'base') {
        $config->set('content.pallet', 'neutral')->save(TRUE);
        $count++;
      }
    }
    return $count;
  }

  /**
   * Rewrites stored color values in any config.
   *
   * A color element stores `base-900`, or with its rgb/rgba format
   * `rgb(var(--color-base-900))`. Only an exact color value or a
   * `--color-base` variable matches, so unrelated strings that merely start
   * with "base-" are left alone.
   *
   * @return string[]
   *   The names of the config objects changed.
   */
  private function renameShadeValues(): array {
    $changed = [];
    foreach ($this->configFactory->listAll() as $name) {
      $config = $this->configFactory->getEditable($name);
      $data = $config->getRawData();
      $count = 0;
      array_walk_recursive($data, function (&$value) use (&$count) {
        if (!is_string($value)) {
          return;
        }
        if (preg_match(self::SHADE_VALUE, $value)) {
          $value = 'neutral' . substr($value, 4);
          $count++;
        }
        elseif (str_contains($value, '--color-base')) {
          $renamed = preg_replace('/--color-base(?!\w)/', '--color-neutral', $value);
          if ($renamed !== $value) {
            $value = $renamed;
            $count++;
          }
        }
      });
      if ($count) {
        $config->setData($data)->save(TRUE);
        $changed[] = $name;
      }
    }
    return $changed;
  }

}
