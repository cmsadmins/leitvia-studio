<?php
/**
 * Optical balance of logo rows: each logo gets a height from its aspect ratio.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Logos of one height look unequal: a wide word mark covers four times the area of a square sign. In a group with the
 * block style Logo row (is-style-logos) and in leitvia/marquee each image gets --leitvia-logo-scale, the square root
 * of RATIO over its aspect ratio between MIN and MAX, which the stylesheets multiply with the shared height, so the
 * logos come close to one area; a word mark wider than LONG to one is held to WIDEST times the mean width of the others. The ratio comes from the width and height of the img, else from the metadata of its
 * attachment (wp-image-<ID>); an image without either keeps the shared height.
 */
final class Logos {

	/**
	 * Aspect ratio that keeps the shared height, as a word mark of three to one.
	 */
	public const RATIO = 3;

	/**
	 * Smallest and largest scale.
	 */
	public const MIN = 0.45;
	public const MAX = 1.25;

	/**
	 * A logo wider than LONG to one is at most WIDEST times as wide as the mean width of the other logos of its row, or
	 * of a mark of RATIO to one where they are narrower.
	 */
	public const LONG   = 6;
	public const WIDEST = 1.5;

	/**
	 * Adds the scale to the images of a logo row or a marquee. Runs on render_block.
	 *
	 * @param string               $content Rendered block.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function balance( string $content, array $block ): string {
		$name  = (string) ( $block['blockName'] ?? '' );
		$class = ' ' . (string) ( $block['attrs']['className'] ?? '' ) . ' ';
		if ( ! str_contains( $content, '<img' ) || ! ( 'leitvia/marquee' === $name || ( 'core/group' === $name && str_contains( $class, ' is-style-logos ' ) ) ) ) {
			return $content;
		}
		$scales = array();
		$tags   = new \WP_HTML_Tag_Processor( $content );
		while ( $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
			$ratio    = self::ratio( $tags );
			$scales[] = $ratio > 0 ? array( $ratio, max( self::MIN, min( self::MAX, sqrt( self::RATIO / $ratio ) ) ) ) : null;
		}
		// The mean width of the other logos; a row of only very wide marks keeps their scale.
		$widths = array();
		foreach ( array_filter( $scales ) as [ $ratio, $scale ] ) {
			if ( $ratio <= self::LONG ) {
				$widths[] = $ratio * $scale;
			}
		}
		// At least the width of a mark of RATIO to one, so a row of square signs does not shrink a word mark to a line.
		$cap  = $widths ? self::WIDEST * max( self::RATIO, array_sum( $widths ) / count( $widths ) ) : INF;
		$tags = new \WP_HTML_Tag_Processor( $content );
		foreach ( $scales as $item ) {
			$tags->next_tag( array( 'tag_name' => 'img' ) );
			if ( null !== $item ) {
				[ $ratio, $scale ] = $item;
				// A very wide word mark (over LONG to one) would still come out about twice as wide as the others.
				$scale = round( $ratio > self::LONG ? min( $scale, $cap / $ratio ) : $scale, 2 );
				$style = trim( (string) $tags->get_attribute( 'style' ) );
				$tags->set_attribute( 'style', ( '' !== $style ? rtrim( $style, ';' ) . ';' : '' ) . '--leitvia-logo-scale:' . $scale );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Width over height of the image at the cursor, 0 when unknown.
	 *
	 * @param \WP_HTML_Tag_Processor $tags Processor on an img.
	 */
	private static function ratio( \WP_HTML_Tag_Processor $tags ): float {
		$width  = (int) $tags->get_attribute( 'width' );
		$height = (int) $tags->get_attribute( 'height' );
		if ( ( ! $width || ! $height ) && preg_match( '/\bwp-image-(\d+)\b/', (string) $tags->get_attribute( 'class' ), $match ) ) {
			$meta   = wp_get_attachment_metadata( (int) $match[1] );
			$width  = (int) ( $meta['width'] ?? 0 );
			$height = (int) ( $meta['height'] ?? 0 );
		}
		return $width > 0 && $height > 0 ? $width / $height : 0.0;
	}
}
