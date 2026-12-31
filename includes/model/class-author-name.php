<?php
/**
 * Public names of authors.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Model;

use LeitviaStudio\Gateway\Gateway;

defined( 'ABSPATH' ) || exit;

/**
 * No login name reaches visitors. Core fills the display name with the login, so a site nobody tuned shows it in the
 * byline, the author box, the feed and the structured data. Here a user whose display name is the login shows first and
 * last name, else the name of the site, as does every agent user; such a user has no author page either, since its
 * address would carry the login. Core also takes the slug of the author archive (user_nicename) from the login, so a
 * user whose slug is the login (exposes_login()) keeps the name but gets no author page and no link to it; the REST
 * answer, the users sitemap and the comment classes leave that slug out. A person sets the real name and the slug; no
 * ability touches users, leitvia/audit-site reports such a slug (leitvia/author-login).
 */
final class Author_Name {

	/**
	 * Registers the filters. Runs from Plugin::boot().
	 */
	public static function boot(): void {
		add_filter( 'get_the_author_display_name', array( self::class, 'meta' ), 10, 2 );
		add_filter( 'the_author', array( self::class, 'current' ) );
		add_filter( 'author_link', array( self::class, 'link' ), 10, 2 );
		add_filter( 'rest_prepare_user', array( self::class, 'rest' ), 10, 2 );
		add_filter( 'rest_user_query', array( self::class, 'rest_query' ) );
		add_action( 'template_redirect', array( self::class, 'close_archive' ), 1 );
		add_filter( 'render_block_core/post-author-name', array( self::class, 'unlink' ) );
		add_filter( 'render_block_core/post-author', array( self::class, 'unlink' ) );
		add_filter( 'the_author_posts_link', array( self::class, 'unlink' ) );
		add_filter( 'wp_sitemaps_users_query_args', array( self::class, 'sitemap' ) );
		add_filter( 'comment_class', array( self::class, 'comment_class' ), 10, 4 );
	}

	/**
	 * Whether the display name of a user would show the login, or the user is an agent. A name like the slug of the
	 * author archive shows it only where the slug is the login (exposes_login()): a slug of its own is a public name.
	 *
	 * @param \WP_User $user User.
	 */
	public static function hides( \WP_User $user ): bool {
		$name = strtolower( trim( $user->display_name ) );
		return in_array( Gateway::ROLE, (array) $user->roles, true ) || in_array( $name, array( '', strtolower( $user->user_login ) ), true )
			|| ( strtolower( $user->user_nicename ) === $name && self::exposes_login( $user ) );
	}

	/**
	 * Whether the slug of the author archive of a user is the login as core derives it (wp_insert_user()), so the
	 * address /author/<slug>/ would give the login away.
	 *
	 * @param \WP_User $user User.
	 */
	public static function exposes_login( \WP_User $user ): bool {
		$slug = (string) $user->user_nicename;
		return '' !== $slug && ( sanitize_title( mb_substr( (string) $user->user_login, 0, 50 ) ) === $slug || 0 === strcasecmp( (string) $user->user_login, $slug ) );
	}

	/**
	 * Whether a user has no author page: hides() or exposes_login().
	 *
	 * @param \WP_User $user User.
	 */
	public static function closed( \WP_User $user ): bool {
		return self::hides( $user ) || self::exposes_login( $user );
	}

	/**
	 * Name of a user for visitors, see the class description.
	 *
	 * @param int $user_id User ID.
	 */
	public static function of( int $user_id ): string {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return '';
		}
		if ( ! self::hides( $user ) ) {
			return $user->display_name;
		}
		$real = in_array( Gateway::ROLE, (array) $user->roles, true ) ? '' : trim( $user->first_name . ' ' . $user->last_name );
		/**
		 * Filters the name visitors see for an author without a display name of their own.
		 *
		 * @param string $name    First and last name, else the name of the site.
		 * @param int    $user_id User ID.
		 */
		return (string) apply_filters( 'leitvia_studio_public_author_name', '' !== $real ? $real : (string) get_bloginfo( 'name' ), $user_id );
	}

	/**
	 * Stored display name, for people and agents who work on the site.
	 *
	 * @param int $user_id User ID.
	 */
	public static function stored( int $user_id ): string {
		$user = get_userdata( $user_id );
		return $user ? $user->display_name : '';
	}

	/**
	 * Display name for get_the_author_meta(); screens of the admin keep the stored one. Runs on
	 * get_the_author_display_name.
	 *
	 * @param string    $value   Stored name.
	 * @param int|false $user_id User ID.
	 */
	public static function meta( $value, $user_id = 0 ): string {
		return is_admin() || ! $user_id ? (string) $value : self::of( (int) $user_id );
	}

	/**
	 * Name for get_the_author(), which reads the property of the current author. Runs on the_author.
	 *
	 * @param string|null $name Stored name.
	 */
	public static function current( $name ): string {
		global $authordata;
		return ! is_admin() && $authordata instanceof \WP_User ? self::of( $authordata->ID ) : (string) $name;
	}

	/**
	 * Address of an author: the home page for a user without a name of their own, '' (no link, see unlink()) for a
	 * user whose slug is the login. News\Schema::author_link() runs after it and puts a profile page or the page of the
	 * organization in place. Runs on author_link.
	 *
	 * @param string $link    Address.
	 * @param int    $user_id User ID.
	 */
	public static function link( $link, $user_id ): string {
		$user = get_userdata( (int) $user_id );
		if ( is_admin() || ! $user ) {
			return (string) $link;
		}
		if ( self::hides( $user ) ) {
			return home_url( '/' );
		}
		return self::exposes_login( $user ) ? '' : (string) $link;
	}

	/**
	 * A link without an address (an author without a page, link()) becomes its text: core prints the author link of
	 * core/post-author-name, core/post-author and the_author_posts_link() as it gets it. Runs on their output.
	 *
	 * @param mixed $html Markup.
	 */
	public static function unlink( $html ): string {
		return (string) preg_replace( '#<a\s+href=(?:""|\'\')[^>]*>(.*?)</a>#s', '$1', (string) $html );
	}

	/**
	 * The users sitemap of core lists no author without an author page (closed()). Runs on
	 * wp_sitemaps_users_query_args.
	 *
	 * @param mixed $args Query arguments of WP_User_Query.
	 * @return array<string, mixed>
	 */
	public static function sitemap( $args ): array {
		$args    = (array) $args;
		$authors = get_users( array( 'has_published_posts' => $args['has_published_posts'] ?? true ) );
		$closed  = array_map( static fn( \WP_User $user ): int => $user->ID, array_filter( $authors, array( self::class, 'closed' ) ) );
		if ( $closed ) {
			$args['exclude'] = array_merge( array_map( 'intval', (array) ( $args['exclude'] ?? array() ) ), array_values( $closed ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- WP_User_Query of the sitemap, a handful of user IDs, no posts query.
		}
		return $args;
	}

	/**
	 * A comment of a user without an author page (closed()) loses the class comment-author-<slug>, which carries the
	 * login. Runs on comment_class.
	 *
	 * @param mixed $classes    Classes.
	 * @param mixed $css_class  Extra classes asked for.
	 * @param mixed $comment_id Comment ID.
	 * @param mixed $comment    Comment.
	 * @return list<string>
	 */
	public static function comment_class( $classes, $css_class = '', $comment_id = 0, $comment = null ): array {
		$classes = array_values( (array) $classes );
		$user    = $comment instanceof \WP_Comment && $comment->user_id ? get_userdata( (int) $comment->user_id ) : false;
		if ( ! $user || ! self::closed( $user ) ) {
			return $classes;
		}
		return array_values( array_diff( $classes, array( 'comment-author-' . sanitize_html_class( $user->user_nicename, (string) $comment->user_id ) ) ) );
	}

	/**
	 * REST answer of a user for someone who may not list users, with no login in name, slug and link: a user without an
	 * author page (closed()) gets the public name, the slug author-<ID> and the author link, else the home page. Runs on
	 * rest_prepare_user.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_User          $user     User.
	 * @return \WP_REST_Response
	 */
	public static function rest( $response, $user ) {
		if ( self::closed( $user ) && ! current_user_can( 'list_users' ) ) {
			$data         = (array) $response->get_data();
			$link         = (string) get_author_posts_url( $user->ID );
			$data['name'] = self::of( $user->ID );
			$data['slug'] = 'author-' . $user->ID;
			$data['link'] = '' !== $link ? $link : home_url( '/' );
			$response->set_data( $data );
		}
		return $response;
	}

	/**
	 * The user list of the REST API, for someone who may not list users, confirms no login: a slug of a user without an
	 * author page (closed()) finds nobody, a search looks at the display name only, not at login and slug. Runs on
	 * rest_user_query.
	 *
	 * @param mixed $args Query arguments of WP_User_Query.
	 * @return array<string, mixed>
	 */
	public static function rest_query( $args ): array {
		$args = (array) $args;
		if ( current_user_can( 'list_users' ) ) {
			return $args;
		}
		if ( ! empty( $args['search'] ) ) {
			$args['search_columns'] = array( 'display_name' );
		}
		if ( ! empty( $args['nicename__in'] ) ) {
			$open                 = static function ( $slug ): bool {
				$user = get_user_by( 'slug', (string) $slug );
				return ! $user || ! self::closed( $user );
			};
			$args['nicename__in'] = array_values( array_filter( (array) $args['nicename__in'], $open ) );
			$args['include']      = $args['nicename__in'] ? ( $args['include'] ?? array() ) : array( 0 );
		}
		return $args;
	}

	/**
	 * An author page of a user without one (closed()) answers 404, before core redirects ?author=1 to the address with
	 * the login. Runs on template_redirect.
	 */
	public static function close_archive(): void {
		global $wp_query;
		$user = is_author() ? get_queried_object() : null;
		if ( $user instanceof \WP_User && self::closed( $user ) ) {
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}
}
