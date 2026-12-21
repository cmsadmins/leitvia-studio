# leitvia/update-seo

Generated from Leitvia Studio 1.3.78. Do not edit. Group: Maintain. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Update SEO data.** Writes SEO title, meta description, robots and Open Graph of one post through the active SEO plugin. The heading of the page stays. og_title (at most 90 characters) and og_description (at most 200) are the title and text of the preview when the page is shared, og_image its image as the ID of an image from leitvia/list-media (0 hands it back); without them the preview takes the SEO title and description and the featured image, else the logo or site icon. Without an SEO plugin Leitvia Studio prints them as Open Graph and Twitter Card tags. It covers posts, pages and entries in Yoast SEO, Rank Math, SEOPress or The SEO Framework; without an SEO plugin Leitvia Studio stores them and prints them in the head, the title as written, followed by " | " and the site name where it fits (leitvia/set-seo-titles); with another SEO plugin it is rejected with leitvia_no_seo_plugin. Read the post with leitvia/get-seo first and send its hash as base_hash. A title has at most 60 characters as the page prints it (the front page 75, for the name of the site and its claim), a description 50 to 160 (else written with a notice); an empty string hands the field back to the template of the plugin, without a plugin to what WordPress prints. Say only what the page says: every number in title or description must appear in the title, excerpt or content of the post. A star rating (a number beside a star sign or written as 4.8/5) needs the confirmed aggregate_rating of leitvia/set-organization and must equal its value; its count of reviews counts as said, and so does a number a waiting change of the same package key brings to the page. schema_type sets the type of the page in structured data (AboutPage for an about page, none for no article), in Yoast SEO, Rank Math or Leitvia Studio. Autonomy and change packages work as for leitvia/update-content; a live write gets a change package for leitvia/rollback. term in place of post sets title and description of a category, tag or other term (the meta of its archive) in Rank Math, SEOPress or Yoast SEO, without an SEO plugin in Leitvia Studio; send the hash of the term from get-seo as base_hash. The facts count against the name and description of the term. Yoast SEO keeps them in a setting of its own, so there the change waits in a change package for a person; The SEO Framework is not supported for terms.

MCP tool `leitvia-update-seo`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `post` | integer, min `1` |  | Post ID from leitvia/list-content. |
| `term` | integer, min `1` |  | In place of post: the ID of a category, tag or other term from terms_of of leitvia/list-content; takes title and description only. |
| `archive` | string, max length `20` |  | In place of post: the key of a content type whose archive (the overview at its address, such as /docs/) takes the title and description, without an SEO plugin only. base_hash is empty then; like every setting it waits in a change package for a person. |
| `title` | string, max length `200` |  |  |
| `keep_length` | boolean |  | true takes a longer title as it is, for a title that ranks on the old site and moves along unchanged; the length is no reason to refuse then. Never for a new title. |
| `description` | string, max length `500` |  |  |
| `noindex` | boolean |  | Keep the page out of search results. false hands it back to the default of the plugin. |
| `nofollow` | boolean |  | Ask search engines not to follow the links of the page. |
| `og_title` | string, max length `200` |  |  |
| `og_description` | string, max length `500` |  |  |
| `og_image` | integer, min `0` |  | ID of an image from leitvia/list-media for the preview when the page is shared, at least 1200 pixels wide; 0 hands it back to the featured image. |
| `schema_type` | one of ``, `none`, `WebPage`, `AboutPage`, `ContactPage`, `ProfilePage`, `FAQPage`, `CollectionPage`, `ItemPage`, `Article`, `BlogPosting`, `NewsArticle`, `TechArticle` |  | Type of the page in structured data. A page type (WebPage, AboutPage, ContactPage, ProfilePage, FAQPage, CollectionPage, ItemPage) makes the page that type with no article; an article type (Article, BlogPosting, NewsArticle, TechArticle) prints an article of that type; none prints no article; an empty string hands it back to the default. Yoast SEO keeps it as page and article type; beside Rank Math Leitvia Studio sets the type in its graph and leaves the schema of the post as it is, so Organization, WebSite and breadcrumbs stay; without an SEO plugin Leitvia Studio prints it; SEOPress and The SEO Framework refuse it. |
| `base_hash` | string | yes | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: every write with the same key waits in one change package, even where it could go live. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
