<?php
/**
 * Front-end preview of a token set on any page of the site.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Tokens;

defined( 'ABSPATH' ) || exit;

/**
 * ?leitvia_token_preview=<set ID>&leitvia_preview_key=<expiry>-<user ID>-<signature> renders any front-end address
 * with the token set laid over the global styles for this request only, as an activation would (colors, fonts and
 * their faces, sizes, widths, the inverse style). Nothing is saved; other visitors and other requests see the site as
 * it is. The key is an HMAC of set, expiry, user and site with a salt of the site, issued by url() to a user with
 * edit_theme_options and valid for at most a day. It works without a session, so an agent or a screenshot tool can
 * open it; it stops working when it expires, when the user loses edit_theme_options or when the set no longer passes
 * the checks. The page carries noindex, no-cache headers and DONOTCACHEPAGE, and links on it lead back to the site.
 *
 * The same key opens an unpublished post: ?leitvia_post_preview=<post ID>&leitvia_preview_key=… (post_url()) shows a
 * draft, pending or scheduled post at its address as visitors would see it once published, to someone without a login
 * such as the customer, while the user who got the key may still edit the post. Nothing is published.
 */
final class Set_Preview {

	public const ARG = 'leitvia_token_preview';

	public const KEY = 'leitvia_preview_key';

	public const POST_ARG = 'leitvia_post_preview';

	/**
	 * Statuses of a post the preview of a post shows; a published post needs none.
	 */
	private const UNPUBLISHED = array( 'draft', 'pending', 'future' );

	/**
	 * ID of the post this request previews, false before the first look, 0 for none.
	 *
	 * @var int|false
	 */
	private static $post = false;

	public const TTL = HOUR_IN_SECONDS;

	public const MAX_TTL = DAY_IN_SECONDS;

	/**
	 * Settings and document of the requested set, false before the first look, null when the request has none.
	 *
	 * @var array{settings: array<string, mixed>, doc: array<string, mixed>}|null|false
	 */
	private static $requested = false;

	/**
	 * Hooks of the preview. Runs from Plugin.
	 */
	public static function boot(): void {
		add_action( 'parse_request', array( self::class, 'prime' ), PHP_INT_MAX );
		add_filter( 'wp_theme_json_data_user', array( self::class, 'apply' ), 15 );
		add_filter( 'wp_headers', array( self::class, 'headers' ), 5 );
		add_filter( 'wp_robots', array( self::class, 'robots' ) );
		add_filter( 'posts_results', array( self::class, 'show_post' ), 10, 2 );
	}

	/**
	 * Signed preview address of a set for the current user and its expiry, null when the user may not edit theme
	 * options.
	 *
	 * @param int    $set  Token set ID.
	 * @param string $path Path of an address of the site such as /about/, '' for the front page.
	 * @param int    $ttl  Seconds the address stays valid, at most MAX_TTL.
	 * @return array{url: string, expires: int}|null
	 */
	public static function url( int $set, string $path = '', int $ttl = self::TTL ): ?array {
		$user = get_current_user_id();
		if ( ! $user || ! current_user_can( 'edit_theme_options' ) ) {
			return null;
		}
		$expires = time() + max( 60, min( $ttl, self::MAX_TTL ) );
		$base    = home_url( '/' . ltrim( $path, '/' ) );
		return array(
			'url'     => add_query_arg(
				array(
					self::ARG => $set,
					self::KEY => $expires . '-' . $user . '-' . self::sign( $set, $expires, $user ),
				),
				$base
			),
			'expires' => $expires,
		);
	}

	/**
	 * Signed preview address of an unpublished post for the current user, valid for MAX_TTL, null when the post is
	 * published (its address is the preview), not viewable on the front end, or the user may not edit it.
	 *
	 * @param int $post Post ID.
	 * @return array{url: string, expires: int}|null
	 */
	public static function post_url( int $post ): ?array {
		$user = get_current_user_id();
		$type = (string) get_post_type( $post );
		if ( ! $user || '' === $type || ! is_post_type_viewable( $type ) || ! in_array( get_post_status( $post ), self::UNPUBLISHED, true ) || ! current_user_can( 'edit_post', $post ) ) {
			return null;
		}
		$expires = time() + self::MAX_TTL;
		// The plain address finds an unpublished post by its ID, which a pretty permalink of a draft cannot.
		$args = 'post' === $type ? array( 'p' => $post ) : array(
			'post_type' => $type,
			'p'         => $post,
		);
		$base = add_query_arg( 'page' === $type ? array( 'page_id' => $post ) : $args, home_url( '/' ) );
		return array(
			'url'     => add_query_arg(
				array(
					self::POST_ARG => $post,
					self::KEY      => $expires . '-' . $user . '-' . self::sign( $post, $expires, $user, self::POST_ARG ),
				),
				$base
			),
			'expires' => $expires,
		);
	}

	/**
	 * ID of the post this front-end request previews with a valid key, 0 for none: the key is well formed, not expired,
	 * signed for this post, user and site, and its user may still edit the post. Checked once per request.
	 */
	public static function post_requested(): int {
		if ( false !== self::$post ) {
			return self::$post;
		}
		self::$post = 0;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The signed key stands in for a nonce.
		if ( is_admin() || ! isset( $_GET[ self::POST_ARG ], $_GET[ self::KEY ] ) || ! is_string( $_GET[ self::POST_ARG ] ) || ! is_string( $_GET[ self::KEY ] ) || wp_is_serving_rest_request() ) {
			return 0;
		}
		$post = absint( $_GET[ self::POST_ARG ] );
		$key  = sanitize_text_field( wp_unslash( $_GET[ self::KEY ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$user       = self::key_user( $post, $key, self::POST_ARG );
		self::$post = $user && user_can( $user, 'edit_post', $post ) ? $post : 0;
		return self::$post;
	}

	/**
	 * Shows the previewed post to a visitor without a login: the main query found it, core would hide it as not
	 * published, so the copy of this request reads as published. Nothing is saved. Filter posts_results.
	 *
	 * @param \WP_Post[]|mixed $posts Posts found.
	 * @param \WP_Query        $query Query.
	 * @return \WP_Post[]|mixed
	 */
	public static function show_post( $posts, \WP_Query $query ) {
		if ( ! is_array( $posts ) || 1 !== count( $posts ) || ! $query->is_main_query() || ! $query->is_singular() ) {
			return $posts;
		}
		$post = $posts[0];
		if ( ! $post instanceof \WP_Post || ! self::post_requested() || self::post_requested() !== $post->ID || ! in_array( $post->post_status, self::UNPUBLISHED, true ) ) {
			return $posts;
		}
		$copy              = clone $post;
		$copy->post_status = 'publish';
		return array( $copy );
	}

	/**
	 * Checks the request once it is parsed and, for a valid preview, sets DONOTCACHEPAGE for page cache plugins and
	 * empties the theme.json caches of the request, so global styles resolved before (or while the set was checked) get
	 * the set. Runs on parse_request, last.
	 */
	public static function prime(): void {
		if ( self::post_requested() && ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Constant of page cache plugins.
		}
		if ( self::requested() ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Constant of page cache plugins.
			}
			\WP_Theme_JSON_Resolver::clean_cached_data();
			wp_clean_theme_json_cache();
			Compiler::forget_weak();
		}
	}

	/**
	 * Lays the requested set over the user data, like Compiler::styles() does for an activation. Filter
	 * wp_theme_json_data_user, priority 15; overlays stay off during a preview (Overlays::applies()).
	 *
	 * @param \WP_Theme_JSON_Data $data User theme.json data.
	 * @return \WP_Theme_JSON_Data
	 */
	public static function apply( \WP_Theme_JSON_Data $data ): \WP_Theme_JSON_Data {
		// Before prime() the request is unchecked: checking here would resolve global styles inside this filter.
		$set = false === self::$requested ? null : self::$requested;
		// Checked again here: a request checked during parse_request may not have been known as REST yet.
		if ( ! $set || is_admin() || wp_is_serving_rest_request() ) {
			return $data;
		}
		return new \WP_Theme_JSON_Data( Compiler::inverse( Compiler::lay_over( $data->get_data(), $set['settings'] ), $set['doc'] ), 'custom' );
	}

	/**
	 * No-cache headers, noindex and no referrer during a preview. Filter wp_headers, before Overlays::headers(), which
	 * leaves a Cache-Control header alone. A shared cache that ignores both the query string and no-store (a CDN rule
	 * "cache everything, ignore query string") could still keep the page; such a rule breaks every preview of WordPress.
	 *
	 * @param array<string, string> $headers Response headers.
	 * @return array<string, string>
	 */
	public static function headers( array $headers ): array {
		if ( ! self::requested() && ! self::post_requested() ) {
			return $headers;
		}
		// The key in the address must not travel to other sites in the Referer header.
		return array_merge(
			$headers,
			array_filter( wp_get_nocache_headers() ),
			array(
				'X-Robots-Tag'    => 'noindex',
				'Referrer-Policy' => 'no-referrer',
			)
		);
	}

	/**
	 * Adds noindex during a preview. Filter wp_robots.
	 *
	 * @param array<string, bool|string> $robots Directives.
	 * @return array<string, bool|string>
	 */
	public static function robots( array $robots ): array {
		return self::requested() || self::post_requested() ? wp_robots_no_robots( $robots ) : $robots;
	}

	/**
	 * Whether this request is a valid preview, see requested().
	 */
	public static function active(): bool {
		return null !== self::requested();
	}

	/**
	 * Settings and document of the set this front-end request previews, null when it previews none or the key does
	 * not hold. Checked once per request.
	 *
	 * @return array{settings: array<string, mixed>, doc: array<string, mixed>}|null
	 */
	public static function requested(): ?array {
		if ( false !== self::$requested ) {
			return self::$requested;
		}
		self::$requested = null;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The signed key stands in for a nonce.
		if ( is_admin() || ! isset( $_GET[ self::ARG ], $_GET[ self::KEY ] ) || ! is_string( $_GET[ self::ARG ] ) || ! is_string( $_GET[ self::KEY ] ) || wp_is_serving_rest_request() ) {
			return null;
		}
		$set = absint( $_GET[ self::ARG ] );
		$key = sanitize_text_field( wp_unslash( $_GET[ self::KEY ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		self::$requested = self::check( $set, $key );
		return self::$requested;
	}

	/**
	 * Settings and document of a set for a key, null when the key is malformed, expired, issued too far ahead, signed
	 * for another set, user or site, or its user may no longer edit theme options, or when the set is no saved set that
	 * passes the checks.
	 *
	 * @param int    $set Token set ID.
	 * @param string $key Key from url().
	 * @return array{settings: array<string, mixed>, doc: array<string, mixed>}|null
	 */
	public static function check( int $set, string $key ): ?array {
		$user = self::key_user( $set, $key );
		if ( ! $user || ! user_can( $user, 'edit_theme_options' ) || Token_Sets::POST_TYPE !== get_post_type( $set ) || 'private' !== get_post_status( $set ) ) {
			return null;
		}
		$doc = Compiler::document( $set );
		if ( is_wp_error( $doc ) || true !== Token_Sets::validate( (string) get_post_meta( $set, Token_Sets::META, true ) ) ) {
			return null;
		}
		$settings = Dtcg::to_settings( $doc, leitvia_studio_contract() );
		return is_array( $settings ) ? array(
			'settings' => $settings,
			'doc'      => $doc,
		) : null;
	}

	/**
	 * Forgets the request state, for tests that check several requests in one process.
	 */
	public static function forget(): void {
		self::$requested = false;
		self::$post      = false;
	}

	/**
	 * User of a key from url() or post_url(), 0 when the key is malformed, expired, issued too far ahead or signed for
	 * another object, kind, user or site.
	 *
	 * @param int    $id  Token set or post ID.
	 * @param string $key Key.
	 * @param string $arg ARG for a token set, POST_ARG for a post.
	 */
	private static function key_user( int $id, string $key, string $arg = self::ARG ): int {
		if ( ! $id || ! preg_match( '/^([1-9]\d{0,11})-([1-9]\d{0,19})-([a-f0-9]{64})$/D', $key, $match ) ) {
			return 0;
		}
		list( , $expires, $user, $signature ) = $match;
		$now                                  = time();
		if ( (int) $expires < $now || (int) $expires > $now + self::MAX_TTL || ! hash_equals( self::sign( $id, (int) $expires, (int) $user, $arg ), $signature ) ) {
			return 0;
		}
		return (int) $user;
	}

	/**
	 * Signature of a key: HMAC-SHA256 over kind, set or post, expiry, user and site.
	 *
	 * @param int    $set     Token set or post ID.
	 * @param int    $expires Expiry, Unix time.
	 * @param int    $user    User ID.
	 * @param string $arg     ARG for a token set, POST_ARG for a post.
	 */
	private static function sign( int $set, int $expires, int $user, string $arg = self::ARG ): string {
		return hash_hmac( 'sha256', implode( '|', array( $arg, $set, $expires, $user, get_current_blog_id() ) ), wp_salt( 'nonce' ) );
	}
}
