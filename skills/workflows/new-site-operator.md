# Workflow new-site: steps of the operator

Details for the operator of [new-site](new-site.md): what happens on the server with WP-CLI, which the agent never does.

## MCP server

The MCP server `leitvia` (`/wp-json/leitvia-studio/v1/mcp`) comes with Leitvia Studio; there is nothing to install. `leitvia/get-site-health` shows it under `mcp`: the address in `url`, the revisions in `protocols` and, with MCP Adapter active, its version in `version`. When a client cannot connect, the agent works over the REST API at `/wp-json/wp-abilities/v1/abilities/<name>/run` with the same application password, which does everything MCP does. For setting up a new site the address `/wp-json/leitvia-studio/v1/mcp?group=setup,build` lists only the read tools and those that set up and build, which keeps the context of the agent small.

Optional: for agents that use the default server of the plugin MCP Adapter, install it in the tested version:

```sh
wp plugin install https://downloads.wordpress.org/plugin/mcp-adapter.0.7.2.zip --activate
```

Leave the experiment MCP Access of the AI plugin off on such a site: it installs the newest MCP Adapter from WordPress.org.

## Split large briefs

An agent that reads a whole design, concept and SEO brief and every photo before it builds runs out of context and restarts without building a page. Give it the briefing and the site wide steps (setup, brand) as the first task, then one task per page with only the part of the design, concept and SEO brief for that page, and the accessibility check as the last task. Each task starts from the contract and the package key, so nothing has to stay in the context in between.

## Test license of Pro

A test or demo site on your own machine (WordPress Playground or wp-env, both with `WP_ENVIRONMENT_TYPE` `local`) has no license key. How the operator unlocks Pro there before the agent starts is in the skills of Pro (references of the skill for industry recipes, section "Test and demo sites"); it works only on such a local site. Check it before the first run: `leitvia/list-recipes` reports the recipe of the briefing as `available: true`.

If the agent of a test run may take the checkpoint "Package applied" itself, say so in the briefing ("the agent may apply packages as admin in the Inbox"), with the admin access. Without that sentence each run stops at its package.

## JSON error answers of the REST API

Every rejection of an ability is an answer with a 4xx status and a JSON body (`code`, `message`, `data`). A web server that replaces it with an error page of its own hides every rejection from the agent, which then sees only HTML. nginx does this with `fastcgi_intercept_errors on`, which ISPConfig sets when "Own error pages" is on for the website (`errordocs=1`): turn that option off for the site, or set `fastcgi_intercept_errors off;` for `/wp-json/`. Check it before the first run:

```sh
curl -s https://<site>/wp-json/wp/v2/nonexistent
```

The answer must be JSON with `"code":"rest_no_route"` and status 404 (`curl -s -o /dev/null -w '%{http_code}' <url>` prints the status), not an HTML page.

## Brand fonts

A family that is not bundled comes into the Font Library of WordPress, on the site itself. Leitvia Studio then gives a token set the faces of that family, no font CDN is involved. The agent cannot do this: the routes need `edit_theme_options`. Run it before the token set is activated, with an application password of an administrator, once per family and once per file:

```sh
curl -u '<admin>:<password>' https://<site>/wp-json/wp/v2/font-families \
  -F theme_json_version=3 \
  -F 'font_family_settings={"name":"Brand Sans","slug":"brand-sans","fontFamily":"\"Brand Sans\", sans-serif"}'
# id of the answer:
curl -u '<admin>:<password>' https://<site>/wp-json/wp/v2/font-families/<id>/font-faces \
  -F theme_json_version=3 \
  -F 'font_face_settings={"fontFamily":"Brand Sans","fontWeight":"400","fontStyle":"normal","src":"file-0"}' \
  -F file-0=@brand-sans-400.woff2
```

A variable font is one file with `"fontWeight":"100 900"`. Check the license before you upload.

## Child theme from the start

With Leitvia Pro, Leitvia Child is the active theme by default: activating Pro on a site with the theme Leitvia creates it and switches once, and Studio carries styles and templates over. Who goes back to Leitvia stays there. Not in a multisite network and not where file changes are off (`DISALLOW_FILE_MODS`); there, and without Pro, the steps below apply.

A site with a design of its own (design file, Figma, brand rules beyond colors and fonts), or one that will differ from the patterns, runs on Leitvia Child from the first day, so site styles have their place and no switch comes later. In the bootstrap of [new-site](new-site.md), in place of `wp theme install leitvia --activate`:

```sh
wp theme install leitvia
wp theme install leitvia-child.zip --activate
```

`leitvia-child.zip` is the zip of the latest release of cmsadmins/leitvia-child; Leitvia stays installed as its parent. Then Leitvia Studio and the rest of the bootstrap as usual. Check it before the first run: `leitvia/get-site-health` reports `theme.slug` `leitvia-child` and `theme.parent` `Leitvia`.

A site that already runs on Leitvia switches once Leitvia Studio is active (Appearance, Themes, or `wp theme activate leitvia-child`). Studio copies global styles with the active token set, edited templates and edited template parts to the child theme when it has none of its own; nothing in the target is overwritten, and the originals stay with Leitvia.

Updates never activate the parent: `wp theme update leitvia`, or for a fixed version `wp theme install leitvia.zip --force` without `--activate`. `--activate` on Leitvia replaces the child theme as the active theme, and templates and parts edited from then on land in the other theme, so the site has them split over two. Leitvia Child is updated the same way, with `--force` and without `--activate` while it is active; a child theme Leitvia Pro created gets no updates, it belongs to the site. After every update `theme.slug` of `leitvia/get-site-health` is still `leitvia-child`.

## Site styles in the child theme

Some findings of an agent are only a matter of look: a line, a hover color, a size between two steps, on a pattern that already fits. The agent writes them as findings of the type site style, with selector, effect and role values ([deviations](../skills/leitvia-page/references/deviations.md)); it writes no CSS. Before a new pattern is built, the operator restyles the existing one for this site in `assets/css/site.css` of Leitvia Child, which loads after the styles of Leitvia, on the front end and in the editor, once it holds a rule. Rules: role custom properties only (`var(--wp--preset--color--accent)`), no hex, no `!important`, nothing from another host, select by block style or block class, never by generated ids, motion only under `prefers-reduced-motion: no-preference`. A rule every site would want is a finding for Leitvia, not a site style. The file stays small: no templates, parts or menus of its own, no script with HTML or embedded fonts ([what a site style is not](../skills/leitvia-page/references/deviations.md#what-a-site-style-is-not)). The file survives updates of Leitvia; keep a copy of it with the site (in its repository or backup), since an update of Leitvia Child with `--force` replaces it.

## A second language (Polylang)

The operator installs Polylang and adds the languages. Leitvia Studio then has Polylang translate the types of the content model with pages of their own (such as offerings and docs) beside posts and pages, and gives every post without a language the default one. The agent does the rest with abilities, in the same package:

1. New pages and entries: `leitvia/create-content` with `language` (`de`) and `translation_of` (the ID of the original); `sections` work as in `leitvia/compose-page`. Without the slug sharing of Polylang Pro a translation at the top level needs a slug of its own (`leistungen` next to `services`); entries below a translated parent keep theirs, so `/de/docs/install/` mirrors `/docs/install/`. With slug sharing the answer reports no `slug_changed` for the slug of the original, and linking leaves the hash of the original as it was: a later step in the same package on the original keeps its base hash. Old pages a type keeps (`keepPages`) keep their addresses in every language, and `hideKeptPages` leaves them out of the search of each language.
2. Existing posts: `leitvia/set-page-structure` with `translations`, such as `{"de": 878}`, links a translation; the post's own ID under a language sets its language, `null` unlinks. `leitvia/list-content` (filter `language`) and `leitvia/get-page-outline` show `language` and `translations`.
3. Header and footer: while Polylang shows a language other than its default, the theme shows the template part `<slug>-<language>` (`header-de`, `footer-de`) in place of `<slug>`; without one the part of the default language stays. The agent writes them with `leitvia/update-template-part` and `part` set to `header-de`; the part is created in the area of its base part.
4. Navigation: the second language gets a menu of its own, `leitvia/update-navigation` with `create: true`, `title` and `items`; `target.post` of the answer is the `ref` of `core/navigation` in `header-de`. `title` alone renames a menu.
5. Organization: `leitvia/set-organization` with `language` sets `description`, `contact_type`, `founder`, `copyright_holder`, `area_served` and `people` for pages in that language; the `page` of a person links its translation there on its own.
6. Names of types: the label of a type or taxonomy (such as `Documentation` of `docs`) is one for all languages. `leitvia/define-content-type` with `languageLabels`, such as `{"postTypes": {"docs": {"languageLabels": {"de": {"label": "Dokumentation", "singularLabel": "Dokumentationsseite"}}}}}`, names it for pages in that language: breadcrumbs, archive title, document title, facts and structured data. The admin keeps `label`. A page that keeps the base of the type (`/docs/`) names the breadcrumb with the title of its translation in that language.

## Pages of a legal plugin (Germanized)

WooCommerce Germanized, common in German shops, prints notes with links next to prices, in the cart and at the checkout: shipping costs, payment methods, how reviews are checked. It takes the target of each link from its settings; without a page there the link stays in the page with an empty address, which `leitvia/audit-site` reports as `empty-link` with the class it comes from. No ability changes plugin settings. Once the pages exist (the agent writes them like any page, a person applies the package), assign them in WooCommerce, Settings, Germanized, Legal, or with WP-CLI:

```sh
wp option list --search='woocommerce_*_page_id' --fields=option_name,option_value
wp option update woocommerce_shipping_costs_page_id <page ID>
```

Set every page option the list shows empty or 0 (for example `woocommerce_payment_methods_page_id`, `woocommerce_review_authenticity_page_id`), then run `leitvia/audit-site` again: no `empty-link` may remain on the product pages.

## Scripts of plugins from other providers

Leitvia Studio holds back a script until the visitor allows its category, `statistics` or `marketing`, when the filter `leitvia_studio_consent_scripts` names it by host (subdomains included) or by script handle. The script stays in the page as `type="text/plain"`, so the browser asks the host nothing; once the category is allowed, Studio runs it, its inline scripts and the scripts that depend on it in their order. Visitors allow and revoke in the block `leitvia/consent-settings` on the privacy policy page, a consent manager with the event `leitvia:consent-granted`. Find the hosts in the source of a page (`<script src=`) or the network tab of the browser, then add a small mu-plugin, for example `wp-content/mu-plugins/consent-scripts.php`:

```php
<?php
add_filter( 'leitvia_studio_consent_scripts', fn( array $entries ) => array_merge( $entries, array(
	array( 'host' => 'widgets.example.com', 'category' => 'marketing' ),
	array( 'handle' => 'example-stats', 'category' => 'statistics' ),
) ) );
```

Name every such provider, its purpose and its privacy policy in the privacy policy of the site. Load a page in a private window afterwards: the network tab shows no request to the host until the category is allowed.

Not covered: scripts a plugin echoes itself instead of enqueuing them, script modules, iframes, images and fonts that a plugin loads from another host. A loader that puts the URL together at run time, or a script that calls the host with `fetch`, is caught only by its handle: enter the handle, not the host. Check the network tab; for a plugin that still asks the host, ask its vendor for a consent option, or replace it.
