<?php
/**
 * One field of a settings section.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes the arguments of a field and derives its JSON schema and its sanitizing from the type.
 */
final class Field {

	/**
	 * Field types a section may use; object is a map of keys to values, which its own sanitize and a control describe.
	 */
	public const TYPES = array( 'string', 'boolean', 'integer', 'number', 'array', 'object', 'enum', 'secret', 'media', 'color' );

	/**
	 * A color as #rrggbb, as JSON Schema pattern (no delimiters).
	 */
	public const COLOR = '^#[0-9a-fA-F]{6}$';

	/**
	 * JSON Schema keywords a field may add to the schema of its type with the argument `schema`.
	 */
	public const LIMITS = array( 'pattern', 'minLength', 'maxLength', 'minimum', 'maximum', 'format' );

	/**
	 * Steps of the setup wizard a field may belong to with the argument `wizard`; true means the company step.
	 */
	public const WIZARD_STEPS = array( 'look', 'identity', 'company', 'pages' );

	/**
	 * The arguments of a field with their defaults; `auto` is kept only when the section gives it, as any value,
	 * false and null included, may be the automatic one. `wizard` becomes the step name or '' (see WIZARD_STEPS).
	 *
	 * @param array<string, mixed> $args Field arguments.
	 * @return array<string, mixed>|null Normalized field, or null for an unknown type.
	 */
	public static function normalize( array $args ): ?array {
		$field = array_merge(
			array(
				'type'     => 'string',
				'default'  => null,
				'label'    => '',
				'help'     => '',
				'doc'      => '',
				'level'    => 'basic',
				'wizard'   => false,
				'keywords' => array(),
				'enum'     => array(),
				'labels'   => array(),
				'items'    => array(),
				'sanitize' => null,
				'encode'   => null,
				'decode'   => null,
				'control'  => null,
				'display'  => null,
				'schema'   => array(),
			),
			$args
		);
		if ( ! in_array( $field['type'], self::TYPES, true ) ) {
			return null;
		}
		$step = true === $field['wizard'] ? 'company' : $field['wizard'];
		if ( false !== $step && ! in_array( $step, self::WIZARD_STEPS, true ) ) {
			_doing_it_wrong( __METHOD__, esc_html( 'The wizard argument of a field is false, true or one of: ' . implode( ', ', self::WIZARD_STEPS ) . '.' ), '1.0.0' );
		}
		$field['wizard'] = is_string( $step ) && in_array( $step, self::WIZARD_STEPS, true ) ? $step : '';
		return $field;
	}

	/**
	 * JSON schema of the value of a field, for register_setting() and validation, with the limits of its argument
	 * `schema` (LIMITS).
	 *
	 * @param array<string, mixed> $field Normalized field.
	 * @return array<string, mixed>
	 */
	public static function schema( array $field ): array {
		$schema = match ( $field['type'] ) {
			'secret' => array( 'type' => 'string' ),
			'media'  => array(
				'type'    => 'integer',
				'minimum' => 0,
			),
			'color'  => array(
				'type'    => 'string',
				'pattern' => self::COLOR,
			),
			'enum'   => array(
				'type' => 'string',
				'enum' => array_values( $field['enum'] ),
			),
			'array'  => array(
				'type'  => 'array',
				'items' => $field['items'] ? $field['items'] : array( 'type' => 'string' ),
			),
			// Any keys: core sets additionalProperties to false on an object of a setting that names none.
			'object' => array(
				'type'                 => 'object',
				'additionalProperties' => true,
			),
			default  => array( 'type' => $field['type'] ),
		};
		return array( 'default' => $field['default'] ) + $schema + array_intersect_key( (array) $field['schema'], array_flip( self::LIMITS ) );
	}

	/**
	 * The plain text of a stored secret: through the field's `decode` when it has one.
	 *
	 * @param array<string, mixed> $field  Normalized field.
	 * @param mixed                $stored Stored value.
	 */
	public static function decode( array $field, $stored ): string {
		$stored = is_string( $stored ) ? $stored : '';
		return '' !== $stored && is_callable( $field['decode'] ) ? (string) call_user_func( $field['decode'], $stored ) : $stored;
	}

	/**
	 * The value cleaned by the field's own sanitize function, else against its schema, or null when it is not valid.
	 * Texts lose their tags, also inside lists and objects; a secret keeps every character but control characters.
	 *
	 * @param array<string, mixed> $field Normalized field.
	 * @param mixed                $value Submitted value.
	 */
	public static function sanitize( array $field, $value ): mixed {
		if ( is_callable( $field['sanitize'] ) ) {
			return call_user_func( $field['sanitize'], $value );
		}
		$schema = self::schema( $field );
		if ( is_wp_error( rest_validate_value_from_schema( $value, $schema ) ) ) {
			return null;
		}
		$value = rest_sanitize_value_from_schema( $value, $schema );
		// An object without a sanitize of its own keeps keys as sanitize_key() leaves them.
		if ( 'object' === $field['type'] && is_array( $value ) ) {
			$value = array_combine( array_map( static fn( $key ): string => sanitize_key( (string) $key ), array_keys( $value ) ), $value );
		}
		// sanitize_text_field() would change a key: it drops %xx sequences and cuts at <.
		return 'secret' === $field['type'] ? (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $value ) : self::texts( $value, $schema );
	}

	/**
	 * The value with sanitize_text_field() on every string its schema names, in lists and object properties too.
	 *
	 * @param mixed                $value  Value valid by the schema.
	 * @param array<string, mixed> $schema JSON schema of the value.
	 */
	private static function texts( $value, array $schema ): mixed {
		if ( is_string( $value ) ) {
			return sanitize_text_field( $value );
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		foreach ( $value as $key => $item ) {
			$item_schema   = 'array' === ( $schema['type'] ?? '' ) ? ( $schema['items'] ?? array() ) : ( $schema['properties'][ $key ] ?? array() );
			$value[ $key ] = self::texts( $item, (array) $item_schema );
		}
		return $value;
	}
}
