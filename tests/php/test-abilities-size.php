<?php
/**
 * Size of the agent context: short descriptions, closed input schemas, tool groups and the tool list of the MCP server.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Mcp\Context;
use LeitviaStudio\Mcp\OAuth\OAuth;
use LeitviaStudio\Mcp\Protocol_Error;
use LeitviaStudio\Mcp\Tools;

/**
 * Every MCP client loads tools/list into its context, so descriptions stay short and the details sit in meta details.
 */
class Test_Abilities_Size extends WP_UnitTestCase {

	/**
	 * Most characters of an ability description; the full rules go to meta details (Abilities::with_details()).
	 */
	private const MAX_DESCRIPTION = 600;

	/**
	 * Most bytes of tools/list for one group of tools.
	 */
	private const MAX_GROUP_LIST = 200 * 1024;

	/**
	 * Abilities handed to core, an agent signed in.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		_register_theme_block_patterns();
		wp_get_abilities();
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
	}

	/**
	 * Studio state of the next test.
	 */
	public function tear_down(): void {
		parent::tear_down();
		leitvia_studio()->reset_for_tests();
	}

	/**
	 * The abilities of the Studio registry.
	 *
	 * @return array<string, WP_Ability>
	 */
	private static function abilities(): array {
		$abilities = array();
		foreach ( array_keys( leitvia_studio()->registry( 'abilities' )->all() ) as $name ) {
			$ability = wp_get_ability( $name );
			if ( null !== $ability ) {
				$abilities[ $name ] = $ability;
			}
		}
		return $abilities;
	}

	/**
	 * Every description is at most 600 characters; where rules did not fit, meta details holds the full text, which
	 * starts no shorter than the description.
	 */
	public function test_descriptions_under_600_chars(): void {
		$abilities = self::abilities();
		$this->assertGreaterThan( 50, count( $abilities ) );
		$long = array();
		foreach ( $abilities as $name => $ability ) {
			$length = mb_strlen( $ability->get_description() );
			if ( $length > self::MAX_DESCRIPTION ) {
				$long[] = "{$name}: {$length}";
			}
			$details = (string) $ability->get_meta_item( 'details', '' );
			if ( '' !== $details ) {
				$this->assertGreaterThan( $length, mb_strlen( $details ), $name );
			}
		}
		$this->assertSame( array(), $long );
		$this->assertStringContainsString( 'leitvia/compose-page', (string) wp_get_ability( 'leitvia/update-block' )->get_meta_item( 'details' ) );
	}

	/**
	 * Every input schema is an object that takes no property it does not name, so an agent learns of a typo at once.
	 */
	public function test_input_schemas_closed(): void {
		$open = array();
		foreach ( self::abilities() as $name => $ability ) {
			$schema = $ability->get_input_schema();
			if ( 'object' !== ( $schema['type'] ?? '' ) || false !== ( $schema['additionalProperties'] ?? null ) ) {
				$open[] = $name;
			}
		}
		$this->assertSame( array(), $open );
		foreach ( array( 'leitvia/get-site-health', 'leitvia/list-building-blocks', 'leitvia/list-recipes' ) as $name ) {
			$this->assertWPError( wp_get_ability( $name )->validate_input( array( 'unknown' => 1 ) ), $name );
			$this->assertTrue( wp_get_ability( $name )->validate_input( array() ), $name );
		}
	}

	/**
	 * The parameter group names setup, build or maintain, always with read; anything else lists every tool.
	 */
	public function test_tool_groups_from_the_parameter(): void {
		$this->assertSame( array( 'read', 'build' ), Tools::groups( 'build' ) );
		$this->assertSame( array( 'read', 'setup', 'build' ), Tools::groups( 'setup, BUILD' ) );
		$this->assertSame( array( 'read' ), Tools::groups( 'read' ) );
		$this->assertSame( array(), Tools::groups( 'everything' ) );
		$this->assertSame( array(), Tools::groups( '' ) );
	}

	/**
	 * A connection with a group lists only the read tools and those of the group, yet calls any tool; each group stays
	 * under 200 KB.
	 */
	public function test_tool_groups_limit_list_and_call(): void {
		$all      = array_column( Tools::list( new Context( '2026-07-28', true ) )['tools'], 'name' );
		$build    = new Context( '2026-07-28', true, array(), '', Tools::groups( 'build' ) );
		$names    = array_column( Tools::list( $build )['tools'], 'name' );
		$registry = leitvia_studio()->registry( 'abilities' );
		$this->assertContains( 'leitvia-update-block', $names );
		$this->assertContains( 'leitvia-get-page-outline', $names );
		$this->assertNotContains( 'leitvia-trash-content', $names );
		$this->assertLessThan( count( $all ), count( $names ) );
		foreach ( $names as $name ) {
			$this->assertContains( $registry->get( Tools::abilities()[ $name ]->get_name() )['group'], array( 'read', 'build' ), $name );
		}
		foreach ( array( 'read', 'setup', 'build', 'maintain' ) as $group ) {
			$size = strlen( (string) wp_json_encode( Tools::list( new Context( '2026-07-28', true, array(), '', Tools::groups( $group ) ) ) ) );
			$this->assertLessThan( self::MAX_GROUP_LIST, $size, $group );
		}
		$result = Tools::call(
			array(
				'name'      => 'leitvia-trash-content',
				'arguments' => array(
					'post'      => 999999,
					'base_hash' => '',
				),
			),
			$build
		);
		$this->assertTrue( $result['isError'] );
		$this->assertNotEmpty( json_decode( $result['content'][0]['text'], true )['code'], 'The ability answers, not the protocol.' );
		$this->expectException( Protocol_Error::class );
		Tools::call( array( 'name' => 'leitvia-no-such-tool' ), $build );
	}

	/**
	 * Over the route, ?group=read limits tools/list; the address with the parameter stays the resource of OAuth tokens.
	 */
	public function test_group_parameter_of_the_route(): void {
		$request = new WP_REST_Request( 'POST', '/leitvia-studio/v1/mcp' );
		$request->set_query_params( array( 'group' => 'read' ) );
		foreach (
			array(
				'Content-Type'         => 'application/json',
				'Accept'               => 'application/json, text/event-stream',
				'MCP-Protocol-Version' => '2026-07-28',
				'Mcp-Method'           => 'tools/list',
			) as $header => $value
		) {
			$request->set_header( $header, $value );
		}
		$request->set_body(
			(string) wp_json_encode(
				array(
					'jsonrpc' => '2.0',
					'id'      => 1,
					'method'  => 'tools/list',
					'params'  => array(
						'_meta' => array(
							'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
							'io.modelcontextprotocol/clientCapabilities' => new stdClass(),
							'io.modelcontextprotocol/clientInfo' => array(
								'name'    => 'test',
								'version' => '1.0.0',
							),
						),
					),
				)
			)
		);
		$tools = rest_get_server()->dispatch( $request )->get_data()['result']['tools'];
		$this->assertCount( count( leitvia_studio()->registry( 'abilities' )->all( array( 'group' => 'read' ) ) ), $tools );
		$this->assertTrue( OAuth::same_resource( add_query_arg( 'group', 'build', OAuth::resource() ) ) );
		$this->assertFalse( OAuth::same_resource( add_query_arg( 'other', '1', OAuth::resource() ) ) );
	}

	/**
	 * A description repeated inside a tool, such as those of the blocks inside a block, goes out once.
	 */
	public function test_descriptions_once_per_tool(): void {
		$tool  = array_column( Tools::list()['tools'], null, 'name' )['leitvia-update-block'];
		$texts = array();
		array_walk_recursive(
			$tool,
			static function ( $value, $key ) use ( &$texts ): void {
				if ( 'description' === $key && is_string( $value ) ) {
					$texts[] = $value;
				}
			}
		);
		$this->assertSame( array_values( array_unique( $texts ) ), $texts );
		$raw = (string) wp_json_encode( wp_get_ability( 'leitvia/update-block' )->get_input_schema() );
		$this->assertGreaterThan( 1, substr_count( $raw, 'HTML anchor (id) of a block' ), 'The input schema itself keeps every description.' );
		$this->assertSame( 1, substr_count( (string) wp_json_encode( $tool ), 'HTML anchor (id) of a block' ) );
	}

	/**
	 * The large result of get-contract comes as text only, without structuredContent and outputSchema.
	 */
	public function test_contract_result_without_double_json(): void {
		$result = Tools::call( array( 'name' => 'leitvia-get-contract' ), new Context( '2026-07-28', true ) );
		$this->assertArrayNotHasKey( 'structuredContent', $result );
		$this->assertSame( wp_get_ability( 'leitvia/get-contract' )->execute(), json_decode( $result['content'][0]['text'], true ) );
		$this->assertArrayNotHasKey( 'outputSchema', array_column( Tools::list()['tools'], null, 'name' )['leitvia-get-contract'] );
		$this->assertArrayHasKey( 'outputSchema', array_column( Tools::list()['tools'], null, 'name' )['leitvia-get-tokens'] );
	}
}
