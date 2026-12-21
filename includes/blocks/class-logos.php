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
 * attachment (wp-image-<ID>); an image without either keeps the shared height. A vertical stack of logos (the product
 * logos of a footer column) shows them at one height instead: each image gets --leitvia-logo-share, its ratio over the
 * widest of the stack, and the theme gives it that share of the column width, so the widest fills the column and all
 * stand equally high. The stack gets --leitvia-logo-widest, the widest ratio, from which the theme takes the least width
 * of its column. A grid of cards or menu entries with one lockup each (a logo alone in its Logo row, as in
 * teaser-logo-cards, or an image with a height and no width, as in mega-menu-image-entries) shows them at one height
 * too: the grid gets --leitvia-logo-grid, the widest ratio of those lockups, and the theme holds each of them to the
 * height at which the widest fits its cell, so 12:1 and 16:1 stand equally high where the cells are narrow.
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
	 * Adds the scale to the images of a logo row or a marquee and the widest lockup to a grid. Runs on render_block.
	 *
	 * @param string               $content Rendered block.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function balance( string $content, array $block ): string {
		$name  = (string) ( $block['blockName'] ?? '' );
		$class = ' ' . (string) ( $block['attrs']['className'] ?? '' ) . ' ';
		if ( ! str_contains( $content, '<img' ) ) {
			return $content;
		}
		if ( 'leitvia/marquee' === $name || ( 'core/group' === $name && str_contains( $class, ' is-style-logos ' ) ) ) {
			$content = self::row( $content, $block );
		}
		return 'core/group' === $name && 'grid' === ( $block['attrs']['layout']['type'] ?? '' ) ? self::grid( $content, $block ) : $content;
	}

	/**
	 * Scale of the images of a logo row or a marquee, the share of each in a vertical stack.
	 *
	 * @param string               $content Rendered block.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	private static function row( string $content, array $block ): string {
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
		$cap    = $widths ? self::WIDEST * max( self::RATIO, array_sum( $widths ) / count( $widths ) ) : INF;
		$widest = 'vertical' === ( $block['attrs']['layout']['orientation'] ?? '' ) && array_filter( $scales ) ? max( array_column( array_filter( $scales ), 0 ) ) : 0;
		$tags   = new \WP_HTML_Tag_Processor( $content );
		// The stack itself learns the widest ratio, so the theme can give its column the width for a readable height.
		if ( $widest && $tags->next_tag() ) {
			$style = trim( (string) $tags->get_attribute( 'style' ) );
			$tags->set_attribute( 'style', ( '' !== $style ? rtrim( $style, ';' ) . ';' : '' ) . '--leitvia-logo-widest:' . round( $widest, 2 ) );
		}
		foreach ( $scales as $item ) {
			$tags->next_tag( array( 'tag_name' => 'img' ) );
			if ( null !== $item ) {
				[ $ratio, $scale ] = $item;
				// A very wide word mark (over LONG to one) would still come out about twice as wide as the others.
				$scale = round( $ratio > self::LONG ? min( $scale, $cap / $ratio ) : $scale, 2 );
				$style = trim( (string) $tags->get_attribute( 'style' ) );
				$share = $widest ? ';--leitvia-logo-share:' . round( $ratio / $widest, 3 ) : '';
				$tags->set_attribute( 'style', ( '' !== $style ? rtrim( $style, ';' ) . ';' : '' ) . '--leitvia-logo-scale:' . $scale . $share );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Names the widest lockup of a grid on the grid (--leitvia-logo-grid), so the theme holds every lockup of its cells
	 * to the height at which that one fits. Nothing changes in a grid without such images.
	 *
	 * @param string               $content Rendered grid.
	 * @param array<string, mixed> $block   Parsed grid.
	 */
	private static function grid( string $content, array $block ): string {
		$ratios = self::lockups( (array) ( $block['innerBlocks'] ?? array() ) );
		$tags   = new \WP_HTML_Tag_Processor( $content );
		if ( ! $ratios || ! $tags->next_tag() ) {
			return $content;
		}
		$style = trim( (string) $tags->get_attribute( 'style' ) );
		$tags->set_attribute( 'style', ( '' !== $style ? rtrim( $style, ';' ) . ';' : '' ) . '--leitvia-logo-grid:' . round( max( $ratios ), 2 ) );
		return $tags->get_updated_html();
	}

	/**
	 * Aspect ratios of the lockups below the given blocks: an image alone in a Logo row that is no vertical stack, and an
	 * image with a height but no width. A grid inside keeps its own.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return list<float>
	 */
	private static function lockups( array $blocks ): array {
		$ratios = array();
		foreach ( $blocks as $inner ) {
			$name     = (string) ( $inner['blockName'] ?? '' );
			$attrs    = (array) ( $inner['attrs'] ?? array() );
			$children = (array) ( $inner['innerBlocks'] ?? array() );
			if ( 'core/group' === $name && 'grid' === ( $attrs['layout']['type'] ?? '' ) ) {
				continue;
			}
			$alone = 'core/group' === $name && str_contains( ' ' . (string) ( $attrs['className'] ?? '' ) . ' ', ' is-style-logos ' ) && 'vertical' !== ( $attrs['layout']['orientation'] ?? '' ) && 1 === count( $children ) && 'core/image' === ( $children[0]['blockName'] ?? '' );
			$image = $alone ? $children[0] : ( 'core/image' === $name && ! empty( $attrs['height'] ) && empty( $attrs['width'] ) ? $inner : null );
			if ( null !== $image ) {
				// The saved img names its attachment (wp-image-<ID>), whose metadata has the size.
				$tags  = new \WP_HTML_Tag_Processor( (string) ( $image['innerHTML'] ?? '' ) );
				$ratio = $tags->next_tag( array( 'tag_name' => 'img' ) ) ? self::ratio( $tags ) : 0;
				if ( $ratio > 0 ) {
					$ratios[] = $ratio;
				}
				continue;
			}
			$ratios = array_merge( $ratios, self::lockups( $children ) );
		}
		return $ratios;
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
