<?php
/**
 * Admin menu and screens.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Admin\Admin;

/**
 * Menu with group pages, forwarding of earlier addresses, frame, scripts only on Studio screens, inline data and Lab
 * panels per capability.
 */
class Test_Admin extends WP_UnitTestCase {

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	private static int $admin;

	/**
	 * Creates the users.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- WordPress test API.
		self::$admin = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * Registers the menu as an administrator.
	 */
	public function set_up(): void {
		parent::set_up();
		global $menu, $submenu;
		$menu    = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh admin menu per test.
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh admin menu per test.
		wp_set_current_user( self::$admin );
		Admin::register_menu();
	}

	/**
	 * Resets the screen and the scripts.
	 */
	public function tear_down(): void {
		set_current_screen( 'front' );
		wp_dequeue_script( 'leitvia-studio-admin' );
		wp_deregister_script( 'leitvia-studio-admin' );
		wp_dequeue_style( 'leitvia-studio-admin' );
		wp_deregister_style( 'leitvia-studio-admin' );
		leitvia_studio()->reset_for_tests();
		parent::tear_down();
	}

	/**
	 * The top-level menu sits after Appearance; its pages in order: Start (opens on a click on the menu), AI and agents,
	 * Design, Content and Settings, each group with its tabs.
	 */
	public function test_menu(): void {
		global $menu, $submenu;
		$this->assertSame( 'leitvia-studio', $menu[61][2] );
		$this->assertSame( 'edit_theme_options', $menu[61][1] );
		$this->assertSame( Admin::menu_icon(), $menu[61][6] );
		$this->assertSame(
			array(
				array( 'Start', 'manage_options', 'leitvia-studio-start', 'Start' ),
				array( 'AI and agents', 'edit_theme_options', 'leitvia-studio-ai', 'AI and agents' ),
				array( 'Design', 'edit_theme_options', 'leitvia-studio', 'Design' ),
				array( 'Content', 'manage_options', 'leitvia-studio-content', 'Content' ),
				array( 'Settings', 'manage_options', 'leitvia-studio-settings', 'Settings' ),
			),
			array_map( static fn( array $item ): array => array_slice( $item, 0, 4 ), $submenu['leitvia-studio'] )
		);
		$this->assertSame( array( 'inbox', 'agents', 'recipes' ), array_column( Admin::tabs( 'leitvia-studio-ai' ), 'name' ) );
		$this->assertSame( array( 'tokens', 'lab' ), array_column( Admin::tabs( 'leitvia-studio' ), 'name' ) );
		$this->assertSame( array( 'leitvia-studio-tokens', 'leitvia-studio' ), array_column( Admin::tabs( 'leitvia-studio' ), 'screen' ) );
		$this->assertSame( array( 'model' ), array_column( Admin::tabs( 'leitvia-studio-content' ), 'name' ) );
		$this->assertSame( array(), Admin::tabs( 'leitvia-studio-settings' ) );
		$this->assertSame( array(), Admin::tabs( 'leitvia-studio-start' ) );
		$this->assertFalse( has_action( 'load-' . get_plugin_page_hookname( 'leitvia-studio-start', 'leitvia-studio' ), array( Admin::class, 'load_group' ) ) );
		$this->assertSame( 10, has_action( 'load-' . get_plugin_page_hookname( 'leitvia-studio-ai', 'leitvia-studio' ), array( Admin::class, 'load_group' ) ) );
	}

	/**
	 * Per role: an administrator sees every page and tab; an editor with edit_theme_options sees AI and agents without
	 * the tab Agents, and Design; editor and author without it see no menu at all.
	 */
	public function test_menu_per_role(): void {
		$this->assertSame( array( 'leitvia-studio-start', 'leitvia-studio-ai', 'leitvia-studio', 'leitvia-studio-content', 'leitvia-studio-settings' ), $this->pages_for( self::$admin ) );

		$designer = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_user_by( 'id', $designer )->add_cap( 'edit_theme_options' );
		$this->assertSame( array( 'leitvia-studio-ai', 'leitvia-studio' ), $this->pages_for( $designer ) );
		$this->assertSame( array( 'inbox', 'recipes' ), array_column( Admin::tabs( 'leitvia-studio-ai' ), 'name' ) );
		$this->assertSame( array( 'tokens', 'lab' ), array_column( Admin::tabs( 'leitvia-studio' ), 'name' ) );
		$this->assertSame( array(), Admin::tabs( 'leitvia-studio-content' ) );
		// A tab the user may not see opens the first one instead.
		$_GET['tab'] = 'agents';
		$this->assertSame( 'inbox', Admin::current_tab( 'leitvia-studio-ai' )['name'] );
		unset( $_GET['tab'] );

		foreach ( array( 'editor', 'author' ) as $role ) {
			$this->assertSame( array(), $this->pages_for( self::factory()->user->create( array( 'role' => $role ) ) ), $role );
			$this->assertSame( array(), Admin::tabs( 'leitvia-studio-ai' ), $role );
		}
	}

	/**
	 * Start comes first for who may manage options, so a click on the menu opens it; its screen gets the data of
	 * Setup::start_data(), and the open panel is Start.
	 */
	public function test_menu_start_first_for_admins(): void {
		global $submenu;
		$this->assertSame( 'leitvia-studio-start', $submenu['leitvia-studio'][0][2] );
		\LeitviaStudio\Plugin::register_api_script();
		set_current_screen( get_plugin_page_hookname( 'leitvia-studio-start', 'leitvia-studio' ) );
		Admin::enqueue();
		$data = $this->inline_data();
		$this->assertSame( 'leitvia-studio-start', $data['screen'] );
		$this->assertSame( leitvia_studio_setup_url(), $data['start']['setupUrl'] );
		$this->assertSame( array( 'Home page', 'Imprint', 'Privacy policy', 'Accessibility statement' ), array_column( $data['start']['status'], 'label' ) );
		$GLOBALS['plugin_page'] = 'leitvia-studio-start';
		$this->assertSame( 'leitvia-studio-start', Admin::current_panel() );
		unset( $GLOBALS['plugin_page'] );
	}

	/**
	 * Without manage_options there is no Start: AI and agents stays the first entry of an editor who may edit the
	 * design.
	 */
	public function test_menu_without_start_for_editors(): void {
		global $submenu;
		$designer = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_user_by( 'id', $designer )->add_cap( 'edit_theme_options' );
		$this->assertNotContains( 'leitvia-studio-start', $this->pages_for( $designer ) );
		$this->assertSame( 'leitvia-studio-ai', $submenu['leitvia-studio'][0][2] );
	}

	/**
	 * The count of open changes stands next to AI and agents; the Inbox URL opens its tab.
	 */
	public function test_inbox_bubble_and_url(): void {
		global $submenu;
		$this->assertSame( admin_url( 'admin.php?page=leitvia-studio-ai&tab=inbox' ), Admin::inbox_url() );
		$this->assertSame( admin_url( 'admin.php?page=leitvia-studio-ai&tab=inbox&package=7' ), Admin::inbox_url( 7 ) );

		$id = self::factory()->post->create(
			array(
				'post_type'   => \LeitviaStudio\Gateway\Packages::POST_TYPE,
				'post_status' => 'private',
			)
		);
		update_post_meta( $id, \LeitviaStudio\Gateway\Packages::STATE_META, 'open' );
		$this->pages_for( self::$admin );
		$this->assertStringStartsWith( 'AI and agents <span class="awaiting-mod count-1">', $submenu['leitvia-studio'][1][0] );
		$this->assertStringContainsString( '1 open change package in the Inbox', $submenu['leitvia-studio'][1][0] );
		$this->assertSame( 'AI and agents', $submenu['leitvia-studio'][1][3] );
	}

	/**
	 * Every earlier page slug forwards to its group page and tab with its other query arguments; an earlier ?tab= is
	 * the tab of the group when it has one of that name, else the tab inside the screen (?view=).
	 */
	public function test_forward_url(): void {
		$cases = array(
			array( array( 'page' => 'leitvia-studio-inbox' ), 'admin.php?page=leitvia-studio-ai&tab=inbox' ),
			array(
				array(
					'page'    => 'leitvia-studio-inbox',
					'package' => '12',
				),
				'admin.php?page=leitvia-studio-ai&tab=inbox&package=12',
			),
			array( array( 'page' => 'leitvia-studio-agents' ), 'admin.php?page=leitvia-studio-ai&tab=agents' ),
			array(
				array(
					'page'    => 'leitvia-studio-agents',
					'tab'     => 'inbox',
					'package' => '3',
				),
				'admin.php?page=leitvia-studio-ai&tab=inbox&package=3',
			),
			array(
				array(
					'page' => 'leitvia-studio-agents',
					'tab'  => 'autonomy',
				),
				'admin.php?page=leitvia-studio-ai&tab=agents&view=autonomy',
			),
			array(
				array(
					'page'   => 'leitvia-studio-recipes',
					'recipe' => 'leitvia/company',
				),
				'admin.php?page=leitvia-studio-ai&tab=recipes&recipe=leitvia%2Fcompany',
			),
			array(
				array(
					'page' => 'leitvia-studio-tokens',
					'set'  => '5',
				),
				'admin.php?page=leitvia-studio&tab=tokens&set=5',
			),
			array(
				array(
					'page' => 'leitvia-studio-model',
					'tab'  => 'details',
				),
				'admin.php?page=leitvia-studio-content&tab=model&view=details',
			),
			array( array( 'page' => 'leitvia-studio-settings' ), '' ),
			array( array( 'page' => 'leitvia-studio' ), '' ),
		);
		foreach ( $cases as list( $get, $url ) ) {
			$_GET = $get;
			$this->assertSame( '' === $url ? '' : admin_url( $url ), Admin::forward_url(), (string) wp_json_encode( $get ) );
		}
		$_GET = array();
		$this->assertSame( 10, has_action( 'admin_page_access_denied', array( Admin::class, 'forward' ) ) );
		$this->assertSame( 10, has_action( 'wp_admin_page_not_found', array( Admin::class, 'forward' ) ) );
		$this->assertSame( 10, has_action( 'admin_init', array( Admin::class, 'forward' ) ) );
	}

	/**
	 * A Lab address of the time before the group pages, ?pattern= without ?tab=, opens the tab Pattern Lab.
	 */
	public function test_lab_address_opens_the_lab_tab(): void {
		$GLOBALS['plugin_page'] = 'leitvia-studio';
		$_GET['pattern']        = 'pattern:leitvia/hero-split-image';
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=leitvia-studio&pattern=pattern%3Aleitvia%2Fhero-split-image';
		$redirect               = static function ( string $location ): string {
			throw new RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test only.
		};
		add_filter( 'wp_redirect', $redirect );
		try {
			Admin::load_group();
			$this->fail( 'no redirect' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( '/wp-admin/admin.php?page=leitvia-studio&pattern=pattern%3Aleitvia%2Fhero-split-image&tab=lab', $e->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $redirect );
			unset( $GLOBALS['plugin_page'], $_GET['pattern'] );
		}
	}

	/**
	 * The filter leitvia_studio_content_tabs adds tabs of add-ons to Content, shown by their capability, with their
	 * script in the inline data; the browser title names the open tab.
	 */
	public function test_content_tabs_of_addons(): void {
		$filter = static fn( array $tabs ): array => $tabs + array(
			'places' => array(
				'title'      => 'Places',
				'capability' => 'edit_posts',
				'script'     => 'test-addon-places',
			),
			'hidden' => array(
				'title'      => 'Hidden',
				'capability' => 'do_not_allow',
			),
		);
		add_filter( 'leitvia_studio_content_tabs', $filter );
		wp_register_script( 'test-addon-places', 'https://example.org/places.js', array(), '1', true );
		\LeitviaStudio\Plugin::register_api_script();
		$GLOBALS['plugin_page'] = 'leitvia-studio-content';
		$_GET['tab']            = 'places';
		set_current_screen( get_plugin_page_hookname( 'leitvia-studio-content', 'leitvia-studio' ) );
		Admin::enqueue();
		Admin::load_group();
		$title = apply_filters( 'admin_title', 'Content &lsaquo; Site', 'Content' );
		$panel = Admin::current_panel();
		unset( $GLOBALS['plugin_page'], $_GET['tab'] );
		remove_all_filters( 'admin_title' );
		remove_filter( 'leitvia_studio_content_tabs', $filter );

		$this->assertSame(
			array(
				array(
					'name'   => 'model',
					'title'  => 'Content Model',
					'screen' => 'leitvia-studio-model',
				),
				array(
					'name'   => 'places',
					'title'  => 'Places',
					'screen' => '',
				),
			),
			$this->inline_data()['tabs']
		);
		$this->assertTrue( wp_script_is( 'test-addon-places' ) );
		$this->assertSame( 'Places &lsaquo; Content &lsaquo; Site', $title );
		$this->assertSame( '', $panel );
	}

	/**
	 * Page slugs of the menu "Leitvia" for a user.
	 *
	 * @param int $user User ID.
	 * @return list<string>
	 */
	private function pages_for( int $user ): array {
		global $menu, $submenu;
		wp_set_current_user( $user );
		$menu    = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh admin menu.
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh admin menu.
		Admin::register_menu();
		return array_column( $submenu['leitvia-studio'] ?? array(), 2 );
	}

	/**
	 * Every screen prints only the frame with the notes and the app root.
	 */
	public function test_render_prints_the_frame(): void {
		set_current_screen( 'toplevel_page_leitvia-studio' );
		$slot = '';
		add_action(
			'leitvia_studio_screen_notes',
			static function ( string $screen_id ) use ( &$slot ): void {
				$slot = $screen_id;
			}
		);
		ob_start();
		Admin::render();
		$html = (string) ob_get_clean();

		$this->assertSame( 'leitvia-studio', $slot );
		$this->assertStringContainsString( '<div id="leitvia-studio-root" data-screen="leitvia-studio-design"></div>', $html );
		// Only name and mark in the product line; the maker link sits in the Help tab.
		$this->assertStringContainsString( '<span class="leitvia-studio-brand__name">Leitvia Studio</span></p>', $html );
		$this->assertStringNotContainsString( 'cms-admins.de', $html );
		Admin::help_tab();
		$this->assertSame( '<p>Leitvia Studio <a href="https://www.cms-admins.de/">by CMS ADMINS</a></p>', get_current_screen()->get_help_tab( 'leitvia-studio-about' )['content'] ?? '' );
		$this->assertStringStartsWith( 'data:image/svg+xml;base64,', Admin::menu_icon() );
		$this->assertMatchesRegularExpression( '#<svg [^>]*aria-hidden="true"#', $html );
	}

	/**
	 * Add-on screens of leitvia_studio_framed_pages get the Studio stylesheet and fonts, but not the app.
	 */
	public function test_framed_pages_get_the_stylesheet_only(): void {
		\LeitviaStudio\Plugin::register_api_script();
		$filter = static fn( array $pages ): array => array_merge( $pages, array( 'my-addon-settings' ) );
		add_filter( 'leitvia_studio_framed_pages', $filter );
		set_current_screen( 'leitvia-studio_page_my-addon-settings' );
		$GLOBALS['plugin_page'] = 'my-addon-settings';
		Admin::enqueue();
		unset( $GLOBALS['plugin_page'] );
		remove_filter( 'leitvia_studio_framed_pages', $filter );

		$this->assertTrue( wp_style_is( 'leitvia-studio-admin' ) );
		$this->assertFalse( wp_script_is( 'leitvia-studio-admin' ) );
		$this->assertStringContainsString( 'open-sans-latin-700.woff2', implode( '', wp_styles()->get_data( 'leitvia-studio-admin', 'after' ) ) );
		ob_start();
		Admin::brand();
		$this->assertStringContainsString( 'leitvia-studio-brand__name', (string) ob_get_clean() );
	}

	/**
	 * The app loads on Studio screens only.
	 */
	public function test_scripts_only_on_studio_screens(): void {
		\LeitviaStudio\Plugin::register_api_script();
		set_current_screen( 'dashboard' );
		Admin::enqueue();
		$this->assertFalse( wp_script_is( 'leitvia-studio-admin' ) );
		$this->assertFalse( wp_style_is( 'leitvia-studio-admin' ) );

		set_current_screen( 'toplevel_page_leitvia-studio' );
		Admin::enqueue();
		$this->assertTrue( wp_script_is( 'leitvia-studio-admin' ) );
		$this->assertTrue( wp_style_is( 'leitvia-studio-admin' ) );
		$this->assertContains( 'leitvia-studio-api', wp_scripts()->registered['leitvia-studio-admin']->deps );
		$this->assertContains( 'wp-components', wp_styles()->registered['leitvia-studio-admin']->deps );
		$faces = implode( '', wp_styles()->get_data( 'leitvia-studio-admin', 'after' ) );
		$this->assertStringContainsString( 'assets/fonts/open-sans/open-sans-latin-600.woff2', $faces );
		$this->assertStringContainsString( 'assets/fonts/open-sans/open-sans-latin-700.woff2', $faces );

		$data = $this->inline_data();
		$this->assertSame( 'leitvia-studio', $data['screen'] );
		$this->assertStringContainsString( 'leitvia_studio_preview=1', $data['previewUrl'] );
		$this->assertStringContainsString( '_wpnonce=' . wp_create_nonce( 'leitvia_studio_preview' ), $data['previewUrl'] );
	}

	/**
	 * Lab panels reach the app only for users with their capability, sorted by order; variations come from the contract.
	 */
	public function test_inline_data_filters_lab_panels_by_capability(): void {
		switch_theme( 'leitvia' );
		add_action(
			'leitvia_studio_init',
			static function ( \LeitviaStudio\Extension\Studio $studio ): void {
				$studio->extensions()->register(
					'test-addon',
					array(
						'label'           => 'Test add-on',
						'version'         => '1.0.0',
						'requires_studio' => '0.1.0',
						'requires_api'    => 1,
					)
				);
				foreach ( array( array( 'first', 'edit_theme_options' ), array( 'network', 'manage_network_options' ) ) as list( $name, $capability ) ) {
					$studio->registry( 'lab_panels' )->register(
						"test-addon/{$name}",
						array(
							'label'      => $name,
							'script'     => 'test-addon-panel',
							'order'      => 1,
							'capability' => $capability,
						),
						'test-addon'
					);
				}
			}
		);
		leitvia_studio()->reset_for_tests();
		$user = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_userdata( $user )->add_cap( 'edit_theme_options' );
		wp_set_current_user( $user );

		set_current_screen( 'toplevel_page_leitvia-studio' );
		Admin::enqueue();
		$data = $this->inline_data();

		$this->assertSame( array( 'test-addon/first', 'leitvia/variants', 'leitvia/checks', 'leitvia/annotations', 'leitvia/usage' ), array_column( $data['labPanels'], 'name' ) );
		$this->assertContains(
			array(
				'slug'  => 'warm-editorial-dark',
				'title' => 'Warm Editorial Dark',
			),
			$data['variations']
		);
	}

	/**
	 * The Recipes screen gets the labels add-ons give their recipe steps and codes; values that are no text drop out.
	 */
	public function test_inline_data_carries_recipe_step_labels(): void {
		add_filter(
			'leitvia_studio_recipe_step_labels',
			static fn( array $labels ): array => array_merge_recursive(
				$labels,
				array(
					'steps' => array(
						'myImport' => 'Sample images',
						'broken'   => array( 'no text' ),
					),
					'codes' => array( 'images_pending' => 'Waits for the images.' ),
				)
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'toplevel_page_leitvia-studio' );
		Admin::enqueue();
		$data = $this->inline_data();
		$this->assertSame( array( 'myImport' => 'Sample images' ), $data['recipeLabels']['steps'] );
		$this->assertSame( array( 'images_pending' => 'Waits for the images.' ), $data['recipeLabels']['codes'] );
	}

	/**
	 * Data the app reads from window.leitviaStudioAdmin.
	 *
	 * @return array<string, mixed>
	 */
	private function inline_data(): array {
		$before = (array) wp_scripts()->get_data( 'leitvia-studio-admin', 'before' );
		$this->assertCount( 1, array_filter( $before ) );
		$this->assertSame( 1, preg_match( '/^window\.leitviaStudioAdmin = (.*);$/s', (string) end( $before ), $match ) );
		return json_decode( $match[1], true );
	}
}
