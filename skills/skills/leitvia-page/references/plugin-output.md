# Tool and plugin pages

Details for `leitvia-page`: a page around the output of a plugin, and plugin output that needs more than the text width.

## Tool page

Frame `tool` on the template `page` (the title is printed): a short lead paragraph as running text, `leitvia/content-tool` (heading, the plugin output at wide width, how to use it), then `leitvia/content-faq` and related pages (`leitvia-studio/teaser-link-cards` or `teaser-services`). Replace the placeholder paragraph `[Shortcode or block of the plugin]` with a shortcode block (`replace` with `{ "block": "core/shortcode", "text": "[my_form id=\"3\"]" }`) or with the block of the plugin (`replace` with `{ "block": "<plugin>/<block>" }`, any plugin block that renders on the server); never leave the placeholder on a published page: the check `leitvia/placeholders` warns about it.

## Anchors and app pages

A link to an anchor that only the plugin output sets (`/pricing/#enterprise`) cannot be seen in the content: `leitvia/anchors` reports it as the note `leitvia_anchor_of_plugin`, which holds no write back. Open the page and check that the link lands.

A page of a plugin that brings its own frame (a dashboard, a customer portal, an account page) takes the template `page-app`: the slim parts `header-app` and `footer-app`, the content over the full width without title. The content still needs its one h1, from the plugin or as a heading. The structure check does not render shortcodes: an h1 that only the shortcode prints is the note `leitvia_h1_of_plugin`, which holds no write back ([app pages](../../leitvia-setup/references/plugin-pages.md)); open the page and check that there is exactly one.

## Plugin output wider than the text

A `core/shortcode` block has no alignment of its own and stays in the content width, so calculators, statistics and maps look squeezed. Put it into a `core/group` with `align` `wide` (or `full`) and `layout` `{ "type": "default" }`, as `leitvia/content-tool` does; the output then takes the whole width of the group. A plugin block with wide or full alignment of its own takes that instead.
