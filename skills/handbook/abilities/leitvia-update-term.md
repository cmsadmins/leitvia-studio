# leitvia/update-term

Generated from Leitvia Studio 1.3.80. Do not edit. Group: Maintain. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Update term.** Changes or creates a category, a tag or a term of a taxonomy of the content model: name, slug, parent and description, such as the intro of a topic archive. The archive of the term shows its description below its title, the h1 of the page, so the description takes paragraphs, lists, links and headings from h2 down, never an h1. IDs, current descriptions and hashes come from terms_of of leitvia/list-content; send the hash of the term as base_hash. A new slug changes the address of the archive; the old address then leads nowhere, so set a redirect with leitvia/set-redirects. parent takes the ID or slug of a term of the same taxonomy, 0 for the top level; a term never goes below itself or one of its subterms, and tags have no parent. Without term, create with taxonomy and name makes a new term (base_hash ""), with slug and parent as given; a term with the same slug under the same parent is changed instead, so a repeat writes nothing (mode unchanged), and under another parent the slug is refused. When moving a site, create the categories first with the slugs and parents of the old site, parents before their subterms, then the posts. Product categories and tags change with leitvia/update-product-category. Visitors see the change, so where the area content is not autonomous it waits in a change package; leitvia/rollback undoes it, a new term it deletes again.

MCP tool `leitvia-update-term`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `term` | integer, min `1` |  | Term ID from terms_of of leitvia/list-content; leave it out with create. |
| `create` | boolean |  | Creates the term when term is left out: needs taxonomy and name. A term with the same slug under the same parent is changed instead, so a repeat writes nothing. |
| `taxonomy` | string, pattern `^[a-z0-9_-]+$` |  | Taxonomy of the new term: category, post_tag or a taxonomy of the content model. |
| `name` | string, min length `1`, max length `200` |  |  |
| `slug` | string, min length `1`, max length `200` |  | Address part of the archive; a new term takes it from the name without one. Another slug changes the address of the archive. |
| `parent` | integer or string |  | ID or slug of the parent term in the same taxonomy, 0 for the top level. Tags have no parent. |
| `description` | string, max length `10000` |  | Intro of the archive as HTML (p, h2 to h4, ul, ol, a, strong, em), "" for none. |
| `base_hash` | string | yes | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: every write with the same key waits in one change package, even where it could go live. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
