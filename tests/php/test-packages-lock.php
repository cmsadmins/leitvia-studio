<?php
/**
 * Gateway change packages: the lock of apply and rollback.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Operation;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Gateway\Pipeline;

/**
 * One request at a time applies, rolls back or rejects a package; a second one gets leitvia_package_busy, a lock left
 * behind is taken over, the lock goes away even when the request throws.
 */
class Test_Packages_Lock extends WP_UnitTestCase {

	/**
	 * Administrator who applies.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * An agent at "suggest" everywhere, an administrator.
	 */
	public function set_up(): void {
		parent::set_up();
		update_option(
			Gateway::OPTION,
			array(
				'overrides' => array(
					'areas' => array_fill_keys( array( 'content', 'structure', 'design' ), 'suggest' ),
					'kinds' => Gateway::KINDS,
				),
			) + Gateway::DEFAULTS
		);
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
	}

	/**
	 * A package that creates a page with this title, as the agent; the administrator is signed in afterwards.
	 *
	 * @param string $title Page title.
	 * @return int Package ID.
	 */
	private function package( string $title ): int {
		$page   = array(
			'post_title'   => $title,
			'post_content' => '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->',
		);
		$target = array(
			'post'      => 0,
			'post_type' => 'page',
		);
		$result = Pipeline::run( new Operation( 'leitvia/test-write', 'content', $target, '', static fn( array $state ): array => $page + $state, array(), 'lock-' . $title ) );
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertSame( 'package', $result['mode'] );
		wp_set_current_user( $this->admin );
		return $result['package'];
	}

	/**
	 * Pages with this title.
	 *
	 * @param string $title Page title.
	 */
	private static function pages( string $title ): int {
		return count(
			get_posts(
				array(
					'post_type'   => 'page',
					'post_status' => 'any',
					'title'       => $title,
					'fields'      => 'ids',
				)
			)
		);
	}

	/**
	 * Sets the lock of a package as another request would.
	 *
	 * @param int $id   Package ID.
	 * @param int $time Time the lock was taken.
	 */
	private static function hold( int $id, int $time ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test.
			$wpdb->options,
			array(
				'option_name'  => Packages::LOCK_PREFIX . $id,
				'option_value' => (string) $time,
				'autoload'     => 'off',
			)
		);
	}

	/**
	 * Whether the lock row of a package exists, read from the database.
	 *
	 * @param int $id Package ID.
	 */
	private static function locked( int $id ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", Packages::LOCK_PREFIX . $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test.
	}

	/**
	 * While another request holds the lock, apply() refuses with leitvia_package_busy (409) and writes nothing.
	 */
	public function test_second_apply_while_locked_returns_busy(): void {
		$package = $this->package( 'Locked page' );
		self::hold( $package, time() );
		$result = Packages::apply( $package );
		$this->assertWPError( $result );
		$this->assertSame( 'leitvia_package_busy', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertSame( 0, self::pages( 'Locked page' ) );
		$this->assertSame( 'open', Packages::state( $package ) );
		$this->assertTrue( self::locked( $package ), 'the lock of the other request stays' );
	}

	/**
	 * A second apply() that starts while the first writes gets leitvia_package_busy; exactly one page comes out.
	 */
	public function test_two_applies_create_exactly_one_page(): void {
		$package = $this->package( 'Parallel page' );
		$second  = null;
		$started = false;
		$race    = static function () use ( $package, &$second, &$started ): void {
			// The flag comes first: without the lock the nested apply() would fire this hook again.
			if ( ! $started ) {
				$started = true;
				$second  = Packages::apply( $package );
			}
		};
		add_action( 'wp_insert_post', $race );
		$first = Packages::apply( $package );
		remove_action( 'wp_insert_post', $race );
		$this->assertIsArray( $first, is_wp_error( $first ) ? wp_json_encode( $first->get_error_data() ) : '' );
		$this->assertSame( array( 1 ), $first['applied'] );
		$this->assertWPError( $second );
		$this->assertSame( 'leitvia_package_busy', $second->get_error_code() );
		$this->assertSame( 1, self::pages( 'Parallel page' ) );
		$this->assertFalse( self::locked( $package ) );
	}

	/**
	 * While a request applies a package, the detail (get-package) says busy applying and the state stays open; a lock
	 * left behind or released says nothing. A second apply after the first applies nothing again.
	 */
	public function test_detail_says_applying_while_locked(): void {
		$package = $this->package( 'Busy page' );
		$this->assertSame( '', Packages::detail( $package )['busy'] );

		$seen  = array();
		$watch = static function () use ( $package, &$seen ): void {
			$detail = Packages::detail( $package );
			$seen[] = array( $detail['busy'], $detail['state'] );
		};
		add_action( 'wp_insert_post', $watch );
		$first = Packages::apply( $package );
		remove_action( 'wp_insert_post', $watch );
		$this->assertSame( array( 'applying', 'open' ), $seen[0] );
		$this->assertSame( 'applied', $first['state'] );
		$this->assertSame( '', Packages::busy_with( $package ) );

		$again = Packages::apply( $package );
		$this->assertWPError( $again );
		$this->assertSame( 'leitvia_package_closed', $again->get_error_code() );
		$this->assertSame( 1, self::pages( 'Busy page' ) );

		self::hold( $package, time() );
		$this->assertSame( 'busy', Packages::busy_with( $package ), 'a lock without its action' );
		delete_option( Packages::LOCK_PREFIX . $package );
		self::hold( $package, time() - 2 * HOUR_IN_SECONDS );
		$this->assertSame( '', Packages::busy_with( $package ), 'a lock left behind' );
	}

	/**
	 * While another request holds the lock, reject() refuses with leitvia_package_busy and the package stays open;
	 * unlock() leaves a lock it does not hold alone.
	 */
	public function test_reject_while_locked_returns_busy(): void {
		$package = $this->package( 'Reject page' );
		self::hold( $package, time() );
		$result = Packages::reject( $package );
		$this->assertWPError( $result );
		$this->assertSame( 'leitvia_package_busy', $result->get_error_code() );
		$this->assertSame( 'open', Packages::state( $package ) );
		$this->assertTrue( self::locked( $package ), 'the lock of the other request stays' );

		delete_option( Packages::LOCK_PREFIX . $package );
		$this->assertSame( 'rejected', Packages::reject( $package )['state'] );
		$this->assertFalse( self::locked( $package ) );
	}

	/**
	 * An exception while the package is applied still releases the lock.
	 */
	public function test_lock_is_released_after_exception(): void {
		$package = $this->package( 'Throwing page' );
		$throw   = static function (): void {
			throw new \RuntimeException( 'boom' );
		};
		add_action( 'leitvia_studio_package_applied', $throw );
		try {
			Packages::apply( $package );
			$this->fail( 'the exception reaches the caller' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'boom', $e->getMessage() );
		} finally {
			remove_action( 'leitvia_studio_package_applied', $throw );
		}
		$this->assertFalse( self::locked( $package ) );
	}

	/**
	 * A lock older than an hour was left behind by a request that died; apply() takes it over and runs.
	 */
	public function test_stale_lock_is_taken_over(): void {
		$package = $this->package( 'Stale page' );
		self::hold( $package, time() - 2 * HOUR_IN_SECONDS );
		$result = Packages::apply( $package );
		$this->assertIsArray( $result, is_wp_error( $result ) ? wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertSame( 'applied', $result['state'] );
		$this->assertSame( 1, self::pages( 'Stale page' ) );
		$this->assertFalse( self::locked( $package ) );
	}

	/**
	 * A lock counts as left behind only after PHP would have ended its request: max_execution_time plus a minute, at
	 * least five minutes, an hour without a limit.
	 */
	public function test_lock_lives_as_long_as_a_request_may_run(): void {
		$limit = ini_get( 'max_execution_time' );
		$cases = array(
			// max_execution_time, age of the lock, whether apply() takes it over.
			array( 30, 6 * MINUTE_IN_SECONDS, true ),
			array( 30, 4 * MINUTE_IN_SECONDS, false ),
			array( 900, 10 * MINUTE_IN_SECONDS, false ),
			array( 900, 17 * MINUTE_IN_SECONDS, true ),
			array( 0, 50 * MINUTE_IN_SECONDS, false ),
			array( 0, 61 * MINUTE_IN_SECONDS, true ),
		);
		try {
			foreach ( $cases as $i => list( $max, $age, $taken ) ) {
				set_time_limit( $max );
				$package = $this->package( 'Limit page ' . $i );
				self::hold( $package, time() - $age );
				$result = Packages::apply( $package );
				$label  = "max_execution_time {$max}, lock {$age} s old";
				if ( $taken ) {
					$this->assertIsArray( $result, $label );
					$this->assertSame( 'applied', $result['state'], $label );
				} else {
					$this->assertWPError( $result, $label );
					$this->assertSame( 'leitvia_package_busy', $result->get_error_code(), $label );
				}
			}
		} finally {
			set_time_limit( (int) $limit );
		}
	}

	/**
	 * Rollback holds the same lock: busy while another request holds it, runs and releases it afterwards, also
	 * when it throws.
	 */
	public function test_rollback_is_locked_too(): void {
		$package = $this->package( 'Rollback page' );
		$this->assertSame( 'applied', Packages::apply( $package )['state'] );
		$this->assertSame( 1, self::pages( 'Rollback page' ) );

		self::hold( $package, time() );
		$result = Packages::rollback( $package );
		$this->assertWPError( $result );
		$this->assertSame( 'leitvia_package_busy', $result->get_error_code() );
		$this->assertSame( 1, self::pages( 'Rollback page' ), 'nothing rolled back' );
		$this->assertSame( 'applied', Packages::state( $package ) );

		delete_option( Packages::LOCK_PREFIX . $package );
		$throw = static function (): void {
			throw new \RuntimeException( 'boom' );
		};
		add_action( 'leitvia_studio_package_rolled_back', $throw );
		try {
			Packages::rollback( $package );
			$this->fail( 'the exception reaches the caller' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'boom', $e->getMessage() );
		} finally {
			remove_action( 'leitvia_studio_package_rolled_back', $throw );
		}
		$this->assertFalse( self::locked( $package ) );
		$this->assertSame( 0, self::pages( 'Rollback page' ) );
		$this->assertSame( 'rolled_back', Packages::state( $package ) );
	}
}
