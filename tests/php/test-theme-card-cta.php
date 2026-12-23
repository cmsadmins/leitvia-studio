<?php
/**
 * The call of a static card names the heading of its card for screen readers.
 *
 * @package LeitviaStudio
 */

/**
 * Filter card_cta_target of functions.php.
 */
class Test_Theme_Card_Cta extends WP_UnitTestCase {

	/**
	 * Activates the Leitvia theme and makes sure its filter is attached.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		if ( ! function_exists( 'Leitvia\card_cta_target' ) ) {
			require_once get_theme_file_path( 'functions.php' );
		}
		if ( ! has_filter( 'render_block_core/group', 'Leitvia\card_cta_target' ) ) {
			add_filter( 'render_block_core/group', 'Leitvia\card_cta_target' );
		}
	}

	/**
	 * A card as the teaser patterns build it, with the given heading and link text of its call.
	 *
	 * @param string $heading Heading of the card.
	 * @param string $call    Inner HTML of the link of the call.
	 */
	private function card( string $heading, string $call ): string {
		return '<!-- wp:group --><div class="wp-block-group"><!-- wp:heading {"level":3} --><h3 class="wp-block-heading">' . $heading . '</h3><!-- /wp:heading --><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --><!-- wp:paragraph {"className":"leitvia-card-cta"} --><p class="leitvia-card-cta"><a href="/a/">' . $call . '</a></p><!-- /wp:paragraph --></div><!-- /wp:group -->';
	}

	/**
	 * Two short calls in a row each name their own heading once; the outer group adds nothing more.
	 */
	public function test_short_calls_take_the_heading_of_their_card(): void {
		$html = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">Exhibitions</h2><!-- /wp:heading -->' . $this->card( 'Monet &amp; friends', 'Read more' ) . $this->card( 'Bauhaus', 'Read more' ) . '</div><!-- /wp:group -->' );
		$this->assertStringContainsString( '<a href="/a/">Read more<span class="screen-reader-text">: Monet &amp; friends</span></a>', $html );
		$this->assertStringContainsString( '<a href="/a/">Read more<span class="screen-reader-text">: Bauhaus</span></a>', $html );
		$this->assertSame( 2, substr_count( $html, 'screen-reader-text' ) );
	}

	/**
	 * Logo cards without a heading of their own name the alt text of their logo, not the heading of their section; a
	 * card without heading and image keeps the heading of the section.
	 */
	public function test_logo_cards_take_the_alt_text_of_their_logo(): void {
		$card = static fn( string $logo ): string => '<!-- wp:group --><div class="wp-block-group">' . $logo . '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --><!-- wp:paragraph {"className":"leitvia-card-cta"} --><p class="leitvia-card-cta"><a href="/a/">Read the docs</a></p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$html = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">Start with your product</h2><!-- /wp:heading -->' . $card( '<!-- wp:image --><figure class="wp-block-image"><img src="/a.svg" alt="Hive &amp; Pro"/></figure><!-- /wp:image -->' ) . $card( '<!-- wp:image --><figure class="wp-block-image"><img src="/b.svg" alt="Shield"/></figure><!-- /wp:image -->' ) . $card( '' ) . '</div><!-- /wp:group -->' );
		$this->assertStringContainsString( 'Read the docs<span class="screen-reader-text">: Hive &amp; Pro</span>', $html );
		$this->assertStringContainsString( 'Read the docs<span class="screen-reader-text">: Shield</span>', $html );
		$this->assertStringContainsString( 'Read the docs<span class="screen-reader-text">: Start with your product</span>', $html );
		$this->assertSame( 3, substr_count( $html, 'screen-reader-text' ) );
	}

	/**
	 * A call of four words and more, one that names the heading, or one with hidden text of its own stays as it is.
	 */
	public function test_named_calls_stay(): void {
		$this->assertStringNotContainsString( 'screen-reader-text', do_blocks( $this->card( 'Planning', 'Learn more about planning' ) ) );
		$this->assertStringNotContainsString( 'screen-reader-text', do_blocks( $this->card( 'A help centre', 'Read the case study' ) ) );
		$this->assertStringNotContainsString( 'screen-reader-text', do_blocks( $this->card( 'Planning', 'More on planning' ) ) );
		$own = do_blocks( $this->card( 'Planning', 'More<span class="screen-reader-text"> on our plans</span>' ) );
		$this->assertSame( 1, substr_count( $own, 'screen-reader-text' ) );
	}
}
