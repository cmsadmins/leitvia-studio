<?php
/**
 * Inline code in the excerpts of core/post-excerpt.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * The excerpt of core/post-excerpt loses its tags: WordPress cuts it from the content, and the block cuts a written
 * excerpt to its excerptLength (wp_trim_words). The typography of WordPress (wptexturize) then turns --json of a code
 * into a dash and its straight quotes into curly ones. While the block takes its excerpt, the signs wptexturize changes
 * become numeric references inside code and kbd: they look the same and stay as written. Only where excerpts count
 * words; a count by characters would cut a reference in two.
 */
final class Excerpt_Code {

	/**
	 * Post excerpt blocks rendering right now.
	 *
	 * @var int
	 */
	private static int $depth = 0;

	/**
	 * Marks the start of a post excerpt block. Runs on render_block_data.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return array<string, mixed>
	 */
	public static function enter( array $block ): array {
		if ( 'core/post-excerpt' === ( $block['blockName'] ?? '' ) ) {
			++self::$depth;
		}
		return $block;
	}

	/**
	 * Marks the end of a post excerpt block. Runs on render_block_core/post-excerpt.
	 *
	 * @param string $html Block HTML.
	 */
	public static function leave( string $html ): string {
		self::$depth = max( 0, self::$depth - 1 );
		return $html;
	}

	/**
	 * Inside code and kbd of the content an excerpt is cut from, or of a written excerpt: - ' " ` . ( x as numeric
	 * references, tags and entities as they are. Runs on the_content after wptexturize and on get_the_excerpt after
	 * wp_trim_excerpt().
	 *
	 * @param string $content Content or written excerpt.
	 */
	public static function keep( string $content ): string {
		if ( 0 === self::$depth || ! doing_filter( 'get_the_excerpt' ) || 'words' !== wp_get_word_count_type() || ! preg_match( '#<(?:code|kbd)\b#i', $content ) ) {
			return $content;
		}
		$signs = static fn( array $sign ): string => 1 === strlen( $sign[0] ) ? '&#' . ord( $sign[0] ) . ';' : $sign[0];
		return (string) preg_replace_callback(
			'#(<(code|kbd)\b[^>]*>)(.*?)(</\2>)#is',
			static fn( array $found ): string => $found[1] . preg_replace_callback( '/<[^>]*>|&(?:#[0-9]+|#[xX][0-9a-fA-F]+|[a-zA-Z][a-zA-Z0-9]*);|[-\'"`.(x]/', $signs, $found[3] ) . $found[4],
			$content
		);
	}
}
