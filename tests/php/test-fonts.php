<?php
/**
 * Font tests: the fonts of theme and font library, pairs, the presets heading and body in Look, draft and global styles,
 * the routes and the abilities leitvia/list-fonts and leitvia/install-font.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Setup\Draft;
use LeitviaStudio\Tokens\Compiler;
use LeitviaStudio\Tokens\Fonts;
use LeitviaStudio\Tokens\Look;
use LeitviaStudio\Tokens\Token_Sets;

/**
 * Fonts on the Leitvia theme; the collection google-fonts and the font files come from a mocked HTTP layer.
 */
class Test_Fonts extends WP_UnitTestCase {

	/**
	 * Address the mocked collection names for each face.
	 */
	private const FILE = 'https://fonts.gstatic.com/s/loremsans/v1/';

	/**
	 * Addresses requested over HTTP.
	 *
	 * @var list<string>
	 */
	private array $requests = array();

	/**
	 * Whether the mocked HTTP layer answers as if offline.
	 *
	 * @var bool
	 */
	private bool $offline = false;

	/**
	 * Leitvia theme, an administrator, the mocked HTTP layer and a fresh collection cache.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		wp_clean_theme_json_cache();
		leitvia_studio()->reset_for_tests();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'pre_http_request', array( $this, 'http' ), 10, 3 );
		self::forget_collection();
	}

	/**
	 * Removes installed families with their files and the filter.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'http' ), 10 );
		foreach ( get_posts(
			array(
				'post_type'   => 'wp_font_family',
				'post_status' => 'any',
				'numberposts' => -1,
			)
		) as $post ) {
			wp_delete_post( $post->ID, true );
		}
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	/**
	 * Deletes the transients URL collections keep their data in.
	 */
	private static function forget_collection(): void {
		global $wpdb;
		// The key holds a hash of the address; deleting by prefix keeps the test independent of it.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%wp_font_collection_url_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test cleanup.
		wp_cache_flush();
		// The collection object keeps the data or error of its first load for the request, here for every test after it.
		if ( WP_Font_Library::get_instance()->get_font_collection( Fonts::COLLECTION ) ) {
			wp_unregister_font_collection( Fonts::COLLECTION );
		}
		_wp_register_default_font_collections();
	}

	/**
	 * Filter pre_http_request: the collection from s.w.org with one family, the font files from fonts.gstatic.com as a
	 * real woff2 of the theme, written into the stream file as download_url() expects.
	 *
	 * @param false|array<string, mixed> $response Response so far.
	 * @param array<string, mixed>       $args     Request arguments.
	 * @param string                     $url      Address.
	 * @return array<string, mixed>|WP_Error
	 */
	public function http( $response, array $args, string $url ) {
		$this->requests[] = $url;
		if ( $this->offline ) {
			return new WP_Error( 'http_request_failed', 'offline' );
		}
		if ( str_starts_with( $url, self::FILE ) ) {
			$body = (string) file_get_contents( get_theme_file_path( 'assets/fonts/inter-tight/inter-tight-latin-normal.woff2' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
			if ( ! empty( $args['stream'] ) ) {
				file_put_contents( (string) $args['filename'], $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
			}
			return self::answer( $body );
		}
		if ( str_contains( $url, 's.w.org' ) ) {
			$face = static fn( string $style, string $weight ): array => array(
				'fontFamily' => 'Lorem Sans',
				'fontStyle'  => $style,
				'fontWeight' => $weight,
				'src'        => self::FILE . $style . '-' . $weight . '.woff2',
			);
			return self::answer(
				(string) wp_json_encode(
					array(
						'name'          => 'Google Fonts',
						'font_families' => array(
							array(
								'font_family_settings' => array(
									'name'       => 'Lorem Sans',
									'slug'       => 'lorem-sans',
									'fontFamily' => '"Lorem Sans", sans-serif',
									'preview'    => 'https://s.w.org/images/fonts/lorem-sans.svg',
									'fontFace'   => array( $face( 'normal', '300' ), $face( 'normal', '400' ), $face( 'normal', '600' ), $face( 'normal', '700' ), $face( 'italic', '400' ), $face( 'italic', '700' ) ),
								),
								'categories'           => array( 'sans-serif' ),
							),
						),
					)
				)
			);
		}
		return $response;
	}

	/**
	 * A 200 response with a body.
	 *
	 * @param string $body Body.
	 * @return array<string, mixed>
	 */
	private static function answer( string $body ): array {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Font family preset of a theme.json piece by slug, from a list or any origin.
	 *
	 * @param array<string, mixed> $data Theme.json data.
	 * @param string               $slug Preset slug.
	 * @return array<string, mixed>|null
	 */
	private static function preset( array $data, string $slug ): ?array {
		$families = (array) ( $data['settings']['typography']['fontFamilies'] ?? array() );
		$lists    = array_is_list( $families ) ? array( $families ) : array_values( $families );
		$found    = null;
		foreach ( $lists as $list ) {
			foreach ( (array) $list as $family ) {
				$found = ( $family['slug'] ?? null ) === $slug ? $family : $found;
			}
		}
		return $found;
	}

	/**
	 * The theme brings Newsreader, Inter Tight, IBM Plex Sans and IBM Plex Mono with their local files; the pairs name
	 * only fonts that exist.
	 */
	public function test_all_lists_the_theme_fonts_with_local_files(): void {
		$fonts = Fonts::all();
		foreach ( array( 'newsreader', 'inter-tight', 'ibm-plex-sans', 'ibm-plex-mono' ) as $slug ) {
			$this->assertArrayHasKey( $slug, $fonts );
			$this->assertSame( 'theme', $fonts[ $slug ]['source'] );
		}
		$this->assertSame( 'Inter Tight', $fonts['inter-tight']['name'] );
		$this->assertStringStartsWith( '"Inter Tight"', $fonts['inter-tight']['family'] );
		$client = array_column( Fonts::client(), null, 'slug' );
		foreach ( $client['newsreader']['faces'] as $face ) {
			$this->assertStringStartsWith( get_theme_file_uri( 'assets/fonts/newsreader/' ), $face['src'] );
			$this->assertSame( 'Newsreader', $face['family'] );
		}
		$this->assertContains(
			array(
				'heading' => 'newsreader',
				'body'    => 'inter-tight',
			),
			Fonts::pairs()
		);
		foreach ( Fonts::pairs() as $pair ) {
			$this->assertArrayHasKey( $pair['heading'], $fonts );
			$this->assertArrayHasKey( $pair['body'], $fonts );
		}
		$this->assertSame( array(), $this->requests, 'Listing fonts contacts no host.' );
	}

	/**
	 * Heading and body lie over the variations as the presets heading and body; the other presets stay; an unknown
	 * font is refused with its field.
	 */
	public function test_look_sets_heading_and_body(): void {
		$data = Look::theme_json(
			array(
				'variation'  => 'corporate-light',
				'typography' => 'swiss',
				'heading'    => 'newsreader',
				'body'       => 'ibm-plex-sans',
			)
		);
		$this->assertIsArray( $data );
		$this->assertStringStartsWith( 'Newsreader', self::preset( $data, 'heading' )['fontFamily'] );
		$this->assertStringStartsWith( '"IBM Plex Sans"', self::preset( $data, 'body' )['fontFamily'] );
		$this->assertNotEmpty( self::preset( $data, 'heading' )['fontFace'] );
		$this->assertNotNull( self::preset( $data, 'mono' ), 'Other presets of the variation stay.' );

		$only = Look::theme_json( array( 'heading' => 'inter-tight' ) );
		$this->assertSame( array( 'heading' ), array_column( $only['settings']['typography']['fontFamilies'], 'slug' ) );

		$error = Look::theme_json(
			array(
				'variation' => 'corporate-light',
				'body'      => 'comic-sans',
			)
		);
		$this->assertWPError( $error );
		$this->assertSame( 'leitvia_font_unknown', $error->get_error_code() );
		$this->assertSame( 'body', $error->get_error_data()['field'] );
	}

	/**
	 * Fonts::apply() replaces the preset in the origin that holds it and adds it to custom otherwise.
	 */
	public function test_apply_keeps_origins(): void {
		$font     = Fonts::get( 'inter-tight' );
		$data     = Fonts::apply(
			array(
				'settings' => array(
					'typography' => array(
						'fontFamilies' => array(
							'theme'  => array(
								array(
									'slug'       => 'heading',
									'fontFamily' => 'Georgia',
								),
								array(
									'slug'       => 'mono',
									'fontFamily' => 'monospace',
								),
							),
							'custom' => array(
								array(
									'slug'       => 'lora',
									'fontFamily' => 'Lora',
								),
							),
						),
					),
				),
			),
			array(
				'heading' => $font,
				'body'    => $font,
			)
		);
		$families = $data['settings']['typography']['fontFamilies'];
		$this->assertSame( array( 'heading', 'mono' ), array_column( $families['theme'], 'slug' ) );
		$this->assertSame( $font['family'], $families['theme'][0]['fontFamily'] );
		$this->assertSame( array( 'lora', 'body' ), array_column( $families['custom'], 'slug' ) );
	}

	/**
	 * The draft keeps fonts of the site only; the draft preview route refuses an unknown font with its field.
	 */
	public function test_draft_takes_known_fonts_only(): void {
		$look = Draft::sanitize(
			array(
				'look' => array(
					'heading' => 'newsreader',
					'body'    => '<script>',
				),
			)
		)['look'];
		$this->assertSame( 'newsreader', $look['heading'] );
		$this->assertSame( '', $look['body'] );
		$this->assertSame( '', Draft::defaults()['look']['heading'] );
		$this->assertSame( '', Draft::defaults()['look']['body'] );
	}

	/**
	 * POST fonts writes the presets into the global styles of the user, which the global settings and current() then
	 * name; GET answers with fonts, pairs and current. A subscriber gets 403.
	 */
	public function test_route_saves_into_global_styles(): void {
		do_action( 'rest_api_init' );
		$request = new WP_REST_Request( 'POST', '/leitvia-studio/v1/fonts' );
		$request->set_body_params(
			array(
				'heading' => 'ibm-plex-mono',
				'body'    => 'inter-tight',
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame(
			array(
				'heading' => 'ibm-plex-mono',
				'body'    => 'inter-tight',
				'accent'  => '',
			),
			$response->get_data()['current']
		);
		$post = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() );
		$this->assertStringContainsString( 'IBM Plex Mono', (string) $post['post_content'] );
		$this->assertSame( 'ibm-plex-mono', Fonts::current()['heading'] );

		$unknown = new WP_REST_Request( 'POST', '/leitvia-studio/v1/fonts' );
		$unknown->set_body_params( array( 'heading' => 'comic-sans' ) );
		$this->assertSame( 400, rest_do_request( $unknown )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/leitvia-studio/v1/fonts' ) )->get_status() );
	}

	/**
	 * The faces to install: regular, semibold, bold and regular italic; a variable face counts for its range.
	 */
	public function test_pick_takes_the_wanted_faces(): void {
		$face  = static fn( string $style, string $weight ): array => array(
			'fontStyle'  => $style,
			'fontWeight' => $weight,
		);
		$picks = Fonts::pick( array( $face( 'normal', '300' ), $face( 'normal', '400' ), $face( 'normal', '700' ), $face( 'italic', '400' ), $face( 'italic', '700' ) ) );
		$this->assertSame( array( '400', '700', '400' ), array_column( $picks, 'fontWeight' ) );
		$this->assertSame( array( $face( 'normal', '100 900' ) ), Fonts::pick( array( $face( 'normal', '100 900' ) ) ) );
		$this->assertSame( array( $face( 'normal', '900' ) ), Fonts::pick( array( $face( 'italic', '900' ), $face( 'normal', '900' ) ) ), 'Without a wanted face the first upright one.' );
	}

	/**
	 * Fonts::install() adds the family to the font library with four faces whose files lie in the fonts folder of the site;
	 * nothing points to Google afterwards. A second install returns the same font without a download.
	 */
	public function test_install_downloads_into_the_font_library(): void {
		$found = Fonts::search( 'lorem' );
		$this->assertSame( 'lorem-sans', $found[0]['slug'] );
		$this->assertFalse( $found[0]['installed'] );
		$this->assertSame( array(), Fonts::search( 'nothing like this' ) );

		$font = Fonts::install( 'lorem-sans' );
		$this->assertIsArray( $font, is_wp_error( $font ) ? $font->get_error_message() : '' );
		$this->assertSame( 'library', $font['source'] );
		$this->assertCount( 4, $font['faces'] );
		$fonts = wp_get_font_dir()['baseurl'];
		foreach ( $font['faces'] as $face ) {
			$this->assertStringStartsWith( $fonts, (string) $face['src'] );
			$this->assertStringNotContainsString( 'gstatic', wp_json_encode( $face ) );
		}
		$this->assertCount( 4, preg_grep( '#^' . preg_quote( self::FILE, '#' ) . '#', $this->requests ) );
		$this->assertTrue( Fonts::search( 'lorem' )[0]['installed'] );

		$this->requests = array();
		$this->assertSame( $font['slug'], Fonts::install( 'lorem-sans' )['slug'] );
		$this->assertSame( array(), $this->requests );

		// The new font goes into the look like a theme font.
		$data = Look::theme_json( array( 'heading' => 'lorem-sans' ) );
		$this->assertSame( '"Lorem Sans", sans-serif', self::preset( $data, 'heading' )['fontFamily'] );
	}

	/**
	 * A family left without faces by an install that broke off is completed, not refused as a duplicate.
	 */
	public function test_install_completes_a_family_without_faces(): void {
		$left = self::factory()->post->create(
			array(
				'post_type'    => 'wp_font_family',
				'post_name'    => 'lorem-sans',
				'post_title'   => 'Lorem Sans',
				'post_status'  => 'publish',
				'post_content' => '{"fontFamily":"\"Lorem Sans\", sans-serif"}',
			)
		);
		$this->assertNull( Fonts::get( 'lorem-sans' ) );
		$font = Fonts::install( 'lorem-sans' );
		$this->assertIsArray( $font, is_wp_error( $font ) ? $font->get_error_message() : '' );
		$this->assertCount( 4, $font['faces'] );
		$this->assertCount( 1, get_posts( array( 'post_type' => 'wp_font_family' ) ) );
		$this->assertSame( $left, get_posts( array( 'post_type' => 'wp_font_family' ) )[0]->ID );
	}

	/**
	 * Readable errors: offline, an unknown family, a user who may not change the design.
	 */
	public function test_install_errors(): void {
		$this->offline = true;
		$offline       = Fonts::install( 'lorem-sans' );
		$this->assertWPError( $offline );
		$this->assertSame( 'leitvia_font_offline', $offline->get_error_code() );
		$this->offline = false;
		self::forget_collection();

		$this->assertSame( 'leitvia_font_unknown', Fonts::install( 'no-such-font' )->get_error_code() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$forbidden = Fonts::install( 'lorem-sans' );
		$this->assertSame( 'leitvia_font_forbidden', $forbidden->get_error_code() );
		$this->assertSame( 403, $forbidden->get_error_data()['status'] );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'wp_font_family' ) ) );
	}

	/**
	 * The abilities: list-fonts reads (with search the collection), install-font is open world and needs
	 * edit_theme_options; set-variation takes heading and body.
	 */
	public function test_abilities(): void {
		foreach ( wp_get_abilities() as $ability ) {
			if ( 'leitvia' === $ability->get_category() ) {
				wp_unregister_ability( $ability->get_name() );
			}
		}
		if ( wp_has_ability_category( 'leitvia' ) ) {
			wp_unregister_ability_category( 'leitvia' );
		}
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );

		$list = wp_get_ability( 'leitvia/list-fonts' );
		$this->assertTrue( $list->get_meta()['annotations']['readonly'] );
		$result = $list->execute( array() );
		$this->assertContains( 'inter-tight', array_column( $result['fonts'], 'slug' ) );
		$this->assertArrayNotHasKey( 'faces', $result['fonts'][0] );
		$this->assertArrayNotHasKey( 'collection', $result );
		$this->assertSame( 'lorem-sans', $list->execute( array( 'search' => 'Lorem' ) )['collection'][0]['slug'] );

		$install = wp_get_ability( 'leitvia/install-font' );
		$this->assertFalse( $install->get_meta()['annotations']['readonly'] );
		$this->assertTrue( $install->get_meta()['annotations']['openWorldHint'] );
		$this->assertSame( 'lorem-sans', $install->execute( array( 'slug' => 'lorem-sans' ) )['slug'] );

		$schema = wp_get_ability( 'leitvia/set-variation' )->get_input_schema()['properties'];
		$this->assertArrayHasKey( 'heading', $schema );
		$this->assertArrayHasKey( 'body', $schema );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( $install->check_permissions( array( 'slug' => 'lorem-sans' ) ) );
	}

	/**
	 * An agent proposes a font: it waits in a change package and installs when a person applies the package; an
	 * unknown slug is refused at once. A font the site has comes back as it is, also for an agent.
	 */
	public function test_agent_proposes_a_font_in_a_package(): void {
		$admin = get_current_user_id();
		foreach ( wp_get_abilities() as $ability ) {
			if ( 'leitvia' === $ability->get_category() ) {
				wp_unregister_ability( $ability->get_name() );
			}
		}
		if ( wp_has_ability_category( 'leitvia' ) ) {
			wp_unregister_ability_category( 'leitvia' );
		}
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
		$install = wp_get_ability( 'leitvia/install-font' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => \LeitviaStudio\Gateway\Gateway::ROLE ) ) );
		$this->assertSame( 'leitvia_font_unknown', $install->execute( array( 'slug' => 'no-such-font' ) )->get_error_code() );
		$result = $install->execute( array( 'slug' => 'lorem-sans' ) );
		$this->assertIsArray( $result, $result instanceof WP_Error ? $result->get_error_message() : '' );
		$this->assertSame( 'package', $result['mode'] );
		$this->assertNull( Fonts::get( 'lorem-sans' ), 'nothing installed before a person decides' );

		wp_set_current_user( $admin );
		$this->assertIsArray( \LeitviaStudio\Gateway\Packages::apply( (int) $result['package'] ) );
		$this->assertSame( 'lorem-sans', Fonts::get( 'lorem-sans' )['slug'] ?? null );

		wp_set_current_user( self::factory()->user->create( array( 'role' => \LeitviaStudio\Gateway\Gateway::ROLE ) ) );
		$this->assertSame( 'lorem-sans', $install->execute( array( 'slug' => 'lorem-sans' ) )['slug'] );
	}

	/**
	 * Install-font with role sets the font where the site keeps its fonts: in the active token set, which stays free of
	 * drift. An agent's role waits in the package like the font and is set when a person applies it.
	 */
	public function test_role_sets_the_font_in_the_active_token_set(): void {
		$admin = get_current_user_id();
		foreach ( wp_get_abilities() as $ability ) {
			if ( 'leitvia' === $ability->get_category() ) {
				wp_unregister_ability( $ability->get_name() );
			}
		}
		if ( wp_has_ability_category( 'leitvia' ) ) {
			wp_unregister_ability_category( 'leitvia' );
		}
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
		$install = wp_get_ability( 'leitvia/install-font' );
		$set     = Token_Sets::create_from_active_theme( 'Brand' );
		$this->assertIsInt( $set );
		$this->assertTrue( Compiler::activate( $set ) );

		$result = $install->execute(
			array(
				'slug' => 'lorem-sans',
				'role' => 'heading',
			)
		);
		$this->assertSame( 'heading', $result['role'] ?? null, (string) wp_json_encode( $result instanceof WP_Error ? $result->get_error_message() : $result ) );
		$this->assertSame( 'lorem-sans', Fonts::current()['heading'] );
		$this->assertSame( '"Lorem Sans", sans-serif', Compiler::document( $set )['fontFamily']['heading']['$value'] );
		$this->assertFalse( Compiler::drift(), 'the token set and the site stay alike' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		$result = $install->execute(
			array(
				'slug' => 'lorem-sans',
				'role' => 'body',
			)
		);
		$this->assertSame( 'package', $result['mode'] ?? null, (string) wp_json_encode( $result instanceof WP_Error ? $result->get_error_message() : $result ) );
		$this->assertNotSame( 'lorem-sans', Fonts::current()['body'], 'nothing changes before a person decides' );
		wp_set_current_user( $admin );
		$this->assertIsArray( Packages::apply( (int) $result['package'] ) );
		$this->assertSame( 'lorem-sans', Fonts::current()['body'] );
		$this->assertSame( array( 'lorem-sans:body' ), get_option( \LeitviaStudio\Gateway\Abilities\Fonts::REQUESTS ) );
	}
}
