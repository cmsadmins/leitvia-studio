<?php
/**
 * Settings option.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Admin\Settings;
use LeitviaStudio\Settings\Registry;

/**
 * The option leitvia_studio_settings is four sections of the settings register, saves through /wp/v2/settings and
 * keeps known keys.
 */
class Test_Settings extends WP_UnitTestCase {

	/**
	 * Each value cleaned by Settings::sanitize_value(), as the register cleans the fields of a save.
	 *
	 * @param array<string, mixed> $values Values by setting name.
	 * @return array<string, mixed>
	 */
	private static function clean( array $values ): array {
		$clean = array();
		foreach ( $values as $key => $value ) {
			$clean[ $key ] = Settings::sanitize_value( $key, $value );
		}
		return $clean;
	}

	/**
	 * Registered by the settings register with a closed schema: each key with the type, default and limits it had, and
	 * null, which resets a key to its default.
	 */
	public function test_registered_with_schema(): void {
		$setting = get_registered_settings()['leitvia_studio_settings'] ?? null;
		$this->assertIsArray( $setting );
		$this->assertSame( Registry::GROUP, $setting['group'] );
		$this->assertSame( 'object', $setting['type'] );
		$schema = $setting['show_in_rest']['schema'];
		$this->assertFalse( $schema['additionalProperties'] );
		foreach ( Settings::DEFAULTS as $key => $default ) {
			$type = match ( true ) {
				is_bool( $default )  => 'boolean',
				is_int( $default )   => 'integer',
				is_array( $default ) => 'array',
				default              => 'string',
			};
			$this->assertSame( array( $type, 'null' ), $schema['properties'][ $key ]['type'], $key );
			$this->assertSame( $default, $schema['properties'][ $key ]['default'], $key );
		}
		$this->assertSame( array( 'off', 'subtle', 'bold', null ), $schema['properties']['motion']['enum'] );
		$this->assertSame( '^https://(?=[^\s]*\{z\})(?=[^\s]*\{x\})(?=[^\s]*\{y\})[^\s"\'<>]+$', $schema['properties']['map_tile_url']['pattern'] );
		$this->assertSame( Settings::RATING, $schema['properties']['organization_rating_value']['pattern'] );
		$this->assertSame( Settings::SUMMARY_MAX, $schema['properties']['llms_summary']['maxLength'] );
		foreach ( array( 'editorial_page', 'organization_rating_count', 'llms_news', 'organization_logo' ) as $key ) {
			$this->assertSame( 0, $schema['properties'][ $key ]['minimum'], $key );
		}
		$this->assertSame(
			array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			$schema['properties']['news_categories']['items']
		);
	}

	/**
	 * The lists keep the schema of their entries, the kind of business its values.
	 */
	public function test_schema_of_lists_and_organization(): void {
		$properties = get_registered_settings()['leitvia_studio_settings']['show_in_rest']['schema']['properties'];
		$this->assertSame( array( 'array', 'null' ), $properties['consent_providers']['type'] );
		$this->assertSame( array( 'key', 'label', 'hosts', 'purpose', 'privacy' ), array_keys( $properties['consent_providers']['items']['properties'] ) );
		$this->assertFalse( $properties['consent_providers']['items']['additionalProperties'] );
		$this->assertSame( array_merge( \LeitviaStudio\Organization\Organization::TYPES, array( null ) ), $properties['organization_type']['enum'] );
		$this->assertSame( 'Organization', $properties['organization_type']['default'] );
		$this->assertSame( \LeitviaStudio\Organization\Organization::DATE, $properties['organization_founding_date']['pattern'] );
		$this->assertSame( \LeitviaStudio\Organization\Organization::YEAR, $properties['organization_copyright_since']['pattern'] );
		$this->assertSame( array( 'type' => 'string' ), $properties['organization_area_served']['items'] );
		$this->assertSame( \LeitviaStudio\Organization\Organization::DAYS, $properties['organization_opening_hours']['items']['properties']['days']['items']['enum'] );
		$this->assertSame( \LeitviaStudio\Organization\Organization::TIME, $properties['organization_opening_hours']['items']['properties']['opens']['pattern'] );
		$this->assertSame( array( 'type' => 'string' ), $properties['organization_same_as']['items'] );
	}

	/**
	 * A site that saved the whole array before the register keeps every value, also after a partial save over REST.
	 */
	public function test_existing_full_array_survives(): void {
		$saved = array( 'motion' => 'off' ) + Settings::DEFAULTS;
		update_option( 'leitvia_studio_settings', $saved, false );
		foreach ( Settings::DEFAULTS as $key => $default ) {
			$this->assertSame( 'motion' === $key ? 'off' : $default, Settings::get( $key ), $key );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_body_params( array( 'leitvia_studio_settings' => array( 'reading_progress' => true ) ) );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$saved['reading_progress'] = true;
		$this->assertSame( $saved, get_option( 'leitvia_studio_settings' ) );
	}

	/**
	 * The sections general, privacy, business and effects hold every key of the option exactly once, plus default_mode.
	 */
	public function test_every_field_in_exactly_one_section(): void {
		$names  = array();
		$orders = array();
		foreach ( Registry::sections() as $id => $section ) {
			if ( Settings::OPTION === $section['option'] ) {
				$names         = array_merge( $names, array_keys( $section['fields'] ) );
				$orders[ $id ] = $section['order'];
			}
		}
		$this->assertSame(
			array(
				'general'  => 10,
				'privacy'  => 20,
				'business' => 30,
				'effects'  => 40,
			),
			$orders
		);
		$expected = array_merge( array_keys( Settings::DEFAULTS ), array( 'default_mode' ) );
		sort( $names );
		sort( $expected );
		$this->assertSame( $expected, $names );
		$this->assertSame( 'simple', leitvia_setting( 'general.default_mode' ) );
	}

	/**
	 * Simple mode shows at most twelve fields; the setup wizard asks for the address, the kind of business, legal form and
	 * register (both expert fields), embeds and motion.
	 */
	public function test_at_most_twelve_basic_fields(): void {
		$basic  = 0;
		$wizard = array();
		foreach ( Registry::sections() as $section ) {
			if ( Settings::OPTION !== $section['option'] ) {
				continue;
			}
			foreach ( $section['fields'] as $name => $field ) {
				$basic += 'basic' === $field['level'] ? 1 : 0;
				if ( $field['wizard'] ) {
					$wizard[] = $name;
				}
			}
		}
		$this->assertLessThanOrEqual( 12, $basic );
		sort( $wizard );
		$this->assertSame( array( 'consent_embeds', 'motion', 'organization_city', 'organization_country', 'organization_email', 'organization_legal_form', 'organization_phone', 'organization_postal_code', 'organization_register', 'organization_street', 'organization_type' ), $wizard );
	}

	/**
	 * Lists keep valid entries only; a wrong kind of business or founding date falls back.
	 */
	public function test_sanitize_lists_and_organization(): void {
		$clean = self::clean(
			array(
				'organization_type'          => 'Castle',
				'organization_founding_date' => '62',
				'organization_area_served'   => array( ' Kassel ', '', 'Kassel', 'Baunatal', array( 'x' ) ),
				'organization_same_as'       => array( 'https://example.org/brackenfold', 'http://example.org/old', 'javascript:alert(1)', 'https://example.org/brackenfold' ),
				'organization_opening_hours' => 'none',
			)
		);
		$this->assertSame( 'Organization', $clean['organization_type'] );
		$this->assertSame( '', $clean['organization_founding_date'] );
		$this->assertSame( array( 'Kassel', 'Baunatal' ), $clean['organization_area_served'] );
		$this->assertSame( array( 'https://example.org/brackenfold' ), $clean['organization_same_as'] );
		$this->assertSame( array(), $clean['organization_opening_hours'] );

		$clean = self::clean(
			array(
				'organization_type'          => 'GeneralContractor',
				'organization_founding_date' => '1962-04-01',
			)
		);
		$this->assertSame( 'GeneralContractor', $clean['organization_type'] );
		$this->assertSame( '1962-04-01', $clean['organization_founding_date'] );

		// A day has to be on the calendar, a month between 1 and 12.
		$dates = array(
			'1962'       => '1962',
			'1962-12'    => '1962-12',
			'1962-13'    => '',
			'1962-00'    => '',
			'2024-02-29' => '2024-02-29',
			'2025-02-29' => '',
			'1962-04-31' => '',
			'1962-4-1'   => '',
		);
		foreach ( $dates as $date => $expected ) {
			$this->assertSame( $expected, self::clean( array( 'organization_founding_date' => (string) $date ) )['organization_founding_date'], (string) $date );
		}
	}

	/**
	 * Without a saved option the helper returns the defaults.
	 */
	public function test_defaults_without_option(): void {
		delete_option( 'leitvia_studio_settings' );
		$this->assertTrue( leitvia_studio_setting( 'guard_site_editor_contrast' ) );
		$this->assertFalse( leitvia_studio_setting( 'hide_product_notes' ) );
		$this->assertFalse( leitvia_studio_setting( 'delete_data_on_uninstall' ) );
		$this->assertFalse( leitvia_studio_setting( 'allow_gravatar' ) );
		$this->assertTrue( leitvia_studio_setting( 'news_schema' ) );
		$this->assertTrue( leitvia_studio_setting( 'consent_embeds' ) );
		$this->assertFalse( leitvia_studio_setting( 'emoji_script' ) );
	}

	/**
	 * The emoji loader of core (images from s.w.org) is gone by default and comes back only with emoji_script.
	 */
	public function test_emoji_loader_only_on_request(): void {
		delete_option( 'leitvia_studio_settings' );
		\LeitviaStudio\Admin\Settings::remove_emoji_loader();
		$this->assertFalse( has_action( 'wp_head', 'print_emoji_detection_script' ) );
		$this->assertFalse( has_action( 'admin_print_scripts', 'print_emoji_detection_script' ) );
		$this->assertFalse( has_filter( 'wp_mail', 'wp_staticize_emoji_for_email' ) );
		// A fresh request: styles an earlier test enqueued (block-style-variation-styles without global-styles) would warn.
		$GLOBALS['wp_styles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A fresh request.
		ob_start();
		wp_head();
		$this->assertStringNotContainsString( 'wpemojiSettings', (string) ob_get_clean() );

		add_action( 'wp_head', 'print_emoji_detection_script', 7 );
		update_option( 'leitvia_studio_settings', array( 'emoji_script' => true ) );
		\LeitviaStudio\Admin\Settings::remove_emoji_loader();
		$this->assertSame( 7, has_action( 'wp_head', 'print_emoji_detection_script' ) );
	}

	/**
	 * Unknown keys are dropped, values become booleans, only the keys sent are saved and the rest read as defaults.
	 */
	public function test_sanitize_drops_unknown_keys(): void {
		delete_option( 'leitvia_studio_settings' );
		update_option(
			'leitvia_studio_settings',
			array(
				'hide_product_notes' => '1',
				'unknown'            => true,
			)
		);
		$this->assertSame( array( 'hide_product_notes' => true ), get_option( 'leitvia_studio_settings' ) );
		$this->assertTrue( leitvia_studio_setting( 'guard_site_editor_contrast' ) );
	}

	/**
	 * News settings: category IDs as a list of unique positive integers, the editorial page as an ID, the sitemap as a
	 * boolean; missing keys keep their saved value.
	 */
	public function test_sanitize_news_settings(): void {
		update_option(
			'leitvia_studio_settings',
			array(
				'news_categories' => array( '3', 3, 0, -2, 'x', 7 ),
				'news_sitemap'    => '0',
				'editorial_page'  => '12',
			)
		);
		$saved = get_option( 'leitvia_studio_settings' );
		$this->assertSame( array( 3, 2, 7 ), $saved['news_categories'] );
		$this->assertFalse( $saved['news_sitemap'] );
		$this->assertSame( 12, $saved['editorial_page'] );

		update_option( 'leitvia_studio_settings', array( 'hide_product_notes' => true ) );
		$this->assertSame( array( 3, 2, 7 ), leitvia_studio_setting( 'news_categories' ) );
		$this->assertSame( 12, leitvia_studio_setting( 'editorial_page' ) );
	}

	/**
	 * Motion keeps off, subtle and bold; anything else keeps the saved value, else subtle. REST refuses other values.
	 */
	public function test_sanitize_motion(): void {
		delete_option( 'leitvia_studio_settings' );
		$this->assertSame( 'subtle', leitvia_studio_setting( 'motion' ) );
		update_option( 'leitvia_studio_settings', array( 'motion' => 'bold' ) );
		$this->assertSame( 'bold', leitvia_studio_setting( 'motion' ) );
		update_option( 'leitvia_studio_settings', array( 'motion' => 'spin' ) );
		$this->assertSame( 'bold', leitvia_studio_setting( 'motion' ) );
		update_option( 'leitvia_studio_settings', array( 'motion' => 'off' ) );
		$this->assertSame( 'off', leitvia_studio_setting( 'motion' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_body_params( array( 'leitvia_studio_settings' => array( 'motion' => 'wild' ) ) );
		$this->assertSame( 400, rest_do_request( $request )->get_status() );
		$request->set_body_params( array( 'leitvia_studio_settings' => array( 'motion' => 'subtle' ) ) );
		$this->assertSame( 'subtle', rest_do_request( $request )->get_data()['leitvia_studio_settings']['motion'] );
	}

	/**
	 * Only administrators read and write the option over REST; only the keys sent are saved, a partial update changes
	 * only them, and unknown keys are refused there by the schema.
	 */
	public function test_rest_only_for_manage_options(): void {
		delete_option( 'leitvia_studio_settings' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/settings' ) )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$sent    = array(
			'hide_product_notes'         => true,
			'delete_data_on_uninstall'   => true,
			'guard_site_editor_contrast' => false,
			'allow_gravatar'             => true,
			'news_schema'                => true,
			'consent_embeds'             => true,
			'emoji_script'               => false,
		);
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_body_params( array( 'leitvia_studio_settings' => $sent ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $sent, $response->get_data()['leitvia_studio_settings'] );
		$this->assertFalse( leitvia_studio_setting( 'guard_site_editor_contrast' ) );
		$this->assertSame( 'subtle', leitvia_studio_setting( 'motion' ), 'a key not sent reads as its default' );

		// A partial update changes only the keys it sends.
		$request->set_body_params( array( 'leitvia_studio_settings' => array( 'hide_product_notes' => false ) ) );
		$sent['hide_product_notes'] = false;
		$this->assertSame( $sent, rest_do_request( $request )->get_data()['leitvia_studio_settings'] );

		$request->set_body_params( array( 'leitvia_studio_settings' => array( 'unknown' => true ) ) );
		$this->assertSame( 400, rest_do_request( $request )->get_status() );
	}

	/**
	 * Tags for pages: off by default; with page_tags on, pages take tags and the tag archive lists the post and the page
	 * with the tag, while a query for one post type keeps it.
	 */
	public function test_page_tags(): void {
		\LeitviaStudio\Admin\Settings::register_page_tags();
		$this->assertNotContains( 'post_tag', get_object_taxonomies( 'page' ), 'off by default' );

		update_option( 'leitvia_studio_settings', array( 'page_tags' => true ) );
		\LeitviaStudio\Admin\Settings::register_page_tags();
		$this->assertContains( 'post_tag', get_object_taxonomies( 'page' ) );

		$tag  = self::factory()->tag->create( array( 'slug' => 'printing' ) );
		$post = self::factory()->post->create();
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		wp_set_post_terms( $post, array( $tag ), 'post_tag' );
		wp_set_post_terms( $page, array( $tag ), 'post_tag' );
		$this->go_to( get_tag_link( $tag ) );
		$this->assertTrue( is_tag() );
		$this->assertEqualsCanonicalizing( array( $post, $page ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );

		$this->go_to( add_query_arg( 'post_type', 'page', get_tag_link( $tag ) ) );
		$this->assertSame( array( $page ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ), 'a set post type stays' );
		unregister_taxonomy_for_object_type( 'post_tag', 'page' );
	}
}
