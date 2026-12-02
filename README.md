INTRODUCTION
------------

Provide color pallets and shades for use within the Neo themes.

REQUIREMENTS
------------

This module requires jacerider/neo_build and Drupal core.

INSTALLATION
------------

Install as you would normally install a contributed Drupal module. Visit
https://www.drupal.org/node/1897420 for further information.

DRUSH COMMANDS
--------------

`neo:color:schemes` (alias `neoc-schemes`) — list the enabled color schemes: id,
label, CSS selector, and whether each is dark/colorized. Supports `--format=json`
for machine parsing.

```bash
drush neo:color:schemes
```

`neo:color:migrate-neutral` (alias `neoc-neutral`) — moves themes and modules from
the `base` palette to `neutral` (see UPGRADING TO 2.0). A dry run by default;
`--write` applies it, `--check` exits non-zero when anything is left (for CI).

```bash
drush neo:color:migrate-neutral                 # the site's themes and custom modules
drush neo:color:migrate-neutral web/themes/custom/mytheme --write
drush neo:color:migrate-neutral --check
```

UPGRADING TO 2.0
----------------

2.0 renames the `base` palette and scheme role to `neutral`, so `text-base` is
Tailwind's 1rem font size again. There are no `base-*` aliases. Upgrade with
neo_alchemist 3.0 and the other neo_* packages, in the order the CHANGELOG's 2.0
entry gives: `drush updatedb` moves the config, `drush neo:color:migrate-neutral`
moves the source, then rebuild the assets.

## Pallet Shades

Each pallet has the following shades:

50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950

These shades can be used like:

```html
<div class="bg-primary-500 text-primary-500-content" />
```

## The "0" neutral shade

The neutral pallet has an additional shade of "0": the scheme's surface (white in
a light scheme). Use it rather than something like bg-white.

```html
<div class="bg-neutral-0" />
```

SCHEMES
-------

Color schemes allow you to override the neutral/primary/secondary/accent pallet
with a different pallet.

## Dark Mode

If dark mode is enabled for a pallet, the pallet shades will be reversed.

## Colorize Mode

If colorize mode is enabled for a scheme, the neutral pallet shades are
re-tinted toward the brand's 500 shade.

## Tailwind Scheme Variants

Variants are provided for each scheme as well as 'dark' and 'colorized' schemes.

```html
<div class="scheme-primary-solid-dark">
  <div class="bg-primary-500 primary-solid-dark:bg-secondary-500">
    Will set background to secondary color when .scheme-primary-solid-dark is
    on a parent or self.
  </div>
  <div class="bg-primary-500 dark:bg-secondary-500">
    Will set the background to secondary color when any "dark" scheme
    class exists on a parent or self.
  </div>
  <div class="bg-primary-500 color:bg-secondary-500">
    Will set the background to secondary color when any "colorized" scheme
    class exists on a parent or self.
  </div>
</div>
```

## A color no scheme changes

Every role color follows the scheme: numbered shades take the scheme's palette
and ramp, and the bare token (`bg-primary`) is contrast-picked per scheme. For a
brand color that must look the same in every scheme (gold over a photo), use the
role's fixed twin, `{role}-fixed-{shade}`, read from root-only variables.

```html
<div class="scheme-primary-solid">
  <div class="bg-primary-500">Follows the scheme.</div>
  <div class="bg-primary-fixed-500">The root primary 500 in every scheme.</div>
</div>
```

## MAINTAINERS

Current maintainers for Drupal 10:

- Cyle Carlson (jacerider) - https://www.drupal.org/u/jacerider
