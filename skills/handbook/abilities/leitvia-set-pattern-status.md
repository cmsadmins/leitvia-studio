# leitvia/set-pattern-status

Generated from Leitvia Studio 1.3.82. Do not edit. Group: Build. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Set pattern status.** Changes the own status of Lab patterns (block:\<ID> from leitvia/list-patterns with source lab), 1 to 50 per call, each with its hash: draft withdraws the approval of an approved pattern or one in review, review hands a draft in again, trash archives a pattern nothing uses (list-patterns with used false finds them; one in use is refused with pattern_in_use and the posts, deprecate it with a replacement in the Lab instead). Every call waits as a change package in the inbox, whatever the autonomy, until a person confirms it (where the host lets the agent decide, leitvia/apply-package applies it), and leitvia/rollback of the package brings the earlier status back. Pages keep their copies of the pattern: a draft only leaves the inserter and new use, and leitvia/audit-site names its use as leitvia/pattern-approval. Variants follow their original into the trash. Approving and deleting for good stay with a person in the Pattern Lab.

MCP tool `leitvia-set-pattern-status`, REST DELETE. Annotations: readonly false, destructive true, idempotent true.

| Input | Type | Required | Description |
|---|---|---|---|
| `status` | one of `draft`, `review`, `trash` | yes | draft for approved patterns and patterns in review, review for drafts, trash for patterns nothing uses. |
| `items` | array of object { pattern\*, base_hash\* }, min items `1`, max items `50` | yes | Lab patterns, each with its hash from leitvia/list-patterns. |
| `base_hash` | string |  | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: every write with the same key waits in one change package, even where it could go live. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
