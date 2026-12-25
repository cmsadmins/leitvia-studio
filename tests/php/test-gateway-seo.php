<?php
/**
 * Gateway SEO abilities.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\News\Head;

/**
 * Abilities get-seo and update-seo: core defaults without an SEO plugin, the meta of Yoast SEO and Rank Math through
 * the adapter (selected with the filter leitvia_studio_seo_adapter, so no plugin needs to be installed), length and
 * fact checks, packages and rollback.
 */
class Test_Gateway_Seo extends WP_UnitTestCase {

	/**
	 * Agent user, standard profile and the abilities handed to core.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		update_option( Gateway::OPTION, Gateway::DEFAULTS );
		update_option( 'blogname', 'Bike Shop' );
		self::unregister();
		wp_get_abilities();
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	/**
	 * Removes the abilities and the adapter filter.
	 */
	public function tear_down(): void {
		self::unregister();
		remove_all_filters( 'leitvia_studio_seo_adapter' );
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
	 * Uses the meta of a plugin without installing it.
	 *
	 * @param string $key Plugin key.
	 */
	private static function adapter( string $key ): void {
		add_filter( 'leitvia_studio_seo_adapter', static fn() => $key );
	}

	/**
	 * A published page.
	 */
	private function page(): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Repairs',
				'post_excerpt' => 'We repair city bikes and e-bikes in 2 days, from 40 euros.',
				'post_content' => '<!-- wp:paragraph --><p>Bring your bike on weekdays.</p><!-- /wp:paragraph -->',
			)
		);
	}

	/**
	 * Runs update-seo with the hash from get-seo.
	 *
	 * @param int                  $post  Post.
	 * @param array<string, mixed> $input Input.
	 * @return mixed
	 */
	private static function update( int $post, array $input ) {
		$read = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $post ) ) );
		return wp_get_ability( 'leitvia/update-seo' )->execute(
			$input + array(
				'post'      => $post,
				'base_hash' => $read['items'][0]['hash'],
			)
		);
	}

	/**
	 * Asserts a rejection with code and reason.
	 *
	 * @param string $code   Code.
	 * @param string $reason Reason.
	 * @param mixed  $result Result.
	 */
	private function assert_rejected( string $code, string $reason, $result ): void {
		$this->assertWPError( $result );
		$this->assertSame( array( $code, $reason ), array( $result->get_error_code(), $result->get_error_data()['reason'] ), $result->get_error_message() );
	}

	/**
	 * Without an SEO plugin: Leitvia Studio keeps the fields, defaults hold the document title, permalink and a description
	 * from the excerpt, and unreadable IDs are skipped. An SEO plugin Studio cannot write to rejects update-seo for good.
	 */
	public function test_without_plugin(): void {
		$page    = $this->page();
		$private = self::factory()->post->create( array( 'post_status' => 'private' ) );
		$result  = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $page, $private, 999999 ) ) );
		$this->assertSame( 'leitvia', $result['plugin']['key'] );
		$this->assertNotSame( '', $result['notice'] );
		$this->assertSame( array( $private, 999999 ), $result['skipped'] );
		$item = $result['items'][0];
		$this->assertSame( '', $item['seo']['title'] );
		$this->assertSame( Hashes::document( $page ), $item['hash'] );
		// The site name follows the title after a bar (setting title_site_name, on by default).
		$this->assertSame( 'Repairs | Bike Shop', $item['defaults']['title'] );
		$this->assertSame( 'We repair city bikes and e-bikes in 2 days, from 40 euros.', $item['defaults']['description'] );
		$this->assertSame( get_permalink( $page ), $item['defaults']['canonical'] );
		// What the head prints, with its source: the title WordPress builds and the description from the excerpt.
		$this->assertSame(
			array(
				'title'       => 'Repairs | Bike Shop',
				'description' => 'We repair city bikes and e-bikes in 2 days, from 40 euros.',
				'source'      => array(
					'title'       => 'template',
					'description' => 'excerpt',
				),
			),
			$item['effective']
		);
		add_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );
		$this->assertNull( wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $page ) ) )['plugin'] );
		$this->assert_rejected( 'leitvia_no_seo_plugin', 'seo_plugin', self::update( $page, array( 'title' => 'Bike repairs' ) ) );
		remove_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );
		// All in One SEO and Slim SEO are detected, named in the notice and never written.
		foreach ( array( 'aioseo', 'slim-seo' ) as $key ) {
			remove_all_filters( 'leitvia_studio_seo_adapter' );
			self::adapter( $key );
			$seo = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $page ) ) );
			$this->assertFalse( $seo['plugin']['writable'] );
			$this->assertStringStartsWith( \LeitviaStudio\Gateway\Abilities\Seo::PLUGINS[ $key ]['name'], $seo['notice'] );
			$this->assert_rejected( 'leitvia_no_seo_plugin', 'seo_plugin', self::update( $page, array( 'title' => 'Bike repairs' ) ) );
		}
		$this->assertSame( 'SLIM_SEO_VER', \LeitviaStudio\Gateway\Abilities\Seo::PLUGINS['slim-seo']['constant'] );
	}

	/**
	 * Without an SEO plugin a stored title replaces the document title as written, the heading stays, and description
	 * and robots reach the head. An SEO plugin takes over all of it.
	 */
	public function test_head_without_plugin(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$page = $this->page();
		$this->go_to( get_permalink( $page ) );
		$result = self::update(
			$page,
			array(
				'title'       => 'Bike repairs in 2 days',
				'description' => 'We repair city bikes and e-bikes in 2 days, from 40 euros. Bring your bike on weekdays.',
				'noindex'     => true,
			)
		);
		$this->assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		$this->assertSame( 'Repairs', get_post( $page )->post_title );
		$this->assertSame( 'Bike repairs in 2 days | Bike Shop', wp_get_document_title() );
		$this->assertTrue( apply_filters( 'wp_robots', array() )['noindex'] );
		$this->assertStringContainsString( '<meta name="description" content="We repair city bikes', get_echo( array( Head::class, 'print' ) ) );

		add_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );
		$this->assertStringContainsString( 'Repairs', wp_get_document_title() );
		$this->assertStringNotContainsString( 'in 2 days', wp_get_document_title() );
		$this->assertArrayNotHasKey( 'noindex', apply_filters( 'wp_robots', array() ) );
		$this->assertSame( '', get_echo( array( Head::class, 'print' ) ) );
		remove_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );
	}

	/**
	 * The archive of a content type takes title and description through update-seo with archive: an agent proposes,
	 * the change waits in a package; applied, the head of the archive prints them. Only public types with an archive,
	 * only title and description, never beside an SEO plugin.
	 */
	public function test_archive_title_and_description(): void {
		register_post_type(
			'lv_guide',
			array(
				'public'      => true,
				'has_archive' => true,
				'label'       => 'Guides',
			)
		);
		$texts  = array(
			'archive'     => 'lv_guide',
			'title'       => 'Guides for city bikes',
			'description' => 'Guides on care, repairs and parts for city bikes and e-bikes, step by step with photos.',
			'base_hash'   => '',
		);
		$update = static fn( array $input ) => wp_get_ability( 'leitvia/update-seo' )->execute( $input );
		$result = $update( $texts );
		$this->assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		$this->assertSame( 'package', $result['mode'] );
		$this->assertFalse( get_option( \LeitviaStudio\Gateway\Abilities\Seo::ARCHIVE_OPTION ) );
		$agent = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertIsArray( Packages::apply( (int) $result['package'] ) );
		wp_set_current_user( $agent );
		$this->assertSame( array( 'lv_guide' => array_intersect_key( $texts, array_flip( array( 'title', 'description' ) ) ) ), get_option( \LeitviaStudio\Gateway\Abilities\Seo::ARCHIVE_OPTION ) );

		$this->go_to( get_post_type_archive_link( 'lv_guide' ) );
		$this->assertSame( 'Guides for city bikes | Bike Shop', html_entity_decode( wp_get_document_title(), ENT_QUOTES, 'UTF-8' ) );
		$this->assertStringContainsString( '<meta name="description" content="Guides on care, repairs', get_echo( array( Head::class, 'print' ) ) );

		$cleared = \LeitviaStudio\Gateway\Abilities\Seo::describe_archive(
			array(
				'archive' => 'lv_guide',
				'title'   => '',
			)
		);
		$this->assertSame( array( 'lv_guide' => array( 'description' => $texts['description'] ) ), $cleared['change']( array( 'value' => get_option( \LeitviaStudio\Gateway\Abilities\Seo::ARCHIVE_OPTION ) ) )['value'] );

		$this->assert_rejected( 'leitvia_invalid_input', 'archive', $update( array( 'archive' => 'page' ) + $texts ) );
		$this->assert_rejected( 'leitvia_invalid_input', 'archive', $update( array( 'noindex' => true ) + $texts ) );
		$this->assertWPError( $update( array( 'title' => 'Bikes' ) + array( 'base_hash' => '' ) ) );
		add_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );
		$this->assert_rejected( 'leitvia_no_seo_plugin', 'seo_plugin', $update( $texts ) );
		remove_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );
		unregister_post_type( 'lv_guide' );
	}

	/**
	 * Archives get a canonical address with their page number, single pages stay with core.
	 */
	public function test_canonical_of_archives(): void {
		// The default category: a new term would shift the term IDs in the fixtures of Test_News_Schema.
		$term = (int) get_option( 'default_category' );
		self::factory()->post->create_many( 3 );
		update_option( 'posts_per_page', 1 );
		$this->go_to( get_term_link( $term ) );
		$this->assertSame( get_term_link( $term ), Head::canonical() );
		$this->go_to( add_query_arg( 'paged', 2, get_term_link( $term ) ) );
		$this->assertMatchesRegularExpression( '#(/page/2/|paged=2)$#', Head::canonical() );
		$this->go_to( get_permalink( $this->page() ) );
		$this->assertSame( '', Head::canonical() );
		$this->go_to( '/?s=bike' );
		$this->assertSame( '', Head::canonical() );
	}

	/**
	 * Yoast SEO: reads its meta; a write lands in a package at the default level, goes live at full autonomy, changes the
	 * hash and rolls back.
	 */
	public function test_yoast_read_write_and_rollback(): void {
		self::adapter( 'yoast' );
		$page = $this->page();
		update_post_meta( $page, '_yoast_wpseo_title', 'Old title' );
		update_post_meta( $page, '_yoast_wpseo_meta-robots-nofollow', '1' );
		$seo = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $page ) ) )['items'][0]['seo'];
		$this->assertSame( array( 'Old title', '', false, true ), array( $seo['title'], $seo['description'], $seo['noindex'], $seo['nofollow'] ) );

		$input   = array(
			'title'       => 'Bike repairs in 2 days',
			'description' => 'We repair city bikes and e-bikes in 2 days, from 40 euros. Bring your bike on weekdays.',
			'noindex'     => true,
		);
		$package = self::update( $page, $input );
		$this->assertSame( 'package', $package['mode'] );
		$this->assertSame( 'Old title', get_post_meta( $page, '_yoast_wpseo_title', true ) );

		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$before = Hashes::document( $page );
		$live   = self::update( $page, $input );
		$this->assertSame( 'live', $live['mode'] );
		$this->assertSame( 'Bike repairs in 2 days', get_post_meta( $page, '_yoast_wpseo_title', true ) );
		$this->assertSame( $input['description'], get_post_meta( $page, '_yoast_wpseo_metadesc', true ) );
		$this->assertSame( '1', get_post_meta( $page, '_yoast_wpseo_meta-robots-noindex', true ) );
		$this->assertNotSame( $before, $live['hash'] );
		$this->assertSame( $live['hash'], Hashes::document( $page ) );

		$stale = wp_get_ability( 'leitvia/update-seo' )->execute(
			array(
				'post'      => $page,
				'title'     => 'Repairs',
				'base_hash' => $before,
			)
		);
		$this->assertSame( 'leitvia_stale_hash', $stale->get_error_code() );

		$this->assertSame( 'applied', Packages::state( $live['package'] ) );
		$rolled = wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $live['package'] ) );
		$this->assertSame( 'rolled_back', $rolled['state'] );
		$this->assertSame( 'Old title', get_post_meta( $page, '_yoast_wpseo_title', true ) );
		$this->assertSame( '', get_post_meta( $page, '_yoast_wpseo_meta-robots-noindex', true ) );
	}

	/**
	 * Title and description of a category: Rank Math keeps them as term meta, get-seo reads them with the hash of the
	 * term, update-seo writes them live at full autonomy and rolls back, the facts count against name and description
	 * of the term. Yoast SEO keeps them in its option, so the change waits for a person; without an SEO plugin the head
	 * of the archive prints them; The SEO Framework is refused.
	 */
	public function test_term_title_and_description(): void {
		self::adapter( 'rank-math' );
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$term   = self::factory()->category->create(
			array(
				'name'        => 'City bikes',
				'description' => 'Repairs for city bikes in 2 days.',
			)
		);
		$before = Hashes::term( $term );
		$read   = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'terms' => array( $term, 999999 ) ) );
		$this->assertSame( array( 999999 ), $read['skipped'] );
		$this->assertSame( array( 'City bikes', 'category', $before ), array( $read['terms'][0]['name'], $read['terms'][0]['taxonomy'], $read['terms'][0]['hash'] ) );
		$this->assertSame(
			array(
				'title'       => '',
				'description' => '',
			),
			$read['terms'][0]['seo']
		);
		$texts = array(
			'term'        => $term,
			'title'       => 'City bike repairs',
			'description' => 'Repairs for city bikes in 2 days: brakes, gears, lights and wheels, at the workshop in town.',
			'base_hash'   => $before,
		);
		$live  = wp_get_ability( 'leitvia/update-seo' )->execute( $texts );
		$this->assertIsArray( $live, $live instanceof WP_Error ? $live->get_error_message() : '' );
		$this->assertSame( 'live', $live['mode'] );
		$this->assertSame( 'City bike repairs', get_term_meta( $term, 'rank_math_title', true ) );
		$this->assertSame( $live['hash'], Hashes::term( $term ) );
		// Without the code of Rank Math Leitvia Studio cannot tell what it prints.
		$this->assertNull( $read['terms'][0]['effective'] );
		$this->assertSame( 'City bike repairs', wp_get_ability( 'leitvia/get-seo' )->execute( array( 'terms' => array( $term ) ) )['terms'][0]['seo']['title'] );
		$this->assert_rejected( 'leitvia_invalid_input', 'unsupported_fact', wp_get_ability( 'leitvia/update-seo' )->execute( array( 'description' => 'Repairs for city bikes in 3 days: brakes, gears, lights and wheels, at the workshop.' ) + $texts ) );
		$this->assert_rejected( 'leitvia_invalid_input', 'term', wp_get_ability( 'leitvia/update-seo' )->execute( array( 'noindex' => true ) + $texts ) );
		$rolled = wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $live['package'] ) );
		$this->assertSame( 'rolled_back', $rolled['state'] );
		$this->assertSame( '', get_term_meta( $term, 'rank_math_title', true ) );
		$this->assertSame( $before, Hashes::term( $term ), 'an empty SEO text leaves the hash of the term as it was' );

		remove_all_filters( 'leitvia_studio_seo_adapter' );
		self::adapter( 'yoast' );
		$yoast = wp_get_ability( 'leitvia/update-seo' )->execute( $texts );
		$this->assertSame( 'package', $yoast['mode'], 'a setting of Yoast SEO waits for a person' );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$agent = get_current_user_id();
		wp_set_current_user( $admin );
		$this->assertIsArray( Packages::apply( (int) $yoast['package'] ) );
		wp_set_current_user( $agent );
		$this->assertSame( 'City bike repairs', get_option( \LeitviaStudio\Gateway\Abilities\Seo::YOAST_TERMS )['category'][ $term ]['wpseo_title'] );
		$this->assertSame( 'City bike repairs', wp_get_ability( 'leitvia/get-seo' )->execute( array( 'terms' => array( $term ) ) )['terms'][0]['seo']['title'] );

		remove_all_filters( 'leitvia_studio_seo_adapter' );
		self::adapter( 'tsf' );
		$this->assert_rejected( 'leitvia_no_seo_plugin', 'seo_plugin', wp_get_ability( 'leitvia/update-seo' )->execute( $texts ) );

		remove_all_filters( 'leitvia_studio_seo_adapter' );
		$texts['base_hash'] = Hashes::term( $term );
		$this->assertIsArray( wp_get_ability( 'leitvia/update-seo' )->execute( $texts ) );
		$this->go_to( get_term_link( $term ) );
		$this->assertStringContainsString( 'City bike repairs', html_entity_decode( wp_get_document_title(), ENT_QUOTES, 'UTF-8' ) );
		$this->assertStringContainsString( '<meta name="description" content="Repairs for city bikes in 2 days', get_echo( array( Head::class, 'print' ) ) );
		$effective = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'terms' => array( $term ) ) )['terms'][0]['effective'];
		$this->assertSame( array( 'City bike repairs | Bike Shop', 'stored', 'stored' ), array( $effective['title'], $effective['source']['title'], $effective['source']['description'] ) );
		// Without a stored description the archive prints the one of the term; a short one is written with a notice.
		$short = wp_get_ability( 'leitvia/update-seo' )->execute(
			array(
				'description' => 'City bikes.',
				'base_hash'   => Hashes::term( $term ),
			) + $texts
		);
		$this->assertStringContainsString( 'The description has 11 characters', $short['notice'] );
		$empty     = wp_get_ability( 'leitvia/update-seo' )->execute(
			array(
				'description' => '',
				'base_hash'   => Hashes::term( $term ),
			) + $texts
		);
		$effective = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'terms' => array( $term ) ) )['terms'][0]['effective'];
		$this->assertIsArray( $empty );
		$this->assertSame( array( 'Repairs for city bikes in 2 days.', 'term_description' ), array( $effective['description'], $effective['source']['description'] ) );
		$this->go_to( get_term_link( $term ) );
		$html = get_echo( array( Head::class, 'print' ) );
		$this->assertStringContainsString( '<meta name="description" content="Repairs for city bikes in 2 days." />', $html );
		$this->assertStringContainsString( '<meta property="og:description" content="Repairs for city bikes in 2 days." />', $html );
	}

	/**
	 * The posts page is described by its excerpt, without one by nothing: its own text is not shown.
	 */
	public function test_description_of_the_posts_page(): void {
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_excerpt' => 'News from the workshop.',
				'post_content' => 'Not shown.',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_for_posts', $page );
		$this->go_to( get_permalink( $page ) );
		$this->assertTrue( is_home() );
		$this->assertStringContainsString( '<meta name="description" content="News from the workshop." />', get_echo( array( Head::class, 'print' ) ) );
		wp_update_post(
			array(
				'ID'           => $page,
				'post_excerpt' => '',
			)
		);
		$this->go_to( get_permalink( $page ) );
		$this->assertStringNotContainsString( 'name="description"', get_echo( array( Head::class, 'print' ) ) );
	}

	/**
	 * Rank Math keeps robots as a list: noindex and nofollow change their entries and keep the others.
	 */
	public function test_rank_math_robots(): void {
		self::adapter( 'rank-math' );
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$page = $this->page();
		update_post_meta( $page, 'rank_math_robots', array( 'index', 'noarchive' ) );
		$result = self::update( $page, array( 'noindex' => true ) );
		$this->assertSame( 'live', $result['mode'] );
		$this->assertSame( array( 'noindex', 'noarchive' ), get_post_meta( $page, 'rank_math_robots', true ) );
		self::update( $page, array( 'nofollow' => true ) );
		$this->assertSame( array( 'noindex', 'noarchive', 'nofollow' ), get_post_meta( $page, 'rank_math_robots', true ) );
		$seo = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $page ) ) )['items'][0]['seo'];
		$this->assertSame( array( true, true ), array( $seo['noindex'], $seo['nofollow'] ) );
	}

	/**
	 * Lengths, empty input and numbers the page does not hold are rejected before anything is written.
	 */
	public function test_checks(): void {
		self::adapter( 'seopress' );
		$page = $this->page();
		$this->assert_rejected( 'leitvia_invalid_input', 'change', self::update( $page, array() ) );
		$this->assert_rejected( 'leitvia_invalid_input', 'length', self::update( $page, array( 'title' => str_repeat( 'a', 61 ) ) ) );
		// A description outside 50 to 160 characters is written all the same, with a notice: a person may have chosen it.
		$short = self::update( $page, array( 'description' => 'Repairs in 2 days.' ) );
		$this->assertSame( 'package', $short['mode'] );
		$this->assertStringContainsString( 'The description has 18 characters', $short['notice'] );
		$this->assertStringContainsString( 'has 161 characters', self::update( $page, array( 'description' => 'Repairs in 2 days ' . str_repeat( 'a', 143 ) ) )['notice'] );
		$this->assert_rejected( 'leitvia_invalid_input', 'unsupported_fact', self::update( $page, array( 'title' => 'Bike repairs since 1998' ) ) );
		$this->assertSame( '', get_post_meta( $page, '_seopress_titles_title', true ) );
		$this->assertSame( 'package', self::update( $page, array( 'title' => 'Bike repairs from 40 euros' ) )['mode'] );
		// A title that ranks on the old site moves along longer than the limit with keep_length.
		$long = array(
			'title'       => str_repeat( 'a', 70 ),
			'keep_length' => true,
		);
		$this->assertSame( 'package', self::update( $page, $long )['mode'] );
		// The year of the date of the post is a fact of the post, though no text names it.
		$this->assertSame( 'package', self::update( $page, array( 'title' => 'Bike repairs in ' . get_the_date( 'Y', $page ) ) )['mode'] );
	}

	/**
	 * The length of a title counts its variables with what they print: %title%, %sep% and %sitename% of Rank Math,
	 * %%title%% of Yoast SEO, the separator from the settings of the plugin; a variable Studio does not know counts as
	 * written. The rejection names the printed length.
	 */
	public function test_title_length_as_printed(): void {
		self::adapter( 'rank-math' );
		$page = $this->page();
		$this->assertSame( mb_strlen( 'Repairs - Bike Shop' ), \LeitviaStudio\Gateway\Abilities\Seo::printed_length( '%title% %sep% %sitename%', array( 'post' => $page ) ) );
		update_option( 'rank-math-options-titles', array( 'title_separator' => '&raquo;' ) );
		$this->assertSame( mb_strlen( 'Repairs » Bike Shop' ), \LeitviaStudio\Gateway\Abilities\Seo::printed_length( '%title% %sep% %sitename%%page%', array( 'post' => $page ) ) );
		$this->assertSame( mb_strlen( 'Repairs %year%' ), \LeitviaStudio\Gateway\Abilities\Seo::printed_length( 'Repairs %year%', array( 'post' => $page ) ) );
		// 64 characters as written, 59 as printed: 47 and " » Bike Shop".
		$title = 'Bike repairs and e-bike service in the old town %sep% %sitename%';
		$this->assertGreaterThan( 60, mb_strlen( $title ) );
		$this->assertIsArray( self::update( $page, array( 'title' => $title ) ) );
		$long = self::update( $page, array( 'title' => 'Bike repairs and service for city bikes, e-bikes and cargo %sep% %sitename%' ) );
		$this->assert_rejected( 'leitvia_invalid_input', 'length', $long );
		$this->assertStringContainsString( 'has 70 characters as the page prints it', $long->get_error_message() );

		remove_all_filters( 'leitvia_studio_seo_adapter' );
		self::adapter( 'yoast' );
		$this->assertSame( mb_strlen( 'Repairs - Bike Shop' ), \LeitviaStudio\Gateway\Abilities\Seo::printed_length( '%%title%% %%sep%% %%sitename%%', array( 'post' => $page ) ) );
	}

	/**
	 * A number the page writes as a word counts as said, in English, German, French and Spanish, and so does the text a
	 * shortcode of the page puts out.
	 */
	public function test_facts_in_words_and_shortcodes(): void {
		self::adapter( 'seopress' );
		add_shortcode( 'lv_test_licence', static fn(): string => '<p>Data under CC BY 4.0</p>' );
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Schutz',
				'post_content' => '<!-- wp:paragraph --><p>Sechzehn Sensoren, douze règles und dix-sept Filter.</p><!-- /wp:paragraph --><!-- wp:shortcode -->[lv_test_licence]<!-- /wp:shortcode -->',
			)
		);
		$this->assertSame( 'package', self::update( $page, array( 'title' => '16 Sensoren und 12 Regeln' ) )['mode'] );
		$this->assertSame( 'package', self::update( $page, array( 'title' => 'Daten unter CC BY 4.0' ) )['mode'] );
		$this->assertSame( 'package', self::update( $page, array( 'title' => '17 Filter' ) )['mode'] );
		// dix of dix-sept is no ten.
		$this->assert_rejected( 'leitvia_invalid_input', 'unsupported_fact', self::update( $page, array( 'title' => '10 Filter' ) ) );
		remove_shortcode( 'lv_test_licence' );
	}

	/**
	 * Get-seo names the article type per post, whether the site is indexable and the news sitemap.
	 */
	public function test_schema_type_indexable_and_news_sitemap(): void {
		update_option( 'blog_public', '1' );
		$post   = self::factory()->post->create( array( 'post_title' => 'News' ) );
		$result = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $post, $this->page() ) ) );
		$this->assertSame( array( 'NewsArticle', null ), array_column( $result['items'], 'schema_type' ) );
		$this->assertTrue( $result['indexable'] );
		$this->assertSame( \LeitviaStudio\News\Sitemap::url(), $result['news_sitemap'] );

		$category = self::factory()->category->create();
		update_option( 'leitvia_studio_settings', array( 'news_categories' => array( $category ) ) );
		update_option( 'blog_public', '0' );
		$result = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $post ) ) );
		$this->assertSame( 'BlogPosting', $result['items'][0]['schema_type'] );
		$this->assertFalse( $result['indexable'] );
		$this->assertNull( $result['news_sitemap'] );

		add_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );
		$this->assertNull( wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $post ) ) )['items'][0]['schema_type'] );
		remove_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );
	}

	/**
	 * Create-content takes SEO title and description with the checks of update-seo and writes them through the
	 * adapter; with an SEO plugin Studio cannot write to they are left out and notice says so.
	 */
	public function test_create_content_with_seo(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$create = static fn( array $seo ) => wp_get_ability( 'leitvia/create-content' )->execute(
			array(
				'post_type' => 'page',
				'title'     => 'Repairs',
				'excerpt'   => 'We repair city bikes and e-bikes in 2 days, from 40 euros.',
				'content'   => '<!-- wp:paragraph --><p>Bring your bike on weekdays.</p><!-- /wp:paragraph -->',
				'seo'       => $seo,
				'base_hash' => '',
			)
		);
		$texts  = array(
			'title'       => 'Bike repairs in 2 days',
			'description' => 'We repair city bikes and e-bikes in 2 days, from 40 euros. Bring your bike on weekdays.',
		);

		$result = $create( $texts );
		$this->assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		$this->assertSame( $texts['title'], get_post_meta( $result['target']['post'], '_leitvia_seo_title', true ) );

		self::adapter( 'aioseo' );
		$result = $create( $texts );
		$this->assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		$this->assertNotSame( '', $result['notice'] ?? '' );
		$this->assertSame( '', get_post_meta( $result['target']['post'], '_yoast_wpseo_title', true ) );

		self::adapter( 'yoast' );
		$result = $create( $texts );
		$this->assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		$this->assertArrayNotHasKey( 'notice', $result );
		$this->assertSame( $texts['title'], get_post_meta( $result['target']['post'], '_yoast_wpseo_title', true ) );
		$this->assertSame( $texts['description'], get_post_meta( $result['target']['post'], '_yoast_wpseo_metadesc', true ) );

		$this->assert_rejected( 'leitvia_invalid_input', 'length', $create( array( 'title' => str_repeat( 'a', 61 ) ) ) );
		$this->assert_rejected( 'leitvia_invalid_input', 'unsupported_fact', $create( array( 'title' => 'Bike repairs since 1998' ) ) );
	}

	/**
	 * Without an SEO plugin a post without a stored description gets one from its excerpt, else from its text: at most
	 * 155 characters, cut at the end of a sentence, else of a word, without shortcodes and markup. Nothing with an SEO plugin or behind a password.
	 */
	public function test_description_from_the_text(): void {
		$text = str_repeat( 'We repair city bikes and e-bikes in two days. ', 8 );
		// The factory writes an excerpt of its own, which would win over the text.
		$post = self::factory()->post->create(
			array(
				'post_excerpt' => '',
				'post_content' => '<!-- wp:paragraph --><p>[gallery] <strong>Note:</strong> ' . $text . '</p><!-- /wp:paragraph -->',
			)
		);
		$this->go_to( get_permalink( $post ) );
		$this->assertSame( 1, preg_match( '/<meta name="description" content="([^"]*)"/', get_echo( array( Head::class, 'print' ) ), $found ) );
		$this->assertStringStartsWith( 'Note: We repair city bikes', $found[1] );
		$this->assertGreaterThanOrEqual( 140, mb_strlen( $found[1] ) );
		$this->assertLessThanOrEqual( 155, mb_strlen( $found[1] ) );
		$this->assertStringStartsWith( $found[1] . ' ', 'Note: ' . $text, 'cut at the end of a word' );
		$this->assertStringEndsWith( 'in two days.', $found[1], 'cut at the end of a sentence' );
		$draft               = get_post( $post );
		$draft->post_content = 'Ask us! ' . str_repeat( 'We repair about ca. 3. bikes ', 10 );
		$words               = \LeitviaStudio\Gateway\Abilities\Seo::suggested_description( $draft );
		$this->assertStringEndsWith( 'ca. 3. bikes We', $words, 'without a sentence at the end of a word: no cut at a short first sentence, an abbreviation or a number' );
		$this->assertLessThanOrEqual( 155, mb_strlen( $words ) );
		$draft->post_excerpt = str_repeat( 'We repair bikes. ', 9 ) . 'Call us.';
		$this->assertSame( 161, mb_strlen( $draft->post_excerpt ) );
		$this->assertSame( str_repeat( 'We repair bikes. ', 8 ) . 'We repair bikes.', \LeitviaStudio\Gateway\Abilities\Seo::suggested_description( $draft ) );
		$draft->post_excerpt = str_repeat( 'We repair bikes. ', 9 ) . 'Call us';
		$this->assertSame( $draft->post_excerpt, \LeitviaStudio\Gateway\Abilities\Seo::suggested_description( $draft ), 'a text of 160 characters stays whole' );

		wp_update_post(
			array(
				'ID'           => $post,
				'post_excerpt' => 'Repairs in two days.',
			)
		);
		// The queried object of the request before still has no excerpt.
		$this->go_to( get_permalink( $post ) );
		$this->assertStringContainsString( '<meta name="description" content="Repairs in two days." />', get_echo( array( Head::class, 'print' ) ) );

		add_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );
		$this->assertStringNotContainsString( 'name="description"', get_echo( array( Head::class, 'print' ) ), 'an SEO plugin prints its own' );
		remove_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );

		wp_update_post(
			array(
				'ID'            => $post,
				'post_password' => 'secret',
			)
		);
		$this->go_to( get_permalink( $post ) );
		$this->assertStringNotContainsString( 'name="description"', get_echo( array( Head::class, 'print' ) ), 'nothing of a protected post' );
	}

	/**
	 * Without an SEO plugin the head carries Open Graph and Twitter Card tags: the fields of update-seo where they are
	 * set, else the SEO texts and the featured image, else the site icon. An SEO plugin and the filter turn them off;
	 * an image ID that is no image is refused, and a plugin stores the address of the image.
	 */
	public function test_open_graph_without_plugin(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$page  = $this->page();
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_post_meta( $image, '_wp_attachment_image_alt', 'A canola field' );
		$tags = function () use ( $page ): array {
			$this->go_to( get_permalink( $page ) );
			return array_column( Head::social(), 1, 0 );
		};

		$this->assertSame( 'live', self::update( $page, array( 'description' => 'We repair city bikes and e-bikes in 2 days, from 40 euros. Bring your bike on weekdays.' ) )['mode'] );
		$plain = $tags();
		$this->assertSame( array( 'website', 'Repairs', get_permalink( $page ), 'Bike Shop', 'summary' ), array( $plain['og:type'], $plain['og:title'], $plain['og:url'], $plain['og:site_name'], $plain['twitter:card'] ) );
		$this->assertStringStartsWith( 'We repair city bikes', $plain['og:description'] );
		$this->assertArrayNotHasKey( 'og:image', $plain );

		$other = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/test-image.jpg' );
		$share = static fn(): int => $other;
		add_filter( 'leitvia_studio_share_image', $share );
		$this->assertStringContainsString( 'test-image', $tags()['og:image'] );

		set_post_thumbnail( $page, $image );
		$this->assertSame( 'live', self::update( $page, array( 'og_title' => 'Bike repairs in 2 days' ) )['mode'] );
		$featured = $tags();
		$this->assertSame( array( 'Bike repairs in 2 days', 'summary_large_image', 'A canola field' ), array( $featured['og:title'], $featured['twitter:card'], $featured['og:image:alt'] ) );
		$this->assertStringContainsString( 'canola', $featured['og:image'], 'the image of the page wins over the shared one' );
		remove_filter( 'leitvia_studio_share_image', $share );
		$this->assertGreaterThan( 0, (int) $featured['og:image:width'] );
		$this->assertStringContainsString( '<meta property="og:title" content="Bike repairs in 2 days" />', get_echo( array( Head::class, 'print' ) ) );
		$this->assertStringContainsString( '<meta name="twitter:card" content="summary_large_image" />', get_echo( array( Head::class, 'print' ) ) );

		$this->assert_rejected( 'leitvia_invalid_input', 'og_image', self::update( $page, array( 'og_image' => $page ) ) );
		$this->assert_rejected( 'leitvia_invalid_input', 'length', self::update( $page, array( 'og_title' => str_repeat( 'a', 91 ) ) ) );
		$this->assertSame( 'live', self::update( $page, array( 'og_image' => $image ) )['mode'] );
		$seo = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $page ) ) )['items'][0]['seo'];
		$this->assertSame( array( 'Bike repairs in 2 days', (string) $image ), array( $seo['og_title'], $seo['og_image'] ) );

		add_filter( 'leitvia_studio_open_graph', '__return_false' );
		$this->assertSame( array(), $tags() );
		remove_filter( 'leitvia_studio_open_graph', '__return_false' );
		add_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );
		$this->assertSame( array(), $tags() );
		remove_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );

		self::adapter( 'yoast' );
		self::update( $page, array( 'og_image' => $image ) );
		$this->assertSame( wp_get_attachment_url( $image ), get_post_meta( $page, '_yoast_wpseo_opengraph-image', true ) );
		$this->remove_added_uploads();
	}

	/**
	 * Get-seo says why the news sitemap is not served: the site closed to search engines or the setting off.
	 */
	public function test_news_sitemap_held_back(): void {
		update_option( 'blog_public', '1' );
		$post = self::factory()->post->create();
		$read = static fn(): array => wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $post ) ) );
		$this->assertSame( '', $read()['news_sitemap_held_back'] );
		update_option( 'blog_public', '0' );
		$this->assertStringContainsString( 'open to search engines', $read()['news_sitemap_held_back'] );
		update_option( 'leitvia_studio_settings', array( 'news_sitemap' => false ) );
		$this->assertStringContainsString( 'switched off', $read()['news_sitemap_held_back'] );
	}

	/**
	 * A number that a change in the open package of the same key brings to the page counts as said: update-seo checks
	 * the facts against the state the package leaves, not the stored one.
	 */
	public function test_facts_count_against_the_open_package(): void {
		self::adapter( 'rank-math' );
		$page    = $this->page();
		$content = wp_get_ability( 'leitvia/update-content' )->execute(
			array(
				'post'      => $page,
				'content'   => '<!-- wp:paragraph --><p>Repairs since 1898, open on weekdays.</p><!-- /wp:paragraph -->',
				'base_hash' => Hashes::document( $page ),
				'package'   => 'repairs-1',
			)
		);
		$this->assertIsArray( $content, $content instanceof WP_Error ? wp_json_encode( array( $content->get_error_code(), $content->get_error_data() ) ) : '' );
		$this->assertSame( 'package', $content['mode'] );
		$seo = self::update(
			$page,
			array(
				'title'   => 'Bike repairs since 1898',
				'package' => 'repairs-1',
			)
		);
		$this->assertIsArray( $seo, $seo instanceof WP_Error ? wp_json_encode( array( $seo->get_error_code(), $seo->get_error_data() ) ) : '' );
		$this->assertSame( $content['package'], $seo['package'] );
		$this->assert_rejected( 'leitvia_invalid_input', 'unsupported_fact', self::update( $page, array( 'title' => 'Bike repairs since 1898' ) ) );

		// A person applied another page of the package: it is partial now, and a write with its key starts a new
		// package. The change of the content still waits, so its number still counts.
		$other   = $this->page();
		$applied = wp_get_ability( 'leitvia/update-content' )->execute(
			array(
				'post'      => $other,
				'title'     => 'Opening hours',
				'base_hash' => Hashes::document( $other ),
				'package'   => 'repairs-1',
			)
		);
		$agent   = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$ops = array_values( array_filter( Packages::operations( (int) $applied['package'] ), static fn( array $entry ): bool => (int) $entry['target']['post'] === $other ) );
		$this->assertIsArray( Packages::apply( (int) $applied['package'], array( (int) $ops[0]['id'] ) ) );
		wp_set_current_user( $agent );
		$this->assertSame( 'partial', Packages::state( (int) $applied['package'] ) );
		$later = self::update(
			$page,
			array(
				'description' => 'We repair city bikes and e-bikes since 1898, in 2 days and from 40 euros, on weekdays.',
				'package'     => 'repairs-1',
			)
		);
		$this->assertIsArray( $later, $later instanceof WP_Error ? wp_json_encode( array( $later->get_error_code(), $later->get_error_data() ) ) : '' );
	}

	/**
	 * Schema_type per page: Yoast SEO gets page and article type, Leitvia Studio its own meta in every case, the schema
	 * of Rank Math stays untouched (off there empties its graph, Plugin_Graph sets the type instead); get-seo reads it
	 * back, a rollback restores it and deletes meta the post did not have, SEOPress refuses it, and a post without it
	 * keeps its hash.
	 */
	public function test_schema_type(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$page = $this->page();
		self::adapter( 'yoast' );
		$before = Hashes::document( $page );
		foreach ( \LeitviaStudio\Gateway\Abilities\Seo::SCHEMA_KEYS as $key ) {
			update_post_meta( $page, $key, '' );
		}
		$this->assertSame( $before, Hashes::document( $page ), 'empty schema meta does not count, so hashes read before stay valid' );
		$read = static fn(): array => wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $page ) ) )['items'][0];
		$this->assertNull( $read()['schema_type'] );
		$live = self::update( $page, array( 'schema_type' => 'AboutPage' ) );
		$this->assertIsArray( $live, $live instanceof WP_Error ? $live->get_error_message() : '' );
		$this->assertSame( 'live', $live['mode'] );
		$this->assertSame(
			array( 'AboutPage', 'None', 'AboutPage' ),
			array( get_post_meta( $page, '_yoast_wpseo_schema_page_type', true ), get_post_meta( $page, '_yoast_wpseo_schema_article_type', true ), get_post_meta( $page, '_leitvia_schema_type', true ) )
		);
		$this->assertSame( 'AboutPage', $read()['schema_type'] );
		$this->assertSame( 'AboutPage', \LeitviaStudio\Gateway\Abilities\Seo::stored_schema_type( $page ) );
		$second = self::update( $page, array( 'schema_type' => 'NewsArticle' ) );
		$this->assertSame( array( 'WebPage', 'NewsArticle' ), array( get_post_meta( $page, '_yoast_wpseo_schema_page_type', true ), get_post_meta( $page, '_yoast_wpseo_schema_article_type', true ) ) );
		$this->assertSame( 'rolled_back', wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $second['package'] ) )['state'] );
		$this->assertSame( 'AboutPage', get_post_meta( $page, '_yoast_wpseo_schema_page_type', true ) );
		$this->assertSame( 'rolled_back', wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $live['package'] ) )['state'] );
		$this->assertSame( array( '', '' ), array( get_post_meta( $page, '_yoast_wpseo_schema_page_type', true ), get_post_meta( $page, '_leitvia_schema_type', true ) ), 'the rollback restores the default' );
		foreach ( array( '_leitvia_schema_type', '_yoast_wpseo_schema_page_type', '_yoast_wpseo_schema_article_type' ) as $key ) {
			$this->assertFalse( metadata_exists( 'post', $page, $key ), "the rollback deletes $key, an empty value is no default for every plugin" );
		}

		remove_all_filters( 'leitvia_studio_seo_adapter' );
		self::adapter( 'rank-math' );
		$other   = $this->page();
		$contact = self::update( $other, array( 'schema_type' => 'ContactPage' ) );
		$this->assertSame( 'ContactPage', get_post_meta( $other, '_leitvia_schema_type', true ) );
		$this->assertFalse( metadata_exists( 'post', $other, 'rank_math_rich_snippet' ), 'the schema of Rank Math stays as it was' );
		$blog = self::update( $other, array( 'schema_type' => 'BlogPosting' ) );
		$this->assertFalse( metadata_exists( 'post', $other, 'rank_math_rich_snippet' ) );
		$this->assertSame( 'rolled_back', wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $blog['package'] ) )['state'] );
		$this->assertSame( 'ContactPage', get_post_meta( $other, '_leitvia_schema_type', true ) );
		$this->assertSame( 'rolled_back', wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $contact['package'] ) )['state'] );
		$this->assertFalse( metadata_exists( 'post', $other, '_leitvia_schema_type' ), 'the rollback to before the first type deletes the meta, writes no empty value' );
		$this->assertFalse( metadata_exists( 'post', $other, 'rank_math_rich_snippet' ) );
		self::update( $other, array( 'schema_type' => 'AboutPage' ) );
		self::update( $other, array( 'schema_type' => '' ) );
		$this->assertFalse( metadata_exists( 'post', $other, '_leitvia_schema_type' ), 'an empty type deletes the meta' );
		update_post_meta( $other, 'rank_math_rich_snippet', 'off' );
		$this->assertSame( 'none', wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $other ) ) )['items'][0]['schema_type'], 'what Rank Math keeps shows' );

		remove_all_filters( 'leitvia_studio_seo_adapter' );
		$post = self::factory()->post->create( array( 'post_title' => 'News' ) );
		self::update( $post, array( 'schema_type' => 'TechArticle' ) );
		$this->assertSame( 'TechArticle', wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $post ) ) )['items'][0]['schema_type'] );

		self::adapter( 'seopress' );
		$this->assert_rejected( 'leitvia_no_seo_plugin', 'seo_plugin', self::update( $post, array( 'schema_type' => 'AboutPage' ) ) );
		$this->assertWPError( self::update( $post, array( 'schema_type' => 'Recipe' ) ) );
	}

	/**
	 * Update-seo with items writes many posts in one call, one operation per post with its own hash; a stale item fails alone,
	 * the notice names it, and a repeat of the call skips the done items. The news
	 * settings of a blog go through set-organization and show in get-seo, so no post needs schema_type of its own.
	 */
	public function test_items_and_news_settings(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$first  = $this->page();
		$second = $this->page();
		$third  = $this->page();
		$read   = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $first, $second ) ) );
		$items  = array(
			'items' => array(
				array(
					'post'        => $first,
					'base_hash'   => $read['items'][0]['hash'],
					'schema_type' => 'AboutPage',
				),
				array(
					'post'        => $second,
					'base_hash'   => $read['items'][1]['hash'],
					'schema_type' => 'ContactPage',
				),
				array(
					'post'        => $third,
					'base_hash'   => '0000000000000000',
					'schema_type' => 'AboutPage',
				),
			),
		);
		$result = wp_get_ability( 'leitvia/update-seo' )->execute( $items );
		$this->assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		$this->assertCount( 3, $result['items'] );
		$this->assertSame( 'leitvia_stale_hash', $result['items'][2]['code'], 'the stale item fails alone' );
		$this->assertSame( array( 'AboutPage', 'ContactPage', '' ), array( get_post_meta( $first, '_leitvia_schema_type', true ), get_post_meta( $second, '_leitvia_schema_type', true ), get_post_meta( $third, '_leitvia_schema_type', true ) ) );
		$this->assertStringContainsString( '2 of 3 items are done. Open: post ' . $third . ' (leitvia_stale_hash)', $result['notice'] );
		$again = wp_get_ability( 'leitvia/update-seo' )->execute( $items );
		$this->assertIsArray( $again, $again instanceof WP_Error ? $again->get_error_message() : '' );
		$this->assertSame( array( 'unchanged', 'unchanged' ), array( $again['items'][0]['mode'] ?? '', $again['items'][1]['mode'] ?? '' ), 'a repeat skips the done items' );
		$this->assertSame( 'leitvia_stale_hash', $again['items'][2]['code'] );
		$this->assert_rejected(
			'leitvia_invalid_input',
			'items',
			wp_get_ability( 'leitvia/update-seo' )->execute(
				array(
					'post'  => $first,
					'items' => array( array( 'base_hash' => '' ) ),
				)
			)
		);

		$news = self::factory()->category->create( array( 'name' => 'Press' ) );
		$set  = wp_get_ability( 'leitvia/set-organization' )->execute(
			array(
				'news_categories' => array( $news ),
				'base_hash'       => '',
			)
		);
		$this->assertIsArray( $set, $set instanceof WP_Error ? $set->get_error_message() : '' );
		$this->assertSame( 'package', $set['mode'], 'a setting waits for a person' );
		$this->assert_rejected(
			'leitvia_invalid_input',
			'news_categories',
			wp_get_ability( 'leitvia/set-organization' )->execute(
				array(
					'news_categories' => array( 999999 ),
					'base_hash'       => '',
				)
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 'applied', \LeitviaStudio\Gateway\Packages::apply( $set['package'] )['state'] );
		$this->assertSame( array( $news ), wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $first ) ) )['news']['categories'] );
		$blog = self::factory()->post->create( array( 'post_title' => 'A recipe' ) );
		$this->assertFalse( \LeitviaStudio\News\Schema::is_news( get_post( $blog ) ), 'a post outside the news categories is a BlogPosting' );
	}

	/**
	 * The primary category of a post goes to the meta of the SEO plugin, only as one of its categories, and leaves the
	 * hash of posts without one alone.
	 */
	public function test_primary_category(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$year  = self::factory()->category->create( array( 'name' => '2026' ) );
		$house = self::factory()->category->create( array( 'name' => 'City museum' ) );
		$other = self::factory()->category->create( array( 'name' => 'Elsewhere' ) );
		$post  = self::factory()->post->create( array( 'post_category' => array( $year, $house ) ) );
		$send  = static fn( array $input ) => wp_get_ability( 'leitvia/update-content' )->execute(
			$input + array(
				'post'      => $post,
				'base_hash' => Hashes::document( $post ),
			)
		);
		$this->assertWPError( $send( array( 'primary_category' => $house ) ), 'no SEO plugin that keeps one' );
		self::adapter( 'rank-math' );
		$plain = Hashes::document( $post );
		$this->assertWPError( $send( array( 'primary_category' => $other ) ) );
		$result = $send( array( 'primary_category' => 'City museum' ) );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		if ( 'package' === ( $result['mode'] ?? '' ) ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			Packages::apply( (int) $result['package'] );
		}
		$this->assertSame( (string) $house, (string) get_post_meta( $post, 'rank_math_primary_category', true ) );
		$this->assertNotSame( $plain, Hashes::document( $post ) );
		update_post_meta( $post, 'rank_math_primary_category', '' );
		$this->assertSame( $plain, Hashes::document( $post ), 'an empty one does not count' );
	}
}
