<?php
/**
 * Content abilities: entries of every content type, lists of content and media, site health.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway\Abilities;

use LeitviaStudio\Gateway\Abilities;
use LeitviaStudio\Gateway\Block_Edit;
use LeitviaStudio\Gateway\Content_Checks;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Gateway\Pipeline;
use LeitviaStudio\Gateway\Recipes;
use LeitviaStudio\Gateway\Rejection;
use LeitviaStudio\Gateway\Scope;
use LeitviaStudio\Model\Entries;
use LeitviaStudio\Model\Languages;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities leitvia/create-content, leitvia/list-content, leitvia/list-media and leitvia/get-site-health, and the part
 * of the state of a post that only content types have: date, terms, fields of the content model and featured image
 * (see state()). Content types are posts, pages and the entry types of the content model in scope; products stay with
 * Commerce. The pipeline writes that part with prepare() and set_terms().
 */
final class Content {

	/**
	 * Statuses create-content may ask for; the autonomy level may lower them to a draft.
	 */
	public const STATUSES = array( 'draft', 'publish', 'future' );

	/**
	 * Statuses list-content shows.
	 */
	public const LIST_STATUSES = array( 'publish', 'future', 'draft', 'pending' );

	/**
	 * Terms per page of term_list in list-content (terms_page).
	 */
	public const TERMS_PER_PAGE = 500;

	/**
	 * Meta that marks a text an agent wrote with AI. Without underscore, so a person can remove it in the custom fields
	 * of the editor after taking editorial responsibility; the note in the front end goes with it.
	 */
	public const AI_META = 'leitvia_ai_generated';

	/**
	 * Meta with the source URLs of a text.
	 */
	public const SOURCES_META = '_leitvia_sources';

	/**
	 * Meta of a page in its state: the page frame it was composed for, the hub page it belongs to and the service it
	 * offers with its price (set-page-structure), so a change of them is hashed, packaged and rolled back like a title.
	 */
	public const PAGE_META = array( '_leitvia_page_frame', '_leitvia_hub', '_leitvia_service' );

	/**
	 * Most items per page of list-content and list-media.
	 */
	public const MAX_LIMIT = 100;

	/**
	 * Registers the abilities. Runs on leitvia_studio_init.
	 */
	public static function register(): void {
		$date    = self::date_schema();
		$page    = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$limit   = array(
			'type'    => 'integer',
			'minimum' => 1,
			'maximum' => self::MAX_LIMIT,
		);
		$search  = array(
			'type'      => 'string',
			'maxLength' => 100,
		);
		$objects = array(
			'type'  => 'array',
			'items' => array( 'type' => 'object' ),
		);
		$list    = array(
			'type'       => 'object',
			'properties' => array(
				'items' => $objects,
				'total' => array( 'type' => 'integer' ),
				'pages' => array( 'type' => 'integer' ),
			),
		);
		Abilities::write(
			'leitvia/create-content',
			__( 'Create content', 'leitvia-studio' ),
			__( 'Creates a post, a page or an entry of the content model from block markup or from sections of patterns as in leitvia/compose-page; base_hash is empty. Post types come from leitvia/get-content-model. Takes title, terms, fields, rows of repeaters and a featured image with alt text; the content runs through the checks of leitvia/update-content, and the status is capped by the autonomy level.', 'leitvia-studio' ),
			'build',
			array(
				'destructive' => false,
				'idempotent'  => false,
			),
			array(
				'properties'           => array(
					'post_type'        => array(
						'type'        => 'string',
						'description' => __( 'post, page or a post type of the content model.', 'leitvia-studio' ),
					),
					'type'             => array(
						'type'        => 'string',
						'description' => __( 'The same as post_type.', 'leitvia-studio' ),
					),
					'title'            => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 200,
						'description' => __( 'Title of the new post.', 'leitvia-studio' ),
					),
					'content'          => array(
						'type'        => 'string',
						'minLength'   => 1,
						'description' => __( 'Block markup; not together with sections.', 'leitvia-studio' ),
					),
					'sections'         => Build::sections_schema(),
					'excerpt'          => array(
						'type'      => 'string',
						'maxLength' => 1000,
					),
					'slug'             => array(
						'type'    => 'string',
						'pattern' => '^[a-z0-9-]+$',
					),
					'parent'           => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'ID of the parent entry of the same hierarchical post type.', 'leitvia-studio' ),
					),
					'date'             => $date,
					'menu_order'       => self::menu_order_schema(),
					'template'         => array(
						'type'        => 'string',
						'description' => __( 'Template of the contract: page templates such as page-docs for pages, single templates for the other types.', 'leitvia-studio' ),
					),
					'kind'             => array(
						'type'        => 'string',
						'enum'        => Build::PAGE_KINDS,
						'description' => __( 'Kind of a page.', 'leitvia-studio' ),
					),
					'author'           => self::author_schema(),
					'author_name'      => self::author_name_schema(),
					'author_page'      => self::author_page_schema(),
					'terms'            => self::terms_schema(),
					'primary_category' => self::primary_schema(),
					'fields'           => self::fields_schema(),
					'rows'             => self::rows_schema(),
					'featured_image'   => self::image_schema( true ),
					'status'           => array(
						'type' => 'string',
						'enum' => self::STATUSES,
					),
					'comment_status'   => self::comment_status_schema(),
					'ai_generated'     => array(
						'type'        => 'boolean',
						'description' => __( 'Whether AI wrote the text; it then shows a note that says so.', 'leitvia-studio' ),
					),
					'sources'          => array(
						'type'        => 'array',
						'maxItems'    => 20,
						'items'       => array(
							'type'      => 'string',
							'format'    => 'uri',
							'maxLength' => 2000,
						),
						'description' => __( 'URLs of the sources of the text, stored with it.', 'leitvia-studio' ),
					),
					'seo'              => Seo::page_schema(),
					'language'         => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9_-]+$',
						'description' => __( 'With Polylang: language slug, such as de.', 'leitvia-studio' ),
					),
					'translation_of'   => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'With language: ID of the post it translates.', 'leitvia-studio' ),
					),
				),
				'required'             => array( 'title' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_create' ),
			details: __( 'Creates a post, a page or an entry of the content model from block markup or patterns; base_hash is empty. Post types come from leitvia/get-content-model, sections work as in leitvia/compose-page. The content runs through the same checks as leitvia/update-content. Terms take IDs, names or slugs; a name no term has yet creates the term with the content, in categories at the top level and only for a user who may manage them, and in a change package it stays a name until the package is applied. Fields follow the content model; required fields must be set before publishing. rows fill the repeaters of an entry. The featured image needs alt text (leitvia/set-alt-text) or the decorative mark, or names the file of an image that waits in the same package from leitvia/add-media. The status is capped by the autonomy level. ai_generated adds a visible note to the text. With Polylang language and translation_of make it a translation.', 'leitvia-studio' )
		);
		Abilities::read(
			'leitvia/list-content',
			__( 'List content', 'leitvia-studio' ),
			__( 'Lists posts, pages and entries of the content model, newest first; to find a post, fields compact gives ID, type, status, title, slug, link and hash only. In full also dates, author, excerpt, terms, fields, rows, the open package that waits for each, protected for content behind a password (open to users who may edit it, the password never shows) and, if hierarchical, parent and path. With Polylang also language and translations. Filter by type, status, parent, language, search text and dates. terms_of adds the terms of one taxonomy with their IDs, 500 per page. Only content agents may read.', 'leitvia-studio' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'post_type'    => array(
						'type'        => 'string',
						'description' => __( 'One post type; empty for all content types.', 'leitvia-studio' ),
					),
					'type'         => array(
						'type'        => 'string',
						'description' => __( 'The same as post_type.', 'leitvia-studio' ),
					),
					'status'       => array(
						'type' => 'string',
						'enum' => array_merge( self::LIST_STATUSES, array( 'any' ) ),
					),
					'search'       => $search,
					'parent'       => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'description' => __( 'Only the children of this page or entry, 0 for the top level.', 'leitvia-studio' ),
					),
					'language'     => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9_-]+$',
						'description' => __( 'With Polylang: only this language (slug).', 'leitvia-studio' ),
					),
					'fields'       => array(
						'type'        => 'string',
						'enum'        => array( 'full', 'compact' ),
						'default'     => 'full',
						'description' => __( 'compact returns only id, type, status, title, slug, link and hash per item, with path, language and package where it has them: enough to find a post, at a fraction of the size.', 'leitvia-studio' ),
					),
					'since'        => array( 'description' => __( 'Only content modified after this date.', 'leitvia-studio' ) ) + $date,
					'after'        => array( 'description' => __( 'Only content dated after this date.', 'leitvia-studio' ) ) + $date,
					'limit'        => $limit,
					'page'         => $page,
					'terms_of'     => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9_-]+$',
						'description' => __( 'A taxonomy of the listed content types, such as category or post_tag: term_list then names its terms with id, slug, name, count of posts, parent, description and hash, for taxQuery of a query loop, terms of a post or leitvia/update-term, up to 500 per call by name. Combine with limit 1 when only the terms count.', 'leitvia-studio' ),
					),
					'terms_page'   => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'default'     => 1,
						'description' => __( 'Page of term_list, 500 terms each; term_list_next names the following page, null at the end. Only with terms_of.', 'leitvia-studio' ),
					),
					'terms_search' => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 100,
						'description' => __( 'Only terms whose name or slug contains this text. Only with terms_of.', 'leitvia-studio' ),
					),
					'terms_slugs'  => array(
						'type'        => 'array',
						'minItems'    => 1,
						'maxItems'    => 100,
						'items'       => array(
							'type'    => 'string',
							'pattern' => '^[^\s]+$',
						),
						'description' => __( 'Only the terms with these slugs, such as the categories a query loop should show. Only with terms_of.', 'leitvia-studio' ),
					),
				),
				'additionalProperties' => false,
			),
			array_replace_recursive(
				$list,
				array(
					'properties' => array(
						'term_list_total' => array(
							'type'        => 'integer',
							'description' => __( 'Number of terms of terms_of that match terms_search and terms_slugs; only with terms_of.', 'leitvia-studio' ),
						),
						'term_list_next'  => array(
							'type'        => array( 'integer', 'null' ),
							'description' => __( 'terms_page of the following terms, null at the end; only with terms_of.', 'leitvia-studio' ),
						),
						'term_list'       => array(
							'type'        => 'array',
							'description' => __( 'Terms of terms_of by name, up to 500 per page; only with terms_of.', 'leitvia-studio' ),
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'id'          => array( 'type' => 'integer' ),
									'slug'        => array( 'type' => 'string' ),
									'name'        => array( 'type' => 'string' ),
									'count'       => array( 'type' => 'integer' ),
									'parent'      => array( 'type' => 'integer' ),
									'description' => array(
										'type'        => 'string',
										'description' => __( 'Description of the term, the intro of its archive, as HTML.', 'leitvia-studio' ),
									),
									'hash'        => array(
										'type'        => 'string',
										'description' => __( 'base_hash of leitvia/update-term for this term.', 'leitvia-studio' ),
									),
								),
							),
						),
					),
				)
			),
			static fn( $input ) => self::list( is_array( $input ) ? $input : array() ),
			details: __( 'Lists posts, pages and entries of the content model, newest first, with hash, terms and the open package that waits for each. Per item: ID, type, status, title, slug, date, modified, author (ID) and author_name as visitors see it, excerpt, terms, fields, rows of repeaters, link, hash and package. Filter by type, status, search text, modified since and published after a date. terms_of adds the terms of one taxonomy with their IDs (term_list), such as the categories for taxQuery of a query loop, 500 per page (terms_page, term_list_next), found by part of their name or slug (terms_search) or by their slugs (terms_slugs). Only content agents may read; no comments, users or form entries. With Polylang items carry language and translations (IDs by language).', 'leitvia-studio' ) . ' ' . __( 'fields compact returns only ID, type, status, title, slug, link and hash per item, with path, language and package where it has them, to find a post before reading it.', 'leitvia-studio' )
		);
		Abilities::read(
			'leitvia/list-media',
			__( 'List media', 'leitvia-studio' ),
			__( 'Lists the media library, newest first: ID, URL, file name, MIME type, file size, alt text, caption, whether it was made with AI, focal point, width, height, every size of the image and hash (the base_hash for leitvia/set-alt-text). Filter by IDs (include, in their order), search text, MIME type and upload date.', 'leitvia-studio' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'include' => array(
						'type'        => 'array',
						'items'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'minItems'    => 1,
						'maxItems'    => self::MAX_LIMIT,
						'description' => __( 'Only these attachment IDs, in this order. IDs that are no media of the library are left out.', 'leitvia-studio' ),
					),
					'search'  => $search + array( 'description' => __( 'Text in the title, caption or file name.', 'leitvia-studio' ) ),
					'mime'    => array(
						'type'    => 'string',
						'pattern' => '^[a-z]+(/[a-z0-9.+-]+)?$',
					),
					'after'   => array( 'description' => __( 'Only content dated after this date.', 'leitvia-studio' ) ) + $date,
					'limit'   => $limit,
					'page'    => $page,
				),
				'additionalProperties' => false,
			),
			$list,
			static fn( $input ) => self::media( is_array( $input ) ? $input : array() ),
			details: __( 'Lists the media library, newest first: ID, URL, file name, MIME type, file size in bytes, alt text, caption (with its links, empty for none), whether it was made with AI (ai, see ai_generated of leitvia/add-media), focal (the focal point as "x y" from focal of leitvia/set-alt-text, empty for the middle), width, height, sizes (every file of the image with its size name for sizeSlug, width, height, MIME type, file size in bytes and URL, lightest first; a heavy PNG has full-webp, the whole image as WebP) and hash (the base_hash for leitvia/set-alt-text). Filter by IDs (include, in their order, for example the images of a gallery), by search text in title, caption and file name, MIME type (image, image/png or application/pdf) and uploaded after a date.', 'leitvia-studio' )
		);
		Abilities::read(
			'leitvia/get-site-health',
			__( 'Get site health', 'leitvia-studio' ),
			__( 'Returns the versions of WordPress, PHP, the theme and the plugins and the updates WordPress knows of, read from its last update check; nothing is requested. mcp gives the address of the MCP server of Leitvia Studio (url), its protocol revisions (protocols) and the version of an active MCP Adapter (version, empty without one); the server answers without the adapter. addons holds what add-ons report about themselves by their slug, such as whether they are set up. Needs a user who may view the Site Health checks, usually an administrator, or the agent role.', 'leitvia-studio' ),
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
			),
			array( 'type' => 'object' ),
			static fn() => self::health(),
			false,
			static fn(): bool => Abilities::can_use() && ( current_user_can( 'view_site_health_checks' ) || Gateway::is_agent() )
		);
	}

	/**
	 * Schema of a date.
	 *
	 * @return array<string, mixed>
	 */
	public static function date_schema(): array {
		return array(
			'type'        => 'string',
			'pattern'     => '^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?)?$',
			'description' => __( 'Date in the time zone of the site, YYYY-MM-DD or YYYY-MM-DDTHH:MM:SS. Leave it out to publish now: status publish without a date takes the time of the site.', 'leitvia-studio' ),
		);
	}

	/**
	 * Schema of menu_order, shared by create-content and update-content.
	 *
	 * @return array<string, mixed>
	 */
	public static function menu_order_schema(): array {
		return array(
			'type'        => 'integer',
			'minimum'     => -1000000,
			'maximum'     => 1000000,
			'description' => __( 'Order of the post among its siblings, lower first (menu_order), such as 10, 20, 30 for espresso before cappuccino in a menu. Lists sorted by order follow it; 0 by default.', 'leitvia-studio' ),
		);
	}

	/**
	 * Rejection of a date that does not fit the status, with the time of the site, so a clock that differs from the one
	 * of the caller shows. Shared by create-content and update-content.
	 *
	 * @param string               $now    Time of the site, Y-m-d H:i:s.
	 * @param array<string, mixed> $target Target for the rejection.
	 */
	public static function invalid_date( string $now, array $target ): \WP_Error {
		/* translators: %s: date and time of the site, YYYY-MM-DD HH:MM:SS. */
		return Block_Edit::invalid( 'date', sprintf( __( 'Use a valid date. Status future needs a date in the future, a date in the future needs status future. The time of the site is %s; to publish now, leave the date out.', 'leitvia-studio' ), $now ), $target );
	}

	/**
	 * Schema of comment_status, shared by create-content and update-content.
	 *
	 * @return array<string, mixed>
	 */
	public static function comment_status_schema(): array {
		return array(
			'type'        => 'string',
			'enum'        => array( 'open', 'closed' ),
			'description' => __( 'Whether visitors may comment; without it a new post is closed for comments, whatever the default of the site. Pingbacks and trackbacks are closed on every new post.', 'leitvia-studio' ),
		);
	}

	/**
	 * Schema of the author, shared by create-content and update-content.
	 *
	 * @return array<string, mixed>
	 */
	public static function author_schema(): array {
		return array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'User ID of the author, as author in leitvia/list-content shows it; the user must be able to edit this post type. Without it a new post belongs to the user who writes it. An author without a display name of their own shows as the name of the site, never as the login.', 'leitvia-studio' ),
		);
	}

	/**
	 * Schema of the name of an author without an account.
	 *
	 * @return array<string, mixed>
	 */
	public static function author_name_schema(): array {
		return array(
			'type'        => 'string',
			'maxLength'   => 100,
			'description' => __( 'Name of an author without an account here, for example from a migration: the post shows it as its author name and in its structured data (Person), and no user is created. Empty removes it, then the post shows its user again.', 'leitvia-studio' ),
		);
	}

	/**
	 * Schema of the page about an author without an account.
	 *
	 * @return array<string, mixed>
	 */
	public static function author_page_schema(): array {
		return array(
			'type'        => 'integer',
			'minimum'     => 0,
			'description' => __( 'ID of a published page about the author of author_name, such as an about or team page: the author name links to it and the structured data (Person) names it as url, which Google News asks for. 0 removes it.', 'leitvia-studio' ),
		);
	}

	/**
	 * Schema of the primary category.
	 *
	 * @return array<string, mixed>
	 */
	public static function primary_schema(): array {
		return array(
			'type'        => array( 'integer', 'string' ),
			'description' => __( 'Primary category in Rank Math or Yoast SEO: ID, name or slug of a category of the post. Empty clears it.', 'leitvia-studio' ),
		);
	}

	/**
	 * Schema of terms by taxonomy.
	 *
	 * @return array<string, mixed>
	 */
	public static function terms_schema(): array {
		return array(
			'type'                 => 'object',
			'description'          => __( 'Terms by taxonomy, such as {"category": ["News"], "post_tag": ["events", 12]}: IDs as numbers, names or slugs as text. A new term with its own slug or description goes as an object, such as {"name": "Garden design", "slug": "garden", "description": "<p>…</p>"}; text makes a term named after the text. They replace the terms of that taxonomy.', 'leitvia-studio' ),
			'additionalProperties' => array(
				'type'     => 'array',
				'maxItems' => 20,
				'items'    => array(
					'type'                 => array( 'integer', 'string', 'object' ),
					'minLength'            => 1,
					'maxLength'            => 200,
					'properties'           => array(
						'name'        => array(
							'type'        => 'string',
							'description' => __( 'Name of the new term.', 'leitvia-studio' ),
							'minLength'   => 1,
							'maxLength'   => 200,
						),
						'slug'        => array(
							'type'      => 'string',
							'maxLength' => 200,
							'pattern'   => '^[a-z0-9-]*$',
						),
						'description' => array(
							'type'      => 'string',
							'maxLength' => 10000,
						),
					),
					'required'             => array( 'name' ),
					'additionalProperties' => false,
				),
			),
		);
	}

	/**
	 * Schema of fields of the content model.
	 *
	 * @return array<string, mixed>
	 */
	public static function fields_schema(): array {
		return array(
			'type'        => 'object',
			'description' => __( 'Values of the fields and relations of the content model by meta key; null empties a field.', 'leitvia-studio' ),
		);
	}

	/**
	 * Schema of the rows of repeaters, shared by create-content and update-content.
	 *
	 * @return array<string, mixed>
	 */
	public static function rows_schema(): array {
		return array(
			'type'                 => 'object',
			'description'          => __( 'Rows of the repeaters of an entry by repeater key, such as {"event_agenda": [{"title": "Welcome", "session_time": "09:00"}]}: title and the field keys of the repeater from leitvia/get-content-model. A list replaces the rows of its repeater in this order, an empty list removes them; repeaters you leave out stay.', 'leitvia-studio' ),
			'additionalProperties' => array(
				'type'     => 'array',
				'maxItems' => 100,
				'items'    => array( 'type' => 'object' ),
			),
		);
	}

	/**
	 * Schema of a featured image.
	 *
	 * @param bool $file Whether the image may name a file waiting in the package (create-content only).
	 * @return array<string, mixed>
	 */
	public static function image_schema( bool $file ): array {
		$schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'id'         => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => __( 'Attachment ID of an image, 0 to remove the featured image.', 'leitvia-studio' ),
				),
				'decorative' => array(
					'type'        => 'boolean',
					'description' => __( 'Whether the image only decorates, so it needs no alt text.', 'leitvia-studio' ),
				),
			),
			'additionalProperties' => false,
		);
		if ( $file ) {
			$schema['properties']['file'] = array(
				'type'        => 'string',
				'maxLength'   => 200,
				'description' => __( 'File name of an image that waits in the same package from leitvia/add-media, instead of id; it is resolved when the package is applied.', 'leitvia-studio' ),
			);
		}
		return $schema;
	}

	/**
	 * Post types list-content lists and update-content changes: posts, pages, entry types of the content model and the
	 * post types of other plugins it adopts, as far as they are in scope.
	 *
	 * @return list<string>
	 */
	public static function types(): array {
		$model = array_filter( Registrar::post_types(), static fn( string $type ): bool => ! Registrar::is_repeater( $type ) );
		return array_values( array_intersect( array_merge( array( 'post', 'page' ), $model, Scope::adopted() ), Scope::post_types() ) );
	}

	/**
	 * The rejection of a post type create-content and import-post do not create, else null.
	 *
	 * @param string               $type   Post type.
	 * @param array<string, mixed> $target Target of the rejection.
	 */
	public static function invalid_type( string $type, array $target ): ?\WP_Error {
		if ( in_array( $type, Scope::adopted(), true ) ) {
			return Block_Edit::invalid( 'post_type', __( 'This post type belongs to another plugin, which creates its entries: agents list and change them (leitvia/list-content, leitvia/update-content) but do not create them. A person creates the entry in that plugin.', 'leitvia-studio' ), $target, 'leitvia/list-content' );
		}
		return in_array( $type, self::creatable(), true ) ? null : Block_Edit::invalid( 'post_type', __( 'Use post, page or a post type of the content model that agents may change.', 'leitvia-studio' ), $target, 'leitvia/get-content-model' );
	}

	/**
	 * Post types create-content and import-post create: types() without the adopted types of other plugins, whose
	 * entries come from the plugin that registers them.
	 *
	 * @return list<string>
	 */
	public static function creatable(): array {
		return array_values( array_diff( self::types(), Scope::adopted() ) );
	}

	/**
	 * Meta keys of add-ons in the state of a post of a content type, see the filter leitvia_studio_post_meta. Hashes
	 * leaves them out while they are empty, so the hash of every other post stays as it was.
	 *
	 * @param string $type Post type.
	 * @return list<string>
	 */
	public static function addon_meta( string $type ): array {
		/**
		 * Filters the post meta keys of add-ons that belong to the state of a post, by post type, so writes through the
		 * pipeline set them, change packages and rollbacks restore them and hashes cover them. Only post types agents
		 * may edit (post, page and the types of the content model) take them. For example the dates of an add-on on
		 * posts: $keys['post'][] = '_my_addon_date'.
		 *
		 * @param array<string, list<string>> $keys Meta keys by post type.
		 */
		$keys = (array) apply_filters( 'leitvia_studio_post_meta', array() );
		return array_values( array_filter( array_map( 'strval', (array) ( $keys[ $type ] ?? array() ) ) ) );
	}

	/**
	 * Taxonomies of a content type agents may set: categories, tags and taxonomies of the content model.
	 *
	 * @param string $type Post type.
	 * @return list<string>
	 */
	public static function taxonomies( string $type ): array {
		return array_values( array_filter( get_object_taxonomies( $type ), static fn( string $taxonomy ): bool => in_array( $taxonomy, array( 'category', 'post_tag' ), true ) || Registrar::owns_taxonomy( $taxonomy ) ) );
	}

	/**
	 * Fields and relations of the content model for a post type, by meta key; a relation has type relation and to.
	 *
	 * @param string $type Post type.
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields( string $type ): array {
		$model  = Model::current();
		$fields = array();
		foreach ( (array) ( $model['postTypes'][ $type ]['fields'] ?? array() ) as $key => $field ) {
			if ( Registrar::owns_meta( $type, (string) $key ) ) {
				$fields[ (string) $key ] = (array) $field;
			}
		}
		foreach ( (array) ( $model['relations'] ?? array() ) as $key => $relation ) {
			if ( ( $relation['from'] ?? '' ) === $type && Registrar::owns_meta( $type, (string) $key ) ) {
				$fields[ (string) $key ] = array( 'type' => 'relation' ) + (array) $relation;
			}
		}
		return $fields;
	}

	/**
	 * Repeaters of an entry type of the content model whose row type Studio registered, by repeater key.
	 *
	 * @param string $type Post type.
	 * @return array<string, array<string, mixed>>
	 */
	public static function repeaters( string $type ): array {
		$repeaters = array();
		foreach ( (array) ( Model::current()['postTypes'][ $type ]['repeaters'] ?? array() ) as $key => $repeater ) {
			if ( is_array( $repeater ) && Registrar::owns_post_type( (string) ( $repeater['postType'] ?? '' ) ) ) {
				$repeaters[ (string) $key ] = $repeater;
			}
		}
		return $repeaters;
	}

	/**
	 * Row posts of a repeater of an entry in their order, trashed ones left out.
	 *
	 * @param int    $id   Entry ID.
	 * @param string $type Row post type.
	 * @return list<int>
	 */
	private static function row_ids( int $id, string $type ): array {
		return array_values(
			array_map(
				'intval',
				get_posts(
					array(
						'post_type'   => $type,
						'post_parent' => $id,
						'post_status' => 'any',
						'fields'      => 'ids',
						'numberposts' => -1,
						'orderby'     => array(
							'menu_order' => 'ASC',
							'ID'         => 'ASC',
						),
					)
				)
			)
		);
	}

	/**
	 * Rows of a repeater of an entry as the state holds them: title and the declared fields per row, in their order.
	 *
	 * @param int                  $id       Entry ID.
	 * @param array<string, mixed> $repeater Repeater declaration.
	 * @return list<array<string, mixed>>
	 */
	private static function rows( int $id, array $repeater ): array {
		$rows = array();
		foreach ( self::row_ids( $id, (string) $repeater['postType'] ) as $row ) {
			$values = array( 'title' => (string) get_post_field( 'post_title', $row, 'raw' ) );
			foreach ( array_keys( (array) ( $repeater['fields'] ?? array() ) ) as $key ) {
				$values[ (string) $key ] = get_post_meta( $row, (string) $key, true );
			}
			$rows[] = $values;
		}
		return $rows;
	}

	/**
	 * Writes the rows of a state over the rows of the entry: the first rows are updated in place, more rows are added,
	 * fewer rows delete the rest (forced, agents cannot see the trash). A repeater whose rows did not change is left
	 * as it is.
	 *
	 * @param int                  $id    Entry ID.
	 * @param array<string, mixed> $state State.
	 */
	public static function set_rows( int $id, array $state ): bool {
		$repeaters = isset( $state['rows'] ) ? self::repeaters( (string) get_post_type( $id ) ) : array();
		foreach ( (array) ( $state['rows'] ?? array() ) as $key => $rows ) {
			$repeater = $repeaters[ (string) $key ] ?? null;
			$rows     = array_values( (array) $rows );
			if ( ! $repeater || self::rows( $id, $repeater ) == $rows ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Stored states went through JSON, rows read back hold strings.
				continue;
			}
			$type     = (string) $repeater['postType'];
			$existing = self::row_ids( $id, $type );
			foreach ( $rows as $index => $row ) {
				$row     = (array) $row;
				$data    = array(
					'post_type'   => $type,
					'post_parent' => $id,
					'post_status' => 'inherit',
					'menu_order'  => $index,
					'post_title'  => (string) ( $row['title'] ?? '' ),
				);
				$written = isset( $existing[ $index ] ) ? wp_update_post( wp_slash( array( 'ID' => $existing[ $index ] ) + $data ), true ) : wp_insert_post( wp_slash( $data ), true );
				if ( is_wp_error( $written ) ) {
					return false;
				}
				foreach ( array_keys( (array) ( $repeater['fields'] ?? array() ) ) as $field ) {
					$value = $row[ $field ] ?? '';
					if ( in_array( $value, array( '', null ), true ) ) {
						delete_post_meta( (int) $written, (string) $field );
					} else {
						update_post_meta( (int) $written, (string) $field, wp_slash( $value ) );
					}
				}
			}
			foreach ( array_slice( $existing, count( $rows ) ) as $gone ) {
				wp_delete_post( $gone, true );
			}
		}
		return true;
	}

	/**
	 * Rows of the input for a repeater: objects with title and the field keys of the repeater, each value checked as a
	 * field, required fields set.
	 *
	 * @param string               $key      Repeater key.
	 * @param array<string, mixed> $repeater Repeater declaration.
	 * @param mixed                $rows     Rows of the input.
	 * @param array<string, mixed> $target   Target for rejections.
	 * @return list<array<string, mixed>>|\WP_Error
	 */
	private static function input_rows( string $key, array $repeater, $rows, array $target ) {
		$type   = (string) $repeater['postType'];
		$fields = (array) ( $repeater['fields'] ?? array() );
		$out    = array();
		foreach ( array_values( (array) $rows ) as $index => $row ) {
			$at = $target + array(
				'repeater' => $key,
				'row'      => $index,
			);
			if ( ! is_array( $row ) ) {
				return Block_Edit::invalid( 'rows', __( 'Each row is an object with title and the field keys of the repeater.', 'leitvia-studio' ), $at, 'leitvia/get-content-model' );
			}
			$unknown = array_diff( array_map( 'strval', array_keys( $row ) ), array_merge( array( 'title' ), array_map( 'strval', array_keys( $fields ) ) ) );
			if ( $unknown ) {
				/* translators: %s: list of keys */
				return Block_Edit::invalid( 'rows', sprintf( __( 'The repeater has no field with these keys: %s. Read the content model for its fields.', 'leitvia-studio' ), implode( ', ', $unknown ) ), $at, 'leitvia/get-content-model' );
			}
			$values = array( 'title' => sanitize_text_field( (string) ( $row['title'] ?? '' ) ) );
			foreach ( $fields as $field => $declaration ) {
				$value = array_key_exists( $field, $row ) ? self::field( $type, (string) $field, (array) $declaration, $row[ $field ], $at ) : '';
				if ( is_wp_error( $value ) ) {
					return $value;
				}
				if ( ! empty( $declaration['required'] ) && in_array( $value, array( '', null ), true ) ) {
					/* translators: %s: field label */
					return Block_Edit::invalid( 'rows', sprintf( __( 'Every row needs the required field %s.', 'leitvia-studio' ), (string) ( $declaration['label'] ?? $field ) ), $at, 'leitvia/get-content-model' );
				}
				$values[ (string) $field ] = $value;
			}
			$out[] = $values;
		}
		// The same checks as rows saved in the editor (Entries::invalid()), such as a weekday declared unique.
		$error = Entries::invalid(
			array_map(
				static fn( array $row ): array => array(
					'title' => $row['title'],
					'meta'  => $row,
				),
				$out
			),
			$repeater
		);
		if ( '' !== $error ) {
			return Block_Edit::invalid( 'rows', $error, $target + array( 'repeater' => $key ), 'leitvia/get-content-model' );
		}
		return $out;
	}

	/**
	 * Part of the state of a post of a content type: post_date, post_author, terms by taxonomy (IDs), under meta_input
	 * the featured image, the template, the fields of the content model, the SEO meta update-seo writes (Seo::keys()),
	 * for a page PAGE_META, and the rows of its repeaters under rows. Empty for other post types.
	 *
	 * @param int    $id   Post ID.
	 * @param string $type Post type.
	 * @return array<string, mixed>
	 */
	public static function state( int $id, string $type ): array {
		if ( ! in_array( $type, self::types(), true ) ) {
			return array();
		}
		$state = array(
			'post_date'   => (string) get_post_field( 'post_date', $id, 'raw' ),
			'post_author' => (int) get_post_field( 'post_author', $id, 'raw' ),
		);
		// The ID of the post in each language where Polylang translates its type (Model\Languages); Hashes leaves it out.
		if ( Languages::managed( $type ) ) {
			$state['translations'] = Languages::translations( $id );
		}
		foreach ( self::taxonomies( $type ) as $taxonomy ) {
			$ids = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );
			$ids = is_array( $ids ) ? array_map( 'intval', $ids ) : array();
			sort( $ids );
			$state['terms'][ $taxonomy ] = $ids;
		}
		if ( post_type_supports( $type, 'thumbnail' ) ) {
			$state['meta_input']['_thumbnail_id'] = (int) get_post_thumbnail_id( $id );
			// The place of the featured image of this post (update-content featured_image_place); Hashes leaves it out while
			// it is empty, so the hash of every other post stays as it was.
			$state['meta_input'][ Setup::FEATURED_IMAGE_META ] = (string) get_post_meta( $id, Setup::FEATURED_IMAGE_META, true );
		}
		$state['meta_input']['_wp_page_template'] = (string) get_post_meta( $id, '_wp_page_template', true );
		// The name of an author without an account; Hashes leaves it out while it is empty, so the hash of every other
		// post stays as it was.
		$state['meta_input'][ \LeitviaStudio\News\Schema::AUTHOR_NAME_META ] = (string) get_post_meta( $id, \LeitviaStudio\News\Schema::AUTHOR_NAME_META, true );
		$state['meta_input'][ \LeitviaStudio\News\Schema::AUTHOR_PAGE_META ] = (string) get_post_meta( $id, \LeitviaStudio\News\Schema::AUTHOR_PAGE_META, true );
		// The lead symbol of a page and the hub of a post or entry (set-page-structure icon and hub); Hashes leaves them
		// out while they are empty, so the hash of every other page, post and entry stays as it was.
		if ( 'page' === $type ) {
			$state['meta_input'][ \LeitviaStudio\Seo\Cluster::ICON_META ] = (string) get_post_meta( $id, \LeitviaStudio\Seo\Cluster::ICON_META, true );
			// The kind of a page (set-page-structure kind), so a rollback restores it; Hashes leaves it out while it is empty.
			$state['meta_input']['_leitvia_page_kind'] = (string) get_post_meta( $id, '_leitvia_page_kind', true );
			// A page without breadcrumbs (set-page-structure breadcrumbs false); not counted while empty, as kind.
			$state['meta_input'][ \LeitviaStudio\Seo\Cluster::NO_BREADCRUMBS_META ] = (string) get_post_meta( $id, \LeitviaStudio\Seo\Cluster::NO_BREADCRUMBS_META, true );
			// Short title and group of a page in the breadcrumbs (set-page-structure); not counted while empty, as kind.
			$state['meta_input'][ \LeitviaStudio\Seo\Cluster::CRUMB_TITLE_META ] = (string) get_post_meta( $id, \LeitviaStudio\Seo\Cluster::CRUMB_TITLE_META, true );
			$state['meta_input'][ \LeitviaStudio\Seo\Cluster::CRUMB_GROUP_META ] = (string) get_post_meta( $id, \LeitviaStudio\Seo\Cluster::CRUMB_GROUP_META, true );
			// The language of the text of a page (set-page-structure language); not counted while empty, as kind.
			$state['meta_input'][ \LeitviaStudio\Seo\Content_Language::META ] = (string) get_post_meta( $id, \LeitviaStudio\Seo\Content_Language::META, true );
			// The reason a page follows an approved design (design of compose-page, set-page-structure); not counted while empty.
			$state['meta_input'][ \LeitviaStudio\Gateway\Composition::DESIGN_META ] = (string) get_post_meta( $id, \LeitviaStudio\Gateway\Composition::DESIGN_META, true );
		} elseif ( is_post_type_viewable( $type ) ) {
			$state['meta_input'][ \LeitviaStudio\Seo\Cluster::HUB_META ]            = (string) get_post_meta( $id, \LeitviaStudio\Seo\Cluster::HUB_META, true );
			$state['meta_input'][ \LeitviaStudio\Seo\Cluster::NO_BREADCRUMBS_META ] = (string) get_post_meta( $id, \LeitviaStudio\Seo\Cluster::NO_BREADCRUMBS_META, true );
		}
		foreach ( array_merge( array_keys( self::fields( $type ) ), Seo::keys(), 'page' === $type ? self::PAGE_META : array() ) as $key ) {
			$state['meta_input'][ $key ] = get_post_meta( $id, $key, true );
		}
		foreach ( self::addon_meta( $type ) as $key ) {
			$state['meta_input'][ $key ] ??= get_post_meta( $id, $key, true );
		}
		// The primary category of the SEO plugin; Hashes leaves it out while it is empty.
		if ( isset( $state['terms']['category'] ) && '' !== Seo::primary_key() ) {
			$state['meta_input'][ Seo::primary_key() ] = (string) get_post_meta( $id, Seo::primary_key(), true );
		}
		if ( 'page' === $type ) {
			// The offerings of an add-on a page names (set-page-structure offerings); Hashes leaves them out while they
			// are empty, so the hash of every other page stays as it was.
			$state['meta_input'][ \LeitviaStudio\Seo\Cluster::OFFERINGS_META ] = get_post_meta( $id, \LeitviaStudio\Seo\Cluster::OFFERINGS_META, true );
		}
		if ( 'page' === $type ) {
			// The books of a page (set-page-structure books); not counted while empty, as offerings.
			$state['meta_input'][ \LeitviaStudio\Seo\Cluster::BOOKS_META ] = get_post_meta( $id, \LeitviaStudio\Seo\Cluster::BOOKS_META, true );
		}
		if ( 'page' === $type ) {
			// The topic of the news of a page (set-page-structure news); not counted while empty, as offerings.
			$state['meta_input'][ \LeitviaStudio\Seo\Related_News::META ] = get_post_meta( $id, \LeitviaStudio\Seo\Related_News::META, true );
		}
		foreach ( self::repeaters( $type ) as $key => $repeater ) {
			$state['rows'][ $key ] = self::rows( $id, $repeater );
		}
		return $state;
	}

	/**
	 * Fields of a state for wp_insert_post(): without terms and rows, without empty meta (Pipeline deletes the empty meta a
	 * post has, so a rollback leaves no empty value where there was none: plugins read empty other than missing), with
	 * post_date_gmt when the date changes, so a draft keeps the date it was given. 0 in a number or integer field of the
	 * content model is a value (a price of 0 is free), not empty; a state from a change package carries it as 0 even
	 * when it was sent as 0.0, since JSON drops the fraction.
	 *
	 * @param int                  $id    Post ID, 0 for a new post.
	 * @param array<string, mixed> $state State.
	 * @return array<string, mixed>
	 */
	public static function prepare( int $id, array $state ): array {
		unset( $state['terms'], $state['rows'], $state['translations'] );
		$type    = (string) ( $state['post_type'] ?? get_post_type( $id ) );
		$numbers = array_keys( array_filter( self::fields( $type ), static fn( array $field ): bool => in_array( $field['type'] ?? '', array( 'number', 'integer' ), true ) ) );
		foreach ( (array) ( $state['meta_input'] ?? array() ) as $key => $value ) {
			if ( is_numeric( $value ) && in_array( (string) $key, $numbers, true ) ) {
				continue;
			}
			if ( in_array( $value, array( '', 0, null, array() ), true ) ) {
				unset( $state['meta_input'][ $key ] );
			}
		}
		if ( ! $id ) {
			// No input opens pingbacks and trackbacks, so a new post never takes them from the default of the site.
			$state['ping_status'] = 'closed';
		}
		$date = (string) ( $state['post_date'] ?? '' );
		if ( '' !== $date && ( ! $id || get_post_field( 'post_date', $id, 'raw' ) !== $date ) ) {
			$state['post_date_gmt'] = get_gmt_from_date( $date );
		}
		return $state;
	}

	/**
	 * Writes the terms of a state. Names of new terms of a hierarchical taxonomy become terms here; core adds those of a
	 * flat taxonomy itself. Categories without any get the default category, as core does.
	 *
	 * @param int                  $id    Post ID.
	 * @param array<string, mixed> $state State.
	 */
	public static function set_terms( int $id, array $state ): bool {
		foreach ( (array) ( $state['terms'] ?? array() ) as $taxonomy => $terms ) {
			$terms = is_taxonomy_hierarchical( (string) $taxonomy ) || array_filter( (array) $terms, 'is_array' ) ? self::term_ids( (array) $terms, (string) $taxonomy ) : (array) $terms;
			$set   = match ( true ) {
				null === $terms          => false,
				'category' === $taxonomy => wp_set_post_categories( $id, $terms ),
				default                  => wp_set_post_terms( $id, $terms, (string) $taxonomy ),
			};
			if ( ! is_array( $set ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * IDs of the terms of a state: a name stays a name until the write, so it finds the term a person added while the
	 * package waited, then by its slug (a term a create of the same package made), else it adds the term. A term with name and slug (a sample term of a building block) is found by
	 * its slug, then by its name, and added with its slug and description. Null when a term cannot be added.
	 *
	 * @param array<mixed> $terms    IDs, names and terms with name, slug and description.
	 * @param string       $taxonomy Taxonomy.
	 * @return list<int>|null
	 */
	private static function term_ids( array $terms, string $taxonomy ): ?array {
		$ids = array();
		foreach ( $terms as $term ) {
			$args  = is_array( $term ) ? array_filter( array_intersect_key( $term, array_flip( array( 'slug', 'description' ) ) ), 'is_string' ) : array();
			$slug  = (string) ( $args['slug'] ?? '' );
			$term  = is_array( $term ) ? (string) ( $term['name'] ?? $slug ) : $term;
			$found = '' !== $slug ? get_term_by( 'slug', $slug, $taxonomy ) : false;
			$found = $found ? $found : ( is_string( $term ) ? get_term_by( 'name', $term, $taxonomy ) : false );
			// A post may name a term by the slug of a create of its package, which waited at plan time.
			$found = $found || ! is_string( $term ) ? $found : get_term_by( 'slug', sanitize_title( $term ), $taxonomy );
			$made  = is_string( $term ) && ! $found ? Pipeline::write_term( static fn() => wp_insert_term( wp_slash( $term ), $taxonomy, wp_slash( $args ) ) ) : null;
			if ( is_wp_error( $made ) ) {
				return null;
			}
			$ids[] = (int) ( $found ? $found->term_id : ( $made['term_id'] ?? $term ) );
		}
		return $ids;
	}

	/**
	 * State with date, terms, fields, rows and featured image of the input: each checked, a key the state of the post
	 * type does not have is invalid. Shared by create-content and update-content.
	 *
	 * @param array<string, mixed> $state  State, see state().
	 * @param array<string, mixed> $input  Input with date, author, terms, fields, rows and featured_image.
	 * @param array<string, mixed> $target Target for rejections.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function change( array $state, array $input, array $target ) {
		$type = (string) $state['post_type'];
		if ( isset( $input['date'] ) ) {
			$date = self::date( (string) $input['date'] );
			if ( null === $date || ! array_key_exists( 'post_date', $state ) ) {
				return Block_Edit::invalid( 'date', __( 'Use a valid date, YYYY-MM-DD or YYYY-MM-DDTHH:MM:SS, on a post, page or entry.', 'leitvia-studio' ), $target );
			}
			$state['post_date'] = $date;
		}
		if ( isset( $input['author'] ) ) {
			$author = self::author( $type, (int) $input['author'], $target );
			if ( is_wp_error( $author ) ) {
				return $author;
			}
			$state['post_author'] = $author;
		}
		if ( isset( $input['author_name'] ) ) {
			$state['meta_input'][ \LeitviaStudio\News\Schema::AUTHOR_NAME_META ] = sanitize_text_field( (string) $input['author_name'] );
		}
		if ( isset( $input['author_page'] ) ) {
			$page = (int) $input['author_page'];
			if ( $page && ( 'page' !== get_post_type( $page ) || 'publish' !== get_post_status( $page ) ) ) {
				return Block_Edit::invalid( 'author_page', __( 'The author page is a published page.', 'leitvia-studio' ), $target + array( 'author_page' => $page ), 'leitvia/list-content' );
			}
			$state['meta_input'][ \LeitviaStudio\News\Schema::AUTHOR_PAGE_META ] = $page ? $page : '';
		}
		foreach ( (array) ( $input['terms'] ?? array() ) as $taxonomy => $values ) {
			$terms = self::terms( (string) $taxonomy, (array) $values, $state, $target );
			if ( is_wp_error( $terms ) ) {
				return $terms;
			}
			$state['terms'][ $taxonomy ] = $terms;
		}
		if ( isset( $input['primary_category'] ) ) {
			$sent = $input['primary_category'];
			$key  = Seo::primary_key();
			if ( '' === $key || ! isset( $state['terms']['category'] ) ) {
				return Block_Edit::invalid( 'primary_category', __( 'A primary category needs a post with categories and Rank Math or Yoast SEO.', 'leitvia-studio' ), $target );
			}
			$found = '' === $sent || 0 === $sent ? array() : self::terms( 'category', array( $sent ), $state, $target );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			if ( $found && ! ( is_int( $found[0] ) && in_array( $found[0], $state['terms']['category'], true ) ) ) {
				return Block_Edit::invalid( 'primary_category', __( 'The primary category must exist and be one of the categories of the post. Create a new one with leitvia/update-term first and send it in terms too.', 'leitvia-studio' ), $target, 'leitvia/update-term' );
			}
			$state['meta_input'][ $key ] = $found ? (string) $found[0] : '';
		}
		$fields = self::fields( $type );
		foreach ( (array) ( $input['fields'] ?? array() ) as $key => $value ) {
			$value = isset( $fields[ $key ] ) ? self::field( $type, (string) $key, $fields[ $key ], $value, $target ) : Block_Edit::invalid( 'field', __( 'The post type has no field with this key. Read the content model for its fields.', 'leitvia-studio' ), $target + array( 'field' => (string) $key ), 'leitvia/get-content-model' );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			$state['meta_input'][ $key ] = $value;
		}
		$repeaters = self::repeaters( $type );
		foreach ( (array) ( $input['rows'] ?? array() ) as $key => $rows ) {
			$rows = isset( $repeaters[ $key ] ) && array_key_exists( (string) $key, (array) ( $state['rows'] ?? array() ) )
				? self::input_rows( (string) $key, $repeaters[ $key ], $rows, $target )
				: Block_Edit::invalid( 'rows', __( 'The post type has no repeater with this key. Read the content model for its repeaters.', 'leitvia-studio' ), $target + array( 'repeater' => (string) $key ), 'leitvia/get-content-model' );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$state['rows'][ $key ] = $rows;
		}
		if ( isset( $input['featured_image']['id'] ) ) {
			$image = (int) $input['featured_image']['id'];
			if ( ! array_key_exists( '_thumbnail_id', (array) ( $state['meta_input'] ?? array() ) ) ) {
				return Block_Edit::invalid( 'featured_image', __( 'This post type has no featured image.', 'leitvia-studio' ), $target );
			}
			$invalid = $image ? self::invalid_image( $image, ! empty( $input['featured_image']['decorative'] ), $target ) : null;
			if ( $invalid ) {
				return $invalid;
			}
			$state['meta_input']['_thumbnail_id'] = $image;
		}
		return $state;
	}

	/**
	 * State with a new status, for update-content. A post that becomes public without a date of its own gets the date
	 * of now, as in the editor, not the day its draft began; required fields must be set by then.
	 *
	 * @param array<string, mixed> $state  State.
	 * @param string               $status New status.
	 * @param bool                 $dated  Whether the input set the date.
	 * @param array<string, mixed> $target Target for rejections.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function status( array $state, string $status, bool $dated, array $target ) {
		if ( ! array_key_exists( 'post_date', $state ) ) {
			return Block_Edit::invalid( 'status', __( 'Only posts, pages and entries have a status to change.', 'leitvia-studio' ), $target );
		}
		$now  = current_time( 'mysql' );
		$date = (string) $state['post_date'];
		if ( ( 'future' === $status && $date <= $now ) || ( 'publish' === $status && $dated && $date > $now ) ) {
			return self::invalid_date( $now, $target );
		}
		if ( 'publish' === $status && ! $dated && 'publish' !== $state['post_status'] ) {
			$state['post_date'] = $now;
		}
		$state['post_status'] = $status;
		$missing              = self::missing( (string) $state['post_type'], $state );
		if ( $missing ) {
			/* translators: %s: field labels */
			return Block_Edit::invalid( 'required', sprintf( __( 'Set these required fields before publishing, or create a draft: %s.', 'leitvia-studio' ), implode( ', ', $missing ) ), $target, 'leitvia/get-content-model' );
		}
		return $state;
	}

	/**
	 * A rejection when the template is no template of the contract for the post type: page templates for pages,
	 * single for the other types and single-<type> for its type alone (single-product for products), each only while
	 * the plugins it requires are active (page-cart needs WooCommerce); null when it fits. Shared by create-content and
	 * update-content.
	 *
	 * @param string               $type     Post type.
	 * @param string               $template Template slug.
	 * @param array<string, mixed> $target   Target for the rejection.
	 */
	public static function invalid_template( string $type, string $template, array $target ): ?\WP_Error {
		$known = array_column( (array) ( leitvia_studio_contract()->data()['templates'] ?? array() ), null, 'slug' );
		$fits  = 'page' === $type ? str_starts_with( $template, 'page' ) : in_array( $template, array( 'single', 'single-' . $type ), true );
		if ( $fits && isset( $known[ $template ] ) && '' === Recipes::missing( (array) $known[ $template ] ) ) {
			return null;
		}
		return Block_Edit::invalid( 'template', __( 'Use a template of the contract: a page template for pages, a single template for the other types. WooCommerce templates need WooCommerce.', 'leitvia-studio' ), $target, 'leitvia/get-contract' );
	}

	/**
	 * Operation of create-content.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_create( array $input ) {
		$type    = (string) ( $input['post_type'] ?? $input['type'] ?? '' );
		$target  = array( 'post' => 0 );
		$invalid = self::invalid_type( $type, $target );
		if ( $invalid ) {
			return $invalid;
		}
		if ( isset( $input['content'] ) && isset( $input['sections'] ) ) {
			return Block_Edit::invalid( 'change', __( 'Send either content or sections, not both.', 'leitvia-studio' ), $target );
		}
		$sections = isset( $input['sections'] ) ? Build::sections( (array) $input['sections'] ) : array();
		if ( is_wp_error( $sections ) ) {
			return $sections;
		}
		$status = (string) ( $input['status'] ?? 'draft' );
		$date   = isset( $input['date'] ) ? self::date( (string) $input['date'] ) : '';
		$now    = current_time( 'mysql' );
		if ( null === $date || ( 'future' === $status && ( '' === $date || $date <= $now ) ) || ( 'publish' === $status && $date > $now ) ) {
			return self::invalid_date( $now, $target );
		}
		$parent = (int) ( $input['parent'] ?? 0 );
		if ( $parent && ( ! is_post_type_hierarchical( $type ) || get_post_type( $parent ) !== $type || ! Scope::readable( $parent ) ) ) {
			return Block_Edit::invalid( 'parent', __( 'The parent must be an entry of the same hierarchical post type that agents can read.', 'leitvia-studio' ), $target + array( 'parent' => $parent ) );
		}
		$kind = (string) ( $input['kind'] ?? '' );
		if ( '' !== $kind && 'page' !== $type ) {
			return Block_Edit::invalid( 'kind', __( 'Only pages have a kind.', 'leitvia-studio' ), $target );
		}
		$template = (string) ( $input['template'] ?? '' );
		// A legal text takes the template page-legal of the contract unless the call names one, as in compose-page.
		$legal    = array_column( (array) ( leitvia_studio_contract()->data()['templates'] ?? array() ), 'slug' );
		$template = '' === $template && in_array( $kind, Build::LEGAL_TEMPLATE_KINDS, true ) && in_array( 'page-legal', $legal, true ) ? 'page-legal' : $template;
		$invalid  = '' === $template ? null : self::invalid_template( $type, $template, $target );
		if ( $invalid ) {
			return $invalid;
		}
		$sources = array();
		foreach ( (array) ( $input['sources'] ?? array() ) as $url ) {
			$parts = wp_parse_url( (string) $url );
			if ( ! is_array( $parts ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) || empty( $parts['host'] ) ) {
				return Block_Edit::invalid( 'sources', __( 'Sources must be http or https URLs.', 'leitvia-studio' ), $target );
			}
			$sources[] = esc_url_raw( (string) $url );
		}
		$media = self::waiting_media( $input, $target );
		if ( is_wp_error( $media ) ) {
			return $media;
		}
		$language = (string) ( $input['language'] ?? '' );
		$original = (int) ( $input['translation_of'] ?? 0 );
		if ( $original && '' === $language ) {
			return Block_Edit::invalid( 'language', __( 'Name the language of the translation with language.', 'leitvia-studio' ), $target );
		}
		if ( $original && ( get_post_type( $original ) !== $type || ! Scope::readable( $original ) || ! Languages::translations( $original ) ) ) {
			return Block_Edit::invalid( 'translation_of', __( 'translation_of is a post of the same type with a language of Polylang that agents can read. Take its ID from leitvia/list-content.', 'leitvia-studio' ), $target + array( 'translation_of' => $original ), 'leitvia/list-content' );
		}
		$notes = array();
		$seo   = Seo::page_seo( (array) ( $input['seo'] ?? array() ), $target, $notes );
		if ( is_wp_error( $seo ) ) {
			return $seo;
		}
		$notice  = implode( ' ', $notes );
		$meta    = array_filter(
			array(
				'_wp_page_template'  => $template,
				'_leitvia_page_kind' => $kind,
				self::AI_META        => empty( $input['ai_generated'] ) ? '' : '1',
				self::SOURCES_META   => $sources,
			)
		);
		$target += array( 'post_type' => $type ) + ( '' !== $media ? array( 'media' => $media ) : array() );
		return array(
			'area'   => 'content',
			'target' => $target,
			'kinds'  => in_array( $kind, \LeitviaStudio\Gateway\Autonomy::LEGAL_PAGES, true ) ? array( 'legal' ) : array(),
			'notice' => $notice,
			'change' => static function ( array $state ) use ( $input, $sections, $status, $date, $parent, $meta, $type, $seo, $language, $original ) {
				$content = $sections ? Build::compose( $sections ) : (string) ( $input['content'] ?? '' );
				if ( is_wp_error( $content ) ) {
					return $content;
				}
				$state = array(
					'post_title'   => (string) $input['title'],
					'post_content' => $content,
					'post_excerpt' => (string) ( $input['excerpt'] ?? '' ),
					'post_name'    => (string) ( $input['slug'] ?? '' ),
					'post_parent'  => $parent,
					'menu_order'   => (int) ( $input['menu_order'] ?? 0 ),
					'post_status'  => $status,
					'post_date'    => (string) $date,
					'terms'        => array_fill_keys( self::taxonomies( $type ), array() ),
					'meta_input'   => array_fill_keys( array_keys( self::fields( $type ) ), '' ) + ( post_type_supports( $type, 'thumbnail' ) ? array( '_thumbnail_id' => 0 ) : array() ),
					'rows'         => array_fill_keys( array_keys( self::repeaters( $type ) ), array() ),
				) + array_intersect_key( $input, array( 'comment_status' => true ) ) + $state;
				$state = self::change( $state, array_diff_key( $input, array( 'date' => true ) ), array( 'post' => 0 ) );
				if ( is_wp_error( $state ) ) {
					return $state;
				}
				$missing = self::missing( $type, $state );
				if ( $missing ) {
					/* translators: %s: field labels */
					return Block_Edit::invalid( 'required', sprintf( __( 'Set these required fields before publishing, or create a draft: %s.', 'leitvia-studio' ), implode( ', ', $missing ) ), array( 'post' => 0 ), 'leitvia/get-content-model' );
				}
				$state = Seo::write_page( $state, $seo, array( 'post' => 0 ) );
				if ( is_wp_error( $state ) ) {
					return $state;
				}
				if ( '' !== $language ) {
					$group = $original ? Languages::translations( $original ) : array();
					if ( isset( $group[ $language ] ) ) {
						return Block_Edit::invalid( 'language', __( 'The post has a translation in this language already; change that one or unlink it with leitvia/set-page-structure first.', 'leitvia-studio' ), array( 'post' => 0, 'translation' => $group[ $language ] ), 'leitvia/set-page-structure' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Target of the rejection.
					}
					$state = Languages::change( array( 'translations' => $group ) + $state, array( $language => 0 ), 0, array( 'post' => 0 ) );
					if ( is_wp_error( $state ) ) {
						return $state;
					}
				}
				$state['meta_input'] = array_filter( (array) $state['meta_input'], static fn( $value ): bool => ! in_array( $value, array( '', 0, null, array() ), true ) ) + $meta;
				$state['terms']      = array_filter( (array) $state['terms'] );
				$state['rows']       = array_filter( (array) $state['rows'] );
				return array_filter( $state, static fn( $value, string $key ): bool => ! in_array( $key, array( 'post_date', 'terms', 'meta_input', 'rows' ), true ) || ( array() !== $value && '' !== $value ), ARRAY_FILTER_USE_BOTH );
			},
		);
	}

	/**
	 * Labels of required fields without a value when the state is public, else none.
	 *
	 * @param string               $type  Post type.
	 * @param array<string, mixed> $state State.
	 * @return list<string>
	 */
	private static function missing( string $type, array $state ): array {
		if ( ! in_array( $state['post_status'], array( 'publish', 'future' ), true ) ) {
			return array();
		}
		$missing = array();
		foreach ( self::fields( $type ) as $key => $field ) {
			if ( ! empty( $field['required'] ) && in_array( $state['meta_input'][ $key ] ?? '', array( '', null ), true ) ) {
				$missing[] = (string) ( $field['label'] ?? $key );
			}
		}
		return $missing;
	}

	/**
	 * File name of the image of add-media the featured image names, '' when it names none; a rejection when no image
	 * with that name waits in the package of the key.
	 *
	 * @param array<string, mixed> $input  Input.
	 * @param array<string, mixed> $target Target for rejections.
	 * @return string|\WP_Error
	 */
	private static function waiting_media( array $input, array $target ) {
		$file = sanitize_file_name( (string) ( $input['featured_image']['file'] ?? '' ) );
		if ( '' === $file ) {
			return '';
		}
		$package = '' !== (string) ( $input['package'] ?? '' ) ? Packages::find( (string) $input['package'] ) : 0;
		foreach ( $package ? Packages::operations( $package ) : array() as $entry ) {
			if ( 'leitvia/add-media' === ( $entry['ability'] ?? '' ) && ! isset( $entry['applied'] ) && str_starts_with( (string) ( $entry['state']['post_mime_type'] ?? '' ), 'image/' ) && wp_basename( (string) ( $entry['state']['file'] ?? '' ) ) === $file ) {
				return $file;
			}
		}
		return Block_Edit::invalid( 'featured_image', __( 'No image with this file name waits in the package of this key. Add it with leitvia/add-media and the same package key first, or use the ID of an image of the library.', 'leitvia-studio' ), $target, 'leitvia/add-media' );
	}

	/**
	 * The user as author of a post of the type: someone who may edit the type, on a type with authors. Giving a post to
	 * someone else takes edit_others_posts, as in the editor.
	 *
	 * @param string               $type   Post type.
	 * @param int                  $user   User ID.
	 * @param array<string, mixed> $target Target for rejections.
	 * @return int|\WP_Error
	 */
	private static function author( string $type, int $user, array $target ) {
		$object = get_post_type_object( $type );
		if ( ! $object || ! post_type_supports( $type, 'author' ) ) {
			return Block_Edit::invalid( 'author', __( 'This post type has no author.', 'leitvia-studio' ), $target );
		}
		if ( ! get_userdata( $user ) || ! user_can( $user, $object->cap->edit_posts ) ) {
			return Block_Edit::invalid( 'author', __( 'The author must be a user of this site who may edit this post type. Take the ID from author in leitvia/list-content.', 'leitvia-studio' ), $target + array( 'author' => $user ), 'leitvia/list-content' );
		}
		if ( get_current_user_id() !== $user && ! current_user_can( $object->cap->edit_others_posts ) ) {
			return Rejection::make( 'leitvia_forbidden', __( 'Your user may not give content to another author.', 'leitvia-studio' ), 403, 'capability', $target, '', 'never' );
		}
		return $user;
	}

	/**
	 * Term IDs, and names of new terms, for a taxonomy of the state. New terms of a hierarchical taxonomy need edit_terms,
	 * as in core; they are added when the post is written, see set_terms(), so a change package shows them by name.
	 *
	 * @param string               $taxonomy Taxonomy.
	 * @param array<mixed>         $values   IDs, names or slugs, or new terms as name, slug and description.
	 * @param array<string, mixed> $state    State.
	 * @param array<string, mixed> $target   Target for rejections.
	 * @return list<int|string|array<string, string>>|\WP_Error
	 */
	private static function terms( string $taxonomy, array $values, array $state, array $target ) {
		$object = get_taxonomy( $taxonomy );
		if ( ! $object || ! isset( $state['terms'][ $taxonomy ] ) ) {
			return Block_Edit::invalid( 'taxonomy', __( 'The post type has no taxonomy of this name that agents may set.', 'leitvia-studio' ), $target + array( 'taxonomy' => $taxonomy ), 'leitvia/get-content-model' );
		}
		if ( ! current_user_can( $object->cap->assign_terms ) ) {
			return Rejection::make( 'leitvia_forbidden', __( 'Your user may not assign terms of this taxonomy.', 'leitvia-studio' ), 403, 'capability', $target + array( 'taxonomy' => $taxonomy ), '', 'never' );
		}
		$ids = array();
		$new = array();
		foreach ( $values as $value ) {
			if ( is_array( $value ) ) {
				// A new term with its own name, slug and description: found by its slug, else by its name, else added
				// with all three when the post is written (term_ids()), so the term never takes its slug as its name.
				$named = array_filter(
					array(
						'name'        => trim( sanitize_text_field( (string) ( $value['name'] ?? '' ) ) ),
						'slug'        => sanitize_title( (string) ( $value['slug'] ?? '' ) ),
						'description' => wp_kses_post( (string) ( $value['description'] ?? '' ) ),
					)
				);
				$term  = '' !== ( $named['slug'] ?? '' ) ? get_term_by( 'slug', $named['slug'], $taxonomy ) : false;
				$term  = $term instanceof \WP_Term ? $term : get_term_by( 'name', (string) ( $named['name'] ?? '' ), $taxonomy );
				if ( $term instanceof \WP_Term ) {
					$ids[] = $term->term_id;
				} elseif ( ! isset( $named['name'] ) ) {
					return Block_Edit::invalid( 'term', __( 'A new term needs a name.', 'leitvia-studio' ), $target + array( 'taxonomy' => $taxonomy ) );
				} elseif ( ! current_user_can( $object->cap->edit_terms ) ) {
					/* translators: %s: term as sent */
					return Rejection::make( 'leitvia_forbidden', sprintf( __( 'Your user may not create the term %s. Use an existing term.', 'leitvia-studio' ), $named['name'] ), 403, 'capability', $target + array( 'taxonomy' => $taxonomy ), '', 'never' );
				} else {
					$new[ 'n:' . $named['name'] ] = $named;
				}
				continue;
			}
			$term = is_int( $value ) ? get_term( $value, $taxonomy ) : get_term_by( 'name', (string) $value, $taxonomy );
			$term = $term instanceof \WP_Term || is_int( $value ) ? $term : get_term_by( 'slug', sanitize_title( (string) $value ), $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$ids[] = $term->term_id;
			} elseif ( is_int( $value ) ) {
				/* translators: %d: term ID */
				return Block_Edit::invalid( 'term', sprintf( __( 'There is no term with the ID %d. Send a name to create a new term.', 'leitvia-studio' ), $value ), $target + array( 'taxonomy' => $taxonomy ) );
			} elseif ( $object->hierarchical && ! current_user_can( $object->cap->edit_terms ) ) {
				/* translators: %s: term as sent */
				return Rejection::make( 'leitvia_forbidden', sprintf( __( 'Your user may not create the term %s. Use an existing term.', 'leitvia-studio' ), (string) $value ), 403, 'capability', $target + array( 'taxonomy' => $taxonomy ), '', 'never' );
			} elseif ( '' !== trim( (string) $value ) ) {
				$new[ 'n:' . trim( (string) $value ) ] ??= trim( (string) $value );
			}
		}
		$ids = array_values( array_unique( $ids ) );
		sort( $ids );
		return array_merge( $ids, array_values( $new ) );
	}

	/**
	 * Valid and sanitized value of a field of the content model; null empties it. Relations take posts of the target
	 * type the user may read, image fields images of the library.
	 *
	 * @param string               $type   Post type.
	 * @param string               $key    Meta key.
	 * @param array<string, mixed> $field  Field or relation of the content model.
	 * @param mixed                $value  Value.
	 * @param array<string, mixed> $target Target for rejections.
	 * @return mixed|\WP_Error
	 */
	private static function field( string $type, string $key, array $field, $value, array $target ) {
		if ( null === $value ) {
			return '';
		}
		$target += array( 'field' => $key );
		$schema  = get_registered_meta_keys( 'post', $type )[ $key ]['show_in_rest']['schema'] ?? null;
		$valid   = is_array( $schema ) ? rest_validate_value_from_schema( $value, $schema, $key ) : false;
		if ( true !== $valid ) {
			$message = is_wp_error( $valid ) ? $valid->get_error_message() : __( 'The field cannot be set.', 'leitvia-studio' );
			return Block_Edit::invalid( 'field', $message, $target, 'leitvia/get-content-model' );
		}
		$value = rest_sanitize_value_from_schema( $value, (array) $schema, $key );
		if ( 'relation' === $field['type'] ) {
			foreach ( (array) $value as $id ) {
				if ( get_post_type( (int) $id ) !== ( $field['to'] ?? '' ) || ! Scope::readable( (int) $id ) ) {
					return Block_Edit::invalid( 'field', __( 'A related ID is no entry of the target type that agents can read.', 'leitvia-studio' ), $target + array( 'related' => (int) $id ) );
				}
			}
		}
		if ( 'image' === $field['type'] && $value && ( ! wp_attachment_is_image( (int) $value ) || ! Scope::readable( (int) $value ) ) ) {
			return Block_Edit::invalid( 'field', __( 'The ID is no image of the media library.', 'leitvia-studio' ), $target );
		}
		foreach ( 'gallery' === $field['type'] ? (array) $value : array() as $id ) {
			if ( ! wp_attachment_is_image( (int) $id ) || ! Scope::readable( (int) $id ) ) {
				return Block_Edit::invalid( 'field', __( 'The ID is no image of the media library.', 'leitvia-studio' ), $target + array( 'image' => (int) $id ) );
			}
		}
		return $value;
	}

	/**
	 * A rejection when the image is no image of the library or has no alt text that passes the check, unless it is
	 * marked as decorative; else null.
	 *
	 * @param int                  $image      Attachment ID.
	 * @param bool                 $decorative Whether the image only decorates.
	 * @param array<string, mixed> $target     Target for rejections.
	 */
	private static function invalid_image( int $image, bool $decorative, array $target ): ?\WP_Error {
		if ( ! wp_attachment_is_image( $image ) || ! Scope::readable( $image ) ) {
			return Block_Edit::invalid( 'featured_image', __( 'The ID is no image of the media library.', 'leitvia-studio' ), $target );
		}
		$alt      = $decorative ? '' : trim( (string) get_post_meta( $image, '_wp_attachment_image_alt', true ) );
		$findings = Content_Checks::alt_text( Build::image_markup( wp_basename( (string) get_attached_file( $image ) ), $alt, $decorative ), array( 'post_type' => 'page' ) );
		if ( ! $findings ) {
			return null;
		}
		return Rejection::make( 'leitvia_check_failed', __( 'The featured image needs alt text that describes it. Set it with leitvia/set-alt-text, or mark the image as decorative.', 'leitvia-studio' ), 422, 'checks', $target, 'leitvia/set-alt-text', 'once', array( 'findings' => array_map( static fn( array $finding ): array => array( 'image' => $image ) + $finding, $findings ) ) );
	}

	/**
	 * Date as Y-m-d H:i:s from YYYY-MM-DD with optional time, null when it is no valid date.
	 *
	 * @param string $value Date.
	 */
	private static function date( string $value ): ?string {
		$value = str_replace( 'T', ' ', trim( $value ) );
		$value = 10 === strlen( $value ) ? $value . ' 00:00:00' : ( 16 === strlen( $value ) ? $value . ':00' : $value );
		$date  = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $value, wp_timezone() );
		return $date && $date->format( 'Y-m-d H:i:s' ) === $value ? $value : null;
	}

	/**
	 * Output of list-content.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function list( array $input ) {
		$type  = (string) ( $input['post_type'] ?? $input['type'] ?? '' );
		$types = '' === $type ? self::types() : array_intersect( array( $type ), self::types() );
		if ( in_array( $type, \LeitviaStudio\Model\Model::adopted(), true ) && '' !== Scope::closed_reason( $type ) ) {
			return Block_Edit::invalid( 'post_type', Scope::closed_reason( $type ), array( 'post_type' => $type ) );
		}
		if ( ! $types ) {
			return Block_Edit::invalid( 'post_type', __( 'Use post, page, a post type of the content model or a post type of another plugin it adopts (adoptedPostTypes, see leitvia/define-content-type) that agents may read.', 'leitvia-studio' ), array(), 'leitvia/get-content-model', array( 'allowed' => self::types() ) );
		}
		$terms_of = (string) ( $input['terms_of'] ?? '' );
		$allowed  = array_unique( array_merge( ...array_map( array( self::class, 'taxonomies' ), $types ) ) );
		if ( '' !== $terms_of && ! in_array( $terms_of, $allowed, true ) ) {
			/* translators: %s: taxonomies, separated by commas. */
			return Block_Edit::invalid( 'terms_of', sprintf( __( 'terms_of is a taxonomy of the listed content types: %s.', 'leitvia-studio' ), implode( ', ', $allowed ) ), array(), 'leitvia/get-content-model' );
		}
		$status   = (string) ( $input['status'] ?? 'any' );
		$language = (string) ( $input['language'] ?? '' );
		if ( '' !== $language && ! in_array( $language, Languages::list(), true ) ) {
			return Block_Edit::invalid( 'language', __( 'language filters by a language of Polylang, by its slug as items carry it; the site has no such language or no Polylang.', 'leitvia-studio' ), array( 'language' => $language ) );
		}
		$args = array(
			'post_type'   => array_values( $types ),
			'post_status' => 'any' === $status ? self::LIST_STATUSES : array( $status ),
			'date_query'  => array_values(
				array_filter(
					array(
						isset( $input['since'] ) ? array(
							'column' => 'post_modified',
							'after'  => self::date( (string) $input['since'] ),
						) : null,
						isset( $input['after'] ) ? array( 'after' => self::date( (string) $input['after'] ) ) : null,
					)
				)
			),
		) + ( isset( $input['parent'] ) ? array( 'post_parent' => (int) $input['parent'] ) : array() )
			// Polylang limits a query to the current language unless lang names one, or is empty for all of them.
			+ ( Languages::list() ? array( 'lang' => $language ) : array() );
		$query = self::query( $args, $input );
		$waits = self::waiting();
		$items = array();
		foreach ( $query['posts'] as $post ) {
			$basics = array(
				'id'     => $post->ID,
				'type'   => $post->post_type,
				'status' => $post->post_status,
				// The title as typed: kses stores & as &amp; for users without unfiltered_html.
				'title'  => html_entity_decode( $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'slug'   => $post->post_name,
			);
			$link   = is_post_type_viewable( $post->post_type ) ? (string) get_permalink( $post ) : '';
			if ( 'compact' === ( $input['fields'] ?? 'full' ) ) {
				$items[] = $basics + array(
					'link' => $link,
					'hash' => Hashes::document( $post->ID ),
				) + ( is_post_type_hierarchical( $post->post_type ) ? array( 'path' => (string) get_page_uri( $post ) ) : array() )
					+ array_intersect_key( Languages::read( $post->ID ), array( 'language' => true ) )
					+ ( isset( $waits[ $post->ID ] ) ? array( 'package' => $waits[ $post->ID ] ) : array() );
				continue;
			}
			$terms = array();
			foreach ( self::taxonomies( $post->post_type ) as $taxonomy ) {
				$names = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'names' ) );
				if ( is_array( $names ) && $names ) {
					// Plain names: core stores term names with entities (&amp;).
					$terms[ $taxonomy ] = array_map( static fn( $name ): string => html_entity_decode( (string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $names );
				}
			}
			$state   = self::state( $post->ID, $post->post_type );
			$fields  = array_intersect_key( (array) ( $state['meta_input'] ?? array() ), self::fields( $post->post_type ) );
			$rows    = array_filter( (array) ( $state['rows'] ?? array() ) );
			$written = '' !== $post->post_excerpt;
			$text    = $written ? $post->post_excerpt : wp_strip_all_tags( excerpt_remove_blocks( strip_shortcodes( $post->post_content ) ) );
			// A written excerpt in full as stored, so it can be written back; one cut from the text says so.
			$excerpt = $written ? $text : wp_trim_words( $text, 40, '…' );
			$items[] = $basics + array(
				'date'              => $post->post_date,
				'modified'          => $post->post_modified,
				'author'            => (int) $post->post_author,
				'author_name'       => \LeitviaStudio\Model\Author_Name::of( (int) $post->post_author ),
				'excerpt'           => $excerpt,
				'excerpt_truncated' => ! $written && wp_trim_words( $text, 40, '' ) !== $excerpt,
				'terms'             => (object) $terms,
				'link'              => $link,
				'hash'              => Hashes::document( $post->ID ),
				'package'           => $waits[ $post->ID ] ?? null,
				// Only that a password guards it, never the password.
				'protected'         => '' !== $post->post_password,
			) + ( is_post_type_hierarchical( $post->post_type ) ? array(
				'parent' => $post->post_parent,
				// The path of the address, also for a draft whose link is only ?p=.
				'path'   => (string) get_page_uri( $post ),
			) : array() ) + ( $fields ? array( 'fields' => $fields ) : array() ) + ( $rows ? array( 'rows' => $rows ) : array() ) + Languages::read( $post->ID );
		}
		return array(
			'items' => $items,
			'total' => $query['total'],
			'pages' => $query['pages'],
		) + ( '' === $terms_of ? array() : self::term_list( $terms_of, $input ) );
	}

	/**
	 * Terms of a taxonomy for list-content (terms_of), by name, empty ones included, TERMS_PER_PAGE per page
	 * (terms_page), only those whose name or slug holds terms_search and those with the slugs of terms_slugs, each with
	 * its description and the hash leitvia/update-term takes as base_hash; with their total and the next page.
	 *
	 * @param string               $taxonomy Taxonomy.
	 * @param array<string, mixed> $input    Input of list-content.
	 * @return array{term_list: list<array{id: int, slug: string, name: string, count: int, parent: int, description: string, hash: string}>, term_list_total: int, term_list_next: int|null}
	 */
	private static function term_list( string $taxonomy, array $input ): array {
		$page  = max( 1, (int) ( $input['terms_page'] ?? 1 ) );
		$args  = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
		) + ( isset( $input['terms_search'] ) ? array( 'search' => (string) $input['terms_search'] ) : array() )
			+ ( isset( $input['terms_slugs'] ) ? array( 'slug' => array_map( 'sanitize_title', (array) $input['terms_slugs'] ) ) : array() );
		$total = wp_count_terms( $args );
		$total = is_wp_error( $total ) ? 0 : (int) $total;
		$terms = get_terms(
			$args + array(
				'orderby' => 'name',
				'number'  => self::TERMS_PER_PAGE,
				'offset'  => ( $page - 1 ) * self::TERMS_PER_PAGE,
			)
		);
		$list  = array_map(
			static fn( \WP_Term $term ): array => array(
				'id'          => $term->term_id,
				'slug'        => $term->slug,
				// Plain names: core stores term names with entities (&amp;).
				'name'        => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'count'       => $term->count,
				'parent'      => $term->parent,
				'description' => $term->description,
				'hash'        => Hashes::term( $term->term_id ),
			),
			is_array( $terms ) ? array_values( $terms ) : array()
		);
		return array(
			'term_list'       => $list,
			'term_list_total' => $total,
			'term_list_next'  => $page * self::TERMS_PER_PAGE < $total ? $page + 1 : null,
		);
	}

	/**
	 * Output of list-media.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function media( array $input ): array {
		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => (string) ( $input['mime'] ?? '' ),
			'date_query'     => isset( $input['after'] ) ? array( array( 'after' => self::date( (string) $input['after'] ) ) ) : array(),
		);
		if ( ! empty( $input['include'] ) ) {
			$args['post__in'] = wp_parse_id_list( (array) $input['include'] );
			$args['orderby']  = 'post__in';
		}
		// The search of core finds attachments by file name (_wp_attached_file) only with this filter, as the media library does.
		add_filter( 'wp_allow_query_attachment_by_filename', '__return_true', 99 );
		try {
			$query = self::query( $args, $input );
		} finally {
			remove_filter( 'wp_allow_query_attachment_by_filename', '__return_true', 99 );
		}
		$items = array();
		foreach ( $query['posts'] as $post ) {
			$meta    = wp_get_attachment_metadata( $post->ID );
			$items[] = array(
				'id'       => $post->ID,
				'url'      => (string) wp_get_attachment_url( $post->ID ),
				'filename' => wp_basename( (string) get_attached_file( $post->ID ) ),
				'mime'     => $post->post_mime_type,
				'filesize' => (int) ( $meta['filesize'] ?? wp_filesize( (string) get_attached_file( $post->ID ) ) ),
				'alt'      => (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ),
				'caption'  => $post->post_excerpt,
				'ai'       => (bool) get_post_meta( $post->ID, self::AI_META, true ),
				'focal'    => (string) get_post_meta( $post->ID, \LeitviaStudio\Media_Focal::META, true ),
				'width'    => (int) ( $meta['width'] ?? 0 ),
				'height'   => (int) ( $meta['height'] ?? 0 ),
				'sizes'    => \LeitviaStudio\Media_Formats::sizes( $post->ID ),
				'hash'     => Hashes::document( $post->ID ),
			);
		}
		return array(
			'items' => $items,
			'total' => $query['total'],
			'pages' => $query['pages'],
		);
	}

	/**
	 * Posts of a query, newest first, with search, limit and page of the input; only posts agents may read, so items,
	 * total and pages agree. Only unpublished posts and posts behind a password can be closed to a user who may read at
	 * all, so the query leaves out those one by one.
	 * ponytail: an attachment of an unreadable draft still counts in total; probe the library too if that ever matters.
	 *
	 * @param array<string, mixed> $args  Query arguments.
	 * @param array<string, mixed> $input Input.
	 * @return array{posts: list<\WP_Post>, total: int, pages: int}
	 */
	private static function query( array $args, array $input ): array {
		$args += array(
			'posts_per_page'         => (int) ( $input['limit'] ?? 20 ),
			'paged'                  => max( 1, (int) ( $input['page'] ?? 1 ) ),
			'orderby'                => array(
				'date' => 'DESC',
				'ID'   => 'DESC',
			),
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => true,
		);
		if ( '' !== (string) ( $input['search'] ?? '' ) ) {
			$args['s'] = (string) $input['search'];
		}
		$open   = array_values( array_diff( (array) ( $args['post_status'] ?? array() ), array( 'publish', 'inherit' ) ) );
		$closed = array();
		// Media carry no password of their own; a second query would also lose the search by file name.
		$locked = 'attachment' === ( $args['post_type'] ?? '' ) ? array() : array( 'has_password' => true );
		foreach ( array_filter( array( $open ? array( 'post_status' => $open ) : array(), $locked ) ) as $narrow ) {
			$probe  = new \WP_Query(
				$narrow + array(
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'no_found_rows'  => true,
				) + $args
			);
			$closed = array_merge( $closed, array_filter( wp_parse_id_list( (array) $probe->posts ), static fn( int $id ): bool => ! Scope::readable( $id ) ) );
		}
		if ( $closed ) {
			$args['post__not_in'] = array_values( array_unique( $closed ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
		}
		// Pages of the list must not overlap: a plugin that sorts by menu order alone (such as a post order plugin) would
		// leave posts of the same order and date in any order, so the ID decides last.
		$args['leitvia_stable_order'] = true;
		add_filter( 'posts_orderby', array( self::class, 'stable_order' ), PHP_INT_MAX, 2 );
		try {
			$query = new \WP_Query( $args );
		} finally {
			remove_filter( 'posts_orderby', array( self::class, 'stable_order' ), PHP_INT_MAX );
		}
		$posts = array_values( array_filter( (array) $query->posts, static fn( $post ): bool => $post instanceof \WP_Post && Scope::readable( $post ) ) );
		return array(
			'posts' => $posts,
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
		);
	}

	/**
	 * ORDER BY of a query of query() with the post ID as the last key, unless it sorts by ID already. Runs on
	 * posts_orderby while query() runs.
	 *
	 * @param string    $orderby ORDER BY clause.
	 * @param \WP_Query $query   Query.
	 */
	public static function stable_order( $orderby, $query ): string {
		global $wpdb;
		$orderby = (string) $orderby;
		if ( ! $query->get( 'leitvia_stable_order' ) || preg_match( '/\bID\b/', $orderby ) ) {
			return $orderby;
		}
		return ( '' !== trim( $orderby ) ? $orderby . ', ' : '' ) . "{$wpdb->posts}.ID DESC";
	}

	/**
	 * ID of the open change package that waits for each post, by post ID: the packages of the user, all of them for a
	 * user with manage_options, as list-packages shows them.
	 *
	 * @return array<int, int>
	 */
	private static function waiting(): array {
		$author = current_user_can( 'manage_options' ) ? 0 : get_current_user_id();
		$waits  = array();
		foreach ( array( 'open', 'partial' ) as $state ) {
			foreach ( Packages::all( $author, $state ) as $package ) {
				foreach ( Packages::operations( (int) $package['id'] ) as $entry ) {
					$post = (int) ( $entry['target']['post'] ?? 0 );
					if ( $post && ! isset( $entry['applied'] ) ) {
						$waits[ $post ] = $waits[ $post ] ?? (int) $package['id'];
					}
				}
			}
		}
		return $waits;
	}

	/**
	 * Output of get-site-health, or leitvia_forbidden for a user who may not view the Site Health checks of core
	 * (install_plugins, a super admin in a network) and has not the agent role. Versions and pending updates show
	 * where a site is open to attack, so editors and other roles with edit_theme_options do not get them; an agent
	 * user exists only because an administrator made one to look after the site.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function health() {
		if ( ! current_user_can( 'view_site_health_checks' ) && ! Gateway::is_agent() ) {
			return Rejection::make( 'leitvia_forbidden', __( 'Your user may not read the versions of this site.', 'leitvia-studio' ), 403, 'capability', array(), '', 'never' );
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugins_update = get_site_transient( 'update_plugins' );
		$themes_update  = get_site_transient( 'update_themes' );
		$core_update    = get_site_transient( 'update_core' );
		$new            = static fn( $transient, string $key ): ?string => is_object( $transient ) && isset( $transient->response[ $key ] ) ? (string) ( (array) $transient->response[ $key ] )['new_version'] : null;
		$plugins        = array();
		foreach ( get_plugins() as $file => $data ) {
			$plugins[] = array(
				'file'    => $file,
				'name'    => (string) $data['Name'],
				'version' => (string) $data['Version'],
				'active'  => is_plugin_active( $file ),
				'update'  => $new( $plugins_update, $file ),
			);
		}
		$theme  = wp_get_theme();
		$parent = $theme->parent();
		$core   = null;
		foreach ( is_object( $core_update ) ? (array) ( $core_update->updates ?? array() ) : array() as $offer ) {
			if ( 'upgrade' === ( $offer->response ?? '' ) ) {
				$core = (string) $offer->current;
				break;
			}
		}
		return array(
			'wordpress' => array(
				'version' => (string) get_bloginfo( 'version' ),
				'update'  => $core,
			),
			'php'       => PHP_VERSION,
			'theme'     => array(
				'slug'    => $theme->get_stylesheet(),
				'name'    => (string) $theme->get( 'Name' ),
				'version' => (string) $theme->get( 'Version' ),
				'update'  => $new( $themes_update, $theme->get_stylesheet() ),
				'parent'  => $parent ? (string) $parent->get( 'Name' ) : null,
			),
			'plugins'   => $plugins,
			'checked'   => is_object( $plugins_update ) && isset( $plugins_update->last_checked ) ? gmdate( 'Y-m-d H:i:s', (int) $plugins_update->last_checked ) : null,
			// Whether MCP clients reach the server leitvia, why not, and its address: an agent that came in over REST
			// reports a missing adapter to the person instead of trying the endpoint.
			'mcp'       => \LeitviaStudio\Gateway\Mcp::status(),
			/**
			 * Filters what add-ons report in get-site-health, by add-on slug, for example whether an add-on is set up.
			 * Only data of this site; nothing is requested.
			 *
			 * @param array<string, array<string, mixed>> $addons Reports by add-on slug, empty by default.
			 */
			'addons'    => (object) array_filter( (array) apply_filters( 'leitvia_studio_site_health_addons', array() ), 'is_array' ),
		);
	}

	/**
	 * Note before a text an agent marked as written with AI, see AI_META. Runs on the_content; not in excerpts.
	 *
	 * @param string $content Content.
	 */
	public static function note( $content ): string {
		$id = (int) get_the_ID();
		if ( ! $id || ! get_post_meta( $id, self::AI_META, true ) || doing_filter( 'get_the_excerpt' ) ) {
			return (string) $content;
		}
		/**
		 * Filters the note before a text written with AI; an empty string hides it.
		 *
		 * @param string $note    Text of the note.
		 * @param int    $post_id Post ID.
		 */
		$note = (string) apply_filters( 'leitvia_studio_ai_note', __( 'This text was written with the help of AI.', 'leitvia-studio' ), $id );
		return ( '' === $note ? '' : '<p class="leitvia-ai-note">' . esc_html( $note ) . '</p>' ) . $content;
	}

	/**
	 * Note below an image of the media library marked as made with AI (AI_META, ai_generated of add-media). Off by
	 * default: the filter leitvia_studio_ai_image_note gives the text, for example
	 * add_filter( 'leitvia_studio_ai_image_note', fn() => __( 'Image made with AI', 'my-site' ) ). The note is real text
	 * in the figure, so screen readers read it too. Runs on render_block_core/image.
	 *
	 * @param string               $content Rendered image block.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function image_note( $content, $block ): string {
		$id = (int) ( $block['attrs']['id'] ?? 0 );
		if ( ! $id || ! get_post_meta( $id, self::AI_META, true ) ) {
			return (string) $content;
		}
		/**
		 * Filters the note below an image made with AI; empty (the default) shows none.
		 *
		 * @param string $note          Text of the note.
		 * @param int    $attachment_id Attachment ID.
		 */
		$note = (string) apply_filters( 'leitvia_studio_ai_image_note', '', $id );
		$end  = strrpos( (string) $content, '</figure>' );
		if ( '' === $note || false === $end ) {
			return (string) $content;
		}
		return substr_replace( (string) $content, '<small class="leitvia-ai-note">' . esc_html( $note ) . '</small>', $end, 0 );
	}
}
