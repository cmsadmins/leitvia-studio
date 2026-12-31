# Block edits: Images, video and audio

Details for `leitvia-page`, `leitvia-maintain` and `leitvia-a11y`: library images, captions, video captions (WCAG 1.2.2), audio files. Other block types: [index](block-edits.md).

- **Library image:** `image` `{ id }` without `alt` keeps the alt text of the library; `decorative: true` for decoration. With `attributes: { "sizeSlug": "large" }` in the same edit (a size of `leitvia/list-blocks`) the image loads the file of that size instead of the original, also on the sample image of a pattern; on an image of the library `sizeSlug` alone changes the file. The same `image` `{ id, alt }` goes per block in `leitvia/update-content`, for the alt text of several images of one post in one call.
- **Focal point:** an image that is cropped shows its middle (an image with `aspectRatio` and `scale` `cover`, the featured image, the cards of an entry list, an image pair or collage, media and text, an arch). Look at the image and set its focal point once in the library: `leitvia/set-alt-text` with `image` and `focal` `{ "x": 0.5, "y": 0.25 }` (0 to 1 from the top left; `alt` may be left out and stays). Portrait: the face, product: the object itself, place: what the photo is about. Every cropped place of the image follows; `x` and `y` 0.5 remove it. A cover keeps its own `focalPoint`.
- **Caption:** `caption` on `leitvia/update-block` or per block in `leitvia/update-content`, plain text, on images, videos, audio, galleries, tables and embeds. An empty string removes it. The caption of the image in the library, which stands under the featured image of a post (a photo credit), is `caption` of `leitvia/set-alt-text` without `post` and `block`: text with `a`, `em` and `strong`, `""` deletes it.

## Captions of a video

A video with speech needs captions (WCAG 1.2.2):

1. `leitvia/add-media` with `data` (Base64) and `filename` ending in `.vtt`: UTF-8, first line `WEBVTT`. No alt text. It needs the right to upload files, and the result gives the attachment ID in `target.post`; in a package, in `applied.post` of `leitvia/get-package` once it is applied.
2. `leitvia/update-block` on the `core/video` block with `attributes: { "tracks": [ { "id": <attachment>, "kind": "captions", "srclang": "de", "label": "Deutsch" } ] }`. The list replaces the tracks of the video, an empty list removes them. Only WebVTT files of the library count.

The file must lie on this site, or browsers do not load it.

## Audio

An interview, a recorded talk or a podcast episode of the person, hosted on the site (no request to another host, so no consent needed):

1. `leitvia/add-media` with the file: MP3, M4A or WAV, up to the limit of a video (50 MB unless the site changed it), a `title` that names it, no alt text. Other formats and files whose content does not match the extension are refused.
2. Put a player on the page: an `insert` (in `leitvia/update-block`, `leitvia/update-content` or an edit of `leitvia/compose-page`) with `{"block": "core/audio", "video": {"id": <attachment>}}`, such as after the heading of the section about it. On a `core/audio` already there, the field `video` with the `id` swaps the file. `caption` says what it is and how long it runs; `controls` and `preload` `none` are set, never `autoplay`.
3. Spoken audio needs a transcript next to it (WCAG 1.2.1): the text in a `core/details` below the player, or on the page itself.

A player of another host (a podcast platform, a streaming service) goes into `leitvia/consent-embed`, not into `core/audio`.
