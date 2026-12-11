# leitvia/set-privacy-page

Generated from Leitvia Studio 1.3.75. Do not edit. Group: Set up. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Set privacy policy page.** Makes an existing page the privacy policy page of the site; 0 clears it. Contact forms, comment forms and the footer link to it. A page published with kind privacy becomes it by itself while no other published page is it. base_hash is required and stays empty (""). The page must exist, so create it first and wait until a package with it is applied. Like every setting it waits in a change package for a person. notice says so while the page is not published, and leitvia/audit-site reports contact forms without such a page.

MCP tool `leitvia-set-privacy-page`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `page` | integer, min `0` | yes | ID of a page from leitvia/list-content, 0 to clear the setting. |
| `base_hash` | string | yes | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: every write with the same key waits in one change package, even where it could go live. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
