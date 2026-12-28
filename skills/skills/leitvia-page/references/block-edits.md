# Block edits

Details for `leitvia-page`, `leitvia-maintain` and `leitvia-a11y`. Read only the file of the block type you change, not all of them:

- [Text, links and typography](block-edits-text.md): paragraphs, headings, lists, links, fonts, colors, emphasis.
- [Layout blocks](block-edits-layout.md): columns, covers, buttons, images in sections, lists, tables, quotes, galleries, how-to parts.
- [Navigation and small blocks](block-edits-navigation.md): menus, social links, announcement bar, sliders, labels.
- [Sections and pages](block-edits-sections.md): insert, move, replace or remove a section, hero, wrap, FAQ, map, bindings, page parent.
- [Images, video and audio](block-edits-media.md): library images, captions, video captions (WCAG 1.2.2), audio files with a player.
- [Attributes](block-edits-attributes.md): what `attributes` of an edit takes per block type, and `null` for the default.

A whole post: `leitvia/get-page-outline` with `markup: true`, up to 20 posts in one call with `posts`; never `leitvia/get-block` block by block. To find and change texts, `detail: "slots"` returns the page as one line per block (ID, name, text, links, image, pattern) at a fraction of the size, and its `hash` is the `base_hash`; an older Leitvia Studio refuses `detail`, leave it out there.
