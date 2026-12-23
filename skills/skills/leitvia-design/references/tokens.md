# Token format, contrast and limits

Details for `leitvia-design`. Read "Format" before you change a `$value`, "Contrast" before you create the set, "Fonts" and "Limits" before your report.

## Roles

| Role | Typical brand value |
|---|---|
| `surface`, `surface-alt` | Page background and a tinted band |
| `ink`, `ink-muted` | Text and secondary text |
| `accent`, `on-accent` | Brand color for links and buttons, and the text on it |
| `stroke` | Borders and rules |
| `focus` | Keyboard focus ring |
| `success`, `warning`, `danger` | Status colors |

A dark set (`surface` darker than `ink`) keeps inverse bands dark, also on a light variation. There inverse lies on `surface-alt`, so prices, check marks and eyebrows keep the accent and muted text its color; on light palettes they take the band text color.

<!-- generated: token steps, node packages/leitvia-skills/tools/build-block-index.mjs -->
### Token steps

Every step of the theme with its default value (theme.json) and its purpose (`contract.roles`). A token set changes values, never the steps: there is no size between two steps and no ninth spacing. In a design, name each style, variable or swatch exactly like its slug (`heading-m`, `spacing l`, `radius s`).

| Group | Slug | Default value | Purpose |
|---|---|---|---|
| color | `surface` | #f7f4ee | Page background and default section background. |
| color | `surface-alt` | #efe9de | Tinted background for alternating sections, cards and bands. |
| color | `ink` | #1c1a17 | Body text, headings and primary buttons; also the background of dark bands, with surface as text color. |
| color | `ink-muted` | #57514a | Secondary text: lead paragraphs, captions, meta lines, dates. |
| color | `accent` | #2f5d50 | Links, eyebrows, hover states and at most one accent band per page. Primary buttons are ink; they take accent only on ink and inverse bands. |
| color | `on-accent` | #ffffff | Text and icons on accent backgrounds only. |
| color | `stroke` | #cfc6b6 | Rules, borders and dividers; also eyebrow text on ink bands. |
| color | `focus` | #1d4ed8 | Keyboard focus outline. Never use for decoration. |
| color | `success` | #2e6b3a | Text and icons for positive status messages (Success group style). |
| color | `warning` | #7a4f00 | Text and icons for cautionary status messages (Warning group style). |
| color | `danger` | #a3242b | Text and icons for errors and destructive actions. |
| fontSize | `meta` | 0.875rem | Captions, dates, meta lines and footnotes, usually in the ui font. Eyebrows and badges use their block styles instead. |
| fontSize | `body` | 1.0625rem to 1.1875rem (fluid) | Running text, the default size. |
| fontSize | `lead` | 1.1875rem to 1.375rem (fluid) | Intro paragraphs below a heading, h4 and large list items. |
| fontSize | `heading-s` | 1.375rem to 1.75rem (fluid) | h3 and card titles. |
| fontSize | `heading-m` | 1.625rem to 2.25rem (fluid) | h2 and large quotes. |
| fontSize | `heading-l` | 2rem to 3rem (fluid) | h1 in templates and section headings in patterns. |
| fontSize | `display` | 2.5rem to 4.5rem (fluid) | Hero headlines and large key figures; once per screen. |
| fontFamily | `body` | Newsreader, Georgia, serif | Running text, lead paragraphs and quotes. |
| fontFamily | `heading` | Newsreader, Georgia, serif | Headings, the site title and large figures. |
| fontFamily | `mono` | "IBM Plex Mono", ui-monospace, monospace | Code, terminal output and technical values. |
| fontFamily | `ui` | "Inter Tight", "Helvetica Neue", Arial, sans-serif | Buttons, navigation, eyebrows, badges, meta lines, form fields and shop controls; a sober sans. Token sets without it use body. |
| fontFamily | `accent` | var(--wp--preset--font-family--heading) | A display face of the brand for short lines only: an eyebrow, a claim or a line such as Since 1975 in the footer, set as fontFamily accent on a paragraph or heading; never for running text, buttons or navigation. Token sets without it use heading. |
| spacing | `xxs` | 0.25rem | Hairline gaps inside dense lists and meta rows. |
| spacing | `xs` | 0.5rem | Gap between label and value, button padding top and bottom. |
| spacing | `s` | clamp(0.75rem, 0.6rem + 0.5vw, 1rem) | Gap inside cards and between tightly related blocks. |
| spacing | `m` | clamp(1.25rem, 1rem + 1vw, 1.75rem) | Default block gap and side padding of the page. |
| spacing | `l` | clamp(2rem, 1.5rem + 2vw, 3rem) | Gap between groups inside a section and card padding. |
| spacing | `xl` | clamp(3rem, 2rem + 3vw, 4.5rem) | Default top and bottom padding of a section. |
| spacing | `xxl` | clamp(4rem, 2.5rem + 5vw, 7rem) | Airy sections and wide column gaps; hero padding. |
| spacing | `xxxl` | clamp(5rem, 3rem + 7vw, 10rem) | Rare dramatic pauses, at most once per page. |
| radius | `none` | 0 | Default for sections, cards, content boxes and badges. |
| radius | `s` | 0.125rem | Buttons, form fields and small controls. |
| radius | `m` | 0.5rem | Image corners inside cards, rarely. |
| radius | `l` | 1rem | Large media frames; use sparingly. |
| radius | `pill` | 999rem | Round portraits, avatars and switches only; never buttons or badges. |
| radius | `media` | 0 | Corner of every photo, the preset --wp--preset--border-radius--media that the theme applies; never a radius per image. |
| shadow | `subtle` | 0 1px 2px rgb(0 0 0 / 0.06), 0 2px 8px rgb(0 0 0 / 0.06) | Lift a card off a tinted background without drawing attention. |
| shadow | `raised` | 0 2px 6px rgb(0 0 0 / 0.05), 0 12px 24px rgb(0 0 0 / 0.07) | Overlays and elements that float above content, such as menus. |

Layout: text width (`contentSize`) 37rem, wide bands (`wideSize`) 80rem, one left edge for every page; a token set may set `size.content` and `size.wide` ([widths](widths.md)). Optional roles a set may add: colors `button`, `on-button`, `button-hover`, `on-button-hover`, `band`, `band-button`, `on-band-button`, `band-accent`, `highlight`, `accent-soft`, `on-accent-soft`; font weights `heading`, `heading-s`, `eyebrow`; `iconStroke`; `eyebrowCase` (`none` or `uppercase`).

Style variations (`contract.variations`): `warm-editorial-dark` (full, dark), `swiss-editorial-light` (full, light), `swiss-editorial-dark` (full, dark), `corporate-light` (full, light), `corporate-dark` (full, dark), `clay` (colors, light), `sage` (colors, light), `night` (colors, dark), `swiss` (typography), `corporate` (typography).
<!-- /generated: token steps -->

## Button and band colors

By default the primary button and the dark bands (Inverse block style) take `ink`, and a button on a dark band takes `accent`. A token set separates them with the optional roles of `optionalRoles` in `leitvia/get-contract`. Add only the ones the brand needs; a role you leave out keeps its fallback, and a set without any of them looks as before.

| Optional role | Falls back to | Sets |
|---|---|---|
| `button` | `ink` | Fill and border of the primary button on light surfaces |
| `on-button` | `surface` | Label on `button` |
| `band` | `ink` | Background of dark bands in a light set; `ink` stays the text color |
| `band-button` | `accent` | Fill and border of the primary button on dark bands and on accent bands such as `cta-banner` (there without it: `surface`) |
| `on-band-button` | `on-accent` | Label on `band-button` |
| `band-accent` | `surface` | Accent text on dark grounds ([dark pages](dark-pages.md)) |
| `highlight` | `accent` | A brand color too light for text (a yellow at 1.3:1 on paper; `accent` then takes a dark color that passes): icon accents, the border of `card-accent`, decorative underlines. No pair checks it; never text, ground or link color |
| `button-hover` | `accent` | Fill and border of the primary button on hover |
| `on-button-hover` | `on-accent` | Label on `button-hover` |
| `accent-soft` | `surface-alt` | Pale tint of `accent` for a hero, icon tile or highlighted card; the one optional role a group or column may take as `backgroundColor` |
| `on-accent-soft` | `ink` | Text on `accent-soft` (the theme sets it) |

Add each one as a color token next to `ink`, in the same value format:

```json
"button": { "$type": "color", "$value": { "colorSpace": "srgb", "components": [0.122, 0.373, 0.749], "hex": "#1f5fbf" } }
```

Example: a brand with mid blue buttons and white labels, near black blue text, deep blue bands and white buttons on them sets `ink` `#0b1b33`, `button` `#1f5fbf`, `on-button` `#ffffff`, `band` `#0b2a5b`, `band-button` `#ffffff` and `on-band-button` `#0b2a5b`.

- The set is then also checked against `optionalPairs`: the label on its button (4.5:1, here 6.1:1 and 14.0:1), and `surface`, `stroke` and the focus ring on `band`. A role you left out counts with its fallback, so `button` alone still needs `surface` to read on it.
- Hover is `button-hover` on `on-button-hover`, else `accent`. A `button` equal to `accent` needs a `button-hover` shade, or hover shows no change.
- `accent-soft` needs 4.5:1 for `on-accent-soft` and `accent`, 3:1 for the focus ring.
- `band` applies to the Inverse block style in a light set. A dark set keeps `surface-alt`, and a plain `ink` background stays `ink`.
- Outline buttons, form buttons of Gravity Forms and the token editor of Leitvia Studio do not know these roles yet: outline and form buttons keep `ink`, the editor keeps the roles when it saves but has no fields for them. Change them through `leitvia/create-token-set`.

## Font weights

Optional group `fontWeight`, numbers from 100 to 900: `heading` sets h1, h2, h4, h5 and h6 (such as 300), `heading-s` sets h3 and the titles of cards and features (without it h3 takes `heading`), `eyebrow` the block style Eyebrow (without it 500). Without the group the theme (400) or the style variation decides. Studio 1.3.52 and theme 1.2.57 or later.

A family with one weight only (a display serif such as Forum, 400 only) cannot show 600 or 700: the browser thickens the letters. Set `heading` and `heading-s` to the weight the family has and give emphasis through size and the `ui` family, not through bold. A family without an italic cut gives `font_no_italic`: no italic headings, quotes or eyebrows in it. Check the cuts of a family with `leitvia/list-fonts` before you choose it, and name what is missing in your report.

```json
"fontWeight": { "heading": { "$type": "fontWeight", "$value": 300 }, "heading-s": { "$type": "fontWeight", "$value": 600 }, "eyebrow": { "$type": "fontWeight", "$value": 700 } }
```

## Icon line width

Optional top-level token `iconStroke`, a number from 1 to 3: the line width of the Lucide icons of Leitvia Studio (icon and icon list) on their 24 grid, such as 1.5 for a lighter line that fits a light typeface. Without it the width is 2. The lead symbol of the Pro pattern `hero-symbol` draws 0.25 thinner.

```json
"iconStroke": { "$type": "number", "$value": 1.5 }
```

## Eyebrow case

Optional top-level token `eyebrowCase`: `none` sets eyebrows and badges as typed, without capitals and letter spacing, for labels in normal case. A child theme sets `settings.custom.eyebrowCase` `none` and `eyebrowTracking` `0` instead.

```json
"eyebrowCase": { "$value": "none" }
```

## Format

Copy the `document` of `leitvia/get-tokens` and change only `$value` entries. Keep every slug and add none, except the optional [button and band colors](#button-and-band-colors), [font weights](#font-weights) and [icon line width](#icon-line-width); see [`radius.media`](media-radius.md).

Colors as `{"colorSpace": "srgb", "components": [r, g, b], "hex": "#rrggbb"}` with components from 0 to 1; dimensions as `{"value": 1.5, "unit": "rem"}`; `clamp()` values through `$extensions` `com.leitvia` `css`, fluid font sizes through `com.leitvia` `fluid`, as in the document you started from. Long compounds (German) run an h1 over four lines at 390 px with the default floor of `fontSize.display` (2.5rem): set its `fluid` to `{"min": "2.125rem", "max": "4.5rem"}`.

## Extra surfaces

Extra surfaces go in `color.surface-extra`: at most eight color tokens, names of lowercase letters and hyphens (`mint`), digits only after a hyphen (`blue-2`, not `blue2`), label in `com.leitvia` `name`. `ink` needs 4.5:1 on each. Errors: `leitvia_studio_dtcg_extra_contrast`, `leitvia_studio_dtcg_extra_limit`, `leitvia_studio_dtcg_extra_slug`. Use them as a light ground, for a card, a section, a cover or the menu panel, `"backgroundColor":"surface-extra-mint"`, text `ink`. Links turn `ink` where `accent` is below 4.5:1 (`accent_on_extra`, class `has-ink-links` on the group).

## Contrast

For every entry of `pairs`, and of `optionalPairs` when the set carries one of its optional roles, compute the WCAG 2.2 ratio of `fg` on `bg`: relative luminance L of each color (sRGB channel c from 0 to 1, linear `c / 12.92` when c is at most 0.04045, else `((c + 0.055) / 1.055) ^ 2.4`; L = 0.2126 R + 0.7152 G + 0.0722 B), ratio = (L1 + 0.05) / (L2 + 0.05) with L1 the lighter one. A pair with `ring` passes when the better of `fg` on `bg` and `ring` on `bg` reaches `min`, and `fg` on `ring` reaches 3:1 (the double focus ring).

Check all pairs, not only the ones the brand guide mentions. Brand guides often list a muted text or border color that fails on the brand's own background.

Accent colors serve two jobs, and only one of them has a contrast duty. Text in a color (links, prices, eyebrows, labels) needs 4.5:1 on every ground it stands on, so it is `accent` (light grounds) or `band-accent` (dark bands). Decoration (icon accents, rules, the border of `card-accent`, ornaments) has none and is `highlight`. A light brand color such as gold or yellow on a light ground (gold `#c9a24b` on cream `#f5efe3` reaches about 2.1:1) is never text there: put it in `highlight` and `band-button` or `band-accent` for dark bands, and give `accent` a darker shade of the same hue that passes, or build a dark set where the light color is `accent` on a dark `surface`.

When `leitvia/create-token-set` is rejected with `leitvia_check_failed`, each finding names the pair, the ratio and the minimum (`accent on surface: 2.90:1, needs 4.5:1`) and a `fix`. Correct exactly once:

1. Change the brand side of the pair (usually `accent`, `ink-muted` or `stroke`), not `surface` or `ink`, unless the person said otherwise.
2. Keep the hue, darken on light surfaces, lighten on dark ones, in small steps until every failing pair of the finding list reaches its minimum by your own computation. One new value often fixes several findings (accent on surface, on surface-alt, on-accent on accent).
3. Send the corrected document once. Tell the person which value replaced which and the ratios it reaches.

Findings with severity `warning` (`font_not_bundled`; `leitvia_studio_dtcg_unknown_group`, see [widths](widths.md)) do not block; create and activate return them. Report them.

## Fonts

A token set gets font faces when its first family is available on the site. Bundled today: Newsreader, Inter Tight, IBM Plex Sans and IBM Plex Mono from the theme and its style variations, Libre Franklin and Young Serif from Leitvia Studio. With Leitvia Pro also Instrument Serif, Instrument Sans, Atkinson Hyperlegible Next, Archivo, Figtree, Fraunces Soft, Schibsted Grotesk and Public Sans with italics, Gloock, Archivo Black, Bricolage Grotesque, Martian Mono, Bodoni Moda, Big Shoulders Display and Manrope without. A family in the Font Library of the site counts too. All are served from the site, no other host. Any other name gives the warning `font_not_bundled` and falls back to the system font: take the exact name from these lists (`Fraunces Soft`, not `Fraunces`); `data.suggestion` names a bundled family spelled almost the same. A body or heading family without an italic cut gives `font_no_italic`, since the browser slants upright letters. Upload the italic files with the brand font (step 1 below) when the brand uses italics.

Fonts come only through the Font Library of WordPress, never from a CDN link in a template, a pattern or custom CSS. Without a token set, choose fonts for headings and text with `heading` and `body` of `leitvia/set-variation` (slugs of `leitvia/list-fonts`; it lays them over the variation as the presets `heading` and `body`). A font of the collection `google-fonts` comes with `leitvia/install-font` (slug from `leitvia/list-fonts` with `search`): the site downloads the files once and serves them itself. For an agent it waits in a change package until a person applies it (at once where agents apply own packages). With `role` (`heading` or `body`) it is set for that role in the same step, in the active token set when the site has one, so the set shows no drift; without `role` choose it with `leitvia/set-variation` after that. A person does the same in the setup assistant (step Look, **More fonts**) or under **Leitvia › Settings › Fonts**.

A brand font that is neither bundled nor in the collection is a step of the person or the operator, no ability uploads files of this kind:

1. Ask whether the license allows self-hosting and for the files as WOFF2, one per weight and style.
2. Before the token set is activated, the person uploads them, or the operator runs the [commands](../../../workflows/new-site-operator.md#brand-fonts). Never link a font CDN.
3. Keep the family name of the upload as the first entry of the stack and a generic family last. The name decides: `font_not_bundled` disappears from the check of the next `leitvia/create-token-set` once it matches.
4. Fonts uploaded after the activation need the set activated again, because the faces are copied into the global styles at that moment. Then check that the front page requests fonts only from the site.

## Limits

A token set does not carry these; tell the person what is left to them:

- A logo as SVG: `leitvia/set-site-identity` proposes the site logo, but it needs a raster image. WordPress refuses SVG uploads, for administrators too, `leitvia/add-media` takes JPEG, PNG, GIF, WebP and AVIF, and Leitvia has no SVG sanitizer; do not suggest a plugin that lifts the limit. From an SVG, render a PNG with a transparent background at twice the display width or more: 400 px wide covers the header patterns (`width` up to 200), 960 px the masthead. Add it with `leitvia/add-media`, set it with `leitvia/set-site-identity`, and afterwards check on the front end that the logo image has a width and a height.
- A light logo for dark bands: on an Inverse band the Site Logo block takes the block style On dark band, which draws a transparent logo in white (the pattern `leitvia/footer-mega` has it). When the brand has its own light file in several colors, add it with `leitvia/add-media` and write a `core/image` block linked to the start page in place of the Site Logo block with `leitvia/update-template-part`.
- Brand rules about composition, for example "accent never as a section background", are not a contrast question. Pass them on to `leitvia-page` and check the front end for `has-accent-background-color` on sections.
