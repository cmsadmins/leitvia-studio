<?php
/**
 * Languages and translations with Polylang.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Admin\Settings;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Model\Entry_View;
use LeitviaStudio\Model\Languages;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;
use LeitviaStudio\Organization\Organization;

/**
 * Model\Languages with a stand-in for Polylang (stubs/polylang.php): the types of the content model Polylang
 * translates, translations in list-content, get-page-outline, set-page-structure and create-content, a second menu
 * and its title in update-navigation, and the values per language of set-organization.
 */
class Test_Languages extends WP_UnitTestCase {

	/**
	 * Stand-in for Polylang with English and German, the abilities handed to core.
	 */
	public function set_up(): void {
		parent::set_up();
		require_once __DIR__ . '/stubs/polylang.php';
		$GLOBALS['leitvia_test_languages']  = array( 'en', 'de' );
		$GLOBALS['leitvia_studio_test_pll'] = array( 'default' => 'en' );
		self::unregister();
		wp_get_abilities();
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	/**
	 * Polylang without languages again, the abilities removed.
	 */
	public function tear_down(): void {
		unset( $GLOBALS['leitvia_test_languages'], $GLOBALS['leitvia_studio_test_pll'] );
		self::unregister();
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
	 * Signs in an agent in the profile full.
	 */
	private function sign_in(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
	}

	/**
	 * Runs a write ability, with the hash of the post it names as base_hash.
	 *
	 * @param string               $name  Ability name.
	 * @param array<string, mixed> $input Input.
	 * @return mixed
	 */
	private static function call( string $name, array $input ) {
		return wp_get_ability( $name )->execute( $input + array( 'base_hash' => isset( $input['post'] ) ? Hashes::document( (int) $input['post'] ) : '' ) );
	}

	/**
	 * Runs a read ability.
	 *
	 * @param string               $name  Ability name.
	 * @param array<string, mixed> $input Input.
	 * @return mixed
	 */
	private static function read( string $name, array $input ) {
		return wp_get_ability( $name )->execute( $input );
	}

	/**
	 * Asserts a rejection with its reason.
	 *
	 * @param string $reason Reason.
	 * @param mixed  $result Result.
	 */
	private function assert_invalid( string $reason, $result ): void {
		$this->assertWPError( $result );
		$this->assertSame( $reason, $result->get_error_data()['reason'] ?? '', $result->get_error_message() );
	}

	/**
	 * A published page in a language.
	 *
	 * @param string $title Title.
	 * @param string $lang  Language slug.
	 */
	private function page( string $title, string $lang ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => '<!-- wp:paragraph --><p>' . $title . '</p><!-- /wp:paragraph -->',
			)
		);
		pll_set_post_language( $id, $lang );
		return $id;
	}

	/**
	 * Types of the content model with pages of their own join the translated types, repeaters and the list of the
	 * settings do not.
	 */
	public function test_post_types(): void {
		update_option( Model::OPTION, json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/model/events.json' ), true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		Model::forget();
		Registrar::register();
		$types = Languages::post_types( array( 'post' => 'post' ), false );
		$this->assertSame( 'event', $types['event'] ?? '' );
		$this->assertArrayNotHasKey( 'event_session', $types );
		$this->assertSame( array( 'post' => 'post' ), Languages::post_types( array( 'post' => 'post' ), true ) );
	}

	/**
	 * The ability set-page-structure links a translation, list-content and get-page-outline show it, null unlinks it; a post of
	 * another language, a language the site lacks and a post without its own language are refused.
	 */
	public function test_link_translations(): void {
		$this->sign_in();
		$en = $this->page( 'Plugin', 'en' );
		$de = $this->page( 'Plugin DE', 'de' );
		$fr = $this->page( 'Plugin FR', 'en' );

		$this->assert_invalid( 'translations', self::call( 'leitvia/set-page-structure', array( 'post' => $de, 'translations' => array( 'en' => $fr + 1000 ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$this->assert_invalid( 'translations', self::call( 'leitvia/set-page-structure', array( 'post' => $de, 'translations' => array( 'fr' => $fr ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$this->assert_invalid( 'translations', self::call( 'leitvia/set-page-structure', array( 'post' => $de, 'translations' => array( 'de' => null ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.

		$result = self::call( 'leitvia/set-page-structure', array( 'post' => $de, 'translations' => array( 'en' => $en ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( 'live', $result['mode'] );
		$this->assertSame(
			array(
				'de' => $de,
				'en' => $en,
			),
			Languages::translations( $en )
		);

		$items = array_column( self::read( 'leitvia/list-content', array( 'post_type' => 'page' ) )['items'], null, 'id' );
		$this->assertSame( 'de', $items[ $de ]['language'] );
		$this->assertSame( $en, $items[ $de ]['translations']->en );
		$outline = self::read( 'leitvia/get-page-outline', array( 'post' => $en ) );
		$this->assertSame( 'en', $outline['language'] );
		$this->assertSame( $de, $outline['translations']->de );
		$this->assert_invalid( 'language', self::read( 'leitvia/list-content', array( 'language' => 'fr' ) ) );

		// The own language changes; the translations stay linked.
		$GLOBALS['leitvia_test_languages'][] = 'fr';
		$this->assertSame( 'live', self::call( 'leitvia/set-page-structure', array( 'post' => $fr, 'translations' => array( 'fr' => $fr ) ) )['mode'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$this->assertSame( 'fr', Languages::of( $fr ) );
		$this->assertSame( 'live', self::call( 'leitvia/set-page-structure', array( 'post' => $en, 'translations' => array( 'fr' => $fr ) ) )['mode'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$this->assertSame( array( 'de', 'en', 'fr' ), array_keys( Languages::translations( $de ) ) );

		$this->assertSame( 'live', self::call( 'leitvia/set-page-structure', array( 'post' => $en, 'translations' => array( 'de' => null ) ) )['mode'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$this->assertSame( array( 'de' => $de ), Languages::translations( $de ) );
		$this->assertSame( array( 'en', 'fr' ), array_keys( Languages::translations( $en ) ) );
	}

	/**
	 * The ability create-content with language and translation_of makes the translation of a post; a second translation in the
	 * same language and translation_of without language are refused.
	 */
	public function test_create_translation(): void {
		$this->sign_in();
		$en    = $this->page( 'Pricing', 'en' );
		$input = array(
			'post_type'      => 'page',
			'title'          => 'Preise',
			'content'        => '<!-- wp:paragraph --><p>Preise</p><!-- /wp:paragraph -->',
			'status'         => 'publish',
			'language'       => 'de',
			'translation_of' => $en,
		);
		$this->assert_invalid( 'language', self::call( 'leitvia/create-content', array_diff_key( $input, array( 'language' => true ) ) ) );
		$result = self::call( 'leitvia/create-content', $input );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$de = (int) $result['target']['post'];
		$this->assertSame( 'de', Languages::of( $de ) );
		$this->assertSame(
			array(
				'de' => $de,
				'en' => $en,
			),
			Languages::translations( $en )
		);
		$this->assert_invalid( 'language', self::call( 'leitvia/create-content', array( 'title' => 'Preise 2' ) + $input ) );
		$alone = self::call( 'leitvia/create-content', array_merge( array_diff_key( $input, array( 'translation_of' => true ) ), array( 'language' => 'en' ) ) );
		$this->assertSame( array( 'en' => (int) $alone['target']['post'] ), Languages::translations( (int) $alone['target']['post'] ) );
	}

	/**
	 * Where Polylang shares slugs (Polylang Pro), a translation with the slug of its original reports no slug_changed,
	 * gets the slug, and linking it leaves the hash of the original as it was: the slug is set without saving the post
	 * again, so the synchronization of Polylang (here its date) does not reach the original.
	 */
	public function test_translation_shares_slug(): void {
		$this->sign_in();
		$GLOBALS['leitvia_studio_test_pll']['share'] = true;
		// Stand-ins for Polylang Pro: slugs are unique per language, saving a post copies its date to its translations.
		$unique = static function ( $slug, $id, $status, $type, $under, $original ) {
			$language = Languages::of( (int) $id );
			if ( $slug === $original || '' === $language ) {
				return $slug;
			}
			foreach ( get_posts( array( 'post_type' => $type, 'name' => $original, 'post_status' => 'any', 'fields' => 'ids', 'post__not_in' => array( (int) $id ) ) ) as $other ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One query.
				if ( Languages::of( (int) $other ) === $language ) {
					return $slug;
				}
			}
			return $original;
		};
		$sync   = static function ( int $id ): void {
			global $wpdb;
			foreach ( Languages::translations( $id ) as $other ) {
				if ( $other !== $id ) {
					$wpdb->update( $wpdb->posts, array( 'post_date' => get_post_field( 'post_date', $id ) ), array( 'ID' => $other ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- As Polylang does.
					clean_post_cache( $other );
				}
			}
		};
		add_filter( 'wp_unique_post_slug', $unique, 10, 6 );
		add_action( 'save_post', $sync );
		$en = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Pricing',
				'post_name'   => 'pricing',
				'post_date'   => '2020-01-01 10:00:00',
			)
		);
		pll_set_post_language( $en, 'en' );
		$hash   = Hashes::document( $en );
		$result = self::call(
			'leitvia/create-content',
			array(
				'post_type'      => 'page',
				'title'          => 'Preise',
				'slug'           => 'pricing',
				'content'        => '<!-- wp:paragraph --><p>Preise</p><!-- /wp:paragraph -->',
				'status'         => 'publish',
				'language'       => 'de',
				'translation_of' => $en,
			)
		);
		remove_filter( 'wp_unique_post_slug', $unique, 10 );
		remove_action( 'save_post', $sync );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertArrayNotHasKey( 'slug_changed', $result );
		$de = (int) $result['target']['post'];
		$this->assertSame( 'pricing', get_post_field( 'post_name', $de ) );
		$this->assertSame( $hash, Hashes::document( $en ), 'linking the translation leaves the original as it was' );
	}

	/**
	 * An SEO change writes its meta and saves no post: a package with the titles of a page and its translation applies
	 * both and leaves both dates, though Polylang copies the date of a post it saves onto its translations. A step that
	 * changes meta only applies while its own meta stayed as it was, keeps a date set since and shows only its meta; a
	 * meta key a person changed since is a conflict that names it.
	 */
	public function test_seo_change_saves_no_post(): void {
		$this->sign_in();
		$adapter = static fn(): string => 'rank-math';
		add_filter( 'leitvia_studio_seo_adapter', $adapter );
		// Stand-in for Polylang: saving a post copies its date to its translations.
		$sync = static function ( int $id ): void {
			global $wpdb;
			foreach ( Languages::translations( $id ) as $other ) {
				if ( $other !== $id ) {
					$wpdb->update( $wpdb->posts, array( 'post_date' => get_post_field( 'post_date', $id ) ), array( 'ID' => $other ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- As Polylang does.
					clean_post_cache( $other );
				}
			}
		};
		$date = static function ( int $id, string $date ): void {
			global $wpdb;
			$wpdb->update( $wpdb->posts, array( 'post_date' => $date ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A date set beside WordPress, as Polylang does.
			clean_post_cache( $id );
		};
		add_action( 'save_post', $sync );
		$en = $this->page( 'Pricing', 'en' );
		$de = $this->page( 'Preise', 'de' );
		pll_save_post_translations(
			array(
				'en' => $en,
				'de' => $de,
			)
		);
		$date( $en, '2020-01-01 10:00:00' );
		$date( $de, '2020-01-01 10:01:00' );
		$seo   = static fn( int $post, string $title, string $key ) => self::call(
			'leitvia/update-seo',
			array(
				'post'    => $post,
				'title'   => $title,
				'package' => $key,
			)
		);
		$agent = get_current_user_id();
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$package = (int) $seo( $en, 'Pricing for teams', 'seo-1' )['package'];
		$this->assertSame( $package, (int) $seo( $de, 'Preise für Teams', 'seo-1' )['package'] );
		wp_set_current_user( $admin );
		$applied = Packages::apply( $package );
		$this->assertSame( array( array(), 'applied' ), array( $applied['conflicts'], $applied['state'] ) );
		$this->assertSame( array( '2020-01-01 10:00:00', '2020-01-01 10:01:00' ), array( get_post_field( 'post_date', $en ), get_post_field( 'post_date', $de ) ) );
		$this->assertSame( array( 'Pricing for teams', 'Preise für Teams' ), array( get_post_meta( $en, 'rank_math_title', true ), get_post_meta( $de, 'rank_math_title', true ) ) );

		// A date set since stays, and the diff shows the title only.
		wp_set_current_user( $agent );
		$package = (int) $seo( $en, 'Pricing for small teams', 'seo-2' )['package'];
		$date( $en, '2021-05-05 08:00:00' );
		$this->assertSame( array( 'field:meta_input.rank_math_title' ), array_column( Packages::detail( $package )['items'][0]['diff'], 'id' ) );
		wp_set_current_user( $admin );
		$this->assertSame( 'applied', Packages::apply( $package )['state'] );
		$this->assertSame( array( '2021-05-05 08:00:00', 'Pricing for small teams' ), array( get_post_field( 'post_date', $en ), get_post_meta( $en, 'rank_math_title', true ) ) );

		// The same meta changed since: a conflict that names it.
		wp_set_current_user( $agent );
		$package = (int) $seo( $en, 'Pricing for every team', 'seo-3' )['package'];
		update_post_meta( $en, 'rank_math_title', 'Pricing' );
		wp_set_current_user( $admin );
		$applied = Packages::apply( $package );
		remove_action( 'save_post', $sync );
		remove_filter( 'leitvia_studio_seo_adapter', $adapter );
		$this->assertSame( array( 'rank_math_title' ), $applied['conflicts'][0]['fields'] ?? null );
		$this->assertSame( 'Pricing', get_post_meta( $en, 'rank_math_title', true ) );
	}

	/**
	 * Content changes of a page and its translation in one package per language: applying the first lets Polylang copy
	 * date and order onto the translation, the second still applies, changes only its content and keeps the date and
	 * order Polylang set. A change of the content of the step made since is still a conflict that names post_content.
	 */
	public function test_content_change_per_language_keeps_synced_fields(): void {
		$this->sign_in();
		// Stand-in for Polylang: saving a post copies its date and order to its translations.
		$sync = static function ( int $id ): void {
			global $wpdb;
			foreach ( Languages::translations( $id ) as $other ) {
				if ( $other !== $id ) {
					$wpdb->update( $wpdb->posts, array_intersect_key( (array) get_post( $id, ARRAY_A ), array_flip( array( 'post_date', 'menu_order' ) ) ), array( 'ID' => $other ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- As Polylang does.
					clean_post_cache( $other );
				}
			}
		};
		$set  = static function ( int $id, string $date, int $order ): void {
			global $wpdb;
			$row = array(
				'post_date'  => $date,
				'menu_order' => $order,
			);
			$wpdb->update( $wpdb->posts, $row, array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fields set beside WordPress, as Polylang does.
			clean_post_cache( $id );
		};
		$en   = $this->page( 'Pricing', 'en' );
		$de   = $this->page( 'Preise', 'de' );
		pll_save_post_translations(
			array(
				'en' => $en,
				'de' => $de,
			)
		);
		$set( $en, '2020-01-01 10:00:00', 3 );
		$set( $de, '2020-01-01 10:01:00', 13 );
		add_action( 'save_post', $sync );
		$content = static fn( int $post, string $text, string $key ) => (int) self::call(
			'leitvia/update-content',
			array(
				'post'    => $post,
				'content' => '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->',
				'package' => $key,
			)
		)['package'];
		$agent   = get_current_user_id();
		$admin   = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$first  = $content( $en, 'Pricing for teams', 'names-en' );
		$second = $content( $de, 'Preise für Teams', 'names-de' );
		$this->assertNotSame( $first, $second );
		wp_set_current_user( $admin );
		$this->assertSame( 'applied', Packages::apply( $first )['state'] );
		$this->assertSame( array( '2020-01-01 10:00:00', '3' ), array( get_post_field( 'post_date', $de ), (string) get_post_field( 'menu_order', $de ) ), 'Polylang copied date and order' );
		$this->assertSame( array(), array_intersect( array( 'field:post_date', 'field:menu_order' ), array_column( Packages::detail( $second )['items'][0]['diff'], 'id' ) ), 'the diff leaves out what Polylang set' );
		$applied = Packages::apply( $second );
		$this->assertSame( array( array(), 'applied' ), array( $applied['conflicts'], $applied['state'] ) );
		$this->assertStringContainsString( 'Preise für Teams', get_post_field( 'post_content', $de ) );
		$this->assertSame( array( '2020-01-01 10:00:00', '3' ), array( get_post_field( 'post_date', $de ), (string) get_post_field( 'menu_order', $de ) ), 'the step keeps date and order of the translation' );
		$this->assertSame( array( '2020-01-01 10:00:00', '3' ), array( get_post_field( 'post_date', $en ), (string) get_post_field( 'menu_order', $en ) ) );

		// The content of the step changed since: a conflict that names it, and the change stays.
		wp_set_current_user( $agent );
		$third = $content( $de, 'Preise für kleine Teams', 'names-de-2' );
		wp_update_post(
			array(
				'ID'           => $de,
				'post_content' => '<!-- wp:paragraph --><p>Preise</p><!-- /wp:paragraph -->',
			)
		);
		wp_set_current_user( $admin );
		$applied = Packages::apply( $third );
		remove_action( 'save_post', $sync );
		$this->assertContains( 'post_content', $applied['conflicts'][0]['fields'] ?? array() );
		$this->assertSame( array(), $applied['applied'] );
		$this->assertStringContainsString( '<p>Preise</p>', get_post_field( 'post_content', $de ) );
	}

	/**
	 * A type with keepPages resolves the pages it keeps in every language: the prefix of the language leaves the path,
	 * an entry counts in its language only, and hideKeptPages leaves out the base page of each language and the pages
	 * below it.
	 */
	public function test_kept_pages_per_language(): void {
		$GLOBALS['leitvia_test_translated'] = array( 'post', 'page', 'lv_guide' );
		update_option(
			Model::OPTION,
			array(
				'version'   => 1,
				'postTypes' => array(
					'lv_guide' => array(
						'label'         => 'Guides',
						'singularLabel' => 'Guide',
						'public'        => true,
						'hierarchical'  => true,
						'hasArchive'    => true,
						'slug'          => 'guide',
						'keepPages'     => true,
						'hideKeptPages' => true,
					),
				),
			)
		);
		Model::forget();
		Registrar::register();
		$page    = function ( string $name, string $lang, int $under = 0 ): int {
			$id = self::factory()->post->create(
				array(
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_name'   => $name,
					'post_parent' => $under,
					'post_title'  => 'Install the agent',
				)
			);
			pll_set_post_language( $id, $lang );
			return $id;
		};
		$root    = $page( 'guide', 'en' );
		$install = $page( 'install', 'en', $root );
		$page( 'linux', 'en', $install );
		$root_de  = $page( 'anleitung', 'de' );
		$child_de = $page( 'installieren', 'de', $root_de );
		pll_save_post_translations(
			array(
				'en' => $root,
				'de' => $root_de,
			)
		);

		$GLOBALS['wp']->request = 'de/guide/install/linux';
		$this->assertSame(
			array(
				'pagename' => 'guide/install/linux',
				'lang'     => 'de',
			),
			Registrar::hand_over(
				array(
					'attachment' => 'linux',
					'lang'       => 'de',
				)
			),
			'a page below an entry keeps its address in the second language'
		);
		$GLOBALS['wp']->request = '';

		$entry  = self::factory()->post->create(
			array(
				'post_type'   => 'lv_guide',
				'post_status' => 'publish',
				'post_name'   => 'install',
			)
		);
		$single = array(
			'lv_guide'  => 'install',
			'post_type' => 'lv_guide',
			'name'      => 'install',
		);
		pll_set_post_language( $entry, 'en' );
		$this->assertSame( $single + array( 'lang' => 'en' ), Registrar::hand_over( $single + array( 'lang' => 'en' ) ), 'the entry takes its path' );
		$this->assertSame(
			array(
				'pagename' => 'guide/install',
				'lang'     => 'de',
			),
			Registrar::hand_over( $single + array( 'lang' => 'de' ) ),
			'without an entry in German the page keeps the address'
		);
		$entry_de = self::factory()->post->create(
			array(
				'post_type'   => 'lv_guide',
				'post_status' => 'publish',
				'post_name'   => 'install-de',
			)
		);
		pll_set_post_language( $entry_de, 'de' );
		pll_save_post_translations(
			array(
				'en' => $entry,
				'de' => $entry_de,
			)
		);
		$this->assertSame( $single + array( 'lang' => 'de' ), Registrar::hand_over( $single + array( 'lang' => 'de' ) ), 'the translation of the entry takes it' );

		$this->go_to( home_url( '/?s=install+the+agent' ) );
		$found = wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );
		$this->assertSame( array(), array_intersect( array( $root, $install, $root_de, $child_de ), $found ), 'the base page of each language and the pages below it stay out' );
		unregister_post_type( 'lv_guide' );
		unset( $GLOBALS['leitvia_test_translated'] );
	}

	/**
	 * The languageLabels name a type and a taxonomy per language: the labels of the current language, the declared ones in
	 * a language without its own and in the admin; relabel() follows a language defined after init. The breadcrumbs
	 * of an entry name the page at the base of the archive in the current language, else the label of that language. A
	 * language with a label that holds markup is refused.
	 */
	public function test_labels_per_language(): void {
		$decl = array(
			'version'    => 1,
			'postTypes'  => array(
				'lv_guide' => array(
					'label'          => 'Guides',
					'singularLabel'  => 'Guide',
					'public'         => true,
					'hasArchive'     => true,
					'languageLabels' => array(
						'de' => array(
							'label'         => 'Anleitungen',
							'singularLabel' => 'Anleitung',
						),
						'fr' => array( 'label' => 'Guides FR' ),
					),
				),
			),
			'taxonomies' => array(
				'lv_level' => array(
					'label'          => 'Levels',
					'singularLabel'  => 'Level',
					'postTypes'      => array( 'lv_guide' ),
					'languageLabels' => array( 'de' => array( 'label' => 'Stufen' ) ),
				),
			),
		);
		$this->assertTrue( Model::validate( $decl ) );
		update_option( Model::OPTION, $decl );
		Model::forget();

		$GLOBALS['leitvia_studio_test_pll']['current'] = 'de';
		Registrar::register();
		$this->assertSame( 'Anleitungen', get_post_type_object( 'lv_guide' )->labels->name );
		$this->assertSame( 'Anleitung', get_post_type_object( 'lv_guide' )->labels->singular_name );
		$this->assertSame( 'Stufen', get_taxonomy( 'lv_level' )->labels->name );
		$this->assertSame( 'Level', get_taxonomy( 'lv_level' )->labels->singular_name, 'a key without its own label keeps the declared one' );

		$GLOBALS['leitvia_studio_test_pll']['current'] = 'fr';
		Languages::relabel();
		$this->assertSame( 'Guides FR', get_post_type_object( 'lv_guide' )->labels->name );
		$this->assertSame( 'Guide', get_post_type_object( 'lv_guide' )->labels->singular_name );

		$GLOBALS['leitvia_studio_test_pll']['current'] = 'en';
		Registrar::register();
		$this->assertSame( 'Guides', get_post_type_object( 'lv_guide' )->labels->name );

		$GLOBALS['leitvia_studio_test_pll']['current'] = 'de';
		set_current_screen( 'edit.php' );
		Registrar::register();
		$this->assertSame( 'Guides', get_post_type_object( 'lv_guide' )->labels->name, 'the admin keeps the declared labels' );
		set_current_screen( 'front' );

		// Breadcrumbs: the page at the base of the archive in the current language, else the label of that language.
		$this->set_permalink_structure( '/%postname%/' );
		$GLOBALS['leitvia_studio_test_pll']['current'] = 'de';
		Registrar::register();
		$entry   = self::factory()->post->create(
			array(
				'post_type'   => 'lv_guide',
				'post_status' => 'publish',
				'post_name'   => 'install',
			)
		);
		$archive = (string) get_post_type_archive_link( 'lv_guide' );
		$items   = array(
			array(
				'label' => 'Guides',
				'url'   => $archive,
			),
		);
		$this->go_to( get_permalink( $entry ) );
		$this->assertSame( 'Anleitungen', Entry_View::breadcrumbs( $items )[0]['label'] );
		$base    = $this->page( 'Guide overview', 'en' );
		$base_de = $this->page( 'Anleitungen im Überblick', 'de' );
		wp_update_post(
			array(
				'ID'        => $base,
				'post_name' => 'lv_guide',
			)
		);
		pll_save_post_translations(
			array(
				'en' => $base,
				'de' => $base_de,
			)
		);
		$this->assertSame( 'Anleitungen im Überblick', Entry_View::breadcrumbs( $items )[0]['label'] );
		$GLOBALS['leitvia_studio_test_pll']['current'] = 'en';
		$this->assertSame( 'Guide overview', Entry_View::breadcrumbs( $items )[0]['label'] );

		$decl['postTypes']['lv_guide']['languageLabels']['de']['label'] = '<b>Anleitungen</b>';
		$this->assertWPError( Model::validate( $decl ) );
		unregister_taxonomy( 'lv_level' );
		unregister_post_type( 'lv_guide' );
	}

	/**
	 * The ability update-navigation makes a second menu with create and a title, renames a menu with title alone and refuses
	 * create with navigation.
	 */
	public function test_second_menu(): void {
		$this->sign_in();
		$items  = array(
			array(
				'label' => 'Pricing',
				'url'   => '/pricing/',
			),
		);
		$first  = (int) self::call( 'leitvia/update-navigation', array( 'items' => $items ) )['target']['post'];
		$second = self::call(
			'leitvia/update-navigation',
			array(
				'create' => true,
				'title'  => 'Hauptmenü',
				'items'  => $items,
			)
		);
		$this->assertIsArray( $second, is_wp_error( $second ) ? $second->get_error_message() : '' );
		$second = (int) $second['target']['post'];
		$this->assertNotSame( $first, $second );
		$this->assertSame( 'Hauptmenü', get_the_title( $second ) );
		$this->assertSame( 'Navigation', get_the_title( $first ) );

		$content = get_post_field( 'post_content', $first );
		$this->assertSame(
			'live',
			self::call(
				'leitvia/update-navigation',
				array(
					'navigation' => $first,
					'title'      => 'Main menu',
					'base_hash'  => Hashes::document( $first ),
				)
			)['mode']
		);
		$this->assertSame( 'Main menu', get_the_title( $first ) );
		$this->assertSame( $content, get_post_field( 'post_content', $first ) );
		$this->assert_invalid( 'navigation', self::call( 'leitvia/update-navigation', array( 'navigation' => $first, 'create' => true, 'items' => $items ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$this->assert_invalid( 'change', self::call( 'leitvia/update-navigation', array( 'create' => true, 'title' => 'Empty' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
	}

	/**
	 * The ability set-organization with language keeps description and people for pages in that language; without people of
	 * their own the page of a person is its translation. Other fields and unknown languages are refused.
	 */
	public function test_organization_language(): void {
		$en    = $this->page( 'Ada', 'en' );
		$de    = $this->page( 'Ada DE', 'de' );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		pll_save_post_translations(
			array(
				'en' => $en,
				'de' => $de,
			)
		);
		update_option(
			Settings::OPTION,
			array(
				'organization_description' => 'We block attacks.',
				'organization_people'      => array(
					array(
						'name' => 'Ada',
						'page' => $en,
					),
				),
			) + Settings::DEFAULTS
		);
		$this->sign_in();
		$this->assert_invalid( 'language', self::call( 'leitvia/set-organization', array( 'language' => 'fr', 'description' => 'Nous bloquons.' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$this->assert_invalid( 'language', self::call( 'leitvia/set-organization', array( 'language' => 'de', 'city' => 'München' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$result = self::call( 'leitvia/set-organization', array( 'language' => 'de', 'description' => 'Wir sperren Angriffe.' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		if ( 'package' === $result['mode'] ) {
			wp_set_current_user( $admin );
			$this->assertSame( 'applied', Packages::apply( (int) $result['package'] )['state'] );
		}
		$this->assertSame( array( 'de' => array( 'description' => 'Wir sperren Angriffe.' ) ), Organization::languages() );

		$GLOBALS['leitvia_studio_test_pll']['current'] = 'de';
		$this->assertSame( 'Wir sperren Angriffe.', Organization::details()['description'] );
		$this->assertSame( $de, Organization::people()[0]['page'] );
		$GLOBALS['leitvia_studio_test_pll']['current'] = 'en';
		$this->assertSame( 'We block attacks.', Organization::details()['description'] );
		$this->assertSame( $en, Organization::people()[0]['page'] );
		unset( $GLOBALS['leitvia_studio_test_pll']['current'] );
		$this->assertSame( 'We block attacks.', Organization::details()['description'] );
	}
}
