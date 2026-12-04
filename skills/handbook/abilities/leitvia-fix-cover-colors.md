# leitvia/fix-cover-colors

Generated from Leitvia Studio 1.3.68. Do not edit. Group: Maintain. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Fix cover colors.** Gives the covers of many posts a color role for their overlay again: every core/cover with a fixed overlay color (customOverlayColor, such as a hex value from older content or another editor) takes the ground of the palette nearest to that color (accent, ink, surface, surface-alt or an extra surface) on which its texts and links pass 4.5:1, else the nearest one, and the notice names the grounds whose texts miss it; the cover follows the token set from then on. Images, dim, texts and links stay. leitvia/audit-site reports such posts (leitvia/cover-color); items take each post with its hash from leitvia/list-content or leitvia/get-page-outline, a post without such a cover is refused with nothing_to_fix. With a package key every change waits in that change package, where leitvia/get-package shows the diff per post. One cover takes a ground with leitvia/update-block and attributes {"overlayColor": "\<role>"}.

MCP tool `leitvia-fix-cover-colors`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `items` | array of object { post\*, base_hash\* }, min items `1`, max items `50` | yes | Posts whose covers take a color role for their overlay, each with its hash. |
| `base_hash` | string |  | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: a write with a key always goes into the change package of that key, even where the autonomy would allow it live, and operations with the same key share that package. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
