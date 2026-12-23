<?php
/**
 * Change packages: what agents propose instead of writing live.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

use LeitviaStudio\Tokens\Compiler;

defined( 'ABSPATH' ) || exit;

/**
 * Post type leitvia_package. post_content holds the operations as JSON, meta _leitvia_package_state the state, meta
 * _leitvia_package_key the package key of the agent's task. The author is the agent user.
 *
 * Applying replays each stored operation through Pipeline::run() live; the operation carries its complete new state,
 * so no callback is stored. A later operation on the same target builds on the state of the earlier one (follows) and
 * applies on the hash the earlier one left. A setting with target page points to a page the package creates and gets
 * its ID when applied. An applied operation keeps applied (post, hash after the write, snapshot),
 * an operation whose own fields changed since it was written keeps conflict (op, base_hash, current_hash, fields: what
 * changed since). An operation on a post applies while the fields and meta keys it changes stayed as they were
 * (merged()), and its preview shows the same merge. Rolling back writes the snapshots back through the pipeline,
 * newest first, only while every target still has the hash the package left.
 */
final class Packages {

	public const POST_TYPE = 'leitvia_package';

	public const STATE_META = '_leitvia_package_state';

	public const KEY_META = '_leitvia_package_key';

	/**
	 * Snapshot ID of the live write a package records, see record().
	 */
	public const SNAPSHOT_META = '_leitvia_package_snapshot';

	/**
	 * Number of changed blocks per operation ID, counted when the operation is added, see label().
	 */
	public const CHANGES_META = '_leitvia_package_changes';

	/**
	 * The recipe run that made the package (registry name, "#", UUID of the run), see Recipes::running() and recipes().
	 */
	public const RECIPE_META = '_leitvia_package_recipe';

	public const STATES = array( 'open', 'applied', 'partial', 'rejected', 'rolled_back' );

	/**
	 * Option name of the lock apply() and rollback() hold, followed by the package ID, see lock().
	 */
	public const LOCK_PREFIX = 'leitvia_studio_package_lock_';

	/**
	 * Seconds after which a lock counts as left behind by a request that died, at the least; see lock_ttl().
	 */
	private const LOCK_TTL = 300;

	/**
	 * Values of the locks this request holds, by package ID, see lock().
	 *
	 * @var array<int, string>
	 */
	private static array $locks = array();

	/**
	 * Folder below uploads for files of operations that are not applied yet, see stash_file().
	 */
	public const PRIVATE_DIR = 'leitvia-studio/private';

	/**
	 * The folder of PRIVATE_DIR before 1.3.10; migrate_private_dir() moves its content.
	 */
	public const LEGACY_PRIVATE_DIR = 'leitvia-private';

	/**
	 * Registers the post type: not public, not in REST, edit_theme_options for every capability. Runs on init.
	 */
	public static function register(): void {
		$caps = array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'read_private_posts', 'create_posts' );
		register_post_type(
			self::POST_TYPE,
			array(
				'label'        => __( 'Change packages', 'leitvia-studio' ),
				'public'       => false,
				'show_in_rest' => false,
				'rewrite'      => false,
				'query_var'    => false,
				'supports'     => array( 'title', 'author' ),
				'map_meta_cap' => false,
				'capabilities' => array_fill_keys( $caps, 'edit_theme_options' ),
			)
		);
	}

	/**
	 * Appends an operation to the open package of the current user with the same key, or to a new package.
	 *
	 * @param string               $key   Package key from the input, '' for a package of its own.
	 * @param array<string, mixed> $entry Operation as stored: ability, area, target, base_hash, level, kinds, state,
	 *                                    findings.
	 * @return int|\WP_Error Package ID.
	 */
	public static function add( string $key, array $entry ) {
		$id         = '' !== $key ? self::find( $key ) : 0;
		$operations = $id ? self::operations( $id ) : array();
		// A template or template part the package creates already, by the same slug: the new state takes its place, so
		// applying creates one post and not <slug>-2.
		$waiting = empty( $entry['target']['post'] ) ? self::waiting_create( $operations, (string) ( $entry['target']['post_type'] ?? '' ), (string) ( $entry['state']['post_name'] ?? '' ) ) : array();
		// So does a term the package creates already in the same taxonomy with the same slug: a repeat makes one term.
		if ( ! $waiting && isset( $entry['target']['term'] ) && ! $entry['target']['term'] ) {
			$waiting = self::waiting_term( $operations, (string) ( $entry['target']['taxonomy'] ?? '' ), (string) ( $entry['state']['term']['slug'] ?? '' ) );
		}
		if ( $waiting ) {
			$entry      = array( 'id' => (int) $waiting['id'] ) + $entry;
			$operations = array_map( static fn( array $earlier ): array => (int) $earlier['id'] === $entry['id'] ? $entry : $earlier, $operations );
			$saved      = self::save( $id, $operations );
			return is_wp_error( $saved ) ? $saved : $id;
		}
		$entry = array( 'id' => count( $operations ) + 1 ) + $entry;
		// Counted now: once applied, the diff against the live state is empty, and the list title must not change.
		$changes = self::changed_blocks( $entry, $operations );
		$counts  = $id ? array_filter( (array) get_post_meta( $id, self::CHANGES_META, true ), 'is_int' ) : array();
		if ( null !== $changes ) {
			$counts[ $entry['id'] ] = $changes;
		}
		if ( $id ) {
			$saved = self::save( $id, array_merge( $operations, array( $entry ) ) );
			if ( ! is_wp_error( $saved ) && null !== $changes ) {
				update_post_meta( $id, self::CHANGES_META, $counts );
			}
			return $saved;
		}
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => self::POST_TYPE,
					'post_status'  => 'private',
					'post_title'   => '' !== $key ? $key : (string) $entry['ability'],
					'post_content' => self::json( array( $entry ) ),
					'meta_input'   => array(
						self::STATE_META => 'open',
						self::KEY_META   => $key,
					) + array_filter(
						array(
							self::CHANGES_META => $counts,
							self::RECIPE_META  => Recipes::running(),
						)
					),
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		/**
		 * Fires after a change package was created.
		 *
		 * @param int                  $id    Package ID.
		 * @param array<string, mixed> $entry Its first operation.
		 */
		do_action( 'leitvia_studio_package_created', $id, $entry );
		return $id;
	}

	/**
	 * A change package for a live write that had none, with the write as applied operation: the inbox shows it and
	 * rollback() can undo it. The same write gets the same package (found by its snapshot). 0 when it cannot be stored.
	 * With into, the write joins that applied package of a batch instead, after an earlier write to the same target as
	 * the operation that follows it, so rollback() checks that target through the last one.
	 *
	 * @param Operation            $op     Operation that was written live.
	 * @param array<string, mixed> $result Result of Pipeline::run(): level, kinds, target, hash and snapshot.
	 * @param int                  $into   Applied package of the same batch, 0 for a package of its own.
	 */
	public static function record( Operation $op, array $result, int $into = 0 ): int {
		$snapshot = (int) $result['snapshot'];
		$found    = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'private',
				'author'         => get_current_user_id(),
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'meta_key'       => self::SNAPSHOT_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Few packages per user.
				'meta_value'     => (string) $snapshot, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Few packages per user.
			)
		);
		if ( $found ) {
			return (int) $found[0];
		}
		$post = (int) ( $result['target']['post'] ?? $result['target']['term'] ?? $result['target']['attribute'] ?? $result['target']['review'] ?? 0 );
		// A new post or term is recorded under the ID it got.
		$target = match ( true ) {
			isset( $op->target['term'] ) => array( 'term' => $post ) + $op->target,
			$op->no_post()               => $op->target,
			default                      => array( 'post' => $post ) + $op->target,
		};
		$entry = array(
			'ability'   => $op->ability,
			'area'      => $op->area,
			'target'    => $target,
			'base_hash' => '',
			'level'     => (string) $result['level'],
			'kinds'     => (array) $result['kinds'],
			'state'     => Diff::current( new Operation( $op->ability, $op->area, $target, '', static fn( array $state ): array => $state ) ),
			'findings'  => array(),
			'applied'   => array(
				'post'     => $post,
				'hash'     => (string) $result['hash'],
				'snapshot' => $snapshot,
			),
		);
		if ( $into ) {
			$operations = self::operations( $into );
			foreach ( $operations as $earlier ) {
				if ( self::same_target( (array) $earlier['target'], $target ) ) {
					$entry['follows'] = (int) $earlier['id'];
				}
			}
			$saved = self::save( $into, array_merge( $operations, array( array( 'id' => count( $operations ) + 1 ) + $entry ) ) );
			return is_wp_error( $saved ) ? 0 : $into;
		}
		$id = self::add( '', $entry );
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		self::set_state( $id, 'applied' );
		update_post_meta( $id, self::SNAPSHOT_META, $snapshot );
		return $id;
	}

	/**
	 * The last operation of the open package with the operation's key on the same existing target that is neither
	 * applied nor in conflict, an empty array for none. A new write to that target builds on its state.
	 *
	 * @param Operation $op Operation.
	 * @return array<string, mixed>
	 */
	public static function follows( Operation $op ): array {
		$id   = '' !== $op->package && ! $op->creates() && ! $op->creates_term() ? self::find( $op->package ) : 0;
		$last = array();
		foreach ( $id ? self::operations( $id ) : array() as $entry ) {
			if ( ! isset( $entry['applied'] ) && ! isset( $entry['conflict'] ) && self::same_target( (array) $entry['target'], $op->target ) ) {
				$last = $entry;
			}
		}
		return $last;
	}

	/**
	 * Whether two operation targets name the same option, term, attribute, review or post.
	 *
	 * @param array<string, mixed> $a Target.
	 * @param array<string, mixed> $b Target.
	 */
	private static function same_target( array $a, array $b ): bool {
		$key = static fn( array $target ): string => match ( true ) {
			isset( $target['option'] ) => 'option:' . $target['option'],
			isset( $target['term'] )      => 'term:' . (int) $target['term'],
			isset( $target['attribute'] ) => 'attribute:' . (int) $target['attribute'],
			isset( $target['review'] )    => 'review:' . (int) $target['review'],
			default                    => 'post:' . (int) ( $target['post'] ?? 0 ),
		};
		return $key( $a ) === $key( $b );
	}

	/**
	 * The open package of the current user with this key, 0 for none; during a run that settles also the package of
	 * the run that was applied in part.
	 *
	 * @param string $key Package key.
	 */
	public static function find( string $key ): int {
		// A run that settles keeps writing into the package it applied in part, see Recipes::partial().
		$partial = Recipes::partial( $key );
		if ( $partial ) {
			return $partial;
		}
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'private',
				'author'         => get_current_user_id(),
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few packages per user.
					array(
						'key'   => self::KEY_META,
						'value' => $key,
					),
					array(
						'key'   => self::STATE_META,
						'value' => 'open',
					),
				),
			)
		);
		return (int) ( $ids[0] ?? 0 );
	}

	/**
	 * The operation of a package that creates a template or template part with this slug and is not applied yet, an
	 * empty array for none. Other post types may hold the same slug twice on purpose (core numbers them).
	 *
	 * @param list<array<string, mixed>> $operations Operations of the package.
	 * @param string                     $type       Post type, wp_template or wp_template_part.
	 * @param string                     $slug       Slug.
	 * @return array<string, mixed>
	 */
	public static function waiting_create( array $operations, string $type, string $slug ): array {
		if ( '' === $slug || ! in_array( $type, array( 'wp_template', 'wp_template_part' ), true ) ) {
			return array();
		}
		foreach ( $operations as $entry ) {
			if ( empty( $entry['target']['post'] ) && ! isset( $entry['applied'] ) && ( $entry['target']['post_type'] ?? '' ) === $type && ( $entry['state']['post_name'] ?? '' ) === $slug ) {
				return $entry;
			}
		}
		return array();
	}

	/**
	 * The operation of a package that creates a term of this taxonomy with this slug and is not applied yet, an empty
	 * array for none.
	 *
	 * @param list<array<string, mixed>> $operations Operations of the package.
	 * @param string                     $taxonomy   Taxonomy.
	 * @param string                     $slug       Slug.
	 * @return array<string, mixed>
	 */
	public static function waiting_term( array $operations, string $taxonomy, string $slug ): array {
		foreach ( '' === $slug ? array() : $operations as $entry ) {
			if ( self::creates_term( $entry, $taxonomy, $slug ) && ! isset( $entry['applied'] ) ) {
				return $entry;
			}
		}
		return array();
	}

	/**
	 * ID of the term an applied operation of the package created in this taxonomy with this slug, 0 for none.
	 *
	 * @param list<array<string, mixed>> $operations Operations of the package.
	 * @param string                     $taxonomy   Taxonomy.
	 * @param string                     $slug       Slug.
	 */
	private static function created_term( array $operations, string $taxonomy, string $slug ): int {
		foreach ( $operations as $entry ) {
			if ( self::creates_term( $entry, $taxonomy, $slug ) ) {
				return (int) ( $entry['applied']['post'] ?? 0 );
			}
		}
		return 0;
	}

	/**
	 * Whether a stored operation creates a term of this taxonomy with this slug.
	 *
	 * @param array<string, mixed> $entry    Stored operation.
	 * @param string               $taxonomy Taxonomy.
	 * @param string               $slug     Slug.
	 */
	private static function creates_term( array $entry, string $taxonomy, string $slug ): bool {
		return isset( $entry['target']['term'] ) && ! $entry['target']['term'] && ( $entry['target']['taxonomy'] ?? '' ) === $taxonomy && ( $entry['state']['term']['slug'] ?? '' ) === $slug;
	}

	/**
	 * Operations of a package. The last package read stays decoded while its JSON stays the same: detail() and the
	 * summary, label and preview it calls read a large package (hundreds of operations, each with a whole post) several
	 * times per request.
	 *
	 * @param int $id Package ID.
	 * @return list<array<string, mixed>>
	 */
	public static function operations( int $id ): array {
		static $last = array( '', array() );
		$json        = (string) get_post_field( 'post_content', $id, 'raw' );
		if ( '' === $json || $json !== $last[0] ) {
			$operations = json_decode( $json, true );
			$last       = array( $json, is_array( $operations ) ? array_values( $operations ) : array() );
		}
		return $last[1];
	}

	/**
	 * State of a package, '' when it is none.
	 *
	 * @param int $id Package ID.
	 */
	public static function state( int $id ): string {
		return self::POST_TYPE === get_post_type( $id ) ? (string) get_post_meta( $id, self::STATE_META, true ) : '';
	}

	/**
	 * Sets the state of a package.
	 *
	 * @param int    $id    Package ID.
	 * @param string $state One of STATES.
	 */
	public static function set_state( int $id, string $state ): bool {
		if ( self::POST_TYPE !== get_post_type( $id ) || ! in_array( $state, self::STATES, true ) ) {
			return false;
		}
		update_post_meta( $id, self::STATE_META, $state );
		return true;
	}

	/**
	 * Packages for a list, newest first: the newest 100, see page() for more.
	 *
	 * @param int    $author Only packages of this user, 0 for all.
	 * @param string $state  Only packages in this state, '' for all.
	 * @return list<array<string, mixed>> See summary().
	 */
	public static function all( int $author = 0, string $state = '' ): array {
		return self::page( $author, $state )['items'];
	}

	/**
	 * One page of packages, newest first, with the number of all packages that match.
	 *
	 * @param int    $author   Only packages of this user, 0 for all.
	 * @param string $state    Only packages in this state, '' for all.
	 * @param int    $page     Page, from 1.
	 * @param int    $per_page Packages per page.
	 * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, pages: int} Items see summary().
	 */
	public static function page( int $author = 0, string $state = '', int $page = 1, int $per_page = 100 ): array {
		$page     = max( 1, $page );
		$per_page = max( 1, $per_page );
		$args     = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'private',
			'fields'         => 'ids',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => array(
				'date' => 'DESC',
				'ID'   => 'DESC',
			),
		);
		if ( $author ) {
			$args['author'] = $author;
		}
		if ( '' !== $state ) {
			$args['meta_key']   = self::STATE_META; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Few packages.
			$args['meta_value'] = $state; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Same.
		}
		$query = new \WP_Query( $args );
		return array(
			'items'    => array_values( array_map( array( self::class, 'summary' ), wp_parse_id_list( (array) $query->posts ) ) ),
			'total'    => (int) $query->found_posts,
			'page'     => $page,
			'per_page' => $per_page,
			'pages'    => (int) $query->max_num_pages,
		);
	}

	/**
	 * Open or partly applied packages created more than a day ago, oldest first: work an agent left behind.
	 * audit-site reports them (leitvia/stale-package).
	 *
	 * @param int $author Only packages of this user, 0 for all.
	 * @return list<array<string, mixed>> See summary().
	 */
	public static function stale( int $author = 0 ): array {
		$args = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'private',
			'fields'         => 'ids',
			'posts_per_page' => 50,
			'no_found_rows'  => true,
			'order'          => 'ASC',
			'date_query'     => array(
				array(
					'column' => 'post_date_gmt',
					'before' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
				),
			),
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few packages.
				array(
					'key'     => self::STATE_META,
					'value'   => array( 'open', 'partial' ),
					'compare' => 'IN',
				),
			),
		);
		if ( $author ) {
			$args['author'] = $author;
		}
		return array_values( array_map( array( self::class, 'summary' ), array_map( 'intval', get_posts( $args ) ) ) );
	}

	/**
	 * Number of open packages, for the count next to "Agents" in the menu and the MCP instructions.
	 *
	 * @param int $author Only packages of this user, 0 for all.
	 */
	public static function count_open( int $author = 0 ): int {
		$query = new \WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'private',
				'author'         => $author ? $author : null,
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'meta_key'       => self::STATE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Few packages.
				'meta_value'     => 'open', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Same.
			)
		);
		return (int) $query->found_posts;
	}

	/**
	 * A package without its operations: id, title, label (what it changes, in words, see label()), key, author with its name, created (UTC), state, counts per
	 * operation status, the preview link, checks (number of findings and the lowest composition score, null without
	 * one) and verify (the report of the check after writing, see Verify::NOTE_META, null without one).
	 *
	 * @param int $id Package ID.
	 * @return array<string, mixed>
	 */
	public static function summary( int $id ): array {
		$operations = self::operations( $id );
		$counts     = array_count_values( array_map( array( self::class, 'status' ), $operations ) );
		$findings   = array_merge( array(), ...array_map( static fn( array $entry ): array => (array) ( $entry['findings'] ?? array() ), $operations ) );
		$scores     = array_filter( array_column( $findings, 'score' ), 'is_numeric' );
		$author     = (int) get_post_field( 'post_author', $id );
		$verify     = get_post_meta( $id, Verify::NOTE_META, true );
		return array(
			'id'         => $id,
			'title'      => (string) get_post_field( 'post_title', $id, 'raw' ),
			'label'      => self::label( $id ),
			'key'        => (string) get_post_meta( $id, self::KEY_META, true ),
			'author'     => $author,
			'agent'      => \LeitviaStudio\Model\Author_Name::stored( $author ),
			'created'    => (string) get_post_field( 'post_date_gmt', $id ),
			'state'      => self::state( $id ),
			'operations' => $counts + array_fill_keys( array( 'open', 'conflict', 'applied', 'rolled_back' ), 0 ),
			'preview'    => Preview::url( $id ),
			'checks'     => array(
				'findings' => count( $findings ),
				'score'    => $scores ? (int) min( $scores ) : null,
			),
			'verify'     => is_array( $verify ) ? $verify : null,
		);
	}

	/**
	 * What a package changes, in words, for the list: its first change ("Create Page “Services”", "Home: 3 blocks
	 * changed", "Change Navigation Menu “Main”", "Deleted page “Services” (ID 12)") and how many targets it changes
	 * besides. '' without operations.
	 *
	 * @param int $id Package ID.
	 */
	public static function label( int $id ): string {
		$operations = self::operations( $id );
		if ( ! $operations ) {
			return '';
		}
		$first = $operations[0];
		// A title someone gave the package (such as "Design system Harbour, version 2" of Leitvia Pro) says more than
		// its first change; the title add() writes is the key or the ability name.
		$named = (string) get_post_field( 'post_title', $id, 'raw' );
		if ( '' !== $named && ! in_array( $named, array( (string) get_post_meta( $id, self::KEY_META, true ), (string) ( $first['ability'] ?? '' ) ), true ) ) {
			return $named;
		}
		$counts = array_filter( (array) get_post_meta( $id, self::CHANGES_META, true ), 'is_int' );
		$key    = (int) ( $first['id'] ?? 0 );
		// A package from before the count was stored: count once and keep it.
		if ( ! isset( $counts[ $key ] ) ) {
			$changes = self::changed_blocks( $first, array() );
			if ( null !== $changes ) {
				$counts[ $key ] = $changes;
				update_post_meta( $id, self::CHANGES_META, $counts );
			}
		}
		$text = self::describe( $first, $counts[ $key ] ?? null );
		// An operation that follows an earlier one changes the same target again.
		$more = count( array_filter( $operations, static fn( array $entry ): bool => empty( $entry['follows'] ) ) ) - 1;
		return $more > 0
			/* translators: 1: the first change of a package, 2: number of further changes. */
			? sprintf( _n( '%1$s and %2$d more change', '%1$s and %2$d more changes', $more, 'leitvia-studio' ), $text, $more )
			: $text;
	}

	/**
	 * One operation in words, see label().
	 *
	 * @param array<string, mixed> $entry   Stored operation.
	 * @param int|null             $changes Number of changed blocks, null when unknown.
	 */
	private static function describe( array $entry, ?int $changes ): string {
		$target = (array) ( $entry['target'] ?? array() );
		$state  = (array) ( $entry['state'] ?? array() );
		if ( isset( $target['option'] ) ) {
			/* translators: %s: name of the option. */
			return sprintf( __( 'Change setting %s', 'leitvia-studio' ), (string) $target['option'] );
		}
		if ( isset( $target['term'] ) && ! $target['term'] ) {
			/* translators: %s: name of the new category or tag. */
			return sprintf( __( 'Create term “%s”', 'leitvia-studio' ), (string) ( $state['term']['name'] ?? '' ) );
		}
		if ( isset( $target['term'] ) || isset( $target['attribute'] ) || isset( $target['review'] ) ) {
			$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( (string) $entry['ability'] ) : null;
			return $ability ? (string) $ability->get_label() : (string) $entry['ability'];
		}
		$type  = static function ( string $name ): string {
			$object = get_post_type_object( $name );
			return $object ? (string) $object->labels->singular_name : $name;
		};
		$post  = (int) ( $target['post'] ?? 0 );
		$title = static fn( string $value ): string => '' !== $value ? $value : __( '(no title)', 'leitvia-studio' );
		if ( ! $post ) {
			/* translators: 1: kind of content such as Page, 2: its title. */
			return sprintf( __( 'Create %1$s “%2$s”', 'leitvia-studio' ), $type( (string) ( $state['post_type'] ?? 'post' ) ), $title( (string) ( $state['post_title'] ?? '' ) ) );
		}
		$existing = get_post( $post );
		if ( ! $existing ) {
			$was  = (string) ( $state['post_title'] ?? '' );
			$page = 'page' === ( $state['post_type'] ?? '' );
			if ( '' !== $was ) {
				return $page
					/* translators: 1: title the page had, 2: its ID. */
					? sprintf( __( 'Deleted page “%1$s” (ID %2$d)', 'leitvia-studio' ), $was, $post )
					/* translators: 1: title the content had, 2: its ID. */
					: sprintf( __( 'Deleted content “%1$s” (ID %2$d)', 'leitvia-studio' ), $was, $post );
			}
			return $page
				/* translators: %d: ID of the page. */
				? sprintf( __( 'Deleted page (ID %d)', 'leitvia-studio' ), $post )
				/* translators: %d: ID of the content. */
				: sprintf( __( 'Deleted content (ID %d)', 'leitvia-studio' ), $post );
		}
		$name = $title( $existing->post_title );
		if ( $changes ) {
			/* translators: 1: title of the page, 2: number of changed blocks. */
			return sprintf( _n( '%1$s: %2$d block changed', '%1$s: %2$d blocks changed', $changes, 'leitvia-studio' ), $name, $changes );
		}
		/* translators: 1: kind of content such as Navigation Menu, 2: its title. */
		return sprintf( __( 'Change %1$s “%2$s”', 'leitvia-studio' ), $type( $existing->post_type ), $name );
	}

	/**
	 * Number of blocks an open operation on an existing post changes against the live state (or against the earlier
	 * operation it follows); 0 when the diff fails (too large), null for an operation that creates a post or has no
	 * post.
	 *
	 * @param array<string, mixed>       $entry      Stored operation.
	 * @param list<array<string, mixed>> $operations Operations of the package before it.
	 */
	private static function changed_blocks( array $entry, array $operations ): ?int {
		$post = (int) ( $entry['target']['post'] ?? 0 );
		if ( ! $post || isset( $entry['applied'] ) || isset( $entry['rolled_back'] ) || ! get_post( $post ) ) {
			return null;
		}
		$earlier = array_column( $operations, 'state', 'id' )[ $entry['follows'] ?? 0 ] ?? null;
		$diff    = is_array( $earlier ) ? Diff::states( $earlier, (array) $entry['state'] ) : Diff::operation( $entry );
		if ( is_wp_error( $diff ) ) {
			return 0;
		}
		return count( array_filter( $diff, static fn( array $change ): bool => '' !== (string) ( $change['block'] ?? '' ) ) );
	}

	/**
	 * The list of packages with the recipe each belongs to: recipe is null, or run (the run ID of RECIPE_META, for older
	 * packages user and key), slug (registry name), title, step (place
	 * of the package among the packages of the same recipe run, oldest first, from 1) and steps (their number). A
	 * package belongs to a recipe run when the run made it (RECIPE_META, one group per run). Packages from before have
	 * no run: those whose key is the one a recipe run without a key of the caller uses (recipe-<name>) form one group
	 * per key and user.
	 *
	 * @param list<array<string, mixed>> $items Packages, see summary().
	 * @return list<array<string, mixed>>
	 */
	public static function recipes( array $items ): array {
		$recipes = leitvia_studio()->registry( 'recipes' )->all();
		$keys    = array();
		foreach ( array_keys( $recipes ) as $name ) {
			$keys[ substr( 'recipe-' . str_replace( '/', '-', (string) $name ), 0, 64 ) ] = (string) $name;
		}
		$runs = array();
		foreach ( $items as $index => $item ) {
			$run  = (string) get_post_meta( (int) $item['id'], self::RECIPE_META, true );
			$name = (string) strstr( $run . '#', '#', true );
			if ( ! isset( $recipes[ $name ] ) ) {
				$name = $keys[ (string) $item['key'] ] ?? '';
				$run  = $item['author'] . ':' . $item['key'];
			}
			if ( '' !== $name ) {
				$runs[ $name ][ $run ][] = $index;
			}
			$items[ $index ]['recipe'] = null;
		}
		foreach ( $runs as $name => $by_key ) {
			foreach ( $by_key as $run => $indexes ) {
				// The list is newest first; steps count from the oldest.
				foreach ( array_reverse( $indexes ) as $step => $index ) {
					$items[ $index ]['recipe'] = array(
						'run'   => (string) $run,
						'slug'  => (string) $name,
						'title' => (string) ( $recipes[ $name ]['label'] ?? $name ),
						'step'  => $step + 1,
						'steps' => count( $indexes ),
					);
				}
			}
		}
		return $items;
	}

	/**
	 * A package with its operations: summary() plus per operation id, ability, area, target, level, kinds, findings,
	 * status, applied (post and hash), conflict, modified_by (who saved the target post last) and, for open ones, the block diff against the
	 * current state (or diff_error) with fields, the same changes in plain words (Diff::fields()), and, for global
	 * styles, styles: changed colors and fonts (Diff::styles()) and token_set, the title of the token set being activated
	 * or ''. busy says what another request does with the package right now (see busy_with()). previews has the live address (before) and the preview with the open operations (after), see Preview::links().
	 *
	 * @param int $id Package ID.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function detail( int $id ) {
		if ( '' === self::state( $id ) ) {
			return self::unknown( $id );
		}
		$operations = array();
		$states     = array_column( self::operations( $id ), 'state', 'id' );
		foreach ( self::operations( $id ) as $entry ) {
			$item = array_intersect_key( $entry, array_flip( array( 'id', 'ability', 'area', 'target', 'level', 'kinds', 'findings', 'conflict', 'error' ) ) );
			// The post an applied operation wrote: the ID a new post got, and the hash it left.
			if ( isset( $entry['applied'] ) ) {
				$item['applied'] = array_intersect_key( (array) $entry['applied'], array_flip( array( 'post', 'hash', 'slug_changed' ) ) );
			}
			$item['status'] = self::status( $entry );
			// Who saved the target last, so a conflict can name the person who changed it.
			$post                = (int) ( $entry['applied']['post'] ?? $entry['target']['post'] ?? 0 );
			$editor              = $post ? (int) get_post_meta( $post, '_edit_last', true ) : 0;
			$item['modified_by'] = $editor ? \LeitviaStudio\Model\Author_Name::stored( $editor ) : '';
			// An operation that builds on an earlier one shows only its own change.
			$earlier = $states[ $entry['follows'] ?? 0 ] ?? null;
			if ( isset( $entry['applied'] ) ) {
				// An applied operation keeps showing what it changed (its snapshot against its state) and when, with
				// the links to the post it wrote and what a rollback does.
				$snapshot         = Store::get_snapshot( (int) ( $entry['applied']['snapshot'] ?? 0 ) );
				$earlier          = $snapshot ? (array) $snapshot['state'] : null;
				$item['applied'] += array_filter( array( 'at' => (string) ( $snapshot['created_at'] ?? '' ) ) + self::links( $entry ) );
				$item['undo']     = self::consequence( $entry );
			}
			if ( ! isset( $entry['rolled_back'] ) && ( ! isset( $entry['applied'] ) || is_array( $earlier ) ) ) {
				// A step shows the fields it changes, not fields that changed since (see merged()).
				$merged         = is_array( $earlier ) ? null : self::merged( $entry );
				$diff           = is_array( $earlier ) ? Diff::states( $earlier, (array) $entry['state'] ) : Diff::operation( $merged ? array( 'state' => $merged ) + $entry : $entry );
				$item['diff']   = is_wp_error( $diff ) ? array() : $diff;
				$item['fields'] = Diff::fields( $item['diff'] );
				if ( is_wp_error( $diff ) ) {
					$item['diff_error'] = $diff->get_error_code();
				}
				// Global styles: the colors and fonts that change, in words, and the token set being activated.
				if ( in_array( $entry['state']['post_type'] ?? $entry['target']['post_type'] ?? '', Pipeline::JSON_TYPES, true ) ) {
					$set            = (int) ( $entry['target']['token_set'] ?? 0 );
					$item['styles'] = Diff::styles( is_array( $earlier ) ? $earlier : Diff::before( $entry ), (array) $entry['state'], \WP_Theme_JSON_Resolver::get_theme_data()->get_settings() )
						+ array( 'token_set' => $set ? (string) get_post_field( 'post_title', $set ) : '' );
				}
			}
			$operations[] = $item;
		}
		return self::summary( $id ) + array(
			// Another request applies, rolls back or rejects it right now: state changes once it is done.
			'busy'     => self::busy_with( $id ),
			'previews' => Preview::links( $id ),
			// Whether Undo after a rollback can apply the package again, see reapplicable().
			'reapply'  => 'rolled_back' === self::state( $id ) && self::reapplicable( $id ),
			'items'    => $operations,
		);
	}

	/**
	 * State to write for a stored operation on a post: the current state with the fields and meta keys the operation
	 * changes, so fields that changed since stay as they are now, such as a date or order Polylang copied from a
	 * translation or a date a person set. Null when the operation builds on an earlier one, kept no base_fields (stored
	 * before they existed), changes nothing, or a field or meta key it changes changed since as well: that is a conflict.
	 * apply_locked() writes it, Preview::states() shows it.
	 *
	 * @param array<string, mixed> $entry Stored operation.
	 * @return array<string, mixed>|null
	 */
	public static function merged( array $entry ): ?array {
		$base = $entry['base_fields'] ?? null;
		$post = (int) ( $entry['target']['post'] ?? 0 );
		if ( ! is_array( $base ) || ! $post || isset( $entry['follows'] ) ) {
			return null;
		}
		$state = (array) $entry['state'];
		$own   = Hashes::changed( $base, $state );
		$now   = Pipeline::state( $post );
		if ( ! $own || array_intersect( $own, Hashes::changed( $base, $now ) ) ) {
			return null;
		}
		$meta = (array) ( $base['meta_input'] ?? array() );
		foreach ( $own as $key ) {
			if ( array_key_exists( $key, $meta ) ) {
				$now['meta_input'][ $key ] = $state['meta_input'][ $key ] ?? '';
			} else {
				$now[ $key ] = $state[ $key ] ?? null;
			}
		}
		return $now;
	}

	/**
	 * Fields and meta keys of the target post of a stored operation that changed since it was written, empty where the
	 * operation kept no base_fields.
	 *
	 * @param array<string, mixed> $entry Stored operation.
	 * @return list<string>
	 */
	private static function changed_since( array $entry ): array {
		$base = $entry['base_fields'] ?? null;
		$post = (int) ( $entry['target']['post'] ?? 0 );
		return is_array( $base ) && $post ? Hashes::changed( $base, Pipeline::state( $post ) ) : array();
	}

	/**
	 * Whether the operations of a package that are not applied can be applied again: none needs a waiting file that is
	 * gone. The file of add-media moves into the uploads folder on the first apply (promote_file(), swap_file()) and a
	 * rollback deletes the attachment with it, so such a package cannot come back.
	 *
	 * @param int $id Package ID.
	 */
	public static function reapplicable( int $id ): bool {
		foreach ( self::operations( $id ) as $entry ) {
			$file = (string) ( $entry['state']['file'] ?? '' );
			if ( ! isset( $entry['applied'] ) && '' !== $file && ! file_exists( $file ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Addresses of the post an applied operation wrote: url to view it (viewable types only) and edit; empty for an
	 * option, a term, an attribute, a review or a post that is gone.
	 *
	 * @param array<string, mixed> $entry Applied operation.
	 * @return array<string, string>
	 */
	private static function links( array $entry ): array {
		$target = (array) $entry['target'];
		$post   = array_intersect_key( $target, array_flip( array( 'option', 'term', 'attribute', 'review' ) ) ) ? null : get_post( (int) $entry['applied']['post'] );
		if ( ! $post ) {
			return array();
		}
		return array(
			'url'  => is_post_type_viewable( $post->post_type ) ? (string) get_permalink( $post ) : '',
			'edit' => (string) get_edit_post_link( $post, 'raw' ),
		);
	}

	/**
	 * What rolling back an applied operation does, in one sentence for the question before the rollback: a post it
	 * created is deleted again, a post or setting it changed goes back to its earlier state.
	 *
	 * @param array<string, mixed> $entry Applied operation.
	 */
	private static function consequence( array $entry ): string {
		$target = (array) $entry['target'];
		if ( isset( $target['option'] ) ) {
			/* translators: %s: name of the option. */
			return sprintf( __( 'The setting %s goes back to its earlier value.', 'leitvia-studio' ), (string) $target['option'] );
		}
		$post = isset( $target['term'] ) || isset( $target['attribute'] ) || isset( $target['review'] ) ? null : get_post( (int) $entry['applied']['post'] );
		if ( ! $post ) {
			/* translators: %s: the change in words, such as Update term. */
			return sprintf( __( '“%s” is undone.', 'leitvia-studio' ), self::describe( $entry, null ) );
		}
		$type  = get_post_type_object( $post->post_type );
		$kind  = $type ? (string) $type->labels->singular_name : $post->post_type;
		$title = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'leitvia-studio' );
		return empty( $target['post'] )
			/* translators: 1: kind of content such as Page, 2: its title. */
			? sprintf( __( '%1$s “%2$s” is deleted again.', 'leitvia-studio' ), $kind, $title )
			/* translators: 1: kind of content such as Page, 2: its title. */
			: sprintf( __( '%1$s “%2$s” goes back to its earlier state.', 'leitvia-studio' ), $kind, $title );
	}

	/**
	 * Applies the open operations of a package, all or the listed ones. Each runs through Pipeline::run() live and
	 * checks its base hash there; an operation whose own fields changed since it was written stays open with a conflict
	 * (see merged()), one the pipeline rejects otherwise stays open with the error, the others are written with snapshot
	 * and audit entry. The package becomes applied when nothing is open, partial when something was applied. A rolled
	 * back package can be applied again (Undo after a rollback in the Inbox); its operations check the base hash as
	 * before. Fires leitvia_studio_package_applied.
	 *
	 * @param int   $id     Package ID.
	 * @param int[] $only   Operation IDs, empty for every open operation.
	 * @param bool  $person Whether a person decides; an agent never applies a rolled back package or step again.
	 * @return array<string, mixed>|\WP_Error Package, state, applied operation IDs, conflicts and errors.
	 */
	public static function apply( int $id, array $only = array(), bool $person = true ) {
		if ( ! self::lock( $id, 'applying' ) ) {
			return self::busy( $id );
		}
		try {
			return self::apply_locked( $id, $only, $person );
		} finally {
			self::unlock( $id );
		}
	}

	/**
	 * Applies the package while it holds the lock, see apply().
	 *
	 * @param int   $id     Package ID.
	 * @param int[] $only   Operation IDs, empty for every open operation.
	 * @param bool  $person Whether a person decides.
	 * @return array<string, mixed>|\WP_Error Package, state, applied operation IDs, conflicts and errors.
	 */
	private static function apply_locked( int $id, array $only, bool $person ) {
		$state = self::state( $id );
		if ( ! in_array( $state, array( 'open', 'partial', 'rolled_back' ), true ) || ( 'rolled_back' === $state && ! self::reapplicable( $id ) ) ) {
			return '' === $state ? self::unknown( $id ) : self::closed( $id, $state );
		}
		$operations = self::operations( $id );
		// Applying a rolled back package or step again undoes a person's decision; a person makes it. Checked under the
		// lock, so nothing changes between reading and writing.
		$back = array_values(
			array_map(
				static fn( array $entry ): int => (int) $entry['id'],
				array_filter( $operations, static fn( array $entry ): bool => isset( $entry['rolled_back'] ) && ( ! $only || in_array( (int) $entry['id'], $only, true ) ) )
			)
		);
		if ( ! $person && ( 'rolled_back' === $state || $back ) ) {
			return Rejection::make(
				'leitvia_needs_human',
				__( 'This package was rolled back. Only a person can apply it again: in the inbox of the WordPress admin, or on the server with wp leitvia package apply and --user set to their own login.', 'leitvia-studio' ),
				403,
				'autonomy',
				array( 'package' => $id ),
				'',
				'never',
				array(
					'operations' => $back,
					'inbox'      => \LeitviaStudio\Admin\Admin::inbox_url( $id ),
				)
			);
		}
		$report = array(
			'package'   => $id,
			'state'     => $state,
			'applied'   => array(),
			'created'   => array(),
			'conflicts' => array(),
			'errors'    => array(),
		);
		foreach ( $operations as $index => $entry ) {
			if ( isset( $entry['applied'] ) || ( $only && ! in_array( (int) $entry['id'], $only, true ) ) ) {
				continue;
			}
			// Tried again after a rollback: open from now on, with a conflict or an error if it fails.
			unset( $operations[ $index ]['conflict'], $operations[ $index ]['error'], $operations[ $index ]['rolled_back'] );
			$new  = (array) $entry['state'];
			$base = (string) $entry['base_hash'];
			// A step on a post applies on the current post while the fields it changes stayed as they were.
			$merged = self::merged( $entry );
			if ( $merged ) {
				$new  = $merged;
				$base = Hashes::document( (int) $entry['target']['post'] );
			}
			if ( isset( $entry['follows'] ) ) {
				// It applies on the hash the earlier operation left; without that one applied it conflicts.
				$earlier = array_column( $operations, 'applied', 'id' )[ $entry['follows'] ] ?? array();
				$base    = (string) ( $earlier['hash'] ?? '' );
			}
			// A setting that points to a page of this package (target page) gets the ID the page got when it was applied.
			$slug = (string) ( $entry['target']['page'] ?? '' );
			$page = '' !== $slug ? self::created_page( $operations, $slug ) : 0;
			if ( $page ) {
				$new['value'] = (string) $page;
			}
			// Content whose featured image waits in this package (target media) gets the ID the image got; so does a
			// video whose poster waits in it.
			$file  = (string) ( $entry['target']['media'] ?? '' );
			$image = '' !== $file ? self::created_media( $operations, $file ) : 0;
			if ( $image ) {
				$new['meta_input']['_thumbnail_id'] = $image;
			}
			// An imported post whose parent was imported into this package (target parent_source) gets the ID the
			// parent got when it was applied.
			$source = (string) ( $entry['target']['parent_source'] ?? '' );
			$parent = '' !== $source ? self::created_import( $operations, $source ) : 0;
			if ( $parent ) {
				$new['post_parent'] = $parent;
			}
			// A term whose parent a create of this package makes (target parent_term) gets the ID that parent got.
			$above = (string) ( $entry['target']['parent_term'] ?? '' );
			$term  = '' !== $above ? get_term( (int) ( $entry['target']['term'] ?? 0 ) ) : null;
			$made  = '' !== $above ? self::created_term( $operations, (string) ( $entry['target']['taxonomy'] ?? ( $term instanceof \WP_Term ? $term->taxonomy : '' ) ), $above ) : 0;
			if ( $made ) {
				$new['term']['parent'] = $made;
			}
			$target = array_diff_key(
				(array) $entry['target'],
				array(
					'parent_source' => true,
					'parent_term'   => true,
				)
			);
			// A create whose slug a term got meanwhile under the same parent changes that term, as the same create does
			// before the package (Abilities\Maintain::describe_update_term()); fields it left empty stay as the term has them.
			$taken = isset( $entry['target']['term'] ) && ! $entry['target']['term'] ? get_term_by( 'slug', (string) ( $new['term']['slug'] ?? '' ), (string) ( $entry['target']['taxonomy'] ?? '' ) ) : false;
			if ( $taken instanceof \WP_Term && (int) ( $new['term']['parent'] ?? 0 ) === (int) $taken->parent ) {
				$target      = array( 'term' => $taken->term_id );
				$base        = Hashes::term( $taken->term_id );
				$new['term'] = array_filter( (array) $new['term'], static fn( $value ): bool => '' !== $value );
			}
			$result = match ( true ) {
				'' !== $above && ! $made    => Rejection::make( 'leitvia_parent_missing', __( 'The parent of this term is not applied yet. Apply the parent first.', 'leitvia-studio' ), 409, 'parent_missing', array( 'term' => (int) ( $entry['target']['term'] ?? 0 ) ), '', 'never', array( 'parent_term' => (string) $entry['target']['parent_term'] ) ),
				'' !== $slug && ! $page     => Rejection::make( 'leitvia_page_missing', __( 'The page this setting points to is not applied yet. Apply the page first.', 'leitvia-studio' ), 409, 'page_missing', array( 'option' => (string) ( $entry['target']['option'] ?? '' ) ), '', 'never', array( 'page' => $slug ) ),
				'' !== $file && ! $image    => Rejection::make( 'leitvia_media_missing', __( 'The image this content uses is not applied yet. Apply the image first.', 'leitvia-studio' ), 409, 'media_missing', array( 'post' => 0 ), '', 'never', array( 'file' => $file ) ),
				'' !== $source && ! $parent => Rejection::make( 'leitvia_parent_missing', __( 'The parent of this post is not applied yet. Apply the parent first.', 'leitvia-studio' ), 409, 'parent_missing', array( 'post' => (int) ( $entry['target']['post'] ?? 0 ) ), '', 'never', array( 'parent_source' => $source ) ),
				default                     => Pipeline::run( new Operation( (string) $entry['ability'], (string) $entry['area'], $target, $base, static fn(): array => $new, (array) $entry['kinds'] ), $id ),
			};
			if ( is_wp_error( $result ) ) {
				$data = (array) $result->get_error_data();
				if ( 'leitvia_stale_hash' === $result->get_error_code() ) {
					$operations[ $index ]['conflict'] = array(
						'op'           => (int) $entry['id'],
						'base_hash'    => $base,
						'current_hash' => (string) ( $data['current_hash'] ?? '' ),
						'fields'       => self::changed_since( $entry ),
					);
					$report['conflicts'][]            = $operations[ $index ]['conflict'];
					continue;
				}
				$operations[ $index ]['error'] = array(
					'op'       => (int) $entry['id'],
					'code'     => (string) $result->get_error_code(),
					'message'  => $result->get_error_message(),
					'findings' => (array) ( $data['findings'] ?? array() ),
				);
				$report['errors'][]            = $operations[ $index ]['error'];
				continue;
			}
			$operations[ $index ]['applied'] = array(
				'post'     => (int) ( $result['target']['post'] ?? $result['target']['term'] ?? $result['target']['attribute'] ?? $result['target']['review'] ?? 0 ),
				'hash'     => (string) $result['hash'],
				'snapshot' => (int) $result['snapshot'],
			) + array_intersect_key( $result, array( 'slug_changed' => true ) );
			$report['applied'][]             = (int) $entry['id'];
			// A new post (create-content, import-post) has its ID only now: the caller needs it for the next step.
			if ( empty( $entry['target']['post'] ) && $operations[ $index ]['applied']['post'] && isset( $result['target']['post'] ) ) {
				$report['created'][] = array(
					'operation' => (int) $entry['id'],
					'post'      => $operations[ $index ]['applied']['post'],
					'type'      => (string) get_post_type( $operations[ $index ]['applied']['post'] ),
					'title'     => html_entity_decode( get_the_title( $operations[ $index ]['applied']['post'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				);
			}
		}
		$open            = count( array_filter( $operations, static fn( array $entry ): bool => ! isset( $entry['applied'] ) ) );
		$report['state'] = match ( true ) {
			0 === $open                    => 'applied',
			$open < count( $operations )   => 'partial',
			// A rolled back package whose steps all failed to apply again waits for a decision like a new one.
			'rolled_back' === $state && ! array_filter( array_column( $operations, 'rolled_back' ) ) => 'open',
			default                        => $report['state'],
		};
		self::save( $id, $operations );
		self::set_state( $id, $report['state'] );
		if ( $report['applied'] ) {
			/**
			 * Fires after a change package was applied, fully or in part.
			 *
			 * @param int $id Package ID.
			 */
			do_action( 'leitvia_studio_package_applied', $id );
		}
		return $report;
	}

	/**
	 * ID of the page an applied operation of the package created with this slug, 0 for none.
	 *
	 * @param list<array<string, mixed>> $operations Operations of the package.
	 * @param string                     $slug       Page slug as the operation asked for it.
	 */
	private static function created_page( array $operations, string $slug ): int {
		foreach ( $operations as $entry ) {
			if ( empty( $entry['target']['post'] ) && 'page' === ( $entry['state']['post_type'] ?? '' ) && ( $entry['state']['post_name'] ?? '' ) === $slug ) {
				return (int) ( $entry['applied']['post'] ?? 0 );
			}
		}
		return 0;
	}

	/**
	 * ID of the post an applied import operation of the package created from this source address, 0 for none.
	 *
	 * @param list<array<string, mixed>> $operations Operations of the package.
	 * @param string                     $source     Source address of the import.
	 */
	private static function created_import( array $operations, string $source ): int {
		foreach ( $operations as $entry ) {
			if ( empty( $entry['target']['post'] ) && ( $entry['state']['meta_input'][ Abilities\Import::SOURCE_META ] ?? '' ) === $source ) {
				return (int) ( $entry['applied']['post'] ?? 0 );
			}
		}
		return 0;
	}

	/**
	 * ID of the image an applied add-media operation of the package created from a file of this name, 0 for none.
	 *
	 * @param list<array<string, mixed>> $operations Operations of the package.
	 * @param string                     $file       File name as the operation stashed it.
	 */
	private static function created_media( array $operations, string $file ): int {
		foreach ( $operations as $entry ) {
			if ( 'leitvia/add-media' === ( $entry['ability'] ?? '' ) && wp_basename( (string) ( $entry['state']['file'] ?? '' ) ) === $file ) {
				return (int) ( $entry['applied']['post'] ?? 0 );
			}
		}
		return 0;
	}

	/**
	 * Rejects an open or partly applied package: writes nothing, deletes the waiting files of its open operations.
	 *
	 * @param int $id Package ID.
	 * @return array<string, mixed>|\WP_Error Package and state.
	 */
	public static function reject( int $id ) {
		if ( ! self::lock( $id, 'rejecting' ) ) {
			return self::busy( $id );
		}
		try {
			return self::reject_locked( $id );
		} finally {
			self::unlock( $id );
		}
	}

	/**
	 * Rejects the package while it holds the lock, see reject().
	 *
	 * @param int $id Package ID.
	 * @return array<string, mixed>|\WP_Error Package and state.
	 */
	private static function reject_locked( int $id ) {
		$state = self::state( $id );
		if ( ! in_array( $state, array( 'open', 'partial' ), true ) ) {
			return '' === $state ? self::unknown( $id ) : self::closed( $id, $state );
		}
		foreach ( self::operations( $id ) as $entry ) {
			if ( ! isset( $entry['applied'] ) ) {
				self::discard_file( (array) $entry['state'] );
			}
		}
		self::set_state( $id, 'rejected' );
		return array(
			'package' => $id,
			'state'   => 'rejected',
		);
	}

	/**
	 * Rolls back the applied operations of a package, newest first. Only when every target still has the hash the
	 * package left; otherwise leitvia_rollback_conflict with both hashes and the diff from the applied to the current
	 * state per conflict, and nothing is written. Fires leitvia_studio_package_rolled_back.
	 *
	 * @param int $id Package ID.
	 * @return array<string, mixed>|\WP_Error Package, state and the rolled back operation IDs.
	 */
	public static function rollback( int $id ) {
		if ( ! self::lock( $id, 'rolling_back' ) ) {
			return self::busy( $id );
		}
		try {
			return self::rollback_locked( $id );
		} finally {
			self::unlock( $id );
		}
	}

	/**
	 * Rolls back the package while it holds the lock, see rollback().
	 *
	 * @param int $id Package ID.
	 * @return array<string, mixed>|\WP_Error Package, state and the rolled back operation IDs.
	 */
	private static function rollback_locked( int $id ) {
		$state = self::state( $id );
		if ( ! in_array( $state, array( 'applied', 'partial' ), true ) ) {
			return '' === $state ? self::unknown( $id ) : self::closed( $id, $state );
		}
		$operations = self::operations( $id );
		$applied    = array_filter( $operations, static fn( array $entry ): bool => isset( $entry['applied'] ) );
		$undo       = array();
		$conflicts  = array();
		// A target a later operation wrote again is checked through that one; the pipeline checks it again on the way back.
		$followed = array_column( $applied, 'follows' );
		// Posts the package wrote and terms it created: their rollback takes them along, so they keep no new term in use.
		$ids   = static fn( callable $keep ): array => array_values( array_map( static fn( array $entry ): int => (int) $entry['applied']['post'], array_filter( $applied, $keep ) ) );
		$posts = $ids( static fn( array $entry ): bool => ! array_intersect_key( (array) $entry['target'], array_flip( array( 'term', 'option', 'attribute', 'review' ) ) ) );
		$terms = $ids( static fn( array $entry ): bool => isset( $entry['target']['term'] ) );
		foreach ( $applied as $index => $entry ) {
			$undo[ $index ] = self::undo( $entry );
			// A term the package created that other posts use since stays: deleting it would take it from them.
			$users = $undo[ $index ] && ! empty( $undo[ $index ]->target['delete'] ) && $undo[ $index ]->term() ? self::term_users( $undo[ $index ]->term(), $posts, $terms ) : array();
			if ( $users ) {
				$conflicts[] = array(
					'op'           => (int) $entry['id'],
					'applied_hash' => (string) $entry['applied']['hash'],
					'current_hash' => Pipeline::hash( $undo[ $index ] ),
					'in_use'       => $users,
					'diff'         => array(),
				);
				continue;
			}
			if ( $undo[ $index ] && in_array( $entry['id'], $followed, true ) ) {
				continue;
			}
			$current = $undo[ $index ] ? Pipeline::hash( $undo[ $index ] ) : '';
			// The template the rollback writes back; a legacy hash cannot vouch for a template change, see Hashes::matches().
			$restores = $undo[ $index ] ? ( $undo[ $index ]->change )( array() ) : null;
			$restores = is_array( $restores ) && isset( $restores['meta_input']['_wp_page_template'] ) ? $restores['meta_input']['_wp_page_template'] : null;
			if ( ! $undo[ $index ] || ! Pipeline::matches( $undo[ $index ], (string) $entry['applied']['hash'], null === $restores ? null : (string) $restores ) ) {
				$diff        = $undo[ $index ] ? Diff::states( (array) $entry['state'], Diff::current( $undo[ $index ] ) ) : array();
				$conflicts[] = array(
					'op'           => (int) $entry['id'],
					'applied_hash' => (string) $entry['applied']['hash'],
					'current_hash' => $current,
					'diff'         => is_wp_error( $diff ) ? array() : $diff,
				);
			}
		}
		if ( $conflicts ) {
			return Rejection::make(
				'leitvia_rollback_conflict',
				__( 'Someone changed the content after the package was applied. Nothing was rolled back; compare the changes and decide by hand.', 'leitvia-studio' ),
				409,
				'rollback_conflict',
				array( 'package' => $id ),
				'leitvia/get-package',
				'never',
				array( 'conflicts' => $conflicts )
			);
		}
		$report = array(
			'package'     => $id,
			'state'       => 'rolled_back',
			'rolled_back' => array(),
		);
		foreach ( array_reverse( array_filter( $undo ), true ) as $index => $op ) {
			$result = Pipeline::run( $op, $id, true );
			if ( is_wp_error( $result ) ) {
				self::save( $id, $operations );
				return $result;
			}
			$operations[ $index ]['rolled_back'] = array( 'snapshot' => (int) $result['snapshot'] );
			unset( $operations[ $index ]['applied'] );
			if ( isset( $operations[ $index ]['target']['token_set'] ) ) {
				// The global styles are back; the marker of the active set must not claim otherwise.
				Compiler::forget( (int) $operations[ $index ]['target']['token_set'] );
			}
			$report['rolled_back'][] = (int) $operations[ $index ]['id'];
		}
		self::save( $id, $operations );
		self::set_state( $id, 'rolled_back' );
		/**
		 * Fires after an applied change package was rolled back.
		 *
		 * @param int $id Package ID.
		 */
		do_action( 'leitvia_studio_package_rolled_back', $id );
		return $report;
	}

	/**
	 * Status of a stored operation: open, conflict, applied or rolled_back.
	 *
	 * @param array<string, mixed> $entry Stored operation.
	 */
	public static function status( array $entry ): string {
		return match ( true ) {
			isset( $entry['applied'] )     => 'applied',
			isset( $entry['rolled_back'] ) => 'rolled_back',
			isset( $entry['conflict'] )    => 'conflict',
			default                        => 'open',
		};
	}

	/**
	 * MIME type and file name of image bytes after core's check of content and extension, null when it is no image of
	 * an allowed type.
	 *
	 * @param string $bytes File content.
	 * @param string $name  File name.
	 * @return array{type: string, name: non-empty-string}|null
	 */
	public static function image_type( string $bytes, string $name ): ?array {
		$type = self::allowed_type( $bytes, $name );
		// HEIC shows in hardly any browser, and an upload cut off has no size or no end.
		$size = $type && str_starts_with( $type['type'], 'image/' ) && ! preg_match( '#^image/hei[cf]#', $type['type'] ) ? @getimagesizefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken file is the answer null.
		return $size && $size[0] && $size[1] && ( 'image/png' !== $type['type'] || str_contains( substr( $bytes, -64 ), 'IEND' ) ) ? $type : null;
	}

	/**
	 * Type and name of a captions file: WebVTT by core's check of name and content, valid UTF-8 and with the signature
	 * of the format, so nothing else passes under the extension; null otherwise. A browser reads it as text only.
	 *
	 * @param string $bytes File content.
	 * @param string $name  File name.
	 * @return array{type: string, name: non-empty-string}|null
	 */
	public static function track_type( string $bytes, string $name ): ?array {
		$type = self::with_webvtt( fn() => self::allowed_type( $bytes, $name ) );
		$safe = ! str_contains( $bytes, "\0" ) && wp_check_invalid_utf8( $bytes ) === $bytes && preg_match( '/^(?:\xEF\xBB\xBF)?WEBVTT(?:[ \t\r\n]|$)/D', $bytes );
		return $type && 'text/vtt' === $type['type'] && $safe ? $type : null;
	}

	/**
	 * Type and name of a video file: MP4 with H.264 (a sample entry avc1 or avc3) or WebM, by core's check of name and
	 * content, under the extension .mp4 or .webm and with the signature of the format; null otherwise. Browsers play
	 * both without a plugin.
	 * ponytail: looks for the codec tag anywhere in the file, no box parser; a file that names avc1 in its metadata
	 * only passes, and the browser then shows its own error.
	 *
	 * @param string $bytes File content.
	 * @param string $name  File name.
	 * @return array{type: string, name: non-empty-string}|null
	 */
	public static function video_type( string $bytes, string $name ): ?array {
		$type = self::allowed_type( $bytes, $name );
		$safe = match ( $type['type'] ?? '' ) {
			'video/mp4'  => 'ftyp' === substr( $bytes, 4, 4 ) && ( str_contains( $bytes, 'avc1' ) || str_contains( $bytes, 'avc3' ) ),
			'video/webm' => str_starts_with( $bytes, "\x1A\x45\xDF\xA3" ) && str_contains( substr( $bytes, 0, 64 ), 'webm' ),
			default      => false,
		};
		return $safe && in_array( strtolower( pathinfo( $type['name'], PATHINFO_EXTENSION ) ), array( 'mp4', 'webm' ), true ) ? $type : null;
	}

	/**
	 * Type and name of an audio file: MP3, M4A (AAC in MP4) or WAV, by core's check of name and content (the real type
	 * has to be audio), under the extension .mp3, .m4a or .wav and with the signature of the format; null otherwise.
	 * Browsers play all three in core/audio without a plugin.
	 *
	 * @param string $bytes File content.
	 * @param string $name  File name.
	 * @return array{type: string, name: non-empty-string}|null
	 */
	public static function audio_type( string $bytes, string $name ): ?array {
		$type = self::allowed_type( $bytes, $name );
		$safe = $type && str_starts_with( $type['type'], 'audio/' ) && match ( strtolower( pathinfo( $type['name'], PATHINFO_EXTENSION ) ) ) {
			'mp3'   => str_starts_with( $bytes, 'ID3' ) || ( strlen( $bytes ) > 1 && 0xFF === ord( $bytes[0] ) && 0xE0 === ( ord( $bytes[1] ) & 0xE0 ) ),
			'm4a'   => 'ftyp' === substr( $bytes, 4, 4 ),
			'wav'   => str_starts_with( $bytes, 'RIFF' ) && 'WAVE' === substr( $bytes, 8, 4 ),
			default => false,
		};
		return $safe ? $type : null;
	}

	/**
	 * Type and name of a document: a PDF by core's check of name and content, under the extension .pdf and with the
	 * signature of the format at the start of the file; null otherwise. No other document type is taken: office files
	 * carry macros and archives carry anything.
	 *
	 * @param string $bytes File content.
	 * @param string $name  File name.
	 * @return array{type: string, name: non-empty-string}|null
	 */
	public static function document_type( string $bytes, string $name ): ?array {
		$type = self::allowed_type( $bytes, $name );
		$safe = $type && 'application/pdf' === $type['type'] && str_starts_with( $bytes, '%PDF-' );
		return $safe && 'pdf' === strtolower( pathinfo( $type['name'], PATHINFO_EXTENSION ) ) ? $type : null;
	}

	/**
	 * Runs a check or upload of a captions file with .vtt allowed for a user who may upload files. Core allows it on a
	 * single site, but a network allows only its list of file types. Only for this call: nothing else on the site can
	 * upload such a file through it.
	 *
	 * @param callable $call Gets nothing.
	 * @return mixed What the call returns.
	 */
	private static function with_webvtt( callable $call ) {
		$allow = static fn( array $types ): array => current_user_can( 'upload_files' ) ? $types + array( 'vtt' => 'text/vtt' ) : $types;
		add_filter( 'upload_mimes', $allow, 99 );
		try {
			return $call();
		} finally {
			remove_filter( 'upload_mimes', $allow, 99 );
		}
	}

	/**
	 * Type and name core's check gives a file, null when the site does not allow it.
	 *
	 * @param string $bytes File content.
	 * @param string $name  File name.
	 * @return array{type: string, name: non-empty-string}|null
	 */
	private static function allowed_type( string $bytes, string $name ): ?array {
		$files = self::filesystem();
		$temp  = $files ? wp_tempnam( $name ) : '';
		if ( ! $files || ! $files->put_contents( $temp, $bytes ) ) {
			wp_delete_file( $temp );
			return null;
		}
		$check = wp_check_filetype_and_ext( $temp, $name );
		wp_delete_file( $temp );
		$type = (string) $check['type'];
		$name = $check['proper_filename'] ? (string) $check['proper_filename'] : $name;
		if ( '' === $name || '' === $type || ! in_array( $type, get_allowed_mime_types(), true ) ) {
			return null;
		}
		return array(
			'type' => $type,
			'name' => $name,
		);
	}

	/**
	 * Writes an image, video, audio file, captions file or PDF of an operation to the private area: a folder with a random name below uploads/leitvia-studio/private,
	 * which denies web access where the server reads .htaccess. The pipeline moves it into the uploads folder when it
	 * writes the attachment; rejecting the package deletes it.
	 *
	 * @param string $name  File name.
	 * @param string $bytes Content.
	 * @return string Path, '' on failure.
	 */
	public static function stash_file( string $name, string $bytes ): string {
		// Only images, videos, audio files, captions and PDFs of a type the site allows, under the name core's check gives them;
		// never a script or other file.
		$type = self::image_type( $bytes, $name ) ?? self::video_type( $bytes, $name ) ?? self::audio_type( $bytes, $name ) ?? self::track_type( $bytes, $name ) ?? self::document_type( $bytes, $name );
		if ( ! $type ) {
			return '';
		}
		$name = $type['name'];
		$root = self::private_root();
		$dir  = '' !== $root ? $root . '/' . wp_generate_password( 32, false ) : '';
		if ( '' === $dir || ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$path  = $dir . '/' . sanitize_file_name( $name );
		$files = self::filesystem();
		return $files && $files->put_contents( $path, $bytes ) ? $path : '';
	}

	/**
	 * Copies the private file of a state into the uploads folder: the state with the new path in file and in the
	 * attachment metadata, or null when the file is not in the private area or cannot be copied.
	 *
	 * @param array<string, mixed> $state State of a new attachment.
	 * @return array<string, mixed>|null
	 */
	public static function promote_file( array $state ): ?array {
		$file  = self::private_file( (string) ( $state['file'] ?? '' ) );
		$name  = wp_basename( $file );
		$files = self::filesystem();
		$bytes = '' !== $name && $files ? $files->get_contents( $file ) : false;
		if ( false === $bytes ) {
			return null;
		}
		$upload = 'text/vtt' === ( $state['post_mime_type'] ?? '' ) ? self::with_webvtt( static fn() => wp_upload_bits( $name, null, $bytes ) ) : wp_upload_bits( $name, null, $bytes );
		if ( ! empty( $upload['error'] ) ) {
			return null;
		}
		$state['file'] = $upload['file'];
		if ( is_array( $state['meta_input']['_wp_attachment_metadata'] ?? null ) ) {
			$state['meta_input']['_wp_attachment_metadata']['file'] = _wp_relative_upload_path( $upload['file'] );
		}
		return $state;
	}

	/**
	 * Puts the private file of add-media with replace in the place of the file of an attachment: the same path and so
	 * the same address. The bytes are checked once more against the name and the type of the attachment. The old file
	 * and its sizes are deleted for good, the metadata and sizes made anew; nothing brings the old file back.
	 * ponytail: an image is not scaled down to core's limit here, as that would rename it; one core rotates by its
	 * EXIF orientation still gets a new name from core. Strip the orientation before, or handle it here if it matters.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $path Path of the new file in the private area.
	 * @return bool Whether the file was replaced; false before the old file is touched, unless the move itself fails.
	 */
	public static function swap_file( int $id, string $path ): bool {
		$file   = self::private_file( $path );
		$target = (string) get_attached_file( $id );
		$files  = self::filesystem();
		$bytes  = '' !== $file && '' !== $target && $files ? $files->get_contents( $file ) : false;
		$name   = wp_basename( $target );
		$type   = false === $bytes ? null : ( self::image_type( $bytes, $name ) ?? self::video_type( $bytes, $name ) ?? self::audio_type( $bytes, $name ) ?? self::track_type( $bytes, $name ) ?? self::document_type( $bytes, $name ) );
		if ( ! $files || false === $bytes || ! $type || $type['name'] !== $name || get_post_mime_type( $id ) !== $type['type'] || ! $files->put_contents( $target . '.new', $bytes ) ) {
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$meta = wp_get_attachment_metadata( $id, true );
		// As wp_delete_attachment(): '' without backup sizes, which core skips; (array) would make it array( '' ).
		wp_delete_attachment_files( $id, is_array( $meta ) ? $meta : array(), get_post_meta( $id, '_wp_attachment_backup_sizes', true ), $target );
		if ( ! $files->move( $target . '.new', $target, true ) ) {
			return false;
		}
		clearstatcache();
		add_filter( 'big_image_size_threshold', '__return_false', 99 );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $target ) );
		remove_filter( 'big_image_size_threshold', '__return_false', 99 );
		return true;
	}

	/**
	 * Deletes the private file of a state and its folder; files outside the private area stay.
	 *
	 * @param array<string, mixed> $state State.
	 */
	public static function discard_file( array $state ): void {
		$file  = self::private_file( (string) ( $state['file'] ?? '' ) );
		$files = '' !== $file ? self::filesystem() : null;
		if ( $files ) {
			$files->delete( $file );
			// Not recursive: only the empty folder of this one file goes.
			$files->rmdir( dirname( $file ) );
		}
	}

	/**
	 * The file system for the private area and its temporary files: the one WP_Filesystem() sets up when it works
	 * directly, else a direct one when PHP may write the uploads folder, as core writes uploads with PHP whatever
	 * FS_METHOD says (wp_upload_bits()). Null when neither works; callers then fail as one step (no image waits, the
	 * old folder stays) instead of stopping the request.
	 */
	public static function filesystem(): ?\WP_Filesystem_Base {
		global $wp_filesystem;
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( ! $wp_filesystem instanceof \WP_Filesystem_Base ) {
			WP_Filesystem();
		}
		if ( $wp_filesystem instanceof \WP_Filesystem_Base && 'direct' === $wp_filesystem->method ) {
			return $wp_filesystem;
		}
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || ! wp_is_writable( $uploads['basedir'] ) ) {
			return null;
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		// WP_Filesystem() defines FS_CHMOD_* only after it connects and a plugin must not define core constants: the direct
		// class reads them in chmod() (put_contents, copy and move go through it) and in mkdir() when no mode is given,
		// so these two pass the modes core would set instead.
		return new class( null ) extends \WP_Filesystem_Direct {
			/**
			 * Mode core gives a new folder or file: FS_CHMOD_DIR or FS_CHMOD_FILE when defined, else the same rule.
			 *
			 * @param bool $dir Folder rather than file.
			 */
			public static function mode( bool $dir ): int {
				if ( $dir ) {
					return defined( 'FS_CHMOD_DIR' ) ? (int) FS_CHMOD_DIR : ( fileperms( ABSPATH ) & 0777 | 0755 );
				}
				return defined( 'FS_CHMOD_FILE' ) ? (int) FS_CHMOD_FILE : ( fileperms( ABSPATH . 'index.php' ) & 0777 | 0644 );
			}

			/**
			 * Changes the mode, with the one of core when none is given.
			 *
			 * @param string    $file      Path.
			 * @param int|false $mode      Mode, false for the one of core.
			 * @param bool      $recursive Into folders.
			 */
			public function chmod( $file, $mode = false, $recursive = false ) {
				if ( ! $mode && ( $this->is_file( $file ) || $this->is_dir( $file ) ) ) {
					$mode = self::mode( $this->is_dir( $file ) );
				}
				return parent::chmod( $file, $mode, $recursive );
			}

			/**
			 * Creates the folder with the mode core uses for folders when none is given.
			 *
			 * @param string           $path  Path.
			 * @param int|false        $chmod Mode, false for the one of core.
			 * @param string|int|false $chown Owner.
			 * @param string|int|false $chgrp Group.
			 */
			public function mkdir( $path, $chmod = false, $chown = false, $chgrp = false ) {
				return parent::mkdir( $path, $chmod ? $chmod : self::mode( true ), $chown, $chgrp );
			}
		};
	}

	/**
	 * The private area, created with its .htaccess on first use; '' when uploads are not writable. A folder that lost
	 * its .htaccess or index.php (an emptied uploads folder, a clean-up between tests) gets them written again, so no
	 * image ever waits where the server might serve it.
	 */
	private static function private_root(): string {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return '';
		}
		$root    = $uploads['basedir'] . '/' . self::PRIVATE_DIR;
		$created = ! is_dir( $root );
		if ( $created && ! wp_mkdir_p( $root ) ) {
			return '';
		}
		if ( file_exists( $root . '/.htaccess' ) && file_exists( $root . '/index.php' ) ) {
			return $root;
		}
		// Apache honours the file; elsewhere the random folder names keep the files unguessable. Without both files
		// the area stays unused.
		$files = self::filesystem();
		if ( ! $files || ! $files->put_contents( $root . '/.htaccess', "Require all denied\n" ) || ! $files->put_contents( $root . '/index.php', "<?php\n// Silence is golden.\n" ) ) {
			if ( $files && $created ) {
				$files->delete( $root, true );
			}
			return '';
		}
		return $root;
	}

	/**
	 * Moves the folders of waiting files from uploads/leitvia-private (before 1.3.10) to PRIVATE_DIR and removes the
	 * old folder. Runs once per site with the installation after an update (Gateway::install()); the packages keep the
	 * old paths, private_file() maps them to the new folder.
	 */
	public static function migrate_private_dir(): void {
		$uploads = wp_upload_dir( null, false );
		$legacy  = $uploads['basedir'] . '/' . self::LEGACY_PRIVATE_DIR;
		if ( ! empty( $uploads['error'] ) || ! is_dir( $legacy ) ) {
			return;
		}
		$root  = self::private_root();
		$files = self::filesystem();
		if ( '' === $root || ! $files ) {
			return;
		}
		foreach ( (array) glob( $legacy . '/*', GLOB_ONLYDIR ) as $dir ) {
			$target = $root . '/' . wp_basename( (string) $dir );
			if ( ! file_exists( $target ) ) {
				$files->move( (string) $dir, $target );
			}
		}
		// A folder that could not be moved stays, and with it the old folder and its .htaccess.
		if ( glob( $legacy . '/*', GLOB_ONLYDIR ) ) {
			return;
		}
		$files->delete( $legacy, true );
	}

	/**
	 * The real path of a file inside the private area, '' for any other path. A stored or imported package can name
	 * any path; only these files are ever moved or deleted. A path in the folder before 1.3.10 counts as the same
	 * path in the current one, where migrate_private_dir() put the file.
	 *
	 * @param string $path Path.
	 */
	private static function private_file( string $path ): string {
		$legacy = wp_upload_dir( null, false )['basedir'] . '/' . self::LEGACY_PRIVATE_DIR . '/';
		if ( str_starts_with( $path, $legacy ) ) {
			$path = wp_upload_dir( null, false )['basedir'] . '/' . self::PRIVATE_DIR . '/' . substr( $path, strlen( $legacy ) );
		}
		$root = '' !== $path ? realpath( self::private_root() ) : false;
		$file = $root ? realpath( $path ) : false;
		return $root && $file && str_starts_with( $file, trailingslashit( $root ) ) && is_file( $file ) ? $file : '';
	}

	/**
	 * IDs of the posts and subterms that use a term, without those of the package.
	 *
	 * @param int   $term_id Term ID.
	 * @param int[] $posts   Posts the package wrote.
	 * @param int[] $terms   Terms the package created.
	 * @return list<int>
	 */
	private static function term_users( int $term_id, array $posts, array $terms ): array {
		$term = get_term( $term_id );
		if ( ! $term instanceof \WP_Term || '' === $term->taxonomy ) {
			return array();
		}
		$objects  = get_objects_in_term( $term_id, $term->taxonomy );
		$children = get_term_children( $term_id, $term->taxonomy );
		$objects  = is_array( $objects ) ? array_diff( array_map( 'intval', $objects ), $posts ) : array();
		$children = is_array( $children ) ? array_diff( array_map( 'intval', $children ), $terms ) : array();
		return array_values( array_merge( $objects, $children ) );
	}

	/**
	 * The operation that writes the snapshot of an applied operation back, null when the snapshot is gone. Its base
	 * hash is the hash the package left, so the pipeline refuses it after a later change.
	 *
	 * @param array<string, mixed> $entry Applied operation.
	 */
	private static function undo( array $entry ): ?Operation {
		$snapshot = Store::get_snapshot( (int) $entry['applied']['snapshot'] );
		// The snapshot must belong to the object the operation wrote; a package never restores another object's state.
		if ( ! $snapshot || (int) $snapshot['object_id'] !== (int) $entry['applied']['post'] ) {
			return null;
		}
		$before = (array) $snapshot['state'];
		// applied.post holds the ID of a post, a term, an attribute or a review.
		$target = match ( true ) {
			isset( $entry['target']['option'] ) => array( 'option' => (string) $entry['target']['option'] ),
			isset( $entry['target']['term'] )      => array( 'term' => (int) $entry['applied']['post'] ),
			isset( $entry['target']['attribute'] ) => array( 'attribute' => (int) $entry['applied']['post'] ),
			isset( $entry['target']['review'] )    => array( 'review' => (int) $entry['applied']['post'] ),
			default                             => array( 'post' => (int) $entry['applied']['post'] ),
		};
		if ( ! $before && ( isset( $target['post'] ) || isset( $target['term'] ) ) ) {
			$target['delete'] = true;
		}
		// A post trash-content put in the trash comes back out of it, see Pipeline::before().
		if ( isset( $target['post'], $entry['target']['remove'] ) ) {
			$target['remove'] = (string) $entry['target']['remove'];
		}
		return new Operation( 'leitvia/rollback', (string) $entry['area'], $target, (string) $entry['applied']['hash'], static fn(): array => $before, (array) $entry['kinds'] );
	}

	/**
	 * Stores the operations of a package.
	 *
	 * @param int                              $id         Package ID.
	 * @param array<int, array<string, mixed>> $operations Operations.
	 * @return int|\WP_Error Package ID.
	 */
	private static function save( int $id, array $operations ) {
		$saved = wp_update_post(
			wp_slash(
				array(
					'ID'           => $id,
					'post_content' => self::json( array_values( $operations ) ),
				)
			),
			true
		);
		return is_wp_error( $saved ) ? $saved : $id;
	}

	/**
	 * Operations as JSON. Hex escapes keep markup in the JSON away from KSES, which runs on save for agents.
	 *
	 * @param list<array<string, mixed>> $operations Operations.
	 */
	private static function json( array $operations ): string {
		return (string) wp_json_encode( $operations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Rejection leitvia_unknown_package.
	 *
	 * @param int $id Package ID.
	 */
	public static function unknown( int $id ): \WP_Error {
		return Rejection::make( 'leitvia_unknown_package', __( 'There is no change package with this ID. List the packages and use one of them.', 'leitvia-studio' ), 404, 'package', array( 'package' => $id ), 'leitvia/list-packages', 'never' );
	}

	/**
	 * Takes the lock of a package for apply, rollback or reject; a lock older than lock_ttl() seconds counts as left
	 * behind and is taken over. INSERT IGNORE on the unique option_name is atomic, unlike add_option(), which reads
	 * first. The value is "time:token:action", so unlock() deletes only the lock this request holds and busy_with()
	 * names what it does.
	 *
	 * @param int    $id     Package ID.
	 * @param string $action applying, rolling_back or rejecting.
	 * @return bool Whether this request holds the lock now.
	 */
	private static function lock( int $id, string $action ): bool {
		global $wpdb;
		$name = self::LOCK_PREFIX . $id;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The lock must bypass the options API and its cache to be atomic.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) < %d", $name, time() - self::lock_ttl() ) );
		$value = time() . ':' . wp_generate_password( 8, false ) . ':' . $action;
		$taken = (bool) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, $value ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( $name, 'options' );
		if ( $taken ) {
			self::$locks[ $id ] = $value;
		}
		return $taken;
	}

	/**
	 * What another request does with a package right now: applying, rolling_back or rejecting while it holds the lock,
	 * busy for a lock without its action, '' without a lock or with one left behind. Read from the database, as lock()
	 * writes past the options cache.
	 *
	 * @param int $id Package ID.
	 */
	public static function busy_with( int $id ): string {
		global $wpdb;
		$value = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_PREFIX . $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- See lock().
		$parts = explode( ':', $value, 3 );
		if ( '' === $value || (int) $parts[0] < time() - self::lock_ttl() ) {
			return '';
		}
		return $parts[2] ?? 'busy';
	}

	/**
	 * Age after which a lock counts as left behind: longer than PHP lets a request run (max_execution_time plus a
	 * minute), at least LOCK_TTL; without a limit (0, as in CLI and cron runners) one hour.
	 */
	private static function lock_ttl(): int {
		$max = (int) ini_get( 'max_execution_time' );
		return $max > 0 ? min( HOUR_IN_SECONDS, max( self::LOCK_TTL, $max + MINUTE_IN_SECONDS ) ) : HOUR_IN_SECONDS;
	}

	/**
	 * Releases the lock of a package.
	 *
	 * @param int $id Package ID.
	 */
	private static function unlock( int $id ): void {
		global $wpdb;
		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Counterpart of lock().
			$wpdb->options,
			array(
				'option_name'  => self::LOCK_PREFIX . $id,
				'option_value' => self::$locks[ $id ] ?? '',
			)
		);
		unset( self::$locks[ $id ] );
		wp_cache_delete( self::LOCK_PREFIX . $id, 'options' );
	}

	/**
	 * Rejection leitvia_package_busy.
	 *
	 * @param int $id Package ID.
	 */
	private static function busy( int $id ): \WP_Error {
		return Rejection::make( 'leitvia_package_busy', __( 'The change package is being applied, rolled back or rejected right now. Wait a moment and try again.', 'leitvia-studio' ), 409, 'package_busy', array( 'package' => $id ), 'leitvia/get-package', 'once' );
	}

	/**
	 * Rejection leitvia_package_closed.
	 *
	 * @param int    $id    Package ID.
	 * @param string $state Its state.
	 */
	private static function closed( int $id, string $state ): \WP_Error {
		/* translators: %s: state of the change package */
		return Rejection::make( 'leitvia_package_closed', sprintf( __( 'The change package is %s; this step is not possible in that state.', 'leitvia-studio' ), $state ), 409, 'package_state', array( 'package' => $id ), 'leitvia/get-package', 'never', array( 'state' => $state ) );
	}
}
