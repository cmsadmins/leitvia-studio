<?php
/**
 * Video loop: a muted loop with a hidden pause button, the native controls stay until the script module runs.
 *
 * @package LeitviaStudio
 */

/**
 * Only videos in the style Loop change.
 */
class Test_Video_Loop extends WP_UnitTestCase {

	/**
	 * The loop video is muted, loops, plays inline, keeps its controls, never autoplays and gets the hidden button.
	 */
	public function test_loop_video_gets_attributes_and_button(): void {
		$html = do_blocks( '<!-- wp:video {"className":"is-style-loop"} --><figure class="wp-block-video is-style-loop"><video autoplay controls src="a.mp4"></video></figure><!-- /wp:video -->' );
		$this->assertMatchesRegularExpression( '#<video[^>]*\bmuted\b#', $html );
		$this->assertMatchesRegularExpression( '#<video[^>]*\bloop\b#', $html );
		$this->assertMatchesRegularExpression( '#<video[^>]*\bplaysinline\b#', $html );
		$this->assertMatchesRegularExpression( '#<video[^>]*\bcontrols\b#', $html );
		$this->assertDoesNotMatchRegularExpression( '#<video[^>]*\bautoplay\b#', $html );
		$this->assertStringContainsString( '</video><button type="button" class="leitvia-video-loop__toggle" data-pause="Pause video" data-play="Play video" hidden>Play video</button>', $html );
	}

	/**
	 * A video without the style stays as it is.
	 */
	public function test_other_video_unchanged(): void {
		$html = do_blocks( '<!-- wp:video --><figure class="wp-block-video"><video controls src="a.mp4"></video></figure><!-- /wp:video -->' );
		$this->assertStringNotContainsString( 'leitvia-video-loop', $html );
		$this->assertStringNotContainsString( 'muted', $html );
	}
}
