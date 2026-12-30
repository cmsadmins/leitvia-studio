<?php
/**
 * Deterministic content checks of the gateway.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

use LeitviaStudio\Blocks\Table_Of_Contents;
use LeitviaStudio\Lab\Token_Lint;
use LeitviaStudio\Model\Bindings;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Setting_Aliases;
use LeitviaStudio\Tokens\Contrast;

defined( 'ABSPATH' ) || exit;

/**
 * Checks of the registry checks with the scopes content and page. A check gets block markup and a context with post,
 * post_type and ability, and returns findings array( 'check', 'severity' => 'error'|'warning', 'block', 'message',
 * 'fix' ). The block is a leitviaId or a path ID such as p:0.2.1, '' for the page. The pipeline runs them before every
 * write, leitvia/audit-site on published content.
 */
final class Content_Checks {

	/**
	 * Link texts that say nothing without context.
	 */
	public const VAGUE_LINKS = array( 'click here', 'here', 'more', 'read more', 'learn more', 'hier', 'mehr', 'weiterlesen', 'mehr lesen', 'hier klicken' );

	/**
	 * Blocks whose images need alt text or a decorative mark.
	 */
	public const IMAGE_BLOCKS = array( 'core/image', 'core/cover', 'core/media-text', 'core/gallery' );

	/**
	 * Blocks that render nothing without a core/query block with a queryId around them, see Query_Filter.
	 */
	private const QUERY_BLOCKS = array( 'leitvia/query-filter', 'leitvia/load-more' );

	/**
	 * Icons that work as signs rather than symbols and may repeat in a section (repeated_icons()): quote marks of
	 * cards, check marks, arrows, plus and minus, rating stars.
	 */
	private const REPEATABLE_ICONS = array( 'quote', 'check', 'circle-check', 'arrow-right', 'chevron-right', 'external-link', 'plus', 'minus', 'x', 'star' );

	/**
	 * Ability to call next by the check that rejected a write.
	 */
	public const NEXT_ABILITY = array( 'leitvia/content-tokens' => 'leitvia/get-tokens' );

	/**
	 * Studio checks: name => scope and callback.
	 */
	private const CHECKS = array(
		'leitvia/headings'         => array( 'content', 'headings' ),
		'leitvia/alt-text'         => array( 'content', 'alt_text' ),
		'leitvia/link-text'        => array( 'content', 'link_text' ),
		'leitvia/block-validity'   => array( 'content', 'block_validity' ),
		'leitvia/unregistered'     => array( 'content', 'unregistered' ),
		'leitvia/shortcodes'       => array( 'content', 'shortcodes' ),
		'leitvia/image-height'     => array( 'content', 'image_height' ),
		'leitvia/anchors'          => array( 'content', 'anchors' ),
		'leitvia/content-tokens'   => array( 'content', 'tokens' ),
		'leitvia/content-contrast' => array( 'content', 'contrast' ),
		'leitvia/query-context'    => array( 'content', 'query_context' ),
		'leitvia/bindings'         => array( 'content', 'bindings' ),
		'leitvia/page-structure'   => array( 'page', 'page' ),
		'leitvia/template-parts'   => array( 'content', 'template_parts' ),
		'leitvia/repeated-icons'   => array( 'content', 'repeated_icons' ),
		'leitvia/sample-text'      => array( 'content', 'sample_text' ),
		'leitvia/placeholders'     => array( 'content', 'placeholders' ),
		'leitvia/ai-tells'         => array( 'content', 'ai_tells' ),
	);

	/**
	 * Shortest sample text sample_text() reports: shorter texts such as "Contact" or "Learn more" may stay on purpose.
	 */
	private const SAMPLE_MIN = 20;

	/**
	 * Patterns whose headings are the fixed outline of a legal text, such as the parts BITV 2.0 asks of an
	 * accessibility statement: sample_text() leaves their headings alone, their sample paragraphs not.
	 */
	public const FIXED_HEADINGS = array( 'leitvia/page-accessibility-statement' );

	/**
	 * Registers the checks. Runs on leitvia_studio_init.
	 *
	 * @param \LeitviaStudio\Extension\Studio $studio Studio.
	 */
	public static function register( \LeitviaStudio\Extension\Studio $studio ): void {
		$labels = array(
			'leitvia/headings'         => __( 'Heading structure', 'leitvia-studio' ),
			'leitvia/alt-text'         => __( 'Alternative text', 'leitvia-studio' ),
			'leitvia/link-text'        => __( 'Link text', 'leitvia-studio' ),
			'leitvia/block-validity'   => __( 'Block validity', 'leitvia-studio' ),
			'leitvia/unregistered'     => __( 'Blocks without a registered type', 'leitvia-studio' ),
			'leitvia/shortcodes'       => __( 'Shortcodes without a registered handler', 'leitvia-studio' ),
			'leitvia/image-height'     => __( 'Images with a fixed height', 'leitvia-studio' ),
			'leitvia/anchors'          => __( 'Links to anchors on the page', 'leitvia-studio' ),
			'leitvia/content-tokens'   => __( 'Design tokens in content', 'leitvia-studio' ),
			'leitvia/content-contrast' => __( 'Color pairs in content', 'leitvia-studio' ),
			'leitvia/query-context'    => __( 'Filters inside a query', 'leitvia-studio' ),
			'leitvia/bindings'         => __( 'Block bindings', 'leitvia-studio' ),
			'leitvia/page-structure'   => __( 'One h1 and landmarks', 'leitvia-studio' ),
			'leitvia/template-parts'   => __( 'Header, main and footer of a template', 'leitvia-studio' ),
			'leitvia/repeated-icons'   => __( 'The same icon twice in a section', 'leitvia-studio' ),
			'leitvia/sample-text'      => __( 'Sample text of a pattern left on the page', 'leitvia-studio' ),
			'leitvia/placeholders'     => __( 'Placeholders in square brackets', 'leitvia-studio' ),
			'leitvia/ai-tells'         => __( 'Marks of machine-written text', 'leitvia-studio' ),
		);
		foreach ( self::CHECKS as $name => [ $scope, $method ] ) {
			$studio->registry( 'checks' )->register(
				$name,
				array(
					'label'    => $labels[ $name ],
					'scope'    => $scope,
					'callback' => array( self::class, $method ),
				),
				'leitvia-studio'
			);
		}
	}

	/**
	 * Findings of all checks with the scopes content and page, as the pipeline collects them.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context post, post_type and ability.
	 * @return list<array<string, mixed>>
	 */
	public static function run( string $content, array $context ): array {
		$findings = array();
		foreach ( array( 'content', 'page' ) as $scope ) {
			foreach ( leitvia_studio()->registry( 'checks' )->all( array( 'scope' => $scope ) ) as $check ) {
				foreach ( (array) call_user_func( $check['callback'], $content, $context ) as $finding ) {
					if ( is_array( $finding ) ) {
						$findings[] = $finding + array(
							'check'    => $check['name'],
							'severity' => 'error',
						);
					}
				}
			}
		}
		return $findings;
	}

	/**
	 * Check leitvia/headings: no h1 when the template shows the title as h1, no skipped levels, no empty headings.
	 * Headings in an element with the attribute hidden do not count, such as the title of the error summary of
	 * leitvia/form-errors, which its render fills and its script shows.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function headings( string $content, array $context ): array {
		if ( ! self::applies( $context ) ) {
			return array();
		}
		$title_h1 = self::title_is_h1( self::template( $context ) );
		$previous = 1;
		$findings = array();
		foreach ( self::levels( $content ) as [ $id, $level, $inner, $rendered ] ) {
			$text = self::heading_text( $inner );
			if ( ! $rendered && ! self::has_text( $inner ) ) {
				$findings[] = self::finding( 'leitvia/headings', 'error', $id, __( 'The heading is empty.', 'leitvia-studio' ), __( 'Give the heading text or remove it.', 'leitvia-studio' ) );
			}
			if ( 1 === $level && $title_h1 ) {
				$findings[] = self::finding( 'leitvia/headings', 'error', $id, __( 'The template already shows the title as h1.', 'leitvia-studio' ), __( 'Use h2 for this heading.', 'leitvia-studio' ) );
			} elseif ( $level > $previous + 1 ) {
				/* translators: %d: heading level. */
				$findings[] = self::finding( 'leitvia/headings', 'error', $id, self::skip_message( $level, $text, $previous ), sprintf( __( 'Use h%d or add the missing level.', 'leitvia-studio' ), $previous + 1 ) );
			}
			$previous = $level;
		}
		return $findings;
	}

	/**
	 * Headings of a markup in order as block ID or path ID, level, inner markup and whether the server renders it.
	 * Headings in an element with the attribute hidden do not count; blocks that render a heading on the server count
	 * with the level of their attribute and no inner markup (the server renders the text, so it counts as given).
	 *
	 * @param string $content Block markup.
	 * @return \Generator<array{0: string, 1: int, 2: string, 3: bool}>
	 */
	private static function levels( string $content ): \Generator {
		/**
		 * Filters the blocks that render a heading on the server, by block name the attribute that holds its level (1
		 * to 6, the default of the block type when the attribute is missing). Their saved markup has no heading, so the
		 * check counts the level from the attribute, before the headings of the block's inner blocks.
		 *
		 * @param array<string, string> $blocks Attribute by block name.
		 */
		$dynamic = (array) apply_filters( 'leitvia_studio_heading_blocks', array() );
		foreach ( self::walk( $content ) as [ $block, $id ] ) {
			preg_match_all( '#<h([1-6])\b[^>]*>(.*?)</h\1>#is', self::without_hidden( self::html( $block ) ), $matches, PREG_SET_ORDER );
			$attribute = (string) ( $dynamic[ (string) $block['blockName'] ] ?? '' );
			if ( '' !== $attribute ) {
				$type  = \WP_Block_Type_Registry::get_instance()->get_registered( (string) $block['blockName'] );
				$level = (int) ( $block['attrs'][ $attribute ] ?? $type->attributes[ $attribute ]['default'] ?? 0 );
				array_unshift( $matches, array( '', (string) $level, '', true ) );
			}
			foreach ( $matches as $match ) {
				if ( (int) $match[1] >= 1 && (int) $match[1] <= 6 ) {
					yield array( (string) $id, (int) $match[1], (string) $match[2], ! empty( $match[3] ) );
				}
			}
		}
	}

	/**
	 * Message of a heading that skips a level, with its text where it has one.
	 *
	 * @param int    $level    Level of the heading.
	 * @param string $text     Text of the heading, '' for none.
	 * @param int    $previous Level of the heading before.
	 */
	private static function skip_message( int $level, string $text, int $previous ): string {
		return '' === $text
			/* translators: 1: heading level, 2: previous heading level. */
			? sprintf( __( 'Heading level h%1$d follows h%2$d and skips a level.', 'leitvia-studio' ), $level, $previous )
			/* translators: 1: heading level, 2: text of the heading, 3: previous heading level. */
			: sprintf( __( 'Heading level h%1$d "%2$s" follows h%3$d and skips a level.', 'leitvia-studio' ), $level, mb_substr( $text, 0, 60 ), $previous );
	}

	/**
	 * Text of a heading on one line, without tags.
	 *
	 * @param string $inner Markup inside the heading element.
	 */
	private static function heading_text( string $inner ): string {
		return Outline::one_line( wp_strip_all_tags( $inner ) );
	}

	/**
	 * Blocks of the state after whose heading skips a level only because something above it changed: the same heading
	 * (level and text) is in the state before as well. A section taken out above its subheadings, such as an h3 before
	 * the h4 that follow, makes them skip; when the next steps of the same change take those out too, nothing skips at
	 * the end. The pipeline counts these as warnings, so a change of several steps is not stopped half way.
	 *
	 * @param string $before Block markup before the write.
	 * @param string $after  Block markup after the write.
	 * @return array<string, list<string>> Messages of these skips (as in headings()) by block ID or path ID.
	 */
	public static function skips_from_above( string $before, string $after ): array {
		$had = array();
		foreach ( self::levels( $before ) as [ , $level, $inner ] ) {
			$had[ $level . '|' . self::heading_text( $inner ) ] = true;
		}
		$previous = 1;
		$blocks   = array();
		foreach ( self::levels( $after ) as [ $id, $level, $inner ] ) {
			$text = self::heading_text( $inner );
			if ( $level > $previous + 1 && isset( $had[ $level . '|' . $text ] ) ) {
				$blocks[ $id ][] = self::skip_message( $level, $text, $previous );
			}
			$previous = $level;
		}
		return $blocks;
	}

	/**
	 * Check leitvia/alt-text: every image of an image, cover, media and text or gallery block has alt text that is not
	 * the file name, or an empty alt marked as decorative, see decorative(). Images in classic content (freeform) count
	 * as decorative with role presentation or none, or aria-hidden true. An empty alt without the mark is a warning, and an
	 * error where an agent writes an image block into content (unmarked()).
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function alt_text( string $content, array $context ): array {
		if ( ! self::applies( $context ) ) {
			return array();
		}
		$findings = array();
		foreach ( self::walk( $content ) as [ $block, $id ] ) {
			$classic = in_array( $block['blockName'], array( null, 'core/freeform' ), true );
			if ( ! $classic && ! in_array( $block['blockName'], self::IMAGE_BLOCKS, true ) ) {
				continue;
			}
			$decorative = self::decorative( $block );
			$tags       = new \WP_HTML_Tag_Processor( self::html( $block ) );
			while ( $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
				$alt  = $tags->get_attribute( 'alt' );
				$alt  = is_string( $alt ) ? trim( $alt ) : $alt;
				$file = strtolower( (string) wp_basename( (string) wp_parse_url( (string) $tags->get_attribute( 'src' ), PHP_URL_PATH ) ) );
				if ( null === $alt ) {
					$findings[] = self::finding( 'leitvia/alt-text', 'error', $id, __( 'The image has no alt attribute.', 'leitvia-studio' ), $classic ? __( 'Describe what the image shows, or set an empty alt and role="presentation" if it only decorates.', 'leitvia-studio' ) : __( 'Describe what the image shows, or set an empty alt and mark the block as decorative.', 'leitvia-studio' ) );
				} elseif ( '' === $alt || true === $alt ) {
					$marked = $decorative || ( $classic && ( in_array( strtolower( trim( (string) $tags->get_attribute( 'role' ) ) ), array( 'presentation', 'none' ), true ) || 'true' === $tags->get_attribute( 'aria-hidden' ) ) );
					if ( ! $marked ) {
						$findings[] = self::finding( 'leitvia/alt-text', self::unmarked( $block, $context ), $id, __( 'The image has an empty alt but is not marked as decorative.', 'leitvia-studio' ), $classic ? __( 'Describe what the image shows, or set role="presentation" if it only decorates.', 'leitvia-studio' ) : __( 'Describe what the image shows, or set metadata.leitviaDecorative to true if it only decorates.', 'leitvia-studio' ) );
					}
				} elseif ( self::is_file_name( mb_strtolower( $alt ), $file ) ) {
					$findings[] = self::finding( 'leitvia/alt-text', 'error', $id, __( 'The alt text is a file name.', 'leitvia-studio' ), __( 'Describe what the image shows in a short sentence.', 'leitvia-studio' ) );
				}
			}
		}
		return $findings;
	}

	/**
	 * Whether an image block is marked decorative: metadata.leitviaDecorative, or the switch of the editor
	 * (isDecorative of core/image since WordPress 7.1).
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function decorative( array $block ): bool {
		return true === ( $block['attrs']['metadata']['leitviaDecorative'] ?? null ) || true === ( $block['attrs']['isDecorative'] ?? null );
	}

	/**
	 * Severity of an empty alt without the decorative mark: error for an image block an agent writes into content, which
	 * knows whether the image says something and can mark it; warning in the audit, in templates, for an import and the
	 * posts it brought, where old content comes with an empty alt, and for an alt a binding fills.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param array<string, mixed> $context Context.
	 */
	private static function unmarked( array $block, array $context ): string {
		$post = (int) ( $context['post'] ?? 0 );
		return 'core/image' === $block['blockName'] && Gateway::is_agent() && self::content_type( $context )
			&& ! in_array( $context['ability'] ?? '', array( 'leitvia/audit-site', Abilities\Import::NAME ), true )
			&& ( ! $post || '' === (string) get_post_meta( $post, Abilities\Import::SOURCE_META, true ) )
			&& '' === Block_Edit::binding( $block, 'alt' ) ? 'error' : 'warning';
	}

	/**
	 * Check leitvia/link-text: no empty links, no vague link texts without an accessible name, no href="#", no empty
	 * href and no link without href (a sample link of a pattern). A vague link text in a page of a legal kind
	 * (context kind imprint, privacy, terms or withdrawal) is a warning.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function link_text( string $content, array $context ): array {
		if ( ! self::applies( $context ) ) {
			return array();
		}
		$findings = array();
		// A legal text keeps its wording, so a vague link text there is only a warning.
		$legal = in_array( (string) ( $context['kind'] ?? '' ), Abilities\Build::LEGAL_TEMPLATE_KINDS, true );
		// The theme Leitvia gives the short call of a static card (paragraph leitvia-card-cta after the heading of the
		// card) that heading as hidden text on render, as core does for core/read-more with the post title.
		$named = has_filter( 'render_block_core/group', 'Leitvia\card_cta_target' ) ? self::card_calls( parse_blocks( $content ), 'p:' ) : array();
		foreach ( self::walk( $content ) as [ $block, $id ] ) {
			preg_match_all( '#<a\b([^>]*)>(.*?)</a>#is', self::html( $block ), $matches, PREG_SET_ORDER );
			foreach ( $matches as [ , $attributes, $inner ] ) {
				$tag = new \WP_HTML_Tag_Processor( '<a' . $attributes . '>' );
				$tag->next_tag();
				$label = trim( (string) $tag->get_attribute( 'aria-label' ) ) . trim( (string) $tag->get_attribute( 'aria-labelledby' ) );
				$text  = strtolower( trim( (string) preg_replace( array( '/\s+/u', '/[\s.:…»›>]+$/u' ), array( ' ', '' ), html_entity_decode( wp_strip_all_tags( $inner ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) );
				// A link a binding fills shows the bound value, not the saved one; audit-site checks it on the page.
				$href = '' === Block_Edit::binding( $block, 'url' ) ? $tag->get_attribute( 'href' ) : false;
				if ( '#' === trim( (string) $href ) ) {
					$findings[] = self::finding( 'leitvia/link-text', 'error', $id, __( 'The link points to "#" and goes nowhere.', 'leitvia-studio' ), __( 'Link to the real target, or use a button block for an action.', 'leitvia-studio' ) );
				} elseif ( true === $href || ( is_string( $href ) && '' === trim( $href ) ) ) {
					$findings[] = self::finding( 'leitvia/link-text', 'error', $id, __( 'The link has an empty address and goes nowhere.', 'leitvia-studio' ), __( 'Link to the real target, or use a button block for an action.', 'leitvia-studio' ) );
				} elseif ( null === $href ) {
					// The sample links and buttons of the theme patterns have no address (theme 1.2.59 and later).
					$findings[] = self::finding( 'leitvia/link-text', 'error', $id, __( 'The link has no address yet, it is a sample link of the pattern.', 'leitvia-studio' ), __( 'Link to the real target, or use a button block for an action.', 'leitvia-studio' ) );
				}
				if ( '' !== $label ) {
					continue;
				}
				if ( ! self::has_text( $inner ) && preg_match( '/<img\b/i', $inner ) ) {
					// A linked image names the link with its alt text.
					$findings[] = self::finding( 'leitvia/link-text', 'error', $id, __( 'The link holds only an image without alt text, so it has no text.', 'leitvia-studio' ), __( 'Give the image an alt text that names the target of the link with leitvia/set-alt-text (post, src with the address of the image, alt), or the link a text.', 'leitvia-studio' ) );
				} elseif ( ! self::has_text( $inner ) ) {
					$findings[] = self::finding( 'leitvia/link-text', 'error', $id, __( 'The link has no text.', 'leitvia-studio' ), __( 'Give the link a text that names its target.', 'leitvia-studio' ) );
				} elseif ( ! isset( $named[ $id ] ) && in_array( $text, self::VAGUE_LINKS, true ) ) {
					/* translators: %s: link text. */
					$findings[] = self::finding( 'leitvia/link-text', $legal ? 'warning' : 'error', $id, sprintf( __( 'The link text "%s" does not say where the link goes.', 'leitvia-studio' ), $text ), __( 'Name the target in the link text, for example "Read the pricing details".', 'leitvia-studio' ) );
				}
			}
		}
		return $findings;
	}

	/**
	 * IDs of the paragraphs with the class leitvia-card-cta that follow a heading (h2 to h6) or an image with alt text in
	 * the same group, inner blocks of earlier siblings included: the calls of static cards the theme names by that heading
	 * or alt text, see link_text().
	 *
	 * @param array<int|string, array<string, mixed>> $blocks Parsed blocks.
	 * @param string                                  $path   Path prefix.
	 * @return array<string, true>
	 */
	private static function card_calls( array $blocks, string $path ): array {
		$named   = array();
		$heading = false;
		foreach ( Block_Ids::blocks( $blocks ) as $index => $block ) {
			$id = Block_Ids::id( $block );
			$id = '' !== $id ? $id : $path . $index;
			if ( $heading && 'core/paragraph' === $block['blockName'] && str_contains( ' ' . ( $block['attrs']['className'] ?? '' ) . ' ', ' leitvia-card-cta ' ) ) {
				$named[ $id ] = true;
			}
			$named  += self::card_calls( (array) $block['innerBlocks'], $path . $index . '.' );
			$heading = $heading || (bool) preg_match( '#<h[2-6]\b|<img\b[^>]*\balt="[^"]#', serialize_block( $block ) );
		}
		return $named;
	}

	/**
	 * Check leitvia/block-validity: registered blocks only, no classic block outside classic content, no Custom HTML,
	 * no Base64 data, no deprecated catalog blocks (hidden from the inserter without a parent), and Studio blocks render
	 * without errors; in a template blocks that take the post from their context are not rendered.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function block_validity( string $content, array $context ): array {
		if ( ! self::applies( $context ) ) {
			return array();
		}
		$classic  = ! has_blocks( $content );
		$types    = \WP_Block_Type_Registry::get_instance();
		$catalog  = array_column( \LeitviaStudio\Blocks\Catalog::get(), null, 'name' );
		$findings = array();
		$add      = static function ( string $id, string $message, string $fix, string $severity = 'error' ) use ( &$findings ): void {
			$findings[] = self::finding( 'leitvia/block-validity', $severity, $id, $message, $fix );
		};
		foreach ( self::walk( $content ) as [ $block, $id ] ) {
			$name = (string) $block['blockName'];
			if ( ( '' === $name || 'core/freeform' === $name ) && ! $classic ) {
				$add( $id, __( 'Classic content outside a classic post.', 'leitvia-studio' ), __( 'Use paragraph, heading, list and image blocks instead.', 'leitvia-studio' ) );
				continue;
			}
			if ( preg_match( '/data:[^,"\'\s]*;base64/i', self::html( $block ) . wp_json_encode( $block['attrs'] ) ) ) {
				$add( $id, __( 'The block holds Base64 data.', 'leitvia-studio' ), __( 'Upload the file to the media library and link it.', 'leitvia-studio' ) );
			}
			if ( '' === $name || 'core/freeform' === $name ) {
				continue;
			}
			if ( 'core/html' === $name ) {
				$add( $id, __( 'Custom HTML blocks are not open to agents.', 'leitvia-studio' ), __( 'Use registered blocks from leitvia/list-blocks.', 'leitvia-studio' ) );
				continue;
			}
			// In content an unknown type is a warning of leitvia/unregistered, so a migration can go step by step.
			if ( ! $types->is_registered( $name ) && ! self::content_type( $context ) ) {
				/* translators: %s: block name. */
				$add( $id, sprintf( __( 'The block %s is not registered.', 'leitvia-studio' ), $name ), __( 'Use a block from leitvia/list-blocks, or activate the plugin that provides it.', 'leitvia-studio' ) );
				continue;
			}
			if ( ! $types->is_registered( $name ) ) {
				continue;
			}
			$entry = $catalog[ $name ] ?? null;
			if ( $entry && false === ( $entry['supports']['inserter'] ?? true ) && ! $entry['parent'] && ! $entry['ancestor'] ) {
				/* translators: %s: block name. */
				$add( $id, sprintf( __( 'The block %s is deprecated.', 'leitvia-studio' ), $name ), __( 'Replace it with a block from leitvia/list-blocks.', 'leitvia-studio' ), 'warning' );
			}
			// In a template a block that takes the post from its context (a product gallery, the add to cart form) has no
			// post to render with; it renders on each request with the post of the page, so the render check skips it.
			$type       = $types->get_registered( $name );
			$contextual = ! self::content_type( $context ) && $type && in_array( 'postId', $type->get_uses_context(), true );
			if ( $entry && 'core' !== $entry['owner'] && ! $contextual && ! self::renders( $block ) ) {
				/* translators: %s: block name. */
				$add( $id, sprintf( __( 'The block %s fails to render with these attributes.', 'leitvia-studio' ), $name ), __( 'Check the attributes against leitvia/list-blocks.', 'leitvia-studio' ) );
			}
			if ( $entry && $type && 'core' !== $entry['owner'] && ! $type->is_dynamic() ) {
				// A saved block renders its markup and nothing else: an empty one shows nothing, and core reads attributes with a source from the HTML, never from the comment.
				$own     = trim( implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) ) );
				$sourced = array_filter( (array) ( $entry['attributes']['properties'] ?? array() ), static fn( array $property ): bool => isset( $property['source'] ) );
				if ( '' === $own || array_intersect_key( (array) $block['attrs'], $sourced ) ) {
					/* translators: %s: block name. */
					$add( $id, sprintf( __( 'The block %s keeps its content in its saved HTML: attributes alone render nothing.', 'leitvia-studio' ), $name ), __( 'Write the block as in its example in leitvia/list-blocks, or use a pattern that holds it.', 'leitvia-studio' ) );
				}
			}
		}
		return $findings;
	}

	/**
	 * Check leitvia/unregistered: blocks whose type is not registered (blocks of a plugin that is gone, such as acf/*,
	 * or a placeholder core/missing with the name of the lost type) and that render nothing: their content disappears
	 * from the page without a trace. Core prints the saved HTML of a block without a type, so one that keeps its text
	 * there (tadv/classic-paragraph of Advanced Editor Tools) still shows it and is not reported; only blocks whose
	 * render has no text and no media count (silent()). One warning per content with code leitvia_unregistered_block and the types with their
	 * count, never a rejection: a migration can write such content and rebuild it step by step. Templates and template
	 * parts keep the error of leitvia/block-validity. Classic content (core/freeform) is not counted.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function unregistered( string $content, array $context ): array {
		if ( ! self::applies( $context ) || ! self::content_type( $context ) ) {
			return array();
		}
		$findings = array();
		foreach ( self::walk( $content ) as [ $block, $id ] ) {
			if ( \LeitviaStudio\Model\Building_Block_Views::unmet( $block ) ) {
				/* translators: %s: pattern name. */
				$findings[] = array( 'code' => 'leitvia_hidden_section' ) + self::finding( 'leitvia/hidden-section', 'warning', (string) $id, sprintf( __( 'Visitors do not see this section: the content the pattern %s shows is not on the site.', 'leitvia-studio' ), (string) $block['attrs']['metadata']['patternName'] ), __( 'Set up its building block (leitvia/list-building-blocks), set postType of its lists to content the site has, or use another pattern.', 'leitvia-studio' ) );
			}
		}
		[ $types, $first ] = self::scan_unregistered( $content, true );
		if ( ! $types ) {
			return $findings;
		}
		$list = implode( ', ', array_map( static fn( string $name, int $count ): string => $name . ' (' . $count . ')', array_keys( $types ), $types ) );
		return array_merge(
			$findings,
			array(
				array(
					'code'  => 'leitvia_unregistered_block',
					'types' => $types,
				) + self::finding(
					'leitvia/unregistered',
					'warning',
					$first,
					/* translators: %s: block types with their count, for example acf/hero (2). */
					sprintf( __( 'Blocks of types that are not registered render nothing: %s.', 'leitvia-studio' ), $list ),
					__( 'Activate the plugin that provides them, or rebuild their content with blocks from leitvia/list-blocks; the text is in their saved HTML.', 'leitvia-studio' )
				),
			)
		);
	}

	/**
	 * Block types of the content that are not registered, with their count, in order of appearance; a core/missing
	 * block counts as the type it stands for.
	 *
	 * @param string $content Block markup.
	 * @return array<string, int>
	 */
	public static function unregistered_types( string $content ): array {
		return self::scan_unregistered( $content )[0];
	}

	/**
	 * The types of unregistered_types() and the ID of the first such block, '' for none.
	 *
	 * @param string $content Block markup.
	 * @param bool   $silent  Only blocks that render nothing (silent()).
	 * @return array{0: array<string, int>, 1: string}
	 */
	private static function scan_unregistered( string $content, bool $silent = false ): array {
		$registry = \WP_Block_Type_Registry::get_instance();
		$types    = array();
		$first    = '';
		foreach ( self::walk( $content ) as [ $block, $id ] ) {
			$name = (string) $block['blockName'];
			if ( 'core/missing' === $name ) {
				$name = (string) ( $block['attrs']['originalName'] ?? 'core/missing' );
			} elseif ( '' === $name || 'core/freeform' === $name || $registry->is_registered( $name ) ) {
				continue;
			}
			if ( $silent && ! self::silent( $block ) ) {
				continue;
			}
			$first          = '' === $first ? (string) $id : $first;
			$types[ $name ] = ( $types[ $name ] ?? 0 ) + 1;
		}
		return array( $types, $first );
	}

	/**
	 * Whether a block renders no text and no media (image, video, audio, iframe, svg), such as a block of a plugin that
	 * is gone and saved no HTML. A render that fails counts as nothing.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function silent( array $block ): bool {
		try {
			$html = render_block( $block );
		} catch ( \Throwable $e ) {
			return true;
		}
		return ! self::has_text( $html ) && ! preg_match( '/<(?:img|picture|video|audio|iframe|svg)\b/i', $html );
	}

	/**
	 * Check leitvia/shortcodes: shortcodes no plugin handles (rests of page builders such as [vc_row], [us_btn],
	 * [et_pb_section] or [fusion_text]) show as text on the page. One warning per content with code
	 * leitvia_unknown_shortcode and the shortcodes with the block they stand in, never a rejection: a migration can
	 * write such content and rebuild it step by step. Templates and template parts are not checked.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function shortcodes( string $content, array $context ): array {
		if ( ! self::applies( $context ) || ! self::content_type( $context ) ) {
			return array();
		}
		$found = self::unknown_shortcodes( $content );
		if ( ! $found ) {
			return array();
		}
		$list = implode( ', ', array_map( static fn( array $shortcode ): string => '[' . $shortcode['name'] . '] (' . $shortcode['block'] . ')', $found ) );
		return array(
			array(
				'code'       => 'leitvia_unknown_shortcode',
				'shortcodes' => $found,
			) + self::finding(
				'leitvia/shortcodes',
				'warning',
				$found[0]['block'],
				/* translators: %s: shortcodes with the ID of their block, for example [vc_row] (p:0). */
				sprintf( __( 'Shortcodes that no plugin handles show as text: %s.', 'leitvia-studio' ), $list ),
				__( 'Rebuild their content with blocks from leitvia/list-blocks and remove the shortcodes, or activate the plugin that provides them.', 'leitvia-studio' )
			),
		);
	}

	/**
	 * Text in square brackets that starts with a capital letter, such as [IBAN] or [Register court and number]: kits and
	 * patterns mark with it what the person still has to fill in. A block bound to a site setting counts with the value
	 * it shows. Code and preformatted blocks are skipped, so are text in <code> and <pre>, shortcodes (lower case) and
	 * escaped [[name]]. A warning per block, also for a shortcode block that still holds [shortcode] of an insert
	 * without text.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function placeholders( string $content, array $context ): array {
		$findings = self::field_placeholders( $context );
		if ( ! self::applies( $context ) || ( ! str_contains( $content, '[' ) && ! str_contains( $content, '"leitvia/setting"' ) ) ) {
			return $findings;
		}
		foreach ( self::walk( $content ) as [ $block, $id ] ) {
			if ( in_array( $block['blockName'], array( 'core/code', 'core/preformatted' ), true ) ) {
				continue;
			}
			// A shortcode block inserted without text (Block_Edit) waits for the shortcode of a plugin.
			if ( 'core/shortcode' === $block['blockName'] && '[shortcode]' === trim( (string) $block['innerHTML'] ) && ! shortcode_exists( 'shortcode' ) ) {
				$findings[] = self::finding( 'leitvia/placeholders', 'warning', (string) $id, __( 'The shortcode block still holds the placeholder [shortcode].', 'leitvia-studio' ), __( 'Put the shortcode of the plugin in with leitvia/update-block (text), replace the block with the block of the plugin (replace), or remove it.', 'leitvia-studio' ) );
				continue;
			}
			$html = str_contains( (string) wp_json_encode( $block['attrs']['metadata']['bindings'] ?? array() ), '"leitvia/setting"' ) ? render_block( $block ) : self::html( $block );
			// Text in <code> and <pre> is code a text explains, such as the section [Init] of a configuration.
			$html = (string) preg_replace( '#<(code|pre)\b[^>]*>.*?</\1>#is', '', $html );
			$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( preg_match_all( '/(?<!\[)\[(\p{Lu}[^\[\]\n]{0,60})\](?!\])/u', $text, $matches ) ) {
				$findings[] = self::finding(
					'leitvia/placeholders',
					'warning',
					(string) $id,
					/* translators: %s: list of placeholders such as [IBAN] */
					sprintf( __( 'A placeholder is still on the page: %s.', 'leitvia-studio' ), '[' . implode( '], [', array_unique( $matches[1] ) ) . ']' ),
					__( 'Write the real value: a placeholder from a site setting with leitvia/update-site-values, any other with leitvia/update-block.', 'leitvia-studio' )
				);
			}
		}
		return $findings;
	}

	/**
	 * Check leitvia/ai-tells: text and alt texts of a block, and title and excerpt from the context (texts), carry marks
	 * readers take for machine-written, see Ai_Tells. Code is skipped, so are legal texts, whose wording is not the
	 * business of an agent. A warning per block that holds nothing back (Pipeline::write()): the words may be meant.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function ai_tells( string $content, array $context ): array {
		if ( ! self::applies( $context ) || in_array( (string) ( $context['kind'] ?? '' ), Autonomy::LEGAL_PAGES, true ) ) {
			return array();
		}
		$texts = array( '' => implode( "\n", array_filter( (array) ( $context['texts'] ?? array() ), 'is_string' ) ) );
		foreach ( self::walk( $content ) as [ $block, $id ] ) {
			if ( in_array( $block['blockName'], array( 'core/code', 'core/preformatted', 'core/shortcode', 'core/html' ), true ) ) {
				continue;
			}
			$html = (string) preg_replace( array( '#<(code|pre|kbd|script|style)\b[^>]*>.*?</\1>#is', '/<img\b[^>]*?\balt="([^"]*)"[^>]*>/i' ), array( ' ', "\n$1\n" ), self::html( $block ) );
			// Cells and lines stay apart, so a cell that holds only a hyphen joins no sentence.
			$texts[ $id ] = html_entity_decode( wp_strip_all_tags( (string) preg_replace( '#<(?:br|/?(?:p|li|t[dhr]|d[dt]|h[1-6]|figcaption|cite))\b[^>]*>#i', "\n", $html ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		$findings = array();
		foreach ( $texts as $id => $text ) {
			$marks = Ai_Tells::marks( $text );
			if ( $marks ) {
				/* translators: %s: quoted places in the text. */
				$findings[] = self::finding( 'leitvia/ai-tells', 'warning', (string) $id, sprintf( __( 'The text reads as machine-written here: %s.', 'leitvia-studio' ), Ai_Tells::shown( $marks ) ), Ai_Tells::fix() );
			}
		}
		return $findings;
	}

	/**
	 * Placeholders in the text fields of an entry of the content model (such as the short text of a dish that a menu
	 * shows), one warning per entry with the field keys; '' as block, since they live outside the content.
	 *
	 * @param array<string, mixed> $context Context with post and post_type.
	 * @return list<array<string, mixed>>
	 */
	private static function field_placeholders( array $context ): array {
		$post   = (int) ( $context['post'] ?? 0 );
		$fields = (array) ( Model::current()['postTypes'][ (string) ( $context['post_type'] ?? '' ) ]['fields'] ?? array() );
		$found  = array();
		$keys   = array();
		foreach ( $post ? $fields : array() as $key => $field ) {
			if ( ! in_array( $field['type'] ?? '', array( 'text', 'textarea' ), true ) ) {
				continue;
			}
			if ( preg_match_all( '/(?<!\[)\[(\p{Lu}[^\[\]\n]{0,60})\](?!\])/u', (string) get_post_meta( $post, (string) $key, true ), $matches ) ) {
				$found  = array_merge( $found, $matches[1] );
				$keys[] = (string) $key;
			}
		}
		if ( ! $found ) {
			return array();
		}
		return array(
			array( 'fields' => $keys ) + self::finding(
				'leitvia/placeholders',
				'warning',
				'',
				/* translators: 1: list of placeholders such as [IBAN], 2: field keys such as summary. */
				sprintf( __( 'A placeholder is still in the fields of this entry: %1$s (%2$s).', 'leitvia-studio' ), '[' . implode( '], [', array_unique( $found ) ) . ']', implode( ', ', $keys ) ),
				__( 'Write the real value into the field with leitvia/update-content (fields).', 'leitvia-studio' )
			),
		);
	}

	/**
	 * Shortcodes of the content that are not registered, once per name and block, in order of appearance. Counted are
	 * shortcodes as page builders write them: with attributes, closing ([/vc_row]), self-closing or with an underscore
	 * in the name; a placeholder such as [date] or [Organization name] and escaped [[name]] are not. Code and
	 * preformatted blocks show code and are skipped.
	 *
	 * @param string $content Block markup.
	 * @return list<array{name: string, block: string}>
	 */
	public static function unknown_shortcodes( string $content ): array {
		$found = array();
		foreach ( self::walk( $content ) as [ $block, $id ] ) {
			if ( in_array( $block['blockName'], array( 'core/code', 'core/preformatted' ), true ) ) {
				continue;
			}
			// Shortcodes inside <code> and <pre> are examples a text explains, not rests of a builder.
			$html = (string) preg_replace( '#<(code|pre)\b[^>]*>.*?</\1>#is', '', self::html( $block ) );
			preg_match_all( '#(?<!\[)\[(/?)([a-z][a-z0-9_-]*)(\s+[a-z_-]+\s*=|\s*/\]|\])#', $html, $matches, PREG_SET_ORDER );
			foreach ( $matches as [ , $closing, $name, $rest ] ) {
				$builder = '' !== $closing || ']' !== $rest || str_contains( $name, '_' );
				$key     = $name . '|' . $id;
				if ( $builder && ! isset( $found[ $key ] ) && ! shortcode_exists( $name ) ) {
					$found[ $key ] = array(
						'name'  => $name,
						'block' => (string) $id,
					);
				}
			}
		}
		return array_values( $found );
	}

	/**
	 * Registered shortcodes in the content as [name], once each; shortcodes in code and preformatted blocks are examples.
	 *
	 * @param string $content Block markup.
	 * @return list<string>
	 */
	private static function plugin_shortcodes( string $content ): array {
		$found = array();
		foreach ( self::walk( $content ) as [ $block ] ) {
			if ( in_array( $block['blockName'], array( 'core/code', 'core/preformatted' ), true ) ) {
				continue;
			}
			preg_match_all( '#(?<!\[)\[([a-z][a-z0-9_-]*)[\s/\]]#', self::html( $block ), $matches );
			foreach ( $matches[1] as $name ) {
				if ( shortcode_exists( $name ) ) {
					$found[ '[' . $name . ']' ] = true;
				}
			}
		}
		return array_keys( $found );
	}

	/**
	 * Check leitvia/image-height: an image block with a height but no aspectRatio stretches the image to that box;
	 * migrations often bring both sizes of the old page. A warning with code leitvia_image_fixed_height per block.
	 * Templates and template parts are not checked.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function image_height( string $content, array $context ): array {
		if ( ! self::applies( $context ) || ! self::content_type( $context ) ) {
			return array();
		}
		$findings = array();
		foreach ( self::walk( $content ) as [ $block, $id ] ) {
			$attrs = (array) $block['attrs'];
			if ( 'core/image' === $block['blockName'] && isset( $attrs['height'] ) && '' !== (string) $attrs['height'] && empty( $attrs['aspectRatio'] ) ) {
				$findings[] = array( 'code' => 'leitvia_image_fixed_height' ) + self::finding(
					'leitvia/image-height',
					'warning',
					(string) $id,
					__( 'The image has a height but no aspect ratio and may be stretched.', 'leitvia-studio' ),
					__( 'Remove height (and width) so the image keeps its own proportions, or set aspectRatio with scale cover for a crop.', 'leitvia-studio' )
				);
			}
		}
		return $findings;
	}

	/**
	 * Check leitvia/repeated-icons: within one top-level section every decorative icon block (leitvia/icon without a
	 * label) shows another icon, signs such as quote marks and arrows aside (REPEATABLE_ICONS). Steps, areas and cards made with repeat copy the icon of their model, and a mark above
	 * the steps easily shares the icon of a step; both read as the same symbol twice. A warning at the second icon.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function repeated_icons( string $content, array $context ): array {
		if ( ! self::applies( $context ) ) {
			return array();
		}
		$findings = array();
		foreach ( Block_Ids::blocks( parse_blocks( $content ) ) as $index => $section ) {
			$seen = array();
			foreach ( self::walk_blocks( array( $section ), 'p:', null ) as [ $block, $id ] ) {
				$attrs = (array) $block['attrs'];
				$icon  = (string) ( $attrs['icon'] ?? 'star' );
				if ( 'leitvia/icon' !== $block['blockName'] || '' !== trim( (string) ( $attrs['label'] ?? '' ) ) || in_array( $icon, self::REPEATABLE_ICONS, true ) ) {
					continue;
				}
				$id = str_starts_with( (string) $id, 'p:0' ) ? 'p:' . $index . substr( (string) $id, 3 ) : (string) $id;
				if ( isset( $seen[ $icon ] ) ) {
					$findings[] = self::finding(
						'leitvia/repeated-icons',
						'warning',
						$id,
						/* translators: 1: icon name, 2: block ID of the first block with the icon. */
						sprintf( __( 'The icon %1$s already stands at %2$s in the same section.', 'leitvia-studio' ), $icon, $seen[ $icon ] ),
						__( 'Give each step, area or card an icon of its own with leitvia/update-block, attribute icon; names from leitvia/list-blocks.', 'leitvia-studio' )
					);
					continue;
				}
				$seen[ $icon ] = $id;
			}
		}
		return $findings;
	}

	/**
	 * Check leitvia/sample-text: a section composed from a pattern (metadata.patternName of its root block) still holds a
	 * text of that pattern word for word, such as the sample name below a quote (its citation) or a sample sentence an
	 * edit left out. Each block counts with its own text, without its inner blocks, from SAMPLE_MIN characters; texts a
	 * binding fills do not count, nor a text with a link whose target is not the one of the pattern, nor a text an edit
	 * sent word for word as it stood (metadata.leitviaOwnText, see Block_Edit::apply()), nor the headings of the patterns of
	 * FIXED_HEADINGS. A warning per block: the
	 * page may keep a sample text on purpose. Patterns that show
	 * posts of the site (a query, such as the related news of the theme) are left out: their heading is the standard
	 * label of what they list, not a sample to replace. So are patterns whose texts are the content of the site rather
	 * than samples of the pattern author: registered with sampleText false (register_block_pattern()), or left out by the
	 * filter leitvia_studio_pattern_sample_text.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function sample_text( string $content, array $context ): array {
		if ( ! self::applies( $context ) || ! str_contains( $content, '"patternName"' ) ) {
			return array();
		}
		$plain = static fn( array $block ): string => trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( self::html( $block ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		// The target of a text with a link counts as well: a button that kept its sample words but got a real target is done.
		$target   = static function ( array $block ): string {
			$tags = new \WP_HTML_Tag_Processor( self::html( $block ) );
			return $tags->next_tag( array( 'tag_name' => 'a' ) ) ? trim( (string) $tags->get_attribute( 'href' ) ) : '';
		};
		$registry = \WP_Block_Patterns_Registry::get_instance();
		$findings = array();
		foreach ( Block_Ids::blocks( parse_blocks( $content ) ) as $index => $section ) {
			$pattern = $registry->get_registered( (string) ( $section['attrs']['metadata']['patternName'] ?? '' ) );
			/**
			 * Filters whether the texts of a pattern are samples a page should replace (leitvia/sample-text). False for a
			 * pattern whose texts an add-on writes as the content of the site, such as the sections of an imported kit.
			 *
			 * @param bool                 $sample  Whether the pattern holds sample texts; false when registered with sampleText false.
			 * @param string               $name    Pattern name.
			 * @param array<string, mixed> $pattern Registered pattern.
			 */
			if ( ! $pattern || preg_match( '/<!-- wp:(query|latest-posts)\b/', (string) $pattern['content'] ) || ! apply_filters( 'leitvia_studio_pattern_sample_text', false !== ( $pattern['sampleText'] ?? true ), (string) $pattern['name'], $pattern ) ) {
				continue;
			}
			$samples = array();
			foreach ( self::walk_blocks( parse_blocks( (string) $pattern['content'] ), 'p:' ) as [ $block ] ) {
				$text = $plain( $block );
				if ( mb_strlen( $text ) >= self::SAMPLE_MIN ) {
					$samples[ $text ][ $target( $block ) ] = true;
				}
			}
			foreach ( $samples ? self::walk_blocks( array( $section ), 'p:' ) : array() as [ $block, $id ] ) {
				$fixed = 'core/heading' === $block['blockName'] && in_array( (string) $pattern['name'], self::FIXED_HEADINGS, true );
				if ( $fixed || ! empty( $block['attrs']['metadata']['bindings'] ) || ! empty( $block['attrs']['metadata']['leitviaOwnText'] ) || ! isset( $samples[ $plain( $block ) ][ $target( $block ) ] ) ) {
					continue;
				}
				$id         = str_starts_with( (string) $id, 'p:0' ) ? 'p:' . $index . substr( (string) $id, 3 ) : (string) $id;
				$findings[] = self::finding(
					'leitvia/sample-text',
					'warning',
					$id,
					'core/quote' === $block['blockName']
						? __( 'The citation below this quote is still the sample of the pattern.', 'leitvia-studio' )
						: __( 'This text is still the sample text of the pattern.', 'leitvia-studio' ),
					__( 'Write the real text with leitvia/update-block (text, for a quote its citation), or send text "" to empty a citation. A text that is meant as it stands: send it once more as text, word for word, and the check leaves it.', 'leitvia-studio' )
				);
			}
		}
		return $findings;
	}

	/**
	 * Codes of findings that are notes: reported with the write, they hold nothing back (Pipeline::write()).
	 */
	public const NOTE_CODES = array( 'leitvia_anchor_of_plugin', 'leitvia_h1_of_plugin' );

	/**
	 * Ids a link may point to that the template gives the page, not the content.
	 */
	public const PAGE_IDS = array( 'top', 'main', 'content', 'wp--skip-link--target', 'comments', 'respond', 'leitvia-consent' );

	/**
	 * Check leitvia/anchors: a link to #anchor has to find its anchor in the part of the post it stands in. In a post
	 * split into parts (core/nextpage) an anchor of another part gives leitvia_anchor_other_part; a write gives such
	 * links the path of the part (see Normalize), so the warning names links of stored blocks, drafts and posts on a site
	 * with plain permalinks; the fix names the path. An anchor in no part gives leitvia_anchor_missing. Anchors are the
	 * ids saved in the content and the ids the table of contents gives headings. A link to an anchor on another page of
	 * the site (/path/#anchor or the full address) gives leitvia_anchor_missing_elsewhere with the target post when that
	 * page has no such anchor (anchor_elsewhere()). Templates and template parts are not checked.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function anchors( string $content, array $context ): array {
		if ( ! self::applies( $context ) || ! self::content_type( $context ) || ! str_contains( $content, '#' ) ) {
			return array();
		}
		// The content being written, under the ID of its post: a link to the address of the post itself (/page/#part)
		// is checked against the new content, not against the saved one (anchor_elsewhere()).
		$post     = Normalize::parts_post( $content, (int) ( $context['post'] ?? 0 ) ) ?? new \WP_Post(
			(object) array(
				'ID'           => (int) ( $context['post'] ?? 0 ),
				'post_content' => $content,
				'filter'       => 'raw',
			)
		);
		$findings = array();
		$part     = 1;
		foreach ( self::walk( $content ) as [ $block, $id ] ) {
			$html  = self::html( $block );
			$part += substr_count( $html, '<!--nextpage-->' );
			$tags  = new \WP_HTML_Tag_Processor( $html );
			while ( str_contains( $html, '#' ) && $tags->next_tag( array( 'tag_name' => 'a' ) ) ) {
				$href = (string) $tags->get_attribute( 'href' );
				if ( ! str_starts_with( $href, '#' ) ) {
					$elsewhere = self::anchor_elsewhere( $href, $post, (string) $id );
					$findings  = $elsewhere ? array_merge( $findings, array( $elsewhere ) ) : $findings;
					continue;
				}
				$anchor = ltrim( $href, '#' );
				if ( '' === $anchor || in_array( $anchor, self::PAGE_IDS, true ) ) {
					continue;
				}
				$found = Table_Of_Contents::anchor_part( $post, $anchor );
				if ( $found === $part ) {
					continue;
				}
				if ( 0 === $found && self::plugin_output( $post ) ) {
					$findings[] = self::anchor_of_plugin( $anchor, (string) $id, $post->ID );
					continue;
				}
				$address    = 0 === $found ? '' : Normalize::part_address( $post, $anchor );
				$findings[] = array(
					'code'   => 0 === $found ? 'leitvia_anchor_missing' : 'leitvia_anchor_other_part',
					'anchor' => $anchor,
				) + self::finding(
					'leitvia/anchors',
					'warning',
					(string) $id,
					0 === $found
						/* translators: %s: anchor, for example #arrival. */
						? sprintf( __( 'The link to #%s finds no such anchor in the post.', 'leitvia-studio' ), $anchor )
						/* translators: 1: anchor, for example #arrival, 2: number of the part it lies in. */
						: sprintf( __( 'The link to #%1$s leads nowhere: the anchor lies in part %2$d of the post.', 'leitvia-studio' ), $anchor, $found ),
					match ( true ) {
						0 === $found    => __( 'Link to an id of a heading in the same part (leitvia/get-page-outline), or remove the link.', 'leitvia-studio' ),
						'' === $address => __( 'Publish the post with pretty permalinks first, then change the block: a write gives the link the path of the part.', 'leitvia-studio' ),
						/* translators: %s: path of the part with the anchor. */
						default         => sprintf( __( 'Link to %s instead.', 'leitvia-studio' ), $address ),
					}
				);
			}
		}
		return $findings;
	}

	/**
	 * Finding leitvia_anchor_missing_elsewhere for a link to an anchor on a page of this site that has no such anchor
	 * (ids in its content and of its table of contents, see Table_Of_Contents::anchor_part()); null for other links,
	 * links to the ids of the page frame (PAGE_IDS), addresses that lead to no post (the internal link check of
	 * leitvia/audit-site reports those) and anchors the target has. A link to the post itself, such as the path of one
	 * of its parts, is checked against the content being written.
	 *
	 * @param string   $href    Link address.
	 * @param \WP_Post $current Post the link stands in, with the content being checked.
	 * @param string   $id      Block ID.
	 * @return array<string, mixed>|null
	 */
	private static function anchor_elsewhere( string $href, \WP_Post $current, string $id ): ?array {
		$hash    = strpos( $href, '#' );
		$anchor  = false === $hash ? '' : rawurldecode( substr( $href, $hash + 1 ) );
		$address = false === $hash ? '' : substr( $href, 0, $hash );
		$host    = (string) wp_parse_url( $address, PHP_URL_HOST );
		$own     = '' !== $host ? strtolower( $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) : str_starts_with( $address, '/' ) && ! str_starts_with( $address, '//' );
		if ( '' === $anchor || ! $own || in_array( $anchor, self::PAGE_IDS, true ) ) {
			return null;
		}
		// A path is relative to the host, not to home_url(), which may carry the folder of the install.
		$target = url_to_postid( '' !== $host ? $address : (string) preg_replace( '#^(https?://[^/]+).*$#', '$1', home_url() ) . $address );
		$page   = $target && $target === $current->ID ? $current : ( $target ? get_post( $target ) : null );
		if ( ! $page instanceof \WP_Post || 0 !== Table_Of_Contents::anchor_part( $page, $anchor ) ) {
			return null;
		}
		if ( self::plugin_output( $page ) ) {
			return self::anchor_of_plugin( $anchor, $id, $target );
		}
		return array(
			'code'   => 'leitvia_anchor_missing_elsewhere',
			'anchor' => $anchor,
			'target' => $target,
		) + self::finding(
			'leitvia/anchors',
			'warning',
			$id,
			/* translators: 1: link address without the anchor, 2: anchor, for example #arrival. */
			sprintf( __( 'The link to %1$s#%2$s finds no such anchor on that page.', 'leitvia-studio' ), $address, $anchor ),
			/* translators: %d: post ID of the target page. */
			sprintf( __( 'Link to an id of a heading on that page (leitvia/get-page-outline with post %d), give the heading that id, or link to the page without the anchor.', 'leitvia-studio' ), $target )
		);
	}

	/**
	 * Whether a page shows the output of another plugin (a shortcode it registered, a shortcode block or a block of
	 * another namespace than core and Leitvia): its ids may come from that output at runtime, which the check cannot see.
	 *
	 * @param \WP_Post $page Page.
	 */
	private static function plugin_output( \WP_Post $page ): bool {
		$content = (string) $page->post_content;
		if ( str_contains( $content, '[' ) && preg_match( '/' . get_shortcode_regex() . '/', $content ) ) {
			return true;
		}
		foreach ( self::walk( $content ) as [ $block ] ) {
			if ( 'core/shortcode' === $block['blockName'] || ( null !== $block['blockName'] && ! preg_match( '#^(core|leitvia(?:-[a-z]+)?)/#', (string) $block['blockName'] ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Note leitvia_anchor_of_plugin for a link to an anchor the content lacks on a page with the output of a plugin:
	 * reported, but it holds the write back as little as sample text does (Pipeline::write()).
	 *
	 * @param string $anchor Anchor.
	 * @param string $id     Block ID of the link.
	 * @param int    $target Post ID of the page.
	 * @return array<string, mixed>
	 */
	private static function anchor_of_plugin( string $anchor, string $id, int $target ): array {
		return array(
			'code'   => self::NOTE_CODES[0],
			'anchor' => $anchor,
			'target' => $target,
		) + self::finding(
			'leitvia/anchors',
			'warning',
			$id,
			/* translators: %s: anchor, for example #arrival. */
			sprintf( __( 'Note: the content of the page has no anchor #%s, but a plugin shows its output there and may set it.', 'leitvia-studio' ), $anchor ),
			__( 'Open the page and check that the link lands; nothing else to do when it does.', 'leitvia-studio' )
		);
	}

	/**
	 * Whether the context is content (posts, pages, entries, synced patterns), not a template or template part.
	 *
	 * @param array<string, mixed> $context Context.
	 */
	private static function content_type( array $context ): bool {
		return ! in_array( (string) ( $context['post_type'] ?? '' ), array( 'wp_template', 'wp_template_part' ), true );
	}

	/**
	 * Check leitvia/query-context: a query filter or Load more renders nothing, without any message, outside a query,
	 * in a query that inherits the main query (core runs no filter for it) and in a query without queryId. Two queries
	 * with the same queryId share the filter and the page of the URL. Markup of the editor always has a queryId; agents
	 * write it themselves.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function query_context( string $content, array $context ): array {
		if ( ! self::applies( $context ) ) {
			return array();
		}
		$findings = array();
		$queries  = array();
		$filters  = array();
		foreach ( self::walk( $content ) as [ $block, $id, $query ] ) {
			if ( 'core/query' === $block['blockName'] && isset( $block['attrs']['queryId'] ) ) {
				$key             = (int) $block['attrs']['queryId'];
				$queries[ $key ] = ( $queries[ $key ] ?? 0 ) + 1;
			}
			if ( ! in_array( $block['blockName'], self::QUERY_BLOCKS, true ) ) {
				continue;
			}
			$attrs = null === $query ? array() : (array) $query['attrs'];
			// Core's default query inherits, and a query attribute replaces that default as a whole.
			if ( null === $query ) {
				$findings[] = self::finding( 'leitvia/query-context', 'error', $id, __( 'A query filter or Load more outside a query renders nothing.', 'leitvia-studio' ), __( 'Move the block into a core/query block.', 'leitvia-studio' ) );
			} elseif ( ! empty( ( $attrs['query'] ?? array( 'inherit' => true ) )['inherit'] ) ) {
				$findings[] = self::finding( 'leitvia/query-context', 'error', $id, __( 'A query filter or Load more in a query that inherits the main query renders nothing.', 'leitvia-studio' ), __( 'Set inherit to false and name postType and perPage in the query.', 'leitvia-studio' ) );
			} elseif ( ! isset( $attrs['queryId'] ) ) {
				$findings[] = self::finding( 'leitvia/query-context', 'error', $id, __( 'A query filter or Load more in a query without queryId renders nothing.', 'leitvia-studio' ), __( 'Give the core/query block a queryId that no other query on the page has.', 'leitvia-studio' ) );
			} else {
				$filters[ $id ] = (int) $attrs['queryId'];
			}
		}
		foreach ( $filters as $id => $key ) {
			if ( $queries[ $key ] > 1 ) {
				$findings[] = self::finding( 'leitvia/query-context', 'warning', (string) $id, __( 'Several queries on this page have the same queryId, so a filter changes all of them.', 'leitvia-studio' ), __( 'Give each core/query block its own queryId.', 'leitvia-studio' ) );
			}
		}
		return $findings;
	}

	/**
	 * Check leitvia/bindings: a binding WordPress or Studio would skip without a word, so the block shows its saved
	 * content. Errors: a source that is not registered (nor bound by a registered pattern); an attribute core does not
	 * bind for the block (the list of the running version, see Bindings::attributes()); a key the content model does
	 * not declare for leitvia/meta, leitvia/relation and leitvia/setting (a setting needs bindable) or that
	 * core/post-meta cannot read; a field on a page or post outside a query, which have no fields. The post type is
	 * the one of the content, the one of the query around the block, or any type of the model in templates, template
	 * parts, patterns and inheriting queries. A content model waiting in the package of the write counts as declared,
	 * so a recipe can bind before a person applies its model. Pattern overrides stay out: a person uses them in synced
	 * patterns, and a copy shows its text.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context, with the package key of the write.
	 * @return list<array<string, mixed>>
	 */
	public static function bindings( string $content, array $context ): array {
		if ( ! self::applies( $context ) || ! str_contains( $content, '"bindings"' ) ) {
			return array();
		}
		$model    = null;
		$findings = array();
		foreach ( self::walk( $content ) as [ $block, $id, $query ] ) {
			$bindings = $block['attrs']['metadata']['bindings'] ?? null;
			if ( ! is_array( $bindings ) ) {
				continue;
			}
			$name      = (string) $block['blockName'];
			$supported = Bindings::attributes( $name );
			$types     = self::binding_types( (string) ( $context['post_type'] ?? '' ), $query );
			foreach ( $bindings as $attribute => $binding ) {
				$source = is_array( $binding ) ? (string) ( $binding['source'] ?? '' ) : '';
				if ( 'core/pattern-overrides' === $source ) {
					continue;
				}
				$model ??= self::binding_model( $context );
				$problem = self::binding_problem( $name, (string) $attribute, $source, is_array( $binding['args'] ?? null ) ? $binding['args'] : array(), $supported, $types, $model );
				if ( $problem ) {
					$findings[] = self::finding( 'leitvia/bindings', 'error', $id, $problem[0], $problem[1] );
				}
			}
		}
		return $findings;
	}

	/**
	 * Post types whose entries a bound block shows: the type of the query around it, the type of the content, or null
	 * for any type (templates, template parts, patterns and queries that inherit the main query).
	 *
	 * @param string                    $type  Post type of the content.
	 * @param array<string, mixed>|null $query Nearest core/query around the block.
	 * @return list<string>|null
	 */
	private static function binding_types( string $type, ?array $query ): ?array {
		if ( null !== $query ) {
			// Core's default query inherits, and a query attribute replaces that default as a whole.
			$args = (array) ( $query['attrs']['query'] ?? array( 'inherit' => true ) );
			return empty( $args['inherit'] ) ? array( (string) ( $args['postType'] ?? 'post' ) ) : null;
		}
		return in_array( $type, array( 'wp_template', 'wp_template_part', 'wp_block' ), true ) ? null : array( $type );
	}

	/**
	 * The content model the bindings of a write may use: the current one, or the one that waits in the package of the
	 * write (it holds the current one, see Abilities\Setup::describe_define_content_type()).
	 *
	 * @param array<string, mixed> $context Context.
	 * @return array<string, mixed>
	 */
	private static function binding_model( array $context ): array {
		$model   = Model::current();
		$key     = (string) ( $context['package'] ?? '' );
		$package = '' !== $key ? Packages::find( $key ) : 0;
		foreach ( $package ? Packages::operations( $package ) : array() as $entry ) {
			if ( Model::OPTION === ( $entry['target']['option'] ?? '' ) && ! isset( $entry['applied'] ) && is_array( $entry['state']['value'] ?? null ) ) {
				$model = $entry['state']['value'];
			}
		}
		return $model;
	}

	/**
	 * Message and fix for a binding that renders nothing, null for one that works.
	 *
	 * @param string               $block     Block name.
	 * @param string               $attribute Bound attribute.
	 * @param string               $source    Source name.
	 * @param array<string, mixed> $args      Source arguments.
	 * @param string[]             $supported Attributes a binding can set on the block.
	 * @param list<string>|null    $types     Post types of the entries, null for any.
	 * @param array<string, mixed> $model     Content model.
	 * @return array{0: string, 1: string}|null
	 */
	private static function binding_problem( string $block, string $attribute, string $source, array $args, array $supported, ?array $types, array $model ): ?array {
		if ( ! get_block_bindings_source( $source ) && ! self::shipped_source( $source ) ) {
			return array(
				/* translators: %s: binding source, for example leitvia/meta */
				sprintf( __( 'The binding source "%s" is not registered, so the block shows its saved content.', 'leitvia-studio' ), $source ),
				/* translators: %s: list of binding sources */
				sprintf( __( 'Use one of these sources: %s.', 'leitvia-studio' ), implode( ', ', array_keys( get_all_registered_block_bindings_sources() ) ) ),
			);
		}
		if ( ! in_array( $attribute, $supported, true ) ) {
			return array(
				/* translators: 1: attribute, for example url; 2: block name, for example core/paragraph */
				sprintf( __( 'WordPress does not bind the attribute %1$s of %2$s, so the block shows its saved content.', 'leitvia-studio' ), $attribute, $block ),
				$supported
					/* translators: %s: list of attributes */
					? sprintf( __( 'Bind one of these attributes: %s.', 'leitvia-studio' ), implode( ', ', $supported ) )
					/* translators: %s: list of block names */
					: sprintf( __( 'Use a block WordPress binds: %s.', 'leitvia-studio' ), implode( ', ', array_keys( Bindings::attribute_map() ) ) ),
			);
		}
		$format = $args['format'] ?? null;
		if ( in_array( $source, array( 'leitvia/meta', 'leitvia/setting' ), true ) && ( ( null !== $format && ! in_array( $format, Bindings::FORMATS, true ) ) || ! is_string( $args['unit'] ?? '' ) ) ) {
			return array(
				/* translators: %s: format argument of the binding, for example price */
				sprintf( __( 'The binding format "%s" or its unit is not known, so the block shows the value without a format.', 'leitvia-studio' ), is_scalar( $format ) ? (string) $format : wp_json_encode( $format ) ),
				/* translators: %s: list of formats */
				sprintf( __( 'Use one of these formats: %s. Give a currency or unit as text in unit.', 'leitvia-studio' ), implode( ', ', Bindings::FORMATS ) ),
			);
		}
		$key      = (string) ( $args['key'] ?? '' );
		$in_model = self::model_types( $model );
		// Post types that have fields at all: those of the model among the ones the block shows.
		$entries = null === $types ? $in_model : array_values( array_intersect( $types, $in_model ) );
		$named   = implode( ', ', null === $types ? $in_model : $types );
		if ( ! $entries && in_array( $source, array( 'leitvia/meta', 'leitvia/relation' ), true ) ) {
			return array(
				/* translators: %s: post type, for example page */
				sprintf( __( 'Entries of %s have no fields: fields belong to the post types of the content model, so the block shows its saved content.', 'leitvia-studio' ), $named ),
				__( 'Bind a site setting with leitvia/setting (declared with bindable true), or show entries of a type of the content model in a core/query.', 'leitvia-studio' ),
			);
		}
		switch ( $source ) {
			case 'leitvia/meta':
			case 'core/post-meta':
				$declared = array();
				foreach ( $entries as $type ) {
					$declared = array_merge( $declared, array_keys( Bindings::fields( $type, $model ) ) );
				}
				$declared = array_values( array_unique( array_map( 'strval', $declared ) ) );
				if ( 'core/post-meta' === $source && isset( $model['relations'][ $key ] ) ) {
					return array(
						/* translators: %s: relation key */
						sprintf( __( 'core/post-meta shows nothing for the relation "%s": its value is a list of entries.', 'leitvia-studio' ), $key ),
						/* translators: %s: relation key */
						sprintf( __( 'Use leitvia/relation with relation %s and field title, url, excerpt or a field of the related type.', 'leitvia-studio' ), $key ),
					);
				}
				if ( ( '' !== $key && in_array( $key, $declared, true ) ) || ( 'core/post-meta' === $source && self::foreign_meta( $key, $types ) ) ) {
					return null;
				}
				return array(
					/* translators: 1: field key; 2: post types */
					sprintf( __( 'No field "%1$s" is declared for %2$s, so the block shows its saved content.', 'leitvia-studio' ), $key, $named ),
					match ( true ) {
						(bool) $declared => sprintf(
							/* translators: %s: list of field keys */
							__( 'Use leitvia/meta with the key of a declared field: %s. leitvia/get-content-model lists them.', 'leitvia-studio' ),
							implode( ', ', $declared )
						),
						(bool) $entries  => __( 'Declare the field with leitvia/define-content-type first.', 'leitvia-studio' ),
						default          => __( 'Bind a site setting with leitvia/setting (declared with bindable true), or show entries of a type of the content model in a core/query.', 'leitvia-studio' ),
					},
				);
			case 'leitvia/relation':
				$name      = (string) ( $args['relation'] ?? '' );
				$relations = array_filter( (array) ( $model['relations'] ?? array() ), static fn( $entry ): bool => is_array( $entry ) && in_array( (string) ( $entry['from'] ?? '' ), $entries, true ) );
				if ( ! isset( $relations[ $name ] ) ) {
					return array(
						/* translators: 1: relation key; 2: post types */
						sprintf( __( 'No relation "%1$s" starts at %2$s, so the block shows its saved content.', 'leitvia-studio' ), $name, $named ),
						$relations
							/* translators: %s: list of relation keys */
							? sprintf( __( 'Use the key of a declared relation: %s.', 'leitvia-studio' ), implode( ', ', array_keys( $relations ) ) )
							: __( 'Declare the relation with leitvia/define-content-type first.', 'leitvia-studio' ),
					);
				}
				$to     = (string) ( $relations[ $name ]['to'] ?? '' );
				$field  = (string) ( $args['field'] ?? 'title' );
				$fields = array_merge( array( 'title', 'url', 'excerpt' ), array_map( 'strval', array_keys( Bindings::fields( $to, $model ) ) ) );
				return in_array( $field, $fields, true ) ? null : array(
					/* translators: 1: field key; 2: post type */
					sprintf( __( 'Entries of %2$s have no field "%1$s", so the block shows its saved content.', 'leitvia-studio' ), $field, $to ),
					/* translators: %s: list of field keys */
					sprintf( __( 'Use one of these fields: %s.', 'leitvia-studio' ), implode( ', ', $fields ) ),
				);
			case 'leitvia/setting':
				$settings = (array) ( $model['settings'] ?? array() );
				$key      = Setting_Aliases::resolve( $key, $model );
				if ( '' !== $key && ! empty( $settings[ $key ]['bindable'] ) ) {
					return null;
				}
				$bindable = array_map( 'strval', array_keys( array_filter( $settings, static fn( $setting ): bool => ! empty( $setting['bindable'] ) ) ) );
				return array(
					isset( $settings[ $key ] )
						/* translators: %s: setting key */
						? sprintf( __( 'The site setting "%s" is not bindable, so visitors never see it.', 'leitvia-studio' ), $key )
						/* translators: %s: setting key */
						: sprintf( __( 'No site setting "%s" is declared, so the block shows its saved content.', 'leitvia-studio' ), $key ),
					$bindable
						/* translators: %s: list of setting keys */
						? sprintf( __( 'Use a setting declared with bindable true: %s.', 'leitvia-studio' ), implode( ', ', $bindable ) )
						: __( 'Declare the setting with bindable true through leitvia/define-content-type first.', 'leitvia-studio' ),
				);
		}
		return null;
	}

	/**
	 * Whether a registered pattern binds to the source: the theme or add-on that ships the pattern registers the source
	 * with its own code (leitvia/site-meta of the theme), which may not run where the patterns are registered, as in
	 * tests. Only asked for a source that is not registered.
	 *
	 * @param string $source Source name.
	 */
	private static function shipped_source( string $source ): bool {
		$needle = '"source":"' . $source . '"';
		foreach ( \WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
			if ( '' !== $source && str_contains( (string) ( $pattern['content'] ?? '' ), $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Post types and repeater types of a content model.
	 *
	 * @param array<string, mixed> $model Content model.
	 * @return list<string>
	 */
	private static function model_types( array $model ): array {
		$types = array();
		foreach ( (array) ( $model['postTypes'] ?? array() ) as $key => $type ) {
			$types[] = (string) $key;
			foreach ( (array) ( $type['repeaters'] ?? array() ) as $repeater ) {
				$types[] = (string) ( $repeater['postType'] ?? '' );
			}
		}
		return $types;
	}

	/**
	 * Whether core/post-meta reads the key on the post types as core does: registered with show_in_rest for the type
	 * or for all types, and not protected; on any registered type for null.
	 *
	 * @param string            $key   Meta key.
	 * @param list<string>|null $types Post types, null for any.
	 */
	private static function foreign_meta( string $key, ?array $types ): bool {
		if ( '' === $key || is_protected_meta( $key, 'post' ) ) {
			return false;
		}
		foreach ( array_merge( array( '' ), $types ?? array_values( get_post_types() ) ) as $type ) {
			if ( ! empty( get_registered_meta_keys( 'post', (string) $type )[ $key ]['show_in_rest'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check leitvia/content-tokens: Token_Lint per block (no hex, px, !important, digit presets or presets the theme does
	 * not have). A raw px value gets its size in rem in the message: the check takes rem, for a width without a preset.
	 * An unknown preset gets the roles of its type. In leitvia/audit-site raw px and color values in older content, blocks
	 * of a post outside a section of a pattern (metadata.patternName), are a warning: they show as written and wait for
	 * a revision; in patterns, Lab patterns included, and for every write they stay an error.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function tokens( string $content, array $context ): array {
		if ( ! self::applies( $context ) ) {
			return array();
		}
		$findings = array();
		// Only the audit weighs older content milder; a write still stops at every raw value it brings.
		$legacy = 'leitvia/audit-site' === ( $context['ability'] ?? '' ) && 'wp_block' !== ( $context['post_type'] ?? '' );
		foreach ( self::walk( $content ) as [ $block, $id, , $pattern ] ) {
			$markup = serialize_block_attributes( (array) $block['attrs'] ) . self::html( $block );
			foreach ( Token_Lint::lint_markup( $markup ) as $lint ) {
				/* translators: 1: raw value, 2: lint rule. */
				$message = sprintf( __( 'Raw value "%1$s" (%2$s) instead of a design token.', 'leitvia-studio' ), $lint['match'], $lint['rule'] );
				if ( 'no-px' === $lint['rule'] ) {
					/* translators: 1: value in px, 2: the same value in rem. */
					$message = sprintf( __( 'px is no design token: use %2$s instead of %1$s, or a preset from leitvia/get-tokens.', 'leitvia-studio' ), $lint['match'], round( (float) $lint['match'] / 16, 3 ) . 'rem' );
				} elseif ( 'no-unknown-preset' === $lint['rule'] ) {
					/* translators: 1: preset reference without quotes, such as textColor:vivid-red, 2: comma-separated role slugs. */
					$message = sprintf( __( 'The theme has no preset "%1$s", so it renders nothing. Use one of the roles: %2$s.', 'leitvia-studio' ), str_replace( '"', '', $lint['match'] ), Token_Lint::roles_for( $lint['match'] ) );
				}
				$severity   = $legacy && ! $pattern && in_array( $lint['rule'], array( 'no-px', 'no-hex', 'no-raw-color' ), true ) ? 'warning' : 'error';
				$findings[] = self::finding( 'leitvia/content-tokens', $severity, $id, $message, 'no-unknown-preset' === $lint['rule'] ? __( 'Use the presets from leitvia/get-tokens; leitvia/fix-presets removes those of an earlier theme from whole posts.', 'leitvia-studio' ) : __( 'Use the presets from leitvia/get-tokens.', 'leitvia-studio' ) );
			}
		}
		return $findings;
	}

	/**
	 * Check leitvia/content-contrast: the text colors of a block (textColor, its link color and the marks in its text, see
	 * text_colors()) use a pair of the contract with their ground, or the two roles reach 4.5:1 in the active palette.
	 * Text on an image, a video or a gradient is not measured. The ground is its own backgroundColor, else that of the
	 * nearest block around it; a block with the style Inverse (is-style-inverse) stands on the inverse background of the
	 * active styles. On ink, accent and inverse bands the theme draws accent and ink-muted text in the band text color, so
	 * these two count there only on a ground of their own, and on ink and inverse it mixes marks in a status role with it
	 * (core--paragraph.css). A link color is a rule of core the theme leaves alone, so it counts there unless the text of
	 * the block is redrawn, which takes its links along.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function contrast( string $content, array $context ): array {
		if ( ! self::applies( $context ) ) {
			return array();
		}
		$pairs    = array();
		$findings = array();
		foreach ( leitvia_studio_contract()->pairs() as $pair ) {
			$pairs[ $pair['fg'] . '|' . $pair['bg'] ] = true;
		}
		$palette = null;
		$soft    = null;
		foreach ( self::grounds( parse_blocks( $content ), 'p:', null, false ) as [ $block, $id, $ground, $band ] ) {
			foreach ( self::text_colors( $block, $ground, $band ) as [ $fg, $bg, $redrawn ] ) {
				if ( ! is_string( $bg ) || isset( $pairs[ $fg . '|' . $bg ] ) || in_array( $fg, $redrawn, true ) ) {
					continue;
				}
				$palette ??= (array) wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
				// accent-soft and on-accent-soft without a preset render as their fallback role (Block_Edit::SOFT_COLORS).
				$soft ??= array_diff_key( array_intersect_key( array_column( (array) ( leitvia_studio_contract()->data()['optionalRoles']['color'] ?? array() ), 'fallback', 'slug' ), array_flip( Block_Edit::SOFT_COLORS ) ), array_flip( array_column( $palette, 'slug' ) ) );
				$fg     = $soft[ $fg ] ?? $fg;
				$bg     = $soft[ $bg ] ?? $bg;
				if ( isset( $pairs[ $fg . '|' . $bg ] ) ) {
					continue;
				}
				$pair = array(
					'fg'  => $fg,
					'bg'  => $bg,
					'min' => 4.5,
				);
				foreach ( Contrast::findings( $palette, array( $pair ) ) as $failure ) {
					$findings[] = self::finding( 'leitvia/content-contrast', $failure['severity'], $id, $failure['message'], __( 'Use a text and background pair from the contract (leitvia/get-contract).', 'leitvia-studio' ) );
				}
			}
		}
		return $findings;
	}

	/**
	 * Text colors of a block as color roles for contrast(), each with its ground and the roles the theme redraws there:
	 * the textColor or the preset in style.color.text; the color of its links (style.elements.link), when it shows a link
	 * (shows_link()) or renders on the server; and the colors of the marks in its own text. Presets that are no role of the contract render
	 * nothing and are a finding of leitvia/content-tokens.
	 *
	 * @param array<string, mixed> $block  Parsed block.
	 * @param string|null          $ground Background role the block stands on, its own included.
	 * @param bool                 $band   Whether a dark band lies around the block.
	 * @return list<array{0: string, 1: string|null, 2: list<string>}>
	 */
	private static function text_colors( array $block, ?string $ground, bool $band ): array {
		$roles = leitvia_studio_contract()->preset_roles()['color'] ?? array();
		$role  = static fn( $value ): string => is_string( $value ) && preg_match( '/^(?:var:preset\|color\||var\(--wp--preset--color--)([a-z0-9-]+)\)?$/', $value, $match ) && in_array( $match[1], $roles, true ) ? $match[1] : '';
		$style = (array) ( $block['attrs']['style'] ?? array() );
		$text  = $block['attrs']['textColor'] ?? null;
		// Only the class of textColor is redrawn, not a preset in style.
		$bands  = is_string( $text ) && $band && ! isset( $block['attrs']['backgroundColor'] ) ? array( 'accent', 'ink-muted' ) : array();
		$text   = is_string( $text ) ? $text : $role( $style['color']['text'] ?? '' );
		$link   = $role( $style['elements']['link']['color']['text'] ?? '' );
		$html   = self::html( $block );
		$colors = array( array( $text, $ground, $bands ) );
		// The editor writes a link color beside each text color, mostly the same; without a link it colors nothing.
		if ( '' !== $link && $link !== $text && ( '' === trim( $html ) || self::shows_link( $block ) ) ) {
			$colors[] = array( $link, $ground, in_array( $text, $bands, true ) ? $bands : array() );
		}
		// A mark stands inside the block, so the block itself is its band as well.
		$dark    = $band || in_array( $ground, array( 'ink', 'accent' ), true ) || in_array( 'is-style-inverse', explode( ' ', (string) ( $block['attrs']['className'] ?? '' ) ), true );
		$redrawn = $dark ? array_merge( array( 'accent', 'ink-muted' ), 'accent' === $ground ? array() : Block_Edit::STATUS_COLORS ) : array();
		$tags    = str_contains( $html, 'has-inline-color' ) ? new \WP_HTML_Tag_Processor( $html ) : null;
		while ( $tags && $tags->next_tag( array( 'class_name' => 'has-inline-color' ) ) ) {
			preg_match_all( '/(?<!\S)has-(?!inline-color)([a-z0-9-]+?)(-background)?-color(?!\S)/', (string) $tags->get_attribute( 'class' ), $found, PREG_SET_ORDER );
			$mark = array(
				'fg' => '',
				'bg' => $ground,
			);
			foreach ( $found as $match ) {
				if ( in_array( $match[1], $roles, true ) ) {
					$mark[ isset( $match[2] ) ? 'bg' : 'fg' ] = $match[1];
				}
			}
			$colors[] = array( $mark['fg'], $mark['bg'], $redrawn );
		}
		return array_values( array_filter( $colors, static fn( array $color ): bool => '' !== $color[0] ) );
	}

	/**
	 * Whether a link in the block stands on its ground and takes its link color: one in its own text or in a block inside
	 * without a ground or a link color of its own. Buttons have their own colors.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function shows_link( array $block ): bool {
		if ( preg_match( '/<a\s(?![^>]*wp-element-button)/', self::html( $block ) ) ) {
			return true;
		}
		foreach ( (array) $block['innerBlocks'] as $inner ) {
			$attrs = (array) $inner['attrs'];
			$style = (array) ( $attrs['style'] ?? array() );
			$own   = isset( $attrs['backgroundColor'] ) || isset( $attrs['gradient'] ) || isset( $style['color']['background'] ) || isset( $style['color']['gradient'] ) || isset( $style['elements']['link'] ) || 'core/cover' === $inner['blockName'] || str_contains( (string) ( $attrs['className'] ?? '' ), 'is-style-inverse' );
			if ( ! $own && self::shows_link( $inner ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Blocks with their ground for contrast(): the background role of the block or of the nearest block around it,
	 * the inverse background for the style Inverse, and whether a dark band (ink, accent, inverse) lies around it.
	 *
	 * @param array<int|string, array<string, mixed>> $blocks Parsed blocks.
	 * @param string                                  $path   Path prefix.
	 * @param string|null                             $ground Background role around the blocks.
	 * @param bool                                    $band   A dark band lies around the blocks.
	 * @return \Generator<array{0: array<string, mixed>, 1: string, 2: string|null, 3: bool}>
	 */
	private static function grounds( array $blocks, string $path, ?string $ground, bool $band ): \Generator {
		foreach ( Block_Ids::blocks( $blocks ) as $index => $block ) {
			$id      = Block_Ids::id( $block );
			$bg      = $block['attrs']['backgroundColor'] ?? null;
			$inverse = in_array( 'is-style-inverse', explode( ' ', (string) ( $block['attrs']['className'] ?? '' ) ), true );
			// The theme drops a surface or surface-alt ground under Inverse on render (inverse_over_surface()), so the style wins there.
			$own = $inverse && ( ! is_string( $bg ) || in_array( $bg, array( 'surface', 'surface-alt' ), true ) ) ? self::inverse_ground() : ( is_string( $bg ) ? $bg : $ground );
			yield array( $block, '' !== $id ? $id : $path . $index, $own, $band );
			yield from self::grounds( (array) $block['innerBlocks'], $path . $index . '.', $own, $band || $inverse || in_array( $bg, array( 'ink', 'accent' ), true ) );
		}
	}

	/**
	 * Background role of the style Inverse in the active global styles: ink in light palettes, surface-alt in dark ones.
	 */
	private static function inverse_ground(): string {
		$value = wp_get_global_styles( array( 'blocks', 'core/group', 'variations', 'inverse', 'color', 'background' ) );
		$value = is_string( $value ) && '' !== $value ? $value : wp_get_global_styles( array( 'variations', 'inverse', 'color', 'background' ) );
		// var(--wp--preset--color--ink) or var:preset|color|ink; the slug follows the color part, not the first "--".
		return is_string( $value ) && preg_match( '/(?:--color--|\|color\|)([a-z0-9-]+)\)?$/', $value, $match ) ? $match[1] : 'ink';
	}

	/**
	 * Check leitvia/page-structure (scope page): exactly one h1 in template plus content, and the landmarks header,
	 * main and footer in the template. Renders the template with do_blocks(), no HTTP request.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function page( string $content, array $context ): array {
		// WooCommerce renders product templates only inside the product loop; their h1 and landmarks are the theme's.
		$product  = in_array( (string) ( $context['post_type'] ?? '' ), Scope::COMMERCE_TYPES, true );
		$template = self::applies( $context ) && ! $product ? self::template( $context ) : null;
		if ( ! $template ) {
			return array();
		}
		$html  = self::render_page( $template, $content, (int) ( $context['post'] ?? 0 ) );
		$tags  = new \WP_HTML_Tag_Processor( $html );
		$found = array();
		while ( $tags->next_tag() ) {
			$found[ $tags->get_tag() ] = ( $found[ $tags->get_tag() ] ?? 0 ) + 1;
		}
		$findings = array();
		$h1       = $found['H1'] ?? 0;
		// Shortcodes render only with the_content, not in this check, and their output may depend on the visitor (a
		// login form, a customer portal): the h1 they print is not counted here, so a page without an h1 of its own
		// but with a shortcode of a plugin gets a note to check the rendered page instead of an error.
		$shortcodes = 0 === $h1 ? self::plugin_shortcodes( $content ) : array();
		if ( $shortcodes ) {
			/* translators: 1: template slug, 2: shortcodes, comma separated. */
			$findings[] = array( 'code' => 'leitvia_h1_of_plugin' ) + self::finding( 'leitvia/page-structure', 'warning', '', sprintf( __( 'The page has no h1 of its own with the template %1$s; the h1 has to come from the output of %2$s.', 'leitvia-studio' ), $template->slug, implode( ', ', $shortcodes ) ), __( 'Open the page as a visitor would and check that the plugin prints exactly one h1.', 'leitvia-studio' ) );
		} elseif ( 1 !== $h1 ) {
			/* translators: 1: number of h1 headings, 2: template slug. */
			$findings[] = self::finding( 'leitvia/page-structure', 'error', '', sprintf( __( 'The page has %1$d h1 headings with the template %2$s, it needs exactly one.', 'leitvia-studio' ), $h1, $template->slug ), $h1 ? __( 'Change the extra h1 headings to h2.', 'leitvia-studio' ) : __( 'Start the content with an h1, for example in the hero.', 'leitvia-studio' ) );
		}
		foreach ( array( 'HEADER', 'MAIN', 'FOOTER' ) as $landmark ) {
			if ( empty( $found[ $landmark ] ) ) {
				/* translators: 1: landmark element, 2: template slug. */
				$findings[] = self::finding( 'leitvia/page-structure', 'warning', '', sprintf( __( 'The template %2$s has no %1$s landmark.', 'leitvia-studio' ), strtolower( $landmark ), $template->slug ), __( 'A person should fix the template in the Site Editor.', 'leitvia-studio' ) );
			}
		}
		return $findings;
	}

	/**
	 * Check leitvia/template-parts: a template (wp_template) has a header and a footer template part and a main area,
	 * else pages shown with it lose the navigation, the legal links or the landmark of their content. Warnings, a person
	 * may want a template without them; template parts and content are not checked here.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<array<string, mixed>>
	 */
	public static function template_parts( string $content, array $context ): array {
		if ( 'wp_template' !== (string) ( $context['post_type'] ?? '' ) ) {
			return array();
		}
		$found = array();
		foreach ( self::walk( $content ) as [ $block ] ) {
			$attrs = (array) $block['attrs'];
			$tag   = (string) ( $attrs['tagName'] ?? '' );
			if ( 'core/template-part' === $block['blockName'] ) {
				foreach ( array( 'header', 'footer' ) as $area ) {
					if ( in_array( $area, array( $tag, (string) ( $attrs['area'] ?? '' ) ), true ) || str_starts_with( (string) ( $attrs['slug'] ?? '' ), $area ) ) {
						$found[ $area ] = true;
					}
				}
			}
			if ( 'main' === $tag ) {
				$found['main'] = true;
			}
		}
		$findings = array();
		foreach ( array( 'header', 'main', 'footer' ) as $part ) {
			if ( empty( $found[ $part ] ) ) {
				$findings[] = 'main' === $part
					? self::finding( 'leitvia/template-parts', 'warning', '', __( 'The template has no main area.', 'leitvia-studio' ), __( 'Wrap the content of the template in a group with the HTML element main.', 'leitvia-studio' ) )
					/* translators: %s: header or footer. */
					: self::finding( 'leitvia/template-parts', 'warning', '', sprintf( __( 'The template has no %s template part.', 'leitvia-studio' ), $part ), __( 'Add the template part of the theme, as the templates of the theme do.', 'leitvia-studio' ) );
			}
		}
		return $findings;
	}

	/**
	 * Block template a post of the context is shown with, null when the post type has no single view. A template in the
	 * context wins over the one saved for the post, for a post that is about to get it.
	 *
	 * @param array<string, mixed> $context Context.
	 */
	public static function template( array $context ): ?\WP_Block_Template {
		$type = (string) ( $context['post_type'] ?? '' );
		if ( ! is_post_type_viewable( $type ) || 'attachment' === $type ) {
			return null;
		}
		$custom = (string) ( $context['template'] ?? ( ! empty( $context['post'] ) ? get_page_template_slug( (int) $context['post'] ) : '' ) );
		$slugs  = 'page' === $type ? array( $custom, 'page', 'singular', 'index' ) : array( $custom, 'single-' . $type, 'single', 'singular', 'index' );
		foreach ( array_filter( $slugs ) as $slug ) {
			$template = get_block_template( get_stylesheet() . '//' . $slug );
			if ( $template && '' !== (string) $template->content ) {
				return $template;
			}
		}
		return null;
	}

	/**
	 * Whether the checks apply: block content of a post type with the editor.
	 *
	 * @param array<string, mixed> $context Context.
	 */
	private static function applies( array $context ): bool {
		return post_type_supports( (string) ( $context['post_type'] ?? '' ), 'editor' );
	}

	/**
	 * Whether the template shows the post title as h1.
	 *
	 * @param \WP_Block_Template|null $template Template.
	 */
	private static function title_is_h1( ?\WP_Block_Template $template ): bool {
		if ( ! $template ) {
			return false;
		}
		foreach ( self::walk( (string) $template->content ) as [ $block ] ) {
			if ( 'core/post-title' === $block['blockName'] && 1 === (int) ( $block['attrs']['level'] ?? 2 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Template markup with the post title as a plain heading and the content in place of the post content block,
	 * rendered. Navigation blocks stay out: they hold neither h1 nor these landmarks, and their fallback writes posts.
	 *
	 * @param \WP_Block_Template $template Template.
	 * @param string             $content  Block markup.
	 * @param int                $post_id  Post, 0 for a new one.
	 */
	private static function render_page( \WP_Block_Template $template, string $content, int $post_id ): string {
		$title   = $post_id ? get_the_title( $post_id ) : '';
		$replace = static function ( array $blocks ) use ( &$replace, $content, $title ): array {
			foreach ( $blocks as $i => $block ) {
				if ( 'core/post-title' === $block['blockName'] ) {
					$level        = max( 1, min( 6, (int) ( $block['attrs']['level'] ?? 2 ) ) );
					$blocks[ $i ] = self::raw( "<h{$level}>" . esc_html( '' !== $title ? $title : 'Title' ) . "</h{$level}>" );
				} elseif ( 'core/post-content' === $block['blockName'] ) {
					$blocks[ $i ] = self::raw( do_blocks( $content ) );
				} else {
					$blocks[ $i ]['innerBlocks'] = $replace( (array) $block['innerBlocks'] );
				}
			}
			return $blocks;
		};
		$skip    = static fn( $pre, array $block ) => 'core/navigation' === $block['blockName'] ? '' : $pre;
		add_filter( 'pre_render_block', $skip, 10, 2 );
		// The page as composed: a section whose building block still waits in a package (a recipe run) renders once it
		// lands, so hiding it here would cost the page its h1.
		$hide  = array( \LeitviaStudio\Model\Building_Block_Views::class, 'hide_unmet' );
		$hides = remove_filter( 'render_block', $hide, 10 );
		$html  = do_blocks( serialize_blocks( $replace( parse_blocks( (string) $template->content ) ) ) );
		remove_filter( 'pre_render_block', $skip, 10 );
		if ( $hides ) {
			add_filter( 'render_block', $hide, 10, 2 );
		}
		return $html;
	}

	/**
	 * Links of a piece of HTML that lead nowhere: an empty href, "#" alone, or "#id" with no element of that id or
	 * name in the HTML (ids the template gives every page, PAGE_IDS, count as there). Per link its href, its text (at
	 * most 100 characters) and the source: the class of the link or of the nearest element around it that has one,
	 * '' when none has.
	 *
	 * @param string $html HTML, a whole page or block markup.
	 * @return list<array{href: string, text: string, source: string}>
	 */
	public static function empty_links( string $html ): array {
		$targets = array_fill_keys( self::PAGE_IDS, true );
		$scan    = new \WP_HTML_Tag_Processor( $html );
		while ( $scan->next_tag() ) {
			foreach ( array( 'id', 'name' ) as $attribute ) {
				$value = $scan->get_attribute( $attribute );
				if ( is_string( $value ) && '' !== $value ) {
					$targets[ $value ] = true;
				}
			}
		}
		$tags  = new \WP_HTML_Tag_Processor( $html );
		$stack = array();
		$links = array();
		$open  = null;
		while ( $tags->next_token() ) {
			$type = $tags->get_token_type();
			if ( '#text' === $type && null !== $open ) {
				$links[ $open ]['text'] .= $tags->get_modifiable_text();
			}
			if ( '#tag' !== $type ) {
				continue;
			}
			$name = (string) $tags->get_tag();
			if ( $tags->is_tag_closer() ) {
				$open = 'A' === $name ? null : $open;
				// The innermost open element of that name and everything inside it close.
				for ( $at = count( $stack ) - 1; $at >= 0; $at-- ) {
					if ( $stack[ $at ][0] === $name ) {
						$stack = array_slice( $stack, 0, $at );
						break;
					}
				}
				continue;
			}
			$class = $tags->get_attribute( 'class' );
			$class = is_string( $class ) ? trim( (string) preg_replace( '/\s+/', ' ', $class ) ) : '';
			$href  = 'A' === $name ? $tags->get_attribute( 'href' ) : null;
			if ( null !== $href ) {
				$href   = is_string( $href ) ? trim( $href ) : '';
				$anchor = str_starts_with( $href, '#' ) ? rawurldecode( substr( $href, 1 ) ) : null;
				if ( '' === $href || '' === $anchor || ( null !== $anchor && ! isset( $targets[ $anchor ] ) ) ) {
					$source = $class;
					foreach ( array_reverse( $stack ) as [ , $around ] ) {
						$source = '' !== $source ? $source : $around;
					}
					$links[] = array(
						'href'   => $href,
						'text'   => '',
						'source' => $source,
					);
					$open    = array_key_last( $links );
				}
			}
			if ( ! \WP_HTML_Processor::is_void( $name ) ) {
				$stack[] = array( $name, $class );
			}
		}
		return array_map(
			static fn( array $link ): array => array(
				'href'   => $link['href'],
				'text'   => mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', $link['text'] ) ), 0, 100 ),
				'source' => $link['source'],
			),
			$links
		);
	}

	/**
	 * The page of a published post as a visitor sees it, rendered in this request: its block template with the post as
	 * the main query, so blocks and plugins that print into the page (a note of a legal plugin next to the price) render
	 * as on the site. Header and footer template parts stay out, they are the same on every page (see Read_Audit::site()),
	 * and so do navigation blocks as in render_page(). oEmbed neither fetches nor caches anything. '' when the post type
	 * has no template; the globals come back afterwards. What blocks print goes into the result.
	 *
	 * @param \WP_Post $post Published post.
	 */
	public static function render_post( \WP_Post $post ): string {
		$template = self::template(
			array(
				'post'      => $post->ID,
				'post_type' => $post->post_type,
			)
		);
		if ( ! $template ) {
			return '';
		}
		$saved = array( $GLOBALS['wp_query'] ?? null, $GLOBALS['wp_the_query'] ?? null, $GLOBALS['post'] ?? null, $GLOBALS['product'] ?? null );
		$parts = array();
		foreach ( array( 'header', 'footer' ) as $area ) {
			foreach ( get_block_templates( array( 'area' => $area ), 'wp_template_part' ) as $part ) {
				$parts[ (string) $part->slug ] = true;
			}
		}
		$query = new \WP_Query(
			array(
				'p'           => $post->ID,
				'post_type'   => $post->post_type,
				'post_status' => 'publish',
			)
		);
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The main query of the rendered page, restored below.
		$GLOBALS['wp_query'] = $query;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Same.
		$GLOBALS['wp_the_query'] = $query;
		$skip                    = static fn( $pre, array $block ) => 'core/navigation' === $block['blockName'] || ( 'core/template-part' === $block['blockName'] && ( in_array( $block['attrs']['area'] ?? '', array( 'header', 'footer' ), true ) || isset( $parts[ (string) ( $block['attrs']['slug'] ?? '' ) ] ) ) ) ? '' : $pre;
		$meta                    = static fn( $check, $id, string $key ) => str_starts_with( $key, '_oembed_' ) ? true : $check;
		add_filter( 'pre_render_block', $skip, 10, 2 );
		add_filter( 'pre_oembed_result', '__return_empty_string' );
		add_filter( 'update_post_metadata', $meta, 10, 3 );
		ob_start();
		$html = '';
		try {
			// As get_the_block_template_html() renders a single post: inside the loop, so the post is the global one. Once,
			// not in a while loop: a block that runs the main loop itself rewinds it at its end.
			if ( $query->have_posts() ) {
				$query->the_post();
				$html = do_blocks( do_shortcode( (string) $template->content ) );
				// The end of the loop, so loop_end fires as on the page; a block that ran the loop itself rewound it.
				if ( $query->in_the_loop ) {
					$query->have_posts();
				}
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		} finally {
			$html = (string) ob_get_clean() . $html;
			remove_filter( 'pre_render_block', $skip, 10 );
			remove_filter( 'pre_oembed_result', '__return_empty_string' );
			remove_filter( 'update_post_metadata', $meta, 10 );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the globals of the request.
			[ $GLOBALS['wp_query'], $GLOBALS['wp_the_query'], $GLOBALS['post'] ] = $saved;
			if ( $saved[2] instanceof \WP_Post ) {
				setup_postdata( $saved[2] );
			} elseif ( $saved[0] instanceof \WP_Query ) {
				wp_reset_postdata();
			}
			// After setup_postdata(): WooCommerce sets the product of a post on the_post.
			if ( null === $saved[3] ) {
				unset( $GLOBALS['product'] );
			} else {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- The global of WooCommerce, restored.
				$GLOBALS['product'] = $saved[3];
			}
		}
		return $html;
	}

	/**
	 * A block of plain HTML.
	 *
	 * @param string $html HTML.
	 * @return array<string, mixed>
	 */
	private static function raw( string $html ): array {
		return array(
			'blockName'    => null,
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerHTML'    => $html,
			'innerContent' => array( $html ),
		);
	}

	/**
	 * Whether a block renders without an exception, warning or notice.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function renders( array $block ): bool {
		$ok = true;
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Turns render warnings into a finding for this one call.
		set_error_handler(
			static function () use ( &$ok ): bool {
				$ok = false;
				return true;
			}
		);
		try {
			render_block( $block );
		} catch ( \Throwable $e ) {
			$ok = false;
		} finally {
			restore_error_handler();
		}
		return $ok;
	}

	/**
	 * Content key of each block by its ID, as findings name it: a hash of the block type, its attributes without the
	 * leitviaId and its own markup without inner blocks, read by Pipeline::canonical_markup() (KSES of WordPress 7.2 sorts
	 * attributes). Blocks that did not change keep their key when a block above
	 * them shifts their path IDs or a write gives them a leitviaId, see Pipeline::introduced().
	 *
	 * @param string $content Block markup.
	 * @return array<string, string>
	 */
	public static function block_keys( string $content ): array {
		$keys = array();
		foreach ( '' === $content ? array() : self::walk( $content ) as [ $block, $id ] ) {
			$attrs = (array) $block['attrs'];
			unset( $attrs['metadata']['leitviaId'] );
			if ( array() === ( $attrs['metadata'] ?? null ) ) {
				unset( $attrs['metadata'] );
			}
			// Trimmed: a classic block that moves on the top level only gains or loses the blank lines around it.
			$keys[ $id ] = md5( (string) $block['blockName'] . wp_json_encode( $attrs ) . wp_json_encode( Pipeline::canonical_markup( trim( self::html( $block ) ) ) ) );
		}
		return $keys;
	}

	/**
	 * Blocks in document order with their IDs (leitviaId or path ID), the nearest core/query around them and whether they
	 * stand in a section of a pattern, inner blocks included, whitespace left out.
	 *
	 * @param string $content Block markup.
	 * @return \Generator<array{0: array<string, mixed>, 1: string, 2: array<string, mixed>|null, 3: bool}>
	 */
	private static function walk( string $content ): \Generator {
		yield from self::walk_blocks( parse_blocks( $content ), 'p:' );
	}

	/**
	 * Recursive part of walk().
	 *
	 * @param array<int|string, array<string, mixed>> $blocks  Parsed blocks.
	 * @param string                                  $path    Path prefix.
	 * @param array<string, mixed>|null               $query   The nearest core/query around the blocks.
	 * @param bool                                    $pattern Whether the blocks stand in a section of a pattern.
	 * @return \Generator<array{0: array<string, mixed>, 1: string, 2: array<string, mixed>|null, 3: bool}>
	 */
	private static function walk_blocks( array $blocks, string $path, ?array $query = null, bool $pattern = false ): \Generator {
		foreach ( Block_Ids::blocks( $blocks ) as $index => $block ) {
			$id    = Block_Ids::id( $block );
			$inner = $pattern || isset( $block['attrs']['metadata']['patternName'] );
			yield array( $block, '' !== $id ? $id : $path . $index, $query, $inner );
			yield from self::walk_blocks( (array) $block['innerBlocks'], $path . $index . '.', 'core/query' === $block['blockName'] ? $block : $query, $inner );
		}
	}

	/**
	 * Own markup of a block, without its inner blocks.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function html( array $block ): string {
		return implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) );
	}

	/**
	 * Markup without the elements that have the attribute hidden, and their content.
	 *
	 * @param string $html Markup.
	 */
	private static function without_hidden( string $html ): string {
		if ( ! str_contains( $html, 'hidden' ) ) {
			return $html;
		}
		$tags = Block_Edit::processor( $html );
		$cuts = array();
		while ( $tags->next_tag() ) {
			$range = null !== $tags->get_attribute( 'hidden' ) ? $tags->inner_range() : null;
			$end   = $range ? strpos( $html, '>', $range[0] + $range[1] ) : false;
			if ( false !== $end ) {
				$cuts[] = array( $range[2], $end + 1 - $range[2] );
			}
		}
		foreach ( array_reverse( $cuts ) as [ $start, $length ] ) {
			$html = substr_replace( $html, '', $start, $length );
		}
		return $html;
	}

	/**
	 * Whether markup has text or an image with alt text.
	 *
	 * @param string $html Markup.
	 */
	private static function has_text( string $html ): bool {
		if ( '' !== trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), " \t\n\r\0\x0B\u{a0}" ) ) {
			return true;
		}
		return (bool) preg_match( '#<img\b[^>]*\balt\s*=\s*(["\'])\s*[^"\'\s]#i', $html );
	}

	/**
	 * Whether an alt text is a file name: the image file with or without extension, or any name with an image extension.
	 * The name of the site or of the copyright holder is no file name, even when the file carries it, as acme.png the
	 * logo of Acme: that name is the right alt text of a logo.
	 *
	 * @param string $alt  Alt text, lowercase.
	 * @param string $file File name of the image, lowercase.
	 */
	private static function is_file_name( string $alt, string $file ): bool {
		$names = array( get_bloginfo( 'name' ), (string) leitvia_studio_setting( 'organization_copyright_holder' ) );
		if ( in_array( $alt, array_map( static fn( string $name ): string => mb_strtolower( trim( wp_specialchars_decode( $name, ENT_QUOTES ) ) ), $names ), true ) ) {
			return false;
		}
		if ( '' !== $file && in_array( $alt, array( $file, (string) pathinfo( $file, PATHINFO_FILENAME ) ), true ) ) {
			return true;
		}
		return (bool) preg_match( '/^\S+\.(?:jpe?g|png|gif|webp|avif|svg|heic)$/', $alt );
	}

	/**
	 * Findings with place, a readable name of their block beside its ID: the block type and the start of its text, or
	 * the file of its image, so a finding at p:9 says which block that is. The text is the one the page shows, with
	 * prices of shortcodes such as [leitvia_price] in it.
	 *
	 * @param list<array<string, mixed>> $findings Findings.
	 * @param string                     $content  Block markup the IDs belong to.
	 * @return list<array<string, mixed>>
	 */
	public static function places( array $findings, string $content ): array {
		$labels = array();
		$wanted = array_flip( array_map( static fn( array $f ): string => (string) ( $f['block'] ?? '' ), $findings ) );
		foreach ( '' === $content ? array() : self::walk( $content ) as [ $block, $id ] ) {
			if ( ! isset( $wanted[ $id ] ) ) {
				continue;
			}
			$html          = self::html( $block );
			$text          = Outline::plain( $html, 'core/shortcode' !== $block['blockName'] );
			$file          = preg_match( '/<img[^>]+src="([^"]+)"/', $html, $m ) ? wp_basename( (string) wp_parse_url( $m[1], PHP_URL_PATH ) ) : '';
			$what          = '' !== $text ? '"' . mb_substr( $text, 0, 60 ) . ( mb_strlen( $text ) > 60 ? '…' : '' ) . '"' : $file;
			$labels[ $id ] = trim( (string) $block['blockName'] . ' ' . $what );
		}
		foreach ( $findings as &$finding ) {
			if ( isset( $labels[ (string) ( $finding['block'] ?? '' ) ] ) ) {
				$finding['place'] = $labels[ (string) $finding['block'] ];
			}
		}
		unset( $finding );
		return $findings;
	}

	/**
	 * One finding.
	 *
	 * @param string $check    Check name.
	 * @param string $severity error or warning.
	 * @param string $block    Block ID, '' for the page.
	 * @param string $message  What is wrong.
	 * @param string $fix      How to fix it.
	 * @return array{check: string, severity: string, block: string, message: string, fix: string}
	 */
	private static function finding( string $check, string $severity, string $block, string $message, string $fix ): array {
		return array(
			'check'    => $check,
			'severity' => $severity,
			'block'    => $block,
			'message'  => $message,
			'fix'      => $fix,
		);
	}
}
