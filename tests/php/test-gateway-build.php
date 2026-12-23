<?php
/**
 * Gateway build abilities.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Abilities\Build;
use LeitviaStudio\Gateway\Block_Edit;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Outline;
use LeitviaStudio\Gateway\Packages;

/**
 * Block edits from fixtures, compose-page, update-block, create-pattern, vary-pattern, add-media and crop-media
 * through the pipeline.
 *
 * @group multisite
 */
class Test_Gateway_Build extends WP_UnitTestCase {

	/**
	 * Abilities of this task.
	 */
	private const ABILITIES = array( 'leitvia/compose-page', 'leitvia/update-block', 'leitvia/create-pattern', 'leitvia/vary-pattern', 'leitvia/add-media', 'leitvia/crop-media' );

	/**
	 * Leitvia theme, agent user, autonomous profile and the abilities handed to core.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		_register_theme_block_patterns();
		wp_clean_theme_json_cache();
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		wp_get_abilities();
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	/**
	 * Removes the abilities and the category.
	 */
	public function tear_down(): void {
		foreach ( self::ABILITIES as $name ) {
			if ( wp_has_ability( $name ) ) {
				wp_unregister_ability( $name );
			}
		}
		foreach ( wp_get_abilities() as $ability ) {
			if ( 'leitvia' === $ability->get_category() ) {
				wp_unregister_ability( $ability->get_name() );
			}
		}
		if ( wp_has_ability_category( 'leitvia' ) ) {
			wp_unregister_ability_category( 'leitvia' );
		}
		wp_clean_theme_json_cache();
		parent::tear_down();
		leitvia_studio()->reset_for_tests();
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
	 * Fixture cases of Block_Edit.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function provide_edits(): array {
		$json  = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/gateway/build/block-edits.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		$cases = array();
		foreach ( $json['cases'] as $case ) {
			$cases[ $case['name'] ] = array( $case );
		}
		return $cases;
	}

	/**
	 * Block edits change only the target, rebuild static markup or refuse.
	 *
	 * @dataProvider provide_edits
	 *
	 * @param array<string, mixed> $edit Case.
	 */
	public function test_block_edit( array $edit ): void {
		$result = Block_Edit::apply( $edit['content'], $edit['block'], $edit['change'], array( 'post' => 1 ) );
		if ( isset( $edit['error'] ) ) {
			$data = $this->assert_rejected( $edit['error'], $result );
			$this->assertSame( 1, $data['target']['post'] );
			return;
		}
		$this->assertSame( $edit['expect'], $result );
	}

	/**
	 * A page from theme patterns and an approved Lab pattern: page frame template, patternName per section (core's
	 * core/block/<ID> for the Lab pattern, so the composition knows it), edits at pattern paths including the quote
	 * citation, no findings for the decorative hero cover; the slashes of the title survive.
	 */
	public function test_compose_page(): void {
		$lab    = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>From the Lab</p><!-- /wp:paragraph -->',
				'meta_input'   => array( '_leitvia_lab_status' => 'approved' ),
			)
		);
		$result = self::call(
			'leitvia/compose-page',
			array(
				'title'    => 'Walks \\ "trails"',
				'frame'    => 'home',
				'sections' => array(
					array(
						'pattern' => 'leitvia/hero-cover-image',
						'edits'   => array(
							array(
								'block' => 'p:0.0.0',
								'text'  => 'Walks between towns',
							),
							array(
								'block' => 'p:0.0.2.0',
								'text'  => 'See the routes',
								'url'   => '/routes/',
							),
						),
					),
					array(
						'pattern' => 'leitvia/content-quote',
						'edits'   => array(
							array(
								'block' => 'p:0.0',
								'text'  => 'Jane Roe, Walking Club',
							),
						),
					),
					array(
						'pattern' => 'block:' . $lab,
					),
				),
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertSame( 'live', $result['mode'] );
		// Texts the edits left as in the pattern are reported as sample text and hold nothing back.
		$this->assertSame( array( 'leitvia/sample-text' ), array_values( array_unique( array_column( $result['findings'], 'check' ) ) ) );
		$this->assertGreaterThan( 0, $result['snapshot'] );
		$post = get_post( $result['target']['post'] );
		$this->assertSame( 'page', $post->post_type );
		$this->assertSame( 'Walks \\ "trails"', $post->post_title );
		$this->assertSame( 'page-landing', get_page_template_slug( $post ) );
		$roots = array_values( array_filter( parse_blocks( $post->post_content ), static fn( array $block ): bool => null !== $block['blockName'] ) );
		$this->assertSame( array( 'leitvia/hero-cover-image', 'leitvia/content-quote', 'core/block/' . $lab ), array_map( static fn( array $block ): string => $block['attrs']['metadata']['patternName'], $roots ) );
		$this->assertStringContainsString( '<cite>Jane Roe, Walking Club</cite>', $post->post_content );
		$this->assertStringNotContainsString( 'Achterberg', $post->post_content );
		$this->assertTrue( $roots[0]['attrs']['metadata']['leitviaDecorative'] );
		$this->assertStringContainsString( '>Walks between towns</h1>', $post->post_content );
		$this->assertMatchesRegularExpression( '#<a\b[^>]*\bhref="/routes/"[^>]*>See the routes</a>#', $post->post_content );
	}

	/**
	 * SEO of compose-page lands in the SEO meta with the page; a heading sent word for word as the pattern has it is
	 * marked and no sample text; position inside insert is refused with a pointer to its place.
	 */
	public function test_compose_page_seo_own_text_and_position(): void {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia/hero-cover-image' );
		$heading = trim( wp_strip_all_tags( parse_blocks( $pattern['content'] )[0]['innerBlocks'][0]['innerBlocks'][0]['innerHTML'] ) );
		$result  = self::call(
			'leitvia/compose-page',
			array(
				'title'    => 'Thanks',
				'frame'    => 'home',
				'sections' => array(
					array(
						'pattern' => 'leitvia/hero-cover-image',
						'edits'   => array(
							array(
								'block' => 'p:0.0.0',
								'text'  => $heading,
							),
							array(
								'block' => 'p:0.0.1',
								'text'  => 'Thank you for your message.',
							),
							array(
								'block' => 'p:0.0.2.0',
								'text'  => 'Back to the start',
								'url'   => '/',
							),
						),
					),
				),
				'seo'      => array(
					'title'   => 'Thanks',
					'noindex' => true,
				),
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$post = (int) $result['target']['post'];
		$this->assertNotContains( 'p:0.0.0', array_column( wp_list_filter( $result['findings'], array( 'check' => 'leitvia/sample-text' ) ), 'block' ) );
		$this->assertStringContainsString( '"leitviaOwnText":true', get_post_field( 'post_content', $post ) );
		if ( \LeitviaStudio\Gateway\Abilities\Seo::writable() ) {
			$this->assertSame( 'Thanks', get_post_meta( $post, '_leitvia_seo_title', true ) );
			$this->assertSame( '1', get_post_meta( $post, '_leitvia_seo_noindex', true ) );
		}

		$inside = self::call(
			'leitvia/compose-page',
			array(
				'title'    => 'Inside',
				'frame'    => 'home',
				'sections' => array(
					array(
						'pattern' => 'leitvia/hero-cover-image',
						'edits'   => array(
							array(
								'block'  => 'p:0.0.0',
								'insert' => array(
									'block'    => 'core/paragraph',
									'text'     => 'Eyebrow',
									'position' => 'before',
								),
							),
						),
					),
				),
			)
		);
		$this->assert_rejected( 'leitvia_invalid_input', $inside );
		$this->assertStringContainsString( 'next to insert', $inside->get_error_message() );
	}

	/**
	 * The hero button still links to "#" without an edit, so the link check stops the page.
	 */
	public function test_compose_page_runs_checks(): void {
		$data = $this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/compose-page',
				array(
					'title'    => 'Home',
					'frame'    => 'home',
					'sections' => array( array( 'pattern' => 'leitvia/hero-cover-image' ) ),
				)
			)
		);
		$this->assertContains( 'leitvia/link-text', array_column( $data['findings'], 'check' ) );
	}

	/**
	 * A page whose template prints no title (page-landing of the frame home) needs the h1 in its content: a hero whose
	 * heading went down to h2 stops the page with leitvia/page-structure.
	 */
	public function test_compose_page_landing_without_h1(): void {
		$data = $this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/compose-page',
				array(
					'title'    => 'Docs',
					'frame'    => 'home',
					'sections' => array(
						array(
							'pattern' => 'leitvia/hero-split-panel',
							'edits'   => array(
								array(
									'block'      => 'p:0.0.0.1',
									'text'       => 'Read the docs',
									'attributes' => array( 'level' => 2 ),
								),
								array(
									'block' => 'p:0.0.0.3.0',
									'text'  => 'Start',
									'url'   => '/start/',
								),
								array(
									'block' => 'p:0.0.0.3.1',
									'text'  => 'API reference',
									'url'   => '/api/',
								),
							),
						),
					),
				)
			)
		);
		$this->assertContains( 'leitvia/page-structure', array_column( $data['findings'], 'check' ) );

		// With its h1 the page goes through; the block style Card of the theme turns the dark panel into a light one.
		$registered = WP_Block_Styles_Registry::get_instance()->is_registered( 'core/group', 'card' );
		if ( ! $registered ) {
			register_block_style(
				'core/group',
				array(
					'name'  => 'card',
					'label' => 'Card',
				)
			);
		}
		$result = self::call(
			'leitvia/compose-page',
			array(
				'title'    => 'Docs',
				'frame'    => 'home',
				'sections' => array(
					array(
						'pattern' => 'leitvia/hero-split-panel',
						'edits'   => array(
							array(
								'block' => 'p:0.0.0.1',
								'text'  => 'Read the docs',
							),
							array(
								'block' => 'p:0.0.0.3.0',
								'text'  => 'Start',
								'url'   => '/start/',
							),
							array(
								'block' => 'p:0.0.0.3.1',
								'text'  => 'API reference',
								'url'   => '/api/',
							),
							array(
								'block'      => 'p:0.0.1.0',
								'attributes' => array( 'className' => 'is-style-card' ),
							),
						),
					),
				),
			)
		);
		if ( ! $registered ) {
			unregister_block_style( 'core/group', 'card' );
		}
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$content = get_post_field( 'post_content', $result['target']['post'] );
		$this->assertStringContainsString( '>Read the docs</h1>', $content );
		$this->assertStringContainsString( 'wp-block-group is-style-card', $content );
		$this->assertStringNotContainsString( 'is-style-inverse', $content );
	}

	/**
	 * Edits take blocks from a pattern and add copies; the result keeps its pattern, valid placeholders and unique IDs.
	 */
	public function test_compose_page_removes_and_repeats_blocks(): void {
		$grid   = 'p:0.1';
		$result = self::call(
			'leitvia/compose-page',
			array(
				'title'    => 'Three tiles',
				'frame'    => 'contact',
				'sections' => array(
					array(
						'pattern' => 'leitvia/content-feature-grid',
						'edits'   => array(
							array(
								'block'  => $grid . '.5',
								'remove' => true,
							),
							array(
								'block'  => $grid . '.4',
								'remove' => true,
							),
							array(
								'block'  => $grid . '.3',
								'remove' => true,
							),
							array(
								'block'  => $grid . '.2',
								'repeat' => 2,
							),
							array(
								'block' => $grid . '.4.0',
								'text'  => 'The second copy',
							),
						),
					),
				),
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$blocks = parse_blocks( (string) get_post_field( 'post_content', $result['target']['post'], 'raw' ) );
		$root   = array_values( array_filter( $blocks, static fn( array $block ): bool => null !== $block['blockName'] ) )[0];
		$tiles  = $root['innerBlocks'][1]['innerBlocks'];
		$this->assertCount( 5, $tiles );
		$this->assertSame( 'leitvia/content-feature-grid', $root['attrs']['metadata']['patternName'] );
		$this->assertStringContainsString( 'The second copy', serialize_block( $tiles[4] ) );
		$this->assertSame( serialize_blocks( $blocks ), serialize_blocks( parse_blocks( serialize_blocks( $blocks ) ) ) );
		$ids = array();
		$all = static function ( array $blocks ) use ( &$all, &$ids ): void {
			foreach ( $blocks as $block ) {
				$ids[] = $block['attrs']['metadata']['leitviaId'] ?? null;
				$all( $block['innerBlocks'] );
			}
		};
		$all( $tiles );
		$this->assertSame( count( $ids ), count( array_unique( array_filter( $ids ) ) ), 'Every tile and its blocks have an ID of their own.' );
	}

	/**
	 * Remove and repeat keep the markup between the blocks in step, also without white space, and refuse what the
	 * editor refuses.
	 */
	public function test_structure_edits(): void {
		$item = static fn( string $text ): string => '<!-- wp:list-item --><li>' . $text . '</li><!-- /wp:list-item -->';
		$list = '<!-- wp:list --><ul class="wp-block-list">' . $item( 'a' ) . $item( 'b' ) . $item( 'c' ) . '</ul><!-- /wp:list -->';
		$this->assertSame( '<!-- wp:list --><ul class="wp-block-list">' . $item( 'a' ) . $item( 'c' ) . '</ul><!-- /wp:list -->', Block_Edit::structure( $list, 'p:0.1', array( 'remove' => true ) ) );
		$this->assertSame( '<!-- wp:list --><ul class="wp-block-list">' . $item( 'a' ) . $item( 'b' ) . $item( 'b' ) . $item( 'c' ) . '</ul><!-- /wp:list -->', Block_Edit::structure( $list, 'p:0.1', array( 'repeat' => 1 ) ) );

		$para  = static fn( string $text, string $attrs = '' ): string => '<!-- wp:paragraph ' . $attrs . '--><p>' . $text . '</p><!-- /wp:paragraph -->';
		$group = static fn( string $inner, string $attrs = '' ): string => '<!-- wp:group ' . $attrs . '--><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		$both  = $group( "\n" . $para( 'a' ) . "\n\n" . $para( 'b' ) . "\n" );
		$this->assertSame( $group( "\n" . $para( 'b' ) . "\n" ), Block_Edit::structure( $both, 'p:0.0', array( 'remove' => true ) ) );
		$this->assertSame( $group( "\n" . $para( 'a' ) . "\n" ), Block_Edit::structure( $both, 'p:0.1', array( 'remove' => true ) ) );
		$this->assertSame( $group( "\n" . $para( 'a' ) . "\n\n" . $para( 'b' ) . "\n\n" . $para( 'b' ) . "\n" ), Block_Edit::structure( $both, 'p:0.1', array( 'repeat' => 1 ) ) );

		// move swaps the order among siblings, insert with position before puts the new block ahead.
		$this->assertSame(
			'<!-- wp:list --><ul class="wp-block-list">' . $item( 'c' ) . $item( 'a' ) . $item( 'b' ) . '</ul><!-- /wp:list -->',
			Block_Edit::structure(
				$list,
				'p:0.2',
				array(
					'move'     => 'p:0.0',
					'position' => 'before',
				)
			)
		);
		$this->assertSame( '<!-- wp:list --><ul class="wp-block-list">' . $item( 'b' ) . $item( 'c' ) . $item( 'a' ) . '</ul><!-- /wp:list -->', Block_Edit::structure( $list, 'p:0.0', array( 'move' => 'p:0.2' ) ) );
		$this->assertSame(
			$group( "\n" . $para( 'new' ) . "\n\n" . $para( 'a' ) . "\n\n" . $para( 'b' ) . "\n" ),
			Block_Edit::structure(
				$group( "\n" . $para( 'a' ) . "\n\n" . $para( 'b' ) . "\n" ),
				'p:0.0',
				array(
					'insert'   => array(
						'block' => 'core/paragraph',
						'text'  => 'new',
					),
					'position' => 'before',
				)
			)
		);

		$refused = array(
			'move away' => array( $group( $para( 'a' ) . $group( $para( 'b' ) ) ), 'p:0.0', array( 'move' => 'p:0.1.0' ) ),
			'move lock' => array( $group( $para( 'a', '{"lock":{"move":true}} ' ) . $para( 'b' ) ), 'p:0.0', array( 'move' => 'p:0.1' ) ),
			'root'      => array( $list, 'p:0', array( 'remove' => true ) ),
			'only one'  => array( $group( $para( 'a' ) ), 'p:0.0', array( 'remove' => true ) ),
			'template'  => array( $group( $para( 'a' ) . $para( 'b' ), '{"templateLock":"all"} ' ), 'p:0.0', array( 'remove' => true ) ),
			'lock'      => array( $group( $para( 'a', '{"lock":{"remove":true}} ' ) . $para( 'b' ) ), 'p:0.0', array( 'remove' => true ) ),
			'anchor'    => array( $group( '<!-- wp:heading {"anchor":"x"} --><h2 id="x">a</h2><!-- /wp:heading -->' ), 'p:0.0', array( 'repeat' => 1 ) ),
			'unchanged' => array( $list, 'p:0.9', array( 'remove' => true ) ),
		);
		foreach ( $refused as $name => [ $markup, $block, $change ] ) {
			$this->assertWPError( Block_Edit::structure( $markup, $block, $change ), $name );
		}
		$mixed = self::call(
			'leitvia/compose-page',
			array(
				'title'    => 'Mixed',
				'frame'    => 'contact',
				'sections' => array(
					array(
						'pattern' => 'leitvia/content-feature-grid',
						'edits'   => array(
							array(
								'block'  => 'p:0.1.0',
								'remove' => true,
								'text'   => 'Both',
							),
						),
					),
				),
			)
		);
		$this->assertWPError( $mixed );
		$this->assertSame( 'structure', $mixed->get_error_data()['reason'] );
	}

	/**
	 * A long list goes in with one insert: 68 entries pass, more than 100 are refused by the schema.
	 */
	public function test_insert_a_long_list(): void {
		$post   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>a</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
			)
		);
		$items  = static fn( int $count ): array => array_map(
			static fn( int $number ): array => array(
				'block' => 'core/list-item',
				'text'  => 'Entry ' . $number,
			),
			range( 1, $count )
		);
		$input  = static fn( int $count ): array => array(
			'post'      => $post,
			'block'     => 'p:0.0',
			'base_hash' => Hashes::document( $post ),
			'insert'    => array(
				'block' => 'core/list',
				'inner' => $items( $count ),
			),
		);
		$result = self::call( 'leitvia/update-block', $input( 68 ) );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertWPError( self::call( 'leitvia/update-block', $input( 101 ) ) );
	}

	/**
	 * An edit of icon on a core/icon saves the new name, a new core/icon goes in with insert, and an icon the registry
	 * does not have is refused with the names it has.
	 */
	public function test_core_icon_edits(): void {
		if ( ! class_exists( 'WP_Icons_Registry' ) || ! WP_Block_Type_Registry::get_instance()->is_registered( 'core/icon' ) ) {
			$this->markTestSkipped( 'WordPress without the Icon block.' );
		}
		$markup  = '<!-- wp:group --><div class="wp-block-group"><!-- wp:icon {"icon":"core/home"} /--></div><!-- /wp:group -->';
		$changed = Block_Edit::apply( $markup, 'p:0.0', array( 'attributes' => array( 'icon' => 'core/people' ) ) );
		$this->assertIsString( $changed, is_wp_error( $changed ) ? $changed->get_error_message() : '' );
		$this->assertSame( 'core/people', parse_blocks( $changed )[0]['innerBlocks'][0]['attrs']['icon'] );
		$refused = Block_Edit::apply( $markup, 'p:0.0', array( 'attributes' => array( 'icon' => 'core/no-such-icon' ) ) );
		$this->assertWPError( $refused );
		$this->assertStringContainsString( 'core/home', $refused->get_error_message() );
		$inserted = Block_Edit::structure(
			$markup,
			'p:0.0',
			array(
				'insert' => array(
					'block'      => 'core/icon',
					'attributes' => array( 'icon' => 'core/people' ),
				),
			)
		);
		$this->assertIsString( $inserted, is_wp_error( $inserted ) ? $inserted->get_error_message() : '' );
		$this->assertSame( array( 'core/home', 'core/people' ), array_map( static fn( array $block ): string => (string) ( $block['attrs']['icon'] ?? '' ), parse_blocks( $inserted )[0]['innerBlocks'] ) );
		// An insert checks the name as an edit does, and a name of a collection that is not public renders nothing.
		$insert = static fn( string $icon ) => Block_Edit::structure(
			$markup,
			'p:0.0',
			array(
				'insert' => array(
					'block'      => 'core/icon',
					'attributes' => array( 'icon' => $icon ),
				),
			)
		);
		$this->assertWPError( $insert( 'core/no-such-icon' ) );
		$hidden = array_values(
			array_filter(
				array_column( WP_Icons_Registry::get_instance()->get_registered_icons(), 'name' ),
				static fn( string $icon ): bool => str_starts_with( $icon, 'core-admin/' )
			)
		);
		if ( $hidden && class_exists( 'WP_Icon_Collections_Registry' ) ) {
			$this->assertWPError( $insert( $hidden[0] ) );
			$this->assertWPError( Block_Edit::apply( $markup, 'p:0.0', array( 'attributes' => array( 'icon' => $hidden[0] ) ) ) );
			$this->assertNotContains( $hidden[0], Block_Edit::core_icons() );
		}
		$this->assertContains( 'core/home', Block_Edit::core_icons() );
	}

	/**
	 * Structured inserts and edits without markup: an icon list with any number of items, a paragraph with a link in
	 * its text, a comparison table from columns and rows, and the cells of a core/table, accessible (scope, caption).
	 */
	public function test_inserts_lists_links_and_tables(): void {
		$group = static fn( string $inner ): string => '<!-- wp:group --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		$para  = '<!-- wp:paragraph --><p>a</p><!-- /wp:paragraph -->';
		$items = array_map(
			static fn( string $text ): array => array(
				'block' => 'leitvia/icon-list-item',
				'text'  => $text,
			),
			array( 'One', 'Two', 'Three', 'Four' )
		);
		$list  = Block_Edit::structure(
			$group( $para ),
			'p:0.0',
			array(
				'insert' => array(
					'block' => 'leitvia/icon-list',
					'inner' => $items,
				),
			)
		);
		$this->assertIsString( $list, is_wp_error( $list ) ? $list->get_error_message() : '' );
		$this->assertSame( 4, substr_count( $list, '<!-- wp:leitvia/icon-list-item' ) );
		$this->assertStringContainsString( '<span class="wp-block-leitvia-icon-list-item__text">Four</span>', $list );

		$linked = Block_Edit::structure(
			$group( $para ),
			'p:0.0',
			array(
				'insert' => array(
					'block'     => 'core/paragraph',
					'text'      => 'Write to hello@example.org today.',
					'link_text' => 'hello@example.org',
					'url'       => 'mailto:hello@example.org',
				),
			)
		);
		$this->assertIsString( $linked, is_wp_error( $linked ) ? $linked->get_error_message() : '' );
		$this->assertStringContainsString( '<p>Write to <a href="mailto:hello@example.org">hello@example.org</a> today.</p>', $linked );
		$this->assertWPError(
			Block_Edit::apply(
				$para,
				'p:0',
				array(
					'text'      => 'No address',
					'link_text' => 'hello@example.org',
					'url'       => 'mailto:hello@example.org',
				)
			)
		);

		// A row of buttons from its buttons, each with text and url; a button alone needs both.
		$buttons = Block_Edit::structure(
			$group( $para ),
			'p:0.0',
			array(
				'insert' => array(
					'block' => 'core/buttons',
					'inner' => array(
						array(
							'block' => 'core/button',
							'text'  => 'Ask for a server',
							'url'   => '/contact/',
						),
						array(
							'block'      => 'core/button',
							'text'       => 'All plans',
							'url'        => '/hosting/',
							'attributes' => array( 'className' => 'is-style-outline' ),
						),
					),
				),
			)
		);
		$this->assertIsString( $buttons, is_wp_error( $buttons ) ? $buttons->get_error_message() : '' );
		$this->assertStringContainsString( '<a href="/contact/" class="wp-block-button__link wp-element-button">Ask for a server</a>', $buttons );
		$this->assertSame( 2, substr_count( $buttons, '<!-- /wp:button -->' ) );
		$this->assertStringContainsString( 'is-style-outline', $buttons );
		$this->assertWPError( Block_Edit::structure( $group( $para ), 'p:0.0', array( 'insert' => array( 'block' => 'core/buttons' ) ) ) );
		$this->assertWPError( Block_Edit::structure( $group( $para ), 'p:0.0', array( 'insert' => array( 'block' => 'core/button', 'text' => 'No link' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One block.

		// A marquee from its example with statements of its own: a list with one list item per statement.
		$marquee = Block_Edit::structure(
			$group( $para ),
			'p:0.0',
			array(
				'insert' => array(
					'block' => 'leitvia/marquee',
					'inner' => array(
						array(
							'block' => 'core/list',
							'inner' => array(
								array(
									'block' => 'core/list-item',
									'text'  => 'Strategy',
								),
								array(
									'block' => 'core/list-item',
									'text'  => 'Press',
								),
							),
						),
					),
				),
			)
		);
		$this->assertIsString( $marquee, is_wp_error( $marquee ) ? $marquee->get_error_message() : '' );
		$this->assertStringContainsString( 'wp-block-leitvia-marquee__track', $marquee );
		$this->assertStringContainsString( '<li>Strategy</li>', $marquee );
		$this->assertStringContainsString( '<li>Press</li>', $marquee );
		$this->assertStringNotContainsString( 'Fast setup', $marquee );
		$this->assertWPError( Block_Edit::structure( $group( $para ), 'p:0.0', array( 'insert' => array( 'block' => 'core/list' ) ) ) );

		// bind: a binding of a registered source on an attribute WordPress binds, in insert and in an edit; null removes it.
		$bound = Block_Edit::structure(
			$group( $para ),
			'p:0.0',
			array(
				'insert' => array(
					'block' => 'core/paragraph',
					'text'  => 'Site title',
					'bind'  => array(
						'content' => array(
							'source' => 'core/post-data',
							'args'   => array( 'field' => 'date' ),
						),
					),
				),
			)
		);
		$this->assertIsString( $bound, is_wp_error( $bound ) ? $bound->get_error_message() : '' );
		$this->assertSame( array( 'source' => 'core/post-data', 'args' => array( 'field' => 'date' ) ), parse_blocks( $bound )[0]['innerBlocks'][1]['attrs']['metadata']['bindings']['content'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One binding.
		$this->assertStringContainsString( '>Site title</p>', $bound );
		$unbound = Block_Edit::apply( $bound, 'p:0.1', array( 'bind' => array( 'content' => null ) ) );
		$this->assertArrayNotHasKey( 'metadata', parse_blocks( $unbound )[0]['innerBlocks'][1]['attrs'] );
		$this->assertSame( 'bind', Block_Edit::apply( $para, 'p:0', array( 'bind' => array( 'url' => array( 'source' => 'core/post-data' ) ) ) )->get_error_data()['reason'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One binding.
		$this->assertSame( 'bind', Block_Edit::apply( $para, 'p:0', array( 'bind' => array( 'content' => array( 'source' => 'core/pattern-overrides' ) ) ) )->get_error_data()['reason'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One binding.

		$compare = Block_Edit::structure(
			$group( $para ),
			'p:0.0',
			array(
				'insert' => array(
					'block'      => 'leitvia/comparison-table',
					'attributes' => array(
						'caption' => 'Care plans',
						'columns' => array( 'Plan', 'Price', 'Hours' ),
						'rows'    => array( array( 'Small', '29 €', '1' ), array( 'Large', '149 €', '6' ) ),
					),
				),
			)
		);
		$this->assertIsString( $compare, is_wp_error( $compare ) ? $compare->get_error_message() : '' );
		$this->assertStringContainsString( 'role="region" aria-label="Care plans"', $compare );
		$this->assertStringContainsString( '<caption>Care plans</caption><thead><tr><th scope="col">Plan</th><th scope="col">Price</th><th scope="col">Hours</th></tr></thead>', $compare );
		$this->assertStringContainsString( '<tr><th scope="row" data-label="Plan"><span class="wp-block-leitvia-comparison-table__label">Plan: </span>Large</th><td data-label="Price"><span class="wp-block-leitvia-comparison-table__label">Price: </span>149 €</td>', $compare );
		$block = parse_blocks( $compare )[0]['innerBlocks'][1];
		$this->assertSame( array( 'Plan', 'Price', 'Hours' ), $block['attrs']['columns'] );
		// Without a caption of its own a new table keeps none of the English sample text of the catalog example.
		$plain = Block_Edit::structure(
			$group( $para ),
			'p:0.0',
			array(
				'insert' => array(
					'block' => 'leitvia/comparison-table',
					'table' => array(
						'head' => array( 'Paket', 'Preis' ),
						'rows' => array( array( 'Start', '29 €' ) ),
					),
				),
			)
		);
		$this->assertIsString( $plain, is_wp_error( $plain ) ? $plain->get_error_message() : '' );
		$this->assertStringNotContainsString( 'Plans compared', $plain );
		$this->assertStringNotContainsString( '<caption>', $plain );
		$this->assertStringNotContainsString( 'role="region"', $plain );
		$this->assertWPError(
			Block_Edit::apply(
				serialize_block( $block ),
				'p:0',
				array(
					'table' => array(
						'head' => array( 'A', 'B' ),
						'rows' => array( array( 'only one' ) ),
					),
				)
			),
			'rows as long as head'
		);

		$table   = '<!-- wp:table {"className":"is-style-comparison"} --><figure class="wp-block-table is-style-comparison"><table class="has-fixed-layout"><thead><tr><th>Old</th></tr></thead><tbody><tr><td>x</td></tr></tbody></table></figure><!-- /wp:table -->';
		$changed = Block_Edit::apply(
			$table,
			'p:0',
			array(
				'table'   => array(
					'head' => array( 'Sites', 'Price per year' ),
					'rows' => array( array( '1', '89 €' ), array( '5', '349 €' ) ),
					'foot' => array( array( 'Total', '438 €' ) ),
				),
				'caption' => 'Prices per year',
			)
		);
		$this->assertIsString( $changed, is_wp_error( $changed ) ? $changed->get_error_message() : '' );
		$this->assertStringContainsString( '<table class="has-fixed-layout"><thead><tr><th scope="col">Sites</th><th scope="col">Price per year</th></tr></thead><tbody><tr><th scope="row">1</th><td>89 €</td></tr><tr><th scope="row">5</th><td>349 €</td></tr></tbody><tfoot><tr><th scope="row">Total</th><td>438 €</td></tr></tfoot></table><figcaption class="wp-element-caption">Prices per year</figcaption></figure>', $changed );
		$parsed = parse_blocks( $changed )[0];
		$this->assertSame( 'is-style-comparison', $parsed['attrs']['className'] );

		// head is optional: a core/table without it has no header row, the rows take the width of the first.
		$bare = Block_Edit::apply(
			$table,
			'p:0',
			array(
				'table' => array(
					'rows'        => array( array( 'Topic', 'In short' ), array( 'Price', '89 €' ) ),
					'row_headers' => false,
				),
			)
		);
		$this->assertIsString( $bare, is_wp_error( $bare ) ? $bare->get_error_message() : '' );
		$this->assertStringContainsString( '<table class="has-fixed-layout"><tbody><tr><td>Topic</td><td>In short</td></tr><tr><td>Price</td><td>89 €</td></tr></tbody></table>', $bare );
		$this->assertWPError( Block_Edit::apply( $table, 'p:0', array( 'table' => array( 'rows' => array( array( 'a', 'b' ), array( 'c' ) ) ) ) ), 'rows as long as the first' );
		// A cell takes up to 2000 characters, all cells together up to TABLE_MAX_TEXT.
		$long = str_repeat( 'Long finding text. ', 100 );
		$this->assertTrue( rest_validate_value_from_schema( array( 'rows' => array( array( 'a', $long ) ) ), Build::table_schema() ) );
		$this->assertWPError( rest_validate_value_from_schema( array( 'rows' => array( array( 'a', $long . $long ) ) ), Build::table_schema() ) );
		$this->assertSame( 100, substr_count( (string) Block_Edit::apply( $table, 'p:0', array( 'table' => array( 'rows' => array( array( 'a', $long ) ) ) ) ), 'Long finding text.' ) );
		$this->assertWPError( Block_Edit::apply( $table, 'p:0', array( 'table' => array( 'rows' => array_fill( 0, 30, array_fill( 0, 2, $long ) ) ) ) ), 'too much text in all cells' );
		// Cells keep code, strong, em and links with href; every other tag stays as text, a script address stays out.
		$inline = Block_Edit::apply(
			$table,
			'p:0',
			array(
				'table' => array(
					'head' => array( 'Command', '<em>Effect</em>' ),
					'rows' => array( array( '<code>wp cache flush</code>', 'See <a href="#cache">cache</a>, <strong>not</strong> <div>' ), array( '<a href="javascript:alert(1)">x</a>', '<strong>open' ) ),
				),
			)
		);
		$this->assertIsString( $inline, is_wp_error( $inline ) ? $inline->get_error_message() : '' );
		$this->assertStringContainsString( '<th scope="col"><em>Effect</em></th>', $inline );
		$this->assertStringContainsString( '<th scope="row"><code>wp cache flush</code></th><td>See <a href="#cache">cache</a>, <strong>not</strong> &lt;div&gt;</td>', $inline );
		$this->assertStringNotContainsString( '<a href="javascript', $inline );
		$this->assertStringContainsString( '<td><strong>open</strong></td>', $inline, 'unclosed tags are closed' );
		// A mark with a text color role and a line break stay, as a status in accent and a second line in ink-muted; a
		// mark without a known role stays as text.
		$marked = Block_Edit::cell( 'Login blocked<br><mark style="background-color:transparent" class="has-inline-color has-ink-muted-color">Example city</mark>' );
		$this->assertSame( 'Login blocked<br><mark style="background-color:rgba(0, 0, 0, 0)" class="has-inline-color has-ink-muted-color">Example city</mark>', $marked );
		$this->assertSame( '<mark style="background-color:rgba(0, 0, 0, 0)" class="has-inline-color has-accent-color">Blocked</mark>', Block_Edit::cell( '<mark class="has-accent-color">Blocked</mark>' ) );
		// A status role too, such as Blocked in success.
		$this->assertSame( '<mark style="background-color:rgba(0, 0, 0, 0)" class="has-inline-color has-success-color">Blocked</mark>', Block_Edit::cell( '<mark class="has-success-color">Blocked</mark>' ) );
		$this->assertStringStartsWith( '&lt;mark class=&quot;has-red-color&quot;&gt;', Block_Edit::cell( '<mark class="has-red-color">x</mark>' ) );
		// A comparison table without head keeps its column names.
		$kept = Block_Edit::apply( serialize_block( $block ), 'p:0', array( 'table' => array( 'rows' => array( array( 'Mid', '89 €', '3' ) ) ) ) );
		$this->assertIsString( $kept, is_wp_error( $kept ) ? $kept->get_error_message() : '' );
		$this->assertSame( array( 'Plan', 'Price', 'Hours' ), parse_blocks( $kept )[0]['attrs']['columns'] );

		// New cells in a pattern section drop the sample caption of the pattern; in a post the caption stays.
		$sample = '<!-- wp:table --><figure class="wp-block-table"><table class="has-fixed-layout"><tbody><tr><td>x</td></tr></tbody></table><figcaption class="wp-element-caption">Source: sample sheet</figcaption></figure><!-- /wp:table -->';
		$edits  = array(
			array(
				'block' => 'p:0',
				'table' => array( 'rows' => array( array( 'Price', '89 €' ) ) ),
			),
		);
		$this->assertStringNotContainsString( 'sample sheet', (string) \LeitviaStudio\Gateway\Abilities\Build::edit( $sample, $edits, array( 'pattern' => 'leitvia/content-comparison' ) ) );
		$this->assertStringContainsString( 'sample sheet', (string) \LeitviaStudio\Gateway\Abilities\Build::edit( $sample, $edits, array( 'post' => 1 ) ) );
		$edits[0]['caption'] = 'Prices 2026';
		$this->assertStringContainsString( 'Prices 2026', (string) \LeitviaStudio\Gateway\Abilities\Build::edit( $sample, $edits, array( 'pattern' => 'leitvia/content-comparison' ) ) );
	}

	/**
	 * The shortcode block of a pattern takes the shortcode of a plugin as its text, goes in with one and gives way to
	 * the block of a plugin that renders on the server; a block of a plugin that saves markup stays refused.
	 */
	public function test_shortcode_block(): void {
		$group = '<!-- wp:group --><div class="wp-block-group"><!-- wp:shortcode -->' . "\n[shortcode]\n" . '<!-- /wp:shortcode --></div><!-- /wp:group -->';
		$text  = Block_Edit::apply( $group, 'p:0.0', array( 'text' => '[my_tool id="3"]<script>x()</script>' ) );
		$this->assertIsString( $text, is_wp_error( $text ) ? $text->get_error_message() : '' );
		$this->assertStringContainsString( '<!-- wp:shortcode -->[my_tool id="3"]<!-- /wp:shortcode -->', $text );
		$this->assertWPError( Block_Edit::apply( $group, 'p:0.0', array( 'text' => ' ' ) ) );

		$insert = Block_Edit::structure(
			$group,
			'p:0.0',
			array(
				'insert' => array(
					'block' => 'core/shortcode',
					'text'  => '[my_form]',
				),
			)
		);
		$this->assertIsString( $insert, is_wp_error( $insert ) ? $insert->get_error_message() : '' );
		$this->assertStringContainsString( '<!-- wp:shortcode -->[my_form]<!-- /wp:shortcode -->', $insert );
		$this->assertWPError( Block_Edit::structure( $group, 'p:0.0', array( 'insert' => array( 'block' => 'core/shortcode' ) ) ) );

		register_block_type( 'test-plugin/tool', array( 'render_callback' => '__return_empty_string' ) );
		register_block_type( 'test-plugin/static', array() );
		$plugin = Block_Edit::structure( $group, 'p:0.0', array( 'insert' => array( 'block' => 'test-plugin/tool' ) ) );
		$this->assertIsString( $plugin, is_wp_error( $plugin ) ? $plugin->get_error_message() : '' );
		$this->assertStringContainsString( '<!-- wp:test-plugin/tool /-->', $plugin );
		$this->assertWPError( Block_Edit::structure( $group, 'p:0.0', array( 'insert' => array( 'block' => 'test-plugin/static' ) ) ) );
		unregister_block_type( 'test-plugin/tool' );
		unregister_block_type( 'test-plugin/static' );
	}

	/**
	 * A guide goes in block by block: a table from head and rows with caption, numbered steps, a command in a code
	 * block, a notice box with a block style of the theme and an FAQ with its own questions; each refused without
	 * its content. An ordered list changes back to bullets.
	 */
	public function test_inserts_for_a_guide(): void {
		$group  = static fn( string $inner ): string => '<!-- wp:group --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		$para   = '<!-- wp:paragraph --><p>a</p><!-- /wp:paragraph -->';
		$insert = static fn( array $block ) => Block_Edit::structure( $group( $para ), 'p:0.0', array( 'insert' => $block ) );
		$para_b = static fn( string $text ): array => array(
			'block' => 'core/paragraph',
			'text'  => $text,
		);
		// The block styles of the theme, which its functions.php registers on a site.
		$styles = \WP_Block_Styles_Registry::get_instance();
		$added  = array_filter(
			array(
				'core/code'  => 'terminal',
				'core/group' => 'warning',
			),
			static fn( string $style, string $block ): bool => ! $styles->is_registered( $block, $style ) && register_block_style(
				$block,
				array(
					'name'  => $style,
					'label' => $style,
				)
			),
			ARRAY_FILTER_USE_BOTH
		);

		$table = $insert(
			array(
				'block'   => 'core/table',
				'table'   => array(
					'head' => array( 'Step', 'Time' ),
					'rows' => array( array( 'Backup', '5 min' ), array( 'Update', '10 min' ) ),
				),
				'caption' => 'Time per step',
			)
		);
		$this->assertIsString( $table, is_wp_error( $table ) ? $table->get_error_message() : '' );
		$this->assertStringContainsString( '<figure class="wp-block-table"><table class="has-fixed-layout"><thead><tr><th scope="col">Step</th><th scope="col">Time</th></tr></thead><tbody><tr><th scope="row">Backup</th><td>5 min</td></tr>', $table );
		$this->assertStringContainsString( '<figcaption class="wp-element-caption">Time per step</figcaption></figure><!-- /wp:table -->', $table );
		$this->assertWPError( $insert( array( 'block' => 'core/table' ) ) );

		$steps = $insert(
			array(
				'block'      => 'core/list',
				'attributes' => array( 'ordered' => true ),
				'inner'      => array(
					array(
						'block' => 'core/list-item',
						'text'  => 'Open the dashboard',
					),
					array(
						'block' => 'core/list-item',
						'text'  => 'Run the update',
					),
				),
			)
		);
		$this->assertIsString( $steps, is_wp_error( $steps ) ? $steps->get_error_message() : '' );
		$this->assertStringContainsString( '<!-- wp:list {"ordered":true} --><ol class="wp-block-list"><!-- wp:list-item --><li>Open the dashboard</li>', $steps );
		$this->assertStringContainsString( '<li>Run the update</li><!-- /wp:list-item --></ol><!-- /wp:list -->', $steps );
		$bullets = Block_Edit::apply( $steps, 'p:0.1', array( 'attributes' => array( 'ordered' => false ) ) );
		$this->assertIsString( $bullets, is_wp_error( $bullets ) ? $bullets->get_error_message() : '' );
		$this->assertStringContainsString( '<!-- wp:list --><ul class="wp-block-list">', $bullets );
		$this->assertStringContainsString( '</ul><!-- /wp:list -->', $bullets );

		$code = $insert(
			array(
				'block'      => 'core/code',
				'text'       => "wp plugin update --all\nwp core update [--minor] && echo <done>",
				'attributes' => array( 'className' => 'is-style-terminal' ),
			)
		);
		$this->assertIsString( $code, is_wp_error( $code ) ? $code->get_error_message() : '' );
		$this->assertStringContainsString( '<!-- wp:code {"className":"is-style-terminal"} --><pre class="wp-block-code is-style-terminal"><code>wp plugin update --all' . "\n" . 'wp core update &#91;--minor] &amp;&amp; echo &lt;done&gt;</code></pre><!-- /wp:code -->', $code );
		$this->assertWPError( $insert( array( 'block' => 'core/code' ) ) );

		$notice = $insert(
			array(
				'block'      => 'core/group',
				'attributes' => array( 'className' => 'is-style-warning' ),
				'inner'      => array( $para_b( 'Make a backup first.' ) ),
			)
		);
		$this->assertIsString( $notice, is_wp_error( $notice ) ? $notice->get_error_message() : '' );
		$this->assertStringContainsString( '<!-- wp:group {"className":"is-style-warning","layout":{"type":"default"}} --><div class="wp-block-group is-style-warning"><!-- wp:paragraph --><p>Make a backup first.</p><!-- /wp:paragraph --></div><!-- /wp:group -->', $notice );
		$this->assertWPError( $insert( array( 'block' => 'core/group' ) ) );
		$this->assertWPError( $insert( array( 'block' => 'core/group', 'attributes' => array( 'className' => 'is-style-nowhere' ), 'inner' => array( $para_b( 'x' ) ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One block.

		$faq = $insert(
			array(
				'block' => 'leitvia/faq',
				'inner' => array(
					array(
						'block' => 'core/details',
						'text'  => 'Does the update stop the site?',
						'inner' => array( $para_b( 'No, it stays online.' ) ),
					),
					array(
						'block' => 'core/details',
						'text'  => 'How long does it take?',
						'inner' => array( $para_b( 'About fifteen minutes.' ) ),
					),
				),
			)
		);
		$this->assertIsString( $faq, is_wp_error( $faq ) ? $faq->get_error_message() : '' );
		$this->assertSame( 2, substr_count( $faq, '<!-- wp:details -->' ) );
		$this->assertStringContainsString( '<details class="wp-block-details"><summary>Does the update stop the site?</summary><!-- wp:paragraph --><p>No, it stays online.</p><!-- /wp:paragraph --></details>', $faq );
		$this->assertStringNotContainsString( 'How long does a project take?', $faq );
		$this->assertWPError( $insert( array( 'block' => 'leitvia/faq', 'inner' => array( array( 'block' => 'core/details', 'text' => 'No answer?' ) ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One block.

		foreach ( $added as $block => $style ) {
			unregister_block_style( $block, $style );
		}
	}

	/**
	 * The edit wrap puts a heading and a list with bold, code and links unchanged into a notice box, in a section and on the top
	 * level of running text; unwrap takes them out again and gives back the content as it was. Too many blocks, a list
	 * item, an unknown style and a group with an anchor are refused.
	 */
	public function test_wrap_and_unwrap_keep_the_blocks(): void {
		$styles = \WP_Block_Styles_Registry::get_instance();
		$added  = ! $styles->is_registered( 'core/group', 'note' ) && register_block_style(
			'core/group',
			array(
				'name'  => 'note',
				'label' => 'Note',
			)
		);
		$head   = '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Voraussetzungen</h3><!-- /wp:heading -->';
		$list   = '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li><strong>PHP 8.1</strong> und <code>wp-cli</code>, siehe <a href="/docs/">Doku</a></li><!-- /wp:list-item --></ul><!-- /wp:list -->';
		$after  = '<!-- wp:paragraph --><p>Weiter.</p><!-- /wp:paragraph -->';
		$page   = '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">' . "\n" . $head . "\n\n" . $list . "\n\n" . $after . "\n" . '</div><!-- /wp:group -->';

		$wrapped = Block_Edit::structure(
			$page,
			'p:0.0',
			array(
				'wrap' => array(
					'count'     => 2,
					'className' => 'is-style-note',
				),
			)
		);
		$this->assertIsString( $wrapped, is_wp_error( $wrapped ) ? $wrapped->get_error_message() : '' );
		$this->assertStringContainsString( '<!-- wp:group {"className":"is-style-note","layout":{"type":"default"}} --><div class="wp-block-group is-style-note">' . $head . "\n\n" . $list . '</div><!-- /wp:group -->', $wrapped );
		$this->assertStringContainsString( '<!-- /wp:group -->' . "\n\n" . $after, $wrapped );
		$this->assertStringContainsString( 'p:0.0.0', implode( ' ', Block_Edit::notices() ) );
		$this->assertSame( $page, Block_Edit::structure( $wrapped, 'p:0.0', array( 'unwrap' => true ) ) );

		// Top level of running text, as in an older post.
		$post = $head . "\n\n" . $list . "\n\n" . $after;
		$top  = Block_Edit::structure( $post, 'p:1', array( 'wrap' => array( 'className' => 'is-style-note' ) ), array( 'post' => 1 ) );
		$this->assertIsString( $top, is_wp_error( $top ) ? $top->get_error_message() : '' );
		$this->assertStringContainsString( $head . "\n\n" . '<!-- wp:group {"className":"is-style-note","layout":{"type":"default"}} --><div class="wp-block-group is-style-note">' . $list . '</div><!-- /wp:group -->' . "\n\n" . $after, $top );
		$this->assertSame( $post, Block_Edit::structure( $top, 'p:1', array( 'unwrap' => true ), array( 'post' => 1 ) ) );

		$wrap = static fn( string $content, string $id, array $spec ) => Block_Edit::structure( $content, $id, array( 'wrap' => $spec + array( 'className' => 'is-style-note' ) ) );
		$this->assertWPError( $wrap( $page, 'p:0.1', array( 'count' => 3 ) ) );
		$this->assertWPError( $wrap( $page, 'p:0.1.0', array() ) );
		$this->assertWPError( $wrap( $page, 'p:0.0', array( 'className' => 'is-style-nowhere' ) ) );
		$this->assertWPError( Block_Edit::structure( $page, 'p:0.0', array( 'unwrap' => true ) ) );
		$anchored = str_replace( '<div class="wp-block-group is-style-note">', '<div id="pre" class="wp-block-group is-style-note">', (string) $wrapped );
		$this->assertWPError( Block_Edit::structure( $anchored, 'p:0.0', array( 'unwrap' => true ) ) );

		// update-block and update-content take it as a structure edit of its own.
		$edits = array(
			array(
				'block' => 'p:0.0',
				'wrap'  => array(
					'count'     => 2,
					'className' => 'is-style-note',
				),
			),
		);
		$this->assertSame( $wrapped, \LeitviaStudio\Gateway\Abilities\Build::edit( $page, $edits, array( 'post' => 1 ) ) );
		$edits[0]['text'] = 'x';
		$this->assertWPError( \LeitviaStudio\Gateway\Abilities\Build::edit( $page, $edits, array( 'post' => 1 ) ) );

		// Without a style and with the language of the part in the same edit, as for the German part of a legal text.
		// Blocks with IDs give the group an ID at once: the notice names it, and the next edit of the call reaches it.
		$ided  = str_replace( array( '<!-- wp:heading {"level":3}', '<!-- wp:list -->' ), array( '<!-- wp:heading {"level":3,"metadata":{"leitviaId":"aaaa0001"}}', '<!-- wp:list {"metadata":{"leitviaId":"aaaa0002"}} -->' ), $page );
		$group = \LeitviaStudio\Gateway\Block_Ids::fresh( 'wrap|aaaa0001' );
		$plain = \LeitviaStudio\Gateway\Abilities\Build::edit(
			$ided,
			array(
				array(
					'block' => 'aaaa0001',
					'wrap'  => array(
						'count'      => 2,
						'attributes' => array( 'leitviaLang' => 'de' ),
					),
				),
				array(
					'block'      => $group,
					'attributes' => array( 'backgroundColor' => 'surface-alt' ),
				),
			),
			array( 'post' => 1 )
		);
		$this->assertIsString( $plain, is_wp_error( $plain ) ? $plain->get_error_message() : '' );
		$this->assertStringContainsString( '<div class="wp-block-group has-surface-alt-background-color has-background"><!-- wp:heading', $plain );
		$attrs = parse_blocks( $plain )[0]['innerBlocks'][0]['attrs'];
		$this->assertSame( array( 'de', $group, 'surface-alt' ), array( $attrs['leitviaLang'], $attrs['metadata']['leitviaId'], $attrs['backgroundColor'] ) );
		$this->assertArrayNotHasKey( 'className', $attrs );
		$this->assertStringContainsString( 'new group ' . $group . ', one level deeper: the first is aaaa0001.', implode( ' ', Block_Edit::notices() ) );
		$this->assertWPError( $wrap( $page, 'p:0.0', array( 'attributes' => array( 'leitviaLang' => 'not a tag' ) ) ) );

		if ( $added ) {
			unregister_block_style( 'core/group', 'note' );
		}
	}

	/**
	 * Edits of compose-page set an anchor, the column count of a grid and insert a block built from the catalog (form
	 * errors around a block that renders on the server); the empty hidden title of the error summary passes the heading
	 * check. An anchor that a second section repeats is refused, as is an insert outside the catalog.
	 */
	public function test_compose_page_anchor_columns_insert(): void {
		$section = static fn( string $anchor ): array => array(
			'pattern' => 'leitvia/content-feature-grid',
			'edits'   => array(
				array(
					'block'  => 'p:0',
					'anchor' => $anchor,
				),
				array(
					'block'  => 'p:0.1.5',
					'remove' => true,
				),
				array(
					'block'  => 'p:0.1.4',
					'remove' => true,
				),
				array(
					'block'   => 'p:0.1',
					'columns' => 2,
				),
				array(
					'block'  => 'p:0.0.1',
					'insert' => array(
						'block'  => 'leitvia/form-errors',
						'anchor' => $anchor . '-form',
						'inner'  => array(
							array(
								'block'      => 'core/search',
								'attributes' => array(
									'label'           => 'Search the features',
									'buttonText'      => 'Search',
									'buttonUseIcon'   => true,
									'buttonPosition'  => 'button-inside',
									'query'           => array( 'post_type' => 'page' ),
									'leitviaShortcut' => true,
								),
							),
						),
					),
				),
			),
		);
		$page    = static fn( array $sections ) => self::call(
			'leitvia/compose-page',
			array(
				'title'    => 'Features',
				'frame'    => 'contact',
				'sections' => $sections,
			)
		);

		$result = $page( array( $section( 'features' ) ) );
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$root = array_values( array_filter( parse_blocks( (string) get_post_field( 'post_content', $result['target']['post'], 'raw' ) ), static fn( array $block ): bool => null !== $block['blockName'] ) )[0];
		$this->assertSame( 'leitvia/content-feature-grid', $root['attrs']['metadata']['patternName'] );
		$this->assertStringContainsString( 'id="features"', $root['innerContent'][0] );
		$this->assertSame( 2, $root['innerBlocks'][1]['attrs']['layout']['columnCount'] );
		$this->assertCount( 4, $root['innerBlocks'][1]['innerBlocks'] );
		$form = $root['innerBlocks'][0]['innerBlocks'][2];
		$this->assertSame( 'leitvia/form-errors', $form['blockName'] );
		$this->assertStringContainsString( 'id="features-form"', $form['innerContent'][0] );
		$this->assertSame( 'core/search', $form['innerBlocks'][0]['blockName'] );
		$this->assertSame( 'Search the features', $form['innerBlocks'][0]['attrs']['label'] );
		// A search in one content type with its button inside the field and the shortcut, as in the documentation.
		$this->assertSame( array( 'button-inside', array( 'post_type' => 'page' ), true ), array( $form['innerBlocks'][0]['attrs']['buttonPosition'], $form['innerBlocks'][0]['attrs']['query'], $form['innerBlocks'][0]['attrs']['leitviaShortcut'] ) );

		$data = $this->assert_rejected( 'leitvia_invalid_input', $page( array( $section( 'features' ), $section( 'features' ) ) ) );
		$this->assertSame( 'anchor', $data['reason'] );
		$outside                                 = $section( 'other' );
		$outside['edits'][4]['insert']['block']  = 'core/calendar';
		$outside['edits'][4]['insert']['anchor'] = null;
		unset( $outside['edits'][4]['insert']['inner'] );
		$data = $this->assert_rejected( 'leitvia_invalid_input', $page( array( $outside ) ) );
		$this->assertSame( 'leitvia/list-blocks', $data['next_ability'] );
	}

	/**
	 * Unknown patterns point to list-patterns, deprecated ones name the replacement, unknown frames are refused.
	 */
	public function test_compose_page_rejections(): void {
		$page = static fn( string $pattern, string $frame = 'home' ) => self::call(
			'leitvia/compose-page',
			array(
				'title'    => 'Page',
				'frame'    => $frame,
				'sections' => array( array( 'pattern' => $pattern ) ),
			)
		);
		$data = $this->assert_rejected( 'leitvia_unknown_pattern', $page( 'leitvia/no-such-pattern' ) );
		$this->assertSame( 'leitvia/list-patterns', $data['next_ability'] );
		$old  = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph -->',
				'meta_input'   => array(
					'_leitvia_lab_status'      => 'deprecated',
					'_leitvia_lab_replaced_by' => 'pattern:leitvia/content-quote',
				),
			)
		);
		$data = $this->assert_rejected( 'leitvia_deprecated_pattern', $page( 'block:' . $old ) );
		$this->assertSame( 'leitvia/content-quote', $data['replaced_by'] );
		$this->assert_rejected( 'leitvia_invalid_input', $page( 'leitvia/content-quote', 'no-such-frame' ) );

		// Lab patterns in draft or review, or approved with a draft part, wait for a person; nothing is written.
		$lab   = static fn( string $status, string $content = '<!-- wp:paragraph --><p>Lab</p><!-- /wp:paragraph -->' ): int => self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => $content,
				'meta_input'   => array( '_leitvia_lab_status' => $status ),
			)
		);
		$draft = $lab( 'draft' );
		$pages = wp_count_posts( 'page' )->publish;
		foreach ( array( $draft, $lab( 'review' ), $lab( 'approved', '<!-- wp:block {"ref":' . $draft . '} /-->' ) ) as $id ) {
			$data = $this->assert_rejected( 'leitvia_pattern_not_approved', $page( 'block:' . $id ) );
			$this->assertSame( 'leitvia/list-patterns', $data['next_ability'] );
			$this->assertSame( 'block:' . $id, $data['target']['pattern'] );
			$this->assertNotSame( 'approved', $data['lab_status'] );
		}
		$this->assertSame( $pages, wp_count_posts( 'page' )->publish );
	}

	/**
	 * The ability update-block changes the target only, keeps the base hash rule and refuses static markup.
	 */
	public function test_update_block(): void {
		$content = "<!-- wp:paragraph {\"metadata\":{\"leitviaId\":\"aaaa1111\"}} -->\n<p>One</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph {\"metadata\":{\"leitviaId\":\"bbbb2222\"}} -->\n<p>Two \\ slash</p>\n<!-- /wp:paragraph -->";
		$page    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => wp_slash( $content ),
			)
		);
		$result  = self::call(
			'leitvia/update-block',
			array(
				'post'      => $page,
				'block'     => 'aaaa1111',
				'text'      => 'One \\ changed',
				'base_hash' => Hashes::document( $page ),
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( 'live', $result['mode'] );
		$this->assertSame( str_replace( '<p>One</p>', '<p>One \\ changed</p>', $content ), get_post( $page )->post_content );
		$this->assertSame( 'aaaa1111', $result['target']['block'] );

		$data = $this->assert_rejected(
			'leitvia_static_markup',
			self::call(
				'leitvia/update-block',
				array(
					'post'      => $page,
					'block'     => 'bbbb2222',
					'url'       => '/x/',
					'base_hash' => Hashes::document( $page ),
				)
			)
		);
		$this->assertSame( 'leitvia/compose-page', $data['next_ability'] );
		$this->assert_rejected(
			'leitvia_stale_hash',
			self::call(
				'leitvia/update-block',
				array(
					'post'      => $page,
					'block'     => 'bbbb2222',
					'text'      => 'Late',
					'base_hash' => '0000000000000000',
				)
			)
		);
	}

	/**
	 * The ability update-block sets the level of a heading: the tag and the attribute change together, level 2 drops the
	 * attribute as the editor does. A level out of range or another attribute is refused, and a level that skips further
	 * fails the heading check although the post had a skipped level before.
	 */
	public function test_update_block_heading_level(): void {
		$content = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Intro</h2>\n<!-- /wp:heading -->\n\n<!-- wp:heading {\"level\":4} -->\n<h4 class=\"wp-block-heading\">Details <em>here</em></h4>\n<!-- /wp:heading -->";
		$page    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => wp_slash( $content ),
			)
		);
		$level   = static fn( int $value ): array => array(
			'post'       => $page,
			'block'      => 'p:1',
			'attributes' => array( 'level' => $value ),
			'base_hash'  => Hashes::document( $page ),
		);
		$heading = static fn(): array => parse_blocks( get_post( $page )->post_content )[2];

		$result = self::call( 'leitvia/update-block', $level( 3 ) );
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertSame( 3, $heading()['attrs']['level'] );
		$this->assertSame( "\n<h3 class=\"wp-block-heading\">Details <em>here</em></h3>\n", $heading()['innerHTML'] );

		$this->assert_rejected( 'leitvia_check_failed', self::call( 'leitvia/update-block', $level( 5 ) ) );
		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-block', $level( 7 ) ) );
		$data = $this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-block', array( 'attributes' => array( 'textIndent' => '1em' ) ) + $level( 2 ) ) );
		$this->assertSame( 'attributes', $data['reason'] );

		$this->assertIsArray( self::call( 'leitvia/update-block', $level( 2 ) ) );
		$this->assertArrayNotHasKey( 'level', $heading()['attrs'] );
		$this->assertSame( "\n<h2 class=\"wp-block-heading\">Details <em>here</em></h2>\n", $heading()['innerHTML'] );
	}

	/**
	 * The ability update-block moves a point of the spotlight pattern: x and y change in the comment and in the custom
	 * properties of its element together. A position outside 0 to 100 and another static attribute are refused.
	 */
	public function test_update_block_spotlight_position(): void {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia-studio/content-spotlight' );
		$page    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => wp_slash( $pattern['content'] ),
			)
		);
		$point   = static function () use ( $page ): array {
			$outline = Outline::page( $page );
			foreach ( $outline['blocks'][0]['children'][1]['children'] as $child ) {
				if ( 'leitvia/spotlight-hotspot' === $child['name'] ) {
					return Outline::block( $page, $child['id'] );
				}
			}
			return array();
		};
		$move    = static fn( array $attributes ): array => array(
			'post'       => $page,
			'block'      => $point()['id'],
			'attributes' => $attributes,
			'base_hash'  => Hashes::document( $page ),
		);

		$result = self::call(
			'leitvia/update-block',
			$move(
				array(
					'x' => 10,
					'y' => 62.5,
				)
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertSame( array( 10, 62.5 ), array( $point()['attributes']->x, $point()['attributes']->y ) );
		$this->assertMatchesRegularExpression( '#<details\b[^>]*\bstyle="--x:10%;--y:62.5%"#', $point()['inner_html'] );

		$data = $this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-block', $move( array( 'x' => 120 ) ) ) );
		$this->assertSame( 'attributes', $data['reason'] );
		$this->assertIsArray( self::call( 'leitvia/update-block', $move( array( 'label' => 'Moved' ) ) ), 'its label is a text attribute with an element' );
		$this->assertStringContainsString( '>Moved<', $point()['inner_html'] );
	}

	/**
	 * An image from the library goes into a cover with ID, URL, class and alt text; without alt text it is refused.
	 */
	public function test_update_block_image(): void {
		$image   = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia/hero-cover-image' );
		$page    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_content' => wp_slash( str_replace( '<a class="wp-block-button__link', '<a href="/routes/" class="wp-block-button__link', $pattern['content'] ) ),
				'meta_input'   => array( '_wp_page_template' => 'page-landing' ),
			)
		);
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-block',
				array(
					'post'      => $page,
					'block'     => 'p:0',
					'image'     => array( 'id' => $image ),
					'base_hash' => Hashes::document( $page ),
				)
			)
		);
		$result = self::call(
			'leitvia/update-block',
			array(
				'post'      => $page,
				'block'     => 'p:0',
				'image'     => array(
					'id'  => $image,
					'alt' => 'A path through hills at dusk',
				),
				'base_hash' => Hashes::document( $page ),
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$cover = parse_blocks( get_post( $page )->post_content )[0];
		$this->assertSame( $image, $cover['attrs']['id'] );
		$this->assertSame( wp_get_attachment_url( $image ), $cover['attrs']['url'] );
		$this->assertSame( 'A path through hills at dusk', $cover['attrs']['alt'] );
		$this->assertArrayNotHasKey( 'leitviaDecorative', $cover['attrs']['metadata'] );
		// Attributes in any order: KSES of WordPress 7.2 sorts them.
		$img = new WP_HTML_Tag_Processor( $cover['innerHTML'] );
		$img->next_tag( 'img' );
		$this->assertSame( array( 'wp-block-cover__image-background wp-image-' . $image, 'A path through hills at dusk', wp_get_attachment_url( $image ) ), array( $img->get_attribute( 'class' ), $img->get_attribute( 'alt' ), $img->get_attribute( 'src' ) ) );
		$this->assertCount( 1, $cover['innerBlocks'] );

		// Without alt the image takes the alt text of the media library; an empty alt is still refused.
		update_post_meta( $image, '_wp_attachment_image_alt', 'Hills in the library' );
		$swap   = static fn( array $image_input ): array => array(
			'post'      => $page,
			'block'     => 'p:0',
			'image'     => $image_input,
			'base_hash' => Hashes::document( $page ),
		);
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-block',
				$swap(
					array(
						'id'  => $image,
						'alt' => '',
					)
				)
			)
		);
		$result = self::call( 'leitvia/update-block', $swap( array( 'id' => $image ) ) );
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertSame( 'Hills in the library', parse_blocks( get_post( $page )->post_content )[0]['attrs']['alt'] );
	}

	/**
	 * The same image with a new alt text keeps its file as it stands: a path without host and the original file stay,
	 * even with the class of another size. In a cover the url stays as well.
	 */
	public function test_update_block_image_alt_keeps_the_file(): void {
		$image = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$path  = (string) wp_parse_url( (string) wp_get_attachment_url( $image ), PHP_URL_PATH );
		$cases = array(
			'<!-- wp:image {"id":' . $image . ',"sizeSlug":"large","linkDestination":"none"} --><figure class="wp-block-image size-large"><img src="' . $path . '" alt="Old" class="wp-image-' . $image . '"/></figure><!-- /wp:image -->',
			'<!-- wp:cover {"url":"' . $path . '","id":' . $image . ',"dimRatio":50} --><div class="wp-block-cover"><img class="wp-block-cover__image-background wp-image-' . $image . '" alt="Old" src="' . $path . '" data-object-fit="cover"/><span aria-hidden="true" class="wp-block-cover__background has-background-dim"></span><div class="wp-block-cover__inner-container"><!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph --></div></div><!-- /wp:cover -->',
		);
		foreach ( $cases as $markup ) {
			$page   = self::factory()->post->create(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_content' => wp_slash( $markup ),
				)
			);
			$result = self::call(
				'leitvia/update-block',
				array(
					'post'      => $page,
					'block'     => 'p:0',
					'image'     => array(
						'id'  => $image,
						'alt' => 'New alt text',
					),
					'base_hash' => Hashes::document( $page ),
				)
			);
			$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
			$block = parse_blocks( get_post( $page )->post_content )[0];
			$img   = new WP_HTML_Tag_Processor( $block['innerHTML'] );
			$img->next_tag( 'img' );
			$this->assertSame( array( $path, 'New alt text' ), array( $img->get_attribute( 'src' ), $img->get_attribute( 'alt' ) ), $block['blockName'] );
			if ( 'core/cover' === $block['blockName'] ) {
				$this->assertSame( $path, $block['attrs']['url'] );
			}
		}
	}

	/**
	 * Patterns: a Lab draft with version, no second pattern with the same title, the token lint as a check, variants of
	 * Lab and theme patterns.
	 */
	public function test_patterns(): void {
		$result = self::call(
			'leitvia/create-pattern',
			array(
				'title'   => 'Note',
				'content' => '<!-- wp:paragraph --><p>A note</p><!-- /wp:paragraph -->',
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$id = $result['target']['post'];
		$this->assertSame( 'wp_block', get_post_type( $id ) );
		$this->assertSame( 'draft', get_post_meta( $id, '_leitvia_lab_status', true ) );
		$this->assertSame( '0.1.0', get_post_meta( $id, '_leitvia_lab_version', true ) );
		$this->assertSame( 'unsynced', get_post_meta( $id, 'wp_pattern_sync_status', true ) );
		$data = $this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/create-pattern',
				array(
					'title'   => 'Note',
					'content' => '<!-- wp:paragraph --><p>Another</p><!-- /wp:paragraph -->',
				)
			)
		);
		$this->assertSame( array( 'title', $id ), array( $data['reason'], $data['target']['post'] ), 'a second pattern with the same title' );

		$data = $this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/create-pattern',
				array(
					'title'   => 'Raw',
					'content' => '<!-- wp:paragraph {"style":{"color":{"text":"#ff0000"}}} --><p class="has-text-color" style="color:#ff0000">Red</p><!-- /wp:paragraph -->',
				)
			)
		);
		$this->assertContains( 'leitvia/content-tokens', array_column( $data['findings'], 'check' ) );

		$variant = self::call(
			'leitvia/vary-pattern',
			array(
				'original' => 'block:' . $id,
				'edits'    => array(
					array(
						'block' => 'p:0',
						'text'  => 'Another note',
					),
				),
			)
		);
		$this->assertIsArray( $variant, is_wp_error( $variant ) ? wp_json_encode( $variant->get_error_data() ) : '' );
		$variant = $variant['target']['post'];
		$this->assertSame( (string) $id, get_post_meta( $variant, '_leitvia_lab_variant_of', true ) );
		$this->assertSame( 'Note (variant)', get_the_title( $variant ) );
		$this->assertStringContainsString( '<p>Another note</p>', get_post( $variant )->post_content );
		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/vary-pattern', array( 'original' => 'block:' . $variant ) ) );

		$theme = self::call( 'leitvia/vary-pattern', array( 'original' => 'leitvia/content-quote' ) );
		$this->assertIsArray( $theme, is_wp_error( $theme ) ? wp_json_encode( $theme->get_error_data() ) : '' );
		$this->assertSame( 'leitvia/content-quote', get_post_meta( $theme['target']['post'], '_leitvia_lab_source_pattern', true ) );
	}

	/**
	 * Media: Base64 and own URLs with alt text or the decorative mark; no alt text, other hosts and non-images are
	 * refused.
	 */
	public function test_add_media(): void {
		$png    = base64_encode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/avatar.png' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test fixture.
		$result = self::call(
			'leitvia/add-media',
			array(
				'data'     => $png,
				'filename' => 'portrait.png',
				'alt'      => 'Portrait of the author',
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$id = $result['target']['post'];
		$this->assertTrue( wp_attachment_is_image( $id ) );
		$this->assertSame( 'image/png', get_post_mime_type( $id ) );
		$this->assertSame( 'Portrait of the author', get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$this->assertFileExists( get_attached_file( $id ) );
		$this->assertGreaterThan( 0, wp_get_attachment_metadata( $id )['width'] );

		$own = self::call(
			'leitvia/add-media',
			array(
				'url'        => get_theme_file_uri( 'assets/images/landscape.webp' ),
				'decorative' => true,
			)
		);
		$this->assertIsArray( $own, is_wp_error( $own ) ? wp_json_encode( $own->get_error_data() ) : '' );
		$this->assertSame( 'image/webp', get_post_mime_type( $own['target']['post'] ) );
		$this->assertNotEmpty( wp_get_attachment_metadata( $own['target']['post'] )['sizes'], 'core sizes for srcset' );
		$this->assertStringContainsString( 'srcset=', (string) wp_get_attachment_image( $own['target']['post'], 'full' ) );

		$this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/add-media',
				array(
					'data'     => $png,
					'filename' => 'portrait.png',
				)
			)
		);
		$this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/add-media',
				array(
					'data'     => $png,
					'filename' => 'portrait.png',
					'alt'      => 'portrait.png',
				)
			)
		);
		// An image of another host is fetched once by the server, over https; anything else of another host is refused.
		$requested = array();
		$answer    = static function ( $pre, array $args, string $url ) use ( &$requested, $png ) {
			$requested[] = $url;
			return array(
				'headers'  => array(),
				'body'     => str_ends_with( $url, '.png' ) ? base64_decode( $png ) : '<html></html>', // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Test fixture.
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $answer, 10, 3 );
		$fetched = self::call(
			'leitvia/add-media',
			array(
				'url' => 'https://media.example.org/uploads/team.png',
				'alt' => 'The team in front of the workshop',
			)
		);
		$this->assertIsArray( $fetched, is_wp_error( $fetched ) ? wp_json_encode( $fetched->get_error_data() ) : '' );
		$this->assertSame( 'image/png', get_post_mime_type( $fetched['target']['post'] ) );
		foreach ( array( 'https://media.example.org/page.html', 'http://media.example.org/team.png' ) as $url ) {
			$this->assert_rejected(
				'leitvia_foreign_host',
				self::call(
					'leitvia/add-media',
					array(
						'url' => $url,
						'alt' => 'Image',
					)
				)
			);
		}
		remove_filter( 'pre_http_request', $answer );
		$this->assertSame( array( 'https://media.example.org/uploads/team.png', 'https://media.example.org/page.html' ), $requested, 'http is never requested' );
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/add-media',
				array(
					'data'     => base64_encode( 'not an image' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test data.
					'filename' => 'fake.png',
					'alt'      => 'Fake',
				)
			)
		);
	}

	/**
	 * A plugin that writes the alt text of a new upload from its file name does not replace the one add-media names.
	 */
	public function test_add_media_keeps_its_alt_text(): void {
		$from_name = static function ( int $id ): void {
			update_post_meta( $id, '_wp_attachment_image_alt', ucfirst( str_replace( '-', ' ', (string) get_post_field( 'post_title', $id ) ) ) );
		};
		add_action( 'add_attachment', $from_name );
		$result = self::call(
			'leitvia/add-media',
			array(
				'data'     => base64_encode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/avatar.png' ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test fixture.
				'filename' => 'brand-logo.png',
				'alt'      => 'Example, the workshop',
			)
		);
		remove_action( 'add_attachment', $from_name );
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertSame( 'Example, the workshop', get_post_meta( $result['target']['post'], '_wp_attachment_image_alt', true ) );
	}

	/**
	 * The AI mark of media: add-media stores it, list-media returns it, set-alt-text changes it on the attachment only;
	 * a captions file takes none. Below an image block the note shows only when the filter gives a text, and the hash
	 * of a file without the mark stays as before.
	 */
	public function test_add_media_ai_generated(): void {
		$png    = base64_encode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/avatar.png' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test fixture.
		$result = self::call(
			'leitvia/add-media',
			array(
				'data'         => $png,
				'filename'     => 'scene.png',
				'alt'          => 'A server room in blue light',
				'ai_generated' => true,
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$id = (int) $result['target']['post'];
		$this->assertSame( '1', get_post_meta( $id, 'leitvia_ai_generated', true ) );
		$listed = wp_get_ability( 'leitvia/list-media' )->execute( array( 'include' => array( $id ) ) );
		$this->assertTrue( $listed['items'][0]['ai'] );

		$plain = self::library_image();
		$hash  = Hashes::document( $plain );
		update_post_meta( $plain, 'leitvia_ai_generated', '' );
		$this->assertSame( $hash, Hashes::document( $plain ), 'an empty mark keeps the hash' );
		$this->assertFalse( wp_get_ability( 'leitvia/list-media' )->execute( array( 'include' => array( $plain ) ) )['items'][0]['ai'] );
		$set = self::call(
			'leitvia/set-alt-text',
			array(
				'image'        => $plain,
				'alt'          => 'Portrait of the author',
				'ai_generated' => true,
				'base_hash'    => $hash,
			)
		);
		$this->assertIsArray( $set, is_wp_error( $set ) ? $set->get_error_message() : '' );
		$this->assertSame( '1', get_post_meta( $plain, 'leitvia_ai_generated', true ) );
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/set-alt-text',
				array(
					'image'        => $plain,
					'alt'          => 'Portrait of the author',
					'post'         => $plain,
					'block'        => 'p:0',
					'ai_generated' => false,
				)
			)
		);

		$block = '<!-- wp:image {"id":' . $id . '} --><figure class="wp-block-image"><img src="x.png" alt="A server room in blue light" class="wp-image-' . $id . '"/></figure><!-- /wp:image -->';
		$this->assertStringNotContainsString( 'leitvia-ai-note', do_blocks( $block ) );
		$note = static fn(): string => 'Image made with AI';
		add_filter( 'leitvia_studio_ai_image_note', $note );
		$html = do_blocks( $block );
		remove_filter( 'leitvia_studio_ai_image_note', $note );
		$this->assertMatchesRegularExpression( '#<small class="leitvia-ai-note">Image made with AI</small></figure>#', $html );
	}

	/**
	 * An image of the media library with alt text: avatar.png, 200 by 200 pixels.
	 */
	private static function library_image(): int {
		$id = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		update_post_meta( $id, '_wp_attachment_image_alt', 'Portrait of the author' );
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Portrait',
			)
		);
		return $id;
	}

	/**
	 * Crop-media makes a new image from a rectangle in percent with the alt text of the original and the title with
	 * the addition; the original keeps its file and size. A rollback deletes the new image with its files.
	 */
	public function test_crop_media(): void {
		$id       = self::library_image();
		$original = (string) get_attached_file( $id );
		$checksum = md5_file( $original );
		$result   = self::call(
			'leitvia/crop-media',
			array(
				'id'           => $id,
				'x'            => 10,
				'y'            => 0,
				'width'        => 50,
				'height'       => 25,
				'title_suffix' => 'without text band',
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$crop = (int) $result['target']['post'];
		$this->assertNotSame( $id, $crop );
		$this->assertTrue( wp_attachment_is_image( $crop ) );
		$this->assertSame( 'image/png', get_post_mime_type( $crop ) );
		$file = (string) get_attached_file( $crop );
		$this->assertFileExists( $file );
		$this->assertStringNotContainsString( Packages::PRIVATE_DIR, $file );
		$size = (array) wp_getimagesize( $file );
		$this->assertSame( array( 100, 50 ), array( $size[0], $size[1] ) );
		$this->assertSame( 100, wp_get_attachment_metadata( $crop )['width'] );
		$this->assertSame( 50, wp_get_attachment_metadata( $crop )['height'] );
		$this->assertSame( 'Portrait of the author', get_post_meta( $crop, '_wp_attachment_image_alt', true ) );
		$this->assertSame( 'Portrait (without text band)', get_the_title( $crop ) );
		$this->assertSame( $checksum, md5_file( $original ), 'the original stays' );
		$this->assertSame( 200, wp_get_attachment_metadata( $id )['width'] );

		$this->assertGreaterThan( 0, (int) $result['package'], 'a live crop gets a package for the rollback' );
		$rolled = Packages::rollback( (int) $result['package'] );
		$this->assertIsArray( $rolled, is_wp_error( $rolled ) ? wp_json_encode( $rolled->get_error_data() ) : '' );
		$this->assertNull( get_post( $crop ) );
		$this->assertFileDoesNotExist( $file );
		$this->assertFileExists( $original );
		$this->assertSame( 'Portrait', get_the_title( $id ) );
	}

	/**
	 * The whole image and a rectangle at the edge pass; an empty rectangle, one beyond the image, an unknown ID, a file
	 * that is no image and an SVG are refused before anything is written.
	 */
	public function test_crop_media_rejections(): void {
		$id   = self::library_image();
		$crop = static fn( array $box ): mixed => self::call( 'leitvia/crop-media', array( 'id' => $id ) + $box );
		$full = $crop(
			array(
				'x'      => 0,
				'y'      => 0,
				'width'  => 100,
				'height' => 100,
			)
		);
		$this->assertIsArray( $full, is_wp_error( $full ) ? wp_json_encode( $full->get_error_data() ) : '' );
		$this->assertSame( 200, wp_get_attachment_metadata( $full['target']['post'] )['width'] );
		$this->assertSame( 'Portrait (cropped)', get_the_title( $full['target']['post'] ), 'default addition' );
		$edge = $crop(
			array(
				'x'      => 75,
				'y'      => 90,
				'width'  => 25,
				'height' => 10,
			)
		);
		$this->assertIsArray( $edge, is_wp_error( $edge ) ? wp_json_encode( $edge->get_error_data() ) : '' );
		$this->assertSame( 50, wp_get_attachment_metadata( $edge['target']['post'] )['width'] );
		$this->assertSame( 20, wp_get_attachment_metadata( $edge['target']['post'] )['height'] );
		// square: the same rectangle centred on a transparent square PNG, at least min_size wide, never scaled up.
		$square = $crop(
			array(
				'x'        => 75,
				'y'        => 90,
				'width'    => 25,
				'height'   => 10,
				'square'   => true,
				'min_size' => 64,
			)
		);
		$this->assertIsArray( $square, is_wp_error( $square ) ? wp_json_encode( $square->get_error_data() ) : '' );
		$this->assertSame( 'image/png', get_post_mime_type( $square['target']['post'] ) );
		$this->assertSame( array( 64, 64 ), array( wp_get_attachment_metadata( $square['target']['post'] )['width'], wp_get_attachment_metadata( $square['target']['post'] )['height'] ) );
		$png = imagecreatefromstring( (string) file_get_contents( (string) get_attached_file( $square['target']['post'] ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test file.
		$this->assertSame( 127, imagecolorsforindex( $png, imagecolorat( $png, 0, 0 ) )['alpha'], 'transparent margin' );

		// A query, not wp_count_posts(): its cached counts miss attachments the factory adds.
		$attachments = static fn(): int => count(
			get_posts(
				array(
					'post_type'   => 'attachment',
					'post_status' => 'any',
					'fields'      => 'ids',
					'numberposts' => -1,
				)
			)
		);
		$count       = $attachments();
		foreach (
			array(
				'no width'        => array( 0, 0, 0, 50 ),
				'no height'       => array( 0, 0, 50, 0 ),
				'beyond right'    => array( 60, 0, 50, 50 ),
				'beyond bottom'   => array( 0, 51, 50, 50 ),
				'negative'        => array( -1, 0, 50, 50 ),
				'more than whole' => array( 0, 0, 101, 50 ),
			) as $case => $box
		) {
			$refused = $crop( array_combine( array( 'x', 'y', 'width', 'height' ), $box ) );
			$this->assertWPError( $refused, $case );
		}
		$this->assert_rejected(
			'leitvia_invalid_input',
			$crop(
				array(
					'x'      => 60,
					'y'      => 0,
					'width'  => 50,
					'height' => 50,
				)
			)
		);

		$box = array(
			'x'      => 0,
			'y'      => 0,
			'width'  => 50,
			'height' => 50,
		);
		$this->assert_rejected( 'leitvia_not_found', self::call( 'leitvia/crop-media', array( 'id' => 999999 ) + $box ) );
		$this->assert_rejected( 'leitvia_not_found', self::call( 'leitvia/crop-media', array( 'id' => self::factory()->post->create() ) + $box ) );
		$track = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'text/vtt',
				'file'           => 'captions.vtt',
			)
		);
		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/crop-media', array( 'id' => $track ) + $box ) );
		$svg = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/svg+xml',
				'file'           => 'logo.svg',
			)
		);
		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/crop-media', array( 'id' => $svg ) + $box ) );
		$this->assertSame( $count + 2, $attachments(), 'only the two test files were added' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertWPError( self::call( 'leitvia/crop-media', array( 'id' => $id ) + $box ), 'no crop without the right to upload files' );
	}
}
