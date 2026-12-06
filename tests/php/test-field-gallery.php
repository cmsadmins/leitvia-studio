<?php
/**
 * Gallery from a gallery field: core/gallery with leitviaField.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Model\Entry_View;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;

/**
 * A core/gallery with leitviaField shows the images of the gallery field of the entry in context, renders nothing
 * when the field is empty or not declared for the type, and the single template of a type with a gallery field has it.
 */
class Test_Field_Gallery extends WP_UnitTestCase {

	/**
	 * Gallery as the single template writes it.
	 */
	private const BLOCK = '<!-- wp:gallery {"leitviaField":"photos","align":"wide"} -->' . "\n" . '<figure class="wp-block-gallery has-nested-images columns-default is-cropped alignwide"></figure>' . "\n" . '<!-- /wp:gallery -->';

	/**
	 * Model with a type with a gallery field and a type without; renders as an anonymous visitor.
	 */
	public function set_up(): void {
		parent::set_up();
		update_option(
			Model::OPTION,
			array(
				'version'   => 1,
				'postTypes' => array(
					'lv_listing' => array(
						'label'         => 'Listings',
						'singularLabel' => 'Listing',
						'public'        => true,
						'fields'        => array(
							'photos' => array(
								'type'  => 'gallery',
								'label' => 'Photos',
							),
						),
					),
					'lv_note'    => array(
						'label'         => 'Notes',
						'singularLabel' => 'Note',
						'public'        => true,
						'fields'        => array(
							'photos' => array(
								'type'  => 'text',
								'label' => 'Photos',
							),
						),
					),
				),
			)
		);
		Model::forget();
		Registrar::register();
		wp_set_current_user( 0 );
	}

	/**
	 * Drops the cached model.
	 */
	public function tear_down(): void {
		unset( $GLOBALS['post'] );
		Model::forget();
		parent::tear_down();
	}

	/**
	 * The gallery rendered for an entry.
	 *
	 * @param int $post Post ID.
	 */
	private static function render( int $post ): string {
		return ( new WP_Block(
			parse_blocks( self::BLOCK )[0],
			array(
				'postId'   => $post,
				'postType' => get_post_type( $post ),
			)
		) )->render();
	}

	/**
	 * A published entry.
	 *
	 * @param string $type Post type.
	 */
	private function entry( string $type ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => $type,
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * An image attachment with alt text and caption.
	 *
	 * @param string $alt     Alt text.
	 * @param string $caption Caption.
	 */
	private function image( string $alt, string $caption ): int {
		$id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => $caption,
			)
		);
		return $id;
	}

	/**
	 * The attribute and the context of the entry are part of core/gallery.
	 */
	public function test_block_type_has_attribute_and_context(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'core/gallery' );
		$this->assertArrayHasKey( 'leitviaField', $type->attributes );
		$this->assertContains( 'postId', $type->uses_context );
	}

	/**
	 * The images of the field in their order, each a core/image with alt text, caption and lightbox.
	 */
	public function test_filled_gallery(): void {
		$first   = $this->image( 'A harbour at dawn', 'Harbour, 2025' );
		$second  = $this->image( 'A grey dune', '' );
		$listing = $this->entry( 'lv_listing' );
		update_post_meta( $listing, 'photos', array( $second, $first ) );

		$html = self::render( $listing );
		$this->assertSame( 2, substr_count( $html, 'class="wp-block-image' ) );
		$this->assertLessThan( strpos( $html, 'wp-image-' . $first ), strpos( $html, 'wp-image-' . $second ), 'order of the field' );
		$this->assertStringContainsString( 'alt="A harbour at dawn"', $html );
		$this->assertStringContainsString( '<figcaption class="wp-element-caption">Harbour, 2025</figcaption>', $html );
		$this->assertSame( 1, substr_count( $html, 'wp-element-caption' ), 'no empty caption' );
		$this->assertStringContainsString( 'wp-lightbox-container', $html );
		$this->assertStringContainsString( 'alignwide', $html );
		$this->assertStringNotContainsString( 'leitviaField', $html );
	}

	/**
	 * Alt text and caption from the media library are escaped.
	 */
	public function test_escapes_alt_and_caption(): void {
		$image   = $this->image( 'Say "cheese" <b>', 'Caption <script>alert(1)</script><em>kept</em>' );
		$listing = $this->entry( 'lv_listing' );
		update_post_meta( $listing, 'photos', array( $image ) );

		$html = self::render( $listing );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringContainsString( '<em>kept</em>', $html );
		$this->assertStringNotContainsString( 'alt="Say "cheese"', $html );
		$this->assertStringContainsString( 'Say &quot;cheese&quot;', $html );
	}

	/**
	 * An empty field, a type that declares the key as another type, an entry the visitor may not read and a block
	 * without entry render nothing.
	 */
	public function test_empty_and_foreign_render_nothing(): void {
		$image = $this->image( 'A grey dune', '' );
		$this->assertSame( '', self::render( $this->entry( 'lv_listing' ) ), 'empty field' );

		$note = $this->entry( 'lv_note' );
		update_post_meta( $note, 'photos', array( $image ) );
		$this->assertSame( '', self::render( $note ), 'field of another type' );

		$draft = self::factory()->post->create(
			array(
				'post_type'   => 'lv_listing',
				'post_status' => 'draft',
			)
		);
		update_post_meta( $draft, 'photos', array( $image ) );
		$this->assertSame( '', self::render( $draft ), 'not readable' );

		$this->assertSame( '', trim( ( new WP_Block( parse_blocks( self::BLOCK )[0] ) )->render() ), 'no entry' );
	}

	/**
	 * A gallery without leitviaField stays as saved.
	 */
	public function test_plain_gallery_unchanged(): void {
		$block = '<!-- wp:gallery --><figure class="wp-block-gallery has-nested-images"><figcaption>Kept</figcaption></figure><!-- /wp:gallery -->';
		$this->assertStringContainsString( 'Kept', do_blocks( $block ) );
	}

	/**
	 * The single template of a type with a gallery field shows it after the content; a type without has none.
	 */
	public function test_single_template_has_gallery(): void {
		$template = Entry_View::template( 'lv_listing', 'Listings' );
		$this->assertStringContainsString( '/-->' . "\n\n" . self::BLOCK . "\n\n" . '<!-- wp:pattern {"slug":"leitvia/hidden-page-post-end"} /-->', $template );
		$this->assertSame( $template, serialize_blocks( parse_blocks( $template ) ) );
		$this->assertStringNotContainsString( 'wp:gallery', Entry_View::template( 'lv_note', 'Notes' ) );
	}
}
