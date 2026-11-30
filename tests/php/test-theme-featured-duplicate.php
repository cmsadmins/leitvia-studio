<?php
/**
 * The featured image is left out on its own page when the content starts with the same image.
 *
 * @package LeitviaStudio
 */

/**
 * Filter featured_image_duplicate of functions.php.
 */
class Test_Theme_Featured_Duplicate extends WP_UnitTestCase {

	/**
	 * Activates the Leitvia theme and makes sure its filters are attached.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		if ( ! function_exists( 'Leitvia\featured_image_duplicate' ) ) {
			require_once get_theme_file_path( 'functions.php' );
		}
		if ( ! has_filter( 'render_block_core/post-featured-image', 'Leitvia\featured_image_duplicate' ) ) {
			add_filter( 'render_block_core/post-featured-image', 'Leitvia\featured_image_duplicate', 5, 3 );
		}
		if ( ! has_filter( 'render_block_data', 'Leitvia\post_template_enter' ) ) {
			add_filter( 'render_block_data', 'Leitvia\post_template_enter' );
			add_filter( 'render_block_core/post-template', 'Leitvia\post_template_leave' );
		}
	}

	/**
	 * A post whose featured image is an upload, with the content the callback builds from its ID.
	 *
	 * @param callable $content Returns the post content for the attachment ID.
	 * @return int[] Post and attachment ID.
	 */
	private function post( callable $content ): array {
		$post  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$image = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', $post );
		set_post_thumbnail( $post, $image );
		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => $content( $image ),
			)
		);
		return array( $post, $image );
	}

	/**
	 * Renders the featured image on the page of the post.
	 *
	 * @param int $post Post ID.
	 */
	private function render( int $post ): string {
		$this->go_to( get_permalink( $post ) );
		return do_blocks( '<!-- wp:post-featured-image {"aspectRatio":"16/9","align":"wide"} /-->' );
	}

	/**
	 * Content that starts with the same image (block or classic) hides the featured image; another image or text first
	 * keeps it.
	 */
	public function test_left_out_when_content_starts_with_the_same_image(): void {
		list( $block ) = $this->post( fn( $id ) => "<!-- wp:image {\"id\":$id} --><figure class=\"wp-block-image\"><img class=\"wp-image-$id\" src=\"x.png\" alt=\"\"/></figure><!-- /wp:image -->\n\n<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->" );
		$this->assertSame( '', $this->render( $block ) );

		list( $cover ) = $this->post( fn( $id ) => "<!-- wp:cover {\"url\":\"x.png\",\"id\":$id} --><div class=\"wp-block-cover\"></div><!-- /wp:cover -->" );
		$this->assertSame( '', $this->render( $cover ) );

		list( $classic ) = $this->post( fn( $id ) => "\n<p><a href=\"x.png\"><img class=\"alignnone size-full wp-image-$id\" src=\"x.png\" alt=\"\" /></a></p>\n<p>Old text</p>" );
		$this->assertSame( '', $this->render( $classic ) );

		list( $text ) = $this->post( fn( $id ) => "<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->\n\n<!-- wp:image {\"id\":$id} --><figure class=\"wp-block-image\"><img class=\"wp-image-$id\" src=\"x.png\" alt=\"\"/></figure><!-- /wp:image -->" );
		$this->assertStringContainsString( '<img', $this->render( $text ) );

		list( $other ) = $this->post( fn( $id ) => '<!-- wp:image {"id":' . ( $id + 1000 ) . '} --><figure class="wp-block-image"></figure><!-- /wp:image -->' );
		$this->assertStringContainsString( '<img', $this->render( $other ) );
	}

	/**
	 * A query loop on the page of the post keeps the card image.
	 */
	public function test_kept_in_query_loops(): void {
		list( $post ) = $this->post( fn( $id ) => "<!-- wp:image {\"id\":$id} --><figure class=\"wp-block-image\"></figure><!-- /wp:image -->" );
		$this->go_to( get_permalink( $post ) );
		$html = do_blocks( '<!-- wp:query {"queryId":3,"query":{"perPage":5,"postType":"page","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-featured-image /--><!-- /wp:post-template --></div><!-- /wp:query -->' );
		$this->assertStringContainsString( '<img', $html );
	}
}
