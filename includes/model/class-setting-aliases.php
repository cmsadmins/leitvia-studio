<?php
/**
 * Old keys of renamed site settings.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Model;

defined( 'ABSPATH' ) || exit;

/**
 * A setting of the content model may name its earlier keys in renamedFrom. Bindings, content checks, the editor and
 * writes resolve an old key to the new one, and the value of the old option is copied once to the new option, which
 * keeps pages saved with the old key showing their value. The old option stays.
 */
final class Setting_Aliases {

	/**
	 * Option with the hash of the aliases the last migration ran for.
	 */
	public const VERSION_OPTION = 'leitvia_studio_settings_version';

	/**
	 * Old key => new key, from renamedFrom of the declared settings and the filter leitvia_studio_setting_aliases.
	 *
	 * @param array<string, mixed>|null $model Declaration to read, the current one by default.
	 * @return array<string, string>
	 */
	public static function map( ?array $model = null ): array {
		$map = array();
		foreach ( (array) ( ( $model ?? Model::current() )['settings'] ?? array() ) as $key => $setting ) {
			foreach ( (array) ( $setting['renamedFrom'] ?? array() ) as $old ) {
				$map[ (string) $old ] = (string) $key;
			}
		}
		/**
		 * Filters the old keys of renamed site settings, for add-ons that rename a setting outside the content model.
		 *
		 * @param array<string, string> $map Old key => new key.
		 */
		$map = (array) apply_filters( 'leitvia_studio_setting_aliases', $map );
		return array_filter( $map, static fn( $to, $from ): bool => '' !== $to && (string) $from !== $to, ARRAY_FILTER_USE_BOTH );
	}

	/**
	 * The current key of a setting: the new key for an old one, any other key unchanged.
	 *
	 * @param string                    $key   Setting key.
	 * @param array<string, mixed>|null $model Declaration to read, the current one by default.
	 */
	public static function resolve( string $key, ?array $model = null ): string {
		return self::map( $model )[ $key ] ?? $key;
	}

	/**
	 * Copies the value of each old option to its new option while the new option does not exist. With several old keys
	 * for one new key the first one with a value wins.
	 *
	 * @return int Number of copied options.
	 */
	public static function migrate(): int {
		$copied = 0;
		foreach ( self::map() as $old => $new ) {
			$value = get_option( Registrar::SETTING_PREFIX . $old, null );
			if ( null !== $value && null === get_option( Registrar::SETTING_PREFIX . $new, null ) ) {
				add_option( Registrar::SETTING_PREFIX . $new, $value );
				++$copied;
			}
		}
		return $copied;
	}

	/**
	 * Migrates when the aliases changed since the last run, for example the first load after an update. Runs on init,
	 * priority 8, after Building_Blocks::refresh() stored the renamed settings of the blocks.
	 */
	public static function maybe_migrate(): void {
		$version = md5( (string) wp_json_encode( self::map() ) );
		if ( get_option( self::VERSION_OPTION ) !== $version ) {
			self::migrate();
			update_option( self::VERSION_OPTION, $version, true );
		}
	}
}
