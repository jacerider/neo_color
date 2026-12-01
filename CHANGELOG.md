# Changelog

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
