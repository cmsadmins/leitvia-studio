<?php
/**
 * Token set activation tests.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Tokens\Compiler;
use LeitviaStudio\Tokens\Dtcg;
use LeitviaStudio\Tokens\Token_Sets;

/**
 * Writing into user global styles, drift, checks and the REST route.
 *
 * @group multisite
 */
class Test_Compiler extends WP_UnitTestCase {

	/**
	 * Activates the Leitvia theme as an administrator.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		// The test case unregisters all meta keys after each test.
		Token_Sets::register();
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $user );
		}
		wp_set_current_user( $user );
	}

	/**
	 * Drops cached contract, checks and theme.json data.
	 */
	public function tear_down(): void {
		remove_all_filters( 'leitvia_studio_contract_path' );
		remove_all_actions( 'leitvia_studio_init', 99 );
		leitvia_studio()->reset_for_tests();
		\LeitviaStudio\Plugin::forget_contract();
		WP_Theme_JSON_Resolver::clean_cached_data();
		parent::tear_down();
	}

	/**
	 * Without unfiltered_html, as the administrator of a site in a network or an agent, everything of the set is stored:
	 * core alone would drop the shadows, whose colors are rgb(), and settings.custom.
	 */
	public function test_activate_keeps_the_whole_set_without_unfiltered_html(): void {
		$set  = self::set_with_accent( '#123456' );
		$want = Compiler::styles( $set, array() );
		kses_init_filters();
		$this->assertTrue( Compiler::activate( $set ) );
		$this->assertSame( 9, has_filter( 'content_save_pre', 'wp_filter_global_styles_post' ) );
		$this->assertFalse( has_filter( 'safecss_filter_attr_allow_css' ) );
		kses_remove_filters();
		$data = json_decode( WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() )['post_content'], true );
		$this->assertStringContainsString( 'rgb(', $want['settings']['shadow']['presets']['theme'][0]['shadow'] );
		$this->assertEquals( $want['settings'], $data['settings'] );
	}

	/**
	 * Activation replaces only the preset lists and keeps other user styles.
	 */
	public function test_activate_writes_presets_and_keeps_user_styles(): void {
		$styles = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), true );
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $styles['ID'],
					'post_content' => wp_json_encode(
						array(
							'version'                     => 3,
							'isGlobalStylesUserThemeJSON' => true,
							'title'                       => 'Clay Colors',
							'styles'                      => array( 'color' => array( 'background' => 'var:preset|color|surface-alt' ) ),
						)
					),
				)
			)
		);
		WP_Theme_JSON_Resolver::clean_cached_data();

		$id = self::set_with_accent( '#123456' );
		$this->assertTrue( Compiler::activate( $id ) );

		$data = json_decode( get_post( $styles['ID'] )->post_content, true );
		$this->assertSame( 'Clay Colors', $data['title'] );
		$this->assertSame( 'var:preset|color|surface-alt', $data['styles']['color']['background'] );
		$this->assertSame( 3, $data['version'] );
		$this->assertTrue( $data['isGlobalStylesUserThemeJSON'] );
		$this->assertSame( array( 'color', 'typography', 'spacing', 'border', 'shadow' ), array_keys( $data['settings'] ) );
		$accent = wp_list_filter( $data['settings']['color']['palette']['theme'], array( 'slug' => 'accent' ) );
		$this->assertSame( '#123456', array_values( $accent )[0]['color'] );

		$this->assertStringContainsString( '--wp--preset--color--accent: #123456', wp_get_global_stylesheet() );
		$this->assertSame( $id, (int) get_option( Compiler::ACTIVE_OPTION ) );
	}

	/**
	 * Activation without a logged-in user (WP-CLI, cron) still reaches the front end: the user global styles post keeps
	 * its theme term, so core finds it instead of creating an empty one.
	 */
	public function test_activate_without_user_reaches_the_front_end(): void {
		wp_set_current_user( 0 );
		$this->assertTrue( Compiler::activate( self::set_with_accent( '#123456' ) ) );
		WP_Theme_JSON_Resolver::clean_cached_data();

		$this->assertCount(
			1,
			get_posts(
				array(
					'post_type'   => 'wp_global_styles',
					'post_status' => 'any',
					'numberposts' => -1,
				)
			)
		);
		$this->assertStringContainsString( '--wp--preset--color--accent: #123456', wp_get_global_stylesheet() );
	}

	/**
	 * The roles size.content and size.wide set the layout widths; a set without them gives the widths of theme.json back, and
	 * the export of the active styles carries them.
	 */
	public function test_size_tokens_set_the_layout(): void {
		$theme       = wp_get_global_settings( array( 'layout' ) );
		$plain       = self::set_with_accent( '#654321' );
		$wide        = self::set_with_accent( '#123456' );
		$doc         = json_decode( get_post_meta( $wide, Token_Sets::META, true ), true );
		$size        = static fn( float $rem ): array => array(
			'$type'  => 'dimension',
			'$value' => array(
				'value' => $rem,
				'unit'  => 'rem',
			),
		);
		$doc['size'] = array(
			'content' => $size( 64 ),
			'wide'    => $size( (float) $theme['wideSize'] ),
		);
		update_post_meta( $wide, Token_Sets::META, wp_slash( wp_json_encode( $doc ) ) );

		$this->assertTrue( Compiler::activate( $wide ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
		$this->assertSame( '64rem', wp_get_global_settings( array( 'layout', 'contentSize' ) ) );
		$this->assertSame( $theme['wideSize'], wp_get_global_settings( array( 'layout', 'wideSize' ) ) );
		$this->assertSame( 64, Dtcg::from_settings( wp_get_global_settings(), leitvia_studio_contract() )['size']['content']['$value']['value'] );
		$this->assertArrayNotHasKey( 'wide', Dtcg::from_settings( wp_get_global_settings(), leitvia_studio_contract() )['size'], 'the width of the theme is not exported' );

		$this->assertTrue( Compiler::activate( $plain ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
		$this->assertSame( $theme['contentSize'], wp_get_global_settings( array( 'layout', 'contentSize' ) ) );
		$this->assertSame( $theme['wideSize'], wp_get_global_settings( array( 'layout', 'wideSize' ) ) );
	}

	/**
	 * The group fontWeight writes settings.custom.fontWeight, which the headings of the theme and its style variations
	 * read with their own weight as fallback; the export carries it, and a set without it removes it again.
	 */
	public function test_weight_tokens_set_the_headings(): void {
		self::apply_variation( 'corporate-light' );
		$plain             = self::set_with_accent( '#654321' );
		$light             = self::set_with_accent( '#123456' );
		$doc               = json_decode( get_post_meta( $light, Token_Sets::META, true ), true );
		$weight            = static fn( int $value ): array => array(
			'$type'  => 'fontWeight',
			'$value' => $value,
		);
		$doc['fontWeight'] = array(
			'heading'   => $weight( 300 ),
			'heading-s' => $weight( 600 ),
			'eyebrow'   => $weight( 700 ),
		);
		update_post_meta( $light, Token_Sets::META, wp_slash( wp_json_encode( $doc ) ) );

		$this->assertTrue( Compiler::activate( $light ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
		$css = wp_get_global_stylesheet();
		$this->assertStringContainsString( '--wp--custom--font-weight--heading: 300', $css );
		$this->assertStringContainsString( '--wp--custom--font-weight--heading-s: 600', $css );
		$this->assertStringContainsString( '--wp--custom--font-weight--eyebrow: 700', $css );
		// The variation reads the property and keeps its own weight as fallback.
		$this->assertSame( 'var(--wp--custom--font-weight--heading, 500)', wp_get_global_styles( array( 'elements', 'heading', 'typography', 'fontWeight' ) ) );
		$this->assertSame( $weight( 300 ), Dtcg::from_settings( wp_get_global_settings(), leitvia_studio_contract() )['fontWeight']['heading'] );

		$this->assertTrue( Compiler::activate( $plain ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
		$this->assertStringNotContainsString( '--wp--custom--font-weight--heading:', wp_get_global_stylesheet() );
		$this->assertSame( 'var(--wp--custom--font-weight--heading, 500)', wp_get_global_styles( array( 'elements', 'heading', 'typography', 'fontWeight' ) ), 'the weight of the variation' );

		// Global styles of an older variation hold plain weights per heading; an activation turns them into the
		// properties of the set with the plain weight as fallback, and a second run changes nothing.
		$old  = array(
			'styles' => array(
				'elements' => array(
					'h1' => array( 'typography' => array( 'fontWeight' => '500' ) ),
					'h3' => array( 'typography' => array( 'fontWeight' => '500' ) ),
					'h6' => array( 'typography' => array( 'fontWeight' => 'var(--wp--custom--font-weight--heading, 500)' ) ),
				),
			),
		);
		$laid = Compiler::lay_over( $old, array( 'custom' => array( 'fontWeight' => array( 'heading' => '300' ) ) ) );
		$this->assertSame( 'var(--wp--custom--font-weight--heading, 500)', $laid['styles']['elements']['h1']['typography']['fontWeight'] );
		$this->assertSame( 'var(--wp--custom--font-weight--heading-s, var(--wp--custom--font-weight--heading, 500))', $laid['styles']['elements']['h3']['typography']['fontWeight'] );
		$this->assertSame( $old['styles']['elements']['h6'], $laid['styles']['elements']['h6'] );
		$this->assertSame( $laid, Compiler::lay_over( $laid, array( 'custom' => array( 'fontWeight' => array( 'heading' => '300' ) ) ) ) );

		$doc['fontWeight'] = array( 'heading' => $weight( 950 ) );
		$this->assertSame( 'leitvia_studio_dtcg_weight_range', Dtcg::to_settings( $doc, leitvia_studio_contract() )->get_error_code() );
		$doc['fontWeight'] = array( 'body' => $weight( 400 ) );
		$this->assertSame( 'leitvia_studio_dtcg_unknown_role', Dtcg::to_settings( $doc, leitvia_studio_contract() )->get_error_code() );
	}

	/**
	 * Drift is detected after the active set is saved again and after the palette changes outside Studio.
	 */
	public function test_drift(): void {
		$this->assertFalse( Compiler::drift() );

		// Saving the active set with other values after the activation is drift as well.
		$id = self::set_with_accent( '#123456' );
		$this->assertTrue( Compiler::activate( $id ) );
		$this->assertFalse( Compiler::drift() );
		$doc                                     = json_decode( get_post_meta( $id, Token_Sets::META, true ), true );
		$doc['color']['accent']['$value']['hex'] = '#123457';
		update_post_meta( $id, Token_Sets::META, wp_slash( wp_json_encode( $doc ) ) );
		$this->assertTrue( Compiler::drift() );
		$this->assertTrue( Compiler::activate( $id ) );
		$this->assertFalse( Compiler::drift() );

		$styles = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() );
		$data   = json_decode( $styles['post_content'], true );
		$data['settings']['color']['palette']['theme'][0]['color'] = '#000000';
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $styles['ID'],
					'post_content' => wp_json_encode( $data ),
				)
			)
		);
		$this->assertTrue( Compiler::drift() );

		// The hash belongs to the theme it was written for.
		update_option(
			Compiler::HASH_OPTION,
			array(
				'theme' => 'another-theme',
				'hash'  => 'x',
			)
		);
		$this->assertFalse( Compiler::drift() );
	}

	/**
	 * On a site with a style variation in the user global styles (plain preset lists, origin custom for core) a set
	 * starts from the variation, its activation wins in the front end, fonts included, and drift stays false. A custom
	 * preset that shadows a role of the set again is drift, although the theme lists are unchanged.
	 */
	public function test_activate_over_a_style_variation(): void {
		self::apply_variation( 'corporate-light' );
		$this->assertSame( '#2152c7', Dtcg::effective( wp_get_global_settings(), 'color', 'palette' )['accent']['color'] );

		$id  = self::set_with_accent( '#b84a00' );
		$doc = Compiler::document( $id );
		$this->assertSame( 'IBM Plex Sans', $doc['fontFamily']['heading']['$value'][0] );
		$this->assertTrue( Compiler::activate( $id ) );

		$effective = Dtcg::effective( wp_get_global_settings(), 'color', 'palette' );
		$this->assertSame( '#b84a00', $effective['accent']['color'] );
		$css = wp_get_global_stylesheet( array( 'variables' ) );
		$this->assertStringContainsString( '--wp--preset--color--accent: #b84a00', $css );
		$this->assertStringNotContainsString( '#2152c7', $css );
		$this->assertStringContainsString( '--wp--preset--font-family--heading: "IBM Plex Sans"', $css );
		$this->assertFalse( Compiler::drift() );

		$styles = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() );
		$data   = json_decode( $styles['post_content'], true );
		$this->assertArrayNotHasKey( 'custom', $data['settings']['color']['palette'] );
		$data['settings']['color']['palette']['custom'] = array(
			array(
				'slug'  => 'accent',
				'name'  => 'Accent',
				'color' => '#2152c7',
			),
		);
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $styles['ID'],
					'post_content' => wp_json_encode( $data ),
				)
			)
		);
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		$this->assertTrue( Compiler::drift() );
	}

	/**
	 * A light set with the optional role band fills the inverse bands with it instead of ink.
	 */
	public function test_optional_band_role_fills_inverse_bands(): void {
		self::apply_variation( 'corporate-light' );
		$doc                  = Compiler::document( self::set_with_accent( '#ff6800' ) );
		$doc['color']['band'] = $doc['color']['ink'];
		$data                 = Compiler::inverse( array(), $doc );
		$this->assertSame( 'var:preset|color|band', $data['styles']['blocks']['core/group']['variations']['inverse']['color']['background'] );
	}

	/**
	 * A dark set on a light variation turns the inverse bands dark: surface-alt with ink text and a hairline.
	 */
	public function test_dark_set_keeps_inverse_bands_dark(): void {
		self::apply_variation( 'corporate-light' );
		$id  = self::set_with_accent( '#ff6800' );
		$doc = Compiler::document( $id );
		foreach ( array(
			'surface'     => '#0f172a',
			'surface-alt' => '#1e293b',
			'ink'         => '#f1f5f9',
		) as $slug => $hex ) {
			$doc['color'][ $slug ]['$value']['hex'] = $hex;
		}
		$data = Compiler::inverse( array(), $doc );
		$this->assertSame( 'var:preset|color|surface-alt', $data['styles']['blocks']['core/group']['variations']['inverse']['color']['background'] );
		$this->assertSame( 'var:preset|color|ink', $data['styles']['blocks']['core/cover']['variations']['inverse']['color']['text'] );

		$light = Compiler::inverse( $data, Compiler::document( $id ) );
		$this->assertSame( 'var:preset|color|ink', $light['styles']['blocks']['core/group']['variations']['inverse']['color']['background'] );
		$this->assertArrayNotHasKey( 'border', $light['styles']['blocks']['core/group']['variations']['inverse'] );
		// Text on dark stages: ink in the dark set, the theme default again in the light one.
		$this->assertSame( 'var(--wp--preset--color--ink)', $data['settings']['custom']['onStage'] );
		// Inverse on surface-alt keeps accent and ink-muted (contract pairs), so prices and marks stay accent.
		$this->assertSame( 'var(--wp--preset--color--accent)', $data['settings']['custom']['inverseAccent'] );
		$this->assertSame( 'var(--wp--preset--color--ink-muted)', $data['settings']['custom']['inverseMuted'] );
		$this->assertArrayNotHasKey( 'custom', $light['settings'] ?? array() );
	}

	/**
	 * Writes a style variation of the theme into the user global styles, as the site editor and set-variation do.
	 *
	 * @param string $slug Variation slug.
	 */
	public static function apply_variation( string $slug ): void {
		$variation = wp_json_file_decode( get_theme_file_path( "styles/$slug.json" ), array( 'associative' => true ) );
		$styles    = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), true );
		// The site editor saves as a user with unfiltered_html; without it kses drops the settings of the variation.
		kses_remove_filters();
		wp_update_post(
			array(
				'ID'           => $styles['ID'],
				'post_content' => wp_slash(
					(string) wp_json_encode(
						array(
							'version'                     => WP_Theme_JSON::LATEST_SCHEMA,
							'isGlobalStylesUserThemeJSON' => true,
						) + array_intersect_key( $variation, array_flip( array( 'settings', 'styles' ) ) )
					)
				),
			)
		);
		kses_init();
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
	}

	/**
	 * Sets in the trash are not activated.
	 */
	public function test_trashed_set_is_refused(): void {
		$id = self::set_with_accent( '#123456' );
		wp_trash_post( $id );
		$this->assertSame( 'leitvia_studio_token_set_status', Compiler::activate( $id )->get_error_code() );
	}

	/**
	 * Without a valid contract nothing is activated.
	 */
	public function test_no_contract(): void {
		$id = self::set_with_accent( '#123456' );
		add_filter( 'leitvia_studio_contract_path', static fn(): array => array( '/nonexistent/leitvia-contract.json' ) );
		\LeitviaStudio\Plugin::forget_contract();
		$this->assertSame( 'leitvia_studio_no_contract', Compiler::activate( $id )->get_error_code() );
	}

	/**
	 * A top-level group this version does not read warns with the group and the version of Studio and holds nothing
	 * back; the known groups, size and keys from $ give no such warning.
	 */
	public function test_unknown_group_warns_with_version(): void {
		$id  = self::set_with_accent( '#123456' );
		$doc = json_decode( get_post_meta( $id, Token_Sets::META, true ), true );
		$this->assertSame( array(), wp_list_filter( Compiler::check( $doc + array( '$description' => 'Set' ) ), array( 'code' => 'leitvia_studio_dtcg_unknown_group' ) ) );

		$doc['lineHeight'] = array(
			'body' => array(
				'$type'  => 'dimension',
				'$value' => '1.5rem',
			),
		);
		update_post_meta( $id, Token_Sets::META, wp_slash( wp_json_encode( $doc ) ) );
		$found = array_values( wp_list_filter( Compiler::check( $doc ), array( 'code' => 'leitvia_studio_dtcg_unknown_group' ) ) );
		$this->assertCount( 1, $found );
		$this->assertSame( 'warning', $found[0]['severity'] );
		$this->assertSame(
			array(
				'group'   => 'lineHeight',
				'version' => LEITVIA_STUDIO_VERSION,
			),
			$found[0]['data']
		);
		$this->assertStringContainsString( 'lineHeight', $found[0]['message'] );
		$this->assertStringContainsString( LEITVIA_STUDIO_VERSION, $found[0]['message'] );
		$this->assertTrue( Compiler::activate( $id ) );
	}

	/**
	 * The warning font_not_bundled names the bundled family closest to a misspelled or shortened name as data.suggestion, and
	 * none for a name far from every bundled family.
	 */
	public function test_font_not_bundled_suggests_a_bundled_family(): void {
		$doc        = json_decode( get_post_meta( self::set_with_accent( '#123456' ), Token_Sets::META, true ), true );
		$suggestion = static function ( string $name ) use ( $doc ) {
			$doc['fontFamily']['mono']['$value'] = array( $name, 'monospace' );
			$found                               = array_values( wp_list_filter( Compiler::check( $doc ), array( 'code' => 'font_not_bundled' ) ) );
			return $found[0]['data']['suggestion'] ?? null;
		};
		$this->assertSame( 'Libre Franklin', $suggestion( 'Libre Frankin' ) );
		$this->assertSame( 'Libre Franklin', $suggestion( 'Libre' ) );
		$this->assertNull( $suggestion( 'Comic Neue' ) );
	}

	/**
	 * A token set without an accent font is not warned about: the accent role takes the heading font with its faces, and
	 * a family that names another preset by its variable has its faces there.
	 */
	public function test_accent_role_without_a_font_is_no_warning(): void {
		$doc = json_decode( get_post_meta( self::set_with_accent( '#123456' ), Token_Sets::META, true ), true );
		unset( $doc['fontFamily']['accent'] );
		$this->assertSame( array(), wp_list_filter( Compiler::check( $doc ), array( 'code' => 'font_not_bundled' ) ) );
		$doc['fontFamily']['accent'] = array(
			'$type'  => 'fontFamily',
			'$value' => 'var(--wp--preset--font-family--heading)',
		);
		$this->assertSame( array(), wp_list_filter( Compiler::check( $doc ), array( 'code' => 'font_not_bundled' ) ) );
	}

	/**
	 * A check with an error blocks activation; warnings do not.
	 */
	public function test_checks_block_activation(): void {
		$id                                  = self::set_with_accent( '#123456' );
		$doc                                 = json_decode( get_post_meta( $id, Token_Sets::META, true ), true );
		$doc['fontFamily']['mono']['$value'] = array( 'Comic Neue', 'monospace' );
		update_post_meta( $id, Token_Sets::META, wp_slash( wp_json_encode( $doc ) ) );
		$this->assertSame( 'font_not_bundled', Compiler::check( $doc )[0]['code'] );
		$this->assertTrue( Compiler::activate( $id ) );

		// An add-on that ships the font adds its faces; the token set then gets them instead of the warning.
		$face = array(
			'fontFamily' => 'Comic Neue',
			'src'        => array( content_url( 'plugins/my-addon/comic-neue.woff2' ) ),
		);
		add_filter( 'leitvia_studio_bundled_fonts', static fn( array $fonts ): array => $fonts + array( 'comic neue' => array( $face ) ) );
		$this->assertSame( array(), Compiler::check( $doc ) );
		$mono = array_column( \LeitviaStudio\Tokens\Dtcg::to_settings( $doc, leitvia_studio_contract() )['typography']['fontFamilies']['theme'], null, 'slug' )['mono'];
		$this->assertSame( array( $face ), $mono['fontFace'] );
		remove_all_filters( 'leitvia_studio_bundled_fonts' );

		// A family in the Font Library counts as well, with the URL of its file on this site.
		$family = self::factory()->post->create(
			array(
				'post_type'    => 'wp_font_family',
				'post_name'    => 'comic-neue',
				'post_status'  => 'publish',
				'post_content' => wp_slash( wp_json_encode( array( 'fontFamily' => '"Comic Neue", sans-serif' ) ) ),
			)
		);
		self::factory()->post->create(
			array(
				'post_type'    => 'wp_font_face',
				'post_parent'  => $family,
				'post_status'  => 'publish',
				'post_content' => wp_slash(
					wp_json_encode(
						array(
							'fontFamily' => 'Comic Neue',
							'fontWeight' => '400',
							'src'        => content_url( 'uploads/fonts/comic-neue.woff2' ),
						)
					)
				),
			)
		);
		$this->assertSame( array(), Compiler::check( $doc ) );
		$mono = array_column( \LeitviaStudio\Tokens\Dtcg::to_settings( $doc, leitvia_studio_contract() )['typography']['fontFamilies']['theme'], null, 'slug' )['mono'];
		$this->assertSame( array( content_url( 'uploads/fonts/comic-neue.woff2' ) ), $mono['fontFace'][0]['src'] );
		wp_delete_post( $family, true );

		add_action(
			'leitvia_studio_init',
			static function ( $studio ): void {
				$studio->registry( 'checks' )->register(
					'leitvia/test-fail',
					array(
						'label'    => 'Fail',
						'scope'    => 'token_set',
						'callback' => static fn(): array => array(
							array(
								'code'     => 'test',
								'severity' => 'error',
								'message'  => 'Failed.',
							),
						),
					),
					'leitvia-studio'
				);
			},
			99
		);
		leitvia_studio()->reset_for_tests();
		$error = Compiler::activate( $id );
		$this->assertSame( 'leitvia_studio_token_set_invalid', $error->get_error_code() );
		$this->assertSame( 'test', $error->get_error_data()['findings'][0]['code'] );
	}

	/**
	 * A font Studio ships (assets/fonts/fonts.json) is bundled: no warning, and its faces point to this site.
	 */
	public function test_studio_font_libre_franklin_is_bundled(): void {
		$id                                     = self::set_with_accent( '#123456' );
		$doc                                    = json_decode( get_post_meta( $id, Token_Sets::META, true ), true );
		$doc['fontFamily']['heading']['$value'] = array( 'Libre Franklin', 'Arial', 'sans-serif' );
		$this->assertSame( array(), Compiler::check( $doc ) );
		$heading = array_column( \LeitviaStudio\Tokens\Dtcg::to_settings( $doc, leitvia_studio_contract() )['typography']['fontFamilies']['theme'], null, 'slug' )['heading'];
		$this->assertSame( 'Libre Franklin', $heading['fontFace'][0]['fontFamily'] );
		$this->assertSame( '100 900', $heading['fontFace'][0]['fontWeight'] );
		$this->assertStringStartsWith( plugins_url( 'assets/fonts/libre-franklin/', LEITVIA_STUDIO_FILE ), $heading['fontFace'][0]['src'][0] );
		$this->assertFileExists( dirname( LEITVIA_STUDIO_FILE ) . '/assets/fonts/libre-franklin/libre-franklin-latin-wght-normal.woff2' );
		$this->assertSame( array( 'italic', 'normal' ), array_column( $heading['fontFace'], 'fontStyle' ) );
		$this->assertFileExists( dirname( LEITVIA_STUDIO_FILE ) . '/assets/fonts/libre-franklin/libre-franklin-latin-wght-italic.woff2' );
	}

	/**
	 * Young Serif ships with Studio for token sets, like Libre Franklin; it has no italic cut.
	 */
	public function test_studio_font_young_serif_is_bundled(): void {
		$id                                     = self::set_with_accent( '#123456' );
		$doc                                    = json_decode( get_post_meta( $id, Token_Sets::META, true ), true );
		$doc['fontFamily']['heading']['$value'] = array( 'Young Serif', 'Georgia', 'serif' );
		// Bundled, but without an italic cut: only that warning.
		$this->assertSame( array( 'font_no_italic' ), array_column( Compiler::check( $doc ), 'code' ) );
		$heading = array_column( \LeitviaStudio\Tokens\Dtcg::to_settings( $doc, leitvia_studio_contract() )['typography']['fontFamilies']['theme'], null, 'slug' )['heading'];
		$this->assertSame( 'Young Serif', $heading['fontFace'][0]['fontFamily'] );
		$this->assertStringStartsWith( plugins_url( 'assets/fonts/young-serif/', LEITVIA_STUDIO_FILE ), $heading['fontFace'][0]['src'][0] );
		$this->assertFileExists( dirname( LEITVIA_STUDIO_FILE ) . '/assets/fonts/young-serif/young-serif-latin-400-normal.woff2' );
	}

	/**
	 * The REST route activates for theme editors only.
	 */
	public function test_rest_activate(): void {
		$id       = self::set_with_accent( '#123456' );
		$response = rest_do_request( new WP_REST_Request( 'POST', "/leitvia-studio/v1/token-sets/$id/activate" ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $id, $response->get_data()['active'] );
		$this->assertArrayHasKey( 'palette', $response->get_data()['settings']['color'] );

		$doc = json_decode( get_post_meta( $id, Token_Sets::META, true ), true );
		unset( $doc['color']['focus'] );
		update_post_meta( $id, Token_Sets::META, wp_slash( wp_json_encode( $doc ) ) );
		$response = rest_do_request( new WP_REST_Request( 'POST', "/leitvia-studio/v1/token-sets/$id/activate" ) );
		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( 'leitvia_studio_dtcg_missing_role', $response->get_data()['data']['findings'][0]['code'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'POST', "/leitvia-studio/v1/token-sets/$id/activate" ) )->get_status() );
	}

	/**
	 * Deleting the active set drops the active marker and the hash; other deletions leave them.
	 */
	public function test_deleting_the_active_set_forgets_it(): void {
		$id    = self::set_with_accent( '#123456' );
		$other = self::set_with_accent( '#123456' );
		$this->assertTrue( Compiler::activate( $id ) );
		wp_delete_post( $other, true );
		$this->assertSame( $id, (int) get_option( Compiler::ACTIVE_OPTION ) );
		wp_delete_post( $id, true );
		$this->assertFalse( get_option( Compiler::ACTIVE_OPTION ) );
		$this->assertFalse( get_option( Compiler::HASH_OPTION ) );
	}

	/**
	 * Edit links of token sets, as on the core revisions screen, lead to the Studio editor.
	 */
	public function test_edit_link(): void {
		$id = self::set_with_accent( '#123456' );
		$this->assertSame( admin_url( "admin.php?page=leitvia-studio&amp;tab=tokens&amp;set=$id" ), get_edit_post_link( $id ) );
		$this->assertSame( admin_url( "admin.php?page=leitvia-studio&tab=tokens&set=$id" ), get_edit_post_link( $id, 'raw' ) );
		$post = self::factory()->post->create();
		$this->assertStringContainsString( 'post.php?post=' . $post, (string) get_edit_post_link( $post, 'raw' ) );
	}

	/**
	 * The check route reports errors, warnings and the compiled settings without activating.
	 */
	public function test_rest_check(): void {
		$id       = self::set_with_accent( '#2f5d50' );
		$response = rest_do_request( new WP_REST_Request( 'GET', "/leitvia-studio/v1/token-sets/$id/check" ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['valid'] );
		$this->assertSame( array(), wp_list_filter( $response->get_data()['findings'], array( 'severity' => 'error' ) ) );
		$this->assertSame( '#2f5d50', array_values( wp_list_filter( $response->get_data()['settings']['color']['palette']['theme'], array( 'slug' => 'accent' ) ) )[0]['color'] );
		$this->assertFalse( get_option( Compiler::ACTIVE_OPTION ) );

		$id   = self::set_with_accent( '#9ab8ae' );
		$data = rest_do_request( new WP_REST_Request( 'GET', "/leitvia-studio/v1/token-sets/$id/check" ) )->get_data();
		$this->assertFalse( $data['valid'] );
		$this->assertSame( 'contrast', $data['findings'][0]['code'] );
		$this->assertSame( array( 'accent', 'surface' ), array( $data['findings'][0]['data']['fg'], $data['findings'][0]['data']['bg'] ) );

		$doc = json_decode( get_post_meta( $id, Token_Sets::META, true ), true );
		unset( $doc['color']['focus'] );
		update_post_meta( $id, Token_Sets::META, wp_slash( wp_json_encode( $doc ) ) );
		$data = rest_do_request( new WP_REST_Request( 'GET', "/leitvia-studio/v1/token-sets/$id/check" ) )->get_data();
		$this->assertFalse( $data['valid'] );
		$this->assertNull( $data['settings'] );
		$this->assertSame( 'leitvia_studio_dtcg_missing_role', $data['findings'][0]['code'] );

		$this->assertSame( 404, rest_do_request( new WP_REST_Request( 'GET', '/leitvia-studio/v1/token-sets/999999/check' ) )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', "/leitvia-studio/v1/token-sets/$id/check" ) )->get_status() );
	}

	/**
	 * An extra surface on which accent falls below 4.5:1 gets a warning, and once the set is active its blocks get the
	 * class has-ink-links so the theme draws their links in ink; a surface that carries accent stays as it is.
	 */
	public function test_weak_extra_surface_turns_links_ink(): void {
		$id                                   = self::set_with_accent( '#2f5d50' );
		$doc                                  = Compiler::document( $id );
		$color                                = static fn( string $hex ): array => array(
			'$type'  => 'color',
			'$value' => array(
				'colorSpace' => 'srgb',
				'components' => array( 0, 0, 0 ),
				'hex'        => $hex,
			),
		);
		$doc['color']['ink']['$value']['hex'] = '#1c1a17';
		$doc['color']['surface-extra']        = array(
			'mint' => $color( '#dff5ea' ),
			'sage' => $color( '#8fb3a8' ),
		);
		$warnings                             = wp_list_filter( Compiler::check( $doc ), array( 'code' => 'accent_on_extra' ) );
		$this->assertSame( array( 'surface-extra-sage' ), array_values( array_map( static fn( array $f ): string => $f['data']['slug'], $warnings ) ) );
		$this->assertSame( 'warning', array_values( $warnings )[0]['severity'] );

		update_post_meta( $id, Token_Sets::META, wp_slash( wp_json_encode( $doc ) ) );
		$this->assertTrue( Compiler::activate( $id ) );
		WP_Theme_JSON_Resolver::clean_cached_data();
		Compiler::forget_weak();
		$this->assertSame( array( 'surface-extra-sage' ), Compiler::weak_surfaces() );
		$group = static fn( string $slug ): string => do_blocks( '<!-- wp:group {"backgroundColor":"' . $slug . '"} --><div class="wp-block-group has-' . $slug . '-background-color has-background"><!-- wp:paragraph --><p><a href="/x/">Link</a></p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
		$this->assertStringContainsString( Compiler::INK_LINKS, $group( 'surface-extra-sage' ) );
		$this->assertStringNotContainsString( Compiler::INK_LINKS, $group( 'surface-extra-mint' ) );
		Compiler::forget_weak();
	}

	/**
	 * Creates a set from the theme with a different accent color.
	 *
	 * @param string $hex Accent color.
	 */
	private static function set_with_accent( string $hex ): int {
		$id                               = Token_Sets::create_from_active_theme( 'Test' );
		$doc                              = json_decode( get_post_meta( $id, Token_Sets::META, true ), true );
		$doc['color']['accent']['$value'] = array(
			'colorSpace' => 'srgb',
			'components' => array( 0, 0, 0 ),
			'hex'        => $hex,
		);
		update_post_meta( $id, Token_Sets::META, wp_slash( wp_json_encode( $doc ) ) );
		return $id;
	}
}
