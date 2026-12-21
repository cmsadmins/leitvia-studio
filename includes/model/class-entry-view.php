<?php
/**
 * Single view of entries of the content model.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Model;

defined( 'ABSPATH' ) || exit;

/**
 * A block template single-<type> for every public post type of the content model: title, excerpt, image, content and
 * the images of the first gallery field of the entry without the byline and reading time of an article, then the
 * section "More <type>" with other entries of the type. The template of a theme or the Site Editor with the same slug wins. Also the facts list of an entry
 * (block style leitvia-facts of core/group, a description list), the facts of the type before the content of an entry,
 * featured images that keep their format when they are too small or upright for the wide frame, excerpts without the
 * facts list and a byline that hides without an author.
 */
final class Entry_View {

	/**
	 * Name of the core/query variation that lists other entries of the type of the current entry.
	 */
	public const MORE = 'leitvia/more-entries';

	/**
	 * Class of the block style "Facts" of core/group.
	 */
	public const FACTS = 'is-style-leitvia-facts';

	/**
	 * Registers the templates of the public post types of the model and the block style "Facts". Runs on init after
	 * Registrar::register().
	 */
	public static function register(): void {
		register_block_style(
			'core/group',
			array(
				'name'  => 'leitvia-facts',
				'label' => __( 'Facts', 'leitvia-studio' ),
			)
		);
		foreach ( (array) ( Model::current()['postTypes'] ?? array() ) as $key => $type ) {
			if ( empty( $type['public'] ) || false === ( $type['singlePages'] ?? true ) || ! Registrar::owns_post_type( (string) $key ) ) {
				continue;
			}
			register_block_template(
				'leitvia-studio//single-' . $key,
				array(
					/* translators: %s: singular name of a post type. */
					'title'       => sprintf( __( 'Single %s', 'leitvia-studio' ), $type['singularLabel'] ),
					/* translators: %s: plural name of a post type. */
					'description' => sprintf( __( 'One entry of %s with its title, excerpt, image and content, then other entries of the type.', 'leitvia-studio' ), $type['label'] ),
					'content'     => self::template( (string) $key, (string) $type['label'] ),
					'post_types'  => array( (string) $key ),
				)
			);
		}
	}

	/**
	 * Markup of the single template of a post type.
	 *
	 * @param string $key   Post type key.
	 * @param string $label Plural name of the post type.
	 */
	public static function template( string $key, string $label ): string {
		// Sentence case in English ("More courses"), except for a label that starts with an acronym ("FAQs"); other
		// languages keep the label as it is, German nouns among them.
		$name = str_starts_with( get_locale(), 'en' ) && ! preg_match( '/^\p{Lu}{2}/u', $label ) ? lcfirst( $label ) : $label;
		/* translators: %s: plural name of a post type, such as courses. */
		$more = esc_html( sprintf( __( 'More %s', 'leitvia-studio' ), $name ) );
		// Markup in single-entry.html, as the editor saves it; {{key}}, {{gallery}} and {{more}} are filled in here.
		$markup = (string) file_get_contents( __DIR__ . '/single-entry.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of the plugin.
		return rtrim(
			strtr(
				$markup,
				array(
					'{{key}}'     => $key,
					'{{gallery}}' => self::gallery( $key ),
					'{{more}}'    => $more,
				)
			)
		);
	}

	/**
	 * Block markup of a core/gallery that shows the first gallery field of a post type (Field_Gallery), followed by an
	 * empty line; an empty string when the type declares no gallery field.
	 *
	 * @param string $key Post type key.
	 */
	public static function gallery( string $key ): string {
		foreach ( Bindings::fields( $key ) as $name => $field ) {
			if ( 'gallery' === ( $field['type'] ?? '' ) ) {
				return '<!-- wp:gallery {"leitviaField":' . wp_json_encode( (string) $name ) . ',"align":"wide"} -->' . "\n"
					. '<figure class="wp-block-gallery has-nested-images columns-default is-cropped alignwide"></figure>' . "\n"
					. '<!-- /wp:gallery -->' . "\n\n";
			}
		}
		return '';
	}

	/**
	 * Leaves the current entry out of "More <type>". Runs on query_loop_block_query_vars.
	 *
	 * @param array<string, mixed> $query Query vars.
	 * @param \WP_Block            $block Post template block.
	 * @return array<string, mixed>
	 */
	public static function query_vars( array $query, \WP_Block $block ): array {
		if ( self::MORE === ( $block->context['query']['namespace'] ?? '' ) ) {
			// One ID, the entry on screen, in a query of three entries.
			$query['post__not_in'] = array_merge( (array) ( $query['post__not_in'] ?? array() ), array( (int) get_the_ID() ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
		}
		return $query;
	}

	/**
	 * Puts the overview page of the type between Home and the entry in the breadcrumbs of an entry of the model, when
	 * the type has no archive. The overview is the first published page with a query of the type (entries.md), not
	 * the front page. With an archive its item is named like the published page at its address (a page that keeps the
	 * base in a migration, see Registrar::hand_over()), with Polylang its translation in the current language, else
	 * like the type in that language (languageLabels), not "<type> archives". Runs on block_core_breadcrumbs_items.
	 *
	 * @param array<int, array<string, mixed>> $items Breadcrumb items.
	 * @return array<int, array<string, mixed>>
	 */
	public static function breadcrumbs( array $items ): array {
		$type = is_singular() ? (string) get_post_type() : '';
		if ( '' === $type || ! Registrar::owns_post_type( $type ) ) {
			return $items;
		}
		$archive = get_post_type_archive_link( $type );
		if ( $archive ) {
			$path = trim( substr( (string) wp_parse_url( $archive, PHP_URL_PATH ), strlen( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) ), '/' );
			// With Polylang the archive carries the prefix of the language (de/docs); the page there is the translation.
			$lang = Languages::current();
			$path = '' !== $lang && str_starts_with( $path . '/', $lang . '/' ) ? substr( $path, strlen( $lang ) + 1 ) : $path;
			$page = '' !== $path ? get_page_by_path( $path ) : null;
			$page = $page instanceof \WP_Post && '' !== $lang && Languages::managed( 'page' ) ? get_post( Languages::translations( $page->ID )[ $lang ] ?? 0 ) : $page;
			foreach ( $items as &$item ) {
				if ( ( $item['url'] ?? '' ) === $archive ) {
					$item['label'] = $page instanceof \WP_Post && 'publish' === $page->post_status ? get_the_title( $page ) : (string) get_post_type_object( $type )?->labels->name;
				}
			}
			unset( $item );
			return $items;
		}
		// ponytail: LIKE search over page content per entry view; store the overview page in the model if it gets slow.
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				's'              => '"postType":"' . $type . '"',
				'sentence'       => true,
				'search_columns' => array( 'post_content' ),
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'numberposts'    => 2,
			)
		);
		// The front page may hold such a query too; two results leave one other page (no exclude, Plugin Check).
		$pages = array_values( array_filter( $pages, static fn( $page ) => (int) get_option( 'page_on_front' ) !== $page->ID ) );
		if ( ! $pages ) {
			return $items;
		}
		$home = isset( $items[0]['url'] ) && home_url( '/' ) === $items[0]['url'] ? 1 : 0;
		array_splice(
			$items,
			$home,
			0,
			array(
				array(
					'label' => get_the_title( $pages[0] ),
					'url'   => get_permalink( $pages[0] ),
				),
			)
		);
		return $items;
	}

	/**
	 * Drops "More <type>" with its heading while there are no other entries, unless the query has a text for no
	 * results (core/query-no-results), which shows then. Runs on render_block_core/query.
	 *
	 * @param string               $html  Block HTML.
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function hide_empty_more( string $html, array $block ): string {
		return self::MORE === ( $block['attrs']['namespace'] ?? '' ) && ! str_contains( $html, 'wp-block-post-template' ) && ! str_contains( serialize_blocks( (array) ( $block['innerBlocks'] ?? array() ) ), '<!-- wp:query-no-results' ) ? '' : $html;
	}

	/**
	 * A group in the block style "Facts" becomes a description list: the group a dl, in each of its rows the first
	 * paragraph a dt (the label) and the second a dd (the value). Runs on render_block_core/group.
	 *
	 * @param string               $html  Block HTML.
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function facts( string $html, array $block ): string {
		if ( ! in_array( self::FACTS, explode( ' ', (string) ( $block['attrs']['className'] ?? '' ) ), true ) ) {
			return $html;
		}
		// Only pages with a facts list get its rule, not every page with a group (inline_style of the block style).
		self::facts_style();
		// ponytail: string surgery on the markup of the pattern (rows of two paragraphs); other content stays as it is.
		$html = (string) preg_replace( '/^(\s*)<div\b/', '$1<dl', $html, 1 );
		$html = (string) preg_replace( '#</div>(\s*)$#', '</dl>$1', $html, 1 );
		return (string) preg_replace( '#<p\b([^>]*)>(.*?)</p>(\s*)<p\b([^>]*)>(.*?)</p>#s', '<dt$1>$2</dt>$3<dd$4>$5</dd>', $html );
	}

	/**
	 * Drops the excerpt on the page of an entry when it would repeat the start of the content right below it: the
	 * excerpt WordPress makes from the content (a type without excerpt support, such as people of a team) and a written
	 * excerpt the content starts with. Another written excerpt stays, and so do excerpts of other entries in lists.
	 * Runs on render_block_core/post-excerpt.
	 *
	 * @param string               $html     Block HTML.
	 * @param array<string, mixed> $block    Parsed block.
	 * @param \WP_Block|null       $instance Block instance.
	 */
	public static function hide_made_excerpt( string $html, array $block, $instance = null ): string {
		$id = $instance instanceof \WP_Block ? (int) ( $instance->context['postId'] ?? 0 ) : 0;
		if ( ! $id || ! is_singular() || get_queried_object_id() !== $id || ! Registrar::owns_post_type( (string) get_post_type( $id ) ) ) {
			return $html;
		}
		$plain = static fn( string $text ): string => trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) );
		$start = $plain( (string) get_post_field( 'post_content', $id ) );
		return ! has_excerpt( $id ) || ( '' !== $start && str_starts_with( $start, $plain( (string) get_post_field( 'post_excerpt', $id ) ) ) ) ? '' : $html;
	}

	/**
	 * Makes the excerpt of an entry whose content holds a facts list from the content without that list, so the labels
	 * and values of the list do not run into the text of a teaser ("…schools have room. Role Partner"). A written
	 * excerpt stays. Runs on get_the_excerpt before wp_trim_excerpt().
	 *
	 * @param string            $text Written excerpt, '' without one.
	 * @param \WP_Post|int|null $post Post.
	 */
	public static function excerpt( string $text, $post = null ): string {
		$post = get_post( $post );
		if ( '' !== trim( $text ) || ! $post || ! str_contains( $post->post_content, self::FACTS ) || ! Registrar::owns_post_type( $post->post_type ) ) {
			return $text;
		}
		$blocks             = array_filter( parse_blocks( $post->post_content ), static fn( array $block ): bool => ! in_array( self::FACTS, explode( ' ', (string) ( $block['attrs']['className'] ?? '' ) ), true ) );
		$copy               = clone $post;
		$copy->post_content = serialize_blocks( $blocks );
		return wp_trim_excerpt( '', $copy );
	}

	/**
	 * Width in pixels from which a featured image fills the wide 16:9 frame of the template on the page of an entry.
	 */
	public const WIDE_IMAGE = 1200;

	/**
	 * Most width in pixels of a portrait or square featured image on the page of an entry.
	 */
	public const PORTRAIT_WIDTH = 384;

	/**
	 * Class of a featured image the page of an entry shows in its own format.
	 */
	public const NATURAL = 'is-leitvia-natural';

	/**
	 * On the page of an entry a featured image fills the wide 16:9 frame of the template only when it is wide enough
	 * (WIDE_IMAGE) and in landscape format. A smaller image keeps its format at most at its own width, a portrait or
	 * square one (a portrait, a monogram) at most PORTRAIT_WIDTH, never cropped or blown up. Featured images in lists
	 * keep their crop. Runs on render_block_core/post-featured-image.
	 *
	 * @param string               $html     Block HTML.
	 * @param array<string, mixed> $block    Parsed block.
	 * @param \WP_Block|null       $instance Block instance.
	 */
	public static function featured_image( string $html, array $block, $instance = null ): string {
		if ( ! $instance instanceof \WP_Block ) {
			return $html;
		}
		$id    = (int) ( $instance->context['postId'] ?? 0 );
		$attrs = (array) ( $block['attrs'] ?? array() );
		$wide  = ! empty( $attrs['aspectRatio'] ) || in_array( $attrs['align'] ?? '', array( 'wide', 'full' ), true );
		if ( '' === $html || ! $id || ! $wide || str_contains( (string) ( $attrs['className'] ?? '' ), self::NATURAL )
			|| ! is_singular() || get_queried_object_id() !== $id || ! Registrar::owns_post_type( (string) get_post_type( $id ) ) ) {
			return $html;
		}
		$meta   = wp_get_attachment_metadata( (int) get_post_thumbnail_id( $id ) );
		$width  = (int) ( $meta['width'] ?? 0 );
		$height = (int) ( $meta['height'] ?? 0 );
		if ( ! $width || ! $height || ( $width >= self::WIDE_IMAGE && $width > $height ) ) {
			return $html;
		}
		unset( $attrs['aspectRatio'], $attrs['align'], $attrs['height'], $attrs['scale'] );
		$attrs['width']     = ( $width > $height ? $width : min( $width, self::PORTRAIT_WIDTH ) ) . 'px';
		$attrs['className'] = trim( (string) ( $attrs['className'] ?? '' ) . ' ' . self::NATURAL );
		self::facts_style();
		return ( new \WP_Block( array( 'attrs' => $attrs ) + $block, $instance->context ) )->render();
	}

	/**
	 * Puts the facts of an entry before its content on the page of the entry, when the content has no facts list of its
	 * own (block style Facts): see fact_rows(). A field the content shows through a binding stays out of the list, so
	 * no value shows twice. Runs on render_block_core/post-content.
	 *
	 * @param string               $html     Block HTML.
	 * @param array<string, mixed> $block    Parsed block.
	 * @param \WP_Block|null       $instance Block instance.
	 */
	public static function entry_facts( string $html, array $block, $instance = null ): string {
		$id   = $instance instanceof \WP_Block ? (int) ( $instance->context['postId'] ?? 0 ) : 0;
		$post = $id && is_singular() && get_queried_object_id() === $id ? Bindings::readable_post( $id ) : null;
		if ( ! $post || Registrar::is_repeater( $post->post_type ) || str_contains( $post->post_content, self::FACTS ) ) {
			return $html;
		}
		/**
		 * Filters whether the page of an entry lists its facts before its content; entryFacts false in the model turns
		 * it off for a type, such as one whose content starts with a hero or whose template shows the facts.
		 *
		 * @param bool     $show Whether the facts show.
		 * @param \WP_Post $post Entry.
		 */
		if ( ! apply_filters( 'leitvia_studio_entry_facts', false !== ( Model::current()['postTypes'][ $post->post_type ]['entryFacts'] ?? true ), $post ) ) {
			return $html;
		}
		$rows = '';
		preg_match_all( '#"source":"(?:leitvia/meta|core/post-meta)","args":\{"key":"([^"]+)"|"source":"leitvia/relation","args":\{"relation":"([^"]+)"#', $post->post_content, $bound );
		foreach ( self::fact_rows( $post, array_values( array_filter( array_merge( $bound[1], $bound[2] ) ) ) ) as $row ) {
			$rows .= '<div><dt>' . esc_html( $row[0] ) . '</dt><dd>' . $row[1] . '</dd></div>';
		}
		if ( '' === $rows ) {
			return $html;
		}
		self::facts_style();
		return '<dl class="leitvia-entry-facts ' . self::FACTS . '">' . $rows . '</dl>' . $html;
	}

	/**
	 * Label and HTML value of each fact of an entry: the declared fields in their order, a start and end of the same
	 * kind (two times, two dates) as one span, the terms of its taxonomies and the entries its relations link, in either
	 * direction, linked to their pages. A taxonomy or relation is named singular for one term or entry, a relation by the
	 * type it links. Images, galleries, yes or no fields and fields about consent stay out; they are shown elsewhere,
	 * are settings or are not for visitors.
	 *
	 * @param \WP_Post $post  Entry.
	 * @param string[] $leave Keys of fields and relations to leave out, such as those the content binds.
	 * @return list<array{0: string, 1: string}>
	 */
	public static function fact_rows( \WP_Post $post, array $leave = array() ): array {
		$model = Model::current();
		// facts false in the model leaves a field out; a key about consent stays out also in models without it.
		$fields = array_filter( Bindings::fields( $post->post_type ), static fn( $field, $key ): bool => false !== ( $field['facts'] ?? true ) && ! in_array( $field['type'] ?? '', array( 'image', 'gallery', 'boolean' ), true ) && ! str_contains( (string) $key, 'consent' ) && ! in_array( (string) $key, $leave, true ), ARRAY_FILTER_USE_BOTH );
		$keys   = array_map( 'strval', array_keys( $fields ) );
		$rows   = array();
		$skip   = '';
		foreach ( $keys as $i => $key ) {
			if ( $key === $skip ) {
				continue;
			}
			$span = self::span( $post, $fields, $key, $keys[ $i + 1 ] ?? '' );
			if ( null !== $span ) {
				$skip   = (string) ( $keys[ $i + 1 ] ?? '' );
				$rows[] = $span;
				continue;
			}
			$value = self::fact_value( $post, $key, $fields[ $key ] );
			if ( '' !== $value ) {
				$rows[] = array( (string) ( $fields[ $key ]['label'] ?? $key ), $value );
			}
		}
		foreach ( (array) ( $model['taxonomies'] ?? array() ) as $key => $taxonomy ) {
			$terms = in_array( $post->post_type, (array) ( $taxonomy['postTypes'] ?? array() ), true ) ? get_the_terms( $post, (string) $key ) : false;
			if ( is_array( $terms ) && $terms ) {
				$rows[] = array( Languages::label( (array) $taxonomy, ( 1 === count( $terms ) ? 'singularLabel' : 'label' ) ), esc_html( implode( ', ', wp_list_pluck( $terms, 'name' ) ) ) );
			}
		}
		foreach ( (array) ( $model['relations'] ?? array() ) as $key => $relation ) {
			$key = (string) $key;
			if ( ( $relation['from'] ?? '' ) === $post->post_type ) {
				if ( in_array( $key, $leave, true ) ) {
					continue;
				}
				$other = (string) ( $relation['to'] ?? '' );
				$ids   = array_map( 'absint', (array) get_post_meta( $post->ID, $key, true ) );
			} elseif ( ( $relation['to'] ?? '' ) === $post->post_type ) {
				$other = (string) ( $relation['from'] ?? '' );
				$ids   = self::linking( $post->ID, $other, $key );
			} else {
				continue;
			}
			$links = array();
			foreach ( $ids as $id ) {
				$target = Bindings::readable_post( (int) $id, false );
				if ( ! $target || $other !== $target->post_type || 'publish' !== $target->post_status ) {
					continue;
				}
				$title   = esc_html( wp_strip_all_tags( get_the_title( $target ) ) );
				$links[] = is_post_type_viewable( $other ) ? '<a href="' . esc_url( (string) get_permalink( $target ) ) . '">' . $title . '</a>' : $title;
			}
			if ( $links ) {
				// The name of the linked type; the label of the relation describes it for editors ("Speakers of the session").
				$type   = (array) ( $model['postTypes'][ $other ] ?? array() );
				$label  = Languages::label( $type, ( 1 === count( $links ) ? 'singularLabel' : 'label' ) );
				$rows[] = array( (string) ( '' !== (string) $label ? $label : ( $relation['label'] ?? $key ) ), implode( ', ', $links ) );
			}
		}
		return $rows;
	}

	/**
	 * IDs of the published entries of a type whose relation list holds an entry, in menu order.
	 *
	 * @param int    $entry Linked entry.
	 * @param string $type  Post type that holds the relation.
	 * @param string $key   Relation key.
	 * @return list<int>
	 */
	private static function linking( int $entry, string $type, string $key ): array {
		// shortcut: the list is stored serialized, so the query finds the ID as text and the filter checks each match; at
		// most 50 entries, a lookup table of relations replaces this once lists grow large.
		$ids = get_posts(
			array(
				'post_type'   => $type,
				'post_status' => 'publish',
				'numberposts' => 50,
				'fields'      => 'ids',
				'orderby'     => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One relation key, on the page of one entry.
					'relation' => 'OR',
					array(
						'key'     => $key,
						'value'   => 'i:' . $entry . ';',
						'compare' => 'LIKE',
					),
					array(
						'key'     => $key,
						'value'   => '"' . $entry . '";',
						'compare' => 'LIKE',
					),
				),
			)
		);
		return array_values( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => in_array( $entry, array_map( 'absint', (array) get_post_meta( $id, $key, true ) ), true ) ) );
	}

	/**
	 * A start and the end that follows it among the facts, both of the same kind (time, date, date and time) and both
	 * set, as one fact: label Time or Period and the value "9:30 to 10:15". Null when the two are no such pair.
	 * entry-list of the Pro add-on uses it too.
	 *
	 * @param \WP_Post                            $post   Entry or repeater row.
	 * @param array<string, array<string, mixed>> $fields Declared fields.
	 * @param string                              $key    Field of the start.
	 * @param string                              $next   Field after it, '' for none.
	 * @return array{0: string, 1: string}|null Label and escaped HTML.
	 */
	public static function span( \WP_Post $post, array $fields, string $key, string $next ): ?array {
		$type = (string) ( $fields[ $key ]['type'] ?? '' );
		if ( '' === $next || ! in_array( $type, array( 'date', 'datetime', 'time' ), true ) || ( $fields[ $next ]['type'] ?? '' ) !== $type ) {
			return null;
		}
		$start = self::fact_value( $post, $key, $fields[ $key ] );
		$end   = '' === $start ? '' : self::fact_value( $post, $next, $fields[ $next ] );
		return '' === $end ? null : array(
			'time' === $type ? __( 'Time', 'leitvia-studio' ) : __( 'Period', 'leitvia-studio' ),
			/* translators: 1: start, 2: end of a span of time, such as 9:30 to 10:15. */
			sprintf( esc_html__( '%1$s to %2$s', 'leitvia-studio' ), $start, $end ),
		);
	}

	/**
	 * Escaped HTML of a field of an entry for its facts: in the display format and unit the model gives the field
	 * (format, unit), as the binding arguments of the same name show it, else value().
	 *
	 * @param \WP_Post             $post  Entry or repeater row.
	 * @param string               $key   Field key.
	 * @param array<string, mixed> $field Field declaration.
	 */
	public static function fact_value( \WP_Post $post, string $key, array $field ): string {
		if ( empty( $field['format'] ) ) {
			return self::value( $field, get_post_meta( $post->ID, $key, true ) );
		}
		// The source leitvia/meta formats for a paragraph, whose content it escapes.
		$block          = new \WP_Block( array( 'blockName' => 'core/paragraph' ) );
		$block->context = array(
			'postId'   => $post->ID,
			'postType' => $post->post_type,
		);
		return (string) Bindings::meta_value(
			array(
				'key'    => $key,
				'format' => (string) $field['format'],
				'unit'   => (string) ( $field['unit'] ?? '' ),
			),
			$block,
			'content'
		);
	}

	/**
	 * A stored field value as escaped HTML for visitors: dates and times in the site format, options by label, Yes for
	 * a true boolean ('' for false), numbers in the site locale (whole numbers as they are, a year reads 2009), links for
	 * email and URL, line breaks of a textarea; '' for an empty value. entry-list of the Pro add-on uses it too.
	 *
	 * @param array<string, mixed> $field Field declaration.
	 * @param mixed                $raw   Stored value.
	 */
	public static function value( array $field, $raw ): string {
		if ( ! is_scalar( $raw ) || '' === (string) $raw ) {
			return '';
		}
		$raw = (string) $raw;
		switch ( $field['type'] ?? 'text' ) {
			case 'date':
			case 'datetime':
			case 'time':
				$formats = array(
					'date'     => get_option( 'date_format' ),
					'datetime' => get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
					'time'     => get_option( 'time_format' ),
				);
				$date    = date_create_immutable( $raw, wp_timezone() );
				return $date ? esc_html( (string) wp_date( (string) $formats[ $field['type'] ], $date->getTimestamp() ) ) : '';
			case 'boolean':
				return in_array( $raw, array( '1', 'true' ), true ) ? esc_html__( 'Yes', 'leitvia-studio' ) : '';
			case 'select':
				return esc_html( (string) ( $field['options'][ $raw ] ?? '' ) );
			case 'number':
				return is_numeric( $raw ) ? esc_html( html_entity_decode( number_format_i18n( (float) $raw, floor( (float) $raw ) === (float) $raw ? 0 : 2 ), ENT_QUOTES, 'UTF-8' ) ) : '';
			case 'integer':
				return is_numeric( $raw ) ? esc_html( (string) (int) $raw ) : '';
			case 'email':
				return is_email( $raw ) ? '<a href="' . esc_url( 'mailto:' . $raw ) . '">' . esc_html( $raw ) . '</a>' : '';
			case 'url':
				return '' !== esc_url( $raw ) ? '<a href="' . esc_url( $raw ) . '">' . esc_html( $raw ) . '</a>' : '';
			case 'textarea':
				// One <br> per line break and no new line, so a list row or a fact stays on one line of markup.
				return str_replace( array( "\r\n", "\n", "\r" ), '<br>', esc_html( $raw ) );
			case 'image':
			case 'gallery':
				return '';
			default:
				return esc_html( $raw );
		}
	}

	/**
	 * The rules of facts lists and of featured images in their own format, once per page that has one. The facts of an
	 * entry are rows ruled in the stroke colour, the label muted beside its value; on a narrow screen the value moves
	 * under its label.
	 */
	private static function facts_style(): void {
		if ( ! wp_style_is( 'leitvia-studio-facts', 'registered' ) ) {
			$list  = '.leitvia-entry-facts';
			$image = '.wp-block-post-featured-image.' . self::NATURAL;
			wp_register_style( 'leitvia-studio-facts', false, array(), LEITVIA_STUDIO_VERSION );
			wp_add_inline_style(
				'leitvia-studio-facts',
				'.' . self::FACTS . ' dt,.' . self::FACTS . ' dd{margin:0}'
				. $list . '{padding:0;border-bottom:.0625rem solid var(--wp--preset--color--stroke)}'
				. $list . '>div{display:flex;flex-wrap:wrap;justify-content:space-between;gap:var(--wp--preset--spacing--xxs) var(--wp--preset--spacing--m);padding-block:var(--wp--preset--spacing--s);border-top:.0625rem solid var(--wp--preset--color--stroke)}'
				. $list . ' dt{color:var(--wp--preset--color--ink-muted)}'
				. $list . ' dd{max-inline-size:100%;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}'
				. $image . '{max-inline-size:100%}' . $image . ' img{block-size:auto}'
			);
		}
		wp_enqueue_style( 'leitvia-studio-facts' );
	}

	/**
	 * Drops the part of a byline that names the author ("By" and the author block) when the post has no author to
	 * show, as with post types without author support. Runs on render_block_core/group.
	 *
	 * @param string               $html  Block HTML.
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function hide_empty_author( string $html, array $block ): string {
		$names = array_column( (array) $block['innerBlocks'], 'blockName' );
		return in_array( 'core/post-author-name', $names, true ) && ! str_contains( $html, 'wp-block-post-author-name' ) ? '' : $html;
	}
}
