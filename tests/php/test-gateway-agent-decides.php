<?php
/**
 * Findings of a test run on a hosted site (09.12.2026): a host that lets the agent decide, the preview address of a
 * draft, one rule for the hashes of settings abilities, NGO, core/search and sample links of template parts.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Admin\Settings;
use LeitviaStudio\Gateway\Abilities\Setup;
use LeitviaStudio\Gateway\Block_Edit;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Organization\Organization;
use LeitviaStudio\Tokens\Set_Preview;

/**
 * Behaviour the hosted test asked for.
 */
class Test_Gateway_Agent_Decides extends WP_UnitTestCase {

	/**
	 * Agent user.
	 *
	 * @var int
	 */
	private int $agent;

	/**
	 * Leitvia theme, an agent at "suggest" everywhere, the abilities handed to core.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		_register_theme_block_patterns();
		wp_clean_theme_json_cache();
		$this->agent = self::factory()->user->create( array( 'role' => Gateway::ROLE ) );
		update_option(
			Gateway::OPTION,
			array(
				'overrides' => array(
					'areas' => array_fill_keys( array( 'content', 'structure', 'design' ), 'suggest' ),
					'kinds' => Gateway::KINDS,
				),
			) + Gateway::DEFAULTS
		);
		wp_set_current_user( $this->agent );
		self::unregister();
		wp_get_abilities();
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	/**
	 * Removes the abilities, the filter and the request.
	 */
	public function tear_down(): void {
		remove_all_filters( 'leitvia_studio_agent_decides' );
		unset( $_GET[ Set_Preview::POST_ARG ], $_GET[ Set_Preview::KEY ] );
		Set_Preview::forget();
		self::unregister();
		parent::tear_down();
		leitvia_studio()->reset_for_tests();
	}

	/**
	 * Unregisters the abilities of Leitvia and the category.
	 */
	private static function unregister(): void {
		foreach ( wp_get_abilities() as $ability ) {
			if ( 'leitvia' === $ability->get_category() ) {
				wp_unregister_ability( $ability->get_name() );
			}
		}
		if ( wp_has_ability_category( 'leitvia' ) ) {
			wp_unregister_ability_category( 'leitvia' );
		}
	}

	/**
	 * Runs an ability.
	 *
	 * @param string               $name  Ability name.
	 * @param array<string, mixed> $input Input.
	 * @return mixed
	 */
	private static function call( string $name, array $input ) {
		$ability = wp_get_ability( $name );
		return $ability->execute( isset( $ability->get_input_schema()['properties']['base_hash'] ) ? $input + array( 'base_hash' => '' ) : $input );
	}

	/**
	 * A published page with one paragraph.
	 */
	private static function page(): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Old title',
				'post_content' => '<!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph -->',
			)
		);
	}

	/**
	 * Without the filter a change waits for a person and says so; apply-package refuses it for the agent. A host that
	 * lets the agent decide gets it at once with a notice that names the rollback, and the agent may roll it back.
	 */
	public function test_host_lets_the_agent_decide(): void {
		$page  = self::page();
		$waits = self::call(
			'leitvia/update-content',
			array(
				'post'      => $page,
				'title'     => 'Waiting title',
				'base_hash' => Hashes::document( $page ),
			)
		);
		$this->assertSame( 'package', $waits['mode'], wp_json_encode( $waits ) );
		$this->assertStringContainsString( 'waits in the Inbox', $waits['notice'] );
		$this->assertSame( 'leitvia_needs_human', self::call( 'leitvia/apply-package', array( 'id' => $waits['package'] ) )->get_error_code() );
		Packages::reject( (int) $waits['package'] );

		add_filter( 'leitvia_studio_agent_decides', '__return_true' );
		$this->assertTrue( Gateway::agent_decides() );
		$done = self::call(
			'leitvia/update-content',
			array(
				'post'      => $page,
				'title'     => 'New title',
				'base_hash' => Hashes::document( $page ),
			)
		);
		$this->assertSame( 'live', $done['mode'], wp_json_encode( $done ) );
		$this->assertSame( 'New title', get_the_title( $page ) );
		$this->assertStringNotContainsString( 'waits in the Inbox', $done['notice'] );
		$this->assertStringContainsString( 'leitvia/rollback', $done['notice'] );
		$this->assertSame( 'applied', Packages::state( (int) $done['package'] ) );
		$this->assertSame( 'rolled_back', self::call( 'leitvia/rollback', array( 'id' => $done['package'] ) )['state'] );
		$this->assertSame( 'Old title', get_the_title( $page ) );

		// The filter is for agents: a person is never asked.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( Gateway::agent_decides() );
	}

	/**
	 * A Lab draft waits for a person, except where the host lets the agent decide.
	 */
	public function test_lab_draft_on_a_page(): void {
		$lab  = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">Lab</h1><!-- /wp:heading -->',
				'meta_input'   => array( '_leitvia_lab_status' => 'draft' ),
			)
		);
		$page = array(
			'title'    => 'Lab page',
			'frame'    => 'home',
			'status'   => 'draft',
			'sections' => array( array( 'pattern' => 'block:' . $lab ) ),
		);
		$this->assertSame( 'leitvia_pattern_not_approved', self::call( 'leitvia/compose-page', $page )->get_error_code() );
		add_filter( 'leitvia_studio_agent_decides', '__return_true' );
		$result = self::call( 'leitvia/compose-page', $page );
		$this->assertNotSame( 'leitvia_pattern_not_approved', is_wp_error( $result ) ? $result->get_error_code() : '' );
	}

	/**
	 * The ability compose-page with status draft keeps the page unpublished and returns preview_url; the address shows the draft to
	 * a visitor without a login, a changed key or another post shows nothing.
	 */
	public function test_draft_with_preview_url(): void {
		add_filter( 'leitvia_studio_agent_decides', '__return_true' );
		$result = self::call(
			'leitvia/compose-page',
			array(
				'title'    => 'Draft page',
				'frame'    => 'home',
				'status'   => 'draft',
				'sections' => array(
					array(
						'pattern' => 'leitvia/hero-cover-image',
						'edits'   => array(
							array(
								'block' => 'p:0.0.2.0',
								'url'   => '/routes/',
							),
						),
					),
				),
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$page = (int) $result['target']['post'];
		$this->assertSame( 'draft', get_post_status( $page ) );
		$this->assertArrayHasKey( 'preview_url', $result );
		wp_parse_str( (string) wp_parse_url( $result['preview_url'], PHP_URL_QUERY ), $args );
		$this->assertSame( (string) $page, $args['page_id'] );
		$this->assertSame( (string) $page, $args[ Set_Preview::POST_ARG ] );

		wp_set_current_user( 0 );
		$_GET[ Set_Preview::POST_ARG ] = (string) $page;
		$_GET[ Set_Preview::KEY ]      = $args[ Set_Preview::KEY ];
		Set_Preview::forget();
		$this->assertSame( $page, Set_Preview::post_requested() );
		$this->go_to( $result['preview_url'] );
		$this->assertTrue( is_page( $page ) );
		$this->assertSame( 'Draft page', get_the_title() );
		$this->assertSame( 'draft', get_post_status( $page ), 'nothing is published' );

		$_GET[ Set_Preview::KEY ] = substr( $args[ Set_Preview::KEY ], 0, -1 ) . ( str_ends_with( $args[ Set_Preview::KEY ], 'a' ) ? 'b' : 'a' );
		Set_Preview::forget();
		$this->assertSame( 0, Set_Preview::post_requested() );
		$_GET[ Set_Preview::KEY ]      = $args[ Set_Preview::KEY ];
		$_GET[ Set_Preview::POST_ARG ] = (string) self::page();
		Set_Preview::forget();
		$this->assertSame( 0, Set_Preview::post_requested() );

		// A published post needs no preview address.
		wp_set_current_user( $this->agent );
		$this->assertNull( Set_Preview::post_url( self::page() ) );
	}

	/**
	 * The ability set-organization checks only the organization settings: a write of another setting in between leaves its hash as
	 * it is; the old hash of all settings still writes while nothing changed, a wrong one is stale.
	 */
	public function test_settings_hash_covers_only_its_settings(): void {
		$hash = Setup::settings_hash_of( Setup::ORGANIZATION_KEYS );
		$all  = (array) get_option( Settings::OPTION, array() );
		update_option( Settings::OPTION, array( 'llms_summary' => 'Other setting' ) + $all );
		$this->assertSame( $hash, Setup::settings_hash_of( Setup::ORGANIZATION_KEYS ) );
		$this->assertNotSame( $hash, Setup::settings_hash_of( Setup::LLMS_KEYS ) );
		$this->assertIsString( Setup::settings_base( array( 'base_hash' => $hash ), Setup::ORGANIZATION_KEYS, 'leitvia/get-seo' ) );
		$this->assertIsString( Setup::settings_base( array(), Setup::ORGANIZATION_KEYS, 'leitvia/get-seo' ) );
		$stale = Setup::settings_base( array( 'base_hash' => str_repeat( 'a', 64 ) ), Setup::ORGANIZATION_KEYS, 'leitvia/get-seo' );
		$this->assertSame( 'leitvia_stale_hash', $stale->get_error_code() );
		$this->assertSame( $hash, $stale->get_error_data()['current_hash'] );
	}

	/**
	 * NGO is a type of its own, printed without the opening hours of a local business.
	 */
	public function test_ngo(): void {
		$this->assertContains( 'NGO', Organization::TYPES );
	}

	/**
	 * The block core/search can be inserted and takes label, placeholder and buttonText.
	 */
	public function test_search_field(): void {
		$this->assertArrayHasKey( 'label', (array) Block_Edit::core_attributes( 'core/search' ) );
		$content = '<!-- wp:search {"label":"Search the news","buttonText":"Search"} /-->';
		$changed = Block_Edit::apply( $content, 'p:0', array( 'attributes' => array( 'label' => 'Search the site' ) ), array( 'post' => 1 ) );
		$this->assertIsString( $changed, is_wp_error( $changed ) ? $changed->get_error_message() : '' );
		$this->assertStringContainsString( '"label":"Search the site"', $changed );
	}

	/**
	 * A template part written from a pattern loses the sample links of its menus, keeps real ones and anchors.
	 */
	public function test_sample_links_go(): void {
		$content = '<!-- wp:navigation --><!-- wp:navigation-link {"label":"About"} /--><!-- wp:navigation-link {"label":"Shop","url":"#"} /--><!-- wp:navigation-link {"label":"Home","url":"/"} /--><!-- wp:navigation-link {"label":"Privacy settings","url":"#leitvia-consent"} /--><!-- /wp:navigation -->';
		$kept    = Setup::without_sample_links( $content );
		$this->assertStringNotContainsString( '"About"', $kept );
		$this->assertStringNotContainsString( '"Shop"', $kept );
		$this->assertStringContainsString( '"Home"', $kept );
		$this->assertStringContainsString( '#leitvia-consent', $kept );
		$this->assertSame( '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->', Setup::without_sample_links( '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' ) );
	}

	/**
	 * The ability set-pattern-status waits for a person even where the structure area is live, never approves, and its rollback
	 * brings the approval back; trash refuses a pattern in use.
	 */
	public function test_set_pattern_status_waits_and_never_approves(): void {
		$settings                                    = Gateway::settings();
		$settings['overrides']['areas']['structure'] = 'live';
		update_option( Gateway::OPTION, $settings );
		update_option( \LeitviaStudio\Lab\Usage_Index::BUILT, 1 );
		$lab  = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>Lab</p><!-- /wp:paragraph -->',
				'meta_input'   => array( '_leitvia_lab_status' => 'approved' ),
			)
		);
		$item = static fn(): array => array(
			'pattern'   => 'block:' . $lab,
			'base_hash' => Hashes::document( $lab ),
		);
		$this->assertSame(
			'ability_invalid_input',
			self::call(
				'leitvia/set-pattern-status',
				array(
					'status' => 'approved',
					'items'  => array( $item() ),
				)
			)->get_error_code(),
			'approved is no status of the ability.'
		);

		$waits = self::call(
			'leitvia/set-pattern-status',
			array(
				'status' => 'draft',
				'items'  => array( $item() ),
			)
		);
		$this->assertIsArray( $waits, is_wp_error( $waits ) ? $waits->get_error_message() : '' );
		$this->assertSame( 'package', $waits['mode'], wp_json_encode( $waits ) );
		$this->assertSame( 'approved', get_post_meta( $lab, '_leitvia_lab_status', true ) );

		add_filter( 'leitvia_studio_agent_decides', '__return_true' );
		$this->assertSame( 'applied', self::call( 'leitvia/apply-package', array( 'id' => $waits['package'] ) )['state'] ?? '' );
		$this->assertSame( 'draft', get_post_meta( $lab, '_leitvia_lab_status', true ) );
		$this->assertSame( 'rolled_back', self::call( 'leitvia/rollback', array( 'id' => $waits['package'] ) )['state'] );
		$this->assertSame( 'approved', get_post_meta( $lab, '_leitvia_lab_status', true ), 'The rollback brings the approval of the person back.' );

		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:group {"metadata":{"patternName":"core/block/' . $lab . '"}} --><div class="wp-block-group"><p>Copy</p></div><!-- /wp:group -->',
			)
		);
		$trash = self::call(
			'leitvia/set-pattern-status',
			array(
				'status' => 'trash',
				'items'  => array( $item() ),
			)
		);
		$this->assertSame( 'publish', get_post_status( $lab ) );
		$this->assertStringContainsString( 'pattern_in_use', (string) wp_json_encode( is_wp_error( $trash ) ? $trash->get_error_data() : $trash ) );
	}
}
