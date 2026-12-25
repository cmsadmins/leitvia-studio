# leitvia/set-permalinks

Generated from Leitvia Studio 1.3.82. Do not edit. Group: Set up. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Set permalinks.** Sets the permalink structure of posts and the bases of category and tag addresses, as in Settings, Permalinks, for a migration that keeps the addresses of the old site: structure such as /news/%postname%/ or /%postname%/ (needs %postname% or %post_id%), category_base and tag_base such as topic, or several levels as knowledge/topic for addresses like /knowledge/topic/\<slug>/ (empty for the default; the two must differ). category_base / drops the base, as on a site whose SEO plugin stripped it: categories answer at /\<parent>/\<child>/ with /page/N/ and feed, an old address under /category/ leads there with 301, the rules follow new and moved categories, and notice names categories whose address a published page holds (the page wins). Pages keep their addresses, posts take the structure. page_tags true lets pages take tags too, and tag archives then list posts and pages. Only the fields you send change; the rewrite rules are rebuilt on the next request. base_hash is empty. Like every setting it waits in a change package for a person; notice warns when published posts change their address, which leitvia/set-redirects can lead from the old addresses.

MCP tool `leitvia-set-permalinks`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `structure` | string, max length `200`, pattern `^/[A-Za-z0-9%_/.-]\*$` |  | Permalink structure of posts with tags such as %postname%, %post_id%, %year%, %monthnum%, %category%, starting with a slash. |
| `category_base` | string, max length `100`, pattern `^/?([a-z0-9-]+(/[a-z0-9-]+)\*)?/?$` |  | Base of category addresses, such as topic or several levels as knowledge/topic, empty for category, / for none (/travel/tests/). |
| `tag_base` | string, max length `100`, pattern `^/?([a-z0-9-]+(/[a-z0-9-]+)\*)?/?$` |  | Base of tag addresses, such as keyword or several levels as knowledge/keyword, empty for tag. |
| `page_tags` | boolean |  | Whether pages take tags as posts do (Studio setting page_tags, off by default). |
| `base_hash` | string | yes | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: every write with the same key waits in one change package, even where it could go live. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
