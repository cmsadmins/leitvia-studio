<?php
/**
 * Index of the patterns every post uses.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Lab;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps one _leitvia_uses row per used pattern reference on every post, so "where is this pattern used" is one indexed
 * meta query. Theme templates from files are not posts; used_by() parses them live.
 */
final class Usage_Index {

	/**
	 * Meta key of the index, one row per reference.
	 */
	public const META = '_leitvia_uses';

	/**
	 * Option that marks the index as built for every existing post.
	 */
	public const BUILT = 'leitvia_studio_usage_index_built';

	/**
	 * Most posts used_by() lists.
	 */
	public const LIMIT = 100;

	/**
	 * Post types that are never indexed.
	 */
	private const SKIP = array( 'attachment', 'revision', 'leitvia_tokens' );

	/**
	 * References per theme template file, by stylesheet, for the current request.
	 *
	 * @var array<string, array<string, array{template: \WP_Block_Template, refs: list<string>}>>
	 */
	private static array $files = array();

	/**
	 * Rewrites the index of a saved post. Runs on save_post.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public static function index( int $post_id, \WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! in_array( $post->post_type, self::types(), true ) ) {
			return;
		}
		delete_post_meta( $post_id, self::META );
		foreach ( Status::refs( $post->post_content ) as $ref ) {
			// Not unique: one row per reference, so the lookup by meta_key and meta_value uses the table index.
			add_post_meta( $post_id, self::META, $ref );
		}
	}

	/**
	 * Indexed post types: every type in the REST API except attachments and token sets.
	 *
	 * @return list<string>
	 */
	public static function types(): array {
		return array_values( array_diff( get_post_types( array( 'show_in_rest' => true ) ), self::SKIP ) );
	}

	/**
	 * Indexes one batch of posts of every indexed type in ID order, after the last ID of the previous batch. Only a run
	 * that started at 0 marks the index as built when its last batch is done.
	 *
	 * @param int $after Last post ID of the previous batch, 0 to start.
	 * @param int $limit Batch size.
	 * @return array{done: bool, next: int}
	 */
	public static function reindex( int $after, int $limit = 50 ): array {
		global $wpdb;
		$limit  = max( 1, $limit );
		$after  = max( 0, $after );
		$types  = self::types();
		$status = array_values( array_diff( get_post_stati(), array( 'auto-draft', 'inherit' ) ) );
		if ( 0 === $after ) {
			// A run from the start resets the flag to 0 instead of deleting it: the option then exists, which the last
			// batch takes as proof that this run covered every post from ID 1. A run resumed from a later ID finds no
			// option and leaves the flag alone, and a deactivation in between deletes it, so that run never counts.
			update_option( self::BUILT, 0, false );
		}
		$ids = array_map(
			'intval',
			$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Keyset paging; WP_Query pages only by OFFSET.
				$wpdb->prepare(
					'SELECT ID FROM %i WHERE ID > %d AND post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND post_status IN (' . implode( ',', array_fill( 0, count( $status ), '%s' ) ) . ') ORDER BY ID ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built above.
					array_merge( array( $wpdb->posts, $after ), $types, $status, array( $limit ) )
				)
			)
		);
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post ) {
				self::index( $id, $post );
			}
		}
		$done = count( $ids ) < $limit;
		if ( $done && false !== get_option( self::BUILT ) ) {
			update_option( self::BUILT, 1, false );
		}
		return array(
			'done' => $done,
			'next' => $ids ? end( $ids ) : $after,
		);
	}

	/**
	 * Whether every existing post went through the index once.
	 */
	public static function is_built(): bool {
		return (bool) get_option( self::BUILT );
	}

	/**
	 * Posts and theme templates that use a pattern directly, as far as the current user may read them.
	 *
	 * @param string    $ref  Pattern reference.
	 * @param bool|null $more Set to true when more than LIMIT posts use the pattern and the list is cut.
	 * @param-out bool $more
	 * @return list<array{id: int|string, type: string, type_label: string, title: string, status: string, status_label: string, edit_url: string}>
	 */
	public static function used_by( string $ref, ?bool &$more = null ): array {
		$query = array(
			'post_type'              => self::types(),
			'post_status'            => 'any',
			'posts_per_page'         => self::LIMIT + 1,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'meta_key'               => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Indexed lookup, see index().
			'meta_value'             => $ref, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Indexed lookup, see index().
			// Templates and template parts in the database belong to a theme; only those of the active theme count.
			'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Few template posts.
				'relation' => 'OR',
				array(
					'taxonomy' => 'wp_theme',
					'operator' => 'NOT EXISTS',
				),
				array(
					'taxonomy' => 'wp_theme',
					'field'    => 'name',
					'terms'    => get_stylesheet(),
				),
			),
		);
		// Filter in SQL before the limit, so unreadable drafts and private posts of others cannot push readable ones out
		// of the list. Capabilities differ per post type: every status of the types whose private posts and posts of
		// others the user may handle, only public posts of the other types, plus every own post.
		$full  = array_values(
			array_filter(
				$query['post_type'],
				static function ( string $type ): bool {
					$object = get_post_type_object( $type );
					return $object && current_user_can( $object->cap->read_private_posts ) && current_user_can( $object->cap->edit_others_posts );
				}
			)
		);
		$rest  = array_values( array_diff( $query['post_type'], $full ) );
		$found = array();
		if ( $full ) {
			$found[] = get_posts( array( 'post_type' => $full ) + $query );
		}
		if ( $rest ) {
			$found[] = get_posts(
				array(
					'post_type'   => $rest,
					'post_status' => array_values( get_post_stati( array( 'public' => true ) ) ),
				) + $query
			);
			$found[] = get_posts(
				array(
					'post_type' => $rest,
					'author'    => get_current_user_id(),
				) + $query
			);
		}
		$posts = array();
		foreach ( array_merge( ...$found ) as $post ) {
			$posts[ $post->ID ] = $post;
		}
		usort( $posts, static fn( \WP_Post $a, \WP_Post $b ): int => strcasecmp( $a->post_title, $b->post_title ) );
		$more  = count( $posts ) > self::LIMIT;
		$posts = array_slice( $posts, 0, self::LIMIT );
		$items = array();
		foreach ( $posts as $post ) {
			if ( ! current_user_can( 'read_post', $post->ID ) ) {
				continue;
			}
			$type    = get_post_type_object( $post->post_type );
			$status  = get_post_status_object( $post->post_status );
			$items[] = array(
				'id'           => $post->ID,
				'type'         => $post->post_type,
				'type_label'   => $type ? (string) $type->labels->singular_name : $post->post_type,
				'title'        => get_the_title( $post ),
				'status'       => $post->post_status,
				'status_label' => $status ? (string) $status->label : $post->post_status,
				'edit_url'     => current_user_can( 'edit_post', $post->ID ) ? (string) get_edit_post_link( $post->ID, 'raw' ) : '',
			);
		}
		foreach ( self::theme_files() as $id => $file ) {
			if ( ! in_array( $ref, $file['refs'], true ) ) {
				continue;
			}
			$type    = get_post_type_object( $file['template']->type );
			$items[] = array(
				'id'           => $id,
				'type'         => $file['template']->type,
				'type_label'   => $type ? (string) $type->labels->singular_name : $file['template']->type,
				'title'        => (string) $file['template']->title,
				'status'       => 'publish',
				'status_label' => __( 'Theme file', 'leitvia-studio' ),
				'edit_url'     => current_user_can( 'edit_theme_options' ) ? add_query_arg(
					array(
						'postType' => $file['template']->type,
						'postId'   => rawurlencode( $id ),
					),
					admin_url( 'site-editor.php' )
				) : '',
			);
		}
		return $items;
	}

	/**
	 * Posts of public types that use each pattern, as far as the user may read them, sorted by title: ID, title and the
	 * address of the post, for the first $anchored of each pattern at the section of the pattern where it has an HTML
	 * anchor. One query for all patterns; at most LIMIT posts per pattern.
	 *
	 * @param string[] $refs     Pattern references.
	 * @param int      $anchored Posts per pattern whose content is read for the anchor.
	 * @phpstan-param list<string> $refs
	 * @return array<string, list<array{id: int, title: string, url: string}>>
	 */
	public static function pages( array $refs, int $anchored = 3 ): array {
		global $wpdb;
		$types = array_values( array_filter( self::types(), 'is_post_type_viewable' ) );
		if ( ! $refs || ! $types ) {
			return array();
		}
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One indexed lookup for a page of the Lab.
			$wpdb->prepare(
				'SELECT m.meta_value, p.ID FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value IN (' . implode( ',', array_fill( 0, count( $refs ), '%s' ) ) . ') AND p.post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit') ORDER BY p.post_title, p.ID", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built per value.
				array_merge( array( $wpdb->postmeta, $wpdb->posts, self::META ), $refs, $types )
			)
		);
		_prime_post_caches( array_map( 'intval', wp_list_pluck( (array) $rows, 'ID' ) ), false, false );
		$found = array();
		foreach ( (array) $rows as $row ) {
			$ref  = (string) $row->meta_value;
			$post = get_post( (int) $row->ID );
			$list = $found[ $ref ] ?? array();
			if ( ! $post || count( $list ) >= self::LIMIT || ! current_user_can( 'read_post', $post->ID ) ) {
				continue;
			}
			$anchor        = count( $list ) < $anchored ? self::anchor( $post->post_content, $ref ) : '';
			$list[]        = array(
				'id'    => $post->ID,
				'title' => get_the_title( $post ),
				'url'   => self::view_url( $post, $anchor ),
			);
			$found[ $ref ] = $list;
		}
		return $found;
	}

	/**
	 * Every pattern reference that a post of an indexed type (any status but trash) or a template of the active theme
	 * uses, for the filter used or unused of the Lab.
	 *
	 * @return array<string, true>
	 */
	public static function used_refs(): array {
		global $wpdb;
		$types = self::types();
		$refs  = $types ? (array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One indexed read for a filter of the Lab.
			$wpdb->prepare(
				'SELECT DISTINCT m.meta_value FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit')", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built per type.
				array_merge( array( $wpdb->postmeta, $wpdb->posts, self::META ), $types )
			)
		) : array();
		foreach ( self::theme_files() as $file ) {
			$refs = array_merge( $refs, $file['refs'] );
		}
		return array_fill_keys( array_map( 'strval', $refs ), true );
	}

	/**
	 * Whether anything uses a pattern, whoever may read it: the IDs of the posts of every indexed type and status but
	 * trash, plus 0 when a template of the active theme does. For decisions that must not miss a use (trash, delete).
	 *
	 * @param string $ref Pattern reference.
	 * @return list<int>
	 */
	public static function in_use( string $ref ): array {
		global $wpdb;
		$types = self::types();
		$ids   = $types ? array_map(
			'intval',
			(array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One indexed lookup before a pattern is removed.
				$wpdb->prepare(
					'SELECT DISTINCT p.ID FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit') ORDER BY p.ID LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built per type.
					array_merge( array( $wpdb->postmeta, $wpdb->posts, self::META, $ref ), $types, array( self::LIMIT ) )
				)
			)
		) : array();
		foreach ( self::theme_files() as $file ) {
			if ( in_array( $ref, $file['refs'], true ) ) {
				$ids[] = 0;
				break;
			}
		}
		return array_values( $ids );
	}

	/**
	 * Address of a post for a person who checks it: the permalink when it is published, else its preview; with the
	 * anchor of a section when one is given.
	 *
	 * @param \WP_Post $post   Post.
	 * @param string   $anchor HTML anchor, '' for none.
	 */
	public static function view_url( \WP_Post $post, string $anchor = '' ): string {
		$url = 'publish' === $post->post_status ? (string) get_permalink( $post ) : (string) get_preview_post_link( $post );
		return '' === $anchor || '' === $url ? $url : $url . '#' . rawurlencode( $anchor );
	}

	/**
	 * HTML anchor of a section of the pattern in block markup, '' when no section of it has one.
	 *
	 * @param string $content Block markup.
	 * @param string $ref     Pattern reference.
	 */
	public static function anchor( string $content, string $ref ): string {
		foreach ( self::sections( parse_blocks( $content ), $ref ) as $block ) {
			$anchor = (string) ( $block['attrs']['anchor'] ?? '' );
			if ( '' !== $anchor ) {
				return $anchor;
			}
		}
		return '';
	}

	/**
	 * Links and images of the copies of a pattern in block markup that the pattern itself does not have (page) and
	 * those of the pattern its copies do not have (pattern), at most 20 each. Only copies inserted with
	 * metadata.patternName count; a synced pattern (core/block) or core/pattern is the pattern itself. Null when the
	 * markup holds no such copy.
	 *
	 * @param string $content Block markup of the post.
	 * @param string $ref     Pattern reference.
	 * @return array{links: array{page: list<string>, pattern: list<string>}, images: array{page: list<string>, pattern: list<string>}}|null
	 */
	public static function differences( string $content, string $ref ): ?array {
		$sections = self::sections( parse_blocks( $content ), $ref );
		if ( ! $sections ) {
			return null;
		}
		$source = Status::content( $ref );
		$page   = self::targets( implode( '', array_map( array( self::class, 'html' ), $sections ) ) );
		$own    = self::targets( $source );
		$result = array();
		foreach ( array( 'links', 'images' ) as $kind ) {
			$result[ $kind ] = array(
				'page'    => array_slice( array_values( array_diff( $page[ $kind ], $own[ $kind ] ) ), 0, 20 ),
				'pattern' => array_slice( array_values( array_diff( $own[ $kind ], $page[ $kind ] ) ), 0, 20 ),
			);
		}
		return $result;
	}

	/**
	 * Blocks inserted from the pattern (metadata.patternName), at any depth outside other inserted copies.
	 *
	 * @param array<array<string, mixed>> $blocks Parsed blocks.
	 * @param string                      $ref    Pattern reference.
	 * @return list<array<string, mixed>>
	 */
	private static function sections( array $blocks, string $ref ): array {
		$found = array();
		foreach ( $blocks as $block ) {
			$name = (string) ( $block['attrs']['metadata']['patternName'] ?? '' );
			if ( '' !== $name && Status::of_name( $name ) === $ref ) {
				$found[] = $block;
			} elseif ( '' === $name ) {
				$found = array_merge( $found, self::sections( (array) ( $block['innerBlocks'] ?? array() ), $ref ) );
			}
		}
		return $found;
	}

	/**
	 * HTML of a parsed block and all its inner blocks, in no particular order; enough to collect its links and images.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function html( array $block ): string {
		return (string) ( $block['innerHTML'] ?? '' ) . implode( '', array_map( array( self::class, 'html' ), (array) ( $block['innerBlocks'] ?? array() ) ) );
	}

	/**
	 * Distinct link targets and image addresses of block markup, without empty ones.
	 *
	 * @param string $markup Block markup.
	 * @return array{links: list<string>, images: list<string>}
	 */
	private static function targets( string $markup ): array {
		$found     = array(
			'links'  => array(),
			'images' => array(),
		);
		$processor = new \WP_HTML_Tag_Processor( $markup );
		while ( $processor->next_tag() ) {
			$tag   = $processor->get_tag();
			$value = 'A' === $tag ? $processor->get_attribute( 'href' ) : ( 'IMG' === $tag ? $processor->get_attribute( 'src' ) : null );
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$found[ 'A' === $tag ? 'links' : 'images' ][ trim( $value ) ] = true;
			}
		}
		return array_map( 'array_keys', $found );
	}

	/**
	 * Patterns a pattern uses directly.
	 *
	 * @param string $ref Pattern reference.
	 * @return list<string>
	 */
	public static function uses( string $ref ): array {
		return Status::parts( $ref );
	}

	/**
	 * Least mature effective status of the patterns a post uses, '' when it uses none. A deprecated pattern counts
	 * as draft, as it does inside patterns.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function post_status( int $post_id ): string {
		$result = '';
		foreach ( (array) get_post_meta( $post_id, self::META, false ) as $ref ) {
			$status = Status::effective( (string) $ref );
			$status = 'deprecated' === $status ? 'draft' : $status;
			if ( '' === $result || Status::RANK[ $status ] < Status::RANK[ $result ] ) {
				$result = $status;
			}
		}
		return $result;
	}

	/**
	 * Theme templates and template parts that exist only as files, with the patterns they use.
	 *
	 * @return array<string, array{template: \WP_Block_Template, refs: list<string>}>
	 */
	private static function theme_files(): array {
		$theme = get_stylesheet();
		if ( ! isset( self::$files[ $theme ] ) ) {
			self::$files[ $theme ] = array();
			foreach ( array( 'wp_template', 'wp_template_part' ) as $type ) {
				foreach ( get_block_templates( array(), $type ) as $template ) {
					// Templates edited in the site editor live in the database and are indexed like posts.
					if ( ! $template->wp_id ) {
						self::$files[ $theme ][ $template->id ] = array(
							'template' => $template,
							'refs'     => Status::refs( (string) $template->content ),
						);
					}
				}
			}
		}
		return self::$files[ $theme ];
	}
}
