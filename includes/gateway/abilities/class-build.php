<?php
/**
 * Build abilities: pages from patterns, block changes, patterns and media.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway\Abilities;

use LeitviaStudio\Gateway\Abilities;
use LeitviaStudio\Gateway\Autonomy;
use LeitviaStudio\Gateway\Block_Edit;
use LeitviaStudio\Gateway\Composition;
use LeitviaStudio\Gateway\Content_Checks;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Gateway\Rejection;
use LeitviaStudio\Gateway\Scope;
use LeitviaStudio\Lab\Foreign_Patterns;
use LeitviaStudio\Lab\Status;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities leitvia/compose-page, leitvia/update-block, leitvia/create-pattern, leitvia/vary-pattern,
 * leitvia/add-media and leitvia/crop-media. Each one describes an operation for Pipeline::run(); pattern markup comes from the pattern
 * registry or the Lab, never from files.
 */
final class Build {

	/**
	 * Largest media file in bytes.
	 */
	public const MAX_MEDIA_BYTES = 5 * MB_IN_BYTES;

	/**
	 * Largest video file in bytes by default, see max_video_bytes().
	 */
	public const MAX_VIDEO_BYTES = 50 * MB_IN_BYTES;

	/**
	 * Most edits of one pattern in one call (a section of compose-page, vary-pattern, update-template-part).
	 */
	public const MAX_EDITS = 250;

	/**
	 * Page kinds compose-page may set in _leitvia_page_kind.
	 */
	public const PAGE_KINDS = array( 'imprint', 'privacy', 'terms', 'withdrawal', 'accessibility', 'editorial', 'contact', 'authors', 'about' );

	/**
	 * Page kinds that take the template page-legal of the contract while the call names no template: legal texts with
	 * a table of contents beside the text.
	 */
	public const LEGAL_TEMPLATE_KINDS = array( 'imprint', 'privacy', 'terms', 'withdrawal' );

	/**
	 * Post types whose changes belong to the area structure.
	 */
	private const STRUCTURE_TYPES = array( 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation' );

	/**
	 * Most Lab patterns one call of set-pattern-status changes.
	 */
	public const MAX_STATUS_PATTERNS = 50;

	/**
	 * Most failed edits a rejection of edit() lists.
	 */
	private const MAX_ERRORS = 10;

	/**
	 * Keys of a block edit that Block_Edit::apply() takes.
	 */
	private const CHANGES = array( 'attributes', 'text', 'link_text', 'url', 'add_link', 'links', 'unlink', 'emphasis', 'strike', 'nowrap', 'strong', 'code', 'mark', 'replace_text', 'caption', 'anchor', 'columns', 'image', 'video', 'table', 'bind' );

	/**
	 * Registers the abilities. Runs on leitvia_studio_init.
	 */
	public static function register(): void {
		$create = array(
			'destructive' => false,
			'idempotent'  => false,
		);
		Abilities::write(
			'leitvia/compose-page',
			__( 'Compose page', 'leitvia-studio' ),
			__( 'Creates a page from patterns in the order of a page frame of the contract, or rebuilds an existing page (post) in one step. Plan it with leitvia/plan-page first; base_hash is empty for a new page and the hash of leitvia/get-page-outline for post. Each section is a pattern with edits at block IDs of its outline: texts, links, images, attributes and blocks to remove, repeat or insert. Later changes go through leitvia/update-content and leitvia/update-block.', 'leitvia-studio' ),
			'build',
			$create,
			array(
				'properties'           => array(
					'title'    => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 200,
						'description' => __( 'Title of the new page, or the new title of the page of post.', 'leitvia-studio' ),
					),
					'post'     => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'ID of an existing page (or post for the frame article) to rebuild: its content becomes the sections, its address stays unless slug is given. An entry with a page of its own (an offering, a doc) is rebuilt the same way; type and template stay.', 'leitvia-studio' ),
					),
					'frame'    => array(
						'type'        => 'string',
						'description' => __( 'Type of a page frame from pageFrames in the contract, for example home or service.', 'leitvia-studio' ),
					),
					'sections' => self::sections_schema(),
					'design'   => array(
						'type'        => 'string',
						'maxLength'   => 300,
						'description' => __( 'Why the page follows an approved design, not the composition rules, such as the design file or who approved it; the check then holds no write back for a low score. Empty clears it.', 'leitvia-studio' ),
					),
					'kind'     => array(
						'type' => 'string',
						'enum' => self::PAGE_KINDS,
					),
					'slug'     => array(
						'type'    => 'string',
						'pattern' => '^[a-z0-9-]+$',
					),
					'parent'   => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'ID of the parent page.', 'leitvia-studio' ),
					),
					'template' => array(
						'type'        => 'string',
						'description' => __( 'Page template of the contract instead of the one of the frame, for example page-docs.', 'leitvia-studio' ),
					),
					'type'     => array(
						'type'        => 'string',
						'enum'        => array( 'post', 'page' ),
						'description' => __( 'For the frame article only: page makes a guide or long read under a page address (template page-article: title, byline with author and dates, author box, and an Article in the structured data), post (the default) a post.', 'leitvia-studio' ),
					),
					'seo'      => Seo::page_schema(),
					'status'   => array(
						'type'        => 'string',
						'enum'        => array( 'draft', 'publish' ),
						'description' => __( 'draft keeps a new page unpublished, whatever the autonomy allows; the result then holds preview_url, an address the person can open without a login. Publish it later with leitvia/update-content and status publish.', 'leitvia-studio' ) . ' ' . __( 'publish works like no status: the autonomy decides.', 'leitvia-studio' ),
					),
				),
				'required'             => array( 'title', 'frame', 'sections' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_compose' ),
			details: __( 'Creates a page from patterns in the order of a page frame of the contract, or rebuilds an existing page (post). With post all its sections are replaced in one step, and the checks (one h1, structure, composition) see only the finished page, never a state in between. Plan it with leitvia/plan-page first; base_hash is empty for a new page and the hash of leitvia/get-page-outline for post. The page remembers its frame, so check-composition counts the sections the frame requires (hub, topic, audience) or recommends (service, topic). Per section texts (also quote citations and details summaries), links, images, captions, catalog attributes, an HTML anchor and the columns of a grid at block IDs of the pattern outline can change, remove and repeat take blocks from a parent or add copies, for fewer or more entries than the pattern, and insert adds a block of leitvia/list-blocks after a block, given as name with attributes, anchor and inner blocks, never as markup (text with link_text and url for a link inside it, table for the cells of a table, any number of list items as inner); table fills the head, rows and foot of a core/table or leitvia/comparison-table accessibly; a text that would drop a link is refused. Edits apply in order. Each section keeps metadata.patternName (core/block/<ID> for a Lab pattern). Unknown patterns are rejected with a pointer to leitvia/list-patterns, deprecated ones with their replacement, Lab patterns that are not approved (also through a part) and patterns of the sources site and plugin before their approval in the Lab with leitvia_pattern_not_approved. seo sets SEO title, meta description, noindex and schema type in the same step, checked as by leitvia/update-seo. kind imprint, privacy, terms or withdrawal gives the page the template page-legal (title, table of contents beside the text) unless template names another; kind privacy makes the page the privacy policy page of the site once it is published, unless another published page is that already (leitvia/set-privacy-page changes it). Later changes go through leitvia/update-content and leitvia/update-block, further sections through leitvia/insert-section.', 'leitvia-studio' )
		);
		$edit = self::edit_schema();
		unset( $edit['required'] );
		$edit['properties']['post'] = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'Post ID from leitvia/list-content.', 'leitvia-studio' ),
		);
		$edit['required']           = array( 'post', 'block' );
		Abilities::write(
			'leitvia/update-block',
			__( 'Update block', 'leitvia-studio' ),
			__( 'Changes one block found by its ID or path ID: attributes from leitvia/list-blocks, text, links, words with replace_text, table cells, image, video, caption, anchor, columns and inline formats; remove, repeat, move, insert, replace, wrap and unwrap change the blocks around it as the edits of leitvia/compose-page do. Read the post with leitvia/get-page-outline first and send its hash as base_hash. For several blocks of one post use leitvia/update-content.', 'leitvia-studio' ),
			'build',
			array(
				'destructive' => true,
				'idempotent'  => false,
			),
			$edit,
			array( self::class, 'describe_update' ),
			details: __( 'Changes one block found by its ID or path ID: attributes from the block catalog and the level of a heading, the text of a paragraph, heading, list item or button, the citation of a quote, the summary of a details block, the link of a button or of the one link in a text (link_text names the linked part, also for a text that gets its first link), words in a text with replace_text (find and with), which keeps all links and inline formatting, also where text is refused for several links, in classic blocks too, the cells of a core/table or leitvia/comparison-table with table (head, rows, foot; core/table cells keep code, strong, em and links with href), or the image of an image or cover block with alt text. video sets the video of a core/video from the media library by its ID, with poster, controls and preload none, also on the empty video of a pattern. add_link sets a new link on a passage of a text, emphasis sets a passage in italics (with font in another font role), strike strikes one through, mark sets one in another font role, text color or size, caption the caption of an image, video, audio, gallery, table or embed, anchor the HTML anchor of a block with the support anchor (unique on the page), columns the column count of a grid (group or post template with the layout grid) or of a gallery. A heading or paragraph takes fontSize with a font size of the tokens, fontFamily with a font role (body, heading, mono, ui) and textAlign (left, center, right), a group with a light ground takes backgroundColor surface, surface-alt or an extra surface of the token set (surface-extra-<name>), each as attribute. A text style as className on a paragraph or heading, such as is-style-label, removes fixed textTransform, letterSpacing, fontStyle, fontWeight and lineHeight of the block, which would win over the style; notice names them. A core/cover takes overlayColor, a ground role of the palette (accent, ink, surface, surface-alt or an extra surface), in place of a fixed overlay color; null removes it. A core/navigation takes overlayMenu (never, mobile, always), overlayBackgroundColor and overlayTextColor (color roles or extra surfaces; not with the template part navigation-overlay, whose groups take backgroundColor with textColor as a pair of roles: surface, surface-alt or an extra surface with ink, ink with surface for a dark menu, accent with on-accent), hasIcon and icon (handle, menu), and text, the word on its menu button; a navigation link or submenu takes text and url. A core/column takes width in percent, a core/button fontSize. Text takes line breaks as a new line or <br>. label changes the name for screen readers (aria-label) of a slider, announcement bar or accessibility bar. A timeline entry takes date, dateLabel and heading as attributes. Attributes that a static block keeps in its markup, such as prefix, value, suffix and label of a counter, change like any other. query of a core/query merges into its settings. tracks of a core/video replaces its text tracks: each names a WebVTT file from leitvia/add-media by id, with kind, srclang and label. A spotlight point moves with attributes x and y in percent. The effect on scroll (leitviaAnimation, leitviaMotion) changes on every block that has it, core blocks and saved markup included, since only the block comment changes. Static markup is rebuilt with the HTML API; changes it cannot rebuild safely are rejected with leitvia_static_markup. remove, repeat, move, insert (with position) and replace change the blocks around it as an edit of leitvia/compose-page does: remove takes the block out of its parent, repeat adds copies, move puts it next to a sibling, insert adds a block of leitvia/list-blocks after or before it, such as core/read-more after the last block of the card of a query loop, replace puts a new block in its place, such as leitvia/consent-embed in place of a video of another host or the block of a plugin in place of its shortcode, wrap puts the block and the blocks after it (count) unchanged into a new core/group, with a block style such as a notice box with className is-style-note or without one, with attributes of the group such as leitviaLang, and unwrap puts the blocks of a group back in its place. On the top level of older content (a paragraph, an image, a classic block, no section of a pattern) they work as well, with the top level as the parent. Read the post with leitvia/get-page-outline first and send its hash as base_hash; get-block shows the current attributes. For several text changes in one post use leitvia/update-content.', 'leitvia-studio' )
		);
		$content = array(
			'type'      => 'string',
			'minLength' => 1,
		);
		Abilities::write(
			'leitvia/create-pattern',
			__( 'Create pattern', 'leitvia-studio' ),
			__( 'Creates a pattern in the Lab as a draft with version 0.1.0 from block markup; base_hash is empty. Blocks and their attributes come from leitvia/list-blocks. The checks run on its markup, design tokens included. To build on an existing pattern use leitvia/vary-pattern.', 'leitvia-studio' ),
			'build',
			$create,
			array(
				'properties'           => array(
					'title'   => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 200,
						'description' => __( 'Title of the pattern in the Lab.', 'leitvia-studio' ),
					),
					'content' => $content + array( 'description' => __( 'Block markup of the pattern.', 'leitvia-studio' ) ),
					'synced'  => array(
						'type'        => 'boolean',
						'description' => __( 'Whether a person inserts it in the editor as a synced pattern. Abilities insert every pattern as a copy, so pattern overrides never apply there; a value that every page shows, such as opening hours, is a site setting with bindable true (leitvia/update-site-values).', 'leitvia-studio' ),
					),
				),
				'required'             => array( 'title', 'content' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_create_pattern' )
		);
		Abilities::write(
			'leitvia/set-pattern-status',
			__( 'Set pattern status', 'leitvia-studio' ),
			__( 'Withdraws the approval of Lab patterns (draft), hands drafts in for review (review) or moves unused ones to the trash (trash), 1 to 50 at once. It waits in the inbox as a change package until it is confirmed; pages keep their copies. Never approves: approval is a person\'s, in the Pattern Lab.', 'leitvia-studio' ),
			'build',
			array(
				'destructive' => true,
				'idempotent'  => true,
			),
			array(
				'properties'           => array(
					'status' => array(
						'type'        => 'string',
						'enum'        => array( 'draft', 'review', 'trash' ),
						'description' => __( 'draft for approved patterns and patterns in review, review for drafts, trash for patterns nothing uses.', 'leitvia-studio' ),
					),
					'items'  => array(
						'type'        => 'array',
						'minItems'    => 1,
						'maxItems'    => self::MAX_STATUS_PATTERNS,
						'description' => __( 'Lab patterns, each with its hash from leitvia/list-patterns.', 'leitvia-studio' ),
						'items'       => array(
							'type'                 => 'object',
							'properties'           => array(
								'pattern'   => array(
									'type'        => 'string',
									'pattern'     => '^block:[1-9]\\d*$',
									'description' => __( 'Patterns as block:<ID>.', 'leitvia-studio' ),
								),
								'base_hash' => array(
									'type'        => 'string',
									'description' => __( 'Hash of the pattern as last read.', 'leitvia-studio' ),
								),
							),
							'required'             => array( 'pattern', 'base_hash' ),
							'additionalProperties' => false,
						),
					),
				),
				'required'             => array( 'status', 'items' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_set_pattern_status' ),
			false,
			details: __( 'Changes the own status of Lab patterns (block:<ID> from leitvia/list-patterns with source lab), 1 to 50 per call, each with its hash: draft withdraws the approval of an approved pattern or one in review, review hands a draft in again, trash archives a pattern nothing uses (list-patterns with used false finds them; one in use is refused with pattern_in_use and the posts, deprecate it with a replacement in the Lab instead). Every call waits as a change package in the inbox, whatever the autonomy, until a person confirms it (where the host lets the agent decide, leitvia/apply-package applies it), and leitvia/rollback of the package brings the earlier status back. Pages keep their copies of the pattern: a draft only leaves the inserter and new use, and leitvia/audit-site names its use as leitvia/pattern-approval. Variants follow their original into the trash. Approving and deleting for good stay with a person in the Pattern Lab.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/vary-pattern',
			__( 'Vary pattern', 'leitvia-studio' ),
			__( 'Creates a variant of a Lab pattern (block:<ID>) or a theme pattern (slug) as a draft in the Lab, from new markup or from the original with edits at block IDs; base_hash is empty. Originals come from leitvia/list-patterns, block IDs for edits from leitvia/get-pattern.', 'leitvia-studio' ),
			'build',
			$create,
			array(
				'properties'           => array(
					'original' => array(
						'type'        => 'string',
						'description' => __( 'The pattern to vary: block:<ID> of a Lab pattern or the slug of a theme pattern from leitvia/list-patterns.', 'leitvia-studio' ),
					),
					'title'    => array(
						'type'      => 'string',
						'maxLength' => 200,
					),
					'content'  => $content,
					'edits'    => self::edits_schema(),
				),
				'required'             => array( 'original' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_vary_pattern' )
		);
		Abilities::write(
			'leitvia/add-media',
			__( 'Add media', 'leitvia-studio' ),
			__( 'Adds a file to the media library from a URL or as Base64 data: an image with alt text or marked as decorative, a video of this site, an audio file (MP3, M4A or WAV, up to the video limit), a WebVTT caption file or a PDF with a title. An image of another host is fetched once by the server. base_hash is empty; replace swaps the file of an attachment under the same ID. Use the ID in leitvia/compose-page and leitvia/update-block.', 'leitvia-studio' ),
			'build',
			$create,
			array(
				'properties'           => array(
					'url'          => array(
						'type'   => 'string',
						'format' => 'uri',
					),
					'data'         => array(
						'type'      => 'string',
						'maxLength' => (int) ceil( max( self::MAX_MEDIA_BYTES, self::max_video_bytes() ) / 3 ) * 4 + 4,
					),
					'filename'     => array(
						'type'      => 'string',
						'maxLength' => 200,
					),
					'title'        => array(
						'type'        => 'string',
						'maxLength'   => 200,
						'description' => __( 'Title in the media library, the file name without it. Give a PDF a title that says what the document is.', 'leitvia-studio' ),
					),
					'alt'          => array(
						'type'      => 'string',
						'maxLength' => 500,
					),
					'decorative'   => array( 'type' => 'boolean' ),
					'replace'      => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'Attachment ID of a file of the media library whose file this one replaces: ID, address, title, alt text and every place that uses it stay, the metadata and the image sizes are made anew. The new file must have the same type. The old file is gone for good, so the change always waits in a change package for a person. Send only the file with it; base_hash may stay empty.', 'leitvia-studio' ),
					),
					'poster'       => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'Video only: attachment ID of an image of the media library that shows before the video plays, a still of it. Also set it as poster of the core/video.', 'leitvia-studio' ),
					),
					'poster_file'  => array(
						'type'        => 'string',
						'maxLength'   => 200,
						'description' => __( 'Video only, instead of poster: file name of an image an earlier leitvia/add-media added under the same package key and that still waits there. Applying the package writes the image first and sets it as poster of the video, so image and video go into one package.', 'leitvia-studio' ),
					),
					'caption'      => array(
						'type'        => 'string',
						'maxLength'   => 2000,
						'description' => __( 'Video only: what the video shows, in plain text, as caption of the file in the media library. A video without speech needs this text on the page as well.', 'leitvia-studio' ),
					),
					'ai_generated' => array(
						'type'        => 'boolean',
						'description' => __( 'Image or video only: the file was made or changed with AI. Stored on the file (leitvia/list-media returns it, leitvia/set-alt-text changes it later); a site may show a short note at such images.', 'leitvia-studio' ),
					),
				),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_add_media' ),
			details: __( 'Adds an image to the media library from a URL of this site or as Base64 data up to 5 MB, with alt text or marked as decorative. It also takes a WebVTT file with captions for a video (.vtt, UTF-8, starts with WEBVTT, no alt text) and a video hosted on this site, MP4 (H.264) or WebM up to 50 MB, with poster and caption instead of alt text (poster_file names a poster image that still waits in the same package), an audio file hosted on this site, MP3, M4A or WAV up to the limit of a video, with a title and no alt text, and a PDF up to 5 MB (.pdf, with the PDF signature at its start) with a title that says what the document is, without alt text; no other document type. It needs the right to upload files. An image of another host (https, up to 5 MB) is fetched once by the server, so the content can load it from this site with leitvia/localize-media; other files of other hosts are rejected. base_hash is empty. With replace the file takes the place of the file of an attachment under the same ID and address, for a new cut of a video or a corrected PDF; a person applies that. Images already in the library are used by their ID in compose-page and update-block, a WebVTT file by its ID in tracks of update-block, a video by its ID in the field video of update-block, an audio file by its ID in the field video of a core/audio (insert one with block core/audio and video), a PDF by its URL from the result or leitvia/list-media in url or add_link of update-block.', 'leitvia-studio' )
		);
		$percent = static fn( string $description ): array => array(
			'type'        => 'number',
			'minimum'     => 0,
			'maximum'     => 100,
			'description' => $description,
		);
		Abilities::write(
			'leitvia/crop-media',
			__( 'Crop media', 'leitvia-studio' ),
			__( 'Crops an image of the media library into a new image, with a rectangle in percent of the image size; the original stays and the new image takes its alt text. Use it for images with text burned in. Only JPEG, PNG, GIF, WebP and AVIF; base_hash is empty. In a package the new image has its ID only once a person applies it (applied.post of leitvia/get-package).', 'leitvia-studio' ),
			'build',
			$create,
			array(
				'properties'           => array(
					'id'           => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'ID of the image in the media library, from leitvia/list-media.', 'leitvia-studio' ),
					),
					'x'            => $percent( __( 'Left edge of the rectangle in percent of the image width.', 'leitvia-studio' ) ),
					'y'            => $percent( __( 'Top edge of the rectangle in percent of the image height.', 'leitvia-studio' ) ),
					'width'        => $percent( __( 'Width of the rectangle in percent of the image width, above 0; x plus width is at most 100.', 'leitvia-studio' ) ),
					'height'       => $percent( __( 'Height of the rectangle in percent of the image height, above 0; y plus height is at most 100.', 'leitvia-studio' ) ),
					'title_suffix' => array(
						'type'        => 'string',
						'maxLength'   => 100,
						'description' => __( 'Addition to the title of the original, in brackets after it; without it the addition is cropped.', 'leitvia-studio' ),
					),
					'square'       => array(
						'type'        => 'boolean',
						'description' => __( 'true makes the new image square: the rectangle stays whole and centred, a transparent margin fills the shorter side, saved as PNG. For a site icon from a logo that is not square.', 'leitvia-studio' ),
					),
					'min_size'     => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'maximum'     => 2048,
						'description' => __( 'With square: the least width and height of the new image in pixels, the margin grows to it, such as 512 for a site icon; the image itself is never scaled up.', 'leitvia-studio' ),
					),
				),
				'required'             => array( 'id', 'x', 'y', 'width', 'height' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_crop_media' ),
			details: __( 'Crops an image of the media library into a new image. The rectangle is in percent of the image size; the original stays. The new image takes the alt text of the original and its title with an addition. Use it for images with text burned in: keep the part without the text band. Only JPEG, PNG, GIF, WebP and AVIF, no SVG; it needs the right to upload files. base_hash is empty. A live crop gets a change package, so leitvia/rollback deletes the new image with its files. In a package the new image has no ID before a person applies it (target.post 0); applied.post of leitvia/get-package gives it, so a further step on it goes into the next package.', 'leitvia-studio' )
		);
	}

	/**
	 * Schema of the sections of compose-page and create-content.
	 *
	 * @return array<string, mixed>
	 */
	public static function sections_schema(): array {
		return array(
			'type'        => 'array',
			'minItems'    => 1,
			'maxItems'    => 30,
			'description' => __( 'Sections of the page in order, each a pattern with optional edits at block IDs of its outline.', 'leitvia-studio' ),
			'items'       => array(
				'type'                 => 'object',
				'properties'           => array(
					'pattern' => array(
						'type'        => 'string',
						'description' => __( 'Pattern slug such as leitvia/hero-split-image, or block:<ID> for a Lab pattern.', 'leitvia-studio' ),
					),
					'edits'   => self::edits_schema(),
				),
				'required'             => array( 'pattern' ),
				'additionalProperties' => false,
			),
		);
	}

	/**
	 * Schema of the edits of a pattern at block IDs, for the sections of compose-page, vary-pattern and
	 * update-template-part. MAX_EDITS covers a section of ten cards with two dozen texts each, such as ten price cards made with repeat from one card.
	 *
	 * @return array<string, mixed>
	 */
	public static function edits_schema(): array {
		return array(
			'type'     => 'array',
			'maxItems' => self::MAX_EDITS,
			'items'    => self::edit_schema(),
		);
	}

	/**
	 * Schema of a block built from its name, for the edit insert and for its inner blocks.
	 *
	 * @param int $depth Levels of inner blocks below this one.
	 * @return array<string, mixed>
	 */
	private static function block_schema( int $depth ): array {
		$schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'block'      => array(
					'type'        => 'string',
					'pattern'     => '^[a-z0-9-]+/[a-z0-9-]+$',
					'description' => __( 'Name of a block from leitvia/list-blocks, such as core/paragraph, core/heading, core/image (image with id and alt), core/audio (video with the id of an audio file), core/buttons with core/button, core/list with core/list-item, core/table, core/code, core/group with a notice style, core/details, core/shortcode (text with the shortcode of a plugin) or leitvia/consent-embed; a block of a plugin that renders on the server, such as gravityforms/form, goes in as well, also in place of its shortcode.', 'leitvia-studio' ),
				),
				'text'       => array(
					'type'        => 'string',
					'maxLength'   => 5000,
					'description' => __( 'Plain text of a new paragraph, heading, list item, button or details summary; a line break (a new line or <br>) becomes a br, other markup stays text. In a core/code the text stays as typed, line breaks included; in a core/shortcode it is the shortcode of a plugin, such as [my_form id="3"].', 'leitvia-studio' ),
				),
				'link_text'  => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 500,
					'description' => __( 'With text and url: the part of text that becomes the link, such as the mail address in a contact line.', 'leitvia-studio' ),
				),
				'url'        => array(
					'type'        => 'string',
					'maxLength'   => 2000,
					'description' => __( 'Link of a new button, or with link_text of the link in a new paragraph, heading or list item (mailto: and tel: work too).', 'leitvia-studio' ),
				),
				'table'      => self::table_schema(),
				'caption'    => self::caption_schema(),
				'columns'    => self::columns_schema(),
				'links'      => self::links_schema(),
				'attributes' => array(
					'type'        => 'object',
					'description' => __( 'Attributes from leitvia/list-blocks, checked as in leitvia/update-block; null keeps the default of an attribute.', 'leitvia-studio' ),
				),
				'anchor'     => self::anchor_schema(),
				'emphasis'   => self::emphasis_schema(),
				'strike'     => self::strike_schema(),
				'nowrap'     => self::nowrap_schema(),
				'strong'     => self::strong_schema(),
				'code'       => self::code_schema(),
				'mark'       => self::mark_schema(),
				'image'      => self::image_schema(),
				'video'      => self::video_schema(),
				'bind'       => self::bind_schema(),
			),
			'required'             => array( 'block' ),
			'additionalProperties' => false,
		);
		if ( $depth > 0 ) {
			$schema['properties']['inner'] = array(
				'type'        => 'array',
				'minItems'    => 1,
				// A directory or an index runs to dozens of entries; one list takes them in one insert.
				'maxItems'    => 100,
				'description' => __( 'Inner blocks in order, in place of those of the catalog example.', 'leitvia-studio' ),
				'items'       => self::block_schema( $depth - 1 ),
			);
		}
		return $schema;
	}

	/**
	 * Schema of the file of a core/video or core/audio, shared by the block edits and the blocks of insert.
	 *
	 * @return array<string, mixed>
	 */
	public static function video_schema(): array {
		return array(
			'type'                 => 'object',
			'description'          => __( 'Video of a core/video from the media library: sets src, poster, controls and preload none, also on a video block that is still empty. caption and attributes with tracks or align go in the same edit. Text tracks the block has stay; send tracks when the new video has other captions. On a core/audio it sets the audio file (id only, MP3, M4A or WAV), also on a new core/audio of insert.', 'leitvia-studio' ),
			'properties'           => array(
				'id'     => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => __( 'Attachment ID of the video, from leitvia/list-media or leitvia/add-media.', 'leitvia-studio' ),
				),
				'poster' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => __( 'Attachment ID of the image that shows before the video plays. Left out, the poster the video got in leitvia/add-media.', 'leitvia-studio' ),
				),
			),
			'required'             => array( 'id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Schema of block bindings, shared by the block edits and the blocks of insert.
	 *
	 * @return array<string, mixed>
	 */
	public static function bind_schema(): array {
		return array(
			'type'                 => 'object',
			'maxProperties'        => 5,
			'description'          => __( 'Block bindings per attribute, written to metadata.bindings: {"content": {"source": …, "args": {…}}} shows a value of the source in place of the saved text, such as a field, a site setting or, with an add-on, a price; null removes the binding of that attribute. Sources and bindable attributes come from leitvia/get-content-model (bindings). The text of the same edit stays as the saved fallback.', 'leitvia-studio' ),
			'additionalProperties' => array(
				'type'                 => array( 'object', 'null' ),
				'properties'           => array(
					'source' => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 100,
						'description' => __( 'Name of a registered binding source.', 'leitvia-studio' ),
					),
					'args'   => array(
						'type'        => 'object',
						'description' => __( 'Arguments of the source, such as key.', 'leitvia-studio' ),
					),
				),
				'required'             => array( 'source' ),
				'additionalProperties' => false,
			),
		);
	}

	/**
	 * Schema of an HTML anchor, shared by the block edits, the blocks of insert and update-content.
	 *
	 * @return array<string, mixed>
	 */
	public static function anchor_schema(): array {
		return array(
			'type'        => array( 'string', 'null' ),
			'maxLength'   => 100,
			'description' => __( 'HTML anchor (id) of a block with the support anchor, unique on the page, such as contact-form for links to #contact-form; empty or null removes it.', 'leitvia-studio' ),
		);
	}

	/**
	 * Schema of the edits that change the blocks of a parent: remove, repeat, move, insert with position, replace, wrap and unwrap, for the
	 * block edits of a pattern, update-block and the blocks of update-content.
	 *
	 * @return array<string, mixed>
	 */
	public static function structure_schema(): array {
		return array(
			'remove'   => array(
				'type'        => 'boolean',
				'description' => __( 'Removes the block from its parent, for a section with fewer entries than the pattern. Later edits of the list count from the result, so work from the last block to the first.', 'leitvia-studio' ),
			),
			'repeat'   => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => 20,
				'description' => __( 'Number of copies to add right after the block, for a section with more entries than the pattern. Later edits reach the copies by the IDs they get.', 'leitvia-studio' ),
			),
			'move'     => array(
				'type'        => 'string',
				'minLength'   => 1,
				'maxLength'   => 200,
				'description' => __( 'Block ID or path ID of a block with the same parent: the block moves right after it, or before it with position before, such as a button above a heading. Later edits count from the new order.', 'leitvia-studio' ),
			),
			'position' => array(
				'type'        => 'string',
				'enum'        => array( 'after', 'before' ),
				'description' => __( 'With insert or move only: after (the default) or before the block of the edit, or of move.', 'leitvia-studio' ),
			),
			'insert'   => self::insert_schema(),
			'replace'  => array(
				'description' => __( 'A new block in place of the block, as insert and then remove, with the rules of both, such as leitvia/consent-embed with url and title in place of a video, audio file or player of another host, or a core/paragraph in place of a classic block. Works on the top level of older content as well. It takes the same block as insert.', 'leitvia-studio' ),
				'type'        => 'object',
			),
			'wrap'     => array(
				'type'                 => 'object',
				'description'          => __( 'Puts the block and the blocks after it in the same parent, unchanged, into a new core/group: with a block style such as a notice box for a heading and a list, or without one as a plain group, for example for a part in another language with attributes {"leitviaLang": "de"}. Their text, bold, code and links stay as they are. Works in a section and on the top level of running text. The group takes the place of the block and gets an ID of its own, which the notice of the answer names; the blocks keep their IDs and move one level deeper. To rewrite the text, use insert instead.', 'leitvia-studio' ),
				'properties'           => array(
					'count'      => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 200,
						'description' => __( 'Number of blocks from this one on that go into the group, 1 (the default) for the block alone.', 'leitvia-studio' ),
					),
					'className'  => array(
						'type'        => 'string',
						'pattern'     => '^is-style-[a-z0-9-]+$',
						'description' => __( 'Block style of the group: is-style-note, is-style-tip, is-style-warning or is-style-success for a notice box, or another style of core/group from leitvia/list-blocks. Left out, the group has no style.', 'leitvia-studio' ),
					),
					'attributes' => array(
						'type'        => 'object',
						'description' => __( 'Attributes of the new group, as leitvia/update-block sets them on a group, such as leitviaLang for a part in another language than the page or backgroundColor; className goes next to it.', 'leitvia-studio' ),
					),
				),
				'additionalProperties' => false,
			),
			'unwrap'   => array(
				'type'        => 'boolean',
				'description' => __( 'Replaces a core/group, such as a notice box, by its blocks, unchanged; the reverse of wrap. The blocks take the place and the ID of the group and of the blocks after it.', 'leitvia-studio' ),
			),
		);
	}

	/**
	 * Schema of insert: a block of block_schema() that also takes position, so a position sent inside insert reaches
	 * edit() and gets a rejection that says where it belongs, not a bare schema error.
	 *
	 * @return array<string, mixed>
	 */
	private static function insert_schema(): array {
		$schema                           = array( 'description' => __( 'A new block right after the block (or before it with position before, next to insert, not inside it), in the same parent; a static block starts from the example of the catalog. Later edits reach it and its inner blocks by the IDs they get. To replace a block, insert the new one first, check it, then remove the old one.', 'leitvia-studio' ) ) + self::block_schema( 2 );
		$schema['properties']['position'] = array(
			'type'        => 'string',
			'description' => __( 'Not here: position stands next to insert in the edit, such as {"block": "p:0.1", "insert": {…}, "position": "before"}.', 'leitvia-studio' ),
		);
		return $schema;
	}

	/**
	 * Schema of one block edit.
	 *
	 * @return array<string, mixed>
	 */
	private static function edit_schema(): array {
		$schema = array(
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
					'description' => __( 'Plain text of a paragraph, heading, list item or button, the citation of a quote, the summary of a details block, the text of a navigation link or submenu, the word on the menu button of a core/navigation (instead of Menu, up to 30 characters), or the shortcode of a plugin in a core/shortcode, such as [my_form id="3"]. A line break (a new line or <br>) becomes a br in a paragraph, heading, list item or button; other markup stays text.', 'leitvia-studio' ),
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
					'description' => __( 'Link of a button, of a navigation link or submenu, or of the one link in a paragraph, heading or list item (mailto: and tel: work too); "" takes the link out and keeps the words. In a text with several links, link_text names the one to change.', 'leitvia-studio' ),
				),
				'add_link'     => self::add_link_schema(),
				'links'        => self::links_schema(),
				'unlink'       => self::unlink_schema(),
				'emphasis'     => self::emphasis_schema(),
				'strike'       => self::strike_schema(),
				'nowrap'       => self::nowrap_schema(),
				'strong'       => self::strong_schema(),
				'code'         => self::code_schema(),
				'mark'         => self::mark_schema(),
				'replace_text' => self::replace_text_schema(),
				'caption'      => self::caption_schema(),
				'anchor'       => self::anchor_schema(),
				'bind'         => self::bind_schema(),
				'table'        => self::table_schema(),
				'columns'      => self::columns_schema(),
				'image'        => self::image_schema(),
				'video'        => self::video_schema(),
			),
			'required'             => array( 'block' ),
			'additionalProperties' => false,
		);

		$schema['properties'] += self::structure_schema();

		$schema['properties']['attributes'] = array(
			'type'        => 'object',
			'description' => __( 'Attributes from leitvia/list-blocks, such as the level of a heading, query of a core/query, color roles, fontSize, className with a block style, align or the width of a core/column; null puts an attribute back to its default. leitviaVisibility logged-in or logged-out shows a block only to visitors logged in or not. The skill leitvia-page lists what each block type takes (block edits, attributes).', 'leitvia-studio' ),
		);
		return $schema;
	}

	/**
	 * Schema of an image of the media library, shared by the block edits and new blocks (insert of a core/image).
	 *
	 * @return array<string, mixed>
	 */
	public static function image_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'id'         => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => __( 'Attachment ID of the image, from leitvia/list-media or leitvia/add-media.', 'leitvia-studio' ),
				),
				'alt'        => array(
					'type'        => 'string',
					'maxLength'   => 500,
					'description' => __( 'Alt text of the image here. Left out, the image keeps its alt text from the media library; an image without one needs alt or decorative true.', 'leitvia-studio' ),
				),
				'decorative' => array( 'type' => 'boolean' ),
			),
			'required'             => array( 'id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Schema of the edit that removes empty links, shared by the block edits and update-content.
	 *
	 * @return array<string, mixed>
	 */
	public static function unlink_schema(): array {
		return array(
			'type'        => 'boolean',
			'description' => __( 'true removes every link without words and without an image from the text of a paragraph, heading, list item, citation or summary, as older content keeps them. Other links and inline formatting stay.', 'leitvia-studio' ),
		);
	}

	/**
	 * Schema of a new link on a passage of a text, shared by the block edits and update-content.
	 *
	 * @return array<string, mixed>
	 */
	public static function add_link_schema(): array {
		return array(
			'type'                 => 'object',
			'description'          => __( 'New link around a passage of a paragraph, heading, list item, citation or summary, as text with the exact words and url. Other links and inline formatting stay; the first place outside a link counts.', 'leitvia-studio' ),
			'properties'           => array(
				'text' => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 500,
					'description' => __( 'The exact words of the passage to link, without markup.', 'leitvia-studio' ),
				),
				'url'  => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 2000,
					'description' => __( 'Target of the link (mailto: and tel: work too).', 'leitvia-studio' ),
				),
			),
			'required'             => array( 'text', 'url' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Schema of several new links in one text, shared by the block edits and the blocks of insert.
	 *
	 * @return array<string, mixed>
	 */
	public static function links_schema(): array {
		return array(
			'type'        => 'array',
			'maxItems'    => 20,
			'items'       => self::add_link_schema(),
			'description' => __( 'Several add_link in order, such as a line of links.', 'leitvia-studio' ),
		);
	}

	/**
	 * Schema of a passage in italics, shared by the block edits and the blocks of insert.
	 *
	 * @return array<string, mixed>
	 */
	public static function emphasis_schema(): array {
		$one = array(
			'type'                 => array( 'string', 'object' ),
			'minLength'            => 1,
			'maxLength'            => 500,
			'properties'           => array(
				'text' => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 500,
					'description' => __( 'The exact words of the passage, without markup, within one run of text.', 'leitvia-studio' ),
				),
				'font' => array(
					'type'        => 'string',
					'maxLength'   => 40,
					'description' => __( 'Font role of the italic words: body, heading, mono or ui.', 'leitvia-studio' ),
				),
			),
			'required'             => array( 'text' ),
			'additionalProperties' => false,
		);
		return array(
			'type'        => array( 'string', 'array', 'object' ),
			'description' => __( 'The exact words of a passage to set in italics (em), within one run of text; links and other formatting stay, and text in the same edit comes first. As an object, text with font sets them in another font role: {"text": "your", "font": "ui"}. A list of both sets several passages in order, each at its first place that is not italic yet.', 'leitvia-studio' ),
			'minItems'    => 1,
			'maxItems'    => 20,
			'items'       => $one,
		) + $one;
	}

	/**
	 * Schema of a passage struck through, shared by the block edits and the blocks of insert.
	 *
	 * @return array<string, mixed>
	 */
	public static function strike_schema(): array {
		return array(
			'type'        => 'string',
			'minLength'   => 1,
			'maxLength'   => 500,
			'description' => __( 'The exact words of a passage to strike through (s), such as a phrase the text takes back; found like emphasis, and both on the same words give italics struck through.', 'leitvia-studio' ),
		);
	}

	/**
	 * Schema of a passage kept on one line, shared by the block edits and the blocks of insert.
	 *
	 * @return array<string, mixed>
	 */
	public static function nowrap_schema(): array {
		return array(
			'type'        => 'string',
			'minLength'   => 1,
			'maxLength'   => 100,
			'description' => __( 'The exact words of a passage that must not break across lines, found like emphasis, such as a term with a hyphen (KI-Beratung) or two words that belong together (Due Diligence) in a heading; it never breaks at its hyphen or space. Keep it short, a long passage overflows narrow screens.', 'leitvia-studio' ),
		);
	}

	/**
	 * Schema of passages in bold, shared by the block edits, update-content and the blocks of insert.
	 *
	 * @return array<string, mixed>
	 */
	public static function strong_schema(): array {
		return self::passages_schema( __( 'The exact words of a passage to set in bold (strong), such as a price or a warning, found like emphasis; text in the same edit comes first. A list sets several passages in order, each at its first place that is not bold yet.', 'leitvia-studio' ) );
	}

	/**
	 * Schema of passages as inline code, shared by the block edits, update-content and the blocks of insert.
	 *
	 * @return array<string, mixed>
	 */
	public static function code_schema(): array {
		return self::passages_schema( __( 'The exact words of a passage to set as inline code (code), such as a command, an option like --no-vulns or a file name, found like emphasis; text in the same edit comes first, and WordPress keeps -- in code as two hyphens. A list sets several passages in order, each at its first place that is not code yet. Only outside links: words that stand only in a link are refused.', 'leitvia-studio' ) );
	}

	/**
	 * Schema of one passage or a list of passages of a text.
	 *
	 * @param string $description Description.
	 * @return array<string, mixed>
	 */
	private static function passages_schema( string $description ): array {
		return array(
			'type'        => array( 'string', 'array' ),
			'minLength'   => 1,
			'maxLength'   => 500,
			'minItems'    => 1,
			'maxItems'    => 20,
			'items'       => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => 500,
			),
			'description' => $description,
		);
	}

	/**
	 * Schema of a passage in another font role, color or size, shared by the block edits and the blocks of insert.
	 *
	 * @return array<string, mixed>
	 */
	public static function mark_schema(): array {
		return array(
			'type'                 => 'object',
			'description'          => __( 'A passage in another font role, text color or size, found like emphasis: text with at least one of font (body, heading, mono, ui), color (ink, ink-muted, accent, or a status in success, warning or danger) and size (a font size of leitvia/get-tokens).', 'leitvia-studio' ),
			'properties'           => array(
				'text'  => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 500,
					'description' => __( 'The exact words of the passage, without markup, within one run of text.', 'leitvia-studio' ),
				),
				'font'  => array(
					'type'      => 'string',
					'maxLength' => 40,
				),
				'color' => array(
					'type'      => 'string',
					'maxLength' => 40,
				),
				'size'  => array(
					'type'      => 'string',
					'maxLength' => 40,
				),
			),
			'required'             => array( 'text' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Schema of a replacement of words in a text, shared by the block edits and update-content.
	 *
	 * @return array<string, mixed>
	 */
	public static function replace_text_schema(): array {
		return array(
			'type'                 => 'object',
			'description'          => __( 'Replaces words in a text and keeps every link and inline format, also in a text with several links, a classic block or a table; find must stand once and within one run of text. Not together with text.', 'leitvia-studio' ),
			'properties'           => array(
				'find' => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 2000,
					'description' => __( 'The exact words to replace, without markup, as leitvia/get-block shows them; they must stand once in the text.', 'leitvia-studio' ),
				),
				'with' => array(
					'type'        => 'string',
					'maxLength'   => 2000,
					'description' => __( 'The new words as plain text; they take the link or formatting that find stands in. Empty removes find.', 'leitvia-studio' ),
				),
			),
			'required'             => array( 'find', 'with' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Schema of the cells of a table, for core/table and leitvia/comparison-table, shared by the block edits and insert.
	 *
	 * @return array<string, mixed>
	 */
	public static function table_schema(): array {
		$cells = array(
			'type'     => 'array',
			'minItems' => 1,
			'maxItems' => Block_Edit::TABLE_MAX_COLUMNS,
			'items'    => array(
				'type'      => 'string',
				'maxLength' => 2000,
			),
		);
		return array(
			'type'                 => 'object',
			'description'          => __( 'All cells of a core/table or leitvia/comparison-table as text: head, rows (each as long as head) and for core/table foot. A cell of a core/table may hold code, strong, em, br, a link with href (an anchor such as #part too) and mark with a text color role or status role such as <mark class="has-success-color">Blocked</mark> as inline markup; other tags show as text, and leitvia/comparison-table takes plain text only. The table is rebuilt accessibly with column and row headers (row_headers false for none); its caption goes in caption of the same edit.', 'leitvia-studio' ),
			'properties'           => array(
				'head'        => array( 'description' => __( 'The column headers in order.', 'leitvia-studio' ) ) + $cells,
				'rows'        => array(
					'type'        => 'array',
					'description' => __( 'The rows in order, each a list of cells as long as head.', 'leitvia-studio' ),
					'minItems'    => 1,
					'maxItems'    => Block_Edit::TABLE_MAX_ROWS,
					'items'       => $cells,
				),
				'foot'        => array(
					'type'     => 'array',
					'maxItems' => 3,
					'items'    => $cells,
				),
				'row_headers' => array(
					'type'    => 'boolean',
					'default' => true,
				),
			),
			'required'             => array( 'rows' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Schema of the column count of a grid or a gallery, shared by the block edits and update-content.
	 *
	 * @return array<string, mixed>
	 */
	public static function columns_schema(): array {
		return array(
			'type'        => 'integer',
			'minimum'     => 1,
			'maximum'     => 6,
			'description' => __( 'Column count of a grid or a gallery: a group or post template with the layout grid, such as the cards of a teaser pattern, or a gallery block. Four cards take 2: with 4 a narrower window still wraps to 3 + 1.', 'leitvia-studio' ),
		);
	}

	/**
	 * Schema of a caption, shared by the block edits and update-content.
	 *
	 * @return array<string, mixed>
	 */
	public static function caption_schema(): array {
		return array(
			'type'        => 'string',
			'maxLength'   => 1000,
			'description' => __( 'Caption of an image, video, audio, gallery, table or embed as plain text; empty removes it.', 'leitvia-studio' ),
		);
	}

	/**
	 * Operation of compose-page.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_compose( array $input ) {
		$frame = null;
		foreach ( (array) ( leitvia_studio_contract()->data()['pageFrames'] ?? array() ) as $candidate ) {
			if ( ( $candidate['type'] ?? null ) === ( $input['frame'] ?? '' ) ) {
				$frame = $candidate;
			}
		}
		if ( ! $frame ) {
			return Block_Edit::invalid( 'frame', __( 'The contract has no page frame of this type.', 'leitvia-studio' ) . Composition::frame_list( leitvia_studio_contract()->data() ), array(), 'leitvia/get-contract' );
		}
		$sections = self::sections( (array) ( $input['sections'] ?? array() ) );
		if ( is_wp_error( $sections ) ) {
			return $sections;
		}
		$type = 'single' === ( $frame['template'] ?? '' ) ? 'post' : 'page';
		// The frame article reads as well under a page address: a page with the template page-article, which shows
		// title, byline and author box as a post does (the default template where the contract has none).
		$rebuilt = (int) ( $input['post'] ?? 0 );
		$known   = array_column( (array) ( leitvia_studio_contract()->data()['templates'] ?? array() ), 'slug' );
		if ( 'post' === $type && ( 'page' === ( $input['type'] ?? '' ) || ( $rebuilt && 'page' === get_post_type( $rebuilt ) ) ) ) {
			$type              = 'page';
			$frame['template'] = in_array( 'page-article', $known, true ) ? 'page-article' : 'page';
		}
		// An entry of the content model with a page of its own (an offering, a doc) is rebuilt in place: type and template stay.
		$own = $rebuilt ? (string) get_post_type( $rebuilt ) : '';
		if ( '' !== $own && ! in_array( $own, array( 'post', 'page' ), true ) && in_array( $own, Content::types(), true ) && is_post_type_viewable( $own ) && post_type_supports( $own, 'editor' ) ) {
			$type = $own;
		}
		$template = (string) ( $input['template'] ?? $frame['template'] ?? 'page' );
		if ( ! isset( $input['template'] ) && 'page' === $type && in_array( (string) ( $input['kind'] ?? '' ), self::LEGAL_TEMPLATE_KINDS, true ) && in_array( 'page-legal', $known, true ) ) {
			$template = 'page-legal';
		}
		if ( isset( $input['template'] ) && ( 'page' !== $type || ! str_starts_with( $template, 'page' ) || ! in_array( $template, $known, true ) ) ) {
			return Block_Edit::invalid( 'template', __( 'Use a page template of the contract, for example page-docs.', 'leitvia-studio' ), array(), 'leitvia/get-contract' );
		}
		$post = (int) ( $input['post'] ?? 0 );
		if ( $post && isset( $input['status'] ) ) {
			return Block_Edit::invalid( 'status', __( 'status draft is for a new page. Change the status of an existing one with leitvia/update-content.', 'leitvia-studio' ), array( 'post' => $post ), 'leitvia/update-content' );
		}
		if ( $post && ( get_post_type( $post ) !== $type || ! Scope::readable( $post ) ) ) {
			/* translators: %s: post type. */
			return Block_Edit::invalid( 'post', sprintf( __( 'Rebuild a %s that agents can read; this frame makes one of that type.', 'leitvia-studio' ), $type ), array( 'post' => $post ), 'leitvia/list-content' );
		}
		$parent = (int) ( $input['parent'] ?? 0 );
		if ( $parent && ( get_post_type( $parent ) !== $type || ! Scope::readable( $parent ) ) ) {
			return Block_Edit::invalid( 'parent', __( 'The parent must be a page agents can read.', 'leitvia-studio' ), array( 'post' => $parent ) );
		}
		$kind = (string) ( $input['kind'] ?? '' );
		$meta = array_filter(
			array(
				'_wp_page_template'     => 'page' === $type && 'page' !== $template ? $template : '',
				'_leitvia_page_kind'    => $kind,
				// Only a page keeps its frame (Content::PAGE_META), an article under a page address too.
				Composition::FRAME_META => 'page' === $type ? (string) $frame['type'] : '',
			)
		);
		if ( isset( $input['design'] ) ) {
			$meta[ Composition::DESIGN_META ] = sanitize_text_field( (string) $input['design'] );
		}
		if ( $post && 'page' === $type ) {
			// A rebuilt page takes the template of its new frame, also back to the default template.
			$meta['_wp_page_template'] = 'page' !== $template ? $template : '';
		}
		$legal = in_array( $kind, Autonomy::LEGAL_PAGES, true ) || ( $post && in_array( get_post_meta( $post, '_leitvia_page_kind', true ), Autonomy::LEGAL_PAGES, true ) );
		$notes = array();
		$seo   = Seo::page_seo( (array) ( $input['seo'] ?? array() ), array( 'post' => $post ), $notes );
		if ( is_wp_error( $seo ) ) {
			return $seo;
		}
		return array(
			'area'   => 'content',
			'target' => array(
				'post'      => $post,
				'post_type' => $type,
			),
			'kinds'  => $legal ? array( 'legal' ) : array(),
			'notice' => implode( ' ', $notes ),
			'change' => static function ( array $state ) use ( $sections, $input, $meta, $parent, $post, $seo ) {
				$content = self::compose( $sections );
				if ( is_wp_error( $content ) ) {
					return $content;
				}
				$fields = array(
					'post_title'   => (string) $input['title'],
					'post_content' => $content,
				);
				if ( ! $post || isset( $input['slug'] ) ) {
					$fields['post_name'] = (string) ( $input['slug'] ?? '' );
				}
				if ( 'draft' === ( $input['status'] ?? '' ) ) {
					$fields['post_status'] = 'draft';
				}
				if ( ! $post || $parent ) {
					$fields['post_parent'] = $parent;
				}
				$fields['meta_input'] = $meta + (array) ( $state['meta_input'] ?? array() );
				return Seo::write_page( $fields + $state, $seo, array( 'post' => $post ) );
			},
		);
	}

	/**
	 * Patterns of the sections with their edits, or the rejection of the first unknown, deprecated or unapproved one.
	 *
	 * @param array<mixed> $sections Sections with pattern and edits.
	 * @return list<array<string, mixed>>|\WP_Error
	 */
	public static function sections( array $sections ) {
		$found = array();
		foreach ( $sections as $section ) {
			$pattern = self::pattern( (string) ( $section['pattern'] ?? '' ) );
			if ( is_wp_error( $pattern ) ) {
				return $pattern;
			}
			// A Lab pattern and a registered pattern outside the contract reach a page only after a person approved it.
			// The Lab status goes as lab_status: status is the HTTP status of the rejection.
			$checked = $pattern['id'] || Foreign_Patterns::is_foreign( $pattern['ref'] );
			$status  = $checked ? Status::effective( $pattern['id'] ? 'block:' . $pattern['id'] : 'pattern:' . $pattern['ref'] ) : 'approved';
			// Where the host lets the agent decide, its own Lab drafts need no person: the host keeps a restore point.
			$own = $pattern['id'] && in_array( $status, array( 'draft', 'review' ), true ) && \LeitviaStudio\Gateway\Gateway::agent_decides();
			if ( 'approved' !== $status && ! $own ) {
				return Rejection::make( 'leitvia_pattern_not_approved', __( 'This pattern is not approved yet. Use an approved pattern, or ask a person to approve this one in the Lab.', 'leitvia-studio' ), 422, 'lab_status', array( 'pattern' => $pattern['ref'] ), 'leitvia/list-patterns', 'once', array( 'lab_status' => $status ) );
			}
			$found[] = $pattern + array( 'edits' => (array) ( $section['edits'] ?? array() ) );
		}
		return $found;
	}

	/**
	 * Markup of sections from sections(): each pattern with its edits and metadata.patternName.
	 *
	 * @param list<array<string, mixed>> $sections Sections.
	 * @return string|\WP_Error
	 */
	public static function compose( array $sections ) {
		$parts   = array();
		$anchors = array();
		foreach ( $sections as $section ) {
			$content = self::edit( (string) $section['content'], (array) $section['edits'], array( 'pattern' => $section['ref'] ) );
			if ( is_wp_error( $content ) ) {
				return $content;
			}
			$parts[] = self::name_sections( $content, (string) $section['name'] );
			foreach ( (array) $section['edits'] as $edit ) {
				$anchors = array_merge( $anchors, Block_Edit::anchors( (array) $edit ), Block_Edit::anchors( (array) ( $edit['insert'] ?? array() ) ) );
			}
		}
		// Each section checks its own anchors; only the whole page shows one that another section has too.
		return Block_Edit::unique_anchors( implode( "\n\n", $parts ), $anchors );
	}

	/**
	 * Operation of update-block.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_update( array $input ) {
		// remove, repeat, move, insert, replace, wrap and unwrap change the blocks around it, as an edit of compose-page does.
		$post  = (int) ( $input['post'] ?? 0 );
		$block = (string) ( $input['block'] ?? '' );
		$edit  = array_intersect_key( $input, array_flip( array_merge( self::CHANGES, array_keys( self::structure_schema() ) ) ) );
		if ( ! array_diff_key( $edit, array_flip( array( 'link_text', 'position' ) ) ) ) {
			return Block_Edit::invalid( 'change', __( 'Name what to change: attributes, text, url, add_link, emphasis, strike, mark, replace_text, caption, anchor, columns, image, video, table, remove, repeat, move, insert, wrap or unwrap.', 'leitvia-studio' ), array( 'post' => $post ) );
		}
		return array(
			'area'   => in_array( get_post_type( $post ), self::STRUCTURE_TYPES, true ) ? 'structure' : 'content',
			'target' => array(
				'post'  => $post,
				'block' => $block,
			),
			'change' => static function ( array $state ) use ( $post, $block, $edit ) {
				$content = self::edit( (string) $state['post_content'], array( array( 'block' => $block ) + $edit ), array( 'post' => $post ) );
				return is_wp_error( $content ) ? $content : array( 'post_content' => $content ) + $state;
			},
			'notice' => static fn(): string => implode( ' ', Block_Edit::notices() ),
		);
	}

	/**
	 * Operation of create-pattern; a title another pattern has already is refused.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_create_pattern( array $input ) {
		// Two patterns with one title cannot be told apart in the Lab, the inserter and the composition score.
		$same = get_posts(
			array(
				'post_type'      => 'wp_block',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'title'          => (string) $input['title'],
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);
		if ( $same ) {
			/* translators: %d: ID of the pattern with the same title. */
			return Block_Edit::invalid( 'title', sprintf( __( 'A pattern with this title exists already (block:%d). Give the new one another title, or build on that one with leitvia/vary-pattern.', 'leitvia-studio' ), $same[0] ), array( 'post' => (int) $same[0] ) );
		}
		$sync = empty( $input['synced'] ) ? 'unsynced' : '';
		return self::new_pattern( (string) $input['title'], static fn(): string => (string) $input['content'], array_filter( array( 'wp_pattern_sync_status' => $sync ) ) );
	}

	/**
	 * Operation of vary-pattern.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_vary_pattern( array $input ) {
		$ref      = (string) ( $input['original'] ?? '' );
		$original = self::pattern( $ref, false );
		if ( is_wp_error( $original ) ) {
			return $original;
		}
		$id = $original['id'];
		if ( $id && (int) get_post_meta( $id, '_leitvia_lab_variant_of', true ) ) {
			return Block_Edit::invalid( 'variant', __( 'Variants are created from the original pattern.', 'leitvia-studio' ), array( 'post' => $id ) );
		}
		$meta  = $id ? array(
			'_leitvia_lab_variant_of' => $id,
			'wp_pattern_sync_status'  => (string) get_post_meta( $id, 'wp_pattern_sync_status', true ),
		) : array(
			'_leitvia_lab_source_pattern' => $original['name'],
			'wp_pattern_sync_status'      => 'unsynced',
		);
		$title = (string) ( $input['title'] ?? '' );
		/* translators: %s: title of the original pattern. */
		$title = '' !== $title ? $title : sprintf( __( '%s (variant)', 'leitvia-studio' ), $original['title'] );
		$build = static fn() => self::edit( (string) ( $input['content'] ?? $original['content'] ), (array) ( $input['edits'] ?? array() ), array( 'pattern' => $ref ) );
		return self::new_pattern( $title, $build, array_filter( $meta ) );
	}

	/**
	 * Operations of set-pattern-status, one per Lab pattern as a batch. The target lab_status lets only a person confirm
	 * them (Autonomy::person_decides()); trash is a remove, which the pipeline writes with wp_trash_post().
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array{batch: list<array<string, mixed>>}
	 */
	public static function describe_set_pattern_status( array $input ): array {
		$to    = (string) ( $input['status'] ?? '' );
		$batch = array();
		foreach ( array_slice( array_values( (array) ( $input['items'] ?? array() ) ), 0, self::MAX_STATUS_PATTERNS ) as $item ) {
			$ref     = (string) ( $item['pattern'] ?? '' );
			$id      = preg_match( '/^block:([1-9]\d*)$/D', $ref, $match ) ? (int) $match[1] : 0;
			$target  = array(
				'post'       => $id,
				'lab_status' => $to,
			) + ( 'trash' === $to ? array( 'remove' => 'trash' ) : array() );
			$batch[] = array(
				'base_hash' => (string) ( $item['base_hash'] ?? '' ),
				'area'      => 'structure',
				'target'    => $target,
				'record'    => true,
				'change'    => static function ( array $state ) use ( $id, $to, $target ) {
					if ( 'wp_block' !== ( $state['post_type'] ?? '' ) || (int) get_post_meta( $id, '_leitvia_lab_variant_of', true ) ) {
						return Rejection::make( 'leitvia_not_found', __( 'This is no Lab pattern. Take block:<ID> of a pattern with source lab from leitvia/list-patterns.', 'leitvia-studio' ), 404, 'pattern', $target, 'leitvia/list-patterns' );
					}
					$own = (string) ( $state['meta_input']['_leitvia_lab_status'] ?? '' );
					if ( 'trash' === $to ) {
						$pages = \LeitviaStudio\Lab\Lifecycle::used( $id );
						if ( $pages || ! \LeitviaStudio\Lab\Usage_Index::is_built() ) {
							return Rejection::make( 'leitvia_invalid_input', __( 'Posts or templates use this pattern, so it stays. Deprecate it with a replacement in the Pattern Lab instead.', 'leitvia-studio' ), 422, 'pattern_in_use', $target, '', 'never', array( 'posts' => $pages ) );
						}
						return array( 'post_status' => 'trash' ) + $state;
					}
					$from = \LeitviaStudio\Lab\Lifecycle::ACTIONS[ $to ] ?? array();
					if ( $own === $to ) {
						return Rejection::make( 'leitvia_invalid_input', __( 'The pattern has this status already.', 'leitvia-studio' ), 422, 'nothing_to_fix', $target, '', 'never' );
					}
					if ( ! in_array( $own, $from, true ) ) {
						/* translators: 1: status asked for, 2: current status. */
						return Rejection::make( 'leitvia_invalid_input', sprintf( __( 'A pattern with the status %2$s cannot go to %1$s.', 'leitvia-studio' ), $to, '' === $own ? 'unreviewed' : $own ), 422, 'lab_status', $target, '', 'never' );
					}
					$state['meta_input']['_leitvia_lab_status'] = $to;
					return $state;
				},
				/* translators: 1: pattern reference, 2: status. */
				'notice'    => sprintf( __( '%1$s: %2$s.', 'leitvia-studio' ), $ref, $to ),
			);
		}
		return array( 'batch' => $batch );
	}

	/**
	 * Operation that creates a Lab pattern as a draft.
	 *
	 * @param string               $title   Title.
	 * @param callable             $content Returns the markup or a WP_Error.
	 * @param array<string, mixed> $meta    Further meta.
	 * @return array<string, mixed>
	 */
	private static function new_pattern( string $title, callable $content, array $meta ): array {
		return array(
			'area'   => 'structure',
			'target' => array(
				'post'      => 0,
				'post_type' => 'wp_block',
			),
			'change' => static function ( array $state ) use ( $title, $content, $meta ) {
				$markup = $content();
				if ( is_wp_error( $markup ) ) {
					return $markup;
				}
				return array(
					'post_title'   => $title,
					'post_content' => $markup,
					'meta_input'   => array(
						'_leitvia_lab_status'  => 'draft',
						'_leitvia_lab_version' => '0.1.0',
					) + $meta,
				) + $state;
			},
		);
	}

	/**
	 * Operation of add-media. The file is checked here and put in the private area of packages by the change; the
	 * pipeline moves it into the uploads folder only when it writes the attachment. With replace it takes the place of
	 * the file of an attachment instead, see replace_media().
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_add_media( array $input ) {
		$decorative = ! empty( $input['decorative'] );
		$alt        = $decorative ? '' : trim( (string) ( $input['alt'] ?? '' ) );
		$url        = (string) ( $input['url'] ?? '' );
		$data       = (string) ( $input['data'] ?? '' );
		if ( ( '' === $url ) === ( '' === $data ) ) {
			return Block_Edit::invalid( 'source', __( 'Send either a URL of this site or Base64 data with a file name.', 'leitvia-studio' ) );
		}
		$name = sanitize_file_name( wp_basename( '' !== $url ? (string) wp_parse_url( $url, PHP_URL_PATH ) : (string) ( $input['filename'] ?? '' ) ) );
		$file = '' !== $url ? self::local_file( $url ) : self::decode( $data );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( false === $file || '' === $name ) {
			return Block_Edit::invalid( 'source', __( 'The data is not valid Base64, or the file name is missing.', 'leitvia-studio' ) );
		}
		$size = strlen( $file );
		$most = self::max_video_bytes();
		if ( $size > max( self::MAX_MEDIA_BYTES, $most ) ) {
			/* translators: %d: largest video or audio file in MB */
			return Block_Edit::invalid( 'size', sprintf( __( 'The file is too large: images, captions and PDF files up to 5 MB, videos and audio files up to %d MB.', 'leitvia-studio' ), (int) floor( $most / MB_IN_BYTES ) ) );
		}
		$video = Packages::video_type( $file, $name );
		// Audio (MP3, M4A, WAV) takes the limit of a video: an episode or a recorded talk is larger than 5 MB.
		$audio = $video ? null : Packages::audio_type( $file, $name );
		if ( ! $video && ! $audio && $size > self::MAX_MEDIA_BYTES ) {
			return Block_Edit::invalid( 'size', __( 'The file is larger than 5 MB.', 'leitvia-studio' ) );
		}
		if ( ( $video || $audio ) && $size > $most ) {
			return Block_Edit::invalid(
				'size',
				$video
					/* translators: %d: largest video in MB */
					? sprintf( __( 'The video is larger than %d MB.', 'leitvia-studio' ), (int) floor( $most / MB_IN_BYTES ) )
					/* translators: %d: largest audio file in MB */
					: sprintf( __( 'The audio file is larger than %d MB.', 'leitvia-studio' ), (int) floor( $most / MB_IN_BYTES ) )
			);
		}
		$track = null;
		$type  = $video ?? $audio ?? Packages::image_type( $file, $name );
		if ( ! $type ) {
			// A captions file and a PDF show no picture: neither takes alt text.
			$track = Packages::track_type( $file, $name ) ?? Packages::document_type( $file, $name );
			$type  = $track;
		}
		// An SVG can carry scripts and links that run in the browser of a visitor, and core has no sanitizer for it: the
		// logo goes in as a raster image instead, rendered from the SVG.
		if ( ! $type && ( str_ends_with( strtolower( $name ), '.svg' ) || preg_match( '/^\s*(<\?xml[^>]*>\s*)?<svg\b/i', substr( $file, 0, 512 ) ) ) ) {
			return Block_Edit::invalid( 'type', __( 'SVG files are not added: they can hold scripts that run in the browser of a visitor. Render the SVG as a PNG or WebP with a transparent background at twice the width it shows at (720 px for a logo 360 px wide) and add that file; the site logo then takes its ID with leitvia/set-site-identity, and its alt text may be the name of the site.', 'leitvia-studio' ), array(), 'leitvia/set-site-identity' );
		}
		if ( ! $type ) {
			return Block_Edit::invalid( 'type', __( 'Only images of a type this site allows can be added, JPEG, PNG, GIF, WebP or AVIF, WebVTT files that start with WEBVTT in UTF-8, videos as MP4 with H.264 or WebM, audio as MP3, M4A or WAV, and PDF files.', 'leitvia-studio' ) );
		}
		if ( isset( $input['replace'] ) ) {
			return self::replace_media( (int) $input['replace'], $input, $file, $type );
		}
		$extra = array();
		$waits = '';
		if ( isset( $input['poster'] ) || isset( $input['poster_file'] ) || isset( $input['caption'] ) ) {
			if ( ! $video || isset( $input['poster'], $input['poster_file'] ) ) {
				return Block_Edit::invalid( 'poster', __( 'Only a video takes a poster and a caption, and its poster either by ID or by file name.', 'leitvia-studio' ) );
			}
			$waits = self::waiting_poster( $input );
			if ( is_wp_error( $waits ) ) {
				return $waits;
			}
			$poster = (int) ( $input['poster'] ?? 0 );
			if ( isset( $input['poster'] ) && ( ! wp_attachment_is_image( $poster ) || ! Scope::readable( $poster ) ) ) {
				return Block_Edit::invalid( 'poster', __( 'The poster must be an image of the media library. Add it with leitvia/add-media first.', 'leitvia-studio' ), array( 'post' => $poster ), 'leitvia/add-media' );
			}
			// Core shows the featured image of a video attachment as its thumbnail; the caption is its excerpt, as in the media library.
			$extra = array_filter(
				array(
					'post_excerpt' => sanitize_textarea_field( (string) ( $input['caption'] ?? '' ) ),
					'meta_input'   => array_filter( array( '_thumbnail_id' => $poster ) ),
				)
			);
		}
		$name     = $type['name'];
		$findings = $track || $video || $audio ? array() : Content_Checks::alt_text( self::image_markup( $name, $decorative ? '' : $alt, $decorative ), array( 'post_type' => 'page' ) );
		if ( $findings ) {
			return Rejection::make( 'leitvia_check_failed', __( 'The image needs alt text that describes it, or mark it as decorative.', 'leitvia-studio' ), 422, 'checks', array(), '', 'once', array( 'findings' => $findings ) );
		}
		$alt   = $video || $audio || 'application/pdf' === $type['type'] ? '' : $alt;
		$title = (string) ( $input['title'] ?? '' );
		if ( ! empty( $input['ai_generated'] ) ) {
			if ( $track ) {
				return Block_Edit::invalid( 'ai_generated', __( 'Only an image or a video is marked as made with AI.', 'leitvia-studio' ) );
			}
			$extra['meta_input'] = array( Content::AI_META => '1' ) + (array) ( $extra['meta_input'] ?? array() );
		}
		return array(
			'area'   => 'content',
			// A poster that waits in the package (target media) becomes the featured image of the video when the package
			// is applied, see Packages::apply().
			'target' => array(
				'post'      => 0,
				'post_type' => 'attachment',
			) + ( '' !== $waits ? array( 'media' => $waits ) : array() ),
			'change' => static fn( array $state ) => self::new_media( $state, $name, $file, $type['type'], $alt, $title, $extra ),
		);
	}

	/**
	 * Operation of add-media with replace: the attachment keeps its ID, its address and its texts, only the file
	 * changes, to one of the same type. The pipeline swaps the file after the write (target remove file, see
	 * Packages::swap_file()); the old file is gone then, so a person decides as for delete-media
	 * (Autonomy::person_decides()).
	 *
	 * @param int                                         $id    Attachment ID.
	 * @param array<string, mixed>                        $input Input.
	 * @param string                                      $bytes Content of the new file, checked.
	 * @param array{type: string, name: non-empty-string} $type  Its type and name.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function replace_media( int $id, array $input, string $bytes, array $type ) {
		$target = array( 'post' => $id );
		if ( 'attachment' !== get_post_type( $id ) || ! Scope::readable( $id ) ) {
			return Rejection::make( 'leitvia_not_found', __( 'There is no file with this ID in the media library. List the media for the current IDs.', 'leitvia-studio' ), 404, 'id', $target, 'leitvia/list-media' );
		}
		if ( array_intersect_key( $input, array_flip( array( 'title', 'alt', 'decorative', 'poster', 'poster_file', 'caption' ) ) ) ) {
			return Block_Edit::invalid( 'replace', __( 'With replace only the file changes: send no title, alt text, poster or caption. Alt text changes with leitvia/set-alt-text.', 'leitvia-studio' ), $target, 'leitvia/set-alt-text' );
		}
		$old = (string) get_post_mime_type( $id );
		if ( $old !== $type['type'] ) {
			/* translators: 1: MIME type of the file in the library, 2: MIME type of the new file */
			return Block_Edit::invalid( 'replace', sprintf( __( 'The new file must have the type of the file it replaces: the library holds %1$s, this is %2$s. Add a file of another type as a new one.', 'leitvia-studio' ), $old, $type['type'] ), $target );
		}
		return array(
			'area'      => 'content',
			'target'    => $target + array( 'remove' => 'file' ),
			// The post fields stay as they are, so the hash only guards against a change in between.
			'base_hash' => '' !== (string) ( $input['base_hash'] ?? '' ) ? (string) $input['base_hash'] : \LeitviaStudio\Gateway\Hashes::document( $id ),
			'notice'    => __( 'The address stays the same, so browsers and caches may show the old file for a while. An image of another size gets other file names for its smaller sizes; content that names such a size by its address needs the image set again with leitvia/update-block.', 'leitvia-studio' ),
			'change'    => static function ( array $state ) use ( $bytes, $type ) {
				$path = Packages::stash_file( $type['name'], $bytes );
				return '' !== $path ? array( 'file' => $path ) + $state : Rejection::make( 'leitvia_execution_failed', __( 'The file could not be saved; nothing was changed. Try again later.', 'leitvia-studio' ), 500, 'execution', array(), '', 'never' );
			},
		);
	}

	/**
	 * File name of the image poster_file names, '' when it names none; a rejection when no image of add-media with
	 * that name waits in the package of the key. The same rule as for a featured image that waits, see
	 * Content::waiting_media().
	 *
	 * @param array<string, mixed> $input Input.
	 * @return string|\WP_Error
	 */
	private static function waiting_poster( array $input ) {
		$file = sanitize_file_name( (string) ( $input['poster_file'] ?? '' ) );
		if ( '' === $file ) {
			return '';
		}
		$package = '' !== (string) ( $input['package'] ?? '' ) ? Packages::find( (string) $input['package'] ) : 0;
		foreach ( $package ? Packages::operations( $package ) : array() as $entry ) {
			if ( 'leitvia/add-media' === ( $entry['ability'] ?? '' ) && ! isset( $entry['applied'] ) && str_starts_with( (string) ( $entry['state']['post_mime_type'] ?? '' ), 'image/' ) && wp_basename( (string) ( $entry['state']['file'] ?? '' ) ) === $file ) {
				return $file;
			}
		}
		return Block_Edit::invalid( 'poster_file', __( 'No image with this file name waits in the package of this key. Add it with leitvia/add-media and the same package key first, or name an image of the library by its ID in poster.', 'leitvia-studio' ), array(), 'leitvia/add-media' );
	}

	/**
	 * Largest video or audio file add-media takes, in bytes: 50 MB unless the filter leitvia_studio_max_video_bytes
	 * changes it. Images, captions and PDF files keep 5 MB. The server limits of uploads and request size apply as well.
	 */
	public static function max_video_bytes(): int {
		/**
		 * Filters the largest video file in bytes that leitvia/add-media takes.
		 *
		 * @param int $bytes Bytes, 50 MB by default.
		 */
		return max( 1, (int) apply_filters( 'leitvia_studio_max_video_bytes', self::MAX_VIDEO_BYTES ) );
	}

	/**
	 * Operation of crop-media: a new image from a rectangle of an image of the library, in percent of its size, with
	 * the alt text of the original and its title with an addition. The original stays; the pipeline writes the new
	 * image like one from add-media, and a rollback deletes it with its files. The image is cut in the change, after
	 * the rate limit and the scope checks.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_crop_media( array $input ) {
		$id = (int) ( $input['id'] ?? 0 );
		if ( ! $id || 'attachment' !== get_post_type( $id ) || ! Scope::readable( $id ) ) {
			return Rejection::make( 'leitvia_not_found', __( 'There is no file with this ID in the media library. List the media for the current IDs.', 'leitvia-studio' ), 404, 'id', array( 'post' => $id ), 'leitvia/list-media' );
		}
		$source = (string) get_attached_file( $id );
		// wp_attachment_is_image() knows raster formats only, so an SVG is refused like any other file.
		if ( ! wp_attachment_is_image( $id ) || ! is_file( $source ) ) {
			return Block_Edit::invalid( 'type', __( 'Only images of the media library in JPEG, PNG, GIF, WebP or AVIF can be cropped, no SVG or other file.', 'leitvia-studio' ), array( 'post' => $id ) );
		}
		$box = array();
		foreach ( array( 'x', 'y', 'width', 'height' ) as $key ) {
			$box[ $key ] = (float) ( $input[ $key ] ?? 0 );
		}
		// A small tolerance, so 33.3 and 66.7 still end at the edge.
		if ( $box['width'] <= 0 || $box['height'] <= 0 || min( $box['x'], $box['y'] ) < 0 || $box['x'] + $box['width'] > 100.000001 || $box['y'] + $box['height'] > 100.000001 ) {
			return Block_Edit::invalid( 'rectangle', __( 'The rectangle must lie within the image: x, y, width and height in percent from 0 to 100, width and height above 0, x plus width and y plus height at most 100.', 'leitvia-studio' ), array( 'post' => $id ) );
		}
		$suffix = trim( (string) ( $input['title_suffix'] ?? '' ) );
		$title  = (string) get_post_field( 'post_title', $id, 'raw' );
		$title  = ( '' !== $title ? $title : (string) pathinfo( $source, PATHINFO_FILENAME ) ) . ' (' . ( '' !== $suffix ? $suffix : __( 'cropped', 'leitvia-studio' ) ) . ')';
		$alt    = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		$square = empty( $input['square'] ) ? 0 : max( 1, (int) ( $input['min_size'] ?? 0 ) );
		if ( $square && ! function_exists( 'imagecreatefromstring' ) ) {
			return Block_Edit::invalid( 'square', __( 'This server has no GD image library, so a square image with a margin cannot be made. Upload a square image instead.', 'leitvia-studio' ), array( 'post' => $id ) );
		}
		return array(
			'area'   => 'content',
			'target' => array(
				'post'      => 0,
				'post_type' => 'attachment',
			),
			'record' => true,
			'change' => static function ( array $state ) use ( $source, $box, $alt, $title, $square ) {
				$failed = Rejection::make( 'leitvia_execution_failed', __( 'The image could not be cropped; nothing was changed. Try again later.', 'leitvia-studio' ), 500, 'execution', array(), '', 'never' );
				$editor = wp_get_image_editor( $source );
				if ( is_wp_error( $editor ) ) {
					return $failed;
				}
				$size   = $editor->get_size();
				$left   = (int) round( $size['width'] * $box['x'] / 100 );
				$top    = (int) round( $size['height'] * $box['y'] / 100 );
				$width  = max( 1, min( $size['width'] - $left, (int) round( $size['width'] * $box['width'] / 100 ) ) );
				$height = max( 1, min( $size['height'] - $top, (int) round( $size['height'] * $box['height'] / 100 ) ) );
				$temp   = get_temp_dir();
				$saved  = $editor->crop( $left, $top, $width, $height );
				$saved  = is_wp_error( $saved ) ? $saved : $editor->save( $temp . wp_unique_filename( $temp, wp_basename( $editor->generate_filename( 'crop' ) ) ) );
				if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
					return $failed;
				}
				$files = Packages::filesystem();
				$bytes = $files ? $files->get_contents( (string) $saved['path'] ) : false;
				wp_delete_file( (string) $saved['path'] );
				$name = pathinfo( $source, PATHINFO_FILENAME ) . '-crop.' . pathinfo( (string) $saved['path'], PATHINFO_EXTENSION );
				if ( $square && false !== $bytes ) {
					$bytes = self::square( (string) $bytes, $square );
					$name  = pathinfo( $source, PATHINFO_FILENAME ) . '-square.png';
				}
				$type = false === $bytes ? null : Packages::image_type( $bytes, $name );
				return $type ? self::new_media( $state, $type['name'], (string) $bytes, $type['type'], $alt, $title ) : $failed;
			},
		);
	}

	/**
	 * An image centred on a transparent square PNG as wide as its longer side, at least $min pixels: the margin for a
	 * site icon from a logo that is not square. The image keeps its size, it is never scaled. GD, as WP_Image_Editor
	 * cannot widen the canvas.
	 *
	 * @param string $bytes Image file content.
	 * @param int    $min   Least width and height in pixels.
	 * @return string|false PNG file content, false when GD cannot read or write it.
	 */
	public static function square( string $bytes, int $min ) {
		$image = imagecreatefromstring( $bytes );
		if ( false === $image ) {
			return false;
		}
		$width  = imagesx( $image );
		$height = imagesy( $image );
		$side   = max( $width, $height, $min );
		if ( $side < 1 ) {
			return false;
		}
		$canvas = imagecreatetruecolor( $side, $side );
		imagealphablending( $canvas, false );
		imagesavealpha( $canvas, true );
		imagefill( $canvas, 0, 0, (int) imagecolorallocatealpha( $canvas, 0, 0, 0, 127 ) );
		imagealphablending( $canvas, true );
		imagecopy( $canvas, $image, intdiv( $side - $width, 2 ), intdiv( $side - $height, 2 ), 0, 0, $width, $height );
		ob_start();
		$done = imagepng( $canvas );
		$png  = (string) ob_get_clean();
		return $done ? $png : false;
	}

	/**
	 * State of a new attachment of add-media and crop-media. The file waits in the private area of packages; the
	 * pipeline moves it into the uploads folder only when it writes the attachment.
	 *
	 * @param array<string, mixed> $state State.
	 * @param string               $name  File name.
	 * @param string               $bytes File content.
	 * @param string               $type  MIME type.
	 * @param string               $alt   Alt text.
	 * @param string               $title Title, '' for the file name.
	 * @param array<string, mixed> $extra post_excerpt and meta_input of a video.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function new_media( array $state, string $name, string $bytes, string $type, string $alt, string $title, array $extra = array() ) {
		$path = Packages::stash_file( $name, $bytes );
		if ( '' === $path ) {
			return Rejection::make( 'leitvia_execution_failed', __( 'The file could not be saved; nothing was changed. Try again later.', 'leitvia-studio' ), 500, 'execution', array(), '', 'never' );
		}
		$image = str_starts_with( $type, 'image/' );
		$size  = $image ? wp_getimagesize( $path ) : false;
		// The pipeline sets the file path of the metadata when it moves the file into the uploads folder, and core's
		// metadata (sizes of an image, length of a video) after the write.
		$meta = $image ? array(
			'width'  => (int) ( $size[0] ?? 0 ),
			'height' => (int) ( $size[1] ?? 0 ),
		) : array();
		return array(
			'post_title'     => '' !== $title ? $title : (string) pathinfo( $name, PATHINFO_FILENAME ),
			'post_status'    => 'inherit',
			'post_mime_type' => $type,
			'file'           => $path,
			'meta_input'     => array_filter(
				array(
					'_wp_attachment_image_alt' => $alt,
					'_wp_attachment_metadata'  => $meta,
				) + (array) ( $extra['meta_input'] ?? array() )
			),
		) + array_diff_key( $extra, array( 'meta_input' => true ) ) + $state;
	}

	/**
	 * Markup and display data of a pattern by slug or block:<ID>, or a rejection for an unknown or deprecated one. name
	 * is the metadata.patternName of its sections: the slug, or core/block/<ID> as core names a Lab pattern.
	 *
	 * @param string $ref        Slug of a registered pattern or block:<ID>.
	 * @param bool   $deprecated Whether to reject deprecated patterns.
	 * @return array{ref: string, id: int, name: string, title: string, content: string}|\WP_Error
	 */
	public static function pattern( string $ref, bool $deprecated = true ) {
		$id      = preg_match( '/^block:([1-9]\d*)$/D', $ref, $match ) ? (int) $match[1] : 0;
		$pattern = $id ? null : \WP_Block_Patterns_Registry::get_instance()->get_registered( $ref );
		$post    = $id && 'wp_block' === get_post_type( $id ) && Scope::readable( $id ) ? get_post( $id ) : null;
		if ( ! $pattern && ! $post ) {
			return Rejection::make( 'leitvia_unknown_pattern', __( 'There is no pattern with this name. List the patterns and use one of them.', 'leitvia-studio' ), 404, 'pattern', array( 'pattern' => $ref ), 'leitvia/list-patterns' );
		}
		$lab = $id ? 'block:' . $id : 'pattern:' . $ref;
		if ( $deprecated && 'deprecated' === Status::own( $lab ) ) {
			$replacement = $id ? (string) get_post_meta( $id, '_leitvia_lab_replaced_by', true ) : (string) ( leitvia_studio_contract()->pattern( $ref )['docs']['replacedBy'] ?? '' );
			return Rejection::make( 'leitvia_deprecated_pattern', __( 'The pattern is deprecated. Use its replacement instead.', 'leitvia-studio' ), 422, 'deprecated', array( 'pattern' => $ref ), 'leitvia/get-pattern', 'once', array( 'replaced_by' => (string) preg_replace( '/^pattern:/', '', $replacement ) ) );
		}
		return array(
			'ref'     => $ref,
			'id'      => $post ? $post->ID : 0,
			'name'    => $post ? 'core/block/' . $post->ID : $ref,
			'title'   => $post ? html_entity_decode( $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : (string) ( $pattern['title'] ?? '' ),
			'content' => $post ? $post->post_content : Block_Edit::pattern_content( $ref ),
		);
	}

	/**
	 * Markup with block edits applied in order. One edit that fails rejects them all: the first failure is the rejection,
	 * with the index of its edit, and data.errors lists it with those of the edits after it. A failed edit changes
	 * nothing, further edits of its block are skipped, and the look ahead ends at a change of structure, which moves
	 * path IDs, or at MAX_ERRORS.
	 *
	 * @param string               $content Markup.
	 * @param array<mixed>         $edits   Edits with block and the changes.
	 * @param array<string, mixed> $target  Target for rejections.
	 * @return string|\WP_Error
	 */
	public static function edit( string $content, array $edits, array $target ) {
		$anchors = array();
		$notices = array();
		$first   = null;
		$errors  = array();
		foreach ( array_values( $edits ) as $index => $edit ) {
			$block     = (string) ( $edit['block'] ?? '' );
			$structure = array_filter( array_intersect_key( (array) $edit, array_flip( array( 'remove', 'repeat', 'insert', 'move', 'replace', 'wrap', 'unwrap' ) ) ) );
			if ( $first && $structure ) {
				break;
			}
			if ( in_array( $block, array_column( $errors, 'block' ), true ) ) {
				continue;
			}
			$anchors = array_merge( $anchors, Block_Edit::anchors( (array) $edit ), Block_Edit::anchors( (array) ( $edit['insert'] ?? array() ) ), Block_Edit::anchors( (array) ( $edit['replace'] ?? array() ) ) );
			$change  = array_intersect_key( (array) $edit, array_flip( self::CHANGES ) );
			// New cells in a pattern section: the caption of the pattern is sample text about its sample table (source,
			// date), so it goes unless the edit names one.
			if ( ( isset( $target['pattern'] ) || isset( $target['block'] ) ) && isset( $change['table'] ) && ! array_key_exists( 'caption', $change ) && ! isset( $change['table']['caption'] ) ) {
				$change['caption'] = '';
			}
			if ( $structure && ( $change || count( $structure ) > 1 ) ) {
				return Block_Edit::invalid( 'structure', __( 'An edit with remove, repeat, insert, move, replace, wrap or unwrap changes nothing else. Send them and text changes as edits of their own.', 'leitvia-studio' ), $target + array( 'block' => $block ) );
			}
			if ( isset( $edit['insert']['position'] ) || isset( $edit['replace']['position'] ) ) {
				return Block_Edit::invalid( 'structure', __( 'position stands next to insert, not inside it: {"block": "<ID>", "insert": {"block": "core/paragraph", "text": "…"}, "position": "before"}. A list takes its entries as inner, one core/list-item with text each.', 'leitvia-studio' ), $target + array( 'block' => $block ) );
			}
			// replace is an insert right after the block and its removal, so both rules apply.
			// Anchors count on the result of all edits (below), so one moves from a block to another in any order.
			$changed = match ( true ) {
				isset( $edit['position'] ) && ! isset( $structure['insert'] ) && ! isset( $structure['move'] ) => Block_Edit::invalid( 'structure', __( 'position goes with insert or move only.', 'leitvia-studio' ), $target + array( 'block' => $block ) ),
				isset( $structure['replace'] ) => Block_Edit::structure( $content, $block, array( 'insert' => $structure['replace'] ), $target, false ),
				(bool) $structure              => Block_Edit::structure( $content, $block, $structure + array_intersect_key( (array) $edit, array( 'position' => true ) ), $target, false ),
				default                        => Block_Edit::apply( $content, $block, $change, $target, false ),
			};
			$changed = isset( $structure['replace'] ) && ! is_wp_error( $changed ) ? Block_Edit::structure(
				$changed,
				$block,
				array(
					'remove'  => true,
					'replace' => true,
				),
				$target,
				false
			) : $changed;
			// Each edit starts its own notices; the answer names those of all, such as the ID of a group of wrap.
			$notices = array_merge( $notices, Block_Edit::notices() );
			Block_Edit::notices( $notices );
			if ( ! is_wp_error( $changed ) ) {
				$content = $changed;
				continue;
			}
			// The edits of one call are one write: the first that fails stops all of them, and the rejection names it.
			if ( ! $first ) {
				$first = $changed;
				$first->add_data( array( 'edit' => $index ) + (array) $first->get_error_data() );
			}
			$errors[] = array(
				'edit'    => $index,
				'block'   => $block,
				'message' => $changed->get_error_message(),
			);
			if ( $structure || count( $errors ) >= self::MAX_ERRORS ) {
				break;
			}
		}
		if ( $first ) {
			$first->add_data( array( 'errors' => $errors ) + (array) $first->get_error_data() );
			return $first;
		}
		return $anchors ? Block_Edit::unique_anchors( $content, $anchors, $target ) : $content;
	}

	/**
	 * Markup with metadata.patternName on every root block, as the editor sets it on insert; '' leaves it unchanged.
	 *
	 * @param string $content Markup.
	 * @param string $name    Pattern slug, or core/block/<ID> for a Lab pattern.
	 */
	public static function name_sections( string $content, string $name ): string {
		if ( '' === $name ) {
			return $content;
		}
		$blocks = parse_blocks( $content );
		foreach ( $blocks as $index => $block ) {
			if ( null !== $block['blockName'] ) {
				$meta                                  = is_array( $block['attrs']['metadata'] ?? null ) ? $block['attrs']['metadata'] : array();
				$blocks[ $index ]['attrs']['metadata'] = array( 'patternName' => $name ) + $meta;
			}
		}
		return serialize_blocks( $blocks );
	}

	/**
	 * Bytes of Base64 image data, false when it is not valid Base64. Uses the strict decoder of sodium (in PHP, or the
	 * polyfill WordPress ships); the data is an image, never code.
	 *
	 * @param string $data Base64 data.
	 * @return string|false
	 */
	private static function decode( string $data ) {
		try {
			return sodium_base642bin( $data, SODIUM_BASE64_VARIANT_ORIGINAL );
		} catch ( \SodiumException $e ) {
			return false;
		}
	}

	/**
	 * Bytes of a file of this site behind a URL, read from disk; leitvia_foreign_host for other hosts. Nothing is
	 * requested over HTTP. Only the uploads of this site, themes, plugins and wp-includes count: in a network the
	 * uploads of the other sites share host and content folder, and the private folder of change packages stays closed.
	 *
	 * @param string $url URL.
	 * @return string|\WP_Error
	 */
	private static function local_file( string $url ) {
		if ( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return self::remote_image( $url );
		}
		$path    = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$uploads = wp_upload_dir( null, false );
		// The main site of a network keeps the uploads of the other sites below its own, in sites/<ID>.
		$closed = array_filter( array( realpath( $uploads['basedir'] . '/' . Packages::PRIVATE_DIR ), realpath( $uploads['basedir'] . '/' . Packages::LEGACY_PRIVATE_DIR ), is_multisite() ? realpath( $uploads['basedir'] . '/sites' ) : false ) );
		foreach ( array(
			$uploads['basedir']     => $uploads['baseurl'],
			get_theme_root()        => get_theme_root_uri(),
			WP_PLUGIN_DIR           => plugins_url(),
			ABSPATH . 'wp-includes' => includes_url(),
		) as $dir => $base ) {
			$prefix = untrailingslashit( (string) wp_parse_url( $base, PHP_URL_PATH ) ) . '/';
			if ( ! str_starts_with( $path, $prefix ) ) {
				continue;
			}
			$file = realpath( trailingslashit( $dir ) . substr( $path, strlen( $prefix ) ) );
			$root = realpath( $dir );
			if ( ! $file || ! $root || ! str_starts_with( $file, trailingslashit( $root ) ) || ! is_file( $file ) || ! is_readable( $file ) ) {
				continue;
			}
			foreach ( $closed as $folder ) {
				if ( str_starts_with( $file, trailingslashit( $folder ) ) ) {
					continue 2;
				}
			}
			return (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of this site.
		}
		return Block_Edit::invalid( 'url', __( 'The URL does not point to a file of this site.', 'leitvia-studio' ) );
	}

	/**
	 * An image of another host, fetched once by the server so the content can load it from this site instead (DSGVO:
	 * the visitor's browser then asks no other host). Only https, only public addresses (the safe request of WordPress
	 * refuses local and private ones, redirects included), up to 5 MB and only an image; other files of other hosts stay
	 * refused. readme.txt names it under External services.
	 *
	 * @param string $url Address of the image.
	 * @return string|\WP_Error Bytes of the image.
	 */
	private static function remote_image( string $url ) {
		$foreign = Rejection::make( 'leitvia_foreign_host', __( 'From other hosts only images are fetched, over https, up to 5 MB. Send other files as Base64 data instead.', 'leitvia-studio' ), 422, 'foreign_host', array(), '', 'once' );
		if ( ! str_starts_with( $url, 'https://' ) ) {
			return $foreign;
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 15,
				'redirection'         => 3,
				'limit_response_size' => self::MAX_MEDIA_BYTES + 1,
			)
		);
		$bytes    = is_wp_error( $response ) || 200 !== (int) $response['response']['code'] ? '' : (string) $response['body'];
		$name     = sanitize_file_name( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		if ( '' === $bytes || strlen( $bytes ) > self::MAX_MEDIA_BYTES || ! Packages::image_type( $bytes, '' !== $name ? $name : 'image' ) ) {
			return $foreign;
		}
		return $bytes;
	}

	/**
	 * Image block markup for the alt text check; empty alt without the decorative mark leaves the attribute out.
	 *
	 * @param string $name       File name.
	 * @param string $alt        Alt text.
	 * @param bool   $decorative Whether the image is decorative.
	 */
	public static function image_markup( string $name, string $alt, bool $decorative ): string {
		$attrs = $decorative ? ' {"metadata":{"leitviaDecorative":true}}' : '';
		$alt   = '' !== $alt || $decorative ? ' alt="' . esc_attr( $alt ) . '"' : '';
		return '<!-- wp:image' . $attrs . ' --><figure class="wp-block-image"><img src="' . esc_url( content_url( $name ) ) . '"' . $alt . '/></figure><!-- /wp:image -->';
	}
}
