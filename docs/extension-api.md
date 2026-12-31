# Leitvia Studio Extension API

Leitvia Studio is extended through eleven typed registries. Studio itself uses the same registries as every add-on, so an add-on docks on without any change to Studio. This document describes API version 2 (`LEITVIA_STUDIO_API`); add-ons written for any version from `LEITVIA_STUDIO_API_MIN` up to it are accepted. Version 2 added the registries `mcp_prompts` and `mcp_apps`; an add-on that uses one of them declares `requires_api` 2.

Studio contains no code for keys or paid unlocks. Add-ons that need one handle it themselves.

## Lifecycle

1. Studio boots on `plugins_loaded`.
2. On `init` (priority 5) Studio, always listed as the add-on `leitvia-studio`, fires `leitvia_studio_init` with the `LeitviaStudio\Extension\Studio` instance. This is the only moment in which add-ons and registry entries can register. Registering earlier or later triggers `_doing_it_wrong()` and is ignored.
3. On `init` (priority 20) entries of the `blocks` registry are registered with core.
4. On `wp_abilities_api_categories_init` and `wp_abilities_api_init` entries of the `abilities` registry are handed to the core Abilities API. Core builds its abilities registry once, on the first call to `wp_get_abilities()`, `wp_get_ability()` or a similar function. A call on `init` before priority 5 builds it before Studio's entries exist, so they never reach core; query abilities later.
5. All other registries are read by the Studio modules that need them, when they need them.

`leitvia_studio()` returns the same `Studio` instance at any time after `plugins_loaded`.

## Registering an add-on

```php
add_action(
	'leitvia_studio_init',
	static function ( \LeitviaStudio\Extension\Studio $studio ): void {
		$studio->extensions()->register(
			'my-addon',
			array(
				'label'           => __( 'My Add-on', 'my-addon' ),
				'version'         => '1.0.0',
				'requires_studio' => '0.1.0',
				'requires_api'    => 1,
			)
		);
	}
);
```

| Field | Type | Rule |
|---|---|---|
| slug (first argument) | string | Lowercase letters, digits and hyphens. Unique. Usually the plugin slug. `leitvia` and `leitvia-studio` are reserved. |
| `label` | string | Shown on the Studio settings screen. Not empty. |
| `version` | string | Semantic version of the add-on, for example `1.4.0`. |
| `requires_studio` | string | Lowest Studio version the add-on works with. Compared with `version_compare( LEITVIA_STUDIO_VERSION, $requires_studio, '>=' )`. |
| `requires_api` | int | Extension API version the add-on was written for. Accepted when `LEITVIA_STUDIO_API_MIN <= requires_api <= LEITVIA_STUDIO_API`. |

`register()` returns `true` when the add-on is registered and compatible. A malformed registration (missing field, bad slug, duplicate slug, wrong moment) triggers `_doing_it_wrong()` and returns `false`. An incompatible add-on is kept with `compatible => false` and `reason` set to `requires_studio` or `requires_api`, so the settings screen can tell the site owner what to update. An incompatible add-on cannot register registry entries; stop when `register()` returns `false`.

`$studio->extensions()->all()` returns every registered add-on with `slug`, `label`, `version`, `requires_studio`, `requires_api`, `compatible` and `reason`.

## Registries

`$studio->registry( $type )` returns one registry; an unknown type throws `InvalidArgumentException`. Each registry checks its required fields:

| Registry | Required fields | Used by |
|---|---|---|
| `abilities` | `args` (array, the arguments of `wp_register_ability()`), `group` (`read`, `setup`, `build` or `maintain`) | Core Abilities API |
| `blocks` | `path` (string, folder or `block.json` passed to `register_block_type()`) | Core block registry |
| `lab_panels` | `label` (string), `script` (string, script handle of the panel), `order` (int), `capability` (string) | Pattern Lab detail view |
| `token_sources` | `label` (string), `callback` (callable) | Design tokens |
| `sync_targets` | `label` (string), `export` (callable) | Sync |
| `checks` | `label` (string), `scope` (`token_set`, `pattern`, `content` or `page`), `callback` (callable) | Studio checks, Gateway pipeline |
| `recipes` | `label` (string), `path` (string, absolute path to a `recipe.json`); optional `summary` (one sentence for the card of the Recipes screen, default the description of the recipe), `image` (address of a picture of the front page, 16:10, served by the add-on; base recipes use `assets/setup/<name>.webp`), `demo` (address of a live demo) and `action` (`label` and `url`, the way to make the recipe available while it is not, such as where a person unlocks it) | Gateway abilities `leitvia/list-recipes` and `leitvia/apply-recipe`, the Recipes screen |
| `patterns` | `title` (string), `description` (string), `area` (`hero`, `content`, `teaser`, `proof`, `cta`, `offer`, or `header` and `footer` for a pattern of a template part with the role `frame`, which `leitvia/update-template-part` takes and composition checks ignore), `composition` (array) | Contract data (`addonPatterns`), composition checks, `leitvia/list-patterns` |
| `building_blocks` | `title` (string), `description` (string), `model` (array, content model entries) | `leitvia/add-building-block`, recipes with `buildingBlocks`, `GET /leitvia-studio/v1/building-blocks` |
| `mcp_prompts` | `path` (string, absolute path to a Markdown file); optional `root` (folder its links may point into), `title`, `description`, `arguments` (list of `name`, `description`, `required`, `complete`) | MCP server `leitvia`: `prompts/list`, `prompts/get`, resources `leitvia://skills/<owner>/<path>` |
| `mcp_apps` | `title` (string), `path` (string, absolute path to an HTML file); optional `description`, `tools` (list of ability names), `data` (callable returning an array), `csp` (`connectDomains`, `resourceDomains`, `frameDomains`, `baseUriDomains`, each a list of `https://` origins), `prefers_border` (bool, default true) | MCP server `leitvia`: `ui://` resources, `_meta.ui` of the tools in `tools/list` |

A `token_sources` callback takes no arguments and returns a list of `array( 'title' => string, 'document' => array )`, each document a DTCG token document. `POST /leitvia-studio/v1/token-sets` with `source`, `index` and an optional `title` creates a set from one of them; it passes the same checks as an import (size, depth, contract roles, CSS allowlist, contrast). Studio registers `leitvia/current-site` (theme plus the changes from the Site Editor), `leitvia/active-theme` and `leitvia/style-variations`.

A `sync_targets` entry gets `export( array $package )` with `id`, `title` and `document` (the stored token document) and returns the exported result or a `WP_Error`. Studio registers `leitvia/download`, which returns the document; `GET /leitvia-studio/v1/token-sets/<id>/export?download=1` sends it as `<slug>.tokens.json`. Every other target appears with its `label` as an action in the token list and exports through `?download=1&target=<name>` as `<slug>.<second part of the name>.tokens.json` (`my-addon/flat` gives `brand.flat.tokens.json`); an unknown target answers 404. The stored document is the imported one with only `$extensions.com.leitvia.contractVersion` set, `{}`, `[]` and `1.0` included. JSON answers of the REST API, the download among them, write whole floats as `1` because core encodes them without `JSON_PRESERVE_ZERO_FRACTION`; JSON treats both as the same number, so this is accepted. The size limit of 512 KB applies to the stored, pretty printed form; larger documents are rejected with status 413.

Checks with the scope `pattern` receive the block markup of a pattern and return a list of findings, each an array with `rule` and `match`; Studio's own entry `leitvia/tokens` works this way.

Checks with the scope `content` or `page` run before every write of an agent (Gateway pipeline, step Checks) and in the ability `leitvia/audit-site`. The callback gets `( string $content, array $context )`: the new block markup and a context with `post` (0 for a new post), `post_type` and `ability`. It returns a list of findings, each an array with `severity` (`error` rejects the write with `leitvia_check_failed`, `warning` turns a live write into a change package), `block` (a `metadata.leitviaId` or a path ID such as `p:0.2.1`, empty for the whole page), `message` and `fix`; `check` defaults to the entry name. `content` checks look at the markup alone, `page` checks at the page as visitors get it: Studio's `leitvia/page-structure` renders the block template with `do_blocks()`, the content in place of the post content block, without an HTTP request. A check that needs another plugin is registered only when that plugin is active; it is missing without it, never failing.

Studio's own entries: `leitvia/headings`, `leitvia/alt-text`, `leitvia/link-text`, `leitvia/block-validity`, `leitvia/content-tokens`, `leitvia/content-contrast`, `leitvia/query-context` (scope `content`), `leitvia/page-structure` and `leitvia/composition` (scope `page`). They skip post types without the editor. `leitvia/composition` scores pages built from patterns (`metadata.patternName` of the root blocks) and warns below the minimum score of the gateway settings when the write also lowers the saved score. An image with an empty `alt` counts as decorative only with `metadata.leitviaDecorative` set to `true` on its block; without the mark it is a warning.

A field spec is one of `string` (not empty), `int`, `array`, `callable` or a list of allowed values. Additional fields are kept as they are.

```php
$studio->registry( 'checks' )->register( 'my-addon/contrast', $item, 'my-addon' );
$studio->registry( 'checks' )->get( 'my-addon/contrast' );       // Entry plus 'name' and 'owner', or null.
$studio->registry( 'checks' )->all( array( 'scope' => 'pattern' ) ); // Filter on scalar fields.
```

`register()` returns `false` and triggers `_doing_it_wrong()` when the name is invalid or taken, a required field is missing or invalid, the owner is not a registered, compatible add-on, or the call happens outside `leitvia_studio_init`.

### Naming

Entry names have the form `<owner>/<name>`, lowercase letters, digits and hyphens on both sides. The part before the slash is the slug of the registering add-on. Studio's own entries use the owner `leitvia-studio` and the prefix `leitvia/`; the slugs `leitvia` and `leitvia-studio` are reserved, so no add-on gets that prefix.

The owner argument is not authenticated: PHP cannot tell which plugin makes a call, and any code on the site can pass any registered slug. The prefix rule prevents accidental name collisions between add-ons, not deliberate misuse. Code running on the site is trusted as a whole, as everywhere in WordPress.

### Block catalog

Every entry of the `blocks` registry appears in the block catalog with its add-on as `owner`, so agents find add-on blocks next to Studio's own. The catalog reads the registered block type from core, never the files: name, title, description, category, `parent`, `ancestor`, the agent-relevant `supports`, the attributes of `block.json` as JSON schema (`type`, `enum`, `default`, `items`, `properties`, `source`) and the allowed children (`allowedBlocks`, otherwise the blocks naming it as `parent`). Core blocks Studio changes (`core/code`, `core/embed`, `core/tabs`) are listed with the owner `core` and an `extension` text.

Usage rules live in `catalog.json` next to `block.json`, because the `block.json` schema allows no own keys. A block without render callback also names its saved markup as `example`, so an agent writes it with its content in the HTML; the check `leitvia/block-validity` rejects such a block when it is empty or carries an attribute with a `source` in the comment:

```json
{
	"example": "<!-- wp:my-addon/note -->\n<div class=\"wp-block-my-addon-note\"><p>Text</p></div>\n<!-- /wp:my-addon/note -->",
	"usage": {
		"useWhen": "When the block is the right choice.",
		"avoidWhen": "When something else fits better, and what.",
		"a11y": "What authors must do to keep it accessible."
	}
}
```

Copy the file into the build next to `block.json` (Studio and add-ons with blocks add a `copy-webpack-plugin` pattern `blocks/*/catalog.json` to their webpack config). Without the file `usage` is `null`. `GET /wp-json/leitvia-studio/v1/blocks` (capability `edit_posts`) and `leitvia_studio_contract()->blocks()` return the catalog, described by `schemas/block-catalog.schema.json`; the filter `leitvia_studio_block_catalog` changes it.

### Abilities

Entries of the `abilities` registry are handed to `wp_register_ability()` on `wp_abilities_api_init`. Studio registers the ability category `leitvia` when at least one entry exists and uses it when `args` has no `category`.

When the entry is registered, before any hand-over, Studio checks that

- `args.permission_callback` is callable, and
- `args.meta.annotations` contains `readonly`, `destructive` and `idempotent` as booleans. Read abilities should also set `openWorldHint` to `false`, the key the MCP Adapter passes on to clients.

MCP clients assume the worst case when annotations are missing, so `register()` rejects an entry without them with `_doing_it_wrong()` and it never reaches core.

Studio never sets `meta.public` or `meta.show_in_rest`. An ability is exposed to REST or other clients only when its own `args` say so. An entry with `meta.show_in_rest` gets `meta.mcp.public` true unless its `args` set it, so the default server of the MCP Adapter offers it next to the server `leitvia`; exposure is not a permission, `permission_callback` always applies. Studio bundles no MCP Adapter and does not require one: abilities reach MCP clients through Studio's own MCP server at `/wp-json/leitvia-studio/v1/mcp`, and the default server of the MCP Adapter offers them as well when that plugin is active.

An entry whose `args.meta.long_running` is `true` runs as a task of the MCP extension `io.modelcontextprotocol/tasks` when the client declares it: the call answers with a task handle at once, Action Scheduler or WP-Cron runs the ability as the calling user, and the client polls `tasks/get`. The `permission_callback` runs first: a call the user may not make gets neither a task nor a question. A user holds at most three working tasks, a further call runs in the request; a task started over OAuth belongs to that connection and fails when it is revoked before the run. Studio sets it on `leitvia/apply-recipe`, `leitvia/audit-site` and `leitvia/export`. Long abilities report progress with `do_action( 'leitvia_studio_progress', $done, $total, $message )`; MCP clients get it as `notifications/progress`, tasks as `statusMessage`.

Before an MCP client that takes form elicitation (revision 2026-07-28) runs an ability that removes or reverts, the server asks the person for a yes: annotated `destructive`, its name without namespace starting with `delete-`, `remove-` or `reject-` or being `rollback`, without a `package` key and without `dryRun`. When required arguments with a closed list of values are missing (`enum`), it offers the choice. A yes counts for the whole call and is not asked again after a choice. A yes changes no permission: autonomy, checks and the Inbox apply as for any call. The filter `leitvia_studio_mcp_confirm` narrows or widens the questions.

Add-ons that call AI models use the WordPress AI Client (`wp_ai_client_prompt()`) and the site's Connectors; Studio ships no provider integration.

### Recipes

A recipe bundles what a site needs to start: style variation, optional token set and content model, header and footer, pages from page frames and patterns, navigation, reading settings and options that make the site collect or send less data. The format is `schemas/recipe.schema.json`; paths inside a recipe (`tokenSet`, `contentModel`) are relative to the recipe file and never leave its folder. Studio registers its base recipes `leitvia/blog`, `leitvia/company`, `leitvia/publication`, `leitvia/documentation` and `leitvia/shop` (requires `woocommerce`) in the same registry, from `recipes/<name>/recipe.json`.

```php
$studio->registry( 'recipes' )->register(
	'my-addon/restaurant',
	array(
		'label' => 'Restaurant',
		'path'  => __DIR__ . '/recipes/restaurant/recipe.json',
	),
	'my-addon'
);
```

`leitvia/list-recipes` lists every entry with `owner`, `title`, `description`, `requires`, the page slugs, `available` and a `reason`: a recipe whose `requires` names a plugin that is not active (matched by its folder name, for example `woocommerce`) is listed with `available: false`, and `leitvia/apply-recipe` refuses it with `leitvia_recipe_unavailable`. An invalid recipe file is listed with the validation message as reason.

`leitvia/apply-recipe` writes nothing itself. It calls `leitvia/define-content-type` (`declaration`), `leitvia/create-token-set` (`title`, `document`), `leitvia/set-variation` (`variation`), `leitvia/update-template-part` (`part`, `pattern`), `leitvia/compose-page` for each page (`title`, `frame`, `sections`, `kind`, `slug`, `parent`, `template`) and `leitvia/update-navigation` (`items` with `label` and `url`), then sets the reading settings, the pages under `connect` (privacy policy, WooCommerce terms) and the options through the pipeline. A navigation slug that is no recipe page links to the published page with that path, such as the WooCommerce shop page. All calls share one package key (`recipe-<owner>-<name>` unless the input names one), so whatever autonomy does not let go live ends up in one change package. A step whose ability is not registered is reported as `unavailable`. Pages that exist (same page kind, otherwise same slug below the same parent) or wait in the open package are skipped, as are settings that already have their value; running a recipe twice adds nothing. `page_on_front`, `page_for_posts` and child pages wait for their page (`waiting`) until it exists, so run the recipe again after the package was applied; `show_on_front` set to `page` waits together with `page_on_front` (`page_missing`), so the site never gets an empty static front page. The result lists every step with `status` (`live`, `draft`, `package`, `exists`, `waiting`, `unavailable`, `rejected`), `target`, `code`, `part` and the package ID.

With `settle: true` and no `package`, a person applies what collects at once (the reading settings `show_on_front`, `page_on_front` and `page_for_posts` always join the package of such a run, so rolling it back in the Inbox restores the earlier front page; the answer adds `front` with `url`, the address of the site, and `edit`, the editor of its static front page or `''`, `run`, the ID of the run that groups its packages in the Inbox (`?run=<id>` lists only them), and `created`, each post the run created with `post`, `title`, `url` (while public) and `edit`, as every run that writes does): `manage_options`, not the agent role, signed in to the admin, neither with an application password (`rest_get_authenticated_app_password()`) nor through an MCP server (route `/wp-json/leitvia-studio/v1/mcp` or `/wp-json/mcp/…`). The run applies the package after the content model, before a sample entry whose relation points to an entry in the package, before `leitvia_studio_recipe_steps` and at the end. Every other run (agents, scripts, MCP clients, a person without `settle`) gets the autonomy, and what may not go live waits in the package. The answer of a settled run adds `applied`, the IDs of the packages applied in full (each with a rollback in the Inbox), and `partial`, a list of `{ "package": <id>, "errors": [ { "op", "code", "message" } ] }` for a package that was applied only in part or not at all (a conflict appears with the code `leitvia_stale_hash`); such a package is not in `applied`, and later writes of the same run join it instead of a second package with the same key. Each key is present only when it is not empty. The Recipes screen and the editor button "Set up …" send `settle: true`. An add-on step of `leitvia_studio_recipe_steps` that needs what the run applied asks `Recipes::settles( $key )` and may call `Building_Blocks::settle( $steps, $key )`, which does nothing outside a settled run.

The filter `leitvia_studio_recipe_document` gets each recipe right after its file is read, for runs, dry runs, the plan of `GET /leitvia-studio/v1/recipes` and the list, and `leitvia_studio_recipe_model` the declaration of its `contentModel` file before `leitvia/define-content-type` writes it and in the plan and dry run (see Gateway hooks). An add-on localises page titles, section edits, navigation labels and type labels there; page slugs and model keys stay as they are, since runs find pages and entries by them.

A recipe may list building blocks (`"buildingBlocks": [ "my-addon/events" ]`, see Building blocks); `leitvia/apply-recipe` adds them after the content model, with their sample entries as drafts. The input takes an optional selection, all by default:

| Input | Values |
|---|---|
| `parts` | `buildingBlocks` (content model and building blocks), `samples` (their sample entries), `design` (token set and style variation), `header`, `footer`, `pages`, `navigation`, `frontPage` (reading settings `show_on_front`, `page_on_front`, `page_for_posts`) and `options` (`connect` and `options`). |
| `pages` | Slugs of the recipe pages to create. Pages left out are still looked up, so child pages, links and the front page find them when they exist. |
| `buildingBlocks` | Names of the building blocks of the recipe to add. With a list only these blocks add content types; the `contentModel` file of the recipe is left out. |
| `dryRun` | `true` writes nothing and reports what each selected step would do: `new`, `replace` (something on the site is overwritten: style variation, header, footer, navigation, a setting), `unchanged` (it holds what a recipe wrote), `exists` (kept), `package` or `waiting`. The result adds `dryRun: true` and `replaces`, the parts with a `replace` step. |

Every step carries its `part` (`''` for an add-on step that names none). A wizard asks for a dry run of the selection, shows `replaces` and then runs the same selection. `GET /wp-json/leitvia-studio/v1/recipes` (capability `edit_theme_options`) takes the same `parts`, `pages` and `buildingBlocks` and limits the `plan` of each recipe to them (`buildingBlocks` lists `name`, `title`, `installed`); `recipe` limits the list to one recipe, and `dryRun=1` adds the dry run as `dryRun` to that recipe when it can be applied; `dryRun` without `recipe` is refused with 400.

### Building blocks

A building block (UI word "Building block") is a part of the content model that a person adds to a site as one unit: post types, taxonomies, relations and site settings, the patterns that show them, default values of those settings and sample entries. It lets a site take the features of a kit or an add-on one by one, without the design, pages or front page of a recipe. The format is `schemas/building-block.schema.json`; Studio registers no blocks itself.

```php
$studio->registry( 'building_blocks' )->register(
	'my-addon/events',
	array(
		'title'       => __( 'Events', 'my-addon' ),
		'description' => __( 'Dates with venue and a list of the next events.', 'my-addon' ),
		'icon'        => 'dashicons-calendar-alt',
		'model'       => array(
			'postTypes' => array(
				'my_event' => array(
					'label'         => 'Events',
					'singularLabel' => 'Event',
					'fields'        => array( 'event_venue' => array( 'type' => 'text', 'label' => 'Venue' ) ),
				),
			),
			'settings'  => array( 'events_contact' => array( 'type' => 'email', 'label' => 'Contact for events' ) ),
		),
		'patterns'    => array( 'my-addon/events-upcoming' ),
		'settings'    => array( 'events_contact' => 'events@example.com' ),
		'samples'     => __DIR__ . '/content/events.json',
	),
	'my-addon'
);
```

| Field | Type | Rule |
|---|---|---|
| `title` | string | Name in the UI, 1 to 100 characters. |
| `description` | string | One sentence on what the block brings, up to 500 characters. |
| `icon` | string | Optional Dashicon, `dashicons-<name>`. |
| `model` | array | Content model entries (`postTypes`, `taxonomies`, `relations`, `settings`) without `version`, checked against `schemas/content-model.schema.json` when the block registers. References to entries outside the block (a relation to `page`, a taxonomy for an existing type) are checked when it is added. |
| `patterns` | list | Optional names of registered patterns that show the content of the block. |
| `settings` | array | Optional default values of site settings of the content model by key, written only while the setting is empty. |
| `samples` | callable or string | Optional sample entries: a callable that returns them or the absolute path to a JSON file. The shape is one object `{ "postType", "terms", "entries" }` or a list of them: `terms` lists the terms to add per taxonomy (`slug`, `name`), each entry has `slug`, `title` and optionally `excerpt`, `content` (block markup), `date`, `fields` (by field key), `terms` (term slugs by taxonomy) and `relations` (entry slugs of the target type by relation key). An `image` of an entry is ignored; an add-on imports images itself. |

A block whose fields fail the schemas is refused with `_doing_it_wrong()`. A block counts as installed when every key of its `model` is in the current content model (`LeitviaStudio\Gateway\Building_Blocks::installed( $block )`). `GET /wp-json/leitvia-studio/v1/building-blocks` (capability `edit_theme_options`) and the ability `leitvia/list-building-blocks` list every block with `name`, `owner`, `title`, `description`, `icon`, `installed`, `postTypes`, `taxonomies`, `patterns` and `sampleCount`.

The ability `leitvia/add-building-block` (group `setup`, capability `edit_theme_options` as for the REST list and `canSetup` of the editor; input `name`, optional `samples`, default `true`, `package` and `settle`, default `false`) adds a block and writes nothing itself. It calls `leitvia/define-content-type` with the model of the block, without the entries declared in code; entries that exist are merged at field level, so fields, repeater fields and supports a person added stay, and the post types of a taxonomy are joined. `leitvia/define-content-type` never removes anything: relations and settings it names are replaced whole, but an entry, field, repeater or supports value can only be removed by a person on the Model screen, so a block or recipe that drops a field leaves it on the site. The types are registered in the same request. Then it writes the default value of each site setting that is still empty (an option operation of the area `structure`, organization data) and, with `samples`, adds the terms and the sample entries that are not on the site (same slug, any status but trash) as drafts through the pipeline. A settled run adds the sample terms first when the user has the `manage_terms` capability of the taxonomy; in any other run a missing term goes by its name with its entry and is added when the entry is written, live or when a person applies the package. A user without `edit_terms` of the taxonomy gets the entry waiting with `terms_pending`. Without `package` the writes collect in the change package `building-block-<owner>-<name>`, as a recipe run does: the autonomy decides what goes live. With `settle: true` a person (see Recipes) gets that package applied right away, after the model, before an entry whose relation points to an entry in the package and at the end, so a person adds a block in one go; every other run leaves what may not go live in the Inbox, and settings and entries wait for the model with `model_pending`. Design, header, footer, navigation, pages and the front page stay as they are. The result has `buildingBlock`, `package` (the open package, 0 when nothing waits) and `steps` in the shape of the recipe steps: `contentModel`, `blockSettings` and `blockEntries` with `status` (`live`, `draft`, `package`, `unchanged`, `exists`, `waiting`, `rejected`), `target`, `code` (`model_pending`, `relation_pending`, `terms_pending`) and `package`, plus `applied` and `partial` for a settled run as for recipes. Running it again adds only what is missing. A screen calls it as `POST /wp-json/wp-abilities/v1/abilities/leitvia/add-building-block/run` with `{ "input": { "name": "my-addon/events", "settle": true } }`.

#### Patterns that need a building block

An entry of the registry `patterns` may carry `needs`: `{ "buildingBlock": "my-addon/events", "postTypes": [ "my_event" ], "taxonomies": [], "settings": [ "events_contact" ] }`, every field optional (`settings` are keys of site settings of the content model). An entry with another shape is refused. A building block implies `needs.buildingBlock` for every pattern in its `patterns`, and a pattern whose `needs` names a post type of a block needs that block. PHP helpers:

- `Building_Blocks::needs_of_pattern( $name )`: the needs of a pattern, with the implied block.
- `Building_Blocks::missing( $needs )`: what is missing, empty when nothing is: `buildingBlock` (registered and not installed; a block that is not registered, because its add-on is gone or its kit is locked, counts as met), `postTypes` and `taxonomies` (not registered), `settings` (not in the content model or empty).
- `Building_Blocks::of_post_type( $type )`: the block that declares a post type, `''` for none.

What Studio does with it:

- **Editor.** The post and site editor get `window.leitviaStudioNeeds` while blocks are registered: `patterns` (by pattern name `buildingBlock`, `title`, `missing`), `blocks` (`name`, `title`, `installed`, `category`), `postTypes` (by post type the block that declares it) and `canSetup` (`edit_theme_options`). A block whose `metadata.patternName` needs a registered block that is missing, and a block whose `postType` attribute (or `query.postType`) is a type of a missing block, gets a warning above it, outside the saved content: "This section needs the building block Events." with the button "Set up Events". It runs `leitvia/add-building-block` with samples, reloads the post types of core data, mounts the section again and announces "Events is set up: 6 sample entries as drafts." When the set-up waits in the Inbox, the warning says so. Without `edit_theme_options` it asks for an administrator. A list inside a section of the same block leaves the warning to the section.
- **Front end.** A block with `metadata.patternName` whose needs are missing renders nothing, so visitors see no heading without content (filter `render_block`, not in the admin or in REST requests). Only a registered block that is not installed, or explicit `postTypes`, `taxonomies` or `settings` that fail, hide a section; what a block that is no longer registered put on the site keeps rendering.
- **List screen.** On `edit.php?post_type=<type>` of an installed block with a registered pattern the bar above the list (next to the filters, no admin notice) says "Show Events on a page:" with "New page with this section" (`admin-post.php?action=leitvia_studio_block_page&building_block=<name>`, nonce, `edit_pages`: a draft page with the first registered pattern of the block, built as a section of `leitvia/compose-page` with `metadata.patternName`, then the editor) and "Insert in the editor" (`post-new.php?post_type=page&leitvia-inserter=<category>`, opens the inserter on the patterns of the block).
- **Inserter.** Each block gets the pattern category `leitvia-block-<owner>-<name>` (label: its title), and its registered patterns join it (on `rest_api_init`, where the editor reads patterns).

### Patterns

Section patterns of an add-on join the patterns of the theme and of Studio. An entry describes one pattern in the shape of the `patterns` of the contract: the entry name is the pattern slug, the required fields above plus the optional `useWhen`, `images` and `docs` (`avoidWhen`, `a11y`, `contentLength`, `replacedBy`). `leitvia_studio_contract()->data()` lists the entries as `addonPatterns` with `slug`, so `leitvia/check-composition`, the composition check of pages and `leitvia/compose-page` score them like theme patterns, and `leitvia/list-patterns` shows the registered ones with `source` `addon`. The registry only holds the metadata: the add-on registers the pattern itself with `register_block_pattern()` and decides when the inserter shows it (`inserter`). A page that holds the markup of a pattern keeps rendering whatever the add-on does later, because a pattern is block markup.

```php
$studio->registry( 'patterns' )->register(
	'my-addon/events-upcoming',
	array(
		'title'       => 'Upcoming events',
		'description' => 'Heading above the next events of the content model.',
		'area'        => 'content',
		'useWhen'     => 'An events page.',
		'composition' => array( 'tone' => 'surface', 'density' => 'dense', 'layout' => 'list', 'weight' => 'medium', 'role' => 'detail', 'width' => 'wide' ),
	),
	'my-addon'
);
register_block_pattern( 'my-addon/events-upcoming', array( 'title' => 'Upcoming events', 'filePath' => __DIR__ . '/patterns/events-upcoming.php' ) );
```

Recipes of the add-on may then use the slug in their sections. Edits of a section change `text`, `link_text` (the part of the text that stays linked, for example a phone number) and `url` at block IDs of the pattern outline, as in `leitvia/compose-page`.

The Lab import (`POST /leitvia-studio/v1/patterns/import`, `Pattern_IO::import()`) passes the decoded file through the filter `leitvia_studio_import_pattern_file` before it checks it. An add-on returns the file in Studio's format (`{"__file":"wp_block","title","content","syncStatus","leitvia":{…}}`) for its own format, the input unchanged for anything else, or a `WP_Error` to refuse the file with its message. The usual checks and limits apply to the result; nothing arrives approved.

```php
add_filter(
	'leitvia_studio_import_pattern_file',
	static fn( $data ) => is_array( $data ) && 'my-format' === ( $data['type'] ?? '' ) ? my_addon_to_pattern_file( $data ) : $data
);
```

The Lab lists registered patterns with `source` `theme` (the active theme) or `addon` (Studio, core, plugins and add-ons), sorts them by their latest change and marks patterns added in the last 30 days as new. For registered patterns these dates come from `patterns/dates.json` of the active theme, its parent theme and Studio, which `scripts/pattern-dates.mjs` writes from git: `{ "<slug>": { "added": "YYYY-MM-DD", "updated": "YYYY-MM-DD" } }`. The filter `leitvia_studio_pattern_dates` receives that array, read once per request; an add-on adds the dates of its patterns. Values other than `YYYY-MM-DD` count as unknown, and a pattern without dates sorts last.

```php
add_filter(
	'leitvia_studio_pattern_dates',
	static function ( $dates ) {
		$json = file_get_contents( __DIR__ . '/patterns/dates.json' );
		return array_merge( (array) $dates, (array) json_decode( (string) $json, true ) );
	}
);
// patterns/dates.json: { "my-addon/events-upcoming": { "added": "2026-10-01", "updated": "2026-10-20" } }
```

`GET /leitvia-studio/v1/patterns` takes `source` (`theme`, `addon`, `user`), `orderby` (`modified`, the default, or `title`) and `order` (`desc`, the default, or `asc`); equal values sort by title. Each item carries `added` and `modified` as ISO 8601 dates in UTC, empty when unknown, and `status_label` and `effective_status_label` in the language of the user.

### MCP prompts

Entries of `mcp_prompts` become prompts of the MCP server `leitvia`, named after the entry with a hyphen for the slash: `my-addon/audit` becomes `my-addon-audit`. The text of a prompt is the Markdown file without its frontmatter; relative links to Markdown files below `root` become resources `leitvia://skills/<owner>/<path>` that the client reads with `resources/read`, everything else stays as written. Title and description come from `name` and `description` of the frontmatter (a `SKILL.md` in the format of WordPress/agent-skills), else from the first heading and the paragraph below it; `title` and `description` of the entry replace them. `arguments` lists what a client may pass (strings); the values follow the text under `## Input`. `complete` names the source of `completion/complete` for an argument: `patterns`, `pages` or `recipes`. Without `arguments` a prompt takes one optional `task`. Studio registers its free skills and agent workflows (`leitvia/page`, `leitvia/setup`, `leitvia/new-site` and the others) from its folder `skills/`, a copy of the skills package of the same version.

```php
$studio->registry( 'mcp_prompts' )->register(
	'my-addon/audit',
	array(
		'path'      => __DIR__ . '/skills/my-audit/SKILL.md',
		'root'      => __DIR__ . '/skills',
		'arguments' => array(
			array(
				'name'        => 'page',
				'description' => __( 'ID of the page to check.', 'my-addon' ),
				'complete'    => 'pages',
			),
		),
	),
	'my-addon'
);
```

Prompt files ship with the add-on; never build them from data of the site. When a plugin is switched on or off, subscribed clients get `notifications/prompts/list_changed`.

### MCP apps

Entries of `mcp_apps` are views (MCP Apps, extension `io.modelcontextprotocol/ui`, SEP-1865 in its stable revision 2026-01-26) of the MCP server `leitvia`. The entry `my-addon/review` is the resource `ui://my-addon/review` with the MIME type `text/html;profile=mcp-app`; its text is the file at `path`, with the JSON that `data` returns as `<script type="application/json" id="mcp-app-data">` before `</head>`. Each tool of an ability listed in `tools` carries `_meta.ui.resourceUri` (and the older flat key `ui/resourceUri`) in `tools/list`, so a host shows the view with the result of that tool. A host loads the document into a sandboxed iframe under its own Content Security Policy: without `csp` no connections are allowed and images only come as `data:` URIs, so ship scripts and styles inline. Studio adds all of this only for a client that declared the extension with that MIME type, in `_meta` under 2026-07-28 or at `initialize` under 2025-11-25 (the session keeps the extensions); every other client sees the tools as before, and `server/discover` and `initialize` name the extension only for a client that shows views.

An ability with `'mcp' => array( 'public' => false, 'visibility' => array( 'app' ) )` in its meta is a tool only views call: it is listed with `_meta.ui.visibility` for clients that show views and unknown to all others, and the default server of the MCP Adapter does not offer it.

```php
$studio->registry( 'mcp_apps' )->register(
	'my-addon/review',
	array(
		'title' => __( 'Review', 'my-addon' ),
		'path'  => __DIR__ . '/build/review.html',
		'tools' => array( 'leitvia/get-package' ),
		'data'  => static fn(): array => array( 'strings' => array( 'title' => __( 'Review', 'my-addon' ) ) ),
	),
	'my-addon'
);
```

Two filters belong to it. `leitvia_studio_mcp_tool_meta` gets the `_meta` of each tool with the tool name, the `WP_Ability` and the protocol context (`LeitviaStudio\Mcp\Apps::offered( $context )` tells whether the client shows views). `leitvia_studio_mcp_approve_tools` lists the tools a person may call with the OAuth scope `leitvia:approve`. Studio names none, so without an add-on such a token only reads and nobody approves a change package in the chat: a model holding the token of a person approves nothing itself. An add-on that lets the person decide in a view puts its own tool for views there.

## Child theme

Files belong into the child theme `leitvia-child` (package `packages/leitvia-child`, zip `leitvia-child-<version>.zip`), never into Leitvia itself, which a theme update replaces: patterns, templates and template parts written by developers, agencies or agents with the WordPress skills `wp-block-themes` and `wp-patterns`. It inherits every preset, style variation and pattern of Leitvia and ships no CSS and no presets of its own; a new preset needs a role in the contract of Leitvia first.

Its patterns follow the rules of the theme patterns (role presets only, no hex and no px, header with Title, Slug `leitvia-child/<area>-<name>`, Categories, Description and Keywords; `scripts/lint-theme.mjs` checks them). Each one has an entry in `leitvia-contract.json` of the child theme, a contract with `"extends": "leitvia"` and only `patterns`:

```json
{ "extends": "leitvia", "patterns": [ { "slug": "leitvia-child/content-starter", "title": "Starter section", "description": "…", "area": "content", "useWhen": "…", "composition": { "tone": "surface", "density": "regular", "layout": "centered", "weight": "light", "role": "context", "width": "reading" } } ] }
```

`Contract::for_active_theme()` reads the child theme first, as before. A contract without `extends` still replaces the one of the parent theme. One with `extends` adds its entries to the `patterns` of the contract it extends, so the composition check, `leitvia/compose-page` and the Lab score them like theme patterns, and a child pattern is no `unknownPattern`. A slug the parent already lists keeps the entry of the parent. The child theme contract is invalid with its error when its `patterns` are broken, when the parent has no contract or when `extends` names another theme than the `theme` of that contract.

Switching between Leitvia and a child theme of Leitvia (`switch_theme`, `Contract\Child_Theme`) copies the user global styles, with the active token set, and the templates and template parts saved in the database to the new stylesheet, when the new theme has none of its own: global styles only when it has none, templates and parts per slug. Template part blocks in the copies name the new theme. The originals stay, so switching back finds them; nothing in the target is overwritten. Navigation menus belong to no theme, token overlays compile again for the new stylesheet, and the copies enter the usage index of the Lab on `save_post`.

## Gateway hooks

Add-ons dock onto the gateway through hooks, for example to run one workflow on several sites; none of them bypasses the pipeline.

| Hook | Type | Arguments | When |
|---|---|---|---|
| `leitvia_studio_gateway_executed` | action | `Operation $op`, `array $result` | After an operation was written live, as a draft or as a change package. |
| `leitvia_studio_package_created` | action | `int $id`, `array $entry` (the first operation) | After a change package was created. |
| `leitvia_studio_package_applied` | action | `int $id` | After a change package was applied, fully or in part. |
| `leitvia_studio_package_rolled_back` | action | `int $id` | After an applied change package was rolled back. |
| `leitvia_studio_patterns_changed` | action | `string $slug` | After a registered pattern outside the contract was approved in the Pattern Lab or its approval withdrawn. The MCP server tells subscribed clients. Own patterns (`wp_block`) a person approves in the gallery of the Lab, one by one or several at once (`POST /leitvia-studio/v1/patterns/approve`, signed in with the nonce of the session, never with an application password or the agent role, each with the stamp it was listed with), fire no action; they save the meta `_leitvia_lab_status` like the detail view. |
| `leitvia_studio_preview_site` | filter | `bool $preview` (true outside the environment type `production`) | Whether the site is meant to stay hidden from search engines for now, such as a site in progress or a private site of a host. Then `blog_public` 0 is expected and `leitvia/audit-site` reports no `leitvia/search-blocked`. A host returns `true` while it keeps a site private or unpublished. |
| `leitvia_studio_gateway_areas` | filter | `array $levels` (level by area), `array $settings` | When the autonomy level of an area is read. Add the area of an add-on or cap levels with a policy shared by several sites. `admin` and areas without a valid level (`locked`, `suggest`, `draft`, `autonomous`) stay locked. |
| `leitvia_studio_agent_decides` | filter | `bool $decides` (false), `WP_User $user` | Whether an agent decides on its own change packages like a person: each write is applied at once (`mode` `live`, the notice names the package for `leitvia/rollback`), `leitvia/apply-package` and `leitvia/rollback` work for the agent, settings, styles and fonts included. The autonomy levels still say what an agent may write at all, and the Inbox keeps every package. Only for a host that makes a restore point before every write of an agent, such as Flinkpress. |
| `leitvia_studio_rate_limit` | filter | `int $limit`, `bool $read`, `int $user_id` | Calls per minute of one user, reads and changes apart, from the settings `read_rate_per_minute` (300) and `rate_per_minute` (60). |
| `leitvia_studio_gateway_options` | filter | `array $options` (check of a new value by option name) | Options of an add-on that its own abilities write through `Pipeline::run()` with the target `array( 'option' => <name> )`. The check gets the new value and returns `true` or a `WP_Error`, whose message the rejection `leitvia_invalid_input` carries; it runs on every write but a rollback, also when a package is applied, and a check that throws refuses the write. Agents propose such a write, a person applies it. The options of `Pipeline::OPTIONS` and of the content model are left out, and core options that matter for security never open (`Pipeline::protected_option()`: addresses, plugins, theme, users and roles, admin email, keys and salts, cron, uploads, transients, names ending in `_key` or `_salt`). Create the option before the first write (`add_option( 'my_addon_icons', array(), '', false )`) so it keeps its autoload. |
| `leitvia_studio_max_video_bytes` | filter | `int $bytes` | Largest video file `leitvia/add-media` takes, 50 MB by default. Images and captions keep 5 MB; the upload and request limits of the server apply as well. |
| `leitvia_studio_seo_structure` | filter | `array $structure`, `WP_Post $post` | `structure` of a page or entry in `leitvia/get-seo` (frame, hub, service and so on on pages, hub on other public types). An add-on adds a key for what it puts into the structured data of the post, for example `'my_addon_recipe' => array( 'steps' => 4 )`; keep the keys of Studio. |
| `leitvia_studio_heading_blocks` | filter | `array $blocks` (attribute by block name) | Blocks that render a heading on the server, with the attribute that holds its level (1 to 6, the default of the block type when it is missing). The check `leitvia/headings` counts that level before the headings of the inner blocks, for example `'my-addon/job' => 'level'`. |
| `leitvia_studio_gateway_post_types` | filter | `list<string> $post_types` | Post types open to agents; blocked types are dropped whatever the filter returns. |
| `leitvia_studio_ai_note` | filter | `string $note`, `int $post_id` | Text of the note shown before content that `leitvia/create-content` marked with `ai_generated` (meta `leitvia_ai_generated`); an empty string hides it. Deleting the meta in the custom fields of a post removes the note for that post. |
| `leitvia_studio_ai_image_note` | filter | `string $note` (empty), `int $attachment_id` | Text of a short note at an image block whose file `leitvia/add-media` or `leitvia/set-alt-text` marked with `ai_generated`, printed as real text inside the figure (class `leitvia-ai-note`). Empty by default, so no note shows. |
| `leitvia_studio_public_author_name` | filter | `string $name`, `int $user_id` | Name visitors see for an author whose display name is still the login, and for agent users: first and last name, else the name of the site. |
| `leitvia_studio_gateway_content_kind` | filter | `string[] $kinds`, `Operation $op`, `array $before`, `array $after` | Content kinds of an operation; each caps the level at `suggest` unless unlocked. |
| `leitvia_studio_recipe_unavailable` | filter | `string $reason`, `string $name`, `array $recipe` | Why a recipe cannot be applied on this site, `''` when it can. A non-empty reason lists the recipe with `available: false` and makes `leitvia/apply-recipe` refuse it with `leitvia_recipe_unavailable`. An add-on locks its own recipes here. |
| `leitvia_studio_recipe_steps` | filter | `array $steps`, `string $name`, `array $recipe`, `string $key` (package key), `array $pages` (page ID by recipe slug, 0 while not on the site), `array $selection` (`parts`, `pages`, `buildingBlocks`, `contentModel`, `dryRun`; register with 6 accepted arguments to get it) | After the steps of a recipe run, before the report. An add-on adds the steps of its own recipes (for example sample content), each written through an ability or `Pipeline::run()` with the package key and reported in the shape of the other steps, and skips the steps whose part is not in `$selection['parts']` (an activated token set belongs to `design`). |
| `leitvia_studio_recipe_plan_steps` | filter | Same as `leitvia_studio_recipe_steps` | After the steps of a dry run. An add-on adds what its steps would do with the dry run statuses and writes nothing; `leitvia_studio_recipe_steps` does not run in a dry run. |
| `leitvia_studio_recipe_document` | filter | `array $recipe`, `string $name` | Right after a recipe file is read, for runs, dry runs, the plan and the list. Return the recipe in the shape of `schemas/recipe.schema.json`, for example with localised page titles; keep the page slugs. |
| `leitvia_studio_recipe_model` | filter | `array $declaration`, `string $name` | The content model declaration of a recipe (`contentModel`) before `leitvia/define-content-type` writes it, and in the plan and dry run. Localise labels here; keep the keys. |
| `leitvia_studio_import_content` | filter | `string\|null $markup` (null), `string $html`, `array $input` | Before `leitvia/import-post` turns the HTML of the source into core blocks. Return block markup to convert it yourself, for example with a reader of a page builder; `null` lets Studio convert. The markup still runs through the checks of `leitvia/create-content` or `leitvia/update-content`. |
| `leitvia_studio_import_file` | filter | `int\|null $id` (null), `string $url`, `string[] $hosts` | Before `leitvia/import-post` loads a file of the old site (an image, or a PDF or office document a link names) into the media library. Return the ID of an attachment you loaded yourself, for example at the path the file had on the old site, with the old address under `Import::SOURCE_META`; `null` lets Studio load it into the folder of the month. |
| `leitvia_studio_recipe_step_labels` | filter | `array $labels` (`steps` and `codes`, each name or code to a translated label) | When a Studio screen shows recipe steps. An add-on names its own steps and codes, for example `'steps' => array( 'myImport' => __( 'Sample images', 'my-addon' ) )`. |
| `leitvia_studio_progress` | action | `int\|float $done`, `int\|float $total` (0 when unknown), `string $message` | While a long ability runs, for example per step of a recipe and per post of `leitvia/audit-site`. Report a growing `$done`; the MCP server passes it on as `notifications/progress` or as `statusMessage` of a task. |
| `leitvia_studio_mcp_confirm` | filter | `bool $confirm`, `string $ability`, `array $input` (arguments of the call with the values chosen so far) | Whether an MCP client with form elicitation asks the person before the call. By default for abilities annotated `destructive` whose name without namespace starts with `delete-`, `remove-` or `reject-` or is `rollback`, without `package` and without `dryRun`. A yes changes no permission. |

A change package is a private post of the type `leitvia_package` whose author is the user who caused it. Meta `_leitvia_package_state` holds `open`, `applied`, `partial`, `rejected` or `rolled_back`, meta `_leitvia_package_key` the package key. `post_content` holds the operations as a JSON list, each with `id` (from 1), `ability`, `area`, `target` (`post` and `post_type`, or `option`; `media` names the file of an image of `leitvia/add-media` in the same package that becomes the featured image when applied), `base_hash` (the hash the change was based on, empty for a new object), `level`, `kinds`, `state` (the complete new state: the post fields `post_title`, `post_content`, `post_excerpt`, `post_status`, `post_name`, `post_parent`, `menu_order`; for posts, pages and entries of the content model also `post_date`, `terms` (term IDs by taxonomy) and under `meta_input` the featured image and the fields of the content model; for new posts any `meta_input`; or `value` for an option) and `findings`. Because every operation carries its base hash and full new state, a package can move between sites, for example from a staging copy to the live site, and be applied there only where the base hash still matches.

Applying (`leitvia/apply-package`, or `POST /leitvia-studio/v1/packages/<id>/apply` with an optional list `operations` for people with `edit_theme_options`) replays each open operation through the pipeline live: an operation whose own fields changed since it was written stays open with `conflict` (`op`, `base_hash`, `current_hash`, `fields`: the post fields and meta keys that changed since), one the pipeline rejects otherwise with `error`, the others get `applied` (`post`, the `hash` after the write, `snapshot`). An operation on a post with `base_fields` (the hash per field and meta key of the state it starts from) compares only the fields and meta keys it changes: it applies on the current post while they stayed as they were and writes only those, so a date or order that changed since stays, such as one Polylang copied from a translation in another package. An operation that changes meta only (`leitvia/update-seo`, `leitvia/set-alt-text`) saves no post, only the meta. Operations stored without `base_fields` compare the whole `base_hash`. The package becomes `applied` when nothing is open, else `partial`. A `rolled_back` package can be applied again by a person (Undo in the Inbox; agents get `leitvia_needs_human`), each operation against its `base_hash` as before; an operation that fails then stays open with its `conflict` or `error`, and the package becomes `open` when none came back. A package with a file of `leitvia/add-media` cannot come back (`leitvia_package_closed`), since the file left with the rollback; the detail says so with `reapply`. The REST answers of apply, reject and rollback carry `open`, the number of open packages (the count in the admin menu). Rolling back (`leitvia/rollback`, `…/rollback`) writes the snapshots back newest first, deletes posts the package created and only runs when every target still has the hash the package left; otherwise it fails with `leitvia_rollback_conflict` and the `conflicts` (`op`, `applied_hash`, `current_hash`, `diff`) and writes nothing. Rejecting (`…/reject`) writes nothing. Agents apply and roll back only operations whose autonomy level is `autonomous` at that moment, anything else is `leitvia_needs_human` with a link to the inbox. `leitvia/get-package` shows `applied` (`post`, `hash`, `at` in UTC, and for a post `url` and `edit`) per applied operation, so an agent learns the ID of a post the package created, `undo` (what a rollback does, in one sentence) and a block diff per open and per applied operation (the applied one against its snapshot) (`id`, `change` of `added`, `removed`, `moved` or `changed`, `before_text`, `after_text`, `attrs_changed`, for a block also `block` and `nth`, its number among the blocks of that type on the page), up to 1 MB per operation (`leitvia_too_large` above). `?leitvia_package=<id>&leitvia_sign=…` (the `preview` link of a package) shows the changed pages with the open operations applied in memory, only to users who may edit them; a step with `base_fields` shows what applying writes (the same merge on the current post), a step in conflict its stored state. An image of `leitvia/add-media` that waits in a package lies in a folder with a random name below `uploads/leitvia-studio/private/` (before 1.3.10 `uploads/leitvia-private/`, moved on update) and moves into the uploads folder when the operation is applied; rejecting the package deletes it. A package moved to another site carries the path, not the file.

## JavaScript API

The script handle `leitvia-studio-api` provides `window.leitviaStudio`. Add the handle as a dependency of your panel script.

```js
const { registerLabPanel, getLabPanels } = window.leitviaStudio;

// The name matches the PHP lab_panels entry; the PHP entry decides who sees the panel.
registerLabPanel( 'my-addon/notes', NotesPanel );
```

- `registerLabPanel( name, Component )` registers a React component. A second registration with the same name throws. The Lab detail view shows the panels as tabs below the preview, sorted by `order`, and passes the props `pattern` (the item of `GET /leitvia-studio/v1/patterns`), `block` (the `wp_block` post in the `edit` context, or `null` for theme patterns) and `onChange` (reloads both). Studio enqueues the `script` handle of every panel the user may see on the Lab screen.
- `getLabPanels()` returns a `Map` of name to component, passed through the filter `leitvia-studio.labPanels` of `@wordpress/hooks`.

## Bars fixed to the bottom

Elements of Studio fixed to the bottom edge, such as the chapter button of the table of contents (`display: companion`), keep the distance `--leitvia-bottom-offset` (default `0px`) from it. An add-on that fixes its own bar to the bottom sets the variable on `html` to the height of its bar while the bar shows, for example `html:has(.my-addon-bar.is-visible) { --leitvia-bottom-offset: 4rem; }`. The action bar of the theme (pattern `leitvia/cta-action-bar`, below 48rem) sets the variable too and names its own height in `--leitvia-action-bar`: put your bar above it with `bottom: var(--leitvia-action-bar, 0px)` and add that height to your value.

## Icons

The blocks Icon, Icon list and Icon list item draw the bundled Lucide set. The filter `leitvia_studio_icons` adds icons by name: `array( 'my-mark' => array( 'svg' => '<path d="…"/>', 'viewBox' => '0 0 100 100', 'paint' => 'fill' ) )`. `svg` is the inner markup without the `svg` element. Studio cleans it with `wp_kses` and the allowlist `LeitviaStudio\Blocks\Icon::allowed_svg()` before the page or the icon picker prints it: shapes (`g`, `path`, `circle`, `rect`, `line`, `polyline`, `polygon`, `ellipse`, `defs`, `use`, `title`, `desc`) with their geometry, `fill`, `stroke` and `stroke-*`, `transform`, `class`, `id`, `role`, `focusable` and `aria-*`; scripts, event attributes, styles and links go, and `use` keeps only a reference inside the icon (`#id`). Markup with nothing left is dropped. `viewBox` defaults to `0 0 24 24`, `paint` to `stroke` (drawn like Lucide, `stroke="currentColor"` with width 2 on the 24 grid and in proportion on another viewBox, 4 on `0 0 48 48`) or `fill` (`fill="currentColor"`, no stroke attributes). Names start with a lowercase letter, followed by lowercase letters, digits and hyphens; a name of the bundled set is ignored, so the set stays stable, and invalid entries are dropped. The icon picker of the editor shows them after the bundled icons, titled by their name with hyphens as spaces (`window.leitviaStudioIcons`). A block whose icon is gone renders nothing. Studio reads the filter once per request after `init`; call `LeitviaStudio\Blocks\Icon::flush()` when the source of your icons changes, for example on `update_option_my_addon_icons`.

The line width of stroke icons follows the optional token `iconStroke` of the token set (a number from 1 to 3, written as `settings.custom.iconStroke`, CSS `--wp--custom--icon-stroke`, default 2). Icons on another viewBox scale it through `--leitvia-icon-scale`. A block style of an add-on that wants a lighter line uses `stroke-width: calc((var(--wp--custom--icon-stroke, 2) - 0.25) * var(--leitvia-icon-scale, 1))` on `.leitvia-icon[stroke]`.

### Lead symbol of a page

`leitvia/set-page-structure` takes `icon`, the name of an icon, as the lead symbol of a page (post meta `LeitviaStudio\Seo\Cluster::ICON_META`). The binding source `leitvia/page-symbol` gives it to the `icon` attribute of `leitvia/icon`, for the page itself or for each page of a query loop: `<!-- wp:leitvia/icon {"icon":"layers","metadata":{"bindings":{"icon":{"source":"leitvia/page-symbol"}}}} /-->`. Without a symbol, or with a name no icon has, the block keeps its own icon. An add-on gives pages a symbol from its own data with the filter `leitvia_studio_page_symbol`:

```php
add_filter(
	'leitvia_studio_page_symbol',
	static fn( string $icon, int $post_id ): string => '' !== $icon ? $icon : my_addon_icon_of_page( $post_id ),
	10,
	2
);
```

## Mega menus

The block `leitvia/mega-menu` links to the overview page of a topic and opens a panel beside it, a template part in the area `mega-menu`. Agents create a panel with `leitvia/update-template-part` (part `mega-menu-<name>`, a pattern whose `blockTypes` hold `core/template-part/mega-menu`) and add the item with `leitvia/update-navigation` (`type: "mega"`, `panel`). `leitvia/get-contract` lists the panels and the patterns made for them under `megaMenu`. An add-on registers a panel pattern of its own with `register_block_pattern()` and `'blockTypes' => array( 'core/template-part/mega-menu' )`; it appears in `megaMenu.patterns`. Column heads with the class `leitvia-mega-menu-head` become the second level of the accordion in the mobile overlay.

The panel derives its styles from its structure, so a panel pattern of an add-on needs no classes beyond the head: the first paragraph of a group in a column is the title of an entry (1rem, 600), a card with the style `card-accent` takes the height of its content on a tinted ground without border, and the last group of the panel is its footer row in meta with its last link at the end. A panel with fewer than four columns starts below its item. In the overlay the columns stand one below the other, open panels stay open, and what opens moves above the fixed foot without pushing its button past the close button. A navigation in the header whose items no longer fit one row gets the class `is-leitvia-crowded` and shows its menu button.

Navigation links and submenus take the attribute `leitviaIcon` and the mega menu the attribute `icon`, a name of the icon set, drawn before the text in the accent role and hidden from assistive technology.

`leitvia/audit-site` checks every panel for links and every mega menu item for its panel and overview link. The filter `leitvia_studio_mega_menu_findings` adds the findings of an add-on about one panel, for example a bound value whose data is gone:

```php
add_filter(
	'leitvia_studio_mega_menu_findings',
	static function ( array $found, WP_Block_Template $part, string $html ): array {
		if ( str_contains( $html, 'my-addon-stale' ) ) {
			$found[] = array(
				'check'    => 'my-addon/stale-value',
				'severity' => 'warning',
				'message'  => sprintf( 'The panel %s shows a value without data.', $part->slug ),
				'fix'      => 'Bind it to an entry that exists.',
			);
		}
		return $found;
	},
	10,
	3
);
```

## Post template of the theme Leitvia

The template `single` of the theme Leitvia asks plugins for block markup through `leitvia_post_aside` (top of the sidebar beside the post), `leitvia_post_aside_end` (end of the sidebar) and `leitvia_post_end` (end of the post, above the author box). Studio adds the table of contents at the top of the sidebar and a card for the service the post is about (`leitvia/set-page-structure` with `hub` on a post): in the sidebar on large screens (class `leitvia-wide-only`) and at the end of the post on small ones (`leitvia-narrow-only`). An add-on appends its own markup and returns the string it got plus its blocks.

The theme also prints a label before the title of a post, in lists and at the top of its page, such as Advertisement for a paid one. It asks `leitvia_post_label` for it: the label so far (`''` by default) and the post ID. The answer is plain text, escaped by the theme and never a link; `''` prints nothing. Studio answers with the terms of the post in the taxonomies of the content model that have `postLabel`, and keeps a label another plugin gave. The filter runs for every post of a list, so answer from terms or meta, which WordPress loads with the list, and not with a query of your own. An add-on that prints titles of posts itself asks the filter too:

```php
add_filter(
	'leitvia_post_label',
	static fn( string $label, int $post_id ): string => '' === $label && get_post_meta( $post_id, 'my_addon_sponsor', true ) ? __( 'Advertisement', 'my-addon' ) : $label,
	10,
	2
);
```

## Date and time format

Once per site language (the option `WPLANG`) Studio sets the date and time format of that language, `j. F Y` and `H:i` for German, the translation of WordPress for languages it does not list, and leaves a format alone that differs from the English default and from the value Studio set last. The filter `leitvia_studio_date_formats` changes the formats of a locale or returns `null` to leave the site as it is:

```php
add_filter(
	'leitvia_studio_date_formats',
	static fn( ?array $formats, string $locale ): ?array => 'fr_FR' === $locale ? array( 'date' => 'j F Y', 'time' => 'G\hi' ) : $formats,
	10,
	2
);
```

## Consent for third-party content

Studio replaces every `core/embed` block from another host with a placeholder while the setting "Ask visitors before loading embedded content from other sites" (`consent_embeds`) is on. The placeholder names the provider, links to its privacy policy and to the content, and keeps the embed in a `<template>` until the visitor loads it. "Always allow" stores the service key in `localStorage['leitvia-consent:<path of the site>']` (a JSON list, for example under `leitvia-consent:/`); the block `leitvia/consent-settings` lists these keys and revokes them.

Services come from the filter `leitvia_studio_consent_services`: an array keyed by service with `label`, `hosts` (host names, subdomains included), `privacy` (URL of the privacy policy) and an optional `purpose` (one sentence for the placeholder). An embed from a host without an entry gets a placeholder named after the host, with the host as its key.

```php
add_filter( 'leitvia_studio_consent_services', function ( array $services ): array {
	$services['peertube'] = array(
		'label'   => 'PeerTube',
		'hosts'   => array( 'video.example.org' ),
		'privacy' => 'https://video.example.org/about/instance',
	);
	return $services;
} );
```

`leitvia_studio_consent_placeholder( $service, $html, $fallback_url, $preview = '' )` wraps any other third-party HTML the same way and loads the script module `@leitvia/consent`. `$preview` is the HTML of an image of the own site, such as `wp_get_attachment_image()`, shown behind the texts until the content loads.

Providers a person saves under Settings, Privacy (setting `consent_providers`: `key`, `label`, `hosts`, `purpose`, `privacy`) are part of `leitvia_studio_consent_services` already; they never replace a built-in service, and their keys never change once saved. The block `leitvia/consent-embed` takes the address of an iframe and names its provider by these hosts.

A consent management platform docks on through two DOM events:

- `leitvia:consent-request` bubbles from the placeholder (`.leitvia-consent`) before Studio inserts content, after a click or for a service the visitor always allows. It is cancelable and carries `detail.service`. Call `preventDefault()` to stop the insertion, for example to ask in your own dialog first.
- `leitvia:consent-granted`, dispatched by the platform on `document` with `detail.service`, loads every placeholder of that service on the page without asking again. Dispatch it after the module ran (after `DOMContentLoaded`), for example from your platform's consent callback.

```js
document.addEventListener( 'leitvia:consent-request', ( event ) => {
	if ( ! myCmp.hasConsent( event.detail.service ) ) {
		event.preventDefault();
		myCmp.ask( event.detail.service ); // On yes, the CMP dispatches leitvia:consent-granted.
	}
} );
myCmp.onConsent( ( service ) =>
	document.dispatchEvent( new CustomEvent( 'leitvia:consent-granted', { detail: { service } } ) )
);
```

### Scripts of plugins

The filter `leitvia_studio_consent_scripts` names scripts that wait for consent: a list of entries with `handle` (a script handle) or `host` (a host name, subdomains included) and `category`, `statistics` or `marketing`. A host may be given as URL (`https://widgets.example.com/`): only the host name counts, lowercase. Invalid entries are dropped. The keys `statistics` and `marketing` are reserved for these categories, so `leitvia_studio_consent_services` drops a service of that name.

```php
add_filter( 'leitvia_studio_consent_scripts', function ( array $entries ): array {
	$entries[] = array( 'host' => 'widgets.example.com', 'category' => 'marketing' );
	$entries[] = array( 'handle' => 'my-addon-stats', 'category' => 'statistics' );
	return $entries;
} );
```

On the front end Studio prints such a script with `type="text/plain"` and `data-leitvia-consent="<category>"` (an original type such as `module` moves to `data-leitvia-type`), through `wp_script_attributes`, `wp_inline_script_attributes` and `script_loader_tag` at priority 999. That covers enqueued scripts with their inline scripts before and after, the scripts that depend on them, and inline scripts printed with `wp_print_inline_script_tag()` that name a listed host. The data of `wp_localize_script()` (`<handle>-js-extra`) and the translations of a held handle wait with it. Resource hints and preloads to a listed host (`wp_resource_hints`, `wp_preload_resources`, every relation) are dropped.

Limits:

- A script echoed without these functions stays as it is, and so does other markup that loads from a host (iframes, images, fonts).
- An inline loader is recognised only when the host name stands in its text; a URL it puts together at run time (`'https://' + host`) is not. Enter the handle of such a loader.
- Requests a script makes at run time to another host (`fetch`, an inserted script of a host the filter does not list) leave with the script. Enter the handle of the script that makes them, so it waits itself.
- Script modules (`wp_register_script_module()`) and their `modulepreload` links are not held.
- An inline script of type `module` runs on its own time after activation; the scripts after it do not wait for it.

While the filter has entries, every page loads the script module `@leitvia/consent`. The category counts as a key in the same list as the services: once it is allowed, the module replaces every waiting script of the allowed categories with a working copy, one after the other in the order of the page. A revoke applies from the next page load: scripts that already ran stay in the page until then. The block `leitvia/consent-settings` offers each category of the entries with an Allow button and lists an allowed one with Revoke; `leitvia:consent-granted` with the category as `detail.service` activates the scripts of the page without storing anything.

## Organization

`leitvia_studio_organization_details()` returns the organization behind the site from the Studio settings: `type` (`Organization` or a type of `LocalBusiness` from `LeitviaStudio\Organization\Organization::TYPES`), `name` and `url` of the site, `description`, `logo` (media ID of the logo for structured data, 0 for the logo of the header), `street`, `postal_code`, `city`, `country`, `phone`, `email`, `founding_date` (YYYY, YYYY-MM or YYYY-MM-DD), `founder`, `copyright_since` (YYYY or empty) and `copyright_holder`, `area_served` (list of places), `opening_hours` (list of `days`, `opens`, `closes` as HH:MM) and `same_as` (list of https addresses). Empty strings and lists where nothing is set.

`leitvia_studio_organization_schema()` returns the schema.org node with `@id` (`home_url( '/#organization' )`) that Studio prints on the front page and as publisher of posts. An add-on refers to it by `array( '@id' => … )` or uses the node whole, for example as `hiringOrganization` of a job posting. Neither function checks for an SEO plugin; call `leitvia_studio_seo_plugin_active()` before printing JSON-LD. It knows Yoast SEO, Rank Math, SEOPress, All in One SEO, The SEO Framework and Slim SEO; the filter of the same name reports any other SEO plugin.

## llms.txt

`leitvia_studio_llms_sections` holds the sections of `/llms.txt` below the summary: the heading of each section as key, its posts (`WP_Post`) as value, by default Topics, Services and prices and Pages. Studio writes each post as a Markdown link with its excerpt, leaves out posts that are not published or have a password, lists a post only in the first section that has it and at most 50 per section. An add-on with its own type of content adds a section:

```php
add_filter(
	'leitvia_studio_llms_sections',
	static function ( array $sections ): array {
		$sections[ __( 'Guides', 'my-addon' ) ] = get_posts( array( 'post_type' => 'my_guide', 'post_parent' => 0, 'numberposts' => 50 ) );
		return $sections;
	}
);
```

## Services and offerings of a page

A page states its service with `leitvia/set-page-structure` (`service`: name, price, packages). It may instead name offerings an add-on keeps (`offerings`: `line`, the slug of a line of offerings, and `skus`, article numbers), stored in the post meta `LeitviaStudio\Seo\Cluster::OFFERINGS_META` and read with `Cluster::offerings( $page_id )`. Studio only stores that link. An add-on that keeps offerings with prices gives the page its service through `leitvia_studio_page_service`, in the shape of `Cluster::service()` or `null`; the Service and AggregateOffer of the structured data, the prices in `/llms.txt` and `structure.service` of `leitvia/get-seo` then come from it, so a price lives in one place:

```php
add_filter(
	'leitvia_studio_page_service',
	static function ( $service, int $page_id ) {
		$line = \LeitviaStudio\Seo\Cluster::offerings( $page_id )['line'];
		return '' === $line ? $service : my_addon_service_of_line( $line );
	},
	10,
	2
);
```

The filter also runs for entries of other types, for example a page of one offering, when an add-on calls `Cluster::service_node()` for them.

## Post meta in the pipeline

The state of a post of a content type (post, page and the types of the content model) holds the fields of the content model and the meta Studio writes itself. An add-on with meta of its own on such posts names the keys per post type with `leitvia_studio_post_meta`; writes of its abilities then go through the pipeline like `leitvia/update-content`: the autonomy level of the area decides between live, draft and change package, rollbacks restore the old values and the hash of the post covers them once they are set:

```php
add_filter(
	'leitvia_studio_post_meta',
	static function ( array $keys ): array {
		$keys['post'][] = '_my_addon_date';
		return $keys;
	}
);
```

The change callback of the operation sets the value under `meta_input`, for example `static fn( array $state ): array => array_replace_recursive( $state, array( 'meta_input' => array( '_my_addon_date' => '2027-03-01' ) ) )`.

## Query keys of add-ons

`leitvia/update-block` changes the `query` of a `core/query` only with the keys of core and `taxQuery`. An add-on whose query loop reads keys of its own from the query attribute (in `query_loop_block_query_vars`) names them with `leitvia_studio_query_attribute_keys` as JSON schema; update-block, the edits of compose-page and insert-pattern and `leitvia/list-blocks` then take them. The filter starts with `leitviaChildTerms`, which the theme Leitvia reads: with `true` the terms of `taxQuery` take their child terms along. So add your keys to the array you get and return it whole. Keys of core and `taxQuery` stay as Studio defines them:

```php
add_filter(
	'leitvia_studio_query_attribute_keys',
	static function ( array $keys ): array {
		$keys['myAddonList'] = array(
			'type'        => 'string',
			'enum'        => array( 'new', 'popular' ),
			'description' => 'Which posts the list shows.',
		);
		return $keys;
	}
);
```

## Term meta in the pipeline

The state of a term that the pipeline writes holds its name, description and parent, plus the meta keys `leitvia_studio_term_meta` names for its taxonomy; writes set them, rollbacks restore them and the hash of the term covers them. An add-on with fields on its own terms adds their keys:

```php
add_filter(
	'leitvia_studio_term_meta',
	static function ( array $keys ): array {
		$keys['my_addon_line'][] = 'my_addon_icon';
		return $keys;
	}
);
```

Terms of such a taxonomy reach agents only when it belongs to the content model and `leitvia_studio_gateway_taxonomies` adds it (without WooCommerce the list is empty):

```php
add_filter( 'leitvia_studio_gateway_taxonomies', static fn( array $taxonomies ): array => array_merge( $taxonomies, array( 'my_addon_line' ) ) );
```

## Table of contents in a template

The block `leitvia/table-of-contents` also works in a template, for example in a column beside `core/post-content`: placed before the content in the markup, it lists the headings of the post on screen at its own levels, and those headings get the ids it links to, as when the block sits in the post. Placed after the content, it lists the headings, but they keep their saved ids only.

## Contact form

The block `leitvia/contact-form` allows 5 messages per connection and hour. All visitors of a site behind a proxy that hides `REMOTE_ADDR` share one counter; such a site raises the limit:

```php
add_filter( 'leitvia_studio_contact_form_limit', static fn() => 50 );
```

A form takes submissions for 7 days after its page was rendered. A site that caches pages for longer raises the limit, in seconds:

```php
add_filter( 'leitvia_studio_contact_form_max_age', static fn() => 30 * DAY_IN_SECONDS );
```

An add-on can take a checked message instead of the mail, for example to hand it to a ticket system. The filter `leitvia_studio_contact_form_send` runs after the checks (trap, time, rate limit, required fields) and before the mail. Return `true` when the add-on took the message, a `WP_Error` whose message the visitor sees, or `null` to let the block send its mail. `$submission` holds `name`, `email` (checked), `message`, `subject` (from the block, may be empty), `form` (key of the form) and `post` (ID of the page, 0 for none):

```php
add_filter(
	'leitvia_studio_contact_form_send',
	static function ( $result, array $submission ) {
		if ( null !== $result ) {
			return $result;
		}
		return my_addon_create_ticket( $submission['email'], $submission['message'] )
			? true
			: new WP_Error( 'my_addon_down', __( 'Your message could not be sent. Please try again later.', 'my-addon' ) );
	},
	10,
	2
);
```

## Brand

`leitvia_studio_brand()` (the same as `LeitviaStudio\Brand::get()`, file `includes/class-brand.php`) returns the name, menu title, logo, maker and links Studio shows to people. The filter `leitvia_studio_brand` changes them; Leitvia Pro's White Label sets name, logo, support link and maker there. The theme has its own `Leitvia\brand()` with the filter `leitvia_brand` (key `product_url`, the base of its doc and pricing links):

```php
add_filter( 'leitvia_studio_brand', function ( array $brand ): array {
	$brand['name']        = 'Acme Sites';
	$brand['logo_url']    = wp_get_attachment_image_url( 42, 'medium' );
	$brand['support_url'] = 'https://acme.example/help/';
	return $brand;
} );
```

| Key | Default | Where it shows |
|---|---|---|
| `name` | `Leitvia Studio` | Page title and product line of the Studio screens, texts of the Agents, Settings and Lab screens, privacy exports, the name of the application passwords Studio creates, descriptions of abilities. `leitvia_studio_brand_short()` (`Leitvia` under the default) names the block and ability category, the MCP server, the agent role (`<short> Agent`), the audit log export and the rejection `leitvia_forbidden`. |
| `menu_title` | the name | Admin menu. |
| `logo_url` | `''`, the Leitvia mark | Product line of the Studio screens, 20 px high, decorative. With a logo the admin menu shows a neutral dashicon. Use an image of the media library so no request leaves the site. |
| `support_url` | `''`, no link | Link "Support" in the Help tab of the Studio screens, titled with the name. Under the default brand the Help tab links to the maker instead. The product line shows only logo and name. |
| `vendor` | `CMS ADMINS` | Maker in the Help tab ("by …") and in the update details of Leitvia Pro. |
| `vendor_url` | the website of the maker | Link of the maker. |
| `account_url` | the account page of Leitvia | Account of the product. |
| `product_url` | the Leitvia website | Base of the doc links (`Docs::url()`, before the filter `leitvia_studio_doc_url`) and of the pricing link. |
| `demo_url` | the Leitvia demos | Base of the demo links of the recipes. |

Empty or non-string values keep the default; unsafe URLs become `''`. Slugs, ability names, the text domain and stored role names never change.

### Add-on screens in the look of Studio

An add-on screen written in PHP can look like the Studio screens next to it in the menu. The filter `leitvia_studio_framed_pages` takes its page slug; there the Studio stylesheet loads (accent, headings, status rows, details), without the Studio app. The screen opens `<div class="wrap leitvia-studio">`, prints the product line with `LeitviaStudio\Admin\Admin::brand()` and then its `<h1 class="wp-heading-inline">`:

```php
add_filter( 'leitvia_studio_framed_pages', function ( array $pages ): array {
	$pages[] = 'my-addon-settings';
	return $pages;
} );
```

Status rows use the markup of the Studio status list: `<ul class="leitvia-studio-status">` with `<li class="leitvia-studio-status__row is-ok">` (also `is-warning`, `is-error`, `is-info`), a dashicon and the state in words.

## Fonts for token sets

A token set names its font families by role (`fontFamily.body`, `heading`, `ui`, `mono`). Studio gives a family its font faces when the theme or one of its style variations bundles it; other families fall back to the system font with the warning `font_not_bundled`. An add-on that ships its own fonts adds them with the filter `leitvia_studio_bundled_fonts`: an array of `fontFace` lists in the format of `theme.json`, keyed by the lowercased first family name, with absolute URLs of this site as `src`. Families of the theme always win.

```php
add_filter( 'leitvia_studio_bundled_fonts', function ( array $fonts ): array {
	$fonts['instrument serif'] = array(
		array(
			'fontFamily'   => 'Instrument Serif',
			'fontStyle'    => 'normal',
			'fontWeight'   => '400',
			'fontDisplay'  => 'swap',
			'src'          => array( plugins_url( 'fonts/instrument-serif-latin-400-normal.woff2', __FILE__ ) ),
			'unicodeRange' => 'U+0000-00FF, U+0131, U+0152-0153, U+2000-206F, U+20AC, U+2122',
		),
	);
	return $fonts;
} );
```

Activating the token set copies the faces into the global styles, so the font keeps loading from the add-on folder; serve it from this site, never from another host.

## Versioning and deprecations

`LEITVIA_STUDIO_API` rises by one when a change breaks existing add-ons or when a new registry appears, so an add-on that needs it can declare `requires_api` and is listed as incompatible on an older Studio instead of failing there. Studio keeps accepting the previous API versions for two major Studio versions after such a change; `LEITVIA_STUDIO_API_MIN` is raised only then. Deprecated functions, fields and hooks keep working with a `_deprecated_function()` or `_deprecated_argument()` notice for two major Studio versions before they are removed. New optional fields are added without changing the API version.

## REST

`GET /wp-json/leitvia-studio/v1/extensions` (capability `manage_options`) returns `extensions` (the list from `extensions()->all()`) and `registries` (per registry the entry names with their owner). Callables are never part of the response. `GET /wp-json/leitvia-studio/v1/blocks` returns the block catalog, see above.

## Complete example

The example add-on ships with the Studio tests (`tests/fixtures/addon/leitvia-studio-example-addon.php`):

```php
<?php
/**
 * Plugin Name:       Leitvia Studio Example Add-on
 * Description:       Shows how an add-on docks onto the Leitvia Studio Extension API. Used in tests only.
 * Version:           1.0.0
 * Requires at least: 7.1
 * Requires PHP:      8.2
 * Requires Plugins:  leitvia-studio
 * Author:            CMS ADMINS
 * License:           GPL-2.0-or-later
 * Text Domain:       leitvia-studio-example-addon
 *
 * @package LeitviaStudioExampleAddon
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'leitvia_studio_init',
	static function ( \LeitviaStudio\Extension\Studio $studio ): void {
		$slug = 'leitvia-studio-example-addon';
		// An incompatible add-on is listed with its reason and cannot register entries.
		if ( ! $studio->extensions()->register(
			$slug,
			array(
				'label'           => 'Leitvia Studio Example Add-on',
				'version'         => '1.0.0',
				'requires_studio' => '0.1.0',
				'requires_api'    => 1,
			)
		) ) {
			return;
		}

		$studio->registry( 'checks' )->register(
			$slug . '/always-ok',
			array(
				'label'    => 'Always OK',
				'scope'    => 'token_set',
				'callback' => static fn(): array => array(),
			),
			$slug
		);

		// The add-on registers this script handle itself; it calls window.leitviaStudio.registerLabPanel().
		$studio->registry( 'lab_panels' )->register(
			$slug . '/notes',
			array(
				'label'      => 'Notes',
				'script'     => 'leitvia-studio-example-addon-notes',
				'order'      => 50,
				'capability' => 'edit_theme_options',
			),
			$slug
		);
	}
);
```

A real add-on translates its labels with its own text domain and registers the panel script on `admin_enqueue_scripts` with `leitvia-studio-api` as a dependency.
