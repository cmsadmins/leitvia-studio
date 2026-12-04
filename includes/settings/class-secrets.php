<?php
/**
 * Secret fields of the settings register.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A secret field is never sent over REST: reading gives only whether it is set and its last four characters.
 */
final class Secrets {

	/**
	 * Values shorter than this show no last characters.
	 */
	private const MIN_LENGTH = 8;

	/**
	 * JSON schema of a secret field for REST: the read shape for GET, a string or null for writing.
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		return array(
			'type'                 => array( 'string', 'object', 'null' ),
			'properties'           => array(
				'set'   => array( 'type' => 'boolean' ),
				'last4' => array( 'type' => 'string' ),
			),
			'additionalProperties' => false,
		);
	}

	/**
	 * What REST shows of a secret.
	 *
	 * @param string $value Stored secret, empty when none.
	 * @return array{set: bool, last4: string}
	 */
	public static function mask( string $value ): array {
		return array(
			'set'   => '' !== $value,
			'last4' => mb_strlen( $value ) >= self::MIN_LENGTH ? mb_substr( $value, -4 ) : '',
		);
	}

	/**
	 * Replaces the secrets of an option by their masks and removes its internal keys. Runs on rest_pre_get_setting.
	 *
	 * @param mixed  $result Value another filter already gave.
	 * @param string $name   Option name.
	 * @return mixed Null for an option without secrets, so core reads it.
	 */
	public static function pre_get( $result, $name ) {
		if ( null !== $result ) {
			return $result;
		}
		$secrets  = array();
		$internal = Registry::internal( (string) $name );
		foreach ( Registry::sections() as $section ) {
			if ( $section['option'] === $name ) {
				$secrets += array_filter( $section['fields'], static fn( array $field ): bool => 'secret' === $field['type'] );
			}
		}
		if ( ! $secrets && ! $internal ) {
			return null;
		}
		$value = get_option( $name, array() );
		// Internal keys would make the closed schema reject the stored value.
		$value = array_diff_key( is_array( $value ) ? $value : array(), array_flip( $internal ) );
		foreach ( $secrets as $field => $args ) {
			$value[ $field ] = self::mask( Field::decode( $args, $value[ $field ] ?? null ) );
		}
		return $value;
	}
}
