<?php
/**
 * Languages and translations of posts, pages and entries in Polylang.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Model;

use LeitviaStudio\Gateway\Block_Edit;
use LeitviaStudio\Gateway\Scope;

defined( 'ABSPATH' ) || exit;

/**
 * With Polylang every type of the content model with pages of its own is translated like posts and pages: its
 * entries get a language and translations, their pages hreflang and a language menu that leads to the sister. Entries
 * from before get the default language once (settle()). The state of a post holds its translations as
 * translations, the ID of the post in each language with the post itself; abilities read and write it, change packages
 * and rollbacks carry it. Without Polylang nothing changes.
 */
final class Languages {

	/**
	 * Option with the signature of the types settle() gave a language to, so it runs once per set of types.
	 */
	public const OPTION = 'leitvia_studio_translated_types';

	/**
	 * Entries settle() gives a language per request.
	 */
	private const BATCH = 500;

	/**
	 * Adds the types of the content model with pages of their own to the types Polylang translates; the settings of
	 * Polylang show them as set by a plugin. A site that keeps a type in one language removes it again with its own
	 * filter at a later priority. Runs on pll_get_post_types.
	 *
	 * @param mixed $types       Post types by name.
	 * @param mixed $is_settings Whether Polylang lists the types for its settings.
	 * @return mixed
	 */
	public static function post_types( $types, $is_settings ) {
		if ( ! is_array( $types ) || $is_settings ) {
			return $types;
		}
		foreach ( self::own_types() as $type ) {
			$types[ $type ] = $type;
		}
		return $types;
	}

	/**
	 * Types of the content model with pages of their own that Registrar registered, without repeaters.
	 *
	 * @return list<string>
	 */
	private static function own_types(): array {
		return array_values( array_filter( Registrar::post_types(), static fn( string $type ): bool => ! Registrar::is_repeater( $type ) && Registrar::owns_post_type( $type ) && is_post_type_viewable( $type ) ) );
	}

	/**
	 * Gives the entries of the own types without a language the default language and builds the rewrite rules anew,
	 * so their addresses carry the prefix of their language; once per set of types, BATCH entries per request. Clears
	 * the list of translated types Polylang may have kept before Registrar registered the types. Runs on init, late.
	 */
	public static function settle(): void {
		if ( ! function_exists( 'PLL' ) || ! function_exists( 'pll_default_language' ) || ! function_exists( 'pll_set_post_language' ) ) {
			return;
		}
		$model = PLL()->model ?? null;
		if ( is_object( $model ) && isset( $model->cache ) && is_object( $model->cache ) && method_exists( $model->cache, 'clean' ) ) {
			$model->cache->clean( 'post_types' );
		}
		$types   = self::own_types();
		$default = (string) pll_default_language();
		$sign    = md5( (string) wp_json_encode( array( $types, $default ) ) );
		$settled = (string) get_option( self::OPTION, '' );
		if ( '' === $default || $sign === $settled ) {
			return;
		}
		$ids = $types ? get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => 'any',
				'posts_per_page' => self::BATCH,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'lang'           => '',
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Once per set of types.
					array(
						'taxonomy' => 'language',
						'operator' => 'NOT EXISTS',
					),
				),
			)
		) : array();
		foreach ( $ids as $id ) {
			pll_set_post_language( (int) $id, $default );
		}
		if ( count( $ids ) < self::BATCH ) {
			update_option( self::OPTION, $sign, true );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Label of a post type or taxonomy of the content model in the current language of Polylang, outside the admin: its
	 * languageLabels for that language, else the label of the declaration, as without Polylang.
	 *
	 * @param array<string, mixed> $declared Declaration of the type or taxonomy.
	 * @param string               $key      label or singularLabel.
	 */
	public static function label( array $declared, string $key = 'label' ): string {
		return (string) ( $declared['languageLabels'][ self::current() ][ $key ] ?? $declared[ $key ] ?? '' );
	}

	/**
	 * Slug of the language Polylang shows outside the admin, '' in the admin and without Polylang.
	 */
	public static function current(): string {
		return function_exists( 'pll_current_language' ) && ! is_admin() ? (string) pll_current_language() : '';
	}

	/**
	 * Registers the content model again when Polylang defines the language after init (language from the content), so
	 * the labels follow languageLabels; with the language in the address it is known at init. Runs on
	 * pll_language_defined.
	 */
	public static function relabel(): void {
		$model = Model::current();
		$own   = array_filter( array_merge( (array) ( $model['postTypes'] ?? array() ), (array) ( $model['taxonomies'] ?? array() ) ), static fn( $declared ): bool => ! empty( $declared['languageLabels'] ) );
		if ( $own && did_action( 'init' ) && ! is_admin() ) {
			Registrar::register();
		}
	}

	/**
	 * Whether Polylang translates the post type.
	 *
	 * @param string $type Post type.
	 */
	public static function managed( string $type ): bool {
		return function_exists( 'pll_is_translated_post_type' ) && function_exists( 'pll_get_post_translations' ) && function_exists( 'pll_get_post_language' ) && pll_is_translated_post_type( $type );
	}

	/**
	 * Slugs of the languages of the site, empty without Polylang.
	 *
	 * @return list<string>
	 */
	public static function list(): array {
		return function_exists( 'pll_languages_list' ) ? array_values( array_map( 'strval', (array) pll_languages_list( array( 'fields' => 'slug' ) ) ) ) : array();
	}

	/**
	 * Slug of the language of a post, '' without one or without Polylang.
	 *
	 * @param int $id Post ID.
	 */
	public static function of( int $id ): string {
		return $id && function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $id, 'slug' ) : '';
	}

	/**
	 * The translations of a post: the ID of the post in each language, the post itself included, by language slug;
	 * empty when its type is not translated or it has no language.
	 *
	 * @param int $id Post ID.
	 * @return array<string, int>
	 */
	public static function translations( int $id ): array {
		if ( ! $id || ! function_exists( 'pll_get_post_translations' ) || ! self::managed( (string) get_post_type( $id ) ) ) {
			return array();
		}
		$map = array_map( 'intval', (array) pll_get_post_translations( $id ) );
		ksort( $map );
		return $map;
	}

	/**
	 * Language and translations of a post for a read ability, empty while it has no language.
	 *
	 * @param int $id Post ID.
	 * @return array{language?: string, translations?: object}
	 */
	public static function read( int $id ): array {
		$language = self::managed( (string) get_post_type( $id ) ) ? self::of( $id ) : '';
		return '' === $language ? array() : array(
			'language'     => $language,
			'translations' => (object) self::translations( $id ),
		);
	}

	/**
	 * State with the translations an ability sends, merged into those of the state: a language with the ID of a post
	 * links that post as the translation in that language, the ID of the post itself (0 for a new one) sets its own
	 * language, null unlinks the translation of that language. A linked post is a post of the same type agents can
	 * read and already has that language.
	 *
	 * @param array<string, mixed> $state  State with post_type and translations.
	 * @param array<mixed>         $given  Post ID or null by language slug.
	 * @param int                  $id     ID of the post, 0 for a new one.
	 * @param array<string, mixed> $target Target for rejections.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function change( array $state, array $given, int $id, array $target ) {
		$type = (string) ( $state['post_type'] ?? '' );
		if ( ! self::managed( $type ) || ! array_key_exists( 'translations', $state ) ) {
			return Block_Edit::invalid( 'translations', __( 'Translations need Polylang, and Polylang must translate this type.', 'leitvia-studio' ), $target );
		}
		$languages = self::list();
		$map       = array_map( 'intval', (array) $state['translations'] );
		foreach ( $given as $language => $post ) {
			$language = (string) $language;
			if ( ! in_array( $language, $languages, true ) ) {
				/* translators: %s: language slugs, separated by commas. */
				return Block_Edit::invalid( 'translations', sprintf( __( 'Name languages of the site by slug: %s.', 'leitvia-studio' ), implode( ', ', $languages ) ), $target + array( 'language' => $language ) );
			}
			if ( null === $post ) {
				if ( ( $map[ $language ] ?? -1 ) === $id ) {
					return Block_Edit::invalid( 'translations', __( 'The post keeps a language: name it under another language to change it, null unlinks a translation.', 'leitvia-studio' ), $target + array( 'language' => $language ) );
				}
				unset( $map[ $language ] );
				continue;
			}
			$post = (int) $post;
			if ( $post === $id ) {
				$map = array_filter( $map, static fn( int $linked ): bool => $linked !== $id );
			} elseif ( get_post_type( $post ) !== $type || ! Scope::readable( $post ) ) {
				return Block_Edit::invalid( 'translations', __( 'A translation is a post of the same type that agents can read. Take its ID from leitvia/list-content.', 'leitvia-studio' ), $target + array( 'translation' => $post ), 'leitvia/list-content' );
			} elseif ( self::of( $post ) !== $language ) {
				return Block_Edit::invalid( 'translations', __( 'The translation has another language or none. Set its language first: translations with its own ID under its language, in leitvia/set-page-structure on that post.', 'leitvia-studio' ), $target + array( 'translation' => $post ), 'leitvia/set-page-structure' );
			} elseif ( in_array( $post, $map, true ) && array_search( $post, $map, true ) !== $language ) {
				return Block_Edit::invalid( 'translations', __( 'A post stands for one language only.', 'leitvia-studio' ), $target + array( 'translation' => $post ) );
			}
			$map[ $language ] = $post;
		}
		if ( ! in_array( $id, $map, true ) ) {
			return Block_Edit::invalid( 'translations', __( 'Name the language of the post: its own ID under its language.', 'leitvia-studio' ), $target );
		}
		if ( count( array_unique( $map ) ) !== count( $map ) ) {
			return Block_Edit::invalid( 'translations', __( 'A post stands for one language only.', 'leitvia-studio' ), $target );
		}
		ksort( $map );
		$state['translations'] = $map;
		return $state;
	}

	/**
	 * Writes the language and the translations of a state: the post takes the language under which it stands (0 for a
	 * new post), Polylang links the others and unlinks the ones left out. A new post whose slug core changed before it
	 * had a language gets the slug once more, so Polylang can share it with its translations where it shares slugs.
	 * Nothing to do without translations or without Polylang.
	 *
	 * @param int                  $id    Post ID.
	 * @param array<string, mixed> $state State.
	 */
	public static function write( int $id, array $state ): bool {
		if ( ! isset( $state['translations'] ) || ! is_array( $state['translations'] ) || ! function_exists( 'pll_set_post_language' ) || ! function_exists( 'pll_save_post_translations' ) ) {
			return true;
		}
		$map = array_map( static fn( $post ): int => (int) $post ? (int) $post : $id, $state['translations'] );
		$own = array_search( $id, $map, true );
		// A state from before the post had a language (a rollback): Polylang gives every post one, nothing to restore.
		if ( false === $own ) {
			return true;
		}
		pll_set_post_language( $id, (string) $own );
		// The post first: Polylang reads the group to change from the first ID.
		pll_save_post_translations( array( (string) $own => $id ) + $map );
		$slug = (string) ( $state['post_name'] ?? '' );
		$post = get_post( $id );
		if ( '' === $slug || ! $post || $post->post_name === $slug || 'publish' !== $post->post_status ) {
			return true;
		}
		$slug = wp_unique_post_slug( $slug, $id, 'publish', $post->post_type, (int) $post->post_parent );
		if ( $slug === $post->post_name ) {
			return true;
		}
		// Not wp_update_post(): saving the post again would let Polylang copy its date, order and parent onto the
		// translations it has now (synchronization) and change their hashes within the same change package.
		global $wpdb;
		$updated = $wpdb->update( $wpdb->posts, array( 'post_name' => $slug ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Only the slug, without the hooks of a save.
		clean_post_cache( $id );
		return false !== $updated;
	}

	/**
	 * The slug a new post gets in its language where Polylang shares slugs across languages (Polylang Pro): core
	 * checks a post without a language against every language, so it gives slug-2 when a translation has the slug,
	 * and write() sets the slug once the post has its language. The wanted slug when no post of that language has
	 * it, the slug of core otherwise.
	 *
	 * @param string               $slug   Slug core gives.
	 * @param string               $wanted Slug of the state.
	 * @param array<string, mixed> $state  State with post_type, post_parent and translations (0 for the new post).
	 */
	public static function shared_slug( string $slug, string $wanted, array $state ): string {
		$type     = (string) ( $state['post_type'] ?? '' );
		$language = array_search( 0, array_map( 'intval', (array) ( $state['translations'] ?? array() ) ), true );
		if ( $slug === $wanted || false === $language || ! self::managed( $type ) || ! function_exists( 'PLL' ) || empty( PLL()->share_post_slug ) ) {
			return $slug;
		}
		$others = get_posts(
			array(
				'post_type'      => $type,
				'name'           => $wanted,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'lang'           => '',
			) + ( is_post_type_hierarchical( $type ) ? array( 'post_parent' => (int) ( $state['post_parent'] ?? 0 ) ) : array() )
		);
		foreach ( $others as $other ) {
			if ( self::of( (int) $other ) === (string) $language ) {
				return $slug;
			}
		}
		return $wanted;
	}
}
