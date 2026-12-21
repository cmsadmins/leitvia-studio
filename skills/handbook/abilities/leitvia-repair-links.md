# leitvia/repair-links

Generated from Leitvia Studio 1.3.78. Do not edit. Group: Maintain. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Repair links.** Repairs internal links of one post: from pairs of old and new link, or with auto through the old slugs WordPress keeps for redirects. The base hash is the hash of the post from leitvia/get-page-outline. A pair may also point a link to an https, mailto or tel address of another site, such as a page that moved to a shop of its own, or name an external link by its whole address as from. External links are never requested, only listed in the report, as are internal links that lead nowhere and cannot be resolved. Links with an empty href or a # without target are listed under empty, with in (content or page) and their class. Without post: every post with such a link, up to 50 per call in one package (notice says when to call again). A link to the site the posts are imported from is refused with old_site; links of an imported post that lead nowhere wait for their post (report.waiting): repair them after the whole import.

MCP tool `leitvia-repair-links`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `post` | integer, min `1` |  | Post ID from leitvia/list-content. |
| `links` | array of object { from\*, to\* }, max items `50` |  |  |
| `auto` | boolean |  | Find links to posts whose slug changed and point them to the current address. Links that name a post by its ID (/?p=12) get its address too. |
| `base_hash` | string |  | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: every write with the same key waits in one change package, even where it could go live. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
