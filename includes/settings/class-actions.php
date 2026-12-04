<?php
/**
 * Actions of settings sections.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the actions a section names (argument `actions`), such as checking a connection now, through one REST route; the
 * screen shows them as buttons under the section, a section with a component runs them from its own buttons.
 */
final class Actions {

	/**
	 * Registers POST /leitvia-studio/v1/settings/<section>/actions/<action>. Runs on rest_api_init.
	 */
	public static function register_routes(): void {
		register_rest_route(
			'leitvia-studio/v1',
			'/settings/(?P<section>[a-z0-9_-]+)/actions/(?P<action>[a-z0-9_-]+)',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'run' ),
					// An unknown action needs manage_options as well, so only administrators learn that it does not exist.
					'permission_callback' => static fn( \WP_REST_Request $request ): bool => current_user_can( (string) ( self::find( $request )['cap'] ?? 'manage_options' ) )
							&& current_user_can( (string) ( Registry::sections()[ (string) $request['section'] ]['cap'] ?? 'manage_options' ) ),
				),
				'schema' => static fn(): array => array(
					'$schema'    => 'http://json-schema.org/draft-04/schema#',
					'title'      => 'leitvia-studio-settings-action',
					'type'       => 'object',
					'properties' => array(
						'message'     => array(
							'description' => __( 'Message of the action for the screen.', 'leitvia-studio' ),
							'type'        => 'string',
							'readonly'    => true,
						),
						'values'      => array(
							'description' => __( 'Stored values of the section after the action.', 'leitvia-studio' ),
							'type'        => 'object',
							'readonly'    => true,
						),
						'description' => array(
							'description' => __( 'New description of the section, only when a function builds it.', 'leitvia-studio' ),
							'type'        => 'string',
							'readonly'    => true,
						),
						'data'        => array(
							'description' => __( 'Data the action returns for the component of the section.', 'leitvia-studio' ),
							'readonly'    => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Runs the action with the JSON body of the request as its input and answers with its message, the stored values
	 * of the section afterwards, its description when a callable builds it, and, when the callback returns them, its
	 * data (for the component of the section).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function run( \WP_REST_Request $request ) {
		$action = self::find( $request );
		if ( null === $action ) {
			return new \WP_Error( 'leitvia_settings_unknown_action', __( 'This action does not exist.', 'leitvia-studio' ), array( 'status' => 404 ) );
		}
		// Without a JSON body core gives null.
		$result = call_user_func( $action['callback'], wp_parse_args( $request->get_json_params() ) );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			if ( ! isset( $data['status'] ) ) {
				$result->add_data( array( 'status' => 400 ) + ( is_array( $data ) ? $data : array() ) );
			}
			return $result;
		}
		$id = (string) $request['section'];
		return new \WP_REST_Response(
			array(
				'message' => (string) ( is_array( $result ) ? $result['message'] ?? '' : '' ),
				'values'  => Registry::screen_values( $id ),
			)
			// Only a description built by a callable can change through the action.
			+ ( Registry::built_description( $id ) ? array( 'description' => Registry::description( $id ) ) : array() )
			+ ( is_array( $result ) && array_key_exists( 'data', $result ) ? array( 'data' => $result['data'] ) : array() )
		);
	}

	/**
	 * The action the request names, or null.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>|null
	 */
	private static function find( \WP_REST_Request $request ): ?array {
		return Registry::action( (string) $request['section'], (string) $request['action'] );
	}
}
