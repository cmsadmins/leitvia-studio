<?php
/**
 * Brand, maker and links of Studio in one place.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio;

defined( 'ABSPATH' ) || exit;

/**
 * The product name, menu title, logo, maker and links Studio shows to people: admin menu, screen titles, the help tab,
 * block and ability categories, the MCP server, doc and pricing links and the texts agents pass on. The filter
 * leitvia_studio_brand changes them (Leitvia Pro sets the agency brand there); slugs, ability names and the text domain
 * never change. leitvia_studio_brand() returns the same.
 */
final class Brand {

	/**
	 * Brand after the filter, cleaned: strings only, empty name falls back, URLs escaped.
	 *
	 * @return array{name: string, menu_title: string, logo_url: string, support_url: string, vendor: string, vendor_url: string, account_url: string, product_url: string, demo_url: string}
	 */
	public static function get(): array {
		$default = array(
			'name'        => __( 'Leitvia Studio', 'leitvia-studio' ),
			'menu_title'  => '',
			'logo_url'    => '',
			'support_url' => '',
			'vendor'      => 'CMS ADMINS',
			'vendor_url'  => 'https://www.cms-admins.de/',
			'account_url' => 'https://leitvia.com/account/',
			'product_url' => 'https://leitvia.com/',
			'demo_url'    => 'https://demo.leitvia.com/',
		);

		/**
		 * Filters the brand Studio shows to people.
		 *
		 * @param array $brand {
		 *     @type string $name        Product name, default "Leitvia Studio".
		 *     @type string $menu_title  Title of the admin menu, '' for the name.
		 *     @type string $logo_url    URL of a logo image, '' for the Leitvia mark.
		 *     @type string $support_url Link for help, '' for none.
		 *     @type string $vendor      Name of the maker.
		 *     @type string $vendor_url  Website of the maker.
		 *     @type string $account_url Account page of the product.
		 *     @type string $product_url Website of the product with trailing slash; doc and pricing paths follow it.
		 *     @type string $demo_url    Address of the demos with trailing slash.
		 * }
		 */
		$brand = (array) apply_filters( 'leitvia_studio_brand', $default );
		$brand = array_map( static fn( $value ): string => is_string( $value ) ? trim( $value ) : '', array_intersect_key( $brand + $default, $default ) );
		if ( '' === $brand['name'] ) {
			$brand['name'] = $default['name'];
		}
		if ( '' === $brand['menu_title'] ) {
			$brand['menu_title'] = $brand['name'];
		}
		if ( '' === $brand['vendor'] ) {
			$brand['vendor'] = $default['vendor'];
		}
		foreach ( array( 'logo_url', 'support_url', 'vendor_url', 'account_url', 'product_url', 'demo_url' ) as $key ) {
			$brand[ $key ] = esc_url_raw( $brand[ $key ] );
		}
		foreach ( array( 'product_url', 'demo_url' ) as $key ) {
			$brand[ $key ] = '' === $brand[ $key ] ? $default[ $key ] : trailingslashit( $brand[ $key ] );
		}
		return $brand;
	}
}
