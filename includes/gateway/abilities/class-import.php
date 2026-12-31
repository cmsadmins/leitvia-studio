<?php
/**
 * Ability leitvia/import-post: one post, page or entry of another site, with its HTML turned into core blocks.
 *
 * @package LeitviaStudio
 */

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- properties of the DOM extension.

namespace LeitviaStudio\Gateway\Abilities;

use LeitviaStudio\Gateway\Abilities;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Outline;
use LeitviaStudio\Gateway\Rejection;
use LeitviaStudio\News\Modified;

defined( 'ABSPATH' ) || exit;

/**
 * For migrations: an agent reads a post of the old site (its address, title, date, author, terms, HTML) and hands it
 * over in one call. The HTML becomes core blocks (paragraph, heading, list, quote, image, table, code, separator,
 * columns, buttons, embed); shortcodes of WPBakery and Impreza become blocks where they hold text, links or images,
 * any other shortcode leaves only its text, and none stays in the content. Images of the old site are loaded into the
 * media library once (the source address is kept on the attachment, so a second import reuses them), links to the old
 * host become paths of this site, heading levels close their gaps below the title. Everything that does not carry over
 * is in the report.
 *
 * The source address is the key: a second call with the same source updates the post it created (through
 * leitvia/update-content) instead of creating another one, so the call is idempotent. The write itself runs through
 * leitvia/create-content or leitvia/update-content and their checks, autonomy and packages; only the images enter the
 * library before, as the writes need their IDs. Images come only from the host of the source and the hosts named in
 * media_hosts, through the safe HTTP API of core (no local or private addresses), up to 5 MB, JPEG, PNG, GIF, WebP or
 * AVIF. One call loads at most MAX_IMAGES new images: a longer post writes nothing and answers with report.action
 * continue, and the same call again goes on after the last image loaded, so a post never lands with gaps. Images in
 * lists, galleries and links count as well; report.images compares the images of the source with those placed. With
 * dry_run nothing is loaded or written: the result shows the block markup and the report.
 *
 * The filter leitvia_studio_import_content lets an add-on convert the HTML itself, for example a reader for a page
 * builder: it gets null, the HTML and the input, and returns block markup or null.
 */
final class Import {

	/**
	 * Name of the ability.
	 */
	public const NAME = 'leitvia/import-post';

	/**
	 * Meta key with the source address, on imported posts and images.
	 */
	public const SOURCE_META = '_leitvia_import_source';

	/**
	 * Meta key with the date of the last change on the old site, on imported posts; see keep_modified().
	 */
	public const MODIFIED_META = '_leitvia_import_modified';

	/**
	 * Option with the keep_absolute prefixes of every import: paths of a link plugin, never posts of the site.
	 */
	public const KEEP_ABSOLUTE_OPTION = 'leitvia_studio_keep_absolute';

	/**
	 * Most images one call loads.
	 */
	private const MAX_IMAGES = 30;

	/**
	 * Seconds after which one call starts no further image: with the 30 seconds one download may take, the answer comes
	 * before a client gives up after a minute.
	 */
	private const SECONDS = 25;

	/**
	 * Largest image file.
	 */
	private const MAX_BYTES = 5 * MB_IN_BYTES;

	/**
	 * Types of an image the import loads.
	 */
	public const IMAGE_TYPES = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' );

	/**
	 * Types of a document a link of the source names that the import loads: PDF and office documents.
	 */
	public const DOCUMENT_TYPES = array( 'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/vnd.oasis.opendocument.text', 'application/vnd.oasis.opendocument.spreadsheet', 'application/vnd.oasis.opendocument.presentation' );

	/**
	 * Types of a video the import loads.
	 */
	public const VIDEO_TYPES = array( 'video/mp4', 'video/webm', 'video/ogg', 'video/quicktime' );

	/**
	 * Types a file of each kind of media() may have.
	 */
	private const KIND_TYPES = array(
		'image' => self::IMAGE_TYPES,
		'file'  => self::DOCUMENT_TYPES,
		'video' => self::VIDEO_TYPES,
	);

	/**
	 * IDs kept free above the next ID of the site for what an import writes before its post: images, packages.
	 */
	private const ID_RESERVE = 50;

	/**
	 * File extensions of such documents in a link.
	 */
	private const DOCUMENTS = '/\.(?:pdf|docx?|xlsx?|pptx?|odt|ods|odp)$/i';

	/**
	 * Inline markup kept inside a paragraph, heading, list item or cell.
	 */
	private const INLINE = array(
		'a'      => array(
			'href'  => true,
			'title' => true,
			'rel'   => true,
		),
		'strong' => array(),
		'b'      => array(),
		'em'     => array(),
		'i'      => array(),
		'br'     => array(),
		'code'   => array(),
		'sub'    => array(),
		'sup'    => array(),
		's'      => array(),
		'mark'   => array(),
		'abbr'   => array( 'title' => true ),
	);

	/**
	 * Tokens of rel a link keeps: what search engines and browsers read (partner links, user content, no opener).
	 */
	private const REL = array( 'sponsored', 'nofollow', 'ugc', 'noopener', 'noreferrer' );

	/**
	 * Elements that stay inside the text around them.
	 */
	private const INLINE_TAGS = array( 'a', 'abbr', 'b', 'big', 'br', 'cite', 'code', 'del', 'dfn', 'em', 'font', 'i', 'ins', 'kbd', 'label', 'mark', 'q', 's', 'samp', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'time', 'tt', 'u', 'var' );

	/**
	 * Elements that are no text of the page.
	 */
	private const FOREIGN = array( 'script', 'style', 'noscript', 'form', 'input', 'select', 'textarea', 'button', 'object', 'embed', 'svg', 'canvas', 'audio', 'template' );

	/**
	 * Elements no text of a block holds, wherever the source has them: they become blocks of their own (split()).
	 */
	private const MEDIA = array( 'img', 'iframe', 'video', 'audio', 'object', 'embed', 'figure' );

	/**
	 * Shortcodes of the builders that are presentation only: spacing, icons, sharing buttons.
	 */
	private const DROPPED = array( 'vc_empty_space', 'us_separator', 'vc_icon', 'us_icon', 'vc_raw_js', 'us_sharing', 'vc_widget_sidebar', 'us_socials' );

	/**
	 * Shortcodes of core, also when the site that imports does not register them.
	 */
	private const CORE_SHORTCODES = array( 'caption', 'wp_caption', 'gallery', 'playlist', 'audio', 'video', 'embed' );

	/**
	 * Shortcodes of page builders and common plugins of the old site: WPBakery, Impreza, Divi, Avada, Enfold,
	 * Cornerstone, Themify, Shortcodes Ultimate, Flatsome, Beaver Builder, Elementor templates, sliders and forms.
	 */
	private const BUILDER = '/^(?:(?:vc|us|et_pb|fusion|av|cs|themify|su|ux|fl_builder|mk|tatsu|qode|edgtf|mkdf)_[\w-]+|elementor-template|rev_slider|layerslider|contact-form-7|contact-form|gravityform|wpforms|ninja_form|fluentform|mc4wp_form)$/';

	/**
	 * Headings that open the questions of an FAQ part, at the start of the heading text, any case.
	 */
	public const FAQ_TITLES = '/^(?:faqs?|frequently asked questions|questions and answers|common questions|häufige fragen|häufig gestellte fragen|fragen und antworten|fragen & antworten)(?!\p{L})/iu';

	/**
	 * Report of the call.
	 *
	 * @var array<string, mixed>
	 */
	private array $report = array(
		'media'       => array(),
		'unmapped'    => array(),
		'dropped'     => array(),
		'removed'     => array(),
		'headings'    => array(),
		'missing_alt' => array(),
		'links'       => 0,
	);

	/**
	 * Last heading level, for closing gaps.
	 *
	 * @var int
	 */
	private int $level = 1;

	/**
	 * Images loaded in this call.
	 *
	 * @var int
	 */
	private int $loaded = 0;

	/**
	 * Time the first image was asked for, 0 before.
	 *
	 * @var float
	 */
	private float $started = 0.0;

	/**
	 * Images left for the next call, as this one reached MAX_IMAGES or SECONDS.
	 *
	 * @var int
	 */
	private int $deferred = 0;

	/**
	 * Images the dry run would load: neither in the library nor loaded.
	 *
	 * @var int
	 */
	private int $unloaded = 0;

	/**
	 * Count of img elements without an address (no src, no data-src), reported each and not counted as found.
	 *
	 * @var int
	 */
	private int $no_address = 0;

	/**
	 * Images of the content so far, for the place a report names.
	 *
	 * @var int
	 */
	private int $image_count = 0;

	/**
	 * Name of an empty anchor (<a id> or <a name>) right before the next heading, which takes it as its anchor.
	 *
	 * @var string
	 */
	private string $anchor = '';

	/**
	 * Anchors that headings took.
	 *
	 * @var array<string, true>
	 */
	private array $anchors = array();

	/**
	 * Media lift() took out of a text that has no place for them, until lifted() turns them into blocks.
	 *
	 * @var \DOMElement[]
	 */
	private array $lifted = array();

	/**
	 * Elements that became a block or a line of the report: a nested table or a caption is read twice, its media come once.
	 *
	 * @var \SplObjectStorage<\DOMElement, true>
	 */
	private \SplObjectStorage $placed;

	/**
	 * A converter for one source.
	 *
	 * @param string                $source  Address of the source post.
	 * @param string[]              $hosts   Hosts images may come from.
	 * @param bool                  $fetch   Whether images are loaded into the library.
	 * @param array<string, string> $images  Source attachment ID => image address, for image shortcodes.
	 * @param bool                  $preview Whether images that are not loaded keep their source address (dry run).
	 * @param string[]              $absolute Path prefixes on the source host whose links stay absolute (keep_absolute).
	 */
	public function __construct( private string $source, private array $hosts, private bool $fetch, private array $images = array(), private bool $preview = false, private array $absolute = array() ) {
		$this->placed = new \SplObjectStorage();
	}

	/**
	 * Registers the ability. Runs on leitvia_studio_init.
	 */
	public static function register(): void {
		// After Modified::keep(), which looks after published posts.
		add_filter( 'wp_insert_post_data', array( self::class, 'keep_modified' ), 100, 2 );
		$text = static fn( int $max, string $description = '' ): array => array(
			'type'      => 'string',
			'maxLength' => $max,
		) + ( '' === $description ? array() : array( 'description' => $description ) );
		leitvia_studio()->registry( 'abilities' )->register(
			self::NAME,
			array(
				'args'  => array(
					'label'               => __( 'Import post', 'leitvia-studio' ),
					'description'         => __( 'Imports one post, page or entry of the content model from another site for a migration: source is its old address, content its HTML, which becomes core blocks; page builder shortcodes become blocks, images of the source host are loaded once. A second call with the same source updates that post. The write follows leitvia/create-content or leitvia/update-content; dry_run shows markup and report without writing.', 'leitvia-studio' ),
					'input_schema'        => array(
						'type'                 => 'object',
						'properties'           => array(
							'source'           => array(
								'type'        => 'string',
								'format'      => 'uri',
								'maxLength'   => 2000,
								'description' => __( 'Address of the post on the old site, http or https; the key that makes a second import update the same post.', 'leitvia-studio' ),
							),
							'post_type'        => $text( 40, __( 'post, page or a post type of the content model.', 'leitvia-studio' ) ),
							'title'            => array(
								'type'        => 'string',
								'minLength'   => 1,
								'maxLength'   => 200,
								'description' => __( 'Title of the post on the old site, without the name of the site.', 'leitvia-studio' ),
							),
							'content'          => $text( 500000, __( 'HTML of the post as the old site stores it, shortcodes included.', 'leitvia-studio' ) ),
							'excerpt'          => $text( 1000 ),
							// As WordPress stores it (sanitize_title()), percent encoding included; without it the slug of source.
							'slug'             => array(
								'type'      => 'string',
								'maxLength' => 200,
								'pattern'   => '^(?:[a-z0-9_-]|%[0-9a-f]{2})+$',
							),
							'date'             => Content::date_schema(),
							'modified'         => array(
								'description' => __( 'Time of the last change on the old site, in the form of date and not in the future. A new post keeps it, also as a draft or in a change package, until its words change. It never lies before date: then the post shows date, and report.modified says so. To publish a draft later with both, send date again with the status. A second import leaves the time of the post alone.', 'leitvia-studio' ),
							) + Content::date_schema(),
							'comment_status'   => Content::comment_status_schema(),
							'status'           => array(
								'type' => 'string',
								'enum' => array( 'draft', 'pending', 'publish' ),
							),
							'author'           => array(
								'type'        => array( 'integer', 'string' ),
								'description' => __( 'User ID, login or email of an existing user of this site; without a match the post belongs to the user who writes it and report.author says so.', 'leitvia-studio' ),
							),
							'author_name'      => array(
								'type'        => 'string',
								'minLength'   => 1,
								'maxLength'   => 100,
								'description' => __( 'Name of an author of the old site who has no account here, as the old site showed it: the post shows it as its author name and in its structured data (Person), and no user is created. Written on every import, so a second one can add or correct it; leitvia/update-content takes it too.', 'leitvia-studio' ),
							),
							'author_page'      => Content::author_page_schema(),
							// Post ID on the old site, kept for a new post when free; no description, so no string for the catalogs.
							'id'               => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'parent'           => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'parent_source'    => array(
								'type'        => 'string',
								'format'      => 'uri',
								'maxLength'   => 2000,
								'description' => __( 'Old address of the parent, imported before with leitvia/import-post or waiting in the open package with the same package key; instead of parent. Without such a parent the import is rejected, never placed at the top level. A second import with it moves the post under that parent.', 'leitvia-studio' ),
							),
							'terms'            => Content::terms_schema(),
							'primary_category' => Content::primary_schema(),
							'kind'             => array(
								'type'        => 'string',
								'enum'        => Build::PAGE_KINDS,
								'description' => __( 'Kind of an imported page, such as imprint or privacy for a legal text, as leitvia/compose-page sets it. A legal kind keeps the page at suggest: the import waits in a change package for a person.', 'leitvia-studio' ),
							),
							'featured_image'   => array(
								'type'                 => 'object',
								'properties'           => array(
									'url'     => array(
										'type'        => 'string',
										'format'      => 'uri',
										'maxLength'   => 2000,
										'description' => __( 'Address of the image on the old site.', 'leitvia-studio' ),
									),
									'alt'     => $text( 500 ),
									'caption' => $text( 1000, __( 'Caption of the image in the media library, such as a photo credit: text with a, em and strong. Only an image this call loads gets it; for one that is in the library already report.caption_kept names the text, and leitvia/set-alt-text sets it.', 'leitvia-studio' ) ),
								),
								'required'             => array( 'url' ),
								'additionalProperties' => false,
							),
							'images'           => array(
								'type'                 => 'object',
								'additionalProperties' => array(
									'type'      => 'string',
									'format'    => 'uri',
									'maxLength' => 2000,
								),
								'description'          => __( 'Attachment ID on the old site => address of that image, for image shortcodes such as vc_single_image image="123".', 'leitvia-studio' ),
							),
							'media_hosts'      => array(
								'type'        => 'array',
								'maxItems'    => 5,
								'items'       => $text( 253 ),
								'description' => __( 'More hosts images may come from, such as the CDN of the old site.', 'leitvia-studio' ),
							),
							'keep_absolute'    => array(
								'type'        => 'array',
								'maxItems'    => 20,
								'items'       => array(
									'type'      => 'string',
									'maxLength' => 200,
									'pattern'   => '^/[^\\s?#]*/$',
								),
								'description' => __( 'Path prefixes on the source host whose links stay absolute addresses of the old site instead of paths here, such as /go/ or /recommends/ of an affiliate plugin whose redirects do not exist on this site. Each starts and ends with /; a path matches when it starts with the prefix exactly, case included, so /go/ takes /go/kettle but not /go or /Go/. The import keeps them for the site, so leitvia/repair-links and leitvia/audit-site treat such paths as targets once the domain moves here.', 'leitvia-studio' ),
							),
							'strip'            => array(
								'type'        => 'array',
								'maxItems'    => 20,
								'items'       => array(
									'type'      => 'string',
									'maxLength' => 100,
									'pattern'   => '^[a-z0-9_-]+$',
								),
								'description' => __( 'CSS classes of insertions of an ad or another plugin in the HTML, such as ad-slot: every element with one of them goes with all its content before the conversion, and its images do not count. report.stripped counts the removed elements per class.', 'leitvia-studio' ),
							),
							'seo'              => array(
								'type'                 => 'object',
								'properties'           => array(
									'title'       => $text( 200 ),
									'description' => $text( 500 ),
									'schema_type' => array(
										'type'        => 'string',
										'enum'        => Seo::SCHEMA_TYPES,
										'description' => __( 'Type of the page in structured data, as schema_type of leitvia/update-seo.', 'leitvia-studio' ),
									),
								),
								'additionalProperties' => false,
								'description'          => __( 'SEO title and meta description of the old site, written as by leitvia/update-seo.', 'leitvia-studio' ),
							),
							'faq'              => array(
								'type'        => 'boolean',
								'default'     => true,
								'description' => __( 'Turns the FAQ part of the post into the block leitvia/faq with FAQPage structured data: after a heading such as FAQ or Frequently asked questions, each question as a heading one level below it or a paragraph in bold, its answer the paragraphs and lists up to the next question; report.faq counts the questions. false keeps headings and paragraphs.', 'leitvia-studio' ),
							),
							'dry_run'          => array( 'type' => 'boolean' ),
							'package'          => array(
								'type'        => 'string',
								'maxLength'   => 64,
								'description' => __( 'Key of the task: every import of a migration with the same key goes into one change package.', 'leitvia-studio' ),
							),
						),
						'required'             => array( 'source', 'post_type', 'title' ),
						'additionalProperties' => false,
					),
					'output_schema'       => Abilities::write_output(),
					'permission_callback' => array( Abilities::class, 'can_use' ),
					'execute_callback'    => static fn( $input = null ) => self::execute( is_array( $input ) ? $input : array() ),
					'meta'                => array(
						'details'      => __( 'Imports one post, page or entry of the content model from another site for a migration: source is its old address, content its HTML. The HTML becomes core blocks; shortcodes of WPBakery and Impreza (vc_row, vc_column, vc_column_text, vc_single_image, vc_btn, us_text, us_btn and others with text) become blocks, every other shortcode leaves only its text. Only shortcodes count: those registered here, of core or of a known page builder or form plugin; any other text in square brackets stays, and inside pre and code nothing changes. Images of the source host (and of media_hosts) are loaded into the media library once, the featured image from featured_image.url too; links to the source host become paths of this site, links to an anchor (#part) stay, heading levels below the title close their gaps. A heading keeps its anchor as the attribute anchor: its id, or the id or name of an empty a right before it or in it; anchors no heading takes and links without an address are listed in report.unmapped. author takes a user ID, login or email of a user of this site; parent an ID or parent_source, the old address of an imported parent. A second call with the same source updates that post instead of creating a new one. The write follows leitvia/create-content or leitvia/update-content with their checks and autonomy. Script, style, noscript, template and form elements go with their content (report.removed counts them per tag); report lists the loaded images and everything that did not carry over. dry_run shows the block markup and the report without loading or writing anything; it refuses what the import refuses, such as a post type agents may not create.', 'leitvia-studio' ) . ' ' . __( 'The dry run runs every check of the import and gets the rejection the import would get, with report in its data.', 'leitvia-studio' ) . ' ' . __( 'featured_image.caption gives an image this call loads its caption in the media library (report.caption_kept names the ones left as they are), comment_status opens or closes the comments, and modified keeps the date of the last change on the old site for a new post.', 'leitvia-studio' ),
						'annotations'  => array(
							'readonly'      => false,
							'destructive'   => false,
							'idempotent'    => true,
							'openWorldHint' => true,
						),
						'long_running' => true,
						'show_in_rest' => true,
					),
				),
				'group' => 'build',
			),
			'leitvia-studio'
		);
	}

	/**
	 * Execute callback.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function execute( array $input ) {
		$source = (string) ( $input['source'] ?? '' );
		$host   = self::host( $source );
		if ( '' === $host ) {
			$error = Rejection::make( 'leitvia_invalid_input', __( 'source must be the http or https address of the post on the old site.', 'leitvia-studio' ), 422, 'source', array( 'post' => 0 ), '', 'never' );
			return Abilities::run( self::NAME, static fn() => $error, $input );
		}
		$dry   = ! empty( $input['dry_run'] );
		$hosts = array_values( array_unique( array_merge( array( $host ), array_map( 'strtolower', array_map( 'strval', (array) ( $input['media_hosts'] ?? array() ) ) ) ) ) );
		$self  = new self( $source, $hosts, ! $dry && current_user_can( 'upload_files' ), array_map( 'strval', (array) ( $input['images'] ?? array() ) ), $dry, array_map( 'strval', (array) ( $input['keep_absolute'] ?? array() ) ) );
		if ( ! $dry && ! empty( $input['keep_absolute'] ) ) {
			// Kept for the site: once the domain moves here, repair-links and the audit leave these paths alone.
			update_option( self::KEEP_ABSOLUTE_OPTION, array_slice( array_values( array_unique( array_merge( self::kept_absolute(), array_map( 'strval', (array) $input['keep_absolute'] ) ) ) ), 0, 50 ), false );
		}
		$html = $self->strip( (string) ( $input['content'] ?? '' ), array_values( array_unique( array_map( 'strval', (array) ( $input['strip'] ?? array() ) ) ) ) );
		/**
		 * Filters the block markup of imported HTML before Studio converts it; null lets Studio convert.
		 *
		 * @param string|null          $markup Block markup, null by default.
		 * @param string               $html   HTML of the source.
		 * @param array<string, mixed> $input  Input of leitvia/import-post.
		 */
		$markup  = apply_filters( 'leitvia_studio_import_content', null, $html, $input );
		$content = is_string( $markup ) ? $markup : $self->convert( $html );
		$content = is_string( $markup ) || false === ( $input['faq'] ?? true ) ? $content : $self->faq( $content );
		// Counted in the source, not by the conversion, so an image the conversion misses still shows up.
		$self->report['images'] = array(
			'found'  => self::count_images( $html ),
			'placed' => substr_count( $content, '<!-- wp:image ' ),
		);

		// An img without an address is no image found: its own entry in unmapped says so.
		$lost = $self->report['images']['found'] - $self->report['images']['placed'] - count( array_filter( $self->report['unmapped'], static fn( array $entry ): bool => 'image' === $entry['kind'] ) ) + $self->no_address;
		if ( $lost > 0 && ! $self->deferred ) {
			/* translators: %d: number of images. */
			$self->unmapped( 'image', 'img', sprintf( _n( '%d image of the source is not in the result.', '%d images of the source are not in the result.', $lost, 'leitvia-studio' ), $lost ) );
		}
		$found = self::find( $source );
		$kind  = (string) ( $input['kind'] ?? '' );
		// The ID of the old site is kept on create when it is free; the code is fixed, the report never needs a translation.
		$keep = 0;
		if ( isset( $input['id'] ) ) {
			$want = (int) $input['id'];
			$why  = match ( true ) {
				(bool) $found            => 'update',
				$want < 1                => 'invalid',
				(bool) get_post( $want ) => 'taken',
				default                  => '',
			};
			$keep               = '' === $why ? $want : 0;
			$self->report['id'] = array(
				'requested' => $want,
				'kept'      => '' === $why,
				'reason'    => $why,
			);
			// The images of this import and other writes take IDs from the next one up before the post is written (in a
			// package only when it is applied), so an ID just above it may be gone by then. One below it stays free.
			$next = self::next_id();
			if ( $keep && $next > 0 && $want >= $next && $want <= $next + $self->unloaded + $self->deferred + self::ID_RESERVE ) {
				/* translators: %d: next ID of the site. */
				$self->report['id']['warning'] = sprintf( __( 'The ID is close above the next ID of the site (%d): images and other writes may take it before this post is written, and the post then gets another ID. Apply the posts with such IDs alone and first.', 'leitvia-studio' ), $next );
			}
		}
		$modified = isset( $input['modified'] ) ? self::moment( (string) $input['modified'] ) : '';
		// The dry run refuses what the import would refuse: a kind on another type than page, a type agents may not create.
		$invalid = match ( true ) {
			'' !== $kind && 'page' !== ( $input['post_type'] ?? '' ) => Rejection::make( 'leitvia_invalid_input', __( 'Only pages have a kind.', 'leitvia-studio' ), 422, 'kind', array( 'post' => 0 ), '', 'never' ),
			isset( $input['modified'] ) && ( '' === $modified || $modified > current_time( 'mysql' ) ) => Rejection::make( 'leitvia_invalid_input', __( 'modified must be a valid date and time of the site that is not in the future.', 'leitvia-studio' ), 422, 'modified', array( 'post' => 0 ), '', 'never' ),
			$dry && ! $found => Content::invalid_type( (string) ( $input['post_type'] ?? '' ), array( 'post' => 0 ) ),
			default => null,
		};
		if ( $invalid ) {
			return Abilities::run( self::NAME, static fn() => $invalid, $input );
		}
		if ( '' !== $modified ) {
			// Fixed codes as in report.id. Old sites hold posts changed before their date: scheduled ones.
			$why = match ( true ) {
				(bool) $found => 'update',
				$modified < ( isset( $input['date'] ) ? self::moment( (string) $input['date'] ) : current_time( 'mysql' ) ) => 'before_date',
				default       => '',
			};
			$self->report['modified'] = array(
				'requested' => $modified,
				'kept'      => '' === $why,
				'reason'    => $why,
			);
			$modified                 = '' === $why ? $modified : '';
		}
		$write = array_intersect_key( $input, array_flip( array( 'title', 'excerpt', 'date', 'comment_status', 'terms', 'primary_category', 'package' ) ) );
		if ( '' !== trim( $content ) ) {
			$write['content'] = $content;
		}
		if ( isset( $input['author'] ) ) {
			$user = self::user( $input['author'] );
			if ( $user ) {
				$write['author'] = $user;
			} else {
				$self->report['author'] = __( 'No user of this site matches; the post belongs to the user who writes it. Send the name the old site showed as author_name to keep it as the author name without an account.', 'leitvia-studio' );
			}
		}
		// The name of an author without an account: public on the old site already, no user, no email, no login. It is
		// written on the first import and on every later one, so a second import can add or correct it.
		if ( isset( $input['author_name'] ) ) {
			$write['author_name'] = (string) $input['author_name'];
		}
		if ( isset( $input['author_page'] ) ) {
			$write['author_page'] = (int) $input['author_page'];
		}
		if ( isset( $input['featured_image']['url'] ) ) {
			$alt   = trim( (string) ( $input['featured_image']['alt'] ?? '' ) );
			$image = $self->media( (string) $input['featured_image']['url'], $alt );
			if ( $image ) {
				$self->add_caption( $image['id'], (string) ( $input['featured_image']['caption'] ?? '' ) );
				$write['featured_image'] = array( 'id' => $image['id'] ) + ( '' === $alt && '' === trim( (string) get_post_meta( $image['id'], '_wp_attachment_image_alt', true ) ) ? array( 'decorative' => true ) : array() );
			}
		}
		if ( $self->deferred ) {
			// A long post comes in steps: nothing is written until every image is in the library, so no step leaves a
			// post with gaps, and each repeat of the call reuses the images of the steps before.
			$images = array(
				'loaded' => $self->loaded,
				'left'   => $self->deferred,
			) + $self->report['images'];
			return Abilities::run(
				self::NAME,
				static fn(): array => array(
					'mode'   => 'unchanged',
					/* translators: 1: most new images per call, 2: images loaded by this call, 3: images left. */
					'notice' => sprintf( __( 'One call loads at most %1$d new images and stops after half a minute. This one loaded %2$d and wrote nothing; %3$d are left. Send the same call again: it reuses the images loaded so far and goes on after the last one.', 'leitvia-studio' ), self::MAX_IMAGES, $self->loaded, $self->deferred ),
					'report' => array(
						'action' => 'continue',
						'post'   => $found,
						'images' => $images,
					) + $self->report,
				),
				$input
			);
		}
		$report  = static fn(): array => $self->report;
		$parent  = (int) ( $input['parent'] ?? 0 );
		$pending = '';
		if ( isset( $input['parent_source'] ) ) {
			$parent  = self::find( (string) $input['parent_source'] );
			$pending = $parent ? '' : self::pending( (string) $input['parent_source'], (string) ( $input['package'] ?? '' ) );
			if ( ! $parent && '' === $pending ) {
				$error = Rejection::make( 'leitvia_invalid_input', __( 'No post imported here has the address in parent_source, nor does an operation of the open package with this package key. Import the parent first, in the same package or applied, then the child; without that the child would land at the top level.', 'leitvia-studio' ), 422, 'parent_source', array( 'post' => 0 ), self::NAME, 'never', array( 'parent_source' => (string) $input['parent_source'] ) );
				return Abilities::run( self::NAME, static fn() => $error, $input );
			}
		}
		if ( '' !== $pending ) {
			$self->report['parent'] = __( 'The parent waits in the same change package; the post gets it as parent when the package is applied.', 'leitvia-studio' );
		}
		if ( $found ) {
			// A second import with parent_source moves the post under its parent, for example one that landed at the top.
			$parts = Maintain::describe_update_content( array( 'post' => $found ) + $write + ( $parent && isset( $input['parent_source'] ) ? array( 'parent' => $parent ) : array() ) );
			if ( is_array( $parts ) ) {
				if ( '' !== $pending ) {
					$parts['target']['parent_source'] = $pending;
				}
				$parts['base_hash'] = Hashes::document( $found );
				if ( '' !== $kind ) {
					$parts = self::with_kind( $parts, $kind );
				}
				$parts['change'] = $self->with_seo( $parts['change'], (array) ( $input['seo'] ?? array() ), $found );
				$self->report   += array(
					'action' => 'updated',
					'post'   => $found,
				);
			}
		} else {
			$parts = Content::describe_create(
				$write + array_filter(
					array(
						'post_type' => (string) ( $input['post_type'] ?? '' ),
						'kind'      => $kind,
						'slug'      => sanitize_title( (string) ( $input['slug'] ?? basename( (string) wp_parse_url( $source, PHP_URL_PATH ) ) ) ),
						'status'    => (string) ( $input['status'] ?? '' ),
						'parent'    => $parent,
					)
				)
			);
			if ( is_array( $parts ) ) {
				$inner           = $parts['change'];
				$parts['change'] = static function ( array $state ) use ( $inner, $source, $keep, $modified ) {
					$state = $inner( $state );
					if ( is_array( $state ) ) {
						$state['meta_input'] = array( self::SOURCE_META => $source ) + ( '' === $modified ? array() : array( self::MODIFIED_META => $modified ) ) + (array) ( $state['meta_input'] ?? array() );
						if ( $keep ) {
							$state['import_id'] = $keep; // wp_insert_post writes the post under this ID.
						}
					}
					return $state;
				};
				if ( '' !== $pending ) {
					// The parent waits in the same package: applying it gives the ID this child gets as its parent.
					$parts['target']['parent_source'] = $pending;
				}
				$parts['change'] = $self->with_seo( $parts['change'], (array) ( $input['seo'] ?? array() ), 0 );
				$self->report   += array( 'action' => 'created' );
			}
		}
		if ( is_array( $parts ) ) {
			$parts['report'] = $report;
		}
		if ( $dry ) {
			// The dry run goes through every step of the write but the write itself: the checks of the content (alt text,
			// link text, headings), content safety and autonomy, so it fails where the import would fail.
			$shown = array(
				'action'  => $found ? 'update' : 'create',
				'post'    => $found,
				'content' => $content,
			);
			return Abilities::run(
				self::NAME,
				static function () use ( $parts, $input, $self, $shown ) {
					$probe  = is_array( $parts ) ? Abilities::probe( self::NAME, $parts, $input ) : $parts;
					$report = $shown + $self->report;
					if ( is_wp_error( $probe ) ) {
						$probe->add_data( array( 'report' => $report ) + (array) $probe->get_error_data() );
						return $probe;
					}
					return array(
						'mode'     => 'unchanged',
						'findings' => (array) ( $probe['findings'] ?? array() ),
						'report'   => $report,
					);
				},
				$input
			);
		}
		$result = Abilities::execute_write( self::NAME, static fn() => $parts, $input );
		// Files this call loaded stay in the library when the write is refused: the data names them for a cleanup.
		$loaded = array_column( wp_list_filter( $self->report['media'], array( 'reused' => false ) ), 'id' );
		if ( is_wp_error( $result ) && $loaded ) {
			$result->add_data( array( 'media' => $loaded ) + (array) $result->get_error_data() );
		}
		return $result;
	}

	/**
	 * Gives an imported post the date of the last change it had on the old site: when it is created, and as long as it
	 * is not published and keeps its words, so a draft published later still shows it. Filter wp_insert_post_data, where
	 * the data is slashed.
	 *
	 * @param mixed $data    Post data to save.
	 * @param mixed $postarr Data of the call, with ID on an update.
	 * @return mixed
	 */
	public static function keep_modified( $data, $postarr ) {
		if ( ! is_array( $data ) || ! is_array( $postarr ) ) {
			return $data;
		}
		$old  = empty( $postarr['ID'] ) ? null : get_post( (int) $postarr['ID'] );
		$date = (string) ( $old ? get_post_meta( $old->ID, self::MODIFIED_META, true ) : ( $postarr['meta_input'][ self::MODIFIED_META ] ?? '' ) );
		// Once the date moved on, by a change of the words or a later publication, it stays with WordPress.
		if ( '' === $date || $date < (string) ( $data['post_date'] ?? '' ) || ( $old && ( 'publish' === $old->post_status || $date !== $old->post_modified ) ) ) {
			return $data;
		}
		foreach ( array( 'post_title', 'post_excerpt', 'post_content' ) as $field ) {
			if ( $old && Modified::words( (string) $old->$field ) !== Modified::words( wp_unslash( (string) ( $data[ $field ] ?? '' ) ) ) ) {
				return $data;
			}
		}
		$data['post_modified']     = $date;
		$data['post_modified_gmt'] = get_gmt_from_date( $date );
		return $data;
	}

	/**
	 * A date of the input as Y-m-d H:i:s in the time zone of the site, '' for a day or time that does not exist.
	 *
	 * @param string $value Date as in Content::date_schema().
	 */
	private static function moment( string $value ): string {
		$date = date_create_immutable( $value, wp_timezone() );
		$text = $date ? $date->format( 'Y-m-d H:i:s' ) : '';
		return str_starts_with( $text, str_replace( 'T', ' ', $value ) ) ? $text : '';
	}

	/**
	 * The next ID the posts table gives: the higher of its auto increment and the highest ID plus one, as the auto
	 * increment some databases report is cached and others (SQLite) have no information_schema. 0 when not even the
	 * highest ID reads, so no warning guesses.
	 */
	private static function next_id(): int {
		global $wpdb;
		$max = $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One read per import with id.
		if ( null === $max && '' !== $wpdb->last_error ) {
			return 0;
		}
		$quiet = $wpdb->suppress_errors();
		$auto  = $wpdb->get_var( $wpdb->prepare( 'SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $wpdb->posts ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One read per import with id.
		$wpdb->suppress_errors( $quiet );
		return max( (int) $max + 1, (int) $auto );
	}

	/**
	 * Parts of an update of an imported page with a page kind: the meta _leitvia_page_kind, and the kind legal for a
	 * legal text, so the update waits for a person as compose-page and create-content do (Autonomy::LEGAL_PAGES).
	 *
	 * @param array<string, mixed> $parts Parts of leitvia/update-content.
	 * @param string               $kind  Page kind of Build::PAGE_KINDS.
	 * @return array<string, mixed>
	 */
	private static function with_kind( array $parts, string $kind ): array {
		$change          = $parts['change'];
		$parts['change'] = static function ( array $state ) use ( $change, $kind ) {
			$state = $change( $state );
			if ( is_array( $state ) ) {
				$state['meta_input'] = array( '_leitvia_page_kind' => $kind ) + (array) ( $state['meta_input'] ?? array() );
			}
			return $state;
		};
		if ( in_array( $kind, \LeitviaStudio\Gateway\Autonomy::LEGAL_PAGES, true ) ) {
			$parts['kinds'] = array_values( array_unique( array_merge( (array) ( $parts['kinds'] ?? array() ), array( 'legal' ) ) ) );
		}
		return $parts;
	}

	/**
	 * The change of an update with the SEO texts of the input.
	 *
	 * @param callable             $change Change.
	 * @param array<string, mixed> $seo    SEO texts.
	 * @param int                  $post   Post ID.
	 */
	private function with_seo( callable $change, array $seo, int $post ): callable {
		if ( ! $seo ) {
			return $change;
		}
		return function ( array $state ) use ( $change, $seo, $post ) {
			$state    = $change( $state );
			$warnings = array();
			$texts    = is_wp_error( $state ) ? $state : Seo::texts( $seo, array( 'post' => $post ), $warnings );
			// The texts of the live site stay as they were; what is off (length, a fact the page does not say) goes into
			// the report, the import goes on.
			$state = is_wp_error( $texts ) ? $texts : Seo::write_texts( $state, $texts, array( 'post' => $post ), $warnings );
			// The type chosen before the import, such as BlogPosting where the site marks posts as news by default.
			$state = is_wp_error( $state ) || ! isset( $seo['schema_type'] ) ? $state : Seo::write_flags( $state, array(), (string) $seo['schema_type'] );
			if ( $warnings ) {
				$this->report['seo'] = $warnings;
			}
			return $state;
		};
	}

	/**
	 * Whether posts or files of this site were imported from a host (with or without www.), the old site of a
	 * migration. The host of the site itself never counts.
	 *
	 * @param string $host Host name.
	 */
	public static function source_host( string $host ): bool {
		global $wpdb;
		$host = (string) preg_replace( '/^www\./', '', strtolower( $host ) );
		if ( '' === $host || preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) === $host ) {
			return false;
		}
		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One lookup per link that points to another host.
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s AND ( meta_value LIKE %s OR meta_value LIKE %s ) LIMIT 1",
				self::SOURCE_META,
				'%://' . $wpdb->esc_like( $host ) . '/%',
				'%://www.' . $wpdb->esc_like( $host ) . '/%'
			)
		);
	}

	/**
	 * ID of the post or image imported from a source address, 0 for none.
	 *
	 * @param string $source Source address.
	 * @param string $type   attachment for images, any for posts.
	 */
	public static function find( string $source, string $type = 'any' ): int {
		$ids = get_posts(
			array(
				'post_type'      => 'any' === $type ? Content::types() : $type,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'meta_key'       => self::SOURCE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup per import.
				'meta_value'     => $source, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * The source address when an open operation of the package with this key imports a post from it, '' otherwise.
	 *
	 * @param string $source Source address of the parent.
	 * @param string $key    Package key, '' for none.
	 */
	private static function pending( string $source, string $key ): string {
		$id = '' !== $key ? \LeitviaStudio\Gateway\Packages::find( $key ) : 0;
		foreach ( $id ? \LeitviaStudio\Gateway\Packages::operations( $id ) : array() as $entry ) {
			if ( self::NAME === ( $entry['ability'] ?? '' ) && ! isset( $entry['applied'] ) && ( $entry['state']['meta_input'][ self::SOURCE_META ] ?? '' ) === $source ) {
				return $source;
			}
		}
		return '';
	}

	/**
	 * ID of the user an author of the old site names: an ID, a login, an email or a nicename; 0 for none.
	 *
	 * @param mixed $author Author.
	 */
	private static function user( $author ): int {
		if ( is_int( $author ) || ctype_digit( (string) $author ) ) {
			$user = get_userdata( (int) $author );
			return $user ? (int) $user->ID : 0;
		}
		foreach ( array( 'login', 'email', 'slug' ) as $field ) {
			$user = get_user_by( $field, (string) $author );
			if ( $user ) {
				return (int) $user->ID;
			}
		}
		return 0;
	}

	/**
	 * The keep_absolute prefixes imports recorded for the site.
	 *
	 * @return string[]
	 */
	public static function kept_absolute(): array {
		return array_values( array_filter( array_map( 'strval', (array) get_option( self::KEEP_ABSOLUTE_OPTION, array() ) ) ) );
	}

	/**
	 * Whether a path (with or without the slashes around it) lies below a keep_absolute prefix an import recorded.
	 *
	 * @param string $path Path of a link, relative to home.
	 */
	public static function kept_path( string $path ): bool {
		$path = '/' . trim( $path, '/' ) . '/';
		foreach ( self::kept_absolute() as $prefix ) {
			if ( str_starts_with( $path, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Lower-case host of an http or https address, '' otherwise.
	 *
	 * @param string $url Address.
	 */
	private static function host( string $url ): string {
		$parts = wp_parse_url( $url );
		return is_array( $parts ) && in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ? strtolower( (string) ( $parts['host'] ?? '' ) ) : '';
	}

	/**
	 * The report of the conversion.
	 *
	 * @return array<string, mixed>
	 */
	public function report(): array {
		return $this->report;
	}

	/**
	 * HTML without the elements that carry one of the classes, with all their content: insertions of an ad or another
	 * plugin in content.rendered. report.stripped counts the removed elements per class; HTML without a match stays as
	 * it was, HTML with one comes back as equivalent HTML with its entities as they were.
	 *
	 * @param string   $html    HTML of the source.
	 * @param string[] $classes Class names.
	 */
	public function strip( string $html, array $classes ): string {
		if ( ! $classes ) {
			return $html;
		}
		$this->report['stripped'] = array_fill_keys( $classes, 0 );
		if ( ! array_filter( $classes, static fn( string $c ): bool => str_contains( $html, $c ) ) ) {
			return $html;
		}
		$doc      = new \DOMDocument();
		$internal = libxml_use_internal_errors( true );
		$amp      = '__lv' . wp_generate_password( 12, false ) . '__';
		// Every & stands in for itself through the DOM, so entities (&nbsp;, &amp;) come back as they were, never as characters.
		$doc->loadHTML( '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . str_replace( '&', $amp, $html ) . '</body></html>', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $internal );
		$body = $doc->getElementsByTagName( 'body' )->item( 0 );
		if ( ! $body ) {
			return $html;
		}
		$removed = 0;
		foreach ( iterator_to_array( $body->getElementsByTagName( '*' ) ) as $el ) {
			$hit = array_values( array_intersect( $classes, self::classes( $el ) ) );
			// An element inside one removed before went with it.
			$up = $el->parentNode;
			while ( $up && $up !== $body ) {
				$up = $up->parentNode;
			}
			if ( ! $hit || ! $up ) {
				continue;
			}
			$el->parentNode?->removeChild( $el );
			++$this->report['stripped'][ $hit[0] ];
			++$removed;
		}
		if ( ! $removed ) {
			return $html;
		}
		$out = '';
		foreach ( iterator_to_array( $body->childNodes ) as $node ) {
			$out .= (string) $doc->saveHTML( $node );
		}
		return str_replace( $amp, '&', $out );
	}

	/**
	 * Class names of an element.
	 *
	 * @param \DOMElement $el Element.
	 * @return string[]
	 */
	private static function classes( \DOMElement $el ): array {
		return array_values( array_filter( (array) preg_split( '/\s+/', trim( $el->getAttribute( 'class' ) ) ) ) );
	}

	/**
	 * The tokens of rel a link keeps (REL), lower case, each once; '' for none.
	 *
	 * @param string $rel Value of rel.
	 */
	private static function rel( string $rel ): string {
		return implode( ' ', array_values( array_unique( array_intersect( (array) preg_split( '/\s+/', strtolower( trim( $rel ) ) ), self::REL ) ) ) );
	}

	/**
	 * Block markup of HTML with shortcodes.
	 *
	 * @param string $html HTML.
	 */
	public function convert( string $html ): string {
		// Code keeps its square brackets: [R=301,L] in a rewrite rule or [a-z] in a pattern is text, never a shortcode.
		$kept = array();
		$html = (string) preg_replace_callback(
			'#<(pre|code)\b[^>]*>.*?</\1\s*>#is',
			static function ( array $m ) use ( &$kept ): string {
				$kept[] = $m[0];
				return "\u{E000}" . ( count( $kept ) - 1 ) . "\u{E001}";
			},
			$this->without_code( str_replace( array( "\r\n", "\r" ), "\n", $html ) )
		);
		$html = $this->shortcodes( $html );
		$html = wpautop( (string) preg_replace_callback( "/\u{E000}(\d+)\u{E001}/", static fn( array $m ): string => $kept[ (int) $m[1] ] ?? '', $html ) );
		if ( '' === trim( $html ) ) {
			return '';
		}
		$doc      = new \DOMDocument();
		$internal = libxml_use_internal_errors( true );
		$doc->loadHTML( '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $internal );
		$body = $doc->getElementsByTagName( 'body' )->item( 0 );
		if ( ! $body ) {
			return '';
		}
		$path  = new \DOMXPath( $doc );
		$named = $path->query( '//body//*[@id] | //body//a[@name]' );
		$named = $named ? iterator_to_array( $named ) : array();
		self::captions( $path );
		$blocks = $this->children( $body );
		// Every anchor of the source that no heading took is gone; a link to it from another page then misses.
		foreach ( $named as $node ) {
			$name = $node instanceof \DOMElement ? self::anchor_name( $node ) : '';
			if ( '' !== $name && ! isset( $this->anchors[ self::slug_anchor( $name ) ] ) ) {
				$this->unmapped( 'anchor', strtolower( $node->tagName ), '#' . $name );
			}
		}
		// Images are counted (report.images); a film or sound no block took, such as the second one of a figure, is named here.
		$media = $path->query( '//body//*[self::iframe or self::video or self::audio or self::object or self::embed][not(ancestor::video or ancestor::audio or ancestor::object)]' );
		foreach ( $media ? iterator_to_array( $media ) : array() as $node ) {
			if ( $node instanceof \DOMElement && ! isset( $this->placed[ $node ] ) ) {
				$this->unmapped( 'element', strtolower( $node->tagName ), self::address( $node ) );
			}
		}
		return $blocks;
	}

	/**
	 * Puts each classic caption (.wp-caption-text) with the image or video right before it into a figure, the form the
	 * block editor writes; a caption with other text before it stays text.
	 *
	 * @param \DOMXPath $path Document.
	 */
	private static function captions( \DOMXPath $path ): void {
		$nearest  = static function ( string $query, \DOMNode $node ) use ( $path ): ?\DOMNode {
			$found = $path->query( $query . '[1]', $node );
			$first = $found ? $found->item( 0 ) : null;
			return $first instanceof \DOMNode ? $first : null;
		};
		$captions = $path->query( '//body//*[contains(concat(" ", normalize-space(@class), " "), " wp-caption-text ")][not(self::figcaption[ancestor::figure])]' );
		foreach ( $captions ? iterator_to_array( $captions ) : array() as $el ) {
			if ( ! $el instanceof \DOMElement ) {
				continue;
			}
			$media = $nearest( 'preceding::*[self::img or self::iframe or self::video]', $el );
			$text  = 'preceding::text()[normalize-space()]';
			if ( ! $media || $nearest( $text, $media ) !== $nearest( $text, $el ) ) {
				continue;
			}
			$link    = $media->parentNode;
			$media   = $link && 'a' === $link->nodeName && '' === trim( (string) $link->textContent ) ? $link : $media;
			$figure  = $path->document->createElement( 'figure' );
			$caption = $path->document->createElement( 'figcaption' );
			$media->parentNode?->replaceChild( $figure, $media );
			$caption->append( ...iterator_to_array( $el->childNodes ) );
			$figure->append( $media, $caption );
			$el->parentNode?->removeChild( $el );
		}
	}

	/**
	 * Address of a media element for the report: its src, else its HTML, which shows the address wherever it stands.
	 *
	 * @param \DOMElement $el Element.
	 */
	private static function address( \DOMElement $el ): string {
		$src = trim( $el->getAttribute( 'src' ) );
		return '' === $src ? (string) $el->ownerDocument?->saveHTML( $el ) : $src;
	}

	/**
	 * Name of an anchor element: its id, else the name of an a; '' for none.
	 *
	 * @param \DOMElement $el Element.
	 */
	private static function anchor_name( \DOMElement $el ): string {
		$id = trim( $el->getAttribute( 'id' ) );
		return '' !== $id || 'a' !== strtolower( $el->tagName ) ? $id : trim( $el->getAttribute( 'name' ) );
	}

	/**
	 * Name of an anchor that is all a node holds: an empty <a id> or <a name>, or an empty p, span or div with an id or
	 * such an a in it (the menu anchor of a page builder); '' when the node shows anything.
	 *
	 * @param \DOMNode $node Node.
	 */
	private static function empty_anchor( \DOMNode $node ): string {
		if ( ! $node instanceof \DOMElement || ! in_array( strtolower( $node->tagName ), array( 'a', 'p', 'span', 'div' ), true ) || '' !== trim( (string) $node->textContent ) || count( self::split( array( $node ) ) ) > 1 ) {
			return '';
		}
		$name = self::anchor_name( $node );
		foreach ( '' === $name ? iterator_to_array( $node->getElementsByTagName( 'a' ) ) : array() as $a ) {
			$name = '' === $name ? self::anchor_name( $a ) : $name;
		}
		return $name;
	}

	/**
	 * Block markup with each FAQ part as the block leitvia/faq: a heading whose text matches FAQ_TITLES stays, the
	 * questions after it (a heading below its level, or a paragraph that is all bold, with an answer after a line break
	 * in the same paragraph or in the paragraphs and lists that follow) become core/details in one leitvia/faq, up to a
	 * heading of the same level or higher or another block. A part without a question with an answer stays as it was.
	 * ponytail: only blocks at the top level, not FAQ parts inside columns; add a walk when old sites need it.
	 *
	 * @param string $markup Block markup.
	 */
	public function faq( string $markup ): string {
		if ( ! preg_match( '/(?:faq|fragen|questions)/iu', wp_strip_all_tags( $markup ) ) ) {
			return $markup;
		}
		$blocks = array_values( array_filter( parse_blocks( $markup ), static fn( array $b ): bool => null !== $b['blockName'] ) );
		$text   = static fn( array $b ): string => Outline::decoded( (string) $b['innerHTML'] );
		$level  = static fn( array $b ): int => 'core/heading' === $b['blockName'] ? (int) ( $b['attrs']['level'] ?? 2 ) : 0;
		$out    = array();
		$count  = 0;
		for ( $i = 0, $n = count( $blocks ); $i < $n; $i++ ) {
			$out[] = serialize_block( $blocks[ $i ] );
			$top   = $level( $blocks[ $i ] );
			if ( ! $top || ! preg_match( self::FAQ_TITLES, $text( $blocks[ $i ] ) ) ) {
				continue;
			}
			$questions = array();
			$answers   = array();
			$j         = $i + 1;
			for ( ; $j < $n; $j++ ) {
				$block = $blocks[ $j ];
				$html  = trim( (string) $block['innerHTML'] );
				if ( $level( $block ) ) {
					if ( $level( $block ) <= $top ) {
						break;
					}
					$questions[] = $text( $block );
					$answers[]   = array();
				} elseif ( 'core/paragraph' === $block['blockName'] && preg_match( '#^<p>\s*<(strong|b)>(.+?)</\1>\s*(?:<br\s*/?>(.*))?</p>$#is', $html, $m ) ) {
					$rest        = trim( (string) ( $m[3] ?? '' ) );
					$questions[] = Outline::decoded( $m[2] );
					$answers[]   = '' === $rest ? array() : array( '<!-- wp:paragraph --><p>' . $rest . '</p><!-- /wp:paragraph -->' );
				} elseif ( $questions && in_array( $block['blockName'], array( 'core/paragraph', 'core/list' ), true ) ) {
					$answers[ count( $answers ) - 1 ][] = serialize_block( $block );
				} else {
					break;
				}
			}
			$details = array();
			foreach ( $questions as $at => $question ) {
				if ( '' !== $question && $answers[ $at ] ) {
					$details[] = '<!-- wp:details --><details class="wp-block-details"><summary>' . esc_html( $question ) . '</summary>' . implode( "\n\n", $answers[ $at ] ) . '</details><!-- /wp:details -->';
				}
			}
			if ( ! $details ) {
				continue;
			}
			$out[]  = '<!-- wp:leitvia/faq --><div class="wp-block-leitvia-faq">' . implode( '', $details ) . '</div><!-- /wp:leitvia/faq -->';
			$count += count( $details );
			$i      = $j - 1;
		}
		if ( $count ) {
			$this->report['faq'] = $count;
		}
		return $count ? implode( "\n\n", $out ) : $markup;
	}

	/**
	 * HTML without the elements that are code or controls, never text of the page: script (also inside svg), style,
	 * noscript, template and form with everything in them. Rendered HTML of a page builder or a form plugin carries
	 * these; their content would otherwise land in a paragraph as visible text. report.removed counts them per tag.
	 *
	 * @param string $html HTML.
	 */
	private function without_code( string $html ): string {
		$count = function ( array $m ): string {
			$tag                             = strtolower( $m[1] );
			$this->report['removed'][ $tag ] = (int) ( $this->report['removed'][ $tag ] ?? 0 ) + 1;
			return '';
		};
		$html  = (string) preg_replace_callback( '#<(script|style|noscript|template|form)\b[^>]*>.*?</\1\s*>#is', $count, $html );
		// An opening tag without its end (cut off source) takes the rest with it, as a browser would.
		return (string) preg_replace_callback( '#<(script|style|noscript|template)\b[^>]*>.*$#is', $count, $html );
	}

	/**
	 * Shortcodes into HTML the converter knows. Only shortcodes: those registered on this site, those of the page
	 * builders (BUILDER) and of core (CORE_SHORTCODES), and a tag of another plugin that shows itself as one by its
	 * closing tag ([box]…[/box]) or a quoted attribute ([box id="2"]). Any other text in square brackets stays as it
	 * is: [R=301,L] in a rewrite rule, [web_root] in a guide, [a-z0-9_-] in a pattern.
	 *
	 * @param string $text Text with shortcodes.
	 */
	private function shortcodes( string $text ): string {
		if ( ! preg_match_all( '/\[([a-zA-Z][\w-]*)/', $text, $tags ) ) {
			return $text;
		}
		$known = array_values(
			array_filter(
				array_unique( $tags[1] ),
				static fn( string $tag ): bool => self::is_shortcode( $tag ) || str_contains( $text, '[/' . $tag . ']' ) || 1 === preg_match( '/\[' . preg_quote( $tag, '/' ) . '\s+[\w-]+\s*=\s*["\']/', $text )
			)
		);
		if ( ! $known ) {
			return $text;
		}
		$regex = get_shortcode_regex( $known );
		return (string) preg_replace_callback( '/' . $regex . '/s', array( $this, 'shortcode' ), $text );
	}

	/**
	 * Whether a tag in square brackets is a shortcode: registered here, of core, or of a known page builder or plugin.
	 *
	 * @param string $tag Tag.
	 */
	public static function is_shortcode( string $tag ): bool {
		$tag = strtolower( $tag );
		return shortcode_exists( $tag ) || in_array( $tag, self::CORE_SHORTCODES, true ) || 1 === preg_match( self::BUILDER, $tag );
	}

	/**
	 * One shortcode: get_shortcode_regex() groups 1 and 6 escape it, 2 is the tag, 3 the attributes, 5 the content.
	 *
	 * @param array<int, string> $m Match.
	 */
	private function shortcode( array $m ): string {
		if ( '[' === ( $m[1] ?? '' ) && ']' === ( $m[6] ?? '' ) ) {
			return substr( $m[0], 1, -1 );
		}
		$tag   = strtolower( $m[2] );
		$atts  = array_map( 'strval', (array) shortcode_parse_atts( $m[3] ?? '' ) );
		$inner = (string) ( $m[5] ?? '' );
		$att   = static fn( string $key ): string => trim( html_entity_decode( (string) ( $atts[ $key ] ?? '' ), ENT_QUOTES, 'UTF-8' ) );
		$block = static fn( string $html ): string => "\n\n" . $html . "\n\n";
		switch ( $tag ) {
			case 'vc_row':
			case 'vc_row_inner':
			case 'vc_section':
				$columns = preg_match_all( '/' . get_shortcode_regex( array( 'vc_column', 'vc_column_inner' ) ) . '/s', $inner, $found, PREG_SET_ORDER );
				if ( $columns > 1 ) {
					$html = '';
					foreach ( $found as $column ) {
						$html .= '<div data-lv-column>' . wpautop( $this->shortcodes( (string) $column[5] ) ) . '</div>';
					}
					return $block( '<div data-lv-columns>' . $html . '</div>' );
				}
				return $block( $this->shortcodes( $inner ) );
			case 'vc_column':
			case 'vc_column_inner':
			case 'vc_column_text':
			case 'vc_message':
			case 'us_message':
				return $block( $this->shortcodes( $inner ) );
			case 'vc_custom_heading':
				$level = preg_match( '/tag:h([1-6])/', $att( 'font_container' ), $h ) ? $h[1] : '2';
				return '' === $att( 'text' ) ? '' : $block( sprintf( '<h%1$s>%2$s</h%1$s>', $level, esc_html( $att( 'text' ) ) ) );
			case 'us_text':
				$level = preg_match( '/^h([1-6])$/', $att( 'tag' ), $h ) ? $h[1] : '';
				$text  = '' !== $att( 'text' ) ? $att( 'text' ) : $this->shortcodes( $inner );
				return '' === trim( $text ) ? '' : $block( '' === $level ? '<p>' . $text . '</p>' : sprintf( '<h%1$s>%2$s</h%1$s>', $level, $text ) );
			case 'vc_single_image':
			case 'us_image':
				return $block( $this->shortcode_images( $att( 'image' ), $tag ) );
			case 'vc_gallery':
			case 'us_gallery':
			case 'vc_images_carousel':
			case 'gallery':
				$ids = '' !== $att( 'images' ) ? $att( 'images' ) : $att( 'ids' );
				return '' === $ids ? $this->unmapped( 'shortcode', $tag, '' ) : $block( '<div class="gallery">' . $this->shortcode_images( $ids, $tag ) . '</div>' );
			case 'vc_btn':
			case 'us_btn':
			case 'vc_button':
				$link  = self::link( '' !== $att( 'link' ) ? $att( 'link' ) : $att( 'href' ) );
				$label = '' !== $att( 'title' ) ? $att( 'title' ) : ( '' !== $att( 'label' ) ? $att( 'label' ) : $att( 'text' ) );
				return '' === $link || '' === $label ? $this->unmapped( 'shortcode', $tag, $label ) : $block( sprintf( '<p data-lv-button><a href="%1$s">%2$s</a></p>', esc_url( $link ), esc_html( $label ) ) );
			case 'vc_separator':
			case 'vc_text_separator':
				return $block( '' === $att( 'title' ) ? '<hr>' : '<h2>' . esc_html( $att( 'title' ) ) . '</h2>' );
			case 'vc_video':
			case 'us_video':
				$link = '' !== $att( 'link' ) ? $att( 'link' ) : $att( 'url' );
				return '' === $link ? '' : $block( '<figure data-lv-embed="' . esc_url( $link ) . '"></figure>' );
			case 'vc_raw_html':
				return $this->unmapped( 'shortcode', $tag, '' );
			case 'caption':
			case 'wp_caption':
				// As img_caption_shortcode(): the text after the image, in old posts the attribute caption.
				if ( preg_match( '#^\s*((?:<a\s[^>]+>\s*)?<img\s[^>]+>(?:\s*</a>)?)(.*)$#is', $this->shortcodes( $inner ), $image ) ) {
					return $block( '<figure>' . $image[1] . '<figcaption>' . ( '' === trim( $image[2] ) ? $att( 'caption' ) : trim( $image[2] ) ) . '</figcaption></figure>' );
				}
		}
		if ( in_array( $tag, self::DROPPED, true ) ) {
			$this->report['dropped'][ $tag ] = (int) ( $this->report['dropped'][ $tag ] ?? 0 ) + 1;
			return '';
		}
		if ( preg_match( '/^(vc|us)_/', $tag ) ) {
			// Any other shortcode of the builders: its text attributes, the title ones as a heading, then its content.
			$html = '';
			foreach ( array( 'title', 'heading', 'name' ) as $key ) {
				$html .= '' === $att( $key ) ? '' : '<h3>' . esc_html( $att( $key ) ) . '</h3>';
			}
			foreach ( array( 'subtitle', 'role', 'text', 'description', 'label', 'content' ) as $key ) {
				$html .= '' === $att( $key ) ? '' : '<p>' . esc_html( $att( $key ) ) . '</p>';
			}
			$link  = self::link( $att( 'link' ) );
			$html .= '' === $link || '' === $att( 'btn_label' ) ? '' : sprintf( '<p data-lv-button><a href="%1$s">%2$s</a></p>', esc_url( $link ), esc_html( $att( 'btn_label' ) ) );
			$html .= $this->shortcodes( $inner );
			if ( '' === trim( $html ) ) {
				return $this->unmapped( 'shortcode', $tag, '' );
			}
			$this->report['unmapped'][] = array(
				'kind' => 'shortcode-text',
				'name' => $tag,
				'text' => __( 'Only the text carried over.', 'leitvia-studio' ),
			);
			return $block( $html );
		}
		// Shortcodes of other plugins leave their text; without text they are reported.
		$text = $this->shortcodes( $inner );
		return '' === trim( wp_strip_all_tags( $text ) ) ? $this->unmapped( 'shortcode', $tag, '' ) : $text;
	}

	/**
	 * Image tags for the source attachment IDs of an image shortcode, from the input images.
	 *
	 * @param string $ids Comma separated IDs.
	 * @param string $tag Shortcode.
	 */
	private function shortcode_images( string $ids, string $tag ): string {
		$html = '';
		foreach ( array_filter( array_map( 'trim', explode( ',', $ids ) ) ) as $id ) {
			if ( isset( $this->images[ $id ] ) ) {
				$html .= '<p><img src="' . esc_url( $this->images[ $id ] ) . '"></p>';
			} else {
				/* translators: %s: attachment ID on the old site. */
				$this->unmapped( 'image', $tag, sprintf( __( 'Image %s of the old site: name its address in images.', 'leitvia-studio' ), $id ) );
			}
		}
		return $html;
	}

	/**
	 * The address of a link attribute of WPBakery (url:...|title:...) or Impreza (url-encoded JSON), or a plain one.
	 *
	 * @param string $value Attribute.
	 */
	private static function link( string $value ): string {
		$value = trim( $value );
		$json  = json_decode( rawurldecode( $value ), true );
		if ( is_array( $json ) ) {
			return trim( (string) ( $json['url'] ?? '' ) );
		}
		if ( preg_match( '/(?:^|\|)url:([^|]*)/', $value, $m ) ) {
			return trim( rawurldecode( $m[1] ) );
		}
		return preg_match( '#^(https?:|/|mailto:|tel:)#', $value ) ? $value : '';
	}

	/**
	 * Notes something that does not carry over; returns ''.
	 *
	 * @param string $kind Kind: shortcode, element or image.
	 * @param string $name Tag.
	 * @param string $text What it held.
	 */
	private function unmapped( string $kind, string $name, string $text ): string {
		$this->report['unmapped'][] = array(
			'kind' => $kind,
			'name' => $name,
			'text' => mb_substr( trim( $text ), 0, 200 ),
		);
		return '';
	}

	/**
	 * Names the caption of an image, video or table that stays out, except while a later call still loads it; returns ''.
	 *
	 * @param string $caption Caption, inline HTML.
	 */
	private function lone_caption( string $caption ): string {
		return '' === $caption || $this->deferred ? '' : $this->unmapped( 'element', 'figcaption', wp_strip_all_tags( $caption ) );
	}

	/**
	 * Nodes as HTML and the MEDIA in it, in the order of the source: a string first, last and between two elements. Markup
	 * around an element, such as a link, closes before it and opens again after it.
	 *
	 * @param \DOMNode[] $nodes Nodes.
	 * @return array<int, string|\DOMElement>
	 */
	private static function split( array $nodes ): array {
		$parts = array( '' );
		foreach ( $nodes as $node ) {
			if ( $node instanceof \DOMElement && in_array( strtolower( $node->tagName ), self::MEDIA, true ) ) {
				array_push( $parts, $node, '' );
				continue;
			}
			$inner = self::split( iterator_to_array( $node->childNodes ) );
			if ( 1 === count( $inner ) ) {
				$inner = array( (string) $node->ownerDocument?->saveHTML( $node ) );
			} else {
				$shell = (string) $node->ownerDocument?->saveHTML( $node->cloneNode( false ) );
				$inner = array_map( static fn( $part ) => is_string( $part ) && '' !== trim( wp_strip_all_tags( $part ) ) ? substr_replace( $shell, $part, (int) strrpos( $shell, '</' ), 0 ) : $part, $inner );
			}
			$parts[ count( $parts ) - 1 ] .= array_shift( $inner );
			array_push( $parts, ...$inner );
		}
		return $parts;
	}

	/**
	 * HTML of nodes for a text that holds no block: the MEDIA in it leave a space and wait for lifted().
	 *
	 * @param \DOMNode[] $nodes Nodes.
	 */
	private function lift( array $nodes ): string {
		$parts = self::split( $nodes );
		array_push( $this->lifted, ...array_filter( $parts, 'is_object' ) );
		return implode( ' ', array_filter( $parts, 'is_string' ) );
	}

	/**
	 * Blocks of the media lift() took out since the last call.
	 *
	 * @return string[]
	 */
	private function lifted(): array {
		$nodes        = $this->lifted;
		$this->lifted = array();
		return array_filter( array_map( array( $this, 'element' ), $nodes ) );
	}

	/**
	 * Blocks of the children of an element; runs of inline content become paragraphs, MEDIA in them blocks at their place.
	 *
	 * @param \DOMNode $element Element.
	 */
	private function children( \DOMNode $element ): string {
		$blocks = array();
		$inline = '';
		$flush  = function () use ( &$inline, &$blocks ): void {
			$text = $this->inline_html( $inline );
			if ( '' !== $text ) {
				$blocks[]     = self::block( 'paragraph', array(), '<p>' . $text . '</p>' );
				$this->anchor = '';
			}
			$inline = '';
		};
		// Only media end the text of a paragraph, no anchor and no other element.
		$paragraph = 'p' === strtolower( $element->nodeName );
		foreach ( iterator_to_array( $element->childNodes ) as $node ) {
			$name = $paragraph ? '' : self::empty_anchor( $node );
			if ( '' !== $name ) {
				// An empty anchor before a heading becomes the anchor of that heading; text in between leaves it out.
				$flush();
				$this->anchor = $name;
			} elseif ( ! $paragraph && $node instanceof \DOMElement && ! in_array( strtolower( $node->tagName ), self::INLINE_TAGS, true ) && 'img' !== strtolower( $node->tagName ) ) {
				$flush();
				$block    = $this->element( $node );
				$blocks[] = $block;
				if ( '' !== $block ) {
					$this->anchor = '';
				}
			} else {
				foreach ( self::split( array( $node ) ) as $part ) {
					$block = is_string( $part ) ? '' : $this->element( $part );
					if ( '' !== $block ) {
						$flush();
						$blocks[] = $block;
					} else {
						// Media that stay out (report.unmapped) do not end the text, and leave a space between its words.
						$inline .= is_string( $part ) ? $part : ' ';
					}
				}
			}
		}
		$flush();
		return implode( "\n\n", array_filter( $blocks ) );
	}

	/**
	 * Blocks of one element: its own, then the media its texts could not hold (a heading, a cell, a caption). '' for one
	 * that has its place already.
	 *
	 * @param \DOMElement $el Element.
	 */
	private function element( \DOMElement $el ): string {
		if ( isset( $this->placed[ $el ] ) ) {
			return '';
		}
		$this->placed[ $el ] = true;
		return implode( "\n\n", array_filter( array( $this->block_level( $el ), ...$this->lifted() ) ) );
	}

	/**
	 * Blocks of one block-level or media element.
	 *
	 * @param \DOMElement $el Element.
	 */
	private function block_level( \DOMElement $el ): string {
		$tag = strtolower( $el->tagName );
		if ( $el->hasAttribute( 'data-lv-columns' ) ) {
			return $this->columns( $el );
		}
		if ( $el->hasAttribute( 'data-lv-button' ) ) {
			return $this->button( $el );
		}
		if ( $el->hasAttribute( 'data-lv-embed' ) ) {
			return $this->embed( $el->getAttribute( 'data-lv-embed' ) );
		}
		if ( 'video' === $tag ) {
			return $this->video( $el, '' );
		}
		if ( in_array( $tag, self::FOREIGN, true ) ) {
			$text = trim( (string) $el->textContent );
			return $this->unmapped( 'element', $tag, '' === $text && in_array( $tag, self::MEDIA, true ) ? self::address( $el ) : $text );
		}
		if ( 'div' === $tag && in_array( 'wp-block-buttons', self::classes( $el ), true ) ) {
			$buttons = $this->rendered_buttons( $el );
			if ( '' !== $buttons ) {
				return $buttons;
			}
		}
		// A gallery of the block editor, of the classic editor or a figure with several images stays a gallery.
		if ( ( ( 'figure' === $tag && ! $el->getElementsByTagName( 'table' )->length ) || preg_match( '/(?:^|\s)(?:wp-block-)?gallery(?:\s|$)/', $el->getAttribute( 'class' ) ) ) && $el->getElementsByTagName( 'img' )->length > 1 ) {
			return $this->gallery( $el );
		}
		return match ( $tag ) {
			'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => $this->heading( (int) $tag[1], $this->inline( $el ), $el ),
			'ul', 'ol'                           => $this->list_block( $el ),
			'blockquote'                         => $this->quote( $el ),
			'figure'                             => $this->figure( $el ),
			'table'                              => $this->table( $el ),
			'pre'                                => '' === trim( (string) $el->textContent ) ? '' : self::block( 'code', array(), '<pre class="wp-block-code"><code>' . esc_html( (string) $el->textContent ) . '</code></pre>' ),
			'hr'                                 => self::block( 'separator', array(), '<hr class="wp-block-separator has-alpha-channel-opacity"/>' ),
			'img'                                => $this->image_element( $el, '' ),
			'iframe'                             => $this->embed( $el->getAttribute( 'src' ) ),
			default                              => $this->children( $el ),
		};
	}

	/**
	 * A name of the source as an anchor as the editor writes it: spaces and # become hyphens.
	 *
	 * @param string $name Name.
	 */
	private static function slug_anchor( string $name ): string {
		return trim( (string) preg_replace( '/[\s#]+/u', '-', $name ), '-' );
	}

	/**
	 * Anchor of a heading: the id of the heading, else of an <a id> or <a name> in it, else of the empty anchor right
	 * before it. '' when it has none or a heading before took the same.
	 *
	 * @param \DOMElement $el Heading.
	 */
	private function heading_anchor( \DOMElement $el ): string {
		$name = self::anchor_name( $el );
		foreach ( '' === $name ? iterator_to_array( $el->getElementsByTagName( 'a' ) ) : array() as $a ) {
			$name = '' === $name ? self::anchor_name( $a ) : $name;
		}
		$anchor       = self::slug_anchor( '' === $name ? $this->anchor : $name );
		$this->anchor = '';
		if ( '' === $anchor || isset( $this->anchors[ $anchor ] ) ) {
			return '';
		}
		$this->anchors[ $anchor ] = true;
		return $anchor;
	}

	/**
	 * A heading; h1 becomes h2 (the title is the h1), a level that skips one moves up. Its anchor becomes the id, the
	 * attribute anchor of core/heading.
	 *
	 * @param int         $level Level of the source.
	 * @param string      $inner Inline HTML.
	 * @param \DOMElement $el    Heading of the source.
	 */
	private function heading( int $level, string $inner, \DOMElement $el ): string {
		if ( '' === $inner ) {
			return '';
		}
		$anchor = $this->heading_anchor( $el );
		$to     = max( 2, min( $level, $this->level + 1 ) );
		if ( $to !== $level ) {
			$this->report['headings'][] = array(
				'from' => $level,
				'to'   => $to,
				'text' => mb_substr( wp_strip_all_tags( $inner ), 0, 100 ),
			);
		}
		$this->level = $to;
		return self::block( 'heading', 2 === $to ? array() : array( 'level' => $to ), sprintf( '<h%1$d class="wp-block-heading"%3$s>%2$s</h%1$d>', $to, $inner, '' === $anchor ? '' : ' id="' . esc_attr( $anchor ) . '"' ) );
	}

	/**
	 * A list with its items; nested lists stay inside their item. A list item holds no other block, so the media of an item
	 * (and of the lists in it) follow the item, and the list goes on after them, an ordered one with its next number.
	 *
	 * @param \DOMElement $el     ul or ol.
	 * @param bool        $nested Whether the list sits in an item, whose top-level list places its media.
	 */
	private function list_block( \DOMElement $el, bool $nested = false ): string {
		$ordered = 'ol' === strtolower( $el->tagName );
		$number  = max( 1, (int) $el->getAttribute( 'start' ) );
		$first   = $number;
		$items   = array();
		$blocks  = array();
		$list    = static function ( array $items, int $first ) use ( $ordered ): string {
			$start = $ordered && $first > 1 ? $first : 0;
			$html  = implode( '', array_map( static fn( string $item ): string => self::block( 'list-item', array(), '<li>' . $item . '</li>' ), $items ) );
			return '' === $html ? '' : self::block(
				'list',
				array_filter(
					array(
						'ordered' => $ordered,
						'start'   => $start,
					)
				),
				sprintf( '<%1$s%3$s class="wp-block-list">%2$s</%1$s>', $ordered ? 'ol' : 'ul', $html, $start ? ' start="' . $start . '"' : '' )
			);
		};
		$is_list = static fn( \DOMNode $node ): bool => $node instanceof \DOMElement && in_array( strtolower( $node->tagName ), array( 'ul', 'ol' ), true );
		foreach ( iterator_to_array( $el->childNodes ) as $child ) {
			if ( $child instanceof \DOMElement && $is_list( $child ) ) {
				// Old HTML writes a list right into a list: it belongs to the item before it, without one it stands alone.
				if ( $items ) {
					$items[ count( $items ) - 1 ] .= $this->list_block( $child, true );
				} else {
					$blocks[] = $this->list_block( $child, $nested );
				}
			} else {
				$inner = '';
				$text  = '';
				// Anything else between the items, such as a paragraph, is an item too.
				foreach ( 'li' === strtolower( $child->nodeName ) ? iterator_to_array( $child->childNodes ) : array( $child ) as $node ) {
					if ( $node instanceof \DOMElement && $is_list( $node ) ) {
						$inner .= $this->list_block( $node, true );
					} else {
						$text .= $this->lift( array( $node ) );
					}
				}
				$text = $this->inline_html( $text );
				if ( '' !== $text || '' !== $inner ) {
					$items[] = $text . $inner;
					++$number;
				}
			}
			$media = $nested ? array() : $this->lifted();
			if ( $media ) {
				$blocks = array( ...$blocks, $list( $items, $first ), ...$media );
				$items  = array();
				$first  = $number;
			}
		}
		$blocks[] = $list( $items, $first );
		return implode( $nested ? '' : "\n\n", array_filter( $blocks ) );
	}

	/**
	 * A quote with its paragraphs.
	 *
	 * @param \DOMElement $el blockquote.
	 */
	private function quote( \DOMElement $el ): string {
		$inner = $this->children( $el );
		return '' === $inner ? '' : self::block( 'quote', array(), '<blockquote class="wp-block-quote">' . $inner . '</blockquote>' );
	}

	/**
	 * A figure: a table, an image, a video or an embed with its caption.
	 *
	 * @param \DOMElement $el figure.
	 */
	private function figure( \DOMElement $el ): string {
		$first   = function ( string $tag ) use ( $el ): ?\DOMElement {
			foreach ( iterator_to_array( $el->getElementsByTagName( $tag ) ) as $node ) {
				// The media in the caption are lifted out of it by then and follow the block.
				if ( ! in_array( $node, $this->lifted, true ) ) {
					return $node;
				}
			}
			return null;
		};
		$caption = $first( 'figcaption' );
		$text    = $caption ? $this->inline( $caption ) : '';
		// The table first: images and videos in its cells follow it.
		$table = $first( 'table' );
		if ( $table ) {
			return $this->table( $table, $text );
		}
		$video = $first( 'video' );
		if ( $video ) {
			return $this->video( $video, $text );
		}
		$img = $first( 'img' );
		if ( $img ) {
			return $this->image_element( $img, $text );
		}
		$frame = $first( 'iframe' );
		if ( $frame ) {
			$this->placed[ $frame ] = true;
			return $this->embed( $frame->getAttribute( 'src' ), $text );
		}
		return $this->children( $el );
	}

	/**
	 * A video block of a video element (src, else its first source), the file loaded into the library as an image is;
	 * without it the video is in report.unmapped with its address.
	 *
	 * @param \DOMElement $video   video.
	 * @param string      $caption Caption, inline HTML.
	 */
	private function video( \DOMElement $video, string $caption ): string {
		$this->placed[ $video ] = true;

		$src    = trim( $video->getAttribute( 'src' ) );
		$source = $video->getElementsByTagName( 'source' )->item( 0 );
		$src    = '' === $src && $source ? trim( $source->getAttribute( 'src' ) ) : $src;
		if ( '' === $src ) {
			return $this->unmapped( 'video', 'video', __( 'Video without an address (no src).', 'leitvia-studio' ) ) . $this->lone_caption( $caption );
		}
		$file = $this->media( $src, '', 'video' );
		if ( ! $file && ! $this->preview ) {
			return $this->lone_caption( $caption );
		}
		return self::block(
			'video',
			$file ? array( 'id' => $file['id'] ) : array(),
			sprintf( '<figure class="wp-block-video"><video controls src="%1$s"></video>%2$s</figure>', esc_url( $file ? $file['url'] : $src ), '' === $caption ? '' : '<figcaption class="wp-element-caption">' . $caption . '</figcaption>' )
		);
	}

	/**
	 * A gallery block with every image of the element in its order, each with the caption and link of its item
	 * (figure, li or dl of the gallery), and the caption of the gallery itself.
	 *
	 * @param \DOMElement $el Gallery.
	 */
	private function gallery( \DOMElement $el ): string {
		$images = '';
		foreach ( iterator_to_array( $el->getElementsByTagName( 'img' ) ) as $img ) {
			$item = $img->parentNode;
			while ( $item instanceof \DOMElement && $item !== $el && ! in_array( strtolower( $item->tagName ), array( 'figure', 'li', 'dl' ), true ) ) {
				$item = $item->parentNode;
			}
			$caption = $item instanceof \DOMElement && $item !== $el ? ( $item->getElementsByTagName( 'figcaption' )->item( 0 ) ?? $item->getElementsByTagName( 'dd' )->item( 0 ) ) : null;
			$images .= $this->image_element( $img, $caption ? $this->inline( $caption ) : '' );
		}
		$caption = '';
		foreach ( iterator_to_array( $el->childNodes ) as $child ) {
			$caption = '' === $caption && $child instanceof \DOMElement && 'figcaption' === strtolower( $child->tagName ) ? $this->inline( $child ) : $caption;
		}
		// The gallery keeps its id as its anchor, as a link may lead to it.
		$anchor = self::slug_anchor( self::anchor_name( $el ) );
		$anchor = '' === $anchor || isset( $this->anchors[ $anchor ] ) ? '' : $anchor;
		if ( '' !== $anchor ) {
			$this->anchors[ $anchor ] = true;
		}
		return '' === $images ? $this->lone_caption( $caption ) : self::block( 'gallery', array( 'linkTo' => 'none' ), '<figure' . ( '' === $anchor ? '' : ' id="' . esc_attr( $anchor ) . '"' ) . ' class="wp-block-gallery has-nested-images columns-default is-cropped">' . $images . ( '' === $caption ? '' : '<figcaption class="blocks-gallery-caption wp-element-caption">' . $caption . '</figcaption>' ) . '</figure>' );
	}

	/**
	 * An image block of an img element, with the image loaded into the library; without it the image is reported.
	 *
	 * @param \DOMElement $img     img.
	 * @param string      $caption Caption, inline HTML.
	 */
	private function image_element( \DOMElement $img, string $caption ): string {
		$this->placed[ $img ] = true;

		$caption = '' === $caption ? '' : '<figcaption class="wp-element-caption">' . $caption . '</figcaption>';
		$src     = trim( $img->getAttribute( 'src' ) );
		// A lazy-load plugin keeps the address in a data attribute and a placeholder in src.
		foreach ( array( 'data-src', 'data-lazy-src', 'data-orig-file' ) as $lazy ) {
			$src = ( '' === $src || str_starts_with( $src, 'data:' ) ) && '' !== trim( $img->getAttribute( $lazy ) ) ? trim( $img->getAttribute( $lazy ) ) : $src;
		}
		if ( '' === $src ) {
			++$this->no_address;
			return $this->unmapped( 'image', 'img', __( 'Image without an address (no src or data-src).', 'leitvia-studio' ) ) . $this->lone_caption( $caption );
		}
		$alt = $img->hasAttribute( 'alt' ) ? trim( $img->getAttribute( 'alt' ) ) : null;
		// A file name is no alt text; the check of Studio refuses it.
		if ( null !== $alt && preg_match( '/\.(jpe?g|png|gif|webp|avif)$/i', $alt ) ) {
			$alt = null;
		}
		$image = $this->media( $src, (string) $alt );
		if ( ! $image ) {
			return ! $this->preview ? $this->lone_caption( $caption ) : self::block( 'image', array(), sprintf( '<figure class="wp-block-image"><img src="%1$s" alt="%2$s"/>%3$s</figure>', esc_url( $src ), esc_attr( (string) $alt ), $caption ) );
		}
		$alt = '' !== (string) $alt ? (string) $alt : trim( (string) get_post_meta( $image['id'], '_wp_attachment_image_alt', true ) );
		if ( '' === $alt ) {
			$this->report['missing_alt'][] = $image['url'];
		}
		// The nearest a around the image (a > picture > img too) gives its link and its rel tokens, as a text link keeps
		// them (core/image reads rel from figure > a).
		$a = $img->parentNode;
		while ( $a instanceof \DOMElement && 'a' !== strtolower( $a->tagName ) ) {
			$a = $a->parentNode;
		}
		$a    = $a instanceof \DOMElement ? $a : null;
		$link = $this->local( $a ? $a->getAttribute( 'href' ) : '' );
		$rel  = '' !== $link && $a ? self::rel( $a->getAttribute( 'rel' ) ) : '';
		// A linked image without alt text is a link without text (WCAG 2.4.4): the image comes without its link, and the
		// report names the place and what to do, instead of the whole import failing on the check.
		++$this->image_count;
		if ( '' === $alt && '' !== $link ) {
			$this->report['unlinked'][] = array(
				'image' => $this->image_count,
				'url'   => $image['url'],
				'link'  => $link,
				/* translators: 1: number of the image in the post, 2: address of the link. */
				'text'  => sprintf( __( 'Image %1$d linked to %2$s has no alt text, so the link was left out. Give the image an alt text that names where the link leads (leitvia/update-block with image alt) and set attributes href to the address.', 'leitvia-studio' ), $this->image_count, $link ),
			);
			$link                       = '';
		}
		$img   = sprintf( '<img src="%1$s" alt="%2$s" class="wp-image-%3$d"/>', esc_url( $image['url'] ), esc_attr( $alt ), $image['id'] );
		$attrs = array(
			'id'              => $image['id'],
			'sizeSlug'        => 'full',
			'linkDestination' => '' === $link ? 'none' : 'custom',
		) + ( '' === $alt ? array( 'metadata' => array( 'leitviaDecorative' => true ) ) : array() );
		return self::block(
			'image',
			$attrs,
			sprintf(
				'<figure class="wp-block-image size-full">%1$s%2$s</figure>',
				'' === $link ? $img : '<a href="' . esc_url( $link ) . '"' . ( '' === $rel ? '' : ' rel="' . esc_attr( $rel ) . '"' ) . '>' . $img . '</a>',
				$caption
			)
		);
	}

	/**
	 * A table with its head, its body and its caption (caption, figcaption); cells keep inline markup.
	 *
	 * @param \DOMElement $el      table.
	 * @param string      $caption Caption of the figure around it, inline HTML.
	 */
	private function table( \DOMElement $el, string $caption = '' ): string {
		$head = '';
		$body = '';
		foreach ( iterator_to_array( $el->childNodes ) as $child ) {
			$caption = 'caption' === strtolower( $child->nodeName ) ? trim( $this->inline( $child ) . ' ' . $caption ) : $caption;
		}
		foreach ( iterator_to_array( $el->getElementsByTagName( 'tr' ) ) as $i => $tr ) {
			$cells = '';
			$th    = true;
			foreach ( iterator_to_array( $tr->childNodes ) as $cell ) {
				if ( $cell instanceof \DOMElement && in_array( strtolower( $cell->tagName ), array( 'td', 'th' ), true ) ) {
					$th     = $th && 'th' === strtolower( $cell->tagName );
					$cells .= sprintf( '<%1$s>%2$s</%1$s>', strtolower( $cell->tagName ), $this->inline( $cell ) );
				}
			}
			$section = $tr->parentNode instanceof \DOMElement ? strtolower( $tr->parentNode->tagName ) : '';
			if ( 'thead' === $section || ( 0 === $i && $th && '' !== $cells ) ) {
				$head .= '<tr>' . $cells . '</tr>';
			} elseif ( '' !== $cells ) {
				$body .= '<tr>' . $cells . '</tr>';
			}
		}
		// A table that only laid out images, which follow, leaves no empty cells.
		if ( '' === $head . $body || ( $this->lifted && '' === trim( wp_strip_all_tags( $head . $body . $caption ) ) ) ) {
			return $this->lone_caption( $caption );
		}
		return self::block(
			'table',
			array( 'hasFixedLayout' => false ),
			'<figure class="wp-block-table"><table>' . ( '' === $head ? '' : '<thead>' . $head . '</thead>' ) . ( '' === $body ? '' : '<tbody>' . $body . '</tbody>' ) . '</table>' . ( '' === $caption ? '' : '<figcaption class="wp-element-caption">' . $caption . '</figcaption>' ) . '</figure>'
		);
	}

	/**
	 * Columns of a row of the builder; empty columns stay out.
	 *
	 * @param \DOMElement $el The row.
	 */
	private function columns( \DOMElement $el ): string {
		$columns = array();
		foreach ( iterator_to_array( $el->childNodes ) as $column ) {
			$inner = $column instanceof \DOMElement ? $this->children( $column ) : '';
			if ( '' !== $inner ) {
				$columns[] = self::block( 'column', array(), '<div class="wp-block-column">' . $inner . '</div>' );
			}
		}
		if ( count( $columns ) < 2 ) {
			return implode( "\n\n", array_map( static fn( string $c ): string => (string) preg_replace( '#^<!-- wp:column -->\s*<div class="wp-block-column">(.*)</div>\s*<!-- /wp:column -->$#s', '$1', $c ), $columns ) );
		}
		return self::block( 'columns', array(), '<div class="wp-block-columns">' . implode( '', $columns ) . '</div>' );
	}

	/**
	 * A button of the builder.
	 *
	 * @param \DOMElement $el Paragraph with one link.
	 */
	private function button( \DOMElement $el ): string {
		$a = $el->getElementsByTagName( 'a' )->item( 0 );
		if ( ! $a ) {
			return '';
		}
		$href = $this->local( $a->getAttribute( 'href' ) );
		$text = esc_html( trim( (string) $a->textContent ) );
		return self::block( 'buttons', array(), '<div class="wp-block-buttons">' . self::block( 'button', array(), '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $href ) . '">' . $text . '</a></div>' ) . '</div>' );
	}

	/**
	 * Rendered core buttons (div.wp-block-buttons > div.wp-block-button > a.wp-block-button__link) as core/buttons:
	 * each button with its address, text, rel and the classes of its wrapper (styles that exist here only), the
	 * justification of the group as its layout. '' when the group holds no button with an address.
	 *
	 * @param \DOMElement $el div.wp-block-buttons.
	 */
	private function rendered_buttons( \DOMElement $el ): string {
		$inner = '';
		foreach ( iterator_to_array( $el->getElementsByTagName( 'div' ) ) as $div ) {
			$classes = self::classes( $div );
			if ( ! in_array( 'wp-block-button', $classes, true ) ) {
				continue;
			}
			$a = null;
			foreach ( iterator_to_array( $div->getElementsByTagName( 'a' ) ) as $link ) {
				$a = $a ?? ( in_array( 'wp-block-button__link', self::classes( $link ), true ) ? $link : null );
			}
			$text = $a ? $this->inline( $a ) : '';
			$href = $a ? $this->local( $a->getAttribute( 'href' ) ) : '';
			if ( '' === $text || '' === $href ) {
				$this->unmapped( 'element', 'a', (string) $div->textContent );
				continue;
			}
			$rel    = self::rel( $a->getAttribute( 'rel' ) );
			$class  = implode(
				' ',
				array_map(
					'sanitize_html_class',
					array_filter(
						$classes,
						static fn( string $c ): bool => ! in_array( $c, array( 'wp-block-button', 'wp-element-button' ), true ) && ( ! str_starts_with( $c, 'is-style-' ) || in_array( $c, array( 'is-style-outline', 'is-style-fill' ), true ) || \WP_Block_Styles_Registry::get_instance()->is_registered( 'core/button', substr( $c, 9 ) ) )
					)
				)
			);
			$inner .= self::block( 'button', '' === $class ? array() : array( 'className' => $class ), '<div class="wp-block-button' . ( '' === $class ? '' : ' ' . esc_attr( $class ) ) . '"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $href ) . '"' . ( '' === $rel ? '' : ' rel="' . esc_attr( $rel ) . '"' ) . '>' . $text . '</a></div>' );
		}
		if ( '' === $inner ) {
			return '';
		}
		$justify = preg_match( '/(?:^|\s)is-content-justification-(left|center|right|space-between)(?:\s|$)/', $el->getAttribute( 'class' ), $m ) ? $m[1] : '';
		return self::block(
			'buttons',
			'' === $justify ? array() : array(
				'layout' => array(
					'type'           => 'flex',
					'justifyContent' => $justify,
				),
			),
			'<div class="wp-block-buttons">' . $inner . '</div>'
		);
	}

	/**
	 * An embed of YouTube or Vimeo; another address stays as a link and is reported.
	 *
	 * @param string $src     Address of the player or the video.
	 * @param string $caption Caption, inline HTML.
	 */
	private function embed( string $src, string $caption = '' ): string {
		$src = html_entity_decode( trim( $src ), ENT_QUOTES, 'UTF-8' );
		if ( preg_match( '#(?:youtube(?:-nocookie)?\.com/(?:embed/|watch\?v=)|youtu\.be/)([\w-]{6,})#', $src, $m ) ) {
			$url      = 'https://www.youtube.com/watch?v=' . $m[1];
			$provider = 'youtube';
		} elseif ( preg_match( '#vimeo\.com/(?:video/)?(\d+)#', $src, $m ) ) {
			$url      = 'https://vimeo.com/' . $m[1];
			$provider = 'vimeo';
		} else {
			$this->unmapped( 'element', 'iframe', $src );
			$link = preg_match( '#^https?://#', $src ) ? self::block( 'paragraph', array(), '<p><a href="' . esc_url( $src ) . '">' . esc_html( $src ) . '</a></p>' ) : '';
			return implode( "\n\n", array_filter( array( $link, '' === $caption ? '' : self::block( 'paragraph', array(), '<p>' . $caption . '</p>' ) ) ) );
		}
		$class = 'wp-embed-aspect-16-9 wp-has-aspect-ratio';
		return self::block(
			'embed',
			array(
				'url'              => $url,
				'type'             => 'video',
				'providerNameSlug' => $provider,
				'responsive'       => true,
				'className'        => $class,
			),
			sprintf( '<figure class="wp-block-embed is-type-video is-provider-%1$s wp-block-embed-%1$s %2$s"><div class="wp-block-embed__wrapper">' . "\n" . '%3$s' . "\n" . '</div>%4$s</figure>', $provider, $class, esc_url( $url ), '' === $caption ? '' : '<figcaption class="wp-element-caption">' . $caption . '</figcaption>' )
		);
	}

	/**
	 * Inline HTML of the children of an element; the media in it follow the block (lift()).
	 *
	 * @param \DOMNode $el Element.
	 */
	private function inline( \DOMNode $el ): string {
		return $this->inline_html( $this->lift( iterator_to_array( $el->childNodes ) ) );
	}

	/**
	 * Inline HTML as a paragraph may hold it: the allowed tags only, links to the source host as paths, links
	 * without an address or text unwrapped, whitespace collapsed.
	 *
	 * @param string $html HTML.
	 */
	private function inline_html( string $html ): string {
		$html = trim( (string) preg_replace( '/\s+/u', ' ', wp_kses( $html, self::INLINE ) ) );
		$html = (string) preg_replace( '#^(<br\s*/?>\s*)+|(\s*<br\s*/?>)+$#', '', $html );
		// A link with an address stays, also one to an anchor (#part); one without (href="#", a script, a named anchor) keeps its text.
		$html = (string) preg_replace_callback(
			'~<a\b(?![^>]*\bhref="(?!#")[^"]+")([^>]*)>(.*?)</a>~s',
			function ( array $m ): string {
				if ( str_contains( $m[1], 'href=' ) && '' !== trim( wp_strip_all_tags( $m[2] ) ) ) {
					$this->unmapped( 'link', 'a', wp_strip_all_tags( $m[2] ) );
				}
				return $m[2];
			},
			$html
		);
		$html = (string) preg_replace( '#<a\b[^>]*>\s*</a>#', '', $html );
		if ( str_contains( $html, '<a ' ) ) {
			$tags = new \WP_HTML_Tag_Processor( $html );
			while ( $tags->next_tag( array( 'tag_name' => 'A' ) ) ) {
				$href = (string) $tags->get_attribute( 'href' );
				$path = $this->local( $href );
				if ( $path !== $href ) {
					$tags->set_attribute( 'href', $path );
				}
				// Partner and user links keep what they say about themselves; any other token of rel goes.
				$rel = self::rel( (string) $tags->get_attribute( 'rel' ) );
				if ( '' === $rel ) {
					$tags->remove_attribute( 'rel' );
				} else {
					$tags->set_attribute( 'rel', $rel );
				}
			}
			$html = $tags->get_updated_html();
		}
		return '' === trim( wp_strip_all_tags( $html ) ) ? '' : $html;
	}

	/**
	 * A link to the source host as a path of this site, counted in the report; other links as they are.
	 *
	 * @param string $href Address.
	 */
	private function local( string $href ): string {
		$href = trim( $href );
		if ( '' === $href || self::host( $href ) !== self::host( $this->source ) ) {
			return $href;
		}
		$parts = (array) wp_parse_url( $href );
		// Redirect paths of an affiliate plugin (/go/, /recommends/) do not exist here: such links keep the old address.
		foreach ( $this->absolute as $prefix ) {
			if ( str_starts_with( (string) ( $parts['path'] ?? '' ), $prefix ) ) {
				return $href;
			}
		}
		++$this->report['links'];
		// A file of the old site in the library (a PDF, an image) may sit at another path here: the link follows it. A
		// document of the old site comes into the library with the post.
		$path = (string) ( $parts['path'] ?? '' );
		$file = preg_match( '/\.[a-z0-9]{2,5}$/i', $path ) ? self::find( (string) strtok( $href, '#' ), 'attachment' ) : 0;
		$file = ! $file && preg_match( self::DOCUMENTS, $path ) ? (int) ( $this->media( (string) strtok( $href, '#' ), '', 'file' )['id'] ?? 0 ) : $file;
		if ( $file ) {
			return (string) wp_parse_url( (string) wp_get_attachment_url( $file ), PHP_URL_PATH );
		}
		return ( (string) ( $parts['path'] ?? '/' ) ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ) . ( isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '' );
	}

	/**
	 * Images of the source HTML, counted before the conversion: img elements with an address (src or data-src, also of a
	 * lazy-load plugin) outside code and scripts, and the attachment IDs of image and gallery shortcodes, nested ones
	 * (lists, galleries, columns) included.
	 *
	 * @param string $html HTML of the source.
	 */
	public static function count_images( string $html ): int {
		$html  = (string) preg_replace( '#<(script|noscript|template|style|pre|code)\b[^>]*>.*?</\1\s*>#is', '', $html );
		$count = (int) preg_match_all( '/<img\b(?=[^>]*\s(?:src|data-src|data-lazy-src|data-orig-file)\s*=\s*(?:"\s*[^"\s]|\'\s*[^\'\s]|[^\s"\'>]))/i', $html );
		preg_match_all( '/' . get_shortcode_regex( array( 'vc_single_image', 'us_image', 'vc_gallery', 'us_gallery', 'vc_images_carousel', 'gallery' ) ) . '/s', $html, $found, PREG_SET_ORDER );
		foreach ( $found as $m ) {
			if ( '[' === $m[1] && ']' === $m[6] ) {
				continue;
			}
			$atts   = (array) shortcode_parse_atts( $m[3] );
			$count += count( array_filter( array_map( 'trim', explode( ',', (string) ( $atts['image'] ?? $atts['images'] ?? $atts['ids'] ?? '' ) ) ) ) );
		}
		return $count;
	}

	/**
	 * Loads an image (or a PDF or office document a link names, or a video) of an allowed host into the media library
	 * once; null when it is not allowed or fails, with the reason in the report. A file imported before is reused. The
	 * original is tried first, without the size suffix of WordPress (-1024x683). An add-on may load the file itself
	 * (filter leitvia_studio_import_file), for example at the path it had on the old site.
	 *
	 * @param string $src  Address, absolute or relative to the source.
	 * @param string $alt  Alt text of the source for the image, new or reused.
	 * @param string $kind image, file (a document) or video.
	 * @return array{id: int, url: string}|null
	 */
	public function media( string $src, string $alt, string $kind = 'image' ): ?array {
		$tag = array(
			'image' => 'img',
			'file'  => 'a',
			'video' => 'video',
		)[ $kind ];
		$url = html_entity_decode( trim( $src ), ENT_QUOTES, 'UTF-8' );
		$url = str_starts_with( $url, '//' ) ? 'https:' . $url : $url;
		if ( str_starts_with( $url, '/' ) ) {
			$parts = (array) wp_parse_url( $this->source );
			$url   = (string) ( $parts['scheme'] ?? 'https' ) . '://' . (string) ( $parts['host'] ?? '' ) . $url;
		}
		if ( ! in_array( self::host( $url ), $this->hosts, true ) ) {
			$this->unmapped( $kind, $tag, $url . ' ' . __( '(host not allowed, add it to media_hosts)', 'leitvia-studio' ) );
			return null;
		}
		$original = (string) preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', (string) strtok( $url, '?#' ) );
		// Another size of an image loaded before is the same image: one attachment, never a copy per size.
		$found = self::find( $url, 'attachment' );
		$found = $found ? $found : ( $original !== $url ? self::find( $original, 'attachment' ) : 0 );
		if ( $found ) {
			return $this->loaded_file( $url, $found, true, $alt );
		}
		if ( ! $this->fetch ) {
			if ( $this->preview ) {
				++$this->unloaded;
				return null;
			}
			$this->unmapped( $kind, $tag, $url . ' ' . __( '(your user may not upload files)', 'leitvia-studio' ) );
			return null;
		}
		$this->started = $this->started > 0 ? $this->started : microtime( true );
		if ( $this->loaded >= self::MAX_IMAGES || ( $this->loaded > 0 && $this->late() ) ) {
			// The next call with the same input reuses what this one loaded and goes on here; execute() writes nothing.
			++$this->deferred;
			return null;
		}
		/**
		 * Filters the loading of a file of the old site during leitvia/import-post: an add-on may load it into the media
		 * library itself, for example at the path it had on the old site, keep the old address under
		 * Import::SOURCE_META and return the attachment ID. null lets Studio load it into the folder of the month.
		 *
		 * @param int|null $id    Attachment ID, null by default.
		 * @param string   $url   Address of the file on the old site.
		 * @param string[] $hosts Hosts files may come from.
		 */
		$id = apply_filters( 'leitvia_studio_import_file', null, $url, $this->hosts );
		if ( is_int( $id ) && $id > 0 && 'attachment' === get_post_type( $id ) ) {
			++$this->loaded;
			/** This action is documented in includes/mcp/class-progress.php */
			do_action( 'leitvia_studio_progress', $this->loaded, 0, sprintf( /* translators: %d: number of images. */ __( '%d images loaded', 'leitvia-studio' ), $this->loaded ) );
			return $this->loaded_file( $url, $id, false, $alt );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$error = '';
		foreach ( array_unique( array( $original, $url ) ) as $candidate ) {
			$tmp = download_url( $candidate, 30 );
			if ( is_wp_error( $tmp ) ) {
				$error = $tmp->get_error_message();
				continue;
			}
			$name = sanitize_file_name( wp_basename( (string) wp_parse_url( $candidate, PHP_URL_PATH ) ) );
			$type = wp_check_filetype_and_ext( $tmp, $name );
			$max  = 'image' === $kind ? self::MAX_BYTES : wp_max_upload_size();
			if ( '' === $name || (int) filesize( $tmp ) > $max || ! in_array( $type['type'], self::KIND_TYPES[ $kind ], true ) ) {
				wp_delete_file( $tmp );
				$error = array(
					'image' => __( 'no image up to 5 MB in JPEG, PNG, GIF, WebP or AVIF', 'leitvia-studio' ),
					'file'  => __( 'no PDF or office document of an allowed size whose content fits its name', 'leitvia-studio' ),
					'video' => __( 'no video of an allowed size in MP4, WebM, Ogg or QuickTime', 'leitvia-studio' ),
				)[ $kind ];
				continue;
			}
			// As Packages::promote_file(): core writes uploads with PHP (wp_upload_bits()), whatever FS_METHOD says.
			$bytes = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The temporary file of the download above.
			wp_delete_file( $tmp );
			$upload = wp_upload_bits( $name, null, $bytes );
			if ( ! empty( $upload['error'] ) ) {
				$error = (string) $upload['error'];
				continue;
			}
			$id = wp_insert_attachment(
				array(
					'post_mime_type' => (string) $type['type'],
					'post_title'     => sanitize_text_field( (string) pathinfo( $name, PATHINFO_FILENAME ) ),
					'post_status'    => 'inherit',
				),
				$upload['file'],
				0,
				true
			);
			if ( is_wp_error( $id ) ) {
				wp_delete_file( $upload['file'] );
				$error = $id->get_error_message();
				continue;
			}
			wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
			++$this->loaded;
			/** This action is documented in includes/mcp/class-progress.php */
			do_action( 'leitvia_studio_progress', $this->loaded, 0, sprintf( /* translators: %d: number of images. */ __( '%d images loaded', 'leitvia-studio' ), $this->loaded ) );
			update_post_meta( $id, self::SOURCE_META, $url );
			if ( $candidate !== $url ) {
				add_post_meta( $id, self::SOURCE_META, $candidate );
			}
			return $this->loaded_file( $url, (int) $id, false, $alt );
		}
		$this->unmapped( $kind, $tag, $url . ' (' . $error . ')' );
		return null;
	}

	/**
	 * Whether this call has loaded images for as long as it may; never in a task, which nobody waits for.
	 */
	private function late(): bool {
		/**
		 * Filters the seconds one call of leitvia/import-post loads images, for a host with another time limit.
		 *
		 * @param int $seconds Seconds.
		 */
		return ! \LeitviaStudio\Mcp\Tasks::running() && microtime( true ) - $this->started >= (int) apply_filters( 'leitvia_studio_import_seconds', self::SECONDS );
	}

	/**
	 * A file of the library for the import, noted in report.media; an image takes the alt text the import sends, also
	 * one loaded before (the dry run changes nothing).
	 *
	 * @param string $url    Old address.
	 * @param int    $id     Attachment ID.
	 * @param bool   $reused Whether it was in the library before the call.
	 * @param string $alt    Alt text of the source.
	 * @return array{id: int, url: string}
	 */
	private function loaded_file( string $url, int $id, bool $reused, string $alt ): array {
		$alt = sanitize_text_field( $alt );
		if ( ! $this->preview && '' !== $alt && (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) !== $alt ) {
			// An attachment the user may not edit keeps its alt text; report.alt_kept names it.
			if ( $reused && ! current_user_can( 'edit_post', $id ) ) {
				$this->report['alt_kept'][] = array(
					'id'  => $id,
					'alt' => $alt,
				);
			} else {
				update_post_meta( $id, '_wp_attachment_image_alt', $alt );
			}
		}
		$this->report['media'][] = array(
			'url'    => $url,
			'id'     => $id,
			'reused' => $reused,
		);
		return array(
			'id'  => $id,
			'url' => (string) wp_get_attachment_url( $id ),
		);
	}

	/**
	 * Caption of an image in the media library: text with simple links, em and strong. Also used by
	 * leitvia/set-alt-text.
	 *
	 * @param string $html Caption.
	 */
	public static function caption( string $html ): string {
		return trim(
			wp_kses(
				$html,
				array(
					'a'      => array(
						'href' => true,
						'rel'  => true,
					),
					'em'     => array(),
					'strong' => array(),
				)
			)
		);
	}

	/**
	 * Gives an image this call loaded the caption of the old site. An image that was in the library before stays as it
	 * is, since published posts may show it while this import ends as a draft or is refused; so does one with another
	 * caption or one the user may not edit. report.caption_kept names the text, leitvia/set-alt-text sets it.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $html Caption of the source.
	 */
	private function add_caption( int $id, string $html ): void {
		$caption = self::caption( $this->inline_html( $html ) );
		$stored  = (string) get_post_field( 'post_excerpt', $id, 'raw' );
		if ( '' === $caption || $caption === $stored ) {
			return;
		}
		$loaded = wp_list_filter(
			$this->report['media'],
			array(
				'id'     => $id,
				'reused' => false,
			)
		);
		if ( ! $loaded || '' !== $stored || ! current_user_can( 'edit_post', $id ) ) {
			$this->report['caption_kept'][] = array(
				'id'      => $id,
				'caption' => $caption,
			);
			return;
		}
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $id,
					'post_excerpt' => $caption,
				)
			)
		);
	}

	/**
	 * Markup of one block.
	 *
	 * @param string               $name  Block name without core/.
	 * @param array<string, mixed> $attrs Attributes.
	 * @param string               $html  Saved HTML.
	 */
	private static function block( string $name, array $attrs, string $html ): string {
		// As core writes them: -- in a class name (BEM) would otherwise end the block comment.
		$json = $attrs ? ' ' . serialize_block_attributes( $attrs ) : '';
		return '<!-- wp:' . $name . $json . ' -->' . $html . '<!-- /wp:' . $name . ' -->';
	}
}
