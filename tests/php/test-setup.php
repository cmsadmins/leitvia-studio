<?php
/**
 * Setup assistant: state, redirect after the activation, draft per user and its routes.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Setup\Draft;
use LeitviaStudio\Setup\Setup;

/**
 * The redirect happens once and only after a single activation, the draft keeps only values of its sources, the key
 * opens the draft of one user on one site, and the routes need manage_options.
 */
class Test_Setup extends WP_UnitTestCase {

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	private static int $admin;

	/**
	 * Creates the administrator.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- WordPress test API.
		self::$admin = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * Leitvia theme, its patterns and the recipes of Studio, signed in as the administrator.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		_register_theme_block_patterns();
		wp_clean_theme_json_cache();
		leitvia_studio()->reset_for_tests();
		wp_set_current_user( self::$admin );
		delete_option( Setup::OPTION );
		delete_transient( Setup::REDIRECT );
	}

	/**
	 * Only a single activation by a person who may manage options and has neither finished nor skipped the assistant
	 * opens it.
	 */
	public function test_should_redirect_only_single_activation(): void {
		set_transient( Setup::REDIRECT, self::$admin, MINUTE_IN_SECONDS );
		$this->assertTrue( Setup::should_redirect( self::$admin, array( 'activate' => 'true' ), false, false, false ) );
		update_option( Setup::OPTION, 'started' );
		$this->assertTrue( Setup::should_redirect( self::$admin, array(), false, false, false ) );

		$this->assertFalse( Setup::should_redirect( self::$admin, array( 'activate-multi' => 'true' ), false, false, false ), 'bulk' );
		$this->assertFalse( Setup::should_redirect( self::$admin, array(), true, false, false ), 'network admin' );
		$this->assertFalse( Setup::should_redirect( self::$admin, array(), false, true, false ), 'cli' );
		$this->assertFalse( Setup::should_redirect( self::$admin, array(), false, false, true ), 'ajax' );
		foreach ( array( 'done', 'skipped' ) as $state ) {
			update_option( Setup::OPTION, $state );
			$this->assertFalse( Setup::should_redirect( self::$admin, array(), false, false, false ), $state );
		}
		delete_option( Setup::OPTION );

		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertFalse( Setup::should_redirect( $other, array(), false, false, false ), 'other user' );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		set_transient( Setup::REDIRECT, $editor, MINUTE_IN_SECONDS );
		$this->assertFalse( Setup::should_redirect( $editor, array(), false, false, false ), 'no manage_options' );
		delete_transient( Setup::REDIRECT );
		$this->assertFalse( Setup::should_redirect( self::$admin, array(), false, false, false ), 'no activation' );
	}

	/**
	 * The activation leaves the mark of its user; the first admin request redirects and takes the mark, the second
	 * stays where it is.
	 */
	public function test_redirect_happens_once(): void {
		Setup::activate( true );
		$this->assertFalse( get_transient( Setup::REDIRECT ), 'network wide' );
		add_filter( 'wp_doing_ajax', '__return_true' );
		Setup::activate();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertFalse( get_transient( Setup::REDIRECT ), 'ajax' );
		Setup::activate();
		$this->assertSame( self::$admin, (int) get_transient( Setup::REDIRECT ) );
		$to    = '';
		$catch = static function ( string $location ) use ( &$to ): string {
			$to = $location;
			throw new RuntimeException( 'redirect' );
		};
		add_filter( 'wp_redirect', $catch );
		try {
			Setup::maybe_redirect();
		} catch ( RuntimeException $e ) {
			unset( $e );
		}
		$this->assertSame( admin_url( 'admin.php?page=leitvia-setup' ), $to );
		$this->assertFalse( get_transient( Setup::REDIRECT ) );

		$to = '';
		Setup::maybe_redirect();
		remove_filter( 'wp_redirect', $catch );
		$this->assertSame( '', $to );
		$this->assertSame( admin_url( 'admin.php?page=leitvia-setup&step=license' ), leitvia_studio_setup_url( 'license' ) );
		$this->assertSame( admin_url( 'admin.php?page=leitvia-studio-start' ), leitvia_studio_start_url() );
	}

	/**
	 * Values without a source in the site are dropped: an unknown recipe, a slug that is no variation, a color that is
	 * no hex value, the logo of a private post of someone else, a page outside the recipe, an unregistered pattern.
	 */
	public function test_draft_sanitize_drops_foreign_values(): void {
		$owner   = self::factory()->user->create( array( 'role' => 'editor' ) );
		$private = self::factory()->post->create(
			array(
				'post_author' => $owner,
				'post_status' => 'private',
			)
		);
		$foreign = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $private );
		$public  = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		// Who may manage options but not read the private posts of others.
		$user = self::factory()->user->create( array( 'role' => 'author' ) );
		get_user_by( 'id', $user )->add_cap( 'manage_options' );
		wp_set_current_user( $user );

		$draft = Draft::sanitize(
			array(
				'recipe'   => 'leitvia/unknown',
				'mode'     => 'god',
				'look'     => array(
					'variation' => '../x',
					'colors'    => 'clay',
					'accent'    => 'red',
				),
				'identity' => array(
					'name' => '<b>Studio</b> North',
					'logo' => $foreign,
				),
				'company'  => array(
					'organization_city'  => 'Sample town',
					'organization_dummy' => 'x',
				),
				'pages'    => array( 'home', 'imprint', 'elsewhere' ),
				'swaps'    => array(
					'header'   => 'leitvia/no-such-pattern',
					'sections' => array(
						'home'      => array( 0 => 'leitvia/no-such-pattern' ),
						'elsewhere' => array( 0 => 'leitvia/no-such-pattern' ),
					),
				),
				'replace'  => array( 'header', 'database' ),
			)
		);
		$this->assertArrayNotHasKey( 'recipe', $draft );
		$this->assertArrayNotHasKey( 'mode', $draft );
		$this->assertSame(
			array(
				'variation' => '',
				'colors'    => 'clay',
				'accent'    => '',
			),
			$draft['look']
		);
		$this->assertSame(
			array(
				'name' => 'Studio North',
				'logo' => 0,
			),
			$draft['identity']
		);
		$this->assertSame( array( 'organization_city' => 'Sample town' ), $draft['company'] );
		$this->assertSame( array( 'home', 'imprint' ), $draft['pages'] );
		$this->assertSame( array( 'sections' => array() ), $draft['swaps'] );
		$this->assertSame( array( 'header' ), $draft['replace'] );

		$this->assertSame( $public, Draft::sanitize( array( 'identity' => array( 'logo' => $public ) ) )['identity']['logo'] );

		// The rights of the draft's user count, not those of who is signed in.
		$this->assertSame( $foreign, Draft::sanitize( array( 'identity' => array( 'logo' => $foreign ) ), self::$admin )['identity']['logo'] );
		update_user_meta( $user, Draft::META, array( 'identity' => array( 'logo' => $foreign ) ) );
		update_user_meta( $user, \LeitviaStudio\Settings\Mode::META, 'expert' );
		wp_set_current_user( self::$admin );
		$this->assertSame( 0, Draft::sanitize( array( 'identity' => array( 'logo' => $foreign ) ), $user )['identity']['logo'] );
		$this->assertSame( 0, Draft::get( $user )['identity']['logo'] );
		$this->assertSame( 'expert', Draft::get( $user )['mode'] );
		$this->assertSame( '#8a3b2e', Draft::sanitize( array( 'look' => array( 'accent' => '#8A3B2E' ) ) )['look']['accent'] );
		$this->assertSame(
			array( 'about' ),
			Draft::sanitize(
				array(
					'recipe' => 'leitvia/blog',
					'pages'  => array( 'home', 'about' ),
				)
			)['pages'],
			'pages of the recipe asked for'
		);
	}

	/**
	 * A new draft starts from the recipe company with its variation, the name of the site and every page; the stored
	 * draft lies over it.
	 */
	public function test_draft_defaults_and_get(): void {
		update_option( 'blogname', 'Sample site' );
		$defaults = Draft::defaults();
		$this->assertSame( 'leitvia/company', $defaults['recipe'] );
		$this->assertSame( 'corporate-light', $defaults['look']['variation'] );
		$this->assertSame( 'Sample site', $defaults['identity']['name'] );
		$this->assertSame( array( 'home', 'services', 'about', 'contact', 'imprint', 'privacy', 'accessibility' ), $defaults['pages'] );
		$this->assertArrayHasKey( 'organization_street', $defaults['company'] );
		$this->assertSame( $defaults, Draft::get( self::$admin ) );

		$draft = Draft::update( self::$admin, array( 'recipe' => 'leitvia/blog' ) );
		$this->assertSame( 'leitvia/blog', $draft['recipe'] );
		$this->assertSame( array( 'about', 'contact', 'imprint', 'privacy', 'accessibility' ), $draft['pages'], 'a new recipe starts with all its pages' );
		$this->assertSame( 'swiss-editorial-light', $draft['look']['variation'], 'and with its variation' );
		$draft = Draft::update( self::$admin, array( 'identity' => array( 'tagline' => 'Notes' ) ) );
		$this->assertSame( 'Sample site', $draft['identity']['name'] );
		$this->assertSame( 'Notes', $draft['identity']['tagline'] );
		$draft = Draft::update( self::$admin, array( 'recipe' => 'leitvia/unknown' ) );
		$this->assertSame( 'leitvia/blog', $draft['recipe'], 'an unknown recipe leaves the current one' );
		$this->assertSame( array( 'about', 'contact', 'imprint', 'privacy', 'accessibility' ), $draft['pages'] );
	}

	/**
	 * A key opens the draft of its user on its site for 12 hours: another user, another site, an expired or forged key
	 * and a user without manage_options get 0.
	 */
	public function test_draft_key_bound_to_user_and_site(): void {
		$key = Draft::key( self::$admin );
		$this->assertSame( self::$admin, Draft::user_of( $key ) );

		list( $expires, , $signature ) = explode( '-', $key );
		$other                         = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertSame( 0, Draft::user_of( $expires . '-' . $other . '-' . $signature ), 'other user' );
		$this->assertSame( 0, Draft::user_of( 'x' ) );

		$blog               = $GLOBALS['blog_id'];
		$GLOBALS['blog_id'] = 2; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Another site for get_current_blog_id().
		$this->assertSame( 0, Draft::user_of( $key ), 'other site' );
		$GLOBALS['blog_id'] = $blog; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore.

		$sign = new ReflectionMethod( Draft::class, 'sign' );
		$old  = time() - 1;
		$this->assertSame( 0, Draft::user_of( $old . '-' . self::$admin . '-' . $sign->invoke( null, $old, self::$admin ) ), 'expired' );
		$far = time() + 2 * Draft::TTL;
		$this->assertSame( 0, Draft::user_of( $far . '-' . self::$admin . '-' . $sign->invoke( null, $far, self::$admin ) ), 'too far ahead' );

		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->assertSame( 0, Draft::user_of( Draft::key( $editor ) ), 'no manage_options' );
	}

	/**
	 * The routes refuse who may not manage options and save nothing for them.
	 */
	public function test_state_route_requires_manage_options(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $this->post( '/leitvia-studio/v1/setup/state', array( 'state' => 'done' ) )->get_status() );
		$this->assertSame( '', Setup::state() );
		$this->assertSame( 403, rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/leitvia-studio/v1/setup/draft' ) )->get_status() );
		$this->assertSame( 403, $this->post( '/leitvia-studio/v1/setup/draft', array( 'step' => 'look' ) )->get_status() );

		wp_set_current_user( self::$admin );
		$response = $this->post( '/leitvia-studio/v1/setup/state', array( 'state' => 'skipped' ) );
		$this->assertSame( array( 'state' => 'skipped' ), $response->get_data() );
		$this->assertSame( 'skipped', leitvia_studio_setup_state() );
		$this->assertSame( 400, $this->post( '/leitvia-studio/v1/setup/state', array( 'state' => 'nonsense' ) )->get_status() );
	}

	/**
	 * The draft route merges a partial draft and answers with draft, key and preview addresses; an accent without
	 * enough contrast is refused at its field. Done clears the draft.
	 */
	public function test_done_clears_draft(): void {
		$response = $this->post(
			'/leitvia-studio/v1/setup/draft',
			array(
				'step'     => 'look',
				'identity' => array( 'name' => 'Sample site' ),
			)
		);
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'look', $data['draft']['step'] );
		$this->assertSame( 'Sample site', get_user_meta( self::$admin, Draft::META, true )['identity']['name'] );
		$this->assertSame( self::$admin, Draft::user_of( $data['key'] ) );
		$this->assertStringContainsString( 'setup_page=imprint', $data['previews']['imprint'] );
		$this->assertStringContainsString( 'draft=' . $data['key'], $data['previews']['home'] );

		$weak = $this->post( '/leitvia-studio/v1/setup/draft', array( 'look' => array( 'accent' => '#777777' ) ) );
		$this->assertSame( 400, $weak->get_status() );
		$this->assertSame( 'accent', $weak->get_data()['data']['field'] );
		$this->assertSame( '', Draft::get( self::$admin )['look']['accent'] );

		$this->post( '/leitvia-studio/v1/setup/state', array( 'state' => 'done' ) );
		$this->assertSame( 'done', Setup::state() );
		$this->assertSame( '', get_user_meta( self::$admin, Draft::META, true ) );
	}

	/**
	 * Start lists home page, imprint, privacy policy and accessibility statement with a link into the editor where they
	 * exist, and the rows of add-ons; the assistant gets the recipes of Studio with their pages and the fields it asks
	 * for.
	 */
	public function test_start_status_and_client_data(): void {
		$imprint = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'imprint',
			)
		);
		$filter  = static fn( array $rows ): array => array_merge(
			$rows,
			array(
				array(
					'label'  => 'License',
					'status' => 'todo',
					'url'    => 'https://example.org/',
				),
			)
		);
		add_filter( 'leitvia_studio_start_status', $filter );
		$start   = Setup::start_data();
		remove_filter( 'leitvia_studio_start_status', $filter );
		$rows = array_column( $start['status'], null, 'label' );
		$this->assertSame( array( 'Home page', 'Imprint', 'Privacy policy', 'Accessibility statement', 'License' ), array_keys( $rows ) );
		$this->assertSame( 'ok', $rows['Imprint']['status'] );
		$this->assertSame( get_edit_post_link( $imprint, 'raw' ), $rows['Imprint']['url'] );
		$this->assertSame( 'todo', $rows['Accessibility statement']['status'] );
		$this->assertSame( leitvia_studio_setup_url( 'pages' ), $rows['Accessibility statement']['url'] );
		$this->assertSame( leitvia_studio_setup_url(), $start['setupUrl'] );

		$data    = Setup::client_data( self::$admin );
		$recipes = array_column( $data['recipes'], null, 'name' );
		$names   = array_keys( $recipes );
		sort( $names );
		$this->assertSame( array( 'leitvia/blog', 'leitvia/company', 'leitvia/documentation', 'leitvia/publication', 'leitvia/shop' ), $names, 'the recipes of Studio only' );
		$pages = array_column( $recipes['leitvia/company']['pages'], null, 'slug' );
		$this->assertTrue( $pages['imprint']['exists'] );
		$this->assertFalse( $pages['services']['exists'] );
		$this->assertSame( 'Imprint', $pages['imprint']['title'] );
		$this->assertStringEndsWith( '/assets/setup/company.webp', $recipes['leitvia/company']['image'] );
		$this->assertSame( array(), array_filter( $data['fields'], static fn( array $field ): bool => '' === $field['wizard'] ) );
		$this->assertContains( 'organization_legal_form', array_column( $data['fields'], 'id' ) );
		$this->assertSame( $data['settings']['proTab'], $data['showPro'] );
		// A pattern with a sample link is marked, so the swap skips it: the checks refuse it without the edits of the recipe.
		$this->assertNotEmpty( $data['patterns'] );
		foreach ( $data['patterns'] as $list ) {
			foreach ( $list as $pattern ) {
				$content = (string) \WP_Block_Patterns_Registry::get_instance()->get_registered( $pattern['slug'] )['content'];
				$this->assertSame( (bool) preg_match( '/<a\b(?![^>]*\bhref=)[^>]*>|\bhref=["\']#["\']/i', $content ), $pattern['sample'], $pattern['slug'] );
			}
		}
		$this->assertStringContainsString( '/docs/setup/#name-and-logo', $data['docs']['identity'] );
		$this->assertContains( 'clay', array_column( $data['look']['colors'], 'slug' ) );
		$this->assertNotEmpty( $data['patterns']['header'] ?? array() );
		$this->assertStringEndsWith( '/assets/leitvia-logo-dark.svg', $data['brand']['logo'], 'the Leitvia logo from the plugin, no other host' );
		$this->assertSame( array( 'Leitvia', 97 ), array( $data['brand']['alt'], $data['brand']['width'] ) );
		$this->assertFileExists( dirname( LEITVIA_STUDIO_FILE ) . '/assets/leitvia-logo-dark.svg' );
		// The advertising list of the Pro kits and the logo of the draft with its address for the live preview.
		$this->assertCount( 12, $data['proKits'] );
		$this->assertSame( array( 'id', 'url', 'alt' ), array_keys( $data['logo'] ) );
	}

	/**
	 * Fields with the wizard step look or identity travel in the company part of the draft with the company details.
	 */
	public function test_draft_keeps_look_fields(): void {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		$draft = Draft::update( $user, array( 'company' => array( 'motion' => 'bold' ) ) );
		$this->assertSame( 'bold', $draft['company']['motion'] );
		$this->assertArrayHasKey( 'motion', Draft::get( $user )['company'], 'a default for every wizard field' );
	}

	/**
	 * Lists for the person name recipes and their pages in the language of the user, not the one of the site: the
	 * cards of the assistant and the plan of the Recipes screen.
	 */
	public function test_recipe_lists_speak_the_language_of_the_user(): void {
		update_user_meta( self::$admin, 'locale', 'de_DE' );
		$screen = $GLOBALS['current_screen'] ?? null;
		set_current_screen( 'dashboard' ); // In the admin, determine_locale() follows the person.
		$mo = new MO();
		foreach ( array( array( 'Imprint', 'Impressum' ), array( 'Company', 'Unternehmen', 'recipe title' ) ) as $entry ) {
			$mo->add_entry(
				new Translation_Entry(
					array(
						'singular'     => $entry[0],
						'translations' => array( $entry[1] ),
						'context'      => $entry[2] ?? null,
					)
				)
			);
		}
		$dir = trailingslashit( get_temp_dir() ) . 'leitvia-setup-l10n/';
		wp_mkdir_p( $dir );
		$mo->export_to_file( $dir . 'leitvia-studio-de_DE.mo' );
		$GLOBALS['wp_textdomain_registry']->set( 'leitvia-studio', 'de_DE', $dir );
		unset( $GLOBALS['l10n_unloaded']['leitvia-studio'] );
		unload_textdomain( 'leitvia-studio', true );
		try {
			$this->assertSame( 'en_US', get_locale() );
			$this->assertSame( 'de_DE', determine_locale() );
			$card = array_column( Setup::recipes(), null, 'name' )['leitvia/company'];
			$plan = ( new \LeitviaStudio\Rest\Recipes_Controller() )->get_items( new WP_REST_Request( 'GET', '/leitvia-studio/v1/recipes' ) )->get_data();
			$plan = array_column( $plan, null, 'name' )['leitvia/company']['plan'];
		} finally {
			$GLOBALS['wp_textdomain_registry']->set( 'leitvia-studio', 'de_DE', false );
			unload_textdomain( 'leitvia-studio', true );
			wp_delete_file( $dir . 'leitvia-studio-de_DE.mo' );
			delete_user_meta( self::$admin, 'locale' );
			$GLOBALS['current_screen'] = $screen; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore.
		}
		$this->assertSame( 'Unternehmen', $card['title'] );
		$this->assertSame( 'Impressum', array_column( $card['pages'], 'title', 'slug' )['imprint'] );
		$this->assertSame( 'Impressum', array_column( $plan['pages'], 'title', 'slug' )['imprint'] );
	}

	/**
	 * Sends a POST with a JSON body.
	 *
	 * @param string               $route Route.
	 * @param array<string, mixed> $body  Body.
	 */
	private function post( string $route, array $body ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		return rest_get_server()->dispatch( $request );
	}
}
