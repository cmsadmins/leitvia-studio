<?php
/**
 * Titles of change packages in the Inbox list and the recipe run each belongs to.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Gateway\Recipes;

/**
 * Packages::label() says what a package changes; Packages::recipes() groups the packages of a recipe run.
 */
class Test_Packages_Label extends WP_UnitTestCase {

	/**
	 * Signs in an agent.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
	}

	/**
	 * Paragraphs as block markup.
	 *
	 * @param string ...$texts Texts.
	 */
	private static function paragraphs( string ...$texts ): string {
		return implode( '', array_map( static fn( string $text ): string => "<!-- wp:paragraph --><p>{$text}</p><!-- /wp:paragraph -->", $texts ) );
	}

	/**
	 * A stored operation on a post, or one that creates a post when the target is empty.
	 *
	 * @param array<string, mixed> $target Target.
	 * @param array<string, mixed> $state  New state.
	 * @return array<string, mixed>
	 */
	private static function entry( array $target, array $state ): array {
		return array(
			'ability'   => 'leitvia/update-content',
			'area'      => 'content',
			'target'    => $target,
			'base_hash' => '',
			'level'     => 'suggest',
			'kinds'     => array(),
			'state'     => $state,
			'findings'  => array(),
		);
	}

	/**
	 * A package that creates a page is titled with the kind and title of the new page.
	 */
	public function test_label_for_create_page(): void {
		$id = Packages::add(
			'release-review-leistungen',
			self::entry(
				array(),
				array(
					'post_type'    => 'page',
					'post_title'   => 'Leistungen',
					'post_status'  => 'publish',
					'post_content' => self::paragraphs( 'Text' ),
				)
			)
		);
		$this->assertSame( 'Create Page “Leistungen”', Packages::label( $id ) );
		$summary = Packages::summary( $id );
		$this->assertSame( 'Create Page “Leistungen”', $summary['label'] );
		$this->assertSame( 'release-review-leistungen', $summary['key'] );
	}

	/**
	 * A change to an existing page counts the blocks it changes when it is added, so the title stays after the page
	 * changed (as after applying). A second target adds "and 1 more change".
	 */
	public function test_label_for_changed_blocks_counts(): void {
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Startseite',
				'post_content' => self::paragraphs( 'A', 'B', 'C' ),
			)
		);
		$new  = self::paragraphs( 'A', 'B', 'C', 'D', 'E', 'F' );
		$id   = Packages::add( 'task-home', self::entry( array( 'post' => $page ), array( 'post_content' => $new ) ) );
		$this->assertSame( 'Startseite: 3 blocks changed', Packages::label( $id ) );

		wp_update_post(
			array(
				'ID'           => $page,
				'post_content' => $new,
			)
		);
		$this->assertSame( 'Startseite: 3 blocks changed', Packages::label( $id ), 'the count is the one from when the change was added' );

		$menu = self::factory()->post->create(
			array(
				'post_type'    => 'wp_navigation',
				'post_title'   => 'Hauptnavigation',
				'post_status'  => 'publish',
				'post_content' => '',
			)
		);
		Packages::add( 'task-home', self::entry( array( 'post' => $menu ), array( 'post_title' => 'Main' ) ) );
		$this->assertSame( 'Startseite: 3 blocks changed and 1 more change', Packages::label( $id ) );

		$only_menu = Packages::add( 'task-menu', self::entry( array( 'post' => $menu ), array( 'post_title' => 'Main' ) ) );
		$this->assertSame( 'Change Navigation Menu “Hauptnavigation”', Packages::label( $only_menu ), 'no block changed: kind and title' );
	}

	/**
	 * A package whose page is gone names the page by its ID, with the title the stored state had.
	 */
	public function test_label_for_deleted_target(): void {
		$page   = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Alt',
			)
		);
		$id     = Packages::add(
			'',
			self::entry(
				array( 'post' => $page ),
				array(
					'post_type'    => 'page',
					'post_content' => self::paragraphs( 'Neu' ),
				)
			)
		);
		$titled = Packages::add(
			'',
			self::entry(
				array( 'post' => $page ),
				array(
					'post_type'  => 'page',
					'post_title' => 'Alt',
				)
			)
		);
		wp_delete_post( $page, true );
		$this->assertSame( sprintf( 'Deleted page (ID %d)', $page ), Packages::label( $id ) );
		$this->assertSame( sprintf( 'Deleted page “Alt” (ID %d)', $page ), Packages::label( $titled ) );
	}

	/**
	 * A post without a title is named "(no title)".
	 */
	public function test_label_without_title(): void {
		$id = Packages::add( '', self::entry( array(), array( 'post_type' => 'page' ) ) );
		$this->assertSame( 'Create Page “(no title)”', Packages::label( $id ) );
	}

	/**
	 * A title given to the package after add() (Leitvia Pro names the package of a design system) stays its label;
	 * the key or the ability name as title does not.
	 */
	public function test_given_title_wins(): void {
		$new = array(
			'post_type'  => 'page',
			'post_title' => 'Neu',
		);
		$id  = Packages::add( 'design-system', self::entry( array(), $new ) );
		$this->assertSame( 'Create Page “Neu”', Packages::label( $id ) );
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Design system Harbour, version 2',
			)
		);
		$this->assertSame( 'Design system Harbour, version 2', Packages::label( $id ) );
		$own = Packages::add( '', self::entry( array(), $new ) );
		$this->assertSame( 'Create Page “Neu”', Packages::label( $own ), 'the ability name as title is no given title' );
	}

	/**
	 * Packages of one recipe run (the key recipe-<name>) get the recipe with their run (user and key for packages
	 * without RECIPE_META) and step, oldest first; other packages get null.
	 */
	public function test_recipes_group_one_run(): void {
		$page = static fn( string $title ): array => self::entry( array(), array( 'post_title' => $title ) + array( 'post_type' => 'page' ) );
		$ids  = array();
		foreach ( array( 'A', 'B', 'C' ) as $text ) {
			$ids[] = Packages::add( 'recipe-leitvia-company', $page( $text ) );
			Packages::set_state( end( $ids ), 'applied' );
		}
		$other = Packages::add( 'task-other', $page( 'D' ) );
		$items = array_column( Packages::recipes( Packages::all() ), 'recipe', 'id' );
		$this->assertNull( $items[ $other ] );
		foreach ( $ids as $index => $id ) {
			$this->assertSame(
				array(
					'run'   => get_current_user_id() . ':recipe-leitvia-company',
					'slug'  => 'leitvia/company',
					'title' => 'Company',
					'step'  => $index + 1,
					'steps' => 3,
				),
				$items[ $id ]
			);
		}
	}

	/**
	 * Two runs of the same recipe with the same key are two groups: each package notes the run (Recipes::running())
	 * that made it.
	 */
	public function test_two_runs_of_same_recipe_are_two_groups(): void {
		$running = new ReflectionProperty( Recipes::class, 'running' );
		$running->setAccessible( true );
		$page = static fn( string $title ): array => self::entry( array(), array( 'post_title' => $title ) + array( 'post_type' => 'page' ) );
		$runs = array();
		try {
			foreach ( array( 'first', 'second' ) as $run ) {
				$running->setValue( null, 'leitvia/company#' . wp_generate_uuid4() );
				foreach ( array( 'A', 'B' ) as $text ) {
					$runs[ $run ][] = Packages::add( 'release-review', $page( $text ) );
					Packages::set_state( end( $runs[ $run ] ), 'applied' );
				}
			}
		} finally {
			$running->setValue( null, '' );
		}
		$items = array_column( Packages::recipes( Packages::all() ), 'recipe', 'id' );
		foreach ( $runs as $ids ) {
			$this->assertSame( array( 1, 2 ), array_map( static fn( int $id ): int => $items[ $id ]['step'], $ids ) );
			$this->assertSame( array( 2, 2 ), array_map( static fn( int $id ): int => $items[ $id ]['steps'], $ids ) );
			$this->assertSame( 'leitvia/company', $items[ $ids[0] ]['slug'] );
		}
	}
}
