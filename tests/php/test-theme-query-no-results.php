<?php
/**
 * The line of a query loop without results in the teaser patterns of the theme, and how agents edit and add it.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Block_Edit;

/**
 * Teaser patterns say that nothing matches, the text of that line changes by its ID, and insert adds the block to a
 * query that lacks one.
 */
class Test_Theme_Query_No_Results extends WP_UnitTestCase {

	/**
	 * Activates the Leitvia theme and registers its patterns.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		_register_theme_block_patterns();
	}

	/**
	 * The teaser lists render the line instead of cards when the query finds nothing.
	 */
	public function test_teaser_patterns_say_when_nothing_matches(): void {
		foreach ( array( 'teaser-posts-badge', 'teaser-posts-grid', 'teaser-posts-list', 'teaser-posts-row', 'teaser-posts-trio' ) as $slug ) {
			$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia/' . $slug );
			$this->assertIsArray( $pattern, $slug );
			$this->assertStringContainsString( '<!-- wp:query-no-results -->', $pattern['content'], $slug );
			// No post in the test site, so the query is empty.
			$this->assertStringContainsString( 'There are no posts here at the moment.', do_blocks( $pattern['content'] ), $slug );
		}
	}

	/**
	 * The paragraph inside query-no-results has a path ID and takes a new text.
	 */
	public function test_text_changes_by_id(): void {
		$content = WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia/teaser-posts-grid' )['content'];
		$id      = '';
		$find    = static function ( array $blocks, string $path ) use ( &$find, &$id ): void {
			foreach ( array_values( array_filter( $blocks, static fn( array $b ): bool => null !== $b['blockName'] ) ) as $i => $block ) {
				if ( 'core/query-no-results' === $block['blockName'] ) {
					$id = $path . $i . '.0';
				}
				$find( (array) $block['innerBlocks'], $path . $i . '.' );
			}
		};
		$find( parse_blocks( $content ), 'p:' );
		$this->assertNotSame( '', $id );
		$changed = Block_Edit::apply( $content, $id, array( 'text' => 'There are no exhibitions at the moment.' ) );
		$this->assertIsString( $changed );
		$this->assertStringContainsString( 'There are no exhibitions at the moment.', $changed );
		$this->assertStringNotContainsString( 'There are no posts here at the moment.', $changed );
	}

	/**
	 * The edit insert after the post template adds the block with its paragraph; the catalog lists it.
	 */
	public function test_insert_after_post_template(): void {
		$names = array_column( \LeitviaStudio\Blocks\Catalog::get(), 'name' );
		$this->assertContains( 'core/query-no-results', $names );
		$content = '<!-- wp:query {"queryId":7,"query":{"perPage":3,"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query -->';
		$changed = Block_Edit::structure(
			$content,
			'p:0.0',
			array(
				'insert' => array(
					'block' => 'core/query-no-results',
					'inner' => array(
						array(
							'block' => 'core/paragraph',
							'text'  => 'Nothing on at the moment.',
						),
					),
				),
			)
		);
		$this->assertIsString( $changed, is_wp_error( $changed ) ? $changed->get_error_message() : '' );
		$query = parse_blocks( $changed )[0];
		$this->assertSame( array( 'core/post-template', 'core/query-no-results' ), array_values( array_filter( array_column( $query['innerBlocks'], 'blockName' ) ) ) );
		$this->assertStringContainsString( 'Nothing on at the moment.', do_blocks( $changed ) );
	}
}
