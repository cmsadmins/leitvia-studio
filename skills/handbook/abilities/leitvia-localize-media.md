# leitvia/localize-media

Generated from Leitvia Studio 1.3.80. Do not edit. Group: Maintain. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Localize media.** Points every place of one post that loads a file of another host to a file of the media library instead: src, srcset, poster, links and url in block comments, in any block, classic content included, so the browser of a visitor asks no other host. Alt texts, captions and the rest of the markup stay; an image whose srcset named other files of the other host loses srcset and sizes. First take the file into the library with leitvia/add-media and its url (images of other hosts are fetched once by the server); leitvia/audit-site reports such places (leitvia/foreign-media). The base hash is the hash of the post from leitvia/get-page-outline. A post that does not use the address is refused with nothing_to_fix. With an absolute address of this site as from, every place of it points to the file of media as a path without host, for example an image that showed another size: the way to reset the address of an image without sending the whole content.

MCP tool `leitvia-localize-media`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `post` | integer, min `1` | yes | Post ID from leitvia/list-content. |
| `from` | string, min length `1`, max length `2000` | yes | Address of the file of the other host, as it stands in the content. Or an absolute address of this site: it becomes the path of the file without host. |
| `media` | integer, min `1` | yes | Attachment ID of the file in the media library that takes its place. |
| `base_hash` | string | yes | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: every write with the same key waits in one change package, even where it could go live. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
