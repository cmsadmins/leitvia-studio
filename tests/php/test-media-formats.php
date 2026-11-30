<?php
/**
 * Smaller sizes of PNG uploads as WebP.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Media_Formats;

/**
 * Media_Formats on image_editor_output_format.
 */
class Test_Media_Formats extends WP_UnitTestCase {

	/**
	 * Removes the uploads of the test.
	 */
	public function tear_down(): void {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * PNG maps to WebP when the editor writes WebP, a mapping of the site stays, JPEG keeps its format; the sizes of an
	 * uploaded PNG are WebP files and the original stays PNG.
	 */
	public function test_png_sizes_as_webp(): void {
		if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
			$this->markTestSkipped( 'The image editor of this server writes no WebP.' );
		}
		$this->assertSame( array( 'image/png' => 'image/webp' ), Media_Formats::webp( array() ) );
		$this->assertSame( array( 'image/png' => 'image/avif' ), Media_Formats::webp( array( 'image/png' => 'image/avif' ) ) );
		$this->assertSame( array(), Media_Formats::webp( array(), '/tmp/logo-scaled.png' ), 'a file of its own stays PNG' );
		$this->assertSame( 10, has_filter( 'image_editor_output_format', array( Media_Formats::class, 'webp' ) ) );

		$id    = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/codeispoetry.png' );
		$meta  = wp_get_attachment_metadata( $id );
		$sizes = array_column( (array) ( $meta['sizes'] ?? array() ), 'mime-type' );
		$this->assertNotEmpty( $sizes );
		$this->assertSame( array( 'image/webp' ), array_values( array_unique( $sizes ) ) );
		$this->assertSame( 'image/png', get_post_mime_type( $id ) );
		$this->assertArrayNotHasKey( Media_Formats::FULL_WEBP, (array) $meta['sizes'], 'a light PNG keeps no full size as WebP' );
	}

	/**
	 * A heavy PNG original (a photo saved as PNG) gets the size full-webp, as large as the original and lighter, which
	 * sizeSlug picks; the sizes of an attachment list each file with its weight, lightest first.
	 */
	public function test_heavy_png_gets_a_full_size_webp(): void {
		if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) || ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'The image editor of this server writes no WebP.' );
		}
		// Noise as a stand in for a photo: PNG keeps every pixel and weighs far more than HEAVY.
		$image = imagecreatetruecolor( 640, 480 );
		for ( $y = 0; $y < 480; $y++ ) {
			for ( $x = 0; $x < 640; $x++ ) {
				imagesetpixel( $image, $x, $y, random_int( 0, 0xFFFFFF ) );
			}
		}
		$file = get_temp_dir() . 'leitvia-photo.png';
		imagepng( $image, $file );
		$this->assertGreaterThan( Media_Formats::HEAVY, filesize( $file ) );

		$id   = self::factory()->attachment->create_upload_object( $file );
		$meta = wp_get_attachment_metadata( $id );
		$full = $meta['sizes'][ Media_Formats::FULL_WEBP ] ?? null;
		$this->assertIsArray( $full );
		$this->assertSame( array( 640, 480, 'image/webp' ), array( $full['width'], $full['height'], $full['mime-type'] ) );
		$this->assertLessThan( (int) $meta['filesize'], $full['filesize'] );
		$this->assertStringEndsWith( '-full-webp.webp', (string) wp_get_attachment_image_url( $id, Media_Formats::FULL_WEBP ) );
		$this->assertArrayHasKey( Media_Formats::FULL_WEBP, apply_filters( 'image_size_names_choose', array() ) );

		$sizes = Media_Formats::sizes( $id );
		$names = array_column( $sizes, 'name' );
		$this->assertContains( 'full', $names );
		$this->assertContains( Media_Formats::FULL_WEBP, $names );
		$weights = array_column( $sizes, 'filesize' );
		$sorted  = $weights;
		sort( $sorted );
		$this->assertSame( $sorted, $weights, 'lightest first' );
		wp_delete_file( $file );
	}
}
