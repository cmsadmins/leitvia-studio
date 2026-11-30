<?php
/**
 * Motion of the whole site: the reading progress loads on posts and article pages only, the page transition on every
 * page, both only while their setting is on and the site setting motion is not off; set-motion switches them.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Blocks\Site_Motion;

/**
 * Settings reading_progress and page_transition.
 */
class Test_Site_Motion extends WP_UnitTestCase {

	/**
	 * Visits a URL and runs the enqueue of Site_Motion with an empty queue.
	 *
	 * @param string $url Address.
	 */
	private function visit( string $url ): void {
		wp_dequeue_style( 'leitvia-studio-reading-progress' );
		wp_dequeue_style( 'leitvia-studio-page-transition' );
		$this->go_to( $url );
		Site_Motion::enqueue();
	}

	/**
	 * Off by default; the reading progress loads on a post and an article page, not on a plain page; the page
	 * transition loads everywhere; motion off stops both.
	 */
	public function test_settings_load_their_styles(): void {
		$post    = get_permalink( self::factory()->post->create() );
		$page    = get_permalink( self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$article = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_post_meta( $article, '_wp_page_template', 'page-article' );
		$this->visit( $post );
		$this->assertFalse( wp_style_is( 'leitvia-studio-reading-progress' ), 'off by default' );
		$this->assertFalse( wp_style_is( 'leitvia-studio-page-transition' ), 'off by default' );

		update_option(
			'leitvia_studio_settings',
			array(
				'reading_progress' => true,
				'page_transition'  => true,
			)
		);
		$this->visit( $post );
		$this->assertTrue( wp_style_is( 'leitvia-studio-reading-progress' ) );
		$this->assertTrue( wp_style_is( 'leitvia-studio-page-transition' ) );
		$this->visit( $page );
		$this->assertFalse( wp_style_is( 'leitvia-studio-reading-progress' ), 'no reading template' );
		$this->assertTrue( wp_style_is( 'leitvia-studio-page-transition' ) );
		$this->visit( get_permalink( $article ) );
		$this->assertTrue( wp_style_is( 'leitvia-studio-reading-progress' ), 'article page' );

		update_option(
			'leitvia_studio_settings',
			array(
				'reading_progress' => true,
				'page_transition'  => true,
				'motion'           => 'off',
			)
		);
		$this->visit( $post );
		$this->assertFalse( wp_style_is( 'leitvia-studio-reading-progress' ) );
		$this->assertFalse( wp_style_is( 'leitvia-studio-page-transition' ) );
		$this->assertFileExists( dirname( LEITVIA_STUDIO_FILE ) . '/assets/reading-progress.css' );
		$this->assertFileExists( dirname( LEITVIA_STUDIO_FILE ) . '/assets/page-transition.css' );
	}
}
