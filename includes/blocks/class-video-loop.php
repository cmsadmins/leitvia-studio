<?php
/**
 * Video loop: core/video in the style Loop plays muted in a loop, with a pause button (WCAG 2.2.2).
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * The video gets muted, loop and playsinline and a hidden button. The script module @leitvia/video-loop loads only on
 * pages with such a video: without reduced motion it hides the native controls, shows the button and starts the
 * video; with reduced motion the button shows "Play video" and nothing moves until the visitor asks for it. Without
 * scripting the video keeps its controls and does not start by itself.
 */
final class Video_Loop {

	public const MODULE = '@leitvia/video-loop';

	/**
	 * Registers the block style and the script module. Runs on init.
	 */
	public static function register_module(): void {
		register_block_style(
			'core/video',
			array(
				'name'  => 'loop',
				'label' => __( 'Loop with pause button', 'leitvia-studio' ),
			)
		);
		$asset_file = dirname( LEITVIA_STUDIO_FILE ) . '/build/video-loop/view.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;
		wp_register_script_module( self::MODULE, plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'build/video-loop/view.js', $asset['dependencies'], $asset['version'] );
		wp_register_style( 'leitvia-video-loop', plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'assets/video-loop.css', array(), LEITVIA_STUDIO_VERSION );
		wp_style_add_data( 'leitvia-video-loop', 'path', dirname( LEITVIA_STUDIO_FILE ) . '/assets/video-loop.css' );
	}

	/**
	 * Runs on render_block_core/video.
	 *
	 * @param string $content Rendered block HTML.
	 */
	public static function render( string $content ): string {
		$tags = new \WP_HTML_Tag_Processor( $content );
		if ( is_admin() || ! $tags->next_tag( array( 'tag_name' => 'figure' ) ) || ! $tags->has_class( 'is-style-loop' ) || ! $tags->next_tag( array( 'tag_name' => 'video' ) ) ) {
			return $content;
		}
		$tags->set_attribute( 'muted', true );
		$tags->set_attribute( 'loop', true );
		$tags->set_attribute( 'playsinline', true );
		$tags->set_attribute( 'controls', true );
		$tags->remove_attribute( 'autoplay' );
		wp_enqueue_script_module( self::MODULE );
		wp_enqueue_style( 'leitvia-video-loop' );
		$button = sprintf(
			'<button type="button" class="leitvia-video-loop__toggle" data-pause="%1$s" data-play="%2$s" hidden>%2$s</button>',
			esc_attr__( 'Pause video', 'leitvia-studio' ),
			esc_attr__( 'Play video', 'leitvia-studio' )
		);
		return (string) preg_replace( '#</video>#', '</video>' . $button, $tags->get_updated_html(), 1 );
	}
}
