<?php
/**
 * Format "Highlight" style, the marquee button labels and logo images in a marquee.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Blocks\Blocks;
use LeitviaStudio\Blocks\Marquee;

/**
 * The style highlight.css loads only with the format; a rendered marquee gets its translated button text from the server.
 */
class Test_Design_Blocks extends WP_UnitTestCase {

	/**
	 * Empties the style queue and the marquee state.
	 */
	public function tear_down(): void {
		wp_dequeue_style( 'leitvia-studio-highlight' );
		wp_interactivity_state( 'leitvia/marquee', array( 'label' => null ) );
		parent::tear_down();
	}

	/**
	 * Content without the format loads nothing, content with it loads the style.
	 */
	public function test_highlight_style_only_with_the_format(): void {
		$this->assertSame( '<p>Plain</p>', Blocks::highlight_style( '<p>Plain</p>' ) );
		$this->assertFalse( wp_style_is( 'leitvia-studio-highlight' ) );
		$html = '<p>A <mark class="leitvia-highlight is-marker is-accent">word</mark></p>';
		$this->assertStringContainsString( 'is-marker is-accent">word</mark>', do_blocks( '<!-- wp:paragraph -->' . $html . '<!-- /wp:paragraph -->' ) );
		$this->assertTrue( wp_style_is( 'leitvia-studio-highlight' ) );
		$this->assertStringEndsWith( 'assets/highlight.css', strtok( (string) wp_styles()->registered['leitvia-studio-highlight']->src, '?' ) );
	}

	/**
	 * Not on the front end through enqueue_block_assets, in the editor always.
	 */
	public function test_highlight_style_in_the_editor(): void {
		Blocks::editor_highlight_style();
		$this->assertFalse( wp_style_is( 'leitvia-studio-highlight' ) );
		set_current_screen( 'post' );
		Blocks::editor_highlight_style();
		$this->assertTrue( wp_style_is( 'leitvia-studio-highlight' ) );
		set_current_screen( 'front' );
	}

	/**
	 * The default texts that blocks save in their markup follow the language of the site, own texts stay.
	 */
	public function test_saved_default_texts_follow_the_language(): void {
		$german  = static fn( string $translation, string $text ): string => array(
			'Show results' => 'Ergebnisse anzeigen',
			'Revoke'       => 'Widerrufen',
		)[ $text ] ?? $translation;
		add_filter( 'gettext', $german, 10, 2 );
		$wizard  = \LeitviaStudio\Blocks\Wizard::render( '<form><p class="wp-block-leitvia-wizard__submit"><button type="submit">Show results</button></p></form>' );
		$own     = \LeitviaStudio\Blocks\Wizard::render( '<form><p class="wp-block-leitvia-wizard__submit"><button type="submit">Passende Angebote</button></p></form>' );
		$consent = \LeitviaStudio\Consent\Consent::filter_settings_block( '<button type="button">Revoke <span></span></button>' );
		remove_filter( 'gettext', $german, 10 );
		$this->assertStringContainsString( '>Ergebnisse anzeigen<', $wizard );
		$this->assertStringContainsString( '>Passende Angebote<', $own );
		$this->assertStringContainsString( '>Widerrufen <span', $consent );
	}

	/**
	 * The saved, empty Pause button of a marquee renders with the label from the state and stays hidden.
	 */
	public function test_marquee_button_label_from_the_server(): void {
		$this->assertSame( array( 'blockName' => 'core/paragraph' ), Marquee::state( array( 'blockName' => 'core/paragraph' ) ) );
		$html = do_blocks( '<!-- wp:leitvia/marquee --><div class="wp-block-leitvia-marquee" data-wp-interactive="leitvia/marquee" data-wp-context="{&quot;running&quot;:false,&quot;paused&quot;:false}"><button type="button" class="wp-block-leitvia-marquee__toggle wp-element-button" hidden data-wp-bind--hidden="!context.running" data-wp-text="state.label"></button><div class="wp-block-leitvia-marquee__viewport"><div class="wp-block-leitvia-marquee__track"></div></div></div><!-- /wp:leitvia/marquee -->' );
		$this->assertMatchesRegularExpression( '#<button[^>]*\shidden[\s>=][^>]*>Pause</button>#', $html );
		$this->assertSame( 'Play', wp_interactivity_state( 'leitvia/marquee' )['play'] );
	}

	/**
	 * A marquee takes logo images in place of the list: an agent inserts it with core/image entries, each with its alt
	 * text, and they land in the track that moves.
	 */
	public function test_marquee_takes_logo_images(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$logo  = self::factory()->attachment->create_object( 'logo.png', 0, array( 'post_mime_type' => 'image/png' ) );
		$built = \LeitviaStudio\Gateway\Block_Edit::build(
			array(
				'block' => 'leitvia/marquee',
				'inner' => array(
					array(
						'block' => 'core/image',
						'image' => array(
							'id'  => $logo,
							'alt' => 'Acme',
						),
					),
				),
			),
			array(),
			'core/group'
		);
		$this->assertIsArray( $built, is_wp_error( $built ) ? $built->get_error_message() : '' );
		$this->assertSame( 'core/image', $built['innerBlocks'][0]['blockName'] );
		$this->assertMatchesRegularExpression( '#<div class="wp-block-leitvia-marquee__track">\s*<!-- wp:image [^>]*-->\s*<figure class="wp-block-image[^"]*"><img[^>]*alt="Acme"#', serialize_block( $built ) );
	}
}
