<?php
/**
 * Font abilities: list the fonts of the site and install one from the font library.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway\Abilities;

use LeitviaStudio\Gateway\Abilities;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Tokens\Fonts as Library;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities leitvia/list-fonts and leitvia/install-font on Tokens\Fonts. leitvia/set-variation sets a listed font for
 * headings (heading) or text (body). A font comes only through the font library of WordPress, never from a CDN link:
 * the site downloads the files once and serves them itself.
 *
 * An agent never installs a font itself: install-font queues the font in a change package (option REQUESTS), and the
 * person who applies it in the inbox installs it, see check_requests(). Rolling the package back leaves the font in
 * the library; it shows on the site only once set-variation chooses it, or at once with role heading or body, which
 * sets it in the active token set (Tokens\Fonts::assign()).
 */
final class Fonts {

	/**
	 * Option with the slugs of fonts agents asked for; writing it through a package installs them.
	 */
	public const REQUESTS = 'leitvia_studio_font_requests';

	/**
	 * Registers the abilities. Runs on leitvia_studio_init.
	 */
	public static function register(): void {
		add_filter( 'leitvia_studio_gateway_options', static fn( array $options ): array => $options + array( self::REQUESTS => array( self::class, 'check_requests' ) ) );
		$string = array( 'type' => 'string' );
		Abilities::read(
			'leitvia/list-fonts',
			__( 'List fonts', 'leitvia-studio' ),
			__( 'Returns the fonts this site can use: the local fonts of the theme, the families of the WordPress font library and the fonts Studio and add-ons bundle, each with slug, name, CSS family and source; pairs of theme fonts that go well together (heading over body); and the fonts in effect for headings and text. Set one with heading or body of leitvia/set-variation. With search it also lists matching families of the collection google-fonts, which leitvia/install-font adds to the site.', 'leitvia-studio' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'search' => array(
						'type'        => 'string',
						'maxLength'   => 100,
						'description' => __( 'Part of a font name to look up in the collection google-fonts, such as "serif" or "Lora"; at most 24 matches.', 'leitvia-studio' ),
					),
				),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'required'   => array( 'fonts', 'pairs', 'current' ),
				'properties' => array(
					'fonts'      => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'slug'   => $string,
								'name'   => $string,
								'family' => $string,
								'source' => array(
									'type' => 'string',
									'enum' => array( 'theme', 'library', 'bundled' ),
								),
							),
						),
					),
					'pairs'      => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
					'current'    => array(
						'type'       => 'object',
						'properties' => array(
							'heading' => $string,
							'body'    => $string,
						),
					),
					'collection' => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'object' ),
						'description' => __( 'Matches of search in the collection: slug, name, category and whether the site has the font already.', 'leitvia-studio' ),
					),
				),
			),
			array( self::class, 'list_fonts' ),
			true
		);
		leitvia_studio()->registry( 'abilities' )->register(
			'leitvia/install-font',
			array(
				'args'  => array(
					'label'               => __( 'Install font', 'leitvia-studio' ),
					'description'         => __( 'Adds a family of the collection google-fonts (slug from leitvia/list-fonts with search) to the font library of the site: regular, semibold, bold and italic where the family has them. The site downloads the files and serves them itself, so visitors never contact Google. A family the site has already comes back as it is. role sets it for headings or text at once; else set it with heading or body of leitvia/set-variation. Needs a user who may change the design of the site. For an agent the font waits in a change package (mode package) until a person applies it in the inbox.', 'leitvia-studio' ),
					'input_schema'        => array(
						'type'                 => 'object',
						'properties'           => array(
							'slug'    => array(
								'type'        => 'string',
								'pattern'     => '^[a-z0-9-]+$',
								'maxLength'   => 100,
								'description' => __( 'Slug of the family in the collection google-fonts.', 'leitvia-studio' ),
							),
							'role'    => array(
								'type'        => 'string',
								'enum'        => array( 'heading', 'body' ),
								'description' => __( 'heading or body sets the font for headings or text right away, in the active token set when the site has one, so no leitvia/set-variation follows.', 'leitvia-studio' ),
							),
							'package' => array(
								'type'        => 'string',
								'maxLength'   => 64,
								'description' => __( 'Key of the task: an agent proposes the font in this change package.', 'leitvia-studio' ),
							),
						),
						'required'             => array( 'slug' ),
						'additionalProperties' => false,
					),
					// The font for a person or a font the site has, the result of the pipeline for an agent's proposal.
					'output_schema'       => array(
						'type'       => 'object',
						'properties' => array(
							'slug'   => $string,
							'name'   => $string,
							'family' => $string,
							'source' => $string,
							'role'   => $string,
						) + array_intersect_key( Abilities::write_output()['properties'], array_flip( array( 'mode', 'level', 'package', 'notice' ) ) ),
					),
					'permission_callback' => static fn(): bool => Abilities::can_use() && current_user_can( 'edit_theme_options' ),
					'execute_callback'    => static function ( $input = null ) {
						$input = is_array( $input ) ? $input : array();
						// An agent's role goes through a package like any change of the design, also for a font the site has.
						return Gateway::is_agent() && ( isset( $input['role'] ) || ! Library::get( sanitize_title( (string) ( $input['slug'] ?? '' ) ) ) )
							? Abilities::execute_write( 'leitvia/install-font', array( self::class, 'describe_request' ), $input )
							: Abilities::run( 'leitvia/install-font', array( self::class, 'install_font' ), $input );
					},
					'meta'                => array(
						'annotations'  => array(
							'readonly'      => false,
							'destructive'   => false,
							'idempotent'    => true,
							'openWorldHint' => true,
						),
						'show_in_rest' => true,
					),
				),
				'group' => 'setup',
			),
			'leitvia-studio'
		);
	}

	/**
	 * Callback of list-fonts.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function list_fonts( $input ): array|\WP_Error {
		$out    = array(
			'fonts'   => array_values(
				array_map(
					static fn( array $font ): array => array_intersect_key( $font, array_flip( array( 'slug', 'name', 'family', 'source' ) ) ),
					Library::all()
				)
			),
			'pairs'   => Library::pairs(),
			'current' => Library::current(),
		);
		$search = (string) ( $input['search'] ?? '' );
		if ( '' !== $search ) {
			$found = Library::search( $search );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			$out['collection'] = array_map( static fn( array $item ): array => array_diff_key( $item, array( 'preview' => 1 ) ), $found );
		}
		return $out;
	}

	/**
	 * Callback of install-font.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, string>|\WP_Error
	 */
	public static function install_font( $input ): array|\WP_Error {
		$font = Library::install( (string) ( $input['slug'] ?? '' ) );
		$role = (string) ( $input['role'] ?? '' );
		$set  = is_wp_error( $font ) || '' === $role ? null : Library::assign( (string) $font['slug'], $role );
		if ( is_wp_error( $set ) ) {
			return $set;
		}
		return is_wp_error( $font ) ? $font : array_intersect_key( $font, array_flip( array( 'slug', 'name', 'family', 'source' ) ) ) + ( '' === $role ? array() : array( 'role' => $role ) );
	}

	/**
	 * Operation of an agent's install-font: the slug joins the option REQUESTS, which waits in a change package (a
	 * person decides on options, see Autonomy::person_decides()). A slug the collection does not have is refused now.
	 * With role the entry is slug:role and replaces an earlier entry of that role, so check_requests() sets the font.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_request( array $input ) {
		$slug  = sanitize_title( (string) ( $input['slug'] ?? '' ) );
		$role  = (string) ( $input['role'] ?? '' );
		$found = Library::get( $slug ) ? array( array( 'slug' => $slug ) ) : Library::search( str_replace( '-', ' ', $slug ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( ! in_array( $slug, array_column( $found, 'slug' ), true ) ) {
			/* translators: %s: slug of a font. */
			return new \WP_Error( 'leitvia_font_unknown', sprintf( __( 'The font library has no font "%s".', 'leitvia-studio' ), $slug ), array( 'status' => 404 ) );
		}
		return array(
			'area'      => 'design',
			'target'    => array( 'option' => self::REQUESTS ),
			'base_hash' => Hashes::of( (string) wp_json_encode( get_option( self::REQUESTS ) ) ),
			// Where the host lets the agent decide, the package applies at once; the font still waits for set-variation.
			'notice'    => match ( true ) {
				'' !== $role && Gateway::agent_decides() => __( 'The font is in the font library and set for its role, in the active token set when the site has one.', 'leitvia-studio' ),
				'' !== $role => __( 'The font is installed and set for its role when a person applies the change package in the inbox.', 'leitvia-studio' ),
				Gateway::agent_decides() => __( 'The font is in the font library, but no text uses it yet. Set it now with heading or body of leitvia/set-variation.', 'leitvia-studio' ),
				default => __( 'The font is installed when a person applies the change package in the inbox. Put leitvia/set-variation with heading or body after that, or into the same package.', 'leitvia-studio' ),
			},
			'change'    => static function ( array $state ) use ( $slug, $role ): array {
				$entry = '' === $role ? $slug : $slug . ':' . $role;
				$value = is_array( $state['value'] ?? null ) ? $state['value'] : array();
				// One entry per role: a new font for the role takes the place of the earlier one.
				// shortcut: the same font and role again while it is the entry changes nothing, also after a person chose another font in the admin; keep the request history per call if that case shows up.
				$value = '' === $role ? $value : array_filter( $value, static fn( $old ): bool => ! str_ends_with( (string) $old, ':' . $role ) );
				return array( 'value' => array_values( array_unique( array_merge( $value, array( $entry ) ) ) ) );
			},
		);
	}

	/**
	 * Check of a new value of REQUESTS: a list of at most 50 font slugs, each with :heading or :body for its role. When
	 * a person applies the package, the check installs the fonts, so a font that cannot be installed (offline, gone
	 * from the collection) refuses the apply with its reason instead of a write that installs nothing, and sets the
	 * role of each entry the value adds (Library::assign()). Runs on every write of the option but a rollback.
	 *
	 * @param mixed $value New value.
	 * @return true|\WP_Error
	 */
	public static function check_requests( $value ) {
		if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > 50 || array_filter( $value, static fn( $slug ): bool => ! is_string( $slug ) || ! preg_match( '/^[a-z0-9-]+(:heading|:body)?$/', $slug ) ) ) {
			return new \WP_Error( 'leitvia_invalid_input', __( 'The value is a list of font slugs.', 'leitvia-studio' ) );
		}
		if ( Gateway::is_agent() && ! Gateway::agent_decides() ) {
			return true;
		}
		$old = (array) get_option( self::REQUESTS, array() );
		foreach ( $value as $entry ) {
			[ $slug, $role ] = array_pad( explode( ':', $entry ), 2, '' );
			$font            = Library::install( $slug );
			// Only an entry this write adds sets its role, so an older one never undoes a later choice.
			$set = is_wp_error( $font ) || '' === $role || in_array( $entry, $old, true ) ? null : Library::assign( $slug, $role );
			if ( is_wp_error( $font ) || is_wp_error( $set ) ) {
				return is_wp_error( $font ) ? $font : $set;
			}
		}
		return true;
	}
}
