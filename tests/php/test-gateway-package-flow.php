<?php
/**
 * Gateway change packages: apply, reject, roll back, preview, abilities and REST.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Operation;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Gateway\Pipeline;
use LeitviaStudio\Gateway\Preview;
use LeitviaStudio\Gateway\Store;

/**
 * Whole and partial application with conflicts, rollback with conflict check, rejection, media in the private area,
 * the preview, the abilities with autonomy and the REST routes of the inbox.
 */
class Test_Gateway_Package_Flow extends WP_UnitTestCase {

	/**
	 * Agent user.
	 *
	 * @var int
	 */
	private int $agent;

	/**
	 * Administrator.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Leitvia theme, the abilities handed to core, an agent at "suggest" everywhere.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		_register_theme_block_patterns();
		wp_clean_theme_json_cache();
		$this->agent = self::factory()->user->create( array( 'role' => Gateway::ROLE ) );
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		self::settings( 'suggest' );
		wp_set_current_user( $this->agent );
		self::unregister();
		wp_get_abilities();
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	/**
	 * Removes the abilities and the category.
	 */
	public function tear_down(): void {
		self::unregister();
		unset( $_GET[ Preview::ARG ], $_GET[ Preview::SIGN ] );
		wp_clean_theme_json_cache();
		parent::tear_down();
		leitvia_studio()->reset_for_tests();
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
	 * One level for the content, structure and design areas, every content kind unlocked.
	 *
	 * @param string $level Level.
	 */
	private static function settings( string $level ): void {
		update_option(
			Gateway::OPTION,
			array(
				'overrides' => array(
					'areas' => array_fill_keys( array( 'content', 'structure', 'design' ), $level ),
					'kinds' => Gateway::KINDS,
				),
			) + Gateway::DEFAULTS
		);
	}

	/**
	 * A published post by an editor.
	 *
	 * @param string $text Paragraph text.
	 */
	private function post( string $text = 'Old' ): int {
		return self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_title'   => 'Original title',
				'post_content' => wp_slash( '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->' ),
				'post_author'  => self::factory()->user->create( array( 'role' => 'editor' ) ),
			)
		);
	}

	/**
	 * Queues a change of post fields in the package with this key, as the agent.
	 *
	 * @param int                  $post   Post ID.
	 * @param array<string, mixed> $fields Fields.
	 * @param string               $key    Package key.
	 * @return int Package ID.
	 */
	private function queue( int $post, array $fields, string $key = 'task' ): int {
		wp_set_current_user( $this->agent );
		$result = Pipeline::run( new Operation( 'leitvia/test-write', 'content', array( 'post' => $post ), Hashes::document( $post ), static fn( array $state ): array => $fields + $state, array(), $key ) );
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertSame( 'package', $result['mode'] );
		return $result['package'];
	}

	/**
	 * A paragraph with this text.
	 *
	 * @param string $text Text.
	 */
	private static function paragraph( string $text ): string {
		return '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->';
	}

	/**
	 * Counts an action.
	 *
	 * @param string $hook Action.
	 * @return ArrayObject<int, int> IDs the action fired with.
	 */
	private static function listen( string $hook ): ArrayObject {
		$calls = new ArrayObject();
		add_action(
			$hook,
			static function ( int $id ) use ( $calls ): void {
				$calls[] = $id;
			}
		);
		return $calls;
	}

	/**
	 * Partial application: the chosen operations run, one whose post a person changed stays open with a conflict
	 * (op, base hash, current hash), the others are written with snapshot and audit entry per operation.
	 */
	public function test_apply_whole_and_partial(): void {
		$first   = $this->post( 'First' );
		$second  = $this->post( 'Second' );
		$third   = $this->post( 'Third' );
		$package = $this->queue( $first, array( 'post_content' => self::paragraph( 'First new' ) ) );
		$this->assertSame( $package, $this->queue( $second, array( 'post_content' => self::paragraph( 'Second new' ) ) ) );
		$this->assertSame( $package, $this->queue( $third, array( 'post_content' => self::paragraph( 'Third new' ) ) ) );
		$base = Hashes::document( $second );
		wp_update_post(
			array(
				'ID'           => $second,
				'post_content' => self::paragraph( 'Changed by a person' ),
			)
		);
		$applied = self::listen( 'leitvia_studio_package_applied' );

		wp_set_current_user( $this->admin );
		$report = Packages::apply( $package, array( 1, 2 ) );
		$this->assertIsArray( $report );
		$this->assertSame( 'partial', $report['state'] );
		$this->assertSame( array( 1 ), $report['applied'] );
		$this->assertSame(
			array(
				array(
					'op'           => 2,
					'base_hash'    => $base,
					'current_hash' => Hashes::document( $second ),
					// What changed since the step was written.
					'fields'       => array( 'post_content' ),
				),
			),
			$report['conflicts']
		);
		$this->assertStringContainsString( 'First new', get_post( $first )->post_content );
		$this->assertStringContainsString( 'Changed by a person', get_post( $second )->post_content );
		$this->assertStringContainsString( 'Third</p>', get_post( $third )->post_content );
		$this->assertSame( 'partial', Packages::state( $package ) );
		$this->assertSame( array( $package ), $applied->getArrayCopy() );

		$operations = Packages::operations( $package );
		$snapshot   = Store::get_snapshot( $operations[0]['applied']['snapshot'] );
		$this->assertSame( $package, (int) $snapshot['package_id'] );
		$this->assertStringContainsString( 'First</p>', $snapshot['state']['post_content'] );
		$this->assertSame( Hashes::document( $first ), $operations[0]['applied']['hash'] );
		$this->assertSame( 2, $operations[1]['conflict']['op'] );
		global $wpdb;
		$audit = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Store::table( 'audit' ) . ' WHERE user_id = %d AND package_id = %d ORDER BY id DESC LIMIT 1', $this->admin, $package ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Test.
		$this->assertSame( 'ok', $audit['result'] );
		$this->assertSame( $first, (int) $audit['object_id'] );

		$detail = Packages::detail( $package );
		$this->assertSame( array( 'applied', 'conflict', 'open' ), array_column( $detail['items'], 'status' ) );
		$this->assertSame( 'changed', $detail['items'][2]['diff'][0]['change'] );
		// An applied operation keeps showing what it changed (its snapshot against its state).
		$this->assertSame( 'changed', $detail['items'][0]['diff'][0]['change'] );

		$report = Packages::apply( $package );
		$this->assertSame( array( 3 ), $report['applied'] );
		$this->assertSame( 'partial', $report['state'] );
		$this->assertStringContainsString( 'Third new', get_post( $third )->post_content );
		$this->assertSame( array( $package, $package ), $applied->getArrayCopy() );
	}

	/**
	 * A queued change returns the hash its target keeps; the next change of the package on that target sends it as
	 * base_hash and is accepted (no 409 for a hash the result named).
	 */
	public function test_queued_result_names_the_next_base_hash(): void {
		$post  = $this->post( 'Old' );
		$write = fn( string $hash, string $title ) => Pipeline::run( new Operation( 'leitvia/test-write', 'content', array( 'post' => $post ), $hash, static fn( array $state ): array => array( 'post_title' => $title ) + $state, array(), 'task' ) );
		$first = $write( Hashes::document( $post ), 'First' );
		$this->assertSame( 'package', $first['mode'] );
		$this->assertSame( Hashes::document( $post ), $first['hash'] );
		$second = $write( $first['hash'], 'Second' );
		$this->assertIsArray( $second, is_wp_error( $second ) ? wp_json_encode( $second->get_error_data() ) : '' );
		$this->assertSame( $first['package'], $second['package'] );
		$this->assertSame( 'Second', Packages::operations( $second['package'] )[1]['state']['post_title'] );
	}

	/**
	 * Two writes to one post in one package: the second builds on the state of the first, shows only its own change,
	 * applies on the hash the first left (alone it conflicts) and rolls back with it, newest first. Repeating it adds
	 * nothing.
	 */
	public function test_operations_on_one_post_build_on_each_other(): void {
		$post    = $this->post( 'Old' );
		$package = $this->queue( $post, array( 'post_title' => 'Agent title' ) );
		$this->assertSame( $package, $this->queue( $post, array( 'post_content' => self::paragraph( 'Agent text' ) ) ) );
		$this->assertSame( $package, $this->queue( $post, array( 'post_content' => self::paragraph( 'Agent text' ) ) ), 'the same change again' );
		$operations = Packages::operations( $package );
		$this->assertCount( 2, $operations );
		$this->assertSame( 1, $operations[1]['follows'] );
		$this->assertSame( 'Agent title', $operations[1]['state']['post_title'] );
		$this->assertSame( array( 'field:post_title' ), array_column( Packages::detail( $package )['items'][0]['diff'], 'id' ) );
		$this->assertNotContains( 'field:post_title', array_column( Packages::detail( $package )['items'][1]['diff'], 'id' ) );

		wp_set_current_user( $this->admin );
		$report = Packages::apply( $package, array( 2 ) );
		$this->assertSame( array(), $report['applied'] );
		$this->assertSame( '', $report['conflicts'][0]['base_hash'], 'without the first it conflicts' );
		$this->assertSame( 'Original title', get_the_title( $post ) );

		$report = Packages::apply( $package );
		$this->assertSame( array( 1, 2 ), $report['applied'], wp_json_encode( $report ) );
		$this->assertSame( array(), $report['conflicts'] );
		$this->assertSame( 'applied', $report['state'] );
		$this->assertSame( 'Agent title', get_the_title( $post ) );
		$this->assertStringContainsString( 'Agent text', get_post( $post )->post_content );
		$this->assertSame( Hashes::document( $post ), Packages::operations( $package )[1]['applied']['hash'] );

		$report = Packages::rollback( $package );
		$this->assertIsArray( $report, is_wp_error( $report ) ? wp_json_encode( $report->get_error_data() ) : '' );
		$this->assertSame( array( 2, 1 ), $report['rolled_back'] );
		$this->assertSame( 'Original title', get_the_title( $post ) );
		$this->assertStringContainsString( 'Old</p>', get_post( $post )->post_content );
	}

	/**
	 * Rollback refuses while a person changed a target after the package, with both hashes and the diff, and writes
	 * nothing. Afterwards it restores content, title, status and slug (quotes and backslashes intact), deletes the
	 * post the package created, restores the option and the global styles, and fires the action.
	 */
	public function test_rollback_with_conflict_check(): void {
		$original = 'Path C:\\dir "quoted"';
		$post     = $this->post( $original );
		$before   = get_post( $post, ARRAY_A );
		$package  = $this->queue(
			$post,
			array(
				'post_title'   => 'Agent title',
				'post_content' => self::paragraph( 'Agent text' ),
				'post_status'  => 'draft',
				'post_name'    => 'agent-slug',
			)
		);
		$page     = array(
			'post_title'   => 'New page',
			'post_content' => self::paragraph( 'Hello' ),
		);
		$target   = array(
			'post'      => 0,
			'post_type' => 'page',
		);
		$result   = Pipeline::run( new Operation( 'leitvia/test-write', 'content', $target, '', static fn( array $state ): array => $page + $state, array(), 'task' ) );
		$this->assertSame( $package, $result['package'] );
		$tagline = get_option( 'blogdescription' );
		$result  = Pipeline::run( new Operation( 'leitvia/test-write', 'structure', array( 'option' => 'blogdescription' ), Hashes::of( (string) wp_json_encode( $tagline ) ), static fn(): array => array( 'value' => 'Agent tagline' ), array(), 'task' ) );
		$this->assertSame( $package, $result['package'] );
		$styles = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), true );
		$json   = (string) get_post_field( 'post_content', $styles['ID'], 'raw' );
		$result = Pipeline::run( new Operation( 'leitvia/test-write', 'design', array( 'post' => (int) $styles['ID'] ), Hashes::document( (int) $styles['ID'] ), static fn( array $state ): array => array( 'post_content' => '{"version":3,"isGlobalStylesUserThemeJSON":true,"styles":{"color":{"text":"#111111"}}}' ) + $state, array(), 'task' ) );
		$this->assertSame( $package, $result['package'] );

		wp_set_current_user( $this->admin );
		$report = Packages::apply( $package );
		$this->assertSame( array( 1, 2, 3, 4 ), $report['applied'], wp_json_encode( $report ) );
		$this->assertSame( 'applied', Packages::state( $package ) );
		$created = Packages::operations( $package )[1]['applied']['post'];
		$this->assertSame( 'New page', get_the_title( $created ) );
		$this->assertSame( 'Agent tagline', get_option( 'blogdescription' ) );
		$this->assertSame( 'agent-slug', get_post_field( 'post_name', $post ) );

		$agent_state = get_post( $post, ARRAY_A );
		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => self::paragraph( 'Person after agent' ),
			)
		);
		$rolled = self::listen( 'leitvia_studio_package_rolled_back' );
		$denied = Packages::rollback( $package );
		$this->assertWPError( $denied );
		$this->assertSame( 'leitvia_rollback_conflict', $denied->get_error_code() );
		$conflict = $denied->get_error_data()['conflicts'][0];
		$this->assertSame( 1, $conflict['op'] );
		$this->assertSame( Hashes::document( $post ), $conflict['current_hash'] );
		$this->assertNotSame( $conflict['applied_hash'], $conflict['current_hash'] );
		$this->assertSame( 'Person after agent', $conflict['diff'][0]['after_text'] );
		$this->assertStringContainsString( 'Person after agent', get_post( $post )->post_content );
		$this->assertNotNull( get_post( $created ), 'nothing rolled back' );
		$this->assertSame( 'Agent tagline', get_option( 'blogdescription' ) );
		$this->assertSame( array(), $rolled->getArrayCopy() );

		wp_update_post( wp_slash( array_intersect_key( $agent_state, array_flip( array( 'ID', 'post_content' ) ) ) ) );
		$report = Packages::rollback( $package );
		$this->assertIsArray( $report, is_wp_error( $report ) ? wp_json_encode( $report->get_error_data() ) : '' );
		$this->assertSame( array( 4, 3, 2, 1 ), $report['rolled_back'] );
		$after = get_post( $post );
		$this->assertSame( $before['post_content'], $after->post_content );
		$this->assertStringContainsString( $original, $after->post_content );
		$this->assertSame( 'Original title', $after->post_title );
		$this->assertSame( 'publish', $after->post_status );
		$this->assertSame( $before['post_name'], $after->post_name );
		$this->assertNull( get_post( $created ) );
		$this->assertSame( $tagline, get_option( 'blogdescription' ) );
		$this->assertSame( $json, get_post_field( 'post_content', $styles['ID'], 'raw' ) );
		$this->assertSame( 'rolled_back', Packages::state( $package ) );
		$this->assertSame( array( $package ), $rolled->getArrayCopy() );
		$this->assertWPError( Packages::rollback( $package ), 'a rolled back package stays closed' );
	}

	/**
	 * Media at "suggest": the file from add-media waits in the private area, not in the library. Rejecting writes nothing and
	 * deletes it; applying moves it into the uploads folder.
	 */
	public function test_media_waits_privately(): void {
		$png   = base64_encode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/avatar.png' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test fixture.
		$input = array(
			'data'      => $png,
			'filename'  => 'portrait.png',
			'alt'       => 'Portrait of the author',
			'base_hash' => '',
		);
		$count = (int) wp_count_posts( 'attachment' )->inherit;
		$first = wp_get_ability( 'leitvia/add-media' )->execute( $input + array( 'package' => 'media-1' ) );
		$this->assertIsArray( $first, is_wp_error( $first ) ? wp_json_encode( $first->get_error_data() ) : '' );
		$this->assertSame( 'package', $first['mode'] );
		$file = Packages::operations( $first['package'] )[0]['state']['file'];
		$this->assertFileExists( $file );
		$this->assertStringContainsString( '/' . Packages::PRIVATE_DIR . '/', $file );
		$this->assertFileExists( dirname( $file, 2 ) . '/.htaccess' );
		$this->assertSame( $count, (int) wp_count_posts( 'attachment' )->inherit );

		wp_set_current_user( $this->admin );
		$rejected = Packages::reject( $first['package'] );
		$this->assertSame( 'rejected', $rejected['state'] );
		$this->assertFileDoesNotExist( $file );
		$this->assertDirectoryDoesNotExist( dirname( $file ) );
		$this->assertWPError( Packages::apply( $first['package'] ) );

		wp_set_current_user( $this->agent );
		$second = wp_get_ability( 'leitvia/add-media' )->execute( $input + array( 'package' => 'media-2' ) );
		$file   = Packages::operations( $second['package'] )[0]['state']['file'];
		wp_set_current_user( $this->admin );
		$report = Packages::apply( $second['package'] );
		$this->assertSame( array( 1 ), $report['applied'] );
		$id = Packages::operations( $second['package'] )[0]['applied']['post'];
		$this->assertFileDoesNotExist( $file );
		$this->assertFileExists( get_attached_file( $id ) );
		$this->assertStringNotContainsString( Packages::PRIVATE_DIR, get_attached_file( $id ) );
		$this->assertSame( _wp_relative_upload_path( get_attached_file( $id ) ), wp_get_attachment_metadata( $id )['file'] );
		$this->assertSame( 'Portrait of the author', get_post_meta( $id, '_wp_attachment_image_alt', true ) );

		$this->assertNull( Packages::promote_file( array( 'file' => get_attached_file( $id ) ) ), 'only files of the private area move' );
	}

	/**
	 * The detail keeps what an applied step changed with the time and the links to the post, and says what a rollback
	 * does; after the rollback the package can be applied again (Undo in the Inbox).
	 */
	public function test_reapply_after_rollback(): void {
		$post    = $this->post();
		$package = $this->queue( $post, array( 'post_title' => 'Agent title' ) );
		$page    = array(
			'post_title'   => 'Services',
			'post_content' => self::paragraph( 'Hello' ),
		);
		$result  = Pipeline::run(
			new Operation(
				'leitvia/test-write',
				'content',
				array(
					'post'      => 0,
					'post_type' => 'page',
				),
				'',
				static fn( array $state ): array => $page + $state,
				array(),
				'task'
			)
		);
		$this->assertSame( $package, $result['package'] );

		wp_set_current_user( $this->admin );
		$this->assertSame( array( 1, 2 ), Packages::apply( $package )['applied'] );
		$created               = (int) Packages::operations( $package )[1]['applied']['post'];
		$detail                = Packages::detail( $package );
		list( $changed, $new ) = $detail['items'];
		$this->assertNotEmpty( $changed['applied']['at'] );
		$this->assertSame( 'Agent title', array_column( $changed['fields'], 'after', 'label' )['Title'] ?? null, 'the change stays visible' );
		$this->assertSame( 'Post “Agent title” goes back to its earlier state.', $changed['undo'] );
		$this->assertSame( 'Page “Services” is deleted again.', $new['undo'] );
		$this->assertSame( get_permalink( $created ), $new['applied']['url'] );
		$this->assertSame( get_edit_post_link( $created, 'raw' ), $new['applied']['edit'] );

		$this->assertSame( 'rolled_back', Packages::rollback( $package )['state'] );
		$this->assertSame( 'Original title', get_the_title( $post ) );
		$this->assertNull( get_post( $created ) );
		$this->assertTrue( Packages::detail( $package )['reapply'] );

		// Only a person applies a rolled back package again, even where the agent is autonomous.
		self::settings( 'autonomous' );
		wp_set_current_user( $this->agent );
		$this->assertSame( 'leitvia_needs_human', wp_get_ability( 'leitvia/apply-package' )->execute( array( 'id' => $package ) )->get_error_code() );
		$this->assertSame( 'rolled_back', Packages::state( $package ) );
		$this->assertSame( 'leitvia_needs_human', Packages::apply( $package, array(), false )->get_error_code(), 'checked again under the lock' );

		// Partly applied again, step 1 still rolled back: the agent still cannot bring that step back.
		wp_set_current_user( $this->admin );
		$this->assertSame( 'partial', Packages::apply( $package, array( 2 ) )['state'] );
		wp_set_current_user( $this->agent );
		$human = wp_get_ability( 'leitvia/apply-package' )->execute( array( 'id' => $package ) );
		$this->assertSame( 'leitvia_needs_human', $human->get_error_code() );
		$this->assertSame( array( 1 ), $human->get_error_data()['operations'] );
		$locked = Packages::apply( $package, array( 1 ), false );
		$this->assertSame( 'leitvia_needs_human', $locked->get_error_code() );
		$this->assertSame( array( 1 ), $locked->get_error_data()['operations'] );
		$this->assertSame( 'Original title', get_the_title( $post ) );
		wp_set_current_user( $this->admin );

		$report = Packages::apply( $package, array( 1 ) );
		$this->assertSame( array( 1 ), $report['applied'], wp_json_encode( $report ) );
		$this->assertSame( 'applied', $report['state'] );
		$this->assertSame( 'applied', Packages::state( $package ) );
		$this->assertSame( 'Agent title', get_the_title( $post ) );
		$this->assertSame( 'Services', get_the_title( (int) Packages::operations( $package )[1]['applied']['post'] ) );
		foreach ( Packages::operations( $package ) as $entry ) {
			$this->assertSame( 'applied', Packages::status( $entry ) );
			$this->assertArrayNotHasKey( 'rolled_back', $entry );
		}
		$this->assertSame( 'rolled_back', Packages::rollback( $package )['state'], 'and rolls back again' );
		$this->assertSame( 'Original title', get_the_title( $post ) );

		// A person changed the post after the rollback: applying again is a conflict and writes nothing.
		wp_update_post(
			array(
				'ID'         => $post,
				'post_title' => 'Person title',
			)
		);
		$report = Packages::apply( $package, array( 1 ) );
		$this->assertSame( array(), $report['applied'] );
		$this->assertSame( 1, $report['conflicts'][0]['op'] );
		$this->assertSame( 'rolled_back', $report['state'], 'step 2 is still rolled back' );
		$this->assertSame( 'Person title', get_the_title( $post ) );
		$first = Packages::operations( $package )[0];
		$this->assertSame( 'conflict', Packages::status( $first ), 'the step can be chosen again' );
		$this->assertArrayNotHasKey( 'rolled_back', $first );

		// Step 2 applies, step 1 waits with its conflict: partly applied, Apply and Reject are back in the inbox.
		$this->assertSame( 'partial', Packages::apply( $package, array( 2 ) )['state'] );
		$this->assertSame( array( 'conflict', 'applied' ), array_map( array( Packages::class, 'status' ), Packages::operations( $package ) ) );
	}

	/**
	 * A rolled back package with an image of add-media cannot come back: the waiting file went into the uploads folder
	 * on the first apply and left with the attachment on the rollback.
	 */
	public function test_media_package_is_not_reapplied(): void {
		$png    = base64_encode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/avatar.png' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test fixture.
		$queued = wp_get_ability( 'leitvia/add-media' )->execute(
			array(
				'data'      => $png,
				'filename'  => 'undo.png',
				'alt'       => 'Undo test',
				'base_hash' => '',
				'package'   => 'media-undo',
			)
		);
		$this->assertIsArray( $queued, is_wp_error( $queued ) ? wp_json_encode( $queued->get_error_data() ) : '' );
		$package = (int) $queued['package'];
		wp_set_current_user( $this->admin );
		$this->assertSame( array( 1 ), Packages::apply( $package )['applied'] );
		$this->assertSame( 'rolled_back', Packages::rollback( $package )['state'] );

		$this->assertFalse( Packages::reapplicable( $package ) );
		$this->assertFalse( Packages::detail( $package )['reapply'] );
		$this->assertSame( 'leitvia_package_closed', Packages::apply( $package )->get_error_code() );
		$this->assertSame( 'rolled_back', Packages::state( $package ) );
	}

	/**
	 * Rejecting sets rejected and writes nothing.
	 */
	public function test_reject(): void {
		$post    = $this->post();
		$hash    = Hashes::document( $post );
		$package = $this->queue( $post, array( 'post_content' => self::paragraph( 'New' ) ) );
		wp_set_current_user( $this->admin );
		$this->assertSame( 'rejected', Packages::reject( $package )['state'] );
		$this->assertSame( $hash, Hashes::document( $post ) );
		$this->assertSame( 'leitvia_package_closed', Packages::reject( $package )->get_error_code() );
		$this->assertSame( 'leitvia_unknown_package', Packages::apply( $post )->get_error_code() );
	}

	/**
	 * The preview shows the new state in memory for a user who may edit the target and holds the nonce; anyone else
	 * sees the normal post. Nothing is saved, robots get noindex.
	 */
	public function test_preview(): void {
		$post    = $this->post();
		$package = $this->queue( $post, array( 'post_content' => self::paragraph( 'Preview text' ) ) );
		$stored  = get_post( $post )->post_content;

		// The agent asks for the link, a person opens it.
		wp_set_current_user( $this->agent );
		$url = Preview::url( $package );
		wp_set_current_user( $this->admin );
		$this->assertStringContainsString( Preview::ARG . '=' . $package, $url );
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		$_GET[ Preview::ARG ] = (string) $package;
		$this->assertSame( $stored, Preview::posts( array( get_post( $post ) ) )[0]->post_content, 'no signature, no preview' );
		$_GET[ Preview::SIGN ] = 'wrong';
		$this->assertSame( $stored, Preview::posts( array( get_post( $post ) ) )[0]->post_content, 'a wrong signature, no preview' );
		$this->assertSame( array(), Preview::robots( array() ) );

		$_GET[ Preview::SIGN ] = $query[ Preview::SIGN ];
		$shown                 = Preview::posts( array( get_post( $post ) ) );
		$this->assertStringContainsString( 'Preview text', $shown[0]->post_content );
		$this->assertTrue( Preview::robots( array() )['noindex'] );
		$this->assertSame( $stored, get_post( $post )->post_content, 'nothing saved' );
		$this->assertSame( $stored, get_post_field( 'post_content', $post, 'raw' ) );

		// Without login the signed link leads to the login, which returns to the preview, instead of the live page.
		wp_set_current_user( 0 );
		$this->assertSame( $stored, Preview::posts( array( get_post( $post ) ) )[0]->post_content, 'no login, no preview' );
		$redirect = static function ( string $location ): string {
			throw new \RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test only.
		};
		add_filter( 'wp_redirect', $redirect );
		try {
			Preview::no_cache();
			$this->fail( 'A signed link without login redirects.' );
		} catch ( \RuntimeException $login ) {
			$this->assertStringStartsWith( wp_login_url(), $login->getMessage() );
			$this->assertStringContainsString( 'redirect_to=', $login->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $redirect );
		}
		$_GET[ Preview::SIGN ] = 'wrong';
		Preview::no_cache();
		$_GET[ Preview::SIGN ] = $query[ Preview::SIGN ];

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertSame( $stored, Preview::posts( array( get_post( $post ) ) )[0]->post_content, 'a user who may not edit the post' );
		wp_set_current_user( $this->admin );
		$styles = self::factory()->post->create(
			array(
				'post_type'   => 'wp_global_styles',
				'post_status' => 'publish',
			)
		);
		$design = $this->queue( $styles, array( 'post_content' => '{"version":3,"isGlobalStylesUserThemeJSON":true}' ) );
		$this->assertStringStartsWith( home_url( '/?' ), Preview::url( $design ), 'a post without an address previews on the front page' );

		// The activation of a token set previews the set, signed, so it shows without the package filter.
		wp_set_current_user( $this->admin );
		\LeitviaStudio\Tokens\Token_Sets::register();
		$set = \LeitviaStudio\Tokens\Token_Sets::create_from_active_theme( 'Preview' );
		wp_set_current_user( $this->agent );
		$target = array(
			'post'      => $styles,
			'token_set' => $set,
		);
		$result = Pipeline::run( new Operation( 'leitvia/test-write', 'design', $target, Hashes::document( $styles ), static fn( array $state ): array => array( 'post_content' => '{"version":3,"isGlobalStylesUserThemeJSON":true,"title":"Set"}' ) + $state, array(), 'activation' ) );
		$this->assertIsArray( $result );
		$link = Preview::url( $result['package'] );
		$this->assertStringContainsString( \LeitviaStudio\Tokens\Set_Preview::ARG . '=' . $set, $link );
		wp_parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $args );
		$this->assertIsArray( \LeitviaStudio\Tokens\Set_Preview::check( $set, $args[ \LeitviaStudio\Tokens\Set_Preview::KEY ] ) );
	}

	/**
	 * The preview of a step shows what applying it writes, by the same merge: a change a person made since to a field
	 * the step does not write stays, the fields of the step come on top. A step whose own field changed since shows
	 * its stored state and carries the conflict once applying refused it.
	 */
	public function test_preview_shows_what_apply_writes(): void {
		$post    = $this->post();
		$package = $this->queue( $post, array( 'post_title' => 'Agent title' ) );
		wp_set_current_user( $this->admin );
		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => self::paragraph( 'Person text' ),
				'menu_order'   => 5,
			)
		);
		// Saving gives the blocks their IDs, so the person's content is the stored one.
		$person  = get_post_field( 'post_content', $post );
		$preview = function ( int $package ) use ( $post ): \WP_Post {
			$_GET[ Preview::ARG ]  = (string) $package;
			$_GET[ Preview::SIGN ] = Preview::sign( $package );
			return Preview::posts( array( get_post( $post ) ) )[0];
		};
		$fields  = static fn( \WP_Post $shown ): array => array( $shown->post_title, $shown->post_content, (int) $shown->menu_order );
		$shown   = $fields( $preview( $package ) );
		$this->assertSame( array( 'Agent title', $person, 5 ), $shown, 'the change of the person stays, the title of the step on top' );
		$this->assertSame( array(), Packages::apply( $package )['conflicts'] );
		$this->assertSame( $shown, $fields( get_post( $post ) ), 'applying writes what the preview showed' );

		// The title of the step changed since: the preview shows the stored state, applying refuses with a conflict.
		$second = $this->queue( $post, array( 'post_title' => 'Second title' ), 'second' );
		wp_set_current_user( $this->admin );
		wp_update_post(
			array(
				'ID'           => $post,
				'post_title'   => 'Person title',
				'post_content' => self::paragraph( 'Later text' ),
			)
		);
		$stored = array( 'Second title', $person, 5 );
		$this->assertSame( $stored, $fields( $preview( $second ) ) );
		$this->assertContains( 'post_title', Packages::apply( $second )['conflicts'][0]['fields'] ?? array() );
		$this->assertSame( 'conflict', Packages::detail( $second )['items'][0]['status'] );
		$this->assertSame( $stored, $fields( $preview( $second ) ) );
		$this->assertSame( 'Person title', get_post_field( 'post_title', $post ) );
	}

	/**
	 * Abilities: an agent applies only autonomous operations (else leitvia_needs_human with the inbox), sees its own
	 * packages with the diff, and rolls back under the same rules; another agent gets nothing.
	 */
	public function test_abilities(): void {
		$post    = $this->post();
		$package = $this->queue( $post, array( 'post_content' => self::paragraph( 'Agent text' ) ) );
		$apply   = wp_get_ability( 'leitvia/apply-package' );
		$this->assertFalse( $apply->get_meta()['annotations']['readonly'] );
		// Only applying takes a selection of operations, as its description says.
		$this->assertArrayHasKey( 'operations', $apply->get_input_schema()['properties'] );
		$this->assertArrayNotHasKey( 'operations', wp_get_ability( 'leitvia/reject-package' )->get_input_schema()['properties'] );
		// A rollback takes back the whole package; an input it would ignore stays out of its schema.
		$this->assertArrayNotHasKey( 'operations', wp_get_ability( 'leitvia/rollback' )->get_input_schema()['properties'] );

		$human = $apply->execute( array( 'id' => $package ) );
		$this->assertWPError( $human );
		$this->assertSame( 'leitvia_needs_human', $human->get_error_code() );
		$this->assertSame( array( 1 ), $human->get_error_data()['operations'] );
		$this->assertStringContainsString( 'page=leitvia-studio-ai&tab=inbox', $human->get_error_data()['inbox'] );
		$this->assertSame( 'open', Packages::state( $package ) );

		$list = wp_get_ability( 'leitvia/list-packages' )->execute( array() );
		$this->assertSame( array( $package ), array_column( $list['items'], 'id' ) );
		$this->assertSame( 1, $list['total'] );
		$detail = wp_get_ability( 'leitvia/get-package' )->execute( array( 'id' => $package ) );
		$this->assertSame( 'Agent text', $detail['items'][0]['diff'][0]['after_text'] );
		// A large package reads in two steps: the summary counts the changes, operations picks the diffs.
		$summary = wp_get_ability( 'leitvia/get-package' )->execute(
			array(
				'id'      => $package,
				'summary' => true,
			)
		);
		$this->assertArrayNotHasKey( 'diff', $summary['items'][0] );
		$this->assertArrayNotHasKey( 'fields', $summary['items'][0], 'the summary leaves out the changes in words too' );
		$this->assertSame( count( $detail['items'][0]['diff'] ), $summary['items'][0]['changes'] );
		$this->assertSame( 'open', $summary['items'][0]['status'] );
		// A new page has no ID yet: the summary names it by title and slug.
		$created = Pipeline::run(
			new Operation(
				'leitvia/test-write',
				'content',
				array(
					'post'      => 0,
					'post_type' => 'page',
				),
				'',
				static fn(): array => array(
					'post_type'    => 'page',
					'post_title'   => 'Pricing',
					'post_name'    => 'pricing',
					'post_status'  => 'publish',
					'post_content' => self::paragraph( 'Prices' ),
				),
				array(),
				'new-page'
			)
		);
		$this->assertSame( 'package', $created['mode'] );
		$target = wp_get_ability( 'leitvia/get-package' )->execute(
			array(
				'id'      => $created['package'],
				'summary' => true,
			)
		)['items'][0]['target'];
		$this->assertSame( array( 0, 'Pricing', 'pricing' ), array( $target['post'], $target['title'], $target['slug'] ) );
		Packages::reject( $created['package'] );
		$this->assertSame(
			array(),
			wp_get_ability( 'leitvia/get-package' )->execute(
				array(
					'id'         => $package,
					'operations' => array( 99 ),
				)
			)['items']
		);

		self::settings( 'autonomous' );
		$report = $apply->execute( array( 'id' => $package ) );
		$this->assertIsArray( $report, is_wp_error( $report ) ? wp_json_encode( $report->get_error_data() ) : '' );
		$this->assertSame( 'applied', $report['state'] );
		$this->assertStringContainsString( 'Agent text', get_post( $post )->post_content );

		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		$this->assertSame( 'leitvia_forbidden', wp_get_ability( 'leitvia/get-package' )->execute( array( 'id' => $package ) )->get_error_code() );
		$this->assertSame( array(), wp_get_ability( 'leitvia/list-packages' )->execute( array() )['items'] );

		wp_set_current_user( $this->agent );
		self::settings( 'draft' );
		$this->assertSame( 'leitvia_needs_human', wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $package ) )->get_error_code() );
		self::settings( 'autonomous' );
		$rolled = wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $package ) );
		$this->assertSame( 'rolled_back', $rolled['state'] );
		$this->assertStringContainsString( 'Old', get_post( $post )->post_content );
	}

	/**
	 * The list of list-packages pages with total, so no open package drops out of sight; audit-site names packages left open for
	 * more than a day (leitvia/stale-package), newer ones not.
	 */
	public function test_list_pages_and_stale_packages(): void {
		$ids = array();
		foreach ( array( 'one', 'two', 'three' ) as $key ) {
			$ids[] = $this->queue( $this->post(), array( 'post_title' => 'New ' . $key ), $key );
		}
		$list = wp_get_ability( 'leitvia/list-packages' );
		$page = $list->execute(
			array(
				'state'    => 'open',
				'page'     => 2,
				'per_page' => 2,
			)
		);
		$this->assertSame( 3, $page['total'] );
		$this->assertSame( 2, $page['pages'] );
		$this->assertCount( 1, $page['items'] );
		$all = array_column( $list->execute( array() )['items'], 'id' );
		$this->assertEqualsCanonicalizing( $ids, $all );

		$stale = static fn(): array => wp_list_filter( wp_get_ability( 'leitvia/audit-site' )->execute( array( 'limit' => 1 ) )['site'], array( 'check' => 'leitvia/stale-package' ) );
		$this->assertSame( array(), $stale(), 'new packages are no finding' );
		$old   = gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS );
		wp_update_post(
			array(
				'ID'            => $ids[0],
				'post_date'     => $old,
				'post_date_gmt' => $old,
			)
		);
		$found = array_values( $stale() );
		$this->assertCount( 1, $found );
		$this->assertStringContainsString( (string) $ids[0], $found[0]['message'] );
		$this->assertStringNotContainsString( (string) $ids[1], $found[0]['message'] );
		Packages::reject( $ids[0] );
		$this->assertSame( array(), $stale(), 'a discarded package waits no more' );
	}

	/**
	 * REST routes of the inbox: edit_theme_options only; list, detail, apply with a selection, reject.
	 */
	public function test_rest(): void {
		$post    = $this->post();
		$package = $this->queue( $post, array( 'post_content' => self::paragraph( 'Via REST' ) ) );
		do_action( 'rest_api_init', rest_get_server() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/leitvia-studio/v1/packages' ) )->get_status() );

		wp_set_current_user( $this->admin );
		$list = rest_do_request( new WP_REST_Request( 'GET', '/leitvia-studio/v1/packages' ) );
		$this->assertSame( 200, $list->get_status() );
		$this->assertContains( $package, array_column( $list->get_data(), 'id' ) );
		$this->assertSame( 1, rest_do_request( new WP_REST_Request( 'GET', '/leitvia-studio/v1/packages/' . $package ) )->get_data()['operations']['open'] );

		$request = new WP_REST_Request( 'POST', '/leitvia-studio/v1/packages/' . $package . '/apply' );
		$request->set_body_params( array( 'operations' => array( 1 ) ) );
		$applied = rest_do_request( $request );
		$this->assertSame( 200, $applied->get_status(), wp_json_encode( $applied->get_data() ) );
		$this->assertSame( 'applied', $applied->get_data()['state'] );
		$this->assertSame( 409, rest_do_request( new WP_REST_Request( 'POST', '/leitvia-studio/v1/packages/' . $package . '/reject' ) )->get_status() );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'POST', '/leitvia-studio/v1/packages/' . $package . '/rollback' ) )->get_status() );
	}

	/**
	 * A recipe at "suggest": child pages and the front page wait until the package is applied; the next run adds them.
	 */
	public function test_recipe_waits_for_applied_package(): void {
		$recipe = wp_get_ability( 'leitvia/apply-recipe' );
		$first  = $recipe->execute( array( 'recipe' => 'leitvia/documentation' ) );
		$this->assertIsArray( $first, is_wp_error( $first ) ? $first->get_error_message() : '' );
		$waiting = array_values( array_filter( $first['steps'], static fn( array $step ): bool => 'waiting' === $step['status'] ) );
		// The front page setting goes into the package with its page; only the child pages wait for their parent.
		$this->assertSame( array( 'parent_missing', 'parent_missing', 'parent_missing' ), array_column( $waiting, 'code' ) );

		wp_set_current_user( $this->admin );
		$report = Packages::apply( $first['package'] );
		$this->assertIsArray( $report );
		$this->assertSame( array(), $report['conflicts'], wp_json_encode( $report ) );
		$this->assertNotNull( get_page_by_path( 'docs' ) );

		wp_set_current_user( $this->agent );
		$second = $recipe->execute( array( 'recipe' => 'leitvia/documentation' ) );
		$this->assertNotContains( 'waiting', array_column( $second['steps'], 'status' ) );
		$this->assertNotSame( $first['package'], $second['package'] );
		$children = array_filter( $second['steps'], static fn( array $step ): bool => in_array( $step['target']['slug'] ?? '', array( 'getting-started', 'configuration' ), true ) );
		$this->assertSame( array( 'package', 'package' ), array_values( array_column( $children, 'status' ) ) );

		wp_set_current_user( $this->admin );
		Packages::apply( $second['package'] );
		$this->assertSame( get_page_by_path( 'home' )->ID, (int) get_option( 'page_on_front' ) );
		$this->assertSame( get_page_by_path( 'docs' )->ID, get_page_by_path( 'docs/getting-started' )->post_parent );
	}
}
