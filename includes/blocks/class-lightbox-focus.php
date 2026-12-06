<?php
/**
 * Lightbox focus: keeps the keyboard focus inside the lightbox of core images.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Core's lightbox ("Enlarge on click") traps Tab between its close, previous and next buttons. A single image hides
 * previous and next, and Tab from "Close" then left the modal dialog for the page behind it. The script module of
 * this class cycles over the buttons that are shown; it loads only on pages with a lightbox.
 *
 * The same module shows the caption of the open image and, in a gallery, its position as "n / total". The position is
 * counted here on the server (number()) and carried in data-leitvia-counter on the container of each image.
 */
final class Lightbox_Focus {

	public const MODULE = '@leitvia/lightbox-focus';

	/**
	 * Registers the script module. Runs on init.
	 */
	public static function register_module(): void {
		add_filter( 'render_block_core/gallery', array( self::class, 'number' ), 20 );
		$asset_file = dirname( LEITVIA_STUDIO_FILE ) . '/build/lightbox-focus/view.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;
		wp_register_script_module( self::MODULE, plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'build/lightbox-focus/view.js', $asset['dependencies'], $asset['version'] );
		wp_register_style( 'leitvia-lightbox-focus', plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'assets/lightbox-focus.css', array(), LEITVIA_STUDIO_VERSION );
		// With its path core can print it inside the document instead of a blocking link.
		wp_style_add_data( 'leitvia-lightbox-focus', 'path', dirname( LEITVIA_STUDIO_FILE ) . '/assets/lightbox-focus.css' );
	}

	/**
	 * Runs on render_block_core/image, after core added the lightbox (priority 15).
	 *
	 * @param string $content Rendered block HTML.
	 */
	public static function render( string $content ): string {
		if ( str_contains( $content, 'wp-lightbox-container' ) ) {
			wp_enqueue_script_module( self::MODULE );
			wp_enqueue_style( 'leitvia-lightbox-focus' );
		}
		return $content;
	}

	/**
	 * The position of an image in its gallery, "2 / 5".
	 *
	 * @param int $position Position, from 1.
	 * @param int $total    Number of images with a lightbox in the gallery.
	 */
	public static function counter_label( int $position, int $total ): string {
		/* translators: 1: position of the image in the gallery, 2: number of images in the gallery. */
		return sprintf( _x( '%1$d / %2$d', 'position of an image in a gallery', 'leitvia-studio' ), $position, $total );
	}

	/**
	 * Runs on render_block_core/gallery: puts data-leitvia-counter on the container of every image with a lightbox, as
	 * long as the gallery has more than one. Without a lightbox container, or with a single one, nothing changes.
	 *
	 * @param string $content Rendered block HTML.
	 */
	public static function number( string $content ): string {
		$total = substr_count( $content, 'wp-lightbox-container' );
		if ( $total < 2 ) {
			return $content;
		}
		$tags     = new \WP_HTML_Tag_Processor( $content );
		$position = 0;
		while ( $tags->next_tag( array( 'class_name' => 'wp-lightbox-container' ) ) ) {
			$tags->set_attribute( 'data-leitvia-counter', self::counter_label( ++$position, $total ) );
		}
		return $tags->get_updated_html();
	}
}
