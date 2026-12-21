<?php
/**
 * Inline code in the excerpts WordPress cuts from the content.
 *
 * @package LeitviaStudio
 */

/**
 * Blocks\Excerpt_Code with core/post-excerpt in a query loop, then wptexturize as on a template.
 */
class Test_Excerpt_Code extends WP_UnitTestCase {

	/**
	 * Renders a query loop with the excerpt of the newest post, set as a template is.
	 */
	private static function loop(): string {
		return wptexturize( do_blocks( '<!-- wp:query {"queryId":1,"query":{"perPage":1,"postType":"post","inherit":false}} --><!-- wp:post-template --><!-- wp:post-excerpt /--><!-- /wp:post-template --><!-- /wp:query -->' ) );
	}

	/**
	 * A cut excerpt keeps --json and straight quotes of code as written, text outside code is set as before; the
	 * content of the post and a written excerpt stay as they are.
	 */
	public function test_cut_excerpt_keeps_code(): void {
		$content = "<!-- wp:paragraph -->\n<p>Run <code>status --json</code> or <code>say \"hi\"</code> -- done.</p>\n<!-- /wp:paragraph -->";
		$id      = self::factory()->post->create(
			array(
				'post_content' => $content,
				'post_excerpt' => '',
			)
		);
		$html    = self::loop();
		$this->assertStringContainsString( 'Run status &#45;&#45;json or say &#34;hi&#34; &#8212; done.', $html );
		$this->assertStringContainsString( '<code>status --json</code>', apply_filters( 'the_content', $content ), 'the content stays as it is' );

		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => 'Written -- text',
			)
		);
		$this->assertStringContainsString( 'Written &#8212; text', self::loop() );

		// A written excerpt with code, cut by the block to its excerptLength, keeps --json; get_the_excerpt outside the
		// block gives it as stored.
		$written = 'Use <code>status --json</code> -- fast.';
		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => $written,
			)
		);
		$this->assertStringContainsString( 'Use status &#45;&#45;json &#8212; fast.', self::loop() );
		$this->assertSame( $written, get_the_excerpt( $id ) );
	}
}
