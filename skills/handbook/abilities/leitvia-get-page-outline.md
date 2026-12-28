# leitvia/get-page-outline

Generated from Leitvia Studio 1.3.83. Do not edit. Group: Read. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Get page outline.** Returns a post as a compact block tree: per block the ID, name, pattern, the first 80 characters of text (when it is longer with text_truncated true, text_length and text_hash of the whole text, which leitvia/get-block returns), the link targets of the block itself (links, only when it has any), for image and cover blocks the image with attachment ID, alt text and decorative mark, size, hash and children. shortcodes: unhandled shortcodes per block. With Polylang language and translations name the language of the post and its translations. Blocks without a stable ID have a path ID such as p:0.2.1 until the next save. Use the document hash as base_hash for changes and get-block for full attributes. markup true: content holds the whole post as block markup, one call instead of get-block per block. posts in place of post reads several posts in one call, also with markup. detail slots: slots in place of blocks, one line per block with ID, name, text, links, image, pattern and template part, a fraction of the size; the document hash stays the base_hash, and a text that ends in … is cut.

MCP tool `leitvia-get-page-outline`, REST GET. Annotations: readonly true, destructive false, idempotent true.

| Input | Type | Required | Description |
|---|---|---|---|
| `post` | integer, min `1` |  | Post ID. |
| `posts` | array of integer, min `1`, min items `1`, max items `20` |  | In place of post: up to 20 post IDs, one call; items holds their outlines, skipped the IDs agents may not read. |
| `markup` | boolean |  | true adds content, the whole block markup of the post. |
| `detail` | one of `slots`, `full` |  | slots for one line per block (changing texts), full for the block tree with size and hash per block. |

Output: `id` integer; `type` string; `hash` string; `title` string; `status` string; `template` string; `kind` string; `featured_image_place` string; `language` string; `translations` object; `blocks` array of object { text_truncated, text_length, text_hash, image }; `slots` array of string; `content` string; `shortcodes` array of object { name, block }; `items` array of object; `skipped` array of integer.
