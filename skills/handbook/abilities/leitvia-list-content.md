# leitvia/list-content

Generated from Leitvia Studio 1.3.86. Do not edit. Group: Read. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**List content.** Lists posts, pages and entries of the content model, newest first, with hash, terms and the open package that waits for each. Per item: ID, type, status, title, slug, date, modified, author (ID) and author_name as visitors see it, excerpt, terms, fields, rows of repeaters, link, hash and package. Filter by type, status, search text, modified since and published after a date. terms_of adds the terms of one taxonomy with their IDs (term_list), such as the categories for taxQuery of a query loop, 500 per page (terms_page, term_list_next), found by part of their name or slug (terms_search) or by their slugs (terms_slugs). Only content agents may read; no comments, users or form entries. With Polylang items carry language and translations (IDs by language). fields compact returns only ID, type, status, title, slug, link and hash per item, with path, language and package where it has them, to find a post before reading it.

MCP tool `leitvia-list-content`, REST GET. Annotations: readonly true, destructive false, idempotent true.

| Input | Type | Required | Description |
|---|---|---|---|
| `post_type` | string |  | One post type; empty for all content types. |
| `type` | string |  | The same as post_type. |
| `status` | one of `publish`, `future`, `draft`, `pending`, `any` |  |  |
| `search` | string, max length `100` |  |  |
| `parent` | integer, min `0` |  | Only the children of this page or entry, 0 for the top level. |
| `language` | string, pattern `^[a-z0-9_-]+$` |  | With Polylang: only this language (slug). |
| `fields` | one of `full`, `compact` |  | compact returns only id, type, status, title, slug, link and hash per item, with path, language and package where it has them: enough to find a post, at a fraction of the size. |
| `since` | string, pattern `^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?)?$` |  | Only content modified after this date. |
| `after` | string, pattern `^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?)?$` |  | Only content dated after this date. |
| `limit` | integer, min `1`, max `100` |  |  |
| `page` | integer, min `1` |  |  |
| `terms_of` | string, pattern `^[a-z0-9_-]+$` |  | A taxonomy of the listed content types, such as category or post_tag: term_list then names its terms with id, slug, name, count of posts, parent, description and hash, for taxQuery of a query loop, terms of a post or leitvia/update-term, up to 500 per call by name. Combine with limit 1 when only the terms count. |
| `terms_page` | integer, min `1`, default `1` |  | Page of term_list, 500 terms each; term_list_next names the following page, null at the end. Only with terms_of. |
| `terms_search` | string, min length `1`, max length `100` |  | Only terms whose name or slug contains this text. Only with terms_of. |
| `terms_slugs` | array of string, pattern `^[^\s]+$`, min items `1`, max items `100` |  | Only the terms with these slugs, such as the categories a query loop should show. Only with terms_of. |

Output: `items` array of object; `total` integer; `pages` integer; `term_list_total` integer; `term_list_next` integer or null; `term_list` array of object { id, slug, name, count, parent, description, hash }.
