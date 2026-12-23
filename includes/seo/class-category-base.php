<?php
/**
 * Category addresses without a base.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * With the setting category_no_base (leitvia/set-permalinks with category_base "/") a category archive answers at
 * /<parent>/<child>/ instead of /category/<parent>/<child>/, as on many migrated sites whose SEO plugin dropped the
 * base. The option category_base of WordPress stays empty: links lose the base, every category path gets its rules
 * (archive, /page/N/, feed) before the rules of pages and posts, and an old address under the base leads there with
 * 301. The rules follow on the next request after a category is created, edited or deleted. A published page with the
 * same path as a category wins its bare address; leitvia/set-permalinks names such collisions in its notice. Inactive
 * without pretty permalinks and while Rank Math or Yoast SEO strips the base themselves.
 */
final class Category_Base {

	/**
	 * Whether category addresses go without a base on this request.
	 */
	public static function active(): bool {
		return leitvia_studio_setting( 'category_no_base' ) && get_option( 'permalink_structure' ) && ! self::stripped_by_seo_plugin();
	}

	/**
	 * Whether an active SEO plugin removes the category base itself (Rank Math strip_category_base, Yoast SEO
	 * stripcategorybase, SEOPress seopress_advanced_advanced_category_url), so a request never meets two.
	 */
	private static function stripped_by_seo_plugin(): bool {
		if ( ! leitvia_studio_seo_plugin_active() ) {
			return false;
		}
		$rank_math = get_option( 'rank-math-options-general' );
		$yoast     = get_option( 'wpseo_titles' );
		$seopress  = get_option( 'seopress_advanced_option_name' );
		return ( is_array( $rank_math ) && 'on' === ( $rank_math['strip_category_base'] ?? '' ) )
			|| ( is_array( $yoast ) && ! empty( $yoast['stripcategorybase'] ) )
			|| ( is_array( $seopress ) && ! empty( $seopress['seopress_advanced_advanced_category_url'] ) );
	}

	/**
	 * The base of category addresses WordPress builds, such as category or news/category, '' without permalinks.
	 */
	private static function base(): string {
		global $wp_rewrite;
		$struct = $wp_rewrite instanceof \WP_Rewrite ? (string) $wp_rewrite->get_extra_permastruct( 'category' ) : '';
		return trim( str_replace( '%category%', '', $struct ), '/' );
	}

	/**
	 * The path of every category, such as travel and travel/tests, by term ID.
	 *
	 * @return array<int, string>
	 */
	public static function paths(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$by_id = array();
		foreach ( $terms as $term ) {
			$by_id[ $term->term_id ] = $term;
		}
		$paths = array();
		foreach ( $by_id as $id => $term ) {
			$slugs = array( $term->slug );
			$seen  = array( $id => true );
			for ( $at = $term->parent; $at && isset( $by_id[ $at ] ) && ! isset( $seen[ $at ] ); $at = $by_id[ $at ]->parent ) {
				$seen[ $at ] = true;
				array_unshift( $slugs, $by_id[ $at ]->slug );
			}
			$paths[ $id ] = implode( '/', $slugs );
		}
		return $paths;
	}

	/**
	 * Category paths that a published page holds too; the page wins the bare address.
	 *
	 * @return list<string>
	 */
	public static function collisions(): array {
		return array_values( array_filter( self::paths(), array( self::class, 'page_holds' ) ) );
	}

	/**
	 * Whether a published page has this path.
	 *
	 * @param string $path Path without slashes around it.
	 */
	private static function page_holds( string $path ): bool {
		$page = get_page_by_path( $path );
		return $page instanceof \WP_Post && 'publish' === $page->post_status;
	}

	/**
	 * Filter term_link: a category link without its base.
	 *
	 * @param mixed $link     Link.
	 * @param mixed $term     Term.
	 * @param mixed $taxonomy Taxonomy.
	 * @return mixed
	 */
	public static function link( $link, $term, $taxonomy ) {
		$base = 'category' === $taxonomy && is_string( $link ) && self::active() ? self::base() : '';
		$from = home_url( '/' . $base . '/' );
		return '' !== $base && str_starts_with( $link, $from ) ? home_url( '/' ) . substr( $link, strlen( $from ) ) : $link;
	}

	/**
	 * Filter category_rewrite_rules: rules per category path (feed, page N, archive) before the rules under the base,
	 * which stay for the redirect of old addresses.
	 *
	 * @param mixed $rules Rules of the category permastruct.
	 * @return mixed
	 */
	public static function rules( $rules ) {
		if ( ! is_array( $rules ) || ! self::active() ) {
			return $rules;
		}
		global $wp_rewrite;
		$feeds = implode( '|', (array) $wp_rewrite->feeds );
		$own   = array();
		foreach ( self::paths() as $path ) {
			// WordPress decodes the query of a rule (parse_str) and looks the term up with sanitize_title(), which turns
			// a decoded ä into a: the slug as stored (reise%c3%a4, from an imported database) only survives encoded once
			// more. A browser sends the escapes in uppercase, which WordPress also tries decoded: a slug with escapes gets
			// the rules of its decoded form too.
			$name = rawurlencode( $path );
			foreach ( array_unique( array( $path, rawurldecode( $path ) ) ) as $form ) {
				$quoted = preg_quote( $form, '#' );
				$own[ $quoted . '/(?:' . $wp_rewrite->feed_base . '/)?(' . $feeds . ')/?$' ] = 'index.php?category_name=' . $name . '&feed=$matches[1]';
				$own[ $quoted . '/' . $wp_rewrite->pagination_base . '/?([0-9]{1,})/?$' ]    = 'index.php?category_name=' . $name . '&paged=$matches[1]';
				$own[ $quoted . '/?$' ] = 'index.php?category_name=' . $name;
			}
		}
		return $own + $rules;
	}

	/**
	 * Filter request: the bare address of a category that a published page holds too shows the page.
	 *
	 * @param mixed $vars Query variables.
	 * @return mixed
	 */
	public static function prefer_page( $vars ) {
		global $wp;
		$name = is_array( $vars ) && isset( $vars['category_name'] ) && 1 === count( $vars ) ? (string) $vars['category_name'] : '';
		$rule = $wp instanceof \WP ? (string) $wp->matched_rule : '';
		// The rule of a slug with escapes (reise%c3%a4) and the one of its decoded form both name the bare address.
		if ( '' === $name || ! self::active() || preg_quote( rawurldecode( $name ), '#' ) . '/?$' !== rawurldecode( $rule ) || ! self::page_holds( $name ) ) {
			return $vars;
		}
		return array( 'pagename' => $name );
	}

	/**
	 * A request of a category under the old base (/category/travel/page/2/) leads to its address without the base with
	 * 301. Runs on template_redirect, priority 0.
	 */
	public static function maybe_redirect(): void {
		if ( ! is_category() || ! self::active() ) {
			return;
		}
		$base = self::base();
		$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Compared only.
		$old  = (string) wp_parse_url( home_url( '/' . $base . '/' ), PHP_URL_PATH );
		$term = get_queried_object();
		if ( '' === $base || ! str_starts_with( $path, $old ) || ! $term instanceof \WP_Term ) {
			return;
		}
		global $wp_rewrite;
		$feed  = (string) get_query_var( 'feed' );
		$paged = (int) get_query_var( 'paged' );
		$to    = '' !== $feed ? get_term_feed_link( $term->term_id, 'category', $feed ) : get_term_link( $term );
		if ( ! is_string( $to ) || '' === $to ) {
			return;
		}
		if ( '' === $feed && $paged > 1 ) {
			$to = trailingslashit( $to ) . user_trailingslashit( $wp_rewrite->pagination_base . '/' . $paged, 'paged' );
		}
		// A category whose own path starts with the base (slug category) is already at its address: no loop.
		if ( strtolower( rawurldecode( (string) wp_parse_url( $to, PHP_URL_PATH ) ) ) === strtolower( rawurldecode( $path ) ) ) {
			return;
		}
		$query = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_QUERY ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Passed on to the same site.
		wp_safe_redirect( $to . ( '' !== $query ? '?' . $query : '' ), 301, 'Leitvia Studio' );
		exit;
	}

	/**
	 * A category was created, edited or deleted: the rules are rebuilt on the next request, as after Settings,
	 * Permalinks. Runs on created_category, edited_category and delete_category.
	 */
	public static function forget_rules(): void {
		if ( self::active() ) {
			delete_option( 'rewrite_rules' );
		}
	}

	/**
	 * The Studio settings changed: the rules are rebuilt on the next request when category_no_base changed. Runs on
	 * update_option of the settings.
	 *
	 * @param mixed $old_value Old value.
	 * @param mixed $value     New value.
	 */
	public static function setting_changed( $old_value, $value ): void {
		$before = is_array( $old_value ) && ! empty( $old_value['category_no_base'] );
		$after  = is_array( $value ) && ! empty( $value['category_no_base'] );
		if ( $before !== $after ) {
			delete_option( 'rewrite_rules' );
		}
	}
}
