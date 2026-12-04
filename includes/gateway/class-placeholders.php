<?php
/**
 * Company data as placeholders in recipe texts, see Recipes::run().
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

use LeitviaStudio\Settings\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * A recipe text names company data as {organization_name}, {organization_street} and so on: the site title and the
 * fields organization_* of the business settings. Filling replaces a placeholder by its value, an empty one by the
 * label of the field in square brackets, so the page shows what is still missing. Unknown placeholders stay as they are.
 */
final class Placeholders {

	/**
	 * Values by placeholder name: organization_name (the site title) and every organization_* field of the business
	 * settings as text, lists joined with a comma.
	 *
	 * @return array<string, string>
	 */
	public static function values(): array {
		$values = array( 'organization_name' => trim( (string) get_option( 'blogname' ) ) );
		foreach ( array_keys( self::labels() ) as $name ) {
			if ( 'organization_name' === $name ) {
				continue;
			}
			$value = Registry::get( 'business', $name );
			if ( is_array( $value ) ) {
				$flat = array();
				array_walk_recursive(
					$value,
					static function ( $item ) use ( &$flat ): void {
						if ( is_scalar( $item ) && '' !== (string) $item ) {
							$flat[] = (string) $item;
						}
					}
				);
				$value = implode( ', ', $flat );
			}
			$values[ $name ] = trim( (string) $value );
		}
		return $values;
	}

	/**
	 * Replaces {name} in a text.
	 *
	 * @param string                     $text   Text with placeholders.
	 * @param array<string, string>      $values Values by name, see values().
	 * @param bool                       $mark   Wrap each one in a span with data-leitvia-field for the live preview.
	 * @param array<string, string>|null $labels Labels, see labels(); null computes them, pass them for many texts.
	 */
	public static function fill( string $text, array $values, bool $mark = false, ?array $labels = null ): string {
		$labels ??= self::labels();
		return (string) preg_replace_callback(
			'/\{(organization_[a-z_]+)\}/',
			static function ( array $found ) use ( $values, $labels, $mark ): string {
				$name = $found[1];
				if ( ! isset( $labels[ $name ] ) ) {
					return $found[0];
				}
				$value = (string) ( $values[ $name ] ?? '' );
				$shown = '' !== $value ? $value : '[' . $labels[ $name ] . ']';
				return $mark ? '<span data-leitvia-field="' . esc_attr( $name ) . '">' . esc_html( $shown ) . '</span>' : $shown;
			},
			$text
		);
	}

	/**
	 * Labels by placeholder name, in the language of the site. The registry holds the labels in the language of the
	 * request, so the fields of Studio are read again from their section file in the language of the site.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return self::in_site_locale(
			static function (): array {
				$labels = array( 'organization_name' => __( 'Company name', 'leitvia-studio' ) );
				$own    = (array) ( ( require dirname( __DIR__ ) . '/settings/sections/business.php' )['fields'] ?? array() );
				foreach ( (array) ( Registry::sections()['business']['fields'] ?? array() ) as $name => $field ) {
					if ( str_starts_with( (string) $name, 'organization_' ) ) {
						$labels[ $name ] = (string) ( $own[ $name ]['label'] ?? $field['label'] );
					}
				}
				return $labels;
			}
		);
	}

	/**
	 * Runs a callback in the language of the site (get_locale()), not the one of the person: recipe texts and
	 * placeholder labels are content of the site.
	 *
	 * @param callable $run Callback.
	 * @return mixed What the callback returns.
	 */
	public static function in_site_locale( callable $run ) {
		$switched = switch_to_locale( get_locale() );
		try {
			return $run();
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}
}
