<?php
/**
 * Gateway scope.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Scope;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;

/**
 * Allowed post types and statuses, content model types, the filter and the block list.
 */
class Test_Gateway_Scope extends WP_UnitTestCase {

	/**
	 * Registers the content model fixture (event, person, repeater event_session).
	 */
	public function set_up(): void {
		parent::set_up();
		update_option( Model::OPTION, json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/model/events.json' ), true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		Model::forget();
		Registrar::register();
	}

	/**
	 * Unregisters the content model.
	 */
	public function tear_down(): void {
		Registrar::deactivate();
		Model::forget();
		parent::tear_down();
	}

	/**
	 * Core types, token sets and content model entries are in scope; repeaters and blocked types are not.
	 */
	public function test_default_post_types(): void {
		$types = Scope::post_types();
		foreach ( array( 'post', 'page', 'attachment', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles', 'leitvia_tokens', 'event', 'person' ) as $type ) {
			$this->assertContains( $type, $types );
		}
		foreach ( array( 'event_session', 'user_request', 'wp_font_family', 'wp_font_face', 'leitvia_package', 'shop_order', 'revision', 'nav_menu_item' ) as $type ) {
			$this->assertNotContains( $type, $types );
		}
	}

	/**
	 * The filter removes types and adds content model types, never blocked or foreign ones.
	 */
	public function test_filter_cannot_lift_the_block_list(): void {
		add_filter(
			'leitvia_studio_gateway_post_types',
			static fn( array $types ): array => array_merge(
				array_diff( $types, array( 'post' ) ),
				array( 'event_session', 'user_request', 'wp_font_family', 'wp_font_face', 'leitvia_package', 'shop_order', 'shop_order_refund', 'product', 'revision' )
			)
		);
		$types = Scope::post_types();
		$this->assertNotContains( 'post', $types );
		$this->assertContains( 'event_session', $types, 'a repeater of the content model may be added' );
		foreach ( array( 'user_request', 'wp_font_family', 'wp_font_face', 'leitvia_package', 'shop_order', 'shop_order_refund', 'product', 'revision' ) as $type ) {
			$this->assertNotContains( $type, $types );
		}
		$this->assertTrue( Scope::blocked( 'shop_order_placehold' ) );
		$this->assertFalse( Scope::blocked( 'page' ) );
	}

	/**
	 * The content model adopts a public post type of another plugin with REST support (adoptedPostTypes): list-content lists it, create-content
	 * refuses it, a missing plugin leaves it out without making the model invalid, and core or model types are refused.
	 */
	public function test_adopted_post_types(): void {
		register_post_type(
			'lv_news',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'has_archive'  => true,
			)
		);
		register_post_type(
			'lv_hidden',
			array(
				'public'       => true,
				'show_in_rest' => false,
			)
		);
		$this->assertNotContains( 'lv_news', Scope::post_types(), 'not without adoption' );
		$model                     = (array) get_option( Model::OPTION );
		$model['adoptedPostTypes'] = array( 'lv_news', 'lv_hidden', 'lv_gone' );
		$this->assertTrue( Model::save( $model ) );
		$this->assertSame( array( 'lv_news' ), Scope::adopted(), 'without REST support or registration nothing is adopted' );
		$this->assertContains( 'lv_news', Scope::post_types() );
		$this->assertContains( 'lv_news', \LeitviaStudio\Gateway\Abilities\Content::types() );
		$this->assertNotContains( 'lv_news', \LeitviaStudio\Gateway\Abilities\Content::creatable() );
		$this->assertSame( 'lv_news', \LeitviaStudio\Gateway\Abilities\Setup::type_template( 'single-lv_news' ) );
		$this->assertSame( 'lv_news', \LeitviaStudio\Gateway\Abilities\Setup::type_template( 'archive-lv_news' ) );
		$this->assertSame( '', \LeitviaStudio\Gateway\Abilities\Setup::type_template( 'single-lv_hidden' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$entry = self::factory()->post->create( array( 'post_type' => 'lv_news' ) );
		$this->assertSame( array( $entry ), array_column( \LeitviaStudio\Gateway\Abilities\Content::list( array( 'post_type' => 'lv_news' ) )['items'], 'id' ) );
		$this->assertTrue( Scope::readable( $entry ) );
		$create = \LeitviaStudio\Gateway\Abilities\Content::describe_create( array( 'post_type' => 'lv_news' ) );
		$this->assertWPError( $create );
		$this->assertStringContainsString( 'another plugin', $create->get_error_message() );

		foreach ( array( 'page', 'event' ) as $type ) {
			$this->assertWPError( Model::save( array( 'adoptedPostTypes' => array( $type ) ) + $model ), $type );
		}
		unregister_post_type( 'lv_news' );
		unregister_post_type( 'lv_hidden' );
	}

	/**
	 * Published and draft posts are readable, behind a password only for a user who may edit them; private, blocked
	 * types and posts the user may not read are not.
	 */
	public function test_readable(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$posts = array(
			'publish'  => self::factory()->post->create(),
			'draft'    => self::factory()->post->create( array( 'post_status' => 'draft' ) ),
			'event'    => self::factory()->post->create( array( 'post_type' => 'event' ) ),
			'private'  => self::factory()->post->create( array( 'post_status' => 'private' ) ),
			'password' => self::factory()->post->create( array( 'post_password' => 'secret' ) ),
			'trash'    => self::factory()->post->create( array( 'post_status' => 'trash' ) ),
			'request'  => self::factory()->post->create(
				array(
					'post_type'   => 'user_request',
					'post_status' => 'request-pending',
				)
			),
			'session'  => self::factory()->post->create( array( 'post_type' => 'event_session' ) ),
			'tokens'   => self::factory()->post->create( array( 'post_type' => 'leitvia_tokens' ) ),
		);
		$this->assertSame( 'private', get_post_status( $posts['tokens'] ) );
		foreach ( array( 'publish', 'draft', 'event', 'tokens', 'password' ) as $key ) {
			$this->assertTrue( Scope::readable( $posts[ $key ] ), $key );
		}
		foreach ( array( 'private', 'trash', 'request', 'session' ) as $key ) {
			$this->assertFalse( Scope::readable( $posts[ $key ] ), $key );
		}
		$this->assertFalse( Scope::readable( 0 ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertTrue( Scope::readable( get_post( $posts['publish'] ) ) );
		$this->assertFalse( Scope::readable( $posts['draft'] ), 'read_post decides' );
		$this->assertFalse( Scope::readable( $posts['password'] ), 'edit_post decides behind a password' );
		$this->assertFalse( Scope::readable( $posts['tokens'] ), 'token sets need edit_theme_options' );
	}

	/**
	 * An adopted type without pages of its own (public false) is open when it has REST and a screen, its entries only for
	 * those who may edit them and without a link; every other type says why it stays closed.
	 */
	public function test_adopted_type_without_pages(): void {
		$types = array(
			'lv_parts'  => array(
				'show_ui'      => true,
				'show_in_rest' => true,
			),
			'lv_norest' => array( 'show_ui' => true ),
			'lv_noui'   => array( 'show_in_rest' => true ),
		);
		foreach ( $types as $type => $args ) {
			register_post_type( $type, array( 'public' => false ) + $args );
		}
		$model                     = (array) get_option( Model::OPTION );
		$model['adoptedPostTypes'] = array_keys( $types );
		$this->assertTrue( Model::save( $model ) );
		$this->assertSame( array( 'lv_parts' ), Scope::adopted() );
		$this->assertStringContainsString( 'show_in_rest', Scope::closed_reason( 'lv_norest' ) );
		$this->assertStringContainsString( 'show_ui', Scope::closed_reason( 'lv_noui' ) );
		$this->assertStringContainsString( 'lv_gone', Scope::closed_reason( 'lv_gone' ) );
		$this->assertNotSame( '', Scope::closed_reason( 'page' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$entry = self::factory()->post->create( array( 'post_type' => 'lv_parts' ) );
		$items = \LeitviaStudio\Gateway\Abilities\Content::list( array( 'post_type' => 'lv_parts' ) )['items'];
		$this->assertSame( array( $entry ), array_column( $items, 'id' ) );
		$this->assertSame( '', $items[0]['link'] );
		$closed = \LeitviaStudio\Gateway\Abilities\Content::list( array( 'post_type' => 'lv_norest' ) );
		$this->assertWPError( $closed );
		$this->assertStringContainsString( 'show_in_rest', $closed->get_error_message() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertFalse( Scope::readable( $entry ), 'published, yet nothing a visitor sees' );
		foreach ( array_keys( $types ) as $type ) {
			unregister_post_type( $type );
		}
	}
}
