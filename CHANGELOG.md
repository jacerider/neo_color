# Changelog

## 2.0: the `base` palette and scheme role are now `neutral`

**Breaking.** A palette's machine name becomes a Tailwind color, so the `base` palette made
`text-base` a color (its 500 shade) and Tailwind's `text-base` font size (1rem) did not exist.
neo_color 2.0 calls the palette and the scheme role `neutral`: `bg-neutral-0`,
`text-neutral-900`, `--color-neutral-*`, `Scheme::getNeutral()`. There are no `base-*` aliases,
and bare `text-base` is Tailwind's 1rem again.

- **Update hook `neo_color_update_20001`** renames the `base` palette to `neutral` (shades and
  settings kept), moves every scheme's `base` role to `neutral`, points palettes whose content
  color came from `base` at `neutral`, and rewrites stored color values in any config (for example
  `neo_loader.settings`): `base-900` and `base-content` become `neutral-900` and
  `neutral-content`, and the color element's rgb format `rgb(var(--color-base-900))` reads
  `--color-neutral-900`. The shipped `neutral` palette
  (Tailwind's fixed grays, disabled by default) is retired: the update deletes it, and stops
  without changing anything if a site has it enabled or a scheme uses it.
- The gray-family fallback (`gray`, `slate`, `zinc`, `stone` alias the neutral palette when not
  enabled) no longer lists `neutral`, which is the palette itself.
- `drush neo:color:schemes` / `neo:color:scheme` fields: `base` is `neutral`, `pallet_base` is
  `pallet_neutral`, `base_content` is `neutral_content`.
- Templates and CSS are not migrated by the update: run `drush neo:color:migrate-neutral`, then
  rebuild the assets. `base` stays a refused palette name.
- **`drush neo:color:migrate-neutral [path ...] [--write]`** is the codemod. Without paths it
  covers the site's own code (every theme outside `themes/contrib`, `modules/custom`,
  `profiles/custom`) and also reports `base` tokens in exported config and component tree props;
  with paths it covers just those, so a package migrates on its own. It is a dry run unless
  `--write` is given. It rewrites palette utilities under any variant, `!` or opacity
  (`md:hover:bg-base-100/50`), neo_base's color-taking button and form field utilities (`btn-base`,
  `btn-outline-base`, `btn-text-base`, `form-item-base-base-0`, `form-item-border-base-300`),
  neo_base's form field color family (`--form-item-base*`, `bg-form-item-base-50`, renamed
  `form-item-neutral`), the bare `bg-base` forms, `--color-base*` variables and strings
  that are exactly a shade value (`'base-900'`). A bare `text-base` is judged by its class list:
  a font size beside it means it was the color (`text-neutral`), a color beside it means it was
  the 1rem size (kept); a ternary branch is also judged by the branches it stands in for, and
  undecided ones become the color they render today and are listed as `review`. Class names
  assembled in code, unrecognized `base-` tokens, literal `'base'` near color code and generated
  files are listed as `manual` and never written. Rows filter by status: `--filter=review`.
  Changelogs and architecture decision records are never touched: they keep the names they were
  written with.
- **`drush neo:color:migrate-neutral --check`** writes nothing, lists only what 2.0 no longer
  generates (`base` utilities and variables, stored `base-*` values, `form-item-base`, generated
  files still holding them) and exits 1 when there is any, for CI. Bare `text-base` is not
  counted: it is the 1rem size now.
- **`drush neo:alchemist:validate`** warns on a component that still uses a `base` color, with
  each replacement, file and line, while neo_alchemist is enabled.

### Upgrading from 1.x (together with neo_alchemist 3.0)

neo_color 2.0 ships with neo_alchemist 3.0 and the migrated neo_* packages (neo, neo_theme,
neo_build, neo_commerce, neo_icon, neo_loader, neo_modal, neo_search, neo_seo, neo_toolbar,
neo_tooltip), which require `jacerider/neo_color: ^2`. One upgrade window covers both releases:

1. **Snapshot first** (`ddev snapshot`) and record the pages you will compare: the home page, a
   page per content type, a form, an admin page and the Alchemist editor.
2. **Update the packages together**: `composer update 'jacerider/neo*' -W`.
3. **`drush updatedb`.** `neo_color_update_20001` moves the config. If it stops because the site
   uses the old `neutral` palette, rename or disable that palette first (see above).
4. **Migrate the source:** `drush neo:color:migrate-neutral` (dry run), read the `review` rows
   (a bare `text-base` that may have meant 1rem: keep it as `text-base` if so) and the `manual`
   ones, then `--write`. Fix what it reports in exported config and component props by hand.
   Sites that set `--form-item-base*` or use `form-item-base-*` / `btn-base` get those renamed
   too.
5. **Then neo_alchemist 3.0's migration:** `drush neo:alchemist:defaults`, `--styles` /
   `--fix`, `drush neo:alchemist:validate --all` (its CHANGELOG, "Upgrading from 2.x").
6. **Rebuild:** `npm run deploy` (or `drush neo:build front` and `drush neo:build back`), then
   `drush cr`.
7. **Compare** the recorded pages. Expect no difference beyond a bare `text-base` that meant
   1rem now being 1rem; the coss pilot compared the computed styles of 55 pages and found none.
8. **Check:** `drush neo:color:migrate-neutral --check` and `drush neo:alchemist:validate --all`
   report nothing left.
9. **Export and deploy:** `drush cex`, commit the config with the theme files and the rebuilt
   assets. Production runs `drush updatedb` and imports the config as usual.

## Fixed role colors that no scheme re-scopes

**Each scheme role (`primary`, `secondary`, `accent`, `base`) has a fixed twin,
`{role}-fixed`** (`text-accent-fixed-500`, `bg-primary-fixed-500/40`,
`text-accent-fixed-500-content`, ...). Numbered role shades follow the scheme: a
scheme can give a role another palette, and dark schemes transform ramps, so
inside a dark scheme `accent-500` can be a different color. A brand color that must
look the same everywhere, such as gold text over a photo, had no token and was
hard-coded as a hex, which does not follow the palette.

The fixed twin reads root-only variables (`--color-{role}-fixed-{shade}`, plus the
bare, `-content` and `-hover` forms) that schemes and `.scheme--reset` never
re-scope, so it is identical in every scheme and still follows the palette when it
changes. Use it on media or a fixed fill, not as text on the scheme surface, where
it can fail contrast.

## New palettes cannot take a Tailwind utility name

**A palette named after a Tailwind utility silently broke one of the two.** A palette's
machine name becomes a Tailwind color, so it is the suffix of every color utility:
`text-<name>`, `bg-<name>`, `border-<name>`, `shadow-<name>`. A palette called `lg` would have
turned `text-lg` from a font size into a color; `dashed` would have done the same to
`border-dashed`. The palette form now refuses such a machine name for a **new** palette
(`PalletNameClash`): font and shadow sizes, text alignment and wrapping, line styles,
background keywords, border sides, color keywords, and purely numeric names.

Existing palettes are not re-checked. That includes the locked `base`: on a Neo site
`text-base` is the base color (the 500 shade), not Tailwind's 1rem font size. Write
`text-[1rem]` for the size and `text-base-500` for the color.
