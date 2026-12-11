<?php
/**
 * Social links take the profiles of the settings.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Admin\Settings;
use LeitviaStudio\Blocks\Social_Profiles;

/**
 * A social link without an address shows the profile of its network from organization_same_as; a row without any
 * profile renders nothing.
 */
class Test_Social_Profiles extends WP_UnitTestCase {

	/**
	 * Drops the saved settings.
	 */
	public function tear_down(): void {
		delete_option( Settings::OPTION );
		parent::tear_down();
	}

	/**
	 * Row of social links for Instagram, Facebook and Mastodon, without addresses unless given.
	 *
	 * @param string $instagram Address of the Instagram link.
	 */
	private static function row( string $instagram = '' ): string {
		$link = static fn( string $service, string $url = '' ): string => '<!-- wp:social-link ' . wp_json_encode(
			array_filter(
				array(
					'url'     => $url,
					'service' => $service,
				)
			)
		) . ' /-->';
		return do_blocks( '<!-- wp:social-links --><ul class="wp-block-social-links">' . $link( 'instagram', $instagram ) . $link( 'facebook' ) . $link( 'mastodon' ) . '</ul><!-- /wp:social-links -->' );
	}

	/**
	 * Profiles match their network by host, also with www or a language subdomain; a link with an address keeps it.
	 */
	public function test_links_take_the_profiles_of_their_network(): void {
		update_option( Settings::OPTION, array( 'organization_same_as' => array( 'https://example.org/larkspoon', 'https://de-de.facebook.com/larkspoon', 'https://www.instagram.com/larkspoon/' ) ) + Settings::DEFAULTS );
		$html = self::row();
		$this->assertStringContainsString( 'href="https://www.instagram.com/larkspoon/"', $html );
		$this->assertStringContainsString( 'href="https://de-de.facebook.com/larkspoon"', $html );
		$this->assertSame( 2, substr_count( $html, '<li' ), 'Mastodon has no profile, so no link' );
		$this->assertStringContainsString( 'href="https://instagram.com/own"', self::row( 'https://instagram.com/own' ), 'an address of the link stays' );
		$this->assertSame( 'https://x.com/larkspoon', Social_Profiles::profile( 'x', array( 'https://notx.com/a', 'https://x.com/larkspoon' ) ) );
	}

	/**
	 * Without profiles the row renders nothing instead of an empty list.
	 */
	public function test_row_without_profiles_renders_nothing(): void {
		delete_option( Settings::OPTION );
		$this->assertSame( '', trim( self::row() ) );
	}
}
