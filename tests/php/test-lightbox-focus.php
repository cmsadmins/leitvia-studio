<?php
/**
 * Lightbox focus: the position "n / total" of the images of a gallery.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Blocks\Lightbox_Focus;

/**
 * The server counts the images with a lightbox of a gallery; the view module reads the label from the container.
 */
class Test_Lightbox_Focus extends WP_UnitTestCase {

	/**
	 * Gallery markup with `$n` images of core, each with its lightbox container.
	 *
	 * @param int $n Number of images with a lightbox.
	 */
	private static function gallery( int $n ): string {
		$html = '<figure class="wp-block-gallery">';
		for ( $i = 0; $i < $n; $i++ ) {
			$html .= '<figure class="wp-block-image"><div class="wp-lightbox-container"><img src="a' . $i . '.jpg" alt=""><button type="button"></button></div></figure>';
		}
		return $html . '</figure>';
	}

	/**
	 * The label reads "position / total"; each container of a gallery gets its own, a single image none.
	 */
	public function test_lightbox_counter_label(): void {
		$this->assertSame( '2 / 5', Lightbox_Focus::counter_label( 2, 5 ) );
		$html = Lightbox_Focus::number( self::gallery( 3 ) );
		$this->assertSame( 3, substr_count( $html, 'data-leitvia-counter' ) );
		foreach ( array( '1 / 3', '2 / 3', '3 / 3' ) as $label ) {
			$this->assertStringContainsString( 'data-leitvia-counter="' . $label . '"', $html );
		}
		$this->assertStringNotContainsString( 'data-leitvia-counter', Lightbox_Focus::number( self::gallery( 1 ) ) );
		$this->assertStringNotContainsString( 'data-leitvia-counter', Lightbox_Focus::number( '<figure class="wp-block-gallery"><img src="x.jpg" alt=""></figure>' ) );
	}

	/**
	 * Registering the module also hooks the numbering into galleries.
	 */
	public function test_gallery_filter_is_registered(): void {
		Lightbox_Focus::register_module();
		$this->assertSame( 20, has_filter( 'render_block_core/gallery', array( Lightbox_Focus::class, 'number' ) ) );
	}
}
