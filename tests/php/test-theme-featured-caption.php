<?php
/**
 * The featured image of the post a page shows carries the caption of its image.
 *
 * @package LeitviaStudio
 */

/**
 * Filter featured_image_caption of functions.php.
 */
class Test_Theme_Featured_Caption extends WP_UnitTestCase {

	/**
	 * Activates the Leitvia theme and makes sure its filter is attached.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		if ( ! function_exists( 'Leitvia\featured_image_caption' ) ) {
			require_once get_theme_file_path( 'functions.php' );
		}
		if ( ! has_filter( 'render_block_core/post-featured-image', 'Leitvia\featured_image_caption' ) ) {
			add_filter( 'render_block_core/post-featured-image', 'Leitvia\featured_image_caption', 10, 3 );
		}
		if ( ! has_filter( 'render_block_data', 'Leitvia\post_template_enter' ) ) {
			add_filter( 'render_block_data', 'Leitvia\post_template_enter' );
			add_filter( 'render_block_core/post-template', 'Leitvia\post_template_leave' );
		}
	}

	/**
	 * A post with a featured image whose caption is given.
	 *
	 * @param string $caption Caption of the image in the media library.
	 */
	private function post( string $caption ): int {
		$post  = self::factory()->post->create( array( 'post_title' => 'Exhibition' ) );
		$image = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', $post );
		wp_update_post(
			array(
				'ID'           => $image,
				'post_excerpt' => $caption,
			)
		);
		set_post_thumbnail( $post, $image );
		return $post;
	}

	/**
	 * On the page of the post the figure ends with the caption, links of the caption kept; without a caption it stays
	 * as core renders it.
	 */
	public function test_caption_on_the_page_of_the_post(): void {
		$post = $this->post( 'Photo: <a href="https://example.com/">A. Painter</a>' );
		$this->go_to( get_permalink( $post ) );
		$html = do_blocks( '<!-- wp:post-featured-image {"aspectRatio":"16/9","align":"wide","className":"leitvia-post-image"} /-->' );
		$this->assertMatchesRegularExpression( '#<img[^>]*>.*<figcaption class="wp-element-caption">Photo: <a href="https://example.com/">A. Painter</a></figcaption></figure>$#s', trim( $html ) );

		$plain = $this->post( '' );
		$this->go_to( get_permalink( $plain ) );
		$this->assertStringNotContainsString( '<figcaption', do_blocks( '<!-- wp:post-featured-image /-->' ) );
	}

	/**
	 * Cards of a query loop show the image without the caption, also on the page of a post they list.
	 */
	public function test_no_caption_in_query_loops(): void {
		$post = $this->post( 'Photo: A. Painter' );
		$this->go_to( get_permalink( $post ) );
		$html = do_blocks( '<!-- wp:query {"queryId":3,"query":{"perPage":1,"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-featured-image /--><!-- /wp:post-template --></div><!-- /wp:query -->' );
		$this->assertStringContainsString( '<img', $html );
		$this->assertStringNotContainsString( '<figcaption', $html );
	}
}
