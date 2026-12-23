<?php
/**
 * REST routes of the pattern lab.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Rest;

use LeitviaStudio\Admin\Admin;
use LeitviaStudio\Lab\Approval;
use LeitviaStudio\Lab\Foreign_Patterns;
use LeitviaStudio\Lab\Lifecycle;
use LeitviaStudio\Lab\Pattern_Dates;
use LeitviaStudio\Lab\Pattern_IO;
use LeitviaStudio\Lab\Pattern_Meta;
use LeitviaStudio\Lab\Preview;
use LeitviaStudio\Lab\Status;
use LeitviaStudio\Lab\Token_Lint;
use LeitviaStudio\Lab\Usage_Index;

defined( 'ABSPATH' ) || exit;

/**
 * GET /leitvia-studio/v1/patterns, POST /patterns/<id>/variants, POST /patterns/<id>/checks, GET or POST
 * /patterns/states, pattern export and import, annotations, the usage of a pattern and the rebuild of the usage index.
 */
final class Lab_Controller extends \WP_REST_Controller {

	/**
	 * Largest accessibility result stored, in bytes of JSON.
	 */
	private const MAX_CHECKS_BYTES = 262144;

	/**
	 * Registers the routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			'leitvia-studio/v1',
			'/patterns',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => $this->get_collection_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/patterns/(?P<id>\d+)/variants',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
					'args'                => array(
						'id'    => array(
							'type'     => 'integer',
							'required' => true,
						),
						'state' => Pattern_Meta::schema()['_leitvia_lab_state'],
						'title' => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
							'validate_callback' => 'rest_validate_request_arg',
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/patterns/(?P<id>\d+)/checks',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_checks' ),
					'permission_callback' => array( $this, 'create_item_permissions_check' ),
					'args'                => array(
						'id'  => array(
							'type'     => 'integer',
							'required' => true,
						),
						'axe' => array(
							'required'          => true,
							// Runs before the schema walks the value: an oversized body is refused by its length. Core
							// answers every invalid parameter with 400 and names this error in data.details.
							'validate_callback' => static fn( $value, \WP_REST_Request $request, string $param ) => strlen( $request->get_body() ) > self::MAX_CHECKS_BYTES
								? new \WP_Error( 'leitvia_studio_checks_too_large', __( 'The check results are too large to store.', 'leitvia-studio' ), array( 'status' => 400 ) )
								: rest_validate_request_arg( $value, $request, $param ),
						) + Pattern_Meta::schema()['_leitvia_lab_checks']['properties']['axe'],
					),
				),
				'schema' => array( self::class, 'checks_schema' ),
			)
		);
		$ref = array(
			'description' => __( 'block:<ID> of an original wp_block or pattern:<slug> of a registered pattern.', 'leitvia-studio' ),
			'type'        => 'string',
			'pattern'     => '^(?:block:[1-9]\d*|pattern:[a-z0-9_.-]+/[a-z0-9_.-]+)$',
			'required'    => true,
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/patterns/states',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_states' ),
					'permission_callback' => array( $this, 'get_items_permissions_check' ),
					'args'                => array( 'ref' => $ref ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_state' ),
					'permission_callback' => array( $this, 'create_state_permissions_check' ),
					'args'                => array(
						'ref'   => $ref,
						'state' => array(
							'type'     => 'string',
							'enum'     => array_values( array_filter( Pattern_Meta::schema()['_leitvia_lab_state']['enum'] ) ),
							'required' => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/patterns/reviews',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_review' ),
					// Agents hold edit_theme_options for the pipeline; an approval is always a person's.
					'permission_callback' => static fn(): bool => current_user_can( 'edit_theme_options' ) && ! \LeitviaStudio\Gateway\Gateway::is_agent() && null === rest_get_authenticated_app_password(),
					'args'                => array(
						'slug'        => array(
							'type'     => 'string',
							'pattern'  => '^[A-Za-z0-9_.-]+/[A-Za-z0-9_./-]+$',
							'required' => true,
						),
						'status'      => array(
							'type'     => 'string',
							'enum'     => array( 'approved', 'unreviewed' ),
							'required' => true,
						),
						'composition' => array(
							'type'                 => 'object',
							'properties'           => array_fill_keys(
								Foreign_Patterns::KEYS,
								array(
									'type'      => 'string',
									'maxLength' => 40,
								)
							),
							'additionalProperties' => false,
							'default'              => array(),
						),
						'provides'    => array(
							'type'     => 'array',
							'items'    => array(
								'type'      => 'string',
								'maxLength' => 40,
							),
							'maxItems' => 20,
							'default'  => array(),
						),
					),
				),
				'schema' => array( self::class, 'review_schema' ),
			)
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/patterns/approve',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'approve' ),
					// A person in the browser only: the session with its REST nonce, no agent role, no application password,
					// through which an account may carry an agent. Approval::approve() checks the edit right per pattern.
					'permission_callback' => static fn( \WP_REST_Request $request ): bool => current_user_can( 'edit_posts' ) && ! \LeitviaStudio\Gateway\Gateway::is_agent() && null === rest_get_authenticated_app_password()
						&& false !== wp_verify_nonce( (string) $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ),
					'args'                => array(
						'items' => array(
							'description' => __( 'Patterns to approve, each with ref (block:<ID>) and the stamp the Lab showed.', 'leitvia-studio' ),
							'type'        => 'array',
							'required'    => true,
							'minItems'    => 1,
							'maxItems'    => Approval::MAX,
							'items'       => array(
								'type'                 => 'object',
								'properties'           => array(
									'ref'   => array(
										'type'     => 'string',
										'pattern'  => '^block:[1-9]\d*$',
										'required' => true,
									),
									'stamp' => array(
										'type'     => 'string',
										'pattern'  => '^[a-f0-9]{32}$',
										'required' => true,
									),
								),
								'additionalProperties' => false,
							),
						),
					),
				),
				'schema' => array( self::class, 'approve_schema' ),
			)
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/patterns/status',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'set_status' ),
					// A person in the browser only, like approve: an agent asks through leitvia/set-pattern-status, which waits
					// for a person. Lifecycle::apply() checks the rights per pattern.
					'permission_callback' => static fn( \WP_REST_Request $request ): bool => current_user_can( 'edit_posts' ) && ! \LeitviaStudio\Gateway\Gateway::is_agent() && null === rest_get_authenticated_app_password()
						&& false !== wp_verify_nonce( (string) $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ),
					'args'                => array(
						'action' => array(
							'description' => __( 'What happens to the patterns: draft, review, trash, restore or delete (only from the trash).', 'leitvia-studio' ),
							'type'        => 'string',
							'enum'        => array_keys( Lifecycle::ACTIONS ),
							'required'    => true,
						),
						'refs'   => array(
							'description' => __( 'Patterns as block:<ID>.', 'leitvia-studio' ),
							'type'        => 'array',
							'required'    => true,
							'minItems'    => 1,
							'maxItems'    => Approval::MAX,
							'items'       => array(
								'type'    => 'string',
								'pattern' => '^block:[1-9]\d*$',
							),
						),
					),
				),
				'schema' => array( self::class, 'status_schema' ),
			)
		);
		$id = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
			),
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/patterns/(?P<id>\d+)/export',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static fn( \WP_REST_Request $request ) => rest_ensure_response( Pattern_IO::export( (int) $request['id'] ) ),
					'permission_callback' => array( $this, 'edit_pattern_permissions_check' ),
					'args'                => $id,
				),
				'schema' => array( self::class, 'file_schema' ),
			)
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/patterns/(?P<id>\d+)/annotations',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static fn( \WP_REST_Request $request ) => rest_ensure_response(
						array(
							'names'       => Preview::names( (string) get_post_field( 'post_content', (int) $request['id'] ) ),
							'annotations' => Preview::annotations( (int) $request['id'] ),
						)
					),
					'permission_callback' => array( $this, 'edit_pattern_permissions_check' ),
					'args'                => $id,
				),
				'schema' => array( self::class, 'annotations_schema' ),
			)
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/patterns/import',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import' ),
					'permission_callback' => static function (): bool {
						$type = get_post_type_object( 'wp_block' );
						return $type && current_user_can( $type->cap->create_posts );
					},
					// Types of the pattern file only, nothing required: the filter leitvia_studio_import_pattern_file may
					// turn another format into one. Pattern_IO::import() checks the file itself.
					'args'                => self::file_schema()['properties'],
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/usage',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'usage' ),
					// A wp_block reference also needs read rights on that pattern.
					'permission_callback' => static fn( \WP_REST_Request $request ): bool => current_user_can( 'edit_posts' )
						&& ( ! preg_match( '/^block:(\d+)$/D', (string) $request['ref'], $match ) || current_user_can( 'read_post', (int) $match[1] ) ),
					'args'                => array( 'ref' => $ref ),
				),
				'schema' => array( self::class, 'usage_schema' ),
			)
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/usage/reindex',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => static fn( \WP_REST_Request $request ) => rest_ensure_response( Usage_Index::reindex( (int) $request['after'] ) ),
					'permission_callback' => static fn(): bool => current_user_can( Admin::SCREENS['leitvia-studio']['capability'] ),
					'args'                => array(
						'after' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'default' => 0,
						),
					),
				),
				'schema' => array( self::class, 'reindex_schema' ),
			)
		);
		register_rest_field(
			Admin::status_types(),
			'leitvia_pattern_status',
			array(
				'get_callback' => static fn( array $post ): ?string => current_user_can( 'edit_posts' ) ? Usage_Index::post_status( (int) $post['id'] ) : null,
				'schema'       => array(
					'description' => __( 'Least mature effective lab status of the patterns the post uses, empty when it uses none.', 'leitvia-studio' ),
					'type'        => array( 'string', 'null' ),
					'enum'        => array( '', 'draft', 'review', 'approved', null ),
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			)
		);
	}

	/**
	 * Export and annotations need edit rights on the wp_block.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 */
	public function edit_pattern_permissions_check( $request ): bool {
		$id = (int) $request['id'];
		return 'wp_block' === get_post_type( $id ) && current_user_can( 'edit_post', $id );
	}

	/**
	 * Imports a pattern file sent as the request body.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function import( $request ) {
		$result = Pattern_IO::import( $request->get_body() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = rest_ensure_response(
			$this->user_item( $result['id'] ) + array(
				'imported_variants' => count( $result['variants'] ),
				'failed_variants'   => $result['failed_variants'],
			)
		);
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( 'wp/v2/blocks/' . $result['id'] ) );
		return $response;
	}

	/**
	 * Approves the chosen patterns, see Approval::approve(), and returns the result with the current Lab item of each
	 * approved and changed pattern, so the gallery updates them in place.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response
	 */
	public function approve( $request ) {
		$result = Approval::approve( (array) $request['items'] );
		$items  = array();
		foreach ( array_merge( $result['approved'], $result['changed'] ) as $ref ) {
			$items[] = $this->user_item( (int) substr( $ref, 6 ) );
		}
		return rest_ensure_response( $result + array( 'items' => self::with_pages( $items ) ) );
	}

	/**
	 * Withdraws approvals, hands drafts in, trashes, restores or deletes a selection of own patterns.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response
	 */
	public function set_status( $request ) {
		$action = (string) $request['action'];
		$result = Lifecycle::apply( $action, (array) $request['refs'] );
		$items  = array();
		if ( 'trash' !== $action && 'delete' !== $action ) {
			foreach ( $result['done'] as $ref ) {
				$items[] = $this->user_item( (int) substr( $ref, 6 ) );
			}
		}
		return rest_ensure_response( $result + array( 'items' => self::with_pages( $items ) ) );
	}

	/**
	 * Where a pattern is used and which patterns it uses.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response
	 */
	public function usage( $request ) {
		$ref  = (string) $request['ref'];
		$uses = array();
		foreach ( Usage_Index::uses( $ref ) as $part ) {
			if ( ! self::readable( $part ) ) {
				// Patterns of others the user may not read stay a bare reference.
				$uses[] = array(
					'ref'               => $part,
					'title'             => $part,
					'status'            => '',
					'effective_status'  => '',
					'replaced_by'       => '',
					'replaced_by_title' => '',
				);
				continue;
			}
			$replaced_by = self::replacement( $part );
			$uses[]      = array(
				'ref'                    => $part,
				'title'                  => self::title( $part ),
				'status'                 => Status::own( $part ),
				'effective_status'       => Status::effective( $part ),
				// The label of the effective status, as the Lab shows it.
				'effective_status_label' => Status::label( Status::effective( $part ) ),
				'replaced_by'            => $replaced_by,
				'replaced_by_title'      => '' === $replaced_by ? '' : self::title( $replaced_by ),
			);
		}
		$used_by = Usage_Index::used_by( $ref, $more );
		foreach ( $used_by as $at => $item ) {
			// Posts get their address at the section and what their copy of the pattern changed; theme files have neither.
			$post = is_int( $item['id'] ) ? get_post( $item['id'] ) : null;
			if ( $post ) {
				$used_by[ $at ] += array(
					'url'     => Usage_Index::view_url( $post, Usage_Index::anchor( $post->post_content, $ref ) ),
					'differs' => Usage_Index::differences( $post->post_content, $ref ),
				);
			}
		}
		return rest_ensure_response(
			array(
				'used_by'      => $used_by,
				'used_by_more' => (bool) $more,
				'uses'         => $uses,
				'index_built'  => Usage_Index::is_built(),
			)
		);
	}

	/**
	 * Whether the current user may read a pattern reference; registered patterns are public.
	 *
	 * @param string $ref Pattern reference.
	 */
	private static function readable( string $ref ): bool {
		return str_starts_with( $ref, 'pattern:' ) || current_user_can( 'read_post', (int) substr( $ref, 6 ) );
	}

	/**
	 * Title of a pattern reference, the reference itself when the pattern is unknown or not readable.
	 *
	 * @param string $ref Pattern reference.
	 */
	private static function title( string $ref ): string {
		if ( str_starts_with( $ref, 'pattern:' ) ) {
			$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( substr( $ref, 8 ) );
			return (string) ( $pattern['title'] ?? $ref );
		}
		$id = (int) substr( $ref, 6 );
		return 'wp_block' === get_post_type( $id ) && self::readable( $ref ) ? get_the_title( $id ) : $ref;
	}

	/**
	 * Replacement of a deprecated pattern, '' otherwise.
	 *
	 * @param string $ref Pattern reference.
	 */
	private static function replacement( string $ref ): string {
		if ( 'deprecated' !== Status::own( $ref ) ) {
			return '';
		}
		if ( str_starts_with( $ref, 'pattern:' ) ) {
			// The contract names the replacing pattern by slug.
			$pattern = leitvia_studio_contract()->pattern( substr( $ref, 8 ) );
			$slug    = (string) ( $pattern['docs']['replacedBy'] ?? '' );
			return '' === $slug || str_contains( $slug, ':' ) ? $slug : 'pattern:' . $slug;
		}
		return (string) get_post_meta( (int) substr( $ref, 6 ), '_leitvia_lab_replaced_by', true );
	}

	/**
	 * Original of a reference: the ID of a wp_block or the slug of a registered pattern.
	 *
	 * @param string $ref block:<ID> or pattern:<slug>.
	 * @return int|string
	 */
	private static function original( string $ref ) {
		return str_starts_with( $ref, 'block:' ) ? (int) substr( $ref, 6 ) : substr( $ref, 8 );
	}

	/**
	 * States of own patterns need edit rights on the original, states of theme patterns the right to create patterns.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return bool
	 */
	public function create_state_permissions_check( $request ) {
		$original = self::original( (string) $request['ref'] );
		$type     = get_post_type_object( 'wp_block' );
		return is_int( $original ) ? current_user_can( 'edit_post', $original ) : ( $type && current_user_can( $type->cap->create_posts ) );
	}

	/**
	 * States of a pattern the user may edit.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response
	 */
	public function get_states( $request ) {
		$ids = array_filter( Pattern_Meta::states( self::original( (string) $request['ref'] ) ), static fn( int $id ): bool => current_user_can( 'edit_post', $id ) );
		return rest_ensure_response( array_values( array_map( array( $this, 'user_item' ), $ids ) ) );
	}

	/**
	 * Creates a state.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_state( $request ) {
		$id = Pattern_Meta::create_state( self::original( (string) $request['ref'] ), (string) $request['state'] );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$response = rest_ensure_response( $this->user_item( $id ) );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( 'wp/v2/blocks/' . $id ) );
		return $response;
	}

	/**
	 * Approves a registered pattern outside the contract for agents, or withdraws the approval.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_review( $request ) {
		$slug   = (string) $request['slug'];
		$review = Foreign_Patterns::save( $slug, (string) $request['status'], (array) $request['composition'], (array) $request['provides'] );
		if ( is_wp_error( $review ) ) {
			return $review;
		}
		return rest_ensure_response(
			array(
				'ref'    => 'pattern:' . $slug,
				'status' => Status::own( 'pattern:' . $slug ),
				'review' => $review,
			)
		);
	}

	/**
	 * Stores the accessibility results of the Lab in _leitvia_lab_checks.axe. They are shown only; the binding check
	 * stays the Playwright suite.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_checks( $request ) {
		$id = (int) $request['id'];
		if ( 'wp_block' !== get_post_type( $id ) ) {
			return new \WP_Error( 'leitvia_studio_no_pattern', __( 'The pattern does not exist.', 'leitvia-studio' ), array( 'status' => 404 ) );
		}
		$axe                      = (array) $request['axe'];
		$checks                   = get_post_meta( $id, '_leitvia_lab_checks', true );
		$checks                   = is_array( $checks ) ? $checks : array();
		$checks['axe']            = $axe;
		$checks['axe_checked_at'] = gmdate( 'c' );
		update_post_meta( $id, '_leitvia_lab_checks', wp_slash( $checks ) );
		return rest_ensure_response( $checks );
	}

	/**
	 * Users who may edit posts see the lab.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	public function get_items_permissions_check( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Signature of WP_REST_Controller.
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Variants need edit rights on the original.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return bool
	 */
	public function create_item_permissions_check( $request ) {
		return current_user_can( 'edit_post', (int) $request['id'] );
	}

	/**
	 * Creates a variant.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		$id = Pattern_Meta::create_variant( (int) $request['id'], (string) $request['state'], (string) $request['title'] );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$response = rest_ensure_response( $this->user_item( $id ) );
		$response->set_status( 201 );
		$response->header( 'Location', rest_url( 'wp/v2/blocks/' . $id ) );
		return $response;
	}

	/**
	 * Theme, add-on and own patterns, filtered, sorted and paged.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response
	 */
	public function get_items( $request ) {
		$search = strtolower( (string) $request['search'] );
		$status = (array) ( $request['status'] ?? array() );
		$source = (string) $request['source'];
		$parent = (int) $request['variant_of'];
		$groups = 'user' !== $source && ! $parent ? $this->theme_items() : array( array(), array() );
		$trash  = (bool) $request['trash'];
		$user   = '' === $source || 'user' === $source || $trash ? $this->user_items( $trash ) : array();
		// The trash holds own patterns only.
		$all     = $parent ? $this->variant_items( $parent ) : ( $trash ? $user : array_merge( $groups[0], $user, $groups[1] ) );
		$used    = (string) $request['used'];
		$in_use  = '' === $used ? array() : Usage_Index::used_refs();
		$items   = array_values(
			array_filter(
				$all,
				static fn( array $item ): bool => ( '' === $search || str_contains( strtolower( $item['title'] . ' ' . $item['ref'] ), $search ) )
					&& ( ! $status || in_array( $item['status'], $status, true ) )
					&& ( '' === $used || ( 'used' === $used ) === isset( $in_use[ $item['ref'] ] ) )
					// Variants are listed by their original; the source filter of the gallery does not apply to them.
					&& ( '' === $source || $parent || $source === $item['source'] || ( 'addon' === $item['source'] && 'addon:' . $item['addon'] === $source ) )
			)
		);
		$sign    = 'asc' === $request['order'] ? 1 : -1;
		$orderby = (string) $request['orderby'];
		// Equal dates sort by title, equal titles by reference, so pages never overlap.
		usort(
			$items,
			static function ( array $a, array $b ) use ( $sign, $orderby ): int {
				$title = array( strtolower( $a['title'] ), $a['ref'] ) <=> array( strtolower( $b['title'] ), $b['ref'] );
				if ( 'title' === $orderby ) {
					return $sign * $title;
				}
				$date = $sign * strcmp( $a['modified'], $b['modified'] );
				return 0 === $date ? $title : $date;
			}
		);

		// Patterns of the same title are told apart in the gallery by their reference.
		$titles   = array_count_values( array_map( static fn( array $item ): string => strtolower( trim( (string) $item['title'] ) ), $all ) );
		$per_page = (int) $request['per_page'];
		$total    = count( $items );
		$page     = array_map(
			static fn( array $item ): array => $item + array( 'same_title' => ( $titles[ strtolower( trim( (string) $item['title'] ) ) ] ?? 0 ) > 1 ),
			array_slice( $items, ( (int) $request['page'] - 1 ) * $per_page, $per_page )
		);
		$response = rest_ensure_response( self::with_pages( $page ) );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $total / $per_page ) );
		return $response;
	}

	/**
	 * Lab items with used_on: the posts of public types that use each one (Usage_Index::pages()).
	 *
	 * @param list<array<string, mixed>> $items Lab items.
	 * @return list<array<string, mixed>>
	 */
	private static function with_pages( array $items ): array {
		$pages = Usage_Index::pages( array_column( $items, 'ref' ) );
		return array_map( static fn( array $item ): array => $item + array( 'used_on' => $pages[ $item['ref'] ] ?? array() ), $items );
	}

	/**
	 * Registered patterns: every pattern of the active theme, hidden ones included, and other patterns shown in the
	 * inserter. Foreign_Patterns::in_theme() tells them apart.
	 *
	 * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>} Patterns of the active theme, then those
	 *         of core, plugins and add-ons.
	 */
	private function theme_items(): array {
		$states = $this->theme_states();
		$items  = array( array(), array() );
		foreach ( \WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
			$in_theme = Foreign_Patterns::in_theme( $pattern );
			if ( ! $in_theme && false === ( $pattern['inserter'] ?? true ) ) {
				continue;
			}
			$ref                          = 'pattern:' . $pattern['name'];
			$contract                     = leitvia_studio_contract()->pattern( $pattern['name'] );
			$dates                        = Pattern_Dates::get( $pattern['name'] );
			$items[ $in_theme ? 0 : 1 ][] = self::labelled(
				array(
					'ref'              => $ref,
					'title'            => (string) $pattern['title'],
					'source'           => $in_theme ? 'theme' : 'addon',
					'addon'            => $in_theme ? '' : self::addon( (string) $pattern['name'] ),
					'categories'       => array_values( (array) ( $pattern['categories'] ?? array() ) ),
					'status'           => Status::own( $ref ),
					'effective_status' => Status::effective( $ref ),
					'version'          => '',
					'replaced_by'      => (string) ( $contract['docs']['replacedBy'] ?? '' ),
					'variant_count'    => 0,
					'state'            => '',
					'checks'           => array( 'tokens' => Token_Lint::result( (string) ( $pattern['content'] ?? '' ) ) ) + ( $states[ $pattern['name'] ]['checks'] ?? array() ),
					'added'            => self::day( $dates['added'] ),
					'modified'         => max( self::day( $dates['updated'] ), $states[ $pattern['name'] ]['modified'] ?? '' ),
					'edit_url'         => '',
					'reviewable'       => Foreign_Patterns::is_foreign_pattern( $pattern ),
					'review'           => Foreign_Patterns::review( (string) $pattern['name'] ),
					'stamp'            => '',
				)
			);
		}
		return $items;
	}

	/**
	 * Slug of the compatible add-on (Studio included) whose namespace the pattern name has, '' for core and other
	 * plugins.
	 *
	 * @param string $name Pattern name.
	 */
	private static function addon( string $name ): string {
		$slug  = strstr( $name, '/', true );
		$addon = false === $slug ? null : ( leitvia_studio()->extensions()->all()[ $slug ] ?? null );
		return $addon && $addon['compatible'] ? $slug : '';
	}

	/**
	 * Add-ons with at least one pattern in the Lab, for the source filter of the gallery.
	 *
	 * @return list<array{value: string, label: string}>
	 */
	public static function addon_sources(): array {
		$slugs = array();
		foreach ( \WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
			if ( false !== ( $pattern['inserter'] ?? true ) && ! Foreign_Patterns::in_theme( $pattern ) ) {
				$slugs[ self::addon( (string) $pattern['name'] ) ] = true;
			}
		}
		$sources = array();
		foreach ( leitvia_studio()->extensions()->all() as $slug => $addon ) {
			if ( isset( $slugs[ $slug ] ) ) {
				$sources[] = array(
					'value' => 'addon:' . $slug,
					'label' => (string) $addon['label'],
				);
			}
		}
		return $sources;
	}

	/**
	 * A day of dates.json in the format of modified, '' for none.
	 *
	 * @param string $day YYYY-MM-DD or ''.
	 */
	private static function day( string $day ): string {
		return '' === $day ? '' : $day . 'T00:00:00+00:00';
	}

	/**
	 * Item with the labels of its statuses, so the Lab shows the words of the server.
	 *
	 * @param array<string, mixed> $item Lab item.
	 * @return array<string, mixed>
	 */
	private static function labelled( array $item ): array {
		return $item + array(
			'status_label'           => Status::label( (string) $item['status'] ),
			'effective_status_label' => Status::label( (string) $item['effective_status'] ),
		);
	}

	/**
	 * Accessibility results and latest change of the states of theme patterns, by pattern slug. The results of all
	 * states are merged; the check date is the oldest one, so one outdated state marks the pattern outdated.
	 *
	 * @return array<string, array{checks: array<string, mixed>, modified: string}>
	 */
	private function theme_states(): array {
		$states  = get_posts(
			array(
				'post_type'      => 'wp_block',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'meta_key'       => '_leitvia_lab_source_pattern', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- States are few; the key exists only on states of theme patterns.
			)
		);
		$by_slug = array();
		foreach ( $states as $state ) {
			$slug     = (string) get_post_meta( $state->ID, '_leitvia_lab_source_pattern', true );
			$entry    = $by_slug[ $slug ] ?? array(
				'checks'   => array(),
				'modified' => '',
			);
			$modified = self::modified( $state->ID );
			if ( $modified > $entry['modified'] ) {
				$entry['modified'] = $modified;
			}
			$checks = get_post_meta( $state->ID, '_leitvia_lab_checks', true );
			if ( is_array( $checks ) && is_array( $checks['axe'] ?? null ) && is_string( $checks['axe_checked_at'] ?? null ) ) {
				$entry['checks']['axe']            = array_merge( $entry['checks']['axe'] ?? array(), $checks['axe'] );
				$entry['checks']['axe_checked_at'] = min( $entry['checks']['axe_checked_at'] ?? $checks['axe_checked_at'], $checks['axe_checked_at'] );
			}
			$by_slug[ $slug ] = $entry;
		}
		return $by_slug;
	}

	/**
	 * Last change of a post as an ISO 8601 date in UTC, comparable with axe_checked_at.
	 *
	 * @param int $id Post ID.
	 */
	private static function modified( int $id ): string {
		return gmdate( 'c', (int) strtotime( get_post_field( 'post_modified_gmt', $id ) . ' UTC' ) );
	}

	/**
	 * Original wp_block patterns the user may edit, those in the trash instead with $trash.
	 *
	 * @param bool $trash Whether to list the trash.
	 * @return list<array<string, mixed>>
	 */
	private function user_items( bool $trash = false ): array {
		// ponytail: loads every pattern and variant at once; move paging into WP_Query when sites reach thousands.
		$query    = array(
			'post_type'      => 'wp_block',
			'post_status'    => $trash ? array( 'trash' ) : array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		);
		$counts   = array();
		$modified = array();
		foreach ( get_posts( array( 'meta_query' => array( array( 'key' => '_leitvia_lab_variant_of', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC' ) ) ) + $query ) as $variant ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One query for all variant counts.
			$original            = (int) get_post_meta( $variant->ID, '_leitvia_lab_variant_of', true );
			$counts[ $original ] = ( $counts[ $original ] ?? 0 ) + 1;
			// The accessibility check of an original covers its states.
			if ( '' !== get_post_meta( $variant->ID, '_leitvia_lab_state', true ) ) {
				$modified[ $original ] = max( $modified[ $original ] ?? '', self::modified( $variant->ID ) );
			}
		}

		$items = array();
		foreach ( get_posts( array( 'meta_query' => Pattern_Meta::originals_query() ) + $query ) as $post ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Variants are left out.
			if ( current_user_can( 'edit_post', $post->ID ) ) {
				$items[] = $this->user_item( $post->ID, $counts[ $post->ID ] ?? 0, $modified[ $post->ID ] ?? '' );
			}
		}
		return $items;
	}

	/**
	 * Variants of one wp_block the user may edit.
	 *
	 * @param int $original ID of the original pattern.
	 * @return list<array<string, mixed>>
	 */
	private function variant_items( int $original ): array {
		$ids = array_filter(
			Pattern_Meta::variants( $original ),
			static fn( int $id ): bool => in_array( get_post_status( $id ), array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) && current_user_can( 'edit_post', $id )
		);
		return array_values( array_map( array( $this, 'user_item' ), $ids ) );
	}

	/**
	 * One wp_block as a lab item.
	 *
	 * @param int    $id            Post ID.
	 * @param int    $variant_count Number of variants.
	 * @param string $modified      Latest change of its states, '' for none.
	 * @return array<string, mixed>
	 */
	private function user_item( int $id, int $variant_count = 0, string $modified = '' ): array {
		$ref   = 'block:' . $id;
		$terms = wp_get_object_terms( $id, 'wp_pattern_category', array( 'fields' => 'slugs' ) );
		return self::labelled(
			array(
				'ref'              => $ref,
				'title'            => get_the_title( $id ),
				'source'           => 'user',
				'categories'       => is_array( $terms ) ? $terms : array(),
				'status'           => Status::own( $ref ),
				'effective_status' => Status::effective( $ref ),
				'version'          => (string) get_post_meta( $id, '_leitvia_lab_version', true ),
				'replaced_by'      => (string) get_post_meta( $id, '_leitvia_lab_replaced_by', true ),
				'variant_count'    => $variant_count,
				'state'            => (string) get_post_meta( $id, '_leitvia_lab_state', true ),
				'checks'           => (array) get_post_meta( $id, '_leitvia_lab_checks', true ),
				// Drafts that were never published have no GMT date (0000-00-00).
				'added'            => str_starts_with( (string) get_post_field( 'post_date_gmt', $id ), '0000' ) ? '' : gmdate( 'c', (int) strtotime( get_post_field( 'post_date_gmt', $id ) . ' UTC' ) ),
				'modified'         => max( self::modified( $id ), $modified ),
				'edit_url'         => (string) get_edit_post_link( $id, 'raw' ),
				'reviewable'       => false,
				'review'           => null,
				// What the Lab showed; an approval of a pattern changed since then is refused (Approval::approve()).
				'stamp'            => Approval::stamp( $id ),
				'trashed'          => 'trash' === get_post_status( $id ),
			)
		);
	}

	/**
	 * Query parameters of the collection.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_collection_params() {
		$params               = parent::get_collection_params();
		$params['status']     = array(
			'description' => __( 'Limit to patterns with one of these own statuses.', 'leitvia-studio' ),
			'type'        => 'array',
			'items'       => Pattern_Meta::schema()['_leitvia_lab_status'],
			'default'     => array(),
		);
		$params['source']     = array(
			'description' => __( 'Limit to patterns of the active theme (theme), of core, plugins and add-ons (addon), of one Leitvia add-on (addon:<slug>, addon: for core and other plugins) or to own patterns (user).', 'leitvia-studio' ),
			'type'        => 'string',
			'pattern'     => '^(theme|addon|user|addon:[a-z0-9-]*)?$',
			'default'     => '',
		);
		$params['orderby']    = array(
			'description' => __( 'Sort by the latest change or by title; equal values sort by title.', 'leitvia-studio' ),
			'type'        => 'string',
			'enum'        => array( 'modified', 'title' ),
			'default'     => 'modified',
		);
		$params['order']      = array(
			'description' => __( 'Sort direction.', 'leitvia-studio' ),
			'type'        => 'string',
			'enum'        => array( 'asc', 'desc' ),
			'default'     => 'desc',
		);
		$params['variant_of'] = array(
			'description' => __( 'List the variants of this wp_block instead of the patterns.', 'leitvia-studio' ),
			'type'        => 'integer',
			'minimum'     => 0,
			'default'     => 0,
		);
		$params['trash']      = array(
			'description' => __( 'List the own patterns in the trash instead.', 'leitvia-studio' ),
			'type'        => 'boolean',
			'default'     => false,
		);
		$params['used']       = array(
			'description' => __( 'Limit to patterns that posts or templates use (used) or that nothing uses (unused).', 'leitvia-studio' ),
			'type'        => 'string',
			'enum'        => array( '', 'used', 'unused' ),
			'default'     => '',
		);
		unset( $params['context'] );
		return $params;
	}

	/**
	 * Schema of a pattern file as export answers and import takes it; a variant in leitvia.variants has the same form.
	 *
	 * @return array<string, mixed>
	 */
	public static function file_schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'leitvia-studio-pattern-file',
			'type'       => 'object',
			'properties' => array(
				'__file'     => array(
					'description' => __( 'wp_block for a pattern file.', 'leitvia-studio' ),
					'type'        => 'string',
				),
				'title'      => array( 'type' => 'string' ),
				'content'    => array(
					'description' => __( 'Block markup of the pattern.', 'leitvia-studio' ),
					'type'        => 'string',
				),
				'syncStatus' => array( 'type' => 'string' ),
				'leitvia'    => array(
					'description' => __( 'Lab metadata, categories and variants of the pattern.', 'leitvia-studio' ),
					'type'        => 'object',
				),
			),
		);
	}

	/**
	 * Schema of the answer of /patterns/<id>/checks: every stored result of the pattern, axe with the time of its run.
	 *
	 * @return array<string, mixed>
	 */
	public static function checks_schema(): array {
		return array(
			'$schema' => 'http://json-schema.org/draft-04/schema#',
			'title'   => 'leitvia-studio-pattern-checks',
		) + array_diff_key( Pattern_Meta::schema()['_leitvia_lab_checks'], array( 'default' => true ) );
	}

	/**
	 * Schema of the answer of /patterns/reviews.
	 *
	 * @return array<string, mixed>
	 */
	public static function review_schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'leitvia-studio-pattern-review',
			'type'       => 'object',
			'properties' => array(
				'ref'    => array(
					'description' => __( 'pattern:<slug> of the registered pattern.', 'leitvia-studio' ),
					'type'        => 'string',
					'readonly'    => true,
				),
				'status' => array(
					'description' => __( 'Own status of the pattern after the review: approved or unreviewed.', 'leitvia-studio' ),
					'type'        => 'string',
					'readonly'    => true,
				),
				'review' => array(
					'description' => __( 'The stored approval with composition and provides, null after a withdrawal.', 'leitvia-studio' ),
					'type'        => array( 'object', 'null' ),
					'readonly'    => true,
				),
			),
		);
	}

	/**
	 * Schema of the answer of /patterns/<id>/annotations.
	 *
	 * @return array<string, mixed>
	 */
	public static function annotations_schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'leitvia-studio-pattern-annotations',
			'type'       => 'object',
			'properties' => array(
				'names'       => array(
					'description' => __( 'Names the blocks of the pattern got with Rename in the editor; annotations point to them.', 'leitvia-studio' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'readonly'    => true,
				),
				'annotations' => array(
					'description' => __( 'Annotations with number, target, text and whether the target is gone.', 'leitvia-studio' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'object' ),
					'readonly'    => true,
				),
			),
		);
	}

	/**
	 * Schema of the answer of /usage.
	 *
	 * @return array<string, mixed>
	 */
	public static function usage_schema(): array {
		$list = array(
			'type'     => 'array',
			'items'    => array( 'type' => 'object' ),
			'readonly' => true,
		);
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'leitvia-studio-pattern-usage',
			'type'       => 'object',
			'properties' => array(
				'used_by'      => array( 'description' => __( 'Posts that use the pattern, with id, type, title, status, edit link, address at the section and the links and images their copy of the pattern changed (differs).', 'leitvia-studio' ) ) + $list,
				'used_by_more' => array(
					'description' => __( 'Whether more posts use the pattern than the list shows.', 'leitvia-studio' ),
					'type'        => 'boolean',
					'readonly'    => true,
				),
				'uses'         => array( 'description' => __( 'Patterns the pattern uses, with reference, title, status and replacement.', 'leitvia-studio' ) ) + $list,
				'index_built'  => array(
					'description' => __( 'Whether every post went through the usage index once.', 'leitvia-studio' ),
					'type'        => 'boolean',
					'readonly'    => true,
				),
			),
		);
	}

	/**
	 * Schema of the answer of /patterns/approve.
	 *
	 * @return array<string, mixed>
	 */
	public static function approve_schema(): array {
		$list = array(
			'type'     => 'array',
			'readonly' => true,
		);
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'leitvia-studio-pattern-approval',
			'type'       => 'object',
			'properties' => array(
				'approved' => array(
					'description' => __( 'References of the patterns that are approved now.', 'leitvia-studio' ),
					'items'       => array( 'type' => 'string' ),
				) + $list,
				'changed'  => array(
					'description' => __( 'References of the patterns that changed since they were chosen; they stay as they are.', 'leitvia-studio' ),
					'items'       => array( 'type' => 'string' ),
				) + $list,
				'failed'   => array(
					'description' => __( 'Patterns that could not be approved, with ref and message.', 'leitvia-studio' ),
					'items'       => array( 'type' => 'object' ),
				) + $list,
				'items'    => array(
					'description' => __( 'Current Lab items of the approved and the changed patterns.', 'leitvia-studio' ),
					'items'       => array( 'type' => 'object' ),
				) + $list,
			),
		);
	}

	/**
	 * Schema of the answer of /patterns/status.
	 *
	 * @return array<string, mixed>
	 */
	public static function status_schema(): array {
		$list = array(
			'type'     => 'array',
			'readonly' => true,
		);
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'leitvia-studio-pattern-status',
			'type'       => 'object',
			'properties' => array(
				'done'   => array(
					'description' => __( 'References of the patterns the action applies to now.', 'leitvia-studio' ),
					'items'       => array( 'type' => 'string' ),
				) + $list,
				'failed' => array(
					'description' => __( 'Patterns the action did not apply to, with ref, message and the posts that use them.', 'leitvia-studio' ),
					'items'       => array( 'type' => 'object' ),
				) + $list,
				'items'  => array(
					'description' => __( 'Current Lab items of the changed patterns that stay out of the trash.', 'leitvia-studio' ),
					'items'       => array( 'type' => 'object' ),
				) + $list,
			),
		);
	}

	/**
	 * Schema of the answer of /usage/reindex, one batch.
	 *
	 * @return array<string, mixed>
	 */
	public static function reindex_schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'leitvia-studio-usage-reindex',
			'type'       => 'object',
			'properties' => array(
				'done' => array(
					'description' => __( 'Whether this was the last batch.', 'leitvia-studio' ),
					'type'        => 'boolean',
					'readonly'    => true,
				),
				'next' => array(
					'description' => __( 'Last post ID of this batch, the value of after for the next one.', 'leitvia-studio' ),
					'type'        => 'integer',
					'readonly'    => true,
				),
			),
		);
	}

	/**
	 * Schema of one item.
	 *
	 * @return array<string, mixed>
	 */
	public function get_item_schema() {
		if ( ! $this->schema ) {
			$meta         = Pattern_Meta::schema();
			$string       = array(
				'type'     => 'string',
				'readonly' => true,
			);
			$this->schema = array(
				'$schema'    => 'http://json-schema.org/draft-04/schema#',
				'title'      => 'leitvia-studio-pattern',
				'type'       => 'object',
				'properties' => array(
					'ref'                    => array( 'description' => __( 'block:<ID> or pattern:<slug>.', 'leitvia-studio' ) ) + $string,
					'title'                  => $string,
					'source'                 => array(
						'description' => __( 'theme: active theme, addon: core, plugins and add-ons, user: own wp_block pattern.', 'leitvia-studio' ),
						'enum'        => array( 'theme', 'addon', 'user' ),
					) + $string,
					'addon'                  => array( 'description' => __( 'For source addon: slug of the Leitvia add-on whose pattern it is (leitvia-studio for Studio), empty for core and other plugins.', 'leitvia-studio' ) ) + $string,
					'categories'             => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
						'readonly' => true,
					),
					'status'                 => array( 'enum' => array_merge( $meta['_leitvia_lab_status']['enum'], array( 'unreviewed' ) ) ) + $string,
					'effective_status'       => array( 'enum' => array_merge( $meta['_leitvia_lab_status']['enum'], array( 'unreviewed' ) ) ) + $string,
					'status_label'           => $string,
					'effective_status_label' => $string,
					'version'                => $string,
					'replaced_by'            => $string,
					'variant_count'          => array(
						'type'     => 'integer',
						'readonly' => true,
					),
					'state'                  => array( 'enum' => $meta['_leitvia_lab_state']['enum'] ) + $string,
					'checks'                 => array( 'readonly' => true ) + $meta['_leitvia_lab_checks'],
					'added'                  => array( 'description' => __( 'When the pattern was added, ISO 8601 in UTC, empty when unknown. Registered patterns take the day from patterns/dates.json.', 'leitvia-studio' ) ) + $string,
					'modified'               => array( 'description' => __( 'Latest change of the pattern file, the pattern and its states, ISO 8601 in UTC, empty when unknown. Accessibility results older than this are outdated.', 'leitvia-studio' ) ) + $string,
					'edit_url'               => $string,
					'reviewable'             => array(
						'description' => __( 'Whether the pattern is registered without an entry in the design contract and needs an approval before agents use it.', 'leitvia-studio' ),
						'type'        => 'boolean',
						'readonly'    => true,
					),
					'review'                 => array(
						'description' => __( 'Approval of such a pattern: status, composition, provides and its date; null without one.', 'leitvia-studio' ),
						'type'        => array( 'object', 'null' ),
						'readonly'    => true,
					),
					'stamp'                  => array( 'description' => __( 'Stamp of an own pattern as listed, sent back with an approval; empty for registered patterns.', 'leitvia-studio' ) ) + $string,
					'same_title'             => array(
						'description' => __( 'Whether another pattern has the same title.', 'leitvia-studio' ),
						'type'        => 'boolean',
						'readonly'    => true,
					),
					'used_on'                => array(
						'description' => __( 'Posts of public types that use the pattern, with id, title and address.', 'leitvia-studio' ),
						'type'        => 'array',
						'items'       => array( 'type' => 'object' ),
						'readonly'    => true,
					),
				),
			);
		}
		return $this->add_additional_fields_schema( $this->schema );
	}
}
