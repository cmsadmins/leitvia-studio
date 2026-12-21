<?php
/**
 * Stand-in for the part of the Polylang API Leitvia Studio calls, for the tests that load it (require_once). Every
 * function reads the global leitvia_studio_test_pll (language per post, translation groups, current and default language);
 * unset, it behaves like Polylang without languages. The languages come from the global leitvia_test_languages and
 * the translated types from leitvia_test_translated (posts and pages by default), as the stand-ins of other tests
 * read them.
 *
 * @package LeitviaStudio
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- The function names of Polylang.

if ( ! function_exists( 'pll_languages_list' ) ) {
	/**
	 * Language slugs.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return list<string>
	 */
	function pll_languages_list( array $args = array() ): array {
		unset( $args );
		return (array) ( $GLOBALS['leitvia_test_languages'] ?? array() );
	}
}

if ( ! function_exists( 'pll_is_translated_post_type' ) ) {
	/**
	 * Whether the post type, or every one of a list, is translated.
	 *
	 * @param string|array<string> $post_type Post type or list.
	 */
	function pll_is_translated_post_type( $post_type ): bool {
		return array() === array_diff( (array) $post_type, (array) ( $GLOBALS['leitvia_test_translated'] ?? array( 'post', 'page' ) ) );
	}
}

if ( ! function_exists( 'pll_get_post_language' ) ) {
	/**
	 * Slug of the language of a post, false without one or for another field.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $field   Field.
	 * @return string|false
	 */
	function pll_get_post_language( $post_id, $field = 'slug' ) {
		return 'slug' === $field ? ( $GLOBALS['leitvia_studio_test_pll']['post'][ (int) $post_id ] ?? false ) : false;
	}

	/**
	 * Sets the language of a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language slug.
	 */
	function pll_set_post_language( $post_id, $lang ): void {
		$GLOBALS['leitvia_studio_test_pll']['post'][ (int) $post_id ] = (string) $lang;
	}

	/**
	 * Translations of a post, itself included, by language slug.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, int>
	 */
	function pll_get_post_translations( $post_id ): array {
		$lang = pll_get_post_language( $post_id );
		return false === $lang ? array() : (array) ( $GLOBALS['leitvia_studio_test_pll']['groups'][ (int) $post_id ] ?? array( $lang => (int) $post_id ) );
	}

	/**
	 * Saves a translation group: the group of the first post loses the posts left out, posts in another language than
	 * their key drop out, as in Polylang.
	 *
	 * @param array<string, int> $arr Post IDs by language slug.
	 */
	function pll_save_post_translations( $arr ): void {
		$first = (int) reset( $arr );
		foreach ( pll_get_post_translations( $first ) as $lang => $id ) {
			if ( ! in_array( $id, $arr, true ) ) {
				$GLOBALS['leitvia_studio_test_pll']['groups'][ $id ] = array( $lang => $id );
			}
		}
		$arr = array_filter( $arr, static fn( $id, $lang ): bool => pll_get_post_language( $id ) === $lang, ARRAY_FILTER_USE_BOTH );
		foreach ( $arr as $id ) {
			$GLOBALS['leitvia_studio_test_pll']['groups'][ (int) $id ] = $arr;
		}
	}

	/**
	 * Translation of a post in a language, 0 without one.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language slug, the current one when empty.
	 */
	function pll_get_post( $post_id, $lang = '' ): int {
		$lang = '' === $lang ? (string) pll_current_language() : $lang;
		return (int) ( pll_get_post_translations( $post_id )[ $lang ] ?? 0 );
	}

	/**
	 * Slug or locale of the current language, false without one or for another field.
	 *
	 * @param string $field Field.
	 * @return string|false
	 */
	function pll_current_language( $field = 'slug' ) {
		return in_array( $field, array( 'slug', 'locale' ), true ) ? ( $GLOBALS['leitvia_studio_test_pll'][ 'slug' === $field ? 'current' : 'locale' ] ?? false ) : false;
	}

	/**
	 * Slug of the default language, false without languages.
	 *
	 * @return string|false
	 */
	function pll_default_language() {
		return $GLOBALS['leitvia_studio_test_pll']['default'] ?? false;
	}
}

if ( ! function_exists( 'PLL' ) ) {
	/**
	 * The Polylang object: share_post_slug is set while the global asks for slugs shared across languages, as Polylang
	 * Pro does.
	 *
	 * @return object
	 */
	function PLL(): object { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid -- The function name of Polylang.
		return (object) ( empty( $GLOBALS['leitvia_studio_test_pll']['share'] ) ? array() : array( 'share_post_slug' => true ) );
	}
}
