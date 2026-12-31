<?php
/**
 * Block catalog: every block of Studio and its add-ons with attribute schema and usage rules, for agents.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the catalog from the core block registry for the names in the Studio registry blocks, so add-on blocks
 * appear with their owner and nothing is maintained twice: title, description, category, parent, ancestor, supports,
 * attributes and allowed children come from block.json as core registered it.
 *
 * The usage rules (useWhen, avoidWhen, a11y) and the example, the saved markup of a block that keeps its content in
 * HTML, live in catalog.json next to block.json and are copied to the build by webpack. They cannot live in block.json: core would ignore an own key such as "leitvia", but the block.json schema
 * (schemas.wp.org/trunk/block.json) sets additionalProperties to false, so editors and schema checks reject it.
 */
final class Catalog {

	public const SCHEMA = 'schemas/block-catalog.schema.json';

	/**
	 * Supports keys that tell an agent what it may set on a block. Others (for example lock or __experimental keys)
	 * are left out.
	 */
	private const SUPPORTS = array( 'align', 'anchor', 'color', 'spacing', 'typography', 'dimensions', 'border', 'shadow', 'layout', 'html', 'multiple', 'reusable', 'inserter', 'interactivity' );

	/**
	 * Attributes core adds to every block or through supports. The catalog lists only the attributes of block.json;
	 * supports covers the rest.
	 */
	private const GLOBAL_ATTRIBUTES = array( 'lock', 'metadata', 'className', 'style', 'anchor', 'align', 'layout', 'backgroundColor', 'textColor', 'gradient', 'borderColor', 'fontSize', 'fontFamily', 'shadow', 'ariaLabel' );

	/**
	 * Attribute keys copied into the JSON schema of an attribute. description tells an agent when an attribute fits, for
	 * example leitviaAnimation, which Studio adds to every block (Animation::block_args()).
	 */
	private const ATTRIBUTE_KEYS = array( 'type', 'enum', 'default', 'items', 'properties', 'source', 'description' );

	/**
	 * Core blocks whose behavior Studio changes, with the change and their usage rules; attributes lists what an edit
	 * sets on a core block whose markup Studio rebuilds only in part.
	 */
	private const CORE_EXTENSIONS = array(
		'core/code'                => array(
			'extension' => 'Studio adds a "Copy code" button once scripting runs; without scripting the code stays selectable text.',
			'usage'     => array(
				'useWhen'   => 'Code, commands or configuration that readers copy. Use the block style terminal for command lines.',
				'avoidWhen' => 'Short inline code inside a sentence; use inline code formatting in the paragraph instead.',
				'a11y'      => 'The copy result is announced in a live region. Do not put the only explanation of a step into the code.',
			),
		),
		'core/embed'               => array(
			'extension' => 'While the setting consent_embeds is on, Studio replaces embeds from other hosts with a consent placeholder that names the provider and links to the content, until the visitor agrees.',
			'usage'     => array(
				'useWhen'   => 'Videos, posts or other content hosted by a third party such as YouTube or Vimeo.',
				'avoidWhen' => 'Content that can be hosted on the site itself, such as an image or a video file; use the image or video block.',
				'a11y'      => 'Give the embed a caption that says what it shows; the placeholder uses the provider name and keeps a direct link.',
			),
		),
		'core/post-featured-image' => array(
			'extension' => 'leitvia/update-block and the edits of compose-page and insert-pattern take aspectRatio (auto, 1, 4/3, 3/4, 3/2, 2/3, 16/9 or 9/16; the image is cropped to fill) and sizeSlug (an image size of the site, such as medium or large); null gives back the default of core. On the page of the post itself the theme Leitvia adds the caption of the image in the media library as figcaption.',
			'usage'     => array(
				'useWhen'   => 'The featured image of a post in a post template or in the cards of a query loop, such as 4:3 images of exhibitions.',
				'avoidWhen' => 'An image that is not the featured image of a post; use the image block.',
				'a11y'      => 'The featured image takes the alt text of the media library, so set it there with leitvia/set-alt-text; one that only repeats the title stays empty next to the title.',
			),
		),
		'core/read-more'           => array(
			'extension' => 'The call to action at the foot of a post teaser, the last block of a card in a post template, as in the teaser patterns of the theme Leitvia. The edit insert of leitvia/update-block and of compose-page adds it to an existing card, content sets its words; leitvia/add-read-more adds it to every query loop of many posts that lacks one.',
			'usage'     => array(
				'useWhen'   => 'Every card of a query loop, also one with text only, so readers see where it leads.',
				'avoidWhen' => 'Outside a post template, where there is no post to link; use a button or a text link.',
				'a11y'      => 'Core adds the post title for screen readers, so short words such as Read more stay unique. Write them without arrows or capitals.',
			),
		),
		'core/query'               => array(
			'extension' => 'Studio merges query into the settings of the block on leitvia/update-block, so perPage alone keeps the rest; the core default inherits the main query, where perPage has no effect. leitviaChildTerms true in query takes the child terms of the terms in taxQuery along, such as the subcategories of a category. namespace names the variation a query belongs to, such as my-plugin/events; edits of query or queryId need none, the block keeps it. The namespace leitvia/topic of the theme Leitvia makes a row on a category page: of the terms in its taxQuery it lists only the posts of that category and its subcategories, without the lead post of the page.',
			'usage'     => array(
				'useWhen'   => 'Lists of posts or entries that stay current on their own, such as the latest news on the front page.',
				'avoidWhen' => 'A fixed selection of content; link the pages or compose a pattern instead.',
				'a11y'      => 'Give the list a heading. Query filters and Load more need inherit false and a queryId of their own.',
			),
		),
		'core/query-no-results'    => array(
			'extension' => 'The line a query loop shows instead of its cards when nothing matches, as in the teaser patterns of the theme Leitvia: inside a core/query after its post template, with a paragraph as inner block. leitvia/update-block changes the text of that paragraph by its ID; the edit insert after the post template adds the block to a query that lacks one, with inner, such as [{"block": "core/paragraph", "text": "There are no exhibitions at the moment."}].',
			'usage'     => array(
				'useWhen'   => 'Every query loop whose list can run empty, such as current events, the posts of one category or the entries of a type.',
				'avoidWhen' => 'Outside a core/query, where it renders nothing; a loop that hides its whole section when empty, such as related posts.',
				'a11y'      => 'Say in one plain sentence that there is nothing to show and, where it helps, where to look instead; no heading of its own.',
			),
		),
		'core/group'               => array(
			'extension'  => 'A box around other blocks. leitvia/update-block and the edits of compose-page take a block style as className (such as the notice styles note, tip, warning and success), backgroundColor with a light ground of the palette (surface, surface-alt or an extra surface; ink too in a header), align, layout and the gap between its blocks (style.spacing.blockGap); the edit insert and wrap add a new group around blocks, insert also a grid of cells (layout grid, className leitvia-grid-lines for lines between them). Other settings of a group, such as its tag or fixed colors, come from a pattern.',
			'attributes' => array(
				'className'       => array(
					'type'        => 'string',
					'description' => 'A block style of core/group as is-style-<name>, and leitvia-grid-lines for lines between the cells of a grid, which stays when the block style changes (leitvia-grid-lines is-style-unframed). leitvia-hide-empty leaves the group out with its heading while no query loop in it finds a post, for a row that can run empty.',
				),
				'layout'          => array(
					'type'                 => 'object',
					'comment'              => true,
					'description'          => 'How the group lays out its blocks: {"type": "grid", "columnCount": 4} for a row of cells, with minimumColumnWidth (such as 12rem) so it wraps on narrow screens; {"type": "flex"} for a row, {"type": "constrained"} or {"type": "default"} for blocks one below the other.',
					'properties'           => array(
						'type'               => array(
							'type' => 'string',
							'enum' => array( 'default', 'constrained', 'flex', 'grid' ),
						),
						'columnCount'        => array(
							'type'    => array( 'integer', 'null' ),
							'minimum' => 1,
							'maximum' => 6,
						),
						'minimumColumnWidth' => array(
							'type'    => array( 'string', 'null' ),
							'pattern' => '^[0-9]{1,3}(\.[0-9]{1,2})?(rem|em|px)$',
						),
						'orientation'        => array(
							'type' => 'string',
							'enum' => array( 'horizontal', 'vertical' ),
						),
						'justifyContent'     => array(
							'type' => 'string',
							'enum' => array( 'left', 'center', 'right', 'space-between' ),
						),
						'flexWrap'           => array(
							'type' => 'string',
							'enum' => array( 'wrap', 'nowrap' ),
						),
					),
					'required'             => array( 'type' ),
					'additionalProperties' => false,
				),
				'style'           => array(
					'type'                 => 'object',
					'comment'              => true,
					'description'          => 'Only the gap between the blocks of the group: {"spacing": {"blockGap": "var:preset|spacing|m"}} with a spacing step of the theme (xxs to xxxl) or "0", null for the gap of the theme. On a grid of cells with leitvia-grid-lines a gap turns the cells into single cards, each with its own line; the other fixed styles of the group stay.',
					'properties'           => array(
						'spacing' => array(
							'type'                 => 'object',
							'properties'           => array(
								'blockGap' => array(
									'type'    => array( 'string', 'null' ),
									'pattern' => '^(0|var:preset\|spacing\|(xxs|xs|s|m|l|xl|xxl|xxxl))$',
								),
							),
							'required'             => array( 'blockGap' ),
							'additionalProperties' => false,
						),
					),
					'required'             => array( 'spacing' ),
					'additionalProperties' => false,
				),
				'backgroundColor' => array(
					'type'        => 'string',
					'description' => 'A light ground: surface, surface-alt or an extra surface of the token set (surface-extra-<name>); ink too in a header. Only on a group without a fixed or dark ground.',
				),
				'align'           => array(
					'type' => 'string',
					'enum' => array( 'wide', 'full' ),
				),
				'leitviaLang'     => array(
					'type'        => 'string',
					'comment'     => true,
					'description' => 'The language of this part when it differs from the page, a BCP 47 tag such as de or en-GB; it becomes lang on the group (WCAG 3.1.2), null removes it. Blocks without a group of their own get one with the edit wrap, without className and with attributes {"leitviaLang": "de"}.',
				),
			),
			'usage'      => array(
				'useWhen'   => 'A notice box, or blocks that belong together inside a section.',
				'avoidWhen' => 'A whole section of a page; compose it from a pattern.',
				'a11y'      => 'A box that only looks different says nothing to screen readers: start it with a heading or a word such as Note when it matters.',
			),
		),
		'core/search'              => array(
			'extension' => 'leitvia/update-block and the edits of compose-page and update-template-part take label (the name screen readers announce, shown with showLabel true), placeholder, buttonText, buttonUseIcon, buttonPosition (button-inside puts the button into the field), query with post_type (a search in one content type, such as docs) and leitviaShortcut (the keys / and Ctrl+K focus the field); the edit insert adds a search field, such as in a header.',
			'usage'     => array(
				'useWhen'   => 'A site with many pages, posts or entries, where visitors look for something by word.',
				'avoidWhen' => 'A small site whose menu reaches every page.',
				'a11y'      => 'Give it a label that says what it searches, such as Search the site; a hidden label still names the field for screen readers.',
			),
		),
		'core/tabs'                => array(
			'extension' => 'Studio shows all tab panels one below the other with their labels when scripting is off; core keeps its tab logic otherwise.',
			'usage'     => array(
				'useWhen'   => 'Two to six parallel views of the same topic, such as plans or platforms, where readers need only one at a time.',
				'avoidWhen' => 'Content everyone must read or sequential steps; use headings or the wizard block instead.',
				'a11y'      => 'Keep tab labels short and unique. Content must make sense when all panels show at once.',
			),
		),
		'core/video'               => array(
			'extension' => 'leitvia/add-media takes the video (MP4 with H.264 or WebM, with poster) and the WebVTT file. The field video of leitvia/update-block and of the block edits sets the file by its ID, with poster, controls and preload none, also on an empty video block; the attribute tracks sets the text tracks with id, kind, srclang and label, align the width, and the field caption the figcaption. No other attribute is set through attributes.',
			'usage'     => array(
				'useWhen'   => 'A video file hosted on the site itself, which sends no data to a third party.',
				'avoidWhen' => 'Videos of a third party; use the embed block with its consent placeholder.',
				'a11y'      => 'Spoken content needs captions (WCAG 1.2.2): a track with kind captions. A video without speech needs a text that says what it shows. Set a poster, controls and preload none; never autoplay.',
			),
		),
	);

	/**
	 * Catalog of this request and the registry names it was built for.
	 *
	 * @var array{key: string, catalog: list<array<string, mixed>>}|null
	 */
	private static ?array $cache = null;

	/**
	 * The catalog, filtered on every call. The unfiltered catalog is built once per request after wp_loaded and rebuilt
	 * when the registry changes.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function get(): array {
		/**
		 * Filters the block catalog that GET /leitvia-studio/v1/blocks returns.
		 *
		 * @param list<array<string, mixed>> $catalog Entries as described in schemas/block-catalog.schema.json.
		 */
		return apply_filters( 'leitvia_studio_block_catalog', self::icon_names( self::build() ) );
	}

	/**
	 * The icon blocks name no enum in block.json, so the icons of the filter leitvia_studio_icons pass the validation of
	 * the editor; the catalog lists the names an agent may write, the bundled ones and those of the site, also for the
	 * icon of a mega menu item.
	 *
	 * @param list<array<string, mixed>> $catalog Catalog entries.
	 * @return list<array<string, mixed>>
	 */
	private static function icon_names( array $catalog ): array {
		$names = array_keys( Icon::icons() );
		foreach ( $catalog as &$entry ) {
			if ( in_array( $entry['name'], array( 'leitvia/icon', 'leitvia/icon-list', 'leitvia/icon-list-item', 'leitvia/mega-menu' ), true ) && isset( $entry['attributes']['properties']['icon'] ) ) {
				// The icon of a mega menu item is optional: '' draws none.
				$entry['attributes']['properties']['icon']['enum'] = 'leitvia/mega-menu' === $entry['name'] ? array_merge( array( '' ), $names ) : $names;
			}
		}
		unset( $entry );
		return $catalog;
	}

	/**
	 * The unfiltered catalog.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function build(): array {
		$entries = leitvia_studio()->registry( 'blocks' )->all();
		$key     = implode( ',', array_keys( $entries ) );
		if ( null !== self::$cache && self::$cache['key'] === $key ) {
			return self::$cache['catalog'];
		}
		$catalog = array();
		$types   = \WP_Block_Type_Registry::get_instance();
		foreach ( $entries as $name => $entry ) {
			$type = $types->get_registered( $name );
			if ( $type ) {
				$path      = (string) $entry['path'];
				$file      = ( str_ends_with( $path, '.json' ) ? dirname( $path ) : $path ) . '/catalog.json';
				$catalog[] = self::entry( $type, (string) $entry['owner'], self::usage( $file ) ) + self::example( $file );
			}
		}
		foreach ( self::CORE_EXTENSIONS as $name => $extension ) {
			$type = $types->get_registered( $name );
			if ( $type ) {
				$entry = self::entry( $type, 'core', $extension['usage'] ) + array( 'extension' => $extension['extension'] );
				// A core block whose attributes change through a schema of their own lists that schema, so the catalog
				// names what leitvia/update-block takes.
				$core                              = \LeitviaStudio\Gateway\Block_Edit::core_attributes( $name );
				$entry['attributes']['properties'] = $core ?? $extension['attributes'] ?? $entry['attributes']['properties'];
				$catalog[]                         = $entry;
			}
		}
		$catalog = self::add_children( $catalog );
		if ( did_action( 'wp_loaded' ) ) {
			self::$cache = array(
				'key'     => $key,
				'catalog' => $catalog,
			);
		}
		return $catalog;
	}

	/**
	 * The catalog schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		$json = file_get_contents( dirname( LEITVIA_STUDIO_FILE ) . '/' . self::SCHEMA ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of the plugin.
		return (array) json_decode( (string) $json, true );
	}

	/**
	 * One catalog entry.
	 *
	 * @param \WP_Block_Type             $type  Registered block type.
	 * @param string                     $owner Add-on slug, core for core blocks.
	 * @param array<string, string>|null $usage Usage rules, null when the block has none.
	 * @return array<string, mixed>
	 */
	private static function entry( \WP_Block_Type $type, string $owner, ?array $usage ): array {
		$properties = array();
		foreach ( (array) $type->attributes as $name => $attribute ) {
			if ( ! in_array( $name, self::GLOBAL_ATTRIBUTES, true ) && is_array( $attribute ) ) {
				$schema = array_intersect_key( $attribute, array_flip( self::ATTRIBUTE_KEYS ) );
				// rich-text is a string of HTML in the block markup.
				if ( 'rich-text' === ( $schema['type'] ?? null ) ) {
					$schema['type'] = 'string';
				}
				$properties[ $name ] = $schema;
			}
		}
		return array(
			'name'        => $type->name,
			'title'       => $type->title,
			'description' => $type->description,
			'category'    => $type->category,
			'parent'      => $type->parent,
			'ancestor'    => $type->ancestor,
			'supports'    => array_intersect_key( (array) $type->supports, array_flip( self::SUPPORTS ) ),
			'attributes'  => array(
				'type'       => 'object',
				'properties' => $properties,
			),
			'innerBlocks' => $type->allowed_blocks,
			'usage'       => $usage,
			'owner'       => $owner,
		);
	}

	/**
	 * Fills innerBlocks of entries without allowedBlocks with the catalog blocks that name them as parent.
	 *
	 * @param list<array<string, mixed>> $catalog Catalog entries.
	 * @return list<array<string, mixed>>
	 */
	private static function add_children( array $catalog ): array {
		foreach ( $catalog as $i => $entry ) {
			if ( null !== $entry['innerBlocks'] ) {
				continue;
			}
			$children = array();
			foreach ( $catalog as $child ) {
				if ( in_array( $entry['name'], (array) $child['parent'], true ) ) {
					$children[] = $child['name'];
				}
			}
			$catalog[ $i ]['innerBlocks'] = $children ? $children : null;
		}
		return $catalog;
	}

	/**
	 * The example of a catalog.json as array( 'example' => markup ), empty without one.
	 *
	 * @param string $file Path to catalog.json.
	 * @return array{example?: string}
	 */
	private static function example( string $file ): array {
		$data = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of a block.
		return is_string( $data['example'] ?? null ) ? array( 'example' => $data['example'] ) : array();
	}

	/**
	 * Usage rules from a catalog.json, or null when the file is missing or broken.
	 *
	 * @param string $file Path to catalog.json.
	 * @return array<string, string>|null
	 */
	private static function usage( string $file ): ?array {
		if ( ! is_readable( $file ) ) {
			return null;
		}
		$data  = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of a block.
		$usage = is_array( $data ) ? ( $data['usage'] ?? null ) : null;
		return is_array( $usage ) ? array_map( 'strval', array_intersect_key( $usage, array_flip( array( 'useWhen', 'avoidWhen', 'a11y' ) ) ) ) : null;
	}
}
