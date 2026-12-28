<?php
/**
 * Gateway read abilities for contract, tokens, patterns, content model and block catalog.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Tokens\Compiler;
use LeitviaStudio\Tokens\Token_Sets;

/**
 * Registration, annotations, output against the output schema, permission and the content of each ability.
 *
 * @group multisite
 */
class Test_Gateway_Read_Design extends WP_UnitTestCase {

	private const NAMES = array(
		'leitvia/get-contract',
		'leitvia/get-tokens',
		'leitvia/list-patterns',
		'leitvia/get-pattern',
		'leitvia/get-content-model',
		'leitvia/list-blocks',
	);

	private const PATTERN = 'leitvia/hero-split-image';

	/**
	 * Leitvia theme with its patterns, the abilities handed to core, an agent signed in.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		_register_theme_block_patterns();
		wp_clean_theme_json_cache();
		self::unregister();
		wp_get_abilities();
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
	}

	/**
	 * Removes the abilities and the category.
	 */
	public function tear_down(): void {
		self::unregister();
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		Model::forget();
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
	 * Runs an ability, asserts success and that the output passes its output schema.
	 *
	 * @param string               $name  Ability name.
	 * @param array<string, mixed> $input Input, null for none.
	 * @return array<string, mixed>
	 */
	private function call( string $name, ?array $input = null ): array {
		$ability = wp_get_ability( $name );
		$result  = $ability->execute( $input );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_code() . ': ' . $result->get_error_message() : '' );
		$this->assertTrue( rest_validate_value_from_schema( $result, $ability->get_output_schema(), $name ) );
		return $result;
	}

	/**
	 * Every ability: group read, category leitvia, read annotations, an output schema; a valid output.
	 */
	public function test_registration_and_output(): void {
		$inputs = array(
			'leitvia/get-pattern' => array( 'slug' => self::PATTERN ),
			'leitvia/list-blocks' => array( 'post_type' => 'page' ),
		);
		foreach ( self::NAMES as $name ) {
			$ability = wp_get_ability( $name );
			$this->assertInstanceOf( WP_Ability::class, $ability, $name );
			$this->assertSame( 'read', leitvia_studio()->registry( 'abilities' )->get( $name )['group'] );
			$this->assertSame( 'leitvia', $ability->get_category() );
			$meta = $ability->get_meta();
			$this->assertTrue( $meta['annotations']['readonly'] );
			$this->assertFalse( $meta['annotations']['destructive'] );
			$this->assertTrue( $meta['annotations']['idempotent'] );
			$this->assertFalse( $meta['annotations']['openWorldHint'] );
			$this->assertFalse( $meta['public'] ?? false );
			$this->assertNotEmpty( $ability->get_output_schema() );
			$this->call( $name, $inputs[ $name ] ?? null );
		}
	}

	/**
	 * Users without edit_posts are refused, over PHP and REST; REST reads with GET.
	 */
	public function test_permission_and_rest_method(): void {
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$agent      = get_current_user_id();
		wp_set_current_user( $subscriber );
		foreach ( self::NAMES as $name ) {
			$this->assertWPError( wp_get_ability( $name )->execute( 'leitvia/get-pattern' === $name ? array( 'slug' => self::PATTERN ) : null ), $name );
		}
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/leitvia/get-contract/run' ) )->get_status() );
		wp_set_current_user( $agent );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/leitvia/get-contract/run' ) )->get_status() );
		$this->assertSame( 405, rest_do_request( new WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/leitvia/get-contract/run' ) )->get_status() );
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/leitvia/list-patterns/run' );
		$request->set_query_params( array( 'input' => array( 'per_page' => '2' ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 2, $response->get_data()['items'] );
	}

	/**
	 * The contract comes with rules, roles, pairs, composition rules, page frames, parts, templates and block styles,
	 * without patterns.
	 */
	public function test_contract(): void {
		$result = $this->call( 'leitvia/get-contract' );
		$this->assertSame( leitvia_studio_contract()->version(), $result['version'] );
		foreach ( array( 'rules', 'roles', 'pairs', 'compositionRules', 'pageFrames', 'templateParts', 'templates', 'blockStyles', 'variations' ) as $key ) {
			$this->assertNotEmpty( $result['contract'][ $key ], $key );
		}
		$this->assertArrayNotHasKey( 'patterns', $result['contract'] );
		$this->assertArrayNotHasKey( 'studioPatterns', $result['contract'] );
		// Core slugs and the role each stands for, by preset type, as Normalize rewrites them on save.
		$this->assertSame( leitvia_studio_contract()->core_aliases(), $result['contract']['coreAliases'] );
		$this->assertSame( 'surface', $result['contract']['coreAliases']['color']['base'] );
		$this->assertSame( 'l', $result['contract']['coreAliases']['spacing']['50'] );
		$this->assertSame( 'lead', $result['contract']['coreAliases']['font-size']['large'] );
		$this->assertArrayHasKey( 'hashes', $result );
		// The site the connection works on, so an agent can check it before the first write.
		$this->assertSame(
			array(
				'url'       => home_url( '/' ),
				'rest'      => rest_url(),
				'name'      => get_bloginfo( 'name' ),
				'language'  => get_bloginfo( 'language' ),
				'multisite' => is_multisite(),
			),
			$result['site']
		);
	}

	/**
	 * Without a set the tokens come from the global styles; an active set is the source and listed as active, an
	 * applied variation shows, a changed set drifts.
	 */
	public function test_tokens(): void {
		$result = $this->call( 'leitvia/get-tokens' );
		$this->assertSame( 'global_styles', $result['source'] );
		$this->assertSame( array(), $result['variations'] );
		$this->assertArrayHasKey( 'color', $result['document'] );

		$set = Token_Sets::create_from_active_theme( 'Cinder & Thread' );
		$this->assertIsInt( $set );
		$this->assertTrue( Compiler::activate( $set ) );
		$result = $this->call( 'leitvia/get-tokens' );
		$this->assertSame( 'set', $result['source'] );
		$this->assertSame( 'Cinder & Thread', wp_list_pluck( $result['sets'], 'title', 'id' )[ $set ], 'the title as saved, without "Private:" or entities' );
		$this->assertSame( $set, $result['active'] );
		$this->assertSame( 'active', wp_list_pluck( $result['sets'], 'status', 'id' )[ $set ] );
		$this->assertFalse( $result['drift'] );
		$this->assertSame( array(), $result['contrast'] );

		// Full variation in the user global styles.
		$variation = wp_list_filter( WP_Theme_JSON_Resolver::get_style_variations(), array( 'slug' => 'corporate-dark' ) );
		$this->assertNotEmpty( $variation );
		$styles = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() );
		$data   = array(
			'version'                     => WP_Theme_JSON::LATEST_SCHEMA,
			'isGlobalStylesUserThemeJSON' => true,
		) + array_intersect_key( reset( $variation ), array_flip( array( 'settings', 'styles' ) ) );
		wp_update_post(
			array(
				'ID'           => $styles['ID'],
				'post_content' => wp_slash( (string) wp_json_encode( $data ) ),
			)
		);
		WP_Theme_JSON_Resolver::clean_cached_data();
		$result = $this->call( 'leitvia/get-tokens' );
		$this->assertContains( 'corporate-dark', $result['variations'] );
		$this->assertTrue( $result['drift'] );
	}

	/**
	 * With a style variation in the user global styles get-tokens returns its values, not the theme palette; after a
	 * set is activated over it, the document and the contrast findings are those of the set and there is no drift.
	 */
	public function test_tokens_over_a_style_variation(): void {
		Test_Compiler::apply_variation( 'corporate-light' );
		$result = $this->call( 'leitvia/get-tokens' );
		$this->assertSame( 'global_styles', $result['source'] );
		$this->assertSame( '#2152c7', $result['document']['color']['accent']['$value']['hex'] );
		$this->assertSame( 'IBM Plex Sans', $result['document']['fontFamily']['heading']['$value'][0] );

		$set = Token_Sets::create_from_active_theme( 'Brand' );
		$doc = Compiler::document( $set );
		$this->assertSame( '#2152c7', $doc['color']['accent']['$value']['hex'] );
		$doc['color']['accent']['$value'] = array(
			'colorSpace' => 'srgb',
			'components' => array( 0.7216, 0.2902, 0 ),
			'hex'        => '#b84a00',
		);
		update_post_meta( $set, Token_Sets::META, wp_slash( (string) wp_json_encode( $doc ) ) );
		$this->assertTrue( Compiler::activate( $set ) );

		$result = $this->call( 'leitvia/get-tokens' );
		$this->assertSame( 'set', $result['source'] );
		$this->assertFalse( $result['drift'] );
		$this->assertSame( '#b84a00', $result['document']['color']['accent']['$value']['hex'] );
		$this->assertSame( array(), $result['contrast'] );
		$this->assertStringContainsString( '--wp--preset--color--accent: #b84a00', wp_get_global_stylesheet( array( 'variables' ) ) );
	}

	/**
	 * Theme and Studio patterns with metadata and lab status; filters and pages.
	 */
	public function test_list_patterns(): void {
		$all = $this->call( 'leitvia/list-patterns', array( 'per_page' => 50 ) );
		$this->assertGreaterThan( 50, $all['total'] );
		$this->assertSame( (int) ceil( $all['total'] / 50 ), $all['pages'] );
		// Every page, so the test does not depend on how many patterns come before Studio's.
		$items = $all['items'];
		for ( $page = 2; $page <= $all['pages']; $page++ ) {
			$next  = $this->call(
				'leitvia/list-patterns',
				array(
					'per_page' => 50,
					'page'     => $page,
				)
			);
			$items = array_merge( $items, $next['items'] );
		}
		$item = wp_list_filter( $items, array( 'slug' => self::PATTERN ) );
		$item = reset( $item );
		$this->assertSame( 'theme', $item['source'] );
		$this->assertSame( 'approved', $item['status'] );
		$this->assertNull( $item['replacedBy'] );
		$this->assertNotEmpty( $item['useWhen'] );
		$this->assertArrayHasKey( 'avoidWhen', $item );
		$this->assertArrayHasKey( 'role', $item['composition'] );
		$this->assertArrayHasKey( 'images', $item );
		$this->assertArrayNotHasKey( 'content', $item );

		$this->assertContains( 'studio', wp_list_pluck( $items, 'source' ) );

		$hooks = $this->call(
			'leitvia/list-patterns',
			array(
				'role'   => 'hook',
				'layout' => 'split',
			)
		);
		$this->assertNotEmpty( $hooks['items'] );
		foreach ( $hooks['items'] as $hook ) {
			$this->assertSame( array( 'hook', 'split' ), array( $hook['composition']['role'], $hook['composition']['layout'] ) );
		}
		$category = $item['categories'][0];
		foreach ( $this->call( 'leitvia/list-patterns', array( 'category' => $category ) )['items'] as $match ) {
			$this->assertContains( $category, $match['categories'] );
		}
		$page = $this->call(
			'leitvia/list-patterns',
			array(
				'per_page' => 2,
				'page'     => 2,
			)
		);
		$this->assertSame( array_slice( wp_list_pluck( $all['items'], 'slug' ), 2, 2 ), wp_list_pluck( $page['items'], 'slug' ) );
		$this->assertSame( 'ability_invalid_input', wp_get_ability( 'leitvia/list-patterns' )->execute( array( 'per_page' => 51 ) )->get_error_code() );
	}

	/**
	 * Filters search, area and source narrow the list; fields compact keeps slug, title, area and role.
	 */
	public function test_list_patterns_search_and_compact(): void {
		$found = $this->call(
			'leitvia/list-patterns',
			array(
				'search' => strtoupper( self::PATTERN ),
				'source' => 'theme',
				'fields' => 'compact',
			)
		);
		$this->assertContains( self::PATTERN, wp_list_pluck( $found['items'], 'slug' ) );
		foreach ( $found['items'] as $item ) {
			$this->assertSame( array( 'slug', 'title', 'area', 'role' ), array_keys( $item ) );
		}
		$this->assertSame( 0, $this->call( 'leitvia/list-patterns', array( 'search' => self::PATTERN . ' zzqx' ) )['total'] );
		$slugs = fn( array $filter ): array => wp_list_pluck( $this->call( 'leitvia/list-patterns', array( 'search' => self::PATTERN ) + $filter )['items'], 'slug' );
		$this->assertSame( array(), $slugs( array( 'source' => 'lab' ) ) );
		$this->assertNotContains( self::PATTERN, $slugs( array( 'area' => 'footer' ) ) );
		$this->assertContains( self::PATTERN, $slugs( array( 'area' => 'hero' ) ) );
		$this->assertSame( 'ability_invalid_input', wp_get_ability( 'leitvia/list-patterns' )->execute( array( 'source' => 'pro' ) )->get_error_code() );
	}

	/**
	 * Lab patterns follow the registered ones as block:<ID> with lab status, version, document hash and the
	 * composition of the theme pattern they vary; get-pattern returns their markup. Private ones stay hidden.
	 */
	public function test_list_patterns_lab(): void {
		$approved = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_title'   => 'Quote, shorter',
				'post_content' => '<!-- wp:paragraph --><p>Lab quote</p><!-- /wp:paragraph -->',
				'meta_input'   => array(
					'_leitvia_lab_status'         => 'approved',
					'_leitvia_lab_version'        => '1.0.0',
					'_leitvia_lab_source_pattern' => 'leitvia/content-quote',
				),
			)
		);
		$draft    = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>Draft</p><!-- /wp:paragraph -->',
				'meta_input'   => array( '_leitvia_lab_status' => 'draft' ),
			)
		);
		$hidden   = self::factory()->post->create(
			array(
				'post_type'   => 'wp_block',
				'post_status' => 'private',
			)
		);
		$items    = array();
		$page     = 0;
		do {
			$found = $this->call(
				'leitvia/list-patterns',
				array(
					'per_page' => 50,
					'page'     => ++$page,
				)
			);
			$items = array_merge( $items, array_column( $found['items'], null, 'slug' ) );
		} while ( $page < $found['pages'] );
		$lab = $items[ 'block:' . $approved ] ?? null;
		$this->assertIsArray( $lab );
		$this->assertSame( 'lab', $lab['source'] );
		$this->assertSame( 'Quote, shorter', $lab['title'] );
		$this->assertSame( 'approved', $lab['status'] );
		$this->assertSame( '1.0.0', $lab['version'] );
		$this->assertSame( Hashes::document( $approved ), $lab['hash'] );
		$this->assertSame( $items['leitvia/content-quote']['composition'], $lab['composition'] );
		$this->assertSame( 'draft', $items[ 'block:' . $draft ]['status'] );
		$this->assertArrayNotHasKey( 'block:' . $hidden, $items );
		$role = $this->call(
			'leitvia/list-patterns',
			array(
				'role'     => $lab['composition']['role'],
				'per_page' => 50,
			)
		);
		$this->assertContains( 'block:' . $approved, wp_list_pluck( $role['items'], 'slug' ) );

		$result = $this->call(
			'leitvia/get-pattern',
			array(
				'slug'   => 'block:' . $approved,
				'detail' => 'full',
			)
		);
		$this->assertStringContainsString( 'Lab quote', $result['content'] );
	}

	/**
	 * One pattern with markup and usage; at most 20 usages plus more; unknown slugs are refused.
	 */
	public function test_get_pattern(): void {
		$markup = '<!-- wp:group {"metadata":{"patternName":"' . self::PATTERN . '"}} --><div class="wp-block-group"></div><!-- /wp:group -->';
		$posts  = self::factory()->post->create_many(
			21,
			array(
				'post_type'    => 'page',
				'post_content' => $markup,
			)
		);
		$result = $this->call( 'leitvia/get-pattern', array( 'slug' => self::PATTERN ) );
		$this->assertArrayNotHasKey( 'content', $result );
		$this->assertMatchesRegularExpression( '/^p:0 \S+/', $result['slots'][0] );
		$full = $this->call(
			'leitvia/get-pattern',
			array(
				'slug'   => self::PATTERN,
				'detail' => 'full',
			)
		);
		$this->assertStringContainsString( '<!-- wp:', $full['content'] );
		// The blocks as slots take less than half of markup and outline; usage is the same in both.
		$this->assertLessThan( strlen( (string) wp_json_encode( array( $full['content'], $full['outline'] ) ) ) / 2, strlen( (string) wp_json_encode( $result['slots'] ) ) );
		$this->assertSame( 'hook', $result['composition']['role'] );
		$this->assertCount( 20, $result['usage']['items'] );
		$this->assertTrue( $result['usage']['more'] );
		$this->assertContains( $posts[0], wp_list_pluck( $result['usage']['items'], 'id' ) );

		$missing = wp_get_ability( 'leitvia/get-pattern' )->execute( array( 'slug' => 'leitvia/none' ) );
		$this->assertSame( 'leitvia_not_found', $missing->get_error_code() );
		$this->assertSame( 'leitvia/list-patterns', $missing->get_error_data()['next_ability'] );
	}

	/**
	 * The ability get-pattern returns a registered template pattern with its templateTypes, which the pattern list leaves out.
	 */
	public function test_get_template_pattern(): void {
		register_block_pattern(
			'leitvia-test/single-wide',
			array(
				'title'         => 'Single wide',
				'content'       => '<!-- wp:post-content /-->',
				'templateTypes' => array( 'single' ),
			)
		);
		$pattern = $this->call(
			'leitvia/get-pattern',
			array(
				'slug'   => 'leitvia-test/single-wide',
				'detail' => 'full',
			)
		);
		unregister_block_pattern( 'leitvia-test/single-wide' );
		$this->assertSame( array( 'template', array( 'single' ), '<!-- wp:post-content /-->' ), array( $pattern['source'], $pattern['templateTypes'], $pattern['content'] ) );
	}

	/**
	 * The content model declaration with types and fields.
	 */
	public function test_content_model(): void {
		$filter = static fn(): array => array(
			'version'   => 1,
			'postTypes' => array(
				'event' => array(
					'label'         => 'Events',
					'singularLabel' => 'Event',
				),
			),
		);
		add_filter( 'leitvia_studio_content_model', $filter );
		Model::forget();
		$result = $this->call( 'leitvia/get-content-model' );
		remove_filter( 'leitvia_studio_content_model', $filter );
		$this->assertSame( 'Events', $result['declaration']['postTypes']['event']['label'] );
		$this->assertTrue( $result['valid'] );
		$this->assertSame( '', $result['error'] );
	}

	/**
	 * The ability get-content-model names the binding sources with their arguments and the attributes WordPress binds
	 * per block, from the running version (core/list-item since 7.1) plus core/list of Leitvia, and the values of the
	 * bindable settings with their hash; a setting without bindable stays out.
	 */
	public function test_content_model_bindings_and_settings(): void {
		update_option( Model::OPTION, json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/model/events.json' ), true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		Model::forget();
		LeitviaStudio\Model\Registrar::register();
		update_option( 'leitvia_site_company_phone', '+49 30 123456' );
		update_option( 'leitvia_site_company_email', 'office@example.org' );
		$result  = $this->call( 'leitvia/get-content-model' );
		$sources = array_column( $result['bindings']['sources'], null, 'name' );
		foreach ( array( 'leitvia/meta', 'leitvia/relation', 'leitvia/setting', 'core/post-meta', 'core/pattern-overrides' ) as $name ) {
			$this->assertArrayHasKey( $name, $sources, $name );
		}
		$this->assertSame( array( 'key', 'prefix', 'suffix' ), array_keys( (array) $sources['leitvia/meta']['args'] ) );
		$attributes = (array) $result['bindings']['attributes'];
		$this->assertSame( array( 'content' ), $attributes['core/list-item'] );
		$this->assertSame( array( 'content' ), $attributes['core/list'] );
		$this->assertSame( array( 'datetime' ), $attributes['core/post-date'] );
		$this->assertContains( 'caption', $attributes['core/image'] );
		$this->assertArrayNotHasKey( 'core/cover', $attributes );
		$this->assertSame( array( 'company_phone' => '+49 30 123456' ), (array) $result['settings_values'] );
		$this->assertSame( LeitviaStudio\Gateway\Abilities\Setup::settings_hash(), $result['settings_hash'] );
		foreach ( array( 'company_phone', 'company_email' ) as $key ) {
			unregister_setting( LeitviaStudio\Model\Registrar::SETTINGS_GROUP, LeitviaStudio\Model\Registrar::SETTING_PREFIX . $key );
		}
	}

	/**
	 * The whole catalog, or only the blocks the editor allows for a post type; post types outside the scope are refused.
	 */
	public function test_list_blocks(): void {
		$all = $this->call( 'leitvia/list-blocks' );
		$this->assertSame( \LeitviaStudio\Blocks\Catalog::get(), $all['blocks'] );
		$name   = $all['blocks'][0]['name'];
		$filter = static fn( $allowed, WP_Block_Editor_Context $context ) => 'page' === $context->post->post_type ? array( $name, 'core/paragraph' ) : $allowed;
		add_filter( 'allowed_block_types_all', $filter, 10, 2 );
		$page   = $this->call( 'leitvia/list-blocks', array( 'post_type' => 'page' ) );
		$post   = $this->call( 'leitvia/list-blocks', array( 'post_type' => 'post' ) );
		remove_filter( 'allowed_block_types_all', $filter );
		$this->assertSame( array( $name ), wp_list_pluck( $page['blocks'], 'name' ) );
		$this->assertCount( count( $all['blocks'] ), $post['blocks'] );
		$refused = wp_get_ability( 'leitvia/list-blocks' )->execute( array( 'post_type' => 'user_request' ) );
		$this->assertSame( 'leitvia_invalid_input', $refused->get_error_code() );
		$this->assertContains( 'page', $refused->get_error_data()['allowed'] );
	}

	/**
	 * The block styles come with name and label for every block, core blocks outside the catalog included: those of
	 * block.json and those of register_block_style(); with post_type only those of the allowed blocks.
	 */
	public function test_list_blocks_names_block_styles(): void {
		register_block_style(
			'core/group',
			array(
				'name'  => 'test-band',
				'label' => 'Test band',
			)
		);
		$all = $this->call( 'leitvia/list-blocks' );
		$this->assertContains(
			array(
				'name'  => 'test-band',
				'label' => 'Test band',
			),
			$all['styles']['core/group']
		);
		$this->assertContains( 'rounded', wp_list_pluck( $all['styles']['core/image'], 'name' ) );
		$filter = static fn( $allowed, WP_Block_Editor_Context $context ) => 'page' === $context->post->post_type ? array( 'core/group' ) : $allowed;
		add_filter( 'allowed_block_types_all', $filter, 10, 2 );
		$page   = $this->call( 'leitvia/list-blocks', array( 'post_type' => 'page' ) );
		remove_filter( 'allowed_block_types_all', $filter );
		unregister_block_style( 'core/group', 'test-band' );
		$this->assertSame( array( 'core/group' ), array_keys( $page['styles'] ) );
	}

	/**
	 * The list names what an edit takes on core blocks, finds blocks by a word of name or title, and reads a block name sent
	 * as type as a search.
	 */
	public function test_list_blocks_core_attributes_and_search(): void {
		$all = $this->call( 'leitvia/list-blocks' );
		foreach ( array(
			'core/heading'    => array( 'level', 'textAlign' ),
			'core/post-title' => array( 'level' ),
			'core/column'     => array( 'width', 'verticalAlignment' ),
			'core/button'     => array( 'backgroundColor', 'textColor' ),
		) as $name => $keys ) {
			foreach ( $keys as $key ) {
				$this->assertArrayHasKey( $key, $all['core']->$name, $name );
			}
		}
		$found = $this->call( 'leitvia/list-blocks', array( 'search' => 'timeline' ) );
		$this->assertNotEmpty( $found['blocks'] );
		foreach ( $found['blocks'] as $block ) {
			$this->assertStringContainsStringIgnoringCase( 'timeline', $block['name'] . $block['title'] );
		}
		$typed = $this->call( 'leitvia/list-blocks', array( 'type' => 'core/heading' ) );
		$this->assertSame( array( 'core/heading' ), array_keys( (array) $typed['core'] ) );
		$this->assertSame( array(), $typed['blocks'] );
	}
}
