# leitvia/fix-presets

Generated from Leitvia Studio 1.3.65. Do not edit. Group: Maintain. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Fix presets.** Removes presets the active theme lacks from many posts, such as the colors and font sizes of an earlier theme (textColor, backgroundColor, borderColor, fontSize and fontFamily with an unknown slug, and var:preset or var(--wp--preset--...) references in style): the attributes go with their classes and inline declarations in the markup, so the blocks take the colors and sizes of the theme. A font size or spacing whose slug names a size, such as 28px, takes the nearest step of the theme instead. Texts, links and other attributes stay. leitvia/audit-site reports such posts (leitvia/token-drift); items take each post with its hash from leitvia/list-content or leitvia/get-page-outline, a post without such a preset is refused with nothing_to_fix, and the notice names the presets per post. With a package key every change waits in that change package. A preset of the theme on one block takes its role with leitvia/update-block instead.

MCP tool `leitvia-fix-presets`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `items` | array of object { post\*, base_hash\* }, min items `1`, max items `50` | yes | Posts whose unknown presets go, each with its hash. |
| `base_hash` | string |  | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: a write with a key always goes into the change package of that key, even where the autonomy would allow it live, and operations with the same key share that package. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
