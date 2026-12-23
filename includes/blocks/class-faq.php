<?php
/**
 * FAQ: questions as core/details blocks, with FAQPage structured data.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

use LeitviaStudio\Gateway\Outline;

defined( 'ABSPATH' ) || exit;

/**
 * Reads question (summary text) and answer (the rest of the details element) from the rendered block and adds them to
 * one FAQPage node of Schema_Nodes. Google allows one FAQPage per page, so the FAQ blocks of a page share a node
 * (merge(), on leitvia_studio_schema_nodes). A group with the block style faq gives the same node from headings and
 * the text below them, open on the page (section()). With "one answer open at a time" the details elements of the block get a
 * shared name, which makes the browser close the others natively, also without JavaScript.
 */
final class Faq {

	/**
	 * Block style of core/group that makes its headings the questions of an FAQ (section(), headings()).
	 */
	public const STYLE = 'faq';

	/**
	 * Tags Google reads in an answer; everything else is stripped, its text stays.
	 */
	private const ANSWER_TAGS = array( 'h2', 'h3', 'h4', 'h5', 'h6', 'br', 'ol', 'ul', 'li', 'a', 'p', 'div', 'b', 'strong', 'i', 'em' );

	/**
	 * Runs on render_block_leitvia/faq.
	 *
	 * @param string               $content Rendered block HTML.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function render( string $content, array $block ): string {
		$attrs     = (array) ( $block['attrs'] ?? array() );
		$exclusive = ! empty( $attrs['exclusive'] );
		$schema    = false !== ( $attrs['schema'] ?? true ) && ( is_singular() || is_front_page() );
		$proc      = $exclusive || $schema ? \WP_HTML_Processor::create_fragment( $content ) : null;
		if ( null === $proc ) {
			return $content;
		}
		$name     = wp_unique_id( 'leitvia-faq-' );
		$entries  = array();
		$question = '';    // Text of the current summary.
		$answer   = '';    // HTML of the current answer.
		$nested   = 0;     // Open details elements, 1 inside a question of this block.
		$in_q     = false; // Inside the summary of a question.
		while ( $proc->next_token() ) {
			$type  = $proc->get_token_type();
			$tag   = '#tag' === $type ? $proc->get_tag() : '';
			$close = '#tag' === $type && $proc->is_tag_closer();
			if ( 'DETAILS' === $tag ) {
				$nested += $close ? -1 : 1;
				if ( ! $close && 1 === $nested ) {
					$question = '';
					$answer   = '';
					if ( $exclusive ) {
						$proc->set_attribute( 'name', $name );
					}
				} elseif ( 0 === $nested ) {
					$entries[] = array( $question, $answer );
				} elseif ( $nested > 0 ) {
					// Details inside an answer belong to the answer.
					$answer .= $proc->serialize_token();
				}
				continue;
			}
			if ( $nested < 1 ) {
				continue;
			}
			if ( 'SUMMARY' === $tag && 1 === $nested ) {
				$in_q = ! $close;
				continue;
			}
			if ( $in_q ) {
				$question .= '#text' === $type ? $proc->get_modifiable_text() : '';
			} elseif ( '#text' === $type || ( '#tag' === $type && ! in_array( $tag, array( 'SCRIPT', 'STYLE', 'TEMPLATE' ), true ) ) ) {
				$answer .= $proc->serialize_token();
			}
		}
		$html = $proc->get_updated_html();
		// A parser that gave up has not seen every question: no node is better than an incomplete one.
		if ( $schema && null === $proc->get_last_error() ) {
			$questions = self::questions( $entries );
			if ( $questions ) {
				Schema_Nodes::add(
					array(
						'@type'      => 'FAQPage',
						'mainEntity' => $questions,
					)
				);
			}
		}
		return $html;
	}

	/**
	 * A section of a pattern that provides the section kind faq of the contract (such as leitvia/content-faq of the theme,
	 * built of core/details without this block) gives the same FAQPage data from its visible questions: the theme runs
	 * without Studio and prints none itself. Sections with the FAQ block leave it to the block. Runs on
	 * render_block_core/group; the markup stays as it is.
	 *
	 * @param string               $content Rendered block HTML.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function section( string $content, array $block ): string {
		if ( self::marked( $block ) ) {
			if ( is_singular() || is_front_page() ) {
				$questions = self::questions( self::headings( $content ) );
				if ( $questions ) {
					Schema_Nodes::add(
						array(
							'@type'      => 'FAQPage',
							'mainEntity' => $questions,
						)
					);
				}
			}
			return $content;
		}
		$name = (string) ( $block['attrs']['metadata']['patternName'] ?? '' );
		if ( '' === $name || ! str_contains( $content, '<details' ) || str_contains( $content, 'wp-block-leitvia-faq' ) ) {
			return $content;
		}
		$data = leitvia_studio_contract()->data();
		foreach ( array_merge( (array) ( $data['patterns'] ?? array() ), (array) ( $data['studioPatterns'] ?? array() ), (array) ( $data['addonPatterns'] ?? array() ) ) as $pattern ) {
			if ( ( $pattern['slug'] ?? null ) === $name && in_array( 'faq', (array) ( $pattern['provides'] ?? array() ), true ) ) {
				self::render( $content, array( 'attrs' => array() ) );
				break;
			}
		}
		return $content;
	}

	/**
	 * Registers the block style faq of core/group: a group whose headings are questions, each answered by the blocks up
	 * to the next heading of its level, open on the page (see headings()). Runs on init.
	 */
	public static function register_style(): void {
		register_block_style(
			'core/group',
			array(
				'name'  => self::STYLE,
				'label' => __( 'FAQ: headings are questions', 'leitvia-studio' ),
			)
		);
	}

	/**
	 * Whether a parsed block is a group with the block style faq.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function marked( array $block ): bool {
		return 'core/group' === ( $block['blockName'] ?? '' ) && in_array( 'is-style-' . self::STYLE, explode( ' ', (string) ( $block['attrs']['className'] ?? '' ) ), true );
	}

	/**
	 * Questions and answers of a group with the block style faq: the questions are the headings of one level, the level
	 * of the first heading that ends with a question mark (else of the first heading), so a title of the section above
	 * them stays out; the answer of a question is the markup up to the next heading of its level or a higher one.
	 * Deeper headings belong to the answer. Nothing when the parser gives up.
	 *
	 * @param string $content Rendered group HTML.
	 * @return list<array{0: string, 1: string}>
	 */
	public static function headings( string $content ): array {
		$proc = \WP_HTML_Processor::create_fragment( $content );
		if ( null === $proc ) {
			return array();
		}
		$parts = array(); // Level (0 for markup between headings), heading text and HTML.
		$level = 0;
		$text  = '';
		$html  = '';
		while ( $proc->next_token() ) {
			$type = $proc->get_token_type();
			$tag  = '#tag' === $type ? (string) $proc->get_tag() : '';
			if ( preg_match( '/^H([1-6])$/', $tag, $match ) ) {
				if ( ! $proc->is_tag_closer() ) {
					$parts[] = array( 0, '', $html );
					$level   = (int) $match[1];
					$text    = '';
					$html    = $proc->serialize_token();
				} else {
					$parts[] = array( $level, $text, $html . $proc->serialize_token() );
					$level   = 0;
					$html    = '';
				}
				continue;
			}
			if ( $level && '#text' === $type ) {
				$text .= $proc->get_modifiable_text();
			}
			if ( '#text' === $type || ( '#tag' === $type && ! in_array( $tag, array( 'SCRIPT', 'STYLE', 'TEMPLATE' ), true ) ) ) {
				$html .= $proc->serialize_token();
			}
		}
		if ( null !== $proc->get_last_error() ) {
			return array();
		}
		$parts[] = array( 0, '', $html );
		$asked   = array_values( array_filter( $parts, static fn( array $part ): bool => $part[0] > 0 && str_ends_with( trim( $part[1] ), '?' ) ) );
		$first   = array_values( array_filter( $parts, static fn( array $part ): bool => $part[0] > 0 ) );
		$at      = (int) ( $asked[0][0] ?? $first[0][0] ?? 0 );
		$entries = array();
		$current = null;
		foreach ( $parts as list( $part_level, $part_text, $part_html ) ) {
			if ( $part_level > 0 && $part_level <= $at ) {
				if ( null !== $current ) {
					$entries[] = $current;
				}
				$current = $part_level === $at ? array( $part_text, '' ) : null;
				continue;
			}
			if ( null !== $current ) {
				$current[1] .= $part_html;
			}
		}
		if ( null !== $current ) {
			$entries[] = $current;
		}
		// An answer starts and ends inside wrappers of the group: their tags without a partner go.
		return array_map( static fn( array $entry ): array => array( $entry[0], force_balance_tags( $entry[1] ) ), $entries );
	}

	/**
	 * Question nodes; entries without question or answer text are left out.
	 *
	 * @param list<array{0: string, 1: string}> $entries Question text and answer HTML.
	 * @return list<array<string, mixed>>
	 */
	public static function questions( array $entries ): array {
		$allowed      = array_fill_keys( self::ANSWER_TAGS, array() );
		$allowed['a'] = array( 'href' => true );
		$questions    = array();
		foreach ( $entries as list( $question, $answer ) ) {
			// Blocks render before the shortcodes of the_content run: resolve them here, as the page shows them.
			$question = do_shortcode( (string) $question );
			$answer   = do_shortcode( (string) $answer );
			// One line each; non-breaking spaces stay, as in the table of contents.
			$question = Outline::one_line( $question );
			$answer   = Outline::one_line( wp_kses( $answer, $allowed ) );
			// Space around block tags carries no meaning; around inline tags (a, b, em) it stays.
			$answer = trim( (string) preg_replace( '#\s*(</?(?:p|div|ul|ol|li|h[2-6])>|<br ?/?>)\s*#', '$1', $answer ) );
			if ( '' === $question || '' === trim( wp_strip_all_tags( $answer ) ) ) {
				continue;
			}
			$questions[] = array(
				'@type'          => 'Question',
				'name'           => $question,
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $answer,
				),
			);
		}
		return $questions;
	}

	/**
	 * Joins all FAQPage nodes into the first one, without repeating a question (a block rendered twice on a request,
	 * for example in an excerpt and the content). Runs on leitvia_studio_schema_nodes.
	 *
	 * @param list<array<string, mixed>> $nodes Nodes.
	 * @return list<array<string, mixed>>
	 */
	public static function merge( array $nodes ): array {
		$first = null;
		foreach ( $nodes as $i => $node ) {
			if ( 'FAQPage' !== ( $node['@type'] ?? '' ) ) {
				continue;
			}
			if ( null === $first ) {
				$first = $i;
				continue;
			}
			$nodes[ $first ]['mainEntity'] = array_merge( (array) ( $nodes[ $first ]['mainEntity'] ?? array() ), (array) ( $node['mainEntity'] ?? array() ) );
			unset( $nodes[ $i ] );
		}
		if ( null !== $first ) {
			$seen                          = array();
			$nodes[ $first ]['mainEntity'] = array_values(
				array_filter(
					(array) ( $nodes[ $first ]['mainEntity'] ?? array() ),
					static function ( $question ) use ( &$seen ): bool {
						$key = is_array( $question ) ? (string) ( $question['name'] ?? '' ) : '';
						if ( isset( $seen[ $key ] ) ) {
							return false;
						}
						$seen[ $key ] = true;
						return true;
					}
				)
			);
		}
		return array_values( $nodes );
	}
}
