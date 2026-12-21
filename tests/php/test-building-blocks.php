<?php
/**
 * Building blocks: registry, schema, REST list and the ability add-building-block.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Extension\Studio;
use LeitviaStudio\Gateway\Building_Blocks;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;

/**
 * The registry building_blocks checks its entries against the schemas, the REST route lists them with their state.
 *
 * @group multisite
 */
class Test_Building_Blocks extends WP_UnitTestCase {

	/**
	 * Leitvia theme, an empty content model, the abilities handed to core.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		_register_theme_block_patterns();
		wp_clean_theme_json_cache();
		delete_option( Model::OPTION );
		Model::forget();
		self::boot();
	}

	/**
	 * Removes the abilities, the test types and the block.
	 */
	public function tear_down(): void {
		self::unregister();
		remove_all_actions( 'leitvia_studio_init', 20 );
		foreach ( array( 'lv_note', 'lv_memo' ) as $type ) {
			if ( post_type_exists( $type ) ) {
				unregister_post_type( $type );
			}
		}
		if ( taxonomy_exists( 'lv_note_topic' ) ) {
			unregister_taxonomy( 'lv_note_topic' );
		}
		if ( isset( get_registered_settings()[ Registrar::SETTING_PREFIX . 'notes_owner' ] ) ) {
			unregister_setting( Registrar::SETTINGS_GROUP, Registrar::SETTING_PREFIX . 'notes_owner' );
		}
		Model::forget();
		wp_clean_theme_json_cache();
		parent::tear_down();
		leitvia_studio()->reset_for_tests();
	}

	/**
	 * Runs leitvia_studio_init again and hands the abilities to core.
	 */
	private static function boot(): void {
		self::unregister();
		wp_get_abilities();
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	/**
	 * Unregisters the abilities of Leitvia and the category.
	 */
	private static function unregister(): void {
		foreach ( wp_get_abilities() as $ability ) {
			if ( 'leitvia' === $ability->get_category() ) {
				wp_unregister_ability( $ability->get_name() );
			}
		}
		if ( wp_has_ability_category( 'leitvia' ) ) {
			wp_unregister_ability_category( 'leitvia' );
		}
	}

	/**
	 * The block Notes: a post type with a field, a taxonomy, a relation, a setting with its default and two samples.
	 *
	 * @return array<string, mixed>
	 */
	public static function block(): array {
		return array(
			'title'       => 'Notes',
			'description' => 'Short notes with topics.',
			'icon'        => 'dashicons-edit',
			'model'       => array(
				'postTypes'  => array(
					'lv_note' => array(
						'label'         => 'Notes',
						'singularLabel' => 'Note',
						'supports'      => array( 'title', 'editor', 'excerpt' ),
						'fields'        => array(
							'note_mood' => array(
								'type'  => 'text',
								'label' => 'Mood',
							),
						),
					),
				),
				'taxonomies' => array(
					'lv_note_topic' => array(
						'label'         => 'Topics',
						'singularLabel' => 'Topic',
						'hierarchical'  => true,
						'postTypes'     => array( 'lv_note' ),
					),
				),
				'relations'  => array(
					'note_related' => array(
						'label'    => 'Related notes',
						'from'     => 'lv_note',
						'to'       => 'lv_note',
						'multiple' => true,
					),
				),
				'settings'   => array(
					'notes_owner' => array(
						'type'  => 'text',
						'label' => 'Owner of the notes',
					),
				),
			),
			'patterns'    => array( 'leitvia/content-faq' ),
			'settings'    => array( 'notes_owner' => 'Ada' ),
			'samples'     => dirname( __DIR__ ) . '/fixtures/building-blocks/notes.json',
		);
	}

	/**
	 * Registers blocks on leitvia_studio_init and boots again.
	 *
	 * @param array<string, array<string, mixed>> $blocks Entries by name, owner leitvia-studio.
	 */
	public static function register_blocks( array $blocks ): void {
		add_action(
			'leitvia_studio_init',
			static function ( Studio $studio ) use ( $blocks ): void {
				foreach ( $blocks as $name => $block ) {
					$studio->registry( 'building_blocks' )->register( $name, $block, 'leitvia-studio' );
				}
			},
			20
		);
		self::boot();
	}

	/**
	 * A valid block registers; one without model, with a model the content model schema refuses or with samples that
	 * are neither callable nor a path is refused.
	 */
	public function test_registry_checks_the_schemas(): void {
		$this->setExpectedIncorrectUsage( 'LeitviaStudio\Extension\Registry::register' );
		$broken_model                                  = self::block();
		$broken_model['model']['postTypes']['lv_note'] = array( 'label' => 'Notes' );
		$broken_icon                                   = array( 'icon' => 'star' ) + self::block();
		$broken_samples                                = array( 'samples' => 42 ) + self::block();
		$without_model                                 = self::block();
		unset( $without_model['model'] );
		self::register_blocks(
			array(
				'leitvia/notes'         => self::block(),
				'leitvia/memos'         => array( 'samples' => static fn(): array => array() ) + self::block(),
				'leitvia/broken-model'  => $broken_model,
				'leitvia/broken-icon'   => $broken_icon,
				'leitvia/broken-sample' => $broken_samples,
				'leitvia/no-model'      => $without_model,
			)
		);
		$registry = leitvia_studio()->registry( 'building_blocks' );
		$this->assertNotNull( $registry->get( 'leitvia/notes' ) );
		$this->assertNotNull( $registry->get( 'leitvia/memos' ) );
		foreach ( array( 'leitvia/broken-model', 'leitvia/broken-icon', 'leitvia/broken-sample', 'leitvia/no-model' ) as $name ) {
			$this->assertNull( $registry->get( $name ), $name );
		}
	}

	/**
	 * A block is installed once every key of its model is in the content model; samples come from the path.
	 */
	public function test_installed_and_samples(): void {
		$block = self::block();
		$this->assertFalse( Building_Blocks::installed( $block ) );
		update_option( Model::OPTION, array( 'version' => 1 ) + $block['model'] );
		Model::forget();
		$this->assertTrue( Building_Blocks::installed( $block ) );
		$samples = Building_Blocks::samples( $block );
		$this->assertSame( array( 'lv_note' ), array_column( $samples, 'postType' ) );
		$this->assertCount( 2, $samples[0]['entries'] );
		$this->assertSame( array(), Building_Blocks::samples( array( 'samples' => '/no/such/file.json' ) + $block ) );
		$this->assertSame( array( 'lv_note' ), array_column( Building_Blocks::samples( array( 'samples' => static fn(): array => array( $samples[0] ) ) + $block ), 'postType' ) );
	}

	/**
	 * A site stored the model of an older version of a block: a field the block declares now comes in on the next
	 * request, stored fields and other entries keep what the site holds, and a block the site never added stays out.
	 */
	public function test_refresh_adds_new_fields_of_a_stored_block(): void {
		$old = self::block()['model'];
		unset( $old['postTypes']['lv_note']['fields'], $old['relations'], $old['settings'] );
		$old['taxonomies']['lv_note_topic']['label'] = 'Themes';
		update_option( Model::OPTION, array( 'version' => 1 ) + $old );
		$memo = array(
			'postTypes' => array(
				'lv_memo' => array(
					'fields' => array(
						'memo_due' => array(
							'type'  => 'date',
							'label' => 'Due',
						),
					),
				) + self::block()['model']['postTypes']['lv_note'],
			),
		);
		self::register_blocks(
			array(
				'leitvia/notes' => self::block(),
				'leitvia/memos' => array( 'model' => $memo ) + self::block(),
			)
		);
		Building_Blocks::refresh();
		$stored = Model::stored();
		$this->assertSame( array( 'note_mood' ), array_keys( $stored['postTypes']['lv_note']['fields'] ) );
		$this->assertSame( 'Themes', $stored['taxonomies']['lv_note_topic']['label'] );
		$this->assertArrayNotHasKey( 'lv_memo', $stored['postTypes'] );
		$this->assertArrayNotHasKey( 'relations', $stored );
		$this->assertArrayHasKey( 'note_mood', Model::current()['postTypes']['lv_note']['fields'] );

		$stored['postTypes']['lv_note']['fields']['note_mood']['label'] = 'Feeling';
		update_option( Model::OPTION, $stored );
		Building_Blocks::refresh();
		$this->assertSame( 'Feeling', Model::stored()['postTypes']['lv_note']['fields']['note_mood']['label'], 'a stored field stays' );
	}

	/**
	 * A site that stored a block before facts, format and unit existed gets the keys the block declares now on its
	 * stored fields, and only those: its label and a facts true it set itself stay, a field of another type gets no
	 * format, and an unchanged model is not written again.
	 */
	public function test_refresh_adds_display_keys_to_stored_fields(): void {
		$block  = self::block();
		$fields = &$block['model']['postTypes']['lv_note']['fields'];
		$fields = array(
			'note_mood'  => array(
				'type'  => 'text',
				'label' => 'Mood',
				'facts' => false,
			),
			'note_price' => array(
				'type'   => 'number',
				'label'  => 'Price',
				'format' => 'money',
				'unit'   => '€',
			),
			'note_area'  => array(
				'type'   => 'number',
				'label'  => 'Area',
				'format' => 'area',
				'facts'  => false,
			),
			'note_size'  => array(
				'type'   => 'number',
				'label'  => 'Size',
				'format' => 'area',
			),
		);
		unset( $fields );
		$old = $block['model'];
		$old['postTypes']['lv_note']['fields']['note_mood']  = array(
			'type'  => 'text',
			'label' => 'Feeling',
		);
		$old['postTypes']['lv_note']['fields']['note_price'] = array(
			'type'  => 'number',
			'label' => 'Price in euros',
		);
		$old['postTypes']['lv_note']['fields']['note_area']  = array(
			'type'  => 'number',
			'label' => 'Area',
			'facts' => true,
		);
		$old['postTypes']['lv_note']['fields']['note_size']  = array(
			'type'  => 'text',
			'label' => 'Size',
		);
		update_option( Model::OPTION, array( 'version' => 1 ) + $old );
		self::register_blocks( array( 'leitvia/notes' => $block ) );
		Building_Blocks::refresh();
		$stored = Model::stored()['postTypes']['lv_note']['fields'];
		$this->assertSame(
			array(
				'type'  => 'text',
				'label' => 'Feeling',
				'facts' => false,
			),
			$stored['note_mood'],
			'facts false joins, the label stays'
		);
		$this->assertSame( 'Price in euros', $stored['note_price']['label'] );
		$this->assertSame( array( 'money', '€' ), array( $stored['note_price']['format'], $stored['note_price']['unit'] ) );
		$this->assertTrue( $stored['note_area']['facts'], 'facts true of the site stays' );
		$this->assertSame( 'area', $stored['note_area']['format'] );
		$this->assertArrayNotHasKey( 'format', $stored['note_size'], 'no format for a field of another type' );

		$writes = 0;
		$count  = static function () use ( &$writes ): void {
			++$writes;
		};
		add_action( 'update_option_' . Model::OPTION, $count );
		Building_Blocks::refresh();
		remove_action( 'update_option_' . Model::OPTION, $count );
		$this->assertSame( 0, $writes, 'nothing new, nothing written' );
	}

	/**
	 * A taxonomy a block declares now comes in for a site that stored the block before, so the block counts as
	 * installed again; a stored taxonomy keeps what the site holds.
	 */
	public function test_refresh_adds_new_taxonomy_to_installed_block(): void {
		$old = self::block()['model'];
		unset( $old['taxonomies'] );
		update_option( Model::OPTION, array( 'version' => 1 ) + $old );
		self::register_blocks( array( 'leitvia/notes' => self::block() ) );
		$this->assertFalse( Building_Blocks::installed( self::block() ) );
		Building_Blocks::refresh();
		$stored = Model::stored();
		$this->assertSame( array( 'lv_note_topic' ), array_keys( $stored['taxonomies'] ) );
		$this->assertTrue( Building_Blocks::installed( self::block() ) );

		$stored['taxonomies']['lv_note_topic']['label'] = 'Themes';
		update_option( Model::OPTION, $stored );
		Building_Blocks::refresh();
		$this->assertSame( 'Themes', Model::stored()['taxonomies']['lv_note_topic']['label'], 'a stored taxonomy stays' );
	}

	/**
	 * A stored setting gets bindable when the block declares it now and the site lacks the key (update-site-values then
	 * writes it); its label stays, and a bindable false of the site stays too.
	 */
	public function test_refresh_joins_bindable_of_stored_setting(): void {
		$block = self::block();
		update_option( Model::OPTION, array( 'version' => 1 ) + $block['model'] );
		$block['model']['settings']['notes_owner'] = array( 'bindable' => true ) + $block['model']['settings']['notes_owner'];
		self::register_blocks( array( 'leitvia/notes' => $block ) );
		$stored                                     = Model::stored();
		$stored['settings']['notes_owner']['label'] = 'Keeper';
		update_option( Model::OPTION, $stored );
		Building_Blocks::refresh();
		$setting = Model::stored()['settings']['notes_owner'];
		$this->assertTrue( $setting['bindable'] );
		$this->assertSame( 'Keeper', $setting['label'] );

		$stored                                        = Model::stored();
		$stored['settings']['notes_owner']['bindable'] = false;
		update_option( Model::OPTION, $stored );
		Building_Blocks::refresh();
		$this->assertFalse( Model::stored()['settings']['notes_owner']['bindable'], 'a bindable false of the site stays' );
	}

	/**
	 * GET /leitvia-studio/v1/building-blocks: people who may edit the theme get every block with its state.
	 */
	public function test_rest_list(): void {
		self::register_blocks( array( 'leitvia/notes' => self::block() ) );
		$request = static fn(): WP_REST_Response => rest_do_request( new WP_REST_Request( 'GET', '/leitvia-studio/v1/building-blocks' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $request()->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $request();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'name'        => 'leitvia/notes',
				'owner'       => 'leitvia-studio',
				'title'       => 'Notes',
				'description' => 'Short notes with topics.',
				'icon'        => 'dashicons-edit',
				'installed'   => false,
				'postTypes'   => array( 'lv_note' ),
				'taxonomies'  => array( 'lv_note_topic' ),
				'patterns'    => array( 'leitvia/content-faq' ),
				'sampleCount' => 2,
			),
			$response->get_data()[0]
		);
	}

	/**
	 * Adds a block through the ability.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	private function add( array $input = array( 'name' => 'leitvia/notes' ) ): array {
		$result = wp_get_ability( 'leitvia/add-building-block' )->execute( $input );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_code() . ': ' . $result->get_error_message() : '' );
		foreach ( $result['steps'] as $step ) {
			$this->assertNotSame( 'rejected', $step['status'], wp_json_encode( $step ) );
		}
		return $result;
	}

	/**
	 * Statuses of the steps of one kind.
	 *
	 * @param array<string, mixed> $result Result.
	 * @param string               $step   Step name.
	 * @return list<string>
	 */
	private static function statuses( array $result, string $step ): array {
		return array_values( array_column( array_filter( $result['steps'], static fn( array $s ): bool => $step === $s['step'] ), 'status' ) );
	}

	/**
	 * Sample notes on the site, any status.
	 *
	 * @return list<WP_Post>
	 */
	private static function notes(): array {
		return get_posts(
			array(
				'post_type'   => 'lv_note',
				'post_status' => 'any',
				'numberposts' => -1,
				'orderby'     => 'menu_order',
				'order'       => 'ASC',
			)
		);
	}

	/**
	 * Everything at "suggest", so every write waits in a package unless the run settles.
	 */
	private static function suggest(): void {
		update_option(
			Gateway::OPTION,
			array(
				'overrides' => array(
					'areas' => array_fill_keys( array( 'content', 'structure', 'design' ), 'suggest' ),
					'kinds' => array(),
				),
			) + Gateway::DEFAULTS
		);
	}

	/**
	 * A person in the standard profile who asks to settle adds the block in one go: the change package is applied for
	 * them, the types exist, the setting has its default, terms and relation are set and the samples are drafts. A
	 * second run adds nothing.
	 */
	public function test_person_adds_a_block_in_one_go(): void {
		self::register_blocks( array( 'leitvia/notes' => self::block() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$result = $this->add(
			array(
				'name'   => 'leitvia/notes',
				'settle' => true,
			)
		);
		$this->assertSame( 'leitvia/notes', $result['buildingBlock'] );
		$this->assertSame( 0, $result['package'], wp_json_encode( $result['steps'] ) );
		$this->assertNotContains( 'waiting', array_column( $result['steps'], 'status' ), wp_json_encode( $result['steps'] ) );
		$this->assertSame( array( 'live' ), self::statuses( $result, 'contentModel' ) );
		$this->assertSame( array( 'live' ), self::statuses( $result, 'blockSettings' ) );
		$this->assertTrue( post_type_exists( 'lv_note' ) );
		$this->assertTrue( Building_Blocks::installed( self::block() ) );
		$this->assertSame( 'Ada', get_option( Registrar::SETTING_PREFIX . 'notes_owner' ) );

		$notes = self::notes();
		$this->assertSame( array( 'first-note', 'second-note' ), wp_list_pluck( $notes, 'post_name' ) );
		$this->assertSame( array( 'draft', 'draft' ), wp_list_pluck( $notes, 'post_status' ) );
		$this->assertSame( 'calm', get_post_meta( $notes[0]->ID, 'note_mood', true ) );
		$this->assertSame( array( 'garden' ), wp_get_post_terms( $notes[0]->ID, 'lv_note_topic', array( 'fields' => 'slugs' ) ) );
		$this->assertSame( array( $notes[0]->ID ), array_map( 'intval', (array) get_post_meta( $notes[1]->ID, 'note_related', true ) ) );
		$this->assertNotFalse( get_term_by( 'slug', 'kitchen', 'lv_note_topic' ) );

		$again = $this->add(
			array(
				'name'   => 'leitvia/notes',
				'settle' => true,
			)
		);
		foreach ( $again['steps'] as $step ) {
			$this->assertContains( $step['status'], array( 'unchanged', 'exists' ), wp_json_encode( $step ) );
		}
		$this->assertCount( 2, self::notes() );
	}

	/**
	 * A date and time setting with minutes only, as kit files give it, is stored once the package is applied: the
	 * date-time check of the setting ran before the seconds were added and kept the empty value.
	 */
	public function test_datetime_setting_with_minutes_is_stored(): void {
		$block                                  = self::block();
		$block['model']['settings']['notes_at'] = array(
			'type'  => 'datetime',
			'label' => 'Notes from',
		);
		$block['settings']['notes_at']          = '2028-10-12T09:00';
		self::register_blocks( array( 'leitvia/notes' => $block ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::suggest();
		$settle = array(
			'name'   => 'leitvia/notes',
			'settle' => true,
		);
		try {
			// At suggest the settings wait in the package, which the settling run applies (Packages::apply()).
			$result = $this->add( $settle );
			$this->assertSame( 0, $result['package'], wp_json_encode( $result ) );
			$this->assertSame( '2028-10-12T09:00:00', get_option( Registrar::SETTING_PREFIX . 'notes_at' ) );
			$this->assertSame( array( 'exists', 'exists' ), self::statuses( $this->add( $settle ), 'blockSettings' ), 'nothing to propose again' );
		} finally {
			unregister_setting( Registrar::SETTINGS_GROUP, Registrar::SETTING_PREFIX . 'notes_at' );
		}
	}

	/**
	 * Only a person in the admin who asks to settle gets the package applied: without settle, with an application
	 * password or over MCP it waits, as for an agent; with settle it is applied and listed under applied.
	 */
	public function test_settle_only_on_request_of_a_person_in_the_admin(): void {
		self::register_blocks( array( 'leitvia/notes' => self::block() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::suggest();
		$settle = array(
			'name'   => 'leitvia/notes',
			'settle' => true,
		);
		$waits  = function ( array $result ): void {
			$this->assertGreaterThan( 0, $result['package'], wp_json_encode( $result ) );
			$this->assertArrayNotHasKey( 'applied', $result );
			$this->assertSame( array( 'package' ), self::statuses( $result, 'contentModel' ) );
			$this->assertFalse( post_type_exists( 'lv_note' ) );
			Packages::reject( $result['package'] );
		};

		$waits( $this->add() );

		$GLOBALS['wp_rest_application_password_uuid'] = wp_generate_uuid4();
		try {
			$waits( $this->add( $settle ) );
		} finally {
			unset( $GLOBALS['wp_rest_application_password_uuid'] );
		}

		$route                                   = $GLOBALS['wp']->query_vars['rest_route'] ?? null;
		$GLOBALS['wp']->query_vars['rest_route'] = '/leitvia-studio/v1/mcp';
		try {
			$waits( $this->add( $settle ) );
		} finally {
			$GLOBALS['wp']->query_vars['rest_route'] = $route;
		}

		$result = $this->add( $settle );
		$this->assertSame( 0, $result['package'], wp_json_encode( $result ) );
		$this->assertNotEmpty( $result['applied'] );
		$this->assertArrayNotHasKey( 'partial', $result );
		$this->assertTrue( post_type_exists( 'lv_note' ) );
		foreach ( $result['applied'] as $id ) {
			$this->assertSame( 'applied', Packages::state( $id ) );
		}
	}

	/**
	 * Content at "suggest": the sample a relation points to waits in the package, so a run that settles applies it
	 * before the entry that links to it; the relation is set and nothing waits.
	 */
	public function test_settled_run_resolves_relations_at_suggest(): void {
		self::register_blocks( array( 'leitvia/notes' => self::block() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::suggest();
		$result = $this->add(
			array(
				'name'   => 'leitvia/notes',
				'settle' => true,
			)
		);
		$this->assertNotContains( 'waiting', array_column( $result['steps'], 'status' ), wp_json_encode( $result['steps'] ) );
		$this->assertNotContains( 'package', array_column( $result['steps'], 'status' ), wp_json_encode( $result['steps'] ) );
		$notes = self::notes();
		$this->assertSame( array( 'first-note', 'second-note' ), wp_list_pluck( $notes, 'post_name' ) );
		$this->assertSame( array( $notes[0]->ID ), array_map( 'intval', (array) get_post_meta( $notes[1]->ID, 'note_related', true ) ) );
	}

	/**
	 * A package a settled run applies only in part is not reported as applied: partial names it with its errors, and
	 * the later writes of the run join it instead of a second package with the same key.
	 */
	public function test_partial_settle_is_reported_and_reused(): void {
		self::register_blocks( array( 'leitvia/notes' => self::block() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::suggest();
		$option = Registrar::SETTING_PREFIX . 'notes_owner';
		// The default setting is proposed, then changed by hand: applying it conflicts.
		$change = static function ( $op, array $result ) use ( $option ): void {
			if ( 'package' === $result['mode'] && $option === $op->option() ) {
				update_option( $option, 'Grace' );
			}
		};
		add_action( 'leitvia_studio_gateway_executed', $change, 10, 2 );
		$result = $this->add(
			array(
				'name'   => 'leitvia/notes',
				'settle' => true,
			)
		);
		remove_action( 'leitvia_studio_gateway_executed', $change, 10 );

		$this->assertCount( 1, $result['partial'], wp_json_encode( $result ) );
		$partial = $result['partial'][0];
		$this->assertNotContains( $partial['package'], $result['applied'] );
		$this->assertSame( 'partial', Packages::state( $partial['package'] ) );
		$this->assertSame( array( 'leitvia_stale_hash' ), array_values( array_unique( array_column( $partial['errors'], 'code' ) ) ) );
		$this->assertSame( $partial['package'], $result['package'] );
		$this->assertSame( 'Grace', get_option( $option ) );
		$this->assertSame( array( 'package' ), self::statuses( $result, 'blockSettings' ) );

		// The second note was written after the package was applied in part, into the same package.
		$posts = array_column( array_column( Packages::operations( $partial['package'] ), 'state' ), 'post_name' );
		$this->assertSame( array( 'first-note', 'second-note' ), array_values( array_intersect( $posts, array( 'first-note', 'second-note' ) ) ) );
		$keyed = get_posts(
			array(
				'post_type'   => Packages::POST_TYPE,
				'post_status' => 'private',
				'fields'      => 'ids',
				'numberposts' => -1,
				'meta_key'    => Packages::KEY_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Test.
				'meta_value'  => 'building-block-leitvia-notes', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Test.
			)
		);
		$this->assertCount( count( $result['applied'] ) + 1, $keyed, 'no second package beside the partial one' );
		$notes = self::notes();
		$this->assertCount( 2, $notes );
		$this->assertSame( array( $notes[0]->ID ), array_map( 'intval', (array) get_post_meta( $notes[1]->ID, 'note_related', true ) ) );
	}

	/**
	 * Adding the block again keeps a field a person added to its type and a setting a person changed; without samples
	 * no entry is written.
	 */
	public function test_adding_again_keeps_changes_of_a_person(): void {
		self::register_blocks( array( 'leitvia/notes' => self::block() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->add(
			array(
				'name'    => 'leitvia/notes',
				'samples' => false,
				'settle'  => true,
			)
		);
		$this->assertSame( array(), self::notes() );
		$stored = Model::stored();
		$stored['postTypes']['lv_note']['fields']['note_color'] = array(
			'type'  => 'text',
			'label' => 'Color',
		);
		$this->assertTrue( Model::save( $stored ) );
		update_option( Registrar::SETTING_PREFIX . 'notes_owner', 'Grace' );

		$this->add(
			array(
				'name'   => 'leitvia/notes',
				'settle' => true,
			)
		);
		$this->assertArrayHasKey( 'note_color', Model::stored()['postTypes']['lv_note']['fields'] );
		$this->assertArrayHasKey( 'note_mood', Model::stored()['postTypes']['lv_note']['fields'] );
		$this->assertSame( 'Grace', get_option( Registrar::SETTING_PREFIX . 'notes_owner' ) );
		$this->assertCount( 2, self::notes() );
	}

	/**
	 * A missing sample term goes by its name with its entry into the package of a run that does not settle, and is
	 * added when a person applies it; an administrator without manage_categories gets the entries waiting
	 * (terms_pending) and no term.
	 */
	public function test_sample_terms_go_with_their_entries(): void {
		self::register_blocks( array( 'leitvia/notes' => self::block() ) );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->add(
			array(
				'name'    => 'leitvia/notes',
				'samples' => false,
				'settle'  => true,
			)
		);
		$this->assertTrue( taxonomy_exists( 'lv_note_topic' ) );

		wp_set_current_user( $admin );
		$deny = static fn( array $caps, string $cap ): array => 'manage_categories' === $cap ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $deny, 10, 2 );
		try {
			$result = $this->add(
				array(
					'name'   => 'leitvia/notes',
					'settle' => true,
				)
			);
		} finally {
			remove_filter( 'map_meta_cap', $deny, 10 );
		}
		$this->assertSame( array( 'waiting', 'waiting' ), self::statuses( $result, 'blockEntries' ), wp_json_encode( $result['steps'] ) );
		$this->assertSame( array( 'terms_pending' ), array_values( array_unique( array_column( array_filter( $result['steps'], static fn( array $s ): bool => 'blockEntries' === $s['step'] ), 'code' ) ) ) );
		$this->assertFalse( get_term_by( 'slug', 'garden', 'lv_note_topic' ) );
		$this->assertSame( array(), self::notes() );

		self::suggest();
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		$result = $this->add();
		$this->assertSame( array( 'package', 'waiting' ), self::statuses( $result, 'blockEntries' ), 'the second note relates to the first, which waits in the package' );
		$this->assertFalse( get_term_by( 'slug', 'garden', 'lv_note_topic' ), 'nothing reaches the site past the package' );
		$this->assertSame( array(), self::notes() );

		wp_set_current_user( $admin );
		$this->assertIsArray( Packages::apply( (int) $result['package'] ) );
		$notes = self::notes();
		$this->assertCount( 1, $notes );
		$this->assertSame( array( 'Garden' ), wp_get_post_terms( $notes[0]->ID, 'lv_note_topic', array( 'fields' => 'names' ) ) );
	}

	/**
	 * A missing term keeps the slug of the block when the package adds it, also where name and slug differ as in a
	 * translated kit (Gartentage, garden-days); a later run that settles finds it by slug, a term a person added under
	 * the same name by its name, and adds no second one.
	 */
	public function test_sample_terms_keep_their_slug(): void {
		$samples = static fn(): array => array(
			'postType' => 'lv_note',
			'terms'    => array(
				'lv_note_topic' => array(
					array(
						'slug' => 'garden-days',
						'name' => 'Gartentage',
					),
					array(
						'slug' => 'kitchen',
						'name' => 'Küche',
					),
				),
			),
			'entries'  => array(
				array(
					'slug'  => 'erste-notiz',
					'title' => 'Erste Notiz',
					'terms' => array( 'lv_note_topic' => array( 'garden-days' ) ),
				),
				array(
					'slug'  => 'zweite-notiz',
					'title' => 'Zweite Notiz',
					'terms' => array( 'lv_note_topic' => array( 'kitchen' ) ),
				),
			),
		);
		self::register_blocks( array( 'leitvia/notes' => array( 'samples' => $samples ) + self::block() ) );
		$admin   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->add(
			array(
				'name'    => 'leitvia/notes',
				'samples' => false,
				'settle'  => true,
			)
		);
		self::suggest();
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		$result = $this->add();
		$this->assertSame( array( 'package', 'package' ), self::statuses( $result, 'blockEntries' ), wp_json_encode( $result['steps'] ) );

		wp_set_current_user( $admin );
		wp_insert_term( 'Küche', 'lv_note_topic', array( 'slug' => 'kueche' ) );
		$this->assertIsArray( Packages::apply( (int) $result['package'] ) );
		$this->add(
			array(
				'name'   => 'leitvia/notes',
				'settle' => true,
			)
		);
		$terms = get_terms(
			array(
				'taxonomy'   => 'lv_note_topic',
				'hide_empty' => false,
			)
		);
		$this->assertEqualsCanonicalizing( array( 'garden-days', 'kueche' ), wp_list_pluck( $terms, 'slug' ), 'the slug of the block, and no second Küche' );
		$this->assertSame( 'Gartentage', get_term_by( 'slug', 'garden-days', 'lv_note_topic' )->name );
	}

	/**
	 * An agent in the standard profile proposes the model in a change package; settings and samples wait for it, and
	 * nothing is written.
	 */
	public function test_agent_proposes_the_model(): void {
		self::register_blocks( array( 'leitvia/notes' => self::block() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		$result = $this->add();
		$this->assertGreaterThan( 0, $result['package'] );
		$this->assertSame( array( 'package' ), self::statuses( $result, 'contentModel' ) );
		$this->assertSame( array( 'waiting' ), self::statuses( $result, 'blockSettings' ) );
		$this->assertSame( array( 'waiting' ), self::statuses( $result, 'blockEntries' ) );
		$this->assertSame( array( 'model_pending' ), array_values( array_unique( array_column( array_slice( $result['steps'], 1 ), 'code' ) ) ) );
		$this->assertSame( array(), Model::stored() );
		$this->assertFalse( post_type_exists( 'lv_note' ) );
		$this->assertSame( 'building-block-leitvia-notes', get_post_meta( $result['package'], Packages::KEY_META, true ) );

		$unknown = wp_get_ability( 'leitvia/add-building-block' )->execute( array( 'name' => 'leitvia/nothing' ) );
		$this->assertSame( 'leitvia_unknown_building_block', $unknown->get_error_code() );
	}

	/**
	 * The ability asks for edit_theme_options as the REST list and the editor button do: an editor may neither.
	 */
	public function test_editor_may_not_set_up(): void {
		self::register_blocks( array( 'leitvia/notes' => self::block() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( Building_Blocks::can_set_up() );
		$this->assertWPError( wp_get_ability( 'leitvia/add-building-block' )->execute( array( 'name' => 'leitvia/notes' ) ) );
		$this->assertFalse( post_type_exists( 'lv_note' ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/leitvia-studio/v1/building-blocks' ) )->get_status() );
	}
}
