<?php
/**
 * Admin menu and screens of Leitvia Studio.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the "Leitvia Studio" menu. Every screen is one React root; src/admin/screens/ holds one file per screen.
 */
final class Admin {

	/**
	 * Screens by page slug; each one has its file in src/admin/screens/.
	 */
	public const SCREENS = array(
		'leitvia-studio'          => array(
			'capability' => 'edit_theme_options',
		),
		'leitvia-studio-tokens'   => array(
			'capability' => 'edit_theme_options',
		),
		'leitvia-studio-model'    => array(
			'capability' => 'manage_options',
		),
		'leitvia-studio-recipes'  => array(
			'capability' => 'edit_theme_options',
		),
		// Its tabs need manage_options (canManage in enqueue()); the page stays at edit_theme_options so the earlier
		// Inbox address ?tab=inbox still forwards for editors (redirect_inbox()). The menu shows it to managers only.
		'leitvia-studio-agents'   => array(
			'capability' => 'edit_theme_options',
		),
		'leitvia-studio-settings' => array(
			'capability' => 'manage_options',
		),
	);

	/**
	 * Page slug of the Inbox, the first entry of the menu for everyone who may decide on changes (edit_theme_options).
	 * The earlier address, the tab "inbox" of the Agents screen, forwards here (redirect_inbox()).
	 */
	public const INBOX_SLUG = 'leitvia-studio-inbox';

	/**
	 * User meta that marks the product notes as dismissed.
	 */
	public const NOTES_DISMISSED = 'leitvia_studio_notes_dismissed';

	/**
	 * WordPress screen IDs of the registered screens, mapped to their page slug.
	 *
	 * @var array<string, string>
	 */
	private static array $hooks = array();

	/**
	 * Menu titles by page slug.
	 *
	 * @return array<string, string>
	 */
	private static function titles(): array {
		return array(
			self::INBOX_SLUG          => __( 'Inbox', 'leitvia-studio' ),
			'leitvia-studio'          => __( 'Pattern Lab', 'leitvia-studio' ),
			'leitvia-studio-tokens'   => __( 'Tokens', 'leitvia-studio' ),
			'leitvia-studio-model'    => __( 'Content Model', 'leitvia-studio' ),
			'leitvia-studio-recipes'  => __( 'Recipes', 'leitvia-studio' ),
			'leitvia-studio-agents'   => __( 'Agents', 'leitvia-studio' ),
			'leitvia-studio-settings' => __( 'Settings', 'leitvia-studio' ),
		);
	}

	/**
	 * Adds the menu after Appearance. Runs on admin_menu.
	 */
	public static function register_menu(): void {
		$titles = self::titles();
		$brand  = leitvia_studio_brand();
		/**
		 * Filters the icon of the admin menu: a dashicons class, a base64 SVG data URI or the URL of an image, which
		 * the menu shows 20 pixels wide.
		 *
		 * @param string $icon  Default: the Leitvia mark, or a neutral dashicon under another brand with a logo.
		 * @param array  $brand Brand from leitvia_studio_brand().
		 */
		$icon = (string) apply_filters( 'leitvia_studio_menu_icon', '' === $brand['logo_url'] ? self::menu_icon() : 'dashicons-art', $brand );
		if ( 1 === preg_match( '#^https?://#', $icon ) ) {
			// wp-admin gives an image icon no size of its own.
			wp_add_inline_style( 'admin-menu', '#adminmenu .toplevel_page_leitvia-studio .wp-menu-image img{width:20px;height:20px;object-fit:contain;box-sizing:content-box}' );
		}
		self::$hooks          = array();
		$hook                 = add_menu_page(
			$brand['name'],
			$brand['menu_title'],
			self::SCREENS['leitvia-studio']['capability'],
			'leitvia-studio',
			array( self::class, 'render' ),
			$icon,
			61
		);
		self::$hooks[ $hook ] = 'leitvia-studio';
		foreach ( self::SCREENS as $slug => $screen ) {
			// Without manage_options Agents has nothing to show; the page stays reachable, hidden, for redirect_inbox().
			$parent = 'leitvia-studio-agents' !== $slug || current_user_can( 'manage_options' ) ? 'leitvia-studio' : '';
			$hook   = add_submenu_page( $parent, $titles[ $slug ], $titles[ $slug ], $screen['capability'], $slug, array( self::class, 'render' ) );
			if ( $hook ) {
				self::$hooks[ $hook ] = $slug;
				if ( 'leitvia-studio-agents' === $slug ) {
					add_action( 'load-' . $hook, array( self::class, 'redirect_inbox' ) );
				}
			}
		}
		// First entry, so a click on the top-level menu opens the Inbox. Added last at position 0: added first, WordPress
		// would put the Pattern Lab in front of it as the page of the top-level menu.
		$hook = add_submenu_page( 'leitvia-studio', $titles[ self::INBOX_SLUG ], $titles[ self::INBOX_SLUG ] . self::inbox_bubble(), 'edit_theme_options', self::INBOX_SLUG, array( self::class, 'render' ), 0 );
		if ( $hook ) {
			self::$hooks[ $hook ] = self::INBOX_SLUG;
		}
	}

	/**
	 * The count bubble of open changes next to "Inbox", like the one of Comments; '' without any.
	 */
	private static function inbox_bubble(): string {
		$count = current_user_can( 'edit_theme_options' ) ? \LeitviaStudio\Gateway\Packages::count_open() : 0;
		if ( ! $count ) {
			return '';
		}
		return sprintf(
			' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></span>',
			$count,
			esc_html( number_format_i18n( $count ) ),
			esc_html(
				sprintf(
					/* translators: %s: number of changes. */
					_n( '%s open change in the Inbox', '%s open changes in the Inbox', $count, 'leitvia-studio' ),
					number_format_i18n( $count )
				)
			)
		);
	}

	/**
	 * URL of the Inbox, or of one change in it.
	 *
	 * @param int $package Change package ID, 0 for the list.
	 */
	public static function inbox_url( int $package = 0 ): string {
		return add_query_arg(
			array_filter(
				array(
					'page'    => self::INBOX_SLUG,
					'package' => $package,
				)
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Forwards the earlier Inbox address, Agents with ?tab=inbox, to the Inbox with its ?package=, and so does Agents
	 * for a person without manage_options, for whom the Inbox was its only tab. Runs on load-{hook} of Agents.
	 */
	public static function redirect_inbox(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only forwards to another screen.
		if ( 'inbox' !== sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ) && current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_safe_redirect( self::inbox_url( absint( wp_unslash( $_GET['package'] ?? 0 ) ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		exit;
	}

	/**
	 * Page slug of the current Studio screen, '' elsewhere.
	 */
	public static function current_screen(): string {
		$screen = get_current_screen();
		return $screen ? ( self::$hooks[ $screen->id ] ?? '' ) : '';
	}

	/**
	 * Prints the frame of a screen; the app renders into the root element.
	 */
	public static function render(): void {
		$screen = get_current_screen();
		?>
		<div class="wrap leitvia-studio">
			<?php self::render_brand(); ?>
			<?php echo wp_kses_post( self::render_slot( $screen ? $screen->id : '' ) ); ?>
			<div id="leitvia-studio-root" data-screen="<?php echo esc_attr( self::current_screen() ); ?>"></div>
		</div>
		<?php
	}

	/**
	 * The Leitvia mark from assets/, with currentColor.
	 */
	private static function mark(): string {
		return (string) file_get_contents( dirname( LEITVIA_STUDIO_FILE ) . '/assets/leitvia-mark.svg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of the plugin.
	}

	/**
	 * Menu icon: the mark as a base64 SVG data URI filled black, which wp-admin's svg-painter recolours to the menu
	 * colours of the admin colour scheme, like a dashicon. No request leaves the site.
	 */
	public static function menu_icon(): string {
		return 'data:image/svg+xml;base64,' . base64_encode( str_replace( 'currentColor', 'black', self::mark() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- wp-admin paints only base64 SVG menu icons.
	}

	/**
	 * Product line above the screen title: the Leitvia mark, "Leitvia Studio" and "by CMS ADMINS" as a link to the
	 * maker. The mark is decorative (the text names the product), inlined from assets/ so no request leaves the site.
	 * Another brand (filter leitvia_studio_brand) shows its name, its logo as a decorative image and its support link
	 * instead; the maker link stays only under the default brand.
	 */
	private static function render_brand(): void {
		$brand = leitvia_studio_brand();
		$logo  = '' === $brand['logo_url'] ? self::mark() : '<img src="' . esc_url( $brand['logo_url'] ) . '" alt="" class="leitvia-studio-brand__logo">';
		$link  = '';
		if ( '' !== $brand['support_url'] ) {
			$link = ' <a class="leitvia-studio-brand__by" href="' . esc_url( $brand['support_url'] ) . '">' . esc_html__( 'Support', 'leitvia-studio' ) . '</a>';
		} elseif ( '' === $brand['logo_url'] && __( 'Leitvia Studio', 'leitvia-studio' ) === $brand['name'] ) {
			$link = ' <a class="leitvia-studio-brand__by" href="' . esc_url( 'https://www.cms-admins.de/' ) . '">' . esc_html__( 'by CMS ADMINS', 'leitvia-studio' ) . '</a>';
		}
		$svg = array(
			'img'  => array(
				'src'   => true,
				'alt'   => true,
				'class' => true,
			),
			'svg'  => array(
				'xmlns'       => true,
				'viewbox'     => true,
				'width'       => true,
				'height'      => true,
				'class'       => true,
				'aria-hidden' => true,
				'focusable'   => true,
			),
			'path' => array(
				'fill'      => true,
				'fill-rule' => true,
				'd'         => true,
			),
		);
		printf(
			'<p class="leitvia-studio-brand">%1$s<span class="leitvia-studio-brand__name">%2$s</span>%3$s</p>',
			wp_kses( $logo, $svg ),
			esc_html( $brand['name'] ),
			wp_kses(
				$link,
				array(
					'a' => array(
						'class' => true,
						'href'  => true,
					),
				)
			)
		);
	}

	/**
	 * The note on Leitvia Pro in the product notes of the Settings screen only: what Pro adds and a link to its
	 * plans. Runs on leitvia_studio_screen_notes; prints nothing while Leitvia Pro is active or another brand is set
	 * (filter leitvia_studio_brand).
	 *
	 * @param string $slug Page slug of the screen.
	 */
	public static function pro_note( string $slug = '' ): void {
		if ( 'leitvia-studio-settings' !== $slug || defined( 'LEITVIA_PRO_VERSION' ) || __( 'Leitvia Studio', 'leitvia-studio' ) !== leitvia_studio_brand()['name'] ) {
			return;
		}
		echo wp_kses_post( self::pro_note_markup() );
	}

	/**
	 * Markup of the note on Leitvia Pro.
	 */
	public static function pro_note_markup(): string {
		return sprintf(
			'<p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p>',
			esc_html__( 'Leitvia Pro', 'leitvia-studio' ),
			esc_html__( 'adds the blocks Slider, Scroll story, Before and after and Entry list, and eight industry kits with their own brand, pages and patterns. Everything in Leitvia Studio stays free.', 'leitvia-studio' ),
			esc_url( 'https://leitvia.com/pricing/' ),
			esc_html__( 'Plans of Leitvia Pro', 'leitvia-studio' )
		);
	}

	/**
	 * Product notes above the app of a Studio screen: the note on Leitvia Pro on Settings (pro_note()) and what
	 * add-ons print into leitvia_studio_screen_notes. Nothing is printed outside Studio screens, with the setting hide_product_notes
	 * or after the user dismissed the notes.
	 *
	 * @param string $screen_id WordPress screen ID, for example toplevel_page_leitvia-studio.
	 * @return string The notes wrapped in an aside with a dismiss button, or ''.
	 */
	public static function render_slot( string $screen_id ): string {
		$slug = self::$hooks[ $screen_id ] ?? '';
		if ( '' === $slug || Settings::get( 'hide_product_notes' ) || get_user_meta( get_current_user_id(), self::NOTES_DISMISSED, true ) ) {
			return '';
		}
		ob_start();
		/**
		 * Fires above the app of every Studio screen, for notes on the screen. Output appears in an aside the user can
		 * dismiss.
		 *
		 * @param string $slug Page slug of the screen, for example leitvia-studio.
		 */
		do_action( 'leitvia_studio_screen_notes', $slug );
		$notes = trim( (string) ob_get_clean() );
		if ( '' === $notes ) {
			return '';
		}
		return sprintf(
			'<aside class="leitvia-studio-notes" aria-label="%1$s">%2$s<p><button type="button" class="button leitvia-studio-notes__dismiss" aria-label="%3$s">%4$s</button></p></aside>',
			esc_attr__( 'Product notes', 'leitvia-studio' ),
			$notes,
			esc_attr__( 'Dismiss product notes', 'leitvia-studio' ),
			esc_html__( 'Dismiss', 'leitvia-studio' )
		);
	}

	/**
	 * Registers /leitvia-studio/v1/notes/dismiss: POST dismisses the notes for the current user, DELETE shows them again.
	 * Runs on rest_api_init.
	 */
	public static function register_routes(): void {
		register_rest_route(
			'leitvia-studio/v1',
			'/notes/dismiss',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => static function (): \WP_REST_Response {
						update_user_meta( get_current_user_id(), self::NOTES_DISMISSED, 1 );
						return new \WP_REST_Response( array( 'dismissed' => true ) );
					},
					'permission_callback' => static fn(): bool => current_user_can( 'read' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => static function (): \WP_REST_Response {
						delete_user_meta( get_current_user_id(), self::NOTES_DISMISSED );
						return new \WP_REST_Response( array( 'dismissed' => false ) );
					},
					'permission_callback' => static fn(): bool => current_user_can( 'read' ),
				),
				'schema' => static fn(): array => array(
					'$schema'    => 'http://json-schema.org/draft-04/schema#',
					'title'      => 'leitvia-studio-notes',
					'type'       => 'object',
					'properties' => array(
						'dismissed' => array(
							'description' => __( 'Whether the product notes stay hidden for the current user.', 'leitvia-studio' ),
							'type'        => 'boolean',
							'readonly'    => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Page slugs of add-on screens that look like Studio screens: the Studio stylesheet (accent, headings, status
	 * rows, details) loads there, and the screen prints brand() first inside <div class="wrap leitvia-studio">.
	 *
	 * @return list<string>
	 */
	public static function framed_pages(): array {
		/**
		 * Filters the add-on screens that use the frame of Studio screens.
		 *
		 * @param list<string> $pages Page slugs, for example my-addon-settings.
		 */
		return array_values( array_filter( (array) apply_filters( 'leitvia_studio_framed_pages', array() ), 'is_string' ) );
	}

	/**
	 * The product line of Studio screens, for the add-on screens of framed_pages().
	 */
	public static function brand(): void {
		self::render_brand();
	}

	/**
	 * Loads the app on Studio screens, and the stylesheet alone on the add-on screens of framed_pages(). Runs on
	 * admin_enqueue_scripts.
	 */
	public static function enqueue(): void {
		$screen_id  = self::current_screen();
		$framed     = '' === $screen_id && in_array( (string) ( $GLOBALS['plugin_page'] ?? '' ), self::framed_pages(), true );
		$asset_file = dirname( LEITVIA_STUDIO_FILE ) . '/build/admin.asset.php';
		if ( ( '' === $screen_id && ! $framed ) || ! is_readable( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;
		$url   = plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'build/';
		if ( ! $framed ) {
			wp_enqueue_script( 'leitvia-studio-admin', $url . 'admin.js', array_merge( $asset['dependencies'], array( 'leitvia-studio-api' ) ), $asset['version'], true );
		}
		wp_enqueue_style( 'leitvia-studio-admin', $url . 'style-admin.css', array( 'wp-components' ), $asset['version'] );
		wp_style_add_data( 'leitvia-studio-admin', 'rtl', 'replace' );
		// Open Sans for the headings of Studio screens, served from the plugin (Latin subset, 600 and 700).
		$fonts = plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'assets/fonts/open-sans/';
		$faces = '';
		foreach ( array( 600, 700 ) as $weight ) {
			$faces .= sprintf( '@font-face{font-family:"Open Sans";font-style:normal;font-weight:%1$d;font-display:swap;src:url("%2$s") format("woff2");}', $weight, esc_url( $fonts . 'open-sans-latin-' . $weight . '.woff2' ) );
		}
		wp_add_inline_style( 'leitvia-studio-admin', $faces );
		if ( $framed ) {
			return;
		}
		wp_set_script_translations( 'leitvia-studio-admin', 'leitvia-studio' );

		$panels = array();
		foreach ( leitvia_studio()->registry( 'lab_panels' )->all() as $name => $panel ) {
			if ( current_user_can( $panel['capability'] ) ) {
				wp_enqueue_script( $panel['script'] );
				$panels[] = array(
					'name'  => $name,
					'label' => $panel['label'],
					'order' => $panel['order'],
				);
			}
		}
		usort( $panels, static fn( array $a, array $b ): int => $a['order'] <=> $b['order'] );

		$data = array(
			'screen'         => $screen_id,
			'userId'         => get_current_user_id(),
			'previewUrl'     => add_query_arg(
				array(
					'leitvia_studio_preview' => 1,
					'_wpnonce'               => wp_create_nonce( 'leitvia_studio_preview' ),
				),
				home_url( '/' )
			),
			'variations'     => array_map(
				static fn( array $variation ): array => array(
					'slug'  => (string) ( $variation['slug'] ?? '' ),
					'title' => (string) ( $variation['title'] ?? '' ),
				),
				leitvia_studio_contract()->is_valid() ? leitvia_studio_contract()->variations() : array()
			),
			'labPanels'      => $panels,
			// Values the Lab offers when a person approves a pattern outside the contract (Foreign_Patterns::save()).
			'patternReview'  => \LeitviaStudio\Lab\Foreign_Patterns::choices(),
			'canReview'      => current_user_can( 'edit_theme_options' ),
			// Leitvia add-ons with patterns, each its own entry in the source filter of the Lab.
			'patternSources' => \LeitviaStudio\Rest\Lab_Controller::addon_sources(),
			// Exports of add-ons in the token list; Studio's own download is the action "Export".
			'syncTargets'    => array_map(
				static fn( string $name, array $target ): array => array(
					'name'  => $name,
					'label' => (string) $target['label'],
				),
				array_keys( leitvia_studio()->registry( 'sync_targets' )->all() ),
				leitvia_studio()->registry( 'sync_targets' )->all()
			),
			'notesDismissed' => (bool) get_user_meta( get_current_user_id(), self::NOTES_DISMISSED, true ),
			'usageIndex'     => \LeitviaStudio\Lab\Usage_Index::is_built(),
			'brand'          => leitvia_studio_brand()['name'],
			'agentRole'      => (string) ( wp_roles()->role_names[ \LeitviaStudio\Gateway\Gateway::ROLE ] ?? '' ),
			'canManage'      => current_user_can( 'manage_options' ),
			// Names of the steps and codes add-ons add to recipe runs, shown on the Recipes screen.
			'recipeLabels'   => array_map( static fn( array $labels ): object => (object) $labels, \LeitviaStudio\Gateway\Recipes::labels() ),
		);
		wp_add_inline_script( 'leitvia-studio-admin', 'window.leitviaStudioAdmin = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Registers the Studio panels of the Lab detail view. Runs on leitvia_studio_init. Variants holds the test content
	 * (states) too; the Lab hides Annotations for patterns without a wp_block post (src/lab/detail.js).
	 *
	 * @param \LeitviaStudio\Extension\Studio $studio Studio.
	 */
	public static function register_panels( \LeitviaStudio\Extension\Studio $studio ): void {
		$studio->registry( 'lab_panels' )->register(
			'leitvia/variants',
			array(
				'label'      => __( 'Variants', 'leitvia-studio' ),
				'script'     => 'leitvia-studio-admin',
				'order'      => 10,
				'capability' => 'edit_theme_options',
			),
			'leitvia-studio'
		);
		$studio->registry( 'lab_panels' )->register(
			'leitvia/checks',
			array(
				'label'      => __( 'Checks', 'leitvia-studio' ),
				'script'     => 'leitvia-studio-admin',
				'order'      => 30,
				'capability' => 'edit_theme_options',
			),
			'leitvia-studio'
		);
		$studio->registry( 'lab_panels' )->register(
			'leitvia/annotations',
			array(
				'label'      => __( 'Annotations', 'leitvia-studio' ),
				'script'     => 'leitvia-studio-admin',
				'order'      => 40,
				'capability' => 'edit_theme_options',
			),
			'leitvia-studio'
		);
		$studio->registry( 'lab_panels' )->register(
			'leitvia/usage',
			array(
				'label'      => __( 'Usage', 'leitvia-studio' ),
				'script'     => 'leitvia-studio-admin',
				'order'      => 50,
				'capability' => 'edit_theme_options',
			),
			'leitvia-studio'
		);
	}

	/**
	 * Post types whose admin lists and REST responses show the inherited pattern status: pages, posts and the public
	 * post types of the content model. Types without visitors of their own (ads, form entries) carry no patterns and
	 * get no column. Complete after init, priority 9.
	 *
	 * @return list<string>
	 */
	public static function status_types(): array {
		$public = array_filter( \LeitviaStudio\Model\Registrar::post_types(), static fn( string $type ): bool => (bool) get_post_type_object( $type )?->public );
		return array_values( array_unique( array_merge( array( 'page', 'post' ), $public ) ) );
	}

	/**
	 * Hooks the column "Pattern status" into the admin lists of status_types(). Runs on init, priority 20.
	 */
	public static function register_status_column(): void {
		foreach ( self::status_types() as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( self::class, 'add_status_column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( self::class, 'render_status_column' ), 10, 2 );
		}
	}

	/**
	 * Adds the column "Pattern status". Runs on manage_{$post_type}_posts_columns.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function add_status_column( array $columns ): array {
		$columns['leitvia_pattern_status'] = __( 'Pattern status', 'leitvia-studio' );
		return $columns;
	}

	/**
	 * Prints the least mature effective status of the patterns a post uses. Runs on
	 * manage_{$post_type}_posts_custom_column.
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 */
	public static function render_status_column( string $column, int $post_id ): void {
		if ( 'leitvia_pattern_status' !== $column ) {
			return;
		}
		$status = \LeitviaStudio\Lab\Usage_Index::post_status( $post_id );
		echo esc_html( '' === $status ? '' : \LeitviaStudio\Lab\Status::label( $status ) );
	}
}
