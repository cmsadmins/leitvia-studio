<?php
/**
 * Approval of own Lab patterns by a person, one from its card or a selection at once, and the patterns published
 * content uses that still wait for an approval.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Lab;

use LeitviaStudio\Admin\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * An approval is always a person's: POST /leitvia-studio/v1/patterns/approve takes a browser session with its REST
 * nonce, never the agent role or an application password, and no ability approves. Each pattern carries the stamp the
 * Lab showed (stamp()); a pattern changed since then is not approved but handed back for another look.
 */
final class Approval {

	/**
	 * Most patterns one request approves.
	 */
	public const MAX = 500;

	/**
	 * Most patterns waiting() names per kind in a finding.
	 */
	public const LISTED = 100;

	/**
	 * Own statuses an approval in the Lab moves to approved.
	 */
	public const FROM = array( 'draft', 'review' );

	/**
	 * Stamp of a wp_block as the Lab shows it: changes with its title, content, date of change, version and own status.
	 *
	 * @param int $id Post ID.
	 */
	public static function stamp( int $id ): string {
		$post = get_post( $id );
		if ( ! $post ) {
			return '';
		}
		return md5( implode( "\n", array( $post->post_modified_gmt, $post->post_title, $post->post_content, (string) get_post_meta( $id, '_leitvia_lab_version', true ), Status::own( 'block:' . $id ) ) ) );
	}

	/**
	 * Approves exactly the given wp_block patterns. A pattern whose stamp differs from the one sent changed since the
	 * person chose it and stays as it is (changed); one that is no draft or in review, that the user may not edit or
	 * whose version is below its changelog fails with the reason. An approved one counts as approved.
	 *
	 * @param array<int, mixed> $items Patterns, each with ref (block:<ID>) and stamp.
	 * @return array{approved: list<string>, changed: list<string>, failed: list<array{ref: string, message: string}>}
	 */
	public static function approve( array $items ): array {
		$result = array(
			'approved' => array(),
			'changed'  => array(),
			'failed'   => array(),
		);
		$fail   = static function ( string $ref, string $message ) use ( &$result ): void {
			$result['failed'][] = array(
				'ref'     => $ref,
				'message' => $message,
			);
		};
		foreach ( $items as $item ) {
			$ref = is_array( $item ) ? (string) ( $item['ref'] ?? '' ) : '';
			$id  = preg_match( '/^block:([1-9]\d*)$/D', $ref, $match ) ? (int) $match[1] : 0;
			if ( ! $id || 'wp_block' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) {
				$fail( $ref, __( 'The pattern does not exist.', 'leitvia-studio' ) );
				continue;
			}
			if ( ! current_user_can( 'edit_post', $id ) ) {
				$fail( $ref, __( 'You may not edit this pattern.', 'leitvia-studio' ) );
				continue;
			}
			$status = Status::own( $ref );
			if ( 'approved' === $status ) {
				$result['approved'][] = $ref;
				continue;
			}
			if ( ! hash_equals( self::stamp( $id ), (string) ( $item['stamp'] ?? '' ) ) ) {
				$result['changed'][] = $ref;
				continue;
			}
			if ( ! in_array( $status, self::FROM, true ) ) {
				$fail( $ref, __( 'Only drafts and patterns in review can be approved here.', 'leitvia-studio' ) );
				continue;
			}
			$error = Pattern_Meta::check( 'approved', $status, (string) get_post_meta( $id, '_leitvia_lab_version', true ), (string) get_post_meta( $id, '_leitvia_lab_replaced_by', true ), (array) get_post_meta( $id, '_leitvia_lab_changelog', true ) );
			if ( '' !== $error ) {
				$fail( $ref, $error );
				continue;
			}
			// Saved like the details form does, so the hooks of a saved pattern run (status cache, MCP subscriptions).
			$saved = wp_update_post(
				array(
					'ID'         => $id,
					'meta_input' => array( '_leitvia_lab_status' => 'approved' ),
				),
				true
			);
			if ( is_wp_error( $saved ) ) {
				$fail( $ref, $saved->get_error_message() );
				continue;
			}
			$result['approved'][] = $ref;
		}
		return $result;
	}

	/**
	 * Patterns that published content of public types uses and that are not approved, from the usage index, by kind:
	 * unreviewed (draft, in review, not reviewed), changed (approved itself, but a pattern inside it is not) and unknown
	 * (deleted, or no longer registered). Each with reference, title, effective status and the IDs of the posts.
	 *
	 * @return array<string, list<array{ref: string, title: string, status: string, pages: list<int>}>>
	 */
	public static function waiting(): array {
		global $wpdb;
		$types = array_values( array_filter( Usage_Index::types(), 'is_post_type_viewable' ) );
		if ( ! $types ) {
			return array();
		}
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One indexed read of the usage index for the audit.
			$wpdb->prepare(
				'SELECT m.post_id, m.meta_value FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_status = %s AND p.post_password = %s AND p.post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') ORDER BY m.post_id', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built per type.
				array_merge( array( $wpdb->postmeta, $wpdb->posts, Usage_Index::META, 'publish', '' ), $types )
			)
		);
		$pages = array();
		foreach ( (array) $rows as $row ) {
			$pages[ (string) $row->meta_value ][ (int) $row->post_id ] = (int) $row->post_id;
		}
		$found = array();
		foreach ( $pages as $ref => $ids ) {
			$kind = self::kind( (string) $ref );
			if ( '' !== $kind ) {
				$found[ $kind ][] = array(
					'ref'    => (string) $ref,
					'title'  => self::title( (string) $ref ),
					'status' => 'unknown' === $kind ? '' : Status::effective( (string) $ref ),
					'pages'  => array_values( $ids ),
				);
			}
		}
		return $found;
	}

	/**
	 * Why a used pattern waits: unreviewed, changed or unknown, '' when it is approved or deprecated (the audit names
	 * deprecated ones with their replacement).
	 *
	 * @param string $ref Pattern reference.
	 */
	public static function kind( string $ref ): string {
		if ( str_starts_with( $ref, 'block:' ) ) {
			$id = (int) substr( $ref, 6 );
			if ( 'wp_block' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) {
				return 'unknown';
			}
		} elseif ( ! \WP_Block_Patterns_Registry::get_instance()->is_registered( substr( $ref, 8 ) ) ) {
			return 'unknown';
		}
		$own = Status::own( $ref );
		if ( 'deprecated' === $own || 'approved' === Status::effective( $ref ) ) {
			return '';
		}
		return 'approved' === $own ? 'changed' : 'unreviewed';
	}

	/**
	 * Where a person approves patterns: the address of the Pattern Lab with the given filters, the way there through the
	 * admin menu and the roles that may open it.
	 *
	 * @param array<string, string> $filters Query arguments of the Lab, such as status and source.
	 * @return array{url: string, path: string, roles: string}
	 */
	public static function where( array $filters = array() ): array {
		$names = array();
		foreach ( wp_roles()->role_objects as $slug => $role ) {
			if ( $role->has_cap( Admin::SCREENS['leitvia-studio']['capability'] ) ) {
				$names[] = translate_user_role( (string) ( wp_roles()->role_names[ $slug ] ?? $slug ) );
			}
		}
		return array(
			'url'   => add_query_arg(
				array_map( 'rawurlencode', $filters + array( 'tab' => 'lab' ) ),
				admin_url( 'admin.php?page=leitvia-studio' )
			),
			'path'  => sprintf(
				/* translators: 1: name of the plugin in the admin menu, 2: menu item Design, 3: tab Pattern Lab. */
				__( 'WordPress admin > %1$s > %2$s > %3$s', 'leitvia-studio' ),
				leitvia_studio_brand()['menu_title'],
				__( 'Design', 'leitvia-studio' ),
				__( 'Pattern Lab', 'leitvia-studio' )
			),
			'roles' => wp_sprintf( '%l', $names ),
		);
	}

	/**
	 * Title of a pattern reference, the reference itself when it has none.
	 *
	 * @param string $ref Pattern reference.
	 */
	private static function title( string $ref ): string {
		if ( str_starts_with( $ref, 'block:' ) ) {
			$id = (int) substr( $ref, 6 );
			return 'wp_block' === get_post_type( $id ) ? get_the_title( $id ) : $ref;
		}
		$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( substr( $ref, 8 ) );
		return (string) ( $pattern['title'] ?? $ref );
	}
}
