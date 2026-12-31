<?php
/**
 * Gateway maintenance abilities.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Abilities\Build;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Packages;

/**
 * Abilities update-content, repair-links, set-alt-text, replace-pattern, trash-content and delete-media through the
 * pipeline, each live write undone with leitvia/rollback.
 */
class Test_Gateway_Maintain extends WP_UnitTestCase {

	/**
	 * Agent user.
	 *
	 * @var int
	 */
	private int $agent;

	/**
	 * Leitvia theme, agent user, standard profile and the abilities handed to core.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		_register_theme_block_patterns();
		wp_clean_theme_json_cache();
		$this->agent = self::factory()->user->create( array( 'role' => Gateway::ROLE ) );
		wp_set_current_user( $this->agent );
		update_option( Gateway::OPTION, Gateway::DEFAULTS );
		self::unregister();
		wp_get_abilities();
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	/**
	 * Removes the abilities, the category and a test contract.
	 */
	public function tear_down(): void {
		self::unregister();
		remove_all_filters( 'leitvia_studio_contract_path' );
		remove_all_filters( 'pre_http_request' );
		\LeitviaStudio\Plugin::forget_contract();
		\LeitviaStudio\Lab\Status::flush();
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
	 * Runs an ability with the current hash of the post.
	 *
	 * @param string               $name  Ability name.
	 * @param int                  $post  Post whose hash is the base hash.
	 * @param array<string, mixed> $input Input.
	 * @return mixed
	 */
	private static function call( string $name, int $post, array $input ) {
		return wp_get_ability( $name )->execute( $input + array( 'base_hash' => Hashes::document( $post ) ) );
	}

	/**
	 * Asserts a result without error and returns it.
	 *
	 * @param mixed $result Result.
	 * @return array<string, mixed>
	 */
	private function assert_ok( $result ): array {
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_code() . ' ' . wp_json_encode( $result->get_error_data() ) : '' );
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
		return (array) $result->get_error_data();
	}

	/**
	 * Rolls back the package of a live write as the agent and asserts it worked.
	 *
	 * @param array<string, mixed> $result Result of the write.
	 */
	private function roll_back( array $result ): void {
		$this->assertSame( 'live', $result['mode'] );
		$this->assertGreaterThan( 0, $result['snapshot'] );
		$this->assertSame( 'applied', Packages::state( $result['package'] ) );
		$rolled = $this->assert_ok( wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $result['package'] ) ) );
		$this->assertSame( 'rolled_back', $rolled['state'] );
	}

	/**
	 * A published page by an editor.
	 *
	 * @param string $content Block markup.
	 */
	private function page( string $content ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Original title',
				'post_excerpt' => 'Original excerpt',
				'post_name'    => 'original',
				'post_content' => wp_slash( $content ),
				'post_author'  => self::factory()->user->create( array( 'role' => 'editor' ) ),
				'post_date'    => '2026-01-02 03:04:05',
			)
		);
	}

	/**
	 * Paragraph markup.
	 *
	 * @param string $html Inner HTML.
	 */
	private static function paragraph( string $html ): string {
		return '<!-- wp:paragraph --><p>' . $html . '</p><!-- /wp:paragraph -->';
	}

	/**
	 * A block of update-content takes attributes as update-block does, next to the text of another block.
	 */
	public function test_update_content_takes_attributes(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$page = $this->page( '<!-- wp:heading --><h2 class="wp-block-heading">Title</h2><!-- /wp:heading -->' . "\n\n" . '<!-- wp:heading --><h2 class="wp-block-heading">Part</h2><!-- /wp:heading -->' . "\n\n" . self::paragraph( 'Text' ) );
		$this->assert_ok(
			self::call(
				'leitvia/update-content',
				$page,
				array(
					'post'   => $page,
					'blocks' => array(
						array(
							'block'      => 'p:1',
							'attributes' => array( 'level' => 3 ),
						),
						array(
							'block' => 'p:2',
							'text'  => 'New text',
						),
					),
				)
			)
		);
		$content = (string) get_post_field( 'post_content', $page );
		$this->assertStringContainsString( '<h3 class="wp-block-heading">Part</h3>', $content );
		$blocks = wp_get_ability( 'leitvia/update-content' )->get_input_schema()['properties']['blocks']['items']['properties'];
		$this->assertArrayHasKey( 'table', $blocks, 'the cells of a table as in update-block' );
		$this->assertArrayHasKey( 'caption', $blocks );
		$this->assertSame( array( 'emphasis', 'strong', 'code' ), array_values( array_intersect( array_keys( $blocks ), array( 'emphasis', 'strong', 'code' ) ) ) );
		// A block of update-content takes every edit of update-block, such as image with alt on an image that exists.
		$single = wp_get_ability( 'leitvia/update-block' )->get_input_schema()['properties'];
		$this->assertSame( array(), array_values( array_diff( array_keys( $single ), array_keys( $blocks ), array( 'post', 'base_hash', 'package' ) ) ) );
		$this->assertSame( Build::image_schema(), $blocks['image'] );
		$this->assertSame( Build::table_schema(), $blocks['table'] );
		$this->assertSame( Build::caption_schema(), $blocks['caption'] );
		$this->assertStringContainsString( '<p>New text</p>', $content );
	}

	/**
	 * Title, excerpt and two blocks in one operation: content area, a draft-level change of a published page becomes a
	 * package; at "autonomous" it goes live keeping author and date and rolls back. A slug change is at most a
	 * suggestion even then.
	 */
	public function test_update_content(): void {
		$page   = $this->page( self::paragraph( 'First' ) . "\n\n" . self::paragraph( 'Second' ) );
		$author = (int) get_post_field( 'post_author', $page );
		$input  = array(
			'post'    => $page,
			'title'   => 'New "title"',
			'excerpt' => 'New excerpt',
			'blocks'  => array(
				array(
					'block' => 'p:0',
					'text'  => 'One',
				),
				array(
					'block' => 'p:1',
					'text'  => 'Two',
				),
			),
		);
		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-content', $page, array( 'post' => $page ) ) );
		$package = $this->assert_ok( self::call( 'leitvia/update-content', $page, $input ) );
		$this->assertSame( array( 'package', 'draft' ), array( $package['mode'], $package['level'] ) );
		$this->assertStringContainsString( 'leitvia/apply-package refuses it for agents', $package['notice'] ?? '', 'the agent learns that a person decides' );
		$this->assertSame( 'Original title', get_the_title( $page ) );

		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$live = $this->assert_ok( self::call( 'leitvia/update-content', $page, $input ) );
		$post = get_post( $page );
		$this->assertSame( array( 'New "title"', 'New excerpt' ), array( $post->post_title, $post->post_excerpt ) );
		$this->assertStringContainsString( '<p>One</p>', $post->post_content );
		$this->assertStringContainsString( '<p>Two</p>', $post->post_content );
		$this->assertSame( array( $author, '2026-01-02 03:04:05' ), array( (int) $post->post_author, $post->post_date ), 'the update keeps author and date' );
		$this->roll_back( $live );
		$this->assertSame( 'Original title', get_the_title( $page ) );
		$this->assertStringContainsString( '<p>First</p>', get_post_field( 'post_content', $page ) );

		$slug = $this->assert_ok(
			self::call(
				'leitvia/update-content',
				$page,
				array(
					'post' => $page,
					'slug' => 'renamed',
				)
			)
		);
		$this->assertSame( array( 'package', 'suggest' ), array( $slug['mode'], $slug['level'] ) );
		$this->assertContains( 'slugs', $slug['kinds'] );
		$this->assertSame( 'original', get_post_field( 'post_name', $page ) );
	}

	/**
	 * The template of a page changes to another page template of the contract, live at "autonomous" and back with the
	 * rollback; slugs outside the contract and templates of another type (single for a page, page for a post) are
	 * refused.
	 */
	public function test_update_content_template(): void {
		$page = $this->page( '<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">Welcome</h1><!-- /wp:heading -->' . self::paragraph( 'Text' ) );
		$post = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$invalid = array( array( $page, 'page-unknown' ), array( $page, 'single' ), array( $post, 'page-landing' ), array( $post, 'single-product' ), array( $page, 'single-product' ) );
		if ( ! class_exists( 'WooCommerce' ) ) {
			$invalid[] = array( $page, 'page-cart' );
		}
		foreach ( $invalid as [ $id, $template ] ) {
			$data = $this->assert_rejected(
				'leitvia_invalid_input',
				self::call(
					'leitvia/update-content',
					$id,
					array(
						'post'     => $id,
						'template' => $template,
					)
				)
			);
			$this->assertSame( 'template', $data['reason'], $template );
		}
		$this->assertSame( '', get_page_template_slug( $page ) );

		$live = $this->assert_ok(
			self::call(
				'leitvia/update-content',
				$page,
				array(
					'post'     => $page,
					'template' => 'page-landing',
				)
			)
		);
		$this->assertSame( 'page-landing', get_page_template_slug( $page ) );
		$this->roll_back( $live );
		$this->assertSame( '', get_page_template_slug( $page ) );

		// Back to the default template, which shows the title as h1: the h1 of the landing page is refused there, a page
		// whose text starts at h2 goes back.
		update_post_meta( $page, '_wp_page_template', 'page-landing' );
		$data = $this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/update-content',
				$page,
				array(
					'post'     => $page,
					'template' => 'default',
				)
			)
		);
		$this->assertContains( 'leitvia/headings', array_column( $data['findings'], 'check' ) );
		delete_post_meta( $page, '_wp_page_template' );
		$plain = $this->page( '<!-- wp:heading --><h2 class="wp-block-heading">Welcome</h2><!-- /wp:heading -->' . self::paragraph( 'Text' ) );
		foreach ( array( 'default', '' ) as $reset ) {
			update_post_meta( $plain, '_wp_page_template', 'page-landing' );
			$this->assert_ok(
				self::call(
					'leitvia/update-content',
					$plain,
					array(
						'post'     => $plain,
						'template' => $reset,
					)
				)
			);
			$this->assertSame( '', get_page_template_slug( $plain ), "reset with '$reset'" );
		}
		$this->assert_ok(
			self::call(
				'leitvia/update-content',
				$post,
				array(
					'post'     => $post,
					'template' => 'single',
				)
			)
		);
		$this->assertSame( 'single', get_page_template_slug( $post ) );

		// At the level draft the switch of a published page waits in a package.
		update_option( Gateway::OPTION, Gateway::DEFAULTS );
		$package = $this->assert_ok(
			self::call(
				'leitvia/update-content',
				$page,
				array(
					'post'     => $page,
					'template' => 'page-landing',
				)
			)
		);
		$this->assertSame( 'package', $package['mode'] );
		$this->assertSame( '', get_page_template_slug( $page ) );
		$this->assertSame( 'page-landing', Packages::operations( $package['package'] )[0]['state']['meta_input']['_wp_page_template'] );
	}

	/**
	 * Hashes from before the template joined the state of content types still match: a package applied before the
	 * update rolls back and an old base hash is accepted; a later change still is a conflict.
	 */
	public function test_hash_without_template_still_matches(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$legacy = static fn( int $post ): string => ( new ReflectionMethod( Hashes::class, 'post' ) )->invoke( null, $post, true );
		$age    = static function ( array $result ) use ( $legacy ): void {
			$operations                       = Packages::operations( $result['package'] );
			$operations[0]['applied']['hash'] = $legacy( (int) $result['target']['post'] );
			( new ReflectionMethod( Packages::class, 'save' ) )->invoke( null, $result['package'], $operations );
		};
		$page   = $this->page( self::paragraph( 'Text' ) );
		$this->assertNotSame( Hashes::document( $page ), $legacy( $page ) );
		$live = $this->assert_ok(
			wp_get_ability( 'leitvia/update-content' )->execute(
				array(
					'post'      => $page,
					'title'     => 'Changed',
					'base_hash' => $legacy( $page ),
				)
			)
		);
		$age( $live );
		$this->roll_back( $live );
		$this->assertSame( 'Original title', get_the_title( $page ) );

		$live = $this->assert_ok(
			self::call(
				'leitvia/update-content',
				$page,
				array(
					'post'  => $page,
					'title' => 'Changed again',
				)
			)
		);
		$age( $live );
		wp_update_post(
			array(
				'ID'           => $page,
				'post_excerpt' => 'Changed by a person',
			)
		);
		$this->assert_rejected( 'leitvia_rollback_conflict', wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $live['package'] ) ) );
		$this->assertSame( 'Changed again', get_the_title( $page ) );

		// An old hash cannot see the template: a write that changes it with one is stale, one that keeps it is not.
		$switch = array(
			'post'      => $page,
			'template'  => 'page-landing',
			'base_hash' => $legacy( $page ),
		);
		$this->assert_rejected( 'leitvia_stale_hash', wp_get_ability( 'leitvia/update-content' )->execute( $switch ) );
		$this->assertSame( '', get_page_template_slug( $page ) );
		$this->assert_ok( wp_get_ability( 'leitvia/update-content' )->execute( array( 'template' => '' ) + $switch ) );
	}

	/**
	 * A block edit of update-content keeps the one link of a text around link_text, as update-block does; without it a
	 * text that drops the link is refused.
	 */
	public function test_update_content_keeps_link_with_link_text(): void {
		$page = $this->page( self::paragraph( 'Write to <a href="mailto:old@example.org">old@example.org</a> today.' ) );
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$edit = array(
			'block' => 'p:0',
			'text'  => 'Mail new@example.org any time.',
		);

		$data = $this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-content',
				$page,
				array(
					'post'   => $page,
					'blocks' => array( $edit ),
				)
			)
		);
		$this->assertSame( array( 'link_text', 'old@example.org', 'mailto:old@example.org' ), array( $data['reason'], $data['link_text'], $data['url'] ) );

		$live = $this->assert_ok(
			self::call(
				'leitvia/update-content',
				$page,
				array(
					'post'   => $page,
					'blocks' => array(
						$edit + array(
							'link_text' => 'new@example.org',
							'url'       => 'mailto:new@example.org',
						),
					),
				)
			)
		);
		$this->assertStringContainsString( '<p>Mail <a href="mailto:new@example.org">new@example.org</a> any time.</p>', get_post_field( 'post_content', $page ) );
		$this->roll_back( $live );
	}

	/**
	 * Core asks manage_privacy_options to edit the privacy policy page, which the agent role lacks: a change without a
	 * package key is forbidden, with a key it is a proposal in the package, and an administrator applies it.
	 */
	public function test_update_content_proposes_a_change_of_the_privacy_page(): void {
		$page = $this->page( self::paragraph( 'Placeholder' ) );
		update_option( 'wp_page_for_privacy_policy', $page );
		$this->assertFalse( current_user_can( 'edit_post', $page ) );
		$input = array(
			'post'   => $page,
			'blocks' => array(
				array(
					'block' => 'p:0',
					'text'  => 'We keep no logs.',
				),
			),
		);
		$this->assert_rejected( 'leitvia_forbidden', self::call( 'leitvia/update-content', $page, $input ) );

		$result = $this->assert_ok( self::call( 'leitvia/update-content', $page, $input + array( 'package' => 'privacy-2026' ) ) );
		$this->assertSame( 'package', $result['mode'] );
		$this->assertStringContainsString( 'Placeholder', get_post_field( 'post_content', $page ) );

		// In a network core maps manage_privacy_options to manage_network: only a super admin edits the privacy page.
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin );
		}
		wp_set_current_user( $admin );
		$report = Packages::apply( $result['package'] );
		$this->assertSame( 'applied', $report['state'], wp_json_encode( $report ) );
		$this->assertStringContainsString( '<p>We keep no logs.</p>', get_post_field( 'post_content', $page ) );
		delete_option( 'wp_page_for_privacy_policy' );
	}

	/**
	 * Content replaces classic content whole and rolls back; it may not come with blocks, and it may hold no classic
	 * block, raw HTML or Custom HTML even though the old content was classic.
	 */
	public function test_update_content_replaces_classic_content(): void {
		$classic = "<p>Old text</p>\n\n<img src=\"https://example.org/a.jpg\" alt=\"A loaf\">";
		$page    = $this->page( $classic );
		$classic = (string) get_post_field( 'post_content', $page ); // As stored: KSES of WordPress 7.2 sorts the attributes.
		$blocks  = self::paragraph( 'New text' );
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );

		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-content',
				$page,
				array(
					'post'    => $page,
					'content' => $blocks,
					'blocks'  => array(
						array(
							'block' => 'p:0',
							'text'  => 'One',
						),
					),
				)
			)
		);
		foreach ( array(
			array( 'classic_block', $blocks . "\n<p>Left over</p>" ),
			array( 'classic_block', '<p>Only raw HTML</p>' ),
			array( 'html_block', $blocks . '<!-- wp:html --><p>Custom</p><!-- /wp:html -->' ),
			array( 'markup', '<!-- wp:paragraph --><p onclick="x()">Hi</p><!-- /wp:paragraph -->' ),
		) as [ $reason, $content ] ) {
			$data = $this->assert_rejected(
				'leitvia_unsafe_content',
				self::call(
					'leitvia/update-content',
					$page,
					array(
						'post'    => $page,
						'content' => $content,
					)
				)
			);
			$this->assertSame( $reason, $data['reason'], $content );
		}

		$live = $this->assert_ok(
			self::call(
				'leitvia/update-content',
				$page,
				array(
					'post'    => $page,
					'title'   => 'Migrated',
					'content' => $blocks,
				)
			)
		);
		$this->assertSame( 'Migrated', get_the_title( $page ) );
		$this->assertMatchesRegularExpression( '#^<!-- wp:paragraph \{"metadata":\{"leitviaId":"[a-z0-9]+"\}\} --><p>New text</p><!-- /wp:paragraph -->$#', get_post_field( 'post_content', $page ) );
		$this->roll_back( $live );
		$this->assertSame( $classic, get_post_field( 'post_content', $page ) );
	}

	/**
	 * Pairs and auto through old slugs repair internal links live as a correction; external links are reported and never
	 * requested; nothing to repair is refused with the report. Links without an address are listed under empty.
	 */
	public function test_repair_links(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$requests ) {
				++$requests;
				return new WP_Error( 'blocked', 'No requests in this test.' );
			}
		);
		$moved = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_name'    => 'old-name',
				// The link names #part; the anchor check of the write looks for it on the moved post.
				'post_content' => '<!-- wp:heading --><h2 class="wp-block-heading" id="part">Part</h2><!-- /wp:heading -->',
			)
		);
		wp_update_post(
			array(
				'ID'        => $moved,
				'post_name' => 'new-name',
			)
		);
		$home    = home_url();
		$content = self::paragraph( '<a href="/old-name/#part">Moved article</a>, <a href="https://example.org/page">Example site</a>, <a href="' . $home . '/gone/">Gone page</a>, <a href="">Shipping</a> and <a href="' . $home . '/about">About us</a>' );
		$page    = $this->page( $content );
		$before  = get_post_field( 'post_content', $page );

		$data = $this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/repair-links',
				$page,
				array(
					'post'  => $page,
					'links' => array(
						array(
							'from' => 'https://example.org/page',
							'to'   => 'ftp://files.example.net/x',
						),
					),
				)
			)
		);
		$this->assertSame( 'external_link', $data['reason'] );

		$result = $this->assert_ok(
			self::call(
				'leitvia/repair-links',
				$page,
				array(
					'post'  => $page,
					'auto'  => true,
					'links' => array(
						array(
							'from' => '/about/',
							'to'   => '/team/',
						),
					),
				)
			)
		);
		$this->assertSame( 'autonomous', $result['level'] );
		$after = get_post_field( 'post_content', $page );
		$this->assertStringContainsString( 'href="' . get_permalink( $moved ) . '#part"', $after );
		$this->assertStringContainsString( 'href="/team/"', $after );
		$this->assertStringContainsString( 'href="https://example.org/page"', $after );
		$this->assertCount( 2, $result['report']['repaired'] );
		$this->assertSame( array( 'https://example.org/page' ), $result['report']['external'] );
		$this->assertSame( array( $home . '/gone/' ), $result['report']['unresolved'] );
		$empty = array_values( wp_list_filter( $result['report']['empty'], array( 'text' => 'Shipping' ) ) );
		$this->assertCount( 1, $empty, 'a link without address is listed, from the content' );
		$this->assertSame( '', $empty[0]['href'] );
		$this->assertSame( 'content', $empty[0]['in'] );

		$data = $this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/repair-links',
				$page,
				array(
					'post' => $page,
					'auto' => true,
				)
			)
		);
		$this->assertSame( 'nothing_to_repair', $data['reason'] );
		$this->assertSame( array( 'https://example.org/page' ), $data['report']['external'] );
		$this->assertNotEmpty( wp_list_filter( $data['report']['empty'], array( 'text' => 'Shipping' ) ) );

		$this->roll_back( $result );
		$this->assertSame( $before, get_post_field( 'post_content', $page ) );
		$this->assertSame( 0, $requests, 'no link is requested' );
	}

	/**
	 * The audit reports internal links without a target and links to the old address of a renamed post, once per
	 * link; posts, the posts page, archives, files, the home page, the admin and external links pass. Nothing is
	 * requested.
	 */
	public function test_audit_reports_broken_links(): void {
		$this->set_permalink_structure( '/%postname%/' );
		// The test suite resets the rewrite rules without the taxonomy permastructs; core's tests add them back like this.
		create_initial_taxonomies();
		flush_rewrite_rules();
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$requests ) {
				++$requests;
				return new WP_Error( 'blocked', 'No requests in this test.' );
			}
		);
		$moved = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_name'   => 'old-name',
			)
		);
		wp_update_post(
			array(
				'ID'        => $moved,
				'post_name' => 'new-name',
			)
		);
		// The posts page answers with the blog, so url_to_postid() gives 0 for it; it is a target all the same.
		$journal = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_name'   => 'journal',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_for_posts', $journal );
		$home  = home_url();
		$links = array(
			'<a href="/journal/">Journal</a>',
			'<a href="' . $home . '/journal/page/2">Older posts</a>',
			'<a href="/gone/">Gone page</a>',
			'<a href="' . $home . '/gone/">Gone again</a>',
			'<a href="/old-name/">Moved article</a>',
			'<a href="' . get_permalink( $moved ) . '">Article</a>',
			'<a href="/category/uncategorized/">News</a>',
			'<a href="/wp-content/uploads/menu.pdf">Menu as PDF</a>',
			'<a href="' . $home . '/">Home page</a>',
			'<a href="' . admin_url() . '">Dashboard</a>',
			'<a href="https://example.org/gone/">Example site</a>',
			'<a href="/gone/">Gone page twice</a>',
		);
		$page  = $this->page( self::paragraph( implode( ', ', $links ) ) );
		$items = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
		$found = array_values( array_filter( $items[ $page ]['findings'], static fn( array $finding ): bool => 'leitvia/broken-link' === $finding['check'] ) );
		$this->assertSame(
			array(
				'The link /gone/ leads to no page of this site.',
				'The link ' . $home . '/gone/ leads to no page of this site.',
				'The link /old-name/ leads to the old address of ' . get_permalink( $moved ) . '.',
			),
			array_column( $found, 'message' )
		);
		$this->assertSame( array( 'warning' ), array_unique( array_column( $found, 'severity' ) ) );
		$this->assertSame( 0, $requests, 'no link is requested' );
	}

	/**
	 * A link a binding fills counts with its bound value, in the context of the block around it: the saved "#" of the
	 * button is no finding, the bound address that leads nowhere is.
	 */
	public function test_audit_checks_bound_links_with_the_bound_value(): void {
		$this->set_permalink_structure( '/%postname%/' );
		register_block_type(
			'test/posting',
			array(
				'attributes'       => array( 'applyUrl' => array( 'type' => 'string' ) ),
				'provides_context' => array( 'test/applyUrl' => 'applyUrl' ),
				'render_callback'  => static fn( array $attrs, string $content ): string => $content,
			)
		);
		register_block_bindings_source(
			'test/apply',
			array(
				'label'              => 'Apply',
				'uses_context'       => array( 'test/applyUrl' ),
				'get_value_callback' => static fn( array $args, WP_Block $block ): ?string => $block->context['test/applyUrl'] ?? null,
			)
		);
		$page  = $this->page( '<!-- wp:test/posting {"applyUrl":"/gone-bound/"} --><!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button {"metadata":{"bindings":{"url":{"source":"test/apply"}}}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#">Apply for the position</a></div><!-- /wp:button --></div><!-- /wp:buttons --><!-- /wp:test/posting -->' );
		$items = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
		unregister_block_bindings_source( 'test/apply' );
		unregister_block_type( 'test/posting' );
		$messages = array_column( $items[ $page ]['findings'], 'message' );
		$this->assertContains( 'The link /gone-bound/ leads to no page of this site.', $messages );
		$this->assertNotContains( 'The link points to "#" and goes nowhere.', $messages );
	}

	/**
	 * The audit reports uneven motion: a strength other than the site setting, fade beside rise, mixed striking
	 * effects, too many striking or animated blocks. One motion with stagger and parallax passes, and nothing counts
	 * while the site setting is off.
	 */
	public function test_audit_reports_uneven_motion(): void {
		$block = static fn( string $attrs ): string => '<!-- wp:paragraph ' . $attrs . ' --><p>A</p><!-- /wp:paragraph -->';
		$calm  = $block( '{"leitviaAnimation":"fade"}' ) . $block( '{"leitviaAnimation":"stagger"}' ) . '<!-- wp:cover {"leitviaAnimation":"parallax"} --><div class="wp-block-cover"></div><!-- /wp:cover -->' . $block( '{"leitviaAnimation":"mask"}' );
		$this->assertSame( array(), \LeitviaStudio\Gateway\Abilities\Read_Audit::motion( $calm ) );

		$mixed = \LeitviaStudio\Gateway\Abilities\Read_Audit::motion( $block( '{"leitviaAnimation":"fade"}' ) . $block( '{"leitviaAnimation":"rise","leitviaMotion":"bold"}' ) . $block( '{"leitviaAnimation":"zoom"}' ) . $block( '{"leitviaAnimation":"blur"}' ) );
		$this->assertSame(
			array(
				'1 animated block has a strength of its own (leitviaMotion) instead of the site setting subtle, so its duration differs.',
				'Sections fade in and rise on the same page.',
				'The page mixes striking effects: zoom, blur.',
			),
			$mixed
		);
		$this->assertSame( array(), \LeitviaStudio\Gateway\Abilities\Read_Audit::motion( $block( '{"leitviaAnimation":"fade","leitviaMotion":"subtle"}' ) ), 'the strength of the site setting is no strength of its own' );
		$this->assertSame( array( 'Sections fade in and rise on the same page.' ), \LeitviaStudio\Gateway\Abilities\Read_Audit::motion( '<!-- wp:leitvia/reveal {"effect":"fade"} --><div class="wp-block-leitvia-reveal"></div><!-- /wp:leitvia/reveal -->' . $block( '{"leitviaAnimation":"rise"}' ) ), 'the reveal block counts by its effect' );

		// rise on a card of a grid the pattern staggers moves twice: named with its ID, not counted as rise beside fade.
		$card    = '<!-- wp:group {"leitviaAnimation":"rise"} --><div class="wp-block-group"></div><!-- /wp:group -->';
		$section = '<!-- wp:group {"metadata":{"patternName":"acme/format-cards"}} --><div class="wp-block-group"><!-- wp:group {"leitviaAnimation":"stagger"} --><div class="wp-block-group">' . $card . "\n\n" . $card . '</div><!-- /wp:group --></div><!-- /wp:group -->';
		$twice   = \LeitviaStudio\Gateway\Abilities\Read_Audit::motion( $block( '{"leitviaAnimation":"fade"}' ) . "\n\n" . $section );
		$this->assertSame(
			array(
				'Block p:1.0.0 (core/group) has rise inside block p:1.0, whose stagger moves it already, so it moves twice (section acme/format-cards). Remove the inner effect; patterns bring their effects.',
				'Block p:1.0.1 (core/group) has rise inside block p:1.0, whose stagger moves it already, so it moves twice (section acme/format-cards). Remove the inner effect; patterns bring their effects.',
			),
			$twice
		);
		$this->assertSame( array(), \LeitviaStudio\Gateway\Abilities\Read_Audit::motion( str_replace( '"rise"', '"zoom"', $section ) ), 'a striking effect on the cards of a stagger is a zooming row' );

		$many = \LeitviaStudio\Gateway\Abilities\Read_Audit::motion( str_repeat( $block( '{"leitviaAnimation":"mask"}' ), 4 ) . str_repeat( $block( '{"leitviaAnimation":"fade"}' ), 3 ) );
		$this->assertSame( array( '4 blocks have a striking effect, more than 3.', '7 blocks are animated, more than 6.' ), $many );

		$page  = $this->page( str_repeat( $block( '{"leitviaAnimation":"mask"}' ), 7 ) );
		$items = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
		$found = wp_list_filter( $items[ $page ]['findings'], array( 'check' => 'leitvia/motion' ) );
		$this->assertCount( 2, $found );
		$this->assertSame( array( 'warning' ), array_values( array_unique( array_column( $found, 'severity' ) ) ) );

		update_option( \LeitviaStudio\Admin\Settings::OPTION, array( 'motion' => 'off' ) + \LeitviaStudio\Admin\Settings::DEFAULTS );
		$this->assertSame( array(), \LeitviaStudio\Gateway\Abilities\Read_Audit::motion( str_repeat( $block( '{"leitviaAnimation":"mask"}' ), 7 ) ) );
	}

	/**
	 * Images without attachment ID in paragraphs and lists of older content: set-alt-text with post and src sets the alt
	 * text of every image with this address, with or without the host; the audit points a linked image without alt text
	 * there.
	 */
	public function test_set_alt_text_by_src(): void {
		$src   = home_url( '/wp-content/uploads/2019/05/team.jpg' );
		$post  = $this->page(
			self::paragraph( 'Our <a href="/team/"><img src="' . $src . '"></a> team' )
			. '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li><img src="/wp-content/uploads/2019/05/team.jpg" alt=""> Team</li><!-- /wp:list-item --></ul><!-- /wp:list -->'
			. self::paragraph( '<img src="/wp-content/uploads/2019/05/other.jpg">' )
		);
		$audit = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' )[ $post ]['findings'];
		$this->assertStringContainsString( 'src with the address of the image', implode( ' ', array_column( wp_list_filter( $audit, array( 'check' => 'leitvia/link-text' ) ), 'fix' ) ), 'a linked image is named by its alt text' );

		$set = fn( string $address, string $alt ) => self::call(
			'leitvia/set-alt-text',
			$post,
			array(
				'post' => $post,
				'src'  => $address,
				'alt'  => $alt,
			)
		);
		$this->assert_rejected( 'leitvia_check_failed', $set( $src, 'team.jpg' ) );
		$this->assert_rejected( 'leitvia_invalid_input', $set( '/wp-content/uploads/2019/05/missing.jpg', 'The team at the workbench' ) );
		$result  = $this->assert_ok( $set( $src, 'The team at the workbench' ) );
		$content = get_post_field( 'post_content', $post );
		$this->assertSame( 2, substr_count( $content, 'alt="The team at the workbench"' ), 'with and without the host' );
		$this->assertStringContainsString( '<img src="/wp-content/uploads/2019/05/other.jpg">', $content );
		$this->roll_back( $result );
	}

	/**
	 * An image block marked decorative, by Leitvia or in the editor (isDecorative with role none), loses the mark with
	 * its new alt text, or a screen reader would still skip it.
	 */
	public function test_set_alt_text_ends_the_decorative_mark(): void {
		$image   = static fn( string $attrs, string $role = '' ): string => '<!-- wp:image ' . $attrs . ' --><figure class="wp-block-image"><img src="/wp-content/uploads/2019/05/team.jpg" alt=""' . $role . '/></figure><!-- /wp:image -->';
		$post    = $this->page( '<!-- wp:group --><div class="wp-block-group">' . $image( '{"isDecorative":true}', ' role="none"' ) . '</div><!-- /wp:group -->' . $image( '{"metadata":{"leitviaDecorative":true}}' ) );
		$result  = $this->assert_ok(
			self::call(
				'leitvia/set-alt-text',
				$post,
				array(
					'post' => $post,
					'src'  => '/wp-content/uploads/2019/05/team.jpg',
					'alt'  => 'The team at the workbench',
				)
			)
		);
		$content = get_post_field( 'post_content', $post );
		$this->assertSame( 2, substr_count( $content, 'alt="The team at the workbench"' ) );
		$this->assertStringNotContainsString( 'ecorative', $content );
		$this->assertStringNotContainsString( 'role=', $content );
		$this->roll_back( $result );
	}

	/**
	 * Alt text on the attachment (hash, snapshot and rollback include it, the MIME type stays) and on the image block
	 * that shows it; file names fail the alt text check, another image's block is refused.
	 */
	public function test_set_alt_text(): void {
		$image = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$hash  = Hashes::document( $image );

		$this->assert_rejected(
			'leitvia_check_failed',
			self::call(
				'leitvia/set-alt-text',
				$image,
				array(
					'image' => $image,
					'alt'   => 'avatar.png',
				)
			)
		);
		$result = $this->assert_ok(
			self::call(
				'leitvia/set-alt-text',
				$image,
				array(
					'image' => $image,
					'alt'   => 'Portrait of the author',
				)
			)
		);
		$this->assertSame( array( 'live', 'autonomous' ), array( $result['mode'], $result['level'] ) );
		$this->assertSame( 'Portrait of the author', get_post_meta( $image, '_wp_attachment_image_alt', true ) );
		$this->assertSame( 'image/png', get_post_mime_type( $image ) );
		$this->assertNotSame( $hash, Hashes::document( $image ), 'the alt text is part of the hash' );
		$this->roll_back( $result );
		$this->assertSame( '', get_post_meta( $image, '_wp_attachment_image_alt', true ) );
		$this->assertSame( $hash, Hashes::document( $image ) );

		$url  = wp_get_attachment_url( $image );
		$page = $this->page( '<!-- wp:image {"id":' . $image . ',"sizeSlug":"full"} --><figure class="wp-block-image size-full"><img src="' . $url . '" alt="" class="wp-image-' . $image . '"/></figure><!-- /wp:image -->' );
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/set-alt-text',
				$page,
				array(
					'image' => $image,
					'alt'   => 'Portrait',
					'post'  => $page,
				)
			)
		);
		$other = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$data  = $this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/set-alt-text',
				$page,
				array(
					'image' => $other,
					'alt'   => 'Portrait',
					'post'  => $page,
					'block' => 'p:0',
				)
			)
		);
		$this->assertSame( 'image', $data['reason'] );

		$block = $this->assert_ok(
			self::call(
				'leitvia/set-alt-text',
				$page,
				array(
					'image' => $image,
					'alt'   => 'Portrait of the author',
					'post'  => $page,
					'block' => 'p:0',
				)
			)
		);
		$this->assertSame( 'live', $block['mode'] );
		$this->assertStringContainsString( 'alt="Portrait of the author"', get_post_field( 'post_content', $page ) );
		$this->roll_back( $block );
		$this->assertStringContainsString( 'alt=""', get_post_field( 'post_content', $page ) );
	}

	/**
	 * The field focal of set-alt-text: the focal point lands on the attachment without alt (alt stays), counts in the hash once
	 * set, rolls back, the middle removes it, and it never goes on a block. Cropped images of the attachment take it as
	 * object-position, in content and through wp_get_attachment_image(); an own object-position stays.
	 */
	public function test_set_media_focal(): void {
		$image = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		update_post_meta( $image, '_wp_attachment_image_alt', 'Portrait of the author' );
		$hash = Hashes::document( $image );

		$result = $this->assert_ok(
			self::call(
				'leitvia/set-alt-text',
				$image,
				array(
					'image' => $image,
					'focal' => array(
						'x' => 0.35,
						'y' => 0.2,
					),
				)
			)
		);
		$this->assertSame( '0.35 0.2', get_post_meta( $image, \LeitviaStudio\Media_Focal::META, true ) );
		$this->assertSame( 'Portrait of the author', get_post_meta( $image, '_wp_attachment_image_alt', true ) );
		$this->assertNotSame( $hash, Hashes::document( $image ) );
		$this->assertSame( '35% 20%', \LeitviaStudio\Media_Focal::position( $image ) );

		$content = \LeitviaStudio\Media_Focal::content_img( '<img src="a.png" alt="" class="wp-image-' . $image . '" style="aspect-ratio:4/3;object-fit:cover"/>', 'the_content', $image );
		$this->assertStringContainsString( 'style="aspect-ratio:4/3;object-fit:cover;object-position:35% 20%"', $content );
		$own = '<img src="a.png" alt="" style="object-position:10% 10%"/>';
		$this->assertSame( $own, \LeitviaStudio\Media_Focal::content_img( $own, 'the_content', $image ) );
		$this->assertStringContainsString( 'object-position:35% 20%', wp_get_attachment_image( $image, 'full' ) );

		$this->roll_back( $result );
		$this->assertSame( '', get_post_meta( $image, \LeitviaStudio\Media_Focal::META, true ) );
		$this->assertSame( $hash, Hashes::document( $image ), 'no focal point, the hash of before' );
		$this->assertStringNotContainsString( 'object-position', wp_get_attachment_image( $image, 'full' ) );

		update_post_meta( $image, \LeitviaStudio\Media_Focal::META, '0.1 0.9' );
		$this->assert_ok(
			self::call(
				'leitvia/set-alt-text',
				$image,
				array(
					'image' => $image,
					'focal' => array(
						'x' => 0.5,
						'y' => 0.5,
					),
				)
			)
		);
		$this->assertSame( '', get_post_meta( $image, \LeitviaStudio\Media_Focal::META, true ), 'the middle removes it' );

		$page = $this->page( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' );
		$data = $this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/set-alt-text',
				$page,
				array(
					'image' => $image,
					'post'  => $page,
					'block' => 'p:0',
					'focal' => array(
						'x' => 0.2,
						'y' => 0.2,
					),
				)
			)
		);
		$this->assertSame( 'focal', $data['reason'] );
	}

	/**
	 * The number fields of the media library store the focal point in percent; empty or 50 and 50 removes it.
	 */
	public function test_media_focal_fields(): void {
		$image  = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$fields = \LeitviaStudio\Media_Focal::fields( array(), get_post( $image ) );
		$this->assertArrayHasKey( 'leitvia_focal_x', $fields );
		$this->assertStringContainsString( 'id="attachments-' . $image . '-leitvia_focal_y"', $fields['leitvia_focal_y']['html'] );

		\LeitviaStudio\Media_Focal::save(
			array( 'ID' => $image ),
			array(
				'leitvia_focal_x' => '40',
				'leitvia_focal_y' => '15',
			)
		);
		$this->assertSame( '0.4 0.15', get_post_meta( $image, \LeitviaStudio\Media_Focal::META, true ) );
		$this->assertStringContainsString( 'value="15"', \LeitviaStudio\Media_Focal::fields( array(), get_post( $image ) )['leitvia_focal_y']['html'] );
		\LeitviaStudio\Media_Focal::save(
			array( 'ID' => $image ),
			array(
				'leitvia_focal_x' => '',
				'leitvia_focal_y' => '',
			)
		);
		$this->assertSame( '', get_post_meta( $image, \LeitviaStudio\Media_Focal::META, true ) );
		$this->assertTrue( registered_meta_key_exists( 'post', \LeitviaStudio\Media_Focal::META, 'attachment' ) );
	}

	/**
	 * Caption of an image in the media library: text with a, em and strong; left out it stays, "" deletes it, a rollback
	 * brings it back, and the alt text stays when only the caption is sent. It belongs to no block and no src.
	 */
	public function test_set_caption(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$image = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$set   = static fn( array $input ) => self::call( 'leitvia/set-alt-text', $image, array( 'image' => $image ) + $input );
		$text  = static fn(): array => array( get_post( $image )->post_excerpt, (string) get_post_meta( $image, '_wp_attachment_image_alt', true ) );

		$first  = $this->assert_ok(
			$set(
				array(
					'alt'     => 'Portrait of the author',
					'caption' => 'Photo: <a href="https://example.org/" onclick="x()">Studio</a>, <strong>2020</strong><img src="x">',
				)
			)
		);
		$stored = 'Photo: <a href="https://example.org/">Studio</a>, <strong>2020</strong>';
		$this->assertSame( array( $stored, 'Portrait of the author' ), $text() );
		$this->assert_ok( $set( array( 'alt' => 'The author at a desk' ) ) );
		$this->assertSame( array( $stored, 'The author at a desk' ), $text(), 'without caption it stays' );
		$gone = $this->assert_ok( $set( array( 'caption' => '' ) ) );
		$this->assertSame( array( '', 'The author at a desk' ), $text(), 'an empty caption deletes it' );
		$this->roll_back( $gone );
		$this->assertSame( array( $stored, 'The author at a desk' ), $text() );

		$page = $this->page( '<!-- wp:image {"id":' . $image . '} --><figure class="wp-block-image"><img src="/a.png" alt="Old" class="wp-image-' . $image . '"/></figure><!-- /wp:image -->' );
		$this->assertSame(
			'caption',
			$this->assert_rejected(
				'leitvia_invalid_input',
				self::call(
					'leitvia/set-alt-text',
					$page,
					array(
						'image'   => $image,
						'alt'     => 'Portrait',
						'caption' => 'Photo',
						'post'    => $page,
						'block'   => 'p:0',
					)
				)
			)['reason']
		);
		$this->assertSame(
			'src',
			$this->assert_rejected(
				'leitvia_invalid_input',
				self::call(
					'leitvia/set-alt-text',
					$page,
					array(
						'src'     => '/a.png',
						'alt'     => 'Portrait',
						'caption' => 'Photo',
						'post'    => $page,
					)
				)
			)['reason']
		);
		$this->assertSame( 'alt_text', $this->assert_rejected( 'leitvia_invalid_input', $set( array() ) )['reason'], 'neither alt nor caption' );
	}

	/**
	 * Captions of many images in one call, without alt texts: they wait in the package with the key and land together;
	 * a caption beside items, an item with neither text and one without the right to edit the image are refused.
	 */
	public function test_set_caption_list(): void {
		$images = array_map( static fn(): int => self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 ), range( 1, 2 ) );
		$items  = array_map(
			static fn( int $id ): array => array(
				'image'     => $id,
				'caption'   => 'Photo number ' . $id,
				'base_hash' => Hashes::document( $id ),
			),
			$images
		);
		$queued = $this->assert_ok( self::alt_texts( $items, 'captions' ) );
		$this->assertSame( 'package', $queued['mode'] );
		$this->assertSame( '', get_post( $images[0] )->post_excerpt );
		$agent = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array(), Packages::apply( (int) $queued['package'] )['errors'] );
		$this->assertSame( array( 'Photo number ' . $images[0], 'Photo number ' . $images[1] ), array( get_post( $images[0] )->post_excerpt, get_post( $images[1] )->post_excerpt ) );
		wp_set_current_user( $agent );
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );

		$this->assertSame(
			'items',
			$this->assert_rejected(
				'leitvia_invalid_input',
				self::call(
					'leitvia/set-alt-text',
					$images[0],
					array(
						'items'   => $items,
						'caption' => 'Photo',
					)
				)
			)['reason']
		);
		$mixed = self::alt_texts(
			array(
				array(
					'image'     => $images[0],
					'base_hash' => Hashes::document( $images[0] ),
				),
				array(
					'image'     => $images[1],
					'caption'   => 'Photo: archive',
					'base_hash' => Hashes::document( $images[1] ),
				),
			)
		);
		$this->assertSame( 'leitvia_invalid_input', $this->assert_ok( $mixed )['items'][0]['code'] );
		$this->assertSame( 'Photo: archive', get_post( $images[1] )->post_excerpt );

		$deny = static fn( array $caps, string $cap, int $user, array $args ): array => 'edit_post' === $cap && (int) ( $args[0] ?? 0 ) === $images[1] ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $deny, 10, 4 );
		$this->assertWPError(
			self::call(
				'leitvia/set-alt-text',
				$images[1],
				array(
					'image'   => $images[1],
					'caption' => 'Photo: nobody',
				)
			)
		);
		remove_filter( 'map_meta_cap', $deny, 10 );
		$this->assertSame( 'Photo: archive', get_post( $images[1] )->post_excerpt );
	}

	/**
	 * In the standard profile an alt text goes live as a correction, while a caption is visible text and waits for a
	 * person like the excerpt of a published post: alone, with an alt text and as one item of many. A person applies it.
	 */
	public function test_caption_waits_for_a_person_in_the_standard_profile(): void {
		$images = array_map( static fn(): int => self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 ), range( 1, 2 ) );
		$set    = static fn( array $input ) => self::call( 'leitvia/set-alt-text', $images[0], array( 'image' => $images[0] ) + $input );
		$text   = static fn( int $id ): array => array( get_post( $id )->post_excerpt, (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		set_post_thumbnail( $this->page( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' ), $images[0] );

		$this->assertSame( 'live', $this->assert_ok( $set( array( 'alt' => 'Portrait of the author' ) ) )['mode'] );
		$queued = $this->assert_ok(
			$set(
				array(
					'alt'     => 'The author at a desk',
					'caption' => 'Photo: <a href="https://example.org/">Studio</a>',
				)
			)
		);
		$this->assertSame( 'package', $queued['mode'] );
		$this->assertSame( array( '', 'Portrait of the author' ), $text( $images[0] ), 'nothing is written yet' );

		$many = $this->assert_ok(
			self::alt_texts(
				array(
					array(
						'image'     => $images[1],
						'alt'       => 'A hall seen from the street',
						'base_hash' => Hashes::document( $images[1] ),
					),
					array(
						'image'     => $images[0],
						'caption'   => 'Photo: archive',
						'base_hash' => Hashes::document( $images[0] ),
					),
				)
			)
		);
		$this->assertSame( array( 'live', 'package' ), array_column( $many['items'], 'mode' ) );
		$this->assertSame( array( '', 'Portrait of the author' ), $text( $images[0] ) );
		$this->assertSame( array( '', 'A hall seen from the street' ), $text( $images[1] ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array(), Packages::apply( (int) $queued['package'] )['errors'] );
		$this->assertSame( array( 'Photo: <a href="https://example.org/">Studio</a>', 'The author at a desk' ), $text( $images[0] ) );
	}

	/**
	 * Runs set-alt-text with a list of items.
	 *
	 * @param list<array<string, mixed>> $items   Items.
	 * @param string                     $package Package key, '' for none.
	 * @return mixed
	 */
	private static function alt_texts( array $items, string $package = '' ) {
		return wp_get_ability( 'leitvia/set-alt-text' )->execute(
			array_filter(
				array(
					'items'   => $items,
					'package' => $package,
				)
			) + array( 'base_hash' => '' )
		);
	}

	/**
	 * Alt texts as a list: attachments and blocks in one call, two blocks of the same page on the hash read before the
	 * first write, a failing item refused alone; the items that went live share one package that rolls back all of them.
	 */
	public function test_set_alt_text_list(): void {
		$upload = static fn(): int => self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$first  = $upload();
		$second = $upload();
		$image  = static fn( int $id ): string => '<!-- wp:image {"id":' . $id . ',"sizeSlug":"full"} --><figure class="wp-block-image size-full"><img src="' . wp_get_attachment_url( $id ) . '" alt="" class="wp-image-' . $id . '"/></figure><!-- /wp:image -->';
		$page   = $this->page( $image( $first ) . $image( $second ) );
		$hash   = Hashes::document( $page );
		$result = $this->assert_ok(
			self::alt_texts(
				array(
					array(
						'image'     => $first,
						'alt'       => 'Portrait of the author',
						'base_hash' => Hashes::document( $first ),
					),
					array(
						'image'     => $second,
						'alt'       => 'avatar.png',
						'base_hash' => Hashes::document( $second ),
					),
					array(
						'image'     => $first,
						'alt'       => 'Portrait of the author',
						'post'      => $page,
						'block'     => 'p:0',
						'base_hash' => $hash,
					),
					array(
						'image'     => $second,
						'alt'       => 'Red bicycle leaning on a brick wall',
						'post'      => $page,
						'block'     => 'p:1',
						'base_hash' => $hash,
					),
				)
			)
		);
		$this->assertSame( 'live', $result['mode'] );
		$this->assertCount( 4, $result['items'] );
		$this->assertSame( 'leitvia_check_failed', $result['items'][1]['code'] );
		$this->assertSame( array( 'live', 'live', 'live' ), array( $result['items'][0]['mode'], $result['items'][2]['mode'], $result['items'][3]['mode'] ) );
		$this->assertSame( array( $result['package'] ), array_values( array_unique( array( $result['items'][0]['package'], $result['items'][2]['package'], $result['items'][3]['package'] ) ) ), 'one package' );
		$this->assertCount( 3, Packages::operations( $result['package'] ) );
		$this->assertSame( 'Portrait of the author', get_post_meta( $first, '_wp_attachment_image_alt', true ) );
		$this->assertSame( '', get_post_meta( $second, '_wp_attachment_image_alt', true ) );
		$content = get_post_field( 'post_content', $page );
		$this->assertStringContainsString( 'alt="Portrait of the author"', $content );
		$this->assertStringContainsString( 'alt="Red bicycle leaning on a brick wall"', $content );

		$this->assertSame( 'applied', Packages::state( $result['package'] ) );
		$rolled = $this->assert_ok( wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $result['package'] ) ) );
		$this->assertCount( 3, $rolled['rolled_back'] );
		$this->assertSame( '', get_post_meta( $first, '_wp_attachment_image_alt', true ) );
		$this->assertSame( $hash, Hashes::document( $page ) );
	}

	/**
	 * At the level draft two items on the same draft both land: the second builds on the hash the first left.
	 */
	public function test_set_alt_text_list_on_a_draft(): void {
		update_option(
			Gateway::OPTION,
			array(
				'overrides' => array(
					'areas' => array( 'corrections' => 'draft' ),
					'kinds' => array(),
				),
			) + Gateway::DEFAULTS
		);
		$upload = static fn(): int => self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$first  = $upload();
		$second = $upload();
		$image  = static fn( int $id ): string => '<!-- wp:image {"id":' . $id . ',"sizeSlug":"full"} --><figure class="wp-block-image size-full"><img src="' . wp_get_attachment_url( $id ) . '" alt="" class="wp-image-' . $id . '"/></figure><!-- /wp:image -->';
		$draft  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_content' => wp_slash( $image( $first ) . $image( $second ) ),
			)
		);
		$hash   = Hashes::document( $draft );
		$item   = static fn( int $id, string $alt, string $block ): array => array(
			'image'     => $id,
			'alt'       => $alt,
			'post'      => $draft,
			'block'     => $block,
			'base_hash' => $hash,
		);
		$result = $this->assert_ok( self::alt_texts( array( $item( $first, 'Portrait of the author', 'p:0' ), $item( $second, 'Red bicycle leaning on a brick wall', 'p:1' ) ) ) );
		$this->assertSame( array( 'draft', 'draft' ), array_column( $result['items'], 'mode' ) );
		$content = get_post_field( 'post_content', $draft );
		$this->assertStringContainsString( 'alt="Portrait of the author"', $content );
		$this->assertStringContainsString( 'alt="Red bicycle leaning on a brick wall"', $content );
		update_option( Gateway::OPTION, Gateway::DEFAULTS );
	}

	/**
	 * A list with a package key waits in that one package; a list counts once for the rate limit; items and a single
	 * image exclude each other, and a list holds at most 100 items.
	 */
	public function test_set_alt_text_list_package_and_rate_limit(): void {
		$images = array_map( static fn(): int => self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 ), range( 1, 3 ) );
		$items  = array_map(
			static fn( int $id ): array => array(
				'image'     => $id,
				'alt'       => 'Trail sign number ' . $id . ' in the forest',
				'base_hash' => Hashes::document( $id ),
			),
			$images
		);
		$queued = $this->assert_ok( self::alt_texts( $items, 'alt-texts' ) );
		$this->assertSame( 'package', $queued['mode'] );
		$this->assertCount( 3, Packages::operations( $queued['package'] ) );
		$this->assertSame( '', get_post_meta( $images[0], '_wp_attachment_image_alt', true ) );
		Packages::reject( $queued['package'] );

		// The list with the key counted once; the next list and one single call fit into three writes a minute.
		update_option( Gateway::OPTION, array( 'rate_per_minute' => 3 ) + Gateway::DEFAULTS );
		$this->assert_ok( self::alt_texts( $items ) );
		$this->assert_ok(
			self::call(
				'leitvia/set-alt-text',
				$images[0],
				array(
					'image' => $images[0],
					'alt'   => 'Trail sign at the start of the path',
				)
			)
		);
		$this->assert_rejected( 'leitvia_rate_limited', self::alt_texts( $items ) );
		update_option( Gateway::OPTION, Gateway::DEFAULTS );

		$this->assertSame(
			'items',
			$this->assert_rejected(
				'leitvia_invalid_input',
				self::call(
					'leitvia/set-alt-text',
					$images[0],
					array(
						'items' => $items,
						'image' => $images[0],
						'alt'   => 'Sign',
					)
				)
			)['reason']
		);
		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/set-alt-text', $images[0], array() ) );
		$this->assert_rejected( 'ability_invalid_input', self::alt_texts( array_fill( 0, 101, $items[0] ) ) );
	}

	/**
	 * Uses a contract in which cta-banner is deprecated in favour of the given replacement.
	 *
	 * @param string $replacement Replacement slug.
	 */
	private static function deprecate_banner( string $replacement ): void {
		remove_all_filters( 'leitvia_studio_contract_path' );
		add_filter(
			'leitvia_studio_contract_path',
			static function () use ( $replacement ): array {
				$file = get_temp_dir() . 'leitvia-maintain-contract.json';
				$data = wp_json_file_decode( get_theme_root() . '/leitvia/leitvia-contract.json', array( 'associative' => true ) );
				foreach ( $data['patterns'] as &$pattern ) {
					if ( 'leitvia/cta-banner' === $pattern['slug'] ) {
						$pattern['docs']['replacedBy'] = $replacement;
					}
				}
				file_put_contents( $file, wp_json_encode( $data ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
				return array( $file );
			}
		);
		\LeitviaStudio\Plugin::forget_contract();
		\LeitviaStudio\Lab\Status::flush();
	}

	/**
	 * A deprecated section becomes its replacement with patternName, texts and button link carried over in order per
	 * block type; other sections stay; a missing replacement or no deprecated section is leitvia_no_replacement.
	 */
	public function test_replace_pattern(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$banner = Build::pattern( 'leitvia/cta-banner' );
		$banner = Build::edit(
			$banner['content'],
			array(
				array(
					'block' => 'p:0.0.0.1',
					'text'  => 'Our heading',
				),
				array(
					'block' => 'p:0.0.1.1.0',
					'text'  => 'Get in touch',
					'url'   => '/contact/',
				),
			),
			array()
		);
		$this->assertIsString( $banner );
		$intro = self::paragraph( 'Intro text' );
		$page  = $this->page( $intro . "\n\n" . Build::name_sections( $banner, 'leitvia/cta-banner' ) );

		$this->assert_rejected( 'leitvia_no_replacement', self::call( 'leitvia/replace-pattern', $page, array( 'post' => $page ) ) );
		self::deprecate_banner( 'leitvia/does-not-exist' );
		$data = $this->assert_rejected( 'leitvia_no_replacement', self::call( 'leitvia/replace-pattern', $page, array( 'post' => $page ) ) );
		$this->assertSame( 'leitvia/cta-banner', $data['pattern'] );
		self::deprecate_banner( 'leitvia/cta-split' );
		$this->assert_rejected(
			'leitvia_no_replacement',
			self::call(
				'leitvia/replace-pattern',
				$page,
				array(
					'post'  => $page,
					'block' => 'p:0',
				)
			)
		);

		$result = $this->assert_ok( self::call( 'leitvia/replace-pattern', $page, array( 'post' => $page ) ) );
		$this->assertSame( 'live', $result['mode'] );
		$blocks = array_values( array_filter( parse_blocks( get_post_field( 'post_content', $page ) ), static fn( array $block ): bool => null !== $block['blockName'] ) );
		$this->assertSame( 'Intro text', trim( wp_strip_all_tags( $blocks[0]['innerHTML'] ) ) );
		$this->assertSame( 'leitvia/cta-split', $blocks[1]['attrs']['metadata']['patternName'] );
		$markup = serialize_block( $blocks[1] );
		$this->assertStringContainsString( 'Our heading</h2>', $markup );
		$this->assertStringContainsString( 'Taking on two projects for spring', $markup, 'the first paragraph moved over' );
		$this->assertStringContainsString( 'href="/contact/"', $markup );
		$this->assertStringContainsString( '>Get in touch</a>', $markup );
		$this->assertStringNotContainsString( 'Make your next website', $markup );

		$this->roll_back( $result );
		$this->assertStringContainsString( '"patternName":"leitvia/cta-banner"', get_post_field( 'post_content', $page ) );
	}

	/**
	 * A deprecated Lab pattern (core/block/<ID>) becomes the replacement from its details, and the image of the old
	 * section from the media library moves over with its alt text.
	 */
	public function test_replace_pattern_of_a_deprecated_lab_pattern_carries_its_image(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$image   = self::factory()->attachment->create_object(
			array(
				'file'           => 'oven.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$section = static fn( string $style, string $img ): string => '<!-- wp:group {"className":"' . $style . '"} --><div class="wp-block-group ' . $style . '"><!-- wp:heading --><h2 class="wp-block-heading">Title</h2><!-- /wp:heading --><!-- wp:image ' . $img . ' --><figure class="wp-block-image"><img src="https://example.org/sample.jpg" alt="Sample"/></figure><!-- /wp:image --></div><!-- /wp:group -->';
		$new     = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => $section( 'is-new', '' ),
				'meta_input'   => array(
					'_leitvia_lab_status'  => 'approved',
					'_leitvia_lab_version' => '1.0.0',
				),
			)
		);
		$old     = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => $section( 'is-old', '' ),
				'meta_input'   => array(
					'_leitvia_lab_status'      => 'deprecated',
					'_leitvia_lab_version'     => '1.0.0',
					'_leitvia_lab_replaced_by' => 'block:' . $new,
				),
			)
		);
		$copy    = '<!-- wp:group {"className":"is-old","metadata":{"patternName":"core/block/' . $old . '"}} --><div class="wp-block-group is-old"><!-- wp:heading --><h2 class="wp-block-heading">Our oven</h2><!-- /wp:heading --><!-- wp:image {"id":' . $image . '} --><figure class="wp-block-image"><img src="' . wp_get_attachment_url( $image ) . '" alt="The oven at night" class="wp-image-' . $image . '"/></figure><!-- /wp:image --></div><!-- /wp:group -->';
		$page    = $this->page( $copy );

		$this->assert_ok( self::call( 'leitvia/replace-pattern', $page, array( 'post' => $page ) ) );
		$markup = (string) get_post_field( 'post_content', $page );
		$this->assertStringContainsString( 'is-new', $markup );
		$this->assertStringContainsString( '"patternName":"core/block/' . $new . '"', $markup );
		$this->assertStringContainsString( 'Our oven</h2>', $markup );
		$this->assertStringContainsString( 'wp-image-' . $image, $markup );
		$this->assertStringContainsString( 'alt="The oven at night"', $markup );
		$this->assertStringNotContainsString( 'sample.jpg', $markup );
	}

	/**
	 * Carry moves the link of a text with it and never leaves a text on a real sample target of the pattern: linked as a
	 * whole, in part and without a link, in order per block type and entry by entry.
	 */
	public function test_replace_pattern_carries_the_link_of_a_text(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$group = static fn( string $inner ): string => '<!-- wp:group --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		$title = static fn( string $html ): string => '<!-- wp:heading --><h2 class="wp-block-heading">' . $html . '</h2><!-- /wp:heading -->';
		$renew = function ( string $sample, string $old ): string {
			$pattern = self::factory()->post->create(
				array(
					'post_type'    => 'wp_block',
					'post_status'  => 'publish',
					'post_content' => $sample,
					'meta_input'   => array(
						'_leitvia_lab_status'  => 'approved',
						'_leitvia_lab_version' => '1.0.0',
					),
				)
			);
			$page    = $this->page( $old );
			$this->assert_ok(
				self::call(
					'leitvia/replace-pattern',
					$page,
					array(
						'post'    => $page,
						'block'   => 'p:0',
						'pattern' => 'block:' . $pattern,
					)
				)
			);
			return (string) get_post_field( 'post_content', $page );
		};

		$sample = $group( self::paragraph( '<a href="/services/">Lead times of every service</a>' ) );
		$whole  = $renew( $sample, $group( self::paragraph( '<a href="https://example.org/offers/">All our offers</a>' ) ) );
		$this->assertStringContainsString( '<p><a href="https://example.org/offers/">All our offers</a></p>', $whole );
		$part = $renew( $sample, $group( self::paragraph( 'See <a href="https://example.org/offers/">our offers</a> first.' ) ) );
		$this->assertStringContainsString( '<p>See <a href="https://example.org/offers/">our offers</a> first.</p>', $part );
		$none = $renew( $sample, $group( self::paragraph( 'We plan every job.' ) ) );
		$this->assertStringContainsString( '<p>We plan every job.</p>', $none );
		$dead = $renew( $sample, $group( self::paragraph( '<a href="#">Our old overview</a>' ) ) );
		$this->assertStringContainsString( '<p>Our old overview</p>', $dead );

		$entries = $renew(
			$group( $group( $title( '<a href="/roofs/">Sample roofs</a>' ) ) . $group( $title( '<a href="/doors/">Sample doors</a>' ) ) ),
			$group( $group( $title( 'Kitchens' ) ) . $group( $title( '<a href="https://example.org/stairs/">Stairs</a>' ) ) )
		);
		$this->assertStringContainsString( '>Kitchens</h2>', $entries );
		$this->assertStringContainsString( '><a href="https://example.org/stairs/">Stairs</a></h2>', $entries );
		$this->assertStringNotContainsString( '/roofs/', $entries );
	}

	/**
	 * An older pattern with a successor in the contract (teaser-services, content-steps) switches with block and
	 * without pattern: the new section gets as many entries as the old one, head and entries take headings, texts,
	 * links with their address and the number of the step by role; sample texts of the successor without a
	 * counterpart go (section mark, closing line), numbers such as 01 have none. With pattern the same happens for an
	 * old section whose steps carry their title as eyebrow: it becomes the h3, an eyebrow that only counts stays and
	 * the h3 of that step goes. Audit-site names the successor in a notice.
	 */
	public function test_replace_pattern_moves_entries_to_the_successor(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$edits = array(
			array(
				'block' => 'p:0.0.0',
				'text'  => 'Our services',
			),
			array(
				'block' => 'p:0.0.1',
				'text'  => 'Four things we do.',
			),
		);
		foreach ( array( 'A', 'B', 'C', 'D' ) as $i => $letter ) {
			$entry   = 'p:0.1.' . intdiv( $i, 2 ) . '.' . ( $i % 2 );
			$edits[] = array(
				'block' => $entry . '.1',
				'text'  => 'Service ' . $letter,
			);
			$edits[] = array(
				'block' => $entry . '.2',
				'text'  => 'About service ' . $letter . '.',
			);
			$edits[] = array(
				'block'     => $entry . '.3',
				'text'      => 'More about ' . $letter,
				'link_text' => 'More about ' . $letter,
				'url'       => '/service-' . strtolower( $letter ) . '/',
			);
		}
		$services = Build::edit( Build::pattern( 'leitvia/teaser-services' )['content'], $edits, array() );
		$this->assertIsString( $services );
		$page = $this->page( self::paragraph( 'Intro text' ) . "\n\n" . Build::name_sections( $services, 'leitvia/teaser-services' ) );

		$audit = \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 50 );
		$this->assertContains( 'leitvia/successor-pattern', array_column( array_merge( ...array_column( $audit['items'], 'findings' ) ), 'check' ) );
		$this->assert_rejected( 'leitvia_no_replacement', self::call( 'leitvia/replace-pattern', $page, array( 'post' => $page ) ), 'all sections: only deprecated ones' );
		$this->assert_ok(
			self::call(
				'leitvia/replace-pattern',
				$page,
				array(
					'post'  => $page,
					'block' => 'p:1',
				)
			)
		);
		$blocks = array_values( array_filter( parse_blocks( get_post_field( 'post_content', $page ) ), static fn( array $block ): bool => null !== $block['blockName'] ) );
		$this->assertSame( 'leitvia-studio/teaser-icon-areas', $blocks[1]['attrs']['metadata']['patternName'] );
		$markup = serialize_block( $blocks[1] );
		$this->assertStringContainsString( 'Our services</h2>', $markup );
		$this->assertStringContainsString( 'Four things we do.</p>', $markup );
		foreach ( array( 'A', 'B', 'C', 'D' ) as $letter ) {
			$this->assertStringContainsString( 'Service ' . $letter . '</h3>', $markup );
			$this->assertStringContainsString( 'About service ' . $letter . '.</p>', $markup );
			$this->assertStringContainsString( '<a href="/service-' . strtolower( $letter ) . '/">More about ' . $letter . '</a>', $markup );
		}
		$this->assertSame( 4, substr_count( $markup, '<!-- wp:leitvia/icon {"icon"' ), 'an icon per entry, no section mark' );
		$this->assertStringNotContainsString( 'is-style-eyebrow', $markup, 'the sample eyebrow of the section mark went' );
		$this->assertStringNotContainsString( '>01<', $markup );

		// Four numbered steps into the three of content-process-icons: a fourth one, counted labels, no closing line.
		$edits = array(
			array(
				'block' => 'p:0.0',
				'text'  => 'How we work',
			),
		);
		foreach ( array( 1, 2, 3, 4 ) as $i => $n ) {
			$entry   = 'p:0.1.' . intdiv( $i, 2 ) . '.' . ( $i % 2 );
			$edits[] = array(
				'block' => $entry . '.1',
				'text'  => 'Stage ' . $n,
			);
			$edits[] = array(
				'block' => $entry . '.2',
				'text'  => 'What stage ' . $n . ' does.',
			);
		}
		$steps = Build::edit( Build::pattern( 'leitvia/content-steps' )['content'], $edits, array() );
		$this->assertIsString( $steps );
		$page   = $this->page( Build::name_sections( $steps, 'leitvia/content-steps' ) );
		$result = $this->assert_ok(
			self::call(
				'leitvia/replace-pattern',
				$page,
				array(
					'post'  => $page,
					'block' => 'p:0',
				)
			)
		);
		$this->assertSame( 'live', $result['mode'], 'the copied step takes a spare icon, no repeated icon holds the write' );
		$markup = get_post_field( 'post_content', $page );
		$this->assertStringContainsString( '"patternName":"leitvia-studio/content-process-icons"', $markup );
		$this->assertStringContainsString( '"icon":"circle-check"', $markup );
		$this->assertStringContainsString( 'How we work</h2>', $markup );
		foreach ( array( 1, 2, 3, 4 ) as $n ) {
			$this->assertStringContainsString( '>Step ' . $n . '</p>', $markup );
			$this->assertStringContainsString( 'Stage ' . $n . '</h3>', $markup );
			$this->assertStringContainsString( 'What stage ' . $n . ' does.</p>', $markup );
		}
		$this->assertSame( 4, substr_count( $markup, 'is-style-field-filled' ) );
		$this->assertStringNotContainsString( 'Ask for free advice', $markup, 'the closing line with a sample link went' );

		// Steps that carry their title as eyebrow, with pattern given.
		$entry = static fn( string $eyebrow, string $text ): string => '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph {"className":"is-style-eyebrow"} --><p class="is-style-eyebrow">' . $eyebrow . '</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$old   = '<!-- wp:group {"align":"full","layout":{"type":"constrained"}} --><div class="wp-block-group alignfull"><!-- wp:heading --><h2 class="wp-block-heading">Our way</h2><!-- /wp:heading --><!-- wp:group {"layout":{"type":"grid"}} --><div class="wp-block-group">' . $entry( 'Call us', 'We listen.' ) . $entry( 'Plan', 'We plan.' ) . $entry( 'Schritt 3', 'We build.' ) . '</div><!-- /wp:group --></div><!-- /wp:group -->';
		$page  = $this->page( $old );
		$this->assert_ok(
			self::call(
				'leitvia/replace-pattern',
				$page,
				array(
					'post'    => $page,
					'block'   => 'p:0',
					'pattern' => 'leitvia-studio/content-process-icons',
				)
			)
		);
		$markup = get_post_field( 'post_content', $page );
		$this->assertStringContainsString( 'Call us</h3>', $markup );
		$this->assertStringContainsString( 'Plan</h3>', $markup );
		$this->assertStringContainsString( '>Step 1</p>', $markup );
		$this->assertStringContainsString( '>Schritt 3</p>', $markup, 'a label that only counts stays the eyebrow' );
		$this->assertSame( 2, substr_count( $markup, '</h3>' ), 'the step without a title has no h3' );
		$this->assertStringContainsString( 'We build.</p>', $markup );
	}

	/**
	 * A write whose save drops block attributes (here a filter in place of core's KSES reading broken JSON) fails with
	 * leitvia_attributes_lost, names block, position and keys, and leaves the page as it was; inner blocks count, added
	 * attributes such as the block IDs do not.
	 */
	public function test_lost_attributes_fail_the_write(): void {
		$this->assertSame( array(), \LeitviaStudio\Gateway\Pipeline::lost_attributes( '<!-- wp:paragraph {"align":"center"} --><p>A</p><!-- /wp:paragraph -->', '<!-- wp:paragraph {"align":"center","metadata":{"leitviaId":"par00001"}} --><p>A</p><!-- /wp:paragraph -->' ) );
		$this->assertSame(
			array(
				array(
					'block'      => 'core/paragraph',
					'index'      => 1,
					'attributes' => array( 'style.color' ),
				),
			),
			\LeitviaStudio\Gateway\Pipeline::lost_attributes(
				'<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph {"style":{"color":{"text":"#000"},"typography":{"fontSize":"1rem"}}} --><p>A</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
				'<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph {"style":{"typography":{"fontSize":"1rem"}}} --><p>A</p><!-- /wp:paragraph --></div><!-- /wp:group -->'
			)
		);

		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$page   = $this->page( self::paragraph( 'Before' ) );
		$before = get_post_field( 'post_content', $page );
		// Only the new text loses its attribute; restoring the stored one works.
		$drop = static function ( $content ) {
			if ( ! str_contains( (string) $content, 'After' ) ) {
				return $content;
			}
			$blocks = parse_blocks( wp_unslash( (string) $content ) );
			unset( $blocks[0]['attrs']['align'] );
			return wp_slash( serialize_blocks( $blocks ) );
		};
		add_filter( 'content_save_pre', $drop, 99 );
		$data = $this->assert_rejected(
			'leitvia_attributes_lost',
			self::call(
				'leitvia/update-content',
				$page,
				array(
					'post'    => $page,
					'content' => '<!-- wp:paragraph {"align":"center"} --><p class="has-text-align-center">After</p><!-- /wp:paragraph -->',
				)
			)
		);
		remove_filter( 'content_save_pre', $drop, 99 );
		$this->assertSame( 'attributes', $data['reason'] );
		$this->assertSame( array( 'align' ), $data['lost'][0]['attributes'] );
		$this->assertSame( $before, get_post_field( 'post_content', $page ) );
	}
	/**
	 * The field parent moves a page below another page: a URL change, so at most a suggestion until slugs are unlocked, then
	 * live and undone by a rollback. Itself, a subpage, another type and a post type without hierarchy are refused.
	 */
	public function test_update_content_parent(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$top    = $this->page( self::paragraph( 'Top' ) );
		$child  = $this->page( self::paragraph( 'Child' ) );
		$queued = $this->assert_ok(
			self::call(
				'leitvia/update-content',
				$child,
				array(
					'post'   => $child,
					'parent' => $top,
				)
			)
		);
		$this->assertSame( 'package', $queued['mode'] );
		$this->assertContains( 'slugs', $queued['kinds'] );
		$this->assertSame( 0, wp_get_post_parent_id( $child ) );

		update_option(
			Gateway::OPTION,
			array(
				'profile'   => 'full',
				'overrides' => array(
					'areas' => array(),
					'kinds' => Gateway::KINDS,
				),
			) + Gateway::DEFAULTS
		);
		$result = $this->assert_ok(
			self::call(
				'leitvia/update-content',
				$child,
				array(
					'post'   => $child,
					'parent' => $top,
				)
			)
		);
		$this->assertSame( $top, wp_get_post_parent_id( $child ) );
		foreach ( array( $top, $child ) as $below ) {
			$data = $this->assert_rejected(
				'leitvia_invalid_input',
				self::call(
					'leitvia/update-content',
					$top,
					array(
						'post'   => $top,
						'parent' => $below,
					)
				)
			);
			$this->assertSame( 'parent', $data['reason'] );
		}
		$post = self::factory()->post->create();
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-content',
				$top,
				array(
					'post'   => $top,
					'parent' => $post,
				)
			)
		);
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-content',
				$post,
				array(
					'post'   => $post,
					'parent' => 0,
				)
			)
		);
		$this->roll_back( $result );
		$this->assertSame( 0, wp_get_post_parent_id( $child ) );
	}

	/**
	 * With pattern any top-level section gets another pattern: texts of the old section move over, edits apply after
	 * them, carry false keeps the texts of the pattern. Edits without pattern, a pattern without block and an unknown
	 * pattern are refused.
	 */
	public function test_replace_section_with_another_pattern(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$banner = Build::pattern( 'leitvia/cta-banner' );
		$banner = Build::edit(
			$banner['content'],
			array(
				array(
					'block' => 'p:0.0.0.1',
					'text'  => 'Our heading',
				),
			),
			array()
		);
		$this->assertIsString( $banner );
		$markup = self::paragraph( 'Intro text' ) . "\n\n" . Build::name_sections( $banner, 'leitvia/cta-banner' );
		$page   = $this->page( $markup );
		$swap   = static fn( array $input ): array => $input + array(
			'post'  => $page,
			'block' => 'p:1',
		);

		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/replace-pattern', $page, $swap( array( 'carry' => false ) ) ) );
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/replace-pattern',
				$page,
				array(
					'post'    => $page,
					'pattern' => 'leitvia/cta-split',
				)
			)
		);
		$this->assert_rejected( 'leitvia_unknown_pattern', self::call( 'leitvia/replace-pattern', $page, $swap( array( 'pattern' => 'leitvia/does-not-exist' ) ) ) );

		$result = $this->assert_ok(
			self::call(
				'leitvia/replace-pattern',
				$page,
				$swap(
					array(
						'pattern' => 'leitvia/cta-split',
						'edits'   => array(
							array(
								'block'  => 'p:0',
								'anchor' => 'contact',
							),
							// The pattern links its button to "#", which the link check refuses.
							array(
								'block' => 'p:0.0.1.0.3.0',
								'url'   => '/contact/',
							),
						),
					)
				)
			)
		);
		$this->assertSame( 'live', $result['mode'] );
		$blocks = array_values( array_filter( parse_blocks( get_post_field( 'post_content', $page ) ), static fn( array $block ): bool => null !== $block['blockName'] ) );
		$this->assertCount( 2, $blocks );
		$this->assertSame( 'Intro text', trim( wp_strip_all_tags( $blocks[0]['innerHTML'] ) ) );
		$this->assertSame( 'leitvia/cta-split', $blocks[1]['attrs']['metadata']['patternName'] );
		$this->assertStringContainsString( 'Our heading</h2>', serialize_block( $blocks[1] ) );
		$this->assertStringContainsString( 'id="contact"', serialize_block( $blocks[1] ) );
		$this->roll_back( $result );

		$plain = $this->page( $markup );
		$this->assert_ok(
			self::call(
				'leitvia/replace-pattern',
				$plain,
				array(
					'post'    => $plain,
					'block'   => 'p:1',
					'pattern' => 'leitvia/cta-split',
					'carry'   => false,
					'edits'   => array(
						array(
							'block' => 'p:0.0.1.0.3.0',
							'url'   => '/contact/',
						),
					),
				)
			)
		);
		$this->assertStringNotContainsString( 'Our heading', get_post_field( 'post_content', $plain ) );
		$this->assertStringContainsString( '"patternName":"leitvia/cta-split"', get_post_field( 'post_content', $plain ) );
	}

	/**
	 * Carry pairs an eyebrow only with an eyebrow: the lead of a section without one goes to the lead of a pattern that
	 * opens with an eyebrow, not into its eyebrow.
	 */
	public function test_replace_pattern_carries_eyebrow_by_role(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$page = $this->page( '<!-- wp:group --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">Our offer</h2><!-- /wp:heading -->' . self::paragraph( 'Our lead' ) . '</div><!-- /wp:group -->' );
		$this->assert_ok(
			self::call(
				'leitvia/replace-pattern',
				$page,
				array(
					'post'    => $page,
					'block'   => 'p:0',
					'pattern' => 'leitvia/cta-banner',
					'edits'   => array(
						array(
							'block' => 'p:0.0.1.1.0',
							'url'   => '/contact/',
						),
					),
				)
			)
		);
		$eyebrow = array();
		$lead    = array();
		foreach ( new \RecursiveIteratorIterator( new \RecursiveArrayIterator( parse_blocks( get_post_field( 'post_content', $page ) ) ), \RecursiveIteratorIterator::SELF_FIRST ) as $block ) {
			if ( is_array( $block ) && 'core/paragraph' === ( $block['blockName'] ?? '' ) ) {
				$text = trim( wp_strip_all_tags( $block['innerHTML'] ) );
				if ( str_contains( (string) ( $block['attrs']['className'] ?? '' ), 'is-style-eyebrow' ) ) {
					$eyebrow[] = $text;
				} else {
					$lead[] = $text;
				}
			}
		}
		$this->assertContains( 'Our lead', $lead );
		$this->assertNotContains( 'Our lead', $eyebrow );
		$this->assertStringContainsString( 'Our offer</h2>', get_post_field( 'post_content', $page ) );
	}

	/**
	 * An FAQ of the block leitvia/faq into the pattern leitvia/content-faq with carry: six questions move over as pairs
	 * with their answers (two paragraphs, a list), none slips to the question before (the intro paragraph of the pattern
	 * has no counterpart) and none drops for the five of the pattern; the first stays open, answers get its text style.
	 */
	public function test_replace_pattern_carries_faq_pairs(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$details = '';
		foreach ( range( 1, 6 ) as $n ) {
			$answer   = 3 === $n
				? '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Answer 3</li><!-- /wp:list-item --></ul><!-- /wp:list -->'
				: self::paragraph( 'Answer ' . $n ) . ( 2 === $n ? self::paragraph( 'Answer 2 more' ) : '' );
			$details .= '<!-- wp:details --><details class="wp-block-details"><summary>Question ' . $n . '?</summary>' . $answer . '</details><!-- /wp:details -->';
		}
		$page   = $this->page( '<!-- wp:group --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">Our questions</h2><!-- /wp:heading --><!-- wp:leitvia/faq --><div class="wp-block-leitvia-faq">' . $details . '</div><!-- /wp:leitvia/faq --></div><!-- /wp:group -->' );
		$result = $this->assert_ok(
			self::call(
				'leitvia/replace-pattern',
				$page,
				array(
					'post'    => $page,
					'block'   => 'p:0',
					'pattern' => 'leitvia/content-faq',
				)
			)
		);
		$this->assertStringNotContainsString( 'did not move over', (string) ( $result['notice'] ?? '' ) );
		$found = array();
		foreach ( new \RecursiveIteratorIterator( new \RecursiveArrayIterator( parse_blocks( get_post_field( 'post_content', $page ) ) ), \RecursiveIteratorIterator::SELF_FIRST ) as $block ) {
			if ( is_array( $block ) && 'core/details' === ( $block['blockName'] ?? '' ) ) {
				$found[] = $block;
			}
		}
		$this->assertCount( 6, $found );
		foreach ( $found as $at => $block ) {
			$n = $at + 1;
			$this->assertStringContainsString( '<summary>Question ' . $n . '?</summary>', $block['innerContent'][0] );
			$this->assertStringContainsString( 'Answer ' . $n, serialize_blocks( $block['innerBlocks'] ), 'answer ' . $n . ' under question ' . $n );
			$this->assertStringNotContainsString( 'Answer ' . ( $n + 1 ), serialize_blocks( $block['innerBlocks'] ) );
		}
		$this->assertMatchesRegularExpression( '/<details\b[^>]*\sopen[\s>]/', $found[0]['innerContent'][0] );
		$this->assertDoesNotMatchRegularExpression( '/<details\b[^>]*\sopen[\s>]/', $found[1]['innerContent'][0] );
		$this->assertCount( 2, $found[1]['innerBlocks'] );
		$this->assertSame( 'core/list', $found[2]['innerBlocks'][0]['blockName'] );
		$this->assertStringContainsString( 'has-ink-muted-color', $found[0]['innerBlocks'][0]['innerHTML'] );
		$this->assertStringContainsString( 'Our questions</h2>', get_post_field( 'post_content', $page ) );
	}

	/**
	 * A height on an image of a saved template part (the logo of a mega menu panel) is written with mode live; the same
	 * edit again writes nothing, and its mode unchanged comes with a notice that the part holds the value already.
	 */
	public function test_template_part_image_height_then_unchanged(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$part = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_name'    => 'mega-menu-probe',
				'post_status'  => 'publish',
				'post_content' => wp_slash( \LeitviaStudio\Gateway\Block_Edit::pattern_content( 'leitvia-studio/mega-menu-image-entries' ) ),
			)
		);
		wp_set_object_terms( $part, get_stylesheet(), 'wp_theme' );
		wp_set_object_terms( $part, 'mega-menu', 'wp_template_part_area' );
		$find  = static function ( array $blocks, string $prefix ) use ( &$find ): string {
			foreach ( array_values( array_filter( $blocks, static fn( array $block ): bool => null !== $block['blockName'] ) ) as $at => $block ) {
				$path = 'core/image' === $block['blockName'] ? $prefix . $at : $find( (array) $block['innerBlocks'], $prefix . $at . '.' );
				if ( '' !== $path ) {
					return $path;
				}
			}
			return '';
		};
		$image = $find( parse_blocks( get_post_field( 'post_content', $part ) ), 'p:' );
		$this->assertNotSame( '', $image, 'part ' . wp_json_encode( $part ) . ': ' . get_post_field( 'post_content', $part ) );
		$edit = static fn() => wp_get_ability( 'leitvia/update-template-part' )->execute(
			array(
				'part'      => 'mega-menu-probe',
				'edits'     => array(
					array(
						'block'      => $image,
						'attributes' => array( 'height' => '1.5rem' ),
					),
				),
				'base_hash' => Hashes::document( $part ),
			)
		);
		$this->assertSame( 'live', $this->assert_ok( $edit() )['mode'] );
		$this->assertStringContainsString( '"height":"1.5rem"', get_post_field( 'post_content', $part ) );
		$again = $this->assert_ok( $edit() );
		$this->assertSame( 'unchanged', $again['mode'] );
		$this->assertStringContainsString( 'already holds these values', (string) ( $again['notice'] ?? '' ) );
	}

	/**
	 * Texts of the old section without a place in the new pattern are named in the notice, not dropped silently.
	 */
	public function test_replace_pattern_names_texts_without_place(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$texts  = implode( '', array_map( array( self::class, 'paragraph' ), array( 'Our lead', 'Second extra', 'Third extra', 'Fourth extra', 'Fifth extra' ) ) );
		$page   = $this->page( '<!-- wp:group --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">Our offer</h2><!-- /wp:heading -->' . $texts . '</div><!-- /wp:group -->' );
		$result = $this->assert_ok(
			self::call(
				'leitvia/replace-pattern',
				$page,
				array(
					'post'    => $page,
					'block'   => 'p:0',
					'pattern' => 'leitvia/cta-banner',
					'edits'   => array(
						array(
							'block' => 'p:0.0.1.1.0',
							'url'   => '/contact/',
						),
					),
				)
			)
		);
		$this->assertStringContainsString( '"Fifth extra"', (string) ( $result['notice'] ?? '' ), (string) wp_json_encode( $result ) );
		$this->assertStringNotContainsString( '"Our lead"', (string) ( $result['notice'] ?? '' ) );
	}

	/**
	 * A section back into its own pattern with carry: a group of the pattern the old section has no counterpart for
	 * (the key figure of the timeline) goes as a whole instead of a rejection, and stays with the texts of edits that
	 * name its blocks by the path IDs of the pattern outline (leitvia/get-pattern).
	 */
	public function test_replace_pattern_restores_a_group_with_edits(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$slug    = 'leitvia-studio/content-process-timeline';
		$outline = \LeitviaStudio\Gateway\Abilities\Read_Design::pattern( $slug, 'full' )['outline'];
		$this->assertSame( 'p:0.0.1.0', $outline[0]['children'][0]['children'][1]['children'][0]['id'], 'outline with the path IDs of the pattern' );
		$old = Build::edit(
			Build::pattern( $slug )['content'],
			array(
				array(
					'block' => 'p:0.0.0.1',
					'text'  => 'How the switch works',
				),
				array(
					'block'  => 'p:0.0.1',
					'remove' => true,
				),
			),
			array()
		);
		$this->assertIsString( $old );
		$this->assertStringNotContainsString( 'from review to switch-over', $old );
		$page  = $this->page( Build::name_sections( $old, $slug ) );
		$input = array(
			'post'    => $page,
			'block'   => 'p:0',
			'pattern' => $slug,
		);

		$result = $this->assert_ok( self::call( 'leitvia/replace-pattern', $page, $input ) );
		$markup = get_post_field( 'post_content', $page );
		$this->assertStringContainsString( 'How the switch works</h2>', $markup );
		$this->assertStringNotContainsString( 'from review to switch-over', $markup, 'the key figure without counterpart goes as a whole' );
		$this->assertStringNotContainsString( '"name":"Key figure"', $markup );
		$this->roll_back( $result );

		$this->assert_ok(
			self::call(
				'leitvia/replace-pattern',
				$page,
				$input + array(
					'edits' => array(
						array(
							'block' => 'p:0.0.1.0',
							'text'  => '19 €',
						),
						array(
							'block' => 'p:0.0.1.1',
							'text'  => 'per mailbox for the move',
						),
					),
				)
			)
		);
		$markup = get_post_field( 'post_content', $page );
		$this->assertStringContainsString( 'How the switch works</h2>', $markup, 'carry still moves the heading' );
		$this->assertStringContainsString( '>19 €</p>', $markup );
		$this->assertStringContainsString( '>per mailbox for the move</p>', $markup );
	}

	/**
	 * Insert-section puts a new section before, after, at the start or (without a place) at the end of the top-level
	 * sections and moves one of them; remove-section takes one out, but never the last. The rest of the content stays.
	 * Sections with move, two places and unknown IDs are refused.
	 */
	public function test_insert_move_and_remove_section(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$page  = $this->page( self::paragraph( 'First' ) . "\n\n" . self::paragraph( 'Last' ) );
		$quote = array(
			array(
				'pattern' => 'leitvia/content-quote',
				'edits'   => array(
					array(
						'block' => 'p:0.0',
						'text'  => 'Jane Roe, Walking Club',
					),
				),
			),
		);
		$order = static fn(): array => array_map(
			static fn( array $block ): string => (string) ( $block['attrs']['metadata']['patternName'] ?? trim( wp_strip_all_tags( $block['innerHTML'] ) ) ),
			array_values( array_filter( parse_blocks( get_post_field( 'post_content', $page ) ), static fn( array $block ): bool => null !== $block['blockName'] ) )
		);
		$call  = static fn( string $name, array $input ) => self::call( $name, $page, $input + array( 'post' => $page ) );

		$this->assert_rejected( 'leitvia_invalid_input', $call( 'leitvia/insert-section', array( 'position' => 'end' ) ) );
		$this->assert_rejected(
			'leitvia_invalid_input',
			$call(
				'leitvia/insert-section',
				array(
					'sections' => $quote,
					'move'     => 'p:0',
				)
			)
		);
		$this->assert_rejected(
			'leitvia_invalid_input',
			$call(
				'leitvia/insert-section',
				array(
					'sections' => $quote,
					'after'    => 'p:0',
					'position' => 'end',
				)
			)
		);
		$this->assert_rejected(
			'leitvia_not_found',
			$call(
				'leitvia/insert-section',
				array(
					'sections' => $quote,
					'after'    => 'p:7',
				)
			)
		);
		$this->assert_rejected( 'leitvia_unknown_pattern', $call( 'leitvia/insert-section', array( 'sections' => array( array( 'pattern' => 'leitvia/does-not-exist' ) ) ) ) );

		$result = $this->assert_ok(
			$call(
				'leitvia/insert-section',
				array(
					'sections' => $quote,
					'after'    => 'p:0',
				)
			)
		);
		$this->assertSame( 'live', $result['mode'] );
		$this->assertSame( array( 'First', 'leitvia/content-quote', 'Last' ), $order() );
		$this->assertStringContainsString( 'Jane Roe, Walking Club', get_post_field( 'post_content', $page ) );

		$this->assert_ok(
			$call(
				'leitvia/insert-section',
				array(
					'move'   => 'p:2',
					'before' => 'p:1',
				)
			)
		);
		$this->assertSame( array( 'First', 'Last', 'leitvia/content-quote' ), $order() );
		$this->assert_ok(
			$call(
				'leitvia/insert-section',
				array(
					'move'     => 'p:2',
					'position' => 'start',
				)
			)
		);
		$this->assertSame( array( 'leitvia/content-quote', 'First', 'Last' ), $order() );

		$this->assert_rejected( 'leitvia_not_found', $call( 'leitvia/remove-section', array( 'block' => 'p:7' ) ) );
		$removed = $this->assert_ok( $call( 'leitvia/remove-section', array( 'block' => 'p:0' ) ) );
		$this->assertSame( array( 'First', 'Last' ), $order() );
		$this->roll_back( $removed );
		$this->assertSame( array( 'leitvia/content-quote', 'First', 'Last' ), $order() );

		$single = $this->page( self::paragraph( 'Only' ) );
		$this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/remove-section',
				$single,
				array(
					'post'  => $single,
					'block' => 'p:0',
				)
			)
		);
		$this->assert_ok(
			self::call(
				'leitvia/insert-section',
				$single,
				array(
					'post'     => $single,
					'sections' => $quote,
				)
			)
		);
		$blocks = array_values( array_filter( parse_blocks( get_post_field( 'post_content', $single ) ), static fn( array $block ): bool => null !== $block['blockName'] ) );
		$this->assertSame( 'leitvia/content-quote', $blocks[1]['attrs']['metadata']['patternName'] );
	}

	/**
	 * The faq of insert-section turns questions as heading, bold start or paragraph with a question mark and the blocks after
	 * them into one content-faq section at their place; answers keep code, italics and links, the id of a heading moves
	 * to its question, the sample texts of the pattern are gone. A range that starts with an answer is refused.
	 */
	public function test_insert_section_faq_from_blocks(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$page = $this->page(
			implode(
				"\n\n",
				array(
					self::paragraph( 'Intro' ),
					'<!-- wp:heading {"level":3} --><h3 class="wp-block-heading" id="how-long">How long does it take?</h3><!-- /wp:heading -->',
					self::paragraph( 'About <code>two</code> weeks, see <a href="/plan/">the plan</a>.' ),
					self::paragraph( '<strong>Can I pay later?</strong> Yes, <em>within 14 days</em>.' ),
					self::paragraph( 'What about support?' ),
					'<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Mail</li><!-- /wp:list-item --></ul><!-- /wp:list -->',
					self::paragraph( 'Outro' ),
				)
			)
		);
		$faq  = static fn( string $from ): array => array(
			'post' => $page,
			'faq'  => array(
				'from'    => $from,
				'to'      => 'p:5',
				'heading' => 'Questions',
			),
		);
		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/insert-section', $page, $faq( 'p:2' ) ) );
		$this->assert_ok( self::call( 'leitvia/insert-section', $page, $faq( 'p:1' ) ) );
		$content = (string) get_post_field( 'post_content', $page );
		$blocks  = array_values( array_filter( parse_blocks( $content ), static fn( array $block ): bool => null !== $block['blockName'] ) );
		$this->assertCount( 3, $blocks );
		$this->assertSame( 'leitvia/content-faq', $blocks[1]['attrs']['metadata']['patternName'] );
		$this->assertSame( 3, substr_count( $content, '<!-- wp:details' ) );
		$this->assertStringContainsString( '<summary>How long does it take?</summary>', $content );
		$this->assertStringContainsString( '<summary>Can I pay later?</summary>', $content );
		$this->assertStringContainsString( '<summary>What about support?</summary>', $content );
		$this->assertStringContainsString( 'About <code>two</code> weeks, see <a href="/plan/">the plan</a>.', $content );
		$this->assertStringContainsString( '>Yes, <em>within 14 days</em>.</p>', $content );
		if ( block_has_support( WP_Block_Type_Registry::get_instance()->get_registered( 'core/details' ), 'anchor' ) ) {
			$this->assertStringContainsString( 'id="how-long"', $content );
		}
		$this->assertStringContainsString( '<h2 class="wp-block-heading has-heading-m-font-size">Questions</h2>', $content );
		$this->assertStringNotContainsString( 'How long does a typical project take', $content );
		$this->assertSame( 1, preg_match_all( '#<details\b[^>]*\sopen(?:=""|\s|>)#', $content ), 'the first question is open' );
		$this->assertStringContainsString( 'has-ink-muted-color', (string) $blocks[1]['innerBlocks'][0]['innerBlocks'][1]['innerBlocks'][0]['innerBlocks'][0]['innerHTML'] );
	}

	/**
	 * Taking out an h3 before its h4 does not stop the change half way: the h4 was there before, so its skipped level
	 * is a warning that names the heading and its level. A heading new in the write is no skip from above.
	 */
	public function test_remove_section_above_subheadings(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$heading = static fn( int $level, string $text ): string => '<!-- wp:heading {"level":' . $level . '} --><h' . $level . ' class="wp-block-heading">' . $text . '</h' . $level . '><!-- /wp:heading -->';
		$page    = $this->page( $heading( 2, 'Questions' ) . "\n\n" . $heading( 3, 'Billing' ) . "\n\n" . $heading( 4, 'Invoices' ) . "\n\n" . self::paragraph( 'Answer' ) );
		$removed = $this->assert_ok(
			self::call(
				'leitvia/remove-section',
				$page,
				array(
					'post'  => $page,
					'block' => 'p:1',
				)
			)
		);
		$this->assertSame( array( 'warning' ), array_column( $removed['findings'], 'severity' ) );
		$this->assertStringContainsString( 'h4 "Invoices" follows h2', $removed['findings'][0]['message'] );
		$this->assertNotSame( '', $removed['findings'][0]['block'], 'the finding names the block' );
		$this->assertStringContainsString( 'from the last to the first', $removed['findings'][0]['fix'] );
		$this->assertSame(
			array(),
			\LeitviaStudio\Gateway\Content_Checks::skips_from_above( '', $heading( 2, 'A' ) . $heading( 4, 'New' ) ),
			'a heading that was not there before is no skip from above'
		);
	}

	/**
	 * A page with the template page gets a hero with its h1 and the template page-landing in one operation: alone each
	 * would leave the page with two h1 or none. A shortcode block goes unchanged into a new section with wrap, on the
	 * ground inverse and with an h2; wrap with a place or together with sections is refused.
	 */
	public function test_insert_section_with_template_and_wrap(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$shortcode = '<!-- wp:shortcode -->' . "\n" . '[my_booking id="1"]' . "\n" . '<!-- /wp:shortcode -->';
		$page      = $this->page( self::paragraph( 'Intro' ) . "\n\n" . $shortcode );
		$hero      = array(
			array(
				'pattern' => 'leitvia/hero-split-image',
				'edits'   => array(
					array(
						'block' => 'p:0.0.0.3.0',
						'url'   => '/work/',
					),
					array(
						'block' => 'p:0.0.0.3.1',
						'url'   => '/contact/',
					),
				),
			),
		);
		$call      = static fn( array $input ) => self::call( 'leitvia/insert-section', $page, $input + array( 'post' => $page ) );
		$roots     = static fn(): array => array_values( array_filter( parse_blocks( get_post_field( 'post_content', $page ) ), static fn( array $block ): bool => null !== $block['blockName'] ) );

		$this->assertWPError(
			$call(
				array(
					'sections' => $hero,
					'position' => 'start',
				)
			),
			'the template page prints the title as h1 already'
		);
		$this->assert_rejected(
			'leitvia_invalid_input',
			$call(
				array(
					'sections' => $hero,
					'template' => 'page-nothing',
				)
			)
		);
		$this->assert_ok(
			$call(
				array(
					'sections' => $hero,
					'position' => 'start',
					'template' => 'page-landing',
				)
			)
		);
		$this->assertSame( 'page-landing', get_page_template_slug( $page ) );
		$this->assertSame( 'leitvia/hero-split-image', $roots()[0]['attrs']['metadata']['patternName'] );
		$this->assertSame( 'core/shortcode', $roots()[2]['blockName'] );
		$before = serialize_block( $roots()[2] );

		$this->assert_rejected(
			'leitvia_invalid_input',
			$call(
				array(
					'wrap'     => array( 'block' => 'p:2' ),
					'position' => 'end',
				)
			)
		);
		$this->assert_rejected(
			'leitvia_invalid_input',
			$call(
				array(
					'wrap'     => array( 'block' => 'p:2' ),
					'sections' => $hero,
				)
			)
		);
		$this->assert_rejected( 'leitvia_not_found', $call( array( 'wrap' => array( 'block' => 'p:9' ) ) ) );
		$this->assert_ok(
			$call(
				array(
					'wrap' => array(
						'block'   => 'p:2',
						'ground'  => 'inverse',
						'heading' => 'Book a <call>',
					),
				)
			)
		);
		$section = $roots()[2];
		$this->assertCount( 3, $roots() );
		$this->assertSame( 'core/group', $section['blockName'] );
		$this->assertSame( 'full', $section['attrs']['align'] );
		$this->assertSame( 'is-style-inverse', $section['attrs']['className'] );
		$this->assertSame( 'var:preset|spacing|xl', $section['attrs']['style']['spacing']['padding']['top'] );
		$this->assertSame( 'core/heading', $section['innerBlocks'][0]['blockName'] );
		$this->assertSame( 'wide', $section['innerBlocks'][0]['attrs']['align'], 'the heading starts at the wide edge like those of the patterns' );
		$this->assertStringContainsString( '<h2 class="wp-block-heading alignwide has-heading-l-font-size">Book a &lt;call&gt;</h2>', $section['innerHTML'] . serialize_block( $section['innerBlocks'][0] ) );
		$this->assertSame( $before, serialize_block( $section['innerBlocks'][1] ), 'the shortcode block stays as it was' );
		$this->assertTrue( has_blocks( get_post_field( 'post_content', $page ) ) );

		$this->assert_ok( $call( array( 'wrap' => array( 'block' => 'p:1' ) ) ) );
		$this->assertSame( 'surface', $roots()[1]['attrs']['backgroundColor'] );
		$this->assertArrayNotHasKey( 'className', $roots()[1]['attrs'] );
	}

	/**
	 * Trash-content waits for a person even in the profile full; the agent cannot apply it. Applied by an
	 * administrator the page is in the trash of core, and a rollback brings it back with its address. Links to it
	 * are named. The front page, a page with subpages and a file are refused.
	 */
	public function test_trash_content(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$page  = $this->page( self::paragraph( 'About' ) );
		$slug  = (string) get_post_field( 'post_name', $page );
		$other = $this->page( self::paragraph( '<a href="' . esc_url( (string) get_permalink( $page ) ) . '">About us</a>' ) );

		$result = $this->assert_ok( self::call( 'leitvia/trash-content', $page, array( 'post' => $page ) ) );
		$this->assertSame( 'package', $result['mode'] );
		$this->assertSame( 'publish', get_post_status( $page ) );
		$this->assertStringContainsString( $other . ' (Page, Published)', (string) $result['notice'], 'type and status by their labels, which a language pack translates' );
		$this->assertSame( $other, $result['report']['links'][0]['post'] );
		$this->assertNotEmpty( Packages::apply( $result['package'] )['errors'], 'the agent cannot apply it' );
		$this->assertSame( 'publish', get_post_status( $page ) );

		wp_set_current_user( $admin );
		$this->assertSame( 'applied', Packages::apply( $result['package'] )['state'] );
		$this->assertSame( 'trash', get_post_status( $page ) );
		$this->assertSame( 'publish', get_post_meta( $page, '_wp_trash_meta_status', true ) );
		$rolled = Packages::rollback( $result['package'] );
		$this->assertIsArray( $rolled, is_wp_error( $rolled ) ? $rolled->get_error_code() . ' ' . $rolled->get_error_message() : '' );
		$this->assertSame( 'publish', get_post_status( $page ) );
		$this->assertSame( $slug, get_post_field( 'post_name', $page ) );
		wp_set_current_user( $this->agent );

		update_option( 'page_on_front', $other );
		$data = $this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/trash-content', $other, array( 'post' => $other ) ) );
		$this->assertSame( 'setting', $data['reason'] );
		delete_option( 'page_on_front' );
		$child = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $page,
			)
		);
		$data  = $this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/trash-content', $page, array( 'post' => $page ) ) );
		$this->assertSame( 'children', $data['reason'] );
		$this->assertSame( array( $child ), $data['target']['children'] );
		$image = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$this->assert_rejected( 'leitvia_not_found', self::call( 'leitvia/trash-content', $image, array( 'post' => $image ) ) );
	}

	/**
	 * Delete-media refuses a file that published content shows and names the place; one only a draft uses waits in a
	 * package with a notice, whose diff says that the file goes for good, and an administrator deletes it with its file.
	 * force deletes a file in use as well.
	 */
	public function test_delete_media(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$image = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$file  = (string) get_attached_file( $image );
		$page  = $this->page( '<!-- wp:image {"id":' . $image . '} --><figure class="wp-block-image"><img src="' . esc_url( (string) wp_get_attachment_url( $image ) ) . '" alt="Portrait" class="wp-image-' . $image . '"/></figure><!-- /wp:image -->' );

		$data = $this->assert_rejected( 'leitvia_media_in_use', self::call( 'leitvia/delete-media', $image, array( 'id' => $image ) ) );
		$this->assertSame( $page, $data['usage'][0]['post'] );
		$this->assertTrue( $data['usage'][0]['public'] );
		$this->assertSame( 'content', $data['usage'][0]['where'] );

		$forced = $this->assert_ok(
			self::call(
				'leitvia/delete-media',
				$image,
				array(
					'id'    => $image,
					'force' => true,
				)
			)
		);
		$this->assertSame( 'package', $forced['mode'] );

		wp_update_post(
			array(
				'ID'          => $page,
				'post_status' => 'draft',
			)
		);
		$result = $this->assert_ok( self::call( 'leitvia/delete-media', $image, array( 'id' => $image ) ) );
		$this->assertSame( 'package', $result['mode'] );
		$this->assertStringContainsString( (string) $page, (string) $result['notice'] );
		$this->assertFileExists( $file );
		// The diff names the deletion with file and size, not the status the state carries as its mark.
		$items = Packages::detail( $result['package'] )['items'];
		$diff  = end( $items )['diff'];
		$this->assertSame( array( 'file' ), array_column( $diff, 'id' ) );
		$this->assertSame( 'removed', $diff[0]['change'] );
		$this->assertSame( wp_basename( $file ) . ' (' . size_format( filesize( $file ) ) . ')', $diff[0]['before_text'] );
		$this->assertStringContainsString( 'for good', $diff[0]['after_text'] );
		$this->assertNotEmpty( Packages::apply( $result['package'] )['errors'], 'the agent cannot apply it' );

		wp_set_current_user( $admin );
		$this->assertSame( 'applied', Packages::apply( $result['package'] )['state'] );
		$this->assertNull( get_post( $image ) );
		$this->assertFileDoesNotExist( $file );
		wp_set_current_user( $this->agent );
		$this->assert_rejected( 'leitvia_not_found', self::call( 'leitvia/delete-media', $image, array( 'id' => $image ) ) );
	}

	/**
	 * The ability repair-links points an internal link to an address of another site and changes an external link named
	 * by its whole address; nothing is requested.
	 */
	public function test_repair_links_to_another_site(): void {
		$page    = $this->page( self::paragraph( '<a href="/shop/">Our shop</a> and <a href="https://old.example.net/forum">the forum</a>' ) );
		$result  = $this->assert_ok(
			self::call(
				'leitvia/repair-links',
				$page,
				array(
					'post'  => $page,
					'links' => array(
						array(
							'from' => '/shop/',
							'to'   => 'https://shop.example.com/',
						),
						array(
							'from' => 'https://old.example.net/forum',
							'to'   => 'https://forum.example.net/',
						),
					),
				)
			)
		);
		$content = get_post_field( 'post_content', $page );
		$this->assertStringContainsString( '<a href="https://shop.example.com/">Our shop</a>', $content );
		$this->assertStringContainsString( '<a href="https://forum.example.net/">the forum</a>', $content );
		$this->roll_back( $result );
	}

	/**
	 * Presets of an earlier theme: audit-site names them under token-drift and points to fix-presets, which removes
	 * the attributes with their classes and inline declarations; presets of the theme stay.
	 */
	public function test_fix_presets(): void {
		$old  = '<!-- wp:group {"backgroundColor":"surface-alt","fontSize":"theme-3","layout":{"type":"constrained"}} --><div class="wp-block-group has-surface-alt-background-color has-background has-theme-3-font-size">'
			. '<!-- wp:paragraph {"textColor":"nv-c-1"} --><p class="has-nv-c-1-color has-text-color">Opening hours</p><!-- /wp:paragraph -->'
			. '<!-- wp:heading {"style":{"color":{"text":"var:preset|color|old-accent"}}} --><h2 class="wp-block-heading has-text-color" style="color:var(--wp--preset--color--old-accent)">Visit us</h2><!-- /wp:heading -->'
			. '</div><!-- /wp:group -->';
		$post = $this->page( $old );

		$items = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
		$drift = wp_list_filter( $items[ $post ]['findings'], array( 'check' => 'leitvia/token-drift' ) );
		$this->assertNotEmpty( $drift );
		$this->assertStringContainsString( 'leitvia/fix-presets', implode( ' ', array_column( $drift, 'fix' ) ) );

		$result  = $this->assert_ok(
			wp_get_ability( 'leitvia/fix-presets' )->execute(
				array(
					'items' => array(
						array(
							'post'      => $post,
							'base_hash' => Hashes::document( $post ),
						),
					),
				)
			)
		);
		$content = get_post_field( 'post_content', $post );
		foreach ( array( 'nv-c-1', 'theme-3', 'old-accent', 'has-text-color' ) as $gone ) {
			$this->assertStringNotContainsString( $gone, $content );
		}
		$this->assertStringContainsString( 'has-surface-alt-background-color has-background', $content, 'presets of the theme stay' );
		$this->assertStringContainsString( '<h2 class="wp-block-heading">Visit us</h2>', $content );
		$this->assertStringContainsString( '<p>Opening hours</p>', $content );
		$this->assertStringContainsString( 'Post ' . $post . ': removed', (string) wp_json_encode( $result ) );
		$again = wp_get_ability( 'leitvia/fix-presets' )->execute(
			array(
				'items' => array(
					array(
						'post'      => $post,
						'base_hash' => Hashes::document( $post ),
					),
				),
			)
		);
		$this->assertStringContainsString( 'nothing_to_fix', (string) wp_json_encode( $again ) );
	}

	/**
	 * A missing size preset whose slug names a size (28px) goes to the nearest step of the theme, in the attribute, the
	 * class and the custom property; the custom property form var(--wp--preset--...) of older content counts too, a
	 * color without a size goes as before.
	 */
	public function test_fix_presets_maps_sizes_to_the_nearest_step(): void {
		switch_theme( 'leitvia' );
		$old   = '<!-- wp:heading {"fontSize":"28px"} --><h2 class="wp-block-heading has-28px-font-size">Big</h2><!-- /wp:heading -->'
			. '<!-- wp:paragraph {"style":{"typography":{"fontSize":"var(--wp--preset--font-size--16px)"},"color":{"text":"var(--wp--preset--color--old-accent)"}}} --><p class="has-text-color" style="color:var(--wp--preset--color--old-accent);font-size:var(--wp--preset--font-size--16px)">Small</p><!-- /wp:paragraph -->';
		$fixed = \LeitviaStudio\Gateway\Block_Edit::theme_presets( $old );
		$this->assertSame( array( 'font-size/28px', 'font-size/16px', 'color/old-accent' ), $fixed['presets'] );
		$steps = array_column( (array) wp_get_global_settings( array( 'typography', 'fontSizes', 'theme' ) ), 'slug' );
		$this->assertMatchesRegularExpression( '/"fontSize":"([a-z0-9-]+)"/', $fixed['content'] );
		preg_match( '/"fontSize":"([a-z0-9-]+)"/', $fixed['content'], $big );
		$this->assertContains( $big[1], $steps );
		$this->assertStringContainsString( 'has-' . $big[1] . '-font-size">Big', $fixed['content'] );
		preg_match( '/font-size:var\(--wp--preset--font-size--([a-z0-9-]+)\)/', $fixed['content'], $small );
		$this->assertContains( $small[1], $steps );
		$this->assertSame( 'var(--wp--preset--font-size--' . $small[1] . ')', parse_blocks( $fixed['content'] )[1]['attrs']['style']['typography']['fontSize'] );
		$this->assertStringNotContainsString( 'old-accent', $fixed['content'] );
		$this->assertStringNotContainsString( '28px', $fixed['content'] );
	}

	/**
	 * JSON-LD in the content beside the graph of Studio: a self-given rating is an error, other types a warning, each
	 * with the block and the source.
	 */
	public function test_audit_reports_structured_data_in_the_content(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin ); // In a network only a super admin may save a script.
		}
		wp_set_current_user( $admin );
		$post = $this->page(
			'<!-- wp:html --><script type="application/ld+json" class="old-rating">{"@context":"https://schema.org","@type":"LocalBusiness","name":"Shop","aggregateRating":{"@type":"AggregateRating","ratingValue":"5"}}</script><!-- /wp:html -->'
			. self::paragraph( 'Text' )
			. '<!-- wp:html --><script type="application/ld+json">{"@graph":[{"@type":"Event","name":"Open day"}]}</script><!-- /wp:html -->'
		);
		wp_set_current_user( $this->agent );
		$items    = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
		$findings = array_values( wp_list_filter( $items[ $post ]['findings'], array( 'check' => 'leitvia/foreign-schema' ) ) );
		$this->assertSame( array( 'error', 'warning' ), array_column( $findings, 'severity' ), (string) wp_json_encode( $findings ) );
		$this->assertStringContainsString( 'LocalBusiness, AggregateRating, from core/html .old-rating', $findings[0]['message'] );
		$this->assertStringContainsString( 'Event', $findings[1]['message'] );
		$this->assertNotSame( '', $findings[0]['block'] );
	}

	/**
	 * FAQ data in a Custom HTML block with a question the page no longer shows is leitvia/faq-schema, one that matches
	 * the visible text is not; three headings with a question mark outside an FAQ are leitvia/faq-headings, inside a
	 * group with the block style faq they are not.
	 */
	public function test_audit_compares_faq_data_with_the_page(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $admin ); // In a network only a super admin may save a script.
		}
		wp_set_current_user( $admin );
		$heading = static fn( string $text ): string => '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">' . $text . '</h3><!-- /wp:heading -->';
		$schema  = '<!-- wp:html --><script type="application/ld+json">{"@type":"FAQPage","mainEntity":[{"@type":"Question","name":"Does it cost &amp; more?"},{"@type":"Question","name":"Is it gone?"}]}</script><!-- /wp:html -->';
		$loose   = $heading( 'Does it cost &amp; more?' ) . self::paragraph( 'No.' ) . $heading( 'Why?' ) . self::paragraph( 'A.' ) . $heading( 'How?' ) . self::paragraph( 'B.' );
		$post    = $this->page( $schema . $loose );
		$marked  = $this->page( '<!-- wp:group {"className":"is-style-faq"} --><div class="wp-block-group is-style-faq">' . $loose . '</div><!-- /wp:group -->' );
		wp_set_current_user( $this->agent );
		$items = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
		$drift = array_values( wp_list_filter( $items[ $post ]['findings'], array( 'check' => 'leitvia/faq-schema' ) ) );
		$this->assertCount( 1, $drift, (string) wp_json_encode( $items[ $post ]['findings'] ) );
		$this->assertSame( 'error', $drift[0]['severity'] );
		$this->assertStringContainsString( ': Is it gone?.', $drift[0]['message'] );
		$this->assertStringNotContainsString( 'more?', $drift[0]['message'] );
		$this->assertCount( 1, wp_list_filter( $items[ $post ]['findings'], array( 'check' => 'leitvia/faq-headings' ) ) );
		$this->assertSame( array(), wp_list_filter( $items[ $marked ]['findings'] ?? array(), array( 'check' => 'leitvia/faq-headings' ) ) );
		// The rendered pages added their FAQ to the nodes of this request.
		\LeitviaStudio\Blocks\Schema_Nodes::reset();
	}

	/**
	 * The audit names each block that loads media of another host, an image as an error, a video behind the consent
	 * placeholder as a warning; localize-media points every place of the address to the file of the library, the alt
	 * texts stay, srcset of the other host goes, and it rolls back.
	 */
	public function test_foreign_media_audit_and_localize(): void {
		$image   = '<!-- wp:image --><figure class="wp-block-image"><img src="https://cdn.example.com/team.jpg" srcset="https://cdn.example.com/team.jpg 1200w, https://cdn.example.com/team-600.jpg 600w" sizes="100vw" alt="The team"/></figure><!-- /wp:image -->';
		$classic = '<!-- wp:freeform --><p>Before <img src="https://cdn.example.com/team.jpg" alt="Team"> after</p><!-- /wp:freeform -->';
		$video   = '<!-- wp:video --><figure class="wp-block-video"><video controls src="https://media.example.net/clip.mp4"></video></figure><!-- /wp:video -->';
		$own     = '<!-- wp:image --><figure class="wp-block-image"><img src="/wp-content/uploads/own.jpg" alt="Own"/></figure><!-- /wp:image -->';
		$post    = $this->page( $image . $classic . $video . $own );

		$items    = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
		$findings = array_values( wp_list_filter( $items[ $post ]['findings'], array( 'check' => 'leitvia/foreign-media' ) ) );
		// One per block, by its ID; the consent placeholder holds a video back while the setting is on, an image always loads.
		$this->assertSame( array( 'error', 'error', 'warning' ), array_column( $findings, 'severity' ), (string) wp_json_encode( $findings ) );
		$this->assertCount( 3, array_unique( array_column( $findings, 'block' ) ) );
		$this->assertStringContainsString( 'image from cdn.example.com', $findings[0]['message'] );
		$this->assertStringContainsString( 'leitvia/localize-media', $findings[0]['fix'] );
		$this->assertStringContainsString( 'video from media.example.net', $findings[2]['message'] );

		$media    = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$local    = (string) wp_get_attachment_url( $media );
		$localize = static fn( string $from ) => self::call(
			'leitvia/localize-media',
			$post,
			array(
				'post'  => $post,
				'from'  => $from,
				'media' => $media,
			)
		);
		$this->assert_rejected( 'leitvia_invalid_input', $localize( $local ) );
		$result   = $this->assert_ok( $localize( 'https://cdn.example.com/team.jpg' ) );
		$content  = get_post( $post )->post_content;
		$this->assertStringNotContainsString( 'cdn.example.com', $content );
		$this->assertSame( 2, substr_count( $content, 'src="' . $local . '"' ) );
		$this->assertStringContainsString( 'alt="The team"', $content );
		$this->assertStringContainsString( 'alt="Team"', $content );
		$this->assertStringNotContainsString( 'sizes=', $content );
		$this->assertStringContainsString( 'media.example.net', $content, 'other addresses stay' );
		$this->roll_back( $result );
		$this->assert_rejected( 'leitvia_invalid_input', $localize( 'https://cdn.example.com/other.jpg' ) );

		// An absolute address of this site, such as another size of the image, gives way to the path of the file.
		$sized    = home_url( '/wp-content/uploads/own-300x200.jpg' );
		$post     = $this->page( '<!-- wp:image {"id":' . $media . '} --><figure class="wp-block-image"><a href="' . $sized . '"><img src="' . $sized . '" alt="Own" class="wp-image-' . $media . '"/></a></figure><!-- /wp:image -->' );
		$localize = static fn( string $from ) => self::call(
			'leitvia/localize-media',
			$post,
			array(
				'post'  => $post,
				'from'  => $from,
				'media' => $media,
			)
		);
		$this->assert_ok( $localize( $sized ) );
		$content  = get_post( $post )->post_content;
		$path     = (string) wp_parse_url( $local, PHP_URL_PATH );
		$this->assertStringNotContainsString( 'own-300x200', $content );
		$this->assertStringContainsString( 'src="' . $path . '"', $content );
		$this->assertStringContainsString( 'href="' . $path . '"', $content );
		$this->assert_rejected( 'leitvia_invalid_input', $localize( $path ) );
	}

	/**
	 * The ability set-alt-text takes at most 25 items per call, so a call answers within the time of one request.
	 */
	public function test_set_alt_text_batch_is_capped(): void {
		$this->assertSame( 25, \LeitviaStudio\Gateway\Abilities\Maintain::MAX_ALT_TEXTS );
		$this->assertSame( 25, wp_get_ability( 'leitvia/set-alt-text' )->get_input_schema()['properties']['items']['maxItems'] );
		$item = array(
			'image'     => 1,
			'alt'       => 'A photo',
			'base_hash' => '',
		);
		$this->assertWPError( wp_get_ability( 'leitvia/set-alt-text' )->execute( array( 'items' => array_fill( 0, 26, $item ) ) ) );
	}

	/**
	 * Lost characters after a move without utf8mb4: question marks in a row are a warning, the replacement character an
	 * error; places from title, text and alt texts, a single question mark counts not.
	 */
	public function test_lost_characters(): void {
		$text = '<!-- wp:paragraph --><p>Gr??e aus Haar, why?</p><!-- /wp:paragraph --><!-- wp:image --><figure class="wp-block-image"><img src="/a.png" alt="Fu???ball"/></figure><!-- /wp:image -->';
		$this->assertSame( array( 'Fu???ball' ), \LeitviaStudio\Gateway\Abilities\Read_Audit::lost_characters( 'Title', $text ) );
		$this->assertSame( array( "M\u{FFFD}nchen", 'Fu???ball' ), \LeitviaStudio\Gateway\Abilities\Read_Audit::lost_characters( "M\u{FFFD}nchen", $text ) );
		$this->assertSame( array(), \LeitviaStudio\Gateway\Abilities\Read_Audit::lost_characters( 'Why?', '<!-- wp:paragraph --><p>Really?! Yes.</p><!-- /wp:paragraph -->' ) );

		$post     = $this->page( '<!-- wp:paragraph --><p>Gr???e aus Haar</p><!-- /wp:paragraph -->' );
		$items    = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
		$findings = array_values( wp_list_filter( $items[ $post ]['findings'], array( 'check' => 'leitvia/lost-characters' ) ) );
		$this->assertCount( 1, $findings );
		$this->assertSame( 'warning', $findings[0]['severity'] );
		$this->assertStringContainsString( 'Gr???e', $findings[0]['message'] );
		$this->assertStringContainsString( 'replace_text', $findings[0]['fix'] );
	}

	/**
	 * A dynamic block of a site plugin keeps the address of its player in an attribute and prints the player and a
	 * JSON-LD script only on render: audit-site checks the rendered markup and names the block for both.
	 */
	public function test_foreign_media_and_schema_of_rendered_blocks(): void {
		register_block_type(
			'test/podcast',
			array(
				'attributes'      => array( 'url' => array( 'type' => 'string' ) ),
				'render_callback' => static fn( array $attributes ): string => '<div><iframe src="' . esc_url( (string) $attributes['url'] ) . '" title="Player"></iframe><script type="application/ld+json">{"@context":"https://schema.org","@type":"PodcastEpisode","name":"One"}</script></div>',
			)
		);
		try {
			$post     = $this->page( '<!-- wp:test/podcast {"url":"https://player.podigee.example/episode/1"} /-->' );
			$items    = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
			$findings = $items[ $post ]['findings'];
			$media    = array_values( wp_list_filter( $findings, array( 'check' => 'leitvia/foreign-media' ) ) );
			$schema   = array_values( wp_list_filter( $findings, array( 'check' => 'leitvia/foreign-schema' ) ) );
			$this->assertCount( 1, $media, (string) wp_json_encode( $findings ) );
			$this->assertStringContainsString( 'iframe from player.podigee.example', $media[0]['message'] );
			$this->assertCount( 1, $schema );
			$this->assertStringContainsString( 'PodcastEpisode', $schema[0]['message'] );
			$this->assertSame( $media[0]['block'], $schema[0]['block'] );
			$this->assertSame( array(), \LeitviaStudio\Gateway\Abilities\Read_Audit::foreign_media( get_post( $post )->post_content ), 'the saved markup alone holds no player' );
		} finally {
			unregister_block_type( 'test/podcast' );
		}
	}

	/**
	 * Buttons with fixed colors from older content: audit-site reports them per post, an error where the text misses
	 * 4.5:1, a warning otherwise. fix-button-colors with a package key waits in one package; applied, the buttons take the
	 * colors of the theme and keep their other style, the rest of the content stays. A post without such a button is
	 * refused with nothing_to_fix.
	 */
	public function test_fix_button_colors(): void {
		$button = static fn( string $json, string $style ): string => '<!-- wp:paragraph --><p>Opening hours</p><!-- /wp:paragraph --><!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button ' . $json . ' --><div class="wp-block-button"><a class="wp-block-button__link has-text-color has-background wp-element-button" href="/visit/" style="' . $style . '">Visit</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
		$low    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $button( '{"style":{"color":{"text":"#ffffff","background":"#9be7d6"},"border":{"radius":"0px"}}}', 'border-radius:0px;color:#ffffff;background-color:#9be7d6' ),
			)
		);
		$dark   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $button( '{"style":{"color":{"background":"#000000","text":"#ffffff"}}}', 'color:#ffffff;background-color:#000000' ),
			)
		);
		$plain  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/visit/">Visit</a></div><!-- /wp:button --></div><!-- /wp:buttons -->',
			)
		);
		// A button without its link element shows no button shape and no colors; the audit leaves it, as the fix does.
		$bare = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button {"style":{"color":{"text":"#ffffff","background":"#9be7d6"}}} --><div class="wp-block-button"><strong>Visit</strong></div><!-- /wp:button --></div><!-- /wp:buttons -->',
			)
		);

		$items = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
		$found = static fn( int $post ): array => array_values( wp_list_filter( $items[ $post ]['findings'], array( 'check' => 'leitvia/button-color' ) ) );
		$this->assertSame( 'error', $found( $low )[0]['severity'] ?? '', (string) wp_json_encode( $found( $low ) ) );
		$this->assertStringContainsString( '1.4:1', $found( $low )[0]['message'] );
		$this->assertSame( 'warning', $found( $dark )[0]['severity'] ?? '' );
		$this->assertSame( array(), $found( $plain ) );
		$this->assertSame( array(), $found( $bare ) );

		$list   = static fn( array $posts ): array => array_map(
			static fn( int $post ): array => array(
				'post'      => $post,
				'base_hash' => Hashes::document( $post ),
			),
			$posts
		);
		$queued = $this->assert_ok(
			wp_get_ability( 'leitvia/fix-button-colors' )->execute(
				array(
					'items'   => $list( array( $low, $dark ) ),
					'package' => 'buttons',
				)
			)
		);
		$this->assertSame( 'package', $queued['mode'] );
		$this->assertCount( 2, Packages::operations( $queued['package'] ) );
		$this->assertStringContainsString( '#9be7d6', get_post_field( 'post_content', $low ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$report = Packages::apply( $queued['package'] );
		$this->assertCount( 2, $report['applied'], (string) wp_json_encode( $report ) );
		$fixed = get_post_field( 'post_content', $low );
		$this->assertSame( array( 'border' => array( 'radius' => '0px' ) ), parse_blocks( $fixed )[1]['innerBlocks'][0]['attrs']['style'] );
		$this->assertStringContainsString( '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/visit/" style="border-radius:0px">Visit</a>', $fixed );
		$this->assertStringContainsString( '<p>Opening hours</p>', $fixed );
		$this->assertStringNotContainsString( '#', get_post_field( 'post_content', $dark ) );

		wp_set_current_user( $this->agent );
		$this->assert_rejected( 'leitvia_invalid_input', wp_get_ability( 'leitvia/fix-button-colors' )->execute( array( 'items' => $list( array( $plain ) ) ) ) );
		$this->assert_rejected( 'leitvia_invalid_input', wp_get_ability( 'leitvia/fix-button-colors' )->execute( array( 'items' => $list( array( $bare ) ) ) ) );
	}

	/**
	 * Covers with a fixed overlay color from older content: audit-site reports them, fix-cover-colors gives each the
	 * ground of the palette nearest to its color on which its texts pass 4.5:1 (a dark blue becomes ink, a light grey
	 * surface-alt with is-light), image, dim and texts stay; a post without such a cover is refused with nothing_to_fix.
	 * update-block sets one ground as overlayColor and refuses a role that is no ground.
	 */
	public function test_fix_cover_colors(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$cover = static fn( string $color, string $inner ): string => '<!-- wp:cover {"url":"/wp-content/uploads/stage.jpg","dimRatio":80,"customOverlayColor":"' . $color . '","isUserOverlayColor":true,"layout":{"type":"constrained"}} --><div class="wp-block-cover"><img class="wp-block-cover__image-background" alt="" src="/wp-content/uploads/stage.jpg" data-object-fit="cover"/><span aria-hidden="true" class="wp-block-cover__background has-background-dim-80 has-background-dim" style="background-color:' . $color . '"></span><div class="wp-block-cover__inner-container">' . $inner . '</div></div><!-- /wp:cover -->';
		$text  = '<!-- wp:paragraph --><p>Opening <a href="/visit/">hours</a></p><!-- /wp:paragraph -->';
		$dark  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $cover( '#10203a', $text ),
			)
		);
		$light = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $cover( '#f1f1ee', $text ),
			)
		);
		$plain = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $text,
			)
		);
		$items = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
		$found = static fn( int $post ): array => array_values( wp_list_filter( $items[ $post ]['findings'] ?? array(), array( 'check' => 'leitvia/cover-color' ) ) );
		$this->assertCount( 1, $found( $dark ), (string) wp_json_encode( $items[ $dark ] ?? array() ) );
		$this->assertSame( array(), $found( $plain ) );
		$list = static fn( array $posts ): array => array_map(
			static fn( int $post ): array => array(
				'post'      => $post,
				'base_hash' => Hashes::document( $post ),
			),
			$posts
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assert_ok( wp_get_ability( 'leitvia/fix-cover-colors' )->execute( array( 'items' => $list( array( $dark, $light ) ) ) ) );
		$fixed = parse_blocks( get_post_field( 'post_content', $dark ) )[0];
		$this->assertSame( 'ink', $fixed['attrs']['overlayColor'] ?? '', (string) wp_json_encode( $fixed['attrs'] ) );
		$this->assertArrayNotHasKey( 'customOverlayColor', $fixed['attrs'] );
		$this->assertSame( 80, $fixed['attrs']['dimRatio'] );
		$this->assertStringContainsString( '<span aria-hidden="true" class="wp-block-cover__background has-background-dim-80 has-background-dim has-ink-background-color"></span>', $fixed['innerHTML'] );
		$this->assertStringContainsString( 'src="/wp-content/uploads/stage.jpg"', $fixed['innerHTML'] );
		$this->assertStringContainsString( 'Opening <a href="/visit/">hours</a>', get_post_field( 'post_content', $dark ) );
		$bright = parse_blocks( get_post_field( 'post_content', $light ) )[0];
		$this->assertContains( $bright['attrs']['overlayColor'] ?? '', array( 'surface', 'surface-alt' ) );
		$this->assertFalse( $bright['attrs']['isDark'] ?? true );
		$this->assertStringContainsString( 'class="wp-block-cover is-light"', $bright['innerHTML'] );
		$this->assert_rejected( 'leitvia_invalid_input', wp_get_ability( 'leitvia/fix-cover-colors' )->execute( array( 'items' => $list( array( $plain ) ) ) ) );

		// One cover by update-block: another ground, or a role that is none.
		$set = $this->assert_ok(
			wp_get_ability( 'leitvia/update-block' )->execute(
				array(
					'post'       => $dark,
					'block'      => 'p:0',
					'base_hash'  => Hashes::document( $dark ),
					'attributes' => array( 'overlayColor' => 'accent' ),
				)
			)
		);
		$this->assertSame( 'live', $set['mode'] );
		$this->assertStringContainsString( 'has-background-dim has-accent-background-color', get_post_field( 'post_content', $dark ) );
		$this->assertWPError(
			wp_get_ability( 'leitvia/update-block' )->execute(
				array(
					'post'       => $dark,
					'block'      => 'p:0',
					'base_hash'  => Hashes::document( $dark ),
					'attributes' => array( 'overlayColor' => 'ink-muted' ),
				)
			)
		);
	}

	/**
	 * A text style set by update-block on a paragraph with fixed case and spacing: the fixed typography goes from the
	 * comment and the inline style (it would win over the style), the size stays, and the notice names what went.
	 */
	public function test_text_style_replaces_fixed_typography(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		// The text styles of the theme, as it registers them on init.
		foreach ( array( 'label', 'eyebrow' ) as $style ) {
			if ( ! WP_Block_Styles_Registry::get_instance()->is_registered( 'core/paragraph', $style ) ) {
				register_block_style(
					'core/paragraph',
					array(
						'name'  => $style,
						'label' => ucfirst( $style ),
					)
				);
			}
		}
		$post = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:paragraph {"style":{"typography":{"textTransform":"uppercase","letterSpacing":"2px","fontSize":"14px"}}} --><p style="font-size:14px;letter-spacing:2px;text-transform:uppercase">Until 12 May</p><!-- /wp:paragraph -->',
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$result = $this->assert_ok(
			wp_get_ability( 'leitvia/update-block' )->execute(
				array(
					'post'       => $post,
					'block'      => 'p:0',
					'base_hash'  => Hashes::document( $post ),
					'attributes' => array( 'className' => 'is-style-label' ),
				)
			)
		);
		$this->assertStringContainsString( 'textTransform, letterSpacing', $result['notice'] ?? '', (string) wp_json_encode( $result ) );
		$saved = get_post_field( 'post_content', $post );
		$this->assertStringContainsString( '<!-- wp:paragraph {"className":"is-style-label","style":{"typography":{"fontSize":"14px"}}', $saved );
		$this->assertStringContainsString( '<p class="is-style-label" style="font-size:14px">Until 12 May</p>', $saved );
		// A style on a paragraph without fixed typography changes nothing else and says nothing.
		$again = $this->assert_ok(
			wp_get_ability( 'leitvia/update-block' )->execute(
				array(
					'post'       => $post,
					'block'      => 'p:0',
					'base_hash'  => Hashes::document( $post ),
					'attributes' => array( 'className' => 'is-style-eyebrow' ),
				)
			)
		);
		$this->assertArrayNotHasKey( 'notice', $again );
	}

	/**
	 * A button that opens in a new tab (target _blank, rel noreferrer noopener) loses its fixed colors like any other:
	 * the HTML API leaves two spaces where the style between href and target went, which the content check once took
	 * for markup KSES changes. A batch reports per post; when every post fails, the rejection lists each one in items.
	 */
	public function test_fix_button_colors_keeps_target_and_rel(): void {
		$tab    = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button {"style":{"color":{"background":"#000000","text":"#ffffff"}}} --><div class="wp-block-button"><a class="wp-block-button__link has-text-color has-background wp-element-button" href="https://example.com/tickets/" style="color:#ffffff;background-color:#000000" target="_blank" rel="noreferrer noopener">Tickets</a></div><!-- /wp:button --></div><!-- /wp:buttons -->',
			)
		);
		$plain  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:paragraph --><p>Nothing to fix</p><!-- /wp:paragraph -->',
			)
		);
		$item   = static fn( int $post ): array => array(
			'post'      => $post,
			'base_hash' => Hashes::document( $post ),
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$result = $this->assert_ok( wp_get_ability( 'leitvia/fix-button-colors' )->execute( array( 'items' => array( $item( $tab ), $item( $plain ) ) ) ) );
		$this->assertCount( 2, $result['items'] );
		$this->assertSame( 'leitvia_invalid_input', $result['items'][1]['code'] ?? '', (string) wp_json_encode( $result['items'] ) );
		$content = get_post_field( 'post_content', $tab );
		$this->assertStringNotContainsString( '#000000', $content );
		$this->assertMatchesRegularExpression( '#<a\b(?=[^>]*\starget="_blank")(?=[^>]*\srel="noreferrer noopener")[^>]*>Tickets</a>#', $content );

		$data = $this->assert_rejected( 'leitvia_invalid_input', wp_get_ability( 'leitvia/fix-button-colors' )->execute( array( 'items' => array( $item( $tab ), $item( $plain ) ) ) ) );
		$this->assertCount( 2, $data['items'] ?? array() );
		$this->assertSame( $tab, $data['items'][0]['target']['post'] ?? 0 );
	}

	/**
	 * The ability add-read-more gives the cards of query loops their call to action with the words of the call, waits in one package
	 * with a package key and refuses a post whose loops have one with nothing_to_fix.
	 */
	public function test_add_read_more(): void {
		$loop  = '<!-- wp:query {"queryId":5,"query":{"perPage":3,"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:group --><div class="wp-block-group"><!-- wp:post-title {"isLink":true} /--></div><!-- /wp:group --><!-- /wp:post-template --></div><!-- /wp:query -->';
		$bare  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $loop,
			)
		);
		$done  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:paragraph --><p>No loop</p><!-- /wp:paragraph -->',
			)
		);
		$item  = static fn( int $post ): array => array(
			'post'      => $post,
			'base_hash' => Hashes::document( $post ),
		);
		$queue = $this->assert_ok(
			wp_get_ability( 'leitvia/add-read-more' )->execute(
				array(
					'items'   => array( $item( $bare ), $item( $done ) ),
					'text'    => 'Visit the exhibition',
					'package' => 'read-more',
				)
			)
		);
		$this->assertSame( 'package', $queue['mode'] );
		$this->assertSame( 'leitvia_invalid_input', $queue['items'][1]['code'] ?? '' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertCount( 1, Packages::apply( $queue['package'] )['applied'] );
		$this->assertStringContainsString( '<!-- wp:read-more {"content":"Visit the exhibition",', get_post_field( 'post_content', $bare ) );
		$this->assert_rejected( 'leitvia_invalid_input', wp_get_ability( 'leitvia/add-read-more' )->execute( array( 'items' => array( $item( $bare ) ) ) ) );
		$this->assertWPError(
			wp_get_ability( 'leitvia/add-read-more' )->execute(
				array(
					'items' => array( $item( $bare ) ),
					'text'  => '<b>Go</b>',
				)
			)
		);
	}

	/**
	 * The abilities update-block and the blocks of update-content take remove, insert and move on an existing page, as the edits of
	 * compose-page: a paragraph goes, a read more link joins the card of a query loop, a block moves before its sibling.
	 */
	public function test_structure_edits_on_an_existing_page(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$loop = '<!-- wp:query {"queryId":6,"query":{"perPage":3,"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:group --><div class="wp-block-group"><!-- wp:post-title {"isLink":true} /--></div><!-- /wp:group --><!-- /wp:post-template --></div><!-- /wp:query -->';
		$page = $this->page( '<!-- wp:group --><div class="wp-block-group">' . self::paragraph( 'First' ) . self::paragraph( 'Second' ) . self::paragraph( 'Third' ) . '</div><!-- /wp:group -->' . "\n\n" . $loop );

		$this->assert_ok(
			self::call(
				'leitvia/update-block',
				$page,
				array(
					'post'   => $page,
					'block'  => 'p:1.0.0.0',
					'insert' => array(
						'block'      => 'core/read-more',
						'attributes' => array( 'content' => 'Read the story' ),
					),
				)
			)
		);
		$this->assertStringContainsString( '/--><!-- wp:read-more {"content":"Read the story",', get_post_field( 'post_content', $page ) );

		$this->assert_ok(
			self::call(
				'leitvia/update-content',
				$page,
				array(
					'post'   => $page,
					'blocks' => array(
						array(
							'block'  => 'p:0.0',
							'remove' => true,
						),
						array(
							'block'    => 'p:0.1',
							'move'     => 'p:0.0',
							'position' => 'before',
						),
					),
				)
			)
		);
		$this->assertMatchesRegularExpression( '#<p>Third</p><!-- /wp:paragraph --><!-- wp:paragraph [^>]*--><p>Second</p>#', get_post_field( 'post_content', $page ) );
		$this->assertStringNotContainsString( 'First', get_post_field( 'post_content', $page ) );
		$position = array(
			'post'     => $page,
			'block'    => 'p:0.0',
			'position' => 'before',
		);
		$this->assert_rejected( 'leitvia_invalid_input', self::call( 'leitvia/update-block', $page, $position ) );
	}

	/**
	 * Older content without sections of a pattern: insert, move and replace work on the top level, also next to a
	 * classic block; a section of a pattern stays. A failing edit of update-content rejects the whole call and names
	 * its block and index.
	 */
	public function test_structure_edits_on_the_top_level_of_older_content(): void {
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		$video   = '<!-- wp:video --><figure class="wp-block-video"><video controls src="https://media.example.net/clip.mp4"></video></figure><!-- /wp:video -->';
		$page    = $this->page( self::paragraph( 'Intro' ) . "\n\n" . $video . "\n\n<p>Classic text</p>" );
		$edit    = fn( array $blocks ) => self::call(
			'leitvia/update-content',
			$page,
			array(
				'post'   => $page,
				'blocks' => $blocks,
			)
		);
		$this->assert_ok(
			$edit(
				array(
					array(
						'block'  => 'p:0',
						'insert' => array(
							'block' => 'core/paragraph',
							'text'  => 'Added',
						),
					),
					array(
						'block'   => 'p:2',
						'replace' => array(
							'block'      => 'leitvia/consent-embed',
							'attributes' => array(
								'url'   => 'https://media.example.net/clip.mp4',
								'title' => 'Tour of the workshop',
							),
						),
					),
					array(
						'block'    => 'p:3',
						'move'     => 'p:0',
						'position' => 'before',
					),
				)
			)
		);
		$content = get_post_field( 'post_content', $page );
		$this->assertStringNotContainsString( 'wp:video', $content );
		$this->assertMatchesRegularExpression( '#^\s*<p>Classic text</p>\s*<!-- wp:paragraph[^>]*--><p>Intro</p>.*<p>Added</p>.*<!-- wp:leitvia/consent-embed \{[^}]*"url":"https://media.example.net/clip.mp4"#s', $content );
		$this->assertStringContainsString( '"title":"Tour of the workshop"', $content );

		$failed = $this->assert_rejected(
			'leitvia_not_found',
			$edit(
				array(
					array(
						'block' => 'p:1',
						'text'  => 'Changed',
					),
					array(
						'block' => 'p:9',
						'text'  => 'Nowhere',
					),
				)
			)
		);
		$this->assertSame( array( 1, 'p:9' ), array( $failed['edit'] ?? null, $failed['target']['block'] ?? null ), 'names the edit' );
		$this->assertStringContainsString( '<p>Intro</p>', get_post_field( 'post_content', $page ), 'nothing changed' );

		// The rejection stays that of the first failure; errors adds those after it, without a second edit of a failed
		// block and only up to the next change of structure.
		$failed = $this->assert_rejected(
			'leitvia_not_found',
			$edit(
				array(
					array(
						'block' => 'p:9',
						'text'  => 'Nowhere',
					),
					array(
						'block' => 'p:1',
						'text'  => 'Changed',
					),
					array(
						'block' => 'p:9',
						'url'   => '/again/',
					),
					array(
						'block'    => 'p:1',
						'text'     => 'Changed',
						'position' => 'before',
					),
					array(
						'block'  => 'p:1',
						'remove' => true,
					),
					array(
						'block' => 'p:8',
						'text'  => 'Not looked at',
					),
				)
			)
		);
		$this->assertSame( array( 0, 'p:9' ), array( $failed['edit'], $failed['target']['block'] ) );
		$this->assertSame( array( array( 0, 'p:9' ), array( 3, 'p:1' ) ), array_map( static fn( array $error ): array => array( $error['edit'], $error['block'] ), $failed['errors'] ) );
		$this->assertStringContainsString( 'position goes with insert or move only', $failed['errors'][1]['message'] );
		$this->assertStringContainsString( '<p>Intro</p>', get_post_field( 'post_content', $page ), 'nothing changed' );

		$section = $this->page( '<!-- wp:group {"metadata":{"patternName":"leitvia/content-text"},"align":"full","layout":{"type":"constrained"}} --><div class="wp-block-group alignfull">' . self::paragraph( 'Text' ) . '</div><!-- /wp:group -->' );
		$insert  = array(
			'post'   => $section,
			'block'  => 'p:0',
			'insert' => array(
				'block' => 'core/paragraph',
				'text'  => 'After the section',
			),
		);
		// A block goes in next to a section as well; the section stays, and removing it is the job of remove-section.
		$this->assert_ok( self::call( 'leitvia/update-block', $section, $insert ) );
		$content = get_post_field( 'post_content', $section );
		$this->assertMatchesRegularExpression( '#"patternName":"leitvia/content-text".*<!-- /wp:group -->\s*<!-- wp:paragraph[^>]*--><p>After the section</p>#s', $content );
		$removed = $this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-block',
				$section,
				array(
					'post'   => $section,
					'block'  => 'p:0',
					'remove' => true,
				)
			)
		);
		$this->assertSame( 'leitvia/remove-section', $removed['next_ability'] ?? null );
		$this->assertSame(
			array(
				'ability' => 'leitvia/remove-section',
				'input'   => array(
					'post'  => $section,
					'block' => 'p:0',
				),
			),
			$removed['next_call'] ?? null
		);
		$replaced = $this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/update-block',
				$section,
				array(
					'post'    => $section,
					'block'   => 'p:0',
					'replace' => array(
						'block' => 'core/paragraph',
						'text'  => 'In place of the section',
					),
				)
			)
		);
		$this->assertArrayNotHasKey( 'next_call', $replaced, 'a replace never ends in a removal alone' );
	}

	/**
	 * Repair-links with auto and without post when nothing is left to repair: no error, an empty repaired and per post
	 * the external links, the links that lead nowhere and the links without target, a page at a time (after, next).
	 */
	public function test_repair_site_without_repairs_reports_links(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$first  = $this->page( self::paragraph( 'See <a href="https://example.org/x">the other site</a> and <a href="/gone/">a gone page</a>.' ) );
		$second = $this->page( self::paragraph( 'Only <a href="">a link without target</a>.' ) );
		$plain  = $this->page( self::paragraph( 'No link.' ) );
		$result = $this->assert_ok( wp_get_ability( 'leitvia/repair-links' )->execute( array( 'auto' => true ) ) );
		$this->assertSame( array( 'unchanged', array() ), array( $result['mode'], $result['report']['repaired'] ) );
		$posts = array_column( $result['report']['posts'], null, 'post' );
		$this->assertSame( array( 'https://example.org/x' ), $posts[ $first ]['external'] );
		$this->assertSame( array( '/gone/' ), $posts[ $first ]['unresolved'] );
		$this->assertNotEmpty( $posts[ $second ]['empty'] );
		$this->assertArrayNotHasKey( $plain, $posts, 'a post without such links is left out' );
		$this->assertNull( $result['report']['next'] );
		$this->assertStringContainsString( 'No link needs or allows a repair', $result['notice'] );

		$page = $this->assert_ok(
			wp_get_ability( 'leitvia/repair-links' )->execute(
				array(
					'auto'  => true,
					'after' => $first,
				)
			)
		);
		$this->assertNotContains( $first, array_column( $page['report']['posts'], 'post' ), 'after skips the posts up to that ID' );
		$this->assertContains( $second, array_column( $page['report']['posts'], 'post' ) );
	}

	/**
	 * Links that name a post by its ID: written as its permalink, reported by the audit, repaired for the whole site by
	 * repair-links without post. In an imported post a link that leads nowhere waits for its post, and a link to the old
	 * site is refused.
	 */
	public function test_query_links_and_waiting_import(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$target = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_name'   => 'target-post',
			)
		);
		$path   = wp_make_link_relative( get_permalink( $target ) );
		$this->assertSame( $path . '#part', \LeitviaStudio\Gateway\Normalize::permalink_of( '/?p=' . $target . '#part' ) );
		$this->assertSame( $path, \LeitviaStudio\Gateway\Normalize::permalink_of( home_url( '/?page_id=' . $target ) ) );
		$this->assertSame( '', \LeitviaStudio\Gateway\Normalize::permalink_of( '/?p=' . $target . '&preview=true' ) );
		$this->assertSame( '', \LeitviaStudio\Gateway\Normalize::permalink_of( 'https://example.org/?p=' . $target ) );
		$this->assertStringContainsString( 'href="' . $path . '"', \LeitviaStudio\Gateway\Normalize::markup( self::paragraph( '<a href="/?p=' . $target . '">Target post</a>' ) ), 'a write stores the permalink' );

		$first  = $this->page( self::paragraph( '<a href="/?p=' . $target . '">Target post</a>' ) );
		$second = $this->page( self::paragraph( 'See <a href="' . home_url( '/?p=' . $target ) . '">the target post</a>.' ) );
		$items  = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
		$this->assertNotEmpty( wp_list_filter( $items[ $first ]['findings'], array( 'check' => 'leitvia/query-link' ) ) );
		$result = $this->assert_ok(
			wp_get_ability( 'leitvia/repair-links' )->execute(
				array(
					'auto'      => true,
					'base_hash' => '',
				)
			)
		);
		$this->assertCount( 2, $result['items'] );
		foreach ( array( $first, $second ) as $page ) {
			$this->assertStringContainsString( 'href="' . $path . '"', get_post_field( 'post_content', $page ) );
		}
		$again = $this->assert_ok( wp_get_ability( 'leitvia/repair-links' )->execute( array( 'auto' => true ) ) );
		$this->assertSame( array( 'unchanged', array() ), array( $again['mode'], $again['report']['repaired'] ) );

		$imported = $this->page( self::paragraph( '<a href="/not-yet-imported/">Next post</a>' ) );
		update_post_meta( $imported, \LeitviaStudio\Gateway\Abilities\Import::SOURCE_META, 'https://www.old.example/first-post/' );
		$items = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
		$found = array_values( wp_list_filter( $items[ $imported ]['findings'], array( 'check' => 'leitvia/broken-link' ) ) );
		$this->assertSame( array( 'notice', 'import' ), array( $found[0]['severity'], $found[0]['waiting'] ) );
		$this->assertStringContainsString( 'Never point it at the old domain.', $found[0]['fix'] );
		$data = $this->assert_rejected(
			'leitvia_invalid_input',
			self::call(
				'leitvia/repair-links',
				$imported,
				array(
					'post'  => $imported,
					'links' => array(
						array(
							'from' => '/not-yet-imported/',
							'to'   => 'https://old.example/not-yet-imported/',
						),
					),
				)
			)
		);
		$this->assertSame( 'old_site', $data['reason'] );
	}

	/**
	 * Saved templates and parts that replace a file of the theme and differ from it are one notice. An unchanged copy,
	 * header and footer, a part the theme ships empty and a template of its own are none.
	 */
	public function test_audit_names_saved_templates_that_replace_a_file(): void {
		$found = static fn(): array => array_values( wp_list_filter( \LeitviaStudio\Gateway\Abilities\Read_Audit::site(), array( 'check' => 'leitvia/template-override' ) ) );
		$save  = static function ( string $type, string $slug, string $content, string $area = 'uncategorized' ): void {
			$id = self::factory()->post->create(
				array(
					'post_type'    => $type,
					'post_name'    => $slug,
					'post_title'   => 'Own ' . $slug,
					'post_content' => wp_slash( $content ),
				)
			);
			wp_set_object_terms( $id, get_stylesheet(), 'wp_theme' );
			if ( 'wp_template_part' === $type ) {
				wp_set_object_terms( $id, $area, 'wp_template_part_area' );
			}
		};
		$own   = '<!-- wp:paragraph --><p>Our own text</p><!-- /wp:paragraph -->';
		$save( 'wp_template', 'single', (string) get_block_file_template( get_stylesheet() . '//single' )->content );
		$save( 'wp_template', 'page-own-landing', $own );
		$save( 'wp_template_part', 'header', $own, 'header' );
		$save( 'wp_template_part', 'footer', $own, 'footer' );
		$save( 'wp_template_part', 'post-after-content', $own );
		$this->assertSame( array(), $found() );

		$save( 'wp_template', '404', $own );
		$save( 'wp_template_part', 'sidebar', $own );
		$findings = $found();
		$this->assertCount( 1, $findings );
		$this->assertSame( 'notice', $findings[0]['severity'] );
		$this->assertStringContainsString( ': "Own 404" (404), "Own sidebar" (sidebar).', $findings[0]['message'] );
		$this->assertStringContainsString( 'Reset', $findings[0]['fix'] );
		$this->assertStringContainsString( 'leitvia/set-post-details', $findings[0]['fix'] );
	}

	/**
	 * The audit names a site built past Leitvia: another active theme, the published sample content of WordPress,
	 * a page of Custom HTML with a form of its own; check-composition says so instead of only asking for patterns. The
	 * outline returns the whole markup with markup true.
	 */
	public function test_audit_reports_a_site_built_past_the_theme(): void {
		$sample = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_name'   => 'hello-world',
				'post_title'  => 'Hello world!',
			)
		);
		$own    = '<!-- wp:html --><div class="own-front"><h1>Welcome</h1><p>' . str_repeat( 'Our own layout. ', 20 ) . '</p><form action="/wp-admin/admin-post.php" method="post"><input name="email"></form></div><!-- /wp:html -->';
		$page   = $this->page( $own );
		$audit  = \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 );
		$items  = array_column( $audit['items'], null, 'post' );
		$checks = array_column( $items[ $page ]['findings'], 'check' );
		$this->assertContains( 'leitvia/custom-render', $checks );
		$this->assertContains( 'leitvia/own-form', $checks );
		$sample_finding = array_values( wp_list_filter( $audit['site'], array( 'check' => 'leitvia/sample-content' ) ) );
		$this->assertStringContainsString( '(' . $sample . ')', $sample_finding[0]['message'] );
		$this->assertSame( array(), wp_list_filter( $audit['site'], array( 'check' => 'leitvia/theme-missing' ) ) );
		update_option( 'template', 'ipsum' );
		$missing = wp_list_filter( \LeitviaStudio\Gateway\Abilities\Read_Audit::site(), array( 'check' => 'leitvia/theme-missing' ) );
		$this->assertSame( array( 'error' ), array_values( array_column( $missing, 'severity' ) ) );
		update_option( 'template', 'leitvia' );

		$data = $this->assert_rejected( 'leitvia_invalid_input', wp_get_ability( 'leitvia/check-composition' )->execute( array( 'post' => $page ) ) );
		$this->assertSame( array( 'leitvia/custom-render', 'leitvia/own-form' ), array_column( $data['findings'], 'check' ) );

		$outline = wp_get_ability( 'leitvia/get-page-outline' )->execute(
			array(
				'post'   => $page,
				'markup' => true,
			)
		);
		$this->assertSame( get_post_field( 'post_content', $page ), $outline['content'] );
		$this->assertArrayNotHasKey( 'content', wp_get_ability( 'leitvia/get-page-outline' )->execute( array( 'post' => $page ) ) );
		$many = wp_get_ability( 'leitvia/get-page-outline' )->execute(
			array(
				'posts'  => array( $page, 999999 ),
				'markup' => true,
			)
		);
		$this->assertSame( array( $page ), array_column( $many['items'], 'id' ), 'several posts in one call' );
		$this->assertSame( get_post_field( 'post_content', $page ), $many['items'][0]['content'] );
		$this->assertSame( array( 999999 ), $many['skipped'] );
		$this->assert_rejected(
			'leitvia_invalid_input',
			wp_get_ability( 'leitvia/get-page-outline' )->execute(
				array(
					'post'  => $page,
					'posts' => array( $page ),
				)
			)
		);
	}
}
