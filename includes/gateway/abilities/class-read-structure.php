<?php
/**
 * Read abilities for the structure of a page.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway\Abilities;

use LeitviaStudio\Gateway;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities leitvia/get-page-outline and leitvia/get-block.
 */
final class Read_Structure {

	/**
	 * Most posts of get-page-outline with posts, one call instead of one per post.
	 */
	public const MAX_POSTS = 20;

	/**
	 * Registers both abilities. Runs on leitvia_studio_init.
	 */
	public static function register(): void {
		$post   = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'Post ID.', 'leitvia-studio' ),
		);
		$hash   = array( 'type' => 'string' );
		$nodes  = array(
			'type'  => 'array',
			'items' => array(
				'type'       => 'object',
				'properties' => array(
					'text_truncated' => array(
						'type'        => 'boolean',
						'description' => __( 'Only when text was cut: true, and text_length counts the characters of the whole text. Read the whole text with leitvia/get-block before reusing it.', 'leitvia-studio' ),
					),
					'text_length'    => array( 'type' => 'integer' ),
					'text_hash'      => array(
						'type'        => 'string',
						'description' => __( 'Only when text was cut: the first 16 hex characters of the SHA-256 of the whole text, tags stripped, entities decoded, white space collapsed to single spaces and trimmed.', 'leitvia-studio' ),
					),
					'image'          => array(
						'type'        => 'object',
						'description' => __( 'Image of an image or cover block: attachment ID (0 outside the media library), alt text (null without alt attribute) and the decorative mark.', 'leitvia-studio' ),
						'properties'  => array(
							'id'         => array( 'type' => 'integer' ),
							'alt'        => array( 'type' => array( 'string', 'null' ) ),
							'decorative' => array( 'type' => 'boolean' ),
						),
					),
				),
			),
		);
		$string = array( 'type' => 'string' );
		Gateway\Abilities::read(
			'leitvia/get-page-outline',
			__( 'Get page outline', 'leitvia-studio' ),
			__( 'Returns a post as a compact block tree, or with detail slots as one line per block, the short form for finding and changing texts: per block the ID, name, pattern, the first 80 characters of text, its links, the image of image and cover blocks, size, hash and children, plus unhandled shortcodes. Blocks without a stable ID have a path ID such as p:0.2.1 until the next save. Use the document hash as base_hash for changes and leitvia/get-block for full attributes.', 'leitvia-studio' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'post'   => $post,
					'posts'  => array(
						'type'        => 'array',
						'minItems'    => 1,
						'maxItems'    => self::MAX_POSTS,
						'items'       => $post,
						/* translators: %d: most posts per call. */
						'description' => sprintf( __( 'In place of post: up to %d post IDs, one call; items holds their outlines, skipped the IDs agents may not read.', 'leitvia-studio' ), self::MAX_POSTS ),
					),
					'markup' => array(
						'type'        => 'boolean',
						'description' => __( 'true adds content, the whole block markup of the post.', 'leitvia-studio' ),
					),
					'detail' => array(
						'type'        => 'string',
						'enum'        => array( 'slots', 'full' ),
						'default'     => 'full',
						'description' => __( 'slots for one line per block (changing texts), full for the block tree with size and hash per block.', 'leitvia-studio' ),
					),
				),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'id'                   => array( 'type' => 'integer' ),
					'type'                 => $string,
					'hash'                 => $hash,
					'title'                => $string,
					'status'               => $string,
					'template'             => $string,
					'kind'                 => $string,
					'featured_image_place' => array(
						'type'        => 'string',
						'description' => __( 'Only for types with a featured image: the place of the featured image of this post (top, after_first or hidden) from leitvia/update-content, empty while it follows leitvia/set-post-details.', 'leitvia-studio' ),
					),
					'language'             => array(
						'type'        => 'string',
						'description' => __( 'Only with Polylang, for a post with a language: its slug, such as de.', 'leitvia-studio' ),
					),
					'translations'         => array(
						'type'        => 'object',
						'description' => __( 'Only with language: the ID of the post in each language, itself included, by language slug; leitvia/set-page-structure links and unlinks them.', 'leitvia-studio' ),
					),
					'blocks'               => $nodes,
					'slots'                => array(
						'type'        => 'array',
						'items'       => $string,
						'description' => __( 'Only with detail slots, in place of blocks: one line per block, indented by depth, with ID, name, text, links, image with its attachment ID, pattern and template part.', 'leitvia-studio' ),
					),
					'content'              => $string,
					'shortcodes'           => array(
						'type'        => 'array',
						'description' => __( 'Only when present: name and block of each.', 'leitvia-studio' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'name'  => $string,
								'block' => $string,
							),
						),
					),
					'items'                => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'object' ),
						'description' => __( 'Only with posts: the outline of each post in their order.', 'leitvia-studio' ),
					),
					'skipped'              => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'integer' ),
						'description' => __( 'Only with posts: IDs agents may not read or that do not exist.', 'leitvia-studio' ),
					),
				),
			),
			array( self::class, 'outline' ),
			details: __( 'Returns a post as a compact block tree: per block the ID, name, pattern, the first 80 characters of text (when it is longer with text_truncated true, text_length and text_hash of the whole text, which leitvia/get-block returns), the link targets of the block itself (links, only when it has any), for image and cover blocks the image with attachment ID, alt text and decorative mark, size, hash and children. shortcodes: unhandled shortcodes per block. With Polylang language and translations name the language of the post and its translations. Blocks without a stable ID have a path ID such as p:0.2.1 until the next save. Use the document hash as base_hash for changes and get-block for full attributes.', 'leitvia-studio' ) . ' ' . __( 'markup true: content holds the whole post as block markup, one call instead of get-block per block.', 'leitvia-studio' ) . ' ' . __( 'posts in place of post reads several posts in one call, also with markup.', 'leitvia-studio' ) . ' ' . __( 'detail slots: slots in place of blocks, one line per block with ID, name, text, links, image, pattern and template part, a fraction of the size; the document hash stays the base_hash, and a text that ends in … is cut.', 'leitvia-studio' )
		);
		Gateway\Abilities::read(
			'leitvia/get-block',
			__( 'Get block', 'leitvia-studio' ),
			__( 'Returns one block of a post by its ID or path ID (for several blocks read the whole post once with leitvia/get-page-outline and markup true) with all attributes, its markup alone and with children, the image attachments, its hash, the IDs of its children and the document hash. Classic content without blocks is one block p:0 named core/freeform.', 'leitvia-studio' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'post'  => $post,
					'block' => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 200,
						'description' => __( 'Block ID from the page outline.', 'leitvia-studio' ),
					),
				),
				'required'             => array( 'post', 'block' ),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'id'            => $string,
					'id_stable'     => array( 'type' => 'boolean' ),
					'name'          => $string,
					'attributes'    => array( 'type' => 'object' ),
					'inner_html'    => $string,
					'markup'        => array(
						'type'        => 'string',
						'description' => __( 'The block with its children as block markup: change it and send it as content of leitvia/update-template-part, or with the other top-level blocks of a post as content of leitvia/update-content.', 'leitvia-studio' ),
					),
					'attachments'   => array(
						'type'        => 'array',
						'description' => __( 'Images in inner_html that are attachments of this site, in order: attachment ID and the src as written.', 'leitvia-studio' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'id'  => array( 'type' => 'integer' ),
								'url' => $string,
							),
						),
					),
					'hash'          => $hash,
					'children'      => array(
						'type'  => 'array',
						'items' => $string,
					),
					'document_hash' => $hash,
				),
			),
			static fn( $input ) => Gateway\Outline::block( (int) ( $input['post'] ?? 0 ), (string) ( $input['block'] ?? '' ) )
		);
	}

	/**
	 * Callback of get-page-outline: one post, or with posts up to MAX_POSTS in one call, those agents may not read
	 * listed in skipped, so checking many pages costs one call against the rate limit.
	 *
	 * @param mixed $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function outline( $input ) {
		$input  = is_array( $input ) ? $input : array();
		$markup = ! empty( $input['markup'] );
		$slots  = 'slots' === ( $input['detail'] ?? 'full' );
		if ( isset( $input['post'] ) === isset( $input['posts'] ) ) {
			return Gateway\Block_Edit::invalid( 'posts', __( 'Send one post ID as post or several as posts, not both.', 'leitvia-studio' ) );
		}
		if ( isset( $input['post'] ) ) {
			return Gateway\Outline::page( (int) $input['post'], $markup, $slots );
		}
		$out = array(
			'items'   => array(),
			'skipped' => array(),
		);
		foreach ( array_slice( array_values( array_unique( array_map( 'intval', (array) $input['posts'] ) ) ), 0, self::MAX_POSTS ) as $id ) {
			$page = Gateway\Outline::page( $id, $markup, $slots );
			if ( is_wp_error( $page ) ) {
				$out['skipped'][] = $id;
			} else {
				$out['items'][] = $page;
			}
		}
		return $out;
	}
}
