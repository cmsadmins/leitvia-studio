<?php
/**
 * The way back of own Lab patterns: an approval withdrawn, a pattern archived in the trash, restored from there or
 * deleted for good, one or a selection at once.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Lab;

defined( 'ABSPATH' ) || exit;

/**
 * Pages keep their copies whatever happens here: a draft only leaves the inserter and new use. A pattern still in use
 * is never trashed or deleted, its copies would lose their source; such a pattern is deprecated with a replacement.
 * Variants follow their original into the trash and back (Pattern_Meta::follow_original()).
 */
final class Lifecycle {

	/**
	 * The actions and the own statuses each one starts from: draft withdraws an approval or a review, review hands a
	 * draft in again; trash and delete leave the status, restore and delete work on the trash.
	 */
	public const ACTIONS = array(
		'draft'   => array( 'approved', 'review' ),
		'review'  => array( 'draft' ),
		'trash'   => array(),
		'restore' => array(),
		'delete'  => array(),
	);

	/**
	 * Applies one action to exactly the given wp_block patterns. Each fails on its own with the reason: unknown, not
	 * editable, a status the action does not start from, in use (trash, delete), or not in the trash (restore, delete).
	 * A pattern that is there already (a draft for draft) counts as done.
	 *
	 * @param string            $action One of ACTIONS.
	 * @param array<int, mixed> $refs   References block:<ID>.
	 * @return array{done: list<string>, failed: list<array{ref: string, message: string, pages?: list<int>}>}
	 */
	public static function apply( string $action, array $refs ): array {
		$result = array(
			'done'   => array(),
			'failed' => array(),
		);
		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			return $result;
		}
		foreach ( array_values( array_unique( array_map( 'strval', $refs ) ) ) as $ref ) {
			$error = self::one( $action, $ref );
			if ( null === $error ) {
				$result['done'][] = $ref;
			} else {
				$result['failed'][] = array( 'ref' => $ref ) + $error;
			}
		}
		return $result;
	}

	/**
	 * One pattern, null when it is done, else the message (and the pages that use it).
	 *
	 * @param string $action Action.
	 * @param string $ref    Reference.
	 * @return array{message: string, pages?: list<int>}|null
	 */
	private static function one( string $action, string $ref ): ?array {
		$id = preg_match( '/^block:([1-9]\d*)$/D', $ref, $match ) ? (int) $match[1] : 0;
		if ( ! $id || 'wp_block' !== get_post_type( $id ) || ( 'trash' === get_post_status( $id ) && ! in_array( $action, array( 'restore', 'delete' ), true ) ) ) {
			return array( 'message' => __( 'The pattern does not exist.', 'leitvia-studio' ) );
		}
		if ( ! current_user_can( isset( self::ACTIONS[ $action ] ) && array() === self::ACTIONS[ $action ] ? 'delete_post' : 'edit_post', $id ) ) {
			return array( 'message' => __( 'You may not edit this pattern.', 'leitvia-studio' ) );
		}
		if ( 'restore' === $action || 'delete' === $action ) {
			if ( 'trash' !== get_post_status( $id ) ) {
				return array( 'message' => __( 'Only patterns in the trash can be restored or deleted.', 'leitvia-studio' ) );
			}
		}
		if ( 'trash' === $action || 'delete' === $action ) {
			if ( ! Usage_Index::is_built() ) {
				return array( 'message' => __( 'The usage of the patterns is still being counted. Try again in a few minutes.', 'leitvia-studio' ) );
			}
			$pages = self::used( $id );
			if ( $pages ) {
				return array(
					'message' => __( 'Pages use this pattern, so it stays. Deprecate it with a replacement instead.', 'leitvia-studio' ),
					'pages'   => $pages,
				);
			}
		}
		switch ( $action ) {
			case 'trash':
				return wp_trash_post( $id ) ? null : array( 'message' => __( 'The pattern could not be moved to the trash.', 'leitvia-studio' ) );
			case 'restore':
				// Back to the status it had, not to draft as WordPress does for posts: a wp_block is only usable published.
				add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
				$back = wp_untrash_post( $id );
				remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
				return $back ? null : array( 'message' => __( 'The pattern could not be restored.', 'leitvia-studio' ) );
			case 'delete':
				return wp_delete_post( $id, true ) ? null : array( 'message' => __( 'The pattern could not be deleted.', 'leitvia-studio' ) );
		}
		$status = Status::own( $ref );
		if ( $action === $status ) {
			return null;
		}
		if ( ! in_array( $status, self::ACTIONS[ $action ], true ) ) {
			return array(
				'message' => 'draft' === $action
					? __( 'Only approved patterns and patterns in review can go back to draft.', 'leitvia-studio' )
					: __( 'Only drafts can be handed in for review.', 'leitvia-studio' ),
			);
		}
		// Saved like the details form does, so the hooks of a saved pattern run (status cache, MCP subscriptions).
		$saved = wp_update_post(
			array(
				'ID'         => $id,
				'meta_input' => array( '_leitvia_lab_status' => $action ),
			),
			true
		);
		return is_wp_error( $saved ) ? array( 'message' => $saved->get_error_message() ) : null;
	}

	/**
	 * IDs of the posts that use a pattern or one of its variants, whoever may read them, and whether a theme file does
	 * (as 0). Empty when nothing uses it.
	 *
	 * @param int $id Post ID of the pattern.
	 * @return list<int>
	 */
	public static function used( int $id ): array {
		$pages = array();
		foreach ( array_merge( array( $id ), Pattern_Meta::variants( $id ) ) as $part ) {
			$pages = array_merge( $pages, Usage_Index::in_use( 'block:' . $part ) );
		}
		return array_values( array_unique( $pages ) );
	}
}
