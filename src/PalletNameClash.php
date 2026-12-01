<?php

declare(strict_types=1);

namespace Drupal\neo_color;

/**
 * Knows which palette names Tailwind already uses for something else.
 *
 * A palette's machine name becomes a color in the Tailwind theme, so every
 * color utility takes it as a suffix: `text-<name>`, `bg-<name>`,
 * `border-<name>`, `shadow-<name>` and the rest. When Tailwind already has a
 * utility of that name, the two collide and one of them silently loses. The
 * `base` palette is the standing example: `text-base` is the base color on a
 * Neo site, so Tailwind's 1rem font size is unavailable, and templates that
 * meant the size got the color instead.
 *
 * New palettes are refused these names. Existing ones (`base`) keep working.
 *
 * Stateless, so it can be asserted directly without a container.
 */
final class PalletNameClash {

  /**
   * Names Tailwind uses after a color utility prefix, and what they mean.
   */
  private const RESERVED = [
    // Font and shadow sizes: text-lg, shadow-md.
    '2xs' => 'shadow-2xs (a shadow size)',
    'xs' => 'text-xs (a font size)',
    'sm' => 'text-sm (a font size)',
    'base' => 'text-base (a font size)',
    'md' => 'shadow-md (a shadow size)',
    'lg' => 'text-lg (a font size)',
    'xl' => 'text-xl (a font size)',
    '2xl' => 'text-2xl (a font size)',
    '3xl' => 'text-3xl (a font size)',
    '4xl' => 'text-4xl (a font size)',
    '5xl' => 'text-5xl (a font size)',
    '6xl' => 'text-6xl (a font size)',
    '7xl' => 'text-7xl (a font size)',
    '8xl' => 'text-8xl (a font size)',
    '9xl' => 'text-9xl (a font size)',
    'inner' => 'shadow-inner (an inset shadow)',
    // Text alignment, wrapping and overflow.
    'left' => 'text-left (text alignment)',
    'center' => 'text-center (text alignment)',
    'right' => 'text-right (text alignment)',
    'justify' => 'text-justify (text alignment)',
    'start' => 'text-start (text alignment)',
    'end' => 'text-end (text alignment)',
    'wrap' => 'text-wrap (text wrapping)',
    'nowrap' => 'text-nowrap (text wrapping)',
    'balance' => 'text-balance (text wrapping)',
    'pretty' => 'text-pretty (text wrapping)',
    'ellipsis' => 'text-ellipsis (text overflow)',
    'clip' => 'text-clip (text overflow)',
    // Line styles: border-dashed, outline-none, decoration-wavy.
    'solid' => 'border-solid (a line style)',
    'dashed' => 'border-dashed (a line style)',
    'dotted' => 'border-dotted (a line style)',
    'double' => 'border-double (a line style)',
    'wavy' => 'decoration-wavy (a line style)',
    'hidden' => 'border-hidden (a line style)',
    'none' => 'border-none, shadow-none, bg-none',
    'auto' => 'accent-auto, decoration-auto, bg-auto',
    'inset' => 'ring-inset',
    // Backgrounds: bg-cover, bg-fixed, bg-top.
    'fixed' => 'bg-fixed (background attachment)',
    'local' => 'bg-local (background attachment)',
    'scroll' => 'bg-scroll (background attachment)',
    'cover' => 'bg-cover (background size)',
    'contain' => 'bg-contain (background size)',
    'repeat' => 'bg-repeat (background repeat)',
    'round' => 'bg-round (background repeat)',
    'space' => 'bg-space (background repeat)',
    'top' => 'bg-top (background position)',
    'bottom' => 'bg-bottom (background position)',
    // Border, divide and outline sides: border-x, divide-y, border-t.
    'x' => 'border-x, divide-x',
    'y' => 'border-y, divide-y',
    't' => 'border-t',
    'r' => 'border-r',
    'b' => 'border-b',
    'l' => 'border-l',
    's' => 'border-s',
    'e' => 'border-e',
    // Color keywords Tailwind defines itself.
    'inherit' => 'text-inherit (a color keyword)',
    'current' => 'text-current (a color keyword)',
    'transparent' => 'bg-transparent (a color keyword)',
  ];

  /**
   * What a palette name would collide with, if anything.
   *
   * @param string $name
   *   The palette machine name.
   *
   * @return string|null
   *   The Tailwind utility the name collides with, or NULL when it is free.
   *   A purely numeric name always collides: `border-2`, `ring-4`,
   *   `stroke-1` are widths.
   */
  public static function find(string $name): ?string {
    if (isset(self::RESERVED[$name])) {
      return self::RESERVED[$name];
    }
    if (ctype_digit($name)) {
      return sprintf('border-%s (a width)', $name);
    }
    return NULL;
  }

}
