# Older content that stays in place

A grown site often keeps its posts as they are after the switch: classic content or a mix of old blocks, edited in place instead of translated into new blocks. These abilities fix such posts one place at a time. Read the post with `leitvia/get-page-outline` first and send its hash as `base_hash`.

## Media of other hosts

`leitvia/audit-site` reports each block that loads a file of another host as `leitvia/foreign-media`, with the block ID, the kinds (image, video, audio, iframe) and the hosts. It reads what a dynamic block renders, so the player of a podcast or video plugin that keeps its address in an attribute (Podigee, Libsyn, media.ccc.de, YouTube) counts as an iframe of that host; replace it like any player (step 3). An image is an error: it loads in the browser of every visitor before anyone agrees. Video, audio and iframes are a warning while the setting `consent_embeds` is on, since the consent placeholder holds them back; with the setting off they are errors too. A host of the site itself, such as its own CDN, goes into the filter `leitvia_studio_own_hosts` (a person adds it; it then counts as the own site everywhere).

1. **Image:** `leitvia/add-media` with `url` set to the address of the image and its alt text. The server fetches it once (https, up to 5 MB, only images). Then `leitvia/localize-media` with `post`, `from` (the address as it stands in the content) and `media` (the new ID): every `src`, `srcset`, `poster`, link and `url` of a block comment with that address points to the new file, in any block, classic content included; the alt text stays. In a package the image has no ID before a person applies it, so `localize-media` goes into the next package.
2. **Video or audio file:** host it on the site the same way (`leitvia/add-media` with the file as Base64 data, then `localize-media`), or put it behind consent: `leitvia/update-block` on the block with `replace` and `block: "leitvia/consent-embed"`, `attributes.url` set to the address of the file and `attributes.title` naming it. An address ending in `.mp4`, `.webm`, `.mp3`, `.ogg` and the like plays in the player of the browser after consent.
3. **Player or other iframe of another host:** the same `replace` with `leitvia/consent-embed` and the address of the iframe.

An image that loads from an absolute `https://` address of this site, for example another size of the file, is reset the same way. `attributes` of `leitvia/update-block` take no `url` or `src`, so send `leitvia/localize-media` with `post`, `from` (the absolute address of this site as it stands in the content) and `media` (the ID of the file): every place with that address gets the path of the file without host, such as `/wp-content/uploads/logo.svg`. Never send the whole content for it.

The audit counts a host per block; run it again after the fixes until no `leitvia/foreign-media` is left, then the [page check](../../leitvia-a11y/references/page-check.md) for `foreignHosts`.

## Blocks on the top level

Older content has no sections: paragraphs, images and classic blocks stand right on the top level. `leitvia/update-block` and the `blocks` of `leitvia/update-content` take `insert`, `move`, `repeat`, `remove` and `replace` there as inside a section, so a paragraph goes in after a classic block or a `leitvia/consent-embed` takes the place of an old video ([block edits](../../leitvia-page/references/block-edits-sections.md)). The edits of one call apply in order and as one write; a rejection names the failing one with `edit`. A correction of words inside a classic block (an address, a postcode, a name) needs no translation into blocks: `replace_text` with `find` and `with` changes only the text and keeps the old markup byte for byte ([block edits](../../leitvia-page/references/block-edits-sections.md)).

## Alt texts of images without ID

Images of older content often have no attachment ID and no `wp-image-<ID>` class, inside a paragraph, a list item or a classic block. `leitvia/set-alt-text` with `post`, `src` (the address as it stands in `src`, with or without the host of the site) and `alt` sets the alt text of every image with that address in the post; many at once go in `items`, each with `post`, `src`, `alt` and `base_hash`. A linked image without alt text leaves its link without a name: the audit reports it under `leitvia/link-text` and points here; the alt text then names the target of the link.

## Links

- **One of several links in a text:** `leitvia/update-block` with `link_text` (the words of that link) and `url` gives it another target; `url: ""` takes the link out and keeps its words. The other links and the formatting stay.
- **A target on another site:** `leitvia/repair-links` with a pair `from` (a path of this site, or an external link by its whole address) and `to` (an `https`, `mailto` or `tel` address), such as a shop that moved to a host of its own. Nothing is requested.

## Presets of an earlier theme

Classes and attributes such as `has-nv-c-1-color` or `"fontSize":"theme-3"` come from the theme before; Leitvia has no such preset, so they render nothing. `leitvia/audit-site` lists them per post under `leitvia/token-drift`. `leitvia/fix-presets` with `items` (each `post` and `base_hash`) removes them from whole posts, attributes, classes and inline declarations alike, `var(--wp--preset--...)` in style included, and the notice names what went; a font size or spacing whose slug names a size (`28px`) takes the nearest step of the theme instead. A block that should keep a color gets a role of the theme with `leitvia/update-block` afterwards. Raw px and hex values in such older blocks (outside a section of a pattern) are a warning of `leitvia/content-tokens` in `leitvia/audit-site`, not an error: they show as written; give them presets when the page is revised. In patterns and in every write they stay an error.

## Structured data in the content

Older pages sometimes carry their own JSON-LD in a Custom HTML or classic block, next to the graph Studio prints. `leitvia/audit-site` reports it as `leitvia/foreign-schema` with the types and the block; a rating the site gives itself (`Review`, `AggregateRating`) is an error. Remove the block with `leitvia/update-block` (`remove`) and describe the page with `leitvia/set-page-structure` or `schema_type` of `leitvia/update-seo` ([SEO](../../leitvia-seo-geo/references/seo.md)).

## Lost characters

A site that moved its database once without utf8mb4 often shows `???` or the replacement character `�` where umlauts, dashes or quotes stood. `leitvia/audit-site` reports them per post as `leitvia/lost-characters` with up to five places from title, text and alt texts: question marks in a row are a warning, the replacement character an error. Write each word again with `leitvia/update-content` (`blocks` with `replace_text`, `find` the broken word as it stands and `with` the right one), the title with `title` and alt texts with `leitvia/set-alt-text`. Guess no word: where the right spelling is unclear, ask the person.

## Image sizes of PNG photos

A photo or cover saved as PNG gives smaller sizes that weigh more than the original. With Leitvia Studio the sizes of a PNG are written as WebP (transparency included) whenever the server can write WebP, for every new upload; the original stays PNG. An image already in the library gets WebP sizes when its sizes are made anew: `leitvia/add-media` with `replace` (its ID) and `url` set to its own address, which a person applies. Name such images in the report; it is a write, never done on the side.

A PNG original under 1024 px has no size `large`, so `sizeSlug` `large` falls back to the original. A PNG original heavier than 150 KB (a photo or screenshot) also gets the size `full-webp`, the whole image as WebP, when the server writes WebP. `leitvia/list-media` lists the `sizes` of each image with name, width, height, MIME type and file size, lightest first: for a large image in the content pick the lightest size that is wide enough, often `full-webp`, and set it with `leitvia/update-block` (`attributes: { "sizeSlug": "full-webp" }`).
