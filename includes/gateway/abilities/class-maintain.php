<?php
/**
 * Maintenance abilities: content, internal links, alt text, patterns of sections, trash and media deletion.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway\Abilities;

use LeitviaStudio\Gateway\Abilities;
use LeitviaStudio\Gateway\Block_Edit;
use LeitviaStudio\Gateway\Block_Ids;
use LeitviaStudio\Gateway\Content_Checks;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Normalize;
use LeitviaStudio\Gateway\Outline;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Gateway\Rejection;
use LeitviaStudio\Gateway\Scope;
use LeitviaStudio\Lab\Status;
use LeitviaStudio\Media_Focal;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities leitvia/update-content, leitvia/repair-links, leitvia/set-alt-text, leitvia/fix-button-colors,
 * leitvia/add-read-more, leitvia/replace-pattern, leitvia/insert-section, leitvia/remove-section, leitvia/trash-content and leitvia/delete-media. Each one changes
 * one post through Pipeline::run(). Link repairs and alt texts are corrections (autonomous by default); a live write
 * of any of them but delete-media gets a change package, so leitvia/rollback can undo it. Trashing and deleting
 * always wait for a person (target remove, see Autonomy::person_decides()).
 */
final class Maintain {

	/**
	 * Icons for copies of an entry in a section that moved to another pattern, in this order, each only where the
	 * section does not use it yet.
	 */
	private const SPARE_ICONS = array( 'circle-check', 'flag', 'target', 'lightbulb', 'rocket', 'award', 'star', 'sparkles', 'calendar', 'clipboard-check', 'handshake', 'settings' );

	/**
	 * Texts of the old section the last replace-pattern found no place for in the new pattern, quoted, see lost().
	 *
	 * @var list<string>
	 */
	private static array $lost = array();

	/**
	 * Most items of one call of set-alt-text. Each item runs the checks and writes its post; 100 took longer than the
	 * 300 seconds a request may run, 25 answer well within it. More images go in further calls.
	 */
	public const MAX_ALT_TEXTS = 25;

	/**
	 * Most posts of one call of fix-button-colors.
	 */
	public const MAX_BUTTON_POSTS = 50;

	/**
	 * Most posts one usage search of trash-content and delete-media reads.
	 */
	private const MAX_USAGE = 100;

	/**
	 * Statuses of posts that count as places of use.
	 */
	private const USE_STATUSES = array( 'publish', 'future', 'draft', 'pending' );

	/**
	 * Statuses visitors see.
	 */
	private const PUBLIC_STATUSES = array( 'publish', 'future' );

	/**
	 * Grounds of the section that wrap of leitvia/insert-section gives a block: the attributes of its group, as the
	 * patterns set them.
	 */
	private const GROUNDS = array(
		'surface'     => array( 'backgroundColor' => 'surface' ),
		'surface-alt' => array( 'backgroundColor' => 'surface-alt' ),
		'inverse'     => array( 'className' => 'is-style-inverse' ),
	);

	/**
	 * Registers the abilities. Runs on leitvia_studio_init.
	 */
	public static function register(): void {
		$post      = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'Post ID from leitvia/list-content.', 'leitvia-studio' ),
		);
		$overwrite = array(
			'destructive' => true,
			'idempotent'  => false,
		);
		Abilities::write(
			'leitvia/update-content',
			__( 'Update content', 'leitvia-studio' ),
			__( 'Updates title, excerpt, slug, date, status, author, terms, fields, rows, featured image, template, parent and the blocks of one post in one operation, blocks found by their ID with the edits of leitvia/update-block; one edit that fails rejects the call, and data.errors names up to ten. content replaces the whole content with block markup. Read the post with leitvia/get-page-outline first and send its hash as base_hash; a slug or parent change lands at most as a suggestion.', 'leitvia-studio' ),
			'maintain',
			$overwrite,
			array(
				'properties'           => array(
					'post'                 => $post,
					'title'                => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 200,
					),
					'excerpt'              => array(
						'type'      => 'string',
						'maxLength' => 1000,
					),
					'slug'                 => array(
						'type'    => 'string',
						'pattern' => '^[a-z0-9-]+$',
					),
					'blocks'               => array(
						'type'        => 'array',
						'maxItems'    => 50,
						'description' => __( 'Edits of single blocks; a whole section of a pattern is removed, added or swapped with leitvia/remove-section, leitvia/insert-section or leitvia/replace-pattern.', 'leitvia-studio' ),
						'items'       => array(
							'type'                 => 'object',
							'properties'           => array(
								'block'        => array(
									'type'        => 'string',
									'minLength'   => 1,
									'maxLength'   => 200,
									'description' => __( 'Block ID or path ID from the outline.', 'leitvia-studio' ),
								),
								'text'         => array(
									'type'        => 'string',
									'maxLength'   => 5000,
									'description' => __( 'Plain text of a paragraph, heading, list item or button.', 'leitvia-studio' ),
								),
								'link_text'    => array(
									'type'        => 'string',
									'minLength'   => 1,
									'maxLength'   => 500,
									'description' => __( 'Part of text that stays linked when the text holds a link, such as the mail address in a contact line; with url it links that part of a text without a link. Without it a link around the whole text stays around the whole new text, a mailto: or tel: link only when url goes with it, any other link around its old words, and a text without them is refused unless the link only points to #.', 'leitvia-studio' ),
								),
								'url'          => array(
									'type'        => 'string',
									'maxLength'   => 2000,
									'description' => __( 'Link of a button, or of the one link in a paragraph, heading or list item (mailto: and tel: work too); "" without link_text takes that link out and keeps its words.', 'leitvia-studio' ),
								),
								'attributes'   => array(
									'type'        => 'object',
									'description' => __( 'Attributes from leitvia/list-blocks, checked as in leitvia/update-block; null keeps the default of an attribute.', 'leitvia-studio' ),
								),
								'add_link'     => Build::add_link_schema(),
								'links'        => Build::links_schema(),
								'unlink'       => Build::unlink_schema(),
								'replace_text' => Build::replace_text_schema(),
								'emphasis'     => Build::emphasis_schema(),
								'strike'       => Build::strike_schema(),
								'nowrap'       => Build::nowrap_schema(),
								'strong'       => Build::strong_schema(),
								'code'         => Build::code_schema(),
								'mark'         => Build::mark_schema(),
								'bind'         => Build::bind_schema(),
								'image'        => Build::image_schema(),
								'video'        => Build::video_schema(),
								'caption'      => Build::caption_schema(),
								'table'        => Build::table_schema(),
								'columns'      => Build::columns_schema(),
								'anchor'       => Build::anchor_schema(),
							) + Build::structure_schema(),
							'required'             => array( 'block' ),
							'additionalProperties' => false,
						),
					),
					'content'              => array(
						'type'        => 'string',
						'minLength'   => 1,
						'description' => __( 'Block markup that replaces the whole content; not together with blocks.', 'leitvia-studio' ),
					),
					'date'                 => Content::date_schema(),
					'status'               => array(
						'type'        => 'string',
						'enum'        => array( 'draft', 'pending', 'publish', 'future' ),
						'description' => __( 'New status of the post; future needs a date in the future.', 'leitvia-studio' ),
					),
					'author'               => Content::author_schema(),
					'author_name'          => Content::author_name_schema(),
					'author_page'          => Content::author_page_schema(),
					'terms'                => Content::terms_schema(),
					'primary_category'     => Content::primary_schema(),
					'fields'               => Content::fields_schema(),
					'rows'                 => Content::rows_schema(),
					'featured_image'       => Content::image_schema( false ),
					'comment_status'       => Content::comment_status_schema(),
					'menu_order'           => Content::menu_order_schema(),
					'featured_image_place' => array(
						'type'        => 'string',
						'enum'        => array_merge( array( '' ), Setup::FEATURED_IMAGE_PLACES ),
						'description' => __( 'Where the featured image stands on the page of this post or page: top (where the template has it), after_first (after the first block of the content, such as the lead or the first section) or hidden; empty follows featured_image or page_featured_image of leitvia/set-post-details.', 'leitvia-studio' ),
					),
					'kind'                 => array(
						'type'        => 'string',
						'enum'        => array_merge( array( '' ), Build::PAGE_KINDS ),
						'description' => __( 'Kind of the page, such as imprint or privacy for a legal text that was imported or written before; empty clears it. A legal kind (imprint, privacy, terms, withdrawal, accessibility) keeps the page at suggest: the change waits in a package for a person.', 'leitvia-studio' ),
					),
					'template'             => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9-]*$',
						'description' => __( 'Template of the contract: a page template for pages, a single template for the other types. Empty or default: the standard template.', 'leitvia-studio' ),
					),
					'parent'               => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'description' => __( 'ID of the new parent page from leitvia/list-content, 0 for the top level; only for pages and other hierarchical types.', 'leitvia-studio' ),
					),
				),
				'required'             => array( 'post' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_update_content' ),
			details: __( 'Updates title, excerpt, slug, date, status, author, terms, fields, rows of repeaters, featured image, comment status and the texts and button links of several blocks of one post in one operation, blocks found by their ID from the outline. Per block, url changes the one link of a text too, link_text names the part that stays linked, add_link sets a new link on a passage, replace_text changes words in a text and keeps its links and inline formatting, in classic blocks too, caption the caption of a figure, columns the column count of a grid or a gallery and anchor the HTML anchor of a block, as in leitvia/update-block, the anchors checked on the result of all blocks, so one moves from a block to another in the same call; remove, repeat, move and insert (with position) take blocks out of their parent, copy them, move them or add a block of leitvia/list-blocks next to them, such as a read more link in the card of a query loop, as the edits of leitvia/compose-page do, in order, so later IDs count from the result; replace puts a new block in place of one, wrap puts a block and the blocks after it unchanged into a group, with a block style such as a notice box or without one and with attributes such as leitviaLang (unwrap takes them out again), and all of them work on the top level of older content too (blocks of running text, no section of a pattern). The blocks change in one write: one edit that fails rejects the call, target.block with edit (its index) name the first, and data.errors lists up to ten failed edits with edit, block and message, so one more call can fix them all; after a failure the check ends at the next change of structure, such as remove or insert, because IDs move there. status publishes a draft, schedules it (future, with a date) or takes a post back to draft or pending; like every change it follows the autonomy level, so at a lower level it waits in a change package, and publishing needs the right to publish when it is applied. Terms, fields, rows, featured image and template follow the rules of leitvia/create-content; terms replace those of their taxonomy, and template switches the post to another template of the contract (page-landing for a page). Instead of blocks, content replaces the whole content with block markup, for example to turn classic content into blocks; the new content may hold no classic block. parent moves a page below another page of the same type, 0 to the top level; a page cannot go below itself or one of its subpages. Read the post with leitvia/get-page-outline first and send its hash as base_hash. A slug or parent change is a URL change and lands at most as a suggestion; after a slug change leitvia/repair-links with auto points the links of other posts to the new address, after a parent change leitvia/repair-links with from and to. Per block, attributes changes attributes from leitvia/list-blocks and image sets the image, both as in leitvia/update-block.', 'leitvia-studio' )
		);
		$link    = array(
			'type'        => 'string',
			'minLength'   => 1,
			'maxLength'   => 2000,
			'description' => __( 'A link as it stands in the href of the post (from), or its new target (to).', 'leitvia-studio' ),
		);
		$image   = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'Attachment ID of the image.', 'leitvia-studio' ),
		);
		$alt     = array(
			'type'        => 'string',
			'minLength'   => 1,
			'maxLength'   => 500,
			'description' => __( 'Alt text that says what the image shows.', 'leitvia-studio' ),
		);
		$caption = array(
			'type'        => 'string',
			'maxLength'   => 1000,
			'description' => __( 'Without post and block only: caption of the image in the media library, text with a, em and strong; "" deletes it. Left out, the caption stays. With caption, alt may be left out and stays.', 'leitvia-studio' ),
		);
		$block   = array(
			'type'        => 'string',
			'minLength'   => 1,
			'maxLength'   => 200,
			'description' => __( 'Block ID or path ID of the image or cover block from the outline.', 'leitvia-studio' ),
		);
		$src     = array(
			'type'        => 'string',
			'minLength'   => 1,
			'maxLength'   => 2000,
			'description' => __( 'With post, instead of image and block: the address of the image as it stands in src.', 'leitvia-studio' ),
		);
		Abilities::write(
			'leitvia/repair-links',
			__( 'Repair links', 'leitvia-studio' ),
			__( 'Repairs internal links of one post: from pairs of old and new link, or with auto through the old slugs WordPress keeps for redirects; a pair may also point a link to an https, mailto or tel address. External links are never requested, only listed in the report, as are links that lead nowhere. The base hash is the hash of the post from leitvia/get-page-outline.', 'leitvia-studio' ) . ' ' . __( 'Without post it repairs every post of the site in one call, base_hash empty.', 'leitvia-studio' ),
			'maintain',
			$overwrite,
			array(
				'properties'           => array(
					'post'  => $post,
					'links' => array(
						'type'     => 'array',
						'maxItems' => 50,
						'items'    => array(
							'type'                 => 'object',
							'properties'           => array(
								'from' => $link,
								'to'   => $link,
							),
							'required'             => array( 'from', 'to' ),
							'additionalProperties' => false,
						),
					),
					'auto'  => array(
						'type'        => 'boolean',
						'description' => __( 'Find links to posts whose slug changed and point them to the current address.', 'leitvia-studio' ) . ' ' . __( 'Links that name a post by its ID (/?p=12) get its address too.', 'leitvia-studio' ),
					),
					// Without post: report.next of the call before; explained in details, so no string of its own.
					'after' => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
				),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_repair_links' ),
			false,
			details: __( 'Repairs internal links of one post: from pairs of old and new link, or with auto through the old slugs WordPress keeps for redirects. The base hash is the hash of the post from leitvia/get-page-outline. A pair may also point a link to an https, mailto or tel address of another site, such as a page that moved to a shop of its own, or name an external link by its whole address as from. External links are never requested, only listed in the report, as are internal links that lead nowhere and cannot be resolved. Links with an empty href or a # without target are listed under empty, with in (content or page) and their class.', 'leitvia-studio' ) . ' ' . __( 'Without post: every post with such a link, up to 50 per call in one package (notice says when to call again). A link to the site the posts are imported from is refused with old_site; links of an imported post that lead nowhere wait for their post (report.waiting): repair them after the whole import.', 'leitvia-studio' ) . ' ' . __( 'Without post and with no link to repair the answer is no error: mode unchanged, an empty report.repaired and report.posts with the external links, the links that lead nowhere (unresolved) and those without target (empty) per post, 50 posts at a time; send report.next as after for the next ones until it is null.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/localize-media',
			__( 'Localize media', 'leitvia-studio' ),
			__( 'Points every place of one post that loads a file of another host to a file of the media library instead, in any block, so visitors ask no other host. First take the file into the library with leitvia/add-media; leitvia/audit-site reports such places (leitvia/foreign-media). The base hash is the hash of the post from leitvia/get-page-outline; a post that does not use the address is refused with nothing_to_fix.', 'leitvia-studio' ),
			'maintain',
			$overwrite,
			array(
				'properties'           => array(
					'post'  => $post,
					'from'  => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 2000,
						'description' => __( 'Address of the file of the other host, as it stands in the content.', 'leitvia-studio' ) . ' ' . __( 'Or an absolute address of this site: it becomes the path of the file without host.', 'leitvia-studio' ),
					),
					'media' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'Attachment ID of the file in the media library that takes its place.', 'leitvia-studio' ),
					),
				),
				'required'             => array( 'post', 'from', 'media' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_localize_media' ),
			details: __( 'Points every place of one post that loads a file of another host to a file of the media library instead: src, srcset, poster, links and url in block comments, in any block, classic content included, so the browser of a visitor asks no other host. Alt texts, captions and the rest of the markup stay; an image whose srcset named other files of the other host loses srcset and sizes. First take the file into the library with leitvia/add-media and its url (images of other hosts are fetched once by the server); leitvia/audit-site reports such places (leitvia/foreign-media). The base hash is the hash of the post from leitvia/get-page-outline. A post that does not use the address is refused with nothing_to_fix.', 'leitvia-studio' ) . ' ' . __( 'With an absolute address of this site as from, every place of it points to the file of media as a path without host, for example an image that showed another size: the way to reset the address of an image without sending the whole content.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/set-alt-text',
			__( 'Set alt text', 'leitvia-studio' ),
			__( 'Sets the alt text of an image: without post and block on the attachment in the media library, with post and block on one image or cover block, with post and src on every image with that address in the post. Many images go in items, one call and package. leitvia/get-page-outline returns the hashes. The alt text check applies; ai_generated sets or removes the AI mark, focal the focal point that cropped images show.', 'leitvia-studio' ),
			'maintain',
			$overwrite,
			array(
				'properties'           => array(
					'image'        => $image,
					'src'          => $src,
					'alt'          => $alt,
					'post'         => $post,
					'block'        => $block,
					'ai_generated' => array(
						'type'        => 'boolean',
						'description' => __( 'Without post and block only: true marks the image as made with AI (as ai_generated of leitvia/add-media), false takes the mark off; left out, the mark stays.', 'leitvia-studio' ),
					),
					'focal'        => array(
						'type'                 => 'object',
						'description'          => __( 'Without post and block only: the focal point of the image, x from the left and y from the top, each between 0 and 1. Every place that crops the image keeps this point in view, such as the face of a portrait or the product of a still life; 0.5 and 0.5 is the middle and removes it. With focal, alt may be left out and stays.', 'leitvia-studio' ),
						'properties'           => array(
							'x' => array(
								'type'        => 'number',
								'description' => __( 'From the left edge, 0 to 1.', 'leitvia-studio' ),
								'minimum'     => 0,
								'maximum'     => 1,
							),
							'y' => array(
								'type'        => 'number',
								'description' => __( 'From the top edge, 0 to 1.', 'leitvia-studio' ),
								'minimum'     => 0,
								'maximum'     => 1,
							),
						),
						'required'             => array( 'x', 'y' ),
						'additionalProperties' => false,
					),
					'caption'      => $caption,
					'items'        => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => self::MAX_ALT_TEXTS,
						'items'    => array(
							'type'                 => 'object',
							'properties'           => array(
								'image'     => $image,
								'src'       => $src,
								'alt'       => $alt,
								'caption'   => $caption,
								'post'      => $post,
								'block'     => $block,
								'base_hash' => array(
									'type'        => 'string',
									'description' => __( 'Hash of the attachment, or of the post with post and block; items on the same post send the hash read before the call.', 'leitvia-studio' ),
								),
							),
							// An item with caption may leave alt out; describe_set_alt_text() asks for one of them.
							'required'             => array( 'base_hash' ),
							'additionalProperties' => false,
						),
					),
				),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_set_alt_text' ),
			false,
			details: __( 'Sets the alt text of an image: without post and block on the attachment in the media library (base_hash of the attachment), with post and block on one image or cover block that shows it (base_hash of the post). leitvia/get-page-outline returns both hashes, for the attachment with its ID as post. Many images: items, one call and package. With post and src instead of image and block it sets the alt text of every image with that address in the post, in any block: images without an attachment ID or wp-image class in paragraphs, lists and classic content of older posts (src as it stands in the content, with or without the host of this site). The alt text check applies. ai_generated marks the image in the media library as made with AI, or takes the mark off with false. focal sets the focal point of the image in the media library (x from the left, y from the top, 0 to 1): wherever the image is cropped (an image block with an aspect ratio, the featured image, cards, image pairs, media and text, a cover without a focal point of its own) it shows this point instead of the middle; alt may then be left out. Set it for every image that is cropped: the face of a portrait, the product of a product photo. leitvia/list-media returns it as focal.', 'leitvia-studio' ) . ' ' . __( 'caption sets the caption of the image in the media library, such as a photo credit, also in items; "" deletes it, and alt may then be left out.', 'leitvia-studio' ) . ' ' . __( 'A caption is visible text: like a change to a published post it waits in a change package while the autonomy of the content asks for a person; an alt text alone counts as a correction.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/fix-button-colors',
			__( 'Fix button colors', 'leitvia-studio' ),
			__( 'Gives the buttons of many posts the colors of the theme again: every core/button with fixed colors loses them, so it takes the button colors of the token set. Other attributes, texts and links stay. leitvia/audit-site reports such posts (leitvia/button-color); items take each post with its hash from leitvia/list-content or leitvia/get-page-outline. One button: leitvia/update-block.', 'leitvia-studio' ),
			'maintain',
			$overwrite,
			array(
				'properties'           => array(
					'items' => array(
						'type'        => 'array',
						'minItems'    => 1,
						'maxItems'    => self::MAX_BUTTON_POSTS,
						'description' => __( 'Posts whose buttons take the colors of the theme, each with its hash.', 'leitvia-studio' ),
						'items'       => array(
							'type'                 => 'object',
							'properties'           => array(
								'post'      => $post,
								'base_hash' => array(
									'type'        => 'string',
									'description' => __( 'Hash of the post as last read.', 'leitvia-studio' ),
								),
							),
							'required'             => array( 'post', 'base_hash' ),
							'additionalProperties' => false,
						),
					),
				),
				'required'             => array( 'items' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_fix_button_colors' ),
			false,
			details: __( 'Gives the buttons of many posts the colors of the theme again: every core/button with fixed colors (style.color, such as a hex value from older content or another editor) loses them in the block comment and in the inline style of its link, so it takes the button colors of the token set, which pass the contrast checks in every palette. Other attributes, texts and links stay. leitvia/audit-site reports such posts (leitvia/button-color); items take each post with its hash from leitvia/list-content or leitvia/get-page-outline. With a package key every change waits in that change package, where leitvia/get-package shows the diff per post before a person applies it. One button gets its colors back with leitvia/update-block and attributes {"style": {"color": null}}, or a pair of roles with backgroundColor and textColor.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/fix-cover-colors',
			__( 'Fix cover colors', 'leitvia-studio' ),
			__( 'Gives the covers of many posts a color role for their overlay again: every core/cover with a fixed overlay color takes the nearest ground of the palette on which its texts pass 4.5:1. Images, texts and links stay. leitvia/audit-site reports such posts (leitvia/cover-color); items take each post with its hash; a post without such a cover is refused with nothing_to_fix. One cover: leitvia/update-block.', 'leitvia-studio' ),
			'maintain',
			$overwrite,
			array(
				'properties'           => array(
					'items' => array(
						'type'        => 'array',
						'minItems'    => 1,
						'maxItems'    => self::MAX_BUTTON_POSTS,
						'description' => __( 'Posts whose covers take a color role for their overlay, each with its hash.', 'leitvia-studio' ),
						'items'       => array(
							'type'                 => 'object',
							'properties'           => array(
								'post'      => $post,
								'base_hash' => array(
									'type'        => 'string',
									'description' => __( 'Hash of the post as last read.', 'leitvia-studio' ),
								),
							),
							'required'             => array( 'post', 'base_hash' ),
							'additionalProperties' => false,
						),
					),
				),
				'required'             => array( 'items' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_fix_cover_colors' ),
			false,
			details: __( 'Gives the covers of many posts a color role for their overlay again: every core/cover with a fixed overlay color (customOverlayColor, such as a hex value from older content or another editor) takes the ground of the palette nearest to that color (accent, ink, surface, surface-alt or an extra surface) on which its texts and links pass 4.5:1, else the nearest one, and the notice names the grounds whose texts miss it; the cover follows the token set from then on. Images, dim, texts and links stay. leitvia/audit-site reports such posts (leitvia/cover-color); items take each post with its hash from leitvia/list-content or leitvia/get-page-outline, a post without such a cover is refused with nothing_to_fix. With a package key every change waits in that change package, where leitvia/get-package shows the diff per post. One cover takes a ground with leitvia/update-block and attributes {"overlayColor": "<role>"}.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/fix-presets',
			__( 'Fix presets', 'leitvia-studio' ),
			__( 'Removes presets the active theme lacks from many posts, such as colors and font sizes of an earlier theme, so the blocks take the colors and sizes of the theme; a size slug such as 28px takes the nearest step. Texts and links stay. leitvia/audit-site reports such posts (leitvia/token-drift); items take each post with its hash; a post without such a preset is refused with nothing_to_fix.', 'leitvia-studio' ),
			'maintain',
			$overwrite,
			array(
				'properties'           => array(
					'items' => array(
						'type'        => 'array',
						'minItems'    => 1,
						'maxItems'    => self::MAX_BUTTON_POSTS,
						'description' => __( 'Posts whose unknown presets go, each with its hash.', 'leitvia-studio' ),
						'items'       => array(
							'type'                 => 'object',
							'properties'           => array(
								'post'      => $post,
								'base_hash' => array(
									'type'        => 'string',
									'description' => __( 'Hash of the post as last read.', 'leitvia-studio' ),
								),
							),
							'required'             => array( 'post', 'base_hash' ),
							'additionalProperties' => false,
						),
					),
				),
				'required'             => array( 'items' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_fix_presets' ),
			false,
			details: __( 'Removes presets the active theme lacks from many posts, such as the colors and font sizes of an earlier theme (textColor, backgroundColor, borderColor, fontSize and fontFamily with an unknown slug, and var:preset or var(--wp--preset--...) references in style): the attributes go with their classes and inline declarations in the markup, so the blocks take the colors and sizes of the theme. A font size or spacing whose slug names a size, such as 28px, takes the nearest step of the theme instead. Texts, links and other attributes stay. leitvia/audit-site reports such posts (leitvia/token-drift); items take each post with its hash from leitvia/list-content or leitvia/get-page-outline, a post without such a preset is refused with nothing_to_fix, and the notice names the presets per post. With a package key every change waits in that change package. A preset of the theme on one block takes its role with leitvia/update-block instead.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/add-read-more',
			__( 'Add read more', 'leitvia-studio' ),
			__( 'Gives the post teasers of many posts their call to action: every query loop built as cards without a core/read-more gets one as the last block of its card; lists of titles and loops that have one stay. text sets the words for all of them. items take each post with its hash from leitvia/list-content or leitvia/get-page-outline; a post without such a loop is refused with nothing_to_fix.', 'leitvia-studio' ),
			'maintain',
			$overwrite,
			array(
				'properties'           => array(
					'items' => array(
						'type'        => 'array',
						'minItems'    => 1,
						'maxItems'    => self::MAX_BUTTON_POSTS,
						'description' => __( 'Posts whose query loops get a read more link, each with its hash.', 'leitvia-studio' ),
						'items'       => array(
							'type'                 => 'object',
							'properties'           => array(
								'post'      => $post,
								'base_hash' => array(
									'type'        => 'string',
									'description' => __( 'Hash of the post as last read.', 'leitvia-studio' ),
								),
								'block'     => array(
									'type'        => 'string',
									'minLength'   => 1,
									'maxLength'   => 200,
									'description' => __( 'ID or path ID of one core/query of the post; only that loop gets the link, also a list of titles.', 'leitvia-studio' ),
								),
							),
							'required'             => array( 'post', 'base_hash' ),
							'additionalProperties' => false,
						),
					),
					'text'  => Block_Edit::CORE_ATTRIBUTES['core/read-more']['content'] + array( 'description' => __( 'Words of the link, the same in every loop, such as Visit the exhibition; left out, the words of core.', 'leitvia-studio' ) ),
				),
				'required'             => array( 'items' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_add_read_more' ),
			false,
			details: __( 'Gives the post teasers of many posts their call to action: every query loop built as cards (a featured image, an excerpt or one group as the card) whose post template has no core/read-more gets one as the last block of its card (the one group of the post template, else the post template itself), as the teaser patterns of the theme have it. Lists of titles, such as title and date only or a block with the attribute display list, stay as they are; block in an item names one loop of that post (ID or path ID of the core/query from leitvia/get-page-outline), which then gets the link even as a list. core renders it as a link with the post title for screen readers; text sets its words for all of them, such as "Visit the exhibition", without it the words of core. Loops that have one stay as they are. items take each post with its hash from leitvia/list-content or leitvia/get-page-outline; a post without such a loop is refused with nothing_to_fix, the others go on. With a package key every change waits in that change package, where leitvia/get-package shows the diff per post. One loop gets it with the edit insert of leitvia/update-block.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/replace-pattern',
			__( 'Replace pattern', 'leitvia-studio' ),
			__( 'Replaces top-level sections of one post with another pattern. Without pattern the sections of a deprecated pattern get the replacement the contract names; with pattern the section given by block gets that pattern, with edits as in leitvia/compose-page. Texts, links and entries of the old section move over by block type and role. The base hash is the hash of the post from leitvia/get-page-outline.', 'leitvia-studio' ),
			'maintain',
			$overwrite,
			array(
				'properties'           => array(
					'post'    => $post,
					'block'   => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 200,
						'description' => __( 'Block ID or path ID of a top-level section from the outline.', 'leitvia-studio' ),
					),
					'pattern' => array(
						'type'        => 'string',
						'minLength'   => 1,
						'description' => __( 'Pattern slug such as leitvia/cta-split, or block:<ID> for a Lab pattern, that replaces the section given by block.', 'leitvia-studio' ),
					),
					'edits'   => Build::sections_schema()['items']['properties']['edits'],
					'carry'   => array(
						'type'        => 'boolean',
						'description' => __( 'With pattern: whether texts and button links of the old section move over before the edits; true by default.', 'leitvia-studio' ),
					),
				),
				'required'             => array( 'post' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_replace_pattern' ),
			details: __( 'Replaces top-level sections of one post with another pattern. Without pattern the sections that use a deprecated pattern (metadata.patternName) get the replacement the contract names, all of them or the one given by block; the one given by block also gets the successor of an older pattern (successor in leitvia/list-patterns, such as leitvia-studio/teaser-icon-areas for leitvia/teaser-services); leitvia/audit-site reports such posts, and a section without replacement is rejected with leitvia_no_replacement. With pattern the one section given by block gets that pattern, any approved one of leitvia/list-patterns, with edits at block IDs of its outline as in leitvia/compose-page (text, link, image, caption, catalog attributes such as the level of a heading, anchor, columns of a grid, remove, repeat and insert; they apply in order, and after a remove the later blocks of the same parent move up one place): so a section of an existing page changes its pattern. Texts, each with its link (the first of several), and button links of the old section move over in order per block type (carry false keeps the texts of the pattern); a section of entries such as services or steps moves over entry by entry, with as many entries as before, headings, eyebrows, texts, links and icons by role (an eyebrow without a heading becomes the heading, labels count the steps), and texts and sample links of the pattern without a counterpart are removed, a group whose blocks all go as a whole. Questions of an FAQ (details blocks) move over as pairs with their answers, as many as the old section had, in the details blocks of the pattern. Texts of the old section the new pattern has no place for are named in notice. The edits name the path IDs of the pattern (outline of leitvia/get-pattern) and apply first; carry leaves the blocks they change, so they win and stay without a counterpart, such as a key figure the old section lacked. The HTML anchor of the old section does not move over, set it again with an anchor edit. The base hash is the hash of the post from leitvia/get-page-outline.', 'leitvia-studio' )
		);
		$insert = array(
			'destructive' => false,
			'idempotent'  => false,
		);
		$place  = static fn( string $description ): array => array(
			'type'        => 'string',
			'minLength'   => 1,
			'maxLength'   => 200,
			'description' => $description,
		);
		Abilities::write(
			'leitvia/insert-section',
			__( 'Insert section', 'leitvia-studio' ),
			__( 'Inserts sections of patterns with edits, as in leitvia/compose-page, into an existing post, or moves one of its top-level sections; the rest stays. The place is after or before a top-level section or start or end. wrap puts a top-level block into a new section, faq turns a range of blocks into one FAQ section. Read the post with leitvia/get-page-outline first and send its hash as base_hash.', 'leitvia-studio' ),
			'maintain',
			$insert,
			array(
				'properties'           => array(
					'post'     => $post,
					'sections' => Build::sections_schema(),
					'move'     => $place( __( 'Block ID or path ID of a top-level section of the post that moves to the place, instead of sections.', 'leitvia-studio' ) ),
					'wrap'     => array(
						'type'                 => 'object',
						'description'          => __( 'A top-level block that goes unchanged into a new section at its place, instead of sections or move.', 'leitvia-studio' ),
						'properties'           => array(
							'block'   => $place( __( 'Block ID or path ID of the top-level block from the outline.', 'leitvia-studio' ) ),
							'ground'  => array(
								'type'        => 'string',
								'enum'        => array_keys( self::GROUNDS ),
								'description' => __( 'Ground of the section: surface (default), surface-alt or inverse, the dark band.', 'leitvia-studio' ),
							),
							'heading' => array(
								'type'        => 'string',
								'minLength'   => 1,
								'maxLength'   => 200,
								'description' => __( 'Text of an h2 above the block.', 'leitvia-studio' ),
							),
						),
						'required'             => array( 'block' ),
						'additionalProperties' => false,
					),
					'faq'      => array(
						'type'                 => 'object',
						'description'          => __( 'A range of top-level blocks with questions and answers that becomes one section of leitvia/content-faq at its place, instead of sections, move or wrap.', 'leitvia-studio' ),
						'properties'           => array(
							'from'    => $place( __( 'Block ID or path ID of the first top-level block of the range, a question.', 'leitvia-studio' ) ),
							'to'      => $place( __( 'Block ID or path ID of the last top-level block of the range, part of the last answer.', 'leitvia-studio' ) ),
							'heading' => array(
								'type'        => 'string',
								'minLength'   => 1,
								'maxLength'   => 200,
								'description' => __( 'Text of the h2 of the section.', 'leitvia-studio' ),
							),
							'intro'   => array(
								'type'        => 'string',
								'maxLength'   => 500,
								'description' => __( 'Text below the heading; empty or missing for none.', 'leitvia-studio' ),
							),
						),
						'required'             => array( 'from', 'to', 'heading' ),
						'additionalProperties' => false,
					),
					'after'    => $place( __( 'Block ID or path ID of the top-level section the new sections follow.', 'leitvia-studio' ) ),
					'before'   => $place( __( 'Block ID or path ID of the top-level section the new sections precede.', 'leitvia-studio' ) ),
					'position' => array(
						'type'        => 'string',
						'enum'        => array( 'start', 'end' ),
						'description' => __( 'Start or end of the content, instead of after or before.', 'leitvia-studio' ),
					),
					'template' => array(
						'type'        => 'string',
						'description' => __( 'Template of the contract the post switches to in the same operation, such as page-landing for a page that gets a hero. Empty or default: the standard template.', 'leitvia-studio' ),
					),
				),
				'required'             => array( 'post' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_insert_section' ),
			details: __( 'Inserts sections into the content of an existing post, page or entry, or moves one of its top-level sections; the rest of the content stays as it is. sections takes patterns with edits as in leitvia/compose-page, with the same checks; move takes the ID of a top-level section of the post instead. The place is after or before a top-level section (block ID or path ID from the outline) or position start or end; without a place the sections go to the end. wrap takes the ID of a top-level block instead, for example a shortcode or a block of another plugin, and puts it unchanged into a new section at its place: full width with the spacing of a section, the ground surface, surface-alt or inverse, and with heading an h2 above it. faq turns a range of top-level blocks (from and to, IDs from the outline) into one section of leitvia/content-faq at its place: each question is a heading, a paragraph that starts with a bold question (the rest of the paragraph starts the answer) or a short paragraph of its own that ends with a question mark, and the blocks up to the next question are its answer. The answers keep their blocks with code, bold, italics and links; the summary keeps the formatting of the question without links, and the id of a heading moves to its question. heading is the h2 of the section, intro the text below it (empty for none). template switches the post to another template of the contract in the same operation, so a page with the template page gets a hero with its h1 and page-landing, which prints no title, at once and keeps its other blocks as they are. An anchor of a new section must be unique on the whole page. Read the post with leitvia/get-page-outline first and send its hash as base_hash. leitvia/remove-section takes a section out, leitvia/replace-pattern gives one another pattern.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/remove-section',
			__( 'Remove section', 'leitvia-studio' ),
			__( 'Takes one top-level section out of the content of a post, page or entry; the rest of the content stays as it is. block is its block ID or path ID from the outline. The last section stays: a whole post goes with leitvia/trash-content. leitvia/rollback of the package brings the section back. Read the post with leitvia/get-page-outline first and send its hash as base_hash.', 'leitvia-studio' ),
			'maintain',
			$overwrite,
			array(
				'properties'           => array(
					'post'  => $post,
					'block' => $place( __( 'Block ID or path ID of a top-level section from the outline.', 'leitvia-studio' ) ),
				),
				'required'             => array( 'post', 'block' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_remove_section' )
		);
		Abilities::write(
			'leitvia/update-term',
			__( 'Update term', 'leitvia-studio' ),
			__( 'Changes or creates a category, tag or term of the content model: name, slug, parent and description, such as the intro of a topic archive (paragraphs, lists, links, headings from h2 down). IDs and hashes come from terms_of of leitvia/list-content; send the hash of the term as base_hash. Without term, create with taxonomy and name makes a new term. Product categories change with leitvia/update-product-category.', 'leitvia-studio' ),
			'maintain',
			$overwrite,
			array(
				'properties'           => array(
					'term'        => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'Term ID from terms_of of leitvia/list-content; leave it out with create.', 'leitvia-studio' ),
					),
					'create'      => array(
						'type'        => 'boolean',
						'description' => __( 'Creates the term when term is left out: needs taxonomy and name. A term with the same slug under the same parent is changed instead, so a repeat writes nothing.', 'leitvia-studio' ),
					),
					'taxonomy'    => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9_-]+$',
						'description' => __( 'Taxonomy of the new term: category, post_tag or a taxonomy of the content model.', 'leitvia-studio' ),
					),
					'name'        => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 200,
					),
					'slug'        => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 200,
						'description' => __( 'Address part of the archive; a new term takes it from the name without one. Another slug changes the address of the archive.', 'leitvia-studio' ),
					),
					'parent'      => array(
						'type'        => array( 'integer', 'string' ),
						'description' => __( 'ID or slug of the parent term in the same taxonomy, 0 for the top level. Tags have no parent.', 'leitvia-studio' ),
					),
					'description' => array(
						'type'        => 'string',
						'maxLength'   => 10000,
						'description' => __( 'Intro of the archive as HTML (p, h2 to h4, ul, ol, a, strong, em), "" for none.', 'leitvia-studio' ),
					),
				),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_update_term' ),
			details: __( 'Changes or creates a category, a tag or a term of a taxonomy of the content model: name, slug, parent and description, such as the intro of a topic archive. The archive of the term shows its description below its title, the h1 of the page, so the description takes paragraphs, lists, links and headings from h2 down, never an h1. IDs, current descriptions and hashes come from terms_of of leitvia/list-content; send the hash of the term as base_hash. A new slug changes the address of the archive; the old address then leads nowhere, so set a redirect with leitvia/set-redirects. parent takes the ID or slug of a term of the same taxonomy, 0 for the top level; a term never goes below itself or one of its subterms, and tags have no parent. Without term, create with taxonomy and name makes a new term (base_hash ""), with slug and parent as given; a term with the same slug under the same parent is changed instead, so a repeat writes nothing (mode unchanged), and under another parent the slug is refused. When moving a site, create the categories first with the slugs and parents of the old site, parents before their subterms, then the posts. Product categories and tags change with leitvia/update-product-category. Visitors see the change, so where the area content is not autonomous it waits in a change package; leitvia/rollback undoes it, a new term it deletes again.', 'leitvia-studio' )
		);
		$remove = array(
			'destructive' => true,
			'idempotent'  => false,
		);
		Abilities::write(
			'leitvia/trash-content',
			__( 'Trash content', 'leitvia-studio' ),
			__( 'Moves a post, page or entry to the trash, restorable with leitvia/rollback or in the admin. The change always waits in a change package for a person. Read the post with leitvia/get-page-outline first and send its hash as base_hash. Refused for the front page, the posts page, the privacy policy page and pages with subpages. Files go with leitvia/delete-media.', 'leitvia-studio' ),
			'maintain',
			$remove,
			array(
				'properties'           => array(
					'post' => $post,
				),
				'required'             => array( 'post' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_trash_content' ),
			details: __( 'Moves a post, page or entry to the trash. It stays restorable with its address: leitvia/rollback of the applied package or Restore in the trash of the admin bring it back, until WordPress empties the trash (after 30 days unless the site changed that). Removing content is the decision of a person: the change always waits in a change package, and applying it needs the right to delete the post. Read the post with leitvia/get-page-outline first and send its hash as base_hash. Refused for the front page, the posts page and the privacy policy page (point the setting to another page first) and for a page with subpages (move them with parent of leitvia/update-content, or trash them first). notice and report.links name the posts whose links lead nowhere afterwards. Files go with leitvia/delete-media.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/delete-media',
			__( 'Delete media', 'leitvia-studio' ),
			__( 'Deletes a file of the media library for good, with all its sizes. While published content or the site uses it, the call is refused with leitvia_media_in_use and the places in data.usage: replace the file there first, or send force. The change always waits in a change package for a person. base_hash is the hash of the attachment from leitvia/get-page-outline with its ID as post.', 'leitvia-studio' ),
			'maintain',
			$remove,
			array(
				'properties'           => array(
					'id'    => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'ID of the file in the media library, from leitvia/list-media.', 'leitvia-studio' ),
					),
					'force' => array(
						'type'        => 'boolean',
						'description' => __( 'Delete the file although published content or the site still uses it.', 'leitvia-studio' ),
					),
				),
				'required'             => array( 'id' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_delete_media' ),
			details: __( 'Deletes a file of the media library for good, with all its sizes; there is no way back. First it looks where the file is used: in blocks and links of content, templates, patterns and navigation, as featured image, as site logo or site icon. While published content or the site uses it, the call is refused with leitvia_media_in_use and the places in data.usage: replace the image there with leitvia/update-block, or send force to delete it anyway, and those places show no image. Places in drafts come as notice and report.usage. Removing content is the decision of a person: the change always waits in a change package, and applying it needs the right to delete the file. base_hash is the hash of the attachment from leitvia/get-page-outline with its ID as post.', 'leitvia-studio' )
		);
	}

	/**
	 * Operation of update-content. With content the target carries replace, so the pipeline allows no classic block in
	 * it even where the old content was classic.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_update_content( array $input ) {
		$post     = (int) ( $input['post'] ?? 0 );
		$edits    = (array) ( $input['blocks'] ?? array() );
		$replace  = isset( $input['content'] ) ? (string) $input['content'] : null;
		$fields   = array_filter(
			array(
				'post_title'     => $input['title'] ?? null,
				'post_excerpt'   => $input['excerpt'] ?? null,
				'post_name'      => $input['slug'] ?? null,
				'comment_status' => $input['comment_status'] ?? null,
			),
			'is_string'
		);
		$extra    = array_intersect_key( $input, array_flip( array( 'date', 'author', 'author_name', 'author_page', 'terms', 'primary_category', 'fields', 'rows', 'featured_image' ) ) );
		$status   = isset( $input['status'] ) ? (string) $input['status'] : null;
		$template = isset( $input['template'] ) ? (string) $input['template'] : null;
		$parent   = isset( $input['parent'] ) ? (int) $input['parent'] : null;
		$kind     = isset( $input['kind'] ) ? (string) $input['kind'] : null;
		if ( isset( $input['menu_order'] ) ) {
			$fields['menu_order'] = (int) $input['menu_order'];
		}
		$place = isset( $input['featured_image_place'] ) ? (string) $input['featured_image_place'] : null;
		if ( null !== $place && ! post_type_supports( (string) get_post_type( $post ), 'thumbnail' ) ) {
			return Block_Edit::invalid( 'featured_image_place', __( 'This post type has no featured image.', 'leitvia-studio' ), array( 'post' => $post ) );
		}
		if ( null !== $kind && 'page' !== get_post_type( $post ) ) {
			return Block_Edit::invalid( 'kind', __( 'Only pages have a kind.', 'leitvia-studio' ), array( 'post' => $post ) );
		}
		if ( null !== $replace && $edits ) {
			return Block_Edit::invalid( 'change', __( 'Send either content or blocks, not both.', 'leitvia-studio' ), array( 'post' => $post ) );
		}
		if ( ! $fields && ! $edits && null === $replace && ! $extra && null === $status && null === $template && null === $parent && null === $kind && null === $place ) {
			return Block_Edit::invalid( 'change', __( 'Name what to change: title, excerpt, slug, date, status, author, terms, fields, rows, featured image and its place, comment status, menu_order, template, parent, kind, blocks or content.', 'leitvia-studio' ), array( 'post' => $post ) );
		}
		if ( null !== $parent ) {
			$invalid = self::invalid_parent( $post, $parent );
			if ( $invalid ) {
				return $invalid;
			}
			$fields['post_parent'] = $parent;
		}
		return array(
			'area'   => 'content',
			'target' => array( 'post' => $post ) + ( null === $replace ? array() : array( 'replace' => true ) ),
			// A page that becomes a legal text waits for a person like one that is one already (Autonomy).
			'kinds'  => in_array( $kind, \LeitviaStudio\Gateway\Autonomy::LEGAL_PAGES, true ) ? array( 'legal' ) : array(),
			'record' => true,
			'change' => static function ( array $state ) use ( $post, $edits, $fields, $replace, $extra, $status, $template, $kind, $place ) {
				$state = null === $template ? $state : self::with_template( $state, $template, $post );
				if ( is_wp_error( $state ) ) {
					return $state;
				}
				if ( null !== $kind ) {
					$state['meta_input']['_leitvia_page_kind'] = $kind;
				}
				if ( null !== $place ) {
					$state['meta_input'][ Setup::FEATURED_IMAGE_META ] = $place;
				}
				Block_Edit::notices( array() );
				$content = $replace ?? Build::edit( (string) $state['post_content'], $edits, array( 'post' => $post ) );
				$state   = is_wp_error( $content ) ? $content : Content::change( array( 'post_content' => $content ) + $fields + $state, $extra, array( 'post' => $post ) );
				return is_wp_error( $state ) || null === $status ? $state : Content::status( $state, $status, isset( $extra['date'] ), array( 'post' => $post ) );
			},
			// What the edits report, such as the ID of a new group of wrap.
			'notice' => static fn(): string => implode( ' ', array_unique( Block_Edit::notices() ) ),
		);
	}

	/**
	 * The state of a post with another template of the contract; '' or default is the standard template. Shared by
	 * update-content and insert-section, so a new hero and the template without a printed title land in one operation.
	 *
	 * @param array<string, mixed> $state    State of the post.
	 * @param string               $template Template slug.
	 * @param int                  $post     Post ID.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function with_template( array $state, string $template, int $post ) {
		// The state of an earlier operation of the same package from before Studio 1.3.31 has no template either.
		if ( ! array_key_exists( '_wp_page_template', (array) ( $state['meta_input'] ?? array() ) ) ) {
			return Block_Edit::invalid( 'template', __( 'Agents cannot set a template on this post: its post type has none, or an earlier operation of the same change package was made by an older version. Apply or discard that package first.', 'leitvia-studio' ), array( 'post' => $post ) );
		}
		$reset   = in_array( $template, array( '', 'default' ), true );
		$invalid = $reset ? null : Content::invalid_template( (string) $state['post_type'], $template, array( 'post' => $post ) );
		if ( $invalid ) {
			return $invalid;
		}
		$state['meta_input']['_wp_page_template'] = $reset ? '' : $template;
		return $state;
	}

	/**
	 * Operation of repair-links. Links are read and rewritten in the markup with the HTML API; block comments stay.
	 * Without post the operations of every post with such links, see repair_site().
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_repair_links( array $input ) {
		$post   = (int) ( $input['post'] ?? 0 );
		$target = array( 'post' => $post );
		$pairs  = array();
		foreach ( (array) ( $input['links'] ?? array() ) as $link ) {
			$from = trim( (string) ( $link['from'] ?? '' ) );
			$to   = trim( (string) ( $link['to'] ?? '' ) );
			if ( ! self::internal( $to ) && ! preg_match( '#^(?:https?://[^/\s]+|mailto:|tel:)#i', $to ) ) {
				return Block_Edit::invalid( 'external_link', __( 'A link points to a path or an address of this site, or to an https, mailto or tel address of another site. External links are never requested.', 'leitvia-studio' ), $target );
			}
			// The old site of a migration is no target: its posts come over with the import, and the old domain goes.
			if ( ! self::internal( $to ) && Import::source_host( (string) wp_parse_url( $to, PHP_URL_HOST ) ) ) {
				return Block_Edit::invalid( 'old_site', __( 'The link points to the site the posts are imported from.', 'leitvia-studio' ) . ' ' . Read_Audit::waiting_fix(), $target );
			}
			$pairs[ self::link_key( $from ) ] = '' !== Normalize::permalink_of( $to ) ? Normalize::permalink_of( $to ) : $to;
		}
		$auto = ! empty( $input['auto'] );
		if ( ! $pairs && ! $auto ) {
			return Block_Edit::invalid( 'change', __( 'Send pairs of old and new links, or set auto.', 'leitvia-studio' ), $target );
		}
		if ( ! $post ) {
			return self::repair_site( $pairs, $auto, (int) ( $input['after'] ?? 0 ) );
		}
		$report = array();
		return array(
			'area'   => 'corrections',
			'target' => $target,
			'record' => true,
			'report' => static function () use ( &$report ): array {
				return $report;
			},
			'change' => static function ( array $state ) use ( $pairs, $auto, $target, &$report ) {
				$html            = self::repaired_links( (string) $state['post_content'], $pairs, $auto, $report );
				$saved           = get_post( (int) $target['post'] );
				$report['empty'] = $saved ? Read_Audit::empty_links( $saved ) : array();
				// Links of an imported post that resolve to nothing point to posts of the old site not imported yet.
				if ( $report['unresolved'] && $saved && '' !== (string) get_post_meta( $saved->ID, Import::SOURCE_META, true ) ) {
					$report['waiting'] = Read_Audit::waiting_fix();
				}
				if ( ! $report['repaired'] ) {
					return Rejection::make( 'leitvia_invalid_input', __( 'No link needs or allows a repair. The report lists external links, internal links that could not be resolved and links that lead nowhere.', 'leitvia-studio' ), 422, 'nothing_to_repair', $target, '', 'never', array( 'report' => $report ) );
				}
				return array( 'post_content' => $html ) + $state;
			},
		);
	}

	/**
	 * Key of a link in the pairs of repair-links: an internal link by its path, an external one by its whole address;
	 * neither is requested.
	 *
	 * @param string $url Link.
	 */
	private static function link_key( string $url ): string {
		return self::internal( $url ) ? 'i:' . self::normal( $url ) : 'e:' . untrailingslashit( $url );
	}

	/**
	 * Markup with its links repaired: the pairs, and with auto old slugs (resolve()) and links that name a post by its
	 * ID (Normalize::permalink_of()). The report gets repaired, external and unresolved.
	 *
	 * @param string                $content Block markup.
	 * @param array<string, string> $pairs   Link key => new link.
	 * @param bool                  $auto    Whether old slugs and IDs resolve.
	 * @param array<string, mixed>  $report  Report, filled.
	 */
	private static function repaired_links( string $content, array $pairs, bool $auto, array &$report ): string {
		$report = array(
			'repaired'   => array(),
			'external'   => array(),
			'unresolved' => array(),
		);
		$tags   = new \WP_HTML_Tag_Processor( $content );
		while ( $tags->next_tag( array( 'tag_name' => 'a' ) ) ) {
			$href = $tags->get_attribute( 'href' );
			$href = is_string( $href ) ? trim( $href ) : '';
			if ( '' === $href ) {
				continue;
			}
			if ( ! self::internal( $href ) && ! isset( $pairs[ self::link_key( $href ) ] ) ) {
				if ( '' !== (string) wp_parse_url( $href, PHP_URL_HOST ) ) {
					$report['external'][] = $href;
				}
				continue;
			}
			$by_id = $auto ? Normalize::permalink_of( $href ) : '';
			$new   = $pairs[ self::link_key( $href ) ] ?? ( '' !== $by_id ? $by_id : ( $auto ? self::resolve( $href ) : '' ) );
			if ( null === $new ) {
				$report['unresolved'][] = $href;
				continue;
			}
			if ( '' === $new || $new === $href ) {
				continue;
			}
			$fragment = self::internal( $href ) ? (string) wp_parse_url( $href, PHP_URL_FRAGMENT ) : '';
			$new     .= '' !== $fragment && ! str_contains( $new, '#' ) ? '#' . $fragment : '';
			$tags->set_attribute( 'href', esc_url_raw( $new ) );
			$report['repaired'][] = array(
				'from' => $href,
				'to'   => $new,
			);
		}
		$report['external']   = array_values( array_unique( $report['external'] ) );
		$report['unresolved'] = array_values( array_unique( $report['unresolved'] ) );
		return $tags->get_updated_html();
	}

	/**
	 * Operations of repair-links without post: one per post whose links the pairs or auto repair, at most
	 * MAX_BUTTON_POSTS per call, as a batch with the hash of each post now (the change reads the post as it is when it
	 * runs). Candidates are posts whose content holds a from path, and with auto a link by ID or an old slug.
	 *
	 * @param array<string, string> $pairs Link key => new link.
	 * @param bool                  $auto  Whether old slugs and IDs resolve.
	 * @param int                   $after Post ID the report starts after when nothing is left to repair.
	 * @return array<string, mixed>
	 */
	private static function repair_site( array $pairs, bool $auto, int $after ): array {
		global $wpdb;
		$needles = array_map( static fn( string $key ): string => substr( $key, 2 ), array_keys( $pairs ) );
		if ( $auto ) {
			// ponytail: the old slugs WordPress keeps, at most 200; a site with more gets the rest from a call per post.
			$slugs   = $wpdb->get_col( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_old_slug' LIMIT 200" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One read of the old slugs for the candidates.
			$needles = array_merge( $needles, array( '?p=', 'page_id=' ), array_map( static fn( string $slug ): string => '/' . $slug, (array) $slugs ) );
		}
		$types = Scope::post_types();
		$like  = implode( ' OR ', array_fill( 0, count( $needles ), 'post_content LIKE %s' ) );
		$ids   = $needles && $types ? $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Candidates by a search in the content, each read through get_post().
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','draft','pending','future','private') AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND ({$like}) ORDER BY ID ASC", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built per type and needle.
				array_merge( $types, array_map( static fn( string $needle ): string => '%' . $wpdb->esc_like( $needle ) . '%', $needles ) )
			)
		) : array();
		$batch = array();
		$start = microtime( true );
		$more  = false;
		foreach ( array_map( 'intval', $ids ) as $id ) {
			if ( count( $batch ) >= self::MAX_BUTTON_POSTS || microtime( true ) - $start > Read_Audit::TIME_BUDGET ) {
				$more = true;
				break;
			}
			if ( ! Scope::readable( $id ) ) {
				continue;
			}
			$report = array();
			self::repaired_links( (string) get_post_field( 'post_content', $id, 'raw' ), $pairs, $auto, $report );
			if ( ! $report['repaired'] ) {
				continue;
			}
			$target  = array( 'post' => $id );
			$batch[] = array(
				'base_hash' => Hashes::document( $id ),
				'area'      => 'corrections',
				'target'    => $target,
				'record'    => true,
				'change'    => static function ( array $state ) use ( $pairs, $auto, $target ) {
					$report = array();
					$html   = self::repaired_links( (string) $state['post_content'], $pairs, $auto, $report );
					return $report['repaired'] ? array( 'post_content' => $html ) + $state : Rejection::make( 'leitvia_invalid_input', __( 'No link needs or allows a repair. The report lists external links, internal links that could not be resolved and links that lead nowhere.', 'leitvia-studio' ), 422, 'nothing_to_repair', $target, '', 'never', array( 'report' => $report ) );
				},
			);
		}
		if ( ! $batch ) {
			// Nothing to repair is no failure for the whole site: the answer is the report of the links that stay.
			return array(
				'answer' => array(
					'mode'     => 'unchanged',
					'package'  => 0,
					'findings' => array(),
					'items'    => array(),
					'notice'   => __( 'No link needs or allows a repair. The report lists external links, internal links that could not be resolved and links that lead nowhere.', 'leitvia-studio' ),
					'report'   => array( 'repaired' => array() ) + self::link_report( $pairs, $auto, $after ),
				),
			);
		}
		if ( $more ) {
			$batch[ count( $batch ) - 1 ]['notice'] = __( 'More posts hold such links: send the same call again.', 'leitvia-studio' );
		}
		return array( 'batch' => $batch );
	}

	/**
	 * The links of the site that stay after repair-links, per post with such links: external ones, internal ones that
	 * resolve to nothing (unresolved) and those without target in the content (empty). One page of at most
	 * MAX_BUTTON_POSTS posts with a link after the post ID after, within the time budget of the audit; next is the
	 * after of the next page, null at the end.
	 *
	 * @param array<string, string> $pairs Link key => new link.
	 * @param bool                  $auto  Whether old slugs and IDs resolve.
	 * @param int                   $after Post ID to start after.
	 * @return array{posts: list<array<string, mixed>>, next: int|null}
	 */
	private static function link_report( array $pairs, bool $auto, int $after ): array {
		global $wpdb;
		$types = Scope::post_types();
		$ids   = $types ? array_map(
			'intval',
			$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cursor over the IDs of posts with a link, each read through get_post_field().
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','draft','pending','future','private') AND ID > %d AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND post_content LIKE %s ORDER BY ID ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built per type.
					array_merge( array( $after ), $types, array( '%<a%', self::MAX_BUTTON_POSTS + 1 ) )
				)
			)
		) : array();
		$posts = array();
		$start = microtime( true );
		$last  = 0;
		foreach ( array_slice( $ids, 0, self::MAX_BUTTON_POSTS ) as $id ) {
			if ( microtime( true ) - $start > Read_Audit::TIME_BUDGET ) {
				break;
			}
			$last = $id;
			if ( ! Scope::readable( $id ) ) {
				continue;
			}
			$content = (string) get_post_field( 'post_content', $id, 'raw' );
			$report  = array();
			self::repaired_links( $content, $pairs, $auto, $report );
			$entry = array(
				'external'   => $report['external'],
				'unresolved' => $report['unresolved'],
				'empty'      => Content_Checks::empty_links( $content ),
			);
			if ( array_filter( $entry ) ) {
				$posts[] = array( 'post' => $id ) + $entry;
			}
		}
		return array(
			'posts' => $posts,
			'next'  => $last && end( $ids ) !== $last ? $last : null,
		);
	}

	/**
	 * Operation of localize-media: the address of a file of another host gives way to the address of an attachment.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_localize_media( array $input ) {
		$post   = (int) ( $input['post'] ?? 0 );
		$media  = (int) ( $input['media'] ?? 0 );
		$from   = trim( (string) ( $input['from'] ?? '' ) );
		$target = array( 'post' => $post );
		$local  = 'attachment' === get_post_type( $media ) && Scope::readable( $media ) ? (string) wp_get_attachment_url( $media ) : '';
		if ( '' === $local ) {
			return Rejection::make( 'leitvia_not_found', __( 'There is no file with this ID in the media library. List the media for the current IDs.', 'leitvia-studio' ), 404, 'media', array( 'post' => $media ), 'leitvia/list-media' );
		}
		// An absolute address of this site gives way to the path of the file without host.
		$own = ! str_starts_with( $from, '/' ) && self::internal( $from );
		if ( ! $own && '' === \LeitviaStudio\Consent\Consent::service_for( $from ) ) {
			return Block_Edit::invalid( 'from', __( 'from must be the address of a file of another host, as leitvia/audit-site names it, or an absolute address of this site.', 'leitvia-studio' ), $target );
		}
		if ( $own && self::internal( $local ) ) {
			$local = (string) wp_parse_url( $local, PHP_URL_PATH );
		}
		return array(
			'area'   => 'corrections',
			'target' => $target,
			'record' => true,
			'change' => static function ( array $state ) use ( $from, $local, $target ) {
				$content = self::localized( (string) $state['post_content'], $from, $local );
				if ( null === $content ) {
					return Rejection::make( 'leitvia_invalid_input', __( 'The post does not use this address. Read the post for the address as it stands in the content.', 'leitvia-studio' ), 422, 'nothing_to_fix', $target, 'leitvia/get-page-outline', 'never' );
				}
				return array( 'post_content' => $content ) + $state;
			},
		);
	}

	/**
	 * Content with an address of another host replaced by a local one, null when it does not hold it. The address
	 * counts as markup and block comments write it: as it is, with &amp; for &, and JSON escaped. An img whose src is now
	 * local but whose srcset still names the other host loses srcset and sizes.
	 * ponytail: plain string replacement, so an address that only starts with from (from plus ?query) changes too.
	 *
	 * @param string $content Block markup.
	 * @param string $from    Address of the other host.
	 * @param string $local   Address of the attachment.
	 */
	public static function localized( string $content, string $from, string $local ): ?string {
		$count = 0;
		foreach ( array_unique( array( $from, str_replace( '&', '&amp;', $from ), str_replace( '&', '&#038;', $from ), str_replace( '&', '\\u0026', $from ), str_replace( '/', '\\/', $from ) ) ) as $form ) {
			$content = str_replace( $form, $local, $content, $replaced );
			$count  += $replaced;
		}
		if ( ! $count ) {
			return null;
		}
		$tags = new \WP_HTML_Tag_Processor( $content );
		while ( $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
			$set = $tags->get_attribute( 'srcset' );
			if ( $local === $tags->get_attribute( 'src' ) && is_string( $set ) && '' !== \LeitviaStudio\Consent\Consent::service_for( (string) strtok( trim( $set ), ' ' ) ) ) {
				$tags->remove_attribute( 'srcset' );
				$tags->remove_attribute( 'sizes' );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Operation of set-alt-text: on the attachment, or on one block of a post that shows the image; with items one per
	 * item as a batch (Abilities::execute_batch()).
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_set_alt_text( array $input ) {
		if ( isset( $input['items'] ) ) {
			if ( isset( $input['image'] ) || isset( $input['alt'] ) || isset( $input['caption'] ) || isset( $input['post'] ) || isset( $input['block'] ) ) {
				return Block_Edit::invalid( 'items', __( 'Send either items or one image with its alt text, not both.', 'leitvia-studio' ) );
			}
			return array(
				'batch' => array_map(
					static function ( $item ) {
						$item  = (array) $item;
						$parts = self::describe_set_alt_text( array_diff_key( $item, array( 'items' => true ) ) );
						return is_wp_error( $parts ) ? $parts : array( 'base_hash' => (string) ( $item['base_hash'] ?? '' ) ) + $parts;
					},
					array_slice( array_values( (array) $input['items'] ), 0, self::MAX_ALT_TEXTS )
				),
			);
		}
		if ( isset( $input['src'] ) ) {
			return self::alt_by_src( $input );
		}
		if ( ! isset( $input['image'] ) ) {
			return Block_Edit::invalid( 'image', __( 'Send the image and its alt text, or items for many images.', 'leitvia-studio' ) );
		}
		$image   = (int) $input['image'];
		$alt     = trim( (string) ( $input['alt'] ?? '' ) );
		$focal   = isset( $input['focal'] ) ? Media_Focal::value( (array) $input['focal'] ) : null;
		$caption = isset( $input['caption'] ) ? Import::caption( (string) $input['caption'] ) : null;
		if ( null !== $focal && ( isset( $input['post'] ) || isset( $input['block'] ) ) ) {
			return Block_Edit::invalid( 'focal', __( 'focal belongs to the image in the media library: send it without post and block.', 'leitvia-studio' ), array( 'post' => $image ) );
		}
		if ( null !== $caption && ( isset( $input['post'] ) || isset( $input['block'] ) ) ) {
			return Block_Edit::invalid( 'caption', __( 'caption belongs to the image in the media library: send it without post and block.', 'leitvia-studio' ), array( 'post' => $image ) );
		}
		if ( '' === $alt && null === $focal && null === $caption ) {
			return Block_Edit::invalid( 'alt_text', __( 'Give the image an alt text that describes it.', 'leitvia-studio' ), array( 'post' => $image ) );
		}
		if ( isset( $input['post'] ) !== isset( $input['block'] ) ) {
			return Block_Edit::invalid( 'target', __( 'Send post and block together for a block, or neither for the attachment.', 'leitvia-studio' ), array( 'post' => $image ) );
		}
		if ( isset( $input['ai_generated'] ) && isset( $input['post'] ) ) {
			return Block_Edit::invalid( 'ai_generated', __( 'ai_generated belongs to the image in the media library: send it without post and block.', 'leitvia-studio' ), array( 'post' => $image ) );
		}
		if ( ! isset( $input['post'] ) ) {
			$ai = isset( $input['ai_generated'] ) ? ( $input['ai_generated'] ? '1' : '' ) : null;
			return array(
				// A caption is text visitors read, with links: it waits for a person where other texts do.
				'area'   => null === $caption ? 'corrections' : 'content',
				'target' => array( 'post' => $image ),
				'record' => true,
				'change' => static function ( array $state ) use ( $image, $alt, $ai, $focal, $caption ) {
					if ( 'attachment' !== $state['post_type'] || ! wp_attachment_is_image( $image ) ) {
						return Block_Edit::invalid( 'image', __( 'The ID is no image of the media library.', 'leitvia-studio' ), array( 'post' => $image ) );
					}
					$findings = '' === $alt ? array() : Content_Checks::alt_text( Build::image_markup( wp_basename( (string) get_attached_file( $image ) ), $alt, false ), array( 'post_type' => 'page' ) );
					if ( $findings ) {
						return Rejection::make( 'leitvia_check_failed', __( 'Checks found problems. Fix them as each finding suggests and try again.', 'leitvia-studio' ), 422, 'checks', array( 'post' => $image ), '', 'once', array( 'findings' => $findings ) );
					}
					if ( '' !== $alt ) {
						$state['meta_input']['_wp_attachment_image_alt'] = $alt;
					}
					if ( null !== $ai ) {
						$state['meta_input'][ Content::AI_META ] = $ai;
					}
					if ( null !== $focal ) {
						$state['meta_input'][ Media_Focal::META ] = $focal;
					}
					if ( null !== $caption ) {
						$state['post_excerpt'] = $caption;
					}
					return $state;
				},
			);
		}
		$post   = (int) $input['post'];
		$block  = (string) $input['block'];
		$target = array(
			'post'  => $post,
			'block' => $block,
		);
		return array(
			'area'   => 'corrections',
			'target' => $target,
			'record' => true,
			'change' => static function ( array $state ) use ( $post, $block, $image, $alt, $target ) {
				$found = Outline::find( Block_Ids::blocks( parse_blocks( (string) $state['post_content'] ) ), $block );
				if ( $found && (int) ( $found[0]['attrs']['id'] ?? 0 ) !== $image ) {
					return Block_Edit::invalid( 'image', __( 'The block does not show this image. Read the outline for the block that does.', 'leitvia-studio' ), $target, 'leitvia/get-page-outline' );
				}
				$content = Block_Edit::apply(
					(string) $state['post_content'],
					$block,
					array(
						'image' => array(
							'id'  => $image,
							'alt' => $alt,
						),
					),
					array( 'post' => $post )
				);
				return is_wp_error( $content ) ? $content : array( 'post_content' => $content ) + $state;
			},
		);
	}

	/**
	 * Operation of set-alt-text with src: the alt text of every img with this address in one post, in any block, so
	 * images without attachment ID in paragraphs, lists and classic content of older posts get one too. The address
	 * matches with or without the scheme and host of the site.
	 *
	 * @param array<string, mixed> $input Input with post, src and alt.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function alt_by_src( array $input ) {
		$post   = (int) ( $input['post'] ?? 0 );
		$src    = trim( (string) $input['src'] );
		$alt    = trim( (string) ( $input['alt'] ?? '' ) );
		$target = array( 'post' => $post );
		if ( ! $post || isset( $input['image'] ) || isset( $input['block'] ) || isset( $input['ai_generated'] ) || isset( $input['focal'] ) || isset( $input['caption'] ) || '' === $src ) {
			return Block_Edit::invalid( 'src', __( 'src goes with post and alt only: it sets the alt text of every image with this address in the post.', 'leitvia-studio' ), $target );
		}
		$findings = Content_Checks::alt_text( Build::image_markup( wp_basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ), $alt, false ), array( 'post_type' => 'page' ) );
		if ( $findings ) {
			return Rejection::make( 'leitvia_check_failed', __( 'Checks found problems. Fix them as each finding suggests and try again.', 'leitvia-studio' ), 422, 'checks', $target, '', 'once', array( 'findings' => $findings ) );
		}
		$own = static fn( string $url ): string => (string) preg_replace( '#^(?:https?:)?//' . preg_quote( (string) wp_parse_url( home_url(), PHP_URL_HOST ), '#' ) . '(?::\d+)?(?=/)#i', '', html_entity_decode( trim( $url ), ENT_QUOTES ) );
		return array(
			'area'   => 'corrections',
			'target' => $target,
			'record' => true,
			'change' => static function ( array $state ) use ( $src, $alt, $own, $target ) {
				$shows = static fn( \WP_HTML_Tag_Processor $tags ): bool => $own( (string) $tags->get_attribute( 'src' ) ) === $own( $src );
				$tags  = new \WP_HTML_Tag_Processor( (string) $state['post_content'] );
				$found = 0;
				while ( $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
					if ( $shows( $tags ) ) {
						$tags->set_attribute( 'alt', $alt );
						++$found;
					}
				}
				if ( ! $found ) {
					return Rejection::make( 'leitvia_invalid_input', __( 'No image of the post has this address. Read the post for the src as it stands in the content.', 'leitvia-studio' ), 422, 'nothing_to_fix', $target, 'leitvia/get-page-outline', 'never' );
				}
				// An image block marked decorative loses the mark, or its image stays silent with the new text.
				$content = $tags->get_updated_html();
				$walk    = static function ( array $blocks ) use ( &$walk, $shows ): array {
					foreach ( $blocks as &$block ) {
						$block['innerBlocks'] = $walk( (array) $block['innerBlocks'] );
						if ( 'core/image' === $block['blockName'] && Content_Checks::decorative( $block ) ) {
							$html = (string) $block['innerContent'][0];
							$tags = new \WP_HTML_Tag_Processor( $html );
							if ( $tags->next_tag( array( 'tag_name' => 'img' ) ) && $shows( $tags ) ) {
								[ $block, $html ]         = Block_Edit::described( $block, $html );
								$block['innerContent'][0] = $html;
							}
						}
					}
					return $blocks;
				};
				$content = str_contains( $content, 'ecorative":true' ) ? serialize_blocks( $walk( parse_blocks( $content ) ) ) : $content;
				return array( 'post_content' => $content ) + $state;
			},
		);
	}

	/**
	 * Operations of fix-button-colors, one per post as a batch (Abilities::execute_batch()); a post without a button
	 * with fixed colors is refused with nothing_to_fix.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array{batch: list<array<string, mixed>>}
	 */
	public static function describe_fix_button_colors( array $input ): array {
		$batch = array();
		foreach ( array_slice( array_values( (array) ( $input['items'] ?? array() ) ), 0, self::MAX_BUTTON_POSTS ) as $item ) {
			$post    = (int) ( $item['post'] ?? 0 );
			$target  = array( 'post' => $post );
			$batch[] = array(
				'base_hash' => (string) ( $item['base_hash'] ?? '' ),
				'area'      => 'corrections',
				'target'    => $target,
				'record'    => true,
				'change'    => static function ( array $state ) use ( $target ) {
					$fixed = Block_Edit::theme_button_colors( (string) $state['post_content'] );
					if ( ! $fixed['buttons'] ) {
						return Rejection::make( 'leitvia_invalid_input', __( 'No button of this post has fixed colors.', 'leitvia-studio' ), 422, 'nothing_to_fix', $target, '', 'never' );
					}
					return array( 'post_content' => $fixed['content'] ) + $state;
				},
			);
		}
		return array( 'batch' => $batch );
	}

	/**
	 * Operations of fix-cover-colors, one per post as a batch like fix-button-colors; a post without a cover with a fixed
	 * overlay color is refused with nothing_to_fix. The notice names covers whose texts miss 4.5:1 on their new ground.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array{batch: list<array<string, mixed>>}
	 */
	public static function describe_fix_cover_colors( array $input ): array {
		$batch = array();
		foreach ( array_slice( array_values( (array) ( $input['items'] ?? array() ) ), 0, self::MAX_BUTTON_POSTS ) as $item ) {
			$post    = (int) ( $item['post'] ?? 0 );
			$target  = array( 'post' => $post );
			$fixed   = Block_Edit::theme_cover_colors( (string) get_post_field( 'post_content', $post ) );
			$batch[] = array(
				'base_hash' => (string) ( $item['base_hash'] ?? '' ),
				'area'      => 'corrections',
				'target'    => $target,
				'record'    => true,
				'change'    => static function ( array $state ) use ( $target ) {
					$fixed = Block_Edit::theme_cover_colors( (string) $state['post_content'] );
					if ( ! $fixed['covers'] ) {
						return Rejection::make( 'leitvia_invalid_input', __( 'No cover of this post has a fixed overlay color.', 'leitvia-studio' ), 422, 'nothing_to_fix', $target, '', 'never' );
					}
					return array( 'post_content' => $fixed['content'] ) + $state;
				},
				/* translators: 1: post ID, 2: grounds with the lowest ratio of their texts, such as accent 3.1:1. */
				'notice'    => $fixed['low'] ? sprintf( __( 'Post %1$d: texts or links of covers miss 4.5:1 on their new ground (%2$s); give them the text role of the ground with leitvia/update-block (textColor) or choose another overlayColor.', 'leitvia-studio' ), $post, implode( ', ', $fixed['low'] ) ) : '',
			);
		}
		return array( 'batch' => $batch );
	}

	/**
	 * Operations of fix-presets, one per post as a batch like fix-button-colors; a post without an unknown preset is
	 * refused with nothing_to_fix. The notice names the presets that go.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array{batch: list<array<string, mixed>>}
	 */
	public static function describe_fix_presets( array $input ): array {
		$batch = array();
		foreach ( array_slice( array_values( (array) ( $input['items'] ?? array() ) ), 0, self::MAX_BUTTON_POSTS ) as $item ) {
			$post    = (int) ( $item['post'] ?? 0 );
			$target  = array( 'post' => $post );
			$fixed   = Block_Edit::theme_presets( (string) get_post_field( 'post_content', $post ) );
			$batch[] = array(
				'base_hash' => (string) ( $item['base_hash'] ?? '' ),
				'area'      => 'corrections',
				'target'    => $target,
				'record'    => true,
				'change'    => static function ( array $state ) use ( $target ) {
					$fixed = Block_Edit::theme_presets( (string) $state['post_content'] );
					if ( ! $fixed['presets'] ) {
						return Rejection::make( 'leitvia_invalid_input', __( 'No block of this post has a preset the theme lacks.', 'leitvia-studio' ), 422, 'nothing_to_fix', $target, '', 'never' );
					}
					return array( 'post_content' => $fixed['content'] ) + $state;
				},
				/* translators: 1: post ID, 2: presets as type/slug, separated by commas. */
				'notice'    => $fixed['presets'] ? sprintf( __( 'Post %1$d: removed %2$s.', 'leitvia-studio' ), $post, implode( ', ', $fixed['presets'] ) ) : '',
			);
		}
		return array( 'batch' => $batch );
	}

	/**
	 * Operations of add-read-more, one per post as a batch like fix-button-colors; a post whose loops of cards all have a
	 * read more link, or that has none, is refused with nothing_to_fix, as is an item whose block names no such loop.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array{batch: list<array<string, mixed>>}
	 */
	public static function describe_add_read_more( array $input ): array {
		$text  = (string) ( $input['text'] ?? '' );
		$batch = array();
		foreach ( array_slice( array_values( (array) ( $input['items'] ?? array() ) ), 0, self::MAX_BUTTON_POSTS ) as $item ) {
			$block   = (string) ( $item['block'] ?? '' );
			$target  = array( 'post' => (int) ( $item['post'] ?? 0 ) ) + ( '' !== $block ? array( 'block' => $block ) : array() );
			$batch[] = array(
				'base_hash' => (string) ( $item['base_hash'] ?? '' ),
				'area'      => 'content',
				'target'    => $target,
				'record'    => true,
				'change'    => static function ( array $state ) use ( $target, $text, $block ) {
					$added = Block_Edit::teaser_read_more( (string) $state['post_content'], $text, $block );
					if ( ! $added['loops'] ) {
						return Rejection::make( 'leitvia_invalid_input', __( 'No query loop of cards in this post lacks a read more link; lists of titles stay without one unless block names the loop.', 'leitvia-studio' ), 422, 'nothing_to_fix', $target, '', 'never' );
					}
					return array( 'post_content' => $added['content'] ) + $state;
				},
			);
		}
		return array( 'batch' => $batch );
	}

	/**
	 * Operation of replace-pattern: with pattern the one section gets that pattern with its edits (the checks of
	 * compose-page, Build::sections()), without it deprecated patterns get their replacement.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_replace_pattern( array $input ) {
		$post    = (int) ( $input['post'] ?? 0 );
		$block   = (string) ( $input['block'] ?? '' );
		$target  = array( 'post' => $post ) + ( '' !== $block ? array( 'block' => $block ) : array() );
		$ref     = (string) ( $input['pattern'] ?? '' );
		$section = null;
		if ( '' === $ref && ( isset( $input['edits'] ) || isset( $input['carry'] ) ) ) {
			return Block_Edit::invalid( 'pattern', __( 'edits and carry belong to a new pattern; send pattern as well.', 'leitvia-studio' ), $target, 'leitvia/list-patterns' );
		}
		if ( '' !== $ref ) {
			if ( '' === $block ) {
				return Block_Edit::invalid( 'block', __( 'Name the section the pattern replaces with block, a top-level block ID or path ID from the outline.', 'leitvia-studio' ), $target, 'leitvia/get-page-outline' );
			}
			$found = Build::sections(
				array(
					array(
						'pattern' => $ref,
						'edits'   => (array) ( $input['edits'] ?? array() ),
					),
				)
			);
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			$section = $found[0] + array( 'carry' => ! isset( $input['carry'] ) || ! empty( $input['carry'] ) );
		}
		return array(
			'area'   => 'structure',
			'target' => $target,
			'record' => true,
			'change' => static function ( array $state ) use ( $post, $block, $section ) {
				$content = self::replace( (string) $state['post_content'], $block, array( 'post' => $post ), $section );
				return is_wp_error( $content ) ? $content : array( 'post_content' => $content ) + $state;
			},
			/* translators: %s: texts of the old section, quoted and comma separated. */
			'notice' => static fn(): string => self::$lost ? sprintf( __( 'These texts of the old section found no place in the new pattern and did not move over: %s. Add them with leitvia/update-content (insert) or choose a pattern with room for them.', 'leitvia-studio' ), implode( ', ', array_unique( self::$lost ) ) ) : '',
		);
	}

	/**
	 * Markup with top-level sections replaced: the sections of deprecated patterns, all or the one with the ID; or
	 * with a section from Build::sections() the one with the ID.
	 *
	 * @param string                    $content Block markup.
	 * @param string                    $only    leitviaId or path ID of one section, '' for all.
	 * @param array<string, mixed>      $target  Target for rejections.
	 * @param array<string, mixed>|null $section Pattern with edits and carry that replaces the section, null for the
	 *                                           replacement of a deprecated pattern.
	 * @param string                    $named   With a section: replace every top-level section of this pattern name
	 *                                           (metadata.patternName) instead of $only.
	 * @return string|\WP_Error
	 */
	private static function replace( string $content, string $only, array $target, ?array $section = null, string $named = '' ) {
		// ponytail: top-level sections only, as compose-page writes them; nested ones would need placeholder bookkeeping.
		self::$lost = array();
		$blocks     = array();
		$index      = 0;
		$replaced   = 0;
		$found      = false;
		foreach ( parse_blocks( $content ) as $block ) {
			if ( null === $block['blockName'] && '' === trim( (string) $block['innerHTML'] ) ) {
				$blocks[] = $block;
				continue;
			}
			$path   = 'p:' . ( $index++ );
			$id     = '' !== Block_Ids::id( $block ) ? Block_Ids::id( $block ) : $path;
			$name   = (string) ( $block['attrs']['metadata']['patternName'] ?? '' );
			$chosen = '' !== $named ? $named === $name : ( '' === $only || $id === $only || $path === $only );
			$found  = $found || ( '' !== $only && $chosen );
			// A Lab pattern names itself core/block/<ID>, Status::of_name() gives its block:<ID>.
			if ( ! $chosen || ( '' === $only && '' === $named && ( '' === $name || 'deprecated' !== Status::own( Status::of_name( $name ) ) ) ) ) {
				$blocks[] = $block;
				continue;
			}
			if ( $section ) {
				$here = $target + array( 'block' => $id );
				// The edits name blocks of the pattern outline (leitvia/get-pattern), so they apply first; carry fills
				// the rest and leaves the blocks they changed, which keep their text and stay even without a
				// counterpart in the old section.
				$markup = Build::edit( (string) $section['content'], (array) $section['edits'], $here );
				$markup = is_wp_error( $markup ) || ! $section['carry'] ? $markup : self::carry( $block, $markup, $here, self::edited( (array) $section['edits'] ) );
				if ( is_wp_error( $markup ) ) {
					return $markup;
				}
				$blocks = array_merge( $blocks, parse_blocks( Build::name_sections( $markup, (string) $section['name'] ) ) );
				++$replaced;
				continue;
			}
			$ref     = self::replacement( $name, '' !== $only );
			$pattern = '' !== $ref ? Build::pattern( $ref ) : null;
			if ( ! $pattern || ( is_wp_error( $pattern ) && 'leitvia_unknown_pattern' === $pattern->get_error_code() ) ) {
				return self::no_replacement( $target + array( 'block' => $id ), $name );
			}
			if ( is_wp_error( $pattern ) ) {
				return $pattern;
			}
			$markup = self::carry( $block, Build::name_sections( $pattern['content'], $pattern['name'] ), $target );
			if ( is_wp_error( $markup ) ) {
				return $markup;
			}
			$blocks = array_merge( $blocks, parse_blocks( $markup ) );
			++$replaced;
		}
		if ( '' !== $only && ! $found ) {
			return Rejection::make( 'leitvia_not_found', __( 'There is no top-level section with this ID. Read the outline for the current IDs.', 'leitvia-studio' ), 404, 'block', $target + array( 'block' => $only ), 'leitvia/get-page-outline' );
		}
		if ( ! $replaced ) {
			return self::no_replacement( $target, '' );
		}
		$anchors = array();
		foreach ( (array) ( $section['edits'] ?? array() ) as $edit ) {
			$anchors = array_merge( $anchors, Block_Edit::anchors( (array) $edit ), Block_Edit::anchors( (array) ( $edit['insert'] ?? array() ) ) );
		}
		// An anchor of the new section must be unique on the whole page, as in compose-page.
		return Block_Edit::unique_anchors( serialize_blocks( $blocks ), $anchors, $target );
	}

	/**
	 * Extension point for add-ons that roll out a changed pattern: every top-level section of the pattern $ref in the
	 * markup takes the current markup of the pattern, with texts, button links and images of the old section carried
	 * over as replace-pattern with carry does. Copies nested in other blocks stay. Returns the markup, how many sections
	 * changed and the texts that found no place, or the rejection of Build::sections() (unknown, deprecated, not
	 * approved) or leitvia_no_replacement when no top-level section uses the pattern.
	 *
	 * @param string               $content Block markup of a post.
	 * @param string               $ref     Pattern slug or block:<ID>.
	 * @param array<string, mixed> $target  Target for rejections.
	 * @return array{content: string, sections: int, lost: list<string>}|\WP_Error
	 */
	public static function renew_sections( string $content, string $ref, array $target ) {
		$found = Build::sections( array( array( 'pattern' => $ref ) ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$name  = preg_match( '/^block:([1-9]\d*)$/D', $ref, $match ) ? 'core/block/' . $match[1] : $ref;
		$count = 0;
		foreach ( parse_blocks( $content ) as $block ) {
			$count += ( $block['attrs']['metadata']['patternName'] ?? '' ) === $name ? 1 : 0;
		}
		$markup = self::replace( $content, '', $target, $found[0] + array( 'carry' => true ), $name );
		return is_wp_error( $markup ) ? $markup : array(
			'content'  => $markup,
			'sections' => $count,
			'lost'     => array_values( array_unique( self::$lost ) ),
		);
	}

	/**
	 * The pattern that replaces a section pattern: the replacement of a deprecated one, with a single section asked
	 * for also the successor the contract names (docs.successor: an older pattern that stays approved, such as the
	 * numbered services before the services with icons). '' for none.
	 *
	 * @param string $name      Pattern name of the section.
	 * @param bool   $successor Whether the successor counts.
	 */
	private static function replacement( string $name, bool $successor ): string {
		$lab = '' !== $name ? Status::of_name( $name ) : '';
		if ( str_starts_with( $lab, 'block:' ) ) {
			// The replacement of a Lab pattern is in its details: pattern:<slug> or block:<ID>, as Build::pattern() takes it.
			return (string) preg_replace( '/^pattern:/', '', (string) get_post_meta( (int) substr( $lab, 6 ), '_leitvia_lab_replaced_by', true ) );
		}
		$docs = '' !== $name ? (array) ( leitvia_studio_contract()->any_pattern( $name )['docs'] ?? array() ) : array();
		$ref  = (string) ( $docs['replacedBy'] ?? '' );
		$ref  = '' === $ref && $successor ? (string) ( $docs['successor'] ?? '' ) : $ref;
		return (string) preg_replace( '/^pattern:/', '', $ref );
	}

	/**
	 * Rejection leitvia_no_replacement.
	 *
	 * @param array<string, mixed> $target  Target.
	 * @param string               $pattern Pattern of the section, '' when no section uses a deprecated pattern.
	 */
	private static function no_replacement( array $target, string $pattern ): \WP_Error {
		return Rejection::make( 'leitvia_no_replacement', __( 'There is no deprecated pattern with an available replacement here. Choose a pattern and change the section by hand or with leitvia/compose-page.', 'leitvia-studio' ), 422, 'no_replacement', $target, 'leitvia/list-patterns', 'never', array( 'pattern' => $pattern ) );
	}

	/**
	 * Operation of insert-section: new sections (the checks of compose-page, Build::sections()) or one top-level
	 * section of the post go to a place among its top-level sections.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_insert_section( array $input ) {
		$post     = (int) ( $input['post'] ?? 0 );
		$target   = array( 'post' => $post );
		$move     = (string) ( $input['move'] ?? '' );
		$wrap     = isset( $input['wrap'] ) ? (array) $input['wrap'] : null;
		$faq      = isset( $input['faq'] ) ? (array) $input['faq'] : null;
		$template = isset( $input['template'] ) ? (string) $input['template'] : null;
		$place    = array_intersect_key( $input, array_flip( array( 'after', 'before', 'position' ) ) );
		if ( 1 !== (int) isset( $input['sections'] ) + (int) ( '' !== $move ) + (int) ( null !== $wrap ) + (int) ( null !== $faq ) ) {
			return Block_Edit::invalid( 'change', __( 'Send one of sections, move, wrap or faq.', 'leitvia-studio' ), $target );
		}
		if ( count( $place ) > 1 || ( ( $wrap || $faq ) && $place ) ) {
			return Block_Edit::invalid( 'place', __( 'Name one place: after, before or position. wrap and faq take none, the section stays where the blocks are.', 'leitvia-studio' ), $target, 'leitvia/get-page-outline' );
		}
		$sections = isset( $input['sections'] ) ? Build::sections( (array) $input['sections'] ) : array();
		if ( is_wp_error( $sections ) ) {
			return $sections;
		}
		$place = $place ? $place : array( 'position' => 'end' );
		return array(
			'area'   => 'content',
			'target' => $target,
			'record' => true,
			'change' => static function ( array $state ) use ( $sections, $move, $wrap, $faq, $template, $place, $target, $post ) {
				$state = null === $template ? $state : self::with_template( $state, $template, $post );
				if ( is_wp_error( $state ) ) {
					return $state;
				}
				[ $markup, $at ] = self::top_level( (string) $state['post_content'] );
				if ( $wrap ) {
					$id = (string) $wrap['block'];
					if ( ! isset( $at[ $id ] ) ) {
						return self::no_section( $target, $id );
					}
					$markup[ $at[ $id ] ] = self::wrapped( $markup[ $at[ $id ] ], (string) ( $wrap['ground'] ?? 'surface' ), (string) ( $wrap['heading'] ?? '' ) );
					return array( 'post_content' => implode( "\n\n", $markup ) ) + $state;
				}
				if ( $faq ) {
					foreach ( array( (string) $faq['from'], (string) $faq['to'] ) as $id ) {
						if ( ! isset( $at[ $id ] ) ) {
							return self::no_section( $target, $id );
						}
					}
					[ $first, $last ] = array( $at[ (string) $faq['from'] ], $at[ (string) $faq['to'] ] );
					if ( $last < $first ) {
						return Block_Edit::invalid( 'faq', __( 'to comes after from in the content. Read the outline for the order of the blocks.', 'leitvia-studio' ), $target, 'leitvia/get-page-outline' );
					}
					$blocks  = parse_blocks( implode( "\n\n", array_slice( $markup, $first, $last - $first + 1 ) ) );
					$section = \LeitviaStudio\Gateway\Faq::section( $blocks, (string) $faq['heading'], (string) ( $faq['intro'] ?? '' ), $target );
					if ( is_wp_error( $section ) ) {
						return $section;
					}
					array_splice( $markup, $first, $last - $first + 1, array( Build::name_sections( $section, \LeitviaStudio\Gateway\Faq::PATTERN ) ) );
					return array( 'post_content' => implode( "\n\n", $markup ) ) + $state;
				}
				$new = $sections ? Build::compose( $sections ) : '';
				if ( is_wp_error( $new ) ) {
					return $new;
				}
				$ref = (string) current( $place );
				foreach ( array_filter( array( $move, isset( $place['position'] ) ? '' : $ref ) ) as $id ) {
					if ( ! isset( $at[ $id ] ) ) {
						return self::no_section( $target, $id );
					}
				}
				$offset = match ( key( $place ) ) {
					'position' => 'start' === $ref ? 0 : count( $markup ),
					'after'    => $at[ $ref ] + 1,
					default    => $at[ $ref ],
				};
				array_splice( $markup, $offset, 0, array( '' !== $move ? $markup[ $at[ $move ] ] : $new ) );
				if ( '' !== $move ) {
					// The old place of the moved section, one further down when its new place is above it.
					unset( $markup[ $at[ $move ] + ( $offset <= $at[ $move ] ? 1 : 0 ) ] );
				}
				$anchors = array();
				foreach ( $sections as $section ) {
					foreach ( (array) $section['edits'] as $edit ) {
						$anchors = array_merge( $anchors, Block_Edit::anchors( (array) $edit ), Block_Edit::anchors( (array) ( $edit['insert'] ?? array() ) ) );
					}
				}
				// An anchor of a new section must be unique on the whole page, as in compose-page.
				$content = Block_Edit::unique_anchors( implode( "\n\n", $markup ), $anchors, $target );
				return is_wp_error( $content ) ? $content : array( 'post_content' => $content ) + $state;
			},
		);
	}

	/**
	 * A top-level block inside a new section as the text patterns build one (leitvia/content-text): a full-width
	 * constrained group with the spacing xl of a section of regular density, its ground and an optional h2 at the wide
	 * edge, where the headings of the patterns start. The block markup goes in as it is, so a shortcode or a block of another plugin stays byte for byte.
	 *
	 * @param string $block   Serialized top-level block.
	 * @param string $ground  Key of GROUNDS.
	 * @param string $heading Text of the h2, '' for none.
	 */
	private static function wrapped( string $block, string $ground, string $heading ): string {
		$ground = self::GROUNDS[ $ground ] ?? self::GROUNDS['surface'];
		// Attributes in the order of the serializer of the editor: metadata, align, className, style, backgroundColor.
		$attrs = array(
			'metadata' => array( 'name' => __( 'Section', 'leitvia-studio' ) ),
			'align'    => 'full',
		) + array_intersect_key( $ground, array( 'className' => true ) ) + array(
			'style' => array(
				'spacing' => array(
					'padding' => array(
						'top'    => 'var:preset|spacing|xl',
						'bottom' => 'var:preset|spacing|xl',
					),
				),
			),
		) + array_intersect_key( $ground, array( 'backgroundColor' => true ) ) + array( 'layout' => array( 'type' => 'constrained' ) );
		$class = 'wp-block-group alignfull' . ( isset( $attrs['className'] ) ? ' ' . $attrs['className'] : '' ) . ( isset( $attrs['backgroundColor'] ) ? ' has-' . $attrs['backgroundColor'] . '-background-color has-background' : '' );
		$h2    = '' === $heading ? '' : "<!-- wp:heading {\"align\":\"wide\",\"fontSize\":\"heading-l\"} -->\n<h2 class=\"wp-block-heading alignwide has-heading-l-font-size\">" . esc_html( $heading ) . "</h2>\n<!-- /wp:heading -->\n\n";
		return '<!-- wp:group ' . wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . " -->\n"
			. '<div class="' . esc_attr( $class ) . '" style="padding-top:var(--wp--preset--spacing--xl);padding-bottom:var(--wp--preset--spacing--xl)">' . "\n"
			. $h2 . $block . "\n</div>\n<!-- /wp:group -->";
	}

	/**
	 * Operation of remove-section: the content without one top-level section.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function describe_remove_section( array $input ): array {
		$block  = (string) ( $input['block'] ?? '' );
		$target = array(
			'post'  => (int) ( $input['post'] ?? 0 ),
			'block' => $block,
		);
		return array(
			'area'   => 'content',
			'target' => $target,
			'record' => true,
			'change' => static function ( array $state ) use ( $block, $target ) {
				[ $markup, $at ] = self::top_level( (string) $state['post_content'] );
				if ( ! isset( $at[ $block ] ) ) {
					return self::no_section( $target, $block );
				}
				if ( 1 === count( $markup ) ) {
					return Block_Edit::invalid( 'block', __( 'This is the last section of the post. Replace it with leitvia/replace-pattern, or trash the post with leitvia/trash-content.', 'leitvia-studio' ), $target, 'leitvia/trash-content' );
				}
				unset( $markup[ $at[ $block ] ] );
				return array( 'post_content' => implode( "\n\n", $markup ) ) + $state;
			},
		);
	}

	/**
	 * Top-level sections of a content: their markup in order, and the index of each by its leitviaId and its path ID.
	 *
	 * @param string $content Block markup.
	 * @return array{0: list<string>, 1: array<string, int>}
	 */
	private static function top_level( string $content ): array {
		$markup = array();
		$at     = array();
		foreach ( Block_Ids::blocks( parse_blocks( $content ) ) as $index => $block ) {
			$markup[]            = serialize_block( $block );
			$at[ 'p:' . $index ] = $index;
			if ( '' !== Block_Ids::id( $block ) ) {
				$at[ Block_Ids::id( $block ) ] = $index;
			}
		}
		return array( $markup, $at );
	}

	/**
	 * Rejection for a section ID the post does not have at the top level.
	 *
	 * @param array<string, mixed> $target Target.
	 * @param string               $id     Block ID or path ID.
	 */
	private static function no_section( array $target, string $id ): \WP_Error {
		return Rejection::make( 'leitvia_not_found', __( 'There is no top-level section with this ID. Read the outline for the current IDs.', 'leitvia-studio' ), 404, 'block', array( 'block' => $id ) + $target, 'leitvia/get-page-outline' );
	}

	/**
	 * Replacement markup with the content of the old section. Sections of entries on both sides (two or more groups
	 * side by side that hold no group, such as services, steps or tiles) move over entry by entry and by role, see
	 * carry_entries(); other sections take the texts and links of the old one in order per block type, an eyebrow
	 * (paragraph in is-style-eyebrow) only from an eyebrow, so a lead never lands in the eyebrow of the new pattern.
	 *
	 * @param array<string, mixed> $old    Old section.
	 * @param string               $markup Replacement markup.
	 * @param array<string, mixed> $target Target for rejections.
	 * @param string[]             $keep   Path IDs of blocks an edit changed: they keep their content and stay.
	 * @return string|\WP_Error
	 */
	private static function carry( array $old, string $markup, array $target, array $keep = array() ) {
		$markup = self::carry_images( $old, $markup, $target, $keep );
		if ( is_wp_error( $markup ) ) {
			return $markup;
		}
		$from = self::slots( array( $old ) );
		$to   = self::slots( parse_blocks( $markup ) );
		if ( count( $from['entries'] ) > 1 && count( $to['entries'] ) > 1 ) {
			return self::carry_entries( $from, $markup, $to, $target, $keep );
		}
		// Questions move over as pairs with their answers (an FAQ to an FAQ); in order per block type the answers would
		// slip to the question before when only one side has a paragraph more, such as an intro.
		$faq    = \LeitviaStudio\Gateway\Faq::carry( $old, $markup, $keep );
		$markup = $faq ?? $markup;
		// ponytail: plain text with its first link; inline formatting and further links do not move over.
		$texts = array();
		foreach ( self::texts( array( $old ), 'p:', null !== $faq ) as $item ) {
			$texts[ $item['name'] ][] = $item;
		}
		foreach ( self::texts( parse_blocks( $markup ), 'p:', null !== $faq ) as $item ) {
			$from = isset( $texts[ $item['name'] ] ) ? array_shift( $texts[ $item['name'] ] ) : null;
			if ( ! $from || '' === $from['text'] || in_array( $item['path'], $keep, true ) ) {
				continue;
			}
			$markup = Block_Edit::apply( $markup, $item['path'], self::moved( $from, $item['name'] ), $target );
			if ( is_wp_error( $markup ) ) {
				return $markup;
			}
		}
		foreach ( $texts as $items ) {
			self::lost( $items );
		}
		return $markup;
	}

	/**
	 * Edit that moves a text of the old section with its link into a block of the new one. A text without a link, or
	 * with one that leads nowhere, takes the link of the pattern out, so no text ends up on a sample target.
	 *
	 * @param array<string, mixed> $item Text item or slot of the old section: text, url and link.
	 * @param string               $name Name of the block that takes it.
	 * @return array<string, string>
	 */
	private static function moved( array $item, string $name ): array {
		$change = array( 'text' => (string) $item['text'] );
		$url    = (string) $item['url'];
		if ( 'core/button' === $name ) {
			return $change + ( '' !== $url ? array( 'url' => $url ) : array() );
		}
		if ( 'core/code' === $name ) {
			return $change;
		}
		return $change + ( '' !== $item['link'] && ! in_array( Block_Edit::url( $url ), array( '', '#' ), true ) ? array(
			'url'       => $url,
			'link_text' => (string) $item['link'],
		) : array( 'url' => '' ) );
	}

	/**
	 * The images of the old section in the new one: each core/image and core/cover of the new markup takes the image
	 * from the media library of the block of the same type at the same place in order, with its alt text (an empty one
	 * stays decorative). Images without an attachment, and blocks an edit changed, stay as the pattern has them.
	 *
	 * @param array<string, mixed> $old    Parsed old section.
	 * @param string               $markup Replacement markup.
	 * @param array<string, mixed> $target Target for rejections.
	 * @param string[]             $keep   Path IDs of blocks an edit changed.
	 * @return string|\WP_Error
	 */
	private static function carry_images( array $old, string $markup, array $target, array $keep ) {
		$images = array();
		foreach ( self::images( array( $old ), 'p:' ) as $item ) {
			$images[ $item['name'] ][] = $item;
		}
		foreach ( self::images( parse_blocks( $markup ), 'p:' ) as $item ) {
			$from = isset( $images[ $item['name'] ] ) ? array_shift( $images[ $item['name'] ] ) : null;
			if ( ! $from || ! $from['id'] || in_array( $item['path'], $keep, true ) || ! wp_attachment_is_image( $from['id'] ) ) {
				continue;
			}
			$image  = array( 'id' => $from['id'] ) + ( '' === $from['alt'] ? array( 'decorative' => true ) : array( 'alt' => $from['alt'] ) );
			$markup = Block_Edit::apply( $markup, $item['path'], array( 'image' => $image ), $target );
			if ( is_wp_error( $markup ) ) {
				return $markup;
			}
		}
		return $markup;
	}

	/**
	 * Image and cover blocks in document order with name, path ID (counted as Block_Edit counts), attachment ID and alt
	 * text.
	 *
	 * @param array<mixed> $blocks Parsed blocks.
	 * @param string       $path   Path prefix.
	 * @return list<array{name: string, path: string, id: int, alt: string}>
	 */
	private static function images( array $blocks, string $path ): array {
		$found = array();
		$index = 0;
		foreach ( $blocks as $block ) {
			if ( null === $block['blockName'] && '' === trim( (string) $block['innerHTML'] ) ) {
				continue;
			}
			$here = $path . ( $index++ );
			$name = (string) $block['blockName'];
			if ( 'core/image' === $name || 'core/cover' === $name ) {
				$tags    = new \WP_HTML_Tag_Processor( implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) ) );
				$alt     = $tags->next_tag( array( 'tag_name' => 'img' ) ) ? $tags->get_attribute( 'alt' ) : null;
				$found[] = array(
					'name' => $name,
					'path' => $here,
					'id'   => 'core/cover' === $name && ! empty( $block['attrs']['useFeaturedImage'] ) ? 0 : (int) ( $block['attrs']['id'] ?? 0 ),
					'alt'  => trim( is_string( $alt ) ? $alt : (string) ( $block['attrs']['alt'] ?? '' ) ),
				);
			}
			$found = array_merge( $found, self::images( (array) $block['innerBlocks'], $here . '.' ) );
		}
		return $found;
	}

	/**
	 * Notes texts of the old section that found no place in the new pattern, for the notice of replace-pattern.
	 *
	 * @param array<array<string, mixed>> $items Text items or slots left over.
	 */
	private static function lost( array $items ): void {
		foreach ( $items as $item ) {
			$text = trim( (string) ( $item['text'] ?? '' ) );
			if ( '' !== $text && ! in_array( $item['role'] ?? '', array( 'number', 'icon' ), true ) ) {
				self::$lost[] = '"' . mb_strimwidth( $text, 0, 60, '...' ) . '"';
			}
		}
	}

	/**
	 * Text blocks in document order with name, path ID (counted as Block_Edit counts), plain text, address and words of
	 * its first link. The name of an eyebrow ends in #eyebrow, so carry() pairs eyebrows with eyebrows.
	 *
	 * @param array<mixed> $blocks  Parsed blocks.
	 * @param string       $path    Path prefix.
	 * @param bool         $details Whether to leave out details blocks with their answers (Faq::carry() moved them).
	 * @return list<array{name: string, path: string, text: string, url: string, link: string}>
	 */
	private static function texts( array $blocks, string $path, bool $details = false ): array {
		$found = array();
		$index = 0;
		foreach ( $blocks as $block ) {
			if ( null === $block['blockName'] && '' === trim( (string) $block['innerHTML'] ) ) {
				continue;
			}
			$here = $path . ( $index++ );
			$name = (string) $block['blockName'];
			if ( $details && 'core/details' === $name ) {
				continue;
			}
			if ( isset( Block_Edit::TEXT_BLOCKS[ $name ] ) ) {
				$found[] = array(
					'name' => $name . ( preg_match( '/(^|\s)is-style-eyebrow(\s|$)/', (string) ( $block['attrs']['className'] ?? '' ) ) ? '#eyebrow' : '' ),
					'path' => $here,
				) + self::text_link( $block );
			}
			$found = array_merge( $found, self::texts( (array) $block['innerBlocks'], $here . '.', $details ) );
		}
		return $found;
	}

	/**
	 * Plain text of a block, without its inner blocks, with address and words of its first link, '' without one.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return array{text: string, url: string, link: string}
	 */
	private static function text_link( array $block ): array {
		$html = implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) );
		$tags = new \WP_HTML_Tag_Processor( $html );
		$url  = $tags->next_tag( array( 'tag_name' => 'a' ) ) ? $tags->get_attribute( 'href' ) : '';
		return array(
			'text' => Outline::decoded( $html ),
			'url'  => is_string( $url ) ? $url : '',
			'link' => preg_match( '#<a\b[^>]*>(.*?)</a>#s', $html, $match ) ? Outline::decoded( $match[1] ) : '',
		);
	}

	/**
	 * The new section filled from the old one entry by entry: it gets as many entries as the old one had (copies of
	 * its last entry, or the last ones removed), then head and each entry take the texts, links and icons of their
	 * counterpart by role (heading level, eyebrow, link line, text, button, icon) in order. A number such as 01 has no
	 * counterpart. An entry without a heading gives its eyebrow to the heading of the new entry, unless the eyebrow
	 * only counts the step (Step 3), which stays the eyebrow while the heading goes. An eyebrow of the new pattern
	 * without counterpart counts the entry (Step 1, Step 2); other texts and links of the pattern without
	 * counterpart are removed, so no sample text and no link without an address stays, a section mark (icon and
	 * eyebrow) as a whole. Icons of the pattern stay where the old section had none.
	 *
	 * @param array<string, mixed> $from   Slots of the old section (slots()).
	 * @param string               $markup Replacement markup.
	 * @param array<string, mixed> $to     Slots of the new section (slots()).
	 * @param array<string, mixed> $target Target for rejections.
	 * @param string[]             $keep   Path IDs of blocks an edit changed, see carry().
	 * @return string|\WP_Error
	 */
	private static function carry_entries( array $from, string $markup, array $to, array $target, array $keep = array() ) {
		$want = count( $from['entries'] );
		$have = count( $to['entries'] );
		for ( $left = $want - $have; $left > 0; $left -= 20 ) {
			$markup = Block_Edit::structure( $markup, (string) end( $to['paths'] ), array( 'repeat' => min( 20, $left ) ), $target );
			if ( is_wp_error( $markup ) ) {
				return $markup;
			}
		}
		for ( $at = $have - 1; $at >= $want; $at-- ) {
			$markup = Block_Edit::structure( $markup, $to['paths'][ $at ], array( 'remove' => true ), $target );
			if ( is_wp_error( $markup ) ) {
				return $markup;
			}
		}
		$to      = self::slots( parse_blocks( $markup ) );
		$changes = array();
		$remove  = array();
		self::pair( $from['head'], $to['head'], -1, $changes, $remove );
		foreach ( $to['entries'] as $at => $entry ) {
			self::pair( $from['entries'][ $at ] ?? array(), $entry, $at, $changes, $remove );
		}
		// A copy of an entry repeats the icon of the pattern; it takes a spare icon, so no icon stands twice
		// (leitvia/repeated-icons) until the agent sets the right ones.
		$used = array();
		foreach ( array_merge( $to['head'], ...$to['entries'] ) as $slot ) {
			if ( 'icon' !== $slot['role'] ) {
				continue;
			}
			$icon = (string) ( $changes[ $slot['path'] ]['attributes']['icon'] ?? $slot['icon'] );
			if ( isset( $used[ $icon ] ) && ! isset( $changes[ $slot['path'] ] ) ) {
				$spare                    = array_values( array_diff( self::SPARE_ICONS, array_keys( $used ) ) );
				$icon                     = $spare[0] ?? $icon;
				$changes[ $slot['path'] ] = array( 'attributes' => array( 'icon' => $icon ) );
			}
			$used[ $icon ] = true;
		}
		$kept    = static fn( string $path ): bool => (bool) array_filter( $keep, static fn( string $edited ): bool => $edited === $path || str_starts_with( $edited, $path . '.' ) );
		$changes = array_diff_key( $changes, array_flip( $keep ) );
		$remove  = array_values( array_filter( $remove, static fn( string $path ): bool => ! $kept( $path ) ) );
		foreach ( $changes as $path => $change ) {
			$markup = Block_Edit::apply( $markup, $path, $change, $target );
			if ( is_wp_error( $markup ) ) {
				return $markup;
			}
		}
		// From the last block to the first, so a removal never moves a path still to come. A group whose blocks all go
		// (a key figure the old section had none of) goes as a whole.
		$remove = self::whole_groups( parse_blocks( $markup ), array_unique( $remove ) );
		usort( $remove, static fn( string $a, string $b ): int => version_compare( str_replace( 'p:', '', $b ), str_replace( 'p:', '', $a ) ) );
		foreach ( $remove as $path ) {
			$markup = Block_Edit::structure( $markup, $path, array( 'remove' => true ), $target );
			if ( is_wp_error( $markup ) ) {
				return $markup;
			}
		}
		return $markup;
	}

	/**
	 * Paths to remove, where every block of a parent goes replaced by the parent, up to the blocks of the section.
	 *
	 * @param array<mixed> $blocks Parsed blocks of the section.
	 * @param string[]     $remove Path IDs.
	 * @return string[]
	 */
	private static function whole_groups( array $blocks, array $remove ): array {
		$blocks = Block_Ids::blocks( $blocks );
		do {
			$changed = false;
			$parents = array();
			foreach ( $remove as $path ) {
				$parent = substr( $path, 0, (int) strrpos( $path, '.' ) );
				if ( str_contains( $parent, '.' ) ) {
					$parents[ $parent ][] = $path;
				}
			}
			foreach ( $parents as $parent => $paths ) {
				$found = Outline::find( $blocks, $parent );
				if ( $found && count( Block_Ids::blocks( (array) $found[0]['innerBlocks'] ) ) === count( $paths ) ) {
					$remove   = array_values( array_diff( $remove, $paths ) );
					$remove[] = $parent;
					$changed  = true;
				}
			}
		} while ( $changed );
		return $remove;
	}

	/**
	 * Path IDs of the blocks the edits of replace-pattern change (text, link, icon and other attributes), not those
	 * they remove, repeat, insert or move.
	 *
	 * @param array<mixed> $edits Edits.
	 * @return list<string>
	 */
	private static function edited( array $edits ): array {
		$paths = array();
		foreach ( $edits as $edit ) {
			if ( ! array_intersect_key( (array) $edit, array_flip( array( 'remove', 'repeat', 'insert', 'move', 'replace', 'wrap', 'unwrap' ) ) ) ) {
				$paths[] = (string) ( $edit['block'] ?? '' );
			}
		}
		return $paths;
	}

	/**
	 * Changes and removals for the slots of one part of the new section (head with index -1, or entry $at) from the
	 * slots of the same part of the old one, see carry_entries().
	 *
	 * @param list<array<string, mixed>> $old     Old slots.
	 * @param list<array<string, mixed>> $slots   New slots.
	 * @param int                        $at      Index of the entry, -1 for the head.
	 * @param array<mixed>               $changes Changes by path, filled.
	 * @param string[]                   $remove  Paths to remove, filled.
	 */
	private static function pair( array $old, array $slots, int $at, array &$changes, array &$remove ): void {
		$roles  = array_count_values( array_column( $old, 'role' ) );
		$label  = static fn( string $text ): bool => (bool) preg_match( '/^\D{0,24}\d{1,3}\.?$/u', $text );
		$counts = false;
		foreach ( $slots as $slot ) {
			if ( $at >= 0 && 'h' === $slot['role'][0] && ! isset( $roles[ $slot['role'] ] ) ) {
				foreach ( $old as $i => $item ) {
					if ( 'eyebrow' === $item['role'] && ! $label( $item['text'] ) ) {
						$old[ $i ]['role'] = $slot['role'];
						$counts            = true;
						break;
					}
				}
				break;
			}
		}
		$queue = array();
		foreach ( $old as $item ) {
			$queue[ $item['role'] ][] = $item;
		}
		foreach ( $slots as $slot ) {
			$item = isset( $queue[ $slot['role'] ] ) ? array_shift( $queue[ $slot['role'] ] ) : null;
			if ( 'icon' === $slot['role'] ) {
				if ( $item && '' !== $item['icon'] ) {
					$changes[ $slot['path'] ] = array( 'attributes' => array( 'icon' => $item['icon'] ) );
				}
				continue;
			}
			if ( $item && '' !== $item['text'] ) {
				$changes[ $slot['path'] ] = self::moved( $item, $slot['name'] );
				continue;
			}
			if ( $at >= 0 && 'eyebrow' === $slot['role'] && ( $counts || ! $item ) && preg_match( '/\d+/', $slot['text'] ) ) {
				$changes[ $slot['path'] ] = array( 'text' => (string) preg_replace( '/\d+/', (string) ( $at + 1 ), $slot['text'], 1 ) );
				continue;
			}
			$remove[] = (string) ( $slot['mark'] || $slot['only'] ? $slot['parent'] : $slot['path'] );
		}
		foreach ( $queue as $items ) {
			self::lost( $items );
		}
	}

	/**
	 * Text, link and icon slots of a section: those of the head, those of each entry, and the path of each entry. An
	 * entry is a group without groups inside that stands beside at least one more such group.
	 *
	 * @param array<mixed> $blocks Parsed blocks, the section.
	 * @return array<string, mixed> head, entries (a list of slots each) and paths.
	 */
	private static function slots( array $blocks ): array {
		$found = array(
			'head'    => array(),
			'entries' => array(),
			'paths'   => array(),
		);
		self::walk( $blocks, 'p:', -1, false, $found );
		return $found;
	}

	/**
	 * Collects the slots of blocks, see slots().
	 *
	 * @param array<mixed>         $blocks Parsed blocks of one parent.
	 * @param string               $path   Path prefix.
	 * @param int                  $entry  Index of the entry they belong to, -1 for the head.
	 * @param bool                 $mark   Whether they are the blocks of a section mark (a group of icon and eyebrow).
	 * @param array<string, mixed> $found  Slots so far.
	 */
	private static function walk( array $blocks, string $path, int $entry, bool $mark, array &$found ): void {
		$blocks = array_values( array_filter( $blocks, static fn( array $block ): bool => null !== $block['blockName'] || '' !== trim( (string) $block['innerHTML'] ) ) );
		$leaf   = static fn( array $block ): bool => 'core/group' === $block['blockName'] && ! str_contains( serialize_blocks( (array) $block['innerBlocks'] ), '<!-- wp:group' );
		$tiles  = $entry < 0 && count( array_filter( $blocks, $leaf ) ) > 1;
		$parent = rtrim( $path, '.' );
		foreach ( $blocks as $index => $block ) {
			$here = $path . $index;
			$name = (string) $block['blockName'];
			if ( $tiles && $leaf( $block ) ) {
				$found['paths'][]   = $here;
				$found['entries'][] = array();
				self::walk( (array) $block['innerBlocks'], $here . '.', count( $found['entries'] ) - 1, false, $found );
				continue;
			}
			$slot = null;
			if ( 'leitvia/icon' === $name ) {
				$slot = array(
					'role' => 'icon',
					'text' => '',
					'url'  => '',
					'link' => '',
					'icon' => (string) ( $block['attrs']['icon'] ?? '' ),
				);
			} elseif ( isset( Block_Edit::TEXT_BLOCKS[ $name ] ) ) {
				$own   = self::text_link( $block );
				$class = (string) ( $block['attrs']['className'] ?? '' );
				$role  = match ( true ) {
					'core/heading' === $name => 'h' . (int) ( $block['attrs']['level'] ?? 2 ),
					'core/paragraph' !== $name => $name,
					(bool) preg_match( '/(^|\s)is-style-eyebrow(\s|$)/', $class ) => 'eyebrow',
					(bool) preg_match( '/^\d{1,3}[.)]?$/', $own['text'] ) => 'number',
					'' !== $own['link'] && $own['link'] === $own['text'] => 'link',
					default => 'text',
				};
				$slot = array(
					'role' => $role,
					'icon' => '',
				) + $own;
			}
			if ( $slot ) {
				$slot += array(
					'name'   => $name,
					'path'   => $here,
					'parent' => $parent,
					'mark'   => $mark,
					'only'   => 1 === count( $blocks ) && str_contains( $parent, '.' ),
				);
				if ( $entry < 0 ) {
					$found['head'][] = $slot;
				} else {
					$found['entries'][ $entry ][] = $slot;
				}
			}
			$inner = (array) $block['innerBlocks'];
			$names = array_column( array_filter( $inner, static fn( array $b ): bool => null !== $b['blockName'] ), 'blockName' );
			$is    = 'core/group' === $name && $entry < 0 && $names && ! array_diff( $names, array( 'leitvia/icon', 'core/paragraph' ) ) && in_array( 'leitvia/icon', $names, true ) && str_contains( serialize_blocks( $inner ), 'is-style-eyebrow' );
			self::walk( $inner, $here . '.', $entry, $is, $found );
		}
	}

	/**
	 * Rejection when a post cannot get this parent: its type has no hierarchy, the parent is no post of the same type
	 * agents can read, or it is the post itself or one of its descendants; null when it can. 0 is always fine.
	 *
	 * @param int $post  Post ID.
	 * @param int $above ID of the new parent, 0 for the top level.
	 */
	private static function invalid_parent( int $post, int $above ): ?\WP_Error {
		$type   = (string) get_post_type( $post );
		$target = array( 'post' => $post );
		if ( '' !== $type && ! is_post_type_hierarchical( $type ) ) {
			return Block_Edit::invalid( 'parent', __( 'Only pages and other hierarchical types have a parent.', 'leitvia-studio' ), $target );
		}
		if ( ! $above ) {
			return null;
		}
		if ( get_post_type( $above ) !== $type || ! Scope::readable( $above ) ) {
			return Block_Edit::invalid( 'parent', __( 'The parent must be a post of the same type that agents can read. Take its ID from leitvia/list-content.', 'leitvia-studio' ), $target + array( 'parent' => $above ), 'leitvia/list-content' );
		}
		if ( $above === $post || in_array( $post, array_map( 'intval', get_post_ancestors( $above ) ), true ) ) {
			return Block_Edit::invalid( 'parent', __( 'A page cannot go below itself or one of its subpages. Move the subpage first.', 'leitvia-studio' ), $target + array( 'parent' => $above ) );
		}
		return null;
	}

	/**
	 * Operation of update-term: name, slug, parent and description of a term of POST_TAXONOMIES or of a taxonomy of the
	 * content model in scope; without term and with create a new term (target term 0 with its taxonomy). A create whose
	 * slug exists under the same parent changes that term instead, so a repeat is unchanged; under another parent it is
	 * refused. A description with an h1 is refused, the archive title is the h1 of its page.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_update_term( array $input ) {
		$id     = (int) ( $input['term'] ?? 0 );
		$create = ! $id && ! empty( $input['create'] );
		$out    = static fn( array $target ): \WP_Error => Rejection::make( 'leitvia_out_of_scope', __( 'Agents may not change this term. Categories, tags and taxonomies of the content model are open to them.', 'leitvia-studio' ), 403, 'scope', $target, 'leitvia/list-content', 'never' );
		if ( $create ) {
			$taxonomy = (string) ( $input['taxonomy'] ?? '' );
			$target   = array(
				'term'     => 0,
				'taxonomy' => $taxonomy,
			);
		} else {
			$target   = array( 'term' => $id );
			$term     = get_term( $id );
			$taxonomy = $term instanceof \WP_Term ? $term->taxonomy : '';
			if ( ! $id ) {
				return Block_Edit::invalid( 'term', __( 'Name the term to change, or send create with taxonomy and name for a new term.', 'leitvia-studio' ), $target, 'leitvia/list-content' );
			}
			if ( ! Scope::term_readable( $id ) ) {
				return $out( $target );
			}
		}
		if ( in_array( $taxonomy, Scope::TAXONOMIES, true ) ) {
			return Block_Edit::invalid( 'term', __( 'Product categories and tags change with leitvia/update-product-category.', 'leitvia-studio' ), $target, 'leitvia/update-product-category' );
		}
		if ( ! in_array( $taxonomy, Scope::taxonomies(), true ) ) {
			return $out( $target );
		}
		$fields = array_filter( array_intersect_key( $input, array_flip( array( 'name', 'slug', 'description' ) ) ), 'is_string' );
		$name   = trim( (string) preg_replace( '/\s+/u', ' ', (string) ( $fields['name'] ?? '' ) ) );
		if ( isset( $fields['slug'] ) || $create ) {
			$fields['slug'] = sanitize_title( (string) ( $fields['slug'] ?? $name ) );
			// A create without a name fails on the name below.
			if ( '' === $fields['slug'] && ! ( $create && '' === $name ) ) {
				return Block_Edit::invalid( 'slug', __( 'The slug needs letters or digits.', 'leitvia-studio' ), $target );
			}
		}
		if ( isset( $fields['name'] ) || $create ) {
			// As core stores it (& as &amp;), so a repeat compares equal and writes nothing.
			$fields['name'] = '' === $name ? '' : wp_unslash( (string) sanitize_term_field( 'name', wp_slash( $name ), 0, $taxonomy, 'db' ) );
			if ( '' === $fields['name'] ) {
				return Block_Edit::invalid( 'name', __( 'A term needs a name.', 'leitvia-studio' ), $target );
			}
		}
		if ( array_key_exists( 'parent', $input ) || $create ) {
			$parent = self::term_parent( $input['parent'] ?? 0, $taxonomy, $id, $target, (string) ( $input['package'] ?? '' ) );
			if ( is_wp_error( $parent ) ) {
				return $parent;
			}
			// A parent that a create of the same open package makes gets its ID when the package is applied.
			if ( is_string( $parent ) ) {
				$target['parent_term'] = $parent;
				$parent                = 0;
			}
			$fields['parent'] = $parent;
		}
		if ( ! $fields ) {
			return Block_Edit::invalid( 'change', __( 'Name what to change: name, slug, parent or description.', 'leitvia-studio' ), $target );
		}
		if ( preg_match( '/<h1[\s>]/i', (string) ( $fields['description'] ?? '' ) ) ) {
			return Block_Edit::invalid( 'description', __( 'The archive title is the h1 of the page: start the headings of the description at h2.', 'leitvia-studio' ), $target );
		}
		$base  = null;
		$taken = isset( $fields['slug'] ) ? get_term_by( 'slug', $fields['slug'], $taxonomy ) : false;
		if ( $taken instanceof \WP_Term && $taken->term_id !== $id ) {
			if ( ! $create || isset( $target['parent_term'] ) || (int) $taken->parent !== $fields['parent'] ) {
				return Block_Edit::invalid(
					'slug',
					/* translators: %d: term ID */
					sprintf( __( 'Term %d of this taxonomy has this slug already. Change that term with term, or choose another slug.', 'leitvia-studio' ), $taken->term_id ),
					$target + array( 'existing' => $taken->term_id ),
					'leitvia/list-content'
				);
			}
			// The term is there under this parent: the create changes what differs, a repeat writes nothing.
			$target = array( 'term' => $taken->term_id );
			$base   = Hashes::term( $taken->term_id );
		}
		return array(
			'area'   => 'content',
			'target' => $target,
			'record' => true,
			'change' => static function ( array $state ) use ( $fields ): array {
				$state['term'] = $fields + (array) $state['term'];
				return $state;
			},
		) + ( null === $base ? array() : array( 'base_hash' => $base ) );
	}

	/**
	 * The parent of a term by ID or slug in the same taxonomy, 0 for none; refused in a taxonomy without hierarchy,
	 * for a term of another taxonomy and below the term itself or one of its subterms. A slug no term has yet, which a
	 * create of the open package with this key makes, comes back as that slug.
	 *
	 * @param mixed                $value    ID, slug, 0 or "".
	 * @param string               $taxonomy Taxonomy of the term.
	 * @param int                  $id       Term ID, 0 for a new term.
	 * @param array<string, mixed> $target   Target for the rejection.
	 * @param string               $package  Package key of the call, '' for none.
	 * @return int|string|\WP_Error
	 */
	private static function term_parent( $value, string $taxonomy, int $id, array $target, string $package = '' ) {
		if ( in_array( $value, array( 0, '', '0' ), true ) ) {
			return 0;
		}
		$parent = is_int( $value ) ? get_term( $value, $taxonomy ) : get_term_by( 'slug', sanitize_title( (string) $value ), $taxonomy );
		if ( ! $parent instanceof \WP_Term && is_string( $value ) && ctype_digit( $value ) ) {
			$parent = get_term( (int) $value, $taxonomy );
		}
		$open = ! $parent instanceof \WP_Term && is_string( $value ) && '' !== $package && is_taxonomy_hierarchical( $taxonomy ) ? Packages::find( $package ) : 0;
		if ( $open && Packages::waiting_term( Packages::operations( $open ), $taxonomy, sanitize_title( $value ) ) ) {
			return sanitize_title( $value );
		}
		if ( ! is_taxonomy_hierarchical( $taxonomy ) || ! $parent instanceof \WP_Term ) {
			return Block_Edit::invalid( 'parent', __( 'The parent must be another category of the same kind, or 0. Tags have no parent.', 'leitvia-studio' ), $target + array( 'parent' => $value ), 'leitvia/list-content' );
		}
		if ( $id && ( $parent->term_id === $id || in_array( $id, array_map( 'intval', get_ancestors( $parent->term_id, $taxonomy, 'taxonomy' ) ), true ) ) ) {
			return Block_Edit::invalid( 'parent', __( 'A term cannot go below itself or one of its subterms. Move the subterm first.', 'leitvia-studio' ), $target + array( 'parent' => $parent->term_id ) );
		}
		return (int) $parent->term_id;
	}

	/**
	 * Operation of trash-content: the post with the status trash, which the pipeline writes through wp_trash_post()
	 * and a rollback through wp_untrash_post() (target remove). Refused while a setting points to the page, while it
	 * has subpages whose addresses would break, and on a site without trash, where core would delete the post at once.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_trash_content( array $input ) {
		$post   = (int) ( $input['post'] ?? 0 );
		$target = array( 'post' => $post );
		$type   = (string) get_post_type( $post );
		if ( ! $post || 'attachment' === $type || ! is_post_type_viewable( $type ) || ! Scope::readable( $post ) ) {
			return Rejection::make( 'leitvia_not_found', __( 'There is no post, page or entry with this ID that agents can read. Take the ID from leitvia/list-content; files go with leitvia/delete-media.', 'leitvia-studio' ), 404, 'post', $target, 'leitvia/list-content' );
		}
		if ( ! EMPTY_TRASH_DAYS ) {
			return Block_Edit::invalid( 'trash', __( 'This site keeps no trash, so WordPress would delete the post for good. A person can delete it in the admin.', 'leitvia-studio' ), $target );
		}
		$settings = array(
			'page_on_front'              => 'leitvia/set-front-page',
			'page_for_posts'             => 'leitvia/set-posts-page',
			'wp_page_for_privacy_policy' => 'leitvia/set-privacy-page',
		);
		foreach ( $settings as $option => $next ) {
			if ( (int) get_option( $option ) === $post ) {
				/* translators: 1: option name, 2: ability name */
				return Block_Edit::invalid( 'setting', sprintf( __( 'The site uses this page in its settings (%1$s). Point the setting to another page with %2$s first.', 'leitvia-studio' ), $option, $next ), $target + array( 'option' => $option ), $next );
			}
		}
		$children = get_posts(
			array(
				'post_type'      => $type,
				'post_parent'    => $post,
				'post_status'    => self::USE_STATUSES,
				'fields'         => 'ids',
				'posts_per_page' => 20,
				'no_found_rows'  => true,
			)
		);
		if ( $children ) {
			return Block_Edit::invalid(
				'children',
				/* translators: %s: list of post IDs */
				sprintf( __( 'The page has subpages, whose addresses would break in the trash: %s. Move them with parent of leitvia/update-content, or trash them first.', 'leitvia-studio' ), implode( ', ', array_map( 'intval', $children ) ) ),
				$target + array( 'children' => array_map( 'intval', $children ) ),
				'leitvia/update-content'
			);
		}
		$links = self::linked( $post );
		return array(
			'area'   => 'content',
			'target' => $target + array( 'remove' => 'trash' ),
			'record' => true,
			/* translators: %s: list of places such as 12 (Page, Published) */
			'notice' => $links ? sprintf( __( 'These posts link to it, and their links lead nowhere once it is in the trash: %s. Change them with leitvia/update-content.', 'leitvia-studio' ), self::places( $links ) ) : '',
			'report' => static fn(): array => array( 'links' => $links ),
			'change' => static fn( array $state ): array => array( 'post_status' => 'trash' ) + $state,
		);
	}

	/**
	 * Operation of delete-media: the attachment with the status trash as the mark, which the pipeline writes as a
	 * forced deletion with its files (target remove). Refused while published content or the site uses the file,
	 * unless force.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_delete_media( array $input ) {
		$id     = (int) ( $input['id'] ?? 0 );
		$target = array( 'post' => $id );
		if ( ! $id || 'attachment' !== get_post_type( $id ) || ! Scope::readable( $id ) ) {
			return Rejection::make( 'leitvia_not_found', __( 'There is no file with this ID in the media library. List the media for the current IDs.', 'leitvia-studio' ), 404, 'id', $target, 'leitvia/list-media' );
		}
		$usage = self::media_usage( $id );
		$shown = array_filter( $usage, static fn( array $place ): bool => $place['public'] );
		if ( $shown && empty( $input['force'] ) ) {
			return Rejection::make(
				'leitvia_media_in_use',
				/* translators: %s: list of places such as 12 (Page, Published) or site_logo */
				sprintf( __( 'Published content or the site still uses this file: %s. Replace it there with leitvia/update-block first, or send force to delete it anyway; those places then show no image.', 'leitvia-studio' ), self::places( $shown ) ),
				409,
				'in_use',
				$target,
				'leitvia/update-block',
				'never',
				array( 'usage' => $usage )
			);
		}
		return array(
			'area'   => 'content',
			'target' => $target + array( 'remove' => 'delete' ),
			/* translators: %s: list of places such as 12 (Page, Draft) */
			'notice' => $usage ? sprintf( __( 'These places still use the file and show no image once it is deleted: %s.', 'leitvia-studio' ), self::places( $usage ) ) : '',
			'report' => static fn(): array => array( 'usage' => $usage ),
			'change' => static fn( array $state ): array => array( 'post_status' => 'trash' ) + $state,
		);
	}

	/**
	 * Posts whose content links to the post: links to its address and, in navigation menus, links by its ID.
	 *
	 * @param int $post Post ID.
	 * @return list<array<string, mixed>>
	 */
	private static function linked( int $post ): array {
		$url    = (string) get_permalink( $post );
		$needle = untrailingslashit( wp_make_link_relative( $url ) );
		$found  = array();
		foreach ( self::containing( array_filter( array( $needle, '"id":' . $post ) ), $post, array( 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_block' ) ) as $other ) {
			$links = 'wp_navigation' === $other->post_type && preg_match( '/"id":' . $post . '\b/', $other->post_content );
			$tags  = new \WP_HTML_Tag_Processor( $other->post_content );
			// A menu in a header or footer keeps its addresses in the block comments.
			$hrefs = preg_match_all( '/"url":"([^"]+)"/', $other->post_content, $urls ) ? array_map( 'stripslashes', $urls[1] ) : array();
			while ( $tags->next_tag( array( 'tag_name' => 'a' ) ) ) {
				$hrefs[] = $tags->get_attribute( 'href' );
			}
			foreach ( $links ? array() : $hrefs as $href ) {
				$links = $links || ( is_string( $href ) && self::internal( trim( $href ) ) && self::normal( trim( $href ) ) === self::normal( $url ) );
			}
			if ( $links ) {
				$found[] = self::place( $other );
			}
		}
		return $found;
	}

	/**
	 * Places that use an attachment: content with a block of it (wp-image-<ID>, "id" or "mediaId") or a link to one of
	 * its files, posts with it as featured image, and the site logo and icon. public says whether visitors see it.
	 * ponytail: file names with the size suffix or -scaled only; edited copies (-e<time>) and WooCommerce galleries
	 * are not searched.
	 *
	 * @param int $id Attachment ID.
	 * @return list<array<string, mixed>>
	 */
	private static function media_usage( int $id ): array {
		$file    = (string) get_post_meta( $id, '_wp_attached_file', true );
		$stem    = '' !== $file ? (string) preg_replace( '/\.[^.\/]+$/', '', $file ) : '';
		$pattern = '/wp-image-' . $id . '\b|"(?:id|mediaId)":' . $id . '\b' . ( '' !== $stem ? '|' . preg_quote( $stem, '/' ) . '(?:-\d+x\d+|-scaled)?\.' : '' ) . '/';
		$usage   = array();
		foreach ( self::containing( array_filter( array( 'wp-image-' . $id, '"id":' . $id, '"mediaId":' . $id, $stem ) ), $id ) as $post ) {
			if ( preg_match( $pattern, $post->post_content ) ) {
				$usage[] = self::place( $post ) + array( 'where' => 'content' );
			}
		}
		$featured = get_posts(
			array(
				'post_type'      => array_values( array_diff( Scope::post_types(), array( 'attachment' ) ) ),
				'post_status'    => self::USE_STATUSES,
				'posts_per_page' => self::MAX_USAGE,
				'no_found_rows'  => true,
				'meta_key'       => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup before a deletion.
				'meta_value'     => (string) $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- See above.
			)
		);
		foreach ( $featured as $post ) {
			$usage[] = self::place( $post ) + array( 'where' => 'featured_image' );
		}
		foreach ( array( 'site_logo', 'site_icon' ) as $option ) {
			if ( (int) get_option( $option ) === $id ) {
				$usage[] = array(
					'option' => $option,
					'where'  => 'setting',
					'public' => true,
				);
			}
		}
		return $usage;
	}

	/**
	 * Posts in scope but the given one, in a status of USE_STATUSES, whose content holds one of the strings; at most
	 * MAX_USAGE. Callers check each hit, LIKE only narrows the search.
	 *
	 * @param string[] $needles Strings to search for.
	 * @param int      $skip    Post ID to leave out.
	 * @param string[] $also    More post types to search.
	 * @return list<\WP_Post>
	 */
	private static function containing( array $needles, int $skip, array $also = array() ): array {
		global $wpdb;
		$types = array_values( array_unique( array_merge( array_diff( Scope::post_types(), array( 'attachment', 'leitvia_tokens', 'wp_global_styles' ) ), $also ) ) );
		if ( ! $needles || ! $types ) {
			return array();
		}
		$likes = array_map( static fn( string $needle ): string => '%' . $wpdb->esc_like( $needle ) . '%', array_values( $needles ) );
		$ids   = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One search before a removal, posts are read through get_post().
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE ID <> %d AND post_status IN (" . implode( ',', array_fill( 0, count( self::USE_STATUSES ), '%s' ) ) . ') AND post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND (' . implode( ' OR ', array_fill( 0, count( $likes ), 'post_content LIKE %s' ) ) . ') ORDER BY ID ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built per status, type and string.
				array_merge( array( $skip ), self::USE_STATUSES, $types, $likes, array( self::MAX_USAGE ) )
			)
		);
		return array_values( array_filter( array_map( static fn( $post ) => get_post( (int) $post ), $ids ), static fn( $post ): bool => $post instanceof \WP_Post && ( '' === $post->post_password || current_user_can( 'edit_post', $post->ID ) ) ) );
	}

	/**
	 * A post as place of use: ID, type, title, status and whether visitors see it.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private static function place( \WP_Post $post ): array {
		return array(
			'post'      => $post->ID,
			'post_type' => $post->post_type,
			'title'     => html_entity_decode( $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'status'    => $post->post_status,
			'public'    => in_array( $post->post_status, self::PUBLIC_STATUSES, true ),
		);
	}

	/**
	 * Places as text for a message, such as 12 (Page, Published), site_logo.
	 *
	 * @param array<array<string, mixed>> $places Places from place() or media_usage().
	 */
	private static function places( array $places ): string {
		return implode(
			', ',
			// Names of type and status in the language of the site, as the admin shows them.
			array_map( static fn( array $place ): string => isset( $place['option'] ) ? (string) $place['option'] : $place['post'] . ' (' . ( get_post_type_object( (string) $place['post_type'] )->labels->singular_name ?? $place['post_type'] ) . ', ' . ( get_post_status_object( (string) $place['status'] )->label ?? $place['status'] ) . ')', $places )
		);
	}

	/**
	 * Whether a link points to this site: a root-relative path or the host of home_url(). Nothing is requested.
	 *
	 * @param string $url Link.
	 */
	public static function internal( string $url ): bool {
		if ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ) {
			return true;
		}
		$parts = wp_parse_url( $url );
		return is_array( $parts ) && in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true )
			&& strtolower( (string) ( $parts['host'] ?? '' ) ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Path and query of an internal link without trailing slash, to compare links however they are written.
	 *
	 * @param string $url Internal link.
	 */
	private static function normal( string $url ): string {
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		return untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ) . ( '' !== $query ? '?' . $query : '' );
	}

	/**
	 * Current address of an internal link: '' when it leads to a post or is no post link (home, files, archives, admin),
	 * the permalink of the published post that had its last path segment as old slug (what core's
	 * wp_old_slug_redirect() follows), null when nothing resolves it.
	 *
	 * @param string $href Internal link.
	 */
	public static function resolve( string $href ): ?string {
		// The link on the address of home, port included, so url_to_postid() can strip home from it.
		$home     = (array) wp_parse_url( home_url() );
		$query    = (string) wp_parse_url( $href, PHP_URL_QUERY );
		$absolute = ( $home['scheme'] ?? 'http' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . wp_parse_url( $href, PHP_URL_PATH ) . ( '' !== $query ? '?' . $query : '' );
		$path     = trim( (string) wp_parse_url( $absolute, PHP_URL_PATH ), '/' );
		$home_dir = trim( (string) ( $home['path'] ?? '' ), '/' );
		$below    = ltrim( substr( $path, strlen( $home_dir ) ), '/' );
		// A path of a link plugin the import kept absolute (keep_absolute) leads to its redirect, never to a post.
		if ( $path === $home_dir || str_contains( wp_basename( $path ), '.' ) || str_starts_with( $below . '/', 'wp-admin/' ) || Import::kept_path( $below ) || url_to_postid( $absolute ) || self::posts_page( $below ) || self::archive( $below ) ) {
			return '';
		}
		$ids = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'meta_key'       => '_wp_old_slug', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The lookup core's wp_old_slug_redirect() makes too.
				'meta_value'     => sanitize_title( wp_basename( $path ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- See above.
			)
		);
		return $ids ? (string) get_permalink( (int) $ids[0] ) : null;
	}

	/**
	 * Whether a path below home is the posts page (page_for_posts) or one of its further pages. url_to_postid() gives 0
	 * for it, since its query is the blog and no single page, and its rewrite rule is the one of any page. With Polylang
	 * the posts page of each language counts, with or without the language in the path.
	 *
	 * @param string $path Path below home, without slashes around it.
	 */
	private static function posts_page( string $path ): bool {
		$page = (int) get_option( 'page_for_posts' );
		if ( ! $page ) {
			return false;
		}
		$path  = (string) preg_replace( '#/page/\d+$#', '', $path );
		$pages = function_exists( 'pll_get_post_translations' ) ? (array) pll_get_post_translations( $page ) : array();
		foreach ( array( '' => $page ) + $pages as $language => $id ) {
			$uri = (string) get_page_uri( (int) $id );
			if ( '' !== $uri && in_array( $path, array( $uri, $language . '/' . $uri ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the first rewrite rule that matches a path below home asks for no single post (a term, archive, feed,
	 * author or date), as url_to_postid() matches it; such a link leads somewhere without a post behind it.
	 *
	 * @param string $path Path below home, without slashes around it.
	 */
	private static function archive( string $path ): bool {
		global $wp_rewrite;
		$single = array( 'p', 'page_id', 'name', 'pagename', 'attachment', 'attachment_id', 'subpost', 'subpost_id' );
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			$single[] = is_string( $type->query_var ) ? $type->query_var : '';
		}
		foreach ( (array) $wp_rewrite->wp_rewrite_rules() as $match => $query ) {
			if ( preg_match( "#^{$match}#", $path, $matches ) ) {
				parse_str( \WP_MatchesMapRegex::apply( (string) preg_replace( '!^.+\?!', '', $query ), $matches ), $vars );
				return ! array_intersect_key( $vars, array_flip( array_filter( $single ) ) );
			}
		}
		return false;
	}
}
