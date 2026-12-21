<?php
/**
 * The theme filter app_title(): the template page-app names a page without an h1 of its own.
 *
 * @package LeitviaStudio
 */

/**
 * Content of a page on page-app without an h1 gets the title as a visually hidden h1; content with one, other templates
 * and other posts stay as they render.
 */
class Test_Theme_App_Title extends WP_UnitTestCase {

	/**
	 * Parsed post-content block of the template.
	 */
	private const BLOCK = array(
		'blockName'    => 'core/post-content',
		'attrs'        => array(),
		'innerBlocks'  => array(),
		'innerHTML'    => '',
		'innerContent' => array(),
	);

	/**
	 * Activates the Leitvia theme and its filter.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		if ( ! function_exists( 'Leitvia\app_title' ) ) {
			require_once get_theme_file_path( 'functions.php' );
		}
	}

	/**
	 * Page on page-app, queried, and the post-content block of its template.
	 *
	 * @param string $template Page template slug.
	 * @return array{0: int, 1: WP_Block}
	 */
	private function page( string $template ): array {
		$id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Account',
			)
		);
		update_post_meta( $id, '_wp_page_template', $template );
		$this->go_to( get_permalink( $id ) );
		return array( $id, new WP_Block( self::BLOCK, array( 'postId' => $id ) ) );
	}

	/**
	 * Without an h1 in the rendered content (a form of a shortcode) the title comes first, visually hidden.
	 */
	public function test_content_without_h1_gets_the_title(): void {
		[ , $block ] = $this->page( 'page-app' );
		$html        = Leitvia\app_title( '<div class="entry-content"><form></form></div>', array(), $block );
		$this->assertStringStartsWith( '<h1 class="wp-block-post-title screen-reader-text">Account</h1><div', $html );
	}

	/**
	 * An h1 of the plugin, another template and another post leave the content alone.
	 */
	public function test_h1_template_and_other_posts_stay(): void {
		[ $id, $block ] = $this->page( 'page-app' );
		$content        = '<div class="entry-content"><h1 class="app">Dashboard</h1></div>';
		$this->assertSame( $content, Leitvia\app_title( $content, array(), $block ) );
		$other = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_post_meta( $other, '_wp_page_template', 'page-app' );
		$this->assertSame( '<p>x</p>', Leitvia\app_title( '<p>x</p>', array(), new WP_Block( self::BLOCK, array( 'postId' => $other ) ) ) );
		update_post_meta( $id, '_wp_page_template', 'page-landing' );
		$this->assertSame( '<p>x</p>', Leitvia\app_title( '<p>x</p>', array(), $block ) );
	}
}
