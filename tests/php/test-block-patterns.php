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
	 * Entries as cards with filter: chips of the categories above the grid, six cards and a link to the next page.
	 */
	public function test_cards_filter_pattern_filters_and_loads_more(): void {
		foreach ( array( 'Pottery', 'Weaving' ) as $i => $name ) {
			$cat = self::factory()->category->create( array( 'name' => $name ) );
			self::factory()->post->create_many( 3 + $i, array( 'post_category' => array( $cat ) ) );
		}
		$html = $this->render( 'leitvia-studio/teaser-type-cards-filter' );
		$this->assertStringContainsString( 'wp-block-leitvia-query-filter', $html );
		$this->assertStringContainsString( 'Pottery', $html );
		$this->assertSame( 6, substr_count( $html, 'class="wp-block-group is-style-card' ) );
		$this->assertMatchesRegularExpression( '#data-leitvia-query="160"><a class="wp-element-button" href="[^"]+" rel="next">Load more</a>#', $html );
		$this->assertLessThan( strpos( $html, 'is-style-card' ), strpos( $html, 'wp-block-leitvia-query-filter' ), 'the filter stands above the cards' );
	}

	/**
	 * Location with map: the address is text, the saved map lists the place, and the map waits for consent.
	 */
	public function test_location_pattern_lists_the_place_behind_consent(): void {
		$html = $this->render( 'leitvia-studio/content-location-map' );
		// As text; the markers of the map canvas (data-markers) hold it a third time for the popup.
		$this->assertSame( 2, substr_count( $html, '>4 Harbour Lane, Bristol BS1 4RN<' ), 'address paragraph and place of the map' );
		$this->assertStringContainsString( '<strong>Our workshop</strong>', $html );
		$this->assertStringContainsString( 'class="leitvia-consent"', $html );
		$map = wp_list_filter( parse_blocks( WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia-studio/content-location-map' )['content'] )[0]['innerBlocks'][0]['innerBlocks'][1]['innerBlocks'], array( 'blockName' => 'leitvia/map' ) );
		$this->assertSame( array( 51.4495, -2.5973, 15 ), array( reset( $map )['attrs']['lat'], reset( $map )['attrs']['lng'], reset( $map )['attrs']['zoom'] ) );
	}

	/**
	 * Reviews with stars: three cards, each with its value as text and a Review of the course for search engines.
	 */
	public function test_reviews_pattern_adds_a_review_per_card(): void {
		$html = $this->render( 'leitvia-studio/proof-rating-reviews' );
		$this->assertSame( 3, substr_count( $html, 'class="wp-block-leitvia-rating"' ) );
		$this->assertStringContainsString( '4.5 out of 5 stars', $html );
		$reviews = wp_list_filter( Schema_Nodes::nodes(), array( '@type' => 'Review' ) );
		$this->assertCount( 3, $reviews );
		foreach ( $reviews as $review ) {
			$this->assertSame(
				array(
					'@type' => 'Course',
					'name'  => 'Evening pottery course',
				),
				$review['itemReviewed']
			);
		}
	}

	/**
	 * Property facts bind one value each to the general keys of a property.
	 */
	public function test_property_facts_bind_general_keys(): void {
		$content = WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia-studio/content-entry-facts-property' )['content'];
		preg_match_all( '/"source":"leitvia\/meta","args":\{"key":"([a-z_]+)"/', $content, $keys );
		$this->assertSame( array( 'entry_area', 'entry_rooms', 'entry_year_built', 'entry_available_from' ), $keys[1] );
		$this->assertStringContainsString( '"suffix":" m²"', $content );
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
