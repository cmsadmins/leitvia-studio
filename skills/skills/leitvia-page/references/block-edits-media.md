# Block edits: Images and video

Details for `leitvia-page`, `leitvia-maintain` and `leitvia-a11y`: library images, captions, video captions (WCAG 1.2.2). Other block types: [index](block-edits.md).

- **Library image:** `image` `{ id }` without `alt` keeps the alt text of the library; `decorative: true` for decoration. With `attributes: { "sizeSlug": "large" }` in the same edit (a size of `leitvia/list-blocks`) the image loads the file of that size instead of the original, also on the sample image of a pattern; on an image of the library `sizeSlug` alone changes the file.
- **Caption:** `caption` on `leitvia/update-block` or per block in `leitvia/update-content`, plain text, on images, videos, audio, galleries, tables and embeds. An empty string removes it.

## Captions of a video

A video with speech needs captions (WCAG 1.2.2):

1. `leitvia/add-media` with `data` (Base64) and `filename` ending in `.vtt`: UTF-8, first line `WEBVTT`. No alt text. It needs the right to upload files, and the result gives the attachment ID in `target.post`; in a package, in `applied.post` of `leitvia/get-package` once it is applied.
2. `leitvia/update-block` on the `core/video` block with `attributes: { "tracks": [ { "id": <attachment>, "kind": "captions", "srclang": "de", "label": "Deutsch" } ] }`. The list replaces the tracks of the video, an empty list removes them. Only WebVTT files of the library count.

The file must lie on this site, or browsers do not load it.
