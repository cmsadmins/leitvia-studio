<?php
/**
 * Smaller sizes of PNG uploads as WebP.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio;

defined( 'ABSPATH' ) || exit;

/**
 * A PNG photo or cover gives smaller sizes that weigh more than the original, since PNG keeps every pixel. Core's
 * filter image_editor_output_format writes the sizes of a PNG as WebP instead, transparency included, when the image
 * editor of the server can write WebP; the original stays as it was uploaded. Images already in the library get WebP
 * sizes when their sizes are made anew, such as with leitvia/add-media and replace. A site that wants PNG sizes
 * removes the filter or maps image/png back in its own one at a later priority. A PNG original heavier than HEAVY
 * also gets a WebP file in its full size as the size full-webp, which sizeSlug picks like any other size.
 */
final class Media_Formats {

	/**
	 * Name of the size that holds a PNG original as WebP in its full size.
	 */
	public const FULL_WEBP = 'full-webp';

	/**
	 * Bytes from which a PNG original counts as heavy, as a photo or a screenshot saved as PNG is.
	 */
	public const HEAVY = 153600;

	/**
	 * Output formats of the image editor with WebP for PNG, for the smaller sizes only: those are saved without a file
	 * name of their own, while the scaled original of a large upload and a crop of leitvia/crop-media name one and stay
	 * PNG. Runs on image_editor_output_format.
	 *
	 * @param array<string, string>|null $formats  Mime type of the source => mime type of the sizes.
	 * @param string|null                $filename File name the editor saves to, null for a size.
	 * @return array<string, string>
	 */
	public static function webp( $formats, $filename = null ): array {
		$formats = is_array( $formats ) ? $formats : array();
		if ( empty( $filename ) && ! isset( $formats['image/png'] ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
			$formats['image/png'] = 'image/webp';
		}
		return $formats;
	}

	/**
	 * Adds the size full-webp to a heavy PNG original (over HEAVY bytes): the whole image as WebP, kept only when it
	 * weighs less than the PNG and the image editor of the server writes WebP. Runs on wp_generate_attachment_metadata,
	 * so new uploads and sizes made anew (leitvia/add-media, replace) get it; core deletes it with the other sizes.
	 *
	 * @param mixed $metadata      Attachment metadata.
	 * @param mixed $attachment_id Attachment ID.
	 * @return mixed
	 */
	public static function full_webp( $metadata, $attachment_id = 0 ) {
		$file = (string) get_attached_file( (int) $attachment_id );
		if ( ! is_array( $metadata ) || 'image/png' !== get_post_mime_type( (int) $attachment_id ) || ! is_file( $file ) ) {
			return $metadata;
		}
		$bytes = (int) wp_filesize( $file );
		if ( $bytes <= self::HEAVY || ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
			return $metadata;
		}
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return $metadata;
		}
		$path  = (string) preg_replace( '/\.png$/i', '', $file ) . '-' . self::FULL_WEBP . '.webp';
		$saved = $editor->save( $path, 'image/webp' );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
			return $metadata;
		}
		$size = (int) wp_filesize( (string) $saved['path'] );
		if ( $size <= 0 || $size >= $bytes ) {
			wp_delete_file( (string) $saved['path'] );
			return $metadata;
		}
		$metadata['sizes'][ self::FULL_WEBP ] = array(
			'file'      => wp_basename( (string) $saved['path'] ),
			'width'     => (int) $saved['width'],
			'height'    => (int) $saved['height'],
			'mime-type' => 'image/webp',
			'filesize'  => $size,
		);
		return $metadata;
	}

	/**
	 * Names the size full-webp in the size menu of the image block. Runs on image_size_names_choose.
	 *
	 * @param mixed $names Size slug => label.
	 * @return array<string, string>
	 */
	public static function size_names( $names ): array {
		return (array) $names + array( self::FULL_WEBP => __( 'Full Size (WebP)', 'leitvia-studio' ) );
	}

	/**
	 * Sizes of an attachment for agents: each made size and the original (full) with width, height, MIME type, file size
	 * in bytes and address, lightest first.
	 *
	 * @param int $id Attachment ID.
	 * @return list<array{name: string, width: int, height: int, mime: string, filesize: int, url: string}>
	 */
	public static function sizes( int $id ): array {
		$meta = wp_get_attachment_metadata( $id );
		$file = (string) get_attached_file( $id );
		if ( ! is_array( $meta ) || '' === $file ) {
			return array();
		}
		$base  = trailingslashit( dirname( (string) wp_get_attachment_url( $id ) ) );
		$sizes = array(
			array(
				'name'     => 'full',
				'width'    => (int) ( $meta['width'] ?? 0 ),
				'height'   => (int) ( $meta['height'] ?? 0 ),
				'mime'     => (string) get_post_mime_type( $id ),
				'filesize' => (int) ( $meta['filesize'] ?? wp_filesize( $file ) ),
				'url'      => (string) wp_get_attachment_url( $id ),
			),
		);
		foreach ( $meta['sizes'] ?? array() as $name => $size ) {
			$sizes[] = array(
				'name'     => (string) $name,
				'width'    => (int) $size['width'],
				'height'   => (int) $size['height'],
				'mime'     => (string) $size['mime-type'],
				'filesize' => (int) ( $size['filesize'] ?? wp_filesize( trailingslashit( dirname( $file ) ) . $size['file'] ) ),
				'url'      => $base . rawurlencode( (string) $size['file'] ),
			);
		}
		usort( $sizes, static fn( array $a, array $b ): int => $a['filesize'] <=> $b['filesize'] );
		return $sizes;
	}
}
