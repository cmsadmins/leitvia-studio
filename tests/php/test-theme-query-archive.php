<?php
/**
 * The theme binding source leitvia/query-archive and the patterns that use it.
 *
 * @package LeitviaStudio
 */

/**
 * The button of leitvia/teaser-posts-row and leitvia/teaser-posts-trio leads to the archive of the term the query shows.
 */
class Test_Theme_Query_Archive extends WP_UnitTestCase {

	/**
	 * Activates the Leitvia theme and registers its patterns and the binding source.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		_register_theme_block_patterns();
		if ( ! function_exists( 'Leitvia\query_archive_value' ) ) {
			require_once get_theme_file_path( 'functions.php' );
		}
		if ( ! get_block_bindings_source( 'leitvia/query-archive' ) ) {
			Leitvia\register_query_archive_binding();
		}
	}

	/**
	 * Content of a theme pattern with the given filters in its query.
	 *
	 * @param string $slug    Pattern slug.
	 * @param string $filters JSON of taxQuery, '' for none.
	 */
	private static function pattern( string $slug, string $filters ): string {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );
		self::assertIsArray( $pattern, "$slug is registered" );
		$content = (string) $pattern['content'];
		self::assertSame( 1, substr_count( $content, '"inherit":false}' ), 'one query' );
		return '' === $filters ? $content : str_replace( '"inherit":false}', '"inherit":false,"taxQuery":' . $filters . '}', $content );
	}

	/**
	 * With a category in the filters the row lists its four latest posts and links to the category archive.
	 */
	public function test_row_links_to_the_category(): void {
		$printing = self::factory()->category->create( array( 'name' => 'Printing' ) );
		self::factory()->post->create_many( 5, array( 'post_category' => array( $printing ) ) );
		self::factory()->post->create( array( 'post_title' => 'Somewhere else' ) );

		$html = do_blocks( self::pattern( 'leitvia/teaser-posts-row', '{"category":[' . $printing . ']}' ) );
		$this->assertStringContainsString( 'href="' . esc_url( get_category_link( $printing ) ) . '"', $html );
		$this->assertSame( 4, substr_count( $html, 'class="wp-block-post ' ), 'four cards' );
		$this->assertStringNotContainsString( 'Somewhere else', $html, 'only the category' );
	}

	/**
	 * Terms under include, as newer editors save them, lead to the tag archive.
	 */
	public function test_trio_links_to_the_tag_under_include(): void {
		$tag  = self::factory()->tag->create( array( 'name' => 'Letterpress' ) );
		$post = self::factory()->post->create();
		wp_set_post_terms( $post, array( $tag ), 'post_tag' );

		$html = do_blocks( self::pattern( 'leitvia/teaser-posts-trio', '{"include":{"post_tag":[' . $tag . ']}}' ) );
		$this->assertStringContainsString( 'href="' . esc_url( get_tag_link( $tag ) ) . '"', $html );
		$this->assertStringContainsString( '<time datetime=', $html, 'dated' );
	}

	/**
	 * Without filters the button leads to the posts page, and a button outside a query keeps its saved url.
	 */
	public function test_without_filters_the_posts_page(): void {
		self::factory()->post->create();
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_for_posts', $page );

		$html = do_blocks( self::pattern( 'leitvia/teaser-posts-trio', '' ) );
		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $page ) ) . '"', $html );

		$alone = do_blocks( '<!-- wp:button {"metadata":{"bindings":{"url":{"source":"leitvia/query-archive"}}}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/kept/">Kept</a></div><!-- /wp:button -->' );
		$this->assertStringContainsString( 'href="/kept/"', $alone );
	}

	/**
	 * A query without a term keeps the url the button saved before the archive of its post type, so a list of a type
	 * without an archive still has a target; a term in the filters wins, and the filter leitvia_query_archive_url names
	 * another target.
	 */
	public function test_saved_url_and_filter(): void {
		register_post_type( 'lv_exhibit', array( 'public' => true ) );
		$button = static fn( string $type, string $filters ): string => '<!-- wp:query {"queryId":1,"query":{"postType":"' . $type . '","inherit":false' . $filters . '}} --><div class="wp-block-query"><!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button {"metadata":{"bindings":{"url":{"source":"leitvia/query-archive"}}}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/whats-on/">All</a></div><!-- /wp:button --></div><!-- /wp:buttons --></div><!-- /wp:query -->';
		$this->assertStringContainsString( 'href="/whats-on/"', do_blocks( $button( 'lv_exhibit', '' ) ), 'saved url without an archive' );
		$this->assertStringContainsString( 'href="/whats-on/"', do_blocks( $button( 'post', '' ) ), 'saved url before the posts page' );
		$term = self::factory()->category->create();
		$this->assertStringContainsString( 'href="' . esc_url( get_category_link( $term ) ) . '"', do_blocks( $button( 'post', ',"taxQuery":{"category":[' . $term . ']}' ) ) );

		$other = static fn(): string => '/places/kiln-row/';
		add_filter( 'leitvia_query_archive_url', $other );
		$this->assertStringContainsString( 'href="/places/kiln-row/"', do_blocks( $button( 'lv_exhibit', '' ) ) );
		remove_filter( 'leitvia_query_archive_url', $other );
		unregister_post_type( 'lv_exhibit' );
	}

	/**
	 * An edit with a url of its own on the button of the pattern drops the binding instead of being refused; other
	 * bindings still refuse a change of what they fill unless the same edit removes them with bind null.
	 */
	public function test_own_url_replaces_the_binding(): void {
		$content = self::pattern( 'leitvia/teaser-posts-row', '' );
		$id      = '';
		$walk    = static function ( array $blocks, string $path ) use ( &$walk, &$id ): void {
			foreach ( array_values( array_filter( $blocks, static fn( array $b ): bool => null !== $b['blockName'] ) ) as $index => $block ) {
				if ( 'core/button' === $block['blockName'] ) {
					$id = $path . $index;
				}
				$walk( $block['innerBlocks'], $path . $index . '.' );
			}
		};
		$walk( parse_blocks( $content ), 'p:' );
		$this->assertNotSame( '', $id, 'the pattern has a button' );
		$edited = LeitviaStudio\Gateway\Block_Edit::apply( $content, $id, array( 'url' => '/whats-on/' ) );
		$this->assertIsString( $edited, is_wp_error( $edited ) ? $edited->get_error_message() : '' );
		$this->assertStringNotContainsString( 'leitvia/query-archive', $edited );
		$this->assertStringContainsString( 'href="/whats-on/"', $edited );

		$bound = '<!-- wp:button {"metadata":{"bindings":{"url":{"source":"core/post-data","args":{"field":"link"}}}}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/a/">A</a></div><!-- /wp:button -->';
		$this->assertSame( 'bound', LeitviaStudio\Gateway\Block_Edit::apply( $bound, 'p:0', array( 'url' => '/b/' ) )->get_error_data()['reason'] );
		$unbound = LeitviaStudio\Gateway\Block_Edit::apply( $bound, 'p:0', array( 'url' => '/b/', 'bind' => array( 'url' => null ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One edit.
		$this->assertIsString( $unbound, is_wp_error( $unbound ) ? $unbound->get_error_message() : '' );
		$this->assertStringContainsString( 'href="/b/"', $unbound );
		$this->assertStringNotContainsString( 'bindings', $unbound );
	}
}
