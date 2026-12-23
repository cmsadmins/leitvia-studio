<?php
/**
 * The front page of a recipe run that a person settles.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Gateway\Recipes;

/**
 * A person's run (settle) sets the static front page through the change package of the run, so rolling that package
 * back gives the site its earlier front page; the answer names the site and the editor of the front page.
 */
class Test_Recipes_Front_Page extends WP_UnitTestCase {

	/**
	 * Leitvia theme, the abilities handed to core, an administrator with the standard profile.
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
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( Gateway::OPTION, Gateway::DEFAULTS );
	}

	/**
	 * Removes the abilities and the category.
	 */
	public function tear_down(): void {
		self::unregister();
		wp_clean_theme_json_cache();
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
	 * Runs the recipe Company as a person does on the Recipes screen.
	 *
	 * @param array<string, mixed> $input Input besides the recipe.
	 * @return array<string, mixed>
	 */
	private function run_company( array $input = array( 'settle' => true ) ): array {
		$result = wp_get_ability( 'leitvia/apply-recipe' )->execute( array( 'recipe' => 'leitvia/company' ) + $input );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		return $result;
	}

	/**
	 * The package of the reading steps of a result, which the run applied.
	 *
	 * @param array<string, mixed> $result Result.
	 */
	private function reading_package( array $result ): int {
		// A setting that has its value already (show_on_front page) is kept and joins no package.
		$reading = array_filter( wp_list_filter( $result['steps'], array( 'step' => 'reading' ) ), static fn( array $step ): bool => ! empty( $step['package'] ) );
		$this->assertNotEmpty( $reading, (string) wp_json_encode( $result['steps'] ) );
		$ids = array_values( array_unique( array_map( 'intval', array_column( $reading, 'package' ) ) ) );
		$this->assertCount( 1, $ids, 'the reading settings in one package' );
		$this->assertContains( $ids[0], array_map( 'intval', (array) ( $result['applied'] ?? array() ) ), 'the run applied the package' );
		$this->assertSame( array( 'live' ), array_values( array_unique( array_column( $reading, 'status' ) ) ) );
		return $ids[0];
	}

	/**
	 * With the standard profile a person's run puts the front page into its package and applies it: the site opens with
	 * the home page of the recipe, and the answer links the site and the editor of that page.
	 */
	public function test_recipe_sets_front_page(): void {
		$this->assertSame( 'posts', get_option( 'show_on_front' ) );
		$result = $this->run_company();
		$home   = get_page_by_path( 'home' );
		$this->assertInstanceOf( WP_Post::class, $home );
		$this->assertSame( 'publish', $home->post_status );
		$this->reading_package( $result );
		$this->assertCount( 2, array_filter( wp_list_filter( $result['steps'], array( 'step' => 'reading' ) ), static fn( array $step ): bool => ! empty( $step['package'] ) ), 'show_on_front and page_on_front' );
		$this->assertSame( 'page', get_option( 'show_on_front' ) );
		$this->assertSame( $home->ID, (int) get_option( 'page_on_front' ) );
		$this->assertSame( home_url( '/' ), $result['front']['url'] );
		$this->assertStringContainsString( 'post=' . $home->ID, $result['front']['edit'] );
	}

	/**
	 * Rolling back the package of the run gives the site the front page it had before.
	 */
	public function test_rollback_restores_previous_front_page(): void {
		$old = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Earlier front page',
				'post_status' => 'publish',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $old );
		$result = $this->run_company();
		$home   = get_page_by_path( 'home' );
		$this->assertSame( $home->ID, (int) get_option( 'page_on_front' ) );
		// The rollback runs in a later request: the options come from the database again (strings, not the int that
		// update_option() left in the cache).
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'page_on_front', 'options' );
		$report = Packages::rollback( $this->reading_package( $result ) );
		$this->assertIsArray( $report, is_wp_error( $report ) ? $report->get_error_message() : '' );
		$this->assertSame( 'page', get_option( 'show_on_front' ) );
		$this->assertSame( $old, (int) get_option( 'page_on_front' ) );
	}

	/**
	 * A package applied before Studio 1.3.70 stored the hash of page_on_front with the int from the cache; it still rolls
	 * back without a conflict, while the database gives the value as a string.
	 */
	public function test_rollback_accepts_int_hash_of_option(): void {
		$old = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Earlier front page',
				'post_status' => 'publish',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $old );
		$result  = $this->run_company();
		$home    = get_page_by_path( 'home' );
		$package = $this->reading_package( $result );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'page_on_front', 'options' );
		$this->assertSame( (string) $home->ID, get_option( 'page_on_front' ) );
		$operations = Packages::operations( $package );
		$aged       = 0;
		foreach ( $operations as $index => $entry ) {
			if ( 'page_on_front' === ( $entry['target']['option'] ?? '' ) ) {
				$operations[ $index ]['applied']['hash'] = Hashes::of( (string) wp_json_encode( $home->ID ) );
				++$aged;
			}
		}
		$this->assertSame( 1, $aged );
		( new ReflectionMethod( Packages::class, 'save' ) )->invoke( null, $package, $operations );
		$report = Packages::rollback( $package );
		$this->assertIsArray( $report, is_wp_error( $report ) ? $report->get_error_message() : '' );
		$this->assertEmpty( $report['conflicts'] ?? array(), (string) wp_json_encode( $report ) );
		$this->assertSame( $old, (int) get_option( 'page_on_front' ) );
	}

	/**
	 * "What to take over" sends parts: only the chosen parts reach the package. A run without settle keeps the package
	 * open, and it holds the pages and nothing of design, header, footer, navigation or front page.
	 */
	public function test_selection_puts_only_chosen_parts_into_package(): void {
		update_option(
			Gateway::OPTION,
			array(
				'overrides' => array(
					'areas' => array_fill_keys( array( 'content', 'structure', 'design' ), 'suggest' ),
					'kinds' => array(),
				),
			) + Gateway::DEFAULTS
		);
		$styles = wp_get_global_styles();
		$result = $this->run_company( array( 'parts' => array( 'pages' ) ) );
		$this->assertGreaterThan( 0, $result['package'] );
		$abilities = array_values( array_unique( array_column( Packages::operations( (int) $result['package'] ), 'ability' ) ) );
		$this->assertSame( array( 'leitvia/compose-page' ), $abilities );
		$this->assertSame( array(), array_values( array_diff( array_unique( array_column( $result['steps'], 'part' ) ), array( 'pages' ) ) ) );
		$this->assertSame( 'posts', get_option( 'show_on_front' ) );
		$this->assertSame( $styles, wp_get_global_styles() );

		// A settled run of pages and front page sets the front page and leaves the design alone.
		Packages::reject( (int) $result['package'] );
		$settled = $this->run_company(
			array(
				'parts'  => array( 'pages', 'frontPage' ),
				'settle' => true,
			)
		);
		$this->reading_package( $settled );
		$this->assertSame( (int) get_page_by_path( 'home' )->ID, (int) get_option( 'page_on_front' ) );
		$this->assertSame( array(), array_values( array_diff( array_unique( array_column( $settled['steps'], 'part' ) ), array( 'pages', 'frontPage' ) ) ) );
		$this->assertSame( $styles, wp_get_global_styles() );
		$this->assertNotEmpty( $settled['run'] );
		$this->assertContains( (int) get_page_by_path( 'home' )->ID, array_column( $settled['created'], 'post' ) );
		// The step of a page that went live with the settled package names its ID (setup assistant, done page).
		$home = wp_list_filter( $settled['steps'], array( 'step' => 'pages' ) );
		$home = array_values( array_filter( $home, static fn( $step ) => 'home' === ( $step['target']['slug'] ?? '' ) ) );
		$this->assertSame( (int) get_page_by_path( 'home' )->ID, (int) ( $home[0]['target']['post'] ?? 0 ) );
	}

	/**
	 * A fresh install counts as fresh with its sample page and Hello world; a page or post of the site's own, a static
	 * front page, global styles of the user or another theme do not; a child theme of Leitvia does.
	 */
	public function test_fresh_site(): void {
		$this->assertTrue( Recipes::fresh_site() );
		foreach ( array( 'page', 'post' ) as $type ) {
			$own = self::factory()->post->create(
				array(
					'post_type'   => $type,
					'post_title'  => 'Our own ' . $type,
					'post_status' => 'publish',
				)
			);
			$this->assertFalse( Recipes::fresh_site(), $type );
			wp_delete_post( $own, true );
			$this->assertTrue( Recipes::fresh_site(), $type . ' deleted' );
		}

		// The Site Editor makes the post of the user styles empty; only styles in it count.
		$styles = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), true );
		WP_Theme_JSON_Resolver::clean_cached_data();
		$this->assertTrue( Recipes::fresh_site(), 'empty user styles' );
		wp_update_post(
			array(
				'ID'           => (int) $styles['ID'],
				'post_content' => (string) wp_json_encode(
					array(
						'version'                     => 3,
						'isGlobalStylesUserThemeJSON' => true,
						'styles'                      => array( 'color' => array( 'text' => '#111111' ) ),
					)
				),
			)
		);
		WP_Theme_JSON_Resolver::clean_cached_data();
		$this->assertFalse( Recipes::fresh_site(), 'own global styles' );
		wp_delete_post( (int) $styles['ID'], true );
		WP_Theme_JSON_Resolver::clean_cached_data();
		$this->assertTrue( Recipes::fresh_site() );

		$child = static fn(): string => 'leitvia-child';
		add_filter( 'stylesheet', $child );
		$this->assertTrue( Recipes::fresh_site(), 'child theme' );
		remove_filter( 'stylesheet', $child );
		$other = static fn(): string => 'twentytwentyfive';
		add_filter( 'template', $other );
		$this->assertFalse( Recipes::fresh_site(), 'other theme' );
		remove_filter( 'template', $other );

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$this->assertFalse( Recipes::fresh_site() );
	}
}
