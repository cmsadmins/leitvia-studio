<?php
/**
 * Draft preview of the setup assistant.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Admin\Settings;
use LeitviaStudio\Setup\Draft;

/**
 * Whole recipe pages in the real theme with the draft of one user: template of the frame, header and footer of the
 * recipe, marked sections, look and identity of the draft for the request only, escaped values, no foreign hosts, and
 * no draft content for anyone but its user.
 */
class Test_Setup_Preview extends WP_UnitTestCase {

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
	}

	/**
	 * Draft preview request of a page of leitvia/company with the key of a user and a valid nonce.
	 *
	 * @param string                $page  Page slug or __front.
	 * @param int                   $user  User of the key; the administrator by default.
	 * @param array<string, string> $query Parameters that replace the defaults.
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	private function preview( string $page, int $user = 0, array $query = array() ): array {
		return leitvia_studio_tests_preview(
			$query + array(
				'draft'      => Draft::key( $user ? $user : self::$admin ),
				'recipe'     => 'leitvia/company',
				'setup_page' => $page,
				'_wpnonce'   => wp_create_nonce( 'leitvia_studio_preview' ),
			)
		);
	}

	/**
	 * The home page shows the header pattern of the recipe, its six sections marked 0 to 5 with their pattern, and the
	 * footer, in this order; an add-on can add to the markup.
	 */
	public function test_draft_page_renders_header_sections_footer(): void {
		$markup   = static fn( string $markup, string $recipe, string $page ): string => 'leitvia/company' === $recipe && 'home' === $page ? $markup . '<!-- wp:paragraph --><p>Added by an add-on</p><!-- /wp:paragraph -->' : $markup;
		add_filter( 'leitvia_studio_setup_preview_markup', $markup, 10, 3 );
		$response = $this->preview( 'home' );
		remove_filter( 'leitvia_studio_setup_preview_markup', $markup, 10 );

		$this->assertSame( 200, $response['status'], $response['body'] );
		$body = $response['body'];
		$this->assertSame( 'noindex', $response['headers']['X-Robots-Tag'] );
		$this->assertSame( "frame-ancestors 'self'", $response['headers']['Content-Security-Policy'] );
		$this->assertStringContainsString( '<title>Preview: Home</title>', $body );

		preg_match_all( '/data-leitvia-section="(\d+)"/', $body, $numbers );
		$this->assertSame( array( '0', '1', '2', '3', '4', '5' ), array_values( array_unique( $numbers[1] ) ) );
		$this->assertMatchesRegularExpression( '/data-leitvia-section="0"[^>]*data-leitvia-pattern="leitvia\/hero-split-image"|data-leitvia-pattern="leitvia\/hero-split-image"[^>]*data-leitvia-section="0"/', $body );
		$this->assertMatchesRegularExpression( '/data-leitvia-pattern="leitvia\/cta-contact"/', $body );

		$header = strpos( $body, 'data-leitvia-section="header"' );
		$footer = strpos( $body, 'data-leitvia-section="footer"' );
		$this->assertIsInt( $header );
		$this->assertIsInt( $footer );
		$this->assertLessThan( strpos( $body, 'data-leitvia-section="0"' ), $header );
		$this->assertGreaterThan( strpos( $body, 'data-leitvia-section="5"' ), $footer );
		// The header is the pattern of the recipe (leitvia/header-default with site title), in a header element.
		$this->assertMatchesRegularExpression( '/<header[^>]*data-leitvia-section="header"/', $body );
		$this->assertStringContainsString( 'data-leitvia-field="site_name"', substr( $body, $header, (int) strpos( $body, 'data-leitvia-section="0"' ) - $header ) );
		$this->assertStringContainsString( 'Added by an add-on', $body );
		$this->assertStringNotContainsString( 'leitvia-studio:height', $body, 'the Lab script is not loaded' );
	}

	/**
	 * Each page renders in the template of its frame: imprint (frame contact) in page with its title as a heading of
	 * level 1, home (frame home) in page-landing, which has no title. Empty company details show their label.
	 */
	public function test_draft_page_uses_frame_template(): void {
		$imprint = $this->preview( 'imprint' );
		$this->assertSame( 200, $imprint['status'], $imprint['body'] );
		$this->assertMatchesRegularExpression( '/<h1[^>]*>Imprint<\/h1>/', $imprint['body'] );
		$this->assertStringContainsString( 'padding-top:var(--wp--preset--spacing--xl)', $imprint['body'] );
		$this->assertStringContainsString( '<title>Preview: Imprint</title>', $imprint['body'] );
		$this->assertMatchesRegularExpression( '/<span data-leitvia-field="organization_legal_form">\[Legal form\]<\/span>/', $imprint['body'] );
		$this->assertStringNotContainsString( '{organization_', $imprint['body'] );

		$home = $this->preview( 'home' );
		$this->assertDoesNotMatchRegularExpression( '/<h1[^>]*>Home<\/h1>/', $home['body'] );
		$this->assertMatchesRegularExpression( '/<main id="main"[^>]*style="margin-top:0"/', $home['body'] );

		$this->assertSame( 404, $this->preview( 'missing' )['status'] );
		$this->assertSame( 404, $this->preview( 'home', 0, array( 'recipe' => 'leitvia/unknown' ) )['status'] );
	}

	/**
	 * The accent of the draft is in the stylesheet of the response, not in the one of the site.
	 */
	public function test_draft_style_applies_look(): void {
		update_user_meta( self::$admin, Draft::META, array( 'look' => array( 'accent' => '#8a3b2e' ) ) );
		$response = $this->preview( 'home' );

		$this->assertSame( 200, $response['status'], $response['body'] );
		$this->assertMatchesRegularExpression( '/--wp--preset--color--accent:\s*#8a3b2e/', $response['body'] );
		$this->assertDoesNotMatchRegularExpression( '/--wp--preset--color--accent:\s*#8a3b2e/', wp_get_global_stylesheet() );
	}

	/**
	 * Name, tagline and company details with markup, quotes and & reach the page as text only: site title and the
	 * placeholders of the imprint escape them, nothing runs.
	 */
	public function test_draft_identity_is_escaped(): void {
		$attack = '<img src=x onerror=alert(1)>';
		update_user_meta(
			self::$admin,
			Draft::META,
			array(
				'identity' => array(
					'name'    => 'Tom & "Jerry" ' . $attack,
					'tagline' => '<script>alert(1)</script>Notes',
				),
			)
		);
		// A company detail that skipped the sanitizing of its field, so the escaping of the preview is what holds.
		$raw      = static fn(): array => array( 'organization_street' => $attack );
		add_filter( 'pre_option_' . Settings::OPTION, $raw, 5 );
		$response = $this->preview( 'imprint' );
		remove_filter( 'pre_option_' . Settings::OPTION, $raw, 5 );

		$this->assertSame( 200, $response['status'], $response['body'] );
		$body = $response['body'];
		$this->assertStringNotContainsString( '<img src=x', $body );
		$this->assertStringNotContainsString( '<script>alert(1)', $body );
		$this->assertStringContainsString( '<span data-leitvia-field="organization_street">&lt;img src=x onerror=alert(1)&gt;</span>', $body );
		$this->assertMatchesRegularExpression( '/<span data-leitvia-field="organization_name">Tom &amp; (&quot;|&#8220;)Jerry/', $body );
		$this->assertMatchesRegularExpression( '/data-leitvia-field="site_name"[^>]*>.*Tom (&amp;|&#038;)/s', $body );
	}

	/**
	 * Another user with the key, an expired key, an editor, no nonce and no login get 403 and nothing of the draft.
	 */
	public function test_draft_refused_for_other_user_expired_or_editor(): void {
		update_user_meta( self::$admin, Draft::META, array( 'identity' => array( 'name' => 'Secret draft name' ) ) );
		$key    = Draft::key( self::$admin );
		$sign   = new ReflectionMethod( Draft::class, 'sign' );
		$old    = time() - 60;
		$cases  = array();
		$other  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );

		wp_set_current_user( $other );
		$cases['other user'] = $this->preview( 'home', 0, array( 'draft' => $key ) );
		wp_set_current_user( self::$admin );
		$cases['expired']  = $this->preview( 'home', 0, array( 'draft' => $old . '-' . self::$admin . '-' . $sign->invoke( null, $old, self::$admin ) ) );
		$cases['no nonce'] = $this->preview( 'home', 0, array( '_wpnonce' => '' ) );
		wp_set_current_user( $editor );
		$cases['editor with own key']   = $this->preview( 'home', $editor );
		$cases['editor with admin key'] = $this->preview( 'home', 0, array( 'draft' => $key ) );
		wp_set_current_user( 0 );
		$cases['no login'] = $this->preview( 'home', 0, array( 'draft' => $key ) );

		foreach ( $cases as $case => $response ) {
			$this->assertSame( 403, $response['status'], $case );
			$this->assertStringNotContainsString( 'Secret draft name', $response['body'], $case );
			$this->assertStringNotContainsString( 'data-leitvia-section', $response['body'], $case );
		}
	}

	/**
	 * The page __front shows the content of the real front page, with name of the draft and without sections to swap.
	 */
	public function test_front_mode_keeps_real_content(): void {
		$front = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Welcome',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>Real front page text</p><!-- /wp:paragraph -->',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		update_user_meta( self::$admin, Draft::META, array( 'identity' => array( 'name' => 'Draft name' ) ) );

		$response = $this->preview( '__front' );
		$this->assertSame( 200, $response['status'], $response['body'] );
		$this->assertStringContainsString( 'Real front page text', $response['body'] );
		$this->assertStringContainsString( '<title>Preview: Welcome</title>', $response['body'] );
		$this->assertStringContainsString( 'Draft name', $response['body'] );
		$this->assertStringContainsString( 'data-leitvia-section="header"', $response['body'] );
		$this->assertStringNotContainsString( 'data-leitvia-section="0"', $response['body'] );
		$this->assertSame( 'Test Blog', get_option( 'blogname' ), 'the name of the draft is for the request only' );
	}

	/**
	 * Every address the page loads or links to (src, href, srcset, action, CSS url(), fonts included) is on this site.
	 */
	public function test_no_external_hosts_in_preview(): void {
		// This site: the hosts of home, WordPress and wp-content (the test site serves wp-content from another host than home).
		$hosts = array_unique( array_map( static fn( string $url ): string => (string) wp_parse_url( $url, PHP_URL_HOST ), array( home_url(), site_url(), content_url() ) ) );
		foreach ( array( 'home', 'imprint' ) as $page ) {
			$response = $this->preview( $page );
			$this->assertSame( 200, $response['status'], $response['body'] );
			preg_match_all( '/\s(?:src|href|action|poster)=["\']([^"\']*)["\']/i', $response['body'], $attributes );
			preg_match_all( '/\ssrcset=["\']([^"\']*)["\']/i', $response['body'], $sets );
			preg_match_all( '/url\(\s*["\']?([^"\')\s]+)/i', $response['body'], $css );
			$urls = array_merge( $attributes[1], $css[1] );
			foreach ( $sets[1] as $set ) {
				foreach ( explode( ',', $set ) as $candidate ) {
					$urls[] = (string) strtok( trim( $candidate ), ' ' );
				}
			}
			$this->assertNotEmpty( $urls );
			foreach ( $urls as $url ) {
				$url = html_entity_decode( $url, ENT_QUOTES );
				if ( '' === $url || str_starts_with( $url, '#' ) || str_starts_with( $url, 'data:' ) ) {
					continue;
				}
				// Only web addresses load something; mailto: and tel: links do not.
				$relative = ! preg_match( '#^(https?:)?//#i', $url );
				$this->assertTrue( $relative || in_array( (string) wp_parse_url( $url, PHP_URL_HOST ), $hosts, true ), "{$page}: {$url}" );
			}
		}
	}
}
