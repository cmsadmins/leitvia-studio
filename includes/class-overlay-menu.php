<?php
/**
 * The menu of a navigation overlay follows the menu that opens it.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio;

defined( 'ABSPATH' ) || exit;

/**
 * A core/navigation with a custom overlay (attribute overlay, the template part navigation-overlay of the theme) renders
 * the part inside its own render, and core marks the menus of the part with _isWithinOverlayTemplatePart. Such a menu
 * without ref and without links of its own showed the fallback of core (often a list of all pages) on phones, while
 * the header menu had its ref: leitvia/update-navigation only writes the menu the header names. Here it gets the ref
 * of the menu that opens the overlay, so both show the same links; an opening menu without ref hands on its own links
 * instead, such as the text links of the app header (pattern hidden-page-app-header), also to a menu of the part with
 * a ref. A menu of the part with links of its own stays, and so does its ref under an opening menu with a ref.
 */
final class Overlay_Menu {

	/**
	 * Ref of the last core/navigation with an overlay whose render started, 0 for none.
	 *
	 * @var int
	 */
	private static int $ref = 0;

	/**
	 * Links (inner blocks) of that menu when it has no ref.
	 *
	 * @var array<int, mixed>
	 */
	private static array $links = array();

	/**
	 * Remembers the ref of a menu with an overlay and hands it to a menu of that overlay without one. Filter
	 * render_block_data: it runs for the opening menu before its render, which renders the overlay part.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return array<string, mixed>
	 */
	public static function inherit( $block ) {
		if ( 'core/navigation' !== ( $block['blockName'] ?? '' ) ) {
			return $block;
		}
		$attrs = (array) ( $block['attrs'] ?? array() );
		if ( ! empty( $attrs['_isWithinOverlayTemplatePart'] ) ) {
			// The links of the opening menu win over a ref of the part too: the part is shared by all headers, and the
			// site editor saves the ref of the site menu into it, so the app header showed the site menu on phones.
			if ( empty( $block['innerBlocks'] ) && self::$links ) {
				unset( $block['attrs']['ref'] );
				$block['innerBlocks']  = self::$links;
				$block['innerContent'] = array_fill( 0, count( self::$links ), null );
			} elseif ( empty( $attrs['ref'] ) && empty( $block['innerBlocks'] ) && self::$ref ) {
				$block['attrs']['ref'] = self::$ref;
			}
			return $block;
		}
		if ( ! empty( $attrs['overlay'] ) ) {
			self::$ref   = (int) ( $attrs['ref'] ?? 0 );
			self::$links = self::$ref ? array() : (array) ( $block['innerBlocks'] ?? array() );
		}
		return $block;
	}
}
