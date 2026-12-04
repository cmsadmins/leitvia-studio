<?php
/**
 * Public template functions of Leitvia Studio.
 *
 * @package LeitviaStudio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Contract of the active theme. Check is_valid() before relying on its content.
 */
function leitvia_studio_contract(): \LeitviaStudio\Contract\Contract {
	return \LeitviaStudio\Plugin::contract();
}

/**
 * The Extension API: add-on list and registries.
 */
function leitvia_studio(): \LeitviaStudio\Extension\Studio {
	return \LeitviaStudio\Plugin::studio();
}

/**
 * One Studio setting (option leitvia_studio_settings), or its default when it is not saved.
 *
 * @param string $key Setting name, for example guard_site_editor_contrast.
 */
function leitvia_studio_setting( string $key ): mixed {
	return \LeitviaStudio\Admin\Settings::get( $key );
}

/**
 * Adds a section (a tab of the Settings screen) to the settings register. Call it on the action
 * leitvia_studio_register_settings (init 5), at the latest before init 20.
 *
 * Section arguments: title, intro, description (notes above the fields; paragraphs, links and strong only), option (name of the option that stores the fields as one array; sections may share
 * one when their field names differ), order (int), cap (default manage_options), doc (path in the documentation),
 * fields, component (name of a JS component for a special screen), on_save (callable that gets the new and the old
 * values of the section's fields after a change), validate (callable that gets the values a save would leave and the
 * values before, and returns true or a WP_Error, optionally with data field; an error stops the save, over REST with
 * status 400) and actions (by ID of a-z, 0-9, _ and -: label, callback returning array{message?: string} or WP_Error,
 * cap, default manage_options, and confirm, a question the screen asks first).
 *
 * Field arguments: type (string, boolean, integer, number, array, object, enum, secret, media or color), default, label, help,
 * doc, level (basic or expert), auto (value in simple mode while nobody set the field), wizard (false, true or a step: look, identity, company, pages; true is company), keywords (list
 * of search terms), enum (values of an enum), labels (label by enum value for the screen), items (JSON schema of one entry of an array), sanitize (callable for the
 * value), display (callable that turns the stored value into the one the Settings screen edits), control (name of a JS control) and schema (limits for the JSON schema: pattern, minLength, maxLength,
 * minimum, maximum and format).
 *
 * @param string               $id   Section ID, such as privacy.
 * @param array<string, mixed> $args Section arguments.
 */
function leitvia_studio_register_settings_section( string $id, array $args ): void {
	\LeitviaStudio\Settings\Registry::register_section( $id, $args );
}

/**
 * Value of a registered setting: the stored one, else its auto value, else its default; null for an unknown field.
 *
 * @param string $path Section and field, such as privacy.consent_providers.
 */
function leitvia_setting( string $path ): mixed { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Short public name of the register.
	[ $section, $field ] = array_pad( explode( '.', $path, 2 ), 2, '' );
	return \LeitviaStudio\Settings\Registry::get( $section, $field );
}

/**
 * Saves one registered setting through its sanitizing; null removes it, so it falls back to auto or default. It checks
 * no capability; the caller checks its own permissions.
 *
 * @param string $path  Section and field, such as privacy.consent_providers.
 * @param mixed  $value New value, or null.
 * @return bool False for an unknown section or one not registered yet.
 */
function leitvia_set_setting( string $path, mixed $value ): bool { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Short public name of the register.
	[ $section, $field ] = array_pad( explode( '.', $path, 2 ), 2, '' );
	return \LeitviaStudio\Settings\Registry::set( $section, array( $field => $value ) );
}

/**
 * Saves several settings of one section through their sanitizing; null removes a key.
 *
 * @param string               $section Section ID.
 * @param array<string, mixed> $values  Field values by name.
 * @return bool False for an unknown section or one not registered yet.
 */
function leitvia_set_settings( string $section, array $values ): bool { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Short public name of the register.
	return \LeitviaStudio\Settings\Registry::set( $section, $values );
}

/**
 * Whether an SEO plugin that prints its own structured data is active: Yoast SEO, Rank Math, SEOPress, All in One SEO,
 * The SEO Framework or Slim SEO. Leitvia Studio prints no JSON-LD then, so a page never carries two article nodes.
 */
function leitvia_studio_seo_plugin_active(): bool {
	$active = defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'SEOPRESS_VERSION' )
		|| defined( 'AIOSEO_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' ) || defined( 'SLIM_SEO_VER' )
		|| class_exists( 'WPSEO_Options', false ) || class_exists( 'RankMath', false ) || function_exists( 'aioseo' )
		|| function_exists( 'the_seo_framework' ) || function_exists( 'seopress_init' );

	/**
	 * Filters whether an SEO plugin is active. Return true for an SEO plugin the check does not know.
	 *
	 * @param bool $active Whether a known SEO plugin is active.
	 */
	return (bool) apply_filters( 'leitvia_studio_seo_plugin_active', $active );
}

/**
 * The organization behind the site from the Studio settings, for add-ons that print it, such as the hiring
 * organization of a job posting: kind of business (Organization or a type of LocalBusiness), name and address of the
 * site, postal address, phone, email, founding date, area served, opening hours and profiles. Empty strings and lists
 * where nothing is set.
 *
 * @return array{type: string, name: string, url: string, street: string, postal_code: string, city: string, country: string, phone: string, email: string, contact_type: string, founding_date: string, founder: string, copyright_since: string, copyright_holder: string, area_served: list<string>, opening_hours: list<array{days: list<string>, opens: string, closes: string}>, same_as: list<string>}
 */
function leitvia_studio_organization_details(): array {
	return \LeitviaStudio\Organization\Organization::details();
}

/**
 * The organization as schema.org node with @id (the address of the site with #organization), as Studio prints it on
 * the front page and as publisher of posts. An add-on may use it whole or refer to it by its @id. It does not check
 * whether an SEO plugin is active; see leitvia_studio_seo_plugin_active().
 *
 * @return array<string, mixed>
 */
function leitvia_studio_organization_schema(): array {
	return \LeitviaStudio\Organization\Organization::node();
}

/**
 * Consent placeholder for third-party content: names the provider, links to its privacy policy and to the content,
 * and keeps `$html` in a <template> that the script module @leitvia/consent inserts once the visitor agrees.
 *
 * @param string $service      Service key from the filter leitvia_studio_consent_services, or a host name.
 * @param string $html         Original HTML of the third-party content.
 * @param string $fallback_url Link to the content on the provider's site, used without JavaScript.
 * @param string $preview      HTML of an image of the own site behind the texts, '' for none.
 */
function leitvia_studio_consent_placeholder( string $service, string $html, string $fallback_url, string $preview = '' ): string {
	return \LeitviaStudio\Consent\Consent::placeholder( $service, $html, $fallback_url, $preview );
}

/**
 * The product name, menu title, logo and support link Studio shows to people: admin menu, screen titles, the product
 * line of Studio screens, block and ability categories, the MCP server and the texts agents pass on. The filter
 * leitvia_studio_brand changes them; slugs, ability names and the text domain never change.
 *
 * @return array{name: string, menu_title: string, logo_url: string, support_url: string}
 */
function leitvia_studio_brand(): array {
	$default = array(
		'name'        => __( 'Leitvia Studio', 'leitvia-studio' ),
		'menu_title'  => '',
		'logo_url'    => '',
		'support_url' => '',
	);

	/**
	 * Filters the brand Studio shows to people.
	 *
	 * @param array $brand {
	 *     @type string $name        Product name, default "Leitvia Studio".
	 *     @type string $menu_title  Title of the admin menu, '' for the name.
	 *     @type string $logo_url    URL of a logo image, '' for the Leitvia mark.
	 *     @type string $support_url Link for help, '' for none.
	 * }
	 */
	$brand = (array) apply_filters( 'leitvia_studio_brand', $default );
	$brand = array_map( static fn( $value ): string => is_string( $value ) ? trim( $value ) : '', array_intersect_key( $brand + $default, $default ) );
	if ( '' === $brand['name'] ) {
		$brand['name'] = $default['name'];
	}
	if ( '' === $brand['menu_title'] ) {
		$brand['menu_title'] = $brand['name'];
	}
	$brand['logo_url']    = esc_url_raw( $brand['logo_url'] );
	$brand['support_url'] = esc_url_raw( $brand['support_url'] );
	return $brand;
}

/**
 * Short product name for categories and the MCP server: "Leitvia" under the default brand, else the brand name.
 */
function leitvia_studio_brand_short(): string {
	$name = leitvia_studio_brand()['name'];
	return __( 'Leitvia Studio', 'leitvia-studio' ) === $name ? __( 'Leitvia', 'leitvia-studio' ) : $name;
}
/**
 * Address of the setup assistant, optionally opened at a step such as look.
 *
 * @param string $step Step name, '' for the step the assistant chooses.
 */
function leitvia_studio_setup_url( string $step = '' ): string {

	$url = admin_url( 'admin.php?page=' . \LeitviaStudio\Setup\Setup::PAGE );
	return '' === $step ? $url : add_query_arg( 'step', sanitize_key( $step ), $url );
}

/**
 * State of the setup assistant: '' (never opened), started, skipped or done.
 */
function leitvia_studio_setup_state(): string {

	return \LeitviaStudio\Setup\Setup::state();
}

/**
 * Address of the page Start, which opens the setup assistant again.
 */
function leitvia_studio_start_url(): string {

	return admin_url( 'admin.php?page=' . \LeitviaStudio\Setup\Setup::START );
}
