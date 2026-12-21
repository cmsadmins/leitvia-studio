<?php
/**
 * The theme filters image_height_from_file(), arch_ratio() and text_beside_contents() and the WooCommerce mini cart
 * workaround.
 *
 * @package LeitviaStudio
 */

/**
 * An image block with a width and a height but no aspect ratio takes its height from the image, one with a height alone
 * its width; one with an aspect ratio, and one without a height, render as core renders them.
 */
class Test_Theme_Image_Height extends WP_UnitTestCase {

	/**
	 * Activates the Leitvia theme and its filter.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		if ( ! function_exists( 'Leitvia\image_height_from_file' ) ) {
			require_once get_theme_file_path( 'functions.php' );
		}
		// functions.php may have been loaded by an earlier test class, whose hooks the test case has reset since.
		if ( ! has_filter( 'render_block_core/image', 'Leitvia\image_height_from_file' ) ) {
			add_filter( 'render_block_core/image', 'Leitvia\image_height_from_file', 10, 2 );
		}
	}

	/**
	 * Width and height in pixels without an aspect ratio, as a migration leaves them: the inline height becomes auto,
	 * the width stays, no !important.
	 */
	public function test_fixed_height_without_ratio_becomes_auto(): void {
		$html = do_blocks( '<!-- wp:image {"width":"900px","height":"200px","sizeSlug":"full","linkDestination":"none"} --><figure class="wp-block-image size-full is-resized"><img src="https://example.org/a.jpg" alt="A" style="width:900px;height:200px"/></figure><!-- /wp:image -->' );
		$this->assertStringContainsString( 'style="width:900px;height:auto"', $html );
		$this->assertStringNotContainsString( '200px', $html );
		$this->assertStringNotContainsString( '!important', $html );
	}

	/**
	 * A height without a width, as for a logo: the height stays, the width follows from the file (width auto), and a
	 * narrow column shrinks the image inside its box (object-fit contain) instead of squeezing it.
	 */
	public function test_height_alone_keeps_the_ratio_of_the_file(): void {
		$html = do_blocks( '<!-- wp:image {"height":"1.5rem","sizeSlug":"full","linkDestination":"none"} --><figure class="wp-block-image size-full is-resized"><img src="https://example.org/logo.svg" alt="A" style="height:1.5rem"/></figure><!-- /wp:image -->' );
		$this->assertStringContainsString( 'style="height:1.5rem;width:auto;object-fit:contain"', $html );
		// Aspect ratio auto (Original, as Studio writes a height alone) is no ratio of its own, and its inline value goes:
		// it hid the ratio of the width and height attributes from a lazy image with sizes="auto" (size-contained).
		$html = do_blocks( '<!-- wp:image {"aspectRatio":"auto","height":"3rem","sizeSlug":"full","linkDestination":"none"} --><figure class="wp-block-image size-full is-resized"><img src="https://example.org/logo.svg" alt="A" style="aspect-ratio:auto;height:3rem"/></figure><!-- /wp:image -->' );
		$this->assertStringContainsString( 'style="height:3rem;width:auto;object-fit:contain"', $html );
		$html = Leitvia\image_height_from_file(
			'<figure class="wp-block-image"><img src="a.png" alt="" style="height:3rem;aspect-ratio:auto"/></figure>',
			array(
				'attrs' => array(
					'aspectRatio' => 'auto',
					'height'      => '3rem',
				),
			)
		);
		$this->assertStringContainsString( 'style="height:3rem;width:auto;object-fit:contain"', $html );
	}

	/**
	 * On a single post the lightbox of core opens images with an alt text, but not one with a height alone (a logo or
	 * lockup), unless its editor switched it on.
	 */
	public function test_height_alone_gets_no_lightbox(): void {
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$this->assertTrue( is_singular() );
		$this->assertSame( array( 'enabled' => false ), Leitvia\lightbox_image( parse_blocks( '<!-- wp:image {"height":"1.5rem"} --><figure class="wp-block-image is-resized"><img src="a.png" alt="Logo"/></figure><!-- /wp:image -->' )[0] )['attrs']['lightbox'] );
		$this->assertArrayNotHasKey( 'lightbox', Leitvia\lightbox_image( parse_blocks( '<!-- wp:image --><figure class="wp-block-image"><img src="a.png" alt="Photo"/></figure><!-- /wp:image -->' )[0] )['attrs'] );
		$this->assertSame( array( 'enabled' => true ), Leitvia\lightbox_image( parse_blocks( '<!-- wp:image {"lightbox":{"enabled":true},"height":"1.5rem"} --><figure class="wp-block-image is-resized"><img src="a.png" alt="Logo"/></figure><!-- /wp:image -->' )[0] )['attrs']['lightbox'] );
	}

	/**
	 * With an aspect ratio the block crops, and without a height there is nothing to change.
	 */
	public function test_ratio_and_plain_images_stay(): void {
		$cropped = '<!-- wp:image {"aspectRatio":"3/1","height":"200px","scale":"cover","sizeSlug":"full","linkDestination":"none"} --><figure class="wp-block-image size-full is-resized"><img src="https://example.org/a.jpg" alt="A" style="aspect-ratio:3/1;object-fit:cover;height:200px"/></figure><!-- /wp:image -->';
		$this->assertStringContainsString( 'style="aspect-ratio:3/1;object-fit:cover;height:200px"', do_blocks( $cropped ) );
		$plain = '<!-- wp:image {"width":"300px","sizeSlug":"full","linkDestination":"none"} --><figure class="wp-block-image size-full is-resized"><img src="https://example.org/a.jpg" alt="A" style="width:300px"/></figure><!-- /wp:image -->';
		$this->assertStringContainsString( 'style="width:300px"', do_blocks( $plain ) );
	}

	/**
	 * The image style arch hands its ratio to the stylesheet as --leitvia-arch-ratio, so phones can show a portrait;
	 * an arch without a ratio and an image without the style stay as they are.
	 */
	public function test_arch_ratio_moves_into_a_custom_property(): void {
		$arch = array(
			'attrs' => array(
				'aspectRatio' => '16/9',
				'className'   => 'is-style-arch',
			),
		);
		$html = Leitvia\arch_ratio( '<figure class="wp-block-image is-style-arch"><img src="a.jpg" alt="" style="aspect-ratio:16/9;object-fit:cover"/></figure>', $arch );
		$this->assertStringContainsString( 'style="--leitvia-arch-ratio:16/9;object-fit:cover"', $html );
		$plain = '<figure class="wp-block-image"><img src="a.jpg" alt="" style="aspect-ratio:16/9;object-fit:cover"/></figure>';
		$this->assertSame( $plain, Leitvia\arch_ratio( $plain, array( 'attrs' => array( 'aspectRatio' => '16/9' ) ) ) );
		$this->assertSame( $plain, Leitvia\arch_ratio( $plain, array( 'attrs' => array( 'className' => 'is-style-arch' ) ) ) );
		// Wider than 4:3 a square on phones (is-arch-wide), from the ratio of the block or else the file; 4/3 itself stays a portrait.
		$this->assertStringContainsString( 'is-arch-wide', $html );
		$this->assertStringNotContainsString(
			'is-arch-wide',
			Leitvia\arch_ratio(
				'<figure class="wp-block-image is-style-arch"><img src="a.jpg" alt="" style="aspect-ratio:4/3"/></figure>',
				array(
					'attrs' => array(
						'aspectRatio' => '4/3',
						'className'   => 'is-style-arch',
					),
				)
			)
		);
		$this->assertStringContainsString( 'is-arch-wide', Leitvia\arch_ratio( '<figure class="wp-block-image is-style-arch"><img src="a.jpg" alt="" width="1560" height="1124"/></figure>', array( 'attrs' => array( 'className' => 'is-style-arch' ) ) ) );
	}

	/**
	 * Beside a table of contents (template page-legal) the first section of the text loses its top padding, so text
	 * and contents start on one line, its first heading without a top margin; its other paddings and a section elsewhere stay.
	 */
	public function test_text_beside_contents_starts_on_one_line(): void {
		$section = '<div class="wp-block-group alignfull" style="padding-top:var(--wp--preset--spacing--xl);padding-bottom:var(--wp--preset--spacing--xl)"><h2>Provider</h2></div>';
		$html    = Leitvia\text_beside_contents( '<div class="wp-block-columns"><div class="wp-block-column leitvia-toc"><nav></nav></div><div class="wp-block-column"><div class="wp-block-post-content">' . $section . $section . '</div></div></div>' );
		$this->assertStringContainsString( '<div class="wp-block-post-content"><div class="wp-block-group alignfull" style="padding-bottom:var(--wp--preset--spacing--xl)">', $html );
		$this->assertSame( 1, substr_count( $html, 'padding-top' ) );
		$this->assertSame( 1, substr_count( $html, '<h2 style="margin-top:0;">Provider</h2>' ) );
		$other = '<div class="wp-block-columns"><div class="wp-block-column"><div class="wp-block-post-content">' . $section . '</div></div></div>';
		$this->assertSame( $other, Leitvia\text_beside_contents( $other ) );
	}

	/**
	 * Only the property height changes, not max-height or line-height.
	 */
	public function test_only_the_height_property_changes(): void {
		$html = Leitvia\image_height_from_file(
			'<figure class="wp-block-image"><img src="a.jpg" alt="" style="max-height:10rem;height:12rem;line-height:1"/></figure>',
			array(
				'attrs' => array(
					'width'  => '20rem',
					'height' => '12rem',
				),
			)
		);
		$this->assertStringContainsString( 'style="max-height:10rem;height:auto;line-height:1"', $html );
	}

	/**
	 * Without WooCommerce the mini cart workaround leaves the markup and the module queue alone.
	 */
	public function test_mini_cart_workaround_without_woocommerce(): void {
		if ( defined( 'WC_VERSION' ) ) {
			$this->markTestSkipped( 'WooCommerce is active; tests/e2e/commerce/mini-cart-module.spec.mjs covers it.' );
		}
		$this->assertSame( '<div>cart</div>', Leitvia\mini_cart_module_off_cart( '<div>cart</div>' ) );
	}
}
