# leitvia/list-fonts

Generated from Leitvia Studio 1.3.69. Do not edit. Group: Read. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**List fonts.** Returns the fonts this site can use: the local fonts of the theme, the families of the WordPress font library and the fonts Studio and add-ons bundle, each with slug, name, CSS family and source; pairs of theme fonts that go well together (heading over body); and the fonts in effect for headings and text. Set one with heading or body of leitvia/set-variation. With search it also lists matching families of the collection google-fonts, which leitvia/install-font adds to the site.

MCP tool `leitvia-list-fonts`, REST GET. Annotations: readonly true, destructive false, idempotent true.

| Input | Type | Required | Description |
|---|---|---|---|
| `search` | string, max length `100` |  | Part of a font name to look up in the collection google-fonts, such as "serif" or "Lora"; at most 24 matches. |

Output: `fonts` array of object { slug, name, family, source }; `pairs` array of object; `current` object { heading, body }; `collection` array of object.
