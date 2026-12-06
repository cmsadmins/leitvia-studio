<?php
/**
 * Logo on a dark surface.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Admin\Settings;
use LeitviaStudio\Tokens\Dark_Logo;

/**
 * The site logo block shows the setting logo_dark while the surface of the active palette is dark; on a light surface,
 * without the setting and outside the block (custom_logo, structured data) the site logo stays.
 */
class Test_Dark_Logo extends WP_UnitTestCase {

	/**
	 * Surface color the user origin brings, '' for none.
	 *
	 * @var string
	 */
	private string $surface = '';

	/**
	 * Adds the surface color of the test to the user origin.
	 *
	 * @param WP_Theme_JSON_Data $data Theme JSON data of the user origin.
	 */
	public function surface( $data ) {
		if ( '' === $this->surface ) {
			return $data;
		}
		return $data->update_with(
			array(
				'version'  => 3,
				'settings' => array(
					'color' => array(
						'palette' => array(
							array(
								'slug'  => 'surface',
								'name'  => 'Surface',
								'color' => $this->surface,
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Hooks the surface color in.
	 */
	public function set_up(): void {
		parent::set_up();
		add_filter( 'wp_theme_json_data_user', array( $this, 'surface' ), 99 );
	}

	/**
	 * Removes the hook and the settings.
	 */
	public function tear_down(): void {
		remove_filter( 'wp_theme_json_data_user', array( $this, 'surface' ), 99 );
		delete_option( Settings::OPTION );
		delete_option( 'site_logo' );
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	/**
	 * Sets the surface color and drops the cached settings.
	 *
	 * @param string $color Surface color.
	 */
	private function with_surface( string $color ): void {
		$this->surface = $color;
		wp_clean_theme_json_cache();
	}

	/**
	 * Light and dark logo in the site logo block by the surface; the theme mod outside the block keeps the site logo.
	 */
	public function test_swaps_in_the_block_on_a_dark_surface(): void {
		$fixture = dirname( __DIR__ ) . '/fixtures/avatar.png';
		$logo    = self::factory()->attachment->create_upload_object( $fixture, 0 );
		$light   = self::factory()->attachment->create_upload_object( $fixture, 0 );
		update_option( 'site_logo', $logo );
		$block = static fn(): string => do_blocks( '<!-- wp:site-logo /-->' );

		$this->with_surface( '#111111' );
		$this->assertTrue( Dark_Logo::dark_surface() );
		$this->assertStringContainsString( (string) wp_get_attachment_url( $logo ), $block(), 'no logo_dark: the site logo stays' );

		update_option( Settings::OPTION, array( 'logo_dark' => $light ) + Settings::DEFAULTS );
		$this->assertStringContainsString( (string) wp_get_attachment_url( $light ), $block() );
		$this->assertSame( $logo, (int) get_theme_mod( 'custom_logo' ), 'outside the block the site logo stays' );

		$this->with_surface( '#fafaf7' );
		$this->assertFalse( Dark_Logo::dark_surface() );
		$this->assertStringContainsString( (string) wp_get_attachment_url( $logo ), $block() );

		$this->with_surface( '#111111' );
		update_option( Settings::OPTION, array( 'logo_dark' => self::factory()->post->create() ) + Settings::DEFAULTS );
		$this->assertStringContainsString( (string) wp_get_attachment_url( $logo ), $block(), 'no image: the site logo stays' );
	}

	/**
	 * An image block swaps to its light version on a dark surface: the site logo to logo_dark, another image to the one
	 * the filter leitvia_studio_dark_image names, such as the stacked logo of a footer (P20). Alt text and
	 * link stay; on a light surface and for an image without a light version nothing changes.
	 */
	public function test_image_block_swaps_on_a_dark_surface(): void {
		$fixture = dirname( __DIR__ ) . '/fixtures/avatar.png';
		$logo    = self::factory()->attachment->create_upload_object( $fixture, 0 );
		$light   = self::factory()->attachment->create_upload_object( $fixture, 0 );
		$stacked = self::factory()->attachment->create_upload_object( $fixture, 0 );
		$pale    = self::factory()->attachment->create_upload_object( $fixture, 0 );
		update_option( 'site_logo', $logo );
		update_option( Settings::OPTION, array( 'logo_dark' => $light ) + Settings::DEFAULTS );
		$pair  = static fn( $dark, $id ) => $id === $stacked ? $pale : $dark;
		$image = static fn( int $id ): string => do_blocks( '<!-- wp:image {"id":' . $id . ',"sizeSlug":"full","linkDestination":"custom"} --><figure class="wp-block-image size-full"><a href="/"><img src="' . wp_get_attachment_url( $id ) . '" alt="Brand" class="wp-image-' . $id . '"/></a></figure><!-- /wp:image -->' );
		add_filter( 'leitvia_studio_dark_image', $pair, 10, 2 );

		$this->with_surface( '#111111' );
		$html = $image( $logo );
		$this->assertStringContainsString( 'src="' . wp_get_attachment_image_url( $light, 'full' ) . '"', $html );
		$this->assertStringContainsString( 'wp-image-' . $light, $html );
		$this->assertStringContainsString( 'alt="Brand"', $html );
		$this->assertStringContainsString( '<a href="/">', $html );
		$this->assertStringContainsString( 'src="' . wp_get_attachment_image_url( $pale, 'full' ) . '"', $image( $stacked ) );
		$this->assertStringContainsString( 'wp-image-' . $pale, $image( $pale ), 'no light version: unchanged' );

		$this->with_surface( '#fafaf7' );
		$this->assertStringContainsString( 'wp-image-' . $stacked, $image( $stacked ) );
		$this->assertStringContainsString( 'wp-image-' . $logo, $image( $logo ) );
		remove_filter( 'leitvia_studio_dark_image', $pair, 10 );
	}
}
