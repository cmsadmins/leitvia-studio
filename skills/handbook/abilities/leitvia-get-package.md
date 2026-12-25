# leitvia/get-package

Generated from Leitvia Studio 1.3.82. Do not edit. Group: Read. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Get change package.** Returns a change package with its operations: status, the post each applied operation wrote, conflicts and, for open operations, a block diff against the current state (per block added, removed, moved or changed with text before and after, for a block without text its label, address or image, and the changed attributes with their values in attrs; a value with keys such as the content model one entry per changed key, whole). applied.post is the ID a new post got, applied.hash its hash after the write. A large package reads in two steps: summary true gives each operation with target, status, level, findings and the number of changes (changes) instead of the diff, operations with IDs gives the full diff of those only. preview is the link to the changed page with the open operations applied: it shows them only to a person logged in who may edit that page, a visitor without login goes to the login first; send the diff to anyone else.

MCP tool `leitvia-get-package`, REST GET. Annotations: readonly true, destructive false, idempotent true.

| Input | Type | Required | Description |
|---|---|---|---|
| `id` | integer, min `1` |  | Change package ID. |
| `package` | integer, min `1` |  | Change package ID, the same as id. |
| `summary` | boolean, default `false` |  | true: per operation the number of changes instead of the diff. |
| `operations` | array of integer, min `1` |  | IDs of the operations to return, all by default. |

Output: `id` integer; `title` string; `label` string; `key` string; `state` string; `operations` object; `busy` string; `items` array of object.
