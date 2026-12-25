# leitvia/update-navigation

Generated from Leitvia Studio 1.3.82. Do not edit. Group: Set up. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Update navigation.** Replaces the links of a navigation menu, by default the one published last, which headers without a chosen menu show. Send items (with one level of sub items) or block markup of navigation links, submenus, page lists and mega menus. Links point to this site, use https, mailto: or tel:, and need a text that names their target. An item with type mega and panel is a mega menu: a link to the overview page in url and a button that opens the panel, a template part in the area Mega menu that leitvia/update-template-part fills first (part mega-menu-\<name>, pattern and edits). icon puts an icon of the icon set (enum of the attribute icon of leitvia/icon in leitvia/list-blocks) before the text of an item or sub item. The change publishes the menu, a draft one too, since core shows no draft menu. The base hash is the hash of the menu, empty when the site has none. leitvia/get-contract returns it per published menu under hashes.navigation. create true makes another menu, such as one for a second language; target.post is its ID, the ref for core/navigation. title names or renames a menu.

MCP tool `leitvia-update-navigation`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `navigation` | integer, min `1` |  |  |
| `items` | array of object { label\*, url, type, panel, description, image, icon, items }, min items `1`, max items `30` |  |  |
| `content` | string, min length `1` |  |  |
| `create` | boolean |  | true makes another menu with items or content; base_hash is empty. |
| `title` | string, min length `1`, max length `100` |  | Title of the menu; alone it renames the menu. |
| `base_hash` | string | yes | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: every write with the same key waits in one change package, even where it could go live. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
