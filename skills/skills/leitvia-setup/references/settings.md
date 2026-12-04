# Settings in code

Details for code that adds settings to a Leitvia site: a plugin, an add-on or a building block of your own. Agents on a live site change settings through abilities (`leitvia/set-organization`, `leitvia/set-llms`, `leitvia/set-redirects`, `leitvia/set-consent-providers` and the others of the [agent handbook](../../../handbook/README.md)), never through this API.

Every setting of Leitvia Studio and of its add-ons lives in one settings registry in Studio. The settings screen (Leitvia › Settings), its search, the simple and expert mode and the links into the docs all read the same fields. Describe a setting once as a schema, and the screen, saving over REST, the search and the help come with it.

## The ten rules

1. **Everything in the registry.** Register every setting there. No `register_setting()`, no `add_option()`, no form of your own beside it.
2. **Option name.** A new section gets an option of its own named `leitvia_<plugin>_<section>`, one array per section. The only exception is a field whose name WordPress core or a standard dictates. Existing options keep their names, also where several sections share one: the four sections of Studio all live in `leitvia_studio_settings`.
3. **Saving goes through `/wp/v2/settings`.** Actions (check a license, geocode, stage to live) are REST routes of their own, shown as a button beside the form. Server code (abilities, recipes, building blocks, agents) writes with `leitvia_set_setting()` and `leitvia_set_settings()`, with the same sanitizing.
4. **Required per field.** `label`, `help` (one sentence in plain words), `level` (`basic` or `expert`) and `default`. With `level` `expert`, `doc` is required too.
5. **Expert fields work without anyone touching them.** An `expert` field that changes the output has an `auto` or a `default` with which the site runs correctly in simple mode.
6. **Secrets have the type `secret`.** Keys, tokens and passwords. A field name ending in `key`, `token`, `secret` or `password` must have the type `secret`. A secret has the default `''` and no `auto`.
7. **External services are off by default.** The `default` is off or empty. Without the consent of visitors no request goes to a third party.
8. **Every string in English, translated in every catalog.** The source is English with the text domain of the plugin. Labels and help texts pass the same language and text checks as every other string.
9. **Extend only through the extension point.** Add-ons register sections on the action `leitvia_studio_register_settings`. Studio knows no field names of an add-on and never asks for one.
10. **Done means documented.** A new setting is done when its docs page, the skill reference and, where agents may set it, the contract and the ability are updated.

## What the checks cover

The Leitvia repository checks part of these rules automatically: a test loads every registered section and checks the option name pattern, `label`, `help`, `level`, `doc` for expert fields and the secret rules (6); a code scan fails on `register_setting(` and `update_option( 'leitvia_` outside the registry; the language and text checks cover rule 8. The registry fills a missing `default` with `null`, so no check catches a missing or poor default, and none checks `auto` (rule 5). Rules 3, 5, 7, 9 and 10 need a review before the commit.

## Register a section

Call `leitvia_studio_register_settings_section()` on the action `leitvia_studio_register_settings`. It runs before `init` at priority 20; after that the registry is closed and a late call triggers `_doing_it_wrong`.

```php
add_action(
	'leitvia_studio_register_settings',
	static function (): void {
		leitvia_studio_register_settings_section(
			'newsletter',
			array(
				'title'   => __( 'Newsletter', 'my-plugin' ),
				'intro'   => __( 'Where sign-ups go and how often a digest is sent.', 'my-plugin' ),
				'option'  => 'leitvia_myplugin_newsletter',
				'order'   => 50,
				'cap'     => 'manage_options',
				'doc'     => 'settings/newsletter',
				'on_save' => array( My_Newsletter::class, 'reschedule' ),
				'fields'  => array(
					'enabled'   => array(
						'type'    => 'boolean',
						'default' => false,
						'label'   => __( 'Send a digest', 'my-plugin' ),
						'help'    => __( 'Off until you turn it on; nothing is sent before.', 'my-plugin' ),
						'level'   => 'basic',
					),
					'frequency' => array(
						'type'     => 'enum',
						'enum'     => array( 'weekly', 'monthly' ),
						'labels'   => array(
							'weekly'  => __( 'Every week', 'my-plugin' ),
							'monthly' => __( 'Every month', 'my-plugin' ),
						),
						'default'  => 'monthly',
						'auto'     => 'monthly',
						'label'    => __( 'How often', 'my-plugin' ),
						'help'     => __( 'Monthly is enough for most sites.', 'my-plugin' ),
						'doc'      => 'settings/newsletter#frequency',
						'level'    => 'expert',
						'keywords' => array( 'digest', 'cron', 'schedule' ),
					),
					'api_key'   => array(
						'type'    => 'secret',
						'default' => '',
						'label'   => __( 'API key', 'my-plugin' ),
						'help'    => __( 'Stays on the server; the screen shows only the last four characters.', 'my-plugin' ),
						'doc'     => 'settings/newsletter#api-key',
						'level'   => 'expert',
					),
				),
			)
		);
	}
);
```

Arguments of a section: `title`, `intro`, `description` (notes above the fields, such as privacy notes, visible without a click; paragraphs split by a blank line, links and `strong` only; a callable (closure or array, never a string) returning the text builds it when the screen opens and again after a save of the section and after every action, for a state a save or an action changes; the screen takes it without a reload), `option` (required, except for a section with `component` and no fields that stores through routes of its own, such as a list of data sources), `order` (order of the tabs), `cap` (who sees the tab; saving always needs `manage_options`), `doc` (path below `/docs/`), `fields`, `component` (name of a JS component for special cases), `internal`, `on_save( $new, $old )` for side effects such as a cron schedule or a cache, `validate` and `actions`. Several sections may share one option as long as their field names differ.

`internal` is a list of stored keys without a field, such as runtime state (a timestamp, a cursor). `sanitize()` passes them through unchanged, they appear neither in the REST schema nor in `client_data`, and `leitvia_setting()` returns nothing for them; read and write them with `get_option()` and `update_option()` on the whole option. A name must not also be a field of any section on that option, or the section is refused.

`validate( $new, $old )` checks values that are only valid together or need a service. `$new` holds every field of the section as a save would leave it: stored and submitted values merged and sanitized, `auto` or `default` for unset fields, secrets as plain text; `$old` is the same before the save. Return `true` or a `WP_Error`, ideally with `array( 'field' => 'api_key' )` as data. On an error `/wp/v2/settings` saves nothing, not even the other options of the same request, and answers 400 `{ code, message, data: { status, section, field } }`. The screen opens the tab, shows the message at the field (above the fields without `field`), announces it and keeps the edits. `leitvia_set_setting()` and `leitvia_set_settings()` run `validate` too and then return `false`.

`actions` are buttons under the form of the section, such as "Check now" or "Send again". The key is the ID (`a-z`, `0-9`, `_`, `-`), the value has `label` (translated), `callback( $input )` (gets the JSON body of the request as an array, returns `array( 'message' => '...' )`, optionally with `'data' => ...` for the component of the section, or a `WP_Error`), `cap` (default `manage_options`) and `confirm` (a question the screen asks in a dialog first). The input arrives unsanitized; the callback checks and sanitizes every value itself. The screen calls `POST /leitvia-studio/v1/settings/<section>/actions/<action>` and gets `{ message, values }`, plus `description` when a callable builds the description of the section and `data` when the callback returns some; `values` are the stored values of the section afterwards, which the screen takes over. The message shows as a notice and is announced. An action without `label` or `callback` gets the section refused. A section with `component` shows no buttons below it; its component runs the actions itself, with input, and passes a new `description` on with `onValues( values, description )` when it should show.

Arguments of a field:

| Argument | Meaning |
|---|---|
| `type` | `string`, `boolean`, `integer`, `number`, `array`, `object` (a map of keys to values, with its own `sanitize` and a control), `enum`, `secret`, `media`, `color` |
| `default` | Value while nothing is set |
| `auto` | Value in simple mode as long as nobody set the field |
| `label`, `help` | Label and one sentence of help |
| `doc` | Path of the docs page, `#anchor` allowed; required for `expert` |
| `level` | `basic` or `expert` |
| `wizard` | `true` or a step: the field shows in the setup assistant in that step. Steps: `look`, `identity` (name and logo), `company`, `pages`; `true` means `company`. An unknown step is an error (`_doing_it_wrong`) and counts as `false` |
| `keywords` | Extra words for the search of the settings screen |
| `enum`, `labels` | Allowed values and a label per value |
| `items` | JSON schema of one entry of an `array` |
| `schema` | Limits for the JSON schema: `pattern`, `minLength`, `maxLength`, `minimum`, `maximum`, `format` |
| `sanitize` | Own sanitizing as a callable, otherwise the schema applies |
| `control` | Name of a JS control (`registerSettingsControl`) for this field. Built in: `lines`, `choices` (default for `array` with an `enum` in `items`), `textarea`, `media`, `secret` and more |
| `display` | Turns the stored value into the one the Settings screen edits (such as objects as lines of text): on load, after a save (request with `leitvia_screen`) and after actions; other REST clients get the stored value, so `sanitize` takes both forms |
| `encode`, `decode` | `secret` only: `encode( string ): string` transforms the sanitized value before it is stored (for example encryption), `decode` turns it back into plain text. `leitvia_setting()` and the mask (`set`, `last4`) use the plain text, an empty submit keeps the stored value. Ignored on other types (`_doing_it_wrong`) |

## Read and write

- `leitvia_setting( 'newsletter.frequency' )` returns the saved value, else `auto`, else `default`. Unknown fields return `null`.
- `leitvia_set_setting( 'newsletter.frequency', 'weekly' )` and `leitvia_set_settings( 'newsletter', array( ... ) )` save with the same sanitizing as the REST route. `null` removes the key, so `auto` or `default` applies again. Neither checks capabilities; the caller does. Both return `false` for an unknown section or when `validate` refuses the values.
- Only keys someone set explicitly are saved. Switching the mode therefore changes no data, and a new `auto` value reaches existing sites only for fields nobody ever set.

## Special fields and states

- **Secrets:** `/wp/v2/settings` never returns the value, only `{ "set": true, "last4": "..." }` (the last four characters only from a length of eight). An empty value on write keeps the saved key, `null` deletes it.
- **Mode:** the user meta `leitvia_studio_mode`, `simple` or `expert`, applies to that user only. Simple mode hides `expert` fields. The search finds both levels; choosing a result shows the field for this visit, and the mode stays. A section in simple mode says how many of its settings Leitvia sets.
- **Docs links:** `doc` is a path below `/docs/`. The URL follows the language of the user: `https://leitvia.com/docs/<path>/`, for German users `https://leitvia.com/de/docs/<path>/`, which leads to the German page. The filter `leitvia_studio_doc_url` changes it, for example for white label. Give every field its own anchor: the field name with dashes for underscores, such as `settings/newsletter#api-key`.
- **Internal states** (license status, hashes, caches, cron data, schema versions) are no settings. Do not register them.

## JS API for special cases

On `window.leitviaStudio`:

- `registerSettingsControl( name, Component )` replaces the input of every field whose PHP argument `control` has this name. The component receives `{ field, value, onChange, onDirty }`. A control that saves on its own keeps its draft outside its state (the section mounts anew after every save and change of tab) and calls `onDirty( true )` while the draft differs from what is saved, `onDirty( false )` afterwards; the save bar names it and the browser asks before the page is left.
- `registerSettingsComponent( name, Component )` replaces the whole form of a section whose PHP argument `component` has this name (license status, OAuth). The component receives `{ section, values, onChange, onValues, onDirty }` (`onDirty` as for controls) and runs the actions of the section from its own buttons; `onValues` takes the `values` of an answer.

Use both only where the schema cannot express the field. The field stays in the registry even then, so search and saving work the same.

## Checklist for a new setting

- Is there a section it belongs to? Then add a field instead of a new section.
- Option name by rule 2. A field name ending in `key`, `token`, `secret` or `password` is a `secret`.
- `label`, `help`, `level`, `default`. For `expert` also `doc` and an `auto` or a `default` with which the site runs correctly in simple mode.
- An external service? Then off by default, with consent of visitors.
- A side effect on save (cron, cache, check)? In `on_save`, not in a form handler.
- Strings in English, every catalog translated, language and text checks passed.
- A docs page for the section with an anchor per field, in every language of the docs.
- Skill reference, and where agents may set the setting, contract and ability updated.

## Coming from the WordPress skills

The WordPress skills register options with `register_setting()` and a settings page of their own. On a Leitvia site, register a section as above instead: it joins the one settings screen, its search and its modes, and saves over the same REST route.
