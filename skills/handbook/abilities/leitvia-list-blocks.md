# leitvia/list-blocks

Generated from Leitvia Studio 1.3.81. Do not edit. Group: Read. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**List blocks.** Returns the block catalog of Leitvia Studio and its add-ons with attribute schema and usage rules, and the registered block styles of every block, core blocks included, by block name; a style is set as the class is-style-\<name>. core lists the core blocks with the attributes an edit takes on each. With post_type only the blocks the editor allows for that post type, with search only those with the word in name or title.

MCP tool `leitvia-list-blocks`, REST GET. Annotations: readonly true, destructive false, idempotent true.

| Input | Type | Required | Description |
|---|---|---|---|
| `search` | string, max length `100` |  | Word in the name or title of a block, such as timeline or core/column. |
| `post_type` | string, max length `100` |  | Limit to the blocks allowed for this post type. |
| `type` | string, max length `100` |  | The same as post_type. |

Output: `blocks` array of object { name\*, title\*, description\*, category\*, parent\*, ancestor\*, supports\*, attributes\*, innerBlocks\*, example, usage\*, owner\*, extension }; `core` object; `styles` object.
