<?php
/**
 * The filter leitvia_studio_brand and the places that show the brand.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Admin\Admin;
use LeitviaStudio\Avatars\Avatars;
use LeitviaStudio\Blocks\Blocks;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Store;

/**
 * Default brand, cleaning of filtered values, and menu, product line, inline data, categories, rejections, role and
 * privacy exports under another brand.
 */
class Test_Brand extends WP_UnitTestCase {

	/**
	 * Another brand, as an add-on would set it.
	 *
	 * @param array<string, string> $brand Brand of Studio.
	 * @return array<string, string>
	 */
	public static function acme( array $brand ): array {
		return array(
			'name'        => 'Acme Sites',
			'logo_url'    => 'https://example.org/wp-content/uploads/acme.png',
			'support_url' => 'https://acme.example/help/',
		) + $brand;
	}

	/**
	 * Administrator and a fresh menu.
	 */
	public function set_up(): void {
		parent::set_up();
		global $menu, $submenu;
		$menu    = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh admin menu per test.
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh admin menu per test.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Removes the brand and resets screen and roles.
	 */
	public function tear_down(): void {
		remove_filter( 'leitvia_studio_brand', array( self::class, 'acme' ) );
		set_current_screen( 'front' );
		Gateway::role_name();
		wp_dequeue_script( 'leitvia-studio-admin' );
		wp_deregister_script( 'leitvia-studio-admin' );
		wp_dequeue_style( 'leitvia-studio-admin' );
		wp_deregister_style( 'leitvia-studio-admin' );
		parent::tear_down();
	}

	/**
	 * Without the filter Studio is Leitvia Studio, the menu title follows the name.
	 */
	public function test_default_brand(): void {
		$this->assertSame(
			array(
				'name'        => 'Leitvia Studio',
				'menu_title'  => 'Leitvia Studio',
				'logo_url'    => '',
				'support_url' => '',
				'vendor'      => 'CMS ADMINS',
				'vendor_url'  => 'https://www.cms-admins.de/',
				'account_url' => 'https://leitvia.com/account/',
				'product_url' => 'https://leitvia.com/',
				'demo_url'    => 'https://demo.leitvia.com/',
			),
			leitvia_studio_brand()
		);
		$this->assertSame( leitvia_studio_brand(), \LeitviaStudio\Brand::get() );
		$this->assertSame( 'Leitvia', leitvia_studio_brand_short() );
	}

	/**
	 * The filter replaces support link, maker and product site; doc and pricing links follow the product site.
	 */
	public function test_brand_filter_overrides_support_url(): void {
		$filter = static fn( array $brand ): array => array(
			'support_url' => 'https://acme.example/help/',
			'vendor'      => 'Acme',
			'vendor_url'  => 'https://acme.example/',
			'product_url' => 'https://docs.acme.example',
		) + $brand;
		add_filter( 'leitvia_studio_brand', $filter );
		$brand  = \LeitviaStudio\Brand::get();
		$doc    = \LeitviaStudio\Settings\Docs::url( 'agents', 'en_US' );
		$plans  = Admin::pro_url( 'de_DE' );
		remove_filter( 'leitvia_studio_brand', $filter );
		$this->assertSame( 'https://acme.example/help/', $brand['support_url'] );
		$this->assertSame( 'Acme', $brand['vendor'] );
		$this->assertSame( 'https://acme.example/', $brand['vendor_url'] );
		$this->assertSame( 'https://docs.acme.example/docs/agents/', $doc );
		$this->assertSame( 'https://docs.acme.example/de/preise/', $plans );
	}

	/**
	 * Filtered values are cleaned: unknown keys and non-strings dropped, empty name falls back, unsafe URLs emptied.
	 */
	public function test_filtered_values_are_cleaned(): void {
		$filter = static fn(): array => array(
			'name'        => '',
			'menu_title'  => array( 'x' ),
			'logo_url'    => 'javascript:alert(1)',
			'support_url' => 'https://acme.example/help/',
			'extra'       => 'dropped',
		);
		add_filter( 'leitvia_studio_brand', $filter );
		$brand  = leitvia_studio_brand();
		remove_filter( 'leitvia_studio_brand', $filter );
		$this->assertSame( array( 'name', 'menu_title', 'logo_url', 'support_url', 'vendor', 'vendor_url', 'account_url', 'product_url', 'demo_url' ), array_keys( $brand ) );
		$this->assertSame( 'Leitvia Studio', $brand['name'] );
		$this->assertSame( 'Leitvia Studio', $brand['menu_title'] );
		$this->assertSame( '', $brand['logo_url'] );
		$this->assertSame( 'https://acme.example/help/', $brand['support_url'] );
	}

	/**
	 * Menu, page title and the product line of the screens carry the brand; slugs stay.
	 */
	public function test_menu_and_product_line(): void {
		add_filter( 'leitvia_studio_brand', array( self::class, 'acme' ) );
		Admin::register_menu();
		global $menu;
		$this->assertSame( 'Acme Sites', $menu[61][0] );
		$this->assertSame( 'leitvia-studio', $menu[61][2] );
		$this->assertSame( 'Acme Sites', $menu[61][3] );
		$this->assertSame( 'dashicons-art', $menu[61][6] );

		set_current_screen( 'toplevel_page_leitvia-studio' );
		ob_start();
		Admin::render();
		$html = (string) ob_get_clean();
		$this->assertTrue( \LeitviaStudio\Gateway\Pipeline::same_markup( '<img src="https://example.org/wp-content/uploads/acme.png" alt="" class="leitvia-studio-brand__logo">', preg_match( '#<img\b[^>]*leitvia-studio-brand__logo[^>]*>#', $html, $logo ) ? $logo[0] : '' ) );
		$this->assertStringContainsString( '<span class="leitvia-studio-brand__name">Acme Sites</span></p>', $html );
		$this->assertStringNotContainsString( 'Leitvia', wp_strip_all_tags( $html ) );
		$this->assertStringNotContainsString( 'cms-admins.de', $html );
		// The support link of the brand sits in the Help tab, named after the brand.
		Admin::help_tab();
		$tab = get_current_screen()->get_help_tab( 'leitvia-studio-about' );
		$this->assertSame( 'Acme Sites', $tab['title'] ?? '' );
		$this->assertSame( '<p><a href="https://acme.example/help/">Support</a></p>', $tab['content'] ?? '' );
	}

	/**
	 * The filter leitvia_studio_menu_icon may set an image URL; the menu then sizes the image.
	 */
	public function test_menu_icon_filter(): void {
		$icon = static fn(): string => 'https://example.org/wp-content/uploads/acme-150x150.png';
		add_filter( 'leitvia_studio_menu_icon', $icon );
		Admin::register_menu();
		remove_filter( 'leitvia_studio_menu_icon', $icon );
		global $menu;
		// add_menu_page() passes the icon through set_url_scheme(), so the scheme follows is_ssl().
		$this->assertSame( set_url_scheme( 'https://example.org/wp-content/uploads/acme-150x150.png' ), $menu[61][6] );
		$this->assertStringContainsString( 'toplevel_page_leitvia-studio .wp-menu-image img{width:20px', implode( '', (array) wp_styles()->get_data( 'admin-menu', 'after' ) ) );
	}

	/**
	 * The admin app gets the brand name and the agent role through the inline data.
	 */
	public function test_inline_data_carries_brand(): void {
		add_filter( 'leitvia_studio_brand', array( self::class, 'acme' ) );
		Gateway::role_name();
		\LeitviaStudio\Plugin::register_api_script();
		Admin::register_menu();
		set_current_screen( 'toplevel_page_leitvia-studio' );
		Admin::enqueue();
		$inline = implode( '', (array) wp_scripts()->get_data( 'leitvia-studio-admin', 'before' ) );
		if ( '' === $inline ) {
			$this->assertFileDoesNotExist( dirname( LEITVIA_STUDIO_FILE ) . '/build/admin.asset.php' );
			return;
		}
		$this->assertStringContainsString( '"brand":"Acme Sites"', $inline );
		$this->assertStringContainsString( '"agentRole":"Acme Sites Agent"', $inline );
	}

	/**
	 * Block category, rejection of agents, agent role and privacy exports name the brand.
	 */
	public function test_agent_and_privacy_texts(): void {
		add_filter( 'leitvia_studio_brand', array( self::class, 'acme' ) );
		$this->assertSame( 'Acme Sites', array_column( Blocks::category( array() ), 'title', 'slug' )['leitvia'] );

		Gateway::role_name();
		$this->assertSame( 'Acme Sites Agent', wp_roles()->role_names[ Gateway::ROLE ] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		$error = Gateway::rest_guard( null, rest_get_server(), new WP_REST_Request( 'POST', '/wp/v2/posts' ) );
		$this->assertWPError( $error );
		$this->assertSame( 'Agents change the site through the Acme Sites abilities only.', $error->get_error_message() );

		$this->assertSame( 'Acme Sites profile picture', Avatars::register_exporter( array() )['leitvia-studio-avatar']['exporter_friendly_name'] );
		$this->assertSame( 'Acme Sites Gateway audit log', Store::register_exporter( array() )['leitvia-studio-gateway']['exporter_friendly_name'] );
	}

	/**
	 * Without the filter the texts stay as before.
	 */
	public function test_default_texts_unchanged(): void {
		$this->assertSame( 'Leitvia', array_column( Blocks::category( array() ), 'title', 'slug' )['leitvia'] );
		$this->assertSame( 'Leitvia Agent', wp_roles()->role_names[ Gateway::ROLE ] );
		$this->assertSame( 'Leitvia Gateway audit log', Store::register_exporter( array() )['leitvia-studio-gateway']['exporter_friendly_name'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		$error = Gateway::rest_guard( null, rest_get_server(), new WP_REST_Request( 'POST', '/wp/v2/posts' ) );
		$this->assertSame( 'Agents change the site through the Leitvia abilities only.', $error->get_error_message() );
	}
}
