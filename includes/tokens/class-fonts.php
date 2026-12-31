<?php
/**
 * Fonts of a site: the local fonts of the theme, the families of the WordPress font library and the fonts Studio and
 * add-ons bundle for token sets.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Tokens;

use LeitviaStudio\Gateway\Pipeline;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * One list of the fonts a site can use, for the setup wizard, the section Fonts of the settings and the abilities
 * leitvia/list-fonts and leitvia/install-font. A font is chosen for headings or text by overriding the presets heading
 * and body, as the typography variations of the theme do, so everything that uses these presets follows and the Site
 * Editor shows the choice. New fonts come only through the font library: this site downloads them from the collection
 * google-fonts and serves them itself, browsers of visitors and of the admin never contact Google.
 */
final class Fonts {

	/**
	 * Font pairs of the theme fonts, heading over body, shown when both fonts exist.
	 */
	private const PAIRS = array(
		array( 'newsreader', 'inter-tight' ),
		array( 'inter-tight', 'newsreader' ),
		array( 'ibm-plex-sans', 'newsreader' ),
		array( 'ibm-plex-mono', 'ibm-plex-sans' ),
	);

	/**
	 * Font collection of WordPress that new fonts come from.
	 */
	public const COLLECTION = 'google-fonts';

	/**
	 * Weights and styles installed of a family: regular, semibold and bold, italic in the regular weight.
	 */
	private const FACES = array(
		'normal' => array( 400, 600, 700 ),
		'italic' => array( 400 ),
	);

	/**
	 * Every font of the site by slug: the theme fonts (theme.json and its variations), then the families of the font
	 * library, newest first, then the fonts of Studio and add-ons (source bundled); a later font with the slug of an
	 * earlier one is left out.
	 *
	 * @return array<string, array{slug: string, name: string, family: string, faces: list<array<string, mixed>>, source: string}>
	 */
	public static function all(): array {
		$lists = array( self::font_families( \WP_Theme_JSON_Resolver::get_theme_data( array(), array( 'with_supports' => false ) )->get_raw_data() ) );
		foreach ( leitvia_studio_contract()->variations() as $variation ) {
			$lists[] = self::font_families( Look::variation( (string) ( $variation['slug'] ?? '' ) ) ?? array() );
		}
		$fonts = array();
		foreach ( array_merge( ...$lists ) as $family ) {
			$faces = array_values( array_filter( (array) ( $family['fontFace'] ?? array() ), 'is_array' ) );
			$name  = (string) ( $faces[0]['fontFamily'] ?? '' );
			$slug  = sanitize_title( $name );
			if ( '' !== $slug && ! isset( $fonts[ $slug ] ) ) {
				$fonts[ $slug ] = self::font( $slug, $name, (string) ( $family['fontFamily'] ?? '' ), $faces, 'theme' );
			}
		}
		$posts = get_posts(
			array(
				'post_type'      => 'wp_font_family',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		foreach ( $posts as $post ) {
			$slug = (string) $post->post_name;
			if ( isset( $fonts[ $slug ] ) ) {
				continue;
			}
			$faces = array();
			foreach ( get_posts(
				array(
					'post_type'      => 'wp_font_face',
					'post_status'    => 'publish',
					'post_parent'    => $post->ID,
					'posts_per_page' => 50,
					'no_found_rows'  => true,
				)
			) as $face ) {
				$settings = json_decode( (string) $face->post_content, true );
				if ( is_array( $settings ) && ! empty( $settings['src'] ) ) {
					$faces[] = $settings;
				}
			}
			$settings = json_decode( (string) $post->post_content, true );
			if ( $faces ) {
				$fonts[ $slug ] = self::font( $slug, (string) $post->post_title, (string) ( $settings['fontFamily'] ?? $post->post_title ), $faces, 'library' );
			}
		}
		// Fonts of Studio and add-ons that token sets can name (Dtcg::bundled_fonts(), filter leitvia_studio_bundled_fonts).
		foreach ( Dtcg::bundled_fonts() as $faces ) {
			$faces = array_values( array_filter( (array) $faces, 'is_array' ) );
			$name  = trim( explode( ',', (string) ( $faces[0]['fontFamily'] ?? '' ) )[0], " \"'" );
			$slug  = sanitize_title( $name );
			if ( '' !== $slug && ! isset( $fonts[ $slug ] ) ) {
				$fonts[ $slug ] = self::font( $slug, $name, self::stack( $name ), $faces, 'bundled' );
			}
		}
		return $fonts;
	}

	/**
	 * A font by slug, null when the site has none.
	 *
	 * @param string $slug Slug from all().
	 * @return array{slug: string, name: string, family: string, faces: list<array<string, mixed>>, source: string}|null
	 */
	public static function get( string $slug ): ?array {
		return self::all()[ $slug ] ?? null;
	}

	/**
	 * Font presets a person or agent chooses fonts for, by the key of the choice: headings, text and the accent role of
	 * the theme (lettering such as a founding year or a claim; without a font of its own it follows heading). The look
	 * keeps accent for its color, so the font of the accent role comes as accent_font.
	 */
	public const ROLES = array(
		'heading'     => 'heading',
		'body'        => 'body',
		'accent_font' => 'accent',
	);

	/**
	 * Font pairs of the theme fonts whose fonts exist, heading over body.
	 *
	 * @return list<array{heading: string, body: string}>
	 */
	public static function pairs(): array {
		$fonts = self::all();
		$pairs = array();
		foreach ( self::PAIRS as list( $heading, $body ) ) {
			if ( isset( $fonts[ $heading ], $fonts[ $body ] ) ) {
				$pairs[] = array(
					'heading' => $heading,
					'body'    => $body,
				);
			}
		}
		return $pairs;
	}

	/**
	 * Fonts for the browser: name, CSS family and faces with the address of their file, which the admin loads to show
	 * a sample. The files of theme and library lie on this site.
	 *
	 * @return list<array{slug: string, name: string, family: string, source: string, faces: list<array<string, string>>}>
	 */
	public static function client(): array {
		$out = array();
		foreach ( self::all() as $font ) {
			$faces = array();
			foreach ( $font['faces'] as $face ) {
				$src     = (array) $face['src'];
				$faces[] = array(
					'family'       => (string) ( $face['fontFamily'] ?? $font['name'] ),
					'src'          => self::url( (string) reset( $src ) ),
					'weight'       => (string) ( $face['fontWeight'] ?? '400' ),
					'style'        => (string) ( $face['fontStyle'] ?? 'normal' ),
					'unicodeRange' => (string) ( $face['unicodeRange'] ?? '' ),
				);
			}
			$out[] = array(
				'slug'   => $font['slug'],
				'name'   => $font['name'],
				'family' => $font['family'],
				'source' => $font['source'],
				'faces'  => $faces,
			);
		}
		return $out;
	}

	/**
	 * Fonts for headings, text and the accent role in effect now, by the first family of the presets heading, body and
	 * accent of the global settings; '' where the preset names no font of all() (the accent role of the theme follows
	 * heading through a CSS variable, so it is '' until it gets a font of its own).
	 *
	 * @return array{heading: string, body: string, accent: string}
	 */
	public static function current(): array {
		$families = (array) wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
		$fonts    = self::all();
		$out      = array(
			'heading' => '',
			'body'    => '',
			'accent'  => '',
		);
		// Later origins win, as in the stylesheet.
		foreach ( array( 'default', 'theme', 'custom' ) as $origin ) {
			foreach ( (array) ( $families[ $origin ] ?? array() ) as $family ) {
				$slug = (string) ( $family['slug'] ?? '' );
				if ( isset( $out[ $slug ] ) ) {
					$name         = sanitize_title( trim( explode( ',', (string) ( $family['fontFamily'] ?? '' ) )[0], " \"'" ) );
					$out[ $slug ] = isset( $fonts[ $name ] ) ? $name : '';
				}
			}
		}
		return $out;
	}

	/**
	 * Theme.json data with the presets heading and body set to the given fonts. The presets are replaced where the data
	 * has them (a list, or the origin custom or theme that holds them), else added; the other presets stay.
	 *
	 * @param array<string, mixed>                          $data Theme.json data.
	 * @param array<string, array<string, mixed>|null|bool> $set  Font of all() by preset slug, heading and body.
	 * @return array<string, mixed>
	 */
	public static function apply( array $data, array $set ): array {
		$families = (array) ( $data['settings']['typography']['fontFamilies'] ?? array() );
		$keyed    = $families && ! array_is_list( $families );
		foreach ( $set as $slug => $font ) {
			if ( ! is_array( $font ) ) {
				continue;
			}
			$entry  = array(
				'slug'       => (string) $slug,
				'name'       => ucfirst( (string) $slug ),
				'fontFamily' => (string) $font['family'],
				'fontFace'   => $font['faces'],
			);
			$origin = 'custom';
			foreach ( $keyed ? array( 'theme', 'custom' ) : array() as $candidate ) {
				$origin = in_array( $slug, array_column( (array) ( $families[ $candidate ] ?? array() ), 'slug' ), true ) ? $candidate : $origin;
			}
			$list = array_values( $keyed ? (array) ( $families[ $origin ] ?? array() ) : $families );
			$at   = count( $list );
			foreach ( $list as $index => $family ) {
				$at = ( $family['slug'] ?? null ) === $slug ? $index : $at;
			}
			$list[ $at ] = $entry;
			if ( $keyed ) {
				$families[ $origin ] = $list;
			} else {
				$families = $list;
			}
		}
		$data['settings']['typography']['fontFamilies'] = $families;
		return $data;
	}

	/**
	 * Sets the fonts for headings and text in the global styles of the user, as the Site Editor stores them. A slug
	 * that is '' or missing keeps its font.
	 *
	 * @param array<string, mixed> $choice Slugs of all() by key of ROLES: heading, body and accent_font.
	 * @return array{heading: string, body: string, accent: string}|WP_Error The fonts in effect afterwards.
	 */
	public static function save( array $choice ) {
		$set = self::chosen( $choice );
		if ( is_wp_error( $set ) ) {
			return $set;
		}
		if ( $set ) {
			$post = \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), true );
			$id   = (int) ( $post['ID'] ?? 0 );
			if ( ! $id ) {
				return new WP_Error( 'leitvia_fonts_styles', __( 'The global styles of this site could not be read.', 'leitvia-studio' ), array( 'status' => 500 ) );
			}
			$data = json_decode( (string) ( $post['post_content'] ?? '' ), true );
			$data = is_array( $data ) ? $data : array(
				'version'                     => \WP_Theme_JSON::LATEST_SCHEMA,
				'isGlobalStylesUserThemeJSON' => true,
			);
			// By origin, as the Site Editor writes them: from a user without unfiltered_html, such as the administrator of
			// a site in a network, WordPress drops a plain list.
			$families = (array) ( $data['settings']['typography']['fontFamilies'] ?? array() );
			if ( array_is_list( $families ) ) {
				$data['settings']['typography']['fontFamilies'] = array( 'custom' => $families );
			}
			$saved = Pipeline::save_global_styles( $id, self::apply( $data, $set ) );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			wp_clean_theme_json_cache();
		}
		return self::current();
	}

	/**
	 * Sets a font of all() for headings or text where the site keeps its fonts: in the document of the active token set,
	 * which is written into the global styles again, so the set and the site stay alike (no drift); without an active
	 * set of this theme in the global styles as save() does.
	 *
	 * @param string $slug Slug from all().
	 * @param string $role heading or body.
	 * @return array{heading: string, body: string, accent: string}|WP_Error The fonts in effect afterwards.
	 */
	public static function assign( string $slug, string $role ) {
		$font = self::chosen( array( $role => $slug ) );
		if ( is_wp_error( $font ) || ! isset( $font[ $role ] ) ) {
			return is_wp_error( $font ) ? $font : new WP_Error( 'leitvia_invalid_input', __( 'role is heading or body.', 'leitvia-studio' ), array( 'status' => 422 ) );
		}
		$set     = (int) get_option( Compiler::ACTIVE_OPTION );
		$applied = get_option( Compiler::HASH_OPTION );
		$doc     = $set ? Compiler::document( $set ) : null;
		if ( ! is_array( $doc ) || ! is_array( $applied ) || get_stylesheet() !== ( $applied['theme'] ?? null ) ) {
			return self::save( array( $role => $slug ) );
		}
		$token = is_array( $doc['fontFamily'][ $role ] ?? null ) ? $doc['fontFamily'][ $role ] : array();
		// The value names the family; a css extension would win over it.
		unset( $token['$extensions'][ Dtcg::EXT ]['css'] );
		$doc['fontFamily'][ $role ] = array(
			'$type'  => 'fontFamily',
			'$value' => $font[ $role ]['family'],
		) + $token;

		$json  = (string) wp_json_encode( $doc );
		$valid = Token_Sets::validate( $json );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		update_post_meta( $set, Token_Sets::META, wp_slash( $json ) );
		$active = Compiler::activate( $set );
		return is_wp_error( $active ) ? $active : self::current();
	}

	/**
	 * Fonts of all() by preset for apply(); a slug the site does not have is refused with its field.
	 *
	 * @param array<string, mixed> $choice Slugs by key of ROLES, heading, body and accent_font; '' or missing leaves the
	 *                                     preset out.
	 * @return array<string, array<string, mixed>>|WP_Error Fonts by preset slug.
	 */
	public static function chosen( array $choice ) {
		$set = array();
		foreach ( self::ROLES as $key => $preset ) {
			$slug = is_string( $choice[ $key ] ?? null ) ? $choice[ $key ] : '';
			if ( '' === $slug ) {
				continue;
			}
			$font = self::get( $slug );
			if ( null === $font ) {
				/* translators: %s: slug of a font. */
				return new WP_Error( 'leitvia_font_unknown', sprintf( __( 'This site has no font "%s". leitvia/list-fonts names the fonts, leitvia/install-font adds one from the font library.', 'leitvia-studio' ), $slug ), array( 'field' => $key ) );
			}
			$set[ $preset ] = $font;
		}
		return $set;
	}

	/**
	 * Families of the collection google-fonts whose name contains the search, at most 24, for the dialog More fonts. The
	 * site loads the collection from wordpress.org and keeps it; the preview images lie on s.w.org.
	 *
	 * @param string $search Part of the name; '' lists the first families.
	 * @return list<array{slug: string, name: string, category: string, preview: string, installed: bool}>|WP_Error
	 */
	public static function search( string $search ) {
		$families = self::collection();
		if ( is_wp_error( $families ) ) {
			return $families;
		}
		$fonts  = self::all();
		$search = strtolower( trim( $search ) );
		$out    = array();
		foreach ( $families as $item ) {
			$settings = (array) ( $item['font_family_settings'] ?? array() );
			$name     = (string) ( $settings['name'] ?? '' );
			if ( '' === $name || ( '' !== $search && ! str_contains( strtolower( $name ), $search ) ) ) {
				continue;
			}
			$slug  = (string) ( $settings['slug'] ?? sanitize_title( $name ) );
			$out[] = array(
				'slug'      => $slug,
				'name'      => $name,
				'category'  => (string) ( ( (array) ( $item['categories'] ?? array() ) )[0] ?? '' ),
				'preview'   => (string) ( $settings['preview'] ?? '' ),
				'installed' => isset( $fonts[ $slug ] ),
			);
			if ( count( $out ) >= 24 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Installs a family of the collection google-fonts into the font library: regular, semibold and bold and italic
	 * where the family has them. This site downloads the files and serves them from its fonts folder; nothing points to
	 * Google afterwards. A family the site has already is returned as it is.
	 *
	 * @param string $slug Slug of the family in the collection.
	 * @return array<string, mixed>|WP_Error The font as all() lists it.
	 */
	public static function install( string $slug ) {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return new WP_Error( 'leitvia_font_forbidden', __( 'Only people who may change the design of the site can add fonts.', 'leitvia-studio' ), array( 'status' => 403 ) );
		}
		$slug = sanitize_title( $slug );
		$have = self::get( $slug );
		if ( $have ) {
			return $have;
		}
		$families = self::collection();
		if ( is_wp_error( $families ) ) {
			return $families;
		}
		$settings = null;
		foreach ( $families as $item ) {
			$settings = ( $item['font_family_settings']['slug'] ?? null ) === $slug ? (array) $item['font_family_settings'] : $settings;
		}
		if ( ! $settings ) {
			/* translators: %s: slug of a font. */
			return new WP_Error( 'leitvia_font_unknown', sprintf( __( 'The font library has no font "%s".', 'leitvia-studio' ), $slug ), array( 'status' => 404 ) );
		}
		$faces = self::pick( array_values( array_filter( (array) ( $settings['fontFace'] ?? array() ), 'is_array' ) ) );
		if ( ! $faces ) {
			/* translators: %s: name of a font. */
			return new WP_Error( 'leitvia_font_unknown', sprintf( __( 'The font "%s" has no files to install.', 'leitvia-studio' ), (string) $settings['name'] ), array( 'status' => 404 ) );
		}
		// A family without faces (an install that broke off) is reused; core refuses a second one with its slug.
		$left = get_posts(
			array(
				'post_type'      => 'wp_font_family',
				'name'           => $slug,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $left ) {
			return self::add_faces( (int) $left[0], $slug, $faces );
		}
		$request = new \WP_REST_Request( 'POST', '/wp/v2/font-families' );
		$request->set_param(
			'font_family_settings',
			wp_json_encode(
				array(
					'name'       => (string) $settings['name'],
					'slug'       => $slug,
					'fontFamily' => (string) $settings['fontFamily'],
				)
			)
		);
		$family = self::rest( $request );
		if ( is_wp_error( $family ) ) {
			return $family;
		}
		return self::add_faces( (int) $family['id'], $slug, $faces );
	}

	/**
	 * Adds the faces to a family; on an error the family goes with what it got (core hooks on deleting a font family
	 * remove its faces and files).
	 *
	 * @param int                        $id    ID of the font family post.
	 * @param string                     $slug  Slug of the family.
	 * @param list<array<string, mixed>> $faces Faces of the collection.
	 * @return array<string, mixed>|WP_Error The font as all() lists it.
	 */
	private static function add_faces( int $id, string $slug, array $faces ) {
		foreach ( $faces as $face ) {
			$added = self::add_face( $id, $face );
			if ( is_wp_error( $added ) ) {
				wp_delete_post( $id, true );
				return $added;
			}
		}
		return self::get( $slug ) ?? new WP_Error( 'leitvia_font_write', __( 'The font could not be saved.', 'leitvia-studio' ), array( 'status' => 500 ) );
	}

	/**
	 * Registers the routes of the setup wizard and the section Fonts: GET and POST fonts, GET fonts/collection and POST
	 * fonts/install, all for people who may change the design (edit_theme_options).
	 */
	public static function register_routes(): void {
		$allowed = static fn(): bool => current_user_can( 'edit_theme_options' );
		$answer  = static fn( $result ) => is_wp_error( $result ) ? self::status( $result, 400 ) : new \WP_REST_Response( $result );
		$slug    = array(
			'type'     => 'string',
			'pattern'  => '^[a-z0-9-]*$',
			'required' => false,
		);
		// OPTIONS names a schema for every Studio route (Test_Rest_Args).
		$schema = static fn(): array => array(
			'$schema' => 'http://json-schema.org/draft-04/schema#',
			'title'   => 'leitvia-studio-fonts',
			'type'    => 'object',
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/fonts',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static fn() => new \WP_REST_Response( self::state() ),
					'permission_callback' => $allowed,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => static function ( \WP_REST_Request $request ) use ( $answer ) {
						$saved = self::save(
							array(
								'heading' => (string) $request['heading'],
								'body'    => (string) $request['body'],
							)
						);
						return $answer( is_wp_error( $saved ) ? $saved : self::state() );
					},
					'permission_callback' => $allowed,
					'args'                => array(
						'heading' => $slug,
						'body'    => $slug,
					),
				),
				'schema' => $schema,
			)
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/fonts/collection',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static fn( \WP_REST_Request $request ) => $answer( self::search( (string) $request['search'] ) ),
					'permission_callback' => $allowed,
					'args'                => array(
						'search' => array(
							'type'      => 'string',
							'maxLength' => 100,
							'default'   => '',
						),
					),
				),
				'schema' => $schema,
			)
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/fonts/install',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => static function ( \WP_REST_Request $request ) use ( $answer ) {
						$font = self::install( (string) $request['slug'] );
						return $answer(
							is_wp_error( $font ) ? $font : array(
								'font'  => $font['slug'],
								'fonts' => self::client(),
							)
						);
					},
					'permission_callback' => $allowed,
					'args'                => array( 'slug' => array( 'required' => true ) + $slug ),
				),
				'schema' => $schema,
			)
		);
	}

	/**
	 * What the section Fonts and the wizard need: fonts for the browser, pairs and the fonts in effect.
	 *
	 * @return array{fonts: list<array<string, mixed>>, pairs: list<array<string, string>>, current: array{heading: string, body: string}}
	 */
	public static function state(): array {
		return array(
			'fonts'   => self::client(),
			'pairs'   => self::pairs(),
			'current' => self::current(),
		);
	}

	/**
	 * The faces to install: regular, semibold and bold upright and regular italic; a variable face counts for every
	 * weight in its range. Without any of them the first upright face, else the first face.
	 *
	 * @param list<array<string, mixed>> $faces Faces of the collection.
	 * @return list<array<string, mixed>>
	 */
	public static function pick( array $faces ): array {
		$fits   = static function ( array $face ): bool {
			$range = array_map( 'intval', explode( ' ', trim( (string) ( $face['fontWeight'] ?? '400' ) ) ) );
			foreach ( self::FACES[ $face['fontStyle'] ?? 'normal' ] ?? array() as $weight ) {
				if ( $weight >= $range[0] && $weight <= end( $range ) ) {
					return true;
				}
			}
			return false;
		};
		$picked = array_values( array_filter( $faces, $fits ) );
		$normal = array_values( array_filter( $faces, static fn( array $face ): bool => 'italic' !== ( $face['fontStyle'] ?? 'normal' ) ) );
		return $picked ? $picked : array_slice( $normal ? $normal : $faces, 0, 1 );
	}

	/**
	 * Downloads the file of a face of the collection into the fonts folder and adds the face to the family.
	 *
	 * @param int                  $family ID of the font family post.
	 * @param array<string, mixed> $face   Face of the collection with the address of its file in src.
	 * @return true|WP_Error
	 */
	private static function add_face( int $family, array $face ) {
		$src = (array) ( $face['src'] ?? array() );
		$url = (string) reset( $src );
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return new WP_Error( 'leitvia_font_download', __( 'The font library names no secure address for this font.', 'leitvia-studio' ), array( 'status' => 502 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return new WP_Error( 'leitvia_font_download', __( 'The font could not be downloaded. Check that this site can reach the internet, then try again.', 'leitvia-studio' ), array( 'status' => 502 ) );
		}
		add_filter( 'upload_mimes', array( 'WP_Font_Utils', 'get_allowed_font_mime_types' ) );
		add_filter( 'upload_dir', '_wp_filter_font_directory' );
		// wp_handle_sideload() takes the file by reference.
		$upload = array(
			'name'     => sanitize_file_name( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ),
			'tmp_name' => $tmp,
			'error'    => 0,
			'size'     => (int) filesize( $tmp ),
		);
		$file   = wp_handle_sideload(
			$upload,
			array(
				'test_form' => false,
				'mimes'     => \WP_Font_Utils::get_allowed_font_mime_types(),
			)
		);
		remove_filter( 'upload_dir', '_wp_filter_font_directory' );
		remove_filter( 'upload_mimes', array( 'WP_Font_Utils', 'get_allowed_font_mime_types' ) );
		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		if ( isset( $file['error'] ) || empty( $file['url'] ) ) {
			return new WP_Error( 'leitvia_font_write', __( 'The font file could not be saved. Check that WordPress may write to the uploads folder.', 'leitvia-studio' ), array( 'status' => 500 ) );
		}
		$settings = array_intersect_key( $face, array_flip( array( 'fontFamily', 'fontStyle', 'fontWeight', 'fontDisplay', 'unicodeRange', 'fontStretch', 'ascentOverride', 'descentOverride', 'fontVariant', 'fontFeatureSettings', 'fontVariationSettings', 'lineGapOverride', 'sizeAdjust' ) ) );
		$request  = new \WP_REST_Request( 'POST', '/wp/v2/font-families/' . $family . '/font-faces' );
		$request->set_param( 'font_face_settings', wp_json_encode( array( 'src' => (string) $file['url'] ) + $settings ) );
		$added = self::rest( $request );
		if ( is_wp_error( $added ) ) {
			wp_delete_file( (string) $file['file'] );
			return $added;
		}
		// As core keeps an uploaded file, so deleting the face deletes the file.
		add_post_meta( (int) $added['id'], '_wp_font_face_file', ltrim( str_replace( wp_get_font_dir()['basedir'], '', (string) $file['file'] ), '/' ) );
		return true;
	}

	/**
	 * Families of the collection google-fonts.
	 *
	 * @return list<array<string, mixed>>|WP_Error
	 */
	private static function collection() {
		$collection = \WP_Font_Library::get_instance()->get_font_collection( self::COLLECTION );
		$data       = $collection ? $collection->get_data() : null;
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'leitvia_font_offline', __( 'The font library could not be loaded. Check that this site can reach wordpress.org, then try again.', 'leitvia-studio' ), array( 'status' => 502 ) );
		}
		return array_values( (array) ( $data['font_families'] ?? array() ) );
	}

	/**
	 * Data of an internal REST request, or its error with status.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function rest( \WP_REST_Request $request ) {
		$response = rest_do_request( $request );
		$error    = $response->as_error();
		if ( $error instanceof WP_Error ) {
			return $error;
		}
		return (array) $response->get_data();
	}

	/**
	 * A WP_Error with an HTTP status, the given one when it has none.
	 *
	 * @param WP_Error $error  Error.
	 * @param int      $status Status.
	 */
	private static function status( WP_Error $error, int $status ): WP_Error {
		$data = (array) $error->get_error_data();
		$error->add_data( $data + array( 'status' => $status ) );
		return $error;
	}

	/**
	 * Font families of a theme.json piece, as a list or under the origin theme.
	 *
	 * @param array<string, mixed> $data Theme.json data.
	 * @return list<array<string, mixed>>
	 */
	private static function font_families( array $data ): array {
		$families = (array) ( $data['settings']['typography']['fontFamilies'] ?? array() );
		return array_values( array_filter( (array) ( $families['theme'] ?? $families ), 'is_array' ) );
	}

	/**
	 * One font entry.
	 *
	 * @param string                     $slug   Slug.
	 * @param string                     $name   Name.
	 * @param string                     $family CSS font family.
	 * @param list<array<string, mixed>> $faces  Faces as theme.json writes them.
	 * @param string                     $source theme, library or bundled.
	 * @return array{slug: string, name: string, family: string, faces: list<array<string, mixed>>, source: string}
	 */
	private static function font( string $slug, string $name, string $family, array $faces, string $source ): array {
		return array(
			'slug'   => $slug,
			'name'   => $name,
			'family' => '' !== $family ? $family : $name,
			'faces'  => $faces,
			'source' => $source,
		);
	}

	/**
	 * CSS stack of a family that comes without one: the name and a generic family guessed from it.
	 *
	 * @param string $name Family name.
	 */
	private static function stack( string $name ): string {
		$lower = strtolower( $name );
		// shortcut: the generic family is guessed from the name; a bundled font with a misleading name falls back wrongly until it brings its own stack.
		$generic = str_contains( $lower, 'mono' ) ? 'monospace' : ( str_contains( $lower, 'serif' ) && ! str_contains( $lower, 'sans' ) ? 'serif' : 'sans-serif' );
		return '"' . $name . '", ' . $generic;
	}

	/**
	 * Address of a font file: file:./ of theme.json in the theme, else as it is.
	 *
	 * @param string $src Source.
	 */
	private static function url( string $src ): string {
		return str_starts_with( $src, 'file:./' ) ? get_theme_file_uri( substr( $src, 7 ) ) : $src;
	}
}
