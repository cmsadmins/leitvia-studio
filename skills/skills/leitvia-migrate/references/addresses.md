# Addresses and redirects

Details for `leitvia-migrate` when addresses change. A migration keeps titles, slugs, parent pages and post dates; a slug change is a URL change and no part of it.

- **New addresses** (a relaunch with a new structure, on the person's word): every old path gets its permanent redirect with `leitvia/set-redirects` (rows of `from` and `to`, no loops), in the same package as the new pages. The list replaces the saved one (at most 1000 rows): read the current rows with `leitvia/get-seo` (`redirects`) first and keep them.
- **SEO plugin active:** the rows stay inactive while it runs; the redirects then belong in that plugin, an open item for the person.
- **Permalink structure** of the old site: `leitvia/set-permalinks` (`structure` such as `/news/%postname%/`, `category_base`, `tag_base`), before the posts are imported. A base may have several levels, as in Settings, Permalinks: `category_base` `wissen/thema` gives `/wissen/thema/<slug>/`. Each level is a slug, categories and tags need different bases, and the rewrite rules follow on the next request. It waits for a person, and its `notice` says when published posts move. Pages keep their addresses either way. A post that lay without the prefix on the old site gets a row from its old path.
- **Status:** dropped for good `"status": 410` without `to`; moved for a while `302`.
- **Old addresses with a query** (`/?p=45`) get that query in `from`. The row also matches requests with further parameters (such as `?von=`), which go along to `to`, and the row with the most parameters wins.
- **Links by post ID in the content** (`/?p=45`): a write stores the address of the post; `leitvia/repair-links` with `auto: true` and without `post` repairs the rest site-wide.
- **A section that a building block takes over** (old pages at `/docs/` with subpages, and a building block for documentation wants that base): `leitvia/add-building-block` and `leitvia/define-content-type` refuse a base that a published page holds. Send `migration: true`: the type gets `keepPages`, and every address stays with its published page until an entry of the type with the same path is published (a draft takes nothing). Import or write the entries as drafts, sort them, publish them one by one. The archive at the base follows once no published page holds it: set the old root page to draft (its subpages keep working; the trash renames its slug and breaks them). `keepPages: false` on the type hands it every address at once. Old pages below a published entry (`/docs/install/linux/` under the entry `install`) keep their addresses too, and the search of the type (`?post_type=docs&s=…`) and the search of the site find the published entries meanwhile. The search of the site finds the old pages beside them, too, until they go; `hideKeptPages: true` on the type (`leitvia/define-content-type`, with `keepPages`) leaves the published page at the base and the pages below it out of the site search, while their addresses stay. It works on every type with `keepPages`, also one a building block brought (such as offerings): send `{"postTypes": {"offering": {"hideKeptPages": true}}}` as the declaration. With Polylang it covers the base page of each language (its translations) and the pages below it, and the kept pages keep their addresses under `/de/` too. Set it once the entries cover the old pages; it ends with `keepPages: false` at the switch. It hides pages only: entries of the type stay in the site search, also on a site with Polylang where the type itself is not translated.
- **Post types of other plugins** (such as `news` of a news plugin): add their key to `adoptedPostTypes` with `leitvia/define-content-type`. After a person applied it, `leitvia/list-content` and `leitvia/update-content` reach their entries and `leitvia/update-template` their templates `single-<type>` and `archive-<type>`; new entries still come from that plugin. Without comments or author box: read `single` with `leitvia/get-template` and send it as `single-<type>` without `core/comments` and without the `core/pattern` `leitvia/hidden-page-post-author`.

## Media addresses

Other sites, search engines and image search link the files of the old site: images in every size (`-300x200`), PDFs and other documents. A move gives them new paths: an import loads each file into the folder of the current month under a cleaned name (`2013/12/Brownie-Guide.pdf` becomes `2026/12/brownie-guide.pdf`), and the old address ends in 404.

- **Inventory:** list the old path of every image and file the content links, with its case and its sizes.
- **Kept paths:** an add-on can make the import keep the old folder and name of each file. After the first import fetch one old image path: when it answers with the file, the paths are kept and need no rows.
- **Otherwise one redirect per file:** a row of `leitvia/set-redirects` from the old path (`/wp-content/uploads/2013/12/Brownie-Guide.pdf`) to the new address of the same file, status 301. `report.media` of the import and `leitvia/list-media` give the new addresses. The rows share the limit of 1000 with the pages; more files than free rows: ask the person.
- **Documents** a post links (PDF, office files) load with `leitvia/import-post`; a file no post links goes in with `leitvia/add-media` (a PDF up to 5 MB).
- **The server decides first.** A redirect or a kept path for a missing file works only when the web server passes a missing file under `/wp-content/uploads/` to WordPress (nginx: `location ^~ /wp-content/uploads/ { try_files $uri /index.php?$args; }`). Many hosts answer 404 themselves: name the rule to the person for their host.
- An open point about old media addresses stays open until the [check](#check-old-addresses) passed; never mark it done before.

## Content left out

The person decides which posts and pages move. Each old address you leave out gets a row: 301 to the page that now answers the same question, else `"status": 410`. A redirect to an image or file for a page address is wrong; WordPress guesses such targets for addresses it does not know, so give every left out address its row.

## Check old addresses

Before the domain moves to the new site and again after it:

1. A list of the old addresses: the sitemap of the old site or an archive, every page and post, the left out ones, and a sample of at least 20 media paths (both cases, a size, every PDF).
2. Fetch each on the new site, slowly (one request a second or less): it answers 200, or 301 to the same page or a byte equal file, or 410. A saved row is no proof; a host can serve files before WordPress sees the request.
3. The sitemap of the new site lists no address that redirects, and its robots.txt names the sitemap.
4. A security plugin that blocks after many 404 also blocks search engines that follow old links after a move, and your own check. A fetch that answers 403 or 429 is such a block: stop, and tell the person which setting to relax for the weeks after the move.

Report the list with the answer per address.
