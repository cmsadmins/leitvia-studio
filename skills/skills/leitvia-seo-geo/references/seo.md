# SEO and GEO details

The rules behind steps 2 to 6 of [leitvia-seo-geo](../SKILL.md).

## Site visibility

Check this before any page. A site that tells search engines to stay away gains nothing from good titles.

| Check | Where | Finding |
|---|---|---|
| Indexing | `indexable` of `leitvia/get-seo` (false when "Discourage search engines" is ticked in Settings, Reading) | false on a live site: high |
| Robots of the home page | `<meta name="robots">` of the public home page | `noindex`: high |
| robots.txt | `/robots.txt` | `Disallow: /` for all crawlers: high; no `Sitemap:` line: low |
| Sitemap | `/wp-sitemap.xml` or the sitemap of the SEO plugin | missing or empty: medium. With `indexable` false WordPress serves no sitemap and no `Sitemap:` line: no finding of its own, it comes back with indexing |
| News sitemap | `news_sitemap` and `news_sitemap_held_back` of `leitvia/get-seo`, `/news.xml` | missing on a site with news: medium. With `indexable` false (`news_sitemap_held_back` says why) no finding of its own, as for the sitemap |

`leitvia/update-seo` refuses a title over 60 characters (the front page 75, for the name of the site and its claim). A description under 50 or over 160 characters is written with a `notice`: keep a wording the person gave, fit your own. Never leave a page without its lines because the source was too long. After `leitvia/create-content` with `seo`, read `leitvia/get-seo` to see what was stored.

`effective` of `leitvia/get-seo` is what the page prints: an empty `seo.description` with source `term_description` is no gap, `none` is.

Only the person changes indexing (untick 'Discourage search engines' in Settings, Reading); propose it plainly. A site that is not live yet may stay hidden; say so and move on.

## Titles and descriptions

| Field | Rule |
|---|---|
| Title | At most 60 characters, the main topic first, unique on the site. Name what the page offers, not "Home" or "Welcome". An SEO plugin usually adds the site name; do not add it twice. Without one the title goes out as written. The front page may join name and claim up to 75 characters (`Name | Claim`); without a stored title it shows the site title and the tagline of `leitvia/set-site-identity` joined by ` | `. |
| Description | 120 to 160 characters, one or two full sentences that say what a visitor finds and why it helps. Unique per page. No list of keywords, no quotation marks around the whole text. |
| Language | The language of the page. A page in German gets a German title, whatever the language of the person. |
| Numbers | Only numbers the page holds: prices, years, counts. A number the page writes as a word (sixteen, sechzehn, seize, dieciséis; 0 to 20, the tens, 100, 1000) and text that a shortcode of the page puts out count as held. `leitvia/update-seo` rejects the others with `unsupported_fact`. |

Open Graph (the preview of a shared link): `leitvia/update-seo` writes `og_title` (at most 90 characters), `og_description` (at most 200) and `og_image` (image ID, 0 hands it back), only where the preview should differ from SEO texts and featured image. Without an SEO plugin Studio prints Open Graph and `twitter:card` on every page, falling back to SEO title and description, featured image, then logo or site icon; suggest a featured image for pages people share.

Fields `leitvia/get-seo` reads but `leitvia/update-seo` does not write: canonical and focus keyword. Report problems with them for the person to fix in the SEO plugin. Without an SEO plugin Leitvia Studio prints the canonical of archives. A canonical that points to another page is often deliberate (a copy of a page); ask before you call it a mistake.

The archive of a content type (such as `/docs/`) takes title and description with `archive` (the type key) in place of `post` and an empty `base_hash`, without an SEO plugin only. Categories, tags and other terms take title and description with `term` (the ID from `terms_of` of `leitvia/list-content`) in place of `post`: in Rank Math and SEOPress as term meta, without an SEO plugin in Leitvia Studio, which prints them on the archive; read them and the `hash` for `base_hash` with `terms` of `leitvia/get-seo`. The numbers of the texts must appear in the name or description of the term. Yoast SEO keeps them in a setting of its own, so there the change waits in a change package for a person; The SEO Framework is refused with `leitvia_no_seo_plugin`. Example: `{ "term": 12, "title": "Exhibitions at the Glass Museum", "description": "…", "base_hash": "<hash>" }`. The 404 page and author archives have no target for `leitvia/update-seo`. Report a wish for other titles there as a setting of the SEO plugin for the person. The visible heading of the 404 page comes from the template `404` (`leitvia/update-template`). Category and tag archives are hubs of their topic: the visible title is the name of the term alone, and the description of the term is the intro below it, the text search engines and AI answers quote for the archive. Write it with `leitvia/update-term` (name and description, headings from h2 down); `leitvia/audit-site` reports a description with an h1 (`leitvia/term-heading`).

Common findings and what to do:

| Finding | Do |
|---|---|
| Two pages with the same title | Give each the topic that sets it apart. |
| Description empty | Write one from the first paragraph; the plugin would otherwise take any text of the page. |
| Description from `defaults` only (no plugin) | List it as a suggestion; WordPress prints no meta description by itself. |
| `noindex` on a page that should be found | Checkpoint Indexing; never change it on your own. |
| Legal page, search page or thank-you page indexed | Same checkpoint; many sites keep them out of search. |

## Structure for AI answers

AI search (Google AI Overviews, ChatGPT search, Perplexity, Copilot) quotes short passages that make sense alone. What helps, all of it also good for people:

- The first paragraph answers the main question of the page in two or three sentences: who offers what, where, for whom.
- Headings name their section ("Prices for a bike service", not "More"). One `h1`, then `h2` and `h3` in order.
- Under each `h2` a paragraph of about 40 to 80 words that stands alone: the subject by its name, not "she", "this" or "we", with a figure or source. A definition in one sentence.
- Steps as numbered lists, comparisons as tables, facts with their unit and date. A page that carries facts shows when they held ("as of", or `dateModified`).
- Links: every service links the next fitting service and at least one proof (article, book); a post links the service of its topic; no page stays without a link to it.
- Articles show their date and author; keep both visible.
- Names stay the same everywhere: the organization, products and places as on the imprint.
- Questions people ask may become headings, answered right below, when the page really answers them. No invented FAQ.

Structured data: an SEO plugin prints it by its settings. Without one Studio prints, with its setting for structured data on, one graph per page: `WebSite` (`@id` `<home>/#website`) on every page, page nodes `isPartOf` it (a page without a kind, an article or an FAQ gets a plain `WebPage`; `schema_type` `none` keeps it out; a second JSON-LD script in the content, often from an older plugin, a Custom HTML block or a plugin block that prints it on render, is `leitvia/foreign-schema` in `leitvia/audit-site`: remove that block, and a self-given `Review` or `AggregateRating` always, since it counts as spam), the organization on the front page, `BlogPosting` or `NewsArticle` with the organization as publisher and `BreadcrumbList` on posts (author: the organization when the account carries its name, else a `Person`), `BreadcrumbList` on every page that shows breadcrumbs, with the items on screen, `CollectionPage` on the posts page, category and tag archives and date archives (year, month, day), `ProfilePage` on author pages and the page of a person, `AboutPage` and `ContactPage` by `kind`, `Service` or, with `service.type` `software`, `SoftwareApplication` (`application_category`, `operating_system`, `download_url`), `Book` per entry of `books` (`name`, `author` or `authors`, with a profile in `people` the `Person` by `@id`, else by name, `isbn`, `publisher`, `date_published`, `image`, `url`), and `FAQPage` from the FAQ block or from a group with the block style `faq` (headings as questions, the blocks below them as answers, open on the page) in the same graph; `Service` and `Book` have an `@id`, `service.provider` names a person; `defaults.schema` of `leitvia/get-seo` names the type of a post. On the front page the organization is `Organization` or a subtype of `LocalBusiness` with its details (`organization` of `leitvia/get-seo`): [local business and jobs](local-business.md). Per page `leitvia/set-page-structure` sets the hub (breadcrumbs Home, hub of the hub, hub, page; the hub wins over a parent page) and a service with its price as `Service` and `Offer` (net with `vat_included` false; a range with `max_price`; packages with `offers`, one `Offer` each in an `AggregateOffer`, a package with a range its own `max_price`; `highPrice` the top of all). With an SEO plugin its graph stays the graph of the page, Studio adds only what it lacks: `FAQPage`, `Review`, `Service` and the nodes of add-ons where the plugin has no node of that type, the visible `BreadcrumbList` when it prints none, `AboutPage`, `ContactPage` or `ProfilePage` as the type of its `WebPage` (without the article the plugin may add), the author of an article as the `Person` of `leitvia/set-organization` `people` with the address of its page (while `people` has profiles with pages, an account without a profile of its name is the organization; the website of a user profile is `sameAs` only with the person's setting for it), and `publishingPrinciples` on its organization. In Yoast SEO all of this goes into its graph; beside Rank Math the nodes with text stand in their own script, named by `@id` from its graph. A type the person chose in the plugin wins. After a change check the page source: one article, one `FAQPage`, no `&amp;` in names. Never add JSON-LD in content blocks; a type for entries of its own is plugin code on the filter `leitvia_studio_schema_nodes`. Add-ons show what they add there under their own key in `structure` of `leitvia/get-seo` (filter `leitvia_studio_seo_structure`), for example a glossary as `DefinedTermSet` with a `DefinedTerm` per term page; set such data through the field or ability the add-on names, never as JSON-LD by hand.

Type per page: `schema_type` of `leitvia/update-seo` (`WebPage`, `AboutPage`, `ContactPage`, `ProfilePage`, `FAQPage`, `CollectionPage`, `ItemPage`, `Article`, `BlogPosting`, `NewsArticle`, `TechArticle`, `none`, empty for the default). Yoast SEO keeps it as page type and article type (a page type sets the article type `None`), Studio as `_leitvia_schema_type`, which it prints without a plugin and uses for the graph of the plugin. Beside Rank Math the schema of the post stays untouched (its `off` would leave only the `BreadcrumbList`): Studio sets the type of the `WebPage` or of the article in the graph and drops the article for a page type or `none`, so `Organization`, `WebSite` and `BreadcrumbList` stay. An empty type and a rollback delete the meta instead of writing an empty value. SEOPress and The SEO Framework refuse it (`leitvia_no_seo_plugin`). After a change check one page in the source: `Organization`, `WebSite`, the page type, `BreadcrumbList`, no node with an empty `@type`.

People: `people` of `leitvia/set-organization` (profiles with `name`, `job_title`, `description`, `image`, `same_as`, `knows_about`, `page`) gives founder, authors of the same name and the `ProfilePage` on `page` one `Person` `@id`; every profile except the founder stands as `employee` of the organization wherever it prints (front page), the owner included. A person with a `page` gets the `ProfilePage` there only; an `author_page` of a post that names another page (a booking page) adds none. Only what the site says about the person. Every page names one `Person` `@id` per person and one organization `@id`; the profiles of `same_as` are linked visibly on the page of the person, and the author box says what the data say. No profile for founder or news authors: low, medium on a news site.

## Google News

Google decides which sites appear in Google News; the person applies in the Google Publisher Center. What the site can do:

- Structured data `NewsArticle` on news posts, from Leitvia Studio or the SEO plugin; `schema_type` of `leitvia/get-seo` shows it per post.
- The news sitemap `/news.xml` with the posts of the last 48 hours, listed in `robots.txt`.
- Transparency pages: imprint, contact, an editorial page (who writes, how sources are checked, how corrections work) and author pages with a biographical info. Missing ones go into the report for `leitvia-page` and the person.
- A featured image of at least 1200 px width on every news post, and `max-image-preview:large` in the robots meta, so large previews may show. Most SEO plugins print it; report it when the public post lacks it.
- Visible date and author, a title without clickbait that matches the h1, no new date on old posts. Studio keeps "Updated" and `dateModified` when a save leaves title, excerpt and words alone (meta, markup, patterns).

## llms.txt

`llms.txt` is a proposed plain text file at the root of a site (`/llms.txt`) that tells language models what the site is and which pages matter. Not every AI service reads it; it costs little and harms nothing. Without an SEO plugin Leitvia Studio serves it on each request (no file): `# site name`, `> summary` (setting of `leitvia/set-llms`, else the tagline), then `## Topics` (pages with the page frame hub), `## Services and prices` (pages with a service and price of `leitvia/set-page-structure`), `## Pages` (the `pages` of `leitvia/set-llms`) and, with `news` above 0, `## Latest posts` (that many newest posts, at most 50), each a link with its excerpt (a post without one gets its first words). Keep the excerpts of these pages one quotable sentence. With an SEO plugin Studio leaves `/llms.txt` to the plugin until `take_over` of `leitvia/set-llms` is true: then Studio answers first (before the module of Rank Math, which lists posts and pages of its own choice). `served_by` of `llms` in `leitvia/get-seo` says who answers, `status` (with `probe` true) what the address returns. On a site still closed to search engines `/llms.txt` answers 404; `preview` true in `leitvia/get-seo` gives the text of llms.txt (`llms.preview`) and of robots.txt (`robots.preview`) as the site serves them once open, so check both before going live. A file `llms.txt` in the root folder (Yoast SEO writes one while its llms.txt is on) answers before WordPress; `served_by` is `yoast` or `file`, and only the person can switch it off. Where Studio cannot serve its file, draft it as below for the person.

Draft from pages you read, in Markdown:

```
# Name of the organization

> One sentence: what the organization offers, where and for whom.

## Main pages

- [Services](https://example.org/services/): what is offered, with prices
- [About](https://example.org/about/): team and history

## Optional

- [News](https://example.org/news/): recent articles
```

Only published pages that should be found, each with a short note from its description. No pages with `noindex`, no private data.

## AI crawlers

`robots.txt` decides which crawlers may read the site, AI crawlers included (for example `GPTBot`, `OAI-SearchBot`, `PerplexityBot`, `Google-Extended`, `ClaudeBot`). Blocking them keeps the site out of the answers of those services; allowing them lets the services use the texts. That is a decision of the person about their content. Report what `robots.txt` says today and what each choice means; change nothing. `robots` of `leitvia/get-seo` reads it as served: `served_by` (`wordpress`, with the rules of every plugin, or `file`), `ai_crawlers` (per crawler whether its rules allow the site) and, with `probe` true, `status`; a 404 means the web server answers before WordPress, a finding for the host. Paths the person wants closed to every crawler (a download folder, for example) go in `disallow` of `leitvia/set-llms`, each with a leading slash; Studio writes them into the group `User-agent: *`.
