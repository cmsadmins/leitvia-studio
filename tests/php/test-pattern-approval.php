<?php
/**
 * Approval of Lab patterns by a person, the list items the Lab needs for it and the audit finding per cause.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Lab\Approval;
use LeitviaStudio\Lab\Pattern_Meta;
use LeitviaStudio\Lab\Usage_Index;

/**
 * POST /leitvia-studio/v1/patterns/approve, Approval::waiting(), the items of GET /patterns and the finding
 * leitvia/pattern-approval of audit-site.
 */
class Test_Pattern_Approval extends WP_UnitTestCase {

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	private static int $admin;

	/**
	 * Creates the administrator.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- WordPress test API.
		self::$admin = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * Signs the administrator in.
	 */
	public function set_up(): void {
		parent::set_up();
		Pattern_Meta::register();
		wp_set_current_user( self::$admin );
	}

	/**
	 * Forgets an application password of a test.
	 */
	public function tear_down(): void {
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		parent::tear_down();
	}

	/**
	 * A Lab pattern.
	 *
	 * @param string               $status  Lab status.
	 * @param array<string, mixed> $meta    More meta.
	 * @param string               $content Block markup.
	 */
	private function pattern( string $status = 'draft', array $meta = array(), string $content = '<!-- wp:paragraph --><p><a href="https://example.org/old">Old</a></p><!-- /wp:paragraph -->' ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_title'   => 'Occasions',
				'post_content' => $content,
				'meta_input'   => array(
					'_leitvia_lab_status'  => $status,
					'_leitvia_lab_version' => '1.0.0',
				) + $meta,
			)
		);
	}

	/**
	 * A published page with a copy of each pattern, inserted as core does (metadata.patternName).
	 *
	 * @param int[]  $patterns Pattern IDs.
	 * @param string $inner    Markup inside each copy.
	 */
	private function page( array $patterns, string $inner = '<!-- wp:paragraph --><p><a href="https://example.org/new">New</a></p><!-- /wp:paragraph -->' ): int {
		$content = '';
		foreach ( $patterns as $id ) {
			$content .= '<!-- wp:group {"anchor":"section-' . $id . '","metadata":{"patternName":"core/block/' . $id . '"}} --><div id="section-' . $id . '" class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		}
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $content,
			)
		);
	}

	/**
	 * POST /patterns/approve with the nonce of the session, or without one.
	 *
	 * @param list<array<string, string>> $items Items.
	 * @param bool                        $nonce Whether to send the REST nonce.
	 */
	private function approve( array $items, bool $nonce = true ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/leitvia-studio/v1/patterns/approve' );
		$request->set_header( 'Content-Type', 'application/json' );
		if ( $nonce ) {
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		}
		$request->set_body( (string) wp_json_encode( array( 'items' => $items ) ) );
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Item of a pattern as the Lab sends it.
	 *
	 * @param int $id Pattern ID.
	 * @return array{ref: string, stamp: string}
	 */
	private static function item( int $id ): array {
		return array(
			'ref'   => 'block:' . $id,
			'stamp' => Approval::stamp( $id ),
		);
	}

	/**
	 * Exactly the chosen patterns change; one changed since the choice stays a draft and comes back as changed, one
	 * below its changelog version fails with the reason.
	 */
	public function test_approves_exactly_the_chosen_patterns(): void {
		$ids    = array_map( fn(): int => $this->pattern(), range( 1, 4 ) );
		$chosen = array_map( array( self::class, 'item' ), array_slice( $ids, 0, 2 ) );
		$moved  = $this->pattern();
		$stale  = self::item( $moved );
		$low    = $this->pattern( 'review', array( '_leitvia_lab_changelog' => array( array( 'version' => '2.0.0' ) ) ) );
		wp_update_post(
			array(
				'ID'           => $moved,
				'post_content' => '<!-- wp:paragraph --><p>Edited meanwhile</p><!-- /wp:paragraph -->',
			)
		);

		$response = $this->approve( array_merge( $chosen, array( $stale, self::item( $low ) ) ) );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( array( 'block:' . $ids[0], 'block:' . $ids[1] ), $data['approved'] );
		$this->assertSame( array( 'block:' . $moved ), $data['changed'] );
		$this->assertSame( array( 'block:' . $low ), array_column( $data['failed'], 'ref' ) );
		$this->assertSame( array( 'approved', 'approved', 'draft', 'draft' ), array_map( static fn( int $id ): string => (string) get_post_meta( $id, '_leitvia_lab_status', true ), $ids ) );
		$this->assertSame( 'draft', get_post_meta( $moved, '_leitvia_lab_status', true ) );
		$this->assertSame( 'review', get_post_meta( $low, '_leitvia_lab_status', true ) );
		$this->assertSame( array( 'block:' . $ids[0], 'block:' . $ids[1], 'block:' . $moved ), array_column( $data['items'], 'ref' ), 'Current items for the gallery.' );
		$this->assertSame( 'approved', $data['items'][0]['status'] );
	}

	/**
	 * An approval is a person's: no agent role, no application password, no request without the nonce of the session.
	 */
	public function test_only_a_person_approves(): void {
		$id = $this->pattern();
		$this->assertContains( $this->approve( array( self::item( $id ) ), false )->get_status(), array( 401, 403 ), 'Without the nonce.' );
		$GLOBALS['wp_rest_application_password_uuid'] = wp_generate_uuid4();
		$this->assertContains( $this->approve( array( self::item( $id ) ) )->get_status(), array( 401, 403 ), 'With an application password.' );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		$this->assertContains( $this->approve( array( self::item( $id ) ) )->get_status(), array( 401, 403 ), 'With the agent role.' );
		$this->assertSame( 'draft', get_post_meta( $id, '_leitvia_lab_status', true ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$data = $this->approve( array( self::item( $id ) ) )->get_data();
		$this->assertSame( array( 'block:' . $id ), array_column( $data['failed'], 'ref' ), 'The edit right counts per pattern.' );
		$this->assertSame( 'draft', get_post_meta( $id, '_leitvia_lab_status', true ) );
	}

	/**
	 * Lab items carry the stamp, whether another pattern has the same title and the pages that use them, linked at the
	 * anchor of the section.
	 */
	public function test_items_for_the_gallery(): void {
		$first  = $this->pattern();
		$second = $this->pattern();
		$page   = $this->page( array( $first ) );
		$items  = array_column( rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/leitvia-studio/v1/patterns' ) )->get_data(), null, 'ref' );
		$item   = $items[ 'block:' . $first ];
		$this->assertSame( Approval::stamp( $first ), $item['stamp'] );
		$this->assertTrue( $item['same_title'] );
		$this->assertSame( array( $page ), array_column( $item['used_on'], 'id' ) );
		$this->assertStringEndsWith( '#section-' . $first, $item['used_on'][0]['url'] );
		$this->assertSame( array(), $items[ 'block:' . $second ]['used_on'] );
	}

	/**
	 * The usage of a pattern names the links and images its copy on a page changed, against the pattern.
	 */
	public function test_differences_of_a_copy(): void {
		$id   = $this->pattern();
		$page = $this->page( array( $id ) );
		$diff = Usage_Index::differences( (string) get_post_field( 'post_content', $page ), 'block:' . $id );
		$this->assertSame( array( 'https://example.org/new' ), $diff['links']['page'] );
		$this->assertSame( array( 'https://example.org/old' ), $diff['links']['pattern'] );
		$this->assertSame( array(), $diff['images']['page'] );
		$this->assertNull( Usage_Index::differences( '<!-- wp:block {"ref":' . $id . '} /-->', 'block:' . $id ), 'A synced pattern is the pattern itself.' );
	}

	/**
	 * Waiting patterns by cause, from the usage index; audit-site names each cause once with patterns and pages, and
	 * the composition score leaves the approval out.
	 */
	public function test_waiting_patterns_by_cause(): void {
		$drafts  = array( $this->pattern(), $this->pattern( 'review' ) );
		$part    = $this->pattern();
		$parent  = $this->pattern( 'approved', array(), '<!-- wp:block {"ref":' . $part . '} /-->' );
		$deleted = $this->pattern();
		$pages   = array( $this->page( $drafts ), $this->page( array( $drafts[0], $parent, $deleted ) ) );
		wp_delete_post( $deleted, true );

		$waiting = Approval::waiting();
		$this->assertEqualsCanonicalizing( array( 'block:' . $drafts[0], 'block:' . $drafts[1] ), array_column( $waiting['unreviewed'], 'ref' ) );
		$this->assertEqualsCanonicalizing( $pages, array_column( $waiting['unreviewed'], 'pages', 'ref' )[ 'block:' . $drafts[0] ] );
		$this->assertSame( array( 'block:' . $parent ), array_column( $waiting['changed'], 'ref' ) );
		$this->assertSame( array( 'block:' . $deleted ), array_column( $waiting['unknown'], 'ref' ) );

		add_filter( 'leitvia_studio_preview_site', '__return_true' );
		$found = array_values( array_filter( \LeitviaStudio\Gateway\Abilities\Read_Audit::site(), static fn( array $finding ): bool => 'leitvia/pattern-approval' === $finding['check'] ) );
		remove_all_filters( 'leitvia_studio_preview_site' );
		$this->assertCount( 3, $found, 'One finding per cause.' );
		$unreviewed = array_column( $found, null, 'kind' )['unreviewed'];
		$this->assertSame( '2 patterns on 2 pages wait for approval.', $unreviewed['message'] );
		$this->assertStringContainsString( 'tab=lab', $unreviewed['url'] );
		$this->assertStringContainsString( 'Administrator', $unreviewed['fix'] );
		$this->assertStringContainsString( '> Design > Pattern Lab', $unreviewed['fix'] );

		$check = \LeitviaStudio\Gateway\Abilities\Read_Composition::check( array( 'post' => $pages[0] ) );
		$this->assertSame( array( 'pendingPattern', 'pendingPattern' ), array_values( array_intersect( array_column( $check['issues'], 'rule' ), array( 'pendingPattern', 'unknownPattern' ) ) ) );
	}

	/**
	 * POST /patterns/status with the nonce of the session.
	 *
	 * @param string   $action Action.
	 * @param string[] $refs   References.
	 * @phpstan-param list<string> $refs
	 */
	private function set_status( string $action, array $refs ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/leitvia-studio/v1/patterns/status' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$request->set_body(
			(string) wp_json_encode(
				array(
					'action' => $action,
					'refs'   => $refs,
				)
			)
		);
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Approvals go back to draft and the pages keep their copies; an unused pattern goes to the trash with its variant,
	 * comes back published and goes for good from the trash; a used one stays and names its page.
	 */
	public function test_lifecycle_of_lab_patterns(): void {
		update_option( Usage_Index::BUILT, 1 );
		$used    = $this->pattern( 'approved' );
		$unused  = $this->pattern( 'approved' );
		$variant = $this->pattern( 'draft', array( '_leitvia_lab_variant_of' => $unused ) );
		$page    = $this->page( array( $used ) );
		$before  = get_post_field( 'post_content', $page );

		$data = $this->set_status( 'draft', array( 'block:' . $used, 'block:' . $unused ) )->get_data();
		$this->assertSame( array( 'block:' . $used, 'block:' . $unused ), $data['done'] );
		$this->assertSame( 'draft', get_post_meta( $used, '_leitvia_lab_status', true ) );
		$this->assertSame( $before, get_post_field( 'post_content', $page ), 'The page keeps its copy.' );
		$this->assertSame( array( 'block:' . $used, 'block:' . $unused ), array_column( $data['items'], 'ref' ) );

		$data = $this->set_status( 'trash', array( 'block:' . $used, 'block:' . $unused ) )->get_data();
		$this->assertSame( array( 'block:' . $unused ), $data['done'] );
		$this->assertSame( array( $page ), $data['failed'][0]['pages'] );
		$this->assertSame( 'trash', get_post_status( $unused ) );
		$this->assertSame( 'trash', get_post_status( $variant ), 'The variant follows.' );
		$this->assertSame( 'publish', get_post_status( $used ) );

		$this->assertSame( array( 'block:' . $used ), array_column( $this->set_status( 'delete', array( 'block:' . $used ) )->get_data()['failed'], 'ref' ), 'Delete only from the trash.' );
		$this->assertSame( array( 'block:' . $unused ), $this->set_status( 'restore', array( 'block:' . $unused ) )->get_data()['done'] );
		$this->assertSame( 'publish', get_post_status( $unused ) );
		$this->assertSame( 'draft', get_post_meta( $unused, '_leitvia_lab_status', true ) );

		$this->set_status( 'trash', array( 'block:' . $unused ) );
		$this->assertSame( array( 'block:' . $unused ), $this->set_status( 'delete', array( 'block:' . $unused ) )->get_data()['done'] );
		$this->assertNull( get_post( $unused ) );
		$this->assertNull( get_post( $variant ) );

		// Only a person: without the nonce the route refuses.
		$request = new WP_REST_Request( 'POST', '/leitvia-studio/v1/patterns/status' );
		$request->set_param( 'action', 'draft' );
		$request->set_param( 'refs', array( 'block:' . $used ) );
		$this->assertContains( rest_get_server()->dispatch( $request )->get_status(), array( 401, 403 ) );
	}

	/**
	 * The Lab lists the trash on its own and filters by use.
	 */
	public function test_trash_and_use_filters(): void {
		$used   = $this->pattern();
		$unused = $this->pattern();
		$gone   = $this->pattern();
		$this->page( array( $used ) );
		wp_trash_post( $gone );
		$list = static function ( array $params ): array {
			$request = new WP_REST_Request( 'GET', '/leitvia-studio/v1/patterns' );
			$request->set_query_params( $params + array( 'source' => 'user' ) );
			return array_column( rest_get_server()->dispatch( $request )->get_data(), 'ref' );
		};
		$this->assertSame( array( 'block:' . $gone ), $list( array( 'trash' => true ) ) );
		$this->assertContains( 'block:' . $used, $list( array( 'used' => 'used' ) ) );
		$this->assertNotContains( 'block:' . $unused, $list( array( 'used' => 'used' ) ) );
		$this->assertContains( 'block:' . $unused, $list( array( 'used' => 'unused' ) ) );
		$this->assertNotContains( 'block:' . $gone, $list( array() ) );
	}
}
