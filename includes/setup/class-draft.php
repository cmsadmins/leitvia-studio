<?php
/**
 * The draft of the setup assistant, one per user.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Setup;

use LeitviaStudio\Settings\Field;
use LeitviaStudio\Settings\Registry;
use LeitviaStudio\Tokens\Look;

defined( 'ABSPATH' ) || exit;

/**
 * What a person chose in the setup assistant before "Create website": starting point, look, name and logo, company
 * details, pages, swapped patterns and the parts they confirmed to replace. It lives in user meta, so "Set up later"
 * and coming back keep it; it holds no secrets. Every value is checked against its source on the way in. A signed key
 * (key()) opens the draft preview of its user, like the key of Set_Preview.
 */
final class Draft {

	/**
	 * User meta that holds the draft.
	 */
	public const META = 'leitvia_studio_setup_draft';

	/**
	 * Recipe a new draft starts from, so the preview shows content from the first moment.
	 */
	public const RECIPE = 'leitvia/company';

	/**
	 * Lifetime of a key in seconds.
	 */
	public const TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * Parts a person may confirm to replace although the site has its own.
	 */
	public const REPLACE = array( 'header', 'footer', 'navigation', 'frontPage' );

	/**
	 * A draft as a new run of the assistant starts it: recipe leitvia/company with its variation, name and tagline of
	 * the site, the company details from the settings register and every page of the recipe.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return self::defaults_for( self::RECIPE, get_current_user_id() );
	}

	/**
	 * The stored draft of a user, sanitized and laid over the defaults of its recipe.
	 *
	 * @param int $user User ID.
	 * @return array<string, mixed>
	 */
	public static function get( int $user ): array {
		$stored = get_user_meta( $user, self::META, true );
		$clean  = self::sanitize( is_array( $stored ) ? $stored : array(), $user );
		$draft  = self::defaults_for( (string) ( $clean['recipe'] ?? self::RECIPE ), $user );
		foreach ( $clean as $key => $value ) {
			$draft[ $key ] = in_array( $key, array( 'look', 'identity', 'company' ), true ) ? array_replace( $draft[ $key ], $value ) : $value;
		}
		return $draft;
	}

	/**
	 * Merges a partial draft into the stored one of a user and saves it. Another recipe starts with all its pages, its
	 * variation and without swapped sections, unless the partial draft names them.
	 *
	 * @param int                  $user    User ID.
	 * @param array<string, mixed> $partial Partial draft.
	 * @return array<string, mixed> The saved draft.
	 */
	public static function update( int $user, array $partial ): array {
		$draft  = self::get( $user );
		$recipe = self::sanitize( array( 'recipe' => $partial['recipe'] ?? null ), $user )['recipe'] ?? $draft['recipe'];
		if ( $recipe !== $draft['recipe'] ) {
			unset( $draft['pages'], $draft['look']['variation'] );
			$draft['swaps']['sections'] = array();
		}
		foreach ( $partial as $key => $value ) {
			$draft[ $key ] = is_array( $value ) && is_array( $draft[ $key ] ?? null ) && in_array( $key, array( 'look', 'identity', 'company', 'swaps' ), true ) ? array_replace( $draft[ $key ], $value ) : $value;
		}
		// An unknown recipe leaves the current one, so pages and swaps keep their recipe.
		$draft['recipe'] = $recipe;
		update_user_meta( $user, self::META, self::sanitize( $draft, $user ) );
		return self::get( $user );
	}

	/**
	 * The keys of a draft whose values hold against their source; foreign values are dropped. Recipe: registered (also
	 * of add-ons). Look: slugs of Look::choices() by kind, fonts of Fonts::all(), accent a hex color. Logo: an image the user may read.
	 * Company: fields of the section business that the assistant asks for, through their sanitizing and the check of
	 * the section. Pages and swapped sections: of the recipe. Patterns: registered.
	 *
	 * @param array<string, mixed> $input Draft or partial draft.
	 * @param int                  $user  User of the draft, 0 for the current user.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input, int $user = 0 ): array {
		$user    = $user ? $user : get_current_user_id();
		$out     = array();
		$recipes = leitvia_studio()->registry( 'recipes' )->all();
		$name    = is_string( $input['recipe'] ?? null ) && isset( $recipes[ $input['recipe'] ] ) ? $input['recipe'] : '';
		if ( '' !== $name ) {
			$out['recipe'] = $name;
		}
		if ( is_string( $input['step'] ?? null ) ) {
			$out['step'] = sanitize_key( $input['step'] );
		}
		if ( in_array( $input['mode'] ?? null, array( 'simple', 'expert' ), true ) ) {
			$out['mode'] = $input['mode'];
		}
		if ( is_array( $input['look'] ?? null ) ) {
			$out['look'] = self::look( $input['look'] );
		}
		if ( is_array( $input['identity'] ?? null ) ) {
			$out['identity'] = self::identity( $input['identity'], $user );
		}
		if ( is_array( $input['company'] ?? null ) ) {
			$out['company'] = self::company( $input['company'] );
		}
		$pages = self::pages( '' !== $name ? $name : self::RECIPE );
		if ( is_array( $input['pages'] ?? null ) ) {
			$out['pages'] = array_values( array_intersect( array_keys( $pages ), $input['pages'] ) );
		}
		if ( is_array( $input['swaps'] ?? null ) ) {
			$out['swaps'] = self::swaps( $input['swaps'], $pages );
		}
		if ( is_array( $input['replace'] ?? null ) ) {
			$out['replace'] = array_values( array_intersect( self::REPLACE, $input['replace'] ) );
		}
		return $out;
	}

	/**
	 * Key that opens the draft preview of a user on this site: <expiry>-<user ID>-<signature>, valid for 12 hours.
	 *
	 * @param int $user User ID.
	 */
	public static function key( int $user ): string {
		$expires = time() + self::TTL;
		return $expires . '-' . $user . '-' . self::sign( $expires, $user );
	}

	/**
	 * The user a key belongs to, 0 when it is malformed, expired, issued too far ahead, signed for another user or site,
	 * or its user may no longer manage options.
	 *
	 * @param string $key Key from key().
	 */
	public static function user_of( string $key ): int {
		if ( ! preg_match( '/^([1-9]\d{0,11})-([1-9]\d{0,19})-([a-f0-9]{64})$/D', $key, $match ) ) {
			return 0;
		}
		list( , $expires, $user, $signature ) = $match;
		$now                                  = time();
		if ( (int) $expires < $now || (int) $expires > $now + self::TTL || ! hash_equals( self::sign( (int) $expires, (int) $user ), $signature ) ) {
			return 0;
		}
		return user_can( (int) $user, 'manage_options' ) ? (int) $user : 0;
	}

	/**
	 * Preview addresses of the pages of a draft's recipe, by page slug.
	 *
	 * @param array<string, mixed> $draft Draft.
	 * @param string               $key   Key from key().
	 * @return array<string, string>
	 */
	public static function previews( array $draft, string $key ): array {
		$urls = array();
		foreach ( array_keys( self::pages( (string) $draft['recipe'] ) ) as $slug ) {
			$urls[ $slug ] = add_query_arg(
				array(
					'leitvia_studio_preview' => 1,
					'draft'                  => $key,
					'recipe'                 => rawurlencode( (string) $draft['recipe'] ),
					// Not page: on the front end that is the query var of the page number.
					'setup_page'             => $slug,
					'_wpnonce'               => wp_create_nonce( 'leitvia_studio_preview' ),
				),
				home_url( '/' )
			);
		}
		return $urls;
	}

	/**
	 * The defaults with a given recipe: its variation and all its pages.
	 *
	 * @param string $recipe Registry name of the recipe.
	 * @param int    $user   User of the draft, for the mode.
	 * @return array<string, mixed>
	 */
	private static function defaults_for( string $recipe, int $user ): array {
		$company = array();
		foreach ( self::company_fields() as $name => $field ) {
			$company[ $name ] = Registry::get( $field['section'], $name );
		}
		$entry = leitvia_studio()->registry( 'recipes' )->get( $recipe );
		$doc   = $entry ? \LeitviaStudio\Gateway\Recipes::document( $recipe, (string) $entry['path'] ) : null;
		return array(
			'step'     => '',
			'mode'     => \LeitviaStudio\Settings\Mode::for_user( $user ),
			'recipe'   => $recipe,
			'look'     => array(
				'variation'  => is_array( $doc ) ? (string) ( $doc['variation'] ?? '' ) : '',
				'colors'     => '',
				'typography' => '',
				'heading'    => '',
				'body'       => '',
				'accent'     => '',
			),
			'identity' => array(
				'name'    => (string) get_option( 'blogname' ),
				'tagline' => (string) get_option( 'blogdescription' ),
				'logo'    => (int) get_option( 'site_logo' ),
			),
			'company'  => $company,
			'pages'    => array_keys( self::pages( $recipe ) ),
			'swaps'    => array( 'sections' => array() ),
			'replace'  => array(),
		);
	}

	/**
	 * Pages of a recipe: number of sections by page slug; empty for an unknown or unreadable recipe.
	 *
	 * @param string $recipe Registry name of the recipe.
	 * @return array<string, int>
	 */
	private static function pages( string $recipe ): array {
		$entry = leitvia_studio()->registry( 'recipes' )->get( $recipe );
		$doc   = $entry ? \LeitviaStudio\Gateway\Recipes::document( $recipe, (string) $entry['path'] ) : null;
		$pages = array();
		foreach ( is_array( $doc ) ? (array) $doc['pages'] : array() as $page ) {
			$pages[ (string) $page['slug'] ] = count( (array) ( $page['sections'] ?? array() ) );
		}
		return $pages;
	}

	/**
	 * Look with slugs of the matching kind of Look::choices(), fonts of Fonts::all() and a hex accent; others become ''.
	 *
	 * @param array<mixed> $look Look.
	 * @return array{variation?: string, colors?: string, typography?: string, heading?: string, body?: string, accent?: string}
	 */
	private static function look( array $look ): array {
		$choices = Look::choices();
		$out     = array();
		foreach ( array(
			'variation'  => 'styles',
			'colors'     => 'colors',
			'typography' => 'typography',
		) as $key => $kind ) {
			if ( array_key_exists( $key, $look ) ) {
				$out[ $key ] = in_array( $look[ $key ], array_column( $choices[ $kind ], 'slug' ), true ) ? (string) $look[ $key ] : '';
			}
		}
		$fonts = array_intersect_key( $look, \LeitviaStudio\Tokens\Fonts::ROLES ) ? \LeitviaStudio\Tokens\Fonts::all() : array();
		foreach ( array_keys( \LeitviaStudio\Tokens\Fonts::ROLES ) as $key ) {
			if ( array_key_exists( $key, $look ) ) {
				$out[ $key ] = is_string( $look[ $key ] ) && isset( $fonts[ $look[ $key ] ] ) ? $look[ $key ] : '';
			}
		}
		if ( array_key_exists( 'accent', $look ) ) {
			$out['accent'] = strtolower( (string) sanitize_hex_color( is_string( $look['accent'] ) ? $look['accent'] : '' ) );
		}
		return $out;
	}

	/**
	 * Name and tagline as plain text, the logo only as an image the user may read.
	 *
	 * @param array<mixed> $identity Identity.
	 * @param int          $user     User of the draft.
	 * @return array{name?: string, tagline?: string, logo?: int}
	 */
	private static function identity( array $identity, int $user ): array {
		$out = array();
		foreach ( array( 'name', 'tagline' ) as $key ) {
			if ( is_string( $identity[ $key ] ?? null ) ) {
				$out[ $key ] = sanitize_text_field( $identity[ $key ] );
			}
		}
		if ( array_key_exists( 'logo', $identity ) ) {
			$logo        = is_numeric( $identity['logo'] ) ? (int) $identity['logo'] : 0;
			$out['logo'] = $logo > 0 && wp_attachment_is_image( $logo ) && user_can( $user, 'read_post', $logo ) ? $logo : 0;
		}
		return $out;
	}

	/**
	 * Values of the wizard fields (company details, look and identity fields) through the sanitizing of their fields; a value the check of the section business refuses is dropped.
	 *
	 * @param array<mixed> $company Company details by field name.
	 * @return array<string, mixed>
	 */
	private static function company( array $company ): array {
		$out = array();
		foreach ( array_intersect_key( self::company_fields(), $company ) as $name => $field ) {
			$value = Field::sanitize( $field, $company[ $name ] );
			if ( null !== $value ) {
				$out[ $name ] = $value;
			}
		}
		$check = Registry::check( 'business', array_intersect_key( $out, (array) Registry::sections()['business']['fields'] ) );
		if ( is_wp_error( $check ) ) {
			$field = (string) ( $check->get_error_data()['field'] ?? '' );
			$out   = '' !== $field ? array_diff_key( $out, array( $field => 1 ) ) : array();
		}
		return $out;
	}

	/**
	 * Fields of the register the steps Look, Name and logo and Company details ask for (wizard look, identity or
	 * company, any section), each with its section. They share the option of the settings, so the draft keeps their
	 * values together.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function company_fields(): array {
		$out = array();
		foreach ( Registry::sections() as $id => $section ) {
			foreach ( (array) $section['fields'] as $name => $field ) {
				if ( in_array( $field['wizard'], array( 'look', 'identity', 'company' ), true ) ) {
					$out[ $name ] = $field + array( 'section' => $id );
				}
			}
		}
		return $out;
	}

	/**
	 * Swapped header, footer and sections: registered patterns, sections only on pages and indexes of the recipe.
	 *
	 * @param array<mixed>       $swaps Swaps.
	 * @param array<string, int> $pages Number of sections by page slug of the recipe.
	 * @return array{header?: string, footer?: string, sections: array<string, array<int, string>>}
	 */
	private static function swaps( array $swaps, array $pages ): array {
		$registry   = \WP_Block_Patterns_Registry::get_instance();
		$registered = static fn( $name ): bool => is_string( $name ) && $registry->is_registered( $name );
		$out        = array( 'sections' => array() );
		foreach ( array( 'header', 'footer' ) as $part ) {
			if ( $registered( $swaps[ $part ] ?? null ) ) {
				$out[ $part ] = $swaps[ $part ];
			}
		}
		foreach ( is_array( $swaps['sections'] ?? null ) ? $swaps['sections'] : array() as $slug => $sections ) {
			foreach ( is_array( $sections ) ? $sections : array() as $index => $pattern ) {
				if ( isset( $pages[ $slug ] ) && is_int( $index ) && $index >= 0 && $index < $pages[ $slug ] && $registered( $pattern ) ) {
					$out['sections'][ (string) $slug ][ $index ] = $pattern;
				}
			}
		}
		return $out;
	}

	/**
	 * Signature of a key, bound to user, expiry and site.
	 *
	 * @param int $expires Expiry, Unix time.
	 * @param int $user    User ID.
	 */
	private static function sign( int $expires, int $user ): string {
		return hash_hmac( 'sha256', implode( '|', array( 'setup', $expires, $user, get_current_blog_id() ) ), wp_salt( 'nonce' ) );
	}
}
