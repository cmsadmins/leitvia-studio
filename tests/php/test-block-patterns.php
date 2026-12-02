<?php
/**
 * Studio patterns built on the icon list and share blocks: they render the blocks as the patterns promise.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Blocks\Blocks;
use LeitviaStudio\Blocks\Icon;
use LeitviaStudio\Blocks\Schema_Nodes;
use LeitviaStudio\Lab\Foreign_Patterns;

/**
 * Renders the registered patterns content-icon-benefits and content-share-post on a single post.
 */
class Test_Block_Patterns extends WP_UnitTestCase {

	/**
	 * Forgets the structured data of the test.
	 */
	public function tear_down(): void {
		Schema_Nodes::reset();
		parent::tear_down();
	}

	/**
	 * Renders a registered pattern on the permalink of a new post, as the post content would.
	 *
	 * @param string $slug Pattern slug.
	 */
	private function render( string $slug ): string {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );
		$this->assertIsArray( $pattern, $slug );
		Schema_Nodes::reset();
		$id = self::factory()->post->create( array( 'post_content' => $pattern['content'] ) );
		$this->go_to( get_permalink( $id ) );
		$GLOBALS['post'] = get_post( $id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The loop of a single template.
		return do_blocks( $pattern['content'] );
	}

	/**
	 * Benefits with icons: one h2 and a list of five items, each with its own bundled icon hidden from screen readers.
	 */
	public function test_benefits_pattern_renders_five_icons(): void {
		$html = $this->render( 'leitvia-studio/content-icon-benefits' );
		$this->assertSame( 1, substr_count( $html, '<h2' ) );
		$this->assertSame( 1, substr_count( $html, '<ul role="list" class="wp-block-leitvia-icon-list' ) );
		$this->assertSame( 5, substr_count( $html, '<li class="wp-block-leitvia-icon-list-item"><svg class="leitvia-icon ' ) );
		$this->assertSame( 5, substr_count( $html, 'aria-hidden="true" focusable="false"' ) );
		foreach ( array( 'truck', 'recycle', 'credit-card', 'leaf', 'headphones' ) as $icon ) {
			$this->assertStringContainsString( Icon::icons()[ $icon ]['svg'] . '</svg>', $html, $icon );
		}
	}

	/**
	 * Share at the end of a post: the invitation, then one named navigation that shares the post it sits in.
	 */
	public function test_share_pattern_shares_its_post(): void {
		$html = $this->render( 'leitvia-studio/content-share-post' );
		$this->assertSame( 1, substr_count( $html, 'aria-label="Share this post"' ) );
		$this->assertStringContainsString( rawurlencode( get_permalink() ), $html );
		$this->assertLessThan( strpos( $html, '<nav ' ), strpos( $html, '<p class="has-ink-muted-color' ) );
	}

	/**
	 * A deleted pattern that a page or template still names renders its successor, hidden from the inserter and from
	 * the foreign patterns of leitvia/list-patterns.
	 */
	public function test_retired_slug_renders_its_successor(): void {
		$registry = WP_Block_Patterns_Registry::get_instance();
		Blocks::retired();
		$old = $registry->get_registered( 'leitvia-studio/content-spotlight-scene' );
		$this->assertIsArray( $old );
		$this->assertFalse( $old['inserter'] );
		$this->assertSame( $registry->get_registered( 'leitvia-studio/content-spotlight' )['content'], $old['content'] );
		$this->assertArrayNotHasKey( 'leitvia-studio/content-spotlight-scene', Foreign_Patterns::all() );
	}
}
