<?php
/**
 * Settings register.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Settings\Docs;
use LeitviaStudio\Settings\Mode;
use LeitviaStudio\Settings\Registry;
use LeitviaStudio\Settings\Secrets;

/**
 * Sections register their options with a schema, read stored value, auto and default, save only the keys someone set
 * and call on_save after a change.
 */
class Test_Settings_Registry extends WP_UnitTestCase {

	/**
	 * Sections and closed flag of the register before the test.
	 *
	 * @var array{0: mixed, 1: mixed}
	 */
	private array $backup;

	/**
	 * Opens the register again, as init 20 closed it before the test.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->backup = array( self::property( 'sections' )->getValue(), self::property( 'closed' )->getValue() );
		self::property( 'closed' )->setValue( null, false );
		self::property( 'owners' )->setValue( null, null );
		self::property( 'last' )->setValue( null, array() );
	}

	/**
	 * Puts the register back and removes the test options.
	 */
	public function tear_down(): void {
		self::property( 'sections' )->setValue( null, $this->backup[0] );
		self::property( 'closed' )->setValue( null, $this->backup[1] );
		self::property( 'owners' )->setValue( null, null );
		self::property( 'last' )->setValue( null, array() );
		foreach ( array( 'leitvia_test_demo', 'leitvia_test_shared', 'leitvia_test_nested' ) as $option ) {
			unregister_setting( Registry::GROUP, $option );
			delete_option( $option );
		}
		// Routes of the server carry the schemas of the settings registered when it was built.
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * A static property of the register.
	 *
	 * @param string $name Property name.
	 */
	private static function property( string $name ): ReflectionProperty {
		return new ReflectionProperty( Registry::class, $name );
	}

	/**
	 * Registers the section demo on leitvia_test_demo: a with auto true, b with default d, and closes the register.
	 *
	 * @param callable|null $on_save Callback of the section.
	 */
	private static function demo( ?callable $on_save = null ): void {
		leitvia_studio_register_settings_section(
			'demo',
			array(
				'title'   => 'Demo',
				'option'  => 'leitvia_test_demo',
				'on_save' => $on_save,
				'fields'  => array(
					'a' => array(
						'type'    => 'boolean',
						'default' => false,
						'auto'    => true,
						'label'   => 'A',
						'help'    => 'H',
						'level'   => 'expert',
						'doc'     => 'x',
					),
					'b' => array(
						'type'    => 'string',
						'default' => 'd',
						'label'   => 'B',
						'help'    => 'H',
						'level'   => 'basic',
					),
				),
			)
		);
		Registry::register_all();
	}

	/**
	 * PUT /wp/v2/settings as administrator with the given value of leitvia_test_demo.
	 *
	 * @param array<string, mixed> $value Submitted value.
	 */
	private function put( array $value ): WP_REST_Response {
		// A new server builds the route of /wp/v2/settings with the schema of the sections of this test.
		$GLOBALS['wp_rest_server'] = null;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( array( 'leitvia_test_demo' => $value ) ) );
		return rest_do_request( $request );
	}

	/**
	 * Reading gives the stored value, else auto, else the default; saving stores only the key that was set.
	 */
	public function test_get_falls_back_to_auto_then_default(): void {
		self::demo();
		$this->assertTrue( leitvia_setting( 'demo.a' ) );
		$this->assertSame( 'd', leitvia_setting( 'demo.b' ) );
		$this->assertTrue( leitvia_set_setting( 'demo.a', false ) );
		$this->assertFalse( leitvia_setting( 'demo.a' ) );
		$this->assertSame( array( 'a' => false ), get_option( 'leitvia_test_demo' ) );
		$this->assertNull( leitvia_setting( 'demo.zz' ) );
		$this->assertFalse( leitvia_set_setting( 'nope.a', true ) );
	}

	/**
	 * Null removes the key, so reading falls back to auto and default again.
	 */
	public function test_null_removes_key(): void {
		self::demo();
		leitvia_set_settings(
			'demo',
			array(
				'a' => false,
				'b' => 'x',
			)
		);
		$this->assertSame( 'x', leitvia_setting( 'demo.b' ) );
		leitvia_set_settings(
			'demo',
			array(
				'a' => null,
				'b' => null,
			)
		);
		$this->assertSame( array(), get_option( 'leitvia_test_demo' ) );
		$this->assertTrue( leitvia_setting( 'demo.a' ) );
		$this->assertSame( 'd', leitvia_setting( 'demo.b' ) );
	}

	/**
	 * The option is registered in the group leitvia_settings with a closed schema that allows null per field.
	 */
	public function test_registered_with_schema(): void {
		self::demo();
		$setting = get_registered_settings()['leitvia_test_demo'] ?? null;
		$this->assertIsArray( $setting );
		$this->assertSame( 'leitvia_settings', $setting['group'] );
		$schema = $setting['show_in_rest']['schema'];
		$this->assertFalse( $schema['additionalProperties'] );
		$this->assertSame(
			array(
				'default' => false,
				'type'    => array( 'boolean', 'null' ),
			),
			$schema['properties']['a']
		);
	}

	/**
	 * The field types secret, media, color, enum and object map to their JSON schema; an object takes any keys.
	 */
	public function test_field_schema_types(): void {
		$schema = static fn( array $args ): array => LeitviaStudio\Settings\Field::schema( (array) LeitviaStudio\Settings\Field::normalize( $args ) );
		$this->assertSame( 'string', $schema( array( 'type' => 'secret' ) )['type'] );
		$this->assertSame( array( 'default', 'type', 'minimum' ), array_keys( $schema( array( 'type' => 'media' ) ) ) );
		$this->assertSame( '^#[0-9a-fA-F]{6}$', $schema( array( 'type' => 'color' ) )['pattern'] );
		$this->assertSame(
			array( 'off', 'on' ),
			$schema(
				array(
					'type' => 'enum',
					'enum' => array( 'off', 'on' ),
				)
			)['enum']
		);
		$this->assertTrue( $schema( array( 'type' => 'object' ) )['additionalProperties'] );
		$this->assertNull( LeitviaStudio\Settings\Field::normalize( array( 'type' => 'nope' ) ) );
	}

	/**
	 * A partial update through /wp/v2/settings keeps the stored keys it does not send.
	 */
	public function test_rest_update_merges_sparse(): void {
		self::demo();
		update_option( 'leitvia_test_demo', array( 'a' => false ) );
		$this->assertSame( 200, $this->put( array( 'b' => 'x' ) )->get_status() );
		$this->assertSame(
			array(
				'a' => false,
				'b' => 'x',
			),
			get_option( 'leitvia_test_demo' )
		);
	}

	/**
	 * Null for a field over REST removes its key.
	 */
	public function test_rest_null_resets_field(): void {
		self::demo();
		update_option(
			'leitvia_test_demo',
			array(
				'a' => false,
				'b' => 'x',
			)
		);
		$this->assertSame( 200, $this->put( array( 'b' => null ) )->get_status() );
		$this->assertSame( array( 'a' => false ), get_option( 'leitvia_test_demo' ) );
		$this->assertSame( 'd', leitvia_setting( 'demo.b' ) );
	}

	/**
	 * Unknown keys are refused over REST and dropped by the sanitizing.
	 */
	public function test_unknown_keys_dropped(): void {
		self::demo();
		update_option( 'leitvia_test_demo', array( 'zz' => 1 ) );
		$this->assertSame( array(), get_option( 'leitvia_test_demo' ) );
		$this->assertSame( 400, $this->put( array( 'zz' => 1 ) )->get_status() );
		$this->assertSame( array(), get_option( 'leitvia_test_demo' ) );
	}

	/**
	 * The callback on_save gets the new and the old values of the section, on the first save and on later ones, over REST too.
	 */
	public function test_on_save_receives_new_and_old(): void {
		$calls = array();
		self::demo(
			static function ( array $fresh, array $old ) use ( &$calls ): void {
				$calls[] = array( $fresh, $old );
			}
		);
		leitvia_set_setting( 'demo.a', false );
		leitvia_set_setting( 'demo.b', 'x' );
		$this->put( array( 'a' => null ) );
		$this->assertSame(
			array(
				array( array( 'a' => false ), array() ),
				array(
					array(
						'a' => false,
						'b' => 'x',
					),
					array( 'a' => false ),
				),
				array(
					array( 'b' => 'x' ),
					array(
						'a' => false,
						'b' => 'x',
					),
				),
			),
			$calls
		);
	}

	/**
	 * Replace stores exactly the given keys, sanitized, and still calls on_save; an option outside the register is refused.
	 */
	public function test_replace_drops_keys_the_value_does_not_name(): void {
		$calls = array();
		self::demo(
			static function ( array $fresh ) use ( &$calls ): void {
				$calls[] = $fresh;
			}
		);
		leitvia_set_settings(
			'demo',
			array(
				'a' => false,
				'b' => 'x',
			)
		);
		$this->assertTrue(
			Registry::replace(
				'leitvia_test_demo',
				array(
					'b'  => '<b>y</b>',
					'zz' => 1,
				)
			)
		);
		$this->assertSame( array( 'b' => 'y' ), get_option( 'leitvia_test_demo' ) );
		$this->assertSame( array( 'b' => 'y' ), end( $calls ) );
		$this->assertTrue( Registry::replace( 'leitvia_test_demo', false ) );
		$this->assertSame( array(), get_option( 'leitvia_test_demo' ) );
		$this->assertFalse( Registry::replace( 'blogname', array() ) );
		// The next save merges again.
		leitvia_set_setting( 'demo.a', false );
		leitvia_set_setting( 'demo.b', 'x' );
		$this->assertSame(
			array(
				'a' => false,
				'b' => 'x',
			),
			get_option( 'leitvia_test_demo' )
		);
	}

	/**
	 * A second section on the same option with a field name of the first one is refused; other names are fine.
	 */
	public function test_overlapping_field_names_rejected(): void {
		$this->setExpectedIncorrectUsage( 'LeitviaStudio\Settings\Registry::register_section' );
		$field = array(
			'type'    => 'string',
			'default' => '',
		);
		leitvia_studio_register_settings_section(
			'one',
			array(
				'option' => 'leitvia_test_shared',
				'fields' => array( 'a' => $field ),
			)
		);
		leitvia_studio_register_settings_section(
			'two',
			array(
				'option' => 'leitvia_test_shared',
				'fields' => array( 'a' => $field ),
			)
		);
		leitvia_studio_register_settings_section(
			'three',
			array(
				'option' => 'leitvia_test_shared',
				'order'  => 1,
				'fields' => array( 'b' => $field ),
			)
		);
		$sections = Registry::sections();
		$this->assertArrayNotHasKey( 'two', $sections );
		$this->assertSame( array( 'three', 'one' ), array_values( array_intersect( array_keys( $sections ), array( 'one', 'three' ) ) ) );
	}

	/**
	 * A secret keeps every character but control characters; texts lose their tags, in lists and objects too.
	 */
	public function test_secret_verbatim_and_texts_in_lists_clean(): void {
		leitvia_studio_register_settings_section(
			'keys',
			array(
				'option' => 'leitvia_test_shared',
				'fields' => array(
					'key'    => array( 'type' => 'secret' ),
					'tags'   => array(
						'type'    => 'array',
						'default' => array(),
					),
					'people' => array(
						'type'    => 'array',
						'default' => array(),
						'items'   => array(
							'type'       => 'object',
							'properties' => array(
								'name' => array( 'type' => 'string' ),
								'age'  => array( 'type' => 'integer' ),
							),
						),
					),
				),
			)
		);
		Registry::register_all();
		leitvia_set_setting( 'keys.key', 'ab%3Acd<x> y' );
		$this->assertSame( 'ab%3Acd<x> y', leitvia_setting( 'keys.key' ) );
		leitvia_set_setting( 'keys.key', "ab\ncd\t" );
		$this->assertSame( 'abcd', leitvia_setting( 'keys.key' ) );
		leitvia_set_setting( 'keys.tags', array( '<b>one</b>', 'two' ) );
		$this->assertSame( array( 'one', 'two' ), leitvia_setting( 'keys.tags' ) );
		leitvia_set_setting(
			'keys.people',
			array(
				array(
					'name' => '<i>Ann</i>',
					'age'  => 3,
				),
			)
		);
		$this->assertSame(
			array(
				array(
					'name' => 'Ann',
					'age'  => 3,
				),
			),
			leitvia_setting( 'keys.people' )
		);
	}

	/**
	 * Leaves only the sections a test registers itself; tear_down() puts the others back.
	 */
	private static function without_sections(): void {
		self::property( 'sections' )->setValue( null, array() );
	}

	/**
	 * Registers the section sec with the secret field key on leitvia_test_demo and closes the register.
	 */
	private static function secret_section(): void {
		leitvia_studio_register_settings_section(
			'sec',
			array(
				'option' => 'leitvia_test_demo',
				'fields' => array( 'key' => array( 'type' => 'secret' ) ),
			)
		);
		Registry::register_all();
	}

	/**
	 * Registers the section enc: a secret with encode and decode (reverse string with prefix) and the internal keys
	 * state and seen, on leitvia_test_demo, and closes the register.
	 */
	private static function encoded_section(): void {
		leitvia_studio_register_settings_section(
			'enc',
			array(
				'option'   => 'leitvia_test_demo',
				'internal' => array( 'state', 'seen' ),
				'fields'   => array(
					'tok' => array(
						'type'   => 'secret',
						'encode' => static fn( string $plain ): string => 'enc:' . strrev( $plain ),
						'decode' => static fn( string $stored ): string => strrev( substr( $stored, 4 ) ),
					),
					'b'   => array( 'type' => 'string' ),
				),
			)
		);
		Registry::register_all();
	}

	/**
	 * Internal keys survive a REST save (merge) and an update_option of the whole value, as Pro writes its state.
	 */
	public function test_internal_keys_survive_rest_save_and_update_option(): void {
		self::encoded_section();
		update_option(
			'leitvia_test_demo',
			array(
				'b'     => 'x',
				'state' => array( 'n' => 1 ),
			)
		);
		$this->assertSame( 200, $this->put( array( 'b' => 'y' ) )->get_status() );
		$this->assertSame(
			array(
				'b'     => 'y',
				'state' => array( 'n' => 1 ),
			),
			get_option( 'leitvia_test_demo' )
		);
		$value          = get_option( 'leitvia_test_demo' );
		$value['state'] = array( 'n' => 2 );
		$value['seen']  = 5;
		update_option( 'leitvia_test_demo', $value );
		$this->assertSame( $value, get_option( 'leitvia_test_demo' ) );
		// An unknown key still goes.
		update_option( 'leitvia_test_demo', $value + array( 'zz' => 1 ) );
		$this->assertSame( $value, get_option( 'leitvia_test_demo' ) );
	}

	/**
	 * Internal keys appear neither in REST (also not as null) nor in client_data, and Registry::get() knows none.
	 */
	public function test_internal_keys_not_in_rest_or_client_data(): void {
		self::encoded_section();
		update_option(
			'leitvia_test_demo',
			array(
				'b'     => 'x',
				'state' => 'hidden-state',
			)
		);
		$data = $this->put( array( 'b' => 'x' ) )->get_data();
		$this->assertSame( 'x', $data['leitvia_test_demo']['b'] );
		$this->assertStringNotContainsString( 'hidden-state', (string) wp_json_encode( $data ) );
		$this->assertArrayNotHasKey( 'state', $data['leitvia_test_demo'] );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertStringNotContainsString( 'hidden-state', (string) wp_json_encode( Registry::client_data( $admin ) ) );
		$this->assertNull( Registry::get( 'enc', 'state' ) );
	}

	/**
	 * The description of a section reaches the screen as paragraphs with links and strong only; format turns a stored
	 * value into the one the screen edits, REST keeps the stored one.
	 */
	public function test_description_and_format(): void {
		self::without_sections();
		leitvia_studio_register_settings_section(
			'fmt',
			array(
				'option'      => 'leitvia_test_demo',
				'description' => "First <strong>note</strong> with <a href=\"https://example.org/\" onclick=\"x()\">a link</a>.\n\nSecond <script>alert(1)</script>note.",
				'fields'      => array(
					'pairs' => array(
						'type'     => 'array',
						'items'    => array(
							'type'                 => array( 'string', 'object' ),
							'additionalProperties' => true,
						),
						'sanitize' => static fn( $value ) => array_map( static fn( $line ) => is_array( $line ) ? $line : array( 'v' => (string) $line ), (array) $value ),
						'display'  => static fn( $value ) => array_map( static fn( array $pair ): string => (string) $pair['v'], (array) $value ),
					),
				),
			)
		);
		Registry::register_all();
		$this->assertSame( 200, $this->put( array( 'pairs' => array( 'a', 'b' ) ) )->get_status() );
		$this->assertSame( array( 'pairs' => array( array( 'v' => 'a' ), array( 'v' => 'b' ) ) ), get_option( 'leitvia_test_demo' ) );
		$admin   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$section = Registry::client_data( $admin )['sections'][0];
		$this->assertSame( array( 'a', 'b' ), $section['fields'][0]['value'] );
		$this->assertContains( $section['description'], array( "<p>First <strong>note</strong> with <a href=\"https://example.org/\">a link</a>.</p>\n<p>Second alert(1)note.</p>\n", "<p>First <strong>note</strong> with <a href=\"https://example.org/\">a link</a>.</p>\n<p>Second note.</p>\n" ), 'KSES before WordPress 7.2 keeps the text of a script, the HTML API drops it' );
		$this->assertSame( '', Registry::description_html( '' ) );

		// A save of the screen (leitvia_screen) and an action get the display, other clients the stored value.
		$request = new WP_REST_Request( 'PUT', '/wp/v2/settings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_query_params( array( 'leitvia_screen' => '1' ) );
		$request->set_body( (string) wp_json_encode( array( 'leitvia_test_demo' => array( 'pairs' => array( 'c' ) ) ) ) );
		$this->assertSame( array( 'c' ), rest_do_request( $request )->get_data()['leitvia_test_demo']['pairs'] );
		$this->assertSame( array( array( 'v' => 'c' ) ), $this->put( array( 'pairs' => array( 'c' ) ) )->get_data()['leitvia_test_demo']['pairs'] );
		$this->assertSame( array( 'pairs' => array( 'c' ) ), Registry::screen_values( 'fmt' ) );
	}

	/**
	 * A description a callable builds comes anew in the answer of a save of the screen for the saved sections only; a
	 * string description is text, also one that names a PHP function, and other clients get no descriptions.
	 */
	public function test_built_description_after_save(): void {
		self::without_sections();
		leitvia_studio_register_settings_section(
			'built',
			array(
				'option'      => 'leitvia_test_demo',
				'description' => static fn(): string => 'Saved: ' . (string) ( get_option( 'leitvia_test_demo' )['n'] ?? 'nothing' ),
				'fields'      => array( 'n' => array( 'type' => 'string' ) ),
			)
		);
		leitvia_studio_register_settings_section(
			'plain',
			array(
				'option'      => 'leitvia_test_other',
				'description' => 'phpinfo',
				'fields'      => array( 'm' => array( 'type' => 'string' ) ),
			)
		);
		Registry::register_all();
		$this->assertTrue( Registry::built_description( 'built' ) );
		$this->assertFalse( Registry::built_description( 'plain' ) );
		$this->assertSame( "<p>phpinfo</p>\n", Registry::description( 'plain' ) );
		$this->assertSame( "<p>Saved: nothing</p>\n", Registry::description( 'built' ) );

		// A new server builds the route of /wp/v2/settings with the schema of the sections of this test.
		$GLOBALS['wp_rest_server'] = null;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$save = static function ( array $body, bool $screen ): array {
			$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_query_params( $screen ? array( 'leitvia_screen' => '1' ) : array() );
			$request->set_body( (string) wp_json_encode( $body ) );
			return (array) rest_do_request( $request )->get_data();
		};
		$data = $save( array( 'leitvia_test_demo' => array( 'n' => '7' ) ), true );
		$this->assertSame( array( 'built' => "<p>Saved: 7</p>\n" ), $data['leitvia_descriptions'] );
		$this->assertArrayNotHasKey( 'leitvia_descriptions', $save( array( 'leitvia_test_other' => array( 'm' => 'x' ) ), true ), 'only saved sections with a built description' );
		$this->assertArrayNotHasKey( 'leitvia_descriptions', $save( array( 'leitvia_test_demo' => array( 'n' => '8' ) ), false ), 'other clients get none' );
		delete_option( 'leitvia_test_other' );
	}

	/**
	 * An object field without a sanitize of its own keeps its keys as sanitize_key() leaves them.
	 */
	public function test_object_keys_sanitized(): void {
		$field = LeitviaStudio\Settings\Field::normalize( array( 'type' => 'object' ) );
		$this->assertSame(
			array(
				'my_key' => 'a',
				'other'  => 'b',
			),
			LeitviaStudio\Settings\Field::sanitize(
				(array) $field,
				array(
					'My_Key' => 'a',
					'other'  => '<b>b</b>',
				)
			)
		);
	}

	/**
	 * Internal keys that name a field of another section on the option refuse the section.
	 */
	public function test_internal_overlapping_fields_rejected(): void {
		$this->setExpectedIncorrectUsage( 'LeitviaStudio\Settings\Registry::register_section' );
		leitvia_studio_register_settings_section(
			'enc',
			array(
				'option' => 'leitvia_test_demo',
				'fields' => array( 'b' => array( 'type' => 'string' ) ),
			)
		);
		leitvia_studio_register_settings_section(
			'bad',
			array(
				'option'   => 'leitvia_test_demo',
				'internal' => array( 'b' ),
			)
		);
		$this->assertArrayNotHasKey( 'bad', Registry::sections() );
	}

	/**
	 * A secret with encode is stored encoded, also on the first save of the option (which sanitizes twice); the mask
	 * shows the plain value, an empty submit keeps it and writing the stored value back changes nothing.
	 */
	public function test_encoded_secret_masks_plain_last4_and_stores_encoded(): void {
		self::encoded_section();
		$this->assertSame( 200, $this->put( array( 'tok' => 'abcd1234wxyz' ) )->get_status() );
		$this->assertSame( array( 'tok' => 'enc:' . strrev( 'abcd1234wxyz' ) ), get_option( 'leitvia_test_demo' ) );
		$data = $this->put( array( 'tok' => '' ) )->get_data();
		$this->assertSame(
			array(
				'set'   => true,
				'last4' => 'wxyz',
			),
			$data['leitvia_test_demo']['tok']
		);
		$this->assertSame( array( 'tok' => 'enc:' . strrev( 'abcd1234wxyz' ) ), get_option( 'leitvia_test_demo' ) );
		update_option(
			'leitvia_test_demo',
			array(
				'tok' => 'enc:' . strrev( 'abcd1234wxyz' ),
				'b'   => 'q',
			)
		);
		$this->assertSame( 'enc:' . strrev( 'abcd1234wxyz' ), get_option( 'leitvia_test_demo' )['tok'] );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$field = array_column( Registry::client_data( $admin )['sections'], null, 'id' )['enc']['fields'][0];
		$this->assertSame( 'wxyz', $field['value']['last4'] );
	}

	/**
	 * Registry::get() gives the decoded secret.
	 */
	public function test_decode_used_by_get(): void {
		self::encoded_section();
		leitvia_set_setting( 'enc.tok', 'plain-secret-1' );
		$this->assertSame( 'plain-secret-1', Registry::get( 'enc', 'tok' ) );
		$this->assertSame( 'plain-secret-1', leitvia_setting( 'enc.tok' ) );
	}

	/**
	 * Encode on a field that is no secret is ignored with a notice.
	 */
	public function test_encode_on_non_secret_ignored(): void {
		$this->setExpectedIncorrectUsage( 'LeitviaStudio\Settings\Registry::register_section' );
		leitvia_studio_register_settings_section(
			'plain',
			array(
				'option' => 'leitvia_test_demo',
				'fields' => array(
					'a' => array(
						'type'   => 'string',
						'encode' => 'strrev',
					),
				),
			)
		);
		Registry::register_all();
		leitvia_set_setting( 'plain.a', 'abc' );
		$this->assertSame( 'abc', Registry::get( 'plain', 'a' ) );
	}

	/**
	 * Replace restores a snapshot with an encoded secret as it is, without encoding it again; null removes an internal key.
	 */
	public function test_replace_keeps_encoded_secret_of_snapshot(): void {
		self::encoded_section();
		leitvia_set_setting( 'enc.tok', 'plain-secret-1' );
		$snapshot = get_option( 'leitvia_test_demo' );
		leitvia_set_setting( 'enc.tok', 'other-secret-2' );
		$this->assertTrue( Registry::replace( 'leitvia_test_demo', $snapshot + array( 'state' => 1 ) ) );
		$this->assertSame( $snapshot + array( 'state' => 1 ), get_option( 'leitvia_test_demo' ) );
		$this->assertSame( 'plain-secret-1', Registry::get( 'enc', 'tok' ) );
		update_option( 'leitvia_test_demo', array( 'state' => null ) );
		$this->assertArrayNotHasKey( 'state', get_option( 'leitvia_test_demo' ) );
	}

	/**
	 * Replace keeps the internal keys a value does not name (a pipeline write sends field values only), and null still removes one.
	 */
	public function test_replace_keeps_internal_keys_it_does_not_name(): void {
		self::encoded_section();
		update_option( 'leitvia_test_demo', array( 'state' => 1 ) );
		Registry::replace( 'leitvia_test_demo', array( 'tok' => 'plain-secret-1' ) );
		$this->assertSame( 1, get_option( 'leitvia_test_demo' )['state'] );
		Registry::replace( 'leitvia_test_demo', array( 'state' => null ) );
		$this->assertArrayNotHasKey( 'state', get_option( 'leitvia_test_demo' ) );
	}

	/**
	 * A callback that writes the option during replace() merges (the replace mode does not leak into it or stay on).
	 */
	public function test_replace_mode_ends_before_on_save_writes(): void {
		self::demo(
			static function (): void {
				if ( 'x' === ( get_option( 'leitvia_test_demo' )['b'] ?? '' ) && ! get_option( 'leitvia_test_nested' ) ) {
					update_option( 'leitvia_test_nested', 1 );
					update_option( 'leitvia_test_demo', array( 'a' => true ) );
				}
			}
		);
		Registry::replace( 'leitvia_test_demo', array( 'b' => 'x' ) );
		$this->assertSame(
			array(
				'b' => 'x',
				'a' => true,
			),
			get_option( 'leitvia_test_demo' )
		);
		delete_option( 'leitvia_test_nested' );
		$this->assertFalse( self::property( 'replacing' )->getValue() );
	}

	/**
	 * GET /wp/v2/settings shows a secret only as set and last four characters, never the value.
	 */
	public function test_secret_never_in_rest_get(): void {
		self::secret_section();
		leitvia_set_setting( 'sec.key', 'abcd1234wxyz' );
		$data = $this->put( array( 'key' => '' ) )->get_data();
		$this->assertSame(
			array(
				'set'   => true,
				'last4' => 'wxyz',
			),
			$data['leitvia_test_demo']['key']
		);
		$this->assertFalse( strpos( (string) wp_json_encode( $data ), 'abcd1234' ) );
	}

	/**
	 * An empty string keeps the stored secret.
	 */
	public function test_empty_secret_keeps_stored(): void {
		self::secret_section();
		leitvia_set_setting( 'sec.key', 'abcd1234wxyz' );
		$this->assertSame( 200, $this->put( array( 'key' => '' ) )->get_status() );
		$this->assertSame( 'abcd1234wxyz', leitvia_setting( 'sec.key' ) );
		$this->assertSame( 200, $this->put( array( 'key' => 'newsecret99' ) )->get_status() );
		$this->assertSame( 'newsecret99', leitvia_setting( 'sec.key' ) );
	}

	/**
	 * Null removes the secret, reading then shows it as not set.
	 */
	public function test_null_secret_removes(): void {
		self::secret_section();
		leitvia_set_setting( 'sec.key', 'abcd1234wxyz' );
		$data = $this->put( array( 'key' => null ) )->get_data();
		$this->assertSame(
			array(
				'set'   => false,
				'last4' => '',
			),
			$data['leitvia_test_demo']['key']
		);
		$this->assertSame( array(), get_option( 'leitvia_test_demo' ) );
	}

	/**
	 * Values under eight characters show no last characters.
	 */
	public function test_mask_short_value(): void {
		$this->assertSame(
			array(
				'set'   => true,
				'last4' => '',
			),
			Secrets::mask( 'abc' )
		);
		$this->assertSame(
			array(
				'set'   => false,
				'last4' => '',
			),
			Secrets::mask( '' )
		);
	}

	/**
	 * A section after init 20 comes too late.
	 */
	public function test_late_section_refused(): void {
		$this->setExpectedIncorrectUsage( 'LeitviaStudio\Settings\Registry::register_section' );
		Registry::register_all();
		leitvia_studio_register_settings_section( 'late', array( 'option' => 'leitvia_test_demo' ) );
		$this->assertArrayNotHasKey( 'late', Registry::sections() );
	}

	/**
	 * Doc links follow the locale: German locales get /de/, others the English path.
	 *
	 * @dataProvider locales
	 *
	 * @param string $locale   Locale.
	 * @param string $expected URL.
	 */
	public function test_doc_url_by_locale( string $locale, string $expected ): void {
		$this->assertSame( $expected, Docs::url( 'settings/privacy#consent', $locale ) );
	}

	/**
	 * Locales and their doc URLs.
	 *
	 * @return array<int, array<int, string>>
	 */
	public static function locales(): array {
		return array(
			array( 'de_DE', 'https://leitvia.com/de/docs/settings/privacy/#consent' ),
			array( 'de_DE_formal', 'https://leitvia.com/de/docs/settings/privacy/#consent' ),
			array( 'de_AT', 'https://leitvia.com/de/docs/settings/privacy/#consent' ),
			array( 'de_CH', 'https://leitvia.com/de/docs/settings/privacy/#consent' ),
			array( 'en_GB', 'https://leitvia.com/docs/settings/privacy/#consent' ),
			array( 'fr_FR', 'https://leitvia.com/docs/settings/privacy/#consent' ),
		);
	}

	/**
	 * A path without anchor or with a trailing slash gets exactly one slash; the filter can change the URL.
	 */
	public function test_doc_url_without_anchor_and_filter(): void {
		$this->assertSame( 'https://leitvia.com/docs/settings/privacy/', Docs::url( 'settings/privacy', 'en_US' ) );
		$this->assertSame( 'https://leitvia.com/docs/settings/privacy/', Docs::url( 'settings/privacy/', 'en_US' ) );
		add_filter( 'leitvia_studio_doc_url', static fn( $url, $path, $locale ) => $locale . '|' . $path, 10, 3 );
		$this->assertSame( 'en_US|settings/privacy#a', Docs::url( 'settings/privacy#a', 'en_US' ) );
	}

	/**
	 * Without a choice a user gets the default mode of the site.
	 */
	public function test_mode_defaults_to_site_setting(): void {
		$user = self::factory()->user->create();
		$this->assertSame( 'simple', Mode::for_user( $user ) );
		leitvia_set_setting( 'general.default_mode', 'expert' );
		$this->assertSame( 'expert', Mode::for_user( $user ) );
		update_user_meta( $user, Mode::META, 'simple' );
		$this->assertSame( 'simple', Mode::for_user( $user ) );
	}

	/**
	 * A user writes their own mode through /wp/v2/users/me.
	 */
	public function test_user_can_set_own_mode_via_rest(): void {
		Mode::register();
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$other  = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$request = new WP_REST_Request( 'POST', '/wp/v2/users/me' );
		$request->set_body_params( array( 'meta' => array( Mode::META => 'expert' ) ) );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( 'expert', Mode::for_user( $editor ) );
		$this->assertSame( '', get_user_meta( $other, Mode::META, true ) );
	}

	/**
	 * A value other than simple or expert is refused and the stored mode stays.
	 */
	public function test_invalid_mode_rejected(): void {
		Mode::register();
		$user = self::factory()->user->create( array( 'role' => 'editor' ) );
		update_user_meta( $user, Mode::META, 'expert' );
		wp_set_current_user( $user );
		$request = new WP_REST_Request( 'POST', '/wp/v2/users/me' );
		$request->set_body_params( array( 'meta' => array( Mode::META => 'wizard' ) ) );
		$this->assertSame( 400, rest_do_request( $request )->get_status() );
		$this->assertSame( 'expert', get_user_meta( $user, Mode::META, true ) );
	}

	/**
	 * Sections whose cap the user lacks are missing from the screen data.
	 */
	public function test_client_data_hides_sections_without_cap(): void {
		self::without_sections();
		leitvia_studio_register_settings_section(
			'open',
			array(
				'option' => 'leitvia_test_demo',
				'cap'    => 'read',
				'fields' => array( 'a' => array( 'type' => 'string' ) ),
			)
		);
		leitvia_studio_register_settings_section(
			'closed',
			array(
				'option' => 'leitvia_test_shared',
				'fields' => array( 'a' => array( 'type' => 'string' ) ),
			)
		);
		Registry::register_all();
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$admin      = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertSame( array( 'open' ), array_column( Registry::client_data( $subscriber )['sections'], 'id' ) );
		$this->assertSame( array( 'open', 'closed' ), array_column( Registry::client_data( $admin )['sections'], 'id' ) );
	}

	/**
	 * A secret reaches the client only as set and last four characters.
	 */
	public function test_client_data_never_contains_secret(): void {
		self::secret_section();
		update_option( 'leitvia_test_demo', array( 'key' => 'sk-live-abcdef1234' ) );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$json  = (string) wp_json_encode( Registry::client_data( $admin ) );
		$this->assertStringNotContainsString( 'sk-live-abcdef', $json );
		$field = array_column( Registry::client_data( $admin )['sections'], null, 'id' )['sec']['fields'][0];
		$this->assertSame(
			array(
				'set'   => true,
				'last4' => '1234',
			),
			$field['value']
		);
		$this->assertTrue( $field['isSet'] );
	}

	/**
	 * Value is the effective one, isSet tells whether an own value is stored; doc links are full URLs.
	 */
	public function test_client_data_marks_set_values(): void {
		self::demo();
		update_option( 'leitvia_test_demo', array( 'b' => 'x' ) );
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$data   = Registry::client_data( $admin );
		$fields = array_column( array_column( $data['sections'], null, 'id' )['demo']['fields'], null, 'id' );
		$this->assertSame( array( true, 'x', true ), array( $fields['a']['value'], $fields['b']['value'], $fields['b']['isSet'] ) );
		$this->assertFalse( $fields['a']['isSet'] );
		$this->assertSame( 'https://leitvia.com/docs/x/', $fields['a']['docUrl'] );
		$this->assertContains( $data['mode'], array( 'simple', 'expert' ) );
	}

	/**
	 * The Pro tab shows only without Pro, under the own brand and while product notes show; the screen gets the plans of Pro and enum labels in the user's language.
	 */
	public function test_client_data_names_pro_and_labels(): void {
		leitvia_studio_register_settings_section(
			'demo',
			array(
				'option' => 'leitvia_test_demo',
				'fields' => array(
					'e' => array(
						'type'   => 'enum',
						'enum'   => array( 'x', 'y' ),
						'labels' => array( 'x' => 'Ex' ),
					),
				),
			)
		);
		Registry::register_all();
		$admin = self::factory()->user->create(
			array(
				'role'   => 'administrator',
				'locale' => 'de_DE',
			)
		);
		$data  = Registry::client_data( $admin );
		$this->assertTrue( $data['proTab'] );
		$this->assertSame( 'https://leitvia.com/de/preise/', $data['proUrl'] );
		$this->assertEquals( (object) array( 'x' => 'Ex' ), array_column( $data['sections'], null, 'id' )['demo']['fields'][0]['labels'] );
		add_filter( 'leitvia_studio_pro_active', '__return_true' );
		$this->assertFalse( Registry::client_data( $admin )['proTab'] );
		remove_filter( 'leitvia_studio_pro_active', '__return_true' );
		$brand = static fn( array $brand ): array => array( 'name' => 'Agency Builder' ) + $brand;
		add_filter( 'leitvia_studio_brand', $brand );
		$this->assertFalse( Registry::client_data( $admin )['proTab'] );
		remove_filter( 'leitvia_studio_brand', $brand );
		// Like the note on Pro: gone with hidden product notes and for a user who dismissed them.
		update_user_meta( $admin, \LeitviaStudio\Admin\Admin::NOTES_DISMISSED, 1 );
		$this->assertFalse( Registry::client_data( $admin )['proTab'] );
		delete_user_meta( $admin, \LeitviaStudio\Admin\Admin::NOTES_DISMISSED );
		$this->assertTrue( Registry::client_data( $admin )['proTab'] );
		leitvia_set_setting( 'general.hide_product_notes', true );
		$this->assertFalse( Registry::client_data( $admin )['proTab'] );
	}

	/**
	 * Registers the section val on leitvia_test_demo (b with default d, c secret) whose validate refuses b = bad at field
	 * b and records its calls, with the actions check (stores b = checked) and ping (edit_posts, fails), plus the section
	 * other on leitvia_test_shared, and closes the register.
	 *
	 * @param array<int, array<int, mixed>> $calls Arguments of each validate call.
	 */
	private static function validated_section( array &$calls ): void {
		self::without_sections();
		leitvia_studio_register_settings_section(
			'val',
			array(
				'option'   => 'leitvia_test_demo',
				'validate' => static function ( array $fresh, array $old ) use ( &$calls ) {
					$calls[] = array( $fresh, $old );
					return 'bad' === $fresh['b'] ? new WP_Error( 'leitvia_test_bad', 'B is bad.', array( 'field' => 'b' ) ) : true;
				},
				'actions'  => array(
					'check' => array(
						'label'    => 'Check now',
						'confirm'  => 'Check it?',
						'callback' => static function (): array {
							update_option( 'leitvia_test_demo', array( 'b' => 'checked' ) );
							return array( 'message' => 'Checked.' );
						},
					),
					'ping'  => array(
						'label'    => 'Ping',
						'cap'      => 'edit_posts',
						'callback' => static fn() => new WP_Error( 'leitvia_test_ping', 'No answer.' ),
					),
				),
				'fields'   => array(
					'b'   => array(
						'type'    => 'string',
						'default' => 'd',
					),
					'key' => array( 'type' => 'secret' ),
				),
			)
		);
		leitvia_studio_register_settings_section(
			'other',
			array(
				'option' => 'leitvia_test_shared',
				'fields' => array( 'c' => array( 'type' => 'string' ) ),
			)
		);
		Registry::register_all();
	}

	/**
	 * A validate error answers 400 with section and field and saves nothing, also not the other option of the request;
	 * the callback sees stored and submitted values merged, with defaults.
	 */
	public function test_validate_error_blocks_save_with_400(): void {
		$calls = array();
		self::validated_section( $calls );
		update_option( 'leitvia_test_demo', array( 'key' => 'secret-value' ) );
		$GLOBALS['wp_rest_server'] = null;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode(
				array(
					'leitvia_test_demo'   => array( 'b' => 'bad' ),
					'leitvia_test_shared' => array( 'c' => 'x' ),
				)
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'leitvia_test_bad', $response->get_data()['code'] );
		$this->assertSame(
			array(
				'status'  => 400,
				'section' => 'val',
				'field'   => 'b',
			),
			$response->get_data()['data']
		);
		$this->assertSame( array( 'key' => 'secret-value' ), get_option( 'leitvia_test_demo' ) );
		// The registered default of an unsaved option is an empty array.
		$this->assertSame( array(), get_option( 'leitvia_test_shared' ) );
		$this->assertSame(
			array(
				array(
					'b'   => 'bad',
					'key' => 'secret-value',
				),
				array(
					'b'   => 'd',
					'key' => 'secret-value',
				),
			),
			$calls[0]
		);
	}

	/**
	 * With validate on a section with an encoded secret, a REST save stores the secret encoded exactly once (first save
	 * and a later save of another field), and validate sees it as plain text.
	 */
	public function test_validate_keeps_secret_encoded_once(): void {
		$seen = array();
		self::without_sections();
		leitvia_studio_register_settings_section(
			'encval',
			array(
				'option'   => 'leitvia_test_demo',
				'validate' => static function ( array $fresh ) use ( &$seen ): bool {
					$seen[] = $fresh['tok'];
					return true;
				},
				'fields'   => array(
					'tok' => array(
						'type'   => 'secret',
						'encode' => static fn( string $plain ): string => 'enc:' . $plain,
						'decode' => static fn( string $stored ): string => (string) preg_replace( '/^enc:/', '', $stored ),
					),
					'b'   => array( 'type' => 'string' ),
				),
			)
		);
		Registry::register_all();
		$this->assertSame( 200, $this->put( array( 'tok' => 'plain-secret' ) )->get_status() );
		$this->assertSame( array( 'tok' => 'enc:plain-secret' ), get_option( 'leitvia_test_demo' ) );
		$this->assertSame( 200, $this->put( array( 'b' => 'x' ) )->get_status() );
		$this->assertSame(
			array(
				'tok' => 'enc:plain-secret',
				'b'   => 'x',
			),
			get_option( 'leitvia_test_demo' )
		);
		$this->assertSame( array( 'plain-secret', 'plain-secret' ), $seen );
	}

	/**
	 * Registry::set() runs validate too and refuses with false.
	 */
	public function test_validate_runs_on_set(): void {
		$calls = array();
		self::validated_section( $calls );
		$this->assertFalse( leitvia_set_setting( 'val.b', 'bad' ) );
		$this->assertSame( array(), get_option( 'leitvia_test_demo' ) );
		$this->assertTrue( leitvia_set_setting( 'val.b', 'good' ) );
		$this->assertSame( array( 'b' => 'good' ), get_option( 'leitvia_test_demo' ) );
		$this->assertCount( 2, $calls );
		$this->assertSame( 'd', $calls[1][1]['b'] );
	}

	/**
	 * The action route needs the action's capability, answers with the message and the section's values afterwards,
	 * 404 for an unknown action and 400 for an action that fails; client_data lists the actions the user may run.
	 */
	public function test_action_route_checks_cap_and_returns_values(): void {
		$calls = array();
		self::validated_section( $calls );
		$run                       = static function ( string $action ): WP_REST_Response {
			return rest_do_request( new WP_REST_Request( 'POST', '/leitvia-studio/v1/settings/val/actions/' . $action ) );
		};
		$GLOBALS['wp_rest_server'] = null;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $run( 'check' )->get_status() );
		// The editor may run ping (edit_posts), but the section needs manage_options as well.
		$this->assertSame( 403, $run( 'ping' )->get_status() );
		$this->assertSame( 403, $run( 'nope' )->get_status() );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->assertSame( 404, $run( 'nope' )->get_status() );
		$this->assertSame( 400, $run( 'ping' )->get_status() );
		$response = $run( 'check' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'message' => 'Checked.',
				'values'  => array(
					'b'   => 'checked',
					'key' => array(
						'set'   => false,
						'last4' => '',
					),
				),
			),
			$response->get_data()
		);
		$this->assertSame(
			array(
				array(
					'id'      => 'check',
					'label'   => 'Check now',
					'confirm' => 'Check it?',
				),
				array(
					'id'      => 'ping',
					'label'   => 'Ping',
					'confirm' => '',
				),
			),
			Registry::client_data( $admin )['sections'][0]['actions']
		);
	}

	/**
	 * An action gets the JSON body of the request as its input and may answer with data for the component of its
	 * section; a component without fields needs no option and registers none, a section with fields does.
	 */
	public function test_action_input_data_and_component_without_option(): void {
		self::without_sections();
		$this->setExpectedIncorrectUsage( 'LeitviaStudio\Settings\Registry::register_section' );
		leitvia_studio_register_settings_section(
			'list',
			array(
				'component'   => 'test/list',
				// A callable builds the description on every ask, so an action can change what it says.
				'description' => static fn(): string => 'Entries: <strong>' . count( (array) get_option( 'leitvia_test_list', array() ) ) . '</strong><script>x</script>',
				'actions'     => array(
					'add' => array(
						'label'    => 'Add',
						'callback' => static function ( array $input ): array {
							update_option( 'leitvia_test_list', array( $input['name'] ?? '' ) );
							return array(
								'message' => 'Added.',
								'data'    => array( 'name' => $input['name'] ?? '' ),
							);
						},
					),
				),
			)
		);
		leitvia_studio_register_settings_section(
			'broken',
			array(
				'component' => 'test/broken',
				'fields'    => array( 'a' => array( 'type' => 'string' ) ),
			)
		);
		Registry::register_all();
		$this->assertSame( array( 'list' ), array_keys( Registry::sections() ) );
		$this->assertArrayNotHasKey( '', get_registered_settings() );
		$this->assertContains( Registry::description( 'list' ), array( "<p>Entries: <strong>0</strong>x</p>\n", "<p>Entries: <strong>0</strong></p>\n" ), 'KSES before WordPress 7.2 keeps the text of a script, the HTML API drops it' );

		$GLOBALS['wp_rest_server'] = null;
		$admin                     = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$request = new WP_REST_Request( 'POST', '/leitvia-studio/v1/settings/list/actions/add' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( array( 'name' => 'Branches' ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		// KSES before WordPress 7.2 keeps the text of a script, the HTML API drops it.
		$x = str_contains( Registry::description( 'list' ), 'x</p>' ) ? 'x' : '';
		$this->assertSame(
			array(
				'message'     => 'Added.',
				'values'      => array(),
				'description' => "<p>Entries: <strong>1</strong>{$x}</p>\n",
				'data'        => array( 'name' => 'Branches' ),
			),
			$response->get_data()
		);
		$this->assertSame( array(), Registry::client_data( $admin )['sections'][0]['fields'] );
		$this->assertSame( "<p>Entries: <strong>1</strong>{$x}</p>\n", Registry::client_data( $admin )['sections'][0]['description'] );
		delete_option( 'leitvia_test_list' );
	}

	/**
	 * Every registered field follows docs/settings-regeln.md: label, help, level, doc for experts, secrets by name and as
	 * secrets without default or auto, option names by the scheme. Sections from Pro count once Pro is active.
	 */
	public function test_every_field_follows_the_rules(): void {
		$this->assertNotEmpty( Registry::sections() );
		foreach ( Registry::sections() as $id => $section ) {
			// A component without fields stores through routes of its own and has no option.
			if ( '' !== $section['option'] || ! $section['component'] || $section['fields'] ) {
				$this->assertMatchesRegularExpression( '/^leitvia_[a-z]+_[a-z_]+$/', $section['option'], "$id option name" );
			}
			$this->assertNotSame( '', $section['title'], "$id title" );
			foreach ( $section['fields'] as $key => $field ) {
				$this->assertNotSame( '', $field['label'], "$id.$key label" );
				$this->assertNotSame( '', $field['help'], "$id.$key help" );
				$this->assertContains( $field['level'], array( 'basic', 'expert' ), "$id.$key level" );
				$this->assertArrayHasKey( 'default', $field, "$id.$key default" );
				if ( 'expert' === $field['level'] ) {
					$this->assertNotSame( '', $field['doc'], "$id.$key doc" );
				}
				if ( preg_match( '/(key|token|secret|password)$/', (string) $key ) ) {
					$this->assertSame( 'secret', $field['type'], "$id.$key must be a secret" );
				}
				if ( 'secret' === $field['type'] ) {
					$this->assertSame( '', $field['default'], "$id.$key secret default" );
					$this->assertArrayNotHasKey( 'auto', $field, "$id.$key secret auto" );
				}
			}
		}
	}

	/**
	 * The wizard argument true means the company step; false stays off; a step name stays as it is.
	 */
	public function test_wizard_true_means_company(): void {
		$step = static fn( $wizard ): string|bool => LeitviaStudio\Settings\Field::normalize( array( 'wizard' => $wizard ) )['wizard'];
		$this->assertSame( 'company', $step( true ) );
		$this->assertSame( '', $step( false ) );
		$this->assertSame( 'look', $step( 'look' ) );
		$this->assertSame( 'pages', $step( 'pages' ) );
	}

	/**
	 * A step the wizard does not know is a mistake of the section and counts as no step.
	 */
	public function test_wizard_rejects_unknown_step(): void {
		$this->setExpectedIncorrectUsage( 'LeitviaStudio\Settings\Field::normalize' );
		$this->assertSame( '', LeitviaStudio\Settings\Field::normalize( array( 'wizard' => 'nope' ) )['wizard'] );
	}

	/**
	 * The screen gets the step of every field as a string, '' for fields outside the wizard.
	 */
	public function test_client_data_carries_wizard_step(): void {
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$fields = array();
		foreach ( Registry::client_data( $admin )['sections'] as $section ) {
			$fields += array_column( $section['fields'], 'wizard', 'id' );
		}
		$this->assertSame( 'look', $fields['motion'] );
		$this->assertSame( 'pages', $fields['consent_embeds'] );
		$this->assertSame( 'company', $fields['organization_city'] );
		$this->assertSame( '', $fields['reading_progress'] );
	}

	/**
	 * Legal form and register are expert fields of the company step with an own doc anchor; they save as plain text.
	 */
	public function test_new_business_fields_follow_rules(): void {
		foreach ( array( 'organization_legal_form', 'organization_register' ) as $key ) {
			$field = Registry::sections()['business']['fields'][ $key ];
			$this->assertSame( 'company', $field['wizard'], $key );
			$this->assertSame( 'expert', $field['level'], $key );
			$this->assertSame( 'settings/business#' . str_replace( '_', '-', $key ), $field['doc'], $key );
			$this->assertSame( '', $field['default'], $key );
			$this->assertSame( 'GmbH', LeitviaStudio\Settings\Field::sanitize( $field, '<b>GmbH</b>' ), $key );
		}
	}
}
