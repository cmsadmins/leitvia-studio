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

	/**
	 * A cover with a video background.
	 *
	 * @param string $src   Address of the video.
	 * @param string $inner Saved inner blocks.
	 */
	private static function cover( string $src, string $inner = '' ): string {
		return '<!-- wp:cover {"url":"' . $src . '","backgroundType":"video","dimRatio":50} --><div class="wp-block-cover"><video class="wp-block-cover__video-background intrinsic-ignore" autoplay muted loop playsinline src="' . $src . '" data-object-fit="cover"></video><span aria-hidden="true" class="wp-block-cover__background has-background-dim"></span><div class="wp-block-cover__inner-container">' . $inner . '</div></div><!-- /wp:cover -->';
	}

	/**
	 * The background video of a cover never starts without the module and has the button right after it, before the
	 * content of the cover in the focus order.
	 */
	public function test_cover_video_gets_the_button(): void {
		$html = do_blocks( self::cover( home_url( '/a.mp4' ) ) );
		$this->assertMatchesRegularExpression( '#</video><button type="button" class="leitvia-video-loop__toggle" data-pause="Pause video" data-play="Play video" hidden>Play video</button><span#', $html );
		$this->assertDoesNotMatchRegularExpression( '#<video[^>]*\bautoplay\b#', $html );
		$this->assertMatchesRegularExpression( '#<video[^>]*\bmuted\b#', $html );
		$this->assertContains( '@leitvia/video-loop', wp_script_modules()->get_queue() );
	}

	/**
	 * One button per cover: a cover with an image or color around one with a video gets none of its own.
	 */
	public function test_nested_cover_gets_one_button(): void {
		$outer = '<!-- wp:cover {"dimRatio":100} --><div class="wp-block-cover"><span aria-hidden="true" class="wp-block-cover__background has-background-dim-100 has-background-dim"></span><div class="wp-block-cover__inner-container">%s</div></div><!-- /wp:cover -->';
		$this->assertSame( 1, substr_count( do_blocks( sprintf( $outer, self::cover( home_url( '/a.mp4' ) ) ) ), '<button' ) );
		$this->assertSame( 2, substr_count( do_blocks( self::cover( home_url( '/a.mp4' ), self::cover( home_url( '/b.mp4' ) ) ) ), '<button' ) );
		$this->assertStringNotContainsString( '<button', do_blocks( sprintf( $outer, '' ) ) );
	}
}
