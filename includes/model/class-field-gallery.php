<?php
/**
 * A core/gallery that shows the images of a gallery field of the current entry.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Model;

defined( 'ABSPATH' ) || exit;

/**
 * A core/gallery with the attribute leitviaField names a field of type gallery of the content model. On the front end
 * its images are the images of that field of the entry in context, in their order, each as a core/image with the alt
 * text and caption of the media library and the lightbox of core. A gallery field that is empty, not declared for the
 * type of the entry, or of an entry the visitor may not read renders nothing.
 */
final class Field_Gallery {

	/**
	 * Adds the attribute leitviaField and the context of the entry to core/gallery. Runs on register_block_type_args.
	 *
	 * @param array<string, mixed> $args Block type arguments.
	 * @param string               $name Block name.
	 * @return array<string, mixed>
	 */
	public static function block_args( array $args, string $name ): array {
		if ( 'core/gallery' === $name ) {
			$args['attributes']                 = (array) ( $args['attributes'] ?? array() );
			$args['attributes']['leitviaField'] = array(
				'type'        => 'string',
				'description' => 'Key of a gallery field of the content model: the gallery shows the images of that field of the current entry, in their order, with alt text, caption and lightbox, and nothing when the field is empty. Images saved in the block are replaced.',
			);
			$args['uses_context']               = array_values( array_unique( array_merge( (array) ( $args['uses_context'] ?? array() ), array( 'postId', 'postType' ) ) ) );
		}
		return $args;
	}

	/**
	 * Fills the gallery from the field. Runs on render_block_core/gallery, before the lightbox counter (priority 20).
	 *
	 * @param string               $content  Rendered block HTML.
	 * @param array<string, mixed> $block    Parsed block.
	 * @param \WP_Block|null       $instance Block instance.
	 */
	public static function render( string $content, array $block, $instance = null ): string {
		$key = (string) ( $block['attrs']['leitviaField'] ?? '' );
		if ( '' === $key ) {
			return $content;
		}
		$post  = Bindings::readable_post( $instance instanceof \WP_Block ? (int) ( $instance->context['postId'] ?? 0 ) : 0 );
		$field = $post ? ( Bindings::fields( $post->post_type )[ $key ] ?? null ) : null;
		if ( ! $post || 'gallery' !== ( $field['type'] ?? '' ) ) {
			return '';
		}
		$ids = array_values( array_filter( array_map( 'absint', (array) get_post_meta( $post->ID, $key, true ) ), 'wp_attachment_is_image' ) );
		// The opening and closing tag of the saved figure; images saved in the block give way to those of the field.
		$html = implode( '', array_filter( (array) ( $block['innerContent'] ?? array() ), 'is_string' ) );
		$end  = strrpos( $html, '</figure>' );
		if ( ! $ids || false === $end ) {
			return '';
		}
		$images = array();
		foreach ( $ids as $id ) {
			$caption  = (string) wp_get_attachment_caption( $id );
			$figure   = '<figure class="wp-block-image size-large">' . wp_get_attachment_image( $id, 'large', false, array( 'class' => 'wp-image-' . $id ) )
				. ( '' !== $caption ? '<figcaption class="wp-element-caption">' . wp_kses_post( $caption ) . '</figcaption>' : '' ) . '</figure>';
			$images[] = array(
				'blockName'    => 'core/image',
				'attrs'        => array(
					'id'              => $id,
					'sizeSlug'        => 'large',
					'linkDestination' => 'none',
					'lightbox'        => array( 'enabled' => true ),
				),
				'innerBlocks'  => array(),
				'innerHTML'    => $figure,
				'innerContent' => array( $figure ),
			);
		}
		$gallery = array(
			'blockName'    => 'core/gallery',
			'attrs'        => array_diff_key( (array) $block['attrs'], array( 'leitviaField' => true ) ),
			'innerBlocks'  => $images,
			'innerHTML'    => $html,
			'innerContent' => array_merge( array( substr( $html, 0, $end ) ), array_fill( 0, count( $images ), null ), array( substr( $html, $end ) ) ),
		);
		// Core renders the images (lightbox) and the gallery (gap, columns); without leitviaField this filter passes.
		return render_block( $gallery );
	}
}
