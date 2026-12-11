<?php
/**
 * The look of a site as one piece of theme.json: style, colors, typography, fonts and an own accent color.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Tokens;

use LeitviaStudio\Gateway\Abilities\Setup;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Used by set-variation, the setup wizard draft and its live preview, so all three give the same result.
 */
final class Look {

	/**
	 * Lowest contrast of text on the accent color (WCAG 2.2 AA, normal text).
	 */
	private const MIN_RATIO = 4.5;

	/**
	 * Variations of the contract by kind, with what a picker needs to show them.
	 *
	 * @return array{styles: list<array<string, mixed>>, colors: list<array<string, mixed>>, typography: list<array<string, mixed>>}
	 */
	public static function choices(): array {
		$out = array(
			'styles'     => array(),
			'colors'     => array(),
			'typography' => array(),
		);
		foreach ( leitvia_studio_contract()->variations() as $variation ) {
			$slug    = (string) ( $variation['slug'] ?? '' );
			$title   = (string) ( $variation['title'] ?? $slug );
			$data    = self::variation( $slug ) ?? array();
			$palette = array_column( self::palette( $data ), 'color', 'slug' );
			switch ( $variation['kind'] ?? 'full' ) {
				case 'full':
					$out['styles'][] = array(
						'slug'     => $slug,
						'title'    => $title,
						'scheme'   => (string) ( $variation['scheme'] ?? '' ),
						'swatches' => array_values( array_filter( array( $palette['surface'] ?? '', $palette['ink'] ?? '', $palette['accent'] ?? '' ) ) ),
					);
					break;
				case 'colors':
					$out['colors'][] = array(
						'slug'   => $slug,
						'title'  => $title,
						'accent' => (string) ( $palette['accent'] ?? '' ),
					);
					break;
				case 'typography':
					$families            = (array) ( $data['settings']['typography']['fontFamilies'] ?? array() );
					$fonts               = array_column( (array) ( $families['theme'] ?? $families ), 'fontFamily', 'slug' );
					$out['typography'][] = array(
						'slug'    => $slug,
						'title'   => $title,
						'heading' => self::first_family( (string) ( $fonts['heading'] ?? '' ) ),
						'body'    => self::first_family( (string) ( $fonts['body'] ?? '' ) ),
					);
					break;
			}
		}
		return $out;
	}

	/**
	 * Theme.json piece of a look: the full variation, over it colors and typography, over that the fonts for headings
	 * and text (slugs of Fonts::all()) and the accent color.
	 *
	 * @param array{variation?: string, colors?: string, typography?: string, heading?: string, body?: string, accent_font?: string, accent?: string} $look Look.
	 * @return array{settings?: array<string, mixed>, styles?: array<string, mixed>}|WP_Error
	 */
	public static function theme_json( array $look ) {
		$data  = array();
		$kinds = array_column( leitvia_studio_contract()->variations(), 'kind', 'slug' );
		foreach ( array( 'variation', 'colors', 'typography' ) as $key ) {
			$slug = (string) ( $look[ $key ] ?? '' );
			if ( '' === $slug ) {
				continue;
			}
			$part = self::variation( $slug );
			if ( null === $part ) {
				/* translators: %s: slug of a style variation. */
				return new WP_Error( 'leitvia_look_unknown', sprintf( __( 'The contract has no style variation "%s".', 'leitvia-studio' ), $slug ), array( 'field' => $key ) );
			}
			if ( 'variation' !== $key && ( $kinds[ $slug ] ?? 'full' ) !== $key ) {
				/* translators: %s: slug of a style variation. */
				return new WP_Error( 'leitvia_look_kind', sprintf( __( 'The style variation "%s" does not fit here: colors takes a colors variation, typography a typography variation.', 'leitvia-studio' ), $slug ), array( 'field' => $key ) );
			}
			$data = Setup::merge( $data, $part );
		}
		$fonts = Fonts::chosen( $look );
		if ( is_wp_error( $fonts ) ) {
			return $fonts;
		}
		$data   = $fonts ? Fonts::apply( $data, $fonts ) : $data;
		$accent = strtolower( (string) ( $look['accent'] ?? '' ) );
		if ( '' === $accent ) {
			return $data;
		}
		$palette = self::palette( $data );
		if ( ! $palette ) {
			return new WP_Error( 'leitvia_look_no_palette', __( 'An accent color needs a style or colors variation, so there is a palette to put it in.', 'leitvia-studio' ) );
		}
		$ink = array_column( $palette, 'color', 'slug' )['ink'] ?? '#111111';
		$on  = self::on_accent( $accent, (string) $ink );
		if ( is_wp_error( $on ) ) {
			return $on;
		}
		$palette = array_values( array_filter( $palette, static fn( $p ): bool => ! in_array( $p['slug'] ?? '', array( 'accent', 'on-accent' ), true ) ) );
		$new     = array_merge(
			$palette,
			array(
				array(
					'slug'  => 'accent',
					'name'  => 'Accent',
					'color' => $accent,
				),
				array(
					'slug'  => 'on-accent',
					'name'  => 'On accent',
					'color' => $on,
				),
			)
		);
		if ( isset( $data['settings']['color']['palette']['theme'] ) ) {
			$data['settings']['color']['palette']['theme'] = $new;
		} else {
			$data['settings']['color']['palette'] = $new;
		}
		return $data;
	}

	/**
	 * Palette presets of a piece, as theme.json keeps them (a list) or as the resolver returns them (under theme).
	 *
	 * @param array<string, mixed> $data Theme.json piece.
	 * @return list<array<string, mixed>>
	 */
	public static function palette( array $data ): array {
		$palette = (array) ( $data['settings']['color']['palette'] ?? array() );
		return array_values( (array) ( $palette['theme'] ?? $palette ) );
	}

	/**
	 * Text color on an accent color: white or ink, whichever has the higher contrast, at least 4.5:1.
	 *
	 * @param string $hex Accent color, #rrggbb in either case.
	 * @param string $ink Ink color of the palette.
	 * @return string|WP_Error
	 */
	public static function on_accent( string $hex, string $ink = '#111111' ) {
		$hex = strtolower( $hex );
		if ( ! preg_match( '/^#[0-9a-f]{6}$/D', $hex ) ) {
			/* translators: %s: value given as accent color */
			return new WP_Error( 'leitvia_accent_format', sprintf( __( '%s is no color. Give the accent color as #rrggbb, for example #2f6b55.', 'leitvia-studio' ), $hex ) );
		}
		$ratios = array();
		foreach ( array( '#ffffff', $ink ) as $text ) {
			$ratio = Contrast::ratio( $text, $hex );
			if ( is_wp_error( $ratio ) ) {
				return $ratio;
			}
			$ratios[ $text ] = $ratio;
		}
		arsort( $ratios );
		if ( reset( $ratios ) < self::MIN_RATIO ) {
			/* translators: %s: color */
			return new WP_Error( 'leitvia_accent_contrast', sprintf( __( 'The accent color %s is too light or too weak for readable text on it. Pick a stronger or darker color, or a much lighter one.', 'leitvia-studio' ), $hex ) );
		}
		return (string) key( $ratios );
	}

	/**
	 * The first contrast error an accent color causes in a palette, with the nearest tone of it that has none (towards
	 * ink; '' when there is none). Null for a readable accent.
	 *
	 * @param list<array<string, mixed>> $palette Palette with accent and on-accent.
	 * @return array{message: string, color: string}|null
	 */
	public static function weak_accent( array $palette ): ?array {
		[ $full, $pairs ] = Contrast::with_optional( $palette, leitvia_studio_contract() );
		$pairs            = array_values( array_filter( $pairs, static fn( array $pair ): bool => (bool) array_intersect( array( 'accent', 'on-accent' ), array( $pair['fg'], $pair['bg'] ) ) ) );
		$colors           = array_column( $full, 'color', 'slug' );
		$errors           = static fn( array $colors ): array => array_values(
			array_filter(
				Contrast::findings(
					array_map(
						static fn( string $slug, string $color ): array => array(
							'slug'  => $slug,
							'color' => $color,
						),
						array_keys( $colors ),
						array_values( $colors )
					),
					$pairs
				),
				static fn( array $finding ): bool => 'error' === $finding['severity']
			)
		);
		$found            = $errors( $colors );
		if ( ! $found ) {
			return null;
		}
		$ink  = strtolower( (string) ( $colors['ink'] ?? '#111111' ) );
		$mix  = preg_match( '/^#[0-9a-f]{6}$/D', $ink ) ? sscanf( $ink, '#%2x%2x%2x' ) : array( 17, 17, 17 );
		$from = (array) sscanf( (string) $colors['accent'], '#%2x%2x%2x' );
		for ( $step = 1; $step < 20; $step++ ) {
			$tone = vsprintf( '#%02x%02x%02x', array_map( static fn( $a, $b ): int => (int) round( $a + ( $b - $a ) * $step / 20 ), $from, (array) $mix ) );
			$on   = self::on_accent( $tone, $ink );
			if ( is_string( $on ) && ! $errors(
				array(
					'accent'    => $tone,
					'on-accent' => $on,
				) + $colors
			) ) {
				break;
			}
			$tone = '';
		}
		return array(
			'message' => (string) $found[0]['message'],
			'color'   => $tone,
		);
	}

	/**
	 * Settings and styles of a variation file of the active theme.
	 *
	 * @param string $slug Slug.
	 * @return array<string, mixed>|null
	 */
	public static function variation( string $slug ): ?array {
		$known = false;
		foreach ( leitvia_studio_contract()->variations() as $variation ) {
			$known = $known || ( $variation['slug'] ?? null ) === $slug;
		}
		foreach ( $known ? \WP_Theme_JSON_Resolver::get_style_variations() : array() as $variation ) {
			if ( ( $variation['slug'] ?? sanitize_title( (string) ( $variation['title'] ?? '' ) ) ) === $slug ) {
				return array_intersect_key( $variation, array_flip( array( 'settings', 'styles' ) ) );
			}
		}
		return null;
	}

	/**
	 * First family of a CSS font stack without quotes.
	 *
	 * @param string $stack Font stack.
	 */
	private static function first_family( string $stack ): string {
		return trim( explode( ',', $stack )[0], " \"'" );
	}
}
