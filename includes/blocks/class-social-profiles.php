<?php
/**
 * Social profiles: social links without an address take the profile of the settings.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * A social link (core/social-link) without an address takes the profile of the same network from the setting
 * organization_same_as (Settings › Business › Profiles), so a footer with Instagram and Facebook links works as soon as
 * the profiles are set, and the profiles are kept in one place with the structured data. A link with an address keeps
 * it. Links without an address render nothing, as in core; a row of social links (core/social-links) without any link
 * left renders nothing either, instead of an empty list. Nothing is loaded from the networks.
 */
final class Social_Profiles {

	/**
	 * Hosts of a service of core/social-link whose host is not "<service>.com".
	 */
	const HOSTS = array(
		'bluesky'   => array( 'bsky.app' ),
		'facebook'  => array( 'facebook.com', 'fb.com' ),
		'google'    => array( 'google.com', 'g.page' ),
		'threads'   => array( 'threads.net', 'threads.com' ),
		'x'         => array( 'x.com', 'twitter.com' ),
		'youtube'   => array( 'youtube.com', 'youtu.be' ),
		'wordpress' => array( 'wordpress.com', 'wordpress.org' ),
	);

	/**
	 * Gives a social link without an address the profile of its network. Runs on render_block_data.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return array<string, mixed>
	 */
	public static function fill( array $block ): array {
		if ( 'core/social-link' !== ( $block['blockName'] ?? '' ) || '' !== trim( (string) ( $block['attrs']['url'] ?? '' ) ) ) {
			return $block;
		}
		$url = self::profile( (string) ( $block['attrs']['service'] ?? '' ), (array) leitvia_studio_setting( 'organization_same_as' ) );
		if ( '' !== $url ) {
			$block['attrs']['url'] = $url;
		}
		return $block;
	}

	/**
	 * The first profile address whose host belongs to the service, '' without one.
	 *
	 * @param string            $service  Service of core/social-link, such as instagram.
	 * @param array<int, mixed> $profiles Profile addresses.
	 */
	public static function profile( string $service, array $profiles ): string {
		if ( '' === $service ) {
			return '';
		}
		$hosts = self::HOSTS[ $service ] ?? array( $service . '.com' );
		foreach ( $profiles as $url ) {
			$host = is_string( $url ) ? strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) : '';
			foreach ( $hosts as $own ) {
				if ( '' !== $host && ( $host === $own || str_ends_with( $host, '.' . $own ) ) ) {
					return $url;
				}
			}
		}
		return '';
	}

	/**
	 * A row of social links without a link renders nothing. Runs on render_block_core/social-links.
	 *
	 * @param string $html Rendered block.
	 */
	public static function drop_empty( string $html ): string {
		return str_contains( $html, '<li' ) ? $html : '';
	}
}
