<?php
/**
 * Site logo of the theme: a wordmark at the width of a mark is sized by its height, and the site title steps back
 * beside a logo when it carries the block style Only without a logo.
 *
 * @package LeitviaStudio
 */

/**
 * Filters logo_by_height and site_title_without_logo of inc/blocks/site-logo.php.
 */
class Test_Theme_Site_Logo extends WP_UnitTestCase {

	/**
	 * Activates the Leitvia theme and loads its functions.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		if ( ! function_exists( 'Leitvia\logo_by_height' ) ) {
			require_once get_theme_file_path( 'functions.php' );
		}
	}

	/**
	 * Sets a logo of the given size as the custom logo.
	 *
	 * @param int $width  Width in pixels.
	 * @param int $height Height in pixels.
	 */
	private function logo( int $width, int $height ): void {
		$id = self::factory()->attachment->create( array( 'post_mime_type' => 'image/png' ) );
		// Core takes an attachment without a file for no image (wp_attachment_is_image(), has_custom_logo()).
		update_attached_file( $id, 'logo.png' );
		wp_update_attachment_metadata(
			$id,
			array(
				'width'  => $width,
				'height' => $height,
				'file'   => 'logo.png',
			)
		);
		set_theme_mod( 'custom_logo', $id );
	}

	/**
	 * Width the filter gives a site logo block of the given width.
	 *
	 * @param int $width Width of the block.
	 */
	private static function width( int $width ): int {
		return Leitvia\logo_by_height(
			array(
				'blockName' => 'core/site-logo',
				'attrs'     => array( 'width' => $width ),
			)
		)['attrs']['width'];
	}

	/**
	 * A wide logo at the width of a mark takes it as its height, at most six times as wide; a square logo and a width
	 * somebody chose stay.
	 */
	public function test_wordmark_at_mark_width_is_sized_by_height(): void {
		$this->logo( 1000, 400 );
		$this->assertSame( 100, self::width( 40 ) );
		$this->assertSame( 180, self::width( 180 ), 'a width above a mark stays' );

		$this->logo( 960, 151 );
		$this->assertSame( 240, self::width( 40 ), 'six times the height at most' );

		$this->logo( 512, 512 );
		$this->assertSame( 40, self::width( 40 ) );
	}

	/**
	 * The site title with the block style Only without a logo renders only while the site has no logo.
	 */
	public function test_site_title_only_without_a_logo(): void {
		$block = array( 'attrs' => array( 'className' => 'is-style-without-logo' ) );
		remove_theme_mod( 'custom_logo' );
		$this->assertSame( '<p>Site</p>', Leitvia\site_title_without_logo( '<p>Site</p>', $block ) );

		$this->logo( 960, 151 );
		$this->assertSame( '', Leitvia\site_title_without_logo( '<p>Site</p>', $block ) );
		$this->assertSame( '<p>Site</p>', Leitvia\site_title_without_logo( '<p>Site</p>', array( 'attrs' => array() ) ) );
	}
}
