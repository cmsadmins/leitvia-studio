# leitvia/install-font

Generated from Leitvia Studio 1.3.81. Do not edit. Group: Set up. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Install font.** Adds a family of the collection google-fonts (slug from leitvia/list-fonts with search) to the font library of the site: regular, semibold, bold and italic where the family has them. The site downloads the files and serves them itself, so visitors never contact Google. A family the site has already comes back as it is. role sets it for headings or text at once; else set it with heading or body of leitvia/set-variation. Needs a user who may change the design of the site. For an agent the font waits in a change package (mode package) until a person applies it in the inbox.

MCP tool `leitvia-install-font`, REST POST. Annotations: readonly false, destructive false, idempotent true.

| Input | Type | Required | Description |
|---|---|---|---|
| `slug` | string, max length `100`, pattern `^[a-z0-9-]+$` | yes | Slug of the family in the collection google-fonts. |
| `role` | one of `heading`, `body` |  | heading or body sets the font for headings or text right away, in the active token set when the site has one, so no leitvia/set-variation follows. |
| `package` | string, max length `64` |  | Key of the task: an agent proposes the font in this change package. |

Output: `slug` string; `name` string; `family` string; `source` string; `role` string; `mode` one of `live`, `draft`, `package`, `unchanged`; `level` one of `locked`, `suggest`, `draft`, `autonomous`; `package` integer; `notice` string.
