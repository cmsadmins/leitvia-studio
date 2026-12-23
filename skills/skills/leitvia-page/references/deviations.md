# Deviations from a design

A design file, a Figma frame or the brand rules of a site often differ from the closest pattern in small ways: a line, a hover, a size between two steps, a marker, the order inside a cell. Decide each one in this order and stop at the first answer that holds.

## Decision path

1. **The site can do it already.** A pattern, a block style of `blockStyles`, an attribute or an edit ([text edits](block-edits-text.md), [layout edits](block-edits-layout.md), [composition](composition.md#edits)) gives the result: use it. Look in `leitvia/list-patterns` (with `role`, `tone`, `layout`) and in the block styles of `leitvia/get-contract` before you call anything missing.
2. **Only the look differs.** The pattern fits in structure and content, and the difference is a matter of look alone: a line or border, a color from a role, spacing, a size, a hover or focus state, the arrangement of blocks inside the pattern. That is a **site style** for the child theme Leitvia Child. Build the page with the pattern as it is. When the site has `write-custom-code` (an add-on that brings it names it in its own skill), write the site style through it ([match a design](#match-a-design-one-to-one)). Without it you never write CSS, a file or a theme yourself; the operator adds the rule to `assets/css/site.css` of the child theme ([operator steps](../../../workflows/new-site-operator.md#site-styles-in-the-child-theme)).
3. **Function or structure is missing, or every site would want it.** A block, a setting, a field, an interaction, a layout no pattern has, or a look that would suit every site of the theme: a finding for Leitvia, the product. Until it exists, take the closest pattern and name the gap in your report.

A new pattern of your own (skill `leitvia-pattern`) comes only after step 2 failed: the structure differs, not the look. When the structure of a pattern changes for every page, change the pattern and roll the change out to its pages as the skill `leitvia-pattern` describes; a copy never follows its pattern by itself.

## What a site style is not

A site style changes the look of a pattern that is on the page. It never builds the page. These are wrong, also where a file would take them:

- A page, template or template part of your own (front page, single post, archive, header, footer) with classes of your own. Pages come from `leitvia/compose-page`, templates and parts from `leitvia/update-template` and `leitvia/update-template-part`, the menu from `leitvia/update-navigation`; a menu is never a paragraph of links.
- Script that builds a section, carries HTML or embeds fonts or images as Base64. Fonts go into the font library (`leitvia/install-font`), images into the media library, interaction into a block or a pattern.
- CSS for content: a rule per post, per anchor on many pages, or a stylesheet that grows with every page. A site style is a handful of rules; when it grows past a few hundred lines, the look belongs in tokens, a block style or a finding for Leitvia.

A shared file (the site stylesheet) is read before each write, and the write builds on the version you read: send its hash as `base_hash` where the ability takes one, and when another writer changed it in between, read again and merge; never overwrite their part.

## A site style finding

Write it so the operator can copy it without a question:

- **Type:** site style.
- **Where:** the page and the section (pattern slug), and the block it targets.
- **Selector:** a block style (`.is-style-grid-net`), a block class (`.wp-block-leitvia-marquee`) or both, with the structure below it (`.is-style-grid-net > .wp-block-group`). Never a generated ID or class (`wp-container-*`, `wp-elements-*`, a block ID, an anchor), never a page ID (`.page-id-12`); those change with the next edit or apply to one page only.
- **Effect:** what changes, in one sentence, and the state (always, hover, focus, from 782 px).
- **Values:** role custom properties only, for example `var(--wp--preset--color--accent)`, `var(--wp--preset--spacing--l)`, `var(--wp--preset--font-size--heading-m)`. No hex value, no `!important`, nothing from another host. A value between two steps is a `calc()` or `color-mix()` of roles.
- **Rules that stay:** motion only under `prefers-reduced-motion: no-preference`; the focus ring of Leitvia stays visible; every text keeps a contrast of at least 4.5:1 on its ground.

Examples:

| Deviation in the design | Site style |
|---|---|
| Cells of a grid with a thin line in the accent | `.is-style-grid-net`: line color `var(--wp--preset--color--accent)` in place of the line of the theme |
| Eyebrow above headings underlined in the accent | `.is-style-eyebrow`: `text-decoration: underline var(--wp--preset--color--accent)`, `text-underline-offset: 0.3em` |
| Heading a size between `heading-l` and `display` | `.wp-block-group.is-style-inverse h2`: `font-size: calc((var(--wp--preset--font-size--heading-l) + var(--wp--preset--font-size--display)) / 2)` |
| Marquee statements in the muted ink | `.wp-block-leitvia-marquee`: `color: var(--wp--preset--color--ink-muted)` |

## Match a design one to one

For a design the person brings (canvas, HTML, image, Figma) on a site with `write-custom-code`. The design is the target, and a difference nobody asked for is a fault, not a finding.

1. **Structure from patterns.** Per section the pattern with the same columns, order and place of the image. Remove, repeat, insert and move blocks until the parts are those of the design; an element no pattern has (a small box, a row of icons, a mosaic) is a group of core blocks inserted next to its neighbor.
2. **Values from the token set:** colors, fonts, sizes, corners, spacing.
3. **The rest is a site style.** Blocks take no class of their own (`className` takes block styles only) and many take no `style`, so capitals, weights, widths and overlaps of one section hang on an `anchor`: set it on the outer block of the section (edit or `leitvia/update-block` with `anchor`, such as `acme-hero`) and write `#acme-hero h1 { text-transform: uppercase; }` into `assets/css/site.css`. For these rules the anchor and fixed values are allowed; what repeats on every page stays on a block style.
4. **Compare and fix,** at 1440 and 390 px, until nothing is left. The score of the composition and the order of tones do not count against the design; contrast, focus and alt texts do. Send `design` with the reason (the design file, who approved it) in `leitvia/compose-page` or `leitvia/set-page-structure`: the composition check then holds no write of the page back for a low score, and `leitvia/check-composition` names the reason as `design`.

## Before the first site style

Site styles need Leitvia Child as the active theme. With Leitvia Pro it is by default; where it is not, `activate-custom-code` with `target` `theme` and `active` true switches it on. `leitvia/get-site-health` shows it: `theme.slug` is `leitvia-child` and `theme.parent` is `Leitvia`. With `theme.slug` `leitvia` and no such ability, add to the finding that the operator installs and activates Leitvia Child first. Leitvia Studio carries global styles, the token set and edited templates and parts over.

Collect the site style findings of a run in one list in your report (or in the findings file of the project) and go on with the page; they block nothing.
