<?php
/**
 * Admin menu and screens of Leitvia Studio.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the menu "Leitvia": group pages whose tabs are the screens (groups()) and Settings. Every page is one React
 * root; src/admin/screens/ holds one file per screen and per group page.
 */
final class Admin {

	/**
	 * Screens by their name, the file in src/admin/screens/ and the page slug they had before the group pages
	 * (leitvia-studio is the Lab). Settings is a page of its own.
	 */
	public const SCREENS = array(
		'leitvia-studio'          => array(
			'capability' => 'edit_theme_options',
		),
		'leitvia-studio-inbox'    => array(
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
		'leitvia-studio-agents'   => array(
			'capability' => 'manage_options',
		),
		'leitvia-studio-settings' => array(
			'capability' => 'manage_options',
		),
		'leitvia-studio-start'    => array(
			'capability' => 'manage_options',
		),
	);

	/**
	 * Doc page of each screen (path below /docs/, Docs::url()), linked as "How does it work?" after its intro sentence.
	 */
	public const DOCS = array(
		'leitvia-studio'          => 'design/patterns',
		'leitvia-studio-inbox'    => 'agents/inbox',
		'leitvia-studio-tokens'   => 'design/tokens',
		'leitvia-studio-model'    => 'content/model',
		'leitvia-studio-recipes'  => 'content/recipes',
		'leitvia-studio-agents'   => 'agents/connect',
		'leitvia-studio-settings' => 'settings',
		'leitvia-studio-start'    => 'setup',
	);

	/**
	 * Pages of the menu without tabs: each is one screen of its own name, shown with the capability of SCREENS.
	 */
	public const PAGES = array( 'leitvia-studio-start', 'leitvia-studio-settings' );

	/**
	 * Page slug of Start, the first entry of the menu for who may manage options; it opens the setup assistant.
	 */
	public const START_SLUG = 'leitvia-studio-start';

	/**
	 * Earlier page slugs of screens that are tabs now: page slug and tab they forward to (forward_url()). The forwards
	 * stay for good: links in mails, bookmarks and the Leitvia account on sites of any Studio version rely on them.
	 */
	public const MOVED = array(
		'leitvia-studio-inbox'   => array( 'leitvia-studio-ai', 'inbox' ),
		'leitvia-studio-agents'  => array( 'leitvia-studio-ai', 'agents' ),
		'leitvia-studio-recipes' => array( 'leitvia-studio-ai', 'recipes' ),
		'leitvia-studio-tokens'  => array( 'leitvia-studio', 'tokens' ),
		'leitvia-studio-model'   => array( 'leitvia-studio-content', 'model' ),
	);

	/**
	 * Page slug of the group with the Inbox, the first entry of the menu for everyone else who may decide on changes.
	 */
	public const INBOX_SLUG = 'leitvia-studio-ai';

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
	 * Pages of the menu in their order, each with its title and its tabs: title, the screen it shows, and for tabs of
	 * add-ons their capability and script. The PAGES have no tabs.
	 *
	 * @return array<string, array{title: string, tabs: array<array-key, array<string, string>>}>
	 */
	private static function groups(): array {
		return array(
			'leitvia-studio-start'    => array(
				'title' => __( 'Start', 'leitvia-studio' ),
				'tabs'  => array(),
			),
			'leitvia-studio-ai'       => array(
				'title' => __( 'AI and agents', 'leitvia-studio' ),
				'tabs'  => array(
					'inbox'   => array(
						'title'  => __( 'Inbox', 'leitvia-studio' ),
						'screen' => 'leitvia-studio-inbox',
					),
					'agents'  => array(
						'title'  => __( 'Agents', 'leitvia-studio' ),
						'screen' => 'leitvia-studio-agents',
					),
					'recipes' => array(
						'title'  => __( 'Recipes', 'leitvia-studio' ),
						'screen' => 'leitvia-studio-recipes',
					),
				),
			),
			'leitvia-studio'          => array(
				'title' => __( 'Design', 'leitvia-studio' ),
				'tabs'  => array(
					'tokens' => array(
						'title'  => __( 'Tokens', 'leitvia-studio' ),
						'screen' => 'leitvia-studio-tokens',
					),
					'lab'    => array(
						'title'  => __( 'Pattern Lab', 'leitvia-studio' ),
						'screen' => 'leitvia-studio',
					),
				),
			),
			'leitvia-studio-content'  => array(
				'title' => __( 'Content', 'leitvia-studio' ),
				/**
				 * Filters the tabs of the page Content. A tab of an add-on gives its title, the capability that shows it
				 * (default manage_options) and the handle of its script, which registers the component with
				 * window.leitviaStudio.registerContentTab( name, Component ).
				 *
				 * @param array<string, array<string, string>> $tabs Tabs by name, for example
				 *                                                   'my-addon-places' => array( 'title' => 'Places', 'capability' => 'edit_posts', 'script' => 'my-addon-places' ).
				 */
				'tabs'  => (array) apply_filters(
					'leitvia_studio_content_tabs',
					array(
						'model' => array(
							'title'  => __( 'Content Model', 'leitvia-studio' ),
							'screen' => 'leitvia-studio-model',
						),
					)
				),
			),
			'leitvia-studio-settings' => array(
				'title' => __( 'Settings', 'leitvia-studio' ),
				'tabs'  => array(),
			),
		);
	}

	/**
	 * The tabs of a group page the current user may see, in their order; a tab the user may not see is missing.
	 *
	 * @param string $page Page slug.
	 * @return list<array{name: string, title: string, screen: string, capability: string, script: string}>
	 */
	public static function tabs( string $page ): array {
		$tabs = array();
		foreach ( self::groups()[ $page ]['tabs'] ?? array() as $name => $tab ) {
			$screen     = (string) ( $tab['screen'] ?? '' );
			$capability = (string) ( self::SCREENS[ $screen ]['capability'] ?? $tab['capability'] ?? 'manage_options' );
			if ( ! is_string( $name ) || '' === (string) ( $tab['title'] ?? '' ) || ! current_user_can( $capability ) ) {
				continue;
			}
			$tabs[] = array(
				'name'       => sanitize_key( $name ),
				'title'      => (string) $tab['title'],
				'screen'     => $screen,
				'capability' => $capability,
				'script'     => (string) ( $tab['script'] ?? '' ),
			);
		}
		return $tabs;
	}

	/**
	 * The open tab of a group page: the one in ?tab= when the user may see it, else the first; null without any.
	 *
	 * @param string $page Page slug.
	 * @return array{name: string, title: string, screen: string, capability: string, script: string}|null
	 */
	public static function current_tab( string $page ): ?array {
		$tabs = self::tabs( $page );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which tab is open.
		$name = sanitize_key( wp_unslash( (string) ( $_GET['tab'] ?? '' ) ) );
		return array_column( $tabs, null, 'name' )[ $name ] ?? $tabs[0] ?? null;
	}

	/**
	 * Name of the screen open in the current request, such as leitvia-studio-inbox for the tab Inbox, also for add-ons
	 * that show notes on one screen; '' outside Studio screens.
	 */
	public static function current_panel(): string {
		$page = (string) ( $GLOBALS['plugin_page'] ?? '' );
		if ( in_array( $page, self::PAGES, true ) ) {
			return $page;
		}
		return (string) ( self::current_tab( $page )['screen'] ?? '' );
	}

	/**
	 * Adds the menu after Appearance. Runs on admin_menu.
	 */
	public static function register_menu(): void {
		$brand = leitvia_studio_brand();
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
		$groups               = self::groups();
		// AI and agents and then Start come last at position 0, so a click on the top-level menu opens Start, or AI and
		// agents for who may not see Start. Added first, WordPress would put the page of the top-level menu (Design) in
		// front of them.
		$first = array( self::INBOX_SLUG, self::START_SLUG );
		foreach ( array_merge( array_diff( array_keys( $groups ), $first ), $first ) as $slug ) {
			$tabs       = self::tabs( $slug );
			$capability = in_array( $slug, self::PAGES, true ) ? self::SCREENS[ $slug ]['capability'] : ( $tabs[0]['capability'] ?? '' );
			// A group without a tab the user may see is left out.
			if ( '' === $capability ) {
				continue;
			}
			$title = $groups[ $slug ]['title'];
			$label = self::INBOX_SLUG === $slug && in_array( 'inbox', array_column( $tabs, 'name' ), true ) ? $title . self::inbox_bubble() : $title;
			$hook  = add_submenu_page( 'leitvia-studio', $title, $label, $capability, $slug, array( self::class, 'render' ), in_array( $slug, $first, true ) ? 0 : null );
			if ( $hook ) {
				self::$hooks[ $hook ] = $slug;
				if ( ! in_array( $slug, self::PAGES, true ) ) {
					add_action( 'load-' . $hook, array( self::class, 'load_group' ) );
				}
			}
		}
	}

	/**
	 * The count bubble of open changes next to "AI and agents", like the one of Comments; '' without any.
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
					/* translators: %s: number of change packages. */
					_n( '%s open change package in the Inbox', '%s open change packages in the Inbox', $count, 'leitvia-studio' ),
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
					'tab'     => 'inbox',
					'package' => $package,
				)
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * On a group page before it renders: a Lab address of the time before the group pages (?pattern= without ?tab=)
	 * opens the tab Pattern Lab, and the browser title names the open tab before the group. Runs on load-{hook}.
	 */
	public static function load_group(): void {
		$page = (string) ( $GLOBALS['plugin_page'] ?? '' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only forwards to another tab.
		if ( 'leitvia-studio' === $page && ! isset( $_GET['tab'] ) && isset( $_GET['pattern'] ) && wp_safe_redirect( add_query_arg( 'tab', 'lab' ) ) ) {
			exit;
		}
		$tab = self::current_tab( $page );
		if ( $tab ) {
			add_filter(
				'admin_title',
				// The separator of the admin title of WordPress.
				static fn( string $title ): string => $tab['title'] . ' &lsaquo; ' . $title
			);
		}
	}

	/**
	 * Forwards an earlier address of a screen that is a tab now (MOVED) to its group page. Runs on
	 * admin_page_access_denied, when menu.php refuses the page it no longer knows, on wp_admin_page_not_found, when
	 * menu.php of WordPress 7.2 stops it with 404, and on admin_init (after menu.php) when it lets the request through,
	 * before admin.php stops at the unknown page.
	 */
	public static function forward(): void {
		$url = self::forward_url();
		if ( '' !== $url && wp_safe_redirect( $url ) ) {
			exit;
		}
	}

	/**
	 * New address for a request of an earlier page slug with all its query arguments, '' for any other request. Its
	 * ?tab= picks the tab when the group has one of that name (Agents with ?tab=inbox), else it stays the tab inside
	 * the screen as ?view=.
	 */
	public static function forward_url(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads where to go.
		$page = sanitize_key( wp_unslash( (string) ( $_GET['page'] ?? '' ) ) );
		if ( ! isset( self::MOVED[ $page ] ) ) {
			return '';
		}
		$args = wp_unslash( array_filter( $_GET, 'is_string' ) );
		// phpcs:enable
		list( $target, $tab ) = self::MOVED[ $page ];
		$old                  = sanitize_key( $args['tab'] ?? '' );
		unset( $args['page'], $args['tab'] );
		if ( isset( self::groups()[ $target ]['tabs'][ $old ] ) ) {
			$tab = $old;
		} elseif ( '' !== $old ) {
			$args['view'] = $old;
		}
		return add_query_arg(
			array_map(
				'rawurlencode',
				array(
					'page' => $target,
					'tab'  => $tab,
				) + $args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Page slug of the current Studio screen, '' elsewhere.
	 */
	public static function current_screen(): string {
		$screen = get_current_screen();
		return $screen ? ( self::$hooks[ $screen->id ] ?? '' ) : '';
	}

	/**
	 * Prints the frame of a screen; the app renders into the root element, with the module of the page from
	 * src/admin/screens/ (the Design page has its own, leitvia-studio.js is the Lab).
	 */
	public static function render(): void {
		$screen = get_current_screen();
		$slug   = self::current_screen();
		?>
		<div class="wrap leitvia-studio">
			<?php self::render_brand(); ?>
			<?php echo wp_kses_post( self::render_slot( $screen ? $screen->id : '' ) ); ?>
			<div id="leitvia-studio-root" data-screen="<?php echo esc_attr( 'leitvia-studio' === $slug ? 'leitvia-studio-design' : $slug ); ?>"></div>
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
	 * Product line above the screen title: the Leitvia mark and "Leitvia Studio", nothing else. The mark is decorative
	 * (the text names the product), inlined from assets/ so no request leaves the site. Another brand (filter
	 * leitvia_studio_brand) shows its name and its logo as a decorative image. The maker or support link sits in the
	 * Help tab (help_tab()).
	 */
	private static function render_brand(): void {
		$brand = leitvia_studio_brand();
		$logo  = '' === $brand['logo_url'] ? self::mark() : '<img src="' . esc_url( $brand['logo_url'] ) . '" alt="" class="leitvia-studio-brand__logo">';
		$svg   = array(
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
			'<p class="leitvia-studio-brand">%1$s<span class="leitvia-studio-brand__name">%2$s</span></p>',
			wp_kses( $logo, $svg ),
			esc_html( $brand['name'] )
		);
	}

	/**
	 * Help tab of the Studio screens with the link the product line had: the support link of another brand, else
	 * "Leitvia Studio by <maker>" with the link to the maker under the default brand. No tab for a brand without
	 * a support link. Runs from enqueue(), before WordPress prints the screen meta.
	 */
	public static function help_tab(): void {
		$screen = get_current_screen();
		$brand  = leitvia_studio_brand();
		$link   = '';
		if ( '' !== $brand['support_url'] ) {
			$link = '<a href="' . esc_url( $brand['support_url'] ) . '">' . esc_html__( 'Support', 'leitvia-studio' ) . '</a>';
		} elseif ( '' === $brand['logo_url'] && __( 'Leitvia Studio', 'leitvia-studio' ) === $brand['name'] ) {
			/* translators: %s: name of the maker, such as CMS ADMINS. */
			$link = esc_html( $brand['name'] ) . ' <a href="' . esc_url( $brand['vendor_url'] ) . '">' . esc_html( sprintf( __( 'by %s', 'leitvia-studio' ), $brand['vendor'] ) ) . '</a>';
		}
		if ( ! $screen || '' === $link ) {
			return;
		}
		$screen->add_help_tab(
			array(
				'id'      => 'leitvia-studio-about',
				'title'   => $brand['name'],
				'content' => '<p>' . $link . '</p>',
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
		if ( 'leitvia-studio-settings' !== $slug || \LeitviaStudio\Settings\Registry::pro_active() || __( 'Leitvia Studio', 'leitvia-studio' ) !== leitvia_studio_brand()['name'] ) {
			return;
		}
		echo wp_kses_post( self::pro_note_markup() );
	}

	/**
	 * Address of the plans of Leitvia Pro in the language of a locale, for the note and the Pro tab of Settings.
	 *
	 * @param string $locale Locale, such as de_DE.
	 */
	public static function pro_url( string $locale ): string {
		return leitvia_studio_brand()['product_url'] . ( str_starts_with( $locale, 'de' ) ? 'de/preise/' : 'pricing/' );
	}

	/**
	 * Markup of the note on Leitvia Pro.
	 */
	public static function pro_note_markup(): string {
		return sprintf(
			'<p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p>',
			esc_html__( 'Leitvia Pro', 'leitvia-studio' ),
			esc_html__( 'adds the blocks Slider, Scroll story, Before and after and Entry list, and twelve industry kits with their own brand, pages and patterns. Everything in Leitvia Studio stays free.', 'leitvia-studio' ),
			esc_url( self::pro_url( get_user_locale() ) ),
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
		if ( '' === $screen_id && ! $framed ) {
			return;
		}
		// The Help tab does not need the build.
		self::help_tab();
		if ( ! is_readable( $asset_file ) ) {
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
			// Start value of the count bubble next to the Inbox in the menu (src/admin/inbox/store.js).
			'inboxOpen'      => current_user_can( 'edit_theme_options' ) ? \LeitviaStudio\Gateway\Packages::count_open() : 0,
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
			// Help link "How does it work?" after the intro of each screen (src/admin/intro.js), by screen module.
			'docs'           => array_map( array( \LeitviaStudio\Settings\Docs::class, 'url' ), self::DOCS ),
			// Names of the steps and codes add-ons add to recipe runs, shown on the Recipes screen.
			'recipeLabels'   => array_map( static fn( array $labels ): object => (object) $labels, \LeitviaStudio\Gateway\Recipes::labels() ),
		);
		// The tabs of a group page; add-on tabs bring their script.
		$tabs = self::tabs( $screen_id );
		foreach ( $tabs as $tab ) {
			if ( '' !== $tab['script'] ) {
				wp_enqueue_script( $tab['script'] );
			}
		}
		$data['tabs'] = array_map( static fn( array $tab ): array => array_intersect_key( $tab, array_flip( array( 'name', 'title', 'screen' ) ) ), $tabs );
		if ( 'leitvia-studio-settings' === $screen_id ) {
			$data['settings'] = \LeitviaStudio\Settings\Registry::client_data( get_current_user_id() );
			// The media modal for fields of the type media (src/admin/settings/controls/media.js).
			wp_enqueue_media();
		}
		if ( 'leitvia-studio-ai' === $screen_id ) {
			// What the apply dialog of the Recipes screen ticks at first: every part on a fresh site, else the content.
			$data['recipesFresh'] = \LeitviaStudio\Gateway\Recipes::fresh_site();
		}
		if ( self::START_SLUG === $screen_id ) {
			$data['start'] = \LeitviaStudio\Setup\Setup::start_data();
		}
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
