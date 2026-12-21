<?php
/**
 * Lead symbol of a page, the hub of a post and the token iconStroke.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;
use LeitviaStudio\News\Aside;
use LeitviaStudio\Seo\Cluster;
use LeitviaStudio\Tokens\Dtcg;

/**
 * The icon of set-page-structure and the hub of a post, the binding source leitvia/page-symbol with its filter, the
 * card of News\Aside and the optional token iconStroke of Tokens\Dtcg.
 */
class Test_Page_Symbol extends WP_UnitTestCase {

	/**
	 * Agent user at full autonomy and the abilities handed to core.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		update_option(
			Gateway::OPTION,
			array(
				'profile'   => 'full',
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
	}

	/**
	 * Removes the abilities and the filter of a test.
	 */
	public function tear_down(): void {
		self::unregister();
		remove_all_filters( 'leitvia_studio_page_symbol' );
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
	 * Runs set-page-structure with the hash of the post.
	 *
	 * @param int                  $post  Post or page.
	 * @param array<string, mixed> $input Input.
	 * @return mixed
	 */
	private static function structure( int $post, array $input ) {
		return wp_get_ability( 'leitvia/set-page-structure' )->execute(
			$input + array(
				'post'      => $post,
				'base_hash' => Hashes::document( $post ),
			)
		);
	}

	/**
	 * A page takes an icon of the set as its lead symbol and get-seo shows it; an unknown name is refused, '' clears it.
	 * An icon block bound to leitvia/page-symbol draws it, keeps its own icon without one, and an add-on gives one
	 * through the filter.
	 */
	public function test_lead_symbol_of_a_page(): void {
		$page = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Hosting',
			)
		);
		$this->assertWPError( self::structure( $page, array( 'icon' => 'no-such-icon' ) ) );
		$this->assertNotWPError( self::structure( $page, array( 'icon' => 'server' ) ) );
		$this->assertSame( 'server', get_post_meta( $page, Cluster::ICON_META, true ) );
		$this->assertSame( 'server', wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $page ) ) )['items'][0]['structure']['icon'] );

		$GLOBALS['post'] = get_post( $page ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The page being rendered.
		$block           = '<!-- wp:leitvia/icon {"icon":"layers","metadata":{"bindings":{"icon":{"source":"leitvia/page-symbol"}}}} /-->';
		$this->assertStringContainsString( 'leitvia-icon--server', do_blocks( $block ) );

		$this->assertNotWPError( self::structure( $page, array( 'icon' => '' ) ) );
		$this->assertStringContainsString( 'leitvia-icon--layers', do_blocks( $block ) );

		add_filter( 'leitvia_studio_page_symbol', static fn( string $icon, int $id ): string => $id === $page ? 'box' : $icon, 10, 2 );
		$this->assertStringContainsString( 'leitvia-icon--box', do_blocks( $block ) );
	}

	/**
	 * The field breadcrumbs false hides the breadcrumbs block of the template on that page alone, get-seo shows it, true shows
	 * them again; a post or an entry hides them the same way.
	 */
	public function test_breadcrumbs_hidden_on_a_page(): void {
		$page  = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Consulting',
			)
		);
		$other = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Contact',
			)
		);
		$this->assertNotWPError( self::structure( $page, array( 'breadcrumbs' => false ) ) );
		$this->assertSame( '1', get_post_meta( $page, Cluster::NO_BREADCRUMBS_META, true ) );
		$this->assertFalse( wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $page ) ) )['items'][0]['structure']['breadcrumbs'] );

		$this->go_to( get_permalink( $page ) );
		$this->assertSame( '', do_blocks( '<!-- wp:breadcrumbs /-->' ) );
		$this->go_to( get_permalink( $other ) );
		$this->assertNull( Cluster::hide_breadcrumbs( null, array( 'blockName' => 'core/breadcrumbs' ) ), 'other pages keep their trail' );

		$this->assertNotWPError( self::structure( $page, array( 'breadcrumbs' => true ) ) );
		$this->assertSame( '', get_post_meta( $page, Cluster::NO_BREADCRUMBS_META, true ) );
		$post = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->assertNotWPError( self::structure( $post, array( 'breadcrumbs' => false ) ) );
		$this->assertSame( '1', get_post_meta( $post, Cluster::NO_BREADCRUMBS_META, true ) );
	}

	/**
	 * An entry with a page of its own (here a type of the content model, as documentation pages) takes only hub, like a
	 * post; its template shows the card at the end on every screen, without the class for small screens.
	 */
	public function test_hub_of_an_entry_and_its_card(): void {
		update_option( Model::OPTION, json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/model/events.json' ), true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		Model::forget();
		Registrar::register();
		$hub   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Website care',
				'post_excerpt' => 'Updates, backups and support for your site.',
			)
		);
		$entry = self::factory()->post->create(
			array(
				'post_type'   => 'event',
				'post_status' => 'publish',
			)
		);
		$this->assertWPError( self::structure( $entry, array( 'icon' => 'server' ) ) );
		$this->assertNotWPError( self::structure( $entry, array( 'hub' => $hub ) ) );
		$this->assertSame( $hub, (int) get_post_meta( $entry, Cluster::HUB_META, true ) );
		$this->assertSame( $hub, wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $entry ) ) )['items'][0]['structure']['hub'] );
		// An entry hides its breadcrumbs as a page does.
		$this->assertNotWPError( self::structure( $entry, array( 'breadcrumbs' => false ) ) );
		$this->assertSame( '1', get_post_meta( $entry, Cluster::NO_BREADCRUMBS_META, true ) );
		$this->assertFalse( wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $entry ) ) )['items'][0]['structure']['breadcrumbs'] );

		$GLOBALS['post'] = get_post( $entry ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The entry being rendered.
		$card            = do_blocks( Aside::post_end( '' ) );
		$this->assertStringContainsString( 'Website care', $card );
		$this->assertStringContainsString( 'is-style-card', $card );
		$this->assertStringNotContainsString( 'leitvia-narrow-only', $card );
		$this->assertStringContainsString( '<!-- wp:pattern {"slug":"leitvia/hidden-page-post-end"} /-->', \LeitviaStudio\Model\Entry_View::template( 'event', 'Events' ) );
		delete_option( Model::OPTION );
		Model::forget();
	}

	/**
	 * A post takes only hub: the card beside it names the service of the hub and links it; frame or icon on a post are
	 * refused, and a post without a hub has no card.
	 */
	public function test_hub_of_a_post_and_its_card(): void {
		$hub  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Website care',
				'post_excerpt' => 'Updates, backups and support for your site.',
			)
		);
		$post = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->assertWPError( self::structure( $post, array( 'icon' => 'server' ) ) );
		$this->assertWPError( self::structure( $post, array( 'frame' => 'service' ) ) );
		$this->assertSame( '', Aside::card( 'leitvia-wide-only' ) );

		$this->assertNotWPError( self::structure( $post, array( 'hub' => $hub ) ) );
		$this->assertSame( $hub, (int) get_post_meta( $post, Cluster::HUB_META, true ) );
		$this->assertSame( $hub, wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $post ) ) )['items'][0]['structure']['hub'] );

		$GLOBALS['post'] = get_post( $post ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The post being rendered.
		$card            = do_blocks( Aside::card( 'leitvia-narrow-only' ) );
		$this->assertStringContainsString( 'leitvia-narrow-only', $card );
		$this->assertStringContainsString( 'Website care', $card );
		$this->assertStringContainsString( 'Updates, backups and support for your site.', $card );
		$this->assertStringContainsString( 'href="' . get_permalink( $hub ) . '"', $card );
		$this->assertStringContainsString( 'wp:leitvia/table-of-contents', Aside::top( '' ) );

		// The hub of many posts goes into one change package: package is the key of the task, as on every write.
		$other = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$first = self::structure(
			$post,
			array(
				'hub'     => 0,
				'package' => 'posts-hub',
			)
		);
		$next  = self::structure(
			$other,
			array(
				'hub'     => $hub,
				'package' => 'posts-hub',
			)
		);
		$this->assertNotWPError( $first );
		$this->assertNotWPError( $next );
		$this->assertSame( 'package', $first['mode'] );
		$this->assertSame( $first['package'], $next['package'] );
		$this->assertSame( $hub, (int) get_post_meta( $post, Cluster::HUB_META, true ), 'waits in the package' );
		$this->assertWPError(
			self::structure(
				$other,
				array(
					'icon'    => 'server',
					'package' => 'posts-hub',
				)
			)
		);
	}

	/**
	 * The token iconStroke is an optional top-level number token from 1 to 3, written as settings.custom.iconStroke and exported
	 * again; outside the range or as a group it is refused.
	 */
	public function test_icon_stroke_token(): void {
		$contract = leitvia_studio_contract();
		$doc      = Dtcg::from_settings( wp_get_global_settings(), $contract );
		$this->assertArrayNotHasKey( Dtcg::ICON_STROKE, $doc );

		$doc[ Dtcg::ICON_STROKE ] = array(
			'$type'  => 'number',
			'$value' => 1.5,
		);
		$settings                 = Dtcg::to_settings( $doc, $contract );
		$this->assertNotWPError( $settings );
		$this->assertSame( 1.5, $settings['custom'][ Dtcg::ICON_STROKE ] );

		$back = Dtcg::from_settings( array( 'custom' => array( Dtcg::ICON_STROKE => 1.5 ) ) + wp_get_global_settings(), $contract );
		$this->assertSame( 1.5, $back[ Dtcg::ICON_STROKE ]['$value'] );

		$laid = \LeitviaStudio\Tokens\Compiler::lay_over( array(), array( 'custom' => array( Dtcg::ICON_STROKE => 1.5 ) ) );
		$this->assertSame( 1.5, $laid['settings']['custom'][ Dtcg::ICON_STROKE ] );
		$this->assertArrayNotHasKey( 'custom', \LeitviaStudio\Tokens\Compiler::lay_over( $laid, array() )['settings'] ?? array() );

		foreach ( array( 4, 0.5, '1.5' ) as $wrong ) {
			$doc[ Dtcg::ICON_STROKE ]['$value'] = $wrong;
			$this->assertSame( 'leitvia_studio_dtcg_icon_stroke', Dtcg::to_settings( $doc, $contract )->get_error_code() );
		}
	}

	/**
	 * The token eyebrowCase none sets eyebrows and badges as typed: settings.custom.eyebrowCase none and eyebrowTracking 0,
	 * exported again; uppercase writes nothing, any other value is refused.
	 */
	public function test_eyebrow_case_token(): void {
		$contract = leitvia_studio_contract();
		$doc      = Dtcg::from_settings( wp_get_global_settings(), $contract );
		$this->assertArrayNotHasKey( Dtcg::EYEBROW_CASE, $doc );

		$doc[ Dtcg::EYEBROW_CASE ] = array( '$value' => 'none' );
		$settings                  = Dtcg::to_settings( $doc, $contract );
		$this->assertNotWPError( $settings );
		$this->assertSame( 'none', $settings['custom'][ Dtcg::EYEBROW_CASE ] );
		$this->assertSame( '0', $settings['custom']['eyebrowTracking'] );

		$back = Dtcg::from_settings( array( 'custom' => array( Dtcg::EYEBROW_CASE => 'none' ) ) + wp_get_global_settings(), $contract );
		$this->assertSame( 'none', $back[ Dtcg::EYEBROW_CASE ]['$value'] );

		$doc[ Dtcg::EYEBROW_CASE ]['$value'] = 'uppercase';
		$this->assertArrayNotHasKey( Dtcg::EYEBROW_CASE, Dtcg::to_settings( $doc, $contract )['custom'] ?? array() );

		$doc[ Dtcg::EYEBROW_CASE ]['$value'] = 'lowercase';
		$this->assertSame( 'leitvia_studio_dtcg_eyebrow_case', Dtcg::to_settings( $doc, $contract )->get_error_code() );
	}
}
