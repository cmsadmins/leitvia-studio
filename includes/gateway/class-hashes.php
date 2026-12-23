<?php
/**
 * Content hashes for the optimistic lock.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

defined( 'ABSPATH' ) || exit;

/**
 * Document and block hashes: sha256, first 16 hex characters. Agents send the hash they read; the pipeline compares it
 * with the current one before it writes, and snapshots keep it for rolling back.
 */
final class Hashes {

	/**
	 * Hash of a post over title, content, excerpt, status, slug, parent, order, featured image, comment status, the meta
	 * keys of Pipeline::META (the alt text of an attachment), the props of a product and, for content types, date, terms,
	 * template and fields (Abilities\Content::state()); '' when the post does not exist.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function document( int $post_id ): string {
		return self::post( $post_id, false );
	}

	/**
	 * Whether a stored hash (a base hash, the hash a package left) is the hash of the post now. Hashes from before
	 * Studio 1.3.31 left the template (_wp_page_template) out of the state of content types; such a hash matches too
	 * when the post is otherwise the same, so packages applied before the update still roll back. It cannot tell a
	 * template change apart, so it never matches for an operation that writes another template than the post has.
	 *
	 * Sunset: remove legacy() and the legacy branch once no site can hold a package applied before 1.3.31, at the
	 * latest with Studio 1.5 (packages and snapshots older than that are no longer kept for rollback).
	 *
	 * @param string      $stored   Stored hash.
	 * @param int         $post_id  Post ID.
	 * @param string|null $template Template the operation writes, null when it writes none.
	 */
	public static function matches( string $stored, int $post_id, ?string $template = null ): bool {
		$current = self::document( $post_id );
		if ( '' === $current || hash_equals( $current, $stored ) ) {
			return '' !== $current;
		}
		$same = null === $template || (string) get_post_meta( $post_id, '_wp_page_template', true ) === $template;
		return $same && self::legacy( $stored, $post_id );
	}

	/**
	 * Whether a stored hash is the hash of the post in the format before Studio 1.3.31, see matches().
	 *
	 * @param string $stored  Stored hash.
	 * @param int    $post_id Post ID.
	 */
	public static function legacy( string $stored, int $post_id ): bool {
		return hash_equals( self::post( $post_id, true ), $stored );
	}

	/**
	 * Hash of a post, see document(); legacy leaves the template out of the state of content types.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $legacy  Hash as before Studio 1.3.31.
	 */
	private static function post( int $post_id, bool $legacy ): string {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}
		$parts = array(
			$post->post_title,
			$post->post_content,
			$post->post_excerpt,
			$post->post_status,
			$post->post_name,
			(int) $post->post_parent,
			(int) $post->menu_order,
			(int) get_post_thumbnail_id( $post ),
			$post->comment_status,
		);
		foreach ( Pipeline::META[ $post->post_type ] ?? array() as $key ) {
			$value = (string) get_post_meta( $post->ID, $key, true );
			// An AI mark that is not set does not count, as before Studio 1.3.58, so hashes of media read before stay valid.
			if ( '' !== $value || Abilities\Content::AI_META !== $key ) {
				$parts[] = $value;
			}
		}
		if ( Abilities\Commerce::handles( $post->post_type ) ) {
			$parts[] = Abilities\Commerce::props( $post->ID );
		}
		$content = Abilities\Content::state( $post->ID, $post->post_type );
		// Meta that is not set does not count, so hashes read before it existed stay valid: the author name (Studio
		// 1.3.52) and the page of such an author, the lead symbol of a page, the kind of a page (before
		// set-page-structure took kind), breadcrumbs a page shows (the default), a short title or group of the
		// breadcrumbs, the language of the text of a page, offerings and a topic of news a page does not name; the hub of a post or entry, while pages have
		// always counted their hub.
		$unset = array(
			\LeitviaStudio\News\Schema::AUTHOR_NAME_META,
			\LeitviaStudio\News\Schema::AUTHOR_PAGE_META,
			\LeitviaStudio\Seo\Cluster::ICON_META,
			'_leitvia_page_kind',
			\LeitviaStudio\Seo\Cluster::NO_BREADCRUMBS_META,
			\LeitviaStudio\Seo\Cluster::CRUMB_TITLE_META,
			\LeitviaStudio\Seo\Cluster::CRUMB_GROUP_META,
			\LeitviaStudio\Seo\Content_Language::META,
			Composition::DESIGN_META,
			\LeitviaStudio\Seo\Cluster::OFFERINGS_META,
			\LeitviaStudio\Seo\Cluster::BOOKS_META,
			\LeitviaStudio\Seo\Related_News::META,
			// The place of the featured image of one post (update-content featured_image_place).
			Abilities\Setup::FEATURED_IMAGE_META,
			// The focal point of an image (set-alt-text focal).
			\LeitviaStudio\Media_Focal::META,
			// The primary category of the SEO plugin (update-content primary_category).
			Abilities\Seo::primary_key(),
		);
		// The schema types of update-seo (schema_type) count only once set, as the keys above.
		$unset = array_merge( $unset, Abilities\Seo::SCHEMA_KEYS );
		if ( 'page' !== $post->post_type ) {
			$unset[] = \LeitviaStudio\Seo\Cluster::HUB_META;
		}
		// Meta of add-ons (leitvia_studio_post_meta) counts only once it is set, as the keys above.
		$unset = array_merge( $unset, Abilities\Content::addon_meta( $post->post_type ) );
		foreach ( $unset as $key ) {
			if ( '' === ( $content['meta_input'][ $key ] ?? null ) ) {
				unset( $content['meta_input'][ $key ] );
			}
		}
		// The translations of Polylang do not count: they are part of every post of a translated type, and hashes read
		// before Studio wrote them stay valid.
		unset( $content['translations'] );
		if ( $legacy && isset( $content['meta_input'] ) ) {
			unset( $content['meta_input']['_wp_page_template'] );
			if ( ! $content['meta_input'] ) {
				unset( $content['meta_input'] );
			}
		}
		if ( $content ) {
			$parts[] = $content;
		}
		return self::of( $parts );
	}

	/**
	 * Hash of a term over the state the pipeline writes, see Pipeline::term_state(); '' when the term does not exist.
	 *
	 * @param int  $term_id Term ID.
	 * @param bool $slug    Whether the slug counts; without it, the format before the slug joined the state (Studio
	 *                      1.3.74), which Pipeline::matches() still accepts.
	 */
	public static function term( int $term_id, bool $slug = true ): string {
		$state = Pipeline::term_state( $term_id );
		if ( ! $slug ) {
			unset( $state['term']['slug'] );
		}
		// The SEO texts of a term count only once they are set, so the hashes of terms stay as they were before.
		foreach ( Abilities\Seo::term_keys() as $key ) {
			if ( '' === ( $state['term'][ $key ] ?? null ) ) {
				unset( $state['term'][ $key ] );
			}
		}
		return $state ? self::of( $state ) : '';
	}

	/**
	 * Hash per field of the state of a post (Pipeline::state()), the meta per key under meta_input. A change package
	 * keeps it of the state an operation starts from, so applying it tells which fields changed since
	 * (Packages::merged()). Scalars count as strings: a stored state went through JSON.
	 *
	 * @param array<string, mixed> $state State.
	 * @return array<string, mixed>
	 */
	public static function fields( array $state ): array {
		$hash   = static fn( $value ): string => self::of( is_scalar( $value ) || null === $value ? (string) $value : $value );
		$fields = array_map( $hash, array_diff_key( $state, array( 'meta_input' => true ) ) );
		if ( isset( $state['meta_input'] ) ) {
			$fields['meta_input'] = array_map( $hash, (array) $state['meta_input'] );
		}
		return $fields;
	}

	/**
	 * Names of the fields and meta keys whose hash in fields() of a state differs from the given hashes.
	 *
	 * @param array<string, mixed> $hashes Hashes from fields().
	 * @param array<string, mixed> $state  State.
	 * @return list<string>
	 */
	public static function changed( array $hashes, array $state ): array {
		$now     = self::fields( $state );
		$changed = array();
		foreach ( $hashes as $field => $hash ) {
			if ( 'meta_input' !== $field ) {
				if ( ( $now[ $field ] ?? null ) !== $hash ) {
					$changed[] = (string) $field;
				}
				continue;
			}
			foreach ( (array) $hash as $key => $value ) {
				if ( ( $now['meta_input'][ $key ] ?? null ) !== $value ) {
					$changed[] = (string) $key;
				}
			}
		}
		return $changed;
	}

	/**
	 * Hash of a parsed block with its attributes, inner blocks and markup. Siblings and position do not count.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function block( array $block ): string {
		return self::of( serialize_block( $block ) );
	}

	/**
	 * Hash of a value.
	 *
	 * @param mixed $value String or JSON-encodable value.
	 */
	public static function of( $value ): string {
		return substr( hash( 'sha256', is_string( $value ) ? $value : (string) wp_json_encode( $value ) ), 0, 16 );
	}
}
