<?php
/**
 * Font abilities: list the fonts of the site and install one from the font library.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway\Abilities;

use LeitviaStudio\Gateway\Abilities;
use LeitviaStudio\Tokens\Fonts as Library;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities leitvia/list-fonts and leitvia/install-font on Tokens\Fonts. leitvia/set-variation sets a listed font for
 * headings (heading) or text (body). A font comes only through the font library of WordPress, never from a CDN link:
 * the site downloads the files once and serves them itself.
 */
final class Fonts {

	/**
	 * Registers the abilities. Runs on leitvia_studio_init.
	 */
	public static function register(): void {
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
					'description'         => __( 'Adds a family of the collection google-fonts (slug from leitvia/list-fonts with search) to the font library of the site: regular, semibold, bold and italic where the family has them. The site downloads the files and serves them itself, so visitors never contact Google. A family the site has already comes back as it is. Then set it with heading or body of leitvia/set-variation. Needs a user who may change the design of the site.', 'leitvia-studio' ),
					'input_schema'        => array(
						'type'                 => 'object',
						'properties'           => array(
							'slug' => array(
								'type'        => 'string',
								'pattern'     => '^[a-z0-9-]+$',
								'maxLength'   => 100,
								'description' => __( 'Slug of the family in the collection google-fonts.', 'leitvia-studio' ),
							),
						),
						'required'             => array( 'slug' ),
						'additionalProperties' => false,
					),
					'output_schema'       => array(
						'type'       => 'object',
						'required'   => array( 'slug', 'name', 'family', 'source' ),
						'properties' => array(
							'slug'   => $string,
							'name'   => $string,
							'family' => $string,
							'source' => $string,
						),
					),
					'permission_callback' => static fn(): bool => Abilities::can_use() && current_user_can( 'edit_theme_options' ),
					'execute_callback'    => static fn( $input = null ) => Abilities::run( 'leitvia/install-font', array( self::class, 'install_font' ), is_array( $input ) ? $input : array() ),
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
		return is_wp_error( $font ) ? $font : array_intersect_key( $font, array_flip( array( 'slug', 'name', 'family', 'source' ) ) );
	}
}
