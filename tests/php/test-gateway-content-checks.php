<?php
/**
 * Content checks of the gateway and the site audit.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Abilities\Read_Audit;
use LeitviaStudio\Gateway\Block_Edit;
use LeitviaStudio\Gateway\Content_Checks;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Operation;
use LeitviaStudio\Gateway\Pipeline;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;

/**
 * Each check passes its good fixture and finds its bad one; registry, pipeline and audit-site.
 */
class Test_Gateway_Content_Checks extends WP_UnitTestCase {

	/**
	 * Leitvia theme, agent user and the abilities handed to core.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		wp_clean_theme_json_cache();
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		delete_option( Gateway::OPTION );
		wp_get_abilities();
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	/**
	 * Drops the cached theme.json data of the theme and the cached content model.
	 */
	public function tear_down(): void {
		wp_clean_theme_json_cache();
		Model::forget();
		parent::tear_down();
	}

	/**
	 * Fixture markup.
	 *
	 * @param string $name File name without .html.
	 */
	private static function fixture( string $name ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . "/fixtures/gateway/checks/{$name}.html" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
	}

	/**
	 * Findings of one check as "severity block" strings.
	 *
	 * @param string               $check   Check name.
	 * @param string               $content Markup.
	 * @param array<string, mixed> $context Context.
	 * @return list<string>
	 */
	private static function run_check( string $check, string $content, array $context = array() ): array {
		$entry    = leitvia_studio()->registry( 'checks' )->get( $check );
		$findings = call_user_func(
			$entry['callback'],
			$content,
			$context + array(
				'post'      => 0,
				'post_type' => 'post',
				'ability'   => 'leitvia/test',
			)
		);
		foreach ( $findings as $finding ) {
			\PHPUnit\Framework\Assert::assertSame( array( 'check', 'severity', 'block', 'message', 'fix' ), array_keys( $finding ) );
			\PHPUnit\Framework\Assert::assertSame( $check, $finding['check'] );
		}
		return array_map( static fn( array $f ): string => $f['severity'] . ' ' . $f['block'], $findings );
	}

	/**
	 * The good fixture passes, the bad one gives the expected findings.
	 *
	 * @dataProvider provide_fixtures
	 *
	 * @param string   $check    Check name.
	 * @param string   $fixture  Fixture prefix.
	 * @param string[] $expected Findings of the bad fixture.
	 * @param string   $type     Post type of the context.
	 */
	public function test_fixtures( string $check, string $fixture, array $expected, string $type = 'post' ): void {
		$context = array( 'post_type' => $type );
		$this->assertSame( array(), self::run_check( $check, self::fixture( "{$fixture}-good" ), $context ), 'good' );
		$this->assertSame( $expected, self::run_check( $check, self::fixture( "{$fixture}-bad" ), $context ), 'bad' );
	}

	/**
	 * Checks, fixtures and expected findings.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public static function provide_fixtures(): array {
		return array(
			'headings'       => array( 'leitvia/headings', 'headings', array( 'error head0001', 'error p:1', 'error p:2' ) ),
			'alt-text'       => array( 'leitvia/alt-text', 'alt-text', array( 'error img00001', 'error p:1', 'warning p:2', 'error p:3.0' ) ),
			'link-text'      => array( 'leitvia/link-text', 'link-text', array( 'error par00001', 'error p:1', 'error p:1', 'error p:2.0', 'error p:3', 'error p:4.0' ) ),
			'block-validity' => array( 'leitvia/block-validity', 'block-validity', array( 'error htm00001', 'error p:2', 'error p:3' ) ),
			'tokens'         => array( 'leitvia/content-tokens', 'content-tokens', array( 'error grp00001', 'error grp00001', 'error p:0.0', 'error p:0.0' ) ),
			'contrast'       => array( 'leitvia/content-contrast', 'content-contrast', array( 'error grp00001', 'error p:1.0' ) ),
			'page-structure' => array( 'leitvia/page-structure', 'page-structure', array( 'error ' ), 'page' ),
		);
	}

	/**
	 * In the audit raw px and hex values in older content outside a section of a pattern are a warning; in a pattern
	 * section, in a Lab pattern and for a write they stay an error.
	 */
	public function test_tokens_in_older_content(): void {
		$old   = '<!-- wp:paragraph {"style":{"color":{"text":"#ff0000"},"spacing":{"padding":{"top":"12px"}}}} --><p class="has-text-color" style="color:#ff0000;padding-top:12px">Old</p><!-- /wp:paragraph -->';
		$found = static fn( string $content, string $type = 'page' ): array => array_values(
			array_unique(
				array_map(
					static fn( array $finding ): string => $finding['severity'] . ':' . $finding['block'],
					Content_Checks::tokens(
						$content,
						array(
							'post_type' => $type,
							'ability'   => 'leitvia/audit-site',
						)
					)
				)
			)
		);
		$this->assertSame( array( 'warning:p:0' ), $found( $old ) );
		$this->assertSame( array( 'warning:p:0' ), $found( '<!-- wp:paragraph --><p style="color:rgb(255 0 0);background-color:tomato">Old</p><!-- /wp:paragraph -->' ), 'color functions and names' );
		$this->assertSame( array( 'error:p:0' ), $found( $old, 'wp_block' ), 'Lab pattern' );
		$this->assertSame( array( 'error:p:0.0' ), $found( '<!-- wp:group {"metadata":{"patternName":"leitvia/content-text"}} --><div class="wp-block-group">' . $old . '</div><!-- /wp:group -->' ), 'section of a pattern' );
		$this->assertSame( array( 'error' ), array_values( array_unique( array_column( Content_Checks::tokens( $old, array( 'post_type' => 'page' ) ), 'severity' ) ) ), 'a write' );
	}

	/**
	 * Contrast of the colors the attribute textColor does not name: the links of a block (style.elements.link), a preset
	 * in style.color.text and marks. On a dark band the theme draws accent, ink-muted and marks in a status role itself.
	 */
	public function test_contrast_of_links_and_marks(): void {
		$found = static fn( string $ground, string $content ): array => self::run_check( 'leitvia/content-contrast', '<!-- wp:group ' . $ground . ' --><div class="wp-block-group">' . $content . '</div><!-- /wp:group -->' );
		$link  = static fn( string $role, string $text ): string => '<!-- wp:paragraph {"style":{"elements":{"link":{"color":{"text":"var:preset|color|' . $role . '"}}}}} --><p class="has-link-color">' . $text . '</p><!-- /wp:paragraph -->';
		$mark  = static fn( string $role ): string => '<!-- wp:paragraph --><p>Open <mark style="background-color:rgba(0, 0, 0, 0)" class="has-inline-color has-' . $role . '-color">today</mark></p><!-- /wp:paragraph -->';
		$light = '{"backgroundColor":"surface"}';
		$dark  = '{"backgroundColor":"ink"}';
		$this->assertSame( array( 'error p:0.0' ), $found( $light, $link( 'surface-alt', '<a href="/a/">Read on</a>' ) ) );
		$this->assertSame( array(), $found( $light, $link( 'surface-alt', 'No link' ) ), 'without a link the color shows nowhere' );
		$this->assertSame( array( 'error p:0.0' ), $found( $dark, $link( 'accent', '<a href="/a/">Read on</a>' ) ) );
		$this->assertSame( array(), $found( $dark, '<!-- wp:paragraph {"textColor":"ink-muted","style":{"elements":{"link":{"color":{"text":"var:preset|color|accent"}}}}} --><p class="has-ink-muted-color has-text-color has-link-color"><a href="/a/">Read on</a></p><!-- /wp:paragraph -->' ), 'the theme redraws the links with the text' );
		$this->assertSame( array(), self::run_check( 'leitvia/content-contrast', '<!-- wp:group {"backgroundColor":"surface","style":{"elements":{"link":{"color":{"text":"var:preset|color|surface-alt"}}}}} --><div class="wp-block-group"><!-- wp:group {"backgroundColor":"ink"} --><div class="wp-block-group"><!-- wp:paragraph --><p><a href="/a/">Read on</a></p><!-- /wp:paragraph --></div><!-- /wp:group --></div><!-- /wp:group -->' ), 'the only link stands on another ground' );
		$this->assertSame( array( 'error p:0.0' ), $found( $light, '<!-- wp:paragraph {"style":{"color":{"text":"var:preset|color|surface-alt"}}} --><p class="has-text-color" style="color:var(--wp--preset--color--surface-alt)">Pale</p><!-- /wp:paragraph -->' ) );
		$this->assertSame( array( 'error p:0.0' ), $found( $light, $mark( 'surface-alt' ) . $mark( 'ink-muted' ) ) );
		$this->assertSame( array( 'error p:0.2' ), $found( $dark, $mark( 'accent' ) . $mark( 'success' ) . $mark( 'ink' ) ) );
	}

	/**
	 * An empty alt without the decorative mark: an error for an image block an agent writes into content, a warning in
	 * the audit, in a template, for an imported post, for a person and for an alt a binding fills. The mark of Leitvia
	 * and that of core (isDecorative) both count.
	 */
	public function test_empty_alt_of_an_agent(): void {
		$image  = static fn( string $attrs = '{}' ): string => '<!-- wp:image ' . $attrs . ' --><figure class="wp-block-image"><img src="/a.jpg" alt=""/></figure><!-- /wp:image -->';
		$import = self::factory()->post->create( array( 'meta_input' => array( \LeitviaStudio\Gateway\Abilities\Import::SOURCE_META => 'https://example.org/old/' ) ) );
		$this->assertSame( array( 'error p:0' ), self::run_check( 'leitvia/alt-text', $image() ) );
		$this->assertSame( array(), self::run_check( 'leitvia/alt-text', $image( '{"isDecorative":true}' ) . $image( '{"metadata":{"leitviaDecorative":true}}' ) ) );
		$this->assertSame( array( 'warning p:0' ), self::run_check( 'leitvia/alt-text', $image( '{"metadata":{"bindings":{"alt":{"source":"leitvia/setting","args":{"key":"company_name"}}}}}' ) ) );
		foreach ( array( array( 'ability' => 'leitvia/audit-site' ), array( 'ability' => \LeitviaStudio\Gateway\Abilities\Import::NAME ), array( 'post' => $import ), array( 'post_type' => 'wp_template' ) ) as $context ) {
			$this->assertSame( array( 'warning p:0' ), self::run_check( 'leitvia/alt-text', $image(), $context ), (string) wp_json_encode( $context ) );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array( 'warning p:0' ), self::run_check( 'leitvia/alt-text', $image() ), 'a person' );
	}

	/**
	 * A query filter or Load more outside a query, in an inheriting query or without queryId is an error; two queries
	 * with the same queryId and a filter are a warning.
	 */
	public function test_query_context(): void {
		$filter = '<!-- wp:leitvia/query-filter /-->';
		$query  = static fn( string $attrs, string $inner = '' ): string => '<!-- wp:query ' . $attrs . ' -->' . $inner . '<!-- /wp:query -->';
		$own    = '"query":{"perPage":3,"postType":"post","inherit":false}';
		$found  = static fn( string $content ): array => array_map(
			static fn( array $finding ): string => $finding['severity'] . ':' . $finding['block'],
			Content_Checks::query_context( $content, array( 'post_type' => 'page' ) )
		);

		$this->assertSame( array(), $found( $query( '{"queryId":7,' . $own . '}', $filter ) ) );
		$this->assertSame( array( 'error:p:0' ), $found( $filter ), 'outside a query' );
		$this->assertSame( array( 'error:p:0.0' ), $found( $query( '{' . $own . '}', $filter ) ), 'no queryId' );
		$this->assertSame( array( 'error:p:0.0' ), $found( $query( '{"queryId":7,"query":{"inherit":true}}', $filter ) ), 'inherits' );
		$this->assertSame( array( 'error:p:0.0' ), $found( $query( '{"queryId":7}', '<!-- wp:leitvia/load-more /-->' ) ), 'the default query inherits' );
		$this->assertSame( array( 'warning:p:0.0' ), $found( $query( '{"queryId":7,' . $own . '}', $filter ) . $query( '{"queryId":7,' . $own . '}' ) ), 'same queryId twice' );
	}

	/**
	 * The same decorative icon twice in one section is a warning at the second one, also when the mark above the steps
	 * shares the icon of a step; other sections, labelled icons and different icons do not count.
	 */
	public function test_repeated_icons(): void {
		$icon    = static fn( string $name, string $more = '' ): string => '<!-- wp:leitvia/icon {"icon":"' . $name . '"' . $more . '} /-->';
		$section = static fn( string $inner ): string => '<!-- wp:group --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		$found   = static fn( string $content ): array => array_map(
			static fn( array $finding ): string => $finding['severity'] . ':' . $finding['block'],
			Content_Checks::repeated_icons( $content, array( 'post_type' => 'page' ) )
		);

		$this->assertSame( array(), $found( $section( $icon( 'send' ) . $icon( 'phone' ) ) . $section( $icon( 'send' ) ) ) );
		$this->assertSame( array( 'warning:p:1.2' ), $found( $section( $icon( 'eye' ) ) . $section( $icon( 'activity' ) . $icon( 'send' ) . $icon( 'send' ) ) ) );
		$this->assertSame( array( 'warning:p:0.1.0' ), $found( $section( $icon( 'activity' ) . $section( $icon( 'activity' ) ) ) ), 'mark and step' );
		$this->assertSame( array(), $found( $section( $icon( 'mail', ',"label":"Mail","url":"mailto:a@example.org"' ) . $icon( 'mail' ) ) ), 'labelled' );
		$this->assertSame( array(), $found( $section( $icon( 'quote' ) . $icon( 'quote' ) ) ), 'signs' );
	}

	/**
	 * A section that still holds a text of its pattern word for word, such as the sample citation of content-quote, is a
	 * warning at that block; a new citation, an empty one, sample words of a link with a real target and pages without
	 * patterns pass.
	 */
	public function test_sample_text(): void {
		// The patterns of the theme register on init for the theme active then; set_up switched to it after.
		_register_theme_block_patterns();
		$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia/content-quote' );
		$this->assertNotNull( $pattern );
		$content = str_replace( '"metadata":{"name":"Quote"}', '"metadata":{"name":"Quote","patternName":"leitvia/content-quote"}', (string) $pattern['content'] );
		$found   = static fn( string $content ): array => array_map(
			static fn( array $finding ): string => $finding['severity'] . ':' . $finding['block'],
			Content_Checks::sample_text( $content, array( 'post_type' => 'page' ) )
		);

		$this->assertSame( array( 'warning:p:0.0', 'warning:p:0.0.0' ), $found( $content ), 'citation and quote text' );
		$cite = Block_Edit::apply( $content, 'p:0.0', array( 'text' => '' ) );
		$this->assertIsString( $cite );
		$this->assertSame( array( 'warning:p:0.0.0' ), $found( $cite ), 'empty citation' );
		$this->assertSame( array(), $found( str_replace( ',"patternName":"leitvia/content-quote"', '', $content ) ), 'no pattern' );

		// The quote text sent once more word for word is meant as it stands.
		$plain = trim( wp_strip_all_tags( parse_blocks( $content )[0]['innerBlocks'][0]['innerBlocks'][0]['innerHTML'] ) );
		$kept  = Block_Edit::apply( $cite, 'p:0.0.0', array( 'text' => $plain ) );
		$this->assertIsString( $kept );
		$this->assertSame( array(), $found( $kept ), 'own text' );

		// The fixed headings of the accessibility statement stay, its sample paragraphs not.
		$statement = \WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia/page-accessibility-statement' );
		$this->assertNotNull( $statement );
		$wrap = static fn( string $inner ): string => '<!-- wp:group {"metadata":{"patternName":"leitvia/page-accessibility-statement"}} --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		$this->assertNotSame( array(), $found( $wrap( (string) $statement['content'] ) ), 'sample paragraphs' );
		preg_match_all( '#<!-- wp:heading.*?<!-- /wp:heading -->#s', (string) $statement['content'], $headings );
		$this->assertNotSame( array(), $headings[0] );
		$this->assertSame( array(), $found( $wrap( implode( '', $headings[0] ) ) ), 'fixed headings' );

		// The heading of a pattern that lists posts of the site is its standard label, not a sample.
		$news = \WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia/teaser-related-news' );
		$this->assertNotNull( $news );
		$this->assertStringContainsString( 'News on this topic', (string) $news['content'] );
		$this->assertSame( array(), $found( str_replace( '"metadata":{"name":"Related news"}', '"metadata":{"name":"Related news","patternName":"leitvia/teaser-related-news"}', (string) $news['content'] ) ), 'related news' );

		// A text with a link counts only with the target of the pattern: sample words with a real target are done.
		$button = static fn( string $href ): string => '<!-- wp:group {"metadata":{"patternName":"test/sample-button"}} --><div class="wp-block-group"><!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button"' . $href . '>Book a free first consultation</a></div><!-- /wp:button --></div><!-- /wp:buttons --></div><!-- /wp:group -->';
		register_block_pattern(
			'test/sample-button',
			array(
				'title'   => 'Sample button',
				'content' => $button( '' ),
			)
		);
		$this->assertSame( array( 'warning:p:0.0.0' ), $found( $button( '' ) ), 'sample words and sample target' );
		$this->assertSame( array(), $found( $button( ' href="/booking/"' ) ), 'sample words, real target' );

		// The filter leaves a pattern out whose texts are content of the site, such as a section of an imported kit.
		$skip = static fn( bool $sample, string $name ): bool => 'test/sample-button' === $name ? false : $sample;
		add_filter( 'leitvia_studio_pattern_sample_text', $skip, 10, 2 );
		$this->assertSame( array(), $found( $button( '' ) ), 'filter' );
		remove_filter( 'leitvia_studio_pattern_sample_text', $skip, 10 );
		unregister_block_pattern( 'test/sample-button' );

		// So does sampleText false at registration.
		register_block_pattern(
			'test/sample-button',
			array(
				'title'      => 'Sample button',
				'content'    => $button( '' ),
				'sampleText' => false,
			)
		);
		$this->assertSame( array(), $found( $button( '' ) ), 'sampleText false' );
		unregister_block_pattern( 'test/sample-button' );
	}

	/**
	 * Studio registers its checks with the scopes content and page; post types without the editor are skipped.
	 */
	public function test_registry(): void {
		$checks = leitvia_studio()->registry( 'checks' );
		$this->assertSame(
			array( 'leitvia/headings', 'leitvia/alt-text', 'leitvia/link-text', 'leitvia/block-validity', 'leitvia/unregistered', 'leitvia/shortcodes', 'leitvia/image-height', 'leitvia/anchors', 'leitvia/content-tokens', 'leitvia/content-contrast', 'leitvia/query-context', 'leitvia/bindings', 'leitvia/template-parts', 'leitvia/repeated-icons', 'leitvia/sample-text', 'leitvia/placeholders', 'leitvia/ai-tells' ),
			array_keys( $checks->all( array( 'scope' => 'content' ) ) )
		);
		$this->assertSame( array( 'leitvia/page-structure', 'leitvia/composition' ), array_keys( $checks->all( array( 'scope' => 'page' ) ) ) );
		$this->assertSame( array(), Content_Checks::run( self::fixture( 'block-validity-bad' ), array( 'post_type' => 'leitvia_tokens' ) ) );
	}

	/**
	 * A text in square brackets with a capital letter is a placeholder the person still fills in (kit settings such as
	 * [IBAN], Patrick's test 09.12.2026); shortcodes, [[escaped]] and code are not.
	 */
	public function test_placeholders(): void {
		$context  = array( 'post_type' => 'page' );
		$findings = Content_Checks::placeholders( "<!-- wp:paragraph -->\n<p>Account: [IBAN], [BIC] and [gallery] or [[Name]]</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:code -->\n<pre class=\"wp-block-code\"><code>[Example]</code></pre>\n<!-- /wp:code -->", $context );
		$this->assertSame( array( 'A placeholder is still on the page: [IBAN], [BIC].' ), array_column( $findings, 'message' ) );
		$this->assertSame( array( 'warning' ), array_column( $findings, 'severity' ) );
		$this->assertSame( array(), Content_Checks::placeholders( "<!-- wp:paragraph -->\n<p>No placeholder here.</p>\n<!-- /wp:paragraph -->", $context ) );
		// Inline code a text explains, such as a section of a configuration file.
		$this->assertSame( array(), Content_Checks::placeholders( "<!-- wp:list-item -->\n<li>The section <code>[Init]</code> of the jail file</li>\n<!-- /wp:list-item -->", $context ) );
		// The shortcode block of a pattern that still waits for the shortcode of a plugin.
		$findings = Content_Checks::placeholders( "<!-- wp:shortcode -->\n[shortcode]\n<!-- /wp:shortcode -->\n\n<!-- wp:shortcode -->[gallery]<!-- /wp:shortcode -->", $context );
		$this->assertSame( array( 'warning p:0' ), array_map( static fn( array $f ): string => $f['severity'] . ' ' . $f['block'], $findings ) );
	}

	/**
	 * A template without the title lets the content bring the one h1; without it the page has none.
	 */
	public function test_landing_template(): void {
		$page = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'meta_input' => array( '_wp_page_template' => 'page-landing' ),
			)
		);
		$h1   = '<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">Hero</h1><!-- /wp:heading -->';
		$this->assertSame(
			'page-landing',
			Content_Checks::template(
				array(
					'post'      => $page,
					'post_type' => 'page',
				)
			)->slug
		);
		$this->assertSame(
			array(),
			self::run_check(
				'leitvia/headings',
				$h1,
				array(
					'post'      => $page,
					'post_type' => 'page',
				)
			)
		);
		$this->assertSame(
			array(),
			self::run_check(
				'leitvia/page-structure',
				$h1,
				array(
					'post'      => $page,
					'post_type' => 'page',
				)
			)
		);
		$this->assertSame(
			array( 'error ' ),
			self::run_check(
				'leitvia/page-structure',
				self::fixture( 'page-structure-good' ),
				array(
					'post'      => $page,
					'post_type' => 'page',
				)
			)
		);
		// A page that holds only the shortcode of a plugin (a login form, a customer portal) gets its h1 from the
		// plugin, which renders only on the real page: a note that holds nothing back instead of the error.
		add_shortcode( 'lv_test_portal', static fn(): string => '<h1>Portal</h1>' );
		$found = Content_Checks::page(
			"<!-- wp:shortcode -->\n[lv_test_portal]\n<!-- /wp:shortcode -->",
			array(
				'post'      => $page,
				'post_type' => 'page',
			)
		);
		remove_shortcode( 'lv_test_portal' );
		$this->assertSame( array( 'warning' ), array_column( $found, 'severity' ) );
		$this->assertSame( array( 'leitvia_h1_of_plugin' ), array_column( $found, 'code' ) );
	}

	/**
	 * Missing landmarks in the template are warnings.
	 */
	public function test_landmarks(): void {
		$strip = static function ( $template ) {
			if ( $template ) {
				$template->content = '<!-- wp:post-title {"level":1} /--><!-- wp:post-content /-->';
			}
			return $template;
		};
		add_filter( 'get_block_template', $strip );
		$found = self::run_check( 'leitvia/page-structure', self::fixture( 'page-structure-good' ), array( 'post_type' => 'page' ) );
		remove_filter( 'get_block_template', $strip );
		$this->assertSame( array( 'warning ', 'warning ', 'warning ' ), $found );
	}

	/**
	 * A block that renders its heading on the server reports its level through leitvia_studio_heading_blocks: the
	 * check counts it before the headings of its inner blocks, from the attribute or the default of the block type.
	 */
	public function test_headings_of_dynamic_blocks(): void {
		register_block_type(
			'leitvia-test/job',
			array(
				'attributes'      => array(
					'level' => array(
						'type'    => 'integer',
						'default' => 3,
					),
				),
				'render_callback' => static fn( array $attributes, string $content ): string => '<h' . (int) $attributes['level'] . '>Joiner</h' . (int) $attributes['level'] . '>' . $content,
			)
		);
		$job     = static fn( string $attrs ): string => '<!-- wp:heading --><h2 class="wp-block-heading">Jobs</h2><!-- /wp:heading --><!-- wp:leitvia-test/job' . $attrs . ' --><!-- wp:heading {"level":4} --><h4 class="wp-block-heading">Tasks</h4><!-- /wp:heading --><!-- /wp:leitvia-test/job -->';
		$headers = static fn(): array => array( 'leitvia-test/job' => 'level' );

		$this->assertSame( array( 'error p:1.0' ), self::run_check( 'leitvia/headings', $job( '' ) ), 'without the filter h4 follows h2' );
		add_filter( 'leitvia_studio_heading_blocks', $headers );
		$this->assertSame( array(), self::run_check( 'leitvia/headings', $job( '' ) ), 'the default h3 of the block type' );
		$this->assertSame( array(), self::run_check( 'leitvia/headings', $job( ' {"level":3}' ) ) );
		$this->assertSame( array( 'error p:1' ), self::run_check( 'leitvia/headings', $job( ' {"level":5}' ) ), 'h5 after h2 skips a level' );
		remove_filter( 'leitvia_studio_heading_blocks', $headers );
		unregister_block_type( 'leitvia-test/job' );
	}

	/**
	 * A deprecated catalog block warns, a Studio block that fails to render is an error.
	 */
	public function test_catalog_blocks(): void {
		register_block_type(
			'leitvia-test/broken',
			array(
				'render_callback' => static function (): string {
					trigger_error( 'broken', E_USER_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error -- Test.
					return '';
				},
			)
		);
		$catalog = static fn( array $entries ): array => array_merge(
			$entries,
			array(
				array(
					'name'     => 'leitvia-test/broken',
					'owner'    => 'leitvia-test',
					'supports' => array( 'inserter' => false ),
					'parent'   => null,
					'ancestor' => null,
				),
			)
		);
		add_filter( 'leitvia_studio_block_catalog', $catalog );
		$found   = self::run_check( 'leitvia/block-validity', '<!-- wp:leitvia-test/broken /-->' );
		remove_filter( 'leitvia_studio_block_catalog', $catalog );
		unregister_block_type( 'leitvia-test/broken' );
		$this->assertSame( array( 'warning p:0', 'error p:0' ), $found );
	}

	/**
	 * A template without header or footer part or without main gets a warning each; a complete one and content none.
	 */
	public function test_template_parts(): void {
		$template = array( 'post_type' => 'wp_template' );
		$this->assertSame( array( 'warning ', 'warning ', 'warning ' ), self::run_check( 'leitvia/template-parts', '<!-- wp:post-content /-->', $template ) );
		$complete = '<!-- wp:template-part {"slug":"header-shop","tagName":"header"} /--><!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:post-content /--></main><!-- /wp:group --><!-- wp:template-part {"slug":"footer"} /-->';
		$this->assertSame( array(), self::run_check( 'leitvia/template-parts', $complete, $template ) );
		$this->assertSame( array( 'warning ' ), self::run_check( 'leitvia/template-parts', str_replace( '"tagName":"main"', '"tagName":"div"', $complete ), $template ) );
		$this->assertSame( array(), self::run_check( 'leitvia/template-parts', '<!-- wp:post-content /-->' ) );
	}

	/**
	 * In a template a block that takes the post from its context is not rendered for the check, in content it is.
	 */
	public function test_contextual_blocks_in_templates(): void {
		register_block_type(
			'leitvia-test/needs-post',
			array(
				'uses_context'    => array( 'postId' ),
				'render_callback' => static function ( array $attributes, string $content, \WP_Block $block ): string {
					if ( empty( $block->context['postId'] ) ) {
						trigger_error( 'no post', E_USER_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error -- Test.
					}
					return '';
				},
			)
		);
		$catalog  = static fn( array $entries ): array => array_merge(
			$entries,
			array(
				array(
					'name'     => 'leitvia-test/needs-post',
					'owner'    => 'leitvia-test',
					'supports' => array(),
					'parent'   => null,
					'ancestor' => null,
				),
			)
		);
		add_filter( 'leitvia_studio_block_catalog', $catalog );
		$template = self::run_check( 'leitvia/block-validity', '<!-- wp:leitvia-test/needs-post /-->', array( 'post_type' => 'wp_template' ) );
		$content  = self::run_check( 'leitvia/block-validity', '<!-- wp:leitvia-test/needs-post /-->' );
		remove_filter( 'leitvia_studio_block_catalog', $catalog );
		unregister_block_type( 'leitvia-test/needs-post' );
		$this->assertSame( array(), $template );
		$this->assertSame( array( 'error p:0' ), $content );
	}

	/**
	 * A block that keeps its content in saved HTML is rejected when it is empty, self-closing or has an attribute with a
	 * source in the comment; with its markup it passes, and a block rendered on the server needs none.
	 */
	public function test_saved_blocks_need_their_markup(): void {
		$value = '<span class="wp-block-leitvia-counter__value">10</span>';
		foreach ( array(
			'<!-- wp:leitvia/counter /-->',
			'<!-- wp:leitvia/counter {"value":"10","label":"Years"} /-->',
			'<!-- wp:leitvia/counter {"value":"10"} --><div class="wp-block-leitvia-counter">' . $value . '</div><!-- /wp:leitvia/counter -->',
			'<!-- wp:leitvia/bento /-->',
			'<!-- wp:leitvia/timeline /-->',
			'<!-- wp:leitvia/marquee /-->',
			'<!-- wp:leitvia/spotlight /-->',
			'<!-- wp:leitvia/reveal {"effect":"rise"} /-->',
			'<!-- wp:leitvia/reveal --><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --><!-- /wp:leitvia/reveal -->',
		) as $markup ) {
			$this->assertSame( array( 'error p:0' ), self::run_check( 'leitvia/block-validity', $markup ), $markup );
		}
		$this->assertSame( array(), self::run_check( 'leitvia/block-validity', '<!-- wp:leitvia/counter --><div class="wp-block-leitvia-counter">' . $value . '</div><!-- /wp:leitvia/counter -->' ) );
		$this->assertSame( array(), self::run_check( 'leitvia/block-validity', '<!-- wp:leitvia/contact-form {"buttonText":"Send"} /-->' ) );
	}

	/**
	 * The pipeline rejects a write with an error finding and names the check.
	 */
	public function test_pipeline(): void {
		$page   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_content' => self::fixture( 'headings-good' ),
			)
		);
		$change = static fn( array $state ): array => array( 'post_content' => self::fixture( 'link-text-bad' ) ) + $state;
		$result = Pipeline::run( new Operation( 'leitvia/test-write', 'content', array( 'post' => $page ), Hashes::document( $page ), $change ) );
		$this->assertWPError( $result );
		$this->assertSame( 'leitvia_check_failed', $result->get_error_code() );
		$this->assertContains( 'leitvia/link-text', array_column( $result->get_error_data()['findings'], 'check' ) );
	}

	/**
	 * A vague link text in a legal text (page kind imprint, privacy, terms or withdrawal) is a warning, so the wording
	 * of the text can stay; elsewhere it is an error. The pipeline reads the kind of the page.
	 */
	public function test_vague_link_in_legal_text_warns(): void {
		$content = '<!-- wp:paragraph --><p>Details <a href="https://example.org/">here</a>.</p><!-- /wp:paragraph -->';
		$context = array(
			'post'      => 0,
			'post_type' => 'page',
		);
		$this->assertSame( array( 'error' ), array_column( Content_Checks::link_text( $content, $context ), 'severity' ) );
		$this->assertSame( array( 'warning' ), array_column( Content_Checks::link_text( $content, $context + array( 'kind' => 'privacy' ) ), 'severity' ) );

		$page   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_content' => self::fixture( 'headings-good' ),
				'meta_input'   => array( '_leitvia_page_kind' => 'privacy' ),
			)
		);
		$change = static fn( array $state ): array => array( 'post_content' => $content ) + $state;
		$result = Pipeline::run( new Operation( 'leitvia/test-write', 'content', array( 'post' => $page ), Hashes::document( $page ), $change ) );
		$this->assertNotWPError( $result );
		$this->assertSame( 'package', $result['mode'], 'a legal text waits for a person' );
	}

	/**
	 * Blocks of types that are not registered (a plugin that is gone, a core/missing placeholder) give one warning per
	 * content with code and count per type; the write goes through, audit-site and check-composition report them, and a
	 * template keeps the error of block validity.
	 */
	public function test_unregistered_blocks(): void {
		$paragraph = '<!-- wp:paragraph --><p>Kept</p><!-- /wp:paragraph -->';
		$content   = '<!-- wp:acf/hero {"name":"acf/hero"} /--><!-- wp:group --><div class="wp-block-group"><!-- wp:acf/hero /--><!-- wp:missing {"originalName":"old/box"} --><div>Box</div><!-- /wp:missing --></div><!-- /wp:group -->' . $paragraph;
		$findings  = Content_Checks::unregistered(
			$content,
			array(
				'post'      => 0,
				'post_type' => 'post',
			)
		);
		$this->assertCount( 1, $findings );
		$this->assertSame(
			array(
				'code'     => 'leitvia_unregistered_block',
				'types'    => array( 'acf/hero' => 2 ),
				'check'    => 'leitvia/unregistered',
				'severity' => 'warning',
				'block'    => 'p:0',
			),
			array_intersect_key( $findings[0], array_flip( array( 'code', 'types', 'check', 'severity', 'block' ) ) )
		);
		$this->assertStringContainsString( 'acf/hero (2).', $findings[0]['message'], 'old/box prints its saved HTML' );
		$this->assertSame( array(), Content_Checks::unregistered( '<!-- wp:tadv/classic-paragraph --><p>Classic text</p><!-- /wp:tadv/classic-paragraph -->', array( 'post_type' => 'post' ) ), 'a block without a type that keeps its text shows it' );
		$this->assertSame( array( 'old/box' => 1 ), Content_Checks::unregistered( '<!-- wp:missing {"originalName":"old/box"} --><div> </div><!-- /wp:missing -->', array( 'post_type' => 'post' ) )[0]['types'], 'an empty one renders nothing' );
		$this->assertSame( array(), Content_Checks::unregistered( $paragraph . '<!-- wp:freeform --><p>Classic</p><!-- /wp:freeform -->', array( 'post_type' => 'post' ) ) );
		$this->assertSame( array(), self::run_check( 'leitvia/block-validity', '<!-- wp:acf/hero /-->' ), 'no error in content' );
		$this->assertSame( array( 'error p:0' ), self::run_check( 'leitvia/block-validity', '<!-- wp:acf/hero /-->', array( 'post_type' => 'wp_template' ) ) );
		$this->assertSame( array(), Content_Checks::unregistered( '<!-- wp:acf/hero /-->', array( 'post_type' => 'wp_template' ) ) );

		$page   = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		$change = static fn( array $state ): array => array( 'post_content' => $content ) + $state;
		$result = Pipeline::run( new Operation( 'leitvia/test-write', 'content', array( 'post' => $page ), Hashes::document( $page ), $change ) );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_code() : '' );
		$this->assertContains( 'leitvia_unregistered_block', array_column( $result['findings'], 'code' ) );

		$post  = self::factory()->post->create( array( 'post_content' => $content ) );
		$items = wp_get_ability( 'leitvia/audit-site' )->execute( array( 'after' => $post - 1 ) )['items'];
		$this->assertSame( $post, $items[0]['post'] );
		$this->assertContains( 'leitvia/unregistered', array_column( $items[0]['findings'], 'check' ) );
		$checked = wp_get_ability( 'leitvia/check-composition' )->execute( array( 'post' => $post ) );
		$this->assertWPError( $checked, 'no pattern sections' );
		$this->assertSame(
			array(
				'acf/hero' => 2,
				'old/box'  => 1,
			),
			$checked->get_error_data()['unregistered']
		);
	}

	/**
	 * Shortcodes of page builders that no plugin handles give one warning with name and block; registered ones,
	 * placeholders such as [date], escaped shortcodes and code blocks do not count. The write goes through, the page
	 * outline lists them, templates are not checked.
	 */
	public function test_unknown_shortcodes(): void {
		$content = '<!-- wp:paragraph --><p>[vc_row][vc_column width="1/2"]Text[/vc_column][/vc_row]</p><!-- /wp:paragraph -->'
			. '<!-- wp:shortcode -->[us_btn link="/x/" /]<!-- /wp:shortcode -->'
			. '<!-- wp:paragraph --><p>Since [date] at [Organization name], [[vc_row]] and [gallery ids="1"]</p><!-- /wp:paragraph -->'
			. '<!-- wp:code --><pre class="wp-block-code"><code>[et_pb_section]</code></pre><!-- /wp:code -->';
		$this->assertSame(
			array(
				array(
					'name'  => 'vc_row',
					'block' => 'p:0',
				),
				array(
					'name'  => 'vc_column',
					'block' => 'p:0',
				),
				array(
					'name'  => 'us_btn',
					'block' => 'p:1',
				),
			),
			Content_Checks::unknown_shortcodes( $content )
		);
		$findings = Content_Checks::shortcodes( $content, array( 'post_type' => 'post' ) );
		$this->assertCount( 1, $findings );
		$this->assertSame( 'leitvia_unknown_shortcode', $findings[0]['code'] );
		$this->assertSame( 'warning', $findings[0]['severity'] );
		$this->assertSame( 'p:0', $findings[0]['block'] );
		$this->assertStringContainsString( '[vc_row] (p:0), [vc_column] (p:0), [us_btn] (p:1)', $findings[0]['message'] );
		$this->assertSame( array(), Content_Checks::shortcodes( $content, array( 'post_type' => 'wp_template' ) ) );
		$this->assertSame( array(), Content_Checks::shortcodes( '<!-- wp:paragraph --><p>[gallery]</p><!-- /wp:paragraph -->', array( 'post_type' => 'post' ) ) );

		$page   = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		$change = static fn( array $state ): array => array( 'post_content' => $content ) + $state;
		$result = Pipeline::run( new Operation( 'leitvia/test-write', 'content', array( 'post' => $page ), Hashes::document( $page ), $change ) );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_code() : '' );
		$this->assertContains( 'leitvia_unknown_shortcode', array_column( $result['findings'], 'code' ) );

		$post    = self::factory()->post->create( array( 'post_content' => $content ) );
		$outline = wp_get_ability( 'leitvia/get-page-outline' )->execute( array( 'post' => $post ) );
		$this->assertSame( array( 'vc_row', 'vc_column', 'us_btn' ), array_column( $outline['shortcodes'], 'name' ) );
		$plain = self::factory()->post->create( array( 'post_content' => '<!-- wp:paragraph --><p>[date]</p><!-- /wp:paragraph -->' ) );
		$this->assertArrayNotHasKey( 'shortcodes', wp_get_ability( 'leitvia/get-page-outline' )->execute( array( 'post' => $plain ) ) );
		$items = wp_get_ability( 'leitvia/audit-site' )->execute( array( 'after' => $post - 1 ) )['items'];
		$this->assertContains( 'leitvia/shortcodes', array_column( $items[0]['findings'], 'check' ) );
	}

	/**
	 * An image block with a height and no aspect ratio gives the warning leitvia_image_fixed_height per block; with an
	 * aspect ratio, without a height and in templates it does not.
	 */
	public function test_image_fixed_height(): void {
		$image    = static fn( string $attrs ): string => '<!-- wp:image ' . $attrs . ' --><figure class="wp-block-image"><img src="https://example.org/a.jpg" alt="Lake"/></figure><!-- /wp:image -->';
		$findings = Content_Checks::image_height( $image( '{"width":"1198px","height":"512px"}' ) . $image( '{"width":"800px","height":"600px","aspectRatio":"4/3","scale":"cover"}' ) . $image( '{"width":"800px"}' ) . '<!-- wp:group --><div class="wp-block-group">' . $image( '{"height":"300px"}' ) . '</div><!-- /wp:group -->', array( 'post_type' => 'page' ) );
		$this->assertSame( array( 'p:0', 'p:3.0' ), array_column( $findings, 'block' ) );
		$this->assertSame( array( 'leitvia_image_fixed_height' ), array_values( array_unique( array_column( $findings, 'code' ) ) ) );
		$this->assertSame( 'warning', $findings[0]['severity'] );
		$this->assertSame( 'leitvia/image-height', $findings[0]['check'] );
		$this->assertSame( array(), Content_Checks::image_height( $image( '{"height":"20px"}' ), array( 'post_type' => 'wp_template_part' ) ) );
	}

	/**
	 * Links to #anchor have to find their anchor in their own part: an anchor of another part gives the warning
	 * leitvia_anchor_other_part, an anchor in no part leitvia_anchor_missing; an anchor of the same part and ids of the
	 * template (#top) do not. A post without parts and templates give nothing. audit-site reports dead anchors of
	 * published posts and names the address of the part as the fix.
	 */
	public function test_anchors_across_parts(): void {
		$next     = "<!-- wp:nextpage -->\n<!--nextpage-->\n<!-- /wp:nextpage -->\n";
		$content  = '<!-- wp:paragraph --><p><a href="#isles">Islands</a> <a href="#start">Start</a> <a href="#top">Top</a> <a href="#nowhere">Nowhere</a></p><!-- /wp:paragraph -->'
			. '<!-- wp:heading --><h2 class="wp-block-heading" id="start">Start</h2><!-- /wp:heading -->' . "\n" . $next
			. '<!-- wp:heading --><h2 class="wp-block-heading" id="isles">Islands</h2><!-- /wp:heading -->'
			. '<!-- wp:paragraph --><p><a href="#isles">Here in part 2</a></p><!-- /wp:paragraph -->';
		$findings = Content_Checks::anchors( $content, array( 'post_type' => 'post' ) );
		$this->assertSame( array( 'leitvia_anchor_other_part', 'leitvia_anchor_missing' ), array_column( $findings, 'code' ) );
		$this->assertSame( array( 'isles', 'nowhere' ), array_column( $findings, 'anchor' ) );
		$this->assertSame( array( 'p:0', 'p:0' ), array_column( $findings, 'block' ) );
		$this->assertSame( array( 'warning' ), array_values( array_unique( array_column( $findings, 'severity' ) ) ) );
		$this->assertSame( 'leitvia/anchors', $findings[0]['check'] );
		$this->assertStringContainsString( 'part 2', $findings[0]['message'] );
		$this->assertSame( array(), Content_Checks::anchors( '<!-- wp:paragraph --><p><a href="#start">Start</a></p><!-- /wp:paragraph --><!-- wp:heading --><h2 class="wp-block-heading" id="start">Start</h2><!-- /wp:heading -->', array( 'post_type' => 'post' ) ) );
		$this->assertSame( array(), Content_Checks::anchors( $content, array( 'post_type' => 'wp_template' ) ) );

		$this->assertStringContainsString( 'Publish', $findings[0]['fix'], 'without a published post the part has no lasting address' );

		$this->set_permalink_structure( '/%postname%/' );
		$post  = self::factory()->post->create( array( 'post_content' => $content ) );
		$items = wp_get_ability( 'leitvia/audit-site' )->execute( array( 'after' => $post - 1 ) )['items'];
		$found = array_values( wp_list_filter( $items[0]['findings'], array( 'check' => 'leitvia/anchors' ) ) );
		$this->assertSame( array( 'leitvia_anchor_other_part', 'leitvia_anchor_missing' ), array_column( $found, 'code' ) );
		$this->assertStringContainsString( wp_make_link_relative( \LeitviaStudio\Blocks\Table_Of_Contents::anchor_url( $post, 'isles' ) ), $found[0]['fix'] );
		$this->assertStringNotContainsString( '://', $found[0]['fix'] );
	}

	/**
	 * Images in classic HTML need alt text unless marked decorative, and audit-site reports classic content as such.
	 */
	public function test_classic_content(): void {
		$classic = "<p>Text</p>\n\n<img src=\"https://example.org/a.jpg\">\n\n[caption]<img src=\"https://example.org/b.jpg\" alt=\"\"> Caption[/caption]\n\n"
			. '<img src="https://example.org/c.jpg" alt="" role="presentation"><img src="https://example.org/d.jpg" alt="A loaf">';
		$this->assertSame( array( 'error p:0', 'warning p:0' ), self::run_check( 'leitvia/alt-text', $classic ) );

		$post  = self::factory()->post->create( array( 'post_content' => $classic ) );
		$items = wp_get_ability( 'leitvia/audit-site' )->execute( array( 'after' => $post - 1 ) )['items'];
		$this->assertSame( $post, $items[0]['post'] );
		$this->assertSame( array( 'leitvia/alt-text', 'leitvia/alt-text', 'leitvia/foreign-media', 'leitvia/classic-content' ), array_column( $items[0]['findings'], 'check' ) );
	}

	/**
	 * The name of the site or of the copyright holder is the alt text of a logo, even when the file carries that name.
	 */
	public function test_alt_text_brand_name(): void {
		update_option( 'blogname', 'Acme' );
		$image = static fn( string $file, string $alt ): string => '<!-- wp:image --><figure class="wp-block-image"><img src="https://example.org/' . $file . '" alt="' . $alt . '"/></figure><!-- /wp:image -->';
		$this->assertSame( array(), self::run_check( 'leitvia/alt-text', $image( 'acme.png', 'Acme' ) ), 'site title' );
		$this->assertSame( array( 'error p:0' ), self::run_check( 'leitvia/alt-text', $image( 'hero.png', 'hero' ) ), 'other file names stay refused' );
		$this->assertSame( array( 'error p:0' ), self::run_check( 'leitvia/alt-text', $image( 'acme.png', 'acme.png' ) ), 'with extension' );
		update_option( 'blogname', 'Other' );
		update_option( 'leitvia_studio_settings', array( 'organization_copyright_holder' => 'Acme' ) );
		$this->assertSame( array(), self::run_check( 'leitvia/alt-text', $image( 'acme.png', 'Acme' ) ), 'copyright holder' );
	}

	/**
	 * The ability audit-site pages through published content with a cursor, reports audit-only findings and keeps memory flat.
	 */
	public function test_audit_site(): void {
		$pattern = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph -->',
				'meta_input'   => array( '_leitvia_lab_status' => 'deprecated' ),
			)
		);
		$first   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'impressum',
				'post_content' => '<!-- wp:block {"ref":' . $pattern . '} /--><!-- wp:paragraph {"backgroundColor":"no-such-role"} --><p class="has-no-such-role-background-color has-background">Text</p><!-- /wp:paragraph -->',
			)
		);
		self::factory()->post->create( array( 'post_status' => 'draft' ) );
		self::factory()->post->create( array( 'post_status' => 'private' ) );
		$published = self::factory()->post->create_many( 22, array( 'post_content' => self::fixture( 'headings-good' ) ) );
		$ability   = wp_get_ability( 'leitvia/audit-site' );

		$before = memory_get_usage();
		$page   = $ability->execute(
			array(
				'after' => $first - 1,
				'limit' => 20,
			)
		);
		$this->assertLessThan( 8 * MB_IN_BYTES, memory_get_usage() - $before );
		$this->assertCount( 20, $page['items'] );
		$this->assertSame( $first, $page['items'][0]['post'] );
		$this->assertSame( array( 'leitvia/content-tokens', 'leitvia/deprecated-pattern', 'leitvia/token-drift', 'leitvia/page-kind' ), array_column( $page['items'][0]['findings'], 'check' ) );
		$this->assertSame( array(), $page['items'][1]['findings'] );
		$this->assertSame( $published[18], $page['next'] );

		$rest = $ability->execute( array( 'after' => $page['next'] ) );
		$this->assertSame( array_slice( $published, 19 ), array_column( $rest['items'], 'post' ) );
		$this->assertNull( $rest['next'] );
		$this->assertWPError( $ability->execute( array( 'limit' => 21 ) ) );
	}

	/**
	 * Placeholders in square brackets on a legal page (by page kind or by a legal slug) are open points of the audit,
	 * each once; registered shortcodes and pages that are no legal text are left alone.
	 */
	public function test_audit_legal_placeholders(): void {
		add_shortcode( 'leitvia_test_code', '__return_empty_string' );
		$content  = '<!-- wp:paragraph --><p>We aim to make [domain, for example www.example.org] accessible. Date: [date].</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Updated [date]. [leitvia_test_code id="1"]</p><!-- /wp:paragraph -->';
		$kind     = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'our-accessibility',
				'post_content' => $content,
				'meta_input'   => array( '_leitvia_page_kind' => 'accessibility' ),
			)
		);
		$slug     = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'imprint',
				'post_content' => '<!-- wp:paragraph --><p>[Organization name], [postal address]</p><!-- /wp:paragraph -->',
			)
		);
		$other    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'about',
				'post_content' => $content,
			)
		);
		$items    = array_column( wp_get_ability( 'leitvia/audit-site' )->execute( array( 'after' => $kind - 1 ) )['items'], null, 'post' );
		$messages = static fn( int $id ): array => array_column( wp_list_filter( $items[ $id ]['findings'], array( 'check' => 'leitvia/legal-placeholder' ) ), 'message' );
		$this->assertCount( 2, $messages( $kind ) );
		$this->assertStringContainsString( '[domain, for example www.example.org]', $messages( $kind )[0] );
		$this->assertStringContainsString( '[date]', $messages( $kind )[1] );
		$this->assertCount( 2, $messages( $slug ) );
		$this->assertSame( array(), $messages( $other ) );
		remove_shortcode( 'leitvia_test_code' );

		// The recipe texts in French and Spanish say they are placeholders in their own words.
		$said  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'mentions-legales',
				'post_content' => "<!-- wp:paragraph --><p>Espace réservé\u{00A0}: qui fabrique ce que vend cette boutique.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Pregunta abierta: el horario.</p><!-- /wp:paragraph -->",
				'meta_input'   => array( '_leitvia_page_kind' => 'imprint' ),
			)
		);
		$items = array_column( wp_get_ability( 'leitvia/audit-site' )->execute( array( 'after' => $said - 1 ) )['items'], null, 'post' );
		$this->assertCount( 2, wp_list_filter( $items[ $said ]['findings'], array( 'check' => 'leitvia/legal-placeholder' ) ) );
	}

	/**
	 * Every legal page a base recipe writes holds a placeholder the audit reports: the texts of its edits as the
	 * recipe puts them on the page, one block each, and the sections without edits as their patterns are (the
	 * accessibility statement holds its own placeholders in square brackets).
	 */
	public function test_audit_finds_the_placeholders_of_the_recipes(): void {
		_register_theme_block_patterns();
		$legal = array_unique( array_values( LeitviaStudio\Gateway\Abilities\Read_Audit::LEGAL_SLUGS ) );
		$pages = 0;
		foreach ( LeitviaStudio\Gateway\Recipes::BASE as $name ) {
			$recipe = LeitviaStudio\Gateway\Recipes::load( dirname( __DIR__, 2 ) . '/recipes/' . $name . '/recipe.json' );
			foreach ( (array) $recipe['pages'] as $page ) {
				if ( ! in_array( $page['kind'] ?? '', $legal, true ) ) {
					continue;
				}
				$texts   = array_column( array_merge( ...array_map( static fn( $section ): array => (array) ( $section['edits'] ?? array() ), (array) $page['sections'] ) ), 'text' );
				$content = implode( "\n\n", array_map( static fn( string $text ): string => '<!-- wp:paragraph --><p>' . esc_html( $text ) . '</p><!-- /wp:paragraph -->', $texts ) );
				foreach ( array_filter( (array) $page['sections'], 'is_string' ) as $pattern ) {
					$content .= "\n\n" . (string) ( WP_Block_Patterns_Registry::get_instance()->get_registered( $pattern )['content'] ?? '' );
				}
				$id   = self::factory()->post->create(
					array(
						'post_type'    => 'page',
						'post_name'    => $name . '-' . $page['slug'],
						'post_content' => $content,
						'meta_input'   => array( '_leitvia_page_kind' => $page['kind'] ),
					)
				);
				$item = array_column( wp_get_ability( 'leitvia/audit-site' )->execute( array( 'after' => $id - 1 ) )['items'], null, 'post' )[ $id ];
				$this->assertNotEmpty( wp_list_filter( $item['findings'], array( 'check' => 'leitvia/legal-placeholder' ) ), $name . ' ' . $page['slug'] );
				++$pages;
			}
		}
		$this->assertGreaterThanOrEqual( 6, $pages, 'imprints of company and publication, four legal pages of the shop' );
	}

	/**
	 * The first page of audit-site reports the site: closed to search engines (error, not on a preview site), missing
	 * imprint, contact and editorial page while there are posts, recent news without a large image or author biography
	 * (warnings). Later pages carry no site findings.
	 */
	public function test_audit_site_findings(): void {
		// Links of the template parts that lead nowhere have a test of their own.
		$site = static fn(): array => array_values( array_filter( wp_get_ability( 'leitvia/audit-site' )->execute( array( 'limit' => 1 ) )['site'], static fn( array $finding ): bool => 'leitvia/empty-link' !== $finding['check'] ) );
		update_option( 'blog_public', '0' );
		add_filter( 'leitvia_studio_preview_site', '__return_false' );
		$this->assertSame( array( 'leitvia/search-blocked' ), array_column( $site(), 'check' ), 'no posts, no page or news findings' );
		$this->assertSame( 'error', $site()[0]['severity'] );
		add_filter( 'leitvia_studio_preview_site', '__return_true', 20 );
		$this->assertSame( array(), $site() );
		remove_all_filters( 'leitvia_studio_preview_site' );
		update_option( 'blog_public', '1' );

		$author = self::factory()->user->create(
			array(
				'role'          => 'author',
				'user_nicename' => 'ada-author',
			)
		);
		$post   = self::factory()->post->create( array( 'post_author' => $author ) );
		$checks = array_column( $site(), 'check' );
		$this->assertSame( array( 'leitvia/missing-page', 'leitvia/missing-page', 'leitvia/missing-page', 'leitvia/news-image', 'leitvia/author-bio' ), $checks );
		$this->assertSame( array( 'warning' ), array_values( array_unique( array_column( $site(), 'severity' ) ) ) );

		self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'impressum',
			)
		);
		self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_name'  => 'reach-us',
				'meta_input' => array( '_leitvia_page_kind' => 'contact' ),
			)
		);
		self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'redaktion',
			)
		);
		$image = self::factory()->attachment->create_object(
			array(
				'file'           => 'news-wide.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		wp_update_attachment_metadata(
			$image,
			array(
				'width'  => 1600,
				'height' => 900,
				'file'   => 'news-wide.jpg',
			)
		);
		set_post_thumbnail( $post, $image );
		update_post_meta( $image, '_wp_attachment_image_alt', 'A cyclist on a wide road' );
		update_user_meta( $author, 'description', 'Writes about bikes.' );
		$this->assertSame( array(), $site() );

		// Outside the news categories a post is no news.
		update_post_meta( $post, '_thumbnail_id', 0 );
		update_option( 'leitvia_studio_settings', array( 'news_categories' => array( self::factory()->category->create() ) ) );
		$this->assertSame( array(), $site() );
		$this->assertArrayNotHasKey( 'site', wp_get_ability( 'leitvia/audit-site' )->execute( array( 'after' => $post ) ) );
	}

	/**
	 * Images of the media library without alt text that published content uses, as featured image or in its markup,
	 * come as one warning with their IDs; images with alt text, unused ones, those of drafts and those marked decorative
	 * (metadata.leitviaDecorative, isDecorative) wherever they stand do not. An image decorative in one place and not in another counts.
	 */
	public function test_audit_site_media_without_alt(): void {
		$image  = static fn( string $file ): int => self::factory()->attachment->create_object(
			array(
				'file'           => $file,
				'post_mime_type' => 'image/jpeg',
			)
		);
		$cover  = $image( 'cover.jpg' );
		$inline = $image( 'inline.jpg' );
		$named  = $image( 'named.jpg' );
		$unused = $image( 'unused.jpg' );
		$draft  = $image( 'draft.jpg' );
		$mark   = $image( 'ornament.jpg' );
		$mixed  = $image( 'mixed.jpg' );
		$block  = static fn( int $id, bool $decorative ): string => '<!-- wp:image {"id":' . $id . ( $decorative ? ',"metadata":{"leitviaDecorative":true}' : '' ) . '} --><figure class="wp-block-image"><img src="z.jpg" alt="" class="wp-image-' . $id . '"/></figure><!-- /wp:image -->';
		self::factory()->post->create( array( 'post_content' => $block( $mark, true ) . $block( $mixed, true ) . '<!-- wp:image {"id":' . $mark . ',"isDecorative":true} --><figure class="wp-block-image"><img src="z.jpg" alt="" class="wp-image-' . $mark . '" role="none"/></figure><!-- /wp:image -->' ) );
		self::factory()->post->create( array( 'post_content' => '<!-- wp:group --><div class="wp-block-group">' . $block( $mark, true ) . $block( $mixed, false ) . '</div><!-- /wp:group -->' ) );
		update_post_meta( $named, '_wp_attachment_image_alt', 'A red city bike' );
		$post = self::factory()->post->create( array( 'post_content' => '<!-- wp:image {"id":' . $inline . '} --><figure class="wp-block-image"><img src="x.jpg" alt="" class="wp-image-' . $inline . '"/></figure><!-- /wp:image --><!-- wp:image {"id":' . $named . '} --><figure class="wp-block-image"><img src="y.jpg" alt="" class="wp-image-' . $named . '"/></figure><!-- /wp:image -->' ) );
		set_post_thumbnail( $post, $cover );
		set_post_thumbnail( self::factory()->post->create( array( 'post_status' => 'draft' ) ), $draft );
		$found = array_values( wp_list_filter( wp_get_ability( 'leitvia/audit-site' )->execute( array( 'limit' => 1 ) )['site'], array( 'check' => 'leitvia/media-alt' ) ) );
		$this->assertCount( 1, $found );
		$this->assertSame( 'warning', $found[0]['severity'] );
		$this->assertStringContainsString( '3 images', $found[0]['message'] );
		$this->assertStringContainsString( min( $cover, $inline ) . ', ' . max( $cover, $inline ) . ', ' . $mixed . '.', $found[0]['message'] );
		$this->assertStringNotContainsString( (string) $unused, $found[0]['message'] );
		$this->assertStringNotContainsString( ' ' . $mark . ',', $found[0]['message'] . ',' );
		$this->assertStringContainsString( 'leitvia/set-alt-text', $found[0]['fix'] );
	}

	/**
	 * A published author page or a profile of the same name with a description or a page counts as biography of a news
	 * author; the biography of the account only for an author without a name of their own.
	 */
	public function test_audit_site_author_bio_from_page_or_profile(): void {
		$bio    = static fn(): array => wp_list_filter( wp_get_ability( 'leitvia/audit-site' )->execute( array( 'limit' => 1 ) )['site'], array( 'check' => 'leitvia/author-bio' ) );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$post   = self::factory()->post->create(
			array(
				'post_author' => $author,
				'meta_input'  => array( '_leitvia_author_name' => 'Ada Example' ),
			)
		);
		$this->assertCount( 1, $bio() );
		$this->assertStringContainsString( 'Ada Example', array_values( $bio() )[0]['message'] );
		update_user_meta( $author, 'description', 'Account biography.' );
		$this->assertCount( 1, $bio(), 'the account biography is not the biography of another name' );

		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_post_meta( $post, '_leitvia_author_page', $page );
		$this->assertSame( array(), $bio(), 'author page' );

		delete_post_meta( $post, '_leitvia_author_page' );
		update_option(
			'leitvia_studio_settings',
			array(
				'organization_people' => array(
					array(
						'name'        => 'ada example',
						'description' => 'Writes about bikes.',
					),
				),
			)
		);
		$this->assertSame( array(), $bio(), 'profile with a description' );
		update_option(
			'leitvia_studio_settings',
			array(
				'organization_people' => array(
					array(
						'name' => 'Ada Example',
						'page' => $page,
					),
				),
			)
		);
		$this->assertSame( array(), $bio(), 'profile with a page' );
	}

	/**
	 * Shortcodes inside code and pre are explained examples, not rests of a builder; legal checks look at pages only.
	 */
	public function test_audit_skips_code_and_non_pages_for_legal(): void {
		$this->assertSame( array(), Content_Checks::unknown_shortcodes( '<!-- wp:paragraph --><p>Use <code>[web_root]</code> or <code>[vc_row]</code>.</p><!-- /wp:paragraph -->' ) );
		$this->assertCount( 1, Content_Checks::unknown_shortcodes( '<!-- wp:paragraph --><p>[vc_row] <code>[web_root]</code></p><!-- /wp:paragraph -->' ) );

		// A post stands in for a docs or glossary entry that explains the term.
		$entry = self::factory()->post->create( array( 'post_name' => 'impressum' ) );
		$page  = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'impressum',
			)
		);
		$items = array_column( wp_get_ability( 'leitvia/audit-site' )->execute( array( 'after' => $entry - 1 ) )['items'], null, 'post' );
		$this->assertArrayHasKey( $page, $items );
		$this->assertNotEmpty( wp_list_filter( $items[ $page ]['findings'], array( 'check' => 'leitvia/page-kind' ) ) );
		$this->assertEmpty( wp_list_filter( $items[ $entry ]['findings'], array( 'check' => 'leitvia/page-kind' ) ) );
	}

	/**
	 * The empty part post-closing of the template single leaves no element; with content it keeps its wrapper.
	 */
	public function test_empty_template_part(): void {
		// The tests site starts with another theme, so functions.php of Leitvia is not loaded; the hooks end with the test.
		switch_theme( 'leitvia' );
		require_once get_theme_file_path( 'functions.php' );
		add_filter( 'render_block_core/template-part', 'Leitvia\drop_empty_template_part' );
		$this->assertSame( '', do_blocks( '<!-- wp:template-part {"slug":"post-closing","theme":"leitvia"} /-->' ) );
		$this->assertSame( '<div class="x"><p>Text</p></div>', \Leitvia\drop_empty_template_part( '<div class="x"><p>Text</p></div>' ) );
	}

	/**
	 * A page list inside a navigation, the fallback of a site without a menu, leaves no list inside the list of the
	 * navigation; outside a navigation it keeps its own.
	 */
	public function test_page_list_in_navigation(): void {
		switch_theme( 'leitvia' );
		require_once get_theme_file_path( 'functions.php' );
		add_filter( 'render_block_core/page-list', 'Leitvia\page_list_items_in_navigation', 10, 3 );
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Kontakt',
			)
		);
		$navigation = do_blocks( '<!-- wp:navigation --><!-- wp:page-list /--><!-- /wp:navigation -->' );
		$this->assertStringContainsString( 'Kontakt', $navigation );
		$this->assertStringNotContainsString( 'wp-block-page-list', $navigation );
		$this->assertStringContainsString( '<ul class="wp-block-page-list', do_blocks( '<!-- wp:page-list /-->' ) );
	}

	/**
	 * A raw px value names its size in rem, which passes, and the rejection points to the tokens.
	 */
	public function test_px_finding_names_the_solution(): void {
		$image = static fn( string $width ): string => '<!-- wp:image {"width":"' . $width . '"} --><figure class="wp-block-image is-resized"><img src="https://example.org/a.png" alt="A map" style="width:' . $width . '"/></figure><!-- /wp:image -->';
		$found = Content_Checks::tokens( $image( '320px' ), array( 'post_type' => 'page' ) );
		$this->assertStringContainsString( '20rem', $found[0]['message'] );
		$this->assertSame( array(), Content_Checks::tokens( $image( '20rem' ), array( 'post_type' => 'page' ) ) );
		$rejected = wp_get_ability( 'leitvia/create-content' )->execute(
			array(
				'post_type' => 'page',
				'title'     => 'Map',
				'content'   => $image( '320px' ),
				'base_hash' => '',
			)
		);
		$this->assertSame( 'leitvia/get-tokens', $rejected->get_error_data()['next_ability'] );
	}

	/**
	 * Links that lead nowhere: an empty href, # alone and #id without an element of that id, each with its text and the
	 * class of the link or of the nearest element around it; ids the template gives every page, ids later in the page,
	 * real addresses and anchors without href pass.
	 */
	public function test_empty_links(): void {
		$html = '<div class="legal-note"><p><a href="">More <strong>information</strong></a></p></div>'
			. '<footer class="site-footer"><a class="to-top" href="#">Up</a> <a href="#faq">FAQ</a> <a href="#main">Skip</a> <a href="#here">Here</a></footer>'
			. '<h2 id="here">Here</h2><a href="/shipping/">Shipping</a><a>No address</a>';
		$this->assertSame(
			array(
				array(
					'href'   => '',
					'text'   => 'More information',
					'source' => 'legal-note',
				),
				array(
					'href'   => '#',
					'text'   => 'Up',
					'source' => 'to-top',
				),
				array(
					'href'   => '#faq',
					'text'   => 'FAQ',
					'source' => 'site-footer',
				),
			),
			Content_Checks::empty_links( $html )
		);
	}

	/**
	 * Audit-site renders each published page with its template and reports, once, a link that leads nowhere and that
	 * the content does not hold (a plugin that prints a link without its page), with the class it comes from. A link of
	 * the content stays with leitvia/link-text; Read_Audit::empty_links() lists both, with where they are. Links of
	 * header and footer template parts are a finding of the site, one per part.
	 */
	public function test_audit_reports_empty_links_of_the_rendered_page(): void {
		$plugin = static fn( string $html ): string => $html . '<p class="legal-note"><a href="">More information</a></p>';
		add_filter( 'render_block_core/post-content', $plugin );
		$post   = self::factory()->post->create( array( 'post_content' => '<!-- wp:paragraph --><p>Read the <a href="#">guide</a>.</p><!-- /wp:paragraph -->' ) );
		$item   = wp_get_ability( 'leitvia/audit-site' )->execute( array( 'after' => $post - 1 ) )['items'][0];
		$links  = Read_Audit::empty_links( get_post( $post ) );
		remove_filter( 'render_block_core/post-content', $plugin );
		$empty = array_values( wp_list_filter( $item['findings'], array( 'check' => 'leitvia/empty-link' ) ) );
		$this->assertCount( 1, $empty );
		$this->assertSame( 'error', $empty[0]['severity'] );
		$this->assertStringContainsString( '"More information"', $empty[0]['message'] );
		$this->assertStringContainsString( '"legal-note"', $empty[0]['message'] );
		$this->assertContains( 'leitvia/link-text', array_column( $item['findings'], 'check' ) );
		$this->assertSame(
			array( '#|guide|content', '|More information|page' ),
			array_map( static fn( array $link ): string => $link['href'] . '|' . $link['text'] . '|' . $link['in'], $links )
		);

		$draft = self::factory()->post->create(
			array(
				'post_status'  => 'draft',
				'post_content' => '<!-- wp:paragraph --><p><a href="">Draft link</a></p><!-- /wp:paragraph -->',
			)
		);
		$this->assertSame( array( '|Draft link|content' ), array_map( static fn( array $link ): string => $link['href'] . '|' . $link['text'] . '|' . $link['in'], Read_Audit::empty_links( get_post( $draft ) ) ) );

		$footer = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_name'    => 'footer',
				'post_title'   => 'Footer',
				'post_content' => '<!-- wp:paragraph --><p><a href="#">Imprint</a> <a href="/privacy/">Privacy</a></p><!-- /wp:paragraph -->',
			)
		);
		wp_set_object_terms( $footer, get_stylesheet(), 'wp_theme' );
		wp_set_object_terms( $footer, 'footer', 'wp_template_part_area' );
		$parts   = static fn(): array => array_values( wp_list_filter( Read_Audit::site(), array( 'check' => 'leitvia/empty-link' ) ) );
		$footers = array_values( array_filter( $parts(), static fn( array $finding ): bool => str_contains( $finding['message'], 'template part footer ' ) ) );
		$this->assertCount( 1, $footers );
		$this->assertStringContainsString( ': Imprint.', $footers[0]['message'] );
		wp_update_post(
			array(
				'ID'           => $footer,
				'post_content' => '<!-- wp:paragraph --><p><a href="/imprint/">Imprint</a></p><!-- /wp:paragraph -->',
			)
		);
		$this->assertSame( array(), array_filter( $parts(), static fn( array $finding ): bool => str_contains( $finding['message'], 'template part footer ' ) ) );

		// A menu that holds its links itself: a link without an address (a sample link) or to "#" leads nowhere.
		wp_update_post(
			array(
				'ID'           => $footer,
				'post_content' => '<!-- wp:navigation {"overlayMenu":"never"} --><!-- wp:navigation-link {"label":"Documentation","kind":"custom"} /--><!-- wp:navigation-link {"label":"Help","url":"#","kind":"custom"} /--><!-- wp:navigation-link {"label":"Website","url":"/","kind":"custom"} /--><!-- /wp:navigation -->',
			)
		);
		$footers = array_values( array_filter( $parts(), static fn( array $finding ): bool => str_contains( $finding['message'], 'template part footer ' ) ) );
		$this->assertCount( 1, $footers );
		$this->assertStringContainsString( 'menu links without a target (no address or # alone): Documentation, Help.', $footers[0]['message'] );

		// Menu links without a target and other links that lead nowhere are two findings, each with its own words.
		wp_update_post(
			array(
				'ID'           => $footer,
				'post_content' => '<!-- wp:paragraph --><p><a href="#nowhere">Up</a></p><!-- /wp:paragraph --><!-- wp:navigation {"overlayMenu":"never"} --><!-- wp:navigation-link {"label":"Help","url":"#","kind":"custom"} /--><!-- /wp:navigation -->',
			)
		);
		$footers = array_values( array_filter( $parts(), static fn( array $finding ): bool => str_contains( $finding['message'], 'template part footer ' ) ) );
		$this->assertCount( 2, $footers );
		$this->assertStringContainsString( 'links that lead nowhere (empty href or # without target): Up.', $footers[0]['message'] );
		$this->assertStringContainsString( 'menu links without a target (no address or # alone): Help.', $footers[1]['message'] );
	}

	/**
	 * The audit reads the rendered page for what has no name for a screen reader: what the content holds is an error, what
	 * a shortcode prints a warning, on a page visitors do not see a note. An image of the library that is printed without
	 * alt text is a note. What leitvia/alt-text reports is not named twice, see test_classic_content().
	 */
	public function test_audit_finds_what_has_no_name_on_the_rendered_page(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$photo = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		add_shortcode( 'leitvia_test_form', static fn(): string => '<form class="old-form"><input name="mail" placeholder="Mail"><label>Name <input name="name"></label><button class="old-form__send"></button></form><img src="/seal.png"><a class="old-icon" href="/shop/"></a>' . wp_get_attachment_image( $photo ) );
		kses_remove_filters();
		$post = self::factory()->post->create(
			array(
				'post_name'    => 'old-form',
				'post_content' => "<!-- wp:shortcode -->\n[leitvia_test_form]\n<!-- /wp:shortcode --><!-- wp:html --><p><img src=\"/own.jpg\"><input name=\"coupon\"></p><!-- /wp:html -->",
			)
		);
		kses_init();
		$audit = static function () use ( $post ): array {
			$found = Read_Audit::audit( $post - 1, 1 )['items'][0]['findings'];
			$found = array_filter( $found, static fn( array $f ): bool => in_array( $f['check'], array( 'leitvia/image-alt', 'leitvia/link-name', 'leitvia/button-name', 'leitvia/field-label', 'leitvia/media-alt' ), true ) );
			return array_column( array_map( static fn( array $f ): array => array( $f['check'] . ' ' . $f['severity'], $f['message'] ), $found ), 1, 0 );
		};
		$found = $audit();
		$this->assertEqualsCanonicalizing( array( 'leitvia/field-label warning', 'leitvia/field-label error', 'leitvia/button-name warning', 'leitvia/image-alt warning', 'leitvia/image-alt error', 'leitvia/link-name warning', 'leitvia/media-alt notice' ), array_keys( $found ) );
		$this->assertStringContainsString( ': mail .old-form.', $found['leitvia/field-label warning'] );
		$this->assertStringContainsString( ': coupon', $found['leitvia/field-label error'] );
		$this->assertStringContainsString( 'seal.png', $found['leitvia/image-alt warning'] );
		$this->assertStringContainsString( 'own.jpg', $found['leitvia/image-alt error'] );
		$this->assertStringContainsString( '/shop/ .old-icon', $found['leitvia/link-name warning'] );
		$this->assertStringContainsString( (string) $photo, $found['leitvia/media-alt notice'] );

		update_post_meta( $photo, '_wp_attachment_image_alt', 'A smiling mechanic' );
		update_option( \LeitviaStudio\Admin\Settings::OPTION, array( 'redirects' => array( array( 'from' => '/old-form', 'to' => '/contact/', 'status' => 301 ) ) ) + (array) get_option( \LeitviaStudio\Admin\Settings::OPTION, array() ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One row.
		$hidden = array_keys( $audit() );
		remove_shortcode( 'leitvia_test_form' );
		$this->assertNotContains( 'leitvia/media-alt notice', $hidden );
		$this->assertContains( 'leitvia/button-name notice', $hidden );
		$this->assertSame( array(), preg_grep( '/ (?:error|warning)$/', $hidden ) );
	}

	/**
	 * A page whose text reads as another language than the site names is a warning, unless the page or a section names its
	 * own language.
	 */
	public function test_audit_page_language(): void {
		$text   = '<!-- wp:paragraph --><p>' . str_repeat( 'Wir sind für Sie da und die Werkstatt ist mit der S-Bahn gut zu erreichen. ', 8 ) . '</p><!-- /wp:paragraph -->';
		$found  = static function ( string $content ): array {
			$post = self::factory()->post->create( array( 'post_content' => $content ) );
			return array_values( wp_list_filter( Read_Audit::audit( $post - 1, 1 )['items'][0]['findings'] ?? array(), array( 'check' => 'leitvia/page-language' ) ) );
		};
		$german = $found( $text );
		$this->assertCount( 1, $german );
		$this->assertSame( 'warning', $german[0]['severity'] );
		$this->assertStringContainsString( 'names the language en, but the text reads as de', $german[0]['message'] );
		$this->assertSame( array(), $found( '<!-- wp:html --><div lang="de">' . str_repeat( 'Wir sind für Sie da und die Werkstatt ist mit der S-Bahn gut zu erreichen. ', 8 ) . '</div><!-- /wp:html -->' ) );
		$this->assertSame( array(), $found( '<!-- wp:paragraph --><p>Wir sind für Sie da.</p><!-- /wp:paragraph -->' ), 'too short to tell' );
	}

	/**
	 * A template part with a link without a name or a color pair that misses the contrast is a finding of the site that
	 * names the part.
	 */
	public function test_audit_checks_the_template_parts(): void {
		$footer = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_name'    => 'footer',
				'post_title'   => 'Footer',
				'post_content' => '<!-- wp:html --><a class="icon" href="https://example.org/feed/"><i class="fa"></i></a><!-- /wp:html --><!-- wp:group {"backgroundColor":"surface","textColor":"surface-alt"} --><div class="wp-block-group has-surface-alt-color has-surface-background-color has-text-color has-background"><!-- wp:paragraph --><p>Open today</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
			)
		);
		wp_set_object_terms( $footer, get_stylesheet(), 'wp_theme' );
		wp_set_object_terms( $footer, 'footer', 'wp_template_part_area' );
		$found = array_values( array_filter( Read_Audit::site(), static fn( array $finding ): bool => str_contains( $finding['message'], 'Template part: footer.' ) ) );
		$this->assertSame( array( 'leitvia/link-name', 'leitvia/content-contrast' ), array_column( $found, 'check' ) );
		$this->assertSame( array( 'error', 'error' ), array_column( $found, 'severity' ) );
		$this->assertStringContainsString( 'https://example.org/feed/ .icon', $found[0]['message'] );
	}

	/**
	 * A dead anchor that a shortcode of a plugin prints into the content (an old page kept from a migration) is a note
	 * with its class, not an error; a page whose address a redirect takes over says that visitors do not see it. Each
	 * item names the path of its page.
	 */
	public function test_audit_notes_empty_links_of_plugin_output_and_hidden_pages(): void {
		$this->set_permalink_structure( '/%postname%/' );
		add_shortcode( 'leitvia_test_changelog', static fn(): string => '<ul class="old-changelog__list"><li><a href="#account-endpoints">Account API</a></li></ul>' );
		$post             = self::factory()->post->create(
			array(
				'post_name'    => 'old-changelog',
				'post_content' => "<!-- wp:shortcode -->\n[leitvia_test_changelog]\n<!-- /wp:shortcode -->",
			)
		);
		$audit            = static function () use ( $post ): array {
			$item = wp_get_ability( 'leitvia/audit-site' )->execute( array( 'after' => $post - 1, 'limit' => 1 ) )['items'][0]; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One call.
			return array( $item, array_values( wp_list_filter( $item['findings'], array( 'check' => 'leitvia/empty-link' ) ) ) );
		};
		[ $item, $empty ] = $audit();
		$this->assertSame( '/old-changelog/', $item['path'] );
		$this->assertCount( 1, $empty );
		$this->assertSame( 'notice', $empty[0]['severity'] );
		$this->assertStringContainsString( 'a shortcode or a block of a plugin prints it (element with the class "old-changelog__list")', $empty[0]['message'] );
		$this->assertSame( array( '#account-endpoints|Account API|output' ), array_map( static fn( array $link ): string => $link['href'] . '|' . $link['text'] . '|' . $link['in'], Read_Audit::empty_links( get_post( $post ) ) ) );

		update_option( \LeitviaStudio\Admin\Settings::OPTION, array( 'redirects' => array( array( 'from' => '/old-changelog', 'to' => '/docs/changelog/', 'status' => 301 ) ) ) + (array) get_option( \LeitviaStudio\Admin\Settings::OPTION, array() ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One row.
		[ , $empty ] = $audit();
		remove_shortcode( 'leitvia_test_changelog' );
		$this->assertStringContainsString( 'Visitors do not see this page: its address is redirected (/docs/changelog/).', $empty[0]['message'] );
		$this->assertStringContainsString( 'leitvia/trash-content', $empty[0]['fix'] );
	}

	/**
	 * Content_Checks::render_post() puts back every global it touches (main query, post with its post data, product),
	 * ends the loop with loop_end, fetches and caches no oEmbed, and renders template parts other than header and
	 * footer, so their links count for the page.
	 */
	public function test_render_post_restores_globals(): void {
		$theme  = get_stylesheet();
		$create = static function ( string $type, string $slug, string $content, string $area = '' ) use ( $theme ): void {
			$id = self::factory()->post->create(
				array(
					'post_type'    => $type,
					'post_name'    => $slug,
					'post_title'   => $slug,
					'post_content' => $content,
				)
			);
			wp_set_object_terms( $id, $theme, 'wp_theme' );
			if ( '' !== $area ) {
				wp_set_object_terms( $id, $area, 'wp_template_part_area' );
			}
		};
		$create( 'wp_template_part', 'footer', '<!-- wp:paragraph --><p><a href="#">Imprint</a></p><!-- /wp:paragraph -->', 'footer' );
		$create( 'wp_template_part', 'aside-note', '<!-- wp:paragraph --><p><a href="">Side link</a></p><!-- /wp:paragraph -->', 'uncategorized' );
		$create( 'wp_template', 'single', '<!-- wp:template-part {"slug":"aside-note"} /--><!-- wp:post-content /--><!-- wp:template-part {"slug":"footer"} /-->' );
		$url  = 'https://www.youtube.com/watch?v=leitvia01';
		$post = self::factory()->post->create( array( 'post_content' => "<!-- wp:embed {\"url\":\"$url\",\"type\":\"video\",\"providerNameSlug\":\"youtube\"} -->\n<figure class=\"wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube\"><div class=\"wp-block-embed__wrapper\">\n$url\n</div></figure>\n<!-- /wp:embed -->" ) );

		$other = get_post( self::factory()->post->create() );
		$query = new WP_Query( array( 'p' => $other->ID ) );
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- The globals of the test request.
		$GLOBALS['wp_query']     = $query;
		$GLOBALS['wp_the_query'] = $query;
		$GLOBALS['post']         = $other;
		$GLOBALS['product']      = 'shop product';
		// phpcs:enable
		setup_postdata( $other );
		$ends     = 0;
		$requests = 0;
		$end      = static function () use ( &$ends ): void {
			++$ends;
		};
		$http     = static function () use ( &$requests ) {
			++$requests;
			return new WP_Error( 'blocked' );
		};
		add_action( 'loop_end', $end );
		add_filter( 'pre_http_request', $http );
		$html = Content_Checks::render_post( get_post( $post ) );
		remove_action( 'loop_end', $end );
		remove_filter( 'pre_http_request', $http );

		$this->assertStringContainsString( 'Side link', $html );
		$this->assertStringNotContainsString( 'Imprint', $html );
		$this->assertSame( 1, $ends );
		$this->assertSame( 0, $requests );
		$this->assertSame( array(), array_filter( array_keys( get_post_meta( $post ) ), static fn( string $key ): bool => str_starts_with( $key, '_oembed_' ) ) );
		$this->assertSame( $query, $GLOBALS['wp_query'] );
		$this->assertSame( $query, $GLOBALS['wp_the_query'] );
		$this->assertSame( $other, $GLOBALS['post'] );
		$this->assertSame( $other->ID, $GLOBALS['id'] );
		$this->assertSame( 'shop product', $GLOBALS['product'] );

		// Without a post: none comes back, from a main query without posts.
		unset( $GLOBALS['post'], $GLOBALS['product'] );
		$GLOBALS['wp_query'] = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Same.
		Content_Checks::render_post( get_post( $post ) );
		$this->assertArrayNotHasKey( 'product', $GLOBALS );
		$this->assertNull( $GLOBALS['post'] ?? null );
	}

	/**
	 * Uses the content model of the fixture events.json.
	 */
	private static function events_model(): void {
		update_option( Model::OPTION, json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/model/events.json' ), true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		Model::forget();
		Registrar::register();
	}

	/**
	 * Fixes of leitvia/bindings by block ID for markup in a context.
	 *
	 * @param string               $content Markup.
	 * @param string               $type    Post type of the context.
	 * @param array<string, mixed> $context More context.
	 * @return array<string, string>
	 */
	private static function binding_fixes( string $content, string $type = 'event', array $context = array() ): array {
		$findings = Content_Checks::bindings( $content, $context + array( 'post_type' => $type ) );
		foreach ( $findings as $finding ) {
			\PHPUnit\Framework\Assert::assertSame( array( 'leitvia/bindings', 'error' ), array( $finding['check'], $finding['severity'] ) );
		}
		return array_column( $findings, 'fix', 'block' );
	}

	/**
	 * Block markup bound by metadata.bindings.
	 *
	 * @param string $source    Source.
	 * @param string $args      Arguments as JSON.
	 * @param string $attribute Attribute.
	 * @param string $block     Block name without core/.
	 */
	private static function bound( string $source, string $args, string $attribute = 'content', string $block = 'paragraph' ): string {
		$attrs = '{"metadata":{"bindings":{"' . $attribute . '":{"source":"' . $source . '","args":' . $args . '}}}}';
		return 'paragraph' === $block ? '<!-- wp:paragraph ' . $attrs . ' --><p></p><!-- /wp:paragraph -->' : '<!-- wp:' . $block . ' ' . $attrs . ' /-->';
	}

	/**
	 * Bindings that work pass: fields of the type, a field of the type of a query on a page, relations, bindable
	 * settings on any page, core/post-meta on a field, attributes core binds, core/list of Leitvia, pattern overrides
	 * and sources of core; templates and patterns take a field of any type.
	 */
	public function test_bindings_that_render(): void {
		self::events_model();
		$query = static fn( string $inner ): string => '<!-- wp:query {"queryId":3,"query":{"postType":"event","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template -->' . $inner . '<!-- /wp:post-template --></div><!-- /wp:query -->';
		$good  = array(
			'event'       => array(
				self::bound( 'leitvia/meta', '{"key":"event_venue"}' ),
				self::bound( 'leitvia/meta', '{"key":"event_start"}', 'datetime', 'post-date' ),
				self::bound( 'leitvia/meta', '{"key":"event_poster"}', 'url', 'image' ),
				self::bound( 'leitvia/relation', '{"relation":"event_speakers","field":"person_role"}' ),
				self::bound( 'leitvia/relation', '{"relation":"event_speakers","field":"url"}', 'url', 'button' ),
				self::bound( 'core/post-meta', '{"key":"event_level"}' ),
				self::bound( 'leitvia/setting', '{"key":"company_phone"}' ),
				'<!-- wp:list {"metadata":{"bindings":{"content":{"source":"leitvia/meta","args":{"key":"event_venue"}}}}} --><ul class="wp-block-list"></ul><!-- /wp:list -->',
				'<!-- wp:list-item {"metadata":{"bindings":{"content":{"source":"leitvia/meta","args":{"key":"event_venue"}}}}} --><li></li><!-- /wp:list-item -->',
			),
			'page'        => array(
				self::bound( 'leitvia/setting', '{"key":"company_phone"}' ),
				$query( self::bound( 'leitvia/meta', '{"key":"event_venue"}' ) ),
				self::bound( 'core/post-data', '{"field":"date"}', 'datetime', 'post-date' ),
				'<!-- wp:paragraph {"metadata":{"name":"Tip","bindings":{"__default":{"source":"core/pattern-overrides"}}}} --><p>Tip</p><!-- /wp:paragraph -->',
			),
			'wp_template' => array( self::bound( 'leitvia/meta', '{"key":"person_role"}' ) ),
			'wp_block'    => array( self::bound( 'leitvia/meta', '{"key":"session_speaker"}' ) ),
		);
		foreach ( $good as $type => $blocks ) {
			foreach ( $blocks as $markup ) {
				$this->assertSame( array(), self::binding_fixes( $markup, $type ), $type . ' ' . $markup );
			}
		}
	}

	/**
	 * Each binding that would render the saved content without a word is an error whose fix names the alternatives:
	 * an unknown source, an attribute core does not bind, an undeclared field, relation, relation field or setting, a
	 * setting without bindable, a field on a page outside a query, a relation through core/post-meta.
	 */
	public function test_bindings_that_render_nothing(): void {
		self::events_model();
		$cases = array(
			'unknown source'           => array( 'event', self::bound( 'acme/values', '{"key":"event_venue"}' ), 'leitvia/meta' ),
			'attribute not bound'      => array( 'event', self::bound( 'leitvia/meta', '{"key":"event_venue"}', 'url' ), 'Bind one of these attributes: content.' ),
			'block not bound'          => array( 'event', self::bound( 'leitvia/meta', '{"key":"event_poster"}', 'url', 'cover' ), 'core/image' ),
			'undeclared field'         => array( 'event', self::bound( 'leitvia/meta', '{"key":"event_colour"}' ), 'event_venue' ),
			'field of another type'    => array( 'event', self::bound( 'leitvia/meta', '{"key":"person_role"}' ), 'event_venue' ),
			'field on a page'          => array( 'page', self::bound( 'leitvia/meta', '{"key":"event_venue"}' ), 'leitvia/setting' ),
			'relation on a post'       => array( 'post', self::bound( 'leitvia/relation', '{"relation":"event_speakers"}' ), 'core/query' ),
			'core meta on a page'      => array( 'page', self::bound( 'core/post-meta', '{"key":"event_venue"}' ), 'leitvia/setting' ),
			'undeclared relation'      => array( 'event', self::bound( 'leitvia/relation', '{"relation":"event_hosts"}' ), 'event_speakers' ),
			'undeclared related field' => array( 'event', self::bound( 'leitvia/relation', '{"relation":"event_speakers","field":"event_venue"}' ), 'person_role' ),
			'setting not bindable'     => array( 'page', self::bound( 'leitvia/setting', '{"key":"company_email"}' ), 'company_phone' ),
			'undeclared setting'       => array( 'page', self::bound( 'leitvia/setting', '{"key":"opening_hours"}' ), 'company_phone' ),
			'relation as core meta'    => array( 'event', self::bound( 'core/post-meta', '{"key":"event_speakers"}' ), 'leitvia/relation' ),
			'undeclared in template'   => array( 'wp_template', self::bound( 'leitvia/meta', '{"key":"event_colour"}' ), 'person_role' ),
		);
		foreach ( $cases as $case => [ $type, $markup, $fix ] ) {
			$fixes = self::binding_fixes( $markup, $type );
			$this->assertSame( array( 'p:0' ), array_keys( $fixes ), $case );
			$this->assertStringContainsString( $fix, $fixes['p:0'], $case );
		}
		// The block of a query loop is found by its path.
		$query = '<!-- wp:query {"queryId":3,"query":{"postType":"person","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template -->' . self::bound( 'leitvia/meta', '{"key":"event_venue"}' ) . '<!-- /wp:post-template --></div><!-- /wp:query -->';
		$this->assertSame( array( 'p:0.0.0' ), array_keys( self::binding_fixes( $query, 'page' ) ) );
	}

	/**
	 * A content model that waits in the package of the write counts as declared, as in a recipe run before a person
	 * applied the model; other packages do not count.
	 */
	public function test_bindings_see_the_model_of_the_package(): void {
		self::events_model();
		$model                              = Model::current();
		$model['settings']['opening_hours'] = array(
			'type'     => 'text',
			'label'    => 'Opening hours',
			'bindable' => true,
		);
		$this->assertIsInt(
			LeitviaStudio\Gateway\Packages::add(
				'kit-run',
				array(
					'ability'   => 'leitvia/define-content-type',
					'area'      => 'structure',
					'target'    => array( 'option' => Model::OPTION ),
					'base_hash' => '',
					'level'     => 'suggest',
					'kinds'     => array(),
					'state'     => array( 'value' => $model ),
					'findings'  => array(),
				)
			)
		);
		$markup = self::bound( 'leitvia/setting', '{"key":"opening_hours"}' );
		$this->assertSame( array(), self::binding_fixes( $markup, 'page', array( 'package' => 'kit-run' ) ) );
		$this->assertCount( 1, self::binding_fixes( $markup, 'page', array( 'package' => 'other-run' ) ) );
		$this->assertCount( 1, self::binding_fixes( $markup, 'page' ) );
	}

	/**
	 * The pipeline rejects a page whose paragraph binds a field, with leitvia_check_failed and the check.
	 */
	public function test_pipeline_rejects_a_binding_that_renders_nothing(): void {
		self::events_model();
		$page   = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		$change = static fn( array $state ): array => array( 'post_content' => self::bound( 'leitvia/meta', '{"key":"event_venue"}' ) ) + $state;
		$result = Pipeline::run( new Operation( 'leitvia/test-write', 'content', array( 'post' => $page ), Hashes::document( $page ), $change ) );
		$this->assertWPError( $result );
		$this->assertSame( 'leitvia_check_failed', $result->get_error_code() );
		$this->assertContains( 'leitvia/bindings', array_column( $result->get_error_data()['findings'], 'check' ) );
	}

	/**
	 * The short call of a static card (paragraph leitvia-card-cta after the heading of the card) passes the link check
	 * while the theme Leitvia names it by that heading on render; without a heading before it, or without that filter,
	 * a vague text stays an error.
	 */
	public function test_link_text_of_a_card_call(): void {
		$call    = '<!-- wp:paragraph {"className":"leitvia-card-cta"} --><p class="leitvia-card-cta"><a href="/exhibitions/light/">Read more</a></p><!-- /wp:paragraph -->';
		$heading = '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Light and shadow</h3><!-- /wp:heading -->';
		$card    = '<!-- wp:group --><div class="wp-block-group">' . $heading . $call . '</div><!-- /wp:group -->';
		$bare    = '<!-- wp:group --><div class="wp-block-group">' . $call . '</div><!-- /wp:group -->';
		$context = array( 'post_type' => 'page' );
		$added   = ! has_filter( 'render_block_core/group', 'Leitvia\card_cta_target' );
		if ( $added ) {
			add_filter( 'render_block_core/group', 'Leitvia\card_cta_target' );
		}
		$this->assertSame( array(), Content_Checks::link_text( $card, $context ) );
		$this->assertCount( 1, Content_Checks::link_text( $bare, $context ) );
		$logo = '<!-- wp:group --><div class="wp-block-group"><!-- wp:image --><figure class="wp-block-image"><img src="/logo.svg" alt="Hive"/></figure><!-- /wp:image -->' . $call . '</div><!-- /wp:group -->';
		$this->assertSame( array(), Content_Checks::link_text( $logo, $context ), 'a logo card is named by the alt text of its logo' );
		remove_filter( 'render_block_core/group', 'Leitvia\card_cta_target' );
		$this->assertCount( 1, Content_Checks::link_text( $card, $context ) );
		if ( ! $added ) {
			add_filter( 'render_block_core/group', 'Leitvia\card_cta_target' );
		}
	}

	/**
	 * Raw values an old page had before do not stop a write that puts a section above them, though their path IDs
	 * shift (p:0 becomes p:1) and the write gives every block a leitviaId; neither do they stop applying a package with
	 * that write. A new raw value is still rejected, and only it is named.
	 */
	public function test_old_raw_values_below_a_new_section(): void {
		global $wpdb;
		$old    = '<!-- wp:paragraph {"style":{"color":{"text":"#ff0000"}}} --><p class="has-text-color" style="color:#ff0000">Old red</p><!-- /wp:paragraph -->';
		$intro  = '<!-- wp:paragraph --><p>New intro</p><!-- /wp:paragraph -->';
		$page   = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		$legacy = static function () use ( $wpdb, $page, $old ): void {
			// Content saved before Studio: no leitviaId, so the checks name blocks by path.
			$wpdb->update( $wpdb->posts, array( 'post_content' => $old ), array( 'ID' => $page ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test.
			clean_post_cache( $page );
		};
		$write  = static fn( string $content, string $area = 'content' ): Operation => new Operation( 'leitvia/test-write', $area, array( 'post' => $page ), Hashes::document( $page ), static fn( array $state ): array => array( 'post_content' => $content ) + $state );
		$legacy();
		$this->assertSame( array( 'p:0' ), array_values( array_unique( array_column( Content_Checks::tokens( $old, array( 'post_type' => 'page' ) ), 'block' ) ) ), 'the old page has a raw value' );

		$result = Pipeline::run( $write( $intro . $old ) );
		$this->assertIsArray( $result, is_wp_error( $result ) ? (string) wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertStringContainsString( 'New intro', get_post_field( 'post_content', $page, 'raw' ) );

		$green    = '<!-- wp:paragraph {"style":{"color":{"text":"#00ff00"}}} --><p class="has-text-color" style="color:#00ff00">New green</p><!-- /wp:paragraph -->';
		$rejected = Pipeline::run( $write( $green . get_post_field( 'post_content', $page, 'raw' ) ) );
		$this->assertWPError( $rejected );
		$this->assertSame( 'leitvia_check_failed', $rejected->get_error_code() );
		$findings = $rejected->get_error_data()['findings'];
		$this->assertNotEmpty( $findings );
		$this->assertSame( array( 'p:0' ), array_values( array_unique( array_column( $findings, 'block' ) ) ), (string) wp_json_encode( $findings ) );
		$this->assertStringNotContainsString( 'ff0000', (string) wp_json_encode( $findings ) );

		$legacy();
		$package = Pipeline::run( $write( $intro . $old, 'design' ) );
		$this->assertIsArray( $package, is_wp_error( $package ) ? (string) wp_json_encode( $package->get_error_data() ) : '' );
		$this->assertSame( 'package', $package['mode'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$report = \LeitviaStudio\Gateway\Packages::apply( (int) $package['package'] );
		$this->assertSame( array( 1 ), $report['applied'], (string) wp_json_encode( $report ) );
		$this->assertStringContainsString( 'New intro', get_post_field( 'post_content', $page, 'raw' ) );
	}

	/**
	 * A link to an anchor on another page of the site warns with leitvia_anchor_missing_elsewhere and the target post
	 * when that page has no such anchor, by path and by full address; anchors it has, ids of the page frame, other hosts
	 * and addresses without a post do not. audit-site reports it too.
	 */
	public function test_anchors_on_other_pages(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$target  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => 'arrival-info',
				'post_content' => '<!-- wp:heading --><h2 class="wp-block-heading" id="parking">Parking</h2><!-- /wp:heading -->',
			)
		);
		$link    = static fn( string $href ): string => '<!-- wp:paragraph --><p><a href="' . esc_url( $href ) . '">Go</a></p><!-- /wp:paragraph -->';
		$path    = wp_make_link_relative( (string) get_permalink( $target ) );
		$content = $link( $path . '#parking' ) . $link( $path . '#bus' ) . $link( get_permalink( $target ) . '#train' ) . $link( 'https://elsewhere.example/arrival-info/#bus' ) . $link( $path . '#top' ) . $link( '/no-such-page/#bus' );
		$found   = Content_Checks::anchors( $content, array( 'post_type' => 'post' ) );
		$this->assertSame( array( 'leitvia_anchor_missing_elsewhere', 'leitvia_anchor_missing_elsewhere' ), array_column( $found, 'code' ), (string) wp_json_encode( $found ) );
		$this->assertSame( array( 'bus', 'train' ), array_column( $found, 'anchor' ) );
		$this->assertSame( array( $target, $target ), array_column( $found, 'target' ) );
		$this->assertSame( array( 'p:1', 'p:2' ), array_column( $found, 'block' ) );
		$this->assertSame( array( 'warning', 'warning' ), array_column( $found, 'severity' ) );
		$this->assertStringContainsString( (string) $target, $found[0]['fix'] );

		// A link to the address of the post being written finds the anchors of its new content, not of the saved one.
		$own     = $link( $path . '#parking-new' ) . '<!-- wp:heading --><h2 class="wp-block-heading" id="parking-new">Parking</h2><!-- /wp:heading -->';
		$context = array(
			'post_type' => 'page',
			'post'      => $target,
		);
		$this->assertSame( array(), Content_Checks::anchors( $own, $context ), 'the new content of the post counts' );
		$this->assertCount( 1, Content_Checks::anchors( $link( $path . '#parking-new' ), $context ), 'an anchor the new content lacks still warns' );

		$post  = self::factory()->post->create( array( 'post_content' => $content ) );
		$items = wp_get_ability( 'leitvia/audit-site' )->execute( array( 'after' => $post - 1 ) )['items'];
		$this->assertSame( $post, $items[0]['post'] );
		$this->assertSame( array( 'bus', 'train' ), array_column( wp_list_filter( $items[0]['findings'], array( 'code' => 'leitvia_anchor_missing_elsewhere' ) ), 'anchor' ) );

		// A page with the output of a plugin (a shortcode it registered) may get its ids at runtime: a note, no warning.
		add_shortcode( 'plans_table', static fn(): string => '<div id="enterprise"></div>' );
		wp_update_post(
			array(
				'ID'           => $target,
				'post_content' => '<!-- wp:shortcode -->[plans_table]<!-- /wp:shortcode -->',
			)
		);
		$found = Content_Checks::anchors( $link( $path . '#enterprise' ), array( 'post_type' => 'post' ) );
		remove_shortcode( 'plans_table' );
		$this->assertSame( array( 'leitvia_anchor_of_plugin' ), array_column( $found, 'code' ) );
		$this->assertContains( 'leitvia_anchor_of_plugin', Content_Checks::NOTE_CODES );
	}

	/**
	 * The anti-AI rules of the skill leitvia-page: each kind of mark is found with the words around it, everyday text
	 * and code are not, and the fix tells the agent to tell the person.
	 */
	public function test_ai_tells(): void {
		$context = array( 'post_type' => 'page' );
		$found   = static fn( string $html, array $more = array() ): array => Content_Checks::ai_tells( "<!-- wp:paragraph -->\n<p>$html</p>\n<!-- /wp:paragraph -->", $more + $context );
		foreach ( array(
			'dash'       => "Open daily \u{2013} even on Sundays",
			'entity'     => 'Open daily &mdash; even on Sundays',
			'hyphen'     => 'Open daily - even on Sundays',
			'middle dot' => "Haar \u{B7} Munich",
			'arrow'      => "Read the prices \u{2192}",
			'emoji'      => "Fresh bread \u{1F35E} every day",
			'phrase'     => 'We leverage our ovens',
			'German'     => 'Eine ganzheitliche Beratung',
			'umlaut'     => 'Brot fuer jeden Tag',
			'promise'    => 'Our site is fully accessible',
			'alt'        => "<img src=\"a.webp\" alt=\"Bakery \u{2013} front\"/>",
		) as $kind => $html ) {
			$this->assertSame( array( 'leitvia/ai-tells warning p:0' ), array_map( static fn( array $f ): string => $f['check'] . ' ' . $f['severity'] . ' ' . $f['block'], $found( $html ) ), $kind );
		}
		foreach ( array(
			'plain'    => "Open daily, even on Sundays. Block-based, 10 to 20 loaves, 4.90 \u{20AC}.",
			'code'     => "Type <code>a -> b \u{2013} c</code> here",
			'word'     => "The colour of the col\u{B7}legi in Bahnhofstrasse 3",
			'denial'   => 'No tool makes a site fully accessible? It is not fully accessible.',
			'question' => 'Is this site fully accessible?',
			'cells'    => "\u{2713}",
		) as $kind => $html ) {
			$this->assertSame( array(), $found( $html ), $kind );
		}
		$one = $found( "Bread \u{2013} cake \u{2013} rolls \u{2013} tea \u{2013} coffee" )[0];
		$this->assertStringContainsString( 'and 1 more', $one['message'] );
		$this->assertStringContainsString( 'Tell the person', $one['fix'] );
		// Title and excerpt count for the page; a legal text keeps its wording.
		$this->assertSame( array( '' ), array_column( $found( 'Plain.', array( 'texts' => array( "Bread \u{2013} fresh", '' ) ) ), 'block' ) );
		$this->assertSame( array(), $found( "Visitors \u{2013} you", array( 'kind' => 'privacy' ) ) );
	}

	/**
	 * A write with such marks goes live all the same and names them; audit-site gives one notice per page, none for a
	 * legal page.
	 */
	public function test_ai_tells_hold_nothing_back(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$text = "<!-- wp:paragraph -->\n<p>Open daily \u{2013} even on Sundays</p>\n<!-- /wp:paragraph -->";
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Bakery',
				'post_excerpt' => 'Bread from Haar.',
				'post_content' => $text . "\n\n" . $text,
			)
		);
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'impressum',
				'post_title'   => 'Impressum',
				'post_content' => $text,
			)
		);
		$items = array_column( wp_get_ability( 'leitvia/audit-site' )->execute( array( 'after' => $page - 1 ) )['items'], null, 'slug' );
		$tells = array_values( wp_list_filter( $items['bakery']['findings'], array( 'check' => 'leitvia/ai-tells' ) ) );
		$this->assertCount( 1, $tells );
		$this->assertSame( array( 'notice', 2 ), array( $tells[0]['severity'], count( $tells[0]['blocks'] ) ) );
		$this->assertStringStartsWith( '2 texts of this page', $tells[0]['message'] );
		$this->assertSame( array(), wp_list_filter( $items['impressum']['findings'], array( 'check' => 'leitvia/ai-tells' ) ) );
	}
}
