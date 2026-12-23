<?php
/**
 * Abilities for change packages.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway\Abilities;

use LeitviaStudio\Gateway\Abilities;
use LeitviaStudio\Gateway\Autonomy;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Packages as Store;
use LeitviaStudio\Gateway\Rejection;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities leitvia/list-packages, leitvia/get-package, leitvia/apply-package, leitvia/reject-package and
 * leitvia/rollback. Agents see and
 * change their own packages (users with manage_options every package) and apply or roll back only operations whose
 * autonomy level is "autonomous" now; anything else is leitvia_needs_human with a link to the inbox. A person with
 * manage_options who is no agent and calls neither with an application password nor over MCP decides like in the inbox,
 * whatever the level (Gateway::person_decides()). Applying and
 * rolling back replay each operation through Pipeline::run(). Discarding writes nothing, so it asks for no level.
 */
final class Packages {

	/**
	 * Registers the five abilities. Runs on leitvia_studio_init.
	 */
	public static function register(): void {
		$id = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'Change package ID.', 'leitvia-studio' ),
		);
		// The writes name a package as package in their results, so package is the same ID as id.
		$alias  = array( 'description' => __( 'Change package ID, the same as id.', 'leitvia-studio' ) ) + $id;
		$object = array(
			'type'       => 'object',
			'properties' => array(
				'id'         => array( 'type' => 'integer' ),
				'title'      => array( 'type' => 'string' ),
				'label'      => array(
					'type'        => 'string',
					'description' => __( 'What the package changes, in words.', 'leitvia-studio' ),
				),
				'key'        => array( 'type' => 'string' ),
				'state'      => array(
					'type'        => 'string',
					'description' => __( 'open, applied, partial, rejected or rolled_back.', 'leitvia-studio' ),
				),
				'operations' => array(
					'type'        => 'object',
					'description' => __( 'Number of operations per status: open, conflict, applied, rolled_back.', 'leitvia-studio' ),
				),
			),
		);
		Abilities::read(
			'leitvia/list-packages',
			__( 'List change packages', 'leitvia-studio' ),
			__( 'Lists your change packages, newest first, a page at a time: items with ID, title, key, state (open, applied, partial, rejected, rolled_back), operations per status and a preview link (shown to a person logged in who may edit the page, see leitvia/get-package), plus total (all packages that match), page, per_page and pages. Fetch the next page while page is below pages; filter with state open to find work that waits.', 'leitvia-studio' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'state'    => array(
						'type' => 'string',
						'enum' => Store::STATES,
					),
					'page'     => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'default'     => 1,
						'description' => __( 'Page, from 1.', 'leitvia-studio' ),
					),
					'per_page' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 100,
						'default'     => 100,
						'description' => __( 'Packages per page, at most 100.', 'leitvia-studio' ),
					),
				),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'items'    => array(
						'type'  => 'array',
						'items' => $object,
					),
					'total'    => array(
						'type'        => 'integer',
						'description' => __( 'Number of all packages that match, on every page.', 'leitvia-studio' ),
					),
					'page'     => array( 'type' => 'integer' ),
					'per_page' => array( 'type' => 'integer' ),
					'pages'    => array( 'type' => 'integer' ),
				),
			),
			static fn( $input ) => Store::page( current_user_can( 'manage_options' ) ? 0 : get_current_user_id(), (string) ( $input['state'] ?? '' ), (int) ( $input['page'] ?? 1 ), min( 100, (int) ( $input['per_page'] ?? 100 ) ) )
		);
		Abilities::read(
			'leitvia/get-package',
			__( 'Get change package', 'leitvia-studio' ),
			__( 'Returns a change package with its operations: status, the post each applied operation wrote (applied.post, applied.hash), conflicts and, for open operations, a block diff against the current state. summary true gives the operations without the diff, operations with IDs the full diff of those only. preview links to the changed page for a person who may edit it.', 'leitvia-studio' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'id'         => $id,
					'package'    => $alias,
					'summary'    => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => __( 'true: per operation the number of changes instead of the diff.', 'leitvia-studio' ),
					),
					'operations' => array(
						'type'        => 'array',
						'items'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'description' => __( 'IDs of the operations to return, all by default.', 'leitvia-studio' ),
					),
				),
				'additionalProperties' => false,
			),
			array(
				'properties' => $object['properties'] + array(
					'busy'  => array(
						'type'        => 'string',
						'description' => __( 'What another request does with the package right now: applying, rolling_back or rejecting; empty when nothing runs. While it is applying, state still says open: wait and read the package again instead of applying it a second time.', 'leitvia-studio' ),
					),
					'items' => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'object' ),
						'description' => __( 'The operations with status, target, findings and, for open ones, the block diff.', 'leitvia-studio' ),
					),
				),
			) + $object,
			static fn( $input ) => self::own( self::id( $input ) ) ?? self::detail( self::id( $input ), ! empty( $input['summary'] ), array_map( 'intval', (array) ( $input['operations'] ?? array() ) ) ),
			details: __( 'Returns a change package with its operations: status, the post each applied operation wrote, conflicts and, for open operations, a block diff against the current state (per block added, removed, moved or changed with text before and after, for a block without text its label, address or image, and the changed attributes with their values in attrs; a value with keys such as the content model one entry per changed key, whole). applied.post is the ID a new post got, applied.hash its hash after the write. A large package reads in two steps: summary true gives each operation with target, status, level, findings and the number of changes (changes) instead of the diff, operations with IDs gives the full diff of those only. preview is the link to the changed page with the open operations applied: it shows them only to a person logged in who may edit that page, a visitor without login goes to the login first; send the diff to anyone else.', 'leitvia-studio' )
		);
		self::write(
			'leitvia/apply-package',
			__( 'Apply change package', 'leitvia-studio' ),
			__( 'Applies the open operations of a change package, all or the listed ones. Find the package with leitvia/list-packages and check its diff with leitvia/get-package first. Each operation checks its base hash; one whose own fields changed since it was written stays open with a conflict, the others are written with snapshot and audit entry. Agents may only apply operations whose autonomy level is autonomous, unless the host lets them decide.', 'leitvia-studio' ),
			true,
			$id,
			static function ( array $input ) {
				$only = array_map( 'intval', (array) ( $input['operations'] ?? array() ) );
				// A rolled back package or step comes back only by a person; Packages::apply() checks it again under its lock.
				return self::guard( self::id( $input ), static fn( array $entry ): bool => ! isset( $entry['applied'] ) && ( ! $only || in_array( (int) $entry['id'], $only, true ) ) )
					?? Store::apply( self::id( $input ), $only, Gateway::person_decides() || Gateway::agent_decides() );
			}
		);
		self::write(
			'leitvia/reject-package',
			__( 'Reject change package', 'leitvia-studio' ),
			__( 'Rejects an open or partly applied change package. Its open operations stay unwritten and their waiting files are deleted, operations already applied stay. Use it for your own package when a run took a wrong turn; users with manage_options may reject any package. The package stays with the state rejected and the audit log keeps the call. It cannot be undone, so build the change again with a new package key.', 'leitvia-studio' ),
			false,
			$id,
			static fn( array $input ) => self::own( self::id( $input ) ) ?? Store::reject( self::id( $input ) )
		);
		self::write(
			'leitvia/rollback',
			__( 'Roll back change package', 'leitvia-studio' ),
			__( 'Rolls back the applied operations of a change package from their snapshots. Package IDs come from leitvia/list-packages. If anyone changed a target since, nothing is rolled back and leitvia_rollback_conflict lists both hashes and the diff. Agents may only roll back operations whose autonomy level is autonomous, unless the host lets them decide.', 'leitvia-studio' ),
			false,
			$id,
			static fn( array $input ) => self::guard( self::id( $input ), static fn( array $entry ): bool => isset( $entry['applied'] ) ) ?? Store::rollback( self::id( $input ) )
		);
	}

	/**
	 * Registers apply-package, reject-package or rollback: not read-only, run after the rate limit with an audit entry.
	 * All three are destructive: applying overwrites the targets, discarding deletes the waiting files, a rollback undoes
	 * changes.
	 *
	 * @param string               $name        Ability name.
	 * @param string               $label       Label.
	 * @param string               $description Description.
	 * @param bool                 $pick        Whether the call may choose operations (apply-package).
	 * @param array<string, mixed> $id          Schema of the package ID.
	 * @param callable             $callback    Receives the input.
	 * @phpstan-param lowercase-string&non-falsy-string $name
	 */
	private static function write( string $name, string $label, string $description, bool $pick, array $id, callable $callback ): void {
		$input = self::input( $id );
		if ( $pick ) {
			$input['properties']['operations'] = array(
				'type'        => 'array',
				'items'       => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'description' => __( 'Operation IDs to apply; empty or missing for every open operation.', 'leitvia-studio' ),
			);
		}
		leitvia_studio()->registry( 'abilities' )->register(
			$name,
			array(
				'args'  => array(
					'label'               => $label,
					'description'         => $description,
					'input_schema'        => $input,
					'output_schema'       => self::write_output(),
					'permission_callback' => array( Abilities::class, 'can_use' ),
					'execute_callback'    => static fn( $input = null ) => Abilities::run( $name, static fn( $input ) => $callback( is_array( $input ) ? $input : array() ), $input ),
					'meta'                => array(
						'annotations'  => array(
							'readonly'      => false,
							'destructive'   => true,
							'idempotent'    => false,
							'openWorldHint' => false,
						),
						'show_in_rest' => true,
					),
				),
				'group' => 'maintain',
			),
			'leitvia-studio'
		);
	}

	/**
	 * Output schema of apply-package, reject-package and rollback.
	 *
	 * @return array<string, mixed>
	 */
	private static function write_output(): array {
		$objects = array(
			'type'  => 'array',
			'items' => array( 'type' => 'object' ),
		);
		$ids     = array(
			'type'  => 'array',
			'items' => array( 'type' => 'integer' ),
		);
		return array(
			'type'       => 'object',
			'required'   => array( 'package', 'state' ),
			'properties' => array(
				'package'     => array( 'type' => 'integer' ),
				'state'       => array(
					'type' => 'string',
					'enum' => Store::STATES,
				),
				'applied'     => $ids + array( 'description' => __( 'apply-package: IDs of the operations applied; leitvia/get-package shows the post and hash each one left.', 'leitvia-studio' ) ),
				'created'     => $objects + array( 'description' => __( 'apply-package: the posts the operations created (create-content, import-post), each with operation, post (the new ID), type and title.', 'leitvia-studio' ) ),
				'conflicts'   => $objects + array( 'description' => __( 'apply-package: operations whose own fields changed since, with base_hash, current_hash and fields (the fields and meta keys that changed); they stay open.', 'leitvia-studio' ) ),
				'errors'      => $objects + array( 'description' => __( 'apply-package: operations that failed, with code, message and findings; they stay open.', 'leitvia-studio' ) ),
				'rolled_back' => $ids + array( 'description' => __( 'rollback: IDs of the operations rolled back.', 'leitvia-studio' ) ),
			),
		);
	}

	/**
	 * A package as get-package returns it: Store::detail() with only the chosen operations and, for a summary, the
	 * number of changes of each in place of its diff and styles, and title and slug of a post an operation creates.
	 *
	 * @param int   $id      Package ID.
	 * @param bool  $summary Whether to leave the diffs out.
	 * @param int[] $only    Operation IDs, empty for all.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function detail( int $id, bool $summary = false, array $only = array() ) {
		$detail = Store::detail( $id );
		if ( is_wp_error( $detail ) || ( ! $summary && ! $only ) ) {
			return $detail;
		}
		$items  = array();
		$states = array_column( Store::operations( $id ), 'state', 'id' );
		foreach ( $detail['items'] as $item ) {
			if ( $only && ! in_array( (int) $item['id'], $only, true ) ) {
				continue;
			}
			if ( $summary && isset( $item['diff'] ) ) {
				$item['changes'] = count( $item['diff'] );
				unset( $item['diff'], $item['fields'], $item['styles'] );
			}
			// A post the operation creates has no ID yet: its title and slug say which one it is.
			$state = (array) ( $states[ $item['id'] ] ?? array() );
			if ( $summary && empty( $item['target']['post'] ) && isset( $state['post_name'] ) ) {
				$item['target'] = (array) ( $item['target'] ?? array() ) + array(
					'title' => (string) ( $state['post_title'] ?? '' ),
					'slug'  => (string) $state['post_name'],
				);
			}
			$items[] = $item;
		}
		$detail['items'] = $items;
		return $detail;
	}

	/**
	 * Input schema with the package ID.
	 *
	 * @param array<string, mixed> $id Schema of the ID.
	 * @return array<string, mixed>
	 */
	private static function input( array $id ): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'id'      => $id,
				'package' => array( 'description' => __( 'Change package ID, the same as id.', 'leitvia-studio' ) ) + $id,
			),
			'additionalProperties' => false,
		);
	}

	/**
	 * The package ID of the input: id, or package as the writes name it in their results; 0 without either.
	 *
	 * @param mixed $input Input.
	 */
	private static function id( $input ): int {
		return is_array( $input ) ? (int) ( $input['id'] ?? $input['package'] ?? 0 ) : 0;
	}

	/**
	 * Rejection when the package is unknown or not the user's own, else null.
	 *
	 * @param int $id Package ID.
	 */
	private static function own( int $id ): ?\WP_Error {
		if ( $id < 1 ) {
			return Rejection::make( 'leitvia_invalid_input', __( 'Send id, the ID of the change package from leitvia/list-packages or from package in the result of a write.', 'leitvia-studio' ), 422, 'id', array(), 'leitvia/list-packages', 'once' );
		}
		if ( '' === Store::state( $id ) ) {
			return Store::unknown( $id );
		}
		if ( (int) get_post_field( 'post_author', $id ) !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
			return Rejection::make( 'leitvia_forbidden', __( 'This change package belongs to someone else.', 'leitvia-studio' ), 403, 'capability', array( 'package' => $id ), 'leitvia/list-packages', 'never' );
		}
		return null;
	}

	/**
	 * Rejection when the package is not the user's own or, for anyone but a person who decides (Gateway::person_decides()), one of the
	 * chosen operations is not autonomous; else null.
	 *
	 * @param int      $id     Package ID.
	 * @param callable $chosen Whether a stored operation is part of the call.
	 */
	private static function guard( int $id, callable $chosen ): ?\WP_Error {
		$denied = self::own( $id );
		// A host that lets the agent decide (Gateway::agent_decides()) lets it apply and roll back its own packages.
		if ( $denied || Gateway::person_decides() || Gateway::agent_decides() ) {
			return $denied;
		}
		$human = array();
		foreach ( Store::operations( $id ) as $entry ) {
			// A rolled back step is a person's decision at any autonomy level.
			if ( $chosen( $entry ) && ( isset( $entry['rolled_back'] ) || 'autonomous' !== Autonomy::level( (string) $entry['area'], (array) $entry['kinds'], (array) ( $entry['target'] ?? array() ) ) ) ) {
				$human[] = (int) $entry['id'];
			}
		}
		if ( ! $human ) {
			return null;
		}
		return Rejection::make(
			'leitvia_needs_human',
			__( 'A person has to decide on these operations: signed in to the WordPress admin, they apply the package at the link in inbox, or they run wp leitvia package apply <ID> --user=<their login> on the server. An application password or MCP never counts as a person, also for an administrator. Apply only operations whose area is autonomous for you.', 'leitvia-studio' ),
			403,
			'autonomy',
			array( 'package' => $id ),
			'',
			'never',
			array(
				'operations' => $human,
				'inbox'      => \LeitviaStudio\Admin\Admin::inbox_url( $id ),
			)
		);
	}
}
