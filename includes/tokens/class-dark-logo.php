<?php
/**
 * Logo for a dark surface: the site logo block shows the light version while the active token set has a dark ground.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Tokens;

defined( 'ABSPATH' ) || exit;

/**
 * A site with a dark and a light version of its logo keeps the dark one as site logo and names the light one in the
 * setting logo_dark. While the surface of the active token set (or of the set in preview) is dark, core/site-logo
 * renders the light one; on a light surface nothing changes. Only the rendered block swaps: the option site_logo, the
 * editor and the logo of structured data (Organization, News) keep the site logo.
 *
 * An image block (core/image) swaps the same way: one that shows the site logo takes logo_dark, and the filter
 * leitvia_studio_dark_image names a light version for any other image, such as a stacked logo in the footer.
 */
final class Dark_Logo {

	/**
	 * Relative luminance below which white text has more contrast than black (both reach 4.58:1 there).
	 */
	public const DARK = 0.179;

	/**
	 * Swaps the logo for the one site logo block being rendered. Filter render_block_data.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return array<string, mixed>
	 */
	public static function before( array $block ): array {
		if ( 'core/site-logo' === ( $block['blockName'] ?? '' ) && self::logo() ) {
			add_filter( 'theme_mod_custom_logo', array( self::class, 'logo' ), 20 );
		}
		return $block;
	}

	/**
	 * Ends the swap after the block. Filter render_block_core/site-logo.
	 *
	 * @param string $html Block markup.
	 */
	public static function after( string $html ): string {
		remove_filter( 'theme_mod_custom_logo', array( self::class, 'logo' ), 20 );
		return $html;
	}

	/**
	 * Shows the light version of an image block while the surface is dark: the image of logo_dark for the site logo,
	 * or the image the filter leitvia_studio_dark_image names. Source, size set and class of the img change; alt text,
	 * link and width stay. Filter render_block_core/image.
	 *
	 * @param string               $html  Block markup.
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function image( string $html, array $block ): string {
		$id = absint( $block['attrs']['id'] ?? 0 );
		if ( ! $id || ! self::dark_surface() ) {
			return $html;
		}
		$dark = (int) get_option( 'site_logo' ) === $id ? (int) leitvia_studio_setting( 'logo_dark' ) : 0;
		/**
		 * Filters the light version of an image for a dark surface.
		 *
		 * @param int $dark Attachment ID of the light version, 0 for none.
		 * @param int $id   Attachment ID of the image of the block.
		 */
		$dark = absint( apply_filters( 'leitvia_studio_dark_image', $dark, $id ) );
		if ( ! $dark || $dark === $id || ! wp_attachment_is_image( $dark ) ) {
			return $html;
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		if ( ! $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
			return $html;
		}
		$tags->set_attribute( 'src', (string) wp_get_attachment_image_url( $dark, (string) ( $block['attrs']['sizeSlug'] ?? 'full' ) ) );
		$tags->remove_attribute( 'srcset' );
		$tags->remove_attribute( 'sizes' );
		$tags->remove_class( 'wp-image-' . $id );
		$tags->add_class( 'wp-image-' . $dark );
		return $tags->get_updated_html();
	}

	/**
	 * The image of logo_dark while the surface is dark, else 0. As filter of theme_mod_custom_logo it keeps the given
	 * logo when there is nothing to swap.
	 *
	 * @param mixed $logo Logo the theme mod holds.
	 * @return mixed
	 */
	public static function logo( $logo = 0 ) {
		$dark = (int) leitvia_studio_setting( 'logo_dark' );
		return $dark && wp_attachment_is_image( $dark ) && self::dark_surface() ? $dark : $logo;
	}

	/**
	 * Whether the color surface of the active palette is dark (luminance below DARK).
	 */
	public static function dark_surface(): bool {
		$surface   = (string) ( Dtcg::effective( wp_get_global_settings(), 'color', 'palette' )['surface']['color'] ?? '' );
		$luminance = '' === $surface ? null : Contrast::luminance( $surface );
		return is_float( $luminance ) && $luminance < self::DARK;
	}
}
