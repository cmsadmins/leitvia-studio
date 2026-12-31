# leitvia/set-alt-text

Generated from Leitvia Studio 1.3.86. Do not edit. Group: Maintain. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Set alt text.** Sets the alt text of an image: without post and block on the attachment in the media library (base_hash of the attachment), with post and block on one image or cover block that shows it (base_hash of the post). leitvia/get-page-outline returns both hashes, for the attachment with its ID as post. Many images: items, one call and package. With post and src instead of image and block it sets the alt text of every image with that address in the post, in any block: images without an attachment ID or wp-image class in paragraphs, lists and classic content of older posts (src as it stands in the content, with or without the host of this site). The alt text check applies. ai_generated marks the image in the media library as made with AI, or takes the mark off with false. focal sets the focal point of the image in the media library (x from the left, y from the top, 0 to 1): wherever the image is cropped (an image block with an aspect ratio, the featured image, cards, image pairs, media and text, a cover without a focal point of its own) it shows this point instead of the middle; alt may then be left out. Set it for every image that is cropped: the face of a portrait, the product of a product photo. leitvia/list-media returns it as focal. caption sets the caption of the image in the media library, such as a photo credit, also in items; "" deletes it, and alt may then be left out. A caption is visible text: like a change to a published post it waits in a change package while the autonomy of the content asks for a person; an alt text alone counts as a correction.

MCP tool `leitvia-set-alt-text`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `image` | integer, min `1` |  | Attachment ID of the image. |
| `src` | string, min length `1`, max length `2000` |  | With post, instead of image and block: the address of the image as it stands in src. |
| `alt` | string, min length `1`, max length `500` |  | Alt text that says what the image shows. |
| `post` | integer, min `1` |  | Post ID from leitvia/list-content. |
| `block` | string, min length `1`, max length `200` |  | Block ID or path ID of the image or cover block from the outline. |
| `ai_generated` | boolean |  | Without post and block only: true marks the image as made with AI (as ai_generated of leitvia/add-media), false takes the mark off; left out, the mark stays. |
| `focal` | object { x\*, y\* } |  | Without post and block only: the focal point of the image, x from the left and y from the top, each between 0 and 1. Every place that crops the image keeps this point in view, such as the face of a portrait or the product of a still life; 0.5 and 0.5 is the middle and removes it. With focal, alt may be left out and stays. |
| `caption` | string, max length `1000` |  | Without post and block only: caption of the image in the media library, text with a, em and strong; "" deletes it. Left out, the caption stays. With caption, alt may be left out and stays. |
| `items` | array of object { image, src, alt, caption, post, block, base_hash\* }, min items `1`, max items `25` |  |  |
| `base_hash` | string |  | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: every write with the same key waits in one change package, even where it could go live. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
