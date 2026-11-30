<?php
/**
 * Motion of the whole site beside the block effects: the reading progress of reading templates and the page transition.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Two site settings, both off by default and both CSS only. reading_progress draws a thin line in the accent colour
 * at the lower edge of the fixed header of a post or an article page (template page-article), which grows as the page
 * scrolls (assets/reading-progress.css, animation-timeline: scroll()). page_transition fades the content of one page of
 * the site out and that of the next in, one after the other in about 250 ms, while header and footer stand still (assets/page-transition.css,
 *
 * @view-transition). With the site setting motion off neither loads; reduced motion and the switch Motion off of the
 * accessibility bar stop both in the stylesheet, and browsers without the feature show the page as before.
 */
final class Site_Motion {

	/**
	 * Loads the stylesheets of the settings that are on. Runs on wp_enqueue_scripts.
	 */
	public static function enqueue(): void {
		if ( 'off' === Animation::site() ) {
			return;
		}
		$post    = get_queried_object();
		$reading = is_singular( 'post' ) || ( is_page() && $post instanceof \WP_Post && \LeitviaStudio\News\Schema::is_article_page( $post ) );
		foreach ( array(
			'reading-progress' => leitvia_studio_setting( 'reading_progress' ) && $reading,
			'page-transition'  => (bool) leitvia_studio_setting( 'page_transition' ),
		) as $name => $on ) {
			if ( $on ) {
				wp_enqueue_style( 'leitvia-studio-' . $name, plugins_url( 'assets/' . $name . '.css', LEITVIA_STUDIO_FILE ), array(), LEITVIA_STUDIO_VERSION );
				wp_style_add_data( 'leitvia-studio-' . $name, 'path', dirname( LEITVIA_STUDIO_FILE ) . '/assets/' . $name . '.css' );
			}
		}
	}
}
