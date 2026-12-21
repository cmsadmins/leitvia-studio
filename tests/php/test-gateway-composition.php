<?php
/**
 * Gateway composition check: parity with the Node checker, the ability and the check in the pipeline.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Abilities\Read_Composition;
use LeitviaStudio\Gateway\Composition;
use LeitviaStudio\Gateway\Content_Checks;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Operation;
use LeitviaStudio\Gateway\Pipeline;

/**
 * Same fixtures as tests/unit/composition.test.mjs.
 */
class Test_Gateway_Composition extends WP_UnitTestCase {

	private const FIXTURES = __DIR__ . '/../fixtures/composition/';

	/**
	 * Leitvia theme, an agent at "autonomous" in the structure area.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		update_option(
			Gateway::OPTION,
			array(
				'overrides' => array(
					'areas' => array(
						'content'   => 'autonomous',
						'structure' => 'autonomous',
					),
					'kinds' => Gateway::KINDS,
				),
			) + Gateway::DEFAULTS
		);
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
	 * Contract data of the theme.
	 *
	 * @return array<string, mixed>
	 */
	private static function contract(): array {
		return leitvia_studio_contract()->data();
	}

	/**
	 * Fixtures by file name.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function provide_fixtures(): array {
		$cases = array();
		foreach ( glob( self::FIXTURES . '*.json' ) as $file ) {
			$cases[ basename( $file, '.json' ) ] = array( json_decode( (string) file_get_contents( $file ), true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		}
		return $cases;
	}

	/**
	 * Same findings (rule, index) and score as the Node checker for every fixture.
	 *
	 * @dataProvider provide_fixtures
	 *
	 * @param array<string, mixed> $fixture Fixture.
	 */
	public function test_fixture_parity( array $fixture ): void {
		$contract = array(
			'labPatterns'   => $fixture['labPatterns'] ?? array(),
			'mediaPatterns' => $fixture['mediaPatterns'] ?? array(),
			'proseBlocks'   => $fixture['proseBlocks'] ?? array(),
			'addonPatterns' => $fixture['addonPatterns'] ?? array(),
		) + self::contract();
		$result   = Composition::score( $fixture['sections'], $contract, (string) ( $fixture['template'] ?? '' ), (array) ( $fixture['tones'] ?? array() ), (array) ( $fixture['mirrored'] ?? array() ), (string) ( $fixture['frame'] ?? '' ), (array) ( $fixture['continued'] ?? array() ) );
		$this->assertSame( $fixture['issues'], array_map( static fn( array $issue ): array => array( $issue['rule'], $issue['index'] ), $result['issues'] ) );
		$this->assertSame( $fixture['score'], $result['score'] );
	}

	/**
	 * Every example of the contract has a fixture and reaches the minimum score.
	 */
	public function test_examples_reach_minimum(): void {
		$sections = array_map( static fn( array $fixture ): array => $fixture[0]['sections'], self::provide_fixtures() );
		foreach ( self::contract()['examples'] as $example ) {
			$this->assertContains( $example['sections'], $sections, $example['name'] );
			$this->assertGreaterThanOrEqual( 80, Composition::score( $example['sections'], self::contract(), 'page-landing' )['score'], $example['name'] );
		}
	}

	/**
	 * Messages read like the Node ones.
	 */
	public function test_messages(): void {
		$issues = Composition::check( array( 'leitvia/hero-centered', 'leitvia/content-text-media', 'leitvia/content-two-columns' ), self::contract() );
		$this->assertSame( 'Sections 2 and 3 are both split/surface; give one of them another ground (backgroundColor surface or surface-alt on its outer block, or the block style Inverse), put its media on the other side (block style Media right), or move another section between them.', $issues[0]['message'] );
		$issues = Composition::check( array( 'leitvia/hero-split-image', 'leitvia/content-feature-grid', 'leitvia/content-faq', 'leitvia/teaser-services', 'leitvia/content-steps' ), self::contract() );
		$this->assertSame( 'Sections 1 to 4 have no break; add one of: tone image, accent or ink; layout full-bleed; pattern leitvia/content-quote; a media section (video, gallery or wide image).', $issues[0]['message'] );
		$issues = Composition::check( array( 'leitvia/hero-centered', 'core/columns', 'leitvia/no-such-pattern' ), self::contract() );
		$this->assertSame( 'Section 2 is a layout built by hand with core/columns; replace it with a pattern from leitvia/list-patterns. Text, lists, images, galleries and accordions between sections need no pattern.', $issues[0]['message'] );
		$this->assertSame( 'Section 3 uses unknown pattern leitvia/no-such-pattern; use a pattern from leitvia/list-patterns.', $issues[1]['message'] );
	}

	/**
	 * A page of a subject built with care, as it is saved: text, drawings and galleries between the sections, the same
	 * pattern on another ground and with the media on the other side, a video. No finding. The same sections without
	 * the text, the grounds and the sides are monotone and score low, with the block ID and the way out per finding.
	 */
	public function test_saved_page_counts_as_built(): void {
		_register_theme_block_patterns();
		$section = static fn( string $slug, string $id, string $attrs = '', string $inner = '' ): string => '<!-- wp:group {"metadata":{"patternName":"' . $slug . '","leitviaId":"' . $id . '"}' . $attrs . '} --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		$text    = '<!-- wp:paragraph --><p>How the joint is built.</p><!-- /wp:paragraph -->';
		$right   = '<!-- wp:columns {"className":"is-style-media-right"} --><div class="wp-block-columns is-style-media-right"></div><!-- /wp:columns -->';
		$figures = 'leitvia/content-text-media';
		$careful = $text
			. $section( $figures, 'aaaa0001', ',"backgroundColor":"surface"' )
			. '<!-- wp:gallery --><figure class="wp-block-gallery"></figure><!-- /wp:gallery -->'
			. $section( $figures, 'aaaa0002', ',"backgroundColor":"surface"' )
			. $section( $figures, 'aaaa0003', ',"backgroundColor":"surface-alt"', $right )
			. $section( 'leitvia/content-video', 'aaaa0004', ',"backgroundColor":"surface"' )
			. $section( $figures, 'aaaa0005', ',"backgroundColor":"surface"' )
			. '<!-- wp:group --><div class="wp-block-group">' . $text . '<!-- wp:list --><ul class="wp-block-list"></ul><!-- /wp:list --></div><!-- /wp:group -->'
			. '<!-- wp:leitvia/faq /-->'
			. $section( $figures, 'aaaa0006', ',"backgroundColor":"surface"', $right )
			. $section( 'leitvia/cta-contact', 'aaaa0007', ',"backgroundColor":"surface-alt"' );
		$this->assertSame( array( 'core/paragraph', $figures, 'core/gallery', $figures, $figures, 'leitvia/content-video', $figures, 'core/group', 'leitvia/faq', $figures, 'leitvia/cta-contact' ), Composition::sections( $careful ) );
		$this->assertSame( array( 4, 9 ), Composition::mirrored( $careful ) );
		$this->assertSame( 'aaaa0003', Composition::ids( $careful )[4] );
		$this->assertSame( 'surface-alt', Composition::tones( $careful )[4] );

		$create  = fn( string $content ): int => self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $content,
				'meta_input'   => array( '_wp_page_template' => 'page' ),
			)
		);
		$ability = wp_get_ability( 'leitvia/check-composition' );
		$result  = $ability->execute( array( 'post' => $create( $careful ) ) );
		$this->assertSame( array(), $result['issues'], wp_json_encode( $result['issues'] ) );
		$this->assertSame( 100, $result['score'] );

		// The outline scores like the page once it names the ground and the side its edits set.
		$slugs   = array( $figures, $figures, $figures, 'leitvia/content-video', $figures, 'leitvia/cta-contact' );
		$outline = $ability->execute(
			array(
				'slugs'    => $slugs,
				'template' => 'page',
				'tones'    => array( '2' => 'surface-alt' ),
				'mirrored' => array( 2 ),
			)
		);
		$this->assertIsArray( $outline, is_wp_error( $outline ) ? $outline->get_error_message() : '' );
		// The third section repeats the pattern on another ground with its media on the other side: it starts the density run anew.
		$this->assertSame( array( array( 'noAdjacentRepeat', 1 ) ), array_map( static fn( array $issue ): array => array( $issue['rule'], $issue['index'] ), $outline['issues'] ) );
		// An empty tone is the tone of the pattern, so it scores as if it were not sent.
		$same = $ability->execute(
			array(
				'slugs'    => $slugs,
				'template' => 'page',
				'tones'    => array(
					'0' => '',
					'2' => 'surface-alt',
				),
				'mirrored' => array( 2 ),
			)
		);
		$this->assertIsArray( $same, is_wp_error( $same ) ? $same->get_error_message() : '' );
		$this->assertSame( $outline['score'], $same['score'] );

		$plain    = array_map( static fn( int $n ): string => $section( $figures, 'bbbb000' . $n, ',"backgroundColor":"surface"' ), range( 1, 6 ) );
		$monotone = $ability->execute( array( 'post' => $create( implode( '', $plain ) ) ) );
		$this->assertLessThan( 50, $monotone['score'] );
		$this->assertSame( 'bbbb0002', $monotone['issues'][0]['block'] );
		$this->assertSame( 'bbbb0002', $monotone['suggestions'][0]['block'] );
		$this->assertStringContainsString( 'block style Media right', $monotone['issues'][0]['message'] );
		$this->assertContains( 'maxDensityRun', array_column( $monotone['issues'], 'rule' ) );
		$this->assertContains( 'breakWithin', array_column( $monotone['issues'], 'rule' ) );

		// A what-if on the saved page: tones and mirrored lie over what its blocks set.
		$better = $ability->execute(
			array(
				'post'     => $create( implode( '', $plain ) ),
				'tones'    => array( '1' => 'surface-alt' ),
				'mirrored' => array( 3 ),
			)
		);
		$this->assertGreaterThan( $monotone['score'], $better['score'] );

		// A section laid out by hand is still no pattern, also inside a group.
		$hand = '<!-- wp:group --><div class="wp-block-group"><!-- wp:columns --><div class="wp-block-columns"></div><!-- /wp:columns --></div><!-- /wp:group -->';
		$this->assertSame( array( $figures, 'core/columns' ), Composition::sections( $section( $figures, 'cccc0001' ) . $hand ) );
		$this->assertSame( array( 'unknownPattern' ), array_column( Composition::check( array( $figures, 'core/columns' ), self::contract(), 'page' ), 'rule' ) );

		// Tiles below a section with only the h3 of their entries continue it: no repeat next to it.
		$h2     = '<!-- wp:heading --><h2 class="wp-block-heading">Offers</h2><!-- /wp:heading -->';
		$h3     = '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Coffee</h3><!-- /wp:heading -->';
		$joined = $section( $figures, 'dddd0001', '', $h2 ) . $section( $figures, 'dddd0002', '', $h3 ) . $section( $figures, 'dddd0003', '', $h2 );
		$this->assertSame( array( 1 ), Composition::continued( $joined ) );
		$found = array_map( static fn( array $issue ): array => array( $issue['rule'], $issue['index'] ), $ability->execute( array( 'post' => $create( $joined ) ) )['issues'] );
		$this->assertNotContains( array( 'noAdjacentRepeat', 1 ), $found );
		$this->assertContains( array( 'noAdjacentRepeat', 2 ), $found );
	}

	/**
	 * Sections of saved markup: patternName of root blocks, block names otherwise, template parts skipped; markup
	 * without any pattern is no composed page.
	 */
	public function test_sections_from_markup(): void {
		$markup = '<!-- wp:template-part {"slug":"header"} /-->'
			. "\n\n" . '<!-- wp:group {"metadata":{"patternName":"leitvia/hero-centered"}} --><div class="wp-block-group"></div><!-- /wp:group -->'
			. "\n\n" . '<!-- wp:paragraph --><p>Lead</p><!-- /wp:paragraph -->'
			. "\n\n" . '<!-- wp:group {"metadata":{"patternName":"leitvia/cta-banner"}} --><div class="wp-block-group"></div><!-- /wp:group -->';
		$this->assertSame( array( 'leitvia/hero-centered', 'core/paragraph', 'leitvia/cta-banner' ), Composition::sections( $markup ) );
		$this->assertSame( array(), Composition::sections( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' ) );
	}

	/**
	 * A section made dark on its root block (Inverse, ink or accent ground) counts with that tone: a stage switched to
	 * Inverse breaks a run of light sections, so a saved page scores like its tones and not like its patterns. A list
	 * of slugs takes the same tones as input.
	 */
	public function test_tones_from_markup(): void {
		$markup = '<!-- wp:template-part {"slug":"header"} /-->'
			. '<!-- wp:group {"metadata":{"patternName":"leitvia/hero-split-image"},"className":"is-style-inverse","backgroundColor":"surface"} --><div class="wp-block-group is-style-inverse"></div><!-- /wp:group -->'
			. '<!-- wp:group {"metadata":{"patternName":"leitvia/content-faq"},"backgroundColor":"surface-alt"} --><div class="wp-block-group"></div><!-- /wp:group -->'
			. '<!-- wp:group {"metadata":{"patternName":"leitvia/cta-banner"},"backgroundColor":"accent"} --><div class="wp-block-group"></div><!-- /wp:group -->';
		$this->assertSame(
			array(
				0 => 'ink',
				1 => 'surface-alt',
				2 => 'accent',
			),
			Composition::tones( $markup )
		);

		$slugs  = array( 'leitvia/hero-split-image', 'leitvia/content-feature-grid', 'leitvia/content-faq', 'leitvia/teaser-services', 'leitvia/content-steps', 'leitvia/cta-contact' );
		$light  = self::page_markup( $slugs );
		$dark   = str_replace( '{"metadata":{"patternName":"leitvia/content-faq"}}', '{"metadata":{"patternName":"leitvia/content-faq"},"className":"is-style-inverse"}', $light );
		$create = fn( string $content ): int => self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $content,
				'meta_input'   => array( '_wp_page_template' => 'page-landing' ),
			)
		);
		$this->assertSame( 85, Read_Composition::check( array( 'post' => $create( $light ) ) )['score'] );
		$this->assertSame( 95, Read_Composition::check( array( 'post' => $create( $dark ) ) )['score'] );
		// A planned page scores like the saved one when the call names the tones its edits will set.
		$this->assertSame(
			85,
			Read_Composition::check(
				array(
					'slugs'    => $slugs,
					'template' => 'page-landing',
				)
			)['score']
		);
		$planned = Read_Composition::check(
			array(
				'slugs'    => $slugs,
				'template' => 'page-landing',
				'tones'    => array( '2' => 'ink' ),
			)
		);
		$this->assertSame( 95, $planned['score'] );
	}

	/**
	 * A page on the template page with its intro as paragraphs scores like its patterns, as a saved page too.
	 */
	public function test_intro_of_a_saved_page(): void {
		$text = '<!-- wp:paragraph --><p>How to reach us.</p><!-- /wp:paragraph -->';
		$post = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $text . $text . '<!-- wp:group {"metadata":{"patternName":"leitvia/cta-contact"}} --><div class="wp-block-group"></div><!-- /wp:group -->',
			)
		);
		$this->assertSame( 100, Read_Composition::check( array( 'post' => $post ) )['score'] );
	}

	/**
	 * The ability scores slugs or a saved page and names patterns that fix a finding.
	 */
	public function test_ability(): void {
		$ability = wp_get_ability( 'leitvia/check-composition' );
		$this->assertNotNull( $ability );
		$this->assertTrue( $ability->get_meta()['annotations']['readonly'] );

		$result = $ability->execute( array( 'slugs' => array( 'leitvia/hero-centered', 'leitvia/content-text-media', 'leitvia/content-two-columns', 'leitvia/cta-banner' ) ) );
		$this->assertSame( 90, $result['score'] );
		$this->assertSame( 80, $result['min_score'] );
		$suggestion = $result['suggestions'][0];
		$this->assertSame( array( 'noAdjacentRepeat', 2 ), array( $suggestion['rule'], $suggestion['index'] ) );
		$this->assertNotEmpty( $suggestion['replace_with'] );
		$this->assertLessThanOrEqual( 3, count( $suggestion['replace_with'] ) );
		$this->assertStringContainsString( 'Replace section 3 with', $suggestion['message'] );
		foreach ( $suggestion['replace_with'] as $slug ) {
			$try    = array( 'leitvia/hero-centered', 'leitvia/content-text-media', $slug, 'leitvia/cta-banner' );
			$better = Composition::score( $try, self::contract() );
			$this->assertGreaterThan( 90, $better['score'], $slug );
		}

		$page   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => self::page_markup( array( 'leitvia/hero-centered', 'leitvia/content-quote', 'leitvia/cta-contact' ) ),
				'meta_input'   => array( '_wp_page_template' => 'page' ),
			)
		);
		$result = $ability->execute( array( 'post' => $page ) );
		$this->assertSame( array( 'leitvia/hero-centered', 'leitvia/content-quote', 'leitvia/cta-contact' ), $result['sections'] );
		$this->assertSame( array( 'heroTemplate' ), array_column( $result['issues'], 'rule' ) );

		$private = self::factory()->post->create( array( 'post_status' => 'private' ) );
		$this->assertSame( 'leitvia_out_of_scope', Read_Composition::check( array( 'post' => $private ) )->get_error_code() );
		$this->assertSame( 'leitvia_invalid_input', Read_Composition::check( array( 'slugs' => array() ) )->get_error_code() );
	}

	/**
	 * The finding firstScreen (no points): with the measured model of its pattern (docs.firstScreen of hero-centered) a
	 * stage is judged by the lines of its heading and text before the first button at 1440 x 900 and 390 x 844, a
	 * service bar in the header counts, the front page has no breadcrumbs; a stage without a model is held to the
	 * lengths of its pattern. Buttons before the text and stages without a button pass, pattern slugs alone are not read.
	 */
	public function test_first_screen(): void {
		$stage = static fn( string $heading, string $text, bool $buttons_first = false, string $pattern = 'leitvia/hero-centered' ): string => '<!-- wp:group {"metadata":{"patternName":"' . $pattern . '"}} --><div class="wp-block-group">'
			. ( $buttons_first ? '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/contact/">Contact</a></div><!-- /wp:button --></div><!-- /wp:buttons -->' : '' )
			. '<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">' . $heading . '</h1><!-- /wp:heading --><!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->'
			. ( $buttons_first ? '' : '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/contact/">Contact</a></div><!-- /wp:button --></div><!-- /wp:buttons -->' )
			. '</div><!-- /wp:group -->';
		$rest  = "\n\n" . '<!-- wp:group {"metadata":{"patternName":"leitvia/content-quote"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$long  = str_repeat( 'A heading that goes on ', 5 );
		$model = self::contract()['patterns'][ array_search( 'leitvia/hero-centered', array_column( self::contract()['patterns'], 'slug' ), true ) ]['docs']['firstScreen']['390x844'];
		$this->assertCount( 5, $model, 'hero-centered has a measured model' );
		$this->assertNull( Composition::first_screen( $stage( 'Care for your bike', 'Short text.' ) . $rest, self::contract() ) );
		$this->assertNull( Composition::first_screen( $stage( $long, str_repeat( 'Text. ', 80 ), true ) . $rest, self::contract() ) );
		$this->assertNull( Composition::first_screen( self::page_markup( array( 'leitvia/hero-centered' ) ), self::contract() ), 'no button' );
		$this->assertNull( Composition::first_screen( $stage( $long, 'Short text.' ) . $rest, self::contract() ), 'a long heading alone fits by the model' );
		$finding = Composition::first_screen( $stage( $long, str_repeat( 'Text. ', 80 ) ) . $rest, self::contract() );
		$this->assertSame( array( 'firstScreen', 0 ), array( $finding['rule'], $finding['index'] ) );
		$this->assertStringContainsString( '390 x 844', $finding['message'] );
		$this->assertStringContainsString( mb_strlen( trim( $long ) ) . ' characters', $finding['message'] );

		// As many lines as the room at 390 x 844 takes: a service bar pushes the button out, the front page has room.
		$lines = intdiv( $model[4], $model[3] ) + 1;
		$fits  = $stage( 'Care for your bike', str_repeat( 'x', $model[2] * $lines ) ) . $rest;
		$this->assertNull( Composition::first_screen( $fits, self::contract() ) );
		$bar = Composition::first_screen( $fits, self::contract(), array( 'service_bar' => true ) );
		$this->assertStringContainsString( '390 x 844', $bar['message'] );
		$this->assertStringNotContainsString( '1440 x 900', $bar['message'] );
		$this->assertNull( Composition::first_screen( $fits, self::contract(), array( 'front' => true ) ) );

		$this->assertStringContainsString( 'at most 70', Composition::first_screen( $stage( $long, 'Short text.', false, 'leitvia/no-model' ) . $rest, self::contract() )['message'], 'without a model the lengths count' );

		$page   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $stage( $long, str_repeat( 'Text. ', 80 ) ) . $rest,
				'meta_input'   => array( '_wp_page_template' => 'page-landing' ),
			)
		);
		$result = Read_Composition::check( array( 'post' => $page ) );
		$this->assertContains( 'firstScreen', array_column( $result['issues'], 'rule' ) );
		$this->assertSame( Composition::score( $result['sections'], self::contract(), 'page-landing' )['score'], $result['score'], 'no points' );
	}

	/**
	 * Section patterns of an add-on (registry patterns) join the contract data as addonPatterns, so composition knows
	 * them, and so do its header and footer patterns; an entry outside these areas is refused.
	 */
	public function test_addon_patterns(): void {
		$this->setExpectedIncorrectUsage( 'LeitviaStudio\Extension\Registry::register' );
		$composition = array(
			'tone'    => 'surface',
			'density' => 'dense',
			'layout'  => 'list',
			'weight'  => 'medium',
			'role'    => 'detail',
			'width'   => 'wide',
		);
		$register    = static function ( \LeitviaStudio\Extension\Studio $studio ) use ( $composition ): void {
			$studio->extensions()->register(
				'test-addon',
				array(
					'label'           => 'Test add-on',
					'version'         => '1.0.0',
					'requires_studio' => '0.1.0',
					'requires_api'    => LEITVIA_STUDIO_API,
				)
			);
			$studio->registry( 'patterns' )->register(
				'test-addon/events',
				array(
					'title'       => 'Events',
					'description' => 'Upcoming events.',
					'area'        => 'content',
					'composition' => $composition,
				),
				'test-addon'
			);
			$studio->registry( 'patterns' )->register(
				'test-addon/header',
				array(
					'title'       => 'Header',
					'description' => 'A header.',
					'area'        => 'header',
					'composition' => $composition,
				),
				'test-addon'
			);
			$studio->registry( 'patterns' )->register(
				'test-addon/sidebar',
				array(
					'title'       => 'Sidebar',
					'description' => 'A sidebar.',
					'area'        => 'sidebar',
					'composition' => $composition,
				),
				'test-addon'
			);
		};
		add_action( 'leitvia_studio_init', $register, 20 );
		leitvia_studio()->reset_for_tests();
		remove_action( 'leitvia_studio_init', $register, 20 );
		$addon = leitvia_studio_contract()->data()['addonPatterns'];
		// A header or footer of an add-on (the area of a template part) joins as well, for update-template-part.
		$this->assertSame( array( 'test-addon/events', 'test-addon/header' ), array_column( $addon, 'slug' ) );
		$this->assertSame( $composition, $addon[0]['composition'] );
		$this->assertArrayNotHasKey( 'owner', $addon[0] );
		$slugs = array( 'leitvia/hero-centered', 'test-addon/events', 'leitvia/cta-contact' );
		$this->assertNotContains( 'unknownPattern', array_column( Composition::check( $slugs, leitvia_studio_contract()->data() ), 'rule' ) );
		$theme = array_diff_key( leitvia_studio_contract()->data(), array( 'addonPatterns' => true ) );
		$this->assertContains( 'unknownPattern', array_column( Composition::check( $slugs, $theme ), 'rule' ) );
	}

	/**
	 * Approved Lab patterns count as known sections, with the composition of the theme pattern they vary; drafts join
	 * as pending and cost no points (pendingPattern). compose-page names Lab sections core/block/<ID> as core does, and
	 * sections() reads them as block:<ID>.
	 */
	public function test_lab_patterns(): void {
		$lab      = fn( string $status, array $meta = array() ): int => self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>Lab</p><!-- /wp:paragraph -->',
				'meta_input'   => array( '_leitvia_lab_status' => $status ) + $meta,
			)
		);
		$grid     = $lab( 'approved', array( '_leitvia_lab_source_pattern' => 'leitvia/content-feature-grid' ) );
		$variant  = $lab( 'approved', array( '_leitvia_lab_variant_of' => $grid ) );
		$own      = $lab( 'approved' );
		$draft    = $lab( 'draft' );
		$slugs    = array( 'leitvia/hero-centered', 'block:' . $grid, 'block:' . $own, 'block:' . $draft, 'leitvia/cta-contact' );
		$contract = Composition::lab( $slugs, self::contract() );
		$this->assertSame( array( 'block:' . $grid, 'block:' . $own, 'block:' . $draft ), array_column( $contract['labPatterns'], 'slug' ) );
		$this->assertSame( 'draft', $contract['labPatterns'][2]['pending'] );
		$this->assertSame( array_column( self::contract()['patterns'], 'composition', 'slug' )['leitvia/content-feature-grid'], $contract['labPatterns'][0]['composition'] );
		$this->assertArrayNotHasKey( 'composition', $contract['labPatterns'][1] );
		$this->assertSame( $contract['labPatterns'][0]['composition'], Composition::lab( array( 'block:' . $variant ), self::contract() )['labPatterns'][0]['composition'] );

		$result = Read_Composition::check( array( 'slugs' => $slugs ) );
		$this->assertSame( array( array( 'pendingPattern', 3 ) ), array_map( static fn( array $issue ): array => array( $issue['rule'], $issue['index'] ), $result['issues'] ) );
		$this->assertSame( 100, $result['score'], 'The approval is no matter of the score.' );

		$markup = '<!-- wp:group {"metadata":{"patternName":"leitvia/hero-centered"}} --><div class="wp-block-group"></div><!-- /wp:group -->'
			. '<!-- wp:paragraph {"metadata":{"patternName":"core/block/' . $grid . '"}} --><p>Lab</p><!-- /wp:paragraph -->';
		$this->assertSame( array( 'leitvia/hero-centered', 'block:' . $grid ), Composition::sections( $markup ) );
		$this->assertSame( array(), Composition::page( $markup, array( 'post_type' => 'page' ) ) );
	}

	/**
	 * The check is registered with scope page; below the minimum it warns, and an autonomous write becomes a package.
	 * An existing page that scored low before and does not get worse is no warning.
	 */
	public function test_check_downgrades_autonomous_writes(): void {
		$this->assertArrayHasKey( Composition::CHECK, leitvia_studio()->registry( 'checks' )->all( array( 'scope' => 'page' ) ) );
		$good = self::page_markup( array( 'leitvia/hero-centered', 'leitvia/content-quote', 'leitvia/cta-contact' ) );
		// 75: an unknown section.
		$low = self::page_markup( array( 'leitvia/hero-centered', 'leitvia/no-such-pattern', 'leitvia/cta-contact' ) );
		$this->assertSame( array(), Composition::page( $good, array( 'post_type' => 'page' ) ) );
		$found = Composition::page( $low, array( 'post_type' => 'page' ) );
		$this->assertSame( 'warning', $found[0]['severity'] );
		$this->assertSame( 75, $found[0]['score'] );
		$this->assertSame( array(), Composition::page( $low, array( 'post_type' => 'leitvia_tokens' ) ) );
		// A design exception holds nothing back: given with the write, or kept by the page.
		$this->assertSame( array(), Composition::page( $low, array( 'post_type' => 'page', 'design' => 'Approved design file' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One context.
		$designed = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $low,
				'meta_input'   => array( Composition::DESIGN_META => 'Approved design file' ),
			)
		);
		$this->assertSame( array(), Composition::page( $low, array( 'post_type' => 'page', 'post' => $designed ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One context.
		$this->assertSame( 'Approved design file', \LeitviaStudio\Gateway\Abilities\Read_Composition::check( array( 'post' => $designed ) )['design'] );

		$page   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $good,
				'meta_input'   => array( '_wp_page_template' => 'page-landing' ),
			)
		);
		$result = Pipeline::run( new Operation( 'leitvia/update-content', 'content', array( 'post' => $page ), Hashes::document( $page ), static fn( array $state ): array => array( 'post_content' => $low ) + $state ) );
		$this->assertIsArray( $result, wp_json_encode( $result ) );
		$this->assertSame( 'package', $result['mode'] );
		$this->assertContains( Composition::CHECK, array_column( $result['findings'], 'check' ) );

		// The page already scores 75; a change that keeps the score goes live.
		$weak   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $low,
				'meta_input'   => array( '_wp_page_template' => 'page-landing' ),
			)
		);
		$result = Pipeline::run( new Operation( 'leitvia/update-content', 'content', array( 'post' => $weak ), Hashes::document( $weak ), static fn( array $state ): array => array( 'post_title' => 'Typo fixed' ) + $state ) );
		$this->assertSame( 'live', $result['mode'], wp_json_encode( $result ) );

		// The saved content itself, as audit-site checks it, still reports the low score.
		$saved = (string) get_post_field( 'post_content', $weak, 'raw' );
		$found = Content_Checks::run(
			$saved,
			array(
				'post'      => $weak,
				'post_type' => 'page',
				'ability'   => 'leitvia/audit-site',
			)
		);
		$this->assertContains( Composition::CHECK, array_column( $found, 'check' ) );
	}

	/**
	 * Markup of a page from patterns: one group per section with metadata.patternName and an h1 in the first.
	 *
	 * @param string[] $slugs Pattern slugs.
	 */
	private static function page_markup( array $slugs ): string {
		$parts = array();
		foreach ( $slugs as $index => $slug ) {
			$inner   = 0 === $index ? '<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">Title</h1><!-- /wp:heading -->' : '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->';
			$parts[] = '<!-- wp:group {"metadata":{"patternName":"' . $slug . '"}} --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		}
		return implode( "\n\n", $parts );
	}
}
