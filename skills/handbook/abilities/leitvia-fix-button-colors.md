# leitvia/fix-button-colors

Generated from Leitvia Studio 1.3.68. Do not edit. Group: Maintain. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Fix button colors.** Gives the buttons of many posts the colors of the theme again: every core/button with fixed colors (style.color, such as a hex value from older content or another editor) loses them in the block comment and in the inline style of its link, so it takes the button colors of the token set, which pass the contrast checks in every palette. Other attributes, texts and links stay. leitvia/audit-site reports such posts (leitvia/button-color); items take each post with its hash from leitvia/list-content or leitvia/get-page-outline. With a package key every change waits in that change package, where leitvia/get-package shows the diff per post before a person applies it. One button gets its colors back with leitvia/update-block and attributes {"style": {"color": null}}, or a pair of roles with backgroundColor and textColor.

MCP tool `leitvia-fix-button-colors`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `items` | array of object { post\*, base_hash\* }, min items `1`, max items `50` | yes | Posts whose buttons take the colors of the theme, each with its hash. |
| `base_hash` | string |  | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: a write with a key always goes into the change package of that key, even where the autonomy would allow it live, and operations with the same key share that package. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
