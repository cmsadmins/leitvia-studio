<?php
/**
 * Studio blocks: every folder in build/blocks/ becomes an entry of the blocks registry.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

use LeitviaStudio\Extension\Studio;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the built blocks with the Extension API, which hands them to core on init (Studio::register_blocks()).
 */
final class Blocks {

	/**
	 * Scripts that must run before the first paint, by name (head_script()). The announcement bar reads the hash of
	 * its dismissed message, the accessibility bar restores text size, contrast and motion off; both only set classes or
	 * attributes on the root element.
	 */
	public const HEAD_SCRIPTS = array(
		'announcement' => 'try{localStorage.getItem("leitvia-announcement")==={value}&&document.documentElement.setAttribute("data-leitvia-announcement","dismissed")}catch(e){}',
		'a11y'         => 'try{var s=JSON.parse(localStorage.getItem("leitvia-a11y"))||{},d=document.documentElement,c=d.classList,z=Math.max(100,Math.min(200,+s.size||100));c.add("leitvia-a11y-js");if(z-100)d.style.fontSize=z+"%";s.contrast&&c.add("leitvia-high-contrast");s.motion&&c.add("leitvia-motion-off")}catch(e){}',
	);

	/**
	 * Registers the manifest of build/blocks/ with core, then one blocks entry leitvia/<folder> per block folder.
	 * Runs on leitvia_studio_init. The registry only accepts the prefix leitvia/ for the owner leitvia-studio, which
	 * is also the namespace of the block names. The product comparison needs WooCommerce and is left out without it.
	 *
	 * @param Studio $studio The Studio instance.
	 */
	public static function register( Studio $studio ): void {
		// The counter saves min-inline-size; without it KSES cuts the style for users without unfiltered_html, and the
		// gateway refuses the saved markup of the block.
		add_filter( 'safe_style_css', static fn( array $properties ): array => array_merge( $properties, array( 'min-inline-size' ) ) );
		$dir      = dirname( LEITVIA_STUDIO_FILE ) . '/build/blocks';
		$manifest = dirname( LEITVIA_STUDIO_FILE ) . '/build/blocks-manifest.php';
		if ( ! is_readable( $manifest ) ) {
			return;
		}
		wp_register_block_metadata_collection( $dir, $manifest );
		$files = glob( $dir . '/*/block.json' );
		foreach ( false === $files ? array() : $files as $file ) {
			$path = dirname( $file );
			if ( 'product-compare' === basename( $path ) && ! class_exists( 'WooCommerce' ) ) {
				continue;
			}
			$studio->registry( 'blocks' )->register( 'leitvia/' . strtolower( basename( $path ) ), array( 'path' => $path ), 'leitvia-studio' );
		}
	}

	/**
	 * Registers every patterns/<name>.php as leitvia-studio/<name>. Each file returns the pattern properties. Runs on
	 * init.
	 */
	public static function patterns(): void {
		$files = glob( dirname( LEITVIA_STUDIO_FILE ) . '/patterns/*.php' );
		foreach ( false === $files ? array() : $files as $file ) {
			register_block_pattern( 'leitvia-studio/' . basename( $file, '.php' ), require $file );
		}
	}

	/**
	 * Deleted patterns and their successors. A page or template saved with a pattern block of an old slug renders the
	 * successor instead of nothing; the inserter and leitvia/list-patterns leave the old slugs out. Add-ons add theirs
	 * through leitvia_studio_retired_patterns.
	 */
	public const RETIRED = array(
		'leitvia-studio/content-faq-schema'      => 'leitvia/content-faq',
		'leitvia-studio/content-spotlight-scene' => 'leitvia-studio/content-spotlight',
		'leitvia-studio/mega-menu-columns'       => 'leitvia-studio/mega-menu-columns-card',
		'leitvia/content-video-wide'             => 'leitvia/content-video',
		'leitvia/navigation-overlay-fill'        => 'leitvia/navigation-overlay-dark',
		'leitvia/teaser-posts-badge'             => 'leitvia/teaser-posts-grid',
	);

	/**
	 * RETIRED with the deleted patterns of add-ons.
	 *
	 * @return array<string, string> Successor by deleted slug.
	 */
	public static function retired_slugs(): array {
		/**
		 * Filters the deleted patterns and their successors. An add-on adds the patterns it deleted, so pages and
		 * templates that still name them render the successor.
		 *
		 * @param array<string, string> $retired Slug of the successor by deleted slug.
		 */
		return array_map( 'strval', (array) apply_filters( 'leitvia_studio_retired_patterns', self::RETIRED ) );
	}

	/**
	 * Registers each slug of retired_slugs() with the content of its successor, hidden from the inserter. Runs on init
	 * after the theme, Studio and add-ons registered theirs.
	 */
	public static function retired(): void {
		$registry = \WP_Block_Patterns_Registry::get_instance();
		foreach ( self::retired_slugs() as $old => $new ) {
			$pattern = $registry->get_registered( $new );
			if ( $pattern && ! $registry->is_registered( $old ) ) {
				register_block_pattern(
					$old,
					array(
						'title'    => (string) $pattern['title'],
						'content'  => (string) $pattern['content'],
						'inserter' => false,
					)
				);
			}
		}
	}

	/**
	 * Adds the inserter category leitvia. Runs on block_categories_all.
	 *
	 * @param array<int, array<string, mixed>> $categories Block categories.
	 * @return array<int, array<string, mixed>>
	 */
	public static function category( array $categories ): array {
		if ( in_array( 'leitvia', array_column( $categories, 'slug' ), true ) ) {
			return $categories;
		}
		$categories[] = array(
			'slug'  => 'leitvia',
			'title' => leitvia_studio_brand_short(),
			'icon'  => null,
		);
		return $categories;
	}

	/**
	 * Block styles of the section patterns, by block, with assets/section-styles.css: icon fields of leitvia/icon
	 * (field framed in stroke, field-accent framed in accent, field-filled on accent) and three styles of core/group,
	 * steps-line (a line from the icon field of each step to the next), link-card (a framed card that is one link with
	 * an arrow), grid-net (a grid of items sharing fine lines) and grid-rows (the same net with one item per row, its
	 * blocks side by side). Free, so every site can use and switch them.
	 */
	public const SECTION_STYLES = array(
		'leitvia/icon' => array( 'field', 'field-accent', 'field-filled' ),
		'core/group'   => array( 'steps-line', 'link-card', 'grid-net', 'grid-rows' ),
	);

	/**
	 * Registers SECTION_STYLES, so the editor offers them in the style picker. Runs on init.
	 */
	public static function register_styles(): void {
		$labels = array(
			'field'        => __( 'Icon field', 'leitvia-studio' ),
			'field-accent' => __( 'Icon field highlighted', 'leitvia-studio' ),
			'field-filled' => __( 'Icon field filled', 'leitvia-studio' ),
			'steps-line'   => __( 'Steps with line', 'leitvia-studio' ),
			'link-card'    => __( 'Link card', 'leitvia-studio' ),
			'grid-net'     => __( 'Grid with lines', 'leitvia-studio' ),
			'grid-rows'    => __( 'Rows with lines', 'leitvia-studio' ),
		);
		foreach ( self::SECTION_STYLES as $block => $names ) {
			foreach ( $names as $name ) {
				register_block_style(
					$block,
					array(
						'name'  => $name,
						'label' => $labels[ $name ],
					)
				);
			}
		}
	}

	/**
	 * Loads assets/section-styles.css on the front end while a rendered block uses one of SECTION_STYLES. Runs on
	 * render_block.
	 *
	 * @param string $content Block HTML.
	 * @return string
	 */
	public static function section_style( string $content ): string {
		if ( str_contains( $content, 'is-style-' ) && preg_match( '/\bis-style-(?:' . implode( '|', array_merge( ...array_values( self::SECTION_STYLES ) ) ) . ')\b/', $content ) ) {
			self::enqueue_section_style();
		}
		return $content;
	}

	/**
	 * Loads assets/section-styles.css in the editor canvas, so the style picker previews the styles. Runs on
	 * enqueue_block_assets, which also fires on the front end.
	 */
	public static function editor_section_style(): void {
		if ( is_admin() ) {
			self::enqueue_section_style();
		}
	}

	/**
	 * Enqueues the style of SECTION_STYLES, inline where core inlines small block styles.
	 */
	private static function enqueue_section_style(): void {
		wp_enqueue_style( 'leitvia-studio-section-styles', plugins_url( 'assets/section-styles.css', LEITVIA_STUDIO_FILE ), array(), LEITVIA_STUDIO_VERSION );
		wp_style_add_data( 'leitvia-studio-section-styles', 'path', dirname( LEITVIA_STUDIO_FILE ) . '/assets/section-styles.css' );
	}

	/**
	 * Loads assets/highlight.css for the format "Highlight" on the front end while a rendered block contains the class
	 * leitvia-highlight. Block templates render before wp_head, so the style still lands in the head. Runs on
	 * render_block.
	 *
	 * @param string $content Block HTML.
	 * @return string
	 */
	public static function highlight_style( string $content ): string {
		if ( str_contains( $content, 'leitvia-highlight' ) ) {
			self::enqueue_highlight_style();
		}
		return $content;
	}

	/**
	 * Loads assets/highlight.css in the editor canvas. Runs on enqueue_block_assets, which also fires on the front end.
	 */
	public static function editor_highlight_style(): void {
		if ( is_admin() ) {
			self::enqueue_highlight_style();
		}
	}

	/**
	 * Enqueues the style of the format "Highlight".
	 */
	private static function enqueue_highlight_style(): void {
		wp_enqueue_style( 'leitvia-studio-highlight', plugins_url( 'assets/highlight.css', LEITVIA_STUDIO_FILE ), array(), LEITVIA_STUDIO_VERSION );
		// With its path core can print it inside the document instead of a blocking link.
		wp_style_add_data( 'leitvia-studio-highlight', 'path', dirname( LEITVIA_STUDIO_FILE ) . '/assets/highlight.css' );
	}

	/**
	 * Gives the period switch of each rendered pricing block its own radio group. A duplicated block keeps the saved
	 * name of the original, and two blocks with one name would share a single group on the page. Runs on
	 * render_block_leitvia/pricing.
	 *
	 * @param string $content Block HTML.
	 * @return string
	 */
	public static function unique_pricing_group( string $content ): string {
		$tags = new \WP_HTML_Tag_Processor( $content );
		$name = wp_unique_id( 'leitvia-pricing-' );
		while ( $tags->next_tag( array( 'tag_name' => 'input' ) ) ) {
			if ( 'radio' === $tags->get_attribute( 'type' ) && str_starts_with( (string) $tags->get_attribute( 'name' ), 'leitvia-pricing-' ) ) {
				$tags->set_attribute( 'name', $name );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Gives the points of each rendered spotlight one shared details name, so the browser keeps one point open at a
	 * time on its own: at once, also without JavaScript, and without the race of two toggle events. The view script
	 * stays for browsers without exclusive details. Runs on render_block_leitvia/spotlight.
	 *
	 * @param string $content Block HTML.
	 * @return string
	 */
	public static function spotlight_group( string $content ): string {
		$tags = new \WP_HTML_Tag_Processor( $content );
		$name = wp_unique_id( 'leitvia-spotlight-' );
		while ( $tags->next_tag( array( 'tag_name' => 'details' ) ) ) {
			if ( $tags->has_class( 'wp-block-leitvia-spotlight-hotspot' ) ) {
				$tags->set_attribute( 'name', $name );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Takes role="region" off a comparison table with a source line: a figure with a figcaption allows no other role
	 * (ARIA in HTML). Its aria-label names it all the same. Runs on render_block_leitvia/comparison-table.
	 *
	 * @param string $content Block HTML.
	 */
	public static function figure_role( string $content ): string {
		$tags = new \WP_HTML_Tag_Processor( $content );
		if ( str_contains( $content, '<figcaption' ) && $tags->next_tag( array( 'tag_name' => 'figure' ) ) ) {
			$tags->remove_attribute( 'role' );
		}
		return $tags->get_updated_html();
	}

	/**
	 * Gives a group saved as ul or ol role="list": a grid or flex layout hides the bullets, and Safari then drops the list
	 * semantics, as the icon list notes in its save.js. Runs on render_block_core/group.
	 *
	 * @param string               $content Block HTML.
	 * @param array<string, mixed> $block   Parsed block.
	 * @return string
	 */
	public static function list_group( string $content, array $block ): string {
		$tag = (string) ( $block['attrs']['tagName'] ?? '' );
		if ( 'ul' !== $tag && 'ol' !== $tag ) {
			return $content;
		}
		$tags = new \WP_HTML_Tag_Processor( $content );
		if ( $tags->next_tag( array( 'tag_name' => $tag ) ) && null === $tags->get_attribute( 'role' ) ) {
			$tags->set_attribute( 'role', 'list' );
		}
		return $tags->get_updated_html();
	}

	/**
	 * Gives the server-rendered blocks their render callback, which returns the markup instead of printing it from a
	 * render.php file. Runs on register_block_type_args.
	 *
	 * @param array<string, mixed> $args Block type arguments.
	 * @param string               $name Block name.
	 * @return array<string, mixed>
	 */
	public static function render_callbacks( array $args, string $name ): array {
		$callback = match ( $name ) {
			'leitvia/query-filter'      => static fn( array $attributes, string $content, \WP_Block $block ): string => Query_Filter::render( $attributes, $block ),
			'leitvia/load-more'         => static fn( array $attributes, string $content, \WP_Block $block ): string => Query_Filter::render_load_more( $attributes, $block ),
			'leitvia/table-of-contents' => static fn( array $attributes, string $content, \WP_Block $block ): string => Table_Of_Contents::render( $attributes, $block ),
			'leitvia/language-switch'   => static fn( array $attributes, string $content, \WP_Block $block ): string => \LeitviaStudio\Easy_Language\Easy_Language::render_switch( $block ),
			'leitvia/icon'              => static fn( array $attributes ): string => Icon::render( $attributes ),
			'leitvia/icon-list-item'    => static fn( array $attributes, string $content, \WP_Block $block ): string => Icon::render_item( $attributes, $content, $block ),
			'leitvia/rating'            => static fn( array $attributes ): string => Rating::render( $attributes ),
			'leitvia/contact-form'      => static fn( array $attributes ): string => Contact_Form::render( $attributes ),
			'leitvia/consent-embed'     => static fn( array $attributes ): string => Consent_Embed::render( $attributes ),
			'leitvia/share'             => static fn( array $attributes, string $content, \WP_Block $block ): string => Share::render( $attributes, $block ),
			default                     => null,
		};
		if ( $callback ) {
			$args['render_callback'] = $callback;
		}
		return $args;
	}

	/**
	 * Queues a small script that must run before the first paint, as the inline script of a registered handle without
	 * a file. Block themes render the template before wp_head(), so a block that calls this while it renders gets the
	 * script printed in the head; a block rendered after wp_head() (classic themes) gets it in the footer. The same
	 * script is added once, however often a block renders.
	 *
	 * The scripts are fixed (HEAD_SCRIPTS); the only variable part, a value of the block, goes in as JSON.
	 *
	 * @param non-empty-string $handle Script handle.
	 * @param string           $name   Key of HEAD_SCRIPTS.
	 * @param string|null      $value  Value for the {value} of the script, JSON encoded; null for a script without one.
	 */
	public static function head_script( string $handle, string $name, ?string $value = null ): void {
		if ( ! isset( self::HEAD_SCRIPTS[ $name ] ) ) {
			return;
		}
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			wp_register_script( $handle, false, array(), LEITVIA_STUDIO_VERSION, false );
		}
		$script = str_replace( '{value}', (string) wp_json_encode( (string) $value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ), self::HEAD_SCRIPTS[ $name ] );
		if ( ! in_array( $script, (array) wp_scripts()->get_data( $handle, 'after' ), true ) ) {
			wp_add_inline_script( $handle, $script );
		}
		wp_enqueue_script( $handle );
	}

	/**
	 * Width and height for the illustrations of Studio patterns (assets/images/ of the plugin), as the Leitvia theme does
	 * for its own pattern images: the markup of core/image carries none, so without them the page shifts while the file
	 * loads (CLS). Images that have a width and images from anywhere else stay as they are. Runs on
	 * render_block_core/image.
	 *
	 * @param string $html Block HTML.
	 */
	public static function pattern_image_size( string $html ): string {
		$base = plugins_url( 'assets/images/', LEITVIA_STUDIO_FILE );
		// Content saved with a path from the site root (/wp-content/plugins/...) counts as well.
		$path = (string) wp_parse_url( $base, PHP_URL_PATH );
		if ( ! str_contains( $html, $path ) ) {
			return $html;
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
			$src = (string) $tags->get_attribute( 'src' );
			if ( null !== $tags->get_attribute( 'width' ) || ! ( str_starts_with( $src, $base ) || str_starts_with( $src, $path ) ) ) {
				continue;
			}
			$file = dirname( LEITVIA_STUDIO_FILE ) . '/assets/images/' . basename( (string) wp_parse_url( $src, PHP_URL_PATH ) );
			$size = is_readable( $file ) ? wp_getimagesize( $file ) : false;
			if ( $size ) {
				$tags->set_attribute( 'width', (string) $size[0] );
				$tags->set_attribute( 'height', (string) $size[1] );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Lets users without unfiltered_html save the radios and checkboxes of the pricing switch, the feature filter and
	 * the wizard steps. Only type, name, value, checked and required, and type only as radio or checkbox: an input
	 * without one of these types is removed. Text and password fields would let such a user build a login form that
	 * the browser's password manager fills in and that sends to another host (core allows form and button). Event
	 * handlers, style, formaction and src stay out. The form of the wizard keeps its class, the list of the consent
	 * settings its template element, which holds inert markup and only the data attributes of the Interactivity API.
	 * Runs on wp_kses_allowed_html.
	 *
	 * @param array<string, mixed> $tags    Allowed tags and attributes.
	 * @param string|mixed         $context Kses context.
	 * @return array<string, mixed>
	 */
	public static function allow_inputs( array $tags, $context ): array {
		if ( 'post' === $context && ! isset( $tags['input'] ) ) {
			$tags['input'] = array(
				'type'     => array(
					'required' => true,
					'values'   => array( 'radio', 'checkbox' ),
				),
				'name'     => true,
				'value'    => true,
				'checked'  => true,
				'required' => true,
			);
			// Core adds form itself only while no filter did, with these attributes; class is the one addition.
			$tags['form']     = array_fill_keys( array( 'action', 'accept', 'accept-charset', 'enctype', 'method', 'name', 'target', 'class' ), true );
			$tags['template'] = array( 'data-*' => true );
		}
		return $tags;
	}
}
