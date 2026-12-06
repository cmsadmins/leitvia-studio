<?php
/**
 * Links to the documentation.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Doc links of the settings point to the German docs for German locales and to the English ones otherwise.
 */
final class Docs {

	/**
	 * Full URL of a doc page.
	 *
	 * @param string      $path   Path below /docs/, with or without trailing slash, optionally with #anchor.
	 * @param string|null $locale Locale such as de_DE; the locale of the current user by default.
	 */
	public static function url( string $path, ?string $locale = null ): string {
		$locale                = $locale ?? get_user_locale();
		list( $page, $anchor ) = array_pad( explode( '#', $path, 2 ), 2, '' );
		$url                   = leitvia_studio_brand()['product_url'] . ( str_starts_with( $locale, 'de' ) ? 'de/' : '' ) . 'docs/' . trailingslashit( ltrim( $page, '/' ) ) . ( '' === $anchor ? '' : '#' . $anchor );
		/**
		 * Filters a doc URL.
		 *
		 * @param string $url    URL.
		 * @param string $path   Path as given.
		 * @param string $locale Locale used.
		 */
		return (string) apply_filters( 'leitvia_studio_doc_url', $url, $path, $locale );
	}
}
