<?php
/**
 * Gateway setup abilities.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Abilities\Read_Audit;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Gateway\Store;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;
use LeitviaStudio\Tokens\Compiler;
use LeitviaStudio\Tokens\Dtcg;
use LeitviaStudio\Tokens\Token_Sets;

/**
 * Abilities create-token-set, activate-token-set, set-variation, define-content-type, update-site-values,
 * update-navigation and update-template-part through the pipeline, as an agent in the profiles standard and full.
 */
class Test_Gateway_Setup extends WP_UnitTestCase {

	/**
	 * Leitvia theme, the abilities handed to core.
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
	}

	/**
	 * Removes the abilities and the category.
	 */
	public function tear_down(): void {
		self::unregister();
		foreach ( array( 'leitvia-test/single-wide', 'leitvia-test/page-plain', 'leitvia-test/product-wide' ) as $pattern ) {
			if ( WP_Block_Patterns_Registry::get_instance()->is_registered( $pattern ) ) {
				unregister_block_pattern( $pattern );
			}
		}
		if ( function_exists( 'unregister_block_template' ) && WP_Block_Templates_Registry::get_instance()->is_registered( 'leitvia-test//leitvia-test-plain' ) ) {
			unregister_block_template( 'leitvia-test//leitvia-test-plain' );
		}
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
	 * Signs in a user in a profile.
	 *
	 * @param string $profile standard or full.
	 * @param string $role    Role.
	 */
	private function sign_in( string $profile, string $role = Gateway::ROLE ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		update_option( Gateway::OPTION, array( 'profile' => $profile ) + Gateway::DEFAULTS );
	}

	/**
	 * Runs an ability.
	 *
	 * @param string               $name  Ability name.
	 * @param array<string, mixed> $input Input.
	 * @return mixed
	 */
	private static function call( string $name, array $input ) {
		return wp_get_ability( $name )->execute( $input + array( 'base_hash' => '' ) );
	}

	/**
	 * Asserts a result and returns it.
	 *
	 * @param string $mode   Expected mode.
	 * @param mixed  $result Result.
	 * @return array<string, mixed>
	 */
	private function assert_mode( string $mode, $result ): array {
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_code() . ': ' . $result->get_error_message() . ' ' . wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertSame( $mode, $result['mode'] );
		return $result;
	}

	/**
	 * Asserts a rejection and returns its data.
	 *
	 * @param string $code   Code.
	 * @param mixed  $result Result.
	 * @return array<string, mixed>
	 */
	private function assert_rejected( string $code, $result ): array {
		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code(), $result->get_error_message() );
		return $result->get_error_data();
	}

	/**
	 * Token document of the theme presets.
	 *
	 * @return array<string, mixed>
	 */
	private static function document(): array {
		return Dtcg::from_settings( wp_get_global_settings(), leitvia_studio_contract() );
	}

	/**
	 * ID of the user global styles of the active theme, 0 for none.
	 */
	private static function styles_id(): int {
		return (int) ( WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() )['ID'] ?? 0 );
	}

	/**
	 * Palette color of a slug in the user global styles.
	 *
	 * @param string $slug Color slug.
	 */
	private static function user_color( string $slug ): string {
		$data = json_decode( (string) get_post_field( 'post_content', self::styles_id() ), true );
		return (string) ( array_column( (array) ( $data['settings']['color']['palette']['theme'] ?? $data['settings']['color']['palette'] ?? array() ), 'color', 'slug' )[ $slug ] ?? '' );
	}

	/**
	 * A failing contrast pair is refused with findings and fixes; standard proposes the set in a package, full
	 * creates it, private and with the document.
	 */
	public function test_create_token_set(): void {
		$this->sign_in( 'full' );
		$bad                                  = self::document();
		$bad['color']['ink']['$value']['hex'] = '#ffffff';
		$data                                 = $this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/create-token-set',
				array(
					'title'    => 'Bad',
					'document' => $bad,
				)
			)
		);
		$contrast                             = wp_list_filter( $data['findings'], array( 'code' => 'contrast' ) );
		$this->assertNotEmpty( $contrast );
		$this->assertStringContainsString( ':1', (string) current( $contrast )['fix'] );
		$this->assertSame( 0, (int) wp_count_posts( Token_Sets::POST_TYPE )->private );

		$result = $this->assert_mode(
			'live',
			self::call(
				'leitvia/create-token-set',
				array(
					'title'    => 'Brand',
					'document' => self::document(),
				)
			)
		);
		$set    = get_post( $result['target']['post'] );
		$this->assertSame( 'private', $set->post_status );
		$this->assertSame( 'Brand', $set->post_title );
		$this->assertSame( self::document(), json_decode( (string) get_post_meta( $set->ID, Token_Sets::META, true ), true ) );

		// The same set again (a recipe run twice) targets the existing one and writes nothing.
		$again = $this->assert_mode(
			'unchanged',
			self::call(
				'leitvia/create-token-set',
				array(
					'title'     => 'Brand',
					'document'  => self::document(),
					'base_hash' => Hashes::document( $set->ID ),
				)
			)
		);
		$this->assertSame( $set->ID, $again['target']['post'] );
		$this->assertSame( 0, $again['snapshot'] );
		$this->assertSame( 1, (int) wp_count_posts( Token_Sets::POST_TYPE )->private );

		$this->sign_in( 'standard' );
		$result = $this->assert_mode(
			'package',
			self::call(
				'leitvia/create-token-set',
				array(
					'title'    => 'Proposal',
					'document' => self::document(),
				)
			)
		);
		$this->assertSame( 'suggest', $result['level'] );
		$this->assertSame( 1, (int) wp_count_posts( Token_Sets::POST_TYPE )->private );
	}

	/**
	 * Activation goes through the compiler with a snapshot of the global styles and needs their hash. An agent creates
	 * the set but only proposes its activation, also in the profile full; a person activates it.
	 */
	public function test_activate_token_set(): void {
		$this->sign_in( 'full' );
		$doc                                     = self::document();
		$doc['color']['accent']['$value']['hex'] = '#0b4f9c';
		$set                                     = self::call(
			'leitvia/create-token-set',
			array(
				'title'    => 'Blue',
				'document' => $doc,
			)
		)['target']['post'];
		$this->assertSame( 'suggest', $this->assert_mode( 'package', self::call( 'leitvia/activate-token-set', array( 'set' => $set ) ) )['level'] );
		$this->assertSame( 0, self::styles_id() );

		// No global styles yet: the operation creates them.
		$this->sign_in( 'full', 'administrator' );
		$this->assert_mode( 'live', self::call( 'leitvia/activate-token-set', array( 'set' => $set ) ) );
		$this->assertSame( $set, (int) get_option( Compiler::ACTIVE_OPTION ) );
		$styles = self::styles_id();
		$this->assertGreaterThan( 0, $styles );
		$this->assertSame( '#0b4f9c', self::user_color( 'accent' ) );

		$data = $this->assert_rejected( 'leitvia_stale_hash', self::call( 'leitvia/activate-token-set', array( 'set' => $set ) ) );
		$this->assertSame( Hashes::document( $styles ), $data['current_hash'] );
		// With the current hash the same set again leaves the global styles as they are: nothing written, no snapshot.
		$before = get_post_field( 'post_content', $styles );
		$result = $this->assert_mode(
			'unchanged',
			self::call(
				'leitvia/activate-token-set',
				array(
					'set'       => $set,
					'base_hash' => $data['current_hash'],
				)
			)
		);
		$this->assertSame( 0, $result['snapshot'] );
		$this->assertSame( $before, get_post_field( 'post_content', $styles ) );

		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/activate-token-set', array( 'set' => self::factory()->post->create() ) ) );

		$doc['color']['accent']['$value']['hex'] = '#b00020';
		$red                                     = self::call(
			'leitvia/create-token-set',
			array(
				'title'    => 'Red',
				'document' => $doc,
			)
		)['target']['post'];
		$this->sign_in( 'standard' );
		$result = $this->assert_mode(
			'package',
			self::call(
				'leitvia/activate-token-set',
				array(
					'set'       => $red,
					'base_hash' => Hashes::document( $styles ),
				)
			)
		);

		// The inbox names the set and the colors that change, not only the JSON of the global styles.
		$summary = Packages::detail( (int) $result['package'] )['items'][0]['styles'];
		$this->assertSame( 'Red', $summary['token_set'] );
		$accent = wp_list_filter( $summary['colors'], array( 'slug' => 'accent' ) );
		$this->assertCount( 1, $accent );
		$this->assertSame( '#0b4f9c', strtolower( reset( $accent )['before'] ) );
		$this->assertSame( '#b00020', strtolower( reset( $accent )['after'] ) );

		// A person activates the other set live; the snapshot keeps the global styles before.
		$this->sign_in( 'full', 'administrator' );
		$result = $this->assert_mode(
			'live',
			self::call(
				'leitvia/activate-token-set',
				array(
					'set'       => $red,
					'base_hash' => Hashes::document( $styles ),
				)
			)
		);
		$this->assertSame( $before, Store::get_snapshot( $result['snapshot'] )['state']['post_content'] );
		$this->assertSame( '#b00020', self::user_color( 'accent' ) );
	}

	/**
	 * A family that is neither bundled nor in the Font Library gives the warning font_not_bundled when the set is
	 * created and when it is activated, live, in a package and as a suggestion alike; the warning holds nothing back.
	 * A bundled family gives none.
	 */
	public function test_font_not_bundled_is_reported(): void {
		$warnings = static fn( array $result ): array => array_values( wp_list_filter( $result['findings'], array( 'code' => 'font_not_bundled' ) ) );
		$create   = static fn( string $title, array $doc ) => self::call(
			'leitvia/create-token-set',
			array(
				'title'    => $title,
				'document' => $doc,
			)
		);
		$doc      = self::document();
		$slug     = (string) array_key_first( array_filter( $doc['fontFamily'], 'is_array' ) );

		$this->sign_in( 'full', 'administrator' );
		$this->assertSame( array(), $warnings( $this->assert_mode( 'live', $create( 'Bundled', $doc ) ) ) );

		$doc['fontFamily'][ $slug ]['$value'] = array( 'Fraunces', 'serif' );
		$this->sign_in( 'standard' );
		$proposed = $this->assert_mode( 'package', $create( 'Proposed', $doc ) );
		$this->assertSame( 'suggest', $proposed['level'] );
		$this->assertCount( 1, $warnings( $proposed ) );

		$this->sign_in( 'full' );
		$created = $this->assert_mode( 'live', $create( 'Not bundled', $doc ) );
		$this->assertSame( array( 'slug' => $slug ), $warnings( $created )[0]['data'] ?? null );
		$set = (int) $created['target']['post'];
		$this->assertCount( 1, $warnings( $this->assert_mode( 'package', self::call( 'leitvia/activate-token-set', array( 'set' => $set ) ) ) ) );

		$this->sign_in( 'full', 'administrator' );
		$activated = $this->assert_mode( 'live', self::call( 'leitvia/activate-token-set', array( 'set' => $set ) ) );
		$this->assertCount( 1, $warnings( $activated ) );
		$this->assertSame( $set, (int) get_option( Compiler::ACTIVE_OPTION ) );
	}

	/**
	 * A group this version does not read gives the warning leitvia_studio_dtcg_unknown_group with the group and the
	 * Studio version when the set is created and when it is activated; the warning holds nothing back.
	 */
	public function test_unknown_group_is_reported(): void {
		$warnings         = static fn( array $result ): array => array_values( wp_list_filter( $result['findings'], array( 'code' => 'leitvia_studio_dtcg_unknown_group' ) ) );
		$doc              = self::document();
		$doc['maxWidths'] = array(
			'page' => array(
				'$type'  => 'dimension',
				'$value' => '80rem',
			),
		);

		$this->sign_in( 'full', 'administrator' );
		$created = $this->assert_mode(
			'live',
			self::call(
				'leitvia/create-token-set',
				array(
					'title'    => 'Later role',
					'document' => $doc,
				)
			)
		);
		$this->assertSame(
			array(
				'group'   => 'maxWidths',
				'version' => LEITVIA_STUDIO_VERSION,
			),
			$warnings( $created )[0]['data'] ?? null
		);
		$set       = (int) $created['target']['post'];
		$activated = $this->assert_mode( 'live', self::call( 'leitvia/activate-token-set', array( 'set' => $set ) ) );
		$this->assertCount( 1, $warnings( $activated ) );
		$this->assertSame( $set, (int) get_option( Compiler::ACTIVE_OPTION ) );
	}

	/**
	 * A variation over an active token set replaces its presets; notice names the set with its saved title, its ID and
	 * the way back; a full variation names colors and fonts, a colors variation colors, a typography variation fonts, and activating the set again ends the drift. Without
	 * an active set the notice says nothing about one.
	 */
	public function test_set_variation_names_replaced_token_set(): void {
		$this->sign_in( 'full', 'administrator' );
		$plain = $this->assert_mode( 'live', self::call( 'leitvia/set-variation', array( 'variation' => 'corporate-light' ) ) );
		$this->assertStringNotContainsString( 'token set', $plain['notice'] ?? '' );

		$set = (int) self::call(
			'leitvia/create-token-set',
			array(
				'title'    => 'Brand',
				'document' => self::document(),
			)
		)['target']['post'];
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/activate-token-set',
				array(
					'set'       => $set,
					'base_hash' => Hashes::document( self::styles_id() ),
				)
			)
		);
		$this->assertFalse( Compiler::drift() );

		$kinds = array(
			'corporate-dark' => 'presets of the active token set Brand (ID ' . $set . '), so colors and fonts no longer',
			'clay'           => 'colors of the active token set Brand (ID ' . $set . '), so colors no longer',
			'swiss'          => 'fonts of the active token set Brand (ID ' . $set . '), so fonts no longer',
		);
		foreach ( $kinds as $slug => $says ) {
			$result = $this->assert_mode(
				'live',
				self::call(
					'leitvia/set-variation',
					array(
						'variation' => $slug,
						'base_hash' => Hashes::document( self::styles_id() ),
					)
				)
			);
			$this->assertStringContainsString( $says, $result['notice'] ?? '', $slug );
			$this->assertStringContainsString( 'leitvia/activate-token-set (set ' . $set . ')', $result['notice'] ?? '', $slug );
			WP_Theme_JSON_Resolver::clean_cached_data();
			$this->assertTrue( Compiler::drift(), $slug );

			$this->assert_mode(
				'live',
				self::call(
					'leitvia/activate-token-set',
					array(
						'set'       => $set,
						'base_hash' => Hashes::document( self::styles_id() ),
					)
				)
			);
			WP_Theme_JSON_Resolver::clean_cached_data();
			$this->assertFalse( Compiler::drift(), $slug . ' activated again' );
		}
	}

	/**
	 * An accent color on top of a variation lands in the palette with its text color; an unreadable one is refused.
	 */
	public function test_set_variation_with_accent_writes_palette(): void {
		$this->sign_in( 'full', 'administrator' );
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/set-variation',
				array(
					'variation' => 'corporate-light',
					'colors'    => 'clay',
					'accent'    => '#2f6b55',
				)
			)
		);
		$this->assertSame( '#2f6b55', self::user_color( 'accent' ) );
		$this->assertSame( '#ffffff', self::user_color( 'on-accent' ) );
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/set-variation',
				array(
					'variation' => 'corporate-light',
					'accent'    => '#777777',
					'base_hash' => Hashes::document( self::styles_id() ),
				)
			)
		);
		$this->assertSame( '#2f6b55', self::user_color( 'accent' ) );
	}

	/**
	 * Fonts of leitvia/list-fonts for headings and text lie over the variation as the presets heading and body; an
	 * unknown font is refused with its field.
	 */
	public function test_set_variation_with_fonts(): void {
		$this->sign_in( 'full', 'administrator' );
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/set-variation',
				array(
					'variation'   => 'corporate-light',
					'heading'     => 'newsreader',
					'body'        => 'inter-tight',
					'accent_font' => 'ibm-plex-mono',
				)
			)
		);
		WP_Theme_JSON_Resolver::clean_cached_data();
		$this->assertSame(
			array(
				'heading' => 'newsreader',
				'body'    => 'inter-tight',
				'accent'  => 'ibm-plex-mono',
			),
			\LeitviaStudio\Tokens\Fonts::current()
		);
		$data = $this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/set-variation',
				array(
					'variation' => 'corporate-light',
					'heading'   => 'comic-sans',
					'base_hash' => Hashes::document( self::styles_id() ),
				)
			)
		);
		$this->assertSame( 'heading', $data['reason'] ?? '' );
	}

	/**
	 * A full variation replaces the global styles, a colors variation only its colors; the snapshot keeps the state
	 * before; unknown variations are refused. An agent proposes a variation in the profile full as well.
	 */
	public function test_set_variation(): void {
		$this->sign_in( 'full' );
		$this->assert_mode( 'package', self::call( 'leitvia/set-variation', array( 'variation' => 'corporate-light' ) ) );
		$this->assertSame( 0, self::styles_id() );
		$this->sign_in( 'full', 'administrator' );
		$this->assert_mode( 'live', self::call( 'leitvia/set-variation', array( 'variation' => 'corporate-light' ) ) );
		$styles = self::styles_id();
		$this->assertSame( array( get_stylesheet() ), wp_get_object_terms( $styles, 'wp_theme', array( 'fields' => 'names' ) ) );
		$this->assertSame( '#0f1f3a', self::user_color( 'ink' ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
		$this->assertSame( '#0f1f3a', array_column( wp_get_global_settings( array( 'color', 'palette', 'theme' ) ), 'color', 'slug' )['ink'] ?? '' );

		$typography = json_decode( (string) get_post_field( 'post_content', $styles ), true )['settings']['typography'] ?? null;
		$before     = get_post_field( 'post_content', $styles );
		$result     = $this->assert_mode(
			'live',
			self::call(
				'leitvia/set-variation',
				array(
					'variation' => 'clay',
					'base_hash' => Hashes::document( $styles ),
				)
			)
		);
		$this->assertSame( $before, Store::get_snapshot( $result['snapshot'] )['state']['post_content'] );
		$after = json_decode( (string) get_post_field( 'post_content', $styles ), true );
		$this->assertSame( $typography, $after['settings']['typography'] ?? null, 'colors only' );
		$this->assertNotSame( '#0f1f3a', self::user_color( 'ink' ) );

		$this->assert_rejected( 'leitvia_stale_hash', self::call( 'leitvia/set-variation', array( 'variation' => 'clay' ) ) );
		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/set-variation', array( 'variation' => 'neon' ) ) );

		$this->sign_in( 'standard' );
		$this->assert_mode(
			'package',
			self::call(
				'leitvia/set-variation',
				array(
					'variation' => 'corporate-dark',
					'base_hash' => Hashes::document( $styles ),
				)
			)
		);
	}

	/**
	 * Agents never set showInAbilities; invalid declarations are refused by the dry run; entries are added to the
	 * stored ones, a replaced entry keeps the flag a person set. An agent proposes, an administrator in full writes.
	 */
	public function test_define_content_type(): void {
		$events = json_decode( (string) file_get_contents( __DIR__ . '/../fixtures/model/events.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		$this->sign_in( 'full' );
		$data = $this->assert_rejected( 'leitvia_forbidden_field', self::call( 'leitvia/define-content-type', array( 'declaration' => $events ) ) );
		$this->assertSame( 'show_in_abilities', $data['reason'] );

		$book = array(
			'version'   => 1,
			'postTypes' => array(
				'book' => array(
					'label'         => 'Books',
					'singularLabel' => 'Book',
				),
			),
		);
		$hash = static fn(): string => Hashes::of( (string) wp_json_encode( get_option( Model::OPTION ) ) );
		$data = $this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/define-content-type',
				array(
					'declaration' => array( 'postTypes' => array( 'book' => array( 'label' => 'Books' ) ) ),
					'base_hash'   => $hash(),
				)
			)
		);
		$this->assertSame( 'leitvia/content-model', $data['findings'][0]['check'] );
		$this->assertSame( array(), Model::stored() );

		$this->sign_in( 'standard' );
		$this->assert_mode(
			'package',
			self::call(
				'leitvia/define-content-type',
				array(
					'declaration' => $book,
					'base_hash'   => $hash(),
				)
			)
		);
		$this->assertSame( array(), Model::stored() );

		update_option(
			Model::OPTION,
			array(
				'version'   => 1,
				'postTypes' => array(
					'book' => array(
						'label'           => 'Old books',
						'singularLabel'   => 'Old book',
						'showInAbilities' => true,
					),
				),
			)
		);
		$this->sign_in( 'full', 'administrator' );
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/define-content-type',
				array(
					'declaration' => $book + array(
						'taxonomies' => array(
							'genre' => array(
								'label'         => 'Genres',
								'singularLabel' => 'Genre',
								'postTypes'     => array( 'book' ),
							),
						),
					),
					'base_hash'   => $hash(),
				)
			)
		);
		$stored = Model::stored();
		$this->assertSame( 'Books', $stored['postTypes']['book']['label'] );
		$this->assertTrue( $stored['postTypes']['book']['showInAbilities'] );
		$this->assertSame( 'Genres', $stored['taxonomies']['genre']['label'] );
		$this->assertEquals( 1, get_option( Model::FLUSH_OPTION ) );
	}

	/**
	 * The declaration of get-content-model goes back to define-content-type whole: the showInAbilities a person set
	 * and the entries declared in code pass unchanged; a changed showInAbilities or code entry is refused.
	 */
	public function test_define_content_type_round_trip(): void {
		$code = static fn( array $decl ): array => $decl + array(
			'taxonomies' => array(
				'lv_topic' => array(
					'label'         => 'Topics',
					'singularLabel' => 'Topic',
					'postTypes'     => array( 'post' ),
				),
			),
		);
		add_filter( 'leitvia_studio_content_model', $code );
		update_option(
			Model::OPTION,
			array(
				'version'   => 1,
				'postTypes' => array(
					'book' => array(
						'label'           => 'Books',
						'singularLabel'   => 'Book',
						'showInAbilities' => true,
					),
				),
			)
		);
		Model::forget();
		$this->sign_in( 'full', 'administrator' );
		$read = static fn(): array => wp_get_ability( 'leitvia/get-content-model' )->execute();
		$decl = $read()['declaration'];
		$this->assertArrayHasKey( 'lv_topic', $decl['taxonomies'] );
		$decl['postTypes']['book']['label'] = 'Novels';

		$decl['postTypes']['shelf'] = array(
			'label'           => 'Shelves',
			'singularLabel'   => 'Shelf',
			'showInAbilities' => false,
		);
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/define-content-type',
				array(
					'declaration' => $decl,
					'base_hash'   => $read()['hash'],
				)
			)
		);
		$stored = Model::stored();
		$this->assertSame( 'Novels', $stored['postTypes']['book']['label'] );
		$this->assertTrue( $stored['postTypes']['book']['showInAbilities'] );
		$this->assertArrayNotHasKey( 'taxonomies', $stored, 'the entry from code stays in code' );

		$decl['postTypes']['book']['showInAbilities'] = false;
		$this->assertSame( 'show_in_abilities', $this->assert_rejected( 'leitvia_forbidden_field', self::call( 'leitvia/define-content-type', array( 'declaration' => $decl ) ) )['reason'] );
		$decl['postTypes']['book']['showInAbilities']  = true;
		$decl['postTypes']['shelf']['showInAbilities'] = true;
		$this->assert_rejected( 'leitvia_forbidden_field', self::call( 'leitvia/define-content-type', array( 'declaration' => $decl ) ) );
		$decl['postTypes']['shelf']['showInAbilities'] = false;
		$decl['taxonomies']['lv_topic']['label']       = 'Subjects';
		$this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/define-content-type',
				array(
					'declaration' => $decl,
					'base_hash'   => $read()['hash'],
				)
			)
		);
		remove_filter( 'leitvia_studio_content_model', $code );
		unregister_post_type( 'book' );
		unregister_post_type( 'shelf' );
		unregister_taxonomy( 'lv_topic' );
	}

	/**
	 * A live define-content-type registers the new post type, taxonomy and setting in the same request, so the next
	 * step of a recipe or building block can write entries; the rewrite rules still flush on the next init.
	 */
	public function test_define_content_type_registers_in_the_same_request(): void {
		$this->sign_in( 'full', 'administrator' );
		$this->assertFalse( post_type_exists( 'lv_movie' ) );
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/define-content-type',
				array(
					'declaration' => array(
						'version'    => 1,
						'postTypes'  => array(
							'lv_movie' => array(
								'label'         => 'Movies',
								'singularLabel' => 'Movie',
								'fields'        => array(
									'movie_year' => array(
										'type'  => 'integer',
										'label' => 'Year',
									),
								),
							),
						),
						'taxonomies' => array(
							'lv_genre' => array(
								'label'         => 'Genres',
								'singularLabel' => 'Genre',
								'postTypes'     => array( 'lv_movie' ),
							),
						),
						'settings'   => array(
							'cinema_name' => array(
								'type'  => 'text',
								'label' => 'Cinema',
							),
						),
					),
					'base_hash'   => Hashes::of( (string) wp_json_encode( get_option( Model::OPTION ) ) ),
				)
			)
		);
		$this->assertTrue( post_type_exists( 'lv_movie' ) );
		$this->assertTrue( taxonomy_exists( 'lv_genre' ) );
		$this->assertTrue( is_object_in_taxonomy( 'lv_movie', 'lv_genre' ) );
		$this->assertTrue( registered_meta_key_exists( 'post', 'movie_year', 'lv_movie' ) );
		$this->assertArrayHasKey( Registrar::SETTING_PREFIX . 'cinema_name', get_registered_settings() );
		$this->assertEquals( 1, get_option( Model::FLUSH_OPTION ) );
		unregister_post_type( 'lv_movie' );
		unregister_taxonomy( 'lv_genre' );
		unregister_setting( Registrar::SETTINGS_GROUP, Registrar::SETTING_PREFIX . 'cinema_name' );
	}

	/**
	 * A public content type may not take the address of a published page, whose subpages would lead to a 404, nor
	 * that of another public type; a free address passes, and defining the type again with its own address as well.
	 */
	public function test_define_content_type_refuses_a_taken_address(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$this->sign_in( 'full', 'administrator' );
		$page = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Services',
				'post_name'   => 'services',
			)
		);
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_parent' => $page,
				'post_name'   => 'roofs',
			)
		);
		$define = static fn( string $slug, string $label = 'Services' ): array => array(
			'declaration' => array(
				'version'   => 1,
				'postTypes' => array(
					'lv_service' => array(
						'label'         => $label,
						'singularLabel' => 'Service',
						'public'        => true,
						'slug'          => $slug,
					),
				),
			),
			'base_hash'   => Hashes::of( (string) wp_json_encode( get_option( Model::OPTION ) ) ),
		);
		$data   = $this->assert_rejected( 'leitvia_check_failed', self::call( 'leitvia/define-content-type', $define( 'services' ) ) );
		$this->assertSame( '/postTypes/lv_service/slug', $data['findings'][0]['block'] );
		$this->assertStringContainsString( 'ID ' . $page, $data['findings'][0]['message'] );
		$data = $this->assert_rejected( 'leitvia_check_failed', self::call( 'leitvia/define-content-type', $define( 'category' ) ) );
		$this->assertStringContainsString( 'category', $data['findings'][0]['message'] );
		$this->assertSame( array(), Model::stored() );

		$this->assert_mode( 'live', self::call( 'leitvia/define-content-type', $define( 'our-services' ) ) );
		$this->assertIsArray( self::call( 'leitvia/define-content-type', $define( 'our-services', 'Our services' ) ) );
		unregister_post_type( 'lv_service' );
	}

	/**
	 * With migration a type takes the base of a published page all the same and gets keepPages: each address stays
	 * with its published page until a published entry has the path, and the archive follows once the base page is no
	 * longer published. Drafts of the type take nothing.
	 */
	public function test_define_content_type_migration_keeps_pages(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$this->sign_in( 'full', 'administrator' );
		$root  = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_name'   => 'manual',
			)
		);
		$child = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_parent' => $root,
				'post_name'   => 'install',
			)
		);
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/define-content-type',
				array(
					'declaration' => array(
						'version'   => 1,
						'postTypes' => array(
							'lv_manual' => array(
								'label'         => 'Manual',
								'singularLabel' => 'Manual page',
								'public'        => true,
								'hierarchical'  => true,
								'hasArchive'    => true,
								'slug'          => 'manual',
							),
						),
					),
					'migration'   => true,
					'base_hash'   => Hashes::of( (string) wp_json_encode( get_option( Model::OPTION ) ) ),
				)
			)
		);
		$this->assertTrue( Model::stored()['postTypes']['lv_manual']['keepPages'] );

		$single  = array(
			'lv_manual' => 'install',
			'post_type' => 'lv_manual',
			'name'      => 'install',
			'page'      => '',
		);
		$archive = array( 'post_type' => 'lv_manual' );
		$this->assertSame( array( 'pagename' => 'manual/install' ) + array( 'page' => '' ), Registrar::hand_over( $single ), 'the page keeps its address' );
		$this->assertSame( array( 'pagename' => 'manual' ), Registrar::hand_over( $archive ), 'the base page keeps the archive' );
		$this->assertSame( $single + array( 'feed' => 'rss2' ), Registrar::hand_over( $single + array( 'feed' => 'rss2' ) ), 'feeds stay with the type' );
		$this->assertSame( $archive + array( 's' => 'install' ), Registrar::hand_over( $archive + array( 's' => 'install' ) ), 'a search in the type stays a search' );

		$entry = self::factory()->post->create(
			array(
				'post_type'   => 'lv_manual',
				'post_status' => 'draft',
				'post_name'   => 'install',
			)
		);
		$this->assertSame( 'manual/install', Registrar::hand_over( $single )['pagename'], 'a draft entry takes nothing' );
		wp_publish_post( $entry );
		$this->assertSame( $single, Registrar::hand_over( $single ), 'a published entry takes its path' );
		// A subpage of the old page below the path of the entry matches the attachment rule of the type.
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_parent' => $child,
				'post_name'   => 'linux',
			)
		);
		$GLOBALS['wp']->request = 'manual/install/linux';
		$this->assertSame( array( 'pagename' => 'manual/install/linux' ), Registrar::hand_over( array( 'attachment' => 'linux' ) ), 'a page below an entry keeps its address' );
		$GLOBALS['wp']->request = 'manual/install/none';
		$this->assertSame( array( 'attachment' => 'none' ), Registrar::hand_over( array( 'attachment' => 'none' ) ), 'no page, nothing changes' );
		$GLOBALS['wp']->request = '';

		// hideKeptPages leaves the kept pages out of the site search, their addresses stay.
		$found = function (): array {
			$this->go_to( home_url( '/?s=title' ) );
			return wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );
		};
		$this->assertContains( $child, $found(), 'without hideKeptPages the search finds the old page' );
		update_option( Model::OPTION, array_replace_recursive( Model::stored(), array( 'postTypes' => array( 'lv_manual' => array( 'hideKeptPages' => true ) ) ) ) );
		Model::forget();
		$this->assertSame( array(), array_intersect( array( $root, $child ), $found() ), 'the search leaves the kept pages out' );

		wp_update_post(
			array(
				'ID'          => $root,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( $archive, Registrar::hand_over( $archive ), 'the archive follows once the base page is a draft' );
		$this->assertSame( 'publish', get_post_status( $child ) );
		unregister_post_type( 'lv_manual' );
	}

	/**
	 * An entry that is defined again keeps what a person added: fields and repeater fields not in the input stay, the
	 * input updates its own fields, supports and the post types of a taxonomy are joined, relations are replaced.
	 */
	public function test_define_content_type_merges_fields(): void {
		$text = static fn( string $label ): array => array(
			'type'  => 'text',
			'label' => $label,
		);
		update_option(
			Model::OPTION,
			array(
				'version'    => 1,
				'postTypes'  => array(
					'lv_book'     => array(
						'label'         => 'Books',
						'singularLabel' => 'Book',
						'description'   => 'Our own description.',
						'supports'      => array( 'title', 'thumbnail' ),
						'fields'        => array(
							'isbn'       => $text( 'ISBN' ),
							'shelf_note' => $text( 'Shelf note' ),
						),
						'repeaters'     => array(
							'chapters' => array(
								'postType'      => 'lv_chapter',
								'label'         => 'Chapters',
								'singularLabel' => 'Chapter',
								'fields'        => array( 'chapter_pages' => $text( 'Pages' ) ),
							),
						),
					),
					'lv_magazine' => array(
						'label'         => 'Magazines',
						'singularLabel' => 'Magazine',
					),
				),
				'taxonomies' => array(
					'lv_shelf' => array(
						'label'         => 'Shelves',
						'singularLabel' => 'Shelf',
						'postTypes'     => array( 'lv_magazine' ),
					),
				),
				'relations'  => array(
					'book_magazines' => array(
						'label'    => 'Magazines',
						'from'     => 'lv_book',
						'to'       => 'lv_magazine',
						'multiple' => true,
					),
				),
			)
		);
		Model::forget();
		$this->sign_in( 'full', 'administrator' );
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/define-content-type',
				array(
					'declaration' => array(
						'version'    => 1,
						'postTypes'  => array(
							'lv_book' => array(
								'label'         => 'Books',
								'singularLabel' => 'Book',
								'supports'      => array( 'title', 'excerpt' ),
								'fields'        => array(
									'isbn'     => $text( 'ISBN-13' ),
									'subtitle' => $text( 'Subtitle' ),
								),
								'repeaters'     => array(
									'chapters' => array(
										'postType'      => 'lv_chapter',
										'label'         => 'Chapters',
										'singularLabel' => 'Chapter',
										'fields'        => array( 'chapter_title' => $text( 'Title' ) ),
									),
								),
							),
						),
						'taxonomies' => array(
							'lv_shelf' => array(
								'label'         => 'Shelves',
								'singularLabel' => 'Shelf',
								'postTypes'     => array( 'lv_book' ),
							),
						),
						'relations'  => array(
							'book_magazines' => array(
								'label' => 'Magazine',
								'from'  => 'lv_book',
								'to'    => 'lv_magazine',
							),
						),
					),
					'base_hash'   => Hashes::of( (string) wp_json_encode( get_option( Model::OPTION ) ) ),
				)
			)
		);
		$book = Model::stored()['postTypes']['lv_book'];
		$this->assertSame( array( 'isbn', 'shelf_note', 'subtitle' ), array_keys( $book['fields'] ) );
		$this->assertSame( 'ISBN-13', $book['fields']['isbn']['label'] );
		$this->assertSame( 'Our own description.', $book['description'] );
		$this->assertSame( array( 'title', 'thumbnail', 'excerpt' ), $book['supports'] );
		$this->assertSame( array( 'chapter_pages', 'chapter_title' ), array_keys( $book['repeaters']['chapters']['fields'] ) );
		$this->assertSame( array( 'lv_magazine', 'lv_book' ), Model::stored()['taxonomies']['lv_shelf']['postTypes'] );
		$this->assertArrayNotHasKey( 'multiple', Model::stored()['relations']['book_magazines'], 'a relation is replaced whole' );
		$this->assertArrayHasKey( 'lv_magazine', Model::stored()['postTypes'] );
		foreach ( array( 'lv_book', 'lv_chapter', 'lv_magazine' ) as $type ) {
			unregister_post_type( $type );
		}
		unregister_taxonomy( 'lv_shelf' );
	}

	/**
	 * Items become navigation links in the menu published last, or in a new one; foreign http targets, vague texts and
	 * other blocks are refused; a change needs the hash.
	 */
	public function test_update_navigation(): void {
		$this->sign_in( 'full' );
		$items  = array(
			array(
				'label' => 'About us',
				'url'   => home_url( '/about/' ),
			),
			array(
				'label' => 'Services',
				'url'   => '/services/',
				'items' => array(
					array(
						'label' => 'Consulting',
						'url'   => 'https://example.com/consulting',
					),
				),
			),
		);
		$result = $this->assert_mode( 'live', self::call( 'leitvia/update-navigation', array( 'items' => $items ) ) );
		$menu   = get_post( $result['target']['post'] );
		$this->assertSame( 'wp_navigation', $menu->post_type );
		$this->assertSame( 'publish', $menu->post_status );
		$names = array_filter( array_column( parse_blocks( $menu->post_content ), 'blockName' ) );
		$this->assertSame( array( 'core/navigation-link', 'core/navigation-submenu' ), array_values( $names ) );
		$this->assertStringContainsString( 'Consulting', $menu->post_content );

		$bad  = array(
			array(
				'label' => 'Click here',
				'url'   => 'http://foreign.example/',
			),
		);
		$data = $this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/update-navigation',
				array(
					'items'     => $bad,
					'base_hash' => Hashes::document( $menu->ID ),
				)
			)
		);
		$this->assertSame( array( 'leitvia/navigation', 'leitvia/link-text' ), array_column( $data['findings'], 'check' ) );
		$data = $this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/update-navigation',
				array(
					'content'   => '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->',
					'base_hash' => Hashes::document( $menu->ID ),
				)
			)
		);
		$this->assertSame( 'p:0', $data['findings'][0]['block'] );
		$this->assert_rejected( 'leitvia_stale_hash', self::call( 'leitvia/update-navigation', array( 'items' => $items ) ) );

		$this->assert_mode(
			'live',
			self::call(
				'leitvia/update-navigation',
				array(
					'navigation' => $menu->ID,
					'content'    => '<!-- wp:page-list /-->',
					'base_hash'  => Hashes::document( $menu->ID ),
				)
			)
		);
		$this->assertSame( array( 'core/page-list' ), array_column( parse_blocks( get_post_field( 'post_content', $menu->ID ) ), 'blockName' ) );

		$this->sign_in( 'standard' );
		$this->assert_mode(
			'package',
			self::call(
				'leitvia/update-navigation',
				array(
					'items'     => $items,
					'base_hash' => Hashes::document( $menu->ID ),
				)
			)
		);
	}

	/**
	 * A new part written twice into the same open package: the second write takes the place of the first, so applying
	 * creates one part with its slug and no <part>-2.
	 */
	public function test_new_part_twice_in_one_package(): void {
		$this->sign_in( 'full' );
		$call   = static fn( array $change ): array|\WP_Error => self::call( 'leitvia/update-template-part', array( 'part' => 'mega-menu-offers', 'package' => 'panel' ) + $change ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$first  = $this->assert_mode( 'package', $call( array( 'pattern' => 'leitvia-studio/mega-menu-columns-card' ) ) );
		$second = $this->assert_mode( 'package', $call( array( 'content' => '<!-- wp:paragraph --><p>Offers of the month</p><!-- /wp:paragraph -->' ) ) );
		$this->assertSame( $first['package'], $second['package'] );
		$this->assertCount( 1, Packages::operations( $first['package'] ) );

		$this->sign_in( 'full', 'administrator' );
		$this->assertSame( 'applied', Packages::apply( $first['package'] )['state'] );
		$parts = get_posts(
			array(
				'post_type'   => 'wp_template_part',
				'post_status' => 'any',
				'name__in'    => array( 'mega-menu-offers', 'mega-menu-offers-2' ),
			)
		);
		$this->assertCount( 1, $parts );
		$this->assertSame( 'mega-menu-offers', $parts[0]->post_name );
		$this->assertStringContainsString( 'Offers of the month', $parts[0]->post_content );
	}

	/**
	 * A mega menu as an agent builds it: update-template-part creates the panel mega-menu-services in the area
	 * mega-menu from a panel pattern, get-contract lists it with its hash and the panel patterns, update-navigation
	 * adds the item with type mega and icons; a missing panel, a mega menu without overview link or with sub items and
	 * an unknown icon are refused. audit-site reports an empty panel and an item whose panel is gone.
	 */
	public function test_mega_menu_for_agents(): void {
		$this->sign_in( 'full' );
		$result = $this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'    => 'mega-menu-services',
					'pattern' => 'leitvia-studio/mega-menu-columns-card',
				)
			)
		);
		$panel  = get_block_template( get_stylesheet() . '//mega-menu-services', 'wp_template_part' );
		$this->assertSame( $result['target']['post'], $panel->wp_id );
		$this->assertSame( 'mega-menu', $panel->area );
		$this->assertStringContainsString( 'leitvia-mega-menu-head', $panel->content );
		$data = $this->assert_rejected(
			'leitvia_unknown_pattern',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'      => 'mega-menu-services',
					'pattern'   => 'leitvia/header-search',
					'base_hash' => Hashes::document( $panel->wp_id ),
				)
			)
		);
		$this->assertContains( 'leitvia-studio/mega-menu-columns-card', $data['patterns'] );
		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-template-part', array( 'part' => 'mega-menu-', 'pattern' => 'leitvia-studio/mega-menu-columns-card' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.

		$contract = wp_get_ability( 'leitvia/get-contract' )->execute();
		$panels   = array_column( $contract['megaMenu']['panels'], 'hash', 'part' );
		$this->assertSame( Hashes::document( $panel->wp_id ), $panels['mega-menu-services'] );
		$this->assertSame( $panels['mega-menu-services'], $contract['hashes']['templateParts']['mega-menu-services'] );
		$names = array_column( $contract['megaMenu']['patterns'], 'name' );
		foreach ( array( 'leitvia-studio/mega-menu-panel', 'leitvia-studio/mega-menu-columns-card', 'leitvia-studio/mega-menu-overview' ) as $name ) {
			$this->assertContains( $name, $names );
		}

		$items = array(
			array(
				'label' => 'Services',
				'url'   => '/services/',
				'type'  => 'mega',
				'panel' => 'mega-menu-services',
				'icon'  => 'layers',
			),
			array(
				'label' => 'About us',
				'url'   => '/about/',
				'icon'  => 'users',
				'items' => array(
					array(
						'label' => 'Team',
						'url'   => '/team/',
						'icon'  => 'user',
					),
				),
			),
		);
		$menu  = get_post( $this->assert_mode( 'live', self::call( 'leitvia/update-navigation', array( 'items' => $items ) ) )['target']['post'] );
		$this->assertStringContainsString( '<!-- wp:leitvia/mega-menu {"label":"Services","url":"/services/","slug":"mega-menu-services","icon":"layers",', $menu->post_content );
		$this->assertStringContainsString( '"leitviaIcon":"users"', $menu->post_content );
		$this->assertStringContainsString( '"leitviaIcon":"user"', $menu->post_content );
		$html = do_blocks( '<!-- wp:navigation {"ref":' . $menu->ID . '} /-->' );
		foreach ( array( 'layers', 'users', 'user' ) as $icon ) {
			$this->assertMatchesRegularExpression( '#<svg class="leitvia-icon leitvia-icon--' . $icon . '"[^>]*aria-hidden="true"#', $html, $icon );
		}
		$this->assertStringContainsString( 'class="wp-block-leitvia-mega-menu__panel"', $html );

		$hash = Hashes::document( $menu->ID );
		$mega = static fn( array $item ): array => array(
			'items'     => array(
				$item + array(
					'label' => 'Services',
					'type'  => 'mega',
				),
			),
			'base_hash' => $hash,
		);
		$this->assertSame( 'panel', $this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-navigation', $mega( array( 'url' => '/services/', 'panel' => 'gone' ) ) ) )['reason'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One item.
		$this->assertSame( 'url', $this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-navigation', $mega( array( 'panel' => 'mega-menu-services' ) ) ) )['reason'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One item.
		$this->assertSame( 'items', $this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-navigation', $mega( array( 'url' => '/services/', 'panel' => 'mega-menu-services', 'items' => $items[1]['items'] ) ) ) )['reason'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One item.
		// An image of the media library: imageId of the block; with an empty label its alt text names the link.
		$image = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$this->assertSame( 'panel', $this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-navigation', array( 'items' => array( array( 'label' => 'Team', 'url' => '/team/', 'image' => $image ) ), 'base_hash' => $hash ) ) )['reason'], 'image belongs to a mega menu' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One item.
		$this->assertSame( 'label', $this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-navigation', $mega( array( 'label' => '', 'url' => '/services/', 'panel' => 'mega-menu-services', 'image' => $image ) ) ) )['reason'], 'an image without alt text names nothing' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One item.
		update_post_meta( $image, '_wp_attachment_image_alt', 'Product word mark' );
		$menu = get_post( $this->assert_mode( 'live', self::call( 'leitvia/update-navigation', $mega( array( 'label' => '', 'url' => '/services/', 'panel' => 'mega-menu-services', 'image' => $image ) ) ) )['target']['post'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One item.
		$this->assertStringContainsString( '<!-- wp:leitvia/mega-menu {"url":"/services/","slug":"mega-menu-services","imageId":' . $image, $menu->post_content );
		$this->assertStringContainsString( 'alt="Product word mark"', do_blocks( '<!-- wp:navigation {"ref":' . $menu->ID . '} /-->' ) );
		$hash = Hashes::document( $menu->ID );
		$data = $this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/update-navigation',
				array(
					'items'     => array(
						array(
							'label' => 'About us',
							'url'   => '/about/',
							'icon'  => 'no-such-icon',
						),
					),
					'base_hash' => $hash,
				)
			)
		);
		$this->assertSame( array( 'leitvia/navigation' ), array_column( $data['findings'], 'check' ) );

		// get-pattern knows the panel patterns, with their blockTypes.
		$pattern = wp_get_ability( 'leitvia/get-pattern' )->execute(
			array(
				'slug'   => 'leitvia-studio/mega-menu-overview',
				'detail' => 'full',
			)
		);
		$this->assertSame( array( 'template-part', array( 'core/template-part/mega-menu' ) ), array( $pattern['source'], $pattern['blockTypes'] ) );
		$this->assertStringContainsString( 'leitvia-mega-menu-entry', $pattern['content'] );

		// delete: refused while an item opens the panel; an unused panel goes to the trash, a rollback brings it back.
		$this->assertSame( 'in_use', $this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-template-part', array( 'part' => 'mega-menu-services', 'delete' => true, 'base_hash' => Hashes::document( $panel->wp_id ) ) ) )['reason'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$this->assertSame( 'delete', $this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-template-part', array( 'part' => 'header', 'delete' => true ) ) )['reason'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$probe = $this->assert_mode( 'live', self::call( 'leitvia/update-template-part', array( 'part' => 'mega-menu-probe', 'pattern' => 'leitvia-studio/mega-menu-overview' ) ) )['target']['post']; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		// Removing is destructive: it waits for a person in a package, as trash-content does.
		$gone = $this->assert_mode( 'package', self::call( 'leitvia/update-template-part', array( 'part' => 'mega-menu-probe', 'delete' => true, 'base_hash' => Hashes::document( $probe ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One input.
		$this->assertSame( 'publish', get_post_status( $probe ) );
		$this->sign_in( 'standard', 'administrator' );
		$this->assertSame( 'applied', Packages::apply( $gone['package'] )['state'] );
		$this->assertSame( 'trash', get_post_status( $probe ) );
		$this->assertArrayNotHasKey( 'mega-menu-probe', \LeitviaStudio\Blocks\Mega_Menu::panels() );
		Packages::rollback( $gone['package'] );
		$this->assertSame( 'publish', get_post_status( $probe ), 'a rollback brings the panel back' );
		$this->sign_in( 'full' );

		// An empty panel and an item whose panel is gone.
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'      => 'mega-menu-services',
					'content'   => '<!-- wp:paragraph --><p>Soon</p><!-- /wp:paragraph -->',
					'base_hash' => Hashes::document( $panel->wp_id ),
				)
			)
		);
		$messages = implode( ' ', array_column( array_filter( Read_Audit::site(), static fn( array $f ): bool => 'leitvia/mega-menu' === $f['check'] ), 'message' ) );
		$this->assertStringContainsString( 'mega-menu-services has no links', $messages );
		wp_delete_post( $panel->wp_id, true );
		$messages = implode( ' ', array_column( array_filter( Read_Audit::site(), static fn( array $f ): bool => 'leitvia/mega-menu' === $f['check'] ), 'message' ) );
		$this->assertStringContainsString( 'names the panel "mega-menu-services", which does not exist', $messages );
	}

	/**
	 * On a site below a path, a template part from a pattern gets the root-relative links of the pattern with that path.
	 */
	public function test_update_template_part_fixes_links(): void {
		$home = (string) get_option( 'home' );
		register_block_pattern(
			'leitvia-test/footer-links',
			array(
				'title'      => 'Footer links',
				'content'    => '<!-- wp:paragraph --><p><a href="/imprint/">Imprint</a></p><!-- /wp:paragraph -->',
				'blockTypes' => array( 'core/template-part/footer' ),
			)
		);
		add_filter( 'option_home', static fn(): string => 'http://example.org/sub', 11 ); // After _config_wp_home(): WP_HOME is set in wp-env.
		$this->sign_in( 'full' );
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'    => 'footer',
					'pattern' => 'leitvia-test/footer-links',
				)
			)
		);
		$content = get_block_template( get_stylesheet() . '//footer', 'wp_template_part' )->content;
		update_option( 'home', $home );
		unregister_block_pattern( 'leitvia-test/footer-links' );
		$this->assertStringContainsString( 'href="/sub/imprint/"', $content );
	}

	/**
	 * On a site below a path, a template from a template pattern gets the root-relative links of the pattern with that
	 * path.
	 */
	public function test_update_template_fixes_links(): void {
		$home = (string) get_option( 'home' );
		register_block_pattern(
			'leitvia-test/page-links',
			array(
				'title'         => 'Page links',
				'content'       => '<!-- wp:template-part {"slug":"header"} /--><!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:post-content /--><!-- wp:paragraph --><p><a href="/contact/">Contact</a></p><!-- /wp:paragraph --></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer"} /-->',
				'templateTypes' => array( 'page' ),
			)
		);
		add_filter( 'option_home', static fn(): string => 'http://example.org/sub', 11 ); // After _config_wp_home(): WP_HOME is set in wp-env.
		$this->sign_in( 'full' );
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'page',
					'pattern'  => 'leitvia-test/page-links',
				)
			)
		);
		$content = get_block_template( get_stylesheet() . '//page' )->content;
		update_option( 'home', $home );
		unregister_block_pattern( 'leitvia-test/page-links' );
		$this->assertStringContainsString( 'href="/sub/contact/"', $content );
	}

	/**
	 * A header from a header pattern gets a post with the terms core finds it by; patterns of another area and parts
	 * outside the contract are refused; changed markup needs the hash; standard proposes a new part in a package, since
	 * core renders no draft part.
	 */
	public function test_update_template_part(): void {
		$this->sign_in( 'full' );
		$result   = $this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'    => 'header',
					'pattern' => 'leitvia/header-search',
				)
			)
		);
		$template = get_block_template( get_stylesheet() . '//header', 'wp_template_part' );
		$this->assertSame( $result['target']['post'], $template->wp_id );
		$this->assertSame( 'header', $template->area );
		$this->assertStringContainsString( 'wp:search', $template->content );

		$this->assert_rejected(
			'leitvia_unknown_pattern',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'    => 'header',
					'pattern' => 'leitvia/footer-minimal',
				)
			)
		);
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'    => 'banner',
					'pattern' => 'leitvia/header-default',
				)
			)
		);
		$this->assert_rejected(
			'leitvia_stale_hash',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'    => 'header',
					'pattern' => 'leitvia/header-default',
				)
			)
		);
		$content = '<!-- wp:site-title /-->';
		$result  = $this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'      => 'header',
					'content'   => $content,
					'base_hash' => Hashes::document( $template->wp_id ),
				)
			)
		);
		$this->assertSame( array( 'core/site-title' ), array_column( parse_blocks( get_post_field( 'post_content', $template->wp_id ) ), 'blockName' ) );
		$this->assertGreaterThan( 0, $result['snapshot'] );

		// Edits alone change the stored part and keep the rest; with content they are refused, and so without a part.
		$stored = '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Stays</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$input  = static fn(): array => array(
			'part'      => 'header',
			'base_hash' => Hashes::document( $template->wp_id ),
		);
		$this->assert_mode( 'live', self::call( 'leitvia/update-template-part', array( 'content' => $stored ) + $input() ) );
		$edits  = array(
			array(
				'block' => 'p:0.0',
				'text'  => 'New',
			),
		);
		$this->assert_mode( 'live', self::call( 'leitvia/update-template-part', array( 'edits' => $edits ) + $input() ) );
		$saved = (string) get_post_field( 'post_content', $template->wp_id );
		$this->assertStringContainsString( '<p>New</p>', $saved );
		$this->assertStringContainsString( '<p>Stays</p>', $saved );
		$this->assertStringNotContainsString( '<p>Old</p>', $saved );
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-template-part',
				array(
					'edits'   => $edits,
					'content' => $stored,
				) + $input()
			)
		);
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'  => 'mega-menu-none',
					'edits' => $edits,
				)
			)
		);

		$this->sign_in( 'standard' );
		$parts  = (int) array_sum( (array) wp_count_posts( 'wp_template_part' ) );
		$result = $this->assert_mode(
			'package',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'    => 'footer',
					'pattern' => 'leitvia/footer-minimal',
				)
			)
		);
		$this->assertSame( $parts, (int) array_sum( (array) wp_count_posts( 'wp_template_part' ) ), 'no draft part' );
		$this->assertSame( 'publish', Packages::operations( $result['package'] )[0]['state']['post_status'] );
	}

	/**
	 * A template from a template pattern made for its slug gets a post with the theme term; patterns for another
	 * template, slugs outside the contract and the theme, shop templates without WooCommerce and invalid blocks are
	 * refused; changed markup needs the hash; rollback restores the content and then the template of the theme.
	 */
	public function test_update_template(): void {
		$marker = '<!-- wp:paragraph --><p>Template from a pattern</p><!-- /wp:paragraph -->';
		register_block_pattern(
			'leitvia-test/single-wide',
			array(
				'title'         => 'Single wide',
				'content'       => '<!-- wp:template-part {"slug":"header"} /--><!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:post-title {"level":1} /-->' . $marker . '<!-- wp:post-content {"align":"full","layout":{"type":"constrained"}} /--></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer"} /-->',
				'templateTypes' => array( 'single' ),
			)
		);
		register_block_pattern(
			'leitvia-test/page-plain',
			array(
				'title'         => 'Page plain',
				'content'       => '<!-- wp:template-part {"slug":"header"} /--><!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:post-content {"layout":{"type":"constrained"}} /--></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer"} /-->',
				'templateTypes' => array( 'page' ),
			)
		);
		$this->sign_in( 'full' );
		$this->assertSame( 'theme', get_block_template( get_stylesheet() . '//single' )->source );
		$first    = $this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'single',
					'pattern'  => 'leitvia-test/single-wide',
				)
			)
		);
		$template = get_block_template( get_stylesheet() . '//single' );
		$this->assertSame( $first['target']['post'], $template->wp_id );
		$this->assertSame( 'custom', $template->source );
		$this->assertSame( 'publish', get_post_status( $template->wp_id ) );
		$this->assertStringContainsString( 'Template from a pattern', $template->content );

		$data = $this->assert_rejected(
			'leitvia_unknown_pattern',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'single',
					'pattern'  => 'leitvia-test/page-plain',
				)
			)
		);
		$this->assertContains( 'leitvia-test/single-wide', $data['patterns'], 'the rejection names the patterns that fit' );
		$this->assertNotContains( 'leitvia-test/page-plain', $data['patterns'] );
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'banner',
					'pattern'  => 'leitvia-test/single-wide',
				)
			)
		);
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'single',
					'pattern'  => 'leitvia-test/single-wide',
					'content'  => $marker,
				)
			)
		);
		if ( ! class_exists( 'WooCommerce' ) ) {
			$shop = array(
				'template' => 'single-product',
				'content'  => $marker,
			);
			$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-template', $shop ) );
		}
		$this->assert_rejected(
			'leitvia_stale_hash',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'single',
					'content'  => $marker . '<!-- wp:post-content /-->',
				)
			)
		);
		$this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/update-template',
				array(
					'template'  => 'single',
					'content'   => '<!-- wp:post-content /--><!-- wp:leitvia-test/missing /-->',
					'base_hash' => Hashes::document( $template->wp_id ),
				)
			)
		);
		$second = $this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template',
				array(
					'template'  => 'single',
					'content'   => '<!-- wp:template-part {"slug":"header"} /--><!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:post-content /--></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer"} /-->',
					'base_hash' => Hashes::document( $template->wp_id ),
				)
			)
		);
		$this->assertSame( array( 'core/template-part', 'core/group', 'core/template-part' ), array_column( parse_blocks( get_post_field( 'post_content', $template->wp_id ) ), 'blockName' ) );
		$this->assertStringNotContainsString( 'Template from a pattern', get_post_field( 'post_content', $template->wp_id ) );
		$this->assertGreaterThan( 0, $second['snapshot'] );

		$this->assertIsArray( wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $second['package'] ) ) );
		$this->assertStringContainsString( 'Template from a pattern', get_post_field( 'post_content', $template->wp_id ) );
		$this->assertIsArray( wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $first['package'] ) ) );
		$this->assertNull( get_post( $template->wp_id ), 'the post the package created is gone' );
		$this->assertSame( 'theme', get_block_template( get_stylesheet() . '//single' )->source );

		$this->sign_in( 'standard' );
		$templates = (int) array_sum( (array) wp_count_posts( 'wp_template' ) );
		$result    = $this->assert_mode(
			'package',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'page',
					'pattern'  => 'leitvia-test/page-plain',
				)
			)
		);
		$this->assertSame( $templates, (int) array_sum( (array) wp_count_posts( 'wp_template' ) ), 'no draft template' );
		$this->assertSame( 'publish', Packages::operations( $result['package'] )[0]['state']['post_status'] );
	}

	/**
	 * Templates for single posts and pages keep core/post-content, also inside a group; a saved template in the trash
	 * is named; a template only a plugin registers (get_block_templates()) is open as well.
	 */
	public function test_update_template_guards(): void {
		$this->sign_in( 'full' );
		$data = $this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'page-landing',
					'content'  => '<!-- wp:post-title /-->',
				)
			)
		);
		$this->assertSame( 'post_content', $data['reason'] );
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'page-landing',
					'content'  => '<!-- wp:template-part {"slug":"header"} /--><!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:group --><div class="wp-block-group"><!-- wp:post-content /--></div><!-- /wp:group --></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer"} /-->',
				)
			)
		);
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template',
				array(
					'template' => '404',
					'content'  => '<!-- wp:template-part {"slug":"header"} /--><!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:paragraph --><p>Not found</p><!-- /wp:paragraph --></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer"} /-->',
				)
			)
		);

		$saved = (int) get_block_template( get_stylesheet() . '//page-landing' )->wp_id;
		wp_trash_post( $saved );
		$data = $this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'page-landing',
					'content'  => '<!-- wp:post-content /-->',
				)
			)
		);
		$this->assertSame( 'trashed', $data['reason'] );

		if ( ! function_exists( 'register_block_template' ) ) {
			return;
		}
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'leitvia-test-plain',
					'content'  => '<!-- wp:post-content /-->',
				)
			)
		);
		register_block_template(
			'leitvia-test//leitvia-test-plain',
			array(
				'title'   => 'Plain',
				'content' => '<!-- wp:post-content /-->',
			)
		);
		$result = $this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'leitvia-test-plain',
					'content'  => '<!-- wp:template-part {"slug":"header"} /--><!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:paragraph --><p>Plain</p><!-- /wp:paragraph --><!-- wp:post-content /--></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer"} /-->',
				)
			)
		);
		$this->assertSame( 'leitvia-test-plain', get_post_field( 'post_name', $result['target']['post'] ) );
	}

	/**
	 * With WooCommerce the product template takes a template pattern made for it, without core/post-content.
	 *
	 * @group woocommerce
	 */
	public function test_update_template_for_products(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce (npm run test:php:commerce).' );
		}
		// The bootstrap loads WooCommerce without the option; the requires of the contract read the active plugins.
		update_option( 'active_plugins', array( 'woocommerce/woocommerce.php' ) );
		register_block_pattern(
			'leitvia-test/product-wide',
			array(
				'title'         => 'Product wide',
				'content'       => '<!-- wp:template-part {"slug":"header"} /--><!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:post-title {"level":1} /--></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer"} /-->',
				'templateTypes' => array( 'single-product' ),
			)
		);
		$this->sign_in( 'full' );
		$result = $this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'single-product',
					'pattern'  => 'leitvia-test/product-wide',
				)
			)
		);
		$this->assertSame( $result['target']['post'], get_block_template( get_stylesheet() . '//single-product' )->wp_id );
	}

	/**
	 * Template slugs with an underscore pass the schema: without WooCommerce taxonomy-product_cat is refused as an
	 * unknown template, with WooCommerce it is written as a template of its own and a rollback removes it again.
	 *
	 * @group woocommerce
	 */
	public function test_update_template_for_product_categories(): void {
		$this->sign_in( 'full' );
		$content = '<!-- wp:template-part {"slug":"header"} /--><!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:query-title {"type":"archive","level":1} /--></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer"} /-->';
		$input   = array(
			'template' => 'taxonomy-product_cat',
			'content'  => $content,
		);
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->assertSame( 'template', $this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-template', $input ) )['reason'] );
			return;
		}
		update_option( 'active_plugins', array( 'woocommerce/woocommerce.php' ) );
		$result   = $this->assert_mode( 'live', self::call( 'leitvia/update-template', $input ) );
		$template = get_block_template( get_stylesheet() . '//taxonomy-product_cat' );
		$this->assertSame( $result['target']['post'], $template->wp_id );
		$this->assertSame( 'taxonomy-product_cat', get_post_field( 'post_name', $template->wp_id ) );
		$this->assertStringContainsString( 'wp:query-title', $template->content );
		$this->assertNotSame( $template->wp_id, get_block_template( get_stylesheet() . '//archive-product' )->wp_id ?? 0, 'the shop page keeps its own template' );

		$this->assertIsArray( wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $result['package'] ) ) );
		$this->assertNull( get_post( $result['target']['post'] ), 'the template the package created is gone' );
	}

	/**
	 * A post type of another plugin that the content model adopts gets single-<type>, here the single template without
	 * comments and the author box; archive-<type> only with an archive.
	 */
	public function test_update_template_for_an_adopted_type(): void {
		$this->sign_in( 'full' );
		register_post_type(
			'lv_news',
			array(
				'public'       => true,
				'show_in_rest' => true,
			)
		);
		update_option(
			Model::OPTION,
			array(
				'version'          => 1,
				'adoptedPostTypes' => array( 'lv_news' ),
			)
		);
		Model::forget();
		$single = wp_get_ability( 'leitvia/get-template' )->execute( array( 'template' => 'single' ) )['content'];
		// Entries of the type without the author box and comments.
		$content = str_replace( '<!-- wp:pattern {"slug":"leitvia/hidden-page-post-author"} /-->', '', (string) preg_replace( '#<!-- wp:comments -->.*<!-- /wp:comments -->#s', '', $single ) );
		$result  = $this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template',
				array(
					'template'  => 'single-lv_news',
					'content'   => $content,
					'base_hash' => '',
				)
			)
		);
		$this->assertSame( 'single-lv_news', get_post_field( 'post_name', $result['target']['post'] ) );
		$this->assertStringNotContainsString( 'wp:comments', get_post_field( 'post_content', $result['target']['post'] ) );
		// No archive, so no archive template.
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-template',
				array(
					'template'  => 'archive-lv_news',
					'content'   => $content,
					'base_hash' => '',
				)
			)
		);
		unregister_post_type( 'lv_news' );
	}

	/**
	 * One category gets a template of its own in the hierarchy of core (category-<slug>), a topic hub with its own
	 * offer; any other slug the theme does not have stays refused.
	 */
	public function test_update_template_for_one_category(): void {
		$this->sign_in( 'full' );
		$content = '<!-- wp:template-part {"slug":"header"} /--><!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:query-title {"type":"archive","level":1} /--><!-- wp:term-description /--></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer"} /-->';
		$result  = $this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template',
				array(
					'template'  => 'category-coaching',
					'content'   => $content,
					'base_hash' => '',
				)
			)
		);
		$this->assertSame( 'category-coaching', get_post_field( 'post_name', $result['target']['post'] ) );
		$this->assertSame(
			'template',
			$this->assert_rejected(
				'leitvia_invalid_input',
				self::call(
					'leitvia/update-template',
					array(
						'template'  => 'author-someone',
						'content'   => $content,
						'base_hash' => '',
					)
				)
			)['reason']
		);
	}

	/**
	 * A product template pattern with blocks that take the product from their context, such as the add to cart form,
	 * passes the block check without a product to render.
	 *
	 * @group woocommerce
	 */
	public function test_update_template_with_product_blocks(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce (npm run test:php:commerce).' );
		}
		update_option( 'active_plugins', array( 'woocommerce/woocommerce.php' ) );
		register_block_pattern(
			'leitvia-test/product-form',
			array(
				'title'         => 'Product with form',
				'content'       => '<!-- wp:template-part {"slug":"header"} /--><!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:post-title {"level":1} /--><!-- wp:woocommerce/add-to-cart-form /--></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer"} /-->',
				'templateTypes' => array( 'single-product' ),
			)
		);
		$this->sign_in( 'full' );
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template',
				array(
					'template' => 'single-product',
					'pattern'  => 'leitvia-test/product-form',
				)
			)
		);
	}

	/**
	 * With Polylang a part <part>-<language> of a language of the site is created in the area of its part; a suffix
	 * that is no language of the site, and any suffix without Polylang, stays refused.
	 */
	public function test_update_template_part_of_a_language(): void {
		$this->sign_in( 'full' );
		$input = array(
			'part'    => 'header-de',
			'pattern' => 'leitvia/header-search',
		);
		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-template-part', $input ) );

		if ( ! function_exists( 'pll_languages_list' ) ) {
			/**
			 * Languages of Polylang for this test: the slugs in the global leitvia_test_languages.
			 *
			 * @param array<string, mixed> $args Arguments.
			 * @return list<string>
			 */
			function pll_languages_list( array $args = array() ): array { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed -- Stand-in for Polylang.
				unset( $args );
				return (array) ( $GLOBALS['leitvia_test_languages'] ?? array() );
			}
		}
		$GLOBALS['leitvia_test_languages'] = array( 'en', 'de' );
		$result                            = $this->assert_mode( 'live', self::call( 'leitvia/update-template-part', $input ) );
		$template                          = get_block_template( get_stylesheet() . '//header-de', 'wp_template_part' );
		$this->assertSame( $result['target']['post'], $template->wp_id );
		$this->assertSame( 'header', $template->area );
		$this->assertSame( 'Header (de)', $template->title );
		$this->assertStringContainsString( 'wp:search', $template->content );
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'    => 'header-fr',
					'pattern' => 'leitvia/header-search',
				)
			)
		);
		unset( $GLOBALS['leitvia_test_languages'] );
	}

	/**
	 * A part left as a draft by an earlier run (core renders it nowhere) with the content of the pattern already: the
	 * same pattern with a package key still proposes it, and applying the package publishes it. Same for a draft menu.
	 */
	public function test_draft_part_is_published_by_a_package(): void {
		$this->sign_in( 'standard' );
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia/footer-minimal' );
		$id      = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_status'  => 'draft',
				'post_name'    => 'footer',
				'post_title'   => 'Footer',
				'post_content' => $pattern['content'],
				'tax_input'    => array(
					'wp_theme'              => array( get_stylesheet() ),
					'wp_template_part_area' => array( 'footer' ),
				),
			)
		);
		wp_set_object_terms( $id, get_stylesheet(), 'wp_theme' );
		wp_set_object_terms( $id, 'footer', 'wp_template_part_area' );
		$this->assertSame( $id, (int) get_block_template( get_stylesheet() . '//footer', 'wp_template_part' )->wp_id );
		$result = $this->assert_mode(
			'package',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'      => 'footer',
					'pattern'   => 'leitvia/footer-minimal',
					'base_hash' => Hashes::document( $id ),
					'package'   => 'repair-footer',
				)
			)
		);
		$menu   = self::factory()->post->create(
			array(
				'post_type'    => 'wp_navigation',
				'post_status'  => 'draft',
				'post_content' => '<!-- wp:navigation-link {"label":"About","url":"/about/","kind":"custom"} /-->',
			)
		);
		$this->assert_mode(
			'package',
			self::call(
				'leitvia/update-navigation',
				array(
					'navigation' => $menu,
					'content'    => (string) get_post_field( 'post_content', $menu ),
					'base_hash'  => Hashes::document( $menu ),
					'package'    => 'repair-footer',
				)
			)
		);
		$this->assertSame( 'draft', get_post_status( $id ) );

		$this->sign_in( 'standard', 'administrator' );
		$report = Packages::apply( $result['package'] );
		$this->assertSame( 'applied', $report['state'], wp_json_encode( $report ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( 'publish', get_post_status( $menu ) );
	}

	/**
	 * The same change with the same package key lands in the package once.
	 */
	public function test_package_holds_a_change_once(): void {
		$this->sign_in( 'standard' );
		$input  = array(
			'variation' => 'corporate-light',
			'package'   => 'setup-task',
		);
		$first  = $this->assert_mode( 'package', self::call( 'leitvia/set-variation', $input ) );
		$second = $this->assert_mode( 'package', self::call( 'leitvia/set-variation', $input ) );
		$this->assertSame( $first['package'], $second['package'] );
		$this->assertCount( 1, Packages::operations( $first['package'] ) );
	}

	/**
	 * A header written as content keeps the settings of the navigation of the theme header (submenus on click, the
	 * overlay, the name) where the new navigation lacks them; a value it sets stays. Without a navigation in the part
	 * nothing is added.
	 */
	public function test_update_template_part_keeps_navigation_settings(): void {
		$this->sign_in( 'full' );
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'    => 'header',
					'content' => '<!-- wp:group {"tagName":"header"} --><header class="wp-block-group"><!-- wp:site-title /--><!-- wp:navigation {"ref":4711} /--></header><!-- /wp:group -->',
				)
			)
		);
		$template = get_block_template( get_stylesheet() . '//header', 'wp_template_part' );
		$attrs    = parse_blocks( $template->content )[0]['innerBlocks'][1]['attrs'];
		$this->assertSame( 4711, $attrs['ref'] );
		$this->assertSame( 'click', $attrs['submenuVisibility'] );
		$this->assertSame( 'navigation-overlay', $attrs['overlay'] );
		$this->assertNotEmpty( $attrs['ariaLabel'] );
		$this->assertArrayNotHasKey( 'layout', $attrs, 'only the settings, not the layout' );

		$this->assertSame(
			'<!-- wp:navigation {"submenuVisibility":"hover","ariaLabel":"Main"} /-->',
			LeitviaStudio\Gateway\Abilities\Setup::keep_navigation(
				'<!-- wp:navigation {"submenuVisibility":"hover","ariaLabel":"Main"} /-->',
				'<!-- wp:navigation {"submenuVisibility":"click","ariaLabel":"Old"} /-->'
			),
			'values the content sets stay, byte for byte'
		);
		$this->assertSame( '<!-- wp:site-title /-->', LeitviaStudio\Gateway\Abilities\Setup::keep_navigation( '<!-- wp:site-title /-->', '<!-- wp:navigation {"submenuVisibility":"click"} /-->' ) );
	}

	/**
	 * A template part with a broken block comment is refused before anything is published: attributes that are no
	 * valid JSON (core's parser would drop them), also next to a navigation whose settings would be kept, and a
	 * delimiter that does not close, which would show as text. The part stays as it was.
	 */
	public function test_update_template_part_refuses_broken_block_comments(): void {
		$this->sign_in( 'full' );
		$this->assert_mode(
			'live',
			self::call(
				'leitvia/update-template-part',
				array(
					'part'    => 'header',
					'content' => '<!-- wp:navigation {"ref":4711} /-->',
				)
			)
		);
		$template = get_block_template( get_stylesheet() . '//header', 'wp_template_part' );
		$stored   = get_post_field( 'post_content', $template->wp_id );
		foreach ( array(
			'trailing comma'     => '<!-- wp:group {"tagName":"header",} --><header class="wp-block-group"><!-- wp:site-title /--></header><!-- /wp:group -->',
			'next to navigation' => '<!-- wp:group {"tagName":"header"} --><header class="wp-block-group"><!-- wp:site-title {"level":0,} /--><!-- wp:navigation /--></header><!-- /wp:group -->',
			'unclosed comment'   => '<!-- wp:group {"tagName":"header"} --><header class="wp-block-group"><!-- wp:site-title {"level":0 /--></header><!-- /wp:group -->',
		) as $case => $content ) {
			$result = $this->assert_rejected(
				'leitvia_unsafe_content',
				self::call(
					'leitvia/update-template-part',
					array(
						'part'      => 'header',
						'content'   => $content,
						'base_hash' => Hashes::document( $template->wp_id ),
					)
				)
			);
			$this->assertSame( 'block_comment', $result['reason'] ?? '', $case );
			$this->assertSame( $stored, get_post_field( 'post_content', $template->wp_id ), $case );
		}
	}

	/**
	 * The events model with two more bindable settings, opening hours as text and a rating as number.
	 */
	private static function settings_model(): void {
		$model                              = json_decode( (string) file_get_contents( __DIR__ . '/../fixtures/model/events.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		$model['settings']['opening_hours'] = array(
			'type'     => 'text',
			'label'    => 'Opening hours',
			'bindable' => true,
		);
		$model['settings']['site_rating']   = array(
			'type'     => 'number',
			'label'    => 'Rating',
			'min'      => 0,
			'max'      => 5,
			'bindable' => true,
		);
		update_option( Model::OPTION, $model );
		Model::forget();
		Registrar::register();
	}

	/**
	 * The ability update-site-values: the base hash is settings_hash of get-content-model; unknown keys, settings
	 * without bindable and values the field type refuses change nothing; an agent's values wait in one change package,
	 * a person applies them, leitvia/setting shows the value on any page, and rollback restores the old ones.
	 */
	public function test_update_site_values(): void {
		self::settings_model();
		update_option( Registrar::SETTING_PREFIX . 'company_phone', '+49 30 123456' );
		// An email empties, though '' is no valid one; a wrong one keeps the old value.
		$email = Registrar::SETTING_PREFIX . 'company_email';
		update_option( $email, 'office@example.org' );
		update_option( $email, 'no email' );
		$this->assertSame( 'office@example.org', get_option( $email ) );
		update_option( $email, '' );
		$this->assertSame( '', get_option( $email ) );
		$this->sign_in( 'standard' );
		$hash   = static fn(): string => (string) wp_get_ability( 'leitvia/get-content-model' )->execute()['settings_hash'];
		$values = array(
			'opening_hours' => 'Mon to Fri 8 to 18',
			'site_rating'   => 4.5,
		);

		$data = $this->assert_rejected(
			'leitvia_stale_hash',
			self::call(
				'leitvia/update-site-values',
				array(
					'values'    => $values,
					'base_hash' => 'outdated',
				)
			)
		);
		$this->assertSame( $hash(), $data['current_hash'] );
		$cases = array(
			'unknown key'  => array( 'opening_days' => 'Mon' ),
			'not bindable' => array( 'company_email' => 'office@example.org' ),
			'number'       => array( 'site_rating' => 'very good' ),
			'range'        => array( 'site_rating' => 9 ),
			'one bad item' => array(
				'opening_hours' => 'Mon to Fri',
				'site_rating'   => 9,
			),
		);
		foreach ( $cases as $case => $change ) {
			$this->assert_rejected(
				'leitvia_invalid_input',
				self::call(
					'leitvia/update-site-values',
					array(
						'values'    => $change,
						'base_hash' => $hash(),
					)
				)
			);
			$this->assertFalse( get_option( Registrar::SETTING_PREFIX . 'opening_hours' ), $case );
		}

		$result = $this->assert_mode(
			'package',
			self::call(
				'leitvia/update-site-values',
				array(
					'values'    => $values,
					'base_hash' => $hash(),
					'package'   => 'opening-hours',
				)
			)
		);
		$this->assertCount( 2, Packages::operations( $result['package'] ) );
		$this->assertFalse( get_option( Registrar::SETTING_PREFIX . 'opening_hours' ) );

		$this->sign_in( 'standard', 'administrator' );
		$report = Packages::apply( $result['package'] );
		$this->assertSame( 'applied', $report['state'], wp_json_encode( $report ) );
		$this->assertSame( 'Mon to Fri 8 to 18', get_option( Registrar::SETTING_PREFIX . 'opening_hours' ) );
		$this->assertEquals( 4.5, get_option( Registrar::SETTING_PREFIX . 'site_rating' ) );
		$this->assertEquals(
			array(
				'company_phone' => '+49 30 123456',
				'opening_hours' => 'Mon to Fri 8 to 18',
				'site_rating'   => 4.5,
			),
			(array) wp_get_ability( 'leitvia/get-content-model' )->execute()['settings_values']
		);
		$html = do_blocks( '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"leitvia/setting","args":{"key":"opening_hours"}}}}} --><p></p><!-- /wp:paragraph -->' );
		$this->assertStringContainsString( '>Mon to Fri 8 to 18</p>', $html );

		$this->assertIsArray( Packages::rollback( $result['package'] ) );
		$this->assertFalse( get_option( Registrar::SETTING_PREFIX . 'opening_hours' ) );
		$this->assertSame( '+49 30 123456', get_option( Registrar::SETTING_PREFIX . 'company_phone' ) );
		foreach ( array( 'company_phone', 'company_email', 'opening_hours', 'site_rating' ) as $key ) {
			unregister_setting( Registrar::SETTINGS_GROUP, Registrar::SETTING_PREFIX . $key );
		}
	}

	/**
	 * The ability update-site-values sets the date and time format of WordPress; markup or an empty format is refused.
	 */
	public function test_update_site_values_date_format(): void {
		$this->sign_in( 'standard' );
		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-site-values', array( 'values' => array( 'date_format' => '<b>j</b>' ) ) ) );
		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-site-values', array( 'values' => array( 'time_format' => ' ' ) ) ) );
		$result = $this->assert_mode(
			'package',
			self::call(
				'leitvia/update-site-values',
				array(
					'values'  => array(
						'date_format' => 'j. F Y',
						'time_format' => 'H:i',
					),
					'package' => 'formats',
				)
			)
		);
		$this->sign_in( 'standard', 'administrator' );
		$this->assertSame( 'applied', Packages::apply( $result['package'] )['state'] );
		$this->assertSame( array( 'j. F Y', 'H:i' ), array( get_option( 'date_format' ), get_option( 'time_format' ) ) );
	}
}
