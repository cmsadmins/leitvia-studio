<?php
/**
 * Mode of the settings per user.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Each user picks the simple or the expert view of the settings; without a choice the site default applies.
 */
final class Mode {

	/**
	 * User meta key.
	 */
	public const META = 'leitvia_studio_mode';

	/**
	 * Registers the user meta, so a user can write it for themselves through POST /wp/v2/users/me.
	 */
	public static function register(): void {
		register_meta(
			'user',
			self::META,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => array(
					'schema' => array(
						'type' => 'string',
						'enum' => array( 'simple', 'expert' ),
					),
				),
				'sanitize_callback' => static fn( $value ): string => in_array( $value, array( 'simple', 'expert' ), true ) ? $value : '',
				'auth_callback'     => static fn( $allowed, $key, $user_id ): bool => current_user_can( 'edit_user', (int) $user_id ),
			)
		);
	}

	/**
	 * The mode of a user: their choice, else the default mode of the site.
	 *
	 * @param int $user_id User ID.
	 * @return string simple or expert.
	 */
	public static function for_user( int $user_id ): string {
		$mode = get_user_meta( $user_id, self::META, true );
		return in_array( $mode, array( 'simple', 'expert' ), true ) ? $mode : (string) leitvia_setting( 'general.default_mode' );
	}
}
