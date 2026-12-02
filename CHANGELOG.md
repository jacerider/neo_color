# Changelog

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
