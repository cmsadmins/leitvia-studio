# Designing without a site or Figma

For a design made before a site is connected, in a design canvas, a mockup tool or as images: everything drawn must map 1:1 to tokens, patterns, blocks and block styles of Leitvia, so the build later only fills them. With a connected site, `leitvia/get-contract`, `leitvia/list-patterns` and `leitvia/list-blocks` are the source and win over these files; with Figma and its pattern library use the skill leitvia-figma.

Sources without a site: [token steps](tokens.md#token-steps) (every color role, font size, font family, spacing, radius and shadow with its default value), [optional roles](tokens.md#button-and-band-colors), [widths](widths.md), and the generated [index of blocks, block styles and patterns](../../leitvia-page/references/blocks.md).

## 1. Token map first

Before the first frame, write the token map: one line per role with its value for this brand. Name every canvas variable, color swatch, text style and spacing exactly like the slug, never "Gold" or "Primary":

| Canvas name | Role | Note |
|---|---|---|
| `surface`, `surface-alt` | Page ground, tinted band and cards | |
| `ink`, `ink-muted` | Text, secondary text | `ink-muted` 4.5:1 on both surfaces |
| `accent`, `on-accent` | Links, prices, eyebrows; text on an accent ground | text, 4.5:1 |
| `stroke`, `focus` | Rules and borders; focus ring | focus 3:1 |
| `success`, `warning`, `danger` | Status | |
| `button`, `on-button`, `button-hover`, `on-button-hover` | Primary button when it differs from `ink` | optional |
| `band`, `band-button`, `on-band-button`, `band-accent` | Dark bands and what stands on them | optional |
| `highlight` | Decoration only: icon accents, rules, ornaments | never text |
| `fontFamily.heading`, `body`, `ui`, `mono`, `accent` | Headings, running text, buttons and navigation, code; `accent` a third face of the brand (the script of a logo) for one short line at a time, such as an eyebrow or "Since 1975", installed with `leitvia/install-font` | `accent` falls back to `heading`; only a token set names it, `set-variation` sets `heading` and `body` |
| `fontWeight.heading`, `heading-s`, `eyebrow` | Weights | optional |
| `fontSize.meta` to `display` | 7 text styles | |
| `spacing.xxs` to `xxxl` | 8 spacing steps | |
| `radius.none`, `s`, `m`, `l`, `pill`, `media` | Corners; `media` for every photo | |
| `shadow.subtle`, `raised` | Shadows | |

A value that fits no step is not a new token. Take the nearest step; when the design needs the value between two steps, it is a site style for the child theme ([deviations](../../leitvia-page/references/deviations.md)).

## 2. Contrast before drawing

Compute every pair of `contract.pairs` with the formula in [contrast](tokens.md#contrast) for the token map, before a frame uses the colors. Typical traps:

- A light brand color (gold, yellow, light green) on a light ground fails as text. It goes to `highlight` (decoration) and, for dark bands, to `band-button` or `band-accent`; `accent` takes a darker shade of the same hue that reaches 4.5:1 on `surface` and `surface-alt`. A dark set turns it around: the light color is `accent` on a dark `surface`.
- `ink-muted` and `stroke` from a style guide often fail on the brand's own ground.
- Button labels: `on-button` on `button`, `on-band-button` on `band-button`, 4.5:1 each.

Write the ratios next to the token map; the build checks them again with `leitvia/create-token-set`.

## 3. Fonts

Choose families that are bundled or in the collection `google-fonts` ([fonts](tokens.md#fonts)); a brand font needs its license and WOFF2 files. Check the cuts: a family with one weight sets `fontWeight.heading` and `heading-s` to that weight, a family without italics gets no italic text in the canvas ([font weights](tokens.md#font-weights)).

## 4. Every section is a pattern

Draw the page as a stack of sections, and name each frame after the pattern it is (`leitvia/hero-split-image`, `leitvia-studio/content-spotlight`). Pick from the [pattern lists](../../leitvia-page/references/blocks.md#patterns-of-the-theme) by area and role; follow the page rules: one hook at the top, no two sections of the same kind in a row, tones that alternate, every teaser card with a call to action at its foot ([composition](../../leitvia-page/references/composition.md)). A section no pattern covers takes the pattern with the closest columns and adds its own element inside; only a structure nothing comes near is a finding for a new pattern. The look of a section is free: colors, images, capitals, weights, overlaps, lines and gaps come from tokens and site styles ([match a design](../../leitvia-page/references/deviations.md#match-a-design-one-to-one)). Draw what the person would be proud of, not the bare pattern. Real photos, no gray boxes.

In an HTML or canvas design put the slug on the outer element of each section as `data-pattern="leitvia/hero-split-image"`, so the build reads it back.

## 5. Inside a section

| What the design shows | Leitvia |
|---|---|
| The layout and order of the pattern, other texts and images | The pattern with its content |
| A different look of a known element (card frame, eyebrow, checklist, rules between rows) | A block style of the [index](../../leitvia-page/references/blocks.md#block-styles), set as `is-style-<style>` |
| An element of its own (pricing table, bento grid, timeline, rating, annotated image, icon) | A block of Leitvia Studio from the same index, with its design attributes |
| A color, size, gap, radius or shadow | A slug of the token map |
| A line, hover, size between two steps that no style has | Site style for the child theme ([deviations](../../leitvia-page/references/deviations.md)) |
| A function or structure that nothing has | A finding for the product |

Text width is `contentSize`, wide bands `wideSize`, one left edge for every page ([widths](widths.md)); centered text only inside a fully centered band.

## 6. Hand over

The hand over to the build (skills leitvia-design and leitvia-page) is a list, not the drawing: the token map with values and ratios, the fonts with their cuts, per page the patterns in order with their texts and images, the block styles and blocks per section, and every site style or product finding with the frame it comes from.
