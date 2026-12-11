# Block edits: Attributes

Details for `leitvia-page`, `leitvia-maintain` and `leitvia-a11y`: what `attributes` of an edit takes per block type, in `leitvia/update-block`, per block in `leitvia/update-content` and in the edits of a pattern. Other block types: [index](block-edits.md).

Attributes come from `leitvia/list-blocks`. Per block type:

- **core/heading:** its `level`, 1 to 6.
- **core/heading, core/paragraph:** `textColor` (`ink`, `ink-muted` or `accent`), `fontSize`, `fontFamily` (a font role of the theme: `body`, `heading`, `mono`, `ui` or `accent`) and `textAlign` (`left`, `center` or `right`).
- **core/query:** `query` with `perPage`, `pages`, `offset`, `postType`, `order`, `orderBy`, `sticky`, `inherit` (`perPage` counts with `inherit` false), `taxQuery` with term IDs as core saves it (`{"category":[12]}`, IDs from `terms_of` of `leitvia/list-content`) and the keys add-ons list in `leitvia/list-blocks`; and `namespace`, the variation a query belongs to, such as `my-plugin/events` (edits of `query` need none, it stays).
- **core/video:** `tracks`, each with `id`, `kind`, `srclang` and `label`; its file, poster, controls and preload come from the field `video` of the edit.
- **leitvia/timeline-item:** `date` (`YYYY`, `YYYY-MM` or `YYYY-MM-DD`, empty for a free label), `dateLabel` and `heading`.
- **leitvia/timeline:** `className` `is-style-horizontal` sets the entries side by side from tablet width, the year large above heading and text and the line along the top (on phones the vertical line stays). For three to six milestones of a company history; more stay vertical. A heading centred above the horizontal timeline (no introduction beside it): `className` `is-style-stacked` on the `core/columns` of `leitvia-studio/content-timeline`, so the introduction stands centred above the timeline over the whole width; `remove` the lead and the link of the introduction when the heading says enough.
- **Every block that lists them:** `leitviaAnimation` and `leitviaMotion`, also next to other attributes; `null` removes either.
- **Every core block with registered block styles:** `className` (`is-style-<name>`; `null` removes the style and keeps other classes; up to three styles that combine, space separated, such as `is-style-sticky-header-desktop is-style-overlay-header`). A `core/paragraph` also takes the contract class `leitvia-card-cta` there (the call at the foot of a static card), alone or beside its style; other classes are refused. `core/heading` has the style `is-style-eyebrow` for a short label that is a heading of its own (the h2 of a footer column).
- **Fixed styles away:** `style: null` takes the fixed styles of a block out of its comment and its markup (inline colors, spacing, sizes of older content), so it follows the theme again; other values of the element, such as the width of a column, stay. On a button only `{"color": null}`.
- **core/group with a light ground:** `backgroundColor` `surface`, `surface-alt` or an extra surface (`surface-extra-<name>`).
- **core/navigation:** `overlayMenu` (`never`, `mobile` or `always`: always shows the menu button on every width), `overlayBackgroundColor` and `overlayTextColor` (`surface`, `surface-alt`, `ink`, `accent`, `on-accent` or `surface-extra-<name>`), `hasIcon` (false shows the word Menu, or the word of `text`) and `icon` (`handle` or `menu`). No overlay colors when the menu opens the template part `navigation-overlay`: its groups take `backgroundColor` with `textColor` as a pair of roles (`surface`, `surface-alt` or an extra surface with `ink`, `ink` with `surface` for a dark menu, `accent` with `on-accent`; `textColor` may be left out).
- **core/quote:** `fontSize`, so the quotes of a row match (`null` for the size of the theme).
- **core/button:** `fontSize`, such as a larger shape button; `style` `{"color": null}`, which removes fixed colors (`style.color` of older content), or `backgroundColor` and `textColor` as a pair of roles (`accent` with `on-accent`, `ink` with `surface`, `surface` with `ink`; `null` for both gives the colors of the theme).
- **core/post-featured-image:** `aspectRatio` (`auto`, `1`, `4/3`, `3/4`, `3/2`, `2/3`, `16/9` or `9/16`) and `sizeSlug` (an image size of the site).
- **core/column:** `width` in percent, such as `66.66%` (`null` shares the free space), set for all columns of the row together.
- **Blocks of Studio or an add-on** whose `supports` in `leitvia/list-blocks` name `color.text` or `typography.fontSize`, such as `leitvia/icon` and `leitvia/icon-list`: `textColor` with a color role and `fontSize` (`null` removes either).
- **core/cover:** `minHeight` in vh, 30 to 100, and `focalPoint`, `x` and `y` from 0 to 1, the part of the photo that stays in view where the cover crops it, as on phones (`null` for the middle).
- **Every block whose `supports.align` in `leitvia/list-blocks` names the value:** `align` (`null` removes it).
- **core/image:** also `width`, `height`, `aspectRatio`, `scale`, `sizeSlug`, `linkDestination`, `href`, `lightbox` (`null` removes one).

`null` puts any attribute back to its default, such as `{"label": null}`: one of the block comment is left out, one kept in the markup takes the default of its block type. `null` for an attribute the block does not have changes nothing.
