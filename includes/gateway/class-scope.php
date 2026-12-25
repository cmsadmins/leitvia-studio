<?php
/**
 * What agents may see and change.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;

defined( 'ABSPATH' ) || exit;

/**
 * Post types, taxonomies and statuses open to the gateway. Private content, privacy requests, fonts, change packages,
 * orders, refunds and coupons are never in scope; customers are users, which no ability reads. Password protected
 * content is open only to users who may edit it, and no ability gives out or changes the password.
 */
final class Scope {

	/**
	 * Post types in scope besides the entry types of the content model.
	 */
	public const POST_TYPES = array(
		'post',
		'page',
		'attachment',
		'wp_block',
		'wp_template',
		'wp_template_part',
		'wp_navigation',
		'wp_global_styles',
		'leitvia_tokens',
	);

	/**
	 * Post types of WooCommerce in scope while it is active.
	 */
	public const COMMERCE_TYPES = array( 'product', 'product_variation' );

	/**
	 * Taxonomies whose terms agents may change while WooCommerce is active.
	 */
	public const TAXONOMIES = array( 'product_cat', 'product_tag' );

	/**
	 * Taxonomies of posts whose names and descriptions agents may change (leitvia/update-term), the intros of their
	 * archives.
	 */
	public const POST_TAXONOMIES = array( 'category', 'post_tag' );

	/**
	 * Statuses in scope. Token sets are always private and only readable with edit_theme_options, so private counts
	 * for them alone.
	 */
	public const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'inherit' );

	/**
	 * Post types in scope.
	 *
	 * @return list<string>
	 */
	public static function post_types(): array {
		$model   = array_values( array_filter( Registrar::post_types(), static fn( string $type ): bool => ! Registrar::is_repeater( $type ) ) );
		$default = array_merge( self::POST_TYPES, self::commerce() ? self::COMMERCE_TYPES : array(), $model, self::adopted() );
		/**
		 * Filters the post types open to the gateway. A filter can remove types and add types of the content model
		 * (repeaters included); other types and the blocked ones (privacy requests, fonts, change packages, orders) are
		 * dropped. Post types of other plugins come in through adoptedPostTypes of the content model.
		 *
		 * @param list<string> $post_types Post types.
		 */
		$filtered = (array) apply_filters( 'leitvia_studio_gateway_post_types', $default );
		$possible = array_merge( $default, Registrar::post_types() );
		return array_values( array_filter( array_unique( array_intersect( $possible, $filtered ) ), static fn( string $type ): bool => ! self::blocked( $type ) ) );
	}

	/**
	 * Post types of other plugins the content model adopts (Model::adopted()) that agents may read and change now, see
	 * closed_reason(); the type stays as its plugin registered it.
	 *
	 * @return list<string>
	 */
	public static function adopted(): array {
		return array_values( array_filter( Model::adopted(), static fn( string $type ): bool => '' === self::closed_reason( $type ) ) );
	}

	/**
	 * Why a post type of another plugin stays closed to agents though the content model adopts it, '' when it is open.
	 * It needs the REST API and a screen in the admin, so a person can see and correct what an agent changes; a type
	 * without pages of its own (public false), such as the products behind a block, is open too, see readable().
	 *
	 * @param string $type Post type.
	 */
	public static function closed_reason( string $type ): string {
		$object = get_post_type_object( $type );
		return match ( true ) {
			/* translators: %s: post type. */
			! $object => sprintf( __( 'No active plugin registers the post type %s.', 'leitvia-studio' ), $type ),
			Registrar::owns_post_type( $type ) || Registrar::is_repeater( $type ) || in_array( $type, array_merge( self::POST_TYPES, self::COMMERCE_TYPES ), true )
				/* translators: %s: post type. */
				=> sprintf( __( 'The post type %s needs no adoption.', 'leitvia-studio' ), $type ),
			self::blocked( $type )
				/* translators: %s: post type. */
				=> sprintf( __( 'The post type %s is never open to agents.', 'leitvia-studio' ), $type ),
			! $object->show_in_rest
				/* translators: %s: post type. */
				=> sprintf( __( 'Its plugin registers the post type %s without show_in_rest. The plugin has to change that; it cannot be opened from here.', 'leitvia-studio' ), $type ),
			! $object->show_ui
				/* translators: %s: post type. */
				=> sprintf( __( 'Its plugin registers the post type %s without a screen in the admin (show_ui), so a person could not correct a change.', 'leitvia-studio' ), $type ),
			default => '',
		};
	}

	/**
	 * Whether a post type is never in scope, whatever a filter says.
	 *
	 * @param string $post_type Post type.
	 */
	public static function blocked( string $post_type ): bool {
		return in_array( $post_type, array( 'user_request', 'leitvia_package', 'shop_coupon' ), true )
			|| str_starts_with( $post_type, 'wp_font_' )
			|| str_starts_with( $post_type, 'shop_order' );
	}

	/**
	 * Whether WooCommerce is active.
	 */
	public static function commerce(): bool {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Taxonomies in scope: POST_TAXONOMIES, TAXONOMIES while WooCommerce is active, plus taxonomies of the content model
	 * a filter adds.
	 *
	 * @return list<string>
	 */
	public static function taxonomies(): array {
		$default = array_merge( self::POST_TAXONOMIES, self::commerce() ? self::TAXONOMIES : array() );
		/**
		 * Filters the taxonomies whose terms agents may change through the pipeline. A filter can add taxonomies of the
		 * content model, for example the lines of an add-on whose terms carry an icon; any other taxonomy is dropped.
		 *
		 * @param list<string> $taxonomies Taxonomies.
		 */
		$filtered = (array) apply_filters( 'leitvia_studio_gateway_taxonomies', $default );
		return array_values( array_filter( array_unique( array_map( 'strval', $filtered ) ), static fn( string $taxonomy ): bool => in_array( $taxonomy, $default, true ) || Registrar::owns_taxonomy( $taxonomy ) ) );
	}

	/**
	 * Whether the term exists in a taxonomy in scope.
	 *
	 * @param int $term Term ID.
	 */
	public static function term_readable( int $term ): bool {
		$term = get_term( $term );
		return $term instanceof \WP_Term && in_array( $term->taxonomy, self::taxonomies(), true );
	}

	/**
	 * Whether the current user may read the post through the gateway: type and status in scope, and read_post granted,
	 * edit_post for a post behind a password. Core asks manage_privacy_options to read a draft of the privacy policy page, the draft every new
	 * site has; a user who may edit the pages of others reads it all the same and proposes changes, see Pipeline::before().
	 *
	 * @param \WP_Post|int $post Post or ID.
	 */
	public static function readable( \WP_Post|int $post ): bool {
		$post = get_post( $post );
		if ( ! $post || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return false;
		}
		if ( ! in_array( $post->post_status, self::statuses( $post->post_type ), true ) ) {
			return false;
		}
		// The password keeps visitors out, not the people who may edit the post anyway. An entry without a page of its own
		// is no public content either, whatever its status says.
		if ( '' !== $post->post_password || ( in_array( $post->post_type, self::adopted(), true ) && ! is_post_type_viewable( $post->post_type ) ) ) {
			return current_user_can( 'edit_post', $post->ID );
		}
		$privacy = 'page' === $post->post_type && (int) get_option( 'wp_page_for_privacy_policy' ) === $post->ID;
		return current_user_can( 'read_post', $post->ID ) || ( $privacy && current_user_can( 'edit_others_pages' ) );
	}

	/**
	 * Statuses in scope for a post type: private for token sets, STATUSES for the others.
	 *
	 * @param string $post_type Post type.
	 * @return list<string>
	 */
	public static function statuses( string $post_type ): array {
		return 'leitvia_tokens' === $post_type ? array( 'private' ) : self::STATUSES;
	}
}
