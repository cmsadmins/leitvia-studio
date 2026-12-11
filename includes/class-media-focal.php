<?php
/**
 * Focal point of an image of the media library.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio;

defined( 'ABSPATH' ) || exit;

/**
 * An image cropped to a frame (core/image with an aspect ratio and cover, the featured image, the cards of an entry
 * list, image pairs, media and text) shows its middle. The focal point of the attachment, META as "x y" with both
 * between 0 and 1 from the top left corner, moves that middle: every img of the attachment gets it as object-position,
 * in content (wp_content_img_tag) and through wp_get_attachment_image() (wp_get_attachment_image_attributes). An img
 * that brings its own object-position, such as a cover with a focal point of its own, keeps it. No meta, no change.
 * Agents set it with focal of leitvia/set-alt-text, people with two number fields in the media library.
 */
final class Media_Focal {

	/**
	 * Meta key of the focal point, "x y", both between 0 and 1; none for the middle.
	 */
	public const META = 'leitvia_focal';

	/**
	 * Pattern of the meta value; empty for the middle.
	 */
	private const PATTERN = '^$|^(0(\.[0-9]+)?|1(\.0+)?) (0(\.[0-9]+)?|1(\.0+)?)$';

	/**
	 * Registers the meta of attachments, readable and writable through the REST API by who may edit the attachment.
	 */
	public static function register(): void {
		register_post_meta(
			'attachment',
			self::META,
			array(
				'type'              => 'string',
				'single'            => true,
				'description'       => __( 'Focal point of the image as "x y", both between 0 and 1 from the top left corner; cropped images show this point.', 'leitvia-studio' ),
				'sanitize_callback' => static fn( $value ): string => self::value( is_string( $value ) ? array_map( 'floatval', explode( ' ', $value ) + array( 0.5, 0.5 ) ) : array() ),
				'auth_callback'     => static fn( $allowed, $key, $post_id ): bool => current_user_can( 'edit_post', (int) $post_id ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'    => 'string',
						'pattern' => self::PATTERN,
					),
				),
			)
		);
	}

	/**
	 * The meta value of a focal point: "x y" rounded to three places, '' for the middle or without both numbers.
	 *
	 * @param array<int|string, mixed> $focal x and y (or 0 and 1) between 0 and 1.
	 */
	public static function value( array $focal ): string {
		$x = $focal['x'] ?? $focal[0] ?? null;
		$y = $focal['y'] ?? $focal[1] ?? null;
		if ( ! is_numeric( $x ) || ! is_numeric( $y ) ) {
			return '';
		}
		$x = round( min( 1, max( 0, (float) $x ) ), 3 );
		$y = round( min( 1, max( 0, (float) $y ) ), 3 );
		return 0.5 === $x && 0.5 === $y ? '' : $x . ' ' . $y;
	}

	/**
	 * The focal point of an attachment as object-position ("35% 20%"), '' without one.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function position( int $id ): string {
		$value = $id ? (string) get_post_meta( $id, self::META, true ) : '';
		if ( '' === $value || ! preg_match( '/' . self::PATTERN . '/', $value ) ) {
			return '';
		}
		[ $x, $y ] = array_map( 'floatval', explode( ' ', $value ) );
		return round( $x * 100, 1 ) . '% ' . round( $y * 100, 1 ) . '%';
	}

	/**
	 * A style attribute with the focal point of the attachment added, null when nothing changes.
	 *
	 * @param string $style Style of the img.
	 * @param int    $id    Attachment ID.
	 */
	private static function style( string $style, int $id ): ?string {
		$position = self::position( $id );
		if ( '' === $position || str_contains( $style, 'object-position' ) ) {
			return null;
		}
		$style = rtrim( trim( $style ), ';' );
		return ( '' === $style ? '' : $style . ';' ) . 'object-position:' . $position;
	}

	/**
	 * Focal point on an img of content. Runs on wp_content_img_tag.
	 *
	 * @param string $html    The img tag.
	 * @param string $context Context of the content.
	 * @param int    $id      Attachment ID, 0 when unknown.
	 */
	public static function content_img( $html, $context = '', $id = 0 ): string {
		$tags = new \WP_HTML_Tag_Processor( (string) $html );
		if ( ! $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
			return (string) $html;
		}
		$style = self::style( (string) $tags->get_attribute( 'style' ), (int) $id );
		if ( null === $style ) {
			return (string) $html;
		}
		$tags->set_attribute( 'style', $style );
		return $tags->get_updated_html();
	}

	/**
	 * Focal point on an img of wp_get_attachment_image(), such as the featured image and the cards of an entry list.
	 * Runs on wp_get_attachment_image_attributes.
	 *
	 * @param array<string, string> $attr       Attributes of the img.
	 * @param \WP_Post|mixed        $attachment Attachment.
	 * @return array<string, string>
	 */
	public static function image_attributes( $attr, $attachment = null ): array {
		$attr  = (array) $attr;
		$style = $attachment instanceof \WP_Post ? self::style( (string) ( $attr['style'] ?? '' ), $attachment->ID ) : null;
		if ( null !== $style ) {
			$attr['style'] = $style;
		}
		return $attr;
	}

	/**
	 * Two number fields for the focal point of an image in the media library, in percent from the top left corner.
	 * Runs on attachment_fields_to_edit.
	 *
	 * @param array<string, array<string, mixed>> $fields Fields.
	 * @param \WP_Post|mixed                      $post   Attachment.
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields( $fields, $post = null ): array {
		$fields = (array) $fields;
		if ( ! $post instanceof \WP_Post || ! wp_attachment_is_image( $post ) ) {
			return $fields;
		}
		$value = (string) get_post_meta( $post->ID, self::META, true );
		$parts = '' === $value ? array( '', '' ) : array_map( static fn( $part ): string => (string) round( (float) $part * 100 ), explode( ' ', $value ) );
		$names = array(
			'leitvia_focal_x' => __( 'Focal point from the left (%)', 'leitvia-studio' ),
			'leitvia_focal_y' => __( 'Focal point from the top (%)', 'leitvia-studio' ),
		);
		foreach ( array_keys( $names ) as $n => $key ) {
			$fields[ $key ] = array(
				'label' => $names[ $key ],
				'input' => 'html',
				'html'  => sprintf(
					'<input type="number" min="0" max="100" step="1" id="attachments-%1$d-%2$s" name="attachments[%1$d][%2$s]" value="%3$s">',
					$post->ID,
					$key,
					esc_attr( $parts[ $n ] ?? '' )
				),
				'helps' => 1 === $n ? __( 'Where a cropped image stays in view, such as the face of a portrait; empty for the middle.', 'leitvia-studio' ) : '',
			);
		}
		return $fields;
	}

	/**
	 * Saves the number fields of the media library: both empty or 50 removes the focal point. Runs on
	 * attachment_fields_to_save, which core calls only for a user who may edit the attachment.
	 *
	 * @param array<string, mixed> $post       Attachment data.
	 * @param array<string, mixed> $attachment Submitted fields.
	 * @return array<string, mixed>
	 */
	public static function save( $post, $attachment ): array {
		$post       = (array) $post;
		$attachment = (array) $attachment;
		$id         = (int) ( $post['ID'] ?? 0 );
		if ( ! $id || ! array_key_exists( 'leitvia_focal_x', $attachment ) ) {
			return $post;
		}
		$x     = trim( (string) $attachment['leitvia_focal_x'] );
		$y     = trim( (string) ( $attachment['leitvia_focal_y'] ?? '' ) );
		$value = '' === $x && '' === $y ? '' : self::value( array( (float) ( '' === $x ? 50 : $x ) / 100, (float) ( '' === $y ? 50 : $y ) / 100 ) );
		if ( '' === $value ) {
			delete_post_meta( $id, self::META );
		} else {
			update_post_meta( $id, self::META, $value );
		}
		return $post;
	}
}
