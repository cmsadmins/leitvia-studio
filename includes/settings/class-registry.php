<?php
/**
 * The settings register.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Sections of settings (tabs of the Settings screen) with their fields. Each option of a section is registered for
 * /wp/v2/settings with a closed schema. Only keys someone set are stored; reading gives the stored value, else the
 * field's `auto`, else its default. Sections may share an option as long as their field names differ.
 */
final class Registry {

	/**
	 * Group of every option of the register.
	 */
	public const GROUP = 'leitvia_settings';

	/**
	 * Normalized sections by ID.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $sections = array();

	/**
	 * Whether register_all() ran; later sections come too late for the options.
	 *
	 * @var bool
	 */
	private static bool $closed = false;

	/**
	 * Section ID by option and field name, built on the first section_of() after a change of the sections.
	 *
	 * @var array<string, array<string, string>>|null
	 */
	private static ?array $owners = null;

	/**
	 * Whether sanitize() replaces the stored value instead of merging into it, see replace().
	 *
	 * @var bool
	 */
	private static bool $replacing = false;

	/**
	 * Last result of sanitize() by option, for options with encoded secrets: update_option() on a new option sanitizes
	 * twice (add_option() again), which must not encode twice.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $last = array();

	/**
	 * Adds a section. Runs before init 20; a later call, a section without option (unless it is a component without
	 * fields, which stores through routes of its own) and a section whose field names overlap those of another section
	 * on the same option are refused with _doing_it_wrong().
	 *
	 * @param string               $id   Section ID, such as privacy.
	 * @param array<string, mixed> $args Section arguments, see leitvia_studio_register_settings_section().
	 */
	public static function register_section( string $id, array $args ): void {
		$error = '';
		if ( self::$closed ) {
			$error = 'registered after init 20';
		} elseif ( ! is_string( $args['option'] ?? '' ) || ( empty( $args['option'] ) && ( empty( $args['component'] ) || ! empty( $args['fields'] ) ) ) ) {
			$error = 'no option';
		}
		$section = array_merge(
			array(
				'title'       => '',
				'intro'       => '',
				// Notes above the fields, such as privacy notes; links and strong only (description_html()). A callable
				// returning the text builds it when the screen or an action asks, such as a state that an action changes.
				'description' => '',
				'option'      => '',
				'order'       => 10,
				// Only who sees the section; saving through /wp/v2/settings always needs manage_options.
				'cap'         => 'manage_options',
				'doc'         => '',
				'fields'      => array(),
				'component'   => null,
				'on_save'     => null,
				'validate'    => null,
				'actions'     => array(),
				// Stored keys without a field (runtime state): sanitize() passes them through, REST and the screen never see them.
				'internal'    => array(),
			),
			$args
		);
		$fields = array();
		foreach ( (array) $section['fields'] as $name => $field ) {
			$field = Field::normalize( (array) $field );
			if ( null === $field ) {
				$error = sprintf( 'field "%s" has an unknown type', $name );
				break;
			}
			if ( 'secret' !== $field['type'] && ( $field['encode'] || $field['decode'] ) ) {
				_doing_it_wrong( __METHOD__, esc_html( sprintf( 'Settings section "%s": encode and decode are only for secret fields, ignored for "%s"', $id, $name ) ), '1.3.68' );
				$field['encode'] = null;
				$field['decode'] = null;
			}
			$fields[ $name ] = $field;
		}
		foreach ( (array) $section['actions'] as $name => $action ) {
			if ( ! $error && ( ! preg_match( '/^[a-z0-9_-]+$/', (string) $name ) || empty( $action['label'] ) || ! is_callable( $action['callback'] ?? null ) ) ) {
				$error = sprintf( 'action "%s" needs an ID of a-z, 0-9, _ and -, a label and a callback', $name );
			}
		}
		$section['internal'] = array_values( array_unique( array_map( 'strval', (array) $section['internal'] ) ) );
		if ( ! $error && array_intersect( $section['internal'], array_map( 'strval', array_keys( $fields ) ) ) ) {
			$error = 'internal keys overlap field names';
		}
		foreach ( self::$sections as $other_id => $other ) {
			if ( ! $error && $other_id !== $id && $other['option'] === $section['option'] && array_intersect_key( $other['fields'], $fields ) ) {
				$error = sprintf( 'field names overlap section "%s" on option %s', $other_id, $section['option'] );
			}
			if ( ! $error && $other_id !== $id && $other['option'] === $section['option'] && ( array_intersect( $other['internal'], array_map( 'strval', array_keys( $fields ) ) ) || array_intersect( $section['internal'], array_map( 'strval', array_keys( $other['fields'] ) ) ) ) ) {
				$error = sprintf( 'internal keys overlap fields of section "%s" on option %s', $other_id, $section['option'] );
			}
		}
		if ( $error ) {
			_doing_it_wrong( __METHOD__, esc_html( sprintf( 'Settings section "%s": %s', $id, $error ) ), '1.3.68' );
			return;
		}
		$section['fields']     = $fields;
		$section['order']      = (int) $section['order'];
		self::$sections[ $id ] = $section;
		self::$owners          = null;
	}

	/**
	 * Registers every option of the sections for the settings API and REST, and closes the register. Runs on init 20.
	 */
	public static function register_all(): void {
		self::$closed = true;
		foreach ( array_keys( self::options() ) as $option ) {
			$properties = array();
			foreach ( self::fields( $option ) as $name => $field ) {
				$schema = Field::schema( $field );
				if ( 'secret' === $field['type'] ) {
					$properties[ $name ] = array( 'default' => $field['default'] ) + Secrets::schema();
					continue;
				}
				// Null resets a field to its auto value or default.
				$schema['type'] = array( $schema['type'], 'null' );
				if ( isset( $schema['enum'] ) ) {
					$schema['enum'][] = null;
				}
				$properties[ $name ] = $schema;
			}
			register_setting(
				self::GROUP,
				$option,
				array(
					'type'         => 'object',
					'default'      => array(),
					'show_in_rest' => array(
						'schema' => array(
							'type'                 => 'object',
							'properties'           => $properties,
							'additionalProperties' => false,
						),
					),
				)
			);
			// Own filters with the option name; the sanitize_callback of register_setting() gets only the value.
			add_filter( "sanitize_option_{$option}", array( self::class, 'sanitize' ), 10, 2 );
			add_action( "update_option_{$option}", array( self::class, 'saved' ), 10, 3 );
			add_action( "add_option_{$option}", array( self::class, 'added' ), 10, 2 );
		}
	}

	/**
	 * Sections sorted by order.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function sections(): array {
		$sections = self::$sections;
		uasort( $sections, static fn( array $a, array $b ): int => $a['order'] <=> $b['order'] );
		return $sections;
	}

	/**
	 * Data for the Settings screen: the sections the user may see with their fields, values and the user's mode. Secrets
	 * come only as set and last four characters; sanitize callbacks stay out, as they cannot be serialized.
	 *
	 * @param int $user_id User ID; sections need their `cap`, doc links follow the user's locale.
	 * @return array<string, mixed>
	 */
	public static function client_data( int $user_id ): array {
		$locale   = get_user_locale( $user_id );
		$doc      = static fn( string $path ): string => '' === $path ? '' : Docs::url( $path, $locale );
		$sections = array();
		foreach ( self::sections() as $id => $section ) {
			if ( ! user_can( $user_id, (string) $section['cap'] ) ) {
				continue;
			}
			$stored = get_option( $section['option'] );
			$stored = is_array( $stored ) ? $stored : array();
			$fields = array();
			foreach ( $section['fields'] as $name => $field ) {
				$is_set = array_key_exists( $name, $stored );
				$value  = self::get( $id, (string) $name );
				if ( 'secret' === $field['type'] ) {
					$value  = Secrets::mask( Field::decode( $field, $stored[ $name ] ?? null ) );
					$is_set = $value['set'];
				} elseif ( is_callable( $field['display'] ) ) {
					$value = call_user_func( $field['display'], $value );
				}
				$limits = array_intersect_key( Field::schema( $field ), array_flip( Field::LIMITS ) );
				$entry  = array(
					'id'       => (string) $name,
					'type'     => $field['type'],
					'label'    => $field['label'],
					'help'     => $field['help'],
					'docUrl'   => $doc( (string) $field['doc'] ),
					'level'    => $field['level'],
					'wizard'   => $field['wizard'],
					'keywords' => $field['keywords'],
					'enum'     => array_values( $field['enum'] ),
					'labels'   => (object) $field['labels'],
					'items'    => $field['items'],
					'control'  => $field['control'],
					'default'  => $field['default'],
					'schema'   => (object) $limits,
					'value'    => $value,
					'isSet'    => $is_set,
				);
				if ( array_key_exists( 'auto', $field ) ) {
					$entry['auto'] = $field['auto'];
				}
				$fields[] = $entry;
			}
			$sections[] = array(
				'id'          => (string) $id,
				'title'       => $section['title'],
				'intro'       => $section['intro'],
				'description' => self::description( (string) $id ),
				'docUrl'      => $doc( (string) $section['doc'] ),
				'option'      => $section['option'],
				'component'   => $section['component'],
				'fields'      => $fields,
				'actions'     => self::client_actions( (string) $id, $user_id ),
			);
		}
		return array(
			'mode'     => Mode::for_user( $user_id ),
			'modesUrl' => $doc( 'settings/modes' ),
			// The tab that names what Pro adds: as the note of Admin::pro_note(), only without Pro, under the own brand and
			// while product notes show (neither hidden for the site nor dismissed by the user).
			'proTab'   => ! self::pro_active() && __( 'Leitvia Studio', 'leitvia-studio' ) === leitvia_studio_brand()['name'] && ! \LeitviaStudio\Admin\Settings::get( 'hide_product_notes' ) && ! get_user_meta( $user_id, \LeitviaStudio\Admin\Admin::NOTES_DISMISSED, true ),
			'proUrl'   => \LeitviaStudio\Admin\Admin::pro_url( $locale ),
			'sections' => $sections,
		);
	}

	/**
	 * The description of a section as HTML for the screen, built now when the section gives a callable; '' for an
	 * unknown section.
	 *
	 * @param string $id Section ID.
	 */
	public static function description( string $id ): string {
		$text = self::$sections[ $id ]['description'] ?? '';
		return self::description_html( self::built_description( $id ) ? (string) call_user_func( $text ) : (string) $text );
	}

	/**
	 * Whether a callable builds the description of a section, so it can change after a save or an action. A string is
	 * always text, also one that names a PHP function.
	 *
	 * @param string $id Section ID.
	 */
	public static function built_description( string $id ): bool {
		$text = self::$sections[ $id ]['description'] ?? '';
		return ! is_string( $text ) && is_callable( $text );
	}

	/**
	 * The description of a section as HTML for the screen: paragraphs, links and strong only.
	 *
	 * @param string $text Description, paragraphs separated by a blank line.
	 */
	public static function description_html( string $text ): string {
		$html = wp_kses(
			$text,
			array(
				'a'      => array( 'href' => true ),
				'strong' => array(),
			)
		);
		return '' === trim( $html ) ? '' : wpautop( $html );
	}

	/**
	 * Whether Leitvia Pro is active; Pro says so through the filter, Studio knows no Pro code.
	 */
	public static function pro_active(): bool {
		/**
		 * Filters whether Leitvia Pro is active. Leitvia Pro returns true.
		 *
		 * @param bool $active Whether Pro is active.
		 */
		return (bool) apply_filters( 'leitvia_studio_pro_active', false );
	}

	/**
	 * The section that holds a field of an option, or null; a lookup, as readers such as Settings::get() run often.
	 *
	 * @param string $option Option name.
	 * @param string $field  Field name.
	 */
	public static function section_of( string $option, string $field ): ?string {
		if ( null === self::$owners ) {
			self::$owners = array();
			foreach ( self::$sections as $id => $section ) {
				foreach ( array_keys( $section['fields'] ) as $name ) {
					self::$owners[ (string) $section['option'] ][ (string) $name ] = $id;
				}
			}
		}
		return self::$owners[ $option ][ $field ] ?? null;
	}

	/**
	 * Value of a field: the stored one, else its `auto`, else its default; null for an unknown field.
	 *
	 * @param string $section Section ID.
	 * @param string $field   Field name.
	 */
	public static function get( string $section, string $field ): mixed {
		$args = self::$sections[ $section ]['fields'][ $field ] ?? null;
		if ( null === $args ) {
			return null;
		}
		$stored = get_option( self::$sections[ $section ]['option'] );
		if ( is_array( $stored ) && array_key_exists( $field, $stored ) ) {
			return 'secret' === $args['type'] ? Field::decode( $args, $stored[ $field ] ) : $stored[ $field ];
		}
		return array_key_exists( 'auto', $args ) ? $args['auto'] : $args['default'];
	}

	/**
	 * Saves fields of a section through the same sanitizing as /wp/v2/settings; null removes a key. Keys that are no
	 * field of the section are dropped. It checks no capability: callers such as abilities and REST routes check their
	 * own permissions.
	 *
	 * @param string               $section Section ID.
	 * @param array<string, mixed> $values  Field values by name.
	 * @return bool False for an unknown section, one whose option is not registered yet or values its validate refuses.
	 */
	public static function set( string $section, array $values ): bool {
		$option = self::$sections[ $section ]['option'] ?? '';
		// Without the sanitize filter the values would replace the stored option whole.
		if ( ! isset( get_registered_settings()[ $option ] ) || is_wp_error( self::check( $section, $values ) ) ) {
			return false;
		}
		update_option( $option, array_intersect_key( $values, self::$sections[ $section ]['fields'] ) );
		return true;
	}

	/**
	 * Runs the validate callback of a section on the values a save would leave: the stored ones with the submitted
	 * ones merged in and sanitized, each field with its auto value or default where nothing is stored, secrets decoded.
	 *
	 * @param string $section   Section ID.
	 * @param mixed  $submitted Submitted value of the section's option.
	 * @return true|\WP_Error The error carries status 400, the section and, if the callback named one, the field.
	 */
	public static function check( string $section, $submitted ) {
		$args = self::$sections[ $section ] ?? null;
		if ( null === $args || ! is_callable( $args['validate'] ) ) {
			return true;
		}
		$stored = get_option( $args['option'] );
		$stored = is_array( $stored ) ? $stored : array();
		// sanitize() keeps a memo of its last result for the double sanitize of one write; this is no write.
		$last       = self::$last;
		$fresh      = self::sanitize( $submitted, $args['option'] );
		self::$last = $last;
		$result     = call_user_func( $args['validate'], self::values( $args['fields'], $fresh ), self::values( $args['fields'], $stored ) );
		if ( ! is_wp_error( $result ) ) {
			return true;
		}
		$data = $result->get_error_data();
		return new \WP_Error(
			$result->get_error_code(),
			$result->get_error_message(),
			array(
				'status'  => 400,
				'section' => $section,
			) + ( is_array( $data ) ? array_intersect_key( $data, array( 'field' => 1 ) ) : array() )
		);
	}

	/**
	 * Refuses a write through /wp/v2/settings that the validate callback of a section refuses, before anything is
	 * saved, also of the other options of the request. Runs on rest_request_before_callbacks, so after the permission
	 * and schema checks of core.
	 *
	 * @param mixed            $response Result so far; null lets the request go on.
	 * @param mixed            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function validate_rest( $response, $handler, \WP_REST_Request $request ) {
		if ( null !== $response || 'GET' === $request->get_method() || '/wp/v2/settings' !== $request->get_route() ) {
			return $response;
		}
		foreach ( self::$sections as $id => $section ) {
			$submitted = $request[ $section['option'] ];
			if ( ! is_array( $submitted ) || ! array_intersect_key( $submitted, $section['fields'] ) ) {
				continue;
			}
			$result = self::check( (string) $id, $submitted );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return $response;
	}

	/**
	 * An action of a section, or null.
	 *
	 * @param string $section Section ID.
	 * @param string $action  Action ID.
	 * @return array<string, mixed>|null
	 */
	public static function action( string $section, string $action ): ?array {
		$args = self::$sections[ $section ]['actions'][ $action ] ?? null;
		return is_array( $args ) ? $args + array(
			'cap'     => 'manage_options',
			'confirm' => '',
		) : null;
	}

	/**
	 * Stored values of a section's fields as GET /wp/v2/settings shows them: set keys only, secrets as their mask.
	 *
	 * @param string $section Section ID.
	 * @return array<string, mixed>
	 */
	public static function rest_values( string $section ): array {
		$option = (string) ( self::$sections[ $section ]['option'] ?? '' );
		$value  = Secrets::pre_get( null, $option ) ?? get_option( $option );
		return array_intersect_key( is_array( $value ) ? $value : array(), self::$sections[ $section ]['fields'] ?? array() );
	}

	/**
	 * Stored values of a section as the Settings screen edits them: rest_values() with the `display` of each field.
	 *
	 * @param string $section Section ID.
	 * @return array<string, mixed>
	 */
	public static function screen_values( string $section ): array {
		return self::display( self::$sections[ $section ]['fields'] ?? array(), self::rest_values( $section ) );
	}

	/**
	 * Gives the Settings screen the values of its save as it edits them (`display` of the fields), so a list shown as
	 * lines stays lines after saving, and under leitvia_descriptions the descriptions built anew of the saved sections
	 * whose description a callable builds. Only for a request of the screen (query argument leitvia_screen); other
	 * clients get the stored values. Runs on rest_request_after_callbacks.
	 *
	 * @param mixed            $response Response.
	 * @param mixed            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function display_rest( $response, $handler, \WP_REST_Request $request ) {
		// The settings controller answers with an array, which core turns into a response afterwards.
		$data = $response instanceof \WP_REST_Response ? $response->get_data() : $response;
		if ( ! is_array( $data ) || '/wp/v2/settings' !== $request->get_route() || ! $request->get_param( 'leitvia_screen' ) ) {
			return $response;
		}
		$descriptions = array();
		foreach ( self::$sections as $id => $section ) {
			if ( is_array( $data[ $section['option'] ] ?? null ) ) {
				$data[ $section['option'] ] = self::display( $section['fields'], $data[ $section['option'] ] );
			}
			// A save can change what a built description says, such as the state of a connection.
			if ( '' !== $section['option'] && $request->has_param( $section['option'] ) && self::built_description( (string) $id ) ) {
				$descriptions[ $id ] = self::description( (string) $id );
			}
		}
		if ( $descriptions ) {
			$data['leitvia_descriptions'] = $descriptions;
		}
		if ( $response instanceof \WP_REST_Response ) {
			$response->set_data( $data );
			return $response;
		}
		return $data;
	}

	/**
	 * Values with the `display` of the fields that have one, for the Settings screen.
	 *
	 * @param array<string, array<string, mixed>> $fields Fields of a section.
	 * @param array<string, mixed>                $values Stored values by field name.
	 * @return array<string, mixed>
	 */
	private static function display( array $fields, array $values ): array {
		foreach ( $fields as $name => $field ) {
			if ( array_key_exists( $name, $values ) && is_callable( $field['display'] ) ) {
				$values[ $name ] = call_user_func( $field['display'], $values[ $name ] );
			}
		}
		return $values;
	}

	/**
	 * Replaces the whole value of an option of the register: each field sanitized, keys the value does not name are
	 * removed, on_save runs. For restoring a snapshot, which a merge could not undo (sparse storage).
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Value to store; anything but an array stores no key.
	 * @return bool False for an option the register does not own or that is not registered yet.
	 */
	public static function replace( string $option, $value ): bool {
		if ( ! isset( self::options()[ $option ], get_registered_settings()[ $option ] ) ) {
			return false;
		}
		$before          = self::$replacing;
		self::$replacing = true;
		try {
			update_option( $option, is_array( $value ) ? $value : array() );
		} finally {
			self::$replacing = $before;
		}
		return true;
	}

	/**
	 * Merges the submitted keys into the stored value: known fields only, each sanitized, null removes the key, an
	 * invalid value keeps the stored one. Stored keys that no section knows are dropped too, as /wp/v2/settings reads
	 * an option with an unknown key as null.
	 *
	 * @param mixed  $value  Submitted value.
	 * @param string $option Option name.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $value, string $option ): array {
		// Read the mode once and leave it: an on_save callback that writes the option itself merges again.
		$replacing       = self::$replacing;
		self::$replacing = false;
		if ( is_array( $value ) && ( self::$last[ $option ] ?? null ) === $value ) {
			return $value;
		}
		// A replace drops the fields but keeps the internal keys, which no snapshot or pipeline write names.
		$stored   = get_option( $option );
		$stored   = is_array( $stored ) ? $stored : array();
		$fields   = self::fields( $option );
		$internal = array_flip( self::internal( $option ) );
		$clean    = array_intersect_key( $stored, $replacing ? $internal : $fields + $internal );
		$encoded  = false;
		foreach ( is_array( $value ) ? $value : array() as $name => $given ) {
			if ( isset( $internal[ $name ] ) ) {
				null === $given ? $clean = array_diff_key( $clean, array( $name => 1 ) ) : $clean[ $name ] = $given;
				continue;
			}
			if ( ! isset( $fields[ $name ] ) ) {
				continue;
			}
			$encoded = $encoded || is_callable( $fields[ $name ]['encode'] );
			if ( null === $given ) {
				unset( $clean[ $name ] );
				continue;
			}
			// An empty secret is what the screen sends for an unchanged field.
			if ( '' === $given && 'secret' === $fields[ $name ]['type'] ) {
				continue;
			}
			// The stored (encoded) value written back as it is; replace() restores a snapshot, whose secrets are encoded.
			if ( is_callable( $fields[ $name ]['encode'] ) && ( $replacing ? is_string( $given ) && '' !== $given : array_key_exists( $name, $stored ) && $given === $stored[ $name ] ) ) {
				$clean[ $name ] = $given;
				continue;
			}
			$given = Field::sanitize( $fields[ $name ], $given );
			if ( null !== $given ) {
				$clean[ $name ] = is_callable( $fields[ $name ]['encode'] ) ? (string) call_user_func( $fields[ $name ]['encode'], $given ) : $given;
			}
		}
		if ( $encoded ) {
			self::$last[ $option ] = $clean;
		}
		return $clean;
	}

	/**
	 * Calls on_save of each section of the option whose fields changed. Runs on update_option_{$option}.
	 *
	 * @param mixed  $old    Value before.
	 * @param mixed  $value  Value after.
	 * @param string $option Option name.
	 */
	public static function saved( $old, $value, string $option ): void {
		// The memo only spans the double sanitize of one write.
		unset( self::$last[ $option ] );
		foreach ( self::$sections as $section ) {
			if ( $section['option'] !== $option || ! is_callable( $section['on_save'] ) ) {
				continue;
			}
			$new_part = array_intersect_key( is_array( $value ) ? $value : array(), $section['fields'] );
			$old_part = array_intersect_key( is_array( $old ) ? $old : array(), $section['fields'] );
			if ( $new_part !== $old_part ) {
				call_user_func( $section['on_save'], $new_part, $old_part );
			}
		}
	}

	/**
	 * Same as saved() for the first save of an option. Runs on add_option_{$option}.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Value saved.
	 */
	public static function added( string $option, $value ): void {
		self::saved( array(), $value, $option );
	}

	/**
	 * Internal keys of every section on an option: stored, but no field.
	 *
	 * @param string $option Option name.
	 * @return string[]
	 */
	public static function internal( string $option ): array {
		$keys = array();
		foreach ( self::$sections as $section ) {
			if ( $section['option'] === $option ) {
				$keys = array_merge( $keys, $section['internal'] );
			}
		}
		return $keys;
	}

	/**
	 * Value of every field from a stored value: the stored one (secrets decoded), else auto, else the default.
	 *
	 * @param array<string, array<string, mixed>> $fields Fields of a section.
	 * @param array<string, mixed>                $stored Stored value of the option.
	 * @return array<string, mixed>
	 */
	private static function values( array $fields, array $stored ): array {
		$values = array();
		foreach ( $fields as $name => $field ) {
			if ( array_key_exists( $name, $stored ) ) {
				$values[ $name ] = 'secret' === $field['type'] ? Field::decode( $field, $stored[ $name ] ) : $stored[ $name ];
				continue;
			}
			$values[ $name ] = array_key_exists( 'auto', $field ) ? $field['auto'] : $field['default'];
		}
		return $values;
	}

	/**
	 * Actions of a section the user may run, for the screen: ID, label and confirmation text.
	 *
	 * @param string $section Section ID.
	 * @param int    $user_id User ID.
	 * @return array<int, array{id: string, label: string, confirm: string}>
	 */
	private static function client_actions( string $section, int $user_id ): array {
		$actions = array();
		foreach ( array_keys( (array) self::$sections[ $section ]['actions'] ) as $name ) {
			$action = (array) self::action( $section, (string) $name );
			if ( user_can( $user_id, (string) $action['cap'] ) ) {
				$actions[] = array(
					'id'      => (string) $name,
					'label'   => (string) $action['label'],
					'confirm' => (string) $action['confirm'],
				);
			}
		}
		return $actions;
	}

	/**
	 * Options of the sections.
	 *
	 * @return array<string, true>
	 */
	private static function options(): array {
		// A component without fields has no option.
		return array_fill_keys( array_filter( array_column( self::$sections, 'option' ) ), true );
	}

	/**
	 * Fields of every section on an option.
	 *
	 * @param string $option Option name.
	 * @return array<string, array<string, mixed>>
	 */
	private static function fields( string $option ): array {
		$fields = array();
		foreach ( self::$sections as $section ) {
			if ( $section['option'] === $option ) {
				$fields += $section['fields'];
			}
		}
		return $fields;
	}
}
