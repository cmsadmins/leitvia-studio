<?php
/**
 * Language of the content of a page that differs from the language of the site.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * A page may hold text in another language than the site or its language in a translation plugin, such as legal texts
 * in German on an English site. Its meta META (leitvia/set-page-structure language) names that language as a BCP 47
 * tag. The main region of the page then carries it as lang (WCAG 3.1.1 and 3.1.2), while header and footer keep the
 * lang of the document; the structured data names it as inLanguage (News\Schema::locale()); and the site search in
 * another language leaves the page out, while its address stays.
 *
 * A page in two languages, such as a German legal text with its English version below, keeps the language of the page
 * and names the other language on the group of that part instead: its attribute ATTRIBUTE (leitvia/update-block or an
 * edit) becomes lang on the element of the group (WCAG 3.1.2), section().
 */
final class Content_Language {

	/**
	 * Post meta with the BCP 47 tag of the language of the content, such as de or de-DE.
	 */
	public const META = '_leitvia_content_language';

	/**
	 * Attribute of core/group with the BCP 47 tag of the language of that section.
	 */
	public const ATTRIBUTE = 'leitviaLang';

	/**
	 * A BCP 47 tag as far as a lang attribute needs it: a language of two or three letters and optional subtags.
	 */
	public const PATTERN = '^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8}){0,3}$';

	/**
	 * The language of the content of a post, '' when it names none.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function of( int $post_id ): string {
		$tag = $post_id ? (string) get_post_meta( $post_id, self::META, true ) : '';
		return preg_match( '/' . self::PATTERN . '/', $tag ) ? $tag : '';
	}

	/**
	 * Puts the language of the content as lang on the main region of a single page that names one, unless the region
	 * has a lang of its own. Runs on render_block_core/group.
	 *
	 * @param string               $html  Rendered block.
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function main( string $html, array $block ): string {
		if ( 'main' !== ( $block['attrs']['tagName'] ?? '' ) || ! is_singular() ) {
			return $html;
		}
		$tag = self::of( (int) get_queried_object_id() );
		if ( '' === $tag ) {
			return $html;
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag( array( 'tag_name' => 'main' ) ) && null === $tags->get_attribute( 'lang' ) ) {
			$tags->set_attribute( 'lang', $tag );
		}
		return $tags->get_updated_html();
	}

	/**
	 * Registers ATTRIBUTE on core/group, so the editor keeps it and agents may set it. Runs on register_block_type_args.
	 *
	 * @param array<string, mixed> $args Arguments of the block type.
	 * @param string               $name Block name.
	 * @return array<string, mixed>
	 */
	public static function args( $args, $name ) {
		if ( 'core/group' === $name ) {
			$args['attributes']                    = (array) ( $args['attributes'] ?? array() );
			$args['attributes'][ self::ATTRIBUTE ] = array(
				'type'    => 'string',
				'pattern' => self::PATTERN,
			);
		}
		return $args;
	}

	/**
	 * Puts the language of a group (ATTRIBUTE) as lang on its element. Runs on render_block_core/group.
	 *
	 * @param string               $html  Rendered block.
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function section( string $html, array $block ): string {
		$tag = (string) ( $block['attrs'][ self::ATTRIBUTE ] ?? '' );
		if ( ! preg_match( '/' . self::PATTERN . '/', $tag ) ) {
			return $html;
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag() ) {
			$tags->set_attribute( 'lang', $tag );
		}
		return $tags->get_updated_html();
	}

	/**
	 * Leaves pages out of the site search whose content is in another language than the search: the language of the
	 * locale, which a translation plugin such as Polylang sets per language. Posts without a language of their own stay.
	 * Runs on pre_get_posts.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function search( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_search() ) {
			return;
		}
		$language = strtolower( (string) strtok( get_locale(), '_' ) );
		if ( ! preg_match( '/^[a-z]{2,3}$/', $language ) ) {
			return;
		}
		$clause = array(
			'relation' => 'OR',
			array(
				'key'     => self::META,
				'compare' => 'NOT EXISTS',
			),
			// Empty (cleared), the language itself or the language with subtags; MySQL compares without case.
			array(
				'key'     => self::META,
				'compare' => 'REGEXP',
				'value'   => '^(' . $language . '(-.*)?)?$',
			),
		);
		$meta = $query->get( 'meta_query' );
		$all  = empty( $meta ) ? array( $clause ) : array(
			'relation' => 'AND',
			$meta,
			$clause,
		);
		$query->set( 'meta_query', $all ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only the main search.
	}
}
