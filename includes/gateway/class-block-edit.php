<?php
/**
 * Targeted changes to one block in block markup.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

defined( 'ABSPATH' ) || exit;

/**
 * Changes one block found by leitviaId or path ID: attributes from the block catalog and the level of a heading, the
 * text of paragraphs, headings, list items and buttons, the citation of a quote, the summary of a details block, the
 * link of a button or the one link in a text, a new link on a passage of a text, the caption of a figure, the text
 * attributes of static blocks, the captions file of a video and the image of an image or cover block. Static markup is
 * rebuilt from the new values with the HTML API on the block's own markup, never patched as a string (the HTML API cannot rename a
 * tag, so the level of a heading swaps the tag name of its one element); inner blocks and their placeholders in
 * innerContent stay as they are. What cannot be rebuilt safely is rejected with
 * leitvia_static_markup.
 */
final class Block_Edit {

	/**
	 * Blocks whose text can change, with the query for the element that holds the text. The icon of an icon list item
	 * renders on the server, so its text is the span of the saved markup.
	 */
	public const TEXT_BLOCKS = array(
		'core/paragraph'           => array(),
		'core/heading'             => array(),
		'core/list-item'           => array(),
		'core/button'              => array( 'class_name' => 'wp-block-button__link' ),
		'core/quote'               => array( 'tag_name' => 'cite' ),
		'core/details'             => array( 'tag_name' => 'summary' ),
		// Commands and code keep their line breaks as typed, see text().
		'core/code'                => array( 'tag_name' => 'code' ),
		'leitvia/icon-list-item'   => array( 'class_name' => 'wp-block-leitvia-icon-list-item__text' ),
		// One sentence with at most one link: text, link_text and url set it, in an edit and in an insert.
		'leitvia/announcement-bar' => array( 'class_name' => 'wp-block-leitvia-announcement-bar__text' ),
	);

	/**
	 * Blocks with a caption in a figcaption at the end of their figure, with the classes core gives a new one.
	 */
	public const CAPTION_BLOCKS = array(
		'core/audio'   => 'wp-element-caption',
		'core/embed'   => 'wp-element-caption',
		'core/gallery' => 'blocks-gallery-caption wp-element-caption',
		'core/image'   => 'wp-element-caption',
		'core/table'   => 'wp-element-caption',
		'core/video'   => 'wp-element-caption',
	);

	/**
	 * Blocks whose image can change. The video of a core/video changes the same way, see video().
	 */
	public const IMAGE_BLOCKS = array( 'core/image', 'core/cover' );

	/**
	 * Regex class of the spaces replace_text treats as one: space, no-break space, figure space and narrow no-break
	 * space.
	 */
	private const SPACES = '[ \x{00A0}\x{2007}\x{202F}]';

	/**
	 * Items of a navigation, which render on the server: text and url change their attributes label and url, see
	 * menu_item(). Block name => attribute of the text.
	 */
	public const MENU_ITEMS = array(
		'core/navigation-link'    => 'label',
		'core/navigation-submenu' => 'label',
	);

	/**
	 * Attributes of core blocks outside the block catalog that may change, as JSON schema; their markup is rebuilt
	 * from the new value. The level of a heading is the tag name of its element, the tracks of a video are its track
	 * elements. A query keeps its markup: its settings live in the block comment, and query merges into what is set.
	 * The width of a site logo lives in its block comment only (the block renders on the server); its block style goes
	 * through className like that of every core block, also in the edits of a template part.
	 */
	public const CORE_ATTRIBUTES = array(
		// A numbered list (ol) for steps in order, false for bullets (ul).
		'core/list'                => array(
			'ordered' => array( 'type' => 'boolean' ),
		),
		'core/heading'             => array(
			'level' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 6,
			),
		),
		// Dynamic: core renders the title of the entry, the level lives in the comment.
		'core/post-title'          => array(
			'level' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 6,
			),
		),
		'core/query'               => array(
			'query'     => array(
				'type'                 => 'object',
				'properties'           => array(
					'perPage'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
					),
					'pages'    => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
					'offset'   => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
					'postType' => array( 'type' => 'string' ),
					'order'    => array(
						'type' => 'string',
						'enum' => array( 'asc', 'desc' ),
					),
					'orderBy'  => array( 'type' => 'string' ),
					'sticky'   => array( 'type' => 'string' ),
					'inherit'  => array( 'type' => 'boolean' ),
				),
				'additionalProperties' => false,
			),
			'queryId'   => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			// The variation a query belongs to, such as my-plugin/events; edits of perPage or taxQuery need none, the
			// block keeps its namespace. null removes it.
			'namespace' => array(
				'type'    => 'string',
				'pattern' => '^[a-z0-9-]+/[a-z0-9-]+$',
			),
		),
		'core/site-logo'           => array(
			'width' => array(
				'type'    => 'integer',
				'minimum' => 20,
				'maximum' => 600,
			),
		),
		// The width of one column of a columns block, in percent of the row as the editor saves it (flex-basis); null
		// lets it share the rest with the other columns. Set the widths of all columns of a row together.
		'core/column'              => array(
			'width'             => array(
				'type'    => 'string',
				'pattern' => '^(100|[1-9][0-9]?)(\.[0-9]{1,2})?%$',
			),
			'verticalAlignment' => array(
				'type' => 'string',
				'enum' => array( 'top', 'center', 'bottom', 'stretch' ),
			),
		),
		// Where the columns of a row stand when they differ in height: top, center or bottom, saved as class
		// are-vertically-aligned-<value> of the row (is-vertically-aligned-<value> of a column, stretch on a column only).
		'core/columns'             => array(
			'verticalAlignment' => array(
				'type' => 'string',
				'enum' => array( 'top', 'center', 'bottom' ),
			),
		),
		// The menu of a header: when the items collapse behind the menu button (always for a menu button on every
		// width), the colors of the open menu (color roles and extra surfaces) and the button with an icon or the word Menu.
		'core/navigation'          => array(
			// The menu the block shows: the ID of a published menu (wp_navigation), hashes.navigation of leitvia/get-contract. Without
			// ref core shows the menu published last, so a site with two menus names it in the header and the footer.
			'ref'                    => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'overlayMenu'            => array(
				'type' => 'string',
				'enum' => array( 'never', 'mobile', 'always' ),
			),
			// The open menu as a template part of the area navigation-overlay, such as navigation-overlay of the theme
			// with the close button at the top, as the header patterns have it; without it core shows its own overlay.
			'overlay'                => array(
				'type'    => 'string',
				'pattern' => '^[a-z0-9-]+$',
			),
			'overlayBackgroundColor' => array(
				'type'    => 'string',
				'pattern' => '^(surface|surface-alt|ink|accent|on-accent|surface-extra-[a-z0-9-]+)$',
			),
			'overlayTextColor'       => array(
				'type'    => 'string',
				'pattern' => '^(surface|surface-alt|ink|accent|on-accent|surface-extra-[a-z0-9-]+)$',
			),
			'hasIcon'                => array( 'type' => 'boolean' ),
			'icon'                   => array(
				'type' => 'string',
				'enum' => array( 'handle', 'menu' ),
			),
			// Lines and a magnifier on the menu button, for a menu that opens with a search field; not with hasIcon false
			// (Mega_Menu::menu_text()).
			'leitviaMenuIcon'        => array(
				'type' => 'string',
				'enum' => array( 'menu-search' ),
			),
			// Text and ground of the menu bar itself as roles, such as ink text in a header that sets its own.
			'textColor'              => array(
				'type'    => 'string',
				'pattern' => '^(surface|ink|ink-muted|accent|on-accent)$',
			),
			'backgroundColor'        => array(
				'type'    => 'string',
				'pattern' => '^(surface|surface-alt|ink|accent|surface-extra-[a-z0-9-]+)$',
			),
		),
		// An icon of the icon registry of WordPress (core/icon), such as the tile of a row or a logo of a logo row, with
		// the name a screen reader reads. Dynamic, the comment takes them; attributes() checks that the icon exists.
		'core/icon'                => array(
			'icon'      => array(
				'type'    => 'string',
				'pattern' => '^[a-z0-9-]+/[a-z0-9-]+$',
			),
			'ariaLabel' => array(
				'type'      => 'string',
				'maxLength' => 200,
			),
		),
		// A link of a menu (inside core/navigation or a submenu): its words, the address, whether it opens a new tab and
		// an icon of the icon set before the words (Mega_Menu::link_icon(), attributes() checks the name). Dynamic, no
		// markup of its own: the comment takes them.
		'core/navigation-link'     => array(
			'label'         => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => 100,
				'pattern'   => '^[^<>]*$',
			),
			'url'           => array(
				'type'      => 'string',
				'pattern'   => '^(https?://|/|#|mailto:|tel:)[^ <>"]*$',
				'maxLength' => 500,
			),
			'opensInNewTab' => array( 'type' => 'boolean' ),
			'leitviaIcon'   => array(
				'type'    => 'string',
				'pattern' => '^[a-z0-9-]+$',
			),
		),
		// The call to action at the foot of a post teaser (theme standard): its text, such as "Visit the exhibition"; core
		// renders it as the link and adds the post title for screen readers. Plain text; null for the text of core.
		'core/read-more'           => array(
			'content' => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => 60,
				'pattern'   => '^[^<>]*$',
			),
		),
		// A link to a profile in a row of social links: the network (enum: the services of core, see core_attributes()),
		// the address of the profile and a label of its own. Dynamic, no markup of its own: the comment takes them.
		'core/social-link'         => array(
			'service' => array( 'type' => 'string' ),
			'url'     => array(
				'type'      => 'string',
				'pattern'   => '^(https://|mailto:)[^ <>"]+$',
				'maxLength' => 500,
			),
			'label'   => array(
				'type'      => 'string',
				'maxLength' => 100,
				'pattern'   => '^[^<>]*$',
			),
		),
		// A search field: the name screen readers announce (label, shown with showLabel), the hint in the empty field, the
		// word on its button (buttonText, shown as an icon with buttonUseIcon), where the button sits (buttonPosition), the
		// one content type it searches (query.post_type, such as docs for a search in the documentation) and the keyboard
		// shortcut / and Ctrl+K of Studio (leitviaShortcut). Dynamic, no markup of its own: the comment takes them.
		'core/search'              => array(
			'label'           => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => 100,
				'pattern'   => '^[^<>]*$',
			),
			'showLabel'       => array( 'type' => 'boolean' ),
			'placeholder'     => array(
				'type'      => 'string',
				'maxLength' => 100,
				'pattern'   => '^[^<>]*$',
			),
			'buttonText'      => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => 60,
				'pattern'   => '^[^<>]*$',
			),
			'buttonUseIcon'   => array( 'type' => 'boolean' ),
			'buttonPosition'  => array(
				'type' => 'string',
				'enum' => array( 'button-outside', 'button-inside', 'no-button', 'button-only' ),
			),
			'query'           => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_type' => array(
						'type'    => 'string',
						'pattern' => '^[a-z0-9_-]{1,20}$',
					),
				),
				'additionalProperties' => false,
			),
			'leitviaShortcut' => array( 'type' => 'boolean' ),
		),
		// The featured image of a post, as in the cards of a query loop: its aspect ratio (cropped to fill) and the size
		// of the file it loads. Dynamic, no markup of its own: the comment takes them, null for the default of core.
		'core/post-featured-image' => array(
			'aspectRatio' => array(
				'type' => 'string',
				'enum' => array( 'auto', '1', '4/3', '3/4', '3/2', '2/3', '16/9', '9/16' ),
			),
			// enum: the image sizes of the site, see core_attributes().
			'sizeSlug'    => array( 'type' => 'string' ),
		),
		'core/video'               => array(
			'tracks' => array(
				'type'     => 'array',
				'maxItems' => 10,
				'items'    => array(
					'type'                 => 'object',
					'properties'           => array(
						'id'      => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'kind'    => array(
							'type' => 'string',
							'enum' => array( 'captions', 'subtitles', 'descriptions', 'chapters' ),
						),
						'srclang' => array(
							'type'    => 'string',
							'pattern' => '^[a-zA-Z]{2,3}(-[a-zA-Z0-9]{2,8})*$',
						),
						'label'   => array(
							'type'      => 'string',
							'minLength' => 1,
							'maxLength' => 100,
						),
					),
					'required'             => array( 'id', 'srclang', 'label' ),
					'additionalProperties' => false,
				),
			),
		),
	);

	/**
	 * Schema of CORE_ATTRIBUTES of a block, null for a block without. The query of core/query also takes taxQuery as
	 * core saves it, term IDs by taxonomy ({"category":[12]}) or under include and exclude, and the keys add-ons read
	 * from it (filter leitvia_studio_query_attribute_keys); the keys of core stay as they are. sizeSlug of a featured
	 * image lists the image sizes of the site.
	 *
	 * @param string $name Block name.
	 * @return array<string, mixed>|null
	 */
	public static function core_attributes( string $name ): ?array {
		$core = self::CORE_ATTRIBUTES[ $name ] ?? null;
		if ( 'core/social-link' === $name && function_exists( 'block_core_social_link_services' ) ) {
			$core['service']['enum'] = array_keys( (array) block_core_social_link_services() );
			return $core;
		}
		if ( 'core/post-featured-image' === $name ) {
			$core['sizeSlug']['enum'] = array_merge( get_intermediate_image_sizes(), array( 'full', \LeitviaStudio\Media_Formats::FULL_WEBP ) );
			return $core;
		}
		if ( 'core/query' !== $name || ! isset( $core['query']['properties'] ) ) {
			return $core;
		}
		$ids   = array(
			'type'     => 'array',
			'items'    => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'maxItems' => 100,
		);
		$terms = array(
			'type'                 => 'object',
			'additionalProperties' => $ids,
		);
		// The theme reads it (term_query_vars()): core lists the posts of a term without those of its child terms.
		$own = array(
			'leitviaChildTerms' => array(
				'type'        => 'boolean',
				'description' => __( 'With true the terms of taxQuery take their child terms along, such as a category with its subcategories.', 'leitvia-studio' ),
			),
		);
		/**
		 * Filters the keys an add-on reads from the query attribute of core/query, as JSON schema by key, so
		 * leitvia/update-block and the edits of compose-page and insert-pattern take them; the keys of core and taxQuery
		 * cannot be replaced. For example $keys['myAddonList'] = array( 'type' => 'string', 'enum' => array( 'a', 'b' ) ).
		 *
		 * @param array<string, array<string, mixed>> $keys JSON schema by key.
		 */
		$extra = array_filter( (array) apply_filters( 'leitvia_studio_query_attribute_keys', $own ), 'is_array' );

		$core['query']['properties'] += array(
			'taxQuery' => array(
				'type'                 => 'object',
				'description'          => __( 'Term IDs by taxonomy, such as {"category":[12]}, or under include and exclude, such as {"include":{"category":[12]},"exclude":{"post_tag":[34]}}; {} or null for none. leitvia/list-content with terms_of lists the IDs.', 'leitvia-studio' ),
				'properties'           => array(
					'include' => $terms,
					'exclude' => $terms, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- JSON schema of taxQuery, no query.
				),
				'additionalProperties' => $ids,
			),
		) + $extra;
		return $core;
	}

	/**
	 * Core media blocks whose layout attributes may change, see media(): align and a block style (className) on all of
	 * them, size, crop, link and lightbox on an image as well. Video, audio and embed change their other attributes
	 * as before (tracks of a video, the catalog entry of an embed), see PLAYER_BLOCKS.
	 */
	public const MEDIA_BLOCKS = array( 'core/image', 'core/gallery', 'core/cover', 'core/media-text', 'core/video', 'core/audio', 'core/embed' );

	/**
	 * Media blocks of MEDIA_BLOCKS that take only align and className through media(); their other attributes go on.
	 */
	private const PLAYER_BLOCKS = array( 'core/video', 'core/audio', 'core/embed' );

	/**
	 * Attributes of Studio blocks that save as a custom property in percent in the style of their element, rebuilt from
	 * the new value: the position of a spotlight point on its image.
	 */
	public const POSITION_ATTRIBUTES = array(
		'leitvia/spotlight-hotspot' => array(
			'x' => '--x',
			'y' => '--y',
		),
	);

	/**
	 * Attributes of static Studio blocks that live in the block comment only, as "comment": true in the catalog.json of
	 * an add-on: their save function leaves them out of the markup, the server or the context reads them (the FAQ
	 * schema and single open answer, the default icon of an icon list, the numbers and currency of a pricing plan, whose
	 * shown prices are monthlyText and yearlyText). They change on a static block without rebuilding its markup.
	 */
	public const COMMENT_ATTRIBUTES = array(
		'leitvia/faq'          => array( 'schema', 'exclusive' ),
		'leitvia/icon-list'    => array( 'icon' ),
		'leitvia/pricing-plan' => array( 'monthly', 'yearly', 'currency' ),
	);

	/**
	 * Core blocks outside the catalog that insert builds from this markup, empty: a text block a pattern lacks, such as an
	 * eyebrow above a heading (text and the block style className in the same insert), a rule; '' for a block that renders
	 * on the server, such as the site logo, whose attributes live in its comment.
	 */
	public const CORE_INSERTS = array(
		'core/paragraph'        => '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->',
		'core/heading'          => '<!-- wp:heading --><h2 class="wp-block-heading"></h2><!-- /wp:heading -->',
		'core/separator'        => '<!-- wp:separator --><hr class="wp-block-separator has-alpha-channel-opacity"/><!-- /wp:separator -->',
		'core/site-logo'        => '',
		// The breadcrumbs of the page inside its own hero; the one of the template then renders nothing (theme).
		'core/breadcrumbs'      => '',
		// A profile in a row of social links (inside core/social-links), with attributes service and url.
		'core/social-link'      => '',
		// A link of a menu (inside core/navigation), with attributes label and url.
		'core/navigation-link'  => '',
		// An image of the media library (image with id and alt, or decorative), such as the logo mark in the foot of a menu.
		'core/image'            => '<!-- wp:image {"sizeSlug":"full","linkDestination":"none"} --><figure class="wp-block-image size-full"><img alt=""/></figure><!-- /wp:image -->',
		// A row of buttons takes its buttons as inner blocks, each with text and url (BUTTON_FIELDS).
		'core/buttons'          => '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button"></a></div><!-- /wp:button --></div><!-- /wp:buttons -->',
		'core/button'           => '<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button"></a></div><!-- /wp:button -->',
		// A list takes its items as inner blocks, each with text, such as the statements of a marquee.
		'core/list'             => '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li></li><!-- /wp:list-item --></ul><!-- /wp:list -->',
		'core/list-item'        => '<!-- wp:list-item --><li></li><!-- /wp:list-item -->',
		// An audio file of the media library, set with video (id), such as an interview or a recorded talk.
		'core/audio'            => '<!-- wp:audio --><figure class="wp-block-audio"></figure><!-- /wp:audio -->',
		// A table takes its cells from table (head, rows), its caption from caption.
		'core/table'            => '<!-- wp:table --><figure class="wp-block-table"><table class="has-fixed-layout"><tbody></tbody></table></figure><!-- /wp:table -->',
		// Code or a command line takes its text from text; the block style terminal goes through className.
		'core/code'             => '<!-- wp:code --><pre class="wp-block-code"><code></code></pre><!-- /wp:code -->',
		// A question of an FAQ (inside leitvia/faq) or a box that opens: text is the summary, inner the answer.
		'core/details'          => '<!-- wp:details --><details class="wp-block-details"><summary></summary><!-- wp:paragraph --><p></p><!-- /wp:paragraph --></details><!-- /wp:details -->',
		// A box around its inner blocks, such as a notice with the block style note, tip, warning or success (className).
		'core/group'            => '<!-- wp:group {"layout":{"type":"default"}} --><div class="wp-block-group"><!-- wp:paragraph --><p></p><!-- /wp:paragraph --></div><!-- /wp:group -->',
		// A search field, with attributes label, placeholder and buttonText.
		'core/search'           => '',
		// The shortcode of a plugin as text, such as [my_form id="3"], where the plugin has no block of its own.
		'core/shortcode'        => '<!-- wp:shortcode -->[shortcode]<!-- /wp:shortcode -->',
		// An icon of the icon registry of WordPress, with attributes icon (such as core/home) and ariaLabel.
		'core/icon'             => '',
		// A gallery takes its photos as inner blocks, each a core/image with image, such as a pair of photos with the
		// block style collage-overlap in place of the one image of a section.
		// Page numbers of a query loop (inside core/query, after its core/post-template), as the archive templates have them.
		'core/query-pagination' => '<!-- wp:query-pagination {"paginationArrow":"arrow","layout":{"type":"flex","justifyContent":"center"}} --><!-- wp:query-pagination-previous /--><!-- wp:query-pagination-numbers /--><!-- wp:query-pagination-next /--><!-- /wp:query-pagination -->',
		'core/gallery'          => '<!-- wp:gallery {"linkTo":"none"} --><figure class="wp-block-gallery has-nested-images columns-default is-cropped"><!-- wp:image --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image --></figure><!-- /wp:gallery -->',
	);

	/**
	 * Classes of the theme contract a block takes through className besides its block styles, swapped like them: the
	 * call at the foot of a static card (contract rules, theme inc/card-links.php).
	 */
	public const CONTRACT_CLASSES = array(
		'core/paragraph' => array( 'leitvia-card-cta' ),
	);

	/**
	 * Classes of the theme a block may name in className besides its block styles, which stay when the block styles
	 * change: the lines between the cells of a grid (theme core--group.leitvia-grid-lines.css), so a new grid group
	 * gets them on insert and leitvia-grid-lines is-style-unframed keeps them; and leitvia-hide-empty, a section that is
	 * left out with its heading while no list in it has posts (theme inc/related-posts.php).
	 */
	public const STABLE_CLASSES = array(
		'core/group' => array( 'leitvia-grid-lines', 'leitvia-hide-empty' ),
	);

	/**
	 * Most columns and rows of a table an edit writes.
	 */
	/**
	 * Fixed typography (style.typography) a text style of the theme sets itself, with its CSS property: a block that takes
	 * such a style loses these, see style(). Fixed sizes stay, the label style takes the size of the pattern.
	 */
	private const STYLE_TYPOGRAPHY = array(
		'textTransform' => 'text-transform',
		'letterSpacing' => 'letter-spacing',
		'fontStyle'     => 'font-style',
		'fontWeight'    => 'font-weight',
		'lineHeight'    => 'line-height',
	);

	/**
	 * Notices of the last apply(): what an edit changed besides what it was asked for, such as fixed typography removed
	 * for a block style. Callers read them with notices().
	 *
	 * @var list<string>
	 */
	private static array $notices = array();

	public const TABLE_MAX_COLUMNS = 8;
	public const TABLE_MAX_ROWS    = 50;

	/**
	 * Most characters of all cells of a table edit together; a cell takes up to 2000.
	 */
	public const TABLE_MAX_TEXT = 50000;

	/**
	 * Attributes of leitvia/comparison-table whose markup table() rebuilds as its save function does.
	 */
	private const COMPARISON_ATTRIBUTES = array( 'caption', 'columns', 'rows', 'highlightRow', 'source', 'sourceDate' );

	/**
	 * A valid HTML anchor: a letter, then letters, digits, - and _, so it works in a URL fragment and a CSS selector.
	 */
	public const ANCHOR = '/^[A-Za-z][A-Za-z0-9_-]{0,99}$/D';

	/**
	 * A valid date of a timeline entry, as save.js of leitvia/timeline-item checks it: year, year and month, or a date.
	 */
	private const TIMELINE_DATE = '/^\d{4}(-\d{2}(-\d{2})?)?$/D';

	/**
	 * Content with one block changed.
	 *
	 * @param string               $content Block markup.
	 * @param string               $id      leitviaId or path ID such as p:0.2.1.
	 * @param array<string, mixed> $change  attributes, text, url, add_link (text, url), emphasis, strong, code, replace_text (find, with),
	 *                                      caption and image (id, alt, decorative); each optional.
	 * @param array<string, mixed> $target  Target for rejections, for example array( 'post' => 12 ).
	 * @param bool                 $unique  Whether a new anchor must be unique in the content, false when the caller
	 *                                      checks the result of several edits (Build::edit()).
	 * @return string|\WP_Error
	 */
	public static function apply( string $content, string $id, array $change, array $target = array(), bool $unique = true ) {
		self::$notices = array();

		$found  = false;
		$error  = null;
		$blocks = self::map(
			parse_blocks( $content ),
			$id,
			'p:',
			static function ( array $block, string $path ) use ( $change, $target, &$error ): array {
				$changed = self::change( $block, $change, $target + array( 'block' => '' !== Block_Ids::id( $block ) ? Block_Ids::id( $block ) : $path ) );
				if ( is_wp_error( $changed ) ) {
					$error = $changed;
					return $block;
				}
				// A text sent word for word as it stands is meant: the check leitvia/sample-text leaves the block alone.
				$plain = static fn( string $html ): string => trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
				if ( is_string( $change['text'] ?? null ) && '' !== $plain( $change['text'] ) && $plain( $change['text'] ) === $plain( (string) $block['innerHTML'] ) ) {
					$changed['attrs']['metadata'] = array( 'leitviaOwnText' => true ) + (array) ( $changed['attrs']['metadata'] ?? array() );
				}
				return $changed;
			},
			$found
		);
		if ( ! $found ) {
			return Rejection::make( 'leitvia_not_found', __( 'There is no block with this ID. Read the outline for the current IDs.', 'leitvia-studio' ), 404, 'block', $target + array( 'block' => $id ), 'leitvia/get-page-outline' );
		}
		if ( $error ) {
			return $error;
		}
		$content = serialize_blocks( $blocks );
		$anchors = $unique ? self::anchors( $change ) : array();
		return $anchors ? self::unique_anchors( $content, $anchors, $target + array( 'block' => $id ) ) : $content;
	}

	/**
	 * Notices of the last apply(), see $notices; Build::edit() sets those of all its edits.
	 *
	 * @param list<string>|null $set Notices to keep instead, null to read only.
	 * @return list<string>
	 */
	public static function notices( ?array $set = null ): array {
		self::$notices = $set ?? self::$notices;
		return self::$notices;
	}

	/**
	 * The content when each anchor names exactly one element in it, else the rejection for the first one that does not.
	 *
	 * @param string               $content Block markup.
	 * @param array<int, string>   $anchors HTML anchors set by edits.
	 * @param array<string, mixed> $target  Target for rejections.
	 * @return string|\WP_Error
	 */
	public static function unique_anchors( string $content, array $anchors, array $target = array() ) {
		$count = array_count_values( self::ids( parse_blocks( $content ) ) );
		foreach ( $anchors as $anchor ) {
			if ( 1 !== ( $count[ $anchor ] ?? 0 ) ) {
				/* translators: %s: HTML anchor. */
				return self::invalid( 'anchor', sprintf( __( 'The anchor %s is on the page already. Choose an anchor the page has once.', 'leitvia-studio' ), $anchor ), $target, 'leitvia/get-page-outline' );
			}
		}
		return $content;
	}

	/**
	 * HTML IDs of the blocks, repeats included: the id attributes of their saved markup and the attribute anchor of
	 * blocks without markup, which their render adds.
	 *
	 * @param array<mixed> $blocks Parsed blocks.
	 * @return list<string>
	 */
	private static function ids( array $blocks ): array {
		$ids = array();
		foreach ( $blocks as $block ) {
			$own  = implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) );
			$tags = new \WP_HTML_Tag_Processor( $own );
			while ( $tags->next_tag() ) {
				$id = $tags->get_attribute( 'id' );
				if ( is_string( $id ) && '' !== $id ) {
					$ids[] = $id;
				}
			}
			if ( '' === trim( $own ) && is_string( $block['attrs']['anchor'] ?? null ) ) {
				$ids[] = $block['attrs']['anchor'];
			}
			$ids = array_merge( $ids, self::ids( (array) $block['innerBlocks'] ) );
		}
		return $ids;
	}

	/**
	 * A block built from a structured description, never from markup: a block of the catalog from its example (the
	 * saved markup of a static block) or empty when it renders on the server, with new inner blocks in place of those
	 * of the example, an anchor and attributes, checked as in apply(). Inner blocks may also be other registered blocks
	 * that render on the server, such as the form block of a form plugin. Parent and allowed blocks count as in the
	 * editor. A static block without example is refused: it needs a pattern.
	 *
	 * @param array<string, mixed> $spec        block (name), attributes, anchor and inner (list of such descriptions).
	 * @param array<string, mixed> $target      Target for rejections.
	 * @param string               $parent_name Name of the parent block.
	 * @param bool                 $listed      Whether the block must be in the catalog, false for inner blocks.
	 * @return array<string, mixed>|\WP_Error Parsed block.
	 */
	public static function build( array $spec, array $target, string $parent_name, bool $listed = true ) {
		$name     = (string) ( $spec['block'] ?? '' );
		$target  += array( 'block' => $name );
		$registry = \WP_Block_Type_Registry::get_instance();
		$type     = $registry->get_registered( $name );
		$entry    = array_column( \LeitviaStudio\Blocks\Catalog::get(), null, 'name' )[ $name ] ?? ( '' !== ( self::CORE_INSERTS[ $name ] ?? '' ) ? array( 'example' => self::CORE_INSERTS[ $name ] ) : null );
		// A block of a plugin that renders on the server (a form, a calculator) stands in on its own as well, such as in
		// place of the shortcode of the same plugin.
		$plugin = $type && $type->is_dynamic() && ! preg_match( '#^(core|leitvia(?:-[a-z]+)?)/#', $name );
		if ( ! $type || ( $listed && ! $entry && ! isset( self::CORE_INSERTS[ $name ] ) && ! $plugin ) ) {
			return self::invalid( 'block', __( 'This block is not in the block catalog. Use a block of leitvia/list-blocks, or a pattern.', 'leitvia-studio' ), $target, 'leitvia/list-blocks', array( 'name' => $name ) );
		}
		$allowed = $registry->get_registered( $parent_name )->allowed_blocks ?? null;
		if ( ( $type->parent && ! in_array( $parent_name, (array) $type->parent, true ) ) || ( is_array( $allowed ) && ! in_array( $name, $allowed, true ) ) ) {
			return self::invalid( 'block', __( 'This block cannot stand here: its parent or the allowed inner blocks of the block around it rule it out (parent and innerBlocks in leitvia/list-blocks).', 'leitvia-studio' ), $target, 'leitvia/list-blocks' );
		}
		// A core block of the catalog without an example of its own (core/code) starts from CORE_INSERTS.
		$example = array_values( array_filter( parse_blocks( (string) ( $entry['example'] ?? self::CORE_INSERTS[ $name ] ?? '' ) ), static fn( array $block ): bool => $name === $block['blockName'] ) );
		if ( $example ) {
			$block = $example[0];
			// The caption of the example is English sample text: a new comparison table has none until the call names one.
			if ( 'leitvia/comparison-table' === $name && ! isset( $spec['caption'] ) && ! isset( $spec['table']['caption'] ) && ! isset( $spec['attributes']['caption'] ) ) {
				$spec['caption'] = '';
			}
		} elseif ( $type->is_dynamic() ) {
			$block = array(
				'blockName'    => $name,
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			);
		} else {
			return self::invalid( 'block', __( 'This block keeps its content in its markup and has no example to build it from. Use a pattern that holds it.', 'leitvia-studio' ), $target, 'leitvia/list-patterns' );
		}
		if ( isset( $spec['inner'] ) ) {
			$children = array();
			foreach ( (array) $spec['inner'] as $child ) {
				$child = self::build( (array) $child, $target, $name, false );
				if ( is_wp_error( $child ) ) {
					return $child;
				}
				$children[] = $child;
			}
			$content = (array) $block['innerContent'];
			$slots   = array_keys( $content, null, true );
			if ( ! $slots && '' !== trim( implode( '', $content ) ) ) {
				return self::invalid( 'inner', __( 'This block takes no inner blocks.', 'leitvia-studio' ), $target, 'leitvia/list-blocks' );
			}
			// The markup before the first and after the last inner block of the example stays, the inner blocks change.
			$block['innerContent'] = array_merge(
				$slots ? array_slice( $content, 0, $slots[0] ) : array(),
				array_fill( 0, count( $children ), null ),
				$slots ? array_slice( $content, (int) end( $slots ) + 1 ) : array()
			);
			$block['innerBlocks']  = $children;
		}
		$change = array_intersect_key(
			$spec,
			array(
				'anchor'    => true,
				'link_text' => true,
				'columns'   => true,
				'url'       => true,
				'emphasis'  => true,
				'strike'    => true,
				'nowrap'    => true,
				'strong'    => true,
				'code'      => true,
				'mark'      => true,
				'table'     => true,
				'caption'   => true,
				'image'     => true,
				'video'     => true,
			)
		);
		$attrs  = (array) ( $spec['attributes'] ?? array() );
		if ( isset( $spec['text'] ) ) {
			if ( ! isset( self::TEXT_BLOCKS[ $name ] ) && 'core/shortcode' !== $name ) {
				return self::invalid( 'text', __( 'text goes with a paragraph, heading, list item or button only.', 'leitvia-studio' ), $target );
			}
			$change['text'] = (string) $spec['text'];
		}
		if ( ! $entry && $attrs && ! in_array( $name, array( 'core/social-link', 'core/navigation-link' ), true ) ) {
			// A block outside the catalog renders on the server: its attributes live in the comment only. A social
			// link goes through CORE_ATTRIBUTES below, so service and url are checked as in an edit.
			$own     = array_filter( (array) $type->attributes, static fn( $schema ): bool => is_array( $schema ) && ! isset( $schema['source'] ) );
			$unknown = array_diff_key( $attrs, $own );
			if ( $unknown ) {
				return self::invalid( 'attributes', self::no_attribute( $name, array_keys( $unknown ), array_keys( $own ) ), $target, 'leitvia/list-blocks' );
			}
			foreach ( $attrs as $key => $value ) {
				$schema = $own[ $key ];
				// null keeps the default, as in update-block.
				$valid = null === $value ? true : rest_validate_value_from_schema( $value, array_diff_key( $schema, array( 'default' => true ) ), (string) $key );
				if ( is_wp_error( $valid ) ) {
					return self::named( self::invalid( 'attributes', self::schema_message( $value, $schema, (string) $key, $valid ), $target, 'leitvia/list-blocks' ), $name, '', array( $key ) );
				}
			}
			$unknown = self::unknown_icon( $name, $attrs, $target );
			if ( $unknown ) {
				return $unknown;
			}
			$block['attrs'] = self::merged( (array) $block['attrs'], $attrs );
		} elseif ( $attrs ) {
			$change['attributes'] = $attrs;
		}
		// A new button without text or link would be an empty control; a new row of buttons needs its buttons.
		if ( 'core/button' === $name && ( '' === trim( (string) ( $spec['text'] ?? '' ) ) || '' === trim( (string) ( $spec['url'] ?? '' ) ) ) ) {
			return self::invalid( 'insert', __( 'A new button needs text and url.', 'leitvia-studio' ), $target );
		}
		if ( 'core/image' === $name && empty( $spec['image'] ) ) {
			return self::invalid( 'insert', __( 'A new core/image needs image: the id of an image of the media library with alt, or decorative true.', 'leitvia-studio' ), $target, 'leitvia/list-media' );
		}
		if ( 'core/list' === $name && empty( $spec['inner'] ) ) {
			return self::invalid( 'insert', __( 'A new core/list needs inner: one core/list-item with text per item.', 'leitvia-studio' ), $target );
		}
		if ( 'core/audio' === $name && empty( $spec['video']['id'] ) ) {
			return self::invalid( 'insert', __( 'A new core/audio needs video with the id of an audio file of the media library (MP3, M4A or WAV from leitvia/add-media).', 'leitvia-studio' ), $target, 'leitvia/list-media' );
		}
		if ( 'core/buttons' === $name && empty( $spec['inner'] ) ) {
			return self::invalid( 'insert', __( 'A new core/buttons needs inner: one or two core/button, each with text and url.', 'leitvia-studio' ), $target );
		}
		if ( 'core/table' === $name && empty( $spec['table'] ) ) {
			return self::invalid( 'insert', __( 'A new core/table needs table: head with the column headers and rows with the cells.', 'leitvia-studio' ), $target );
		}
		if ( 'core/shortcode' === $name && '' === trim( (string) ( $spec['text'] ?? '' ) ) ) {
			return self::invalid( 'insert', __( 'A new core/shortcode needs text: the shortcode of the plugin, such as [my_form id="3"].', 'leitvia-studio' ), $target );
		}
		if ( 'core/code' === $name && '' === trim( (string) ( $spec['text'] ?? '' ) ) ) {
			return self::invalid( 'insert', __( 'A new core/code needs text: the code or command as plain text.', 'leitvia-studio' ), $target );
		}
		if ( 'core/details' === $name && ( '' === trim( (string) ( $spec['text'] ?? '' ) ) || empty( $spec['inner'] ) ) ) {
			return self::invalid( 'insert', __( 'A new core/details needs text (the question or summary) and inner (the answer, such as a core/paragraph with text).', 'leitvia-studio' ), $target );
		}
		if ( 'core/gallery' === $name && count( (array) ( $spec['inner'] ?? array() ) ) < 2 ) {
			return self::invalid( 'insert', __( 'A new core/gallery needs inner: two or more core/image, each with image (the id of an image of the media library with alt).', 'leitvia-studio' ), $target, 'leitvia/list-media' );
		}
		if ( 'core/group' === $name && empty( $spec['inner'] ) ) {
			return self::invalid( 'insert', __( 'A new core/group needs inner, such as a core/paragraph with text; a notice takes className is-style-note, is-style-tip, is-style-warning or is-style-success.', 'leitvia-studio' ), $target );
		}
		if ( isset( $spec['bind'] ) ) {
			$change['bind'] = $spec['bind'];
		}
		$block['innerHTML'] = implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) );
		$block              = $change ? self::change( $block, $change, $target ) : $block;
		// Several links in the text of a new block (a line of links), each as add_link on the block built so far.
		return ! is_wp_error( $block ) && ! empty( $spec['links'] ) ? self::change( $block, array( 'links' => (array) $spec['links'] ), $target ) : $block;
	}

	/**
	 * Content with one block removed from its parent, repeated right after itself, with a new block from build() after
	 * or before it (insert, position), or moved after or before a sibling (move, position), for sections with fewer or
	 * more entries than the pattern, a block the pattern lacks or another order; or with the block and the siblings
	 * after it unchanged in a new core/group with a block style (wrap), or a core/group replaced by its blocks (unwrap).
	 * IDs of the blocks after it shift, so
	 * edits in one list build on each other: work from the last block to the first. Copies lose their leitviaId; core
	 * gives them a new one on save.
	 *
	 * @param string               $content Block markup.
	 * @param string               $id      leitviaId or path ID.
	 * @param array<string, mixed> $change  remove (true), repeat (number of copies), insert (a block for build()),
	 *                                      move (ID of a sibling), wrap (count and className) or unwrap (true), insert
	 *                                      and move with position (after or before), remove with replace (true) when a
	 *                                      new block takes the place.
	 * @param array<string, mixed> $target  Target for rejections.
	 * @param bool                 $unique  Whether a new anchor must be unique in the content, see apply().
	 * @return string|\WP_Error
	 */
	public static function structure( string $content, string $id, array $change, array $target = array(), bool $unique = true ) {
		self::$notices = array();

		$blocks  = parse_blocks( $content );
		$path    = self::path( $blocks, $id, 'p:' );
		$page    = isset( $target['post'] ) && ! isset( $target['block'] );
		$target += array( 'block' => $id );
		if ( '' === $path ) {
			return Rejection::make( 'leitvia_not_found', __( 'There is no block with this ID. Read the outline for the current IDs.', 'leitvia-studio' ), 404, 'block', $target, 'leitvia/get-page-outline' );
		}
		$dot = strrpos( $path, '.' );
		// On a page a block goes in next to a section as well; the section itself stays as it is.
		if ( false === $dot && $page && isset( $change['insert'] ) ) {
			$filled = array_keys( array_filter( $blocks, static fn( array $block ): bool => null !== $block['blockName'] || '' !== trim( (string) $block['innerHTML'] ) ) );
			return self::top_level( array_values( array_intersect_key( $blocks, array_flip( $filled ) ) ), (int) substr( $path, 2 ), $change, $target, $unique );
		}
		if ( false === $dot ) {
			// A block of running text on the top level (older content: a paragraph, an image, a shortcode, a classic
			// block) is no section of a pattern: it goes, repeats, moves and gets a block next to it like any other
			// block, with the top level as its parent. A section, a block in full or wide width and the last block stay.
			$filled = array_keys( array_filter( $blocks, static fn( array $block ): bool => null !== $block['blockName'] || '' !== trim( (string) $block['innerHTML'] ) ) );
			$key    = $filled[ (int) substr( $path, 2 ) ];
			$attrs  = (array) $blocks[ $key ]['attrs'];
			$loose  = empty( $attrs['metadata']['patternName'] ) && ! in_array( $attrs['align'] ?? '', array( 'full', 'wide' ), true );
			if ( $loose && ! empty( $change['remove'] ) && count( $filled ) > 1 && empty( $attrs['lock']['remove'] ) ) {
				unset( $blocks[ $key ] );
				return serialize_blocks( array_values( $blocks ) );
			}
			if ( $loose && empty( $change['remove'] ) ) {
				return self::top_level( array_values( array_intersect_key( $blocks, array_flip( $filled ) ) ), (int) substr( $path, 2 ), $change, $target, $unique );
			}
		}
		if ( false === $dot ) {
			// The call that removes the section, ready to send; not for a replace, which must not end in a removal alone.
			$call = $page && ! empty( $change['remove'] ) && empty( $change['replace'] ) ? array(
				'next_call' => array(
					'ability' => 'leitvia/remove-section',
					'input'   => array(
						'post'  => $target['post'],
						'block' => $id,
					),
				),
			) : array();
			return $page
				? self::invalid( 'structure', __( 'This block is a section of a pattern: remove it with leitvia/remove-section, add a section with leitvia/insert-section or swap its pattern with leitvia/replace-pattern. A single block goes in next to it with insert.', 'leitvia-studio' ), $target, 'leitvia/remove-section', $call )
				: self::invalid( 'structure', __( 'The outer block of a pattern stays. Leave a section out, or list it twice, in sections.', 'leitvia-studio' ), $target );
		}
		$index = (int) substr( $path, $dot + 1 );
		if ( isset( $change['move'] ) ) {
			$other = self::path( $blocks, (string) $change['move'], 'p:' );
			$odot  = strrpos( $other, '.' );
			if ( '' === $other || $other === $path || false === $odot || substr( $other, 0, $odot ) !== substr( $path, 0, $dot ) ) {
				return self::invalid( 'structure', __( 'A block moves only next to another block of the same parent. Read the outline for the IDs.', 'leitvia-studio' ), $target, 'leitvia/get-page-outline' );
			}
			$change['to'] = (int) substr( $other, $odot + 1 );
		}
		$found  = false;
		$error  = null;
		$blocks = self::map(
			$blocks,
			substr( $path, 0, $dot ),
			'p:',
			static function ( array $parent_block ) use ( $index, $change, $target, $path, $dot, &$error ): array {
				$changed = self::children( $parent_block, $index, $change, $target, substr( $path, 0, $dot ) );
				if ( is_wp_error( $changed ) ) {
					$error = $changed;
					return $parent_block;
				}
				return $changed;
			},
			$found
		);
		if ( $error ) {
			return $error;
		}
		$content = serialize_blocks( $blocks );
		$anchors = $unique ? self::anchors( (array) ( $change['insert'] ?? array() ) ) : array();
		return $anchors ? self::unique_anchors( $content, $anchors, $target ) : $content;
	}

	/**
	 * Content with a repeat, move or insert at a top-level block of running text: children() on the top level as the
	 * parent, so the same rules apply. The blocks are joined by a blank line, as the editor saves them.
	 *
	 * @param list<array<string, mixed>> $blocks Top-level blocks without the whitespace between them.
	 * @param int                        $index  Index of the block.
	 * @param array<string, mixed>       $change repeat, move or insert with position.
	 * @param array<string, mixed>       $target Target for rejections.
	 * @param bool                       $unique Whether a new anchor must be unique in the content, see apply().
	 * @return string|\WP_Error
	 */
	private static function top_level( array $blocks, int $index, array $change, array $target, bool $unique = true ) {
		if ( isset( $change['move'] ) ) {
			$other = self::path( $blocks, (string) $change['move'], 'p:' );
			if ( '' === $other || 'p:' . $index === $other || str_contains( $other, '.' ) ) {
				return self::invalid( 'structure', __( 'A block moves only next to another block of the same parent. Read the outline for the IDs.', 'leitvia-studio' ), $target, 'leitvia/get-page-outline' );
			}
			$change['to'] = (int) substr( $other, 2 );
		}
		$root = self::children(
			array(
				'blockName'    => '',
				'attrs'        => array(),
				'innerBlocks'  => $blocks,
				'innerContent' => array_merge( array( '' ), ...array_fill( 0, count( $blocks ), array( null, "\n\n" ) ) ),
			),
			$index,
			$change,
			$target
		);
		if ( is_wp_error( $root ) ) {
			return $root;
		}
		$content = implode( "\n\n", array_map( 'serialize_block', $root['innerBlocks'] ) );
		$anchors = $unique ? self::anchors( (array) ( $change['insert'] ?? array() ) ) : array();
		return $anchors ? self::unique_anchors( $content, $anchors, $target ) : $content;
	}

	/**
	 * The anchors a block edit or a block for build() sets, its inner blocks included; empty ones remove an anchor.
	 *
	 * @param array<string, mixed> $spec Edit or block with anchor (or attributes.anchor) and inner.
	 * @return array<int, string>
	 */
	public static function anchors( array $spec ): array {
		$anchor = $spec['anchor'] ?? $spec['attributes']['anchor'] ?? null;
		$found  = is_string( $anchor ) && '' !== $anchor ? array( $anchor ) : array();
		foreach ( (array) ( $spec['inner'] ?? array() ) as $child ) {
			$found = array_merge( $found, self::anchors( (array) $child ) );
		}
		return $found;
	}

	/**
	 * Path ID of the block with the ID, '' when there is none.
	 *
	 * @param array<mixed> $blocks Parsed blocks.
	 * @param string       $id     leitviaId or path ID.
	 * @param string       $path   Path prefix.
	 */
	private static function path( array $blocks, string $id, string $path ): string {
		$index = 0;
		foreach ( $blocks as $block ) {
			if ( null === $block['blockName'] && '' === trim( (string) $block['innerHTML'] ) ) {
				continue;
			}
			$here = $path . ( $index++ );
			if ( Block_Ids::id( $block ) === $id || $here === $id ) {
				return $here;
			}
			$inner = self::path( (array) $block['innerBlocks'], $id, $here . '.' );
			if ( '' !== $inner ) {
				return $inner;
			}
		}
		return '';
	}

	/**
	 * Parent block with one child removed or repeated, inner blocks and their placeholders in innerContent in step. A
	 * template lock, a lock against removing, the support multiple and the last child of a parent refuse, as in the
	 * editor; so does a copy that would double an HTML ID. wrap moves the child and the siblings after it into a new
	 * core/group, unwrap puts the blocks of a core/group child in its place; both keep the moved blocks as they are.
	 *
	 * @param array<string, mixed> $parent_block Parsed parent block.
	 * @param int                  $index        Index of the child.
	 * @param array<string, mixed> $change       remove or repeat.
	 * @param array<string, mixed> $target       Target with the block ID.
	 * @param string               $parent_path  Path ID of the parent, for the notice with the ID of a wrapped insert.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function children( array $parent_block, int $index, array $change, array $target, string $parent_path = '' ) {
		$child = (array) $parent_block['innerBlocks'][ $index ];
		if ( ! empty( $parent_block['attrs']['templateLock'] ) ) {
			return self::invalid( 'structure', __( 'The parent block is locked; its blocks cannot be removed or repeated.', 'leitvia-studio' ), $target );
		}
		$slots   = array_keys( (array) $parent_block['innerContent'], null, true );
		$at      = (int) $slots[ $index ];
		$content = (array) $parent_block['innerContent'];
		$prev    = $content[ $at - 1 ] ?? null;
		$next    = $content[ $at + 1 ] ?? null;
		// White space between two inner blocks, not the opening or closing markup of the parent.
		$gap    = static fn( $chunk, int $key ): bool => is_string( $chunk ) && '' === trim( $chunk ) && $key > 0 && $key < count( $content ) - 1;
		$before = 'before' === ( $change['position'] ?? 'after' );
		if ( isset( $change['to'] ) ) {
			if ( ! empty( $child['attrs']['lock']['move'] ) ) {
				return self::invalid( 'structure', __( 'This block is locked against moving.', 'leitvia-studio' ), $target );
			}
			// Every inner block has a null in innerContent, so the order of innerBlocks alone changes.
			$moved = array_splice( $parent_block['innerBlocks'], $index, 1 );
			$to    = (int) $change['to'] - ( $change['to'] > $index ? 1 : 0 );
			array_splice( $parent_block['innerBlocks'], $to + ( $before ? 0 : 1 ), 0, $moved );
		} elseif ( isset( $change['insert'] ) ) {
			$new = self::build( (array) $change['insert'], $target, (string) $parent_block['blockName'] );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			// A text block right in a section stands in the middle at reading width, beside a heading on the wide
			// edge: it gets a group like the intro of the section (align and layout) around it, so both share an edge.
			if ( 'full' === ( $parent_block['attrs']['align'] ?? '' ) && in_array( $new['blockName'], array( 'core/paragraph', 'core/heading', 'core/list', 'core/buttons', 'core/table', 'core/code', 'core/group' ), true ) ) {
				foreach ( $parent_block['innerBlocks'] as $intro ) {
					$layout = (array) ( $intro['attrs']['layout'] ?? array() );
					if ( 'core/group' === $intro['blockName'] && 'wide' === ( $intro['attrs']['align'] ?? '' ) && 'constrained' === ( $layout['type'] ?? '' ) && isset( $layout['contentSize'] ) ) {
						$new = array(
							'blockName'    => 'core/group',
							'attrs'        => array(
								'align'  => 'wide',
								'layout' => $layout,
							),
							'innerBlocks'  => array( $new ),
							'innerHTML'    => '<div class="wp-block-group alignwide"></div>',
							'innerContent' => array( '<div class="wp-block-group alignwide">', null, '</div>' ),
						);
						/* translators: %s: path ID of the new block, such as p:0.2.0. */
						self::$notices[] = sprintf( __( 'The new block stands in a group like the intro of the section, one level deeper: its ID is %s.', 'leitvia-studio' ), $parent_path . '.' . ( $index + ( 'before' === ( $change['position'] ?? 'after' ) ? 0 : 1 ) ) . '.0' );
						break;
					}
				}
			}
			$space = $gap( $next, $at + 1 ) ? $next : ( $gap( $prev, $at - 1 ) ? $prev : '' );
			if ( $before ) {
				array_splice( $content, $at, 0, '' !== $space ? array( null, $space ) : array( null ) );
				array_splice( $parent_block['innerBlocks'], $index, 0, array( $new ) );
			} else {
				array_splice( $content, $at + 1, 0, '' !== $space ? array( $space, null ) : array( null ) );
				array_splice( $parent_block['innerBlocks'], $index + 1, 0, array( $new ) );
			}
		} elseif ( isset( $change['wrap'] ) ) {
			return self::wrap_blocks( $parent_block, $index, (array) $change['wrap'], $target, $parent_path );
		} elseif ( ! empty( $change['unwrap'] ) ) {
			return self::unwrap_group( $parent_block, $index, $target );
		} elseif ( empty( $change['remove'] ) ) {
			$type = \WP_Block_Type_Registry::get_instance()->get_registered( (string) $child['blockName'] );
			if ( false === ( $type->supports['multiple'] ?? true ) ) {
				return self::invalid( 'structure', __( 'This block may appear only once.', 'leitvia-studio' ), $target );
			}
			if ( self::has_html_id( $child ) ) {
				return self::invalid( 'structure', __( 'This block has an HTML anchor, and a copy would double it. Choose a pattern with enough blocks.', 'leitvia-studio' ), $target );
			}
			$copies = (int) $change['repeat'];
			$space  = $gap( $next, $at + 1 ) ? $next : ( $gap( $prev, $at - 1 ) ? $prev : '' );
			array_splice( $content, $at + 1, 0, array_merge( ...array_fill( 0, $copies, '' !== $space ? array( $space, null ) : array( null ) ) ) );
			array_splice( $parent_block['innerBlocks'], $index + 1, 0, array_fill( 0, $copies, self::copy( $child ) ) );
		} else {
			if ( ! empty( $child['attrs']['lock']['remove'] ) ) {
				return self::invalid( 'structure', __( 'This block is locked against removing.', 'leitvia-studio' ), $target );
			}
			if ( 1 === count( $slots ) ) {
				return self::invalid( 'structure', __( 'This is the only block of its parent. Remove the parent block instead.', 'leitvia-studio' ), $target );
			}
			array_splice( $parent_block['innerBlocks'], $index, 1 );
			if ( $gap( $next, $at + 1 ) ) {
				array_splice( $content, $at, 2 );
			} elseif ( $gap( $prev, $at - 1 ) ) {
				array_splice( $content, $at - 1, 2 );
			} elseif ( is_string( $prev ) && is_string( $next ) ) {
				array_splice( $content, $at - 1, 3, array( $prev . $next ) );
			} else {
				array_splice( $content, $at, 1 );
			}
		}
		$parent_block['innerContent'] = $content;
		return $parent_block;
	}

	/**
	 * Parent block with the child and count - 1 siblings after it moved into a new core/group, with a block style such
	 * as a heading and a list into a notice box, or without one, and with attributes such as leitviaLang for a part in
	 * another language. The moved blocks and the white space between them stay byte for byte; the group comes from
	 * build(), so its style, attributes and place are checked as for an insert. Where the blocks have IDs (a post in
	 * scope, see Block_Ids) the group gets one at once, so the notice names it and later edits of the same call reach
	 * it. A section of a pattern on the top level, a block locked against moving or removing, a block that needs its
	 * parent and markup of the parent between the blocks refuse.
	 *
	 * @param array<string, mixed> $parent_block Parsed parent block, blockName '' for the top level.
	 * @param int                  $index        Index of the first block.
	 * @param array<string, mixed> $wrap         count (blocks from the first on, default 1), className and attributes.
	 * @param array<string, mixed> $target       Target for rejections.
	 * @param string               $parent_path  Path ID of the parent, '' for the top level, for the notice with the new IDs.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function wrap_blocks( array $parent_block, int $index, array $wrap, array $target, string $parent_path ) {
		$content = (array) $parent_block['innerContent'];
		$slots   = array_keys( $content, null, true );
		$count   = max( 1, (int) ( $wrap['count'] ?? 1 ) );
		if ( $index + $count > count( $slots ) ) {
			return self::invalid( 'structure', __( 'wrap counts more blocks than follow in this parent. Read the outline for the blocks after it.', 'leitvia-studio' ), $target, 'leitvia/get-page-outline' );
		}
		$range = array_slice( (array) $parent_block['innerBlocks'], $index, $count );
		foreach ( $range as $block ) {
			$attrs   = (array) $block['attrs'];
			$type    = \WP_Block_Type_Registry::get_instance()->get_registered( (string) $block['blockName'] );
			$section = '' === $parent_block['blockName'] && ( ! empty( $attrs['metadata']['patternName'] ) || in_array( $attrs['align'] ?? '', array( 'full', 'wide' ), true ) );
			if ( $section || ! empty( $attrs['lock']['move'] ) || ! empty( $attrs['lock']['remove'] ) || ( $type && $type->parent ) ) {
				return self::invalid( 'structure', __( 'wrap takes blocks of running text only: no section of a pattern, no locked block and no block that needs its parent, such as a list item or a column.', 'leitvia-studio' ), $target );
			}
		}
		$between = array_slice( $content, $slots[ $index ], $slots[ $index + $count - 1 ] - $slots[ $index ] + 1 );
		if ( '' !== trim( implode( '', array_filter( $between, 'is_string' ) ) ) ) {
			return self::invalid( 'structure', __( 'The markup of the parent block stands between these blocks, so they cannot share a group.', 'leitvia-studio' ), $target );
		}
		$group = self::build(
			array(
				'block'      => 'core/group',
				'attributes' => ( isset( $wrap['className'] ) ? array( 'className' => (string) $wrap['className'] ) : array() ) + (array) ( $wrap['attributes'] ?? array() ),
				'inner'      => array( array( 'block' => 'core/paragraph' ) ),
			),
			$target,
			(string) $parent_block['blockName']
		);
		if ( is_wp_error( $group ) ) {
			return $group;
		}
		$first = Block_Ids::id( (array) $range[0] );
		if ( '' !== $first ) {
			$group['attrs']['metadata'] = array( 'leitviaId' => Block_Ids::fresh( 'wrap|' . $first ) ) + (array) ( $group['attrs']['metadata'] ?? array() );
		}
		// The paragraph of build() only marks the slot: the moved blocks and their white space take its place.
		$own                   = (array) $group['innerContent'];
		$own_slots             = array_keys( $own, null, true );
		$group['innerContent'] = array_merge( array_slice( $own, 0, $own_slots[0] ), $between, array_slice( $own, (int) end( $own_slots ) + 1 ) );
		$group['innerBlocks']  = $range;
		$group['innerHTML']    = implode( '', array_filter( $group['innerContent'], 'is_string' ) );
		array_splice( $content, $slots[ $index ], count( $between ), array( null ) );
		array_splice( $parent_block['innerBlocks'], $index, $count, array( $group ) );
		$parent_block['innerContent'] = $content;
		$path                         = ( '' !== $parent_path ? $parent_path . '.' : 'p:' ) . $index;
		$id                           = Block_Ids::id( $group );
		/* translators: 1: ID of the new group, such as k3x9a0bq or p:0.3, 2: ID of its first block, such as p:0.3.0. */
		self::$notices[] = sprintf( __( 'The blocks stand in the new group %1$s, one level deeper: the first is %2$s.', 'leitvia-studio' ), '' !== $id ? $id : $path, '' !== $first ? $first : $path . '.0' );
		return $parent_block;
	}

	/**
	 * Parent block with a core/group child replaced by its inner blocks, the reverse of wrap: the blocks and the white
	 * space between them stay byte for byte, the group with its style goes. A group with an HTML anchor (links to it
	 * would break), a lock against removing, inner blocks the parent does not allow and a section of a pattern on the
	 * top level refuse.
	 *
	 * @param array<string, mixed> $parent_block Parsed parent block, blockName '' for the top level.
	 * @param int                  $index        Index of the group.
	 * @param array<string, mixed> $target       Target for rejections.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function unwrap_group( array $parent_block, int $index, array $target ) {
		$group = (array) $parent_block['innerBlocks'][ $index ];
		$attrs = (array) $group['attrs'];
		if ( 'core/group' !== $group['blockName'] || ! $group['innerBlocks'] ) {
			return self::invalid( 'structure', __( 'unwrap takes a core/group with inner blocks, such as a notice box.', 'leitvia-studio' ), $target );
		}
		$tags    = new \WP_HTML_Tag_Processor( implode( '', array_filter( (array) $group['innerContent'], 'is_string' ) ) );
		$has_id  = $tags->next_tag() && null !== $tags->get_attribute( 'id' );
		$allowed = \WP_Block_Type_Registry::get_instance()->get_registered( (string) $parent_block['blockName'] )->allowed_blocks ?? null;
		$foreign = is_array( $allowed ) && array_diff( array_column( (array) $group['innerBlocks'], 'blockName' ), $allowed );
		if ( $has_id || ! empty( $attrs['anchor'] ) || ! empty( $attrs['lock']['remove'] ) || $foreign || ( '' === $parent_block['blockName'] && ! empty( $attrs['metadata']['patternName'] ) ) ) {
			return self::invalid( 'structure', __( 'This group stays: it has an HTML anchor or a lock, is a section of a pattern, or the parent block does not allow its blocks.', 'leitvia-studio' ), $target );
		}
		$inner   = (array) $group['innerContent'];
		$slots   = array_keys( $inner, null, true );
		$content = (array) $parent_block['innerContent'];
		array_splice( $content, (int) array_keys( $content, null, true )[ $index ], 1, array_slice( $inner, $slots[0], (int) end( $slots ) - $slots[0] + 1 ) );
		array_splice( $parent_block['innerBlocks'], $index, 1, $group['innerBlocks'] );
		$parent_block['innerContent'] = $content;
		return $parent_block;
	}

	/**
	 * Whether a block or one of its inner blocks has an HTML ID.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function has_html_id( array $block ): bool {
		$tags = new \WP_HTML_Tag_Processor( implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) ) );
		while ( $tags->next_tag() ) {
			if ( null !== $tags->get_attribute( 'id' ) ) {
				return true;
			}
		}
		return ! empty( $block['attrs']['anchor'] ) || array_filter( (array) $block['innerBlocks'], array( self::class, 'has_html_id' ) );
	}

	/**
	 * Copy of a block without the leitviaId of the block and of its inner blocks.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return array<string, mixed>
	 */
	private static function copy( array $block ): array {
		unset( $block['attrs']['metadata']['leitviaId'] );
		if ( array() === ( $block['attrs']['metadata'] ?? null ) ) {
			unset( $block['attrs']['metadata'] );
		}
		$block['innerBlocks'] = array_map( array( self::class, 'copy' ), (array) $block['innerBlocks'] );
		return $block;
	}

	/**
	 * Replaces the block with the ID by the result of the callback; paths count without whitespace blocks, as in
	 * Block_Ids::blocks(). Inner block lists keep their length, so the placeholders in innerContent stay in sync.
	 *
	 * @param array<mixed> $blocks Parsed blocks.
	 * @param string       $id     leitviaId or path ID.
	 * @param string       $path   Path prefix.
	 * @param callable     $edit   Gets the block and its path ID, returns the new block.
	 * @param bool         $found  Set to true once the block is found.
	 * @return array<mixed>
	 */
	private static function map( array $blocks, string $id, string $path, callable $edit, bool &$found ): array {
		$index = 0;
		foreach ( $blocks as $key => $block ) {
			if ( null === $block['blockName'] && '' === trim( (string) $block['innerHTML'] ) ) {
				continue;
			}
			$here = $path . ( $index++ );
			if ( Block_Ids::id( $block ) === $id || $here === $id ) {
				$found          = true;
				$blocks[ $key ] = $edit( $block, $here );
				break;
			}
			$blocks[ $key ]['innerBlocks'] = self::map( (array) $block['innerBlocks'], $id, $here . '.', $edit, $found );
			if ( $found ) {
				break;
			}
		}
		return $blocks;
	}

	/**
	 * One block with the change applied.
	 *
	 * @param array<string, mixed> $block  Parsed block.
	 * @param array<string, mixed> $change Change.
	 * @param array<string, mixed> $target Target with the block ID.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function change( array $block, array $change, array $target ) {
		$name = (string) $block['blockName'];
		// A url of its own replaces the archive a button in a query links to (leitvia/query-archive of the theme), so
		// the edit drops that binding instead of being refused.
		if ( is_string( $change['url'] ?? null ) && '' !== $change['url'] && 'leitvia/query-archive' === self::binding( $block, 'url' ) && ! array_key_exists( 'url', (array) ( $change['bind'] ?? array() ) ) ) {
			$change['bind'] = array( 'url' => null ) + (array) ( $change['bind'] ?? array() );
		}
		$bound = self::bound( $block, $change, $target );
		if ( $bound ) {
			return $bound;
		}
		$rebuild = Rejection::make( 'leitvia_static_markup', __( 'This change needs markup that cannot be rebuilt safely. Insert the pattern again with leitvia/compose-page, or change a block that supports it.', 'leitvia-studio' ), 422, 'static_markup', $target, 'leitvia/compose-page' );
		// The anchor is a support of the block, no catalog attribute; it changes the same way from either key.
		if ( is_array( $change['attributes'] ?? null ) && array_key_exists( 'anchor', $change['attributes'] ) ) {
			$change['anchor'] = $change['attributes']['anchor'];
			unset( $change['attributes']['anchor'] );
			if ( ! $change['attributes'] ) {
				unset( $change['attributes'] );
			}
		}
		// The column count of a gallery is its attribute columns as well (insert of a core/gallery sends it there).
		if ( 'core/gallery' === $name && is_array( $change['attributes'] ?? null ) && isset( $change['attributes']['columns'] ) && ! isset( $change['columns'] ) ) {
			$change['columns'] = $change['attributes']['columns'];
			unset( $change['attributes']['columns'] );
			if ( ! $change['attributes'] ) {
				unset( $change['attributes'] );
			}
		}
		if ( array_key_exists( 'anchor', $change ) ) {
			$block = self::anchor( $block, $change['anchor'], $target, $rebuild );
			if ( is_wp_error( $block ) ) {
				return $block;
			}
		}
		// The video comes first: tracks and caption of the same call need its element. On a core/audio it sets the audio file.
		if ( isset( $change['video'] ) ) {
			$block = match ( $name ) {
				'core/video' => self::video( $block, (array) $change['video'], $target, $rebuild ),
				'core/audio' => self::audio( $block, (array) $change['video'], $target, $rebuild ),
				default      => $rebuild,
			};
			if ( is_wp_error( $block ) ) {
				return $block;
			}
		}
		if ( isset( $change['columns'] ) ) {
			$layout = (array) ( $block['attrs']['layout'] ?? array() );
			if ( 'core/gallery' !== $name && 'grid' !== ( $layout['type'] ?? '' ) ) {
				return self::invalid( 'columns', __( 'Only a grid or a gallery takes a number of columns: a group or post template with the layout grid, or a gallery block. A columns block has one column block per column; take one out with remove or add one with repeat.', 'leitvia-studio' ), $target );
			}
			$columns = (int) $change['columns'];
			if ( $columns < 1 || $columns > 6 ) {
				return self::invalid( 'columns', __( 'A grid has 1 to 6 columns.', 'leitvia-studio' ), $target );
			}
			if ( 'core/gallery' !== $name ) {
				// Core renders the grid from the layout in the comment; the saved markup holds none of it. A grid with
				// a minimum column width shows its count only where that many columns of the minimum fit, so the count
				// caps the minimum at a share of 64rem (1024px): three columns of teaser-services (31rem for two) take
				// 21.33rem and stand side by side in a row of 64rem and the gaps. Smaller minimums stay.
				if ( preg_match( '/^(\d+(?:\.\d+)?)(rem|em|px)$/', (string) ( $layout['minimumColumnWidth'] ?? '' ), $min ) ) {
					$cap = ( 'px' === $min[2] ? 1024 : 64 ) / $columns;
					if ( (float) $min[1] > $cap ) {
						$layout['minimumColumnWidth'] = round( $cap, 2 ) . $min[2];
					}
				}
				$block['attrs']['layout'] = array(
					'type'        => 'grid',
					'columnCount' => $columns,
				) + $layout;
			}
		}
		if ( isset( $change['columns'] ) && 'core/gallery' === $name ) {
			// A gallery saves the count as attribute and as class columns-<n> of its figure (columns-default without).
			$tags = new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
			if ( ! $tags->next_tag() ) {
				return $rebuild;
			}
			foreach ( iterator_to_array( $tags->class_list(), false ) as $class ) {
				if ( str_starts_with( (string) $class, 'columns-' ) ) {
					$tags->remove_class( (string) $class );
				}
			}
			$tags->add_class( 'columns-' . (int) $change['columns'] );
			$block['innerContent'][0] = $tags->get_updated_html();
			$block['attrs']           = self::place( $name, (array) $block['attrs'], 'columns', (int) $change['columns'] );
		}
		// The text of a map is its heading.
		if ( 'leitvia/map' === $name && isset( $change['text'] ) ) {
			$change['attributes'] = array( 'heading' => (string) $change['text'] ) + (array) ( $change['attributes'] ?? array() );
			unset( $change['text'] );
		}
		// The text of a read-more link is its content attribute; the block has no markup of its own.
		if ( 'core/read-more' === $name && isset( $change['text'] ) ) {
			$change['attributes'] = array( 'content' => (string) $change['text'] ) + (array) ( $change['attributes'] ?? array() );
			unset( $change['text'] );
		}
		// The saved link of a button whose url a binding fills goes with url "" or attributes url null; the binding stays.
		if ( 'core/button' === $name && '' !== self::binding( $block, 'url' ) && is_array( $change['attributes'] ?? null ) && array_key_exists( 'url', $change['attributes'] ) && in_array( $change['attributes']['url'], array( null, '' ), true ) ) {
			$change['url'] = '';
			unset( $change['attributes']['url'] );
		}
		if ( 'leitvia/comparison-table' === $name && ( isset( $change['table'] ) || array_intersect_key( (array) ( $change['attributes'] ?? array() ), array_flip( self::COMPARISON_ATTRIBUTES ) ) || isset( $change['caption'] ) ) ) {
			$own = array_intersect_key( (array) ( $change['attributes'] ?? array() ), array_flip( self::COMPARISON_ATTRIBUTES ) );
			if ( isset( $change['table'] ) ) {
				// Without head the comparison table keeps its column names.
				$own = ( isset( $change['table']['head'] ) ? array( 'columns' => array_values( (array) $change['table']['head'] ) ) : array() ) + array(
					'rows' => array_values( (array) ( $change['table']['rows'] ?? array() ) ),
				) + ( isset( $change['table']['caption'] ) ? array( 'caption' => (string) $change['table']['caption'] ) : array() ) + $own;
			}
			if ( isset( $change['caption'] ) ) {
				$own['caption'] = (string) $change['caption'];
			}
			$block = self::comparison( $block, $own, $target, $rebuild );
			if ( is_wp_error( $block ) ) {
				return $block;
			}
			$change['attributes'] = array_diff_key( (array) ( $change['attributes'] ?? array() ), $own );
			unset( $change['caption'] );
		} elseif ( isset( $change['table'] ) ) {
			$block = 'core/table' === $name ? self::table( $block, (array) $change['table'], $target, $rebuild ) : self::invalid( 'table', __( 'table goes with a core/table or a leitvia/comparison-table only.', 'leitvia-studio' ), $target, 'leitvia/list-blocks' );
			if ( is_wp_error( $block ) ) {
				return $block;
			}
		}
		if ( ! empty( $change['attributes'] ) ) {
			$block = self::attributes( $block, (array) $change['attributes'], $target, $rebuild );
			if ( is_wp_error( $block ) ) {
				return self::named( $block, $name, (string) ( $target['block'] ?? '' ), array_keys( (array) $change['attributes'] ) );
			}
		}
		if ( isset( $change['replace_text'], $change['text'] ) ) {
			return self::invalid( 'replace_text', __( 'Send either text for the whole text or replace_text for words in it, not both.', 'leitvia-studio' ), $target );
		}
		// A navigation link or submenu keeps its text and link in its comment only (label, url).
		if ( isset( self::MENU_ITEMS[ $name ] ) && ( isset( $change['text'] ) || isset( $change['url'] ) ) ) {
			$block = self::menu_item( $block, $change, $target );
			if ( is_wp_error( $block ) ) {
				return $block;
			}
			unset( $change['text'], $change['url'] );
		}
		// A shortcode block is its text alone, with no element around it: the shortcode of a plugin, such as [my_form id="3"].
		if ( 'core/shortcode' === $name && isset( $change['text'] ) ) {
			$text = trim( wp_kses_post( (string) $change['text'] ) );
			if ( '' === $text ) {
				return self::invalid( 'text', __( 'A shortcode block needs the shortcode as text, such as [my_form id="3"]. To take the block out, use remove.', 'leitvia-studio' ), $target );
			}
			$block['innerContent'] = array( $text );
			$block['innerHTML']    = $text;
			unset( $change['text'] );
		}
		// The word on the menu button of a navigation lives in its comment (leitviaMenuText), see navigation().
		if ( 'core/navigation' === $name && isset( $change['text'] ) ) {
			$block = self::navigation( $block, array( 'text' => $change['text'] ), $target );
			if ( is_wp_error( $block ) ) {
				return $block;
			}
			unset( $change['text'] );
		}
		$link = isset( $change['url'] ) && 'core/button' !== $name;
		if ( isset( $change['text'] ) || $link ) {
			// The link of a button is the text element itself; it follows below.
			$block = self::text( $block, $link ? $change : array_diff_key( $change, array( 'url' => true ) ), $target, $rebuild );
			if ( is_wp_error( $block ) ) {
				return $block;
			}
		}
		if ( isset( $change['replace_text'] ) ) {
			$block = self::replace_text( $block, (array) $change['replace_text'], $target, $rebuild );
			if ( is_wp_error( $block ) ) {
				return $block;
			}
		}
		if ( ! empty( $change['unlink'] ) ) {
			$block = self::unlink( $block, $rebuild );
			if ( is_wp_error( $block ) ) {
				return $block;
			}
		}
		// links: several add_link in order, on a new block (insert) as on one that exists.
		foreach ( array_merge( isset( $change['add_link'] ) ? array( $change['add_link'] ) : array(), (array) ( $change['links'] ?? array() ) ) as $link ) {
			$block = self::add_link( $block, (array) $link, $target, $rebuild );
			if ( is_wp_error( $block ) ) {
				return $block;
			}
		}
		foreach ( array_keys( self::INLINE ) as $kind ) {
			// emphasis, strong and code take a list of passages too, set one after the other.
			foreach ( isset( $change[ $kind ] ) ? ( wp_is_numeric_array( $change[ $kind ] ) ? $change[ $kind ] : array( $change[ $kind ] ) ) : array() as $spec ) {
				$block = self::inline( $block, $kind, $spec, $target, $rebuild );
				if ( is_wp_error( $block ) ) {
					return $block;
				}
			}
		}
		if ( isset( $change['caption'] ) ) {
			$block = self::caption( $block, (string) $change['caption'], $rebuild );
			if ( is_wp_error( $block ) ) {
				return $block;
			}
		}
		$html = is_string( $block['innerContent'][0] ?? null ) ? $block['innerContent'][0] : '';
		if ( isset( $change['url'] ) && ! $link ) {
			$url  = self::url( (string) $change['url'] );
			$tags = self::processor( $html );
			if ( ! $tags->next_tag( self::TEXT_BLOCKS[ $name ] ) || 'A' !== $tags->get_tag() ) {
				return $rebuild;
			}
			if ( '' === trim( (string) $change['url'] ) && '' !== self::binding( $block, 'url' ) ) {
				$tags->remove_attribute( 'href' );
			} elseif ( '' === $url ) {
				return self::invalid( 'url', __( 'The link is not a valid URL.', 'leitvia-studio' ), $target );
			} else {
				$tags->set_attribute( 'href', $url );
			}
			$html = $tags->get_updated_html();
		}
		if ( isset( $change['image'] ) ) {
			if ( ! in_array( $name, self::IMAGE_BLOCKS, true ) ) {
				return $rebuild;
			}
			$image = self::image( $block, $html, (array) $change['image'], $target, $rebuild );
			if ( is_wp_error( $image ) ) {
				return $image;
			}
			[ $block, $html ] = $image;
		}
		if ( '' !== $html ) {
			$block['innerContent'][0] = $html;
		}
		$block['innerHTML'] = implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) );
		// The binding comes last: text and url of the same edit are the saved fallback a binding without value shows.
		return isset( $change['bind'] ) ? self::bind( $block, (array) $change['bind'], $target ) : $block;
	}

	/**
	 * Block with new block bindings in metadata.bindings: per attribute a registered source with its args, or null to
	 * remove the binding of that attribute. Only attributes WordPress binds for the block (Bindings::attributes()) and
	 * no pattern overrides, which belong to synced patterns. What a source needs in args, and whether the key exists,
	 * the check leitvia/bindings of the write tells, as for bindings in markup.
	 *
	 * @param array<string, mixed> $block  Parsed block.
	 * @param array<string, mixed> $bind   Attribute => array( source, args ) or null.
	 * @param array<string, mixed> $target Target.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function bind( array $block, array $bind, array $target ) {
		$name      = (string) $block['blockName'];
		$supported = \LeitviaStudio\Model\Bindings::attributes( $name );
		$bindings  = (array) ( $block['attrs']['metadata']['bindings'] ?? array() );
		foreach ( $bind as $attribute => $binding ) {
			$attribute = (string) $attribute;
			if ( ! in_array( $attribute, $supported, true ) ) {
				/* translators: 1: attribute, 2: block name, 3: list of attributes */
				return self::invalid( 'bind', sprintf( __( 'WordPress binds no attribute %1$s on %2$s. Bindable: %3$s.', 'leitvia-studio' ), $attribute, $name, $supported ? implode( ', ', $supported ) : '-' ), $target, 'leitvia/get-content-model' );
			}
			if ( null === $binding ) {
				unset( $bindings[ $attribute ] );
				continue;
			}
			$source = (string) ( $binding['source'] ?? '' );
			if ( 'core/pattern-overrides' === $source || ! get_block_bindings_source( $source ) ) {
				/* translators: %s: list of binding sources */
				return self::invalid( 'bind', sprintf( __( 'Bind to a registered source: %s.', 'leitvia-studio' ), implode( ', ', array_diff( array_keys( get_all_registered_block_bindings_sources() ), array( 'core/pattern-overrides' ) ) ) ), $target, 'leitvia/get-content-model' );
			}
			$bindings[ $attribute ] = array( 'source' => $source ) + ( empty( $binding['args'] ) ? array() : array( 'args' => (array) $binding['args'] ) );
		}
		$meta = (array) ( $block['attrs']['metadata'] ?? array() );
		if ( $bindings ) {
			$meta['bindings'] = $bindings;
		} else {
			unset( $meta['bindings'] );
		}
		if ( $meta ) {
			$block['attrs']['metadata'] = $meta;
		} else {
			unset( $block['attrs']['metadata'] );
		}
		return $block;
	}

	/**
	 * Rejection for a change of an attribute a binding fills: visitors see the bound value, not the edit. Pattern
	 * overrides stay editable, since a copy shows its own text.
	 *
	 * @param array<string, mixed> $block  Parsed block.
	 * @param array<string, mixed> $change Change.
	 * @param array<string, mixed> $target Target.
	 */
	private static function bound( array $block, array $change, array $target ): ?\WP_Error {
		$bindings = $block['attrs']['metadata']['bindings'] ?? null;
		if ( ! is_array( $bindings ) ) {
			return null;
		}
		// Removing the saved value of a bound attribute hides nothing: visitors see the bound value either way.
		$change['attributes'] = array_filter( (array) ( $change['attributes'] ?? array() ), static fn( $value ): bool => null !== $value && '' !== $value );
		if ( '' === ( $change['url'] ?? null ) ) {
			unset( $change['url'] );
		}
		$text     = array(
			'core/button'  => 'text',
			'core/quote'   => 'citation',
			'core/details' => 'summary',
		)[ (string) $block['blockName'] ] ?? self::MENU_ITEMS[ (string) $block['blockName'] ] ?? 'content';
		$touched  = array_keys( $change['attributes'] );
		$touched += isset( $change['text'] ) || isset( $change['replace_text'] ) ? array( 'text' => $text ) : array();
		$touched += isset( $change['url'] ) && ( 'core/button' === $block['blockName'] || isset( self::MENU_ITEMS[ (string) $block['blockName'] ] ) ) ? array( 'url' => 'url' ) : array();
		$touched += isset( $change['caption'] ) ? array( 'caption' => 'caption' ) : array();
		$touched  = array_merge( array_values( $touched ), isset( $change['image'] ) ? array( 'id', 'url', 'alt' ) : array(), isset( $change['video'] ) ? array( 'id', 'src', 'poster' ) : array() );
		foreach ( $touched as $attribute ) {
			$binding = $bindings[ $attribute ] ?? null;
			$source  = is_array( $binding ) ? (string) ( $binding['source'] ?? '' ) : '';
			// The same edit removes the binding (bind with null): the new value is what visitors see.
			$unbound = is_array( $change['bind'] ?? null ) && array_key_exists( $attribute, $change['bind'] ) && null === $change['bind'][ $attribute ];
			if ( '' === $source || 'core/pattern-overrides' === $source || $unbound ) {
				continue;
			}
			$args = (array) ( $binding['args'] ?? array() );
			$key  = (string) ( $args['key'] ?? $args['relation'] ?? '' );
			return self::invalid(
				'bound',
				'' === $key
					/* translators: 1: attribute, for example url; 2: binding source, for example leitvia/relation */
					? sprintf( __( 'The attribute %1$s of this block takes its value from %2$s, so visitors would not see the change. Change the value there; an empty value removes only what the block saved.', 'leitvia-studio' ), $attribute, $source )
					/* translators: 1: attribute, for example content; 2: binding source, for example leitvia/meta; 3: field key */
					: sprintf( __( 'The attribute %1$s of this block shows "%3$s" from %2$s, so visitors would not see the change. Change the value there.', 'leitvia-studio' ), $attribute, $source, $key ),
				$target,
				'leitvia/setting' === $source ? 'leitvia/update-site-values' : ( str_starts_with( $source, 'leitvia/' ) || 'core/post-meta' === $source ? 'leitvia/update-content' : '' )
			);
		}
		return null;
	}

	/**
	 * Source of the binding that fills an attribute of the block, '' for none. Pattern overrides count as none: a copy
	 * shows its own value.
	 *
	 * @param array<string, mixed> $block     Parsed block.
	 * @param string               $attribute Attribute, for example url.
	 */
	public static function binding( array $block, string $attribute ): string {
		$source = $block['attrs']['metadata']['bindings'][ $attribute ]['source'] ?? '';
		return is_string( $source ) && 'core/pattern-overrides' !== $source ? $source : '';
	}

	/**
	 * Block with new text in its element of TEXT_BLOCKS, found in any part of its own markup (the citation of a quote
	 * follows its inner blocks). One link in the element stays: around link_text, else around the whole text when it was
	 * (see inner() for mailto: and tel:), else around its old text when the new text still contains it; url changes where
	 * it points. Text that would drop the link is refused.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param array<string, mixed> $change  text, link_text and url.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function text( array $block, array $change, array $target, \WP_Error $rebuild ) {
		$name = (string) $block['blockName'];
		if ( ! isset( self::TEXT_BLOCKS[ $name ] ) ) {
			// Mostly an ID that moved: after a remove the blocks behind it move up one place (edits apply in order).
			/* translators: %s: block name, such as core/buttons. */
			return self::invalid( 'text', sprintf( __( 'The block %s has no text or link of its own to change. Edits apply in order: after a remove the blocks behind it move up one place, so a path ID such as p:0.0.1 then names the next block. Count from the new order, or edit the later blocks first.', 'leitvia-studio' ), $name ), $target );
		}
		$found = self::element( $block, self::TEXT_BLOCKS[ $name ] );
		if ( ! $found || ( 'core/code' === $name && isset( $change['url'] ) ) ) {
			return $rebuild;
		}
		[ $key, $start, $length ] = $found;
		$html                     = (string) $block['innerContent'][ $key ];
		// Code keeps its line breaks and spaces as typed (no br), and [ is saved as &#91; as core saves it, so no
		// shortcode runs in a command.
		$inner = 'core/code' === $name
			? str_replace( '[', '&#91;', htmlspecialchars( str_replace( array( "\r\n", "\r" ), "\n", (string) ( $change['text'] ?? '' ) ), ENT_NOQUOTES, 'UTF-8' ) )
			: self::inner( substr( $html, $start, $length ), $change, $target, $rebuild );
		if ( is_wp_error( $inner ) ) {
			return $inner;
		}
		$block['innerContent'][ $key ] = substr_replace( $html, $inner, $start, $length );
		return $block;
	}

	/**
	 * Where the content of the first element of a query lies in the block's own markup.
	 *
	 * @param array<string, mixed>      $block Parsed block.
	 * @param array<string, mixed>|null $query Query of the tag processor.
	 * @return array{0: int|string, 1: int, 2: int}|null Key in innerContent, byte offset and length of the content.
	 */
	private static function element( array $block, ?array $query ): ?array {
		foreach ( (array) $block['innerContent'] as $key => $html ) {
			$tags  = is_string( $html ) && null !== $query ? self::processor( $html ) : null;
			$range = $tags && $tags->next_tag( $query ) ? $tags->inner_range() : null;
			if ( $range ) {
				return array( $key, $range[0], $range[1] );
			}
		}
		return null;
	}

	/**
	 * Block with a new link around a passage of its text: other links and inline formatting stay. The first place
	 * outside a link counts, and the passage must lie in one run of text.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param array<string, mixed> $link    text and url.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function add_link( array $block, array $link, array $target, \WP_Error $rebuild ) {
		$found = 'core/button' === $block['blockName'] ? null : self::element( $block, self::TEXT_BLOCKS[ (string) $block['blockName'] ] ?? null );
		if ( ! $found ) {
			return $rebuild;
		}
		$url = self::url( (string) ( $link['url'] ?? '' ) );
		if ( '' === $url ) {
			return self::invalid( 'url', __( 'The link is not a valid URL.', 'leitvia-studio' ), $target );
		}
		return self::wrap( $block, $found, (string) ( $link['text'] ?? '' ), '<a href="' . esc_url( $url ) . '">', '</a>', 'a' )
			?? self::invalid( 'add_link', __( 'The block has no such passage outside a link. Send the exact words of one run of text, without markup.', 'leitvia-studio' ), $target, 'leitvia/get-block' );
	}

	/**
	 * Block without the empty links of its text: a link without words and without an image, as older content keeps
	 * them, is a target nobody can name. Every other link and all formatting stay; a text without such a link stays as it
	 * is, with a notice.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function unlink( array $block, \WP_Error $rebuild ) {
		$found = 'core/button' === $block['blockName'] ? null : self::element( $block, self::TEXT_BLOCKS[ (string) $block['blockName'] ] ?? null );
		if ( ! $found ) {
			return $rebuild;
		}
		[ $key, $start, $length ] = $found;
		$html                     = (string) $block['innerContent'][ $key ];
		$inner                    = (string) preg_replace( '#<a\b[^>]*>(?:\s|&nbsp;|<br\s*/?>)*</a>#i', '', substr( $html, $start, $length ), -1, $count );
		if ( ! $count ) {
			self::$notices[] = __( 'The text has no link without words. To take the one link of a text out and keep its words, send url "".', 'leitvia-studio' );
			return $block;
		}
		$block['innerContent'][ $key ] = substr_replace( $html, $inner, $start, $length );
		return $block;
	}

	/**
	 * Inline formats of a passage, with their element and the elements whose content does not count on the first try:
	 * emphasis in italics (em), strike struck through (s, such as a phrase the text takes back), mark in another font
	 * role, text color or size (mark, as the text color format of the editor saves it, such as a number 01 in mono and
	 * accent before the words of a heading, or quotation marks in accent), nowrap kept on one line (a span with
	 * white-space nowrap, such as "KI-Beratung" or "Due Diligence" in a heading, which then never breaks at its hyphen
	 * or space), strong in bold (strong, such as a price or a warning) and code as inline code (code, such as a command
	 * or an option like --no-vulns, which WordPress then never turns into a dash).
	 */
	private const INLINE = array(
		'emphasis' => 'em',
		'strike'   => 's',
		'mark'     => 'mark',
		'nowrap'   => 'span',
		'strong'   => 'strong',
		'code'     => 'code',
	);

	/**
	 * Block with a passage of its text in an inline format of INLINE, such as one word of a claim or of a button label:
	 * links and other inline formatting stay, so emphasis and strike on the same words give both. The first place
	 * outside a link and outside the same format counts, else the first inside a link (the whole linked title), and the
	 * passage must lie in one run of text. text replaces the whole text with plain text, so in one edit text comes first
	 * and the formats follow. emphasis takes the words or text with font, the font role of the italic words (such as the
	 * italic of the ui font in a serif heading); mark takes text with font, color (TEXT_COLORS, STATUS_COLORS) and size, at least one.
	 * code never goes inside a link, where it would read as neither: words that stand only in a link are refused.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param string               $kind    A key of INLINE.
	 * @param mixed                $spec    The exact words, or text with font, color and size.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function inline( array $block, string $kind, $spec, array $target, \WP_Error $rebuild ) {
		if ( ! isset( self::TEXT_BLOCKS[ (string) $block['blockName'] ] ) ) {
			/* translators: %s: name of the edit, such as emphasis. */
			return self::invalid( $kind, sprintf( __( '%s goes with a paragraph, heading, list item, button, quote citation or details summary only.', 'leitvia-studio' ), $kind ), $target, 'leitvia/get-block' );
		}
		$found = self::element( $block, self::TEXT_BLOCKS[ (string) $block['blockName'] ] );
		if ( ! $found ) {
			return $rebuild;
		}
		$spec  = is_array( $spec ) ? $spec : array( 'text' => (string) $spec );
		$words = (string) ( $spec['text'] ?? '' );
		if ( '' === trim( $words ) ) {
			/* translators: %s: name of the edit, such as emphasis. */
			return self::invalid( $kind, sprintf( __( '%s names the exact words of the passage; they cannot be empty.', 'leitvia-studio' ), $kind ), $target );
		}
		$allowed = self::presets( array( 'blockName' => 'core/paragraph' ) );
		if ( 'mark' === $kind ) {
			$allowed['textColor'] = array_merge( $allowed['textColor'], self::STATUS_COLORS );
		}
		$classes = array();
		foreach ( array(
			'color' => array( 'textColor', 'has-%s-color' ),
			'font'  => array( 'fontFamily', 'has-%s-font-family' ),
			'size'  => array( 'fontSize', 'has-%s-font-size' ),
		) as $key => [ $preset, $class ] ) {
			if ( ! isset( $spec[ $key ] ) ) {
				continue;
			}
			if ( ( 'emphasis' === $kind && 'font' !== $key ) || in_array( $kind, array( 'strike', 'nowrap', 'strong', 'code' ), true ) || ! in_array( (string) $spec[ $key ], $allowed[ $preset ], true ) ) {
				/* translators: 1: name of the edit, 2: key such as font, 3: allowed values. */
				return self::invalid( $kind, sprintf( __( '%1$s takes no such %2$s. Allowed: %3$s.', 'leitvia-studio' ), $kind, $key, 'emphasis' === $kind && 'font' !== $key ? 'font' : implode( ', ', $allowed[ $preset ] ) ), $target, 'leitvia/get-tokens' );
			}
			$classes[] = sprintf( $class, sanitize_html_class( (string) $spec[ $key ] ) );
		}
		if ( 'mark' === $kind && ! $classes ) {
			return self::invalid( $kind, __( 'mark needs font, color or size besides text; italics are emphasis.', 'leitvia-studio' ), $target );
		}
		$tag   = self::INLINE[ $kind ];
		$class = $classes ? ' class="' . esc_attr( implode( ' ', $classes ) ) . '"' : '';
		// A mark without a ground of its own, as the text color format of the editor saves it.
		$open = match ( $kind ) {
			'mark'   => '<mark style="background-color:rgba(0, 0, 0, 0)" class="has-inline-color ' . esc_attr( implode( ' ', $classes ) ) . '">',
			'nowrap' => '<span style="white-space:nowrap">',
			default  => '<' . $tag . $class . '>',
		};
		// Words outside a link first; then inside one, such as a title that is linked as a whole (em in the a).
		return self::wrap( $block, $found, $words, $open, '</' . $tag . '>', 'a|' . $tag )
			?? ( 'code' === $kind ? null : self::wrap( $block, $found, $words, $open, '</' . $tag . '>', $tag ) )
			/* translators: %s: name of the edit, such as emphasis. */
			?? self::invalid( $kind, sprintf( __( 'The text has no such words outside this format (%s). Send the exact words of one run of text, without markup.', 'leitvia-studio' ), $kind ), $target, 'leitvia/get-block' );
	}

	/**
	 * Block with the first place of words in its element wrapped in an open and a close tag; text inside the tags of
	 * skip (such as a link) does not count. Null when the words stand nowhere else in one run of text.
	 *
	 * @param array<string, mixed>                 $block Parsed block.
	 * @param array{0: int|string, 1: int, 2: int} $found Where the element content lies, see element().
	 * @param string                               $text  The exact words, plain text.
	 * @param string                               $open  Opening tag.
	 * @param string                               $close Closing tag.
	 * @param string                               $skip  Tag names whose content does not count, as a regex alternation.
	 * @return array<string, mixed>|null
	 */
	private static function wrap( array $block, array $found, string $text, string $open, string $close, string $skip ): ?array {
		[ $key, $start, $length ] = $found;
		$html                     = (string) $block['innerContent'][ $key ];
		// Saved text keeps quotes as they are, text this class wrote has them as entities.
		$forms = array_unique( array( htmlspecialchars( $text, ENT_NOQUOTES, 'UTF-8' ), esc_html( $text ) ) );
		$parts = (array) preg_split( '/(<[^>]*>)/', substr( $html, $start, $length ), -1, PREG_SPLIT_DELIM_CAPTURE );
		$depth = 0;
		foreach ( $parts as $index => $part ) {
			$part = (string) $part;
			if ( 1 === $index % 2 ) {
				$depth += preg_match( '#^<(' . $skip . ')[\s>]#i', $part ) ? 1 : ( preg_match( '#^</(' . $skip . ')\s*>#i', $part ) ? -1 : 0 );
				continue;
			}
			foreach ( $depth > 0 ? array() : $forms as $form ) {
				$at = strpos( $part, $form );
				if ( false !== $at ) {
					$parts[ $index ]               = substr_replace( $part, $open . $form . $close, $at, strlen( $form ) );
					$block['innerContent'][ $key ] = substr_replace( $html, implode( '', $parts ), $start, $length );
					return $block;
				}
			}
		}
		return null;
	}

	/**
	 * Navigation link or submenu with a new text (label) and link (url) in its comment, as the editor saves them: the
	 * label as rich text, with &, < and > as entities; a new url makes the item a custom link (kind custom, without
	 * the ID and type of a post it pointed to).
	 *
	 * @param array<string, mixed> $block  Parsed block.
	 * @param array<string, mixed> $change text and url.
	 * @param array<string, mixed> $target Target.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function menu_item( array $block, array $change, array $target ) {
		$name  = (string) $block['blockName'];
		$attrs = (array) $block['attrs'];
		if ( isset( $change['text'] ) ) {
			$text = trim( (string) $change['text'] );
			if ( '' === $text ) {
				return self::invalid( 'text', __( 'A menu item needs a text that names its target.', 'leitvia-studio' ), $target );
			}
			$attrs = self::place( $name, $attrs, self::MENU_ITEMS[ $name ], htmlspecialchars( $text, ENT_NOQUOTES, 'UTF-8' ) );
		}
		if ( isset( $change['url'] ) ) {
			$url = self::url( (string) $change['url'] );
			if ( '' === $url ) {
				return self::invalid( 'url', __( 'The link is not a valid URL.', 'leitvia-studio' ), $target );
			}
			unset( $attrs['id'], $attrs['type'] );
			$attrs = self::place( $name, $attrs, 'url', $url );
			$attrs = self::place( $name, $attrs, 'kind', 'custom' );
		}
		$block['attrs'] = $attrs;
		return $block;
	}

	/**
	 * Block with words of its text replaced (find, with): only text between tags changes, so every link with its target
	 * and inline formatting such as strong and em stay, inside a link too. An empty with deletes the words and closes
	 * the gap, see closed_gap(). find must stand once in the text and in one
	 * run of text. Words across a tag, such as "from <strong>129 €</strong> per", are refused: which formatting the new
	 * words would take is open, and the part inside the tag can change on its own. An empty with may delete words across
	 * tags: links and formatting that lie whole within find go with them, one that find starts or ends inside is
	 * refused. A block outside TEXT_BLOCKS, such as
	 * a classic block (core/freeform, tadv/classic-paragraph) or a table, takes the text of its whole own markup: tags,
	 * attributes and the content of script, style and textarea stay byte for byte, see Pipeline::frame(). Words that
	 * stand in the attributes of its comment as well are refused, since markup and comment would part.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param array<string, mixed> $replace find and with.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function replace_text( array $block, array $replace, array $target, \WP_Error $rebuild ) {
		$name  = (string) $block['blockName'];
		$find  = (string) ( $replace['find'] ?? '' );
		$runs  = array();
		$found = isset( self::TEXT_BLOCKS[ $name ] ) ? self::element( $block, self::TEXT_BLOCKS[ $name ] ) : null;
		if ( $found ) {
			$runs[] = $found;
		} elseif ( ! isset( self::TEXT_BLOCKS[ $name ] ) ) {
			foreach ( (array) $block['innerContent'] as $key => $html ) {
				if ( is_string( $html ) && '' !== trim( $html ) ) {
					$runs[] = array( $key, 0, strlen( $html ) );
				}
			}
		}
		if ( '' === $find ) {
			return self::invalid( 'replace_text', __( 'find names the words to replace; it cannot be empty.', 'leitvia-studio' ), $target );
		}
		if ( ! $runs ) {
			return isset( self::TEXT_BLOCKS[ $name ] ) ? $rebuild : self::invalid( 'replace_text', __( 'This block keeps no text in its markup. Change its attributes instead.', 'leitvia-studio' ), $target, 'leitvia/get-block' );
		}
		$with   = (string) ( $replace['with'] ?? '' );
		$decode = static fn( string $text ): string => html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		// A space in find also finds a protected one (no-break, narrow no-break, figure space), as sites keep them
		// before a currency sign or after "from" and get-block shows them as spaces.
		$words   = preg_split( '/' . self::SPACES . '/u', $find );
		$pattern = '/' . implode( self::SPACES, array_map( static fn( string $word ): string => preg_quote( $word, '/' ), is_array( $words ) ? $words : array( $find ) ) ) . '/u';
		$hits    = array();
		$exact   = $find;
		$split   = array();
		$plain   = '';
		foreach ( $runs as $run => [ $key, $start, $length ] ) {
			$inner         = substr( (string) $block['innerContent'][ $key ], $start, $length );
			$split[ $run ] = (array) preg_split( '/(<[^>]*>)/', $inner, -1, PREG_SPLIT_DELIM_CAPTURE );
			$plain        .= ' ' . $decode( wp_strip_all_tags( $inner ) );
			$raw           = '';
			foreach ( $split[ $run ] as $index => $part ) {
				// Tags, and the content of script, style and textarea, are no text.
				if ( 1 === $index % 2 ) {
					$raw = preg_match( '#^<(/?)(script|style|textarea)\b#i', (string) $part, $tag ) ? ( '' === $tag[1] ? strtolower( $tag[2] ) : '' ) : $raw;
					continue;
				}
				if ( '' === $raw && preg_match_all( $pattern, $decode( (string) $part ), $matches ) ) {
					array_push( $hits, ...array_fill( 0, count( $matches[0] ), array( $run, $index ) ) );
					$exact = $matches[0][0];
				}
			}
		}
		if ( 1 === count( $hits ) && ! isset( self::TEXT_BLOCKS[ $name ] ) && preg_match( $pattern, $decode( (string) wp_json_encode( $block['attrs'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) ) ) {
			return self::invalid( 'replace_text', __( 'find stands in the attributes of the block as well. Change it there with attributes, so that markup and attributes stay alike.', 'leitvia-studio' ), $target, 'leitvia/get-block' );
		}
		if ( 1 === count( $hits ) ) {
			$find                     = $exact;
			[ $run, $index ]          = $hits[0];
			[ $key, $start, $length ] = $runs[ $run ];
			$parts                    = $split[ $run ];
			$part                     = (string) $parts[ $index ];
			$new                      = str_replace( $find, $with, $decode( $part ) );
			// Saved text keeps quotes as they are, text this class wrote has them as entities (as in add_link()); the
			// rest of the run stays byte for byte. Words written with other entities rebuild their run of text.
			$parts[ $index ] = self::esc_text( $new );
			// Words deleted without new ones leave a gap: what stands before and after it in the part.
			$cut = '' === $with && ( isset( self::TEXT_BLOCKS[ $name ] ) || 'core/list' === $name ) ? strpos( $decode( $part ), $find ) : false;
			$gap = false === $cut ? null : array( self::esc_text( substr( $decode( $part ), 0, $cut ) ), self::esc_text( substr( $decode( $part ), $cut + strlen( $find ) ) ) );
			foreach ( array_unique( array( htmlspecialchars( $find, ENT_NOQUOTES, 'UTF-8' ), esc_html( $find ) ) ) as $form ) {
				$at = strpos( $part, $form );
				$in = false === $at ? '' : substr_replace( $part, self::esc_text( $with ), $at, strlen( $form ) );
				if ( '' !== $in && $decode( $in ) === $new ) {
					$parts[ $index ] = $in;
					$gap             = $gap ? array( substr( $part, 0, $at ), substr( $part, $at + strlen( $form ) ) ) : null;
					break;
				}
			}
			$inner                         = $gap ? self::closed_gap( implode( '', array_slice( $parts, 0, $index ) ) . $gap[0], $gap[1] . implode( '', array_slice( $parts, $index + 1 ) ) ) : implode( '', $parts );
			$block['innerContent'][ $key ] = substr_replace( (string) $block['innerContent'][ $key ], $inner, $start, $length );
			// The parser keeps innerHTML beside innerContent; a block without inner blocks has it whole in one piece.
			$block['innerHTML'] = implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) );
			return $block;
		}
		// Deleting words (empty with) may cross tags: links and formatting that lie whole within find go with the words.
		if ( ! $hits && '' === $with ) {
			$spans = array();
			foreach ( $split as $run => $parts ) {
				$text = '';
				$at   = array();
				$raw  = '';
				foreach ( $parts as $index => $part ) {
					if ( 1 === $index % 2 ) {
						$raw = preg_match( '#^<(/?)(script|style|textarea)\b#i', (string) $part, $tag ) ? ( '' === $tag[1] ? strtolower( $tag[2] ) : '' ) : $raw;
						continue;
					}
					// The content of script, style and textarea is no text: a byte no find contains stands for it.
					$piece = '' === $raw ? $decode( (string) $part ) : "\0";
					if ( '' === $raw ) {
						$at[ $index ] = array( strlen( $text ), strlen( $text ) + strlen( $piece ) );
					}
					$text .= $piece;
				}
				preg_match_all( $pattern, $text, $matches, PREG_OFFSET_CAPTURE );
				foreach ( $matches[0] as [ $words, $from ] ) {
					$spans[] = array( $run, $from, $from + strlen( $words ), $at );
				}
			}
			if ( 1 === count( $spans ) && ! isset( self::TEXT_BLOCKS[ $name ] ) && preg_match( $pattern, $decode( (string) wp_json_encode( $block['attrs'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) ) ) {
				return self::invalid( 'replace_text', __( 'find stands in the attributes of the block as well. Change it there with attributes, so that markup and attributes stay alike.', 'leitvia-studio' ), $target, 'leitvia/get-block' );
			}
			if ( 1 === count( $spans ) ) {
				[ $run, $from, $to, $at ] = $spans[0];
				$parts                    = $split[ $run ];
				// Parts of text the words start and end in; an empty part beside a tag counts at both its edges.
				$firsts = array_keys( array_filter( $at, static fn( array $edge ): bool => $edge[0] <= $from && $from <= $edge[1] ) );
				$lasts  = array_reverse( array_keys( array_filter( $at, static fn( array $edge ): bool => $edge[0] <= $to && $to <= $edge[1] ) ) );
				// The widest choice in which every tag between first and last part has its partner there too.
				$first = null;
				$last  = null;
				foreach ( $firsts as $from_part ) {
					foreach ( $lasts as $to_part ) {
						if ( null === $first && $from_part <= $to_part && self::balanced( array_slice( $parts, $from_part + 1, max( 0, $to_part - $from_part - 1 ) ) ) ) {
							[ $first, $last ] = array( $from_part, $to_part );
						}
					}
				}
				if ( null === $first || null === $last ) {
					return self::invalid( 'replace_text', __( 'find starts or ends inside a link or inline formatting such as strong or em. To delete words across them, send find so that each link and formatting it touches lies whole within it, or delete the words inside and outside in edits of their own.', 'leitvia-studio' ), $target, 'leitvia/get-block' );
				}
				[ $key, $start, $length ]      = $runs[ $run ];
				$head                          = implode( '', array_slice( $parts, 0, $first ) ) . substr( (string) $parts[ $first ], 0, self::raw_offset( (string) $parts[ $first ], $from - $at[ $first ][0] ) );
				$tail                          = substr( (string) $parts[ $last ], self::raw_offset( (string) $parts[ $last ], $to - $at[ $last ][0] ) ) . implode( '', array_slice( $parts, $last + 1 ) );
				$inner                         = isset( self::TEXT_BLOCKS[ $name ] ) || 'core/list' === $name ? self::closed_gap( $head, $tail ) : $head . $tail;
				$block['innerContent'][ $key ] = substr_replace( (string) $block['innerContent'][ $key ], $inner, $start, $length );
				$block['innerHTML']            = implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) );
				return $block;
			}
			$hits = $spans;
		}
		if ( $hits ) {
			/* translators: %d: how often the words stand in the text. */
			return self::invalid( 'replace_text', sprintf( __( 'find stands %d times in the text. Send more of the words around it, so that it stands there once.', 'leitvia-studio' ), count( $hits ) ), $target, 'leitvia/get-block' );
		}
		return preg_match( $pattern, $plain )
			? self::invalid( 'replace_text', __( 'find runs across a link or inline formatting such as strong or em. Replace the words before, inside and after it in edits of their own, each within one run of text; links and formatting stay. To delete words across them, send an empty with.', 'leitvia-studio' ), $target, 'leitvia/get-block' )
			: self::invalid( 'replace_text', __( 'The text does not contain find. Send the words exactly as leitvia/get-block shows them, without markup.', 'leitvia-studio' ), $target, 'leitvia/get-block' );
	}

	/**
	 * Whether every tag among parts of markup has its partner among them; void and self-closing tags, comments and
	 * text need none.
	 *
	 * @param array<mixed> $parts Tags and text, as preg_split() gives them.
	 */
	private static function balanced( array $parts ): bool {
		$open = array();
		foreach ( $parts as $part ) {
			if ( ! preg_match( '#^<(/?)([a-z][a-z0-9-]*)\b[^>]*?(/?)>$#i', (string) $part, $tag ) || '/' === $tag[3] || in_array( strtolower( $tag[2] ), array( 'br', 'img', 'wbr', 'hr' ), true ) ) {
				continue;
			}
			if ( '' === $tag[1] ) {
				$open[] = strtolower( $tag[2] );
			} elseif ( strtolower( $tag[2] ) !== array_pop( $open ) ) {
				return false;
			}
		}
		return ! $open;
	}

	/**
	 * Byte offset in text as saved (with entities) of an offset in its decoded text; an entity counts whole.
	 *
	 * @param string $raw     Text as saved.
	 * @param int    $decoded Offset in the decoded text.
	 */
	private static function raw_offset( string $raw, int $decoded ): int {
		$entity = '&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]*);';
		$at     = 0;
		foreach ( (array) preg_split( '/(' . $entity . ')/i', $raw, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) as $token ) {
			if ( $decoded <= 0 ) {
				break;
			}
			$token  = (string) $token;
			$length = strlen( html_entity_decode( $token, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			// Plain text is cut where the offset falls, an entity only before or after it.
			$at      += preg_match( '/^' . $entity . '$/i', $token ) ? strlen( $token ) : min( strlen( $token ), $decoded );
			$decoded -= min( $length, $decoded );
		}
		return $at;
	}

	/**
	 * Text of a block around words that were deleted from it (replace_text with an empty with), joined again: an inline
	 * element the deletion emptied goes, as does a line break it left at the start or the end of the text or beside
	 * another break, and the space it left double or at an edge. In a list that keeps its items in its own markup the
	 * text ends at the li, and an item that was these words only goes with them. Everything else stays byte for byte.
	 *
	 * @param string $head Markup of the text before the gap.
	 * @param string $tail Markup of the text after the gap.
	 */
	private static function closed_gap( string $head, string $tail ): string {
		// In a list without item blocks the text around the gap ends at its li.
		$before = '';
		$after  = '';
		$end    = stripos( $tail, '</li>' );
		if ( false !== $end && preg_match( '#^(.*<li\b[^>]*>)(.*)$#is', $head, $item ) && false === stripos( $item[2], '</li>' ) ) {
			[ , $before, $head ] = $item;
			$after               = substr( $tail, $end );
			$tail                = substr( $tail, 0, $end );
		}
		while ( preg_match( '#<(a|strong|em|b|i|s|u|mark|span|code|kbd|sub|sup|small)\b[^>]*>$#i', $head, $open ) && preg_match( '#^</' . $open[1] . '>#i', $tail, $close ) ) {
			$head = substr( $head, 0, -strlen( $open[0] ) );
			$tail = substr( $tail, strlen( $close[0] ) );
		}
		$edge = '(?:\s|<br\s*/?>)+';
		if ( '' === trim( wp_strip_all_tags( $tail ) ) ) {
			$head = (string) preg_replace( '#' . $edge . '$#i', '', $head );
		} elseif ( '' === trim( wp_strip_all_tags( $head ) ) ) {
			$tail = (string) preg_replace( '#^' . $edge . '#i', '', $tail );
		} elseif ( preg_match( '#(\s|<br\s*/?>)$#i', $head, $last ) ) {
			// One space or one break between the two halves is enough.
			$tail = (string) preg_replace( '<' === $last[1][0] ? '#^\s*(?:<br\s*/?>)?#i' : '#^\s+#', '', $tail );
		}
		// An item that was these words only goes with them, as long as the list keeps another one.
		if ( '' !== $before && '' === $head . $tail && substr_count( strtolower( $before . $after ), '<li' ) > 1 ) {
			$before = substr( $before, 0, (int) strripos( $before, '<li' ) );
			$after  = substr( $after, strlen( '</li>' ) );
		}
		return $before . $head . $tail . $after;
	}

	/**
	 * Checks the cells of a table edit: head and every row of the same length, within the limits. A core/table without
	 * head takes the width of its first row.
	 *
	 * @param array<mixed>         $head   Column headers, empty for a table without a header row.
	 * @param array<mixed>         $rows   Rows.
	 * @param array<string, mixed> $target Target.
	 * @param bool                 $bare   Whether the table may go without head.
	 */
	private static function cells( array $head, array $rows, array $target, bool $bare = false ): ?\WP_Error {
		$width = $bare && ! $head ? count( (array) ( $rows[0] ?? array() ) ) : count( $head );
		if ( $width < 1 || $width > self::TABLE_MAX_COLUMNS || ! $rows || count( $rows ) > self::TABLE_MAX_ROWS ) {
			/* translators: 1: most columns, 2: most rows. */
			return self::invalid( 'table', sprintf( __( 'A table has 1 to %1$d columns in head and 1 to %2$d rows.', 'leitvia-studio' ), self::TABLE_MAX_COLUMNS, self::TABLE_MAX_ROWS ), $target );
		}
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || count( $row ) !== $width || array_filter( $row, static fn( $cell ): bool => ! is_scalar( $cell ) ) ) {
				return self::invalid( 'table', __( 'Every row has as many cells as head, each as text (in a core/table with code, strong, em, br, mark with a text color role or a link with href as inline markup); an empty cell is "".', 'leitvia-studio' ), $target );
			}
		}
		if ( mb_strlen( implode( '', array_merge( array_map( 'strval', array_filter( $head, 'is_scalar' ) ), ...array_map( static fn( array $row ): array => array_map( 'strval', $row ), $rows ) ) ) ) > self::TABLE_MAX_TEXT ) {
			/* translators: %d: most characters of all cells. */
			return self::invalid( 'table', sprintf( __( 'All cells of a table hold at most %d characters together. Split the table in two.', 'leitvia-studio' ), self::TABLE_MAX_TEXT ), $target );
		}
		return null;
	}

	/**
	 * A core/table with new cells: thead with column headers (scope col, left out without head), tbody whose first cell is a row header
	 * (scope row, unless row_headers is false) and an optional tfoot, as text with inline markup (cell()), in the markup core saves. The
	 * figure, the table element with its classes and the caption stay.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param array<string, mixed> $table   head, rows, foot and row_headers.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function table( array $block, array $table, array $target, \WP_Error $rebuild ) {
		$head  = array_values( (array) ( $table['head'] ?? array() ) );
		$rows  = array_values( (array) ( $table['rows'] ?? array() ) );
		$foot  = array_values( (array) ( $table['foot'] ?? array() ) );
		$width = $head ? $head : (array) ( $rows[0] ?? array() );
		$error = self::cells( $head, $rows, $target, true ) ?? ( $foot ? self::cells( $width, $foot, $target ) : null );
		if ( $error ) {
			return $error;
		}
		$html  = (string) ( $block['innerContent'][0] ?? '' );
		$start = preg_match( '#<table\b[^>]*>#', $html, $open, PREG_OFFSET_CAPTURE ) ? (int) $open[0][1] + strlen( $open[0][0] ) : -1;
		$end   = strrpos( $html, '</table>' );
		if ( $start < 0 || false === $end || $end < $start || count( $block['innerContent'] ) > 1 ) {
			return $rebuild;
		}
		$headers = false !== ( $table['row_headers'] ?? true );
		$row     = static function ( array $cells, bool $header ) use ( $headers ): string {
			$out = '<tr>';
			foreach ( array_values( $cells ) as $index => $cell ) {
				$cell = self::cell( (string) $cell );
				$out .= $header ? '<th scope="col">' . $cell . '</th>' : ( 0 === $index && $headers ? '<th scope="row">' . $cell . '</th>' : '<td>' . $cell . '</td>' );
			}
			return $out . '</tr>';
		};
		$body    = ( $head ? '<thead>' . $row( $head, true ) . '</thead>' : '' ) . '<tbody>';
		foreach ( $rows as $cells ) {
			$body .= $row( (array) $cells, false );
		}
		$body .= '</tbody>';
		if ( $foot ) {
			$body .= '<tfoot>';
			foreach ( $foot as $cells ) {
				$body .= $row( (array) $cells, false );
			}
			$body .= '</tfoot>';
		}
		$block['innerContent'][0] = substr_replace( $html, $body, $start, $end - $start );
		return $block;
	}

	/**
	 * Markup of a cell of a core/table: the text escaped, with code, strong, em, br, links with href and mark with a
	 * text color role or status role (class has-<role>-color, such as a status in success or a second line in ink-muted) as inline
	 * markup, as core saves them from the editor. Every other tag stays as visible text, nothing is dropped; a link
	 * takes an address as url() makes it, a mark the ground of the text color format, unclosed tags are closed.
	 *
	 * @param string $cell Text of the cell with inline markup.
	 */
	public static function cell( string $cell ): string {
		$html   = (string) preg_replace( array( '#&lt;(/?)(code|strong|em)&gt;#', '#&lt;br\s*/?&gt;#' ), array( '<$1$2>', '<br>' ), esc_html( $cell ) );
		$colors = array_merge( self::presets( array( 'blockName' => 'core/paragraph' ) )['textColor'] ?? array(), self::STATUS_COLORS );
		$html   = (string) preg_replace_callback(
			'#&lt;mark\b((?:(?!&gt;).)*)&gt;#',
			static function ( array $m ) use ( $colors ): string {
				preg_match_all( '#\bhas-([a-z0-9-]+)-color\b#', $m[1], $found );
				$role = array_values( array_intersect( $found[1], $colors ) )[0] ?? '';
				// A mark without a known color role stays as text, as every other tag.
				return '' === $role ? $m[0] : '<mark style="background-color:rgba(0, 0, 0, 0)" class="has-inline-color has-' . $role . '-color">';
			},
			$html
		);
		$html   = str_replace( '&lt;/mark&gt;', '</mark>', $html );
		$html   = (string) preg_replace_callback(
			'#&lt;a href=(?:&quot;|&\#039;)(.*?)(?:&quot;|&\#039;)&gt;#',
			static function ( array $m ): string {
				$url = esc_url( self::url( wp_specialchars_decode( $m[1], ENT_QUOTES ) ) );
				// An address esc_url() refuses, such as javascript:, leaves the tag as text.
				return '' === $url ? $m[0] : '<a href="' . $url . '">';
			},
			$html
		);
		// force_balance_tags() writes <br />; core saves <br>.
		return str_replace( '<br />', '<br>', force_balance_tags( (string) preg_replace( '#&lt;/a&gt;#', '</a>', $html ) ) );
	}

	/**
	 * A leitvia/comparison-table with new attributes and its markup rebuilt as save.js builds it: caption, column
	 * headers with scope col, the first cell of a row as row header with scope row, every cell with its column name as
	 * label for the card view, the highlighted row and the source line. The figure keeps its own attributes; role and
	 * aria-label follow the caption. A computed column needs the editor.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param array<string, mixed> $attrs   New values of COMPARISON_ATTRIBUTES.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function comparison( array $block, array $attrs, array $target, \WP_Error $rebuild ) {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'leitvia/comparison-table' );
		foreach ( $attrs as $key => $value ) {
			$schema = array_diff_key( (array) ( $type->attributes[ $key ] ?? array() ), array( 'default' => true ) );
			$valid  = null === $value ? true : rest_validate_value_from_schema( $value, $schema, (string) $key );
			if ( is_wp_error( $valid ) ) {
				return self::invalid( 'attributes', $valid->get_error_message(), $target );
			}
		}
		// null puts an attribute back to its default: the markup is built from the default, the comment leaves it out.
		$all = self::merged( (array) $block['attrs'], $attrs ) + array(
			'caption'      => '',
			'columns'      => array( '', '', '' ),
			'rows'         => array( array( '', '', '' ), array( '', '', '' ) ),
			'highlightRow' => -1,
			'source'       => '',
			'sourceDate'   => '',
		);
		if ( ! empty( $all['computed']['label'] ) ) {
			return $rebuild;
		}
		$head  = array_map( 'strval', array_values( (array) $all['columns'] ) );
		$error = self::cells( $head, array_values( (array) $all['rows'] ), $target );
		if ( $error ) {
			return $error;
		}
		$html = (string) ( $block['innerContent'][0] ?? '' );
		$tags = new \WP_HTML_Tag_Processor( $html );
		if ( count( (array) $block['innerContent'] ) > 1 || ! $tags->next_tag( array( 'tag_name' => 'figure' ) ) ) {
			return $rebuild;
		}
		$caption = (string) $all['caption'];
		if ( '' === $caption ) {
			$tags->remove_attribute( 'role' );
			$tags->remove_attribute( 'aria-label' );
		} else {
			$tags->set_attribute( 'role', 'region' );
			$tags->set_attribute( 'aria-label', $caption );
		}
		$figure = (string) preg_replace( '#^(\s*<[^>]*?)\s+(/?>)#', '$1$2', substr( $tags->get_updated_html(), 0, (int) strpos( $tags->get_updated_html(), '>' ) + 1 ), 1 );
		$out    = $figure . '<table>' . ( '' !== $caption ? '<caption>' . esc_html( $caption ) . '</caption>' : '' ) . '<thead><tr>';
		foreach ( $head as $text ) {
			$out .= '<th scope="col">' . esc_html( $text ) . '</th>';
		}
		$out .= '</tr></thead><tbody>';
		foreach ( array_values( (array) $all['rows'] ) as $r => $cells ) {
			$out .= (int) $all['highlightRow'] === $r ? '<tr class="is-highlighted">' : '<tr>';
			foreach ( array_values( (array) $cells ) as $c => $text ) {
				$label = '' !== $head[ $c ] ? ' data-label="' . esc_attr( $head[ $c ] ) . '"' : '';
				$span  = '' !== $head[ $c ] ? '<span class="wp-block-leitvia-comparison-table__label">' . esc_html( $head[ $c ] ) . ': </span>' : '';
				$out  .= 0 === $c ? '<th scope="row"' . $label . '>' : '<td' . $label . '>';
				$out  .= $span . esc_html( (string) $text ) . ( 0 === $c ? '</th>' : '</td>' );
			}
			$out .= '</tr>';
		}
		$out   .= '</tbody></table>';
		$source = (string) $all['source'];
		if ( '' !== $source ) {
			// Without labels of its own the source line takes those of the language of the site, as the pattern does.
			$labels = (array) ( $all['labels'] ?? array() );
			$date   = (string) $all['sourceDate'];
			$out   .= '<figcaption class="wp-block-leitvia-comparison-table__source">' . esc_html( (string) ( $labels['source'] ?? __( 'Source:', 'leitvia-studio' ) ) . ' ' . $source );
			$out   .= preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $date ) ? esc_html( ', ' . (string) ( $labels['asOf'] ?? __( 'as of', 'leitvia-studio' ) ) . ' ' ) . '<time datetime="' . esc_attr( $date ) . '">' . esc_html( $date ) . '</time>' : '';
			$out   .= '</figcaption>';
		}
		$block['innerContent'][0] = $out . '</figure>';
		foreach ( $attrs as $key => $value ) {
			$block['attrs'] = self::place( 'leitvia/comparison-table', (array) $block['attrs'], $key, $value );
		}
		return $block;
	}

	/**
	 * Block with a new caption, as plain text; an empty one removes the figcaption, as the editor saves it.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param string               $caption Caption.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function caption( array $block, string $caption, \WP_Error $rebuild ) {
		$classes = self::CAPTION_BLOCKS[ (string) $block['blockName'] ] ?? '';
		$key     = array_key_last( (array) $block['innerContent'] );
		$html    = $block['innerContent'][ $key ] ?? null;
		$end     = is_string( $html ) ? strrpos( $html, '</figure>' ) : false;
		if ( '' === $classes || false === $end ) {
			return $rebuild;
		}
		$text  = esc_html( trim( $caption ) );
		$tags  = self::processor( (string) $html );
		$range = $tags->next_tag( 'figcaption' ) ? $tags->inner_range() : null;
		if ( $range ) {
			$block['innerContent'][ $key ] = '' !== $text
				? substr_replace( (string) $html, $text, $range[0], $range[1] )
				: substr_replace( (string) $html, '', $range[2], $range[0] + $range[1] + strlen( '</figcaption>' ) - $range[2] );
		} elseif ( '' !== $text ) {
			$block['innerContent'][ $key ] = substr_replace( (string) $html, '<figcaption class="' . $classes . '">' . $text . '</figcaption>', $end, 0 );
		}
		return $block;
	}

	/**
	 * Block with a new HTML anchor, '' or null removes it: the id of the first element of its saved markup, as the
	 * editor saves it, or the attribute anchor of a block without markup, which its render adds. Only blocks with the
	 * support anchor take one; ids the template gives every page are refused. Whether the page has it once is checked
	 * on the whole content (unique_anchors()).
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param mixed                $anchor  New anchor.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function anchor( array $block, $anchor, array $target, \WP_Error $rebuild ) {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( (string) $block['blockName'] );
		if ( ! $type || empty( $type->supports['anchor'] ) ) {
			return self::invalid( 'anchor', __( 'This block takes no HTML anchor. Set it on a block around it, such as the group of the section.', 'leitvia-studio' ), $target, 'leitvia/list-blocks' );
		}
		$anchor = is_string( $anchor ) ? $anchor : '';
		if ( '' !== $anchor && ( ! preg_match( self::ANCHOR, $anchor ) || in_array( $anchor, Content_Checks::PAGE_IDS, true ) ) ) {
			return self::invalid( 'anchor', __( 'An anchor starts with a letter and holds only letters, digits, - and _, such as contact-form; top, main, content, comments and respond belong to the template.', 'leitvia-studio' ), $target );
		}
		unset( $block['attrs']['anchor'] );
		if ( '' === trim( implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) ) ) ) {
			$block['attrs'] += '' !== $anchor ? array( 'anchor' => $anchor ) : array();
			return $block;
		}
		$tags = new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
		if ( ! $tags->next_tag() ) {
			return $rebuild;
		}
		if ( '' === $anchor ) {
			$tags->remove_attribute( 'id' );
		} else {
			$tags->set_attribute( 'id', $anchor );
		}
		// remove_attribute() leaves the space before it (<div class="a" >), which KSES would close up.
		$block['innerContent'][0] = (string) preg_replace( '#^(\s*<[^>]*?)\s+(/?>)#', '$1$2', $tags->get_updated_html(), 1 );
		return $block;
	}

	/**
	 * Timeline entry with a new date, as its save function builds it: a time element with datetime for a valid date,
	 * a span for a free label (an empty date). The label inside stays.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param string               $date    YYYY, YYYY-MM, YYYY-MM-DD or ''.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function timeline_date( array $block, string $date, \WP_Error $rebuild ) {
		$class = 'wp-block-leitvia-timeline-item__date';
		$html  = (string) ( $block['innerContent'][0] ?? '' );
		$tags  = self::processor( $html );
		$range = $tags->next_tag( array( 'class_name' => $class ) ) ? $tags->inner_range() : null;
		$end   = $range ? strpos( $html, '>', $range[0] + $range[1] ) : false;
		if ( false === $end ) {
			return $rebuild;
		}
		$tag  = preg_match( self::TIMELINE_DATE, $date ) ? 'time' : 'span';
		$open = '<' . $tag . ' class="' . $class . '"' . ( 'time' === $tag ? ' datetime="' . esc_attr( $date ) . '"' : '' ) . '>';

		$block['innerContent'][0] = substr_replace( $html, $open . substr( $html, $range[0], $range[1] ) . '</' . $tag . '>', $range[2], $end + 1 - $range[2] );
		return $block;
	}

	/**
	 * Content of a text element with several links where the one whose words are link_text gets another target, or with
	 * url "" loses its link and keeps its words and their formatting; everything else stays byte for byte.
	 *
	 * @param string               $inner  Content of the element.
	 * @param string               $label  Words of the link.
	 * @param string               $url    New target, "" to take the link out.
	 * @param array<string, mixed> $target Target.
	 * @return string|\WP_Error
	 */
	private static function retarget( string $inner, string $label, string $url, array $target ) {
		$tags  = self::processor( $inner );
		$found = array();
		while ( $tags->next_tag( 'a' ) ) {
			$range = $tags->inner_range();
			if ( $range && trim( html_entity_decode( wp_strip_all_tags( substr( $inner, $range[0], $range[1] ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) === trim( $label ) ) {
				$found[] = $range;
			}
		}
		if ( 1 !== count( $found ) ) {
			return self::invalid( 'link_text', __( 'link_text must be the words of exactly one link of the text.', 'leitvia-studio' ), $target, 'leitvia/get-block' );
		}
		[ $start, $length, $open ] = $found[0];
		$close                     = strpos( $inner, '>', $start + $length ) + 1;
		if ( '' === trim( $url ) ) {
			return substr( $inner, 0, $open ) . substr( $inner, $start, $length ) . substr( $inner, $close );
		}
		$url = self::url( $url );
		if ( '' === $url ) {
			return self::invalid( 'url', __( 'The link is not a valid URL.', 'leitvia-studio' ), $target );
		}
		$tag = new \WP_HTML_Tag_Processor( substr( $inner, $open, $start - $open ) );
		$tag->next_tag();
		$tag->set_attribute( 'href', $url );
		return substr( $inner, 0, $open ) . $tag->get_updated_html() . substr( $inner, $start );
	}

	/**
	 * New content of a text element: the escaped text, with its one link around the linked part, or around the whole text
	 * when the old one was linked as a whole (mailto: and tel: only with url); the opening tag of the link stays as it
	 * was, only href changes with url; url "" without link_text removes the link. Plain text may replace a sample link
	 * without an address or to "#".
	 *
	 * @param string               $inner   Old content of the element.
	 * @param array<string, mixed> $change  text, link_text and url.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return string|\WP_Error
	 */
	private static function inner( string $inner, array $change, array $target, \WP_Error $rebuild ) {
		// A line break is the one piece of markup a text keeps: <br> and a new line in, br out, as the editor saves Shift+Enter.
		$plain = static fn( string $html ): string => html_entity_decode( wp_strip_all_tags( (string) preg_replace( '#<br\s*/?>#i', "\n", $html ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$esc   = static fn( string $text ): string => str_replace( "\n", '<br>', self::esc_text( $text ) );
		$tags  = self::processor( $inner );
		$links = 0;
		$open  = '';
		$old   = '';
		while ( $tags->next_tag( 'a' ) ) {
			$range = 1 === ++$links ? $tags->inner_range() : null;
			if ( $range ) {
				$open = substr( $inner, $range[2], $range[0] - $range[2] );
				$old  = $plain( substr( $inner, $range[0], $range[1] ) );
			}
		}
		$text = isset( $change['text'] ) ? (string) preg_replace( array( '#\r\n?#', '#[ \t]*<br\s*/?>[ \t]*#i' ), "\n", (string) $change['text'] ) : $plain( $inner );
		// url "" without link_text takes the one link out and keeps its words as plain text, such as the head of a mega
		// menu column that names a topic without a page of its own.
		if ( $links < 2 && isset( $change['url'] ) && '' === trim( (string) $change['url'] ) && ! isset( $change['link_text'] ) ) {
			return $esc( $text );
		}
		if ( 0 === $links ) {
			if ( ! isset( $change['url'] ) ) {
				return $esc( $text );
			}
			if ( ! isset( $change['link_text'] ) ) {
				return $rebuild;
			}
			// Text with a link it did not have yet: link_text names the linked part, as add_link does for a passage.
			$label = (string) $change['link_text'];
			$at    = strpos( $text, $label );
			$url   = self::url( (string) $change['url'] );
			if ( false === $at ) {
				return self::invalid( 'link_text', __( 'link_text is the part of text that becomes the link; text does not contain it.', 'leitvia-studio' ), $target );
			}
			if ( '' === $url ) {
				return self::invalid( 'url', __( 'The link is not a valid URL.', 'leitvia-studio' ), $target );
			}
			return $esc( substr( $text, 0, $at ) ) . '<a href="' . esc_url( $url ) . '">' . $esc( $label ) . '</a>' . $esc( substr( $text, $at + strlen( $label ) ) );
		}
		// url "" with link_text takes that link out also when it is the only one, its words and formatting stay.
		$unlink = 1 === $links && isset( $change['url'] ) && '' === trim( (string) $change['url'] );
		if ( ( $links > 1 || $unlink ) && ! isset( $change['text'] ) && isset( $change['link_text'], $change['url'] ) ) {
			return self::retarget( $inner, (string) $change['link_text'], (string) $change['url'], $target );
		}
		if ( $links > 1 ) {
			return Rejection::make( 'leitvia_static_markup', __( 'The text holds more than one link, so text cannot keep them. Change words in it with replace_text (find and with), which keeps links and inline formatting, or set a new link on a passage with add_link.', 'leitvia-studio' ), 422, 'static_markup', $target, 'leitvia/get-block' );
		}
		if ( '' === $open ) {
			return $rebuild;
		}
		$href = new \WP_HTML_Tag_Processor( $open );
		$href->next_tag();
		$address = trim( (string) $href->get_attribute( 'href' ) );
		$sample  = ! isset( $change['link_text'] ) && ! isset( $change['url'] ) && in_array( $address, array( '', '#' ), true );
		// A link around the whole old text stays around the whole new one. A new mail address or phone number in the text
		// needs the new target too, so such a link asks for url.
		$whole = ! $sample && ( isset( $change['url'] ) || ! preg_match( '/^(mailto|tel):/i', $address ) ) && '' !== trim( $old ) && trim( $old ) === trim( $plain( $inner ) );
		$label = (string) ( $change['link_text'] ?? ( $whole ? trim( $text ) : $old ) );
		$at    = '' !== $label ? strpos( $text, $label ) : false;
		// A sample link without an address (or to "#") leads nowhere; plain text may replace it.
		if ( false === $at && $sample ) {
			return $esc( $text );
		}
		if ( false === $at ) {
			$link = array(
				'link_text' => $old,
				'url'       => (string) $href->get_attribute( 'href' ),
			);
			return self::invalid( 'link_text', __( 'The text has a link that the new text would drop. Send link_text, the part of the text that stays linked, and url for where it points.', 'leitvia-studio' ), $target, '', $link );
		}
		if ( isset( $change['url'] ) ) {
			$url = self::url( (string) $change['url'] );
			if ( '' === $url ) {
				return self::invalid( 'url', __( 'The link is not a valid URL.', 'leitvia-studio' ), $target );
			}
			$tag = new \WP_HTML_Tag_Processor( $open );
			$tag->next_tag();
			$tag->set_attribute( 'href', $url );
			$open = $tag->get_updated_html();
		}
		return $esc( substr( $text, 0, $at ) ) . $open . $esc( $label ) . '</a>' . $esc( substr( $text, $at + strlen( $label ) ) );
	}

	/**
	 * Names of the icons core/icon renders: those of the icon registry of WordPress outside a collection that is not
	 * public (core-admin), which the block leaves empty on the page. Sorted; null before WordPress 7.0, which has no
	 * registry.
	 *
	 * @return list<string>|null
	 */
	public static function core_icons(): ?array {
		if ( ! class_exists( 'WP_Icons_Registry' ) ) {
			return null;
		}
		$names = array_values( array_filter( array_map( 'strval', array_column( \WP_Icons_Registry::get_instance()->get_registered_icons(), 'name' ) ), array( self::class, 'renders_icon' ) ) );
		sort( $names );
		return $names;
	}

	/**
	 * Whether core/icon renders this icon: it is registered, and its collection is public as the render of the block
	 * asks (WordPress 7.2; before, every registered icon counts).
	 *
	 * @param string $icon Icon name such as core/home.
	 */
	public static function renders_icon( string $icon ): bool {
		if ( ! class_exists( 'WP_Icons_Registry' ) || ! \WP_Icons_Registry::get_instance()->is_registered( $icon ) ) {
			return false;
		}
		$collection = class_exists( 'WP_Icon_Collections_Registry' ) ? \WP_Icon_Collections_Registry::get_instance()->get_registered( (string) strstr( $icon, '/', true ) ) : null;
		return ! is_array( $collection ) || ! isset( $collection['public'] ) || $collection['public'];
	}

	/**
	 * Rejection for an icon of core/icon that the block would not render (not registered, or of a collection that is not
	 * public), null for any other block, a known icon or a WordPress without icon registry.
	 *
	 * @param string               $name   Block name.
	 * @param array<string, mixed> $attrs  New attribute values.
	 * @param array<string, mixed> $target Target.
	 */
	private static function unknown_icon( string $name, array $attrs, array $target ): ?\WP_Error {
		if ( 'core/icon' !== $name || ! is_string( $attrs['icon'] ?? null ) || ! class_exists( 'WP_Icons_Registry' ) || self::renders_icon( $attrs['icon'] ) ) {
			return null;
		}
		$names = (array) self::core_icons();
		/* translators: %s: names of the icons core/icon renders, comma separated. */
		return self::invalid( 'attributes', sprintf( __( 'core/icon renders only icons of the icon registry of WordPress in a public collection; this name is not one of them (icons of core-admin stay empty on the page). Icons it renders: %s.', 'leitvia-studio' ), implode( ', ', $names ) ), $target, 'leitvia/list-blocks' );
	}

	/**
	 * Block with new attributes. Allowed are attributes of the block catalog that live in the block comment, on blocks
	 * that render on the server or save no markup of their own or marked comment in the catalog, the CORE_ATTRIBUTES whose markup is rebuilt here, text
	 * attributes whose element the block has (sourced()), and leitviaAnimation and leitviaMotion on every block that has them, static markup included: the server adds their
	 * classes on render, the saved markup stays (animation()). className takes a registered block style on every block
	 * that has one, core blocks and blocks of Studio and add-ons with styles in their block.json (style()), a heading, paragraph or light group a preset of presets(). Anything else would leave the saved markup behind.
	 *
	 * @param array<string, mixed> $block  Parsed block.
	 * @param array<string, mixed> $attrs  New attribute values.
	 * @param array<string, mixed> $target Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function attributes( array $block, array $attrs, array $target, \WP_Error $rebuild ) {
		$name = (string) $block['blockName'];
		// null removes an attribute. One the block neither has nor registers is gone already, so its null changes
		// nothing instead of failing the call; any other value of an unknown attribute is still refused below.
		$known = (array) ( \WP_Block_Type_Registry::get_instance()->get_registered( $name )->attributes ?? array() );
		$attrs = array_filter( $attrs, static fn( $value, $key ): bool => null !== $value || array_key_exists( $key, (array) $block['attrs'] ) || isset( $known[ $key ] ) || ( 'textAlign' === $key && isset( $block['attrs']['style']['typography']['textAlign'] ) ), ARRAY_FILTER_USE_BOTH );
		if ( ! $attrs ) {
			return $block;
		}
		if ( array_key_exists( 'className', $attrs ) && ! in_array( $name, self::MEDIA_BLOCKS, true ) && ( self::styles( $name ) || isset( self::CONTRACT_CLASSES[ $name ] ) ) ) {
			$block = self::style( $block, $attrs['className'], $target, $rebuild );
			$attrs = array_diff_key( $attrs, array( 'className' => true ) );
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		// The effect on scroll lives in the block comment only, so it goes with any other change of the same call.
		$motion = array_intersect_key( $attrs, array_flip( array( 'leitviaAnimation', 'leitviaMotion', 'leitviaHover' ) ) );
		if ( $motion ) {
			$block = self::animation( $block, $motion, $target );
			$attrs = array_diff_key( $attrs, $motion );
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		$unknown = self::unknown_icon( $name, $attrs, $target );
		if ( $unknown ) {
			return $unknown;
		}
		// Shown only to visitors logged in or not: an attribute of the block comment alone, see Visibility.
		if ( array_key_exists( \LeitviaStudio\Visibility::ATTRIBUTE, $attrs ) ) {
			$state = $attrs[ \LeitviaStudio\Visibility::ATTRIBUTE ];
			if ( ! isset( $known[ \LeitviaStudio\Visibility::ATTRIBUTE ] ) || ( null !== $state && ! in_array( $state, \LeitviaStudio\Visibility::STATES, true ) ) ) {
				return self::invalid( 'attributes', __( 'leitviaVisibility is logged-in or logged-out (null for everyone), on a button, a row of buttons, a group, a paragraph or a menu link.', 'leitvia-studio' ), $target, 'leitvia/list-blocks' );
			}
			$block['attrs'] = array_diff_key( (array) $block['attrs'], array( \LeitviaStudio\Visibility::ATTRIBUTE => true ) ) + ( null === $state ? array() : array( \LeitviaStudio\Visibility::ATTRIBUTE => $state ) );
			$attrs          = array_diff_key( $attrs, array( \LeitviaStudio\Visibility::ATTRIBUTE => true ) );
			if ( ! $attrs ) {
				return $block;
			}
		}
		// The language of a section in another language than the page, an attribute of the block comment alone, see
		// Content_Language::section().
		$lang = \LeitviaStudio\Seo\Content_Language::ATTRIBUTE;
		if ( array_key_exists( $lang, $attrs ) ) {
			$tag = $attrs[ $lang ];
			if ( ! isset( $known[ $lang ] ) || ( null !== $tag && ! ( is_string( $tag ) && preg_match( '/' . \LeitviaStudio\Seo\Content_Language::PATTERN . '/', $tag ) ) ) ) {
				return self::invalid( 'attributes', __( 'leitviaLang is the language of a group as a BCP 47 tag, such as de or en-GB (null for the language of the page), on a group only.', 'leitvia-studio' ), $target, 'leitvia/list-blocks' );
			}
			$block['attrs'] = array_diff_key( (array) $block['attrs'], array( $lang => true ) ) + ( null === $tag ? array() : array( $lang => $tag ) );
			$attrs          = array_diff_key( $attrs, array( $lang => true ) );
			if ( ! $attrs ) {
				return $block;
			}
		}
		if ( in_array( $name, self::MEDIA_BLOCKS, true ) ) {
			$layout = in_array( $name, self::PLAYER_BLOCKS, true ) ? array_intersect_key( $attrs, self::media_schema( $name ) ) : $attrs;
			$block  = $layout ? self::media( $block, $layout, $target, $rebuild ) : $block;
			$attrs  = array_diff_key( $attrs, $layout );
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		// Every other block with supports.align takes align with the values it supports, see align().
		if ( array_key_exists( 'align', $attrs ) && self::aligns( $name ) ) {
			$block = self::align( $block, $attrs['align'], $target, $rebuild );
			$attrs = array_diff_key( $attrs, array( 'align' => true ) );
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		// The alignment of a heading or paragraph, see text_align().
		if ( array_key_exists( 'textAlign', $attrs ) && in_array( $name, array( 'core/heading', 'core/paragraph' ), true ) ) {
			$block = self::text_align( $block, $attrs['textAlign'], $target, $rebuild );
			$attrs = array_diff_key( $attrs, array( 'textAlign' => true ) );
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		// Fixed colors of a button (style.color, from older content) give way to the colors of the theme or a pair of
		// roles, see button_colors().
		$colors = array_intersect_key( $attrs, array_flip( array( 'style', 'backgroundColor', 'textColor' ) ) );
		if ( 'core/button' === $name && $colors ) {
			$block = self::button_colors( $block, $colors, $target, $rebuild );
			$attrs = array_diff_key( $attrs, $colors );
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		// The ground of the open menu (template part navigation-overlay) is a pair of roles, see overlay_colors().
		$colors = array_intersect_key( $attrs, array_flip( array( 'backgroundColor', 'textColor' ) ) );
		if ( 'core/group' === $name && $colors && self::in_overlay( $target ) ) {
			$block = self::overlay_colors( $block, $colors, $target, $rebuild );
			$attrs = array_diff_key( $attrs, $colors );
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		// style null takes the fixed styles of a block away, so it follows the theme again, see without_style(). A button
		// keeps its own rule for its colors (button_colors()).
		if ( array_key_exists( 'style', $attrs ) && null === $attrs['style'] ) {
			$block = self::without_style( $block, $rebuild );
			$attrs = array_diff_key( $attrs, array( 'style' => true ) );
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		// The weight of a paragraph or heading as patterns set it (style.typography.fontWeight), see font_weight().
		$style = $attrs['style'] ?? null;
		if ( is_array( $style ) && in_array( $name, array( 'core/paragraph', 'core/heading' ), true ) && array( 'typography' ) === array_keys( $style ) && is_array( $style['typography'] ) && array( 'fontWeight' ) === array_keys( $style['typography'] ) ) {
			$block = self::font_weight( $block, $style['typography']['fontWeight'], $target, $rebuild );
			$attrs = array_diff_key( $attrs, array( 'style' => true ) );
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		// The space above and below a block that renders on the server, see margin().
		if ( is_array( $style ) && self::takes_margin( $block ) ) {
			$block = self::margin( $block, $style, $target );
			$attrs = array_diff_key( $attrs, array( 'style' => true ) );
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		// Presets of a support with a class on the element of the block, see preset().
		foreach ( array_intersect_key( self::presets( $block, self::in_header( $target ) ), $attrs ) as $key => $allowed ) {
			$block = self::preset( $block, $key, $attrs[ $key ], $allowed, $target, $rebuild );
			$attrs = array_diff_key( $attrs, array( $key => true ) );
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		// taxQuery null removes the filter, as {} does.
		if ( 'core/query' === $name && is_array( $attrs['query'] ?? null ) && array_key_exists( 'taxQuery', $attrs['query'] ) && null === $attrs['query']['taxQuery'] ) {
			$attrs['query']['taxQuery'] = array();
		}
		// A query sent whole, as get-block shows it, changes only the keys that differ from the saved ones; the others,
		// such as author or exclude of the pattern, stay as they are and need no schema of their own.
		if ( 'core/query' === $name && is_array( $attrs['query'] ?? null ) ) {
			$saved          = (array) ( $block['attrs']['query'] ?? array() );
			$attrs['query'] = array_filter( $attrs['query'], static fn( $value, $key ): bool => ! array_key_exists( $key, $saved ) || $saved[ $key ] !== $value, ARRAY_FILTER_USE_BOTH );
		}
		$core  = self::core_attributes( $name );
		$entry = $core ? array( 'attributes' => array( 'properties' => $core ) ) : array_column( \LeitviaStudio\Blocks\Catalog::get(), null, 'name' )[ $name ] ?? null;
		// The catalog lists backgroundColor of core/group for reading: one the presets above left over stands on a dark
		// group and is refused with the attributes it takes.
		if ( ! $entry || ( 'core/group' === $name && array_key_exists( 'backgroundColor', $attrs ) ) ) {
			// Outside the catalog a block takes only what the steps above handle: its presets and align.
			$own = array_diff_key( (array) ( $entry['attributes']['properties'] ?? array() ), array( 'backgroundColor' => true ) );
			return self::invalid( 'attributes', self::no_attribute( $name, array_keys( array_diff_key( $attrs, $own ) ), array_keys( $own + self::accepts( $block, self::in_header( $target ) ) ) ), $target, 'leitvia/list-blocks' );
		}
		$own     = array_filter( (array) $entry['attributes']['properties'], 'is_array' );
		$unknown = array_diff_key( $attrs, $own );
		if ( $unknown ) {
			return self::invalid( 'attributes', self::no_attribute( $name, array_keys( $unknown ), array_keys( $own + self::accepts( $block, self::in_header( $target ) ) ) ), $target, 'leitvia/list-blocks' );
		}
		$texts    = array();
		$wrong    = array();
		$position = self::POSITION_ATTRIBUTES[ $name ] ?? array();
		foreach ( $attrs as $key => $value ) {
			$schema = $own[ $key ];
			if ( null === $value ) {
				// null puts an attribute back to its default: one of the block comment leaves it (merged(), as the
				// editor saves a default), one whose markup is rebuilt takes the default of its block type, a text
				// without one the empty text.
				$default = $known[ $key ]['default'] ?? null;
				if ( ( ! $core && ! isset( $schema['source'] ) && ! isset( $position[ $key ] ) ) || ( $core && null === $default ) ) {
					continue;
				}
				$value         = $default ?? ( isset( $schema['source'] ) ? '' : null );
				$attrs[ $key ] = $value;
				if ( null !== $default && ! isset( $schema['source'] ) ) {
					continue;
				}
			}
			if ( isset( $schema['source'] ) ) {
				$date = 'leitvia/timeline-item' === $name && 'date' === $key;
				if ( ( ! $date && ! in_array( $schema['source'], array( 'text', 'rich-text', 'html', 'attribute' ), true ) ) || ! is_string( $value ) ) {
					return $rebuild;
				}
				if ( $date && '' !== $value && ! preg_match( self::TIMELINE_DATE, $value ) ) {
					return self::invalid( 'attributes', __( 'The date of a timeline entry is YYYY, YYYY-MM or YYYY-MM-DD, or empty for an entry with a free label.', 'leitvia-studio' ), $target );
				}
				$texts[ $key ] = $value;
				continue;
			}
			$valid = rest_validate_value_from_schema( $value, array_diff_key( $schema, array( 'default' => true ) ), (string) $key );
			if ( is_wp_error( $valid ) ) {
				$hint    = 'core/query' === $name && 'query' === $key ? ' ' . __( 'Send only the keys of query that change, such as {"query": {"perPage": 20}}; the others stay as saved. Keys with their saved value may stay in.', 'leitvia-studio' ) : '';
				$wrong[] = self::schema_message( $value, $schema, (string) $key, $valid ) . $hint;
			}
		}
		// Every wrong value of the call at once, so the next one can be right.
		if ( $wrong ) {
			return self::invalid( 'attributes', implode( ' ', $wrong ), $target, 'leitvia/list-blocks' );
		}
		if ( 'core/navigation-link' === $name && is_string( $attrs['leitviaIcon'] ?? null ) && ! isset( \LeitviaStudio\Blocks\Icon::icons()[ $attrs['leitviaIcon'] ] ) ) {
			return self::invalid( 'attributes', __( 'leitviaIcon is not in the icon set. Use a name from the icon set (attribute icon of leitvia/icon in leitvia/list-blocks), such as book-open, or null for no icon.', 'leitvia-studio' ), $target, 'leitvia/list-blocks' );
		}
		if ( $core && array_key_exists( 'verticalAlignment', $attrs ) ) {
			$block = self::vertical( $block, $attrs['verticalAlignment'], $rebuild );
			$attrs = array_diff_key( $attrs, array( 'verticalAlignment' => true ) );
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		if ( $core ) {
			return match ( true ) {
				isset( $attrs['level'] ) && 'core/post-title' !== $name => self::level( $block, (int) $attrs['level'], $rebuild ),
				array_key_exists( 'ordered', $attrs ) => self::ordered( $block, (bool) $attrs['ordered'], $rebuild ),
				isset( $attrs['tracks'] ) => self::tracks( $block, array_values( (array) $attrs['tracks'] ), $target, $rebuild ),
				'core/query' === $name    => self::query( $block, $attrs ),
				'core/site-logo' === $name => null === $attrs['width'] ? array( 'attrs' => self::merged( (array) $block['attrs'], $attrs ) ) + $block : self::logo_width( $block, (int) $attrs['width'] ),
				'core/navigation' === $name => self::navigation( $block, $attrs, $target ),
				'core/column' === $name    => self::column_width( $block, $attrs['width'] ?? null, $rebuild ),
				// Dynamic, no markup of its own: the comment takes the text or the image settings, null gives back the
				// default of core.
				in_array( $name, array( 'core/post-title', 'core/read-more', 'core/post-featured-image', 'core/social-link', 'core/navigation-link', 'core/search', 'core/icon' ), true ) => array( 'attrs' => self::merged( (array) $block['attrs'], $attrs ) ) + $block,
				default                   => $block,
			};
		}
		if ( 'leitvia/map' === $name ) {
			return self::map_block( $block, $attrs, $target, $rebuild );
		}
		if ( 'leitvia/pricing-plan' === $name && array_key_exists( 'recommended', $attrs ) ) {
			$block = self::recommended( $block, (bool) $attrs['recommended'], isset( $texts['badge'] ) ? (string) $texts['badge'] : '', $target, $rebuild );
			$texts = array_diff_key( $texts, array( 'badge' => true ) );
			$attrs = array_diff_key(
				$attrs,
				array(
					'recommended' => true,
					'badge'       => true,
				)
			);
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		if ( $texts ) {
			$block = self::sourced( $block, $texts, $rebuild );
			$attrs = array_diff_key( $attrs, $texts );
			if ( is_wp_error( $block ) || ! $attrs ) {
				return $block;
			}
		}
		if ( $position && ! array_diff_key( $attrs, $position ) ) {
			return self::position( $block, $attrs, $position, $target, $rebuild );
		}
		// The layout of a group lives in its comment (core adds the layout classes on render), where the editor saves it.
		if ( 'core/group' === $name && array( 'layout' ) === array_keys( $attrs ) ) {
			$block['attrs'] = self::place( $name, (array) $block['attrs'], 'layout', $attrs['layout'] );
			return $block;
		}
		// The gap of a group lives in its comment too (the layout support renders it); the other fixed styles stay.
		if ( 'core/group' === $name && array( 'style' ) === array_keys( $attrs ) ) {
			$style                        = (array) ( $block['attrs']['style'] ?? array() );
			$style['spacing']             = (array) ( $style['spacing'] ?? array() );
			$style['spacing']['blockGap'] = $attrs['style']['spacing']['blockGap'];
			$style['spacing']             = array_filter( $style['spacing'], static fn( $value ): bool => null !== $value );
			$style                        = array_filter( $style, static fn( $value ): bool => array() !== $value );
			$block['attrs']               = self::place( $name, (array) $block['attrs'], 'style', $style ? $style : null );
			return $block;
		}
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$own  = implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) );
		// An attribute the catalog marks with comment (catalog.json of an add-on) leaves the saved markup alone.
		$comment = array_filter( (array) $entry['attributes']['properties'], static fn( $schema ): bool => is_array( $schema ) && ! empty( $schema['comment'] ) ) + array_flip( self::COMMENT_ATTRIBUTES[ $name ] ?? array() );
		if ( ! $type || ( ! $type->is_dynamic() && '' !== trim( $own ) && array_diff_key( $attrs, $comment ) ) ) {
			return $rebuild;
		}
		$block['attrs'] = self::merged( (array) $block['attrs'], $attrs );
		return $block;
	}

	/**
	 * Pricing plan with recommended on or off, built as its save function builds it: the class is-recommended on the
	 * article and the badge right after the name, which only a recommended plan has. Turning it on takes the words of
	 * the badge from badge of the same call (needed when the plan has no badge yet, so the plan is never marked by color
	 * alone); turning it off removes the badge.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param bool                 $on      Whether the plan is recommended.
	 * @param string               $badge   Words of the badge, '' to keep the ones it has.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function recommended( array $block, bool $on, string $badge, array $target, \WP_Error $rebuild ) {
		$prefix = 'wp-block-leitvia-pricing-plan';
		$tags   = self::processor( (string) ( $block['innerContent'][0] ?? '' ) );
		if ( ! $tags->next_tag( array( 'class_name' => $prefix ) ) ) {
			return $rebuild;
		}
		if ( $on ) {
			$tags->add_class( 'is-recommended' );
		} else {
			$tags->remove_class( 'is-recommended' );
		}
		$html  = $tags->get_updated_html();
		$tags  = self::processor( $html );
		$found = $tags->next_tag( array( 'class_name' => $prefix . '__badge' ) ) ? $tags->inner_range() : null;
		$words = trim( $badge );
		if ( $on && ! $found ) {
			$tags = self::processor( $html );
			$name = $tags->next_tag( array( 'class_name' => $prefix . '__name' ) ) ? $tags->inner_range() : null;
			if ( '' === $words ) {
				return self::invalid( 'attributes', __( 'A recommended plan says so in words: send badge with the text of its badge, such as Recommended, together with recommended.', 'leitvia-studio' ), $target );
			}
			if ( ! $name ) {
				return $rebuild;
			}
			$at   = (int) strpos( $html, '>', $name[0] + $name[1] ) + 1;
			$html = substr_replace( $html, '<p class="' . $prefix . '__badge">' . esc_html( $words ) . '</p>', $at, 0 );
		} elseif ( $on && '' !== $words ) {
			$html = substr_replace( $html, esc_html( $words ), $found[0], $found[1] );
		} elseif ( ! $on && $found ) {
			$end  = (int) strpos( $html, '>', $found[0] + $found[1] ) + 1;
			$html = substr_replace( $html, '', $found[2], $end - $found[2] );
		}
		$block['innerContent'][0] = $html;
		$block['attrs']           = self::merged( (array) $block['attrs'], array( 'recommended' => $on ? true : null ) );
		return $block;
	}

	/**
	 * Paragraph or heading with a font weight of its own, as patterns set it: style.typography.fontWeight in the comment
	 * and font-weight in the inline style of its element, 100 to 900, normal or bold; null takes it out again.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param mixed                $weight  New weight, null for none.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function font_weight( array $block, $weight, array $target, \WP_Error $rebuild ) {
		$weight = null === $weight ? null : (string) $weight;
		if ( null !== $weight && ! preg_match( '/^(?:[1-9]00|normal|bold)$/', $weight ) ) {
			return self::invalid( 'attributes', __( 'fontWeight is 100 to 900 in steps of 100, normal or bold.', 'leitvia-studio' ), $target );
		}
		$content = (array) $block['innerContent'];
		$tags    = new \WP_HTML_Tag_Processor( is_string( $content[0] ?? null ) ? $content[0] : '' );
		if ( ! $tags->next_tag() ) {
			return $rebuild;
		}
		$rules = array_filter( array_map( 'trim', explode( ';', (string) $tags->get_attribute( 'style' ) ) ), static fn( string $rule ): bool => '' !== $rule && ! preg_match( '/^font-weight\s*:/i', $rule ) );
		if ( null !== $weight ) {
			$rules[] = 'font-weight:' . $weight;
		}
		if ( $rules ) {
			$tags->set_attribute( 'style', implode( ';', $rules ) );
		} else {
			$tags->remove_attribute( 'style' );
		}
		$content[0]            = self::closed_up( $tags->get_updated_html() );
		$block['innerContent'] = $content;
		$block['innerHTML']    = implode( '', array_filter( $content, 'is_string' ) );
		$attrs                 = (array) $block['attrs'];
		if ( null === $weight ) {
			unset( $attrs['style']['typography']['fontWeight'] );
			$attrs['style'] = array_filter( (array) ( $attrs['style'] ?? array() ) );
			if ( ! $attrs['style'] ) {
				unset( $attrs['style'] );
			}
		} else {
			$attrs['style']['typography']['fontWeight'] = $weight;
		}
		$block['attrs'] = $attrs;
		return $block;
	}

	/**
	 * Attributes of a block comment with new values; null leaves an attribute out, so the block takes its default.
	 *
	 * @param array<string, mixed> $old   Attributes of the comment.
	 * @param array<string, mixed> $attrs New values, null for none.
	 * @return array<string, mixed>
	 */
	private static function merged( array $old, array $attrs ): array {
		return array_diff_key( $attrs + $old, array_filter( $attrs, 'is_null' ) );
	}

	/**
	 * Map with new attributes: the comment takes them, and the saved list of places is built again as save.js builds
	 * it (\LeitviaStudio\Blocks\Map::places()); the wrapper keeps its attributes, only its height class follows.
	 * Every marker needs a title and lat and lng on the earth; heading "" removes the heading.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param array<string, mixed> $attrs   New attributes, checked against the catalog.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function map_block( array $block, array $attrs, array $target, \WP_Error $rebuild ) {
		foreach ( (array) ( $attrs['markers'] ?? array() ) as $marker ) {
			$marker = (array) $marker;
			if ( '' === trim( (string) ( $marker['title'] ?? '' ) ) || ! is_numeric( $marker['lat'] ?? null ) || ! is_numeric( $marker['lng'] ?? null ) || abs( (float) $marker['lat'] ) > 90 || abs( (float) $marker['lng'] ) > 180 ) {
				return self::invalid( 'attributes', __( 'Each marker of a map needs a title, lat from -90 to 90 and lng from -180 to 180; address is the line below the title.', 'leitvia-studio' ), $target );
			}
		}
		if ( ( isset( $attrs['zoom'] ) && ( $attrs['zoom'] < 1 || $attrs['zoom'] > 19 ) ) || ( isset( $attrs['lat'] ) && abs( (float) $attrs['lat'] ) > 90 ) || ( isset( $attrs['lng'] ) && abs( (float) $attrs['lng'] ) > 180 ) ) {
			return self::invalid( 'attributes', __( 'A map takes zoom from 1 to 19, lat from -90 to 90 and lng from -180 to 180.', 'leitvia-studio' ), $target );
		}
		$html = (string) ( $block['innerContent'][0] ?? '' );
		$tags = self::processor( $html );
		if ( 1 !== count( (array) $block['innerContent'] ) || ! $tags->next_tag( array( 'class_name' => 'wp-block-leitvia-map' ) ) ) {
			return $rebuild;
		}
		$range = $tags->inner_range();
		if ( ! $range ) {
			return $rebuild;
		}
		$heading = self::element( $block, array( 'class_name' => 'wp-block-leitvia-map__heading' ) );
		$heading = array_key_exists( 'heading', $attrs ) ? esc_html( (string) $attrs['heading'] ) : ( $heading ? substr( $html, $heading[1], $heading[2] ) : '' );
		$saved   = self::merged( (array) $block['attrs'], array_diff_key( $attrs, array( 'heading' => true ) ) );
		$inner   = \LeitviaStudio\Blocks\Map::places( $heading, $saved );
		$html    = substr_replace( $html, $inner, $range[0], $range[1] );
		$tags    = new \WP_HTML_Tag_Processor( $html );
		$tags->next_tag();
		foreach ( array( 'small', 'medium', 'large' ) as $height ) {
			$tags->remove_class( 'is-height-' . $height );
		}
		$tags->add_class( 'is-height-' . ( $saved['height'] ?? 'medium' ) );

		$block['attrs']        = $saved;
		$block['innerContent'] = array( $tags->get_updated_html() );
		return $block;
	}

	/**
	 * Names of the block styles of a block: registered with register_block_style() or as a style variation of the
	 * theme, and those of its block.json.
	 *
	 * @param string $name Block name.
	 * @return list<string>
	 */
	private static function styles( string $name ): array {
		$type  = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$names = array_keys( \WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( $name ) );
		foreach ( $type ? (array) $type->styles : array() as $style ) {
			$names[] = is_array( $style ) ? ( $style['name'] ?? '' ) : '';
		}
		return array_values( array_filter( array_map( 'strval', $names ) ) );
	}

	/**
	 * Navigation with new settings of CORE_ATTRIBUTES in its block comment, each where the editor saves it; the
	 * default of an attribute (or null) leaves it out. A color takes an extra surface only when the token set has it.
	 *
	 * @param array<string, mixed> $block  Parsed navigation block.
	 * @param array<string, mixed> $attrs  New values, checked against CORE_ATTRIBUTES.
	 * @param array<string, mixed> $target Target.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function navigation( array $block, array $attrs, array $target ) {
		$known = (array) ( \WP_Block_Type_Registry::get_instance()->get_registered( 'core/navigation' )->attributes ?? array() );
		// With a template part as its open menu (attribute overlay) core leaves the overlay colors out: the part paints
		// its own ground, so a color here would change nothing.
		if ( ! empty( $block['attrs']['overlay'] ) && array_filter( array_intersect_key( $attrs, array_flip( array( 'overlayBackgroundColor', 'overlayTextColor' ) ) ) ) ) {
			return self::invalid( 'attributes', __( 'This menu opens the template part navigation-overlay, which paints its own ground; core ignores overlayBackgroundColor and overlayTextColor here. Set backgroundColor (surface, surface-alt or surface-extra-<name>) on the outer group of the part with leitvia/update-template-part, part navigation-overlay.', 'leitvia-studio' ), $target, 'leitvia/update-template-part' );
		}
		if ( isset( $attrs['text'] ) ) {
			$text = trim( (string) $attrs['text'] );
			if ( '' === $text || mb_strlen( $text ) > 30 ) {
				return self::invalid( 'text', __( 'The text of the menu button is one short word or two, up to 30 characters, such as Menu.', 'leitvia-studio' ), $target );
			}
			// The word replaces the icon: the button shows text (hasIcon false), see Mega_Menu::menu_text().
			unset( $attrs['text'] );
			$attrs = array(
				'hasIcon'         => false,
				'leitviaMenuText' => $text,
			) + $attrs;
		}
		if ( isset( $attrs['ref'] ) && ( 'wp_navigation' !== get_post_type( (int) $attrs['ref'] ) || 'publish' !== get_post_status( (int) $attrs['ref'] ) ) ) {
			return self::invalid( 'attributes', __( 'ref is the ID of a published menu (hashes.navigation in leitvia/get-contract).', 'leitvia-studio' ), $target, 'leitvia/get-contract' );
		}
		foreach ( $attrs as $key => $value ) {
			if ( is_string( $value ) && str_starts_with( $value, 'surface-extra-' ) && ! in_array( $value, self::extra_surfaces(), true ) ) {
				/* translators: %s: palette slug, for example surface-extra-mint. */
				return self::invalid( 'attributes', sprintf( __( 'The token set has no extra surface %s.', 'leitvia-studio' ), $value ), $target, 'leitvia/get-tokens' );
			}
			$default        = $known[ $key ]['default'] ?? null;
			$block['attrs'] = self::place( 'core/navigation', (array) $block['attrs'], (string) $key, $value === $default ? null : $value );
		}
		return $block;
	}

	/**
	 * Column with a new width: the attribute width in its comment and flex-basis in the style of its element, as the
	 * editor saves them; null removes both, and the column shares the free space.
	 *
	 * @param array<string, mixed> $block   Parsed column.
	 * @param string|null          $width   Width in percent, such as 66.66%, or null.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function column_width( array $block, ?string $width, \WP_Error $rebuild ) {
		$tags = new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
		if ( ! $tags->next_tag() ) {
			return $rebuild;
		}
		$style = trim( (string) preg_replace( '/(^|;)\s*flex-basis\s*:[^;]*/', '', (string) $tags->get_attribute( 'style' ) ), "; \t" );
		$style = null === $width ? $style : ( '' === $style ? '' : $style . ';' ) . 'flex-basis:' . $width;
		if ( '' === $style ) {
			$tags->remove_attribute( 'style' );
		} else {
			$tags->set_attribute( 'style', $style );
		}
		// A new style attribute goes after class, where the editor saves it.
		$block['innerContent'][0] = (string) preg_replace( '#^(\s*<\w+) (style="[^"]*") (class="[^"]*")#', '$1 $3 $2', $tags->get_updated_html(), 1 );
		$block['attrs']           = self::place( 'core/column', (array) $block['attrs'], 'width', $width );
		return $block;
	}

	/**
	 * Columns or column with a new vertical alignment: the class are-vertically-aligned-<value> of the row or
	 * is-vertically-aligned-<value> of the column on its element, the attribute in its comment; null removes both.
	 *
	 * @param array<string, mixed> $block   Parsed core/columns or core/column.
	 * @param string|null          $value   top, center, bottom (stretch on a column), null for none.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function vertical( array $block, ?string $value, \WP_Error $rebuild ) {
		$name   = (string) $block['blockName'];
		$prefix = 'core/columns' === $name ? 'are-vertically-aligned-' : 'is-vertically-aligned-';
		$tags   = new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
		if ( ! $tags->next_tag() ) {
			return $rebuild;
		}
		foreach ( iterator_to_array( $tags->class_list(), false ) as $class ) {
			if ( str_starts_with( (string) $class, $prefix ) ) {
				$tags->remove_class( (string) $class );
			}
		}
		if ( null !== $value ) {
			$tags->add_class( $prefix . $value );
		}
		$block['innerContent'][0] = $tags->get_updated_html();
		$block['attrs']           = self::place( $name, (array) $block['attrs'], 'verticalAlignment', $value );
		return $block;
	}

	/**
	 * Site logo with a new width in its block comment, first of its attributes as the editor saves it.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @param int                  $width Width in pixels.
	 * @return array<string, mixed>
	 */
	private static function logo_width( array $block, int $width ): array {
		$block['attrs'] = array( 'width' => $width ) + (array) $block['attrs'];
		return $block;
	}

	/**
	 * Core block outside MEDIA_BLOCKS with a new block style: is-style-<name> from styles(), or null or an empty
	 * string, which removes it. Several styles of the block that combine go space separated (is-style-sticky-header-desktop
	 * is-style-overlay-header on a header group); the editor shows the first as the active style and keeps the others.
	 * Only the is-style-* classes change, in className and on the first element of the saved markup; other classes stay.
	 * A block that saves no markup of its own keeps the classes in its comment only.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param mixed                $value   New className.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function style( array $block, $value, array $target, \WP_Error $rebuild ) {
		$name  = (string) $block['blockName'];
		$extra = self::CONTRACT_CLASSES[ $name ] ?? array();
		$style = trim( (string) preg_replace( '/\s+/', ' ', is_string( $value ) ? $value : '' ) );
		// Classes of the contract and stable classes go besides the block styles; the schema checks the block styles alone.
		$rest  = implode( ' ', array_diff( '' === $style ? array() : explode( ' ', $style ), $extra, self::STABLE_CLASSES[ $name ] ?? array() ) );
		$valid = rest_validate_value_from_schema( is_string( $value ) ? $rest : $value, self::media_schema( $name )['className'], 'className' );
		if ( is_wp_error( $valid ) ) {
			return self::invalid( 'attributes', self::no_style( $name, $rest ), $target, 'leitvia/list-blocks' );
		}
		foreach ( '' === $rest ? array() : explode( ' ', $rest ) as $class ) {
			if ( ! in_array( substr( $class, 9 ), self::styles( $name ), true ) ) {
				return self::invalid( 'attributes', self::no_style( $name, $class ), $target, 'leitvia/list-blocks' );
			}
		}
		$tags = null;
		if ( '' !== trim( implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) ) ) ) {
			$tags = new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
			if ( ! $tags->next_tag() ) {
				return $rebuild;
			}
		}
		$class = self::restyle( $block, $style, $tags, $extra );
		$attrs = (array) $block['attrs'];
		// A text style sets the voice of the text: fixed case, spacing, weight or line height of the block would win
		// over it (inline style), so they go, in the comment and on the element, and the call says so.
		$fixed = array_intersect_key( (array) ( $attrs['style']['typography'] ?? array() ), self::STYLE_TYPOGRAPHY );
		if ( '' !== $style && $fixed && in_array( $name, array( 'core/paragraph', 'core/heading', 'core/post-title' ), true ) ) {
			$attrs['style']['typography'] = array_diff_key( (array) $attrs['style']['typography'], $fixed );
			$attrs['style']               = array_filter( (array) $attrs['style'] );
			if ( ! $attrs['style'] ) {
				unset( $attrs['style'] );
			}
			$drop = array_intersect_key( self::STYLE_TYPOGRAPHY, $fixed );
			if ( $tags ) {
				$kept = array_filter(
					array_map( 'trim', explode( ';', (string) $tags->get_attribute( 'style' ) ) ),
					static fn( string $rule ): bool => '' !== $rule && ! in_array( strtolower( trim( (string) strstr( $rule, ':', true ) ) ), $drop, true )
				);
				if ( $kept ) {
					$tags->set_attribute( 'style', implode( ';', $kept ) );
				} else {
					$tags->remove_attribute( 'style' );
				}
			}
			/* translators: 1: block style class, 2: list of typography settings such as textTransform, letterSpacing. */
			self::$notices[] = sprintf( __( 'The style %1$s sets the typography of the text, so the fixed %2$s of the block went.', 'leitvia-studio' ), $style, implode( ', ', array_keys( $fixed ) ) );
		}
		if ( $tags ) {
			$block['innerContent'][0] = self::closed_up( $tags->get_updated_html() );
		}
		if ( '' === $class ) {
			unset( $attrs['className'] );
		} elseif ( isset( $attrs['className'] ) ) {
			$attrs['className'] = $class;
		} else {
			// The editor saves className after align and before style, the colors, fontSize, fontFamily, layout and anchor.
			$after = array( 'style', 'backgroundColor', 'textColor', 'gradient', 'borderColor', 'fontSize', 'fontFamily', 'layout', 'anchor' );
			$at    = array_search( true, array_map( static fn( $key ): bool => in_array( $key, $after, true ), array_keys( $attrs ) ), true );
			$at    = false === $at ? count( $attrs ) : (int) $at;
			$attrs = array_slice( $attrs, 0, $at, true ) + array( 'className' => $class ) + array_slice( $attrs, $at, null, true );
		}
		$block['attrs'] = $attrs;
		return $block;
	}

	/**
	 * The className of a block with its is-style-* classes swapped for new ones (space separated, '' for none), the same
	 * swap made on the element of the tag processor when there is one.
	 *
	 * @param array<string, mixed>        $block Parsed block.
	 * @param string                      $style is-style-<name>, several space separated, or ''.
	 * @param \WP_HTML_Tag_Processor|null $tags  Processor at the element of the block.
	 * @param string[]                    $extra Classes of the contract that swap like the block styles, see CONTRACT_CLASSES.
	 */
	private static function restyle( array $block, string $style, ?\WP_HTML_Tag_Processor $tags, array $extra = array() ): string {
		$classes = (array) preg_split( '/\s+/', trim( (string) ( $block['attrs']['className'] ?? '' ) ), -1, PREG_SPLIT_NO_EMPTY );
		$swaps   = static fn( $name ): bool => str_starts_with( (string) $name, 'is-style-' ) || in_array( (string) $name, $extra, true );
		if ( $tags ) {
			foreach ( array_merge( $classes, iterator_to_array( $tags->class_list(), false ) ) as $class ) {
				if ( $swaps( $class ) ) {
					$tags->remove_class( (string) $class );
				}
			}
		}
		$kept = array_values( array_filter( $classes, static fn( $name ): bool => ! $swaps( $name ) ) );
		foreach ( '' === $style ? array() : explode( ' ', $style ) as $class ) {
			$tags?->add_class( $class );
			$kept[] = $class;
		}
		// A stable class sent again (STABLE_CLASSES) stays once.
		return implode( ' ', array_unique( $kept ) );
	}

	/**
	 * Schema of the attributes media() changes on a block of MEDIA_BLOCKS. null removes an attribute.
	 *
	 * @param string $name Block name.
	 * @return array<string, array<string, mixed>>
	 */
	public static function media_schema( string $name ): array {
		$size   = array(
			'type'    => array( 'string', 'null' ),
			'pattern' => '^(auto|\d+(\.\d+)?(px|%|em|rem|vw|vh))$',
		);
		$schema = array(
			'align'     => array(
				'type' => array( 'string', 'null' ),
				'enum' => array( 'left', 'center', 'right', 'wide', 'full', null ),
			),
			'className' => array(
				'type'    => array( 'string', 'null' ),
				'pattern' => '^(is-style-[a-z0-9-]+(\\s+is-style-[a-z0-9-]+){0,2})?$',
			),
		);
		if ( 'core/cover' === $name ) {
			// The height of a cover in percent of the window, for a stage that fills most of the first screen; the focal
			// point of its photo (x and y from 0 to 1), the part that stays in view where the cover crops it.
			$share = array(
				'type'    => 'number',
				'minimum' => 0,
				'maximum' => 1,
			);
			return $schema + array(
				// The color of the overlay as a role of the palette (grounds()), null for none; it replaces a fixed
				// color (customOverlayColor) of older content, see cover_overlay().
				'overlayColor' => array(
					'type' => array( 'string', 'null' ),
					'enum' => array_merge( array_keys( self::grounds() ), array( null ) ),
				),
				'minHeight'    => array(
					'type'    => array( 'integer', 'null' ),
					'minimum' => 30,
					'maximum' => 100,
				),
				'focalPoint'   => array(
					'type'                 => array( 'object', 'null' ),
					'properties'           => array(
						'x' => $share,
						'y' => $share,
					),
					'required'             => array( 'x', 'y' ),
					'additionalProperties' => false,
				),
			);
		}
		if ( 'core/image' !== $name ) {
			return $schema;
		}
		return $schema + array(
			'width'           => $size,
			'height'          => $size,
			'aspectRatio'     => array(
				'type'    => array( 'string', 'null' ),
				'pattern' => '^(auto|\d+(\.\d+)?(/\d+(\.\d+)?)?)$',
			),
			'scale'           => array(
				'type' => array( 'string', 'null' ),
				'enum' => array( 'cover', 'contain', 'fill', null ),
			),
			'sizeSlug'        => array(
				'type' => 'string',
				'enum' => array_values( array_merge( get_intermediate_image_sizes(), array( 'full', \LeitviaStudio\Media_Formats::FULL_WEBP ) ) ),
			),
			'linkDestination' => array(
				'type' => 'string',
				'enum' => array( 'none', 'media', 'attachment', 'custom' ),
			),
			'href'            => array( 'type' => array( 'string', 'null' ) ),
			'lightbox'        => array(
				'type'                 => array( 'object', 'null' ),
				'properties'           => array( 'enabled' => array( 'type' => 'boolean' ) ),
				'additionalProperties' => false,
			),
		);
	}

	/**
	 * Text escaped for the content of an element as esc_html() does, but a shortcode in it ([name key="value"]) keeps
	 * its quotes: with &quot; its attributes no longer parse.
	 *
	 * @param string $text Plain text.
	 */
	private static function esc_text( string $text ): string {
		return (string) preg_replace_callback( '/\[[^\[\]<>]*\]/', static fn( array $code ): string => str_replace( array( '&quot;', '&#039;' ), array( '"', "'" ), $code[0] ), esc_html( $text ) );
	}

	/**
	 * Media block with new layout attributes (MEDIA_BLOCKS, media_schema()), its markup rebuilt as the editor saves it:
	 * the classes align<value>, is-style-<name>, size-<slug> and is-resized on the element of the block, aspect-ratio,
	 * object-fit, width and height in the style of the image, the src of the size and the link around the image.
	 * null removes an attribute, so a fixed height without aspect ratio goes with height null.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param array<string, mixed> $attrs   New attribute values.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function media( array $block, array $attrs, array $target, \WP_Error $rebuild ) {
		$name   = (string) $block['blockName'];
		$schema = self::media_schema( $name );
		// px is no design token (leitvia/content-tokens): a width or height in px is saved in rem, 16 px to 1 rem.
		foreach ( array_intersect_key(
			$attrs,
			array(
				'width'  => true,
				'height' => true,
			)
		) as $key => $value ) {
			if ( is_string( $value ) && preg_match( '/^(\d+(?:\.\d+)?)px$/', $value, $px ) ) {
				$attrs[ $key ] = round( (float) $px[1] / 16, 3 ) . 'rem';
			}
		}
		$unknown = array_diff_key( $attrs, $schema );
		if ( $unknown ) {
			return self::invalid( 'attributes', self::no_attribute( $name, array_keys( $unknown ), array_keys( $schema ) ), $target, 'leitvia/list-blocks' );
		}
		$wrong = array();
		foreach ( $attrs as $key => $value ) {
			$valid = rest_validate_value_from_schema( $value, $schema[ $key ], (string) $key );
			if ( is_wp_error( $valid ) ) {
				$wrong[] = 'className' === $key && is_string( $value ) ? self::no_style( $name, $value ) : self::schema_message( $value, $schema[ $key ], (string) $key, $valid );
			}
		}
		if ( $wrong ) {
			return self::invalid( 'attributes', implode( ' ', $wrong ), $target, 'leitvia/list-blocks' );
		}
		$style = trim( (string) preg_replace( '/\s+/', ' ', (string) ( $attrs['className'] ?? '' ) ) );
		foreach ( '' === $style ? array() : explode( ' ', $style ) as $class ) {
			if ( ! in_array( substr( $class, 9 ), self::styles( $name ), true ) ) {
				return self::invalid( 'attributes', self::no_style( $name, $class ), $target, 'leitvia/list-blocks' );
			}
		}
		$tags = new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
		if ( ! $tags->next_tag() ) {
			return $rebuild;
		}
		$new = array_merge( (array) $block['attrs'], $attrs );
		if ( array_key_exists( 'align', $attrs ) ) {
			foreach ( array( 'left', 'center', 'right', 'wide', 'full' ) as $align ) {
				$tags->remove_class( 'align' . $align );
			}
			if ( null !== $attrs['align'] ) {
				$tags->add_class( 'align' . $attrs['align'] );
			}
		}
		if ( array_key_exists( 'className', $attrs ) ) {
			$new['className'] = self::restyle( $block, $style, $tags );
		}
		if ( array_key_exists( 'minHeight', $attrs ) ) {
			// The editor saves min-height first in the style of the cover, the unit in minHeightUnit.
			$rules = array_filter(
				array_map( 'trim', explode( ';', (string) $tags->get_attribute( 'style' ) ) ),
				static fn( string $rule ): bool => '' !== $rule && ! preg_match( '/^min-height\s*:/i', $rule )
			);
			if ( null !== $attrs['minHeight'] ) {
				array_unshift( $rules, 'min-height:' . (int) $attrs['minHeight'] . 'vh' );
			}
			if ( $rules ) {
				$tags->set_attribute( 'style', implode( ';', $rules ) );
			} else {
				$tags->remove_attribute( 'style' );
			}
			$new = self::place( $name, self::place( $name, $new, 'minHeight', $attrs['minHeight'] ), 'minHeightUnit', null === $attrs['minHeight'] ? null : 'vh' );
		}
		if ( array_key_exists( 'overlayColor', $attrs ) ) {
			// A light ground takes dark text: core marks the cover is-light and saves isDark false.
			$light = null !== $attrs['overlayColor'] && 'ink' === ( self::grounds()[ $attrs['overlayColor'] ] ?? '' );
			if ( $light ) {
				$tags->add_class( 'is-light' );
			} else {
				$tags->remove_class( 'is-light' );
			}
			$new = self::place( $name, $new, 'isDark', $light ? false : null );
		}
		if ( array_key_exists( 'focalPoint', $attrs ) ) {
			// The editor saves the point as object-position of the background image, in whole percent, in its style and
			// in data-object-position; null puts the photo back in the middle.
			$point    = null === $attrs['focalPoint'] ? null : array(
				'x' => (float) $attrs['focalPoint']['x'],
				'y' => (float) $attrs['focalPoint']['y'],
			);
			$position = null === $point ? '' : round( $point['x'] * 100 ) . '% ' . round( $point['y'] * 100 ) . '%';
			if ( ! $tags->next_tag(
				array(
					'tag_name'   => 'img',
					'class_name' => 'wp-block-cover__image-background',
				)
			) ) {
				return $rebuild;
			}
			$rules = array_filter(
				array_map( 'trim', explode( ';', (string) $tags->get_attribute( 'style' ) ) ),
				static fn( string $rule ): bool => '' !== $rule && ! preg_match( '/^object-position\s*:/i', $rule )
			);
			if ( '' !== $position ) {
				$rules[] = 'object-position:' . $position;
				$tags->set_attribute( 'data-object-position', $position );
			} elseif ( null !== $tags->get_attribute( 'data-object-position' ) ) {
				$tags->remove_attribute( 'data-object-position' );
			}
			if ( $rules ) {
				$tags->set_attribute( 'style', implode( ';', $rules ) );
			} elseif ( null !== $tags->get_attribute( 'style' ) ) {
				$tags->remove_attribute( 'style' );
			}
			$new = self::place( $name, $new, 'focalPoint', $point );
		}
		if ( array_key_exists( 'overlayColor', $attrs ) ) {
			$new = self::cover_overlay( $tags, $new, $attrs['overlayColor'] );
			if ( null === $new ) {
				return $rebuild;
			}
		}
		if ( isset( $attrs['sizeSlug'] ) ) {
			foreach ( iterator_to_array( $tags->class_list(), false ) as $class ) {
				if ( str_starts_with( (string) $class, 'size-' ) ) {
					$tags->remove_class( (string) $class );
				}
			}
			$tags->add_class( 'size-' . $attrs['sizeSlug'] );
		}
		$resize = array_intersect_key( $attrs, array_flip( array( 'width', 'height', 'aspectRatio', 'scale' ) ) );
		// A height alone (a logo lockup at 3rem) keeps the ratio of the file: aspect ratio auto, as the editor saves
		// Original. Without it the theme renders a fixed height without ratio as height auto (a migrated image whose
		// width shrinks on phones would stretch).
		$alone = ! empty( $new['height'] ) && 'auto' !== $new['height'] && ( empty( $new['width'] ) || 'auto' === $new['width'] );
		if ( 'core/image' === $name && $resize && ! isset( $attrs['aspectRatio'] ) && ( $alone ? empty( $new['aspectRatio'] ) : 'auto' === ( $new['aspectRatio'] ?? '' ) ) ) {
			$new['aspectRatio'] = $alone ? 'auto' : null;
		}
		if ( $resize && ( empty( $new['width'] ) && empty( $new['height'] ) ) ) {
			$tags->remove_class( 'is-resized' );
		} elseif ( $resize ) {
			$tags->add_class( 'is-resized' );
		}
		if ( 'core/image' === $name && ( $resize || isset( $attrs['sizeSlug'] ) ) ) {
			if ( ! $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
				return $rebuild;
			}
			// A new image (insert) has no source yet, the image of a pattern is a file of the theme and no attachment:
			// image of the same change sets the source in this size, without one the file stays.
			if ( isset( $attrs['sizeSlug'] ) && null !== $tags->get_attribute( 'src' ) && ! empty( $block['attrs']['id'] ) ) {
				$url = wp_get_attachment_image_url( (int) $block['attrs']['id'], (string) $attrs['sizeSlug'] );
				if ( ! $url ) {
					return $rebuild;
				}
				$tags->set_attribute( 'src', $url );
			}
			if ( $resize ) {
				// The editor saves the four as style of the image, in this order, after the border styles.
				$rules = array_filter(
					array_map( 'trim', explode( ';', (string) $tags->get_attribute( 'style' ) ) ),
					static fn( string $rule ): bool => '' !== $rule && ! preg_match( '/^(aspect-ratio|object-fit|width|height)\s*:/i', $rule )
				);
				$css   = array(
					'aspect-ratio' => $new['aspectRatio'] ?? null,
					'object-fit'   => $new['scale'] ?? null,
					'width'        => $new['width'] ?? null,
					'height'       => $new['height'] ?? null,
				);
				foreach ( array_filter( $css, static fn( $value ): bool => is_string( $value ) && '' !== $value ) as $property => $value ) {
					$rules[] = $property . ':' . $value;
				}
				$tags->remove_attribute( 'width' );
				$tags->remove_attribute( 'height' );
				if ( $rules ) {
					$tags->set_attribute( 'style', implode( ';', $rules ) );
				} else {
					$tags->remove_attribute( 'style' );
				}
			}
		}
		$html = self::closed_up( $tags->get_updated_html() );
		if ( array_key_exists( 'href', $attrs ) ) {
			$url = null === $attrs['href'] ? '' : self::url( (string) $attrs['href'] );
			if ( null !== $attrs['href'] && '' === $url ) {
				return self::invalid( 'url', __( 'The link is not a valid URL.', 'leitvia-studio' ), $target );
			}
			$linked = preg_match( '#<a\b[^>]*>\s*(<img\b[^>]*>)\s*</a>#i', $html, $match );
			$image  = $linked ? $match[1] : ( preg_match( '#<img\b[^>]*>#i', $html, $found ) ? $found[0] : '' );
			if ( 'core/image' !== $name || '' === $image ) {
				return $rebuild;
			}
			$html                   = str_replace( $linked ? $match[0] : $image, '' === $url ? $image : '<a href="' . esc_url( $url ) . '">' . $image . '</a>', $html );
			$new['href']            = '' === $url ? null : $url;
			$new['linkDestination'] = $attrs['linkDestination'] ?? ( '' === $url ? 'none' : 'custom' );
		}
		$block['innerContent'][0] = $html;
		$block['attrs']           = array_filter( $new, static fn( $value ): bool => null !== $value && '' !== $value );
		return $block;
	}

	/**
	 * Query with new settings: query merges into the settings the block has, from the default of core, which
	 * inherits, when it has none, because a query attribute replaces that default as a whole.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @param array<string, mixed> $attrs query and/or queryId.
	 * @return array<string, mixed>
	 */
	private static function query( array $block, array $attrs ): array {
		if ( isset( $attrs['query'] ) ) {
			$default         = \WP_Block_Type_Registry::get_instance()->get_registered( 'core/query' )->attributes['query']['default'] ?? array();
			$attrs['query'] += (array) ( $block['attrs']['query'] ?? $default );
		}
		$block['attrs'] = self::merged( (array) $block['attrs'], $attrs );
		return $block;
	}

	/**
	 * Video with new text tracks from WebVTT files of the media library: the track elements in the video and the
	 * attribute tracks, as the editor saves them. An empty list removes all.
	 *
	 * @param array<string, mixed>       $block   Parsed block.
	 * @param list<array<string, mixed>> $tracks  id, kind, srclang, label.
	 * @param array<string, mixed>       $target  Target.
	 * @param \WP_Error                  $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function tracks( array $block, array $tracks, array $target, \WP_Error $rebuild ) {
		$stored = array();
		$markup = '';
		foreach ( $tracks as $track ) {
			$id  = (int) $track['id'];
			$url = 'text/vtt' === get_post_mime_type( $id ) && Scope::readable( $id ) ? (string) wp_get_attachment_url( $id ) : '';
			if ( '' === $url ) {
				return self::invalid( 'tracks', __( 'A track needs a WebVTT file of the media library. Add it with leitvia/add-media first.', 'leitvia-studio' ), $target, 'leitvia/add-media' );
			}
			$kind     = (string) ( $track['kind'] ?? 'captions' );
			$stored[] = array(
				'src'     => $url,
				'label'   => (string) $track['label'],
				'srcLang' => (string) $track['srclang'],
				'kind'    => $kind,
			);
			$markup  .= sprintf( '<track src="%s" label="%s" srclang="%s" kind="%s"/>', esc_url( $url ), esc_attr( (string) $track['label'] ), esc_attr( (string) $track['srclang'] ), esc_attr( $kind ) );
		}
		$html  = (string) ( $block['innerContent'][0] ?? '' );
		$tags  = self::processor( $html );
		$range = $tags->next_tag( 'video' ) ? $tags->inner_range() : null;
		if ( ! $range ) {
			return $rebuild;
		}
		$block['innerContent'][0] = substr_replace( $html, $markup, $range[0], $range[1] );
		$block['attrs']           = self::place( 'core/video', (array) $block['attrs'], 'tracks', $stored ? $stored : null );
		return $block;
	}

	/**
	 * Block with new text attributes in their elements or in an attribute of an element. The counter rebuilds its number, whose parts come and go; any
	 * other block needs the element already, because what its save function leaves out cannot be rebuilt here.
	 *
	 * @param array<string, mixed>  $block   Parsed block.
	 * @param array<string, string> $texts   New values by attribute.
	 * @param \WP_Error             $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function sourced( array $block, array $texts, \WP_Error $rebuild ) {
		if ( 'leitvia/counter' === $block['blockName'] ) {
			$number = array_intersect_key( $texts, array_flip( array( 'prefix', 'value', 'suffix' ) ) );
			$block  = $number ? self::counter( $block, $number, $rebuild ) : $block;
			$texts  = array_diff_key( $texts, $number );
			if ( is_wp_error( $block ) ) {
				return $block;
			}
		}
		if ( 'leitvia/timeline-item' === $block['blockName'] && isset( $texts['date'] ) ) {
			$block = self::timeline_date( $block, $texts['date'], $rebuild );
			unset( $texts['date'] );
			if ( is_wp_error( $block ) ) {
				return $block;
			}
		}
		$types = \WP_Block_Type_Registry::get_instance()->get_registered( (string) $block['blockName'] )->attributes ?? array();
		foreach ( $texts as $key => $text ) {
			$selector = (string) ( $types[ $key ]['selector'] ?? '' );
			$query    = match ( true ) {
				(bool) preg_match( '/^\.[\w-]+$/', $selector ) => array( 'class_name' => substr( $selector, 1 ) ),
				(bool) preg_match( '/^[a-z][a-z0-9]*$/', $selector ) => array( 'tag_name' => $selector ),
				default => null,
			};
			if ( 'attribute' === ( $types[ $key ]['source'] ?? '' ) ) {
				// An attribute of an element in the markup before the first inner block, such as the aria-label of a slider.
				$tags = new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
				// Only the name for screen readers; a link or form target has rules of its own and stays with the markup.
				if ( '' === trim( $text ) || ! $query || 'aria-label' !== ( $types[ $key ]['attribute'] ?? '' ) || ! $tags->next_tag( $query ) ) {
					return $rebuild;
				}
				$tags->set_attribute( 'aria-label', $text );
				$block['innerContent'][0] = $tags->get_updated_html();
				continue;
			}
			$found = '' !== trim( $text ) ? self::element( $block, $query ) : null;
			if ( ! $found ) {
				return $rebuild;
			}
			$block['innerContent'][ $found[0] ] = substr_replace( (string) $block['innerContent'][ $found[0] ], esc_html( $text ), $found[1], $found[2] );
		}
		return $block;
	}

	/**
	 * Counter with a new number, built like its save function: prefix and suffix only with a value, the value with a
	 * minimum width of its length, so the counting copy of view.js moves nothing.
	 *
	 * @param array<string, mixed>  $block   Parsed block.
	 * @param array<string, string> $values  New prefix, value or suffix.
	 * @param \WP_Error             $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function counter( array $block, array $values, \WP_Error $rebuild ) {
		$class = 'wp-block-leitvia-counter__';
		$html  = (string) ( $block['innerContent'][0] ?? '' );
		$parts = array();
		foreach ( array( 'prefix', 'value', 'suffix' ) as $part ) {
			$found          = self::element( $block, array( 'class_name' => $class . $part ) );
			$parts[ $part ] = isset( $values[ $part ] ) ? esc_html( $values[ $part ] ) : ( $found ? substr( $html, $found[1], $found[2] ) : '' );
		}
		$number = self::element( $block, array( 'class_name' => $class . 'number' ) );
		if ( ! $number || '' === $parts['value'] ) {
			return $rebuild;
		}
		$span  = static fn( string $part, string $style = '' ): string => '' === $parts[ $part ] ? '' : '<span class="' . $class . $part . '"' . $style . '>' . $parts[ $part ] . '</span>';
		$width = mb_strlen( html_entity_decode( $parts['value'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

		$block['innerContent'][0] = substr_replace( $html, $span( 'prefix' ) . $span( 'value', ' style="min-inline-size:' . $width . 'ch"' ) . $span( 'suffix' ), $number[1], $number[2] );
		return $block;
	}

	/**
	 * Alignments a block takes by supports.align: all five for true, the listed ones for a list, none without.
	 *
	 * @param string $name Block name.
	 * @return list<string>
	 */
	public static function aligns( string $name ): array {
		$align = \WP_Block_Type_Registry::get_instance()->get_registered( $name )->supports['align'] ?? false;
		return true === $align ? array( 'left', 'center', 'right', 'wide', 'full' ) : array_values( array_filter( (array) $align, 'is_string' ) );
	}

	/**
	 * Block with a new align of aligns() (null removes it) in its comment. Saved markup of a static block takes the
	 * class align<value> on its outer element as the editor saves it; a block that renders on the server adds the class
	 * itself (block supports).
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param mixed                $align   New align or null.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function align( array $block, $align, array $target, \WP_Error $rebuild ) {
		$name   = (string) $block['blockName'];
		$aligns = self::aligns( $name );
		if ( null !== $align && ! in_array( $align, $aligns, true ) ) {
			/* translators: %s: list of alignments, for example wide, full. */
			return self::invalid( 'attributes', sprintf( __( 'This block takes align %s, or null to remove it.', 'leitvia-studio' ), implode( ', ', $aligns ) ), $target, 'leitvia/list-blocks' );
		}
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$own  = implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) );
		if ( $type && ! $type->is_dynamic() && '' !== trim( $own ) ) {
			$tags = new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
			if ( ! $tags->next_tag() ) {
				return $rebuild;
			}
			foreach ( array( 'left', 'center', 'right', 'wide', 'full' ) as $old ) {
				$tags->remove_class( 'align' . $old );
			}
			if ( null !== $align ) {
				$tags->add_class( 'align' . $align );
			}
			$block['innerContent'][0] = $tags->get_updated_html();
		}
		$block['attrs'] = self::place( $name, (array) $block['attrs'], 'align', $align );
		return $block;
	}

	/**
	 * Attributes of a block comment with one attribute set (null removes it) where the editor saves it: in the order
	 * core registers the attributes in, so after the attributes of the block, lock and metadata and among the supports
	 * (align, className, style, colors, fontSize, layout).
	 *
	 * @param string               $name  Block name.
	 * @param array<string, mixed> $attrs Attributes of the comment.
	 * @param string               $key   Attribute.
	 * @param mixed                $value New value or null.
	 * @return array<string, mixed>
	 */
	private static function place( string $name, array $attrs, string $key, $value ): array {
		$order  = array_flip( array_keys( (array) ( \WP_Block_Type_Registry::get_instance()->get_registered( $name )->attributes ?? array() ) ) );
		$at     = $order[ $key ] ?? PHP_INT_MAX;
		$rest   = array_diff_key( $attrs, array( $key => true ) );
		$before = array_filter( $rest, static fn( $other ): bool => isset( $order[ $other ] ) && $order[ $other ] < $at, ARRAY_FILTER_USE_KEY );
		return $before + ( null === $value ? array() : array( $key => $value ) ) + array_diff_key( $rest, $before );
	}

	/**
	 * Text color roles a heading or paragraph takes as textColor: the text roles that pass on surface and surface-alt.
	 */
	public const TEXT_COLORS = array( 'ink', 'ink-muted', 'accent' );

	/**
	 * Status roles a mark takes as its color besides the text roles, such as a status Blocked in success in a log table:
	 * they pass on surface by contract, and on dark bands the theme mixes them with the band text (core--paragraph.css).
	 */
	public const STATUS_COLORS = array( 'success', 'warning', 'danger' );

	/**
	 * Optional color roles of the contract (optionalRoles) that a block may take as a color, by attribute, also when the
	 * token set leaves the role out and the palette lacks it: the theme gives their classes the fallback (surface-alt
	 * and ink). The other optional roles are never block colors.
	 */
	public const SOFT_COLORS = array(
		'backgroundColor' => 'accent-soft',
		'textColor'       => 'on-accent-soft',
	);

	/**
	 * Presets a block takes as attribute, with the values allowed: fontSize with the font sizes of the theme and
	 * textColor with the text roles of TEXT_COLORS on a heading or paragraph, fontSize on a quote, backgroundColor surface or surface-alt on a
	 * group whose ground is light already. A dark or accent ground carries text colors of its own; such a band comes
	 * from the block style Inverse or from another pattern. A group of a header template part takes ink as well (a
	 * dark header or a dark navigation bar): the theme gives it the text color surface and its menu links the pair of
	 * the band, and the contract checks surface, stroke, focus and band-accent on ink. A block of Studio or an add-on whose supports name
	 * color.text, typography.fontSize or typography.__experimentalFontFamily, such as leitvia/icon, leitvia/icon-list and
	 * leitvia/marquee, takes textColor with the color roles of the contract, fontSize with the font sizes and fontFamily
	 * with the font roles.
	 *
	 * @param array<string, mixed> $block  Parsed block.
	 * @param bool                 $header Whether the block is in a header template part, see in_header().
	 * @return array<string, list<string>>
	 */
	public static function presets( array $block, bool $header = false ): array {
		$name  = (string) $block['blockName'];
		$sizes = static function (): array {
			$sizes = (array) wp_get_global_settings( array( 'typography', 'fontSizes' ) );
			// By origin (default, theme, custom) or one flat list, depending on the theme.json.
			$sizes = isset( $sizes[0] ) ? $sizes : array_merge( array(), ...array_values( array_map( 'array_values', array_filter( $sizes, 'is_array' ) ) ) );
			return array_values( array_unique( array_map( 'strval', array_column( $sizes, 'slug' ) ) ) );
		};
		// The font roles of the theme (body, heading, mono, ui), as for a number in mono or a word in the ui font.
		$families = static function (): array {
			$families = (array) wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
			$families = isset( $families[0] ) ? $families : array_merge( array(), ...array_values( array_map( 'array_values', array_filter( $families, 'is_array' ) ) ) );
			return array_values( array_unique( array_map( 'strval', array_column( $families, 'slug' ) ) ) );
		};
		if ( in_array( $name, array( 'core/heading', 'core/paragraph' ), true ) ) {
			return array(
				'textColor'  => array_merge( self::TEXT_COLORS, array( self::SOFT_COLORS['textColor'] ) ),
				'fontSize'   => $sizes(),
				'fontFamily' => $families(),
			);
		}
		// A quote of a row of quotes takes the size of the others, or none (null) for the size of the theme; a button
		// a size of its label, such as a larger shape button (block styles shape-circle and shape-triangle).
		if ( in_array( $name, array( 'core/quote', 'core/button' ), true ) ) {
			return array( 'fontSize' => $sizes() );
		}
		// The title of a post, as in the cards of a query loop, renders on the server: the comment takes its size.
		if ( 'core/post-title' === $name ) {
			return array( 'fontSize' => $sizes() );
		}
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( $type && ! str_starts_with( $name, 'core/' ) ) {
			$roles = array_merge( array_map( 'strval', array_column( (array) ( leitvia_studio_contract()->data()['roles']['color'] ?? array() ), 'slug' ) ), array( self::SOFT_COLORS['textColor'] ) );
			return array_filter(
				array(
					'textColor'  => ! empty( $type->supports['color']['text'] ) ? $roles : array(),
					'fontSize'   => ! empty( $type->supports['typography']['fontSize'] ) ? $sizes() : array(),
					'fontFamily' => ! empty( $type->supports['typography']['__experimentalFontFamily'] ) ? $families() : array(),
				)
			);
		}
		// The extra surfaces of the token set are light grounds too: ink passes on each by the rules of the set, and links
		// on a weak one turn ink when the block renders (Tokens\Compiler::ink_links()).
		$light = array_merge( array( 'surface', 'surface-alt', self::SOFT_COLORS['backgroundColor'] ), self::extra_surfaces(), $header ? array( 'ink' ) : array() );
		$color = (array) ( $block['attrs']['style']['color'] ?? array() );
		// The font size of a Logo row (is-style-logos) is the height of its logos.
		$logos = 'core/group' === $name && str_contains( ' ' . (string) ( $block['attrs']['className'] ?? '' ) . ' ', ' is-style-logos ' ) ? array( 'fontSize' => $sizes() ) : array();
		if ( 'core/group' === $name && in_array( $block['attrs']['backgroundColor'] ?? 'surface', $light, true ) && ! isset( $block['attrs']['gradient'] ) && ! isset( $color['background'] ) && ! isset( $color['gradient'] ) ) {
			return array( 'backgroundColor' => $light ) + $logos;
		}
		return $logos;
	}

	/**
	 * Whether update-block sets the space above and below a block: one that renders on the server, saves no markup and
	 * supports margins, such as core/post-title or an event block of an add-on.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function takes_margin( array $block ): bool {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( (string) $block['blockName'] );
		return $type && $type->is_dynamic() && ! empty( $type->supports['spacing']['margin'] ) && '' === trim( implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) ) );
	}

	/**
	 * Block with a new margin above or below, as a spacing step of the theme, "0" or null for the space of the theme:
	 * {"spacing": {"margin": {"top": "var:preset|spacing|s"}}}. The other fixed styles stay.
	 *
	 * @param array<string, mixed> $block  Parsed block.
	 * @param array<string, mixed> $style  Style sent.
	 * @param array<string, mixed> $target Target.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function margin( array $block, array $style, array $target ) {
		$sent  = $style['spacing']['margin'] ?? null;
		$valid = array( 'spacing' ) === array_keys( $style ) && is_array( $sent ) && $sent && array( 'margin' ) === array_keys( $style['spacing'] ) && ! array_diff_key( $sent, array_flip( array( 'top', 'bottom' ) ) );
		foreach ( $valid ? $sent : array() as $value ) {
			$valid = $valid && ( null === $value || ( is_string( $value ) && preg_match( '/^(0|var:preset\|spacing\|(xxs|xs|s|m|l|xl|xxl|xxxl))$/', $value ) ) );
		}
		if ( ! $valid ) {
			return self::invalid( 'attributes', __( 'style takes only the space above and below this block: {"spacing": {"margin": {"top": "var:preset|spacing|s"}}} with top and bottom, a spacing step of the theme (xxs to xxxl), "0" or null for the space of the theme.', 'leitvia-studio' ), $target, 'leitvia/get-tokens' );
		}
		$saved  = (array) ( $block['attrs']['style'] ?? array() );
		$margin = $saved['spacing']['margin'] ?? array();
		$margin = array_filter( $sent + ( is_array( $margin ) ? $margin : array() ), static fn( $value ): bool => null !== $value );
		unset( $saved['spacing']['margin'] );
		if ( $margin ) {
			$saved['spacing']['margin'] = $margin;
		}
		$saved          = array_filter( $saved, static fn( $value ): bool => array() !== $value );
		$block['attrs'] = self::place( (string) $block['blockName'], (array) $block['attrs'], 'style', $saved ? $saved : null );
		return $block;
	}

	/**
	 * Whether the target of an edit is a template part of the area header: by name (update-template-part, part) or as
	 * the saved part (update-block, post).
	 *
	 * @param array<string, mixed> $target Target.
	 */
	public static function in_header( array $target ): bool {
		return self::in_area( $target, 'header' );
	}

	/**
	 * Whether the target of an edit is the template part of the open menu (area navigation-overlay), see in_header().
	 *
	 * @param array<string, mixed> $target Target.
	 */
	public static function in_overlay( array $target ): bool {
		return self::in_area( $target, 'navigation-overlay' );
	}

	/**
	 * Whether the target of an edit is a template part of the area: by name (update-template-part, part) or as the
	 * saved part (update-block, post); a part the theme does not register counts by the start of its slug.
	 *
	 * @param array<string, mixed> $target Target.
	 * @param string               $area   Area of template parts.
	 */
	private static function in_area( array $target, string $area ): bool {
		$post = (int) ( $target['post'] ?? 0 );
		if ( $post && 'wp_template_part' === get_post_type( $post ) ) {
			$areas = wp_get_post_terms( $post, 'wp_template_part_area', array( 'fields' => 'slugs' ) );
			return is_array( $areas ) && in_array( $area, $areas, true );
		}
		$part = (string) ( $target['part'] ?? '' );
		if ( '' === $part ) {
			return false;
		}
		$template = get_block_template( get_stylesheet() . '//' . $part, 'wp_template_part' );
		return $template ? $area === $template->area : str_starts_with( $part, $area );
	}

	/**
	 * Palette slugs of the extra surfaces of the token set (color.surface-extra), such as surface-extra-mint.
	 *
	 * @return list<string>
	 */
	public static function extra_surfaces(): array {
		$slugs = array();
		foreach ( (array) wp_get_global_settings( array( 'color', 'palette' ) ) as $origin ) {
			foreach ( (array) $origin as $preset ) {
				$slug = is_array( $preset ) ? (string) ( $preset['slug'] ?? '' ) : '';
				if ( str_starts_with( $slug, 'surface-extra-' ) ) {
					$slugs[] = $slug;
				}
			}
		}
		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Heading or paragraph with a new text alignment (left, center, right; null removes it): style.typography.textAlign
	 * in the comment and the class has-text-align-<value> on its element, as the editor saves the support textAlign.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param mixed                $align   New alignment or null.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function text_align( array $block, $align, array $target, \WP_Error $rebuild ) {
		$aligns = array( 'left', 'center', 'right' );
		if ( null !== $align && ! in_array( $align, $aligns, true ) ) {
			return self::invalid( 'attributes', __( 'textAlign takes left, center or right, or null to remove it.', 'leitvia-studio' ), $target, 'leitvia/list-blocks' );
		}
		$tags = new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
		if ( 1 !== count( (array) $block['innerContent'] ) || ! $tags->next_tag() ) {
			return $rebuild;
		}
		foreach ( $aligns as $old ) {
			$tags->remove_class( 'has-text-align-' . $old );
		}
		if ( null !== $align ) {
			$tags->add_class( 'has-text-align-' . $align );
		}
		$block['innerContent'][0] = $tags->get_updated_html();
		$style                    = (array) ( $block['attrs']['style'] ?? array() );
		$type                     = (array) ( $style['typography'] ?? array() );
		unset( $type['textAlign'] );
		$type += null === $align ? array() : array( 'textAlign' => $align );
		unset( $style['typography'] );
		$style         += $type ? array( 'typography' => $type ) : array();
		$block['attrs'] = self::place( (string) $block['blockName'], (array) $block['attrs'], 'style', $style ? $style : null );
		return $block;
	}

	/**
	 * Block with a new preset of presets() (null removes it): the attribute in its comment and the class
	 * has-<slug>-font-size, has-<slug>-color with has-text-color or has-<slug>-background-color with has-background on
	 * its element, as the editor saves them. A block that renders on the server and saves no markup of its own (the
	 * icon) keeps the attribute in its comment only.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param string               $key     fontSize or backgroundColor.
	 * @param mixed                $value   Slug of the preset or null.
	 * @param string[]             $allowed Slugs the block takes.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function preset( array $block, string $key, $value, array $allowed, array $target, \WP_Error $rebuild ) {
		if ( null !== $value && ! in_array( $value, $allowed, true ) ) {
			/* translators: 1: attribute name, 2: list of values. */
			return self::invalid( 'attributes', sprintf( __( 'The attribute %1$s takes one of %2$s here, or null to remove it.', 'leitvia-studio' ), $key, implode( ', ', $allowed ) ), $target, 'leitvia/get-tokens' );
		}
		$suffix = array(
			'fontSize'        => '-font-size',
			'fontFamily'      => '-font-family',
			'backgroundColor' => '-background-color',
			'textColor'       => '-color',
		)[ $key ];
		$flag   = array(
			'backgroundColor' => 'has-background',
			'textColor'       => 'has-text-color',
		)[ $key ] ?? '';
		$tags   = new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
		// A button saves the size class on its link and has-custom-font-size on its wrapper (typography skips
		// serialization on the wrapper), as the editor does.
		if ( 'core/button' === $block['blockName'] ) {
			if ( ! $tags->next_tag() ) {
				return $rebuild;
			}
			if ( 'fontSize' === $key ) {
				$tags->remove_class( 'has-custom-font-size' );
			}
			if ( 'fontSize' === $key && null !== $value ) {
				$tags->add_class( 'has-custom-font-size' );
			}
			if ( ! $tags->next_tag( array( 'class_name' => 'wp-block-button__link' ) ) ) {
				return $rebuild;
			}
		} elseif ( ! $tags->next_tag() ) {
			$type = \WP_Block_Type_Registry::get_instance()->get_registered( (string) $block['blockName'] );
			if ( ! $type || ! $type->is_dynamic() || '' !== trim( implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) ) ) ) {
				return $rebuild;
			}
			$block['attrs'] = self::place( (string) $block['blockName'], (array) $block['attrs'], $key, $value );
			return $block;
		}
		// has-<slug>-color also ends background and link classes; a text color class is one of a role.
		$own = 'textColor' === $key
			? static fn( string $name ): bool => in_array( $name, array_map( static fn( string $slug ): string => 'has-' . $slug . '-color', $allowed ), true )
			: static fn( string $name ): bool => str_starts_with( $name, 'has-' ) && str_ends_with( $name, $suffix );
		foreach ( iterator_to_array( $tags->class_list(), false ) as $class ) {
			if ( ( '' !== $flag && $flag === $class ) || $own( (string) $class ) ) {
				$tags->remove_class( (string) $class );
			}
		}
		if ( null !== $value ) {
			$tags->add_class( 'has-' . _wp_to_kebab_case( (string) $value ) . $suffix );
		}
		if ( null !== $value && '' !== $flag ) {
			$tags->add_class( $flag );
		}
		$block['innerContent'][0] = $tags->get_updated_html();
		$block['attrs']           = self::place( (string) $block['blockName'], (array) $block['attrs'], $key, $value );
		return $block;
	}

	/**
	 * Pairs of color roles a button takes as backgroundColor => textColor, each 4.5:1 by the contract.
	 */
	public const BUTTON_PAIRS = array(
		'accent'  => 'on-accent',
		'ink'     => 'surface',
		'surface' => 'ink',
	);

	/**
	 * Button without fixed colors, or with a pair of roles: style {"color": null} removes the colors of style.color
	 * from the comment and from the inline style of the link, as older content and other editors saved them (a hex
	 * value misses the contrast in another token set); backgroundColor and textColor set a pair of BUTTON_PAIRS and
	 * drop the fixed colors too, as the editor does when a preset is picked. null for both gives the button the colors
	 * of the theme.
	 *
	 * @param array<string, mixed> $block   Parsed button.
	 * @param array<string, mixed> $attrs   style, backgroundColor and textColor, each optional.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function button_colors( array $block, array $attrs, array $target, \WP_Error $rebuild ) {
		if ( array_key_exists( 'style', $attrs ) && array( 'color' => null ) !== $attrs['style'] ) {
			return self::invalid( 'attributes', __( 'On a button style takes only {"color": null}: it removes the fixed colors, and the button takes the colors of the theme or the pair of backgroundColor and textColor.', 'leitvia-studio' ), $target );
		}
		$pair = array_intersect_key( $attrs, array_flip( array( 'backgroundColor', 'textColor' ) ) );
		if ( $pair && ( 2 !== count( $pair ) || ( null === $pair['backgroundColor'] ? null !== $pair['textColor'] : ( self::BUTTON_PAIRS[ $pair['backgroundColor'] ] ?? '' ) !== $pair['textColor'] ) ) ) {
			return self::invalid( 'attributes', __( 'A button takes backgroundColor and textColor together as a pair of roles: accent with on-accent, ink with surface or surface with ink; null for both gives it the colors of the theme.', 'leitvia-studio' ), $target, 'leitvia/get-tokens' );
		}
		$block = self::without_fixed_colors( $block, $rebuild );
		$roles = array_merge( array_keys( self::BUTTON_PAIRS ), array_values( self::BUTTON_PAIRS ) );
		foreach ( $pair as $key => $value ) {
			if ( is_wp_error( $block ) ) {
				return $block;
			}
			$block = self::preset( $block, $key, $value, $roles, $target, $rebuild );
		}
		return $block;
	}

	/**
	 * Group of the open menu (template part navigation-overlay) on a new ground: backgroundColor with its text color as
	 * a pair of roles, each 4.5:1 by the contract, as for a button (BUTTON_PAIRS), plus surface-alt and the extra
	 * surfaces with ink; the dark menu takes ink with surface. textColor may be left out, the pair names it; null for
	 * both gives the group no ground of its own. Fixed colors (style.color) are refused like a gradient: such a group
	 * needs another pattern.
	 *
	 * @param array<string, mixed> $block   Parsed group.
	 * @param array<string, mixed> $attrs   backgroundColor and textColor, textColor optional.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function overlay_colors( array $block, array $attrs, array $target, \WP_Error $rebuild ) {
		$pairs = self::grounds();
		$back  = $attrs['backgroundColor'] ?? ( array_key_exists( 'backgroundColor', $attrs ) ? null : false );
		$text  = array_key_exists( 'textColor', $attrs ) ? $attrs['textColor'] : ( is_string( $back ) ? ( $pairs[ $back ] ?? '' ) : null );
		$color = (array) ( $block['attrs']['style']['color'] ?? array() );
		if ( false === $back || ( null === $back ? null !== $text : ( $pairs[ $back ] ?? '' ) !== $text ) ) {
			$list = implode( ', ', array_map( static fn( string $ground, string $ink ): string => $ground . '/' . $ink, array_keys( $pairs ), $pairs ) );
			/* translators: %s: pairs of backgroundColor and textColor, such as ink/surface. */
			return self::invalid( 'attributes', sprintf( __( 'The open menu takes backgroundColor with its textColor as a pair of roles: %s; textColor may be left out, null for both removes the ground.', 'leitvia-studio' ), $list ), $target, 'leitvia/get-tokens' );
		}
		if ( isset( $block['attrs']['gradient'] ) || isset( $color['background'] ) || isset( $color['gradient'] ) || isset( $color['text'] ) ) {
			return self::invalid( 'attributes', __( 'This group has fixed colors or a gradient; its ground cannot change by roles. Use another pattern for the open menu.', 'leitvia-studio' ), $target, 'leitvia/list-patterns' );
		}
		$roles = array_values( array_unique( array_merge( array_keys( $pairs ), $pairs, array( 'on-accent', 'ink-muted' ) ) ) );
		$block = self::preset( $block, 'backgroundColor', $back, $roles, $target, $rebuild );
		return is_wp_error( $block ) ? $block : self::preset( $block, 'textColor', $text, $roles, $target, $rebuild );
	}

	/**
	 * Grounds of a section as pairs of roles, each 4.5:1 by the contract: the button pairs (BUTTON_PAIRS), surface-alt
	 * and the extra surfaces of the token set with ink. The open menu (overlay_colors()) and the overlay of a cover
	 * (cover_overlay()) take these.
	 *
	 * @return array<string, string> Ground role => text role.
	 */
	public static function grounds(): array {
		return self::BUTTON_PAIRS + array( 'surface-alt' => 'ink' ) + array_fill_keys( self::extra_surfaces(), 'ink' );
	}

	/**
	 * Attributes of a cover with the overlay of a role, its span wp-block-cover__background rebuilt as the editor saves
	 * it: the class has-<role>-background-color in place of the color class or inline color it had (customOverlayColor
	 * goes), null for no color. The processor stands before the span. null when the cover has no such span.
	 *
	 * @param \WP_HTML_Tag_Processor $tags  Processor before the span.
	 * @param array<string, mixed>   $attrs Attributes of the cover.
	 * @param string|null            $role  Ground role of grounds() or null.
	 * @return array<string, mixed>|null
	 */
	private static function cover_overlay( \WP_HTML_Tag_Processor $tags, array $attrs, ?string $role ): ?array {
		if ( ! $tags->next_tag( array( 'class_name' => 'wp-block-cover__background' ) ) ) {
			return null;
		}
		foreach ( iterator_to_array( $tags->class_list(), false ) as $class ) {
			if ( preg_match( '/^has-[a-z0-9-]+-background-color$/', (string) $class ) ) {
				$tags->remove_class( (string) $class );
			}
		}
		$rules = array_filter(
			array_map( 'trim', explode( ';', (string) $tags->get_attribute( 'style' ) ) ),
			static fn( string $rule ): bool => '' !== $rule && ! preg_match( '/^background(-color)?\s*:/i', $rule )
		);
		if ( $rules ) {
			$tags->set_attribute( 'style', implode( ';', $rules ) );
		} elseif ( null !== $tags->get_attribute( 'style' ) ) {
			$tags->remove_attribute( 'style' );
		}
		if ( null !== $role ) {
			$tags->add_class( 'has-' . $role . '-background-color' );
		}
		$attrs['customOverlayColor'] = null;
		return self::place( 'core/cover', $attrs, 'overlayColor', $role );
	}

	/**
	 * Content whose covers take a role for their overlay instead of a fixed color (customOverlayColor, from older content
	 * or another editor): each takes the ground of grounds() nearest to its color on which its texts and links pass
	 * 4.5:1, else the nearest one, which the result names in low. Covers whose markup cannot be rebuilt stay.
	 *
	 * @param string $content Block markup.
	 * @return array{content: string, covers: int, low: list<string>} The content, the number of covers changed and the
	 *                                                                 grounds whose texts miss 4.5:1, such as accent 3.1:1.
	 */
	public static function theme_cover_colors( string $content ): array {
		$palette = array_column( (array) wp_get_global_settings( array( 'color', 'palette', 'custom' ) ), 'color', 'slug' ) + array_column( (array) wp_get_global_settings( array( 'color', 'palette', 'theme' ) ), 'color', 'slug' );
		$count   = 0;
		$low     = array();
		$walk    = static function ( array $blocks ) use ( &$walk, &$count, &$low, $palette ): array {
			foreach ( $blocks as $i => $block ) {
				$fixed = (string) ( $block['attrs']['customOverlayColor'] ?? '' );
				$pick  = 'core/cover' === $block['blockName'] && '' !== $fixed ? self::nearest_ground( $fixed, self::cover_texts( (array) $block['innerBlocks'], $palette ), $palette ) : null;
				$plain = $pick ? self::media( $block, array( 'overlayColor' => $pick['role'] ), array(), new \WP_Error() ) : null;
				if ( $pick && is_array( $plain ) ) {
					$blocks[ $i ] = $plain;
					++$count;
					if ( $pick['ratio'] < 4.5 ) {
						$low[] = $pick['role'] . ' ' . number_format( $pick['ratio'], 1 ) . ':1';
					}
				}
				$blocks[ $i ]['innerBlocks'] = $walk( (array) $blocks[ $i ]['innerBlocks'] );
			}
			return $blocks;
		};
		$blocks  = $walk( parse_blocks( $content ) );
		return array(
			'content' => $count ? serialize_blocks( $blocks ) : $content,
			'covers'  => $count,
			'low'     => $low,
		);
	}

	/**
	 * Colors of the texts and links in a cover: '' for the text color the cover gives (the text role of its ground), and
	 * each own color of a block, a role (textColor) or a fixed value (style.color.text, style.elements.link.color.text),
	 * as the value of the palette.
	 *
	 * @param array<mixed>          $blocks  Inner blocks.
	 * @param array<string, string> $palette Slug => color.
	 * @return list<string>
	 */
	private static function cover_texts( array $blocks, array $palette ): array {
		$colors = array( '' );
		foreach ( $blocks as $block ) {
			$attrs = (array) $block['attrs'];
			foreach ( array( $attrs['textColor'] ?? null, $attrs['style']['color']['text'] ?? null, $attrs['style']['elements']['link']['color']['text'] ?? null ) as $color ) {
				if ( is_string( $color ) && '' !== $color ) {
					$slug     = preg_match( '/(?:--color--|\|color\|)([a-z0-9-]+)/', $color, $found ) ? $found[1] : $color;
					$colors[] = (string) ( $palette[ $slug ] ?? ( str_starts_with( $color, '#' ) ? $color : '' ) );
				}
			}
			$colors = array_merge( $colors, self::cover_texts( (array) $block['innerBlocks'], $palette ) );
		}
		return array_values( array_unique( $colors ) );
	}

	/**
	 * The ground of grounds() nearest to a color (distance in RGB) on which every text color passes 4.5:1, else the
	 * nearest one, with the lowest ratio of the texts on it; null when no ground is in the palette.
	 *
	 * @param string                $color   Fixed color of the overlay.
	 * @param array<int, string>    $texts   Text colors, see cover_texts().
	 * @param array<string, string> $palette Slug => color.
	 * @return array{role: string, ratio: float}|null
	 */
	private static function nearest_ground( string $color, array $texts, array $palette ): ?array {
		$from  = \LeitviaStudio\Tokens\Contrast::parse( $color );
		$picks = array();
		foreach ( self::grounds() as $ground => $ink ) {
			$rgb = isset( $palette[ $ground ] ) ? \LeitviaStudio\Tokens\Contrast::parse( (string) $palette[ $ground ] ) : null;
			if ( null === $rgb ) {
				continue;
			}
			$ratios = array( 21.0 );
			foreach ( $texts as $text ) {
				$ratio    = \LeitviaStudio\Tokens\Contrast::ratio( '' === $text ? (string) ( $palette[ $ink ] ?? '' ) : $text, (string) $palette[ $ground ] );
				$ratios[] = is_float( $ratio ) ? $ratio : 21.0;
			}
			$picks[] = array(
				'role'     => $ground,
				'ratio'    => round( (float) min( $ratios ), 2 ),
				'distance' => null === $from ? 0.0 : array_sum( array_map( static fn( $a, $b ): float => ( (float) $a - (float) $b ) ** 2, array_slice( $from, 0, 3 ), array_slice( $rgb, 0, 3 ) ) ),
			);
		}
		if ( ! $picks ) {
			return null;
		}
		usort( $picks, static fn( array $a, array $b ): int => array( $a['ratio'] < 4.5, $a['distance'] ) <=> array( $b['ratio'] < 4.5, $b['distance'] ) );
		return array(
			'role'  => $picks[0]['role'],
			'ratio' => $picks[0]['ratio'],
		);
	}

	/**
	 * Block without its fixed styles (attribute style): out of the comment, the declarations core writes for them out
	 * of the inline style of its element (wp_style_engine_get_styles(), so a flex-basis of a column or another value
	 * that is no part of style stays), and the flags has-text-color, has-background, has-border-color where no preset
	 * is left, has-custom-font-size and has-link-color always. A block without style stays as it is.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function without_style( array $block, \WP_Error $rebuild ) {
		$style = $block['attrs']['style'] ?? null;
		if ( ! is_array( $style ) ) {
			return $block;
		}
		unset( $block['attrs']['style'] );
		if ( '' === trim( implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) ) ) ) {
			return $block;
		}
		$tags = new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
		if ( ! $tags->next_tag() ) {
			return $rebuild;
		}
		// Core leaves declarations out of the result when there are none (a style of link colors only).
		$gone = array_map( 'strtolower', array_keys( array_merge( array( 'declarations' => array() ), wp_style_engine_get_styles( $style ) )['declarations'] ) );
		$kept = array_filter(
			array_map( 'trim', explode( ';', (string) $tags->get_attribute( 'style' ) ) ),
			static fn( string $rule ): bool => '' !== $rule && ! in_array( strtolower( trim( (string) strstr( $rule, ':', true ) ) ), $gone, true )
		);
		if ( $kept ) {
			$tags->set_attribute( 'style', implode( ';', $kept ) );
		} else {
			$tags->remove_attribute( 'style' );
		}
		$attrs = (array) $block['attrs'];
		foreach ( array(
			'has-text-color'       => ! empty( $attrs['textColor'] ),
			'has-background'       => ! empty( $attrs['backgroundColor'] ) || ! empty( $attrs['gradient'] ),
			'has-border-color'     => ! empty( $attrs['borderColor'] ),
			'has-custom-font-size' => false,
			'has-link-color'       => false,
		) as $class => $keep ) {
			if ( ! $keep ) {
				$tags->remove_class( $class );
			}
		}
		// remove_attribute() leaves the space before it (<ul >, <ul  class>), which KSES would close up.
		$block['innerContent'][0] = (string) preg_replace( array( '#<([a-z][^\s/>]*)\s+(/?)>#i', '#<([a-z][^\s/>]*)\s{2,}#i' ), array( '<$1$2>', '<$1 ' ), $tags->get_updated_html() );
		return $block;
	}

	/**
	 * Button without the colors of style.color: out of the comment, out of the inline style of its link (color,
	 * background-color, background) and the flags has-text-color and has-background where no preset is left. A button
	 * without fixed colors stays as it is.
	 *
	 * @param array<string, mixed> $block   Parsed button.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function without_fixed_colors( array $block, \WP_Error $rebuild ) {
		if ( empty( $block['attrs']['style']['color'] ) ) {
			return $block;
		}
		$tags = new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
		if ( ! $tags->next_tag( array( 'class_name' => 'wp-block-button__link' ) ) ) {
			return $rebuild;
		}
		$kept = array_filter(
			array_map( 'trim', explode( ';', (string) $tags->get_attribute( 'style' ) ) ),
			static fn( string $rule ): bool => '' !== $rule && ! preg_match( '/^(color|background(-color|-image)?)\s*:/i', $rule )
		);
		if ( $kept ) {
			$tags->set_attribute( 'style', implode( ';', $kept ) );
		} else {
			$tags->remove_attribute( 'style' );
		}
		unset( $block['attrs']['style']['color'] );
		if ( ! $block['attrs']['style'] ) {
			unset( $block['attrs']['style'] );
		}
		if ( empty( $block['attrs']['backgroundColor'] ) && empty( $block['attrs']['gradient'] ) ) {
			$tags->remove_class( 'has-background' );
		}
		if ( empty( $block['attrs']['textColor'] ) ) {
			$tags->remove_class( 'has-text-color' );
		}
		$block['innerContent'][0] = self::closed_up( $tags->get_updated_html() );
		return $block;
	}

	/**
	 * Content whose buttons take the colors of the theme again: every core/button with fixed colors (style.color)
	 * loses them, see without_fixed_colors(). Buttons whose markup cannot be rebuilt stay as they are.
	 *
	 * @param string $content Block markup.
	 * @return array{content: string, buttons: int} The content and the number of buttons changed.
	 */
	public static function theme_button_colors( string $content ): array {
		$count  = 0;
		$walk   = static function ( array $blocks ) use ( &$walk, &$count ): array {
			foreach ( $blocks as $i => $block ) {
				if ( 'core/button' === $block['blockName'] && ! empty( $block['attrs']['style']['color'] ) ) {
					$plain = self::without_fixed_colors( $block, new \WP_Error() );
					if ( ! is_wp_error( $plain ) ) {
						$blocks[ $i ] = $plain;
						++$count;
					}
				}
				$blocks[ $i ]['innerBlocks'] = $walk( (array) $blocks[ $i ]['innerBlocks'] );
			}
			return $blocks;
		};
		$blocks = $walk( parse_blocks( $content ) );
		return array(
			'content' => $count ? serialize_blocks( $blocks ) : $content,
			'buttons' => $count,
		);
	}

	/**
	 * Slug attributes of blocks => preset type, class of the slug, the flag class core adds with it and the style path
	 * of the same side.
	 */
	private const PRESET_ATTRS = array(
		'textColor'       => array( 'color', 'has-%s-color', 'has-text-color', array( 'color', 'text' ) ),
		'backgroundColor' => array( 'color', 'has-%s-background-color', 'has-background', array( 'color', 'background' ) ),
		'borderColor'     => array( 'color', 'has-%s-border-color', 'has-border-color', array( 'border', 'color' ) ),
		'fontSize'        => array( 'font-size', 'has-%s-font-size', '', array() ),
		'fontFamily'      => array( 'font-family', 'has-%s-font-family', '', array() ),
	);

	/**
	 * Content without presets the active theme lacks, such as the colors and sizes of an earlier theme: every slug
	 * attribute (textColor, backgroundColor, borderColor, fontSize, fontFamily) and every var:preset reference in style
	 * with an unknown slug goes, with its classes and inline declarations in the markup of the block, and the flag class
	 * (has-text-color, has-background, has-border-color) when no other value of that side is left. The block then takes
	 * the colors and sizes of the theme. A font size or spacing whose slug names a size (28px) takes the nearest step of the
	 * theme instead (nearest_presets()), var(--wp--preset--...) in style counts like var:preset. Token_Lint::known_presets()
	 * names the known slugs.
	 *
	 * @param string $content Block markup.
	 * @return array{content: string, presets: list<string>} Content and the removed presets as type/slug.
	 */
	public static function theme_presets( string $content ): array {
		$known = \LeitviaStudio\Lab\Token_Lint::known_presets();
		$found = array();
		$vars  = array();
		if ( ! $known ) {
			return array(
				'content' => $content,
				'presets' => array(),
			);
		}
		$unknown = static fn( string $type, string $slug ): bool => ! in_array( $slug, $known[ $type ] ?? array(), true );
		$nearest = self::nearest_presets();
		$renames = array();
		$strip   = static function ( $value ) use ( &$strip, &$vars, &$found, &$renames, $unknown, $nearest ) {
			if ( is_array( $value ) ) {
				foreach ( $value as $key => $item ) {
					$item = $strip( $item );
					if ( null === $item ) {
						unset( $value[ $key ] );
					} else {
						$value[ $key ] = $item;
					}
				}
				return array() === $value ? null : $value;
			}
			// var:preset|type|slug as the editor saves it, or the custom property var(--wp--preset--type--slug) of older content.
			if ( is_string( $value ) && preg_match( '/^(?:var:preset\|([a-z-]+)\|([a-z0-9-]+)|var\(--wp--preset--([a-z-]+?)--([a-z0-9-]+)\))$/', $value, $m ) ) {
				$type = '' !== $m[1] ? $m[1] : $m[3];
				$slug = '' !== $m[1] ? $m[2] : $m[4];
				if ( ! $unknown( $type, $slug ) ) {
					return $value;
				}
				$found[] = $type . '/' . $slug;
				$near    = $nearest( $type, $slug );
				if ( null !== $near ) {
					$renames[ '--wp--preset--' . $type . '--' . $slug ] = '--wp--preset--' . $type . '--' . $near;
					return '' !== $m[1] ? 'var:preset|' . $type . '|' . $near : 'var(--wp--preset--' . $type . '--' . $near . ')';
				}
				$vars[] = '--wp--preset--' . $type . '--' . $slug;
				return null;
			}
			return $value;
		};
		$walk    = static function ( array $blocks ) use ( &$walk, &$found, &$vars, &$renames, $unknown, $strip, $nearest ): array {
			foreach ( $blocks as $index => $block ) {
				$classes = array();
				$vars    = array();
				$renames = array();
				$seen    = count( $found );
				$attrs   = (array) $block['attrs'];
				if ( isset( $attrs['style'] ) ) {
					$attrs['style'] = $strip( $attrs['style'] );
					if ( null === $attrs['style'] ) {
						unset( $attrs['style'] );
					}
				}
				foreach ( self::PRESET_ATTRS as $attr => [ $type, $class ] ) {
					$slug = $attrs[ $attr ] ?? null;
					if ( ! is_string( $slug ) || ! $unknown( $type, $slug ) ) {
						continue;
					}
					$found[] = $type . '/' . $slug;
					$near    = $nearest( $type, $slug );
					if ( null !== $near ) {
						$attrs[ $attr ]                                     = $near;
						$renames[ sprintf( $class, $slug ) ]                = sprintf( $class, $near );
						$renames[ '--wp--preset--' . $type . '--' . $slug ] = '--wp--preset--' . $type . '--' . $near;
						continue;
					}
					unset( $attrs[ $attr ] );
					$classes[] = sprintf( $class, $slug );
				}
				// $strip fills $vars by reference, so a grown $found tells that this block lost a preset.
				if ( count( $found ) > $seen ) {
					// The flag class of a side goes once no slug and no style value of that side is left.
					$gradient = isset( $attrs['gradient'] ) || isset( $attrs['style']['color']['gradient'] );
					foreach ( self::PRESET_ATTRS as $attr => [ , , $flag, $side ] ) {
						if ( $side && ! isset( $attrs[ $attr ] ) && ! isset( $attrs['style'][ $side[0] ][ $side[1] ] ) && ! ( 'has-background' === $flag && $gradient ) ) {
							$classes[] = $flag;
						}
					}
					$block['attrs'] = $attrs;
					foreach ( (array) $block['innerContent'] as $key => $chunk ) {
						if ( is_string( $chunk ) ) {
							$block['innerContent'][ $key ] = self::without_presets( strtr( $chunk, $renames ), $classes, $vars );
						}
					}
					$block['innerHTML'] = implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) );
				}
				$block['innerBlocks'] = $walk( (array) $block['innerBlocks'] );
				$blocks[ $index ]     = $block;
			}
			return $blocks;
		};
		$blocks  = $walk( parse_blocks( $content ) );
		return array(
			'content' => $found ? serialize_blocks( $blocks ) : $content,
			'presets' => array_values( array_unique( $found ) ),
		);
	}

	/**
	 * The size step of the active theme next to a missing font size or spacing preset whose slug names a size, such as
	 * 28px, 1-5rem or 40 (px): the step whose largest value (the end of a fluid clamp()) lies nearest. null for other
	 * types, slugs without a size and steps without a readable one; such presets go as before.
	 *
	 * @return \Closure(string, string): ?string
	 */
	private static function nearest_presets(): \Closure {
		$px    = static function ( string $size ): ?float {
			preg_match_all( '/(\d+(?:\.\d+)?)(px|rem|em)?/', $size, $all, PREG_SET_ORDER );
			$last = end( $all );
			return $last ? (float) $last[1] * ( in_array( $last[2] ?? '', array( 'rem', 'em' ), true ) ? 16 : 1 ) : null;
		};
		$steps = array();
		foreach ( array(
			'font-size' => array( 'typography', 'fontSizes' ),
			'spacing'   => array( 'spacing', 'spacingSizes' ),
		) as $type => $path ) {
			foreach ( (array) wp_get_global_settings( $path ) as $origin ) {
				foreach ( is_array( $origin ) ? $origin : array() as $preset ) {
					$size = isset( $preset['slug'], $preset['size'] ) && is_string( $preset['size'] ) ? $px( $preset['size'] ) : null;
					if ( null !== $size ) {
						$steps[ $type ][ (string) $preset['slug'] ] = $size;
					}
				}
			}
		}
		return static function ( string $type, string $slug ) use ( $steps, $px ): ?string {
			if ( empty( $steps[ $type ] ) || ! preg_match( '/^(\d+(?:-\d+)?)(px|rem|em)?$/', $slug, $m ) ) {
				return null;
			}
			$want = $px( str_replace( '-', '.', $m[1] ) . ( $m[2] ?? '' ) );
			$best = null;
			foreach ( $steps[ $type ] as $step => $size ) {
				if ( null === $best || abs( $size - $want ) < abs( $steps[ $type ][ $best ] - $want ) ) {
					$best = (string) $step;
				}
			}
			return $best;
		};
	}

	/**
	 * Markup without the classes and without the inline declarations that use one of the custom properties.
	 *
	 * @param string   $html    Markup of a block.
	 * @param string[] $classes Classes to remove.
	 * @param string[] $vars    Custom properties of unknown presets, such as --wp--preset--color--old.
	 */
	private static function without_presets( string $html, array $classes, array $vars ): string {
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			foreach ( $classes as $name ) {
				$tags->remove_class( $name );
			}
			$style = $tags->get_attribute( 'style' );
			if ( ! is_string( $style ) || ! $vars ) {
				continue;
			}
			$kept = array_filter( array_map( 'trim', explode( ';', $style ) ), static fn( string $rule ): bool => '' !== $rule && ! array_filter( $vars, static fn( string $property ): bool => str_contains( $rule, 'var(' . $property . ')' ) ) );
			if ( $kept ) {
				$tags->set_attribute( 'style', implode( ';', $kept ) );
			} else {
				$tags->remove_attribute( 'style' );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Content whose query loops end each card with a read more link (theme standard): every core/post-template without a
	 * core/read-more inside gets one as last block of its card, the one group of the post template, else of the post
	 * template itself. Only loops built as cards count: a featured image, an excerpt or one group as the card. A list of
	 * titles (title and date only, or a block of an add-on with the attribute display list, a row with the linked title)
	 * stays as it is, its title is the link.
	 * With block (ID or path ID of a core/query or its post template) only that loop changes, also a list of titles.
	 *
	 * @param string $content Block markup.
	 * @param string $text    Words of the link, '' for those of core.
	 * @param string $block   ID or path ID of one loop, '' for all.
	 * @return array{content: string, loops: int} The content and the number of loops changed.
	 */
	public static function teaser_read_more( string $content, string $text, string $block = '' ): array {
		$count = 0;
		$has   = static function ( array $blocks ) use ( &$has ): bool {
			foreach ( $blocks as $block ) {
				if ( 'core/read-more' === $block['blockName'] || $has( (array) $block['innerBlocks'] ) ) {
					return true;
				}
			}
			return false;
		};
		$add   = static function ( array $block ) use ( $text ): array {
			$block['innerBlocks'][] = array(
				'blockName'    => 'core/read-more',
				'attrs'        => '' !== $text ? array( 'content' => $text ) : array(),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			);

			$inner = (array) $block['innerContent'];
			$last  = array_key_last( $inner );
			// Before the closing markup of the card, if it has any.
			if ( null !== $last && is_string( $inner[ $last ] ) ) {
				array_splice( $inner, (int) $last, 0, array( "\n", null ) );
			} else {
				$inner[] = null;
			}
			$block['innerContent'] = $inner;
			return $block;
		};
		// A block named, or with the name '' any block that shows itself as a row of a list (attribute display list).
		$find = static function ( array $blocks, string $name ) use ( &$find ): bool {
			foreach ( $blocks as $inner ) {
				if ( '' === $name ? 'list' === ( $inner['attrs']['display'] ?? '' ) : $name === $inner['blockName'] ) {
					return true;
				}
				if ( $find( (array) $inner['innerBlocks'], $name ) ) {
					return true;
				}
			}
			return false;
		};
		$card = static function ( array $template ) use ( $find ): bool {
			$inner = (array) $template['innerBlocks'];
			if ( $find( $inner, '' ) ) {
				return false;
			}
			$kids = array_values( array_filter( $inner, static fn( array $child ): bool => null !== $child['blockName'] ) );
			return ( 1 === count( $kids ) && 'core/group' === $kids[0]['blockName'] ) || $find( $inner, 'core/post-featured-image' ) || $find( $inner, 'core/post-excerpt' );
		};
		$walk = static function ( array $blocks, bool $all ) use ( &$walk, &$count, $has, $add, $card ): array {
			foreach ( $blocks as $i => $block ) {
				if ( 'core/post-template' === $block['blockName'] && ! $has( (array) $block['innerBlocks'] ) && ( $all || $card( $block ) ) ) {
					$cards = array_keys( array_filter( (array) $block['innerBlocks'], static fn( array $child ): bool => null !== $child['blockName'] ) );
					if ( 1 === count( $cards ) && 'core/group' === $block['innerBlocks'][ $cards[0] ]['blockName'] ) {
						$block['innerBlocks'][ $cards[0] ] = $add( $block['innerBlocks'][ $cards[0] ] );
					} else {
						$block = $add( $block );
					}
					$blocks[ $i ] = $block;
					++$count;
					continue;
				}
				$blocks[ $i ]['innerBlocks'] = $walk( (array) $block['innerBlocks'], $all );
			}
			return $blocks;
		};
		if ( '' === $block ) {
			$blocks = $walk( parse_blocks( $content ), false );
		} else {
			$found  = false;
			$blocks = self::map(
				parse_blocks( $content ),
				$block,
				'p:',
				static fn( array $loop ): array => in_array( $loop['blockName'], array( 'core/query', 'core/post-template' ), true ) ? $walk( array( $loop ), true )[0] : $loop,
				$found
			);
		}
		return array(
			'content' => $count ? serialize_blocks( $blocks ) : $content,
			'loops'   => $count,
		);
	}

	/**
	 * Block with a new effect on scroll: leitviaAnimation (none or null removes it) and leitviaMotion (null removes it)
	 * in the block comment, in the order the editor saves them; the markup stays as it is.
	 *
	 * @param array<string, mixed> $block  Parsed block.
	 * @param array<string, mixed> $attrs  leitviaAnimation and/or leitviaMotion.
	 * @param array<string, mixed> $target Target.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function animation( array $block, array $attrs, array $target ) {
		$name   = (string) $block['blockName'];
		$schema = \WP_Block_Type_Registry::get_instance()->get_registered( $name )->attributes ?? array();
		if ( ! isset( $schema['leitviaAnimation'] ) ) {
			return self::invalid( 'attributes', __( 'This block takes no effect on scroll.', 'leitvia-studio' ), $target, 'leitvia/list-blocks' );
		}
		foreach ( $attrs as $key => $value ) {
			if ( null === $value ) {
				continue;
			}
			if ( ! isset( $schema[ $key ] ) ) {
				return self::invalid( 'attributes', __( 'This block takes no hover effect.', 'leitvia-studio' ), $target, 'leitvia/list-blocks' );
			}
			$valid = rest_validate_value_from_schema( $value, array_diff_key( (array) $schema[ $key ], array( 'default' => true ) ), (string) $key );
			if ( is_wp_error( $valid ) ) {
				return self::invalid( 'attributes', $valid->get_error_message(), $target, 'leitvia/list-blocks' );
			}
		}
		$block['attrs'] = \LeitviaStudio\Blocks\Animation::with_attrs( $name, (array) $block['attrs'], $attrs );
		return $block;
	}

	/**
	 * Block with a new position (POSITION_ATTRIBUTES): the attributes in the comment and the custom properties in the
	 * style of its first element, as the editor saves them.
	 *
	 * @param array<string, mixed>  $block    Parsed block.
	 * @param array<string, mixed>  $attrs    New attribute values, numbers from 0 to 100.
	 * @param array<string, string> $position Custom property by attribute.
	 * @param array<string, mixed>  $target   Target.
	 * @param \WP_Error             $rebuild  Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function position( array $block, array $attrs, array $position, array $target, \WP_Error $rebuild ) {
		$tags  = new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) );
		$style = $tags->next_tag() ? $tags->get_attribute( 'style' ) : null;
		if ( ! is_string( $style ) ) {
			return $rebuild;
		}
		foreach ( $attrs as $key => $value ) {
			if ( $value < 0 || $value > 100 ) {
				/* translators: %s: attribute name. */
				return self::invalid( 'attributes', sprintf( __( 'The attribute %s is a position in percent from 0 to 100.', 'leitvia-studio' ), $key ), $target );
			}
			$style = preg_replace( '/(^|;)\s*' . preg_quote( $position[ $key ], '/' ) . ':[^;]*/', '${1}' . $position[ $key ] . ':' . $value . '%', $style, 1, $count );
			if ( null === $style || 1 !== $count ) {
				return $rebuild;
			}
		}
		$tags->set_attribute( 'style', (string) $style );
		$block['innerContent'][0] = $tags->get_updated_html();
		$block['attrs']           = $attrs + (array) $block['attrs'];
		return $block;
	}

	/**
	 * Heading with a new level: the tag name of its element and the attribute level, left out at 2 as the editor saves
	 * it.
	 *
	 * @param array<string, mixed> $block   Parsed heading block.
	 * @param int                  $level   Level 1 to 6.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function level( array $block, int $level, \WP_Error $rebuild ) {
		$html = (string) ( $block['innerContent'][0] ?? '' );
		$new  = preg_replace( '#^(\s*<h)[1-6](\b.*</h)[1-6](>\s*)$#s', '${1}' . $level . '${2}' . $level . '${3}', $html, 1, $count );
		if ( 1 !== count( (array) $block['innerContent'] ) || 1 !== $count ) {
			return $rebuild;
		}
		$block['innerContent'][0] = $new;
		unset( $block['attrs']['level'] );
		$block['attrs'] += 2 === $level ? array() : array( 'level' => $level );
		return $block;
	}

	/**
	 * List with numbers (ol, ordered true) or bullets (ul): the tag of its element swaps at the start of its first and
	 * the end of its last piece of markup, the items stay; ordered false leaves the comment as the editor saves it.
	 *
	 * @param array<string, mixed> $block   Parsed list block.
	 * @param bool                 $ordered Whether the list is numbered.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function ordered( array $block, bool $ordered, \WP_Error $rebuild ) {
		$content = (array) $block['innerContent'];
		$last    = count( $content ) - 1;
		$tag     = $ordered ? 'ol' : 'ul';
		$opened  = 0;
		$closed  = 0;
		if ( is_string( $content[0] ?? null ) ) {
			$content[0] = (string) preg_replace( '#^(\s*<)[ou]l\b#', '${1}' . $tag, $content[0], 1, $opened );
		}
		if ( $last >= 0 && is_string( $content[ $last ] ) ) {
			$content[ $last ] = (string) preg_replace( '#</[ou]l>(\s*)$#', '</' . $tag . '>${1}', $content[ $last ], 1, $closed );
		}
		if ( 1 !== $opened || 1 !== $closed ) {
			return $rebuild;
		}
		$block['innerContent'] = $content;
		unset( $block['attrs']['ordered'] );
		$block['attrs'] = ( $ordered ? array( 'ordered' => true ) : array() ) + (array) $block['attrs'];
		return $block;
	}

	/**
	 * Block and its own markup with a new image from the media library: attachment ID, URL, alt text and the class
	 * wp-image-<ID> as the editor saves them; metadata.leitviaDecorative marks an image with empty alt on purpose. An alt
	 * text takes the decorative mark of the editor away, see described().
	 *
	 * @param array<string, mixed> $block  Parsed block.
	 * @param string               $html   Own markup before the inner blocks.
	 * @param array<string, mixed> $image  id, alt, decorative.
	 * @param array<string, mixed> $target Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array{0: array<string, mixed>, 1: string}|\WP_Error
	 */
	private static function image( array $block, string $html, array $image, array $target, \WP_Error $rebuild ) {
		$id         = (int) ( $image['id'] ?? 0 );
		$decorative = ! empty( $image['decorative'] );
		if ( ! wp_attachment_is_image( $id ) || ! Scope::readable( $id ) ) {
			return self::invalid( 'image', __( 'The image is not in the media library. Add it with leitvia/add-media first.', 'leitvia-studio' ), $target, 'leitvia/add-media' );
		}
		// Without alt the image keeps the alt text of the media library; an empty alt counts only as decorative.
		$alt = $decorative ? '' : trim( (string) ( $image['alt'] ?? get_post_meta( $id, '_wp_attachment_image_alt', true ) ) );
		if ( '' === $alt && ! $decorative ) {
			return self::invalid( 'alt_text', __( 'Give the image an alt text that describes it, or mark it as decorative.', 'leitvia-studio' ), $target );
		}
		$cover = 'core/cover' === $block['blockName'];
		$url   = $cover ? wp_get_attachment_url( $id ) : wp_get_attachment_image_url( $id, (string) ( $block['attrs']['sizeSlug'] ?? 'full' ) );
		$tags  = self::processor( $html );
		if ( ! $url || ! $tags->next_tag( 'img' ) ) {
			return $rebuild;
		}
		// The same image keeps its file as it stands (path, size), so that a new alt text does not swap it.
		$old = $cover ? ( $block['attrs']['url'] ?? '' ) : $tags->get_attribute( 'src' );
		$url = (int) ( $block['attrs']['id'] ?? 0 ) === $id && is_string( $old ) && '' !== $old ? $old : $url;
		foreach ( $tags->class_list() as $class ) {
			if ( preg_match( '/^wp-image-\d+$/', $class ) ) {
				$tags->remove_class( $class );
			}
		}
		$tags->add_class( 'wp-image-' . $id );
		$tags->set_attribute( 'src', $url );
		$tags->set_attribute( 'alt', $alt );
		$attrs       = array( 'id' => $id ) + (array) $block['attrs'];
		$attrs['id'] = $id;
		if ( $cover ) {
			// The cover keeps url and alt in the comment; alt is left out at its default, as the editor does.
			$attrs['url'] = $url;
			unset( $attrs['alt'] );
			$attrs += '' !== $alt ? array( 'alt' => $alt ) : array();
		}
		$meta = is_array( $attrs['metadata'] ?? null ) ? $attrs['metadata'] : array();
		unset( $meta['leitviaDecorative'] );
		$meta += $decorative ? array( 'leitviaDecorative' => true ) : array();
		unset( $attrs['metadata'] );
		$attrs         += $meta ? array( 'metadata' => $meta ) : array();
		$block['attrs'] = $attrs;
		return $decorative ? array( $block, $tags->get_updated_html() ) : self::described( $block, $tags->get_updated_html() );
	}

	/**
	 * An image block and its own markup without the marks of a decorative image, for one that has an alt text now:
	 * metadata.leitviaDecorative, and isDecorative of the editor with the role none it saves on the img, which would
	 * keep the image from screen readers whatever the alt text says.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @param string               $html  Own markup of the block or its part before the inner blocks.
	 * @return array{0: array<string, mixed>, 1: string}
	 */
	public static function described( array $block, string $html ): array {
		unset( $block['attrs']['isDecorative'], $block['attrs']['metadata']['leitviaDecorative'] );
		if ( array() === ( $block['attrs']['metadata'] ?? null ) ) {
			unset( $block['attrs']['metadata'] );
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag( array( 'tag_name' => 'img' ) ) && in_array( $tags->get_attribute( 'role' ), array( 'none', 'presentation' ), true ) ) {
			$tags->remove_attribute( 'role' );
		}
		return array( $block, $tags->get_updated_html() );
	}

	/**
	 * Video block with a video of the media library: the video element as the editor saves it, with controls, preload
	 * none, the URL as src and the poster, and the attachment ID in the comment. The poster is an image of the library,
	 * without one the featured image of the video; a video without either shows none. A block without a video element,
	 * as patterns ship it, gets one at the start of its figure. Playback flags and text tracks of the element stay.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param array<string, mixed> $video   id, poster.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function video( array $block, array $video, array $target, \WP_Error $rebuild ) {
		$id  = (int) ( $video['id'] ?? 0 );
		$src = wp_attachment_is( 'video', $id ) && Scope::readable( $id ) ? (string) wp_get_attachment_url( $id ) : '';
		if ( '' === $src ) {
			return self::invalid( 'video', __( 'The video is not in the media library. Add it with leitvia/add-media first.', 'leitvia-studio' ), $target, 'leitvia/add-media' );
		}
		$image = (int) ( $video['poster'] ?? get_post_thumbnail_id( $id ) );
		if ( isset( $video['poster'] ) && ( ! wp_attachment_is_image( $image ) || ! Scope::readable( $image ) ) ) {
			return self::invalid( 'poster', __( 'The poster must be the ID of an image of the media library.', 'leitvia-studio' ), $target, 'leitvia/list-media' );
		}
		$poster = $image ? (string) wp_get_attachment_url( $image ) : '';
		$html   = (string) ( $block['innerContent'][0] ?? '' );
		$tags   = self::processor( $html );
		$flags  = array();
		$inner  = '';
		if ( $tags->next_tag( 'video' ) ) {
			foreach ( array( 'autoplay', 'loop', 'muted', 'playsinline' ) as $flag ) {
				$flags[ $flag ] = null !== $tags->get_attribute( $flag ) ? ' ' . $flag : '';
			}
			$range = $tags->inner_range();
			if ( ! $range || '</video>' !== substr( $html, $range[0] + $range[1], 8 ) ) {
				return $rebuild;
			}
			$inner = substr( $html, $range[0], $range[1] );
			$from  = $range[2];
			$html  = substr_replace( $html, '', $from, $range[0] + $range[1] + 8 - $from );
		} else {
			$tags  = self::processor( $html );
			$range = $tags->next_tag( 'figure' ) ? $tags->inner_range() : null;
			if ( ! $range ) {
				return $rebuild;
			}
			$from = $range[0];
		}
		// The order of the attributes is the one the editor saves.
		$element                  = '<video' . ( $flags['autoplay'] ?? '' ) . ' controls' . ( $flags['loop'] ?? '' ) . ( $flags['muted'] ?? '' )
			. ( '' !== $poster ? ' poster="' . esc_url( $poster ) . '"' : '' ) . ' preload="none" src="' . esc_url( $src ) . '"' . ( $flags['playsinline'] ?? '' ) . '>' . $inner . '</video>';
		$block['innerContent'][0] = substr_replace( $html, $element, $from, 0 );
		$block['attrs']           = self::place( 'core/video', (array) $block['attrs'], 'id', $id );
		return $block;
	}

	/**
	 * Audio block with an audio file of the media library: the audio element as the editor saves it, with controls,
	 * the URL as src and preload none, and the attachment ID in the comment. A block without an audio element (a new
	 * one from CORE_INSERTS) gets one at the start of its figure. Autoplay and loop of the element stay.
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param array<string, mixed> $audio   id.
	 * @param array<string, mixed> $target  Target.
	 * @param \WP_Error            $rebuild Rejection for static markup.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function audio( array $block, array $audio, array $target, \WP_Error $rebuild ) {
		$id  = (int) ( $audio['id'] ?? 0 );
		$src = wp_attachment_is( 'audio', $id ) && Scope::readable( $id ) ? (string) wp_get_attachment_url( $id ) : '';
		if ( '' === $src ) {
			return self::invalid( 'video', __( 'The audio file is not in the media library. Add it with leitvia/add-media first (MP3, M4A or WAV).', 'leitvia-studio' ), $target, 'leitvia/add-media' );
		}
		if ( isset( $audio['poster'] ) ) {
			return self::invalid( 'poster', __( 'An audio file takes no poster.', 'leitvia-studio' ), $target );
		}
		$html  = (string) ( $block['innerContent'][0] ?? '' );
		$tags  = self::processor( $html );
		$flags = array();
		if ( $tags->next_tag( 'audio' ) ) {
			foreach ( array( 'autoplay', 'loop' ) as $flag ) {
				$flags[ $flag ] = null !== $tags->get_attribute( $flag ) ? ' ' . $flag : '';
			}
			$range = $tags->inner_range();
			if ( ! $range || '</audio>' !== substr( $html, $range[0] + $range[1], 8 ) ) {
				return $rebuild;
			}
			$from = $range[2];
			$html = substr_replace( $html, '', $from, $range[0] + $range[1] + 8 - $from );
		} else {
			$tags  = self::processor( $html );
			$range = $tags->next_tag( 'figure' ) ? $tags->inner_range() : null;
			if ( ! $range ) {
				return $rebuild;
			}
			$from = $range[0];
		}
		// The order of the attributes is the one the editor saves.
		$element                  = '<audio controls src="' . esc_url( $src ) . '"' . ( $flags['autoplay'] ?? '' ) . ( $flags['loop'] ?? '' ) . ' preload="none"></audio>';
		$block['innerContent'][0] = substr_replace( $html, $element, $from, 0 );
		$block['attrs']           = self::place( 'core/audio', (array) $block['attrs'], 'id', $id );
		return $block;
	}

	/**
	 * A link sent by an agent or a recipe, sanitized. A root-relative path such as /services/ is relative to the site:
	 * on a site below a path (a subdirectory network, an installation in a folder) it gets that path in front, unless
	 * it starts with it already. Empty when the URL is not valid.
	 *
	 * @param string $url URL.
	 */
	public static function url( string $url ): string {
		$url  = esc_url_raw( trim( $url ) );
		$home = self::home_path();
		if ( '' === $home || ! str_starts_with( $url, '/' ) || str_starts_with( $url, '//' ) || 1 === preg_match( '#^' . preg_quote( $home, '#' ) . '(?:[/?\#]|$)#', $url ) ) {
			return $url;
		}
		return $home . $url;
	}

	/**
	 * Pattern markup with its root-relative links (href="/services/") fixed the way url() fixes a single link: on a site
	 * below a path they get that path in front, unless they start with it already (followed by /, ?, # or the end).
	 * Protocol-relative and absolute links stay. Used wherever a pattern from the registry goes into a page, a
	 * template part or an answer, so pattern files keep writing links from the root.
	 *
	 * @param string $html Markup.
	 */
	public static function links( string $html ): string {
		$home = self::home_path();
		if ( '' === $home ) {
			return $html;
		}
		return (string) preg_replace( '#\bhref="(?!//)(?!' . preg_quote( $home, '#' ) . '[/?\#"])(?=/)#', 'href="' . esc_attr( $home ), $html );
	}

	/**
	 * Markup of a registered pattern with links() applied, '' when there is no such pattern. Every way a pattern from
	 * the registry goes into a page, a template, a template part or an answer reads it here.
	 *
	 * @param string $name Pattern name.
	 */
	public static function pattern_content( string $name ): string {
		return self::links( (string) ( \WP_Block_Patterns_Registry::get_instance()->get_registered( $name )['content'] ?? '' ) );
	}

	/**
	 * Path of the site below its domain without trailing slash, empty at the root.
	 */
	private static function home_path(): string {
		return untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	}

	/**
	 * Rejection leitvia_invalid_input.
	 *
	 * @param string               $reason       Reason.
	 * @param string               $message      Message with the fix.
	 * @param array<string, mixed> $target       Target.
	 * @param string               $next_ability Next ability.
	 * @param array<string, mixed> $extra        Further data that helps to fix the call, such as the allowed values.
	 */
	public static function invalid( string $reason, string $message, array $target = array(), string $next_ability = '', array $extra = array() ): \WP_Error {
		return Rejection::make( 'leitvia_invalid_input', $message, 422, $reason, $target, $next_ability, 'once', $extra );
	}

	/**
	 * Markup without the spaces remove_attribute() leaves in a tag (<img >, <img   class>, <span class="…" >,
	 * class="a"  style). KSES closed them up before WordPress 7.2; its HTML API parser keeps them, so a stored tag
	 * would keep a double space.
	 *
	 * @param string $html Markup from WP_HTML_Tag_Processor::get_updated_html().
	 */
	public static function closed_up( string $html ): string {
		return (string) preg_replace( array( '#<([a-z][^\s/>]*)\s+(/?)>#i', '#<([a-z][^\s/>]*)\s{2,}#i', '#"\s+>#', '#(<[a-z][^<>]*?")\s{2,}(?=[a-z-]+[=\s/>])#i' ), array( '<$1$2>', '<$1 ', '">', '$1 ' ), $html );
	}

	/**
	 * A rejection of attributes with the block it concerns in front of its message: block name, block ID and the
	 * attributes sent, so a call that edits many blocks (compose-page, update-template-part, update-content) shows which
	 * one failed. Other rejections stay as they are.
	 *
	 * @param \WP_Error    $error Rejection.
	 * @param string       $name  Block name.
	 * @param string       $id    Block ID, '' for a new block.
	 * @param array<mixed> $keys  Attributes sent.
	 */
	private static function named( \WP_Error $error, string $name, string $id, array $keys ): \WP_Error {
		$data = (array) $error->get_error_data();
		if ( 'attributes' !== ( $data['reason'] ?? '' ) ) {
			return $error;
		}
		$keys  = implode( ', ', array_map( 'strval', $keys ) );
		$where = '' !== $id
			/* translators: 1: block name, such as core/group, 2: block ID, 3: attribute names, 4: what is wrong. */
			? sprintf( __( 'Block %1$s %2$s, attributes %3$s: %4$s', 'leitvia-studio' ), $name, $id, $keys, $error->get_error_message() )
			/* translators: 1: block name, such as core/group, 2: attribute names, 3: what is wrong. */
			: sprintf( __( 'Block %1$s, attributes %2$s: %3$s', 'leitvia-studio' ), $name, $keys, $error->get_error_message() );
		return new \WP_Error( $error->get_error_code(), $where, $data );
	}

	/**
	 * Message for attributes a block does not take, all of the call at once, with the attributes it takes.
	 *
	 * @param string       $name    Block name.
	 * @param array<mixed> $keys    Attributes sent the block does not take.
	 * @param array<mixed> $allowed Attributes the block takes here.
	 */
	private static function no_attribute( string $name, array $keys, array $allowed ): string {
		$allowed = array_values( array_diff( array_map( 'strval', $allowed ), array( 'lock', 'metadata', 'className' ) ) );
		$key     = implode( ', ', array_map( 'strval', $keys ) );
		$message = $allowed
			/* translators: 1: block name, 2: attribute names, 3: list of attribute names. */
			? sprintf( __( '%1$s takes no attribute %2$s here. It takes %3$s, besides a block style as className and the effect on scroll (leitvia/list-blocks).', 'leitvia-studio' ), $name, $key, implode( ', ', $allowed ) )
			/* translators: 1: block name, 2: attribute names. */
			: sprintf( __( '%1$s takes no attribute %2$s here, only a block style as className and the effect on scroll (leitvia/list-blocks).', 'leitvia-studio' ), $name, $key );
		return in_array( 'metadata', $keys, true ) ? $message . ' ' . __( 'Studio keeps metadata itself: leave it out.', 'leitvia-studio' ) : $message;
	}

	/**
	 * Message for a value the schema of an attribute refuses. Core names one wrong property without its place; this
	 * names every property that does not belong, with its path, and the ones the object takes.
	 *
	 * @param mixed                $value  Value sent.
	 * @param array<string, mixed> $schema Schema of the value.
	 * @param string               $path   Path of the value, such as style[spacing].
	 * @param \WP_Error            $error  Error of core.
	 */
	private static function schema_message( $value, array $schema, string $path, \WP_Error $error ): string {
		$found = self::extra_properties( $value, $schema, $path );
		return $found ? implode( ' ', $found ) : $error->get_error_message();
	}

	/**
	 * One sentence per object in a value, through objects and lists, that has properties its schema does not take.
	 *
	 * @param mixed                $value  Value sent.
	 * @param array<string, mixed> $schema Schema of the value.
	 * @param string               $path   Path of the value.
	 * @return list<string>
	 */
	public static function extra_properties( $value, array $schema, string $path ): array {
		if ( is_array( $value ) && array_is_list( $value ) && is_array( $schema['items'] ?? null ) ) {
			$found = array();
			foreach ( $value as $index => $item ) {
				$found = array_merge( $found, self::extra_properties( $item, $schema['items'], $path . '[' . $index . ']' ) );
			}
			return $found;
		}
		$properties = (array) ( $schema['properties'] ?? array() );
		if ( ! is_array( $value ) || ! $properties ) {
			return array();
		}
		$extra = false === ( $schema['additionalProperties'] ?? true ) ? array_keys( array_diff_key( $value, $properties ) ) : array();
		$found = $extra
			/* translators: 1: path of an object, such as style[spacing], 2: names of properties, 3: names of properties. */
			? array( sprintf( __( '%1$s takes no %2$s. It takes %3$s.', 'leitvia-studio' ), $path, implode( ', ', $extra ), implode( ', ', array_keys( $properties ) ) ) )
			: array();
		foreach ( array_intersect_key( $value, $properties ) as $key => $child ) {
			$found = array_merge( $found, self::extra_properties( $child, (array) $properties[ $key ], $path . '[' . $key . ']' ) );
		}
		return $found;
	}

	/**
	 * Attributes update-block and the other edits take on a block besides those of the block catalog: the settings of
	 * CORE_ATTRIBUTES or of a media block, the presets, align, textAlign and the space above and below, each with its
	 * schema. For the message of a refused attribute and for the core blocks in leitvia/list-blocks.
	 *
	 * @param array<string, mixed> $block  Parsed block; blockName is enough.
	 * @param bool                 $header Whether the block is in a header template part.
	 * @return array<string, array<string, mixed>>
	 */
	public static function accepts( array $block, bool $header = false ): array {
		$block += array(
			'attrs'        => array(),
			'innerContent' => array(),
		);
		$name   = (string) $block['blockName'];
		$one_of = static fn( array $values ): array => array(
			'type' => array( 'string', 'null' ),
			'enum' => array_merge( array_values( $values ), array( null ) ),
		);
		$own    = in_array( $name, self::MEDIA_BLOCKS, true ) ? array_diff_key( self::media_schema( $name ), array( 'className' => true ) ) : array();
		$own   += (array) self::core_attributes( $name ) + array_map( $one_of, self::presets( $block, $header ) );
		$aligns = self::aligns( $name );
		if ( $aligns ) {
			$own += array( 'align' => $one_of( $aligns ) );
		}
		if ( in_array( $name, array( 'core/heading', 'core/paragraph' ), true ) ) {
			$own += array(
				'textAlign' => $one_of( array( 'left', 'center', 'right' ) ),
				'style'     => array(
					'type'        => array( 'object', 'null' ),
					'description' => '{"typography": {"fontWeight": "600"}}',
				),
			);
		}
		if ( 'core/button' === $name ) {
			$own += array(
				'backgroundColor' => $one_of( array_keys( self::BUTTON_PAIRS ) ),
				'textColor'       => $one_of( array_values( self::BUTTON_PAIRS ) ),
			);
		}
		if ( self::takes_margin( $block ) ) {
			$own += array(
				'style' => array(
					'type'        => array( 'object', 'null' ),
					'description' => '{"spacing": {"margin": {"top": "var:preset|spacing|s"}}}',
				),
			);
		}
		return $own;
	}

	/**
	 * Message for a className a block does not take: its block styles, and the blocks that have the style when another
	 * block has it, such as Media right of core/columns sent to the group around them.
	 *
	 * @param string $name Block name.
	 * @param string $sent Class sent.
	 */
	private static function no_style( string $name, string $sent ): string {
		$sent   = trim( $sent );
		$style  = (string) preg_replace( '/^is-style-/', '', $sent );
		$owners = array();
		foreach ( \WP_Block_Styles_Registry::get_instance()->get_all_registered() as $block => $styles ) {
			if ( '' !== $style && $block !== $name && isset( $styles[ $style ] ) ) {
				$owners[] = $block;
			}
		}
		$own  = array_map( static fn( string $own ): string => 'is-style-' . $own, self::styles( $name ) );
		$list = $own ? implode( ', ', $own ) : __( 'none', 'leitvia-studio' );
		if ( $owners ) {
			/* translators: 1: block style, such as media-right, 2: block names, 3: block name, 4: list of block styles. */
			return sprintf( __( 'is-style-%1$s is a block style of %2$s, not of %3$s: set className on that block inside the section (its ID in leitvia/get-page-outline). %3$s takes the block styles %4$s.', 'leitvia-studio' ), $style, implode( ', ', $owners ), $name, $list );
		}
		/* translators: 1: class sent, 2: block name, 3: list of block styles. */
		return sprintf( __( '%2$s has no block style %1$s. className takes block styles as is-style-<name>, separated by spaces; %2$s takes %3$s.', 'leitvia-studio' ), '' !== $sent ? $sent : '""', $name, $list );
	}

	/**
	 * A tag processor that can tell where the content of the current element lies.
	 *
	 * @param string $html Markup.
	 * @return mixed A WP_HTML_Tag_Processor with inner_range(); an anonymous class has no name to declare.
	 */
	public static function processor( string $html ) {
		return new class( $html ) extends \WP_HTML_Tag_Processor {

			/**
			 * Byte offset and length of everything between the current opener and its closer, and the offset of the
			 * opener, found with bookmarks as core's directives processor does; the cursor ends on the closer.
			 *
			 * @return array{0: int, 1: int, 2: int}|null Null when the cursor is not on an opener or the closer is not
			 *                                            in this markup.
			 */
			public function inner_range(): ?array {
				$tag = $this->get_tag();
				if ( null === $tag || $this->is_tag_closer() || ! $this->set_bookmark( 'leitvia-open' ) ) {
					return null;
				}
				$depth = 1;
				while ( $depth && $this->next_tag(
					array(
						'tag_name'    => $tag,
						'tag_closers' => 'visit',
					)
				) ) {
					$depth += $this->is_tag_closer() ? -1 : 1;
				}
				if ( $depth || ! $this->set_bookmark( 'leitvia-close' ) ) {
					return null;
				}
				$start = $this->bookmarks['leitvia-open']->start + $this->bookmarks['leitvia-open']->length;
				return array( $start, $this->bookmarks['leitvia-close']->start - $start, $this->bookmarks['leitvia-open']->start );
			}
		};
	}
}
