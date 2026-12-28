<?php
/**
 * Page structure for agents.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

defined( 'ABSPATH' ) || exit;

/**
 * A post as a compact tree of blocks with IDs and hashes, and single blocks with their full attributes. Templates,
 * template parts, patterns and synced patterns appear as references, never inline.
 */
final class Outline {

	/**
	 * Characters of text per block in the outline.
	 */
	public const TEXT_LENGTH = 80;

	/**
	 * Outline of a post: id, hash, title, status, template, kind and the block tree; shortcodes no plugin handles, with
	 * their block, when there are any (see Content_Checks::unknown_shortcodes()); with markup the content as stored.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $markup  Whether content holds the whole block markup.
	 * @param bool $slots   Whether slots with one line per block (lines()) takes the place of the block tree.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function page( int $post_id, bool $markup = false, bool $slots = false ) {
		$post = self::post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$shortcodes = Content_Checks::unknown_shortcodes( $post->post_content );
		$blocks     = self::markup( $post->post_content );
		return array(
			'id'       => $post->ID,
			'type'     => $post->post_type,
			'hash'     => Hashes::document( $post->ID ),
			'title'    => $post->post_title,
			'status'   => $post->post_status,
			'template' => (string) get_page_template_slug( $post ),
			'kind'     => (string) get_post_meta( $post->ID, '_leitvia_page_kind', true ),
		) + ( post_type_supports( $post->post_type, 'thumbnail' ) ? array( 'featured_image_place' => (string) get_post_meta( $post->ID, Abilities\Setup::FEATURED_IMAGE_META, true ) ) : array() ) + \LeitviaStudio\Model\Languages::read( $post->ID ) + ( $slots ? array( 'slots' => self::lines( $blocks ) ) : array( 'blocks' => $blocks ) ) + ( $shortcodes ? array( 'shortcodes' => $shortcodes ) : array() ) + ( $markup ? array( 'content' => $post->post_content ) : array() );
	}

	/**
	 * One block by leitviaId or path ID, with attributes, own markup, markup with children, hash, child IDs and the
	 * document hash.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $id      leitviaId or path ID such as p:0.2.1.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function block( int $post_id, string $id ) {
		$post = self::post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$found = self::find( Block_Ids::blocks( parse_blocks( $post->post_content ) ), $id );
		if ( ! $found ) {
			return Rejection::make(
				'leitvia_not_found',
				__( 'The page has no block with this ID. Read the page outline for the current IDs.', 'leitvia-studio' ),
				404,
				'block',
				array(
					'post'  => $post->ID,
					'block' => $id,
				),
				'leitvia/get-page-outline'
			);
		}
		[ $block, $path ] = $found;
		// Custom HTML and classic content are nothing but their markup: empty, the read would hide what the block held
		// (a shortcode, an embed) from a comparison. Other blocks may be empty (dynamic blocks render on the server).
		if ( in_array( self::name( $block ), array( 'core/html', 'core/freeform' ), true ) && '' === trim( (string) $block['innerHTML'] ) && ! $block['innerBlocks'] ) {
			return Rejection::make(
				'leitvia_empty_block',
				__( 'The block holds no markup. Read the page outline again; if the block is still empty there, it has no content to keep.', 'leitvia-studio' ),
				409,
				'empty_block',
				array(
					'post'  => $post->ID,
					'block' => $id,
				),
				'leitvia/get-page-outline'
			);
		}
		$children = array();
		foreach ( Block_Ids::blocks( (array) $block['innerBlocks'] ) as $index => $child ) {
			$children[] = self::key( $child, $path . '.' . $index );
		}
		return array(
			'id'            => self::key( $block, $path ),
			'id_stable'     => '' !== Block_Ids::id( $block ),
			'name'          => self::name( $block ),
			'attributes'    => (object) $block['attrs'],
			'inner_html'    => (string) $block['innerHTML'],
			'markup'        => serialize_block( $block ),
			'attachments'   => self::attachments( (string) $block['innerHTML'] ),
			'hash'          => Hashes::block( $block ),
			'children'      => $children,
			'document_hash' => Hashes::document( $post->ID ),
		);
	}

	/**
	 * Block tree of markup that is no post, such as a pattern (leitvia/get-pattern): the nodes of the page outline,
	 * with the path IDs (p:0.1.2) edits of compose-page and replace-pattern name.
	 *
	 * @param string $content Block markup.
	 * @return list<array<string, mixed>>
	 */
	public static function markup( string $content ): array {
		return self::tree( Block_Ids::blocks( parse_blocks( $content ) ), 'p:' );
	}

	/**
	 * The outline of markup as one line per block, indented by depth: ID, block name without core/, text, links and
	 * image, and where the block has them the ID of the image, the pattern and the template part. Holds what an agent
	 * needs to fill a pattern or change a page by block ID at a fraction of the tokens of markup and outline.
	 *
	 * @param list<array<string, mixed>> $nodes Nodes of markup() or page().
	 * @param int                        $depth Depth of the nodes.
	 * @return list<string>
	 */
	public static function lines( array $nodes, int $depth = 0 ): array {
		$lines = array();
		foreach ( $nodes as $node ) {
			$line = str_repeat( '  ', $depth ) . $node['id'] . ' ' . preg_replace( '#^core/#', '', (string) $node['name'] );
			if ( '' !== $node['text'] ) {
				$line .= ': ' . $node['text'] . ( empty( $node['text_truncated'] ) ? '' : '…' );
			}
			if ( ! empty( $node['links'] ) ) {
				$line .= ' -> ' . implode( ' ', $node['links'] );
			}
			if ( ! empty( $node['image'] ) ) {
				$line .= ' [img' . ( $node['image']['id'] ? ' ' . $node['image']['id'] : '' ) . ( $node['image']['decorative'] ? ' decorative' : ' alt=' . (string) $node['image']['alt'] ) . ']';
			}
			// pattern:<slug>, block:<ID> of a Lab pattern, part:<theme>//<slug>.
			if ( ! empty( $node['pattern'] ) ) {
				$line .= ' [' . $node['pattern'] . ']';
			}
			if ( ! empty( $node['ref'] ) ) {
				$line .= ' [part:' . $node['ref'] . ']';
			}
			$lines[] = $line;
			array_push( $lines, ...self::lines( $node['children'], $depth + 1 ) );
		}
		return $lines;
	}

	/**
	 * A parsed block and its path ID, found by leitviaId or path ID; null when there is none.
	 *
	 * @param list<array<string, mixed>> $blocks Parsed blocks without whitespace, see Block_Ids::blocks().
	 * @param string                     $id     leitviaId or path ID.
	 * @param string                     $path   Path prefix.
	 * @return array{0: array<string, mixed>, 1: string}|null
	 */
	public static function find( array $blocks, string $id, string $path = 'p:' ): ?array {
		foreach ( $blocks as $index => $block ) {
			$here = $path . $index;
			if ( Block_Ids::id( $block ) === $id || $here === $id ) {
				return array( $block, $here );
			}
			$inner = self::find( Block_Ids::blocks( (array) $block['innerBlocks'] ), $id, $here . '.' );
			if ( $inner ) {
				return $inner;
			}
		}
		return null;
	}

	/**
	 * The post when the current user may read it through the gateway, else leitvia_out_of_scope. A missing post gets
	 * the same answer, so private posts cannot be told apart from missing ones.
	 *
	 * @param int $post_id Post ID.
	 * @return \WP_Post|\WP_Error
	 */
	private static function post( int $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || ! Scope::readable( $post ) ) {
			return Rejection::make( 'leitvia_out_of_scope', __( 'Agents may not read this object. Only published or draft content of the allowed post types is open to them, content behind a password only to users who may edit it.', 'leitvia-studio' ), 403, 'scope', array( 'post' => $post_id ), '', 'never' );
		}
		return $post;
	}

	/**
	 * Tree nodes of a block list.
	 *
	 * @param list<array<string, mixed>> $blocks Parsed blocks without whitespace.
	 * @param string                     $path   Path prefix.
	 * @return list<array<string, mixed>>
	 */
	private static function tree( array $blocks, string $path ): array {
		$nodes = array();
		foreach ( $blocks as $index => $block ) {
			// A shortcode block keeps its shortcode, so an agent sees which one it is; other blocks show the text the
			// page shows, with a bound price ([leitvia_price] of an add-on) resolved. A menu entry keeps its words in the
			// attribute label, not in its markup.
			$here       = $path . $index;
			$serialized = serialize_block( $block );
			$attrs      = (array) $block['attrs'];
			$html       = in_array( $block['blockName'], array( 'core/navigation-link', 'core/navigation-submenu', 'core/home-link' ), true ) ? ( $attrs['label'] ?? '' ) : $block['innerHTML'];
			$text       = self::plain( (string) $html, 'core/shortcode' !== $block['blockName'] );
			$node       = array(
				'id'        => self::key( $block, $here ),
				'id_stable' => '' !== Block_Ids::id( $block ),
				'name'      => self::name( $block ),
				'pattern'   => self::pattern( $block ),
				'text'      => mb_substr( $text, 0, self::TEXT_LENGTH ),
				'bytes'     => strlen( $serialized ),
				'hash'      => Hashes::of( $serialized ),
				'children'  => self::tree( Block_Ids::blocks( (array) $block['innerBlocks'] ), $here . '.' ),
			);
			// A text cut at TEXT_LENGTH says so, with its length and the hash of the whole text, so an agent neither
			// copies the cut text as the whole nor loses track of which block holds it.
			if ( mb_strlen( $text ) > self::TEXT_LENGTH ) {
				$node['text_truncated'] = true;
				$node['text_length']    = mb_strlen( $text );
				$node['text_hash']      = Hashes::of( $text );
			}
			$links = self::links( $block );
			if ( $links ) {
				$node['links'] = $links;
			}
			$image = self::image( $block );
			if ( $image ) {
				$node['image'] = $image;
			}
			if ( 'core/template-part' === $block['blockName'] && ! empty( $attrs['slug'] ) ) {
				$node['ref'] = ( $attrs['theme'] ?? get_stylesheet() ) . '//' . $attrs['slug'];
			}
			$nodes[] = $node;
		}
		return $nodes;
	}

	/**
	 * Plain text of block markup as a reader sees it: shortcodes resolved, no tags, entities decoded, white space on one
	 * line, a line break as a space (else the words on both sides of a br run together). The outline, the table of
	 * contents and the places of findings share it.
	 *
	 * @param string $html       Markup.
	 * @param bool   $shortcodes Whether to resolve shortcodes.
	 */
	public static function plain( string $html, bool $shortcodes = true ): string {
		$html = $shortcodes && str_contains( $html, '[' ) ? do_shortcode( $html ) : $html;
		return self::one_line( self::decoded( (string) preg_replace( '#<br\s*/?>#i', ' ', $html ) ) );
	}

	/**
	 * Text of markup without tags and entities, trimmed; unlike plain() it keeps line breaks and runs of spaces inside.
	 *
	 * @param string $html Markup.
	 */
	public static function decoded( string $html ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * A text on one line: each run of spaces, tabs and line breaks becomes one space. Non-breaking spaces (U+00A0,
	 * U+202F, U+2007) stay, as they hold "ab 14,90 €" or "10 %" together; \s of a /u pattern would take them too.
	 *
	 * @param string $text Text.
	 */
	public static function one_line( string $text ): string {
		return trim( (string) preg_replace( '/[^\S\x{00A0}\x{202F}\x{2007}]+/u', ' ', $text ) );
	}

	/**
	 * Link targets of a block itself, in order: the url of a navigation link or submenu, and every href in its own
	 * markup. Links of inner blocks belong to those blocks.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return list<string>
	 */
	private static function links( array $block ): array {
		$links = array();
		if ( in_array( $block['blockName'], array( 'core/navigation-link', 'core/navigation-submenu' ), true ) && isset( $block['attrs']['url'] ) ) {
			$links[] = (string) $block['attrs']['url'];
		}
		$tags = new \WP_HTML_Tag_Processor( (string) $block['innerHTML'] );
		while ( $tags->next_tag( array( 'tag_name' => 'a' ) ) ) {
			$href = $tags->get_attribute( 'href' );
			if ( null !== $href ) {
				$links[] = is_string( $href ) ? $href : '';
			}
		}
		return $links;
	}

	/**
	 * The image of an image or cover block: attachment ID (0 for an image outside the media library), alt text (null
	 * when the img has no alt attribute) and the decorative mark metadata.leitviaDecorative; null for other blocks and
	 * for a cover without an image.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return array{id: int, alt: ?string, decorative: bool}|null
	 */
	private static function image( array $block ): ?array {
		if ( ! in_array( $block['blockName'], array( 'core/image', 'core/cover' ), true ) ) {
			return null;
		}
		$tags = new \WP_HTML_Tag_Processor( (string) $block['innerHTML'] );
		if ( ! $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
			return null;
		}
		$alt = $tags->get_attribute( 'alt' );
		$id  = (int) ( $block['attrs']['id'] ?? 0 );
		return array(
			'id'         => $id ? $id : (int) ( self::attachments( (string) $block['innerHTML'] )[0]['id'] ?? 0 ),
			'alt'        => null === $alt ? null : ( is_string( $alt ) ? $alt : '' ),
			'decorative' => true === ( $block['attrs']['metadata']['leitviaDecorative'] ?? null ),
		);
	}

	/**
	 * Block name; classic content without block delimiters is core/freeform, as the editor shows it.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function name( array $block ): string {
		return (string) ( $block['blockName'] ?? 'core/freeform' );
	}

	/**
	 * Images in a block's own markup that are attachments of this site, in order: found by URL, else by the class
	 * wp-image-<id> that the editor and classic content set (sized URLs such as -1024x683 have no direct match).
	 *
	 * @param string $html Markup.
	 * @return list<array{id: int, url: string}>
	 */
	private static function attachments( string $html ): array {
		$found = array();
		$tags  = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
			$url = $tags->get_attribute( 'src' );
			$url = is_string( $url ) ? $url : '';
			$id  = '' !== $url ? attachment_url_to_postid( $url ) : 0;
			if ( ! $id && preg_match( '/(?:^|\s)wp-image-(\d+)(?:\s|$)/', (string) $tags->get_attribute( 'class' ), $match ) && 'attachment' === get_post_type( (int) $match[1] ) ) {
				$id = (int) $match[1];
			}
			if ( $id ) {
				$found[] = array(
					'id'  => $id,
					'url' => $url,
				);
			}
		}
		return $found;
	}

	/**
	 * The leitviaId of a block, else its path ID.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @param string               $path  Path ID.
	 */
	private static function key( array $block, string $path ): string {
		$id = Block_Ids::id( $block );
		return '' !== $id ? $id : $path;
	}

	/**
	 * Pattern the block comes from: metadata.patternName that core sets on insert, else the Lab reference of a synced
	 * pattern (block:<ID>) or a pattern block (pattern:<slug>); null for none.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function pattern( array $block ): ?string {
		$attrs = (array) $block['attrs'];
		return match ( true ) {
			! empty( $attrs['metadata']['patternName'] ) => \LeitviaStudio\Lab\Status::of_name( (string) $attrs['metadata']['patternName'] ),
			'core/block' === $block['blockName'] && ! empty( $attrs['ref'] ) => 'block:' . (int) $attrs['ref'],
			'core/pattern' === $block['blockName'] && ! empty( $attrs['slug'] ) => 'pattern:' . $attrs['slug'],
			default => null,
		};
	}
}
