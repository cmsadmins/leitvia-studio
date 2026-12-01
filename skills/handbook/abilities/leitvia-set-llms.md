# leitvia/set-llms

Generated from Leitvia Studio 1.3.65. Do not edit. Group: Set up. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Set llms.txt and AI crawlers.** Sets llms.txt, the file at the root of the site that tells AI assistants what the site is about, and whether robots.txt lets AI crawlers in. llms.txt is built on each request: the site name, summary (at most 500 characters, empty for the tagline), the pages with the page frame hub, the pages with a service and price (leitvia/set-page-structure), the extra pages of pages (IDs, published) and, with news above 0, that many latest posts with title and excerpt (at most 50, 0 by default). enabled switches the file off and on, ai_crawlers false disallows the crawlers of AI search and assistants in robots.txt (default true, they may crawl as every other crawler). disallow closes paths of the site to every crawler in robots.txt, such as /downloads/ (each with a leading slash, no spaces or line breaks, at most 20; the list replaces the saved one, an empty list removes all). Only on a site open to search engines and, while an SEO plugin is active (Rank Math serves an llms.txt of its own), only with take_over true, which makes Leitvia Studio answer /llms.txt before the plugin; enabled false or take_over false hands the address back to the plugin. A file llms.txt in the root folder of the site (Yoast SEO writes one) answers before WordPress, so neither helps there. Otherwise the setting is saved and notice says what holds the file back; get-seo shows llms.requested, llms.enabled, llms.held_back and llms.served_by. Only the fields you send change. base_hash is llms.hash of leitvia/get-seo, or empty. Like every setting it waits in a change package for a person.

MCP tool `leitvia-set-llms`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `enabled` | boolean |  |  |
| `summary` | string, max length `500` |  |  |
| `pages` | array of integer, min `1`, max items `50` |  |  |
| `ai_crawlers` | boolean |  | false disallows the crawlers of AI search and assistants in robots.txt. |
| `take_over` | boolean |  | true serves the llms.txt of Leitvia Studio while an SEO plugin is active, in place of the one of the plugin; false (the default) leaves /llms.txt to the plugin. |
| `news` | integer, min `0`, max `50` |  | Number of latest posts llms.txt lists with title and excerpt, 0 for none. |
| `disallow` | array of string, pattern `^/[^\s#]{0,199}$`, max items `20` |  | Paths robots.txt closes to every crawler, such as /downloads/; the list replaces the saved one. |
| `base_hash` | string | yes | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: a write with a key always goes into the change package of that key, even where the autonomy would allow it live, and operations with the same key share that package. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
