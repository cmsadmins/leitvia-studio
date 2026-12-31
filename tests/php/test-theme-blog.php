<?php
/**
 * The theme pattern leitvia/content-downloads and the blog parts of the theme: posts page heading, continue reading
 * link, author box, post navigation and related posts.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Block_Edit;
use LeitviaStudio\Gateway\Composition;
use LeitviaStudio\Lab\Token_Lint;

/**
 * Markup, contract entries and the front end of the download list and the blog patterns.
 */
class Test_Theme_Blog extends WP_UnitTestCase {

	/**
	 * Activates the Leitvia theme so its patterns and filters are registered.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		// The registry keeps the content of a file pattern once read; read the dynamic heading fresh in every test.
		if ( WP_Block_Patterns_Registry::get_instance()->is_registered( 'leitvia/hidden-page-blog-heading' ) ) {
			unregister_block_pattern( 'leitvia/hidden-page-blog-heading' );
		}
		_register_theme_block_patterns();
		// functions.php of the theme loads after switch_theme only on the next request, and the test case restores the
		// hooks after every test: load it once, then add the filters under test and the block style again.
		if ( ! function_exists( 'Leitvia\related_query_context' ) ) {
			require_once get_theme_file_path( 'functions.php' );
		}
		add_filter( 'render_block_context', 'Leitvia\related_query_context', 10, 3 );
		add_filter( 'render_block', 'Leitvia\hide_empty_post_lists', 10, 2 );
		if ( ! WP_Block_Styles_Registry::get_instance()->is_registered( 'core/list', 'download' ) ) {
			Leitvia\register_block_style_variations();
		}
	}

	/**
	 * Content of a registered pattern.
	 *
	 * @param string $slug Pattern slug.
	 */
	private static function content( string $slug ): string {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );
		self::assertIsArray( $pattern, "$slug is registered" );
		return (string) $pattern['content'];
	}

	/**
	 * A semantic list in the Download style; every item has exactly one link whose text names format and size,
	 * followed by a description. No icon links, no raw values.
	 */
	public function test_downloads_markup(): void {
		$content = self::content( 'leitvia/content-downloads' );
		$list    = parse_blocks( $content )[0]['innerBlocks'][2];
		$this->assertSame( 'core/list', $list['blockName'] );
		$this->assertSame( 'is-style-download', $list['attrs']['className'] );
		$this->assertStringContainsString( '<ul ', $list['innerHTML'] );
		$this->assertCount( 4, $list['innerBlocks'] );
		foreach ( $list['innerBlocks'] as $item ) {
			$this->assertSame( 'core/list-item', $item['blockName'] );
			// The sample links have no address until the site sets its files (theme 1.2.59).
			$this->assertSame( 1, preg_match_all( '#<a[ >]#', $item['innerHTML'] ) );
			$this->assertMatchesRegularExpression( '#<li><a(?: href="[^"]*")?>[^<]+ \([A-Z]+, [\d.]+ [KM]B\)</a> [^<]+\.</li>#', trim( $item['innerHTML'] ) );
		}
		$this->assertStringNotContainsString( '<svg', $content );
		$this->assertStringNotContainsString( '<img', $content );
		$this->assertSame( array(), Token_Lint::lint_markup( $content ) );
	}

	/**
	 * An agent fills an item through a page edit: the new link text and the file URL, the description after the link.
	 */
	public function test_downloads_item_edit(): void {
		$url    = 'https://example.org/wp-content/uploads/2026/10/price-list-2026.pdf';
		$result = Block_Edit::apply(
			self::content( 'leitvia/content-downloads' ),
			'p:0.2.1',
			array(
				'text'      => 'Price list 2026 (PDF, 180 KB) All plans with prices excluding VAT.',
				'link_text' => 'Price list 2026 (PDF, 180 KB)',
				'url'       => $url,
			)
		);
		$this->assertIsString( $result );
		$item = parse_blocks( $result )[0]['innerBlocks'][2]['innerBlocks'][1];
		$this->assertSame( '<li><a href="' . $url . '">Price list 2026 (PDF, 180 KB)</a> All plans with prices excluding VAT.</li>', trim( $item['innerHTML'] ) );
	}

	/**
	 * The contract lists the download pattern with full metadata and the Download list style; a product page outline
	 * with it scores without findings.
	 */
	public function test_downloads_contract(): void {
		$contract = leitvia_studio_contract()->data();
		$entry    = wp_list_filter( $contract['patterns'], array( 'slug' => 'leitvia/content-downloads' ) );
		$this->assertCount( 1, $entry );
		$entry = reset( $entry );
		$this->assertSame( array( 'content', 'detail', 'surface-alt' ), array( $entry['area'], $entry['composition']['role'], $entry['composition']['tone'] ) );
		$this->assertNotEmpty( $entry['docs']['a11y'] );
		$this->assertCount(
			1,
			wp_list_filter(
				$contract['blockStyles'],
				array(
					'block' => 'core/list',
					'name'  => 'download',
				)
			)
		);
		$this->assertTrue( WP_Block_Styles_Registry::get_instance()->is_registered( 'core/list', 'download' ) );

		$result = Composition::score( array( 'leitvia/hero-centered', 'leitvia/content-text-media', 'leitvia/content-downloads', 'leitvia/content-quote', 'leitvia/cta-banner' ), $contract, 'page-landing' );
		$this->assertSame( array(), $result['issues'] ?? array() );
		$this->assertSame( 100, $result['score'] );
	}

	/**
	 * The blog heading names the posts page and takes its excerpt as lead; without a posts page the default title stays
	 * and there is no lead.
	 */
	public function test_blog_heading_follows_posts_page(): void {
		$this->assertStringContainsString( 'Latest writing</h1>', self::content( 'leitvia/hidden-page-blog-heading' ) );
		// No excerpt, no lead: the theme never speaks a sample sentence for the site.
		$this->assertStringNotContainsString( 'has-lead-font-size', self::content( 'leitvia/hidden-page-blog-heading' ) );

		$journal = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Journal',
				'post_excerpt' => 'Notes from the workshop, every Friday.',
			)
		);
		update_option( 'page_for_posts', $journal );
		unregister_block_pattern( 'leitvia/hidden-page-blog-heading' );
		_register_theme_block_patterns();
		$content = self::content( 'leitvia/hidden-page-blog-heading' );
		$this->assertStringContainsString( '<h1 class="wp-block-heading">Journal</h1>', $content );
		$this->assertStringContainsString( 'Notes from the workshop, every Friday.</p>', $content );
		$this->assertSame( 1, substr_count( $content, '<h1' ) );
	}

	/**
	 * A posts page keeps its image and content on the blog overview; content that repeats the excerpt stays out.
	 */
	public function test_blog_heading_shows_image_and_content_of_the_posts_page(): void {
		$image   = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$journal = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Journal',
				'post_excerpt' => 'Notes from the workshop.',
				'post_content' => '<!-- wp:paragraph --><p>Who writes here and why.</p><!-- /wp:paragraph -->',
			)
		);
		set_post_thumbnail( $journal, $image );
		update_option( 'page_for_posts', $journal );
		$render  = static function (): string {
			unregister_block_pattern( 'leitvia/hidden-page-blog-heading' );
			_register_theme_block_patterns();
			return self::content( 'leitvia/hidden-page-blog-heading' );
		};
		$content = $render();
		$this->assertStringContainsString( '<p>Who writes here and why.</p>', $content );
		$this->assertStringContainsString( 'wp-image-' . $image, $content );
		$this->assertStringContainsString( 'Notes from the workshop.</p>', $content );

		wp_update_post(
			array(
				'ID'           => $journal,
				'post_excerpt' => '',
			)
		);
		$this->assertStringNotContainsString( 'New essays, projects and notes', $render(), 'the content replaces the default lead' );

		wp_update_post(
			array(
				'ID'           => $journal,
				'post_excerpt' => 'Notes from the workshop.',
				'post_content' => '<!-- wp:paragraph --><p>Notes from the workshop.</p><!-- /wp:paragraph -->',
			)
		);
		$this->assertSame( 1, substr_count( $render(), 'Notes from the workshop.' ) );
	}

	/**
	 * The continue reading link carries the post title for screen readers; the post navigation names direction and
	 * title in each link inside a named nav landmark.
	 */
	public function test_read_more_and_post_navigation(): void {
		$cat   = self::factory()->category->create();
		$older = self::factory()->post->create(
			array(
				'post_title'    => 'Older field note',
				'post_date'     => '2026-01-01 10:00:00',
				'post_category' => array( $cat ),
			)
		);
		$post  = self::factory()->post->create(
			array(
				'post_title'    => 'Current field note',
				'post_date'     => '2026-02-01 10:00:00',
				'post_category' => array( $cat ),
			)
		);

		$this->go_to( get_permalink( $post ) );
		the_post();
		$more = do_blocks( '<!-- wp:pattern {"slug":"leitvia/hidden-page-read-more"} /-->' );
		$nav  = do_blocks( '<!-- wp:pattern {"slug":"leitvia/hidden-page-post-navigation"} /-->' );
		wp_reset_postdata();

		$this->assertStringContainsString( 'Continue reading<span class="screen-reader-text">', $more );
		$this->assertStringContainsString( 'Current field note', $more );
		$this->assertStringContainsString( '<nav aria-label="More articles"', $nav );
		$this->assertMatchesRegularExpression( '#<a [^>]*href="' . preg_quote( get_permalink( $older ), '#' ) . '"[^>]*>\s*<span class="post-navigation-link__label">Previous article:</span> <span class="post-navigation-link__title">Older field note</span>#', $nav );
		$this->assertStringNotContainsString( 'Next article:', $nav, 'no next post, no link' );
	}

	/**
	 * The author box names and links the author and shows the biography, without an avatar.
	 */
	public function test_author_box(): void {
		$author = self::factory()->user->create(
			array(
				'role'          => 'author',
				'user_nicename' => 'mara-lindqvist',
				'display_name'  => 'Mara Lindqvist',
				'description'   => 'Mara writes about accessible publishing.',
			)
		);
		$post   = self::factory()->post->create( array( 'post_author' => $author ) );

		$this->go_to( get_permalink( $post ) );
		the_post();
		$html = do_blocks( '<!-- wp:pattern {"slug":"leitvia/hidden-page-post-author"} /-->' );
		wp_reset_postdata();

		$this->assertStringContainsString( '<aside aria-label="About the author"', $html );
		$this->assertStringContainsString( 'About the author</h2>', $html );
		$this->assertStringContainsString( get_author_posts_url( $author ), $html );
		$this->assertStringContainsString( 'Mara writes about accessible publishing.', $html );
		$this->assertStringNotContainsString( 'avatar', $html );
	}

	/**
	 * Related posts come from the categories of the current post, without the post itself; with no other post in them
	 * the section and its heading are left out.
	 */
	public function test_related_posts(): void {
		$design = self::factory()->category->create();
		$other  = self::factory()->category->create();
		$post   = self::factory()->post->create(
			array(
				'post_title'    => 'Grids in print',
				'post_category' => array( $design ),
			)
		);
		self::factory()->post->create(
			array(
				'post_title'    => 'Margins that breathe',
				'post_category' => array( $design ),
			)
		);
		self::factory()->post->create(
			array(
				'post_title'    => 'Opening hours in winter',
				'post_category' => array( $other ),
			)
		);
		$lonely = self::factory()->post->create(
			array(
				'post_title'    => 'A post alone',
				'post_category' => array( self::factory()->category->create() ),
			)
		);
		$markup = '<!-- wp:pattern {"slug":"leitvia/hidden-page-related-posts"} /-->';

		$this->go_to( get_permalink( $post ) );
		the_post();
		$html = do_blocks( $markup );
		wp_reset_postdata();
		$this->assertStringContainsString( 'Related articles</h2>', $html );
		$this->assertStringContainsString( 'Margins that breathe', $html );
		$this->assertStringNotContainsString( 'Grids in print', $html, 'the current post is left out' );
		$this->assertStringNotContainsString( 'Opening hours in winter', $html, 'other categories are left out' );
		$query  = WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia/hidden-page-related-posts' )['content'];
		$nested = do_blocks( '<!-- wp:group --><div class="wp-block-group">' . $query . '</div><!-- /wp:group -->' );
		$this->assertStringNotContainsString( 'Opening hours in winter', $nested, 'also with the query inside a group' );

		$this->go_to( get_permalink( $lonely ) );
		the_post();
		$this->assertSame( '', trim( do_blocks( $markup ) ) );
		wp_reset_postdata();
	}

	/**
	 * A post teaser with a query renders nothing, heading included, while there is no post: as a Pattern block and as
	 * inserted content with patternName. A teaser whose query has a text for no results (core/query-no-results) stays
	 * and shows that text. Teasers without a query and teasers with posts stay.
	 */
	public function test_empty_post_teasers_are_left_out(): void {
		$no_results = '#<!-- wp:query-no-results -->.*?<!-- /wp:query-no-results -->#s';
		$inserted   = static function ( string $slug, bool $text = true ) use ( $no_results ): string {
			$blocks                                        = parse_blocks( $text ? self::content( $slug ) : (string) preg_replace( $no_results, '', self::content( $slug ) ) );
			$blocks[0]['attrs']['metadata']['patternName'] = $slug;
			return serialize_blocks( $blocks );
		};
		$grid       = do_blocks( '<!-- wp:pattern {"slug":"leitvia/teaser-posts-grid"} /-->' );
		$this->assertStringContainsString( 'There are no posts here at the moment.', $grid, 'the text for no results shows' );
		$this->assertStringContainsString( '<h2', $grid );
		$this->assertStringContainsString( 'There are no posts here at the moment.', do_blocks( $inserted( 'leitvia/teaser-posts-list' ) ) );
		$this->assertSame( '', trim( do_blocks( $inserted( 'leitvia/teaser-posts-list', false ) ) ), 'without a text for no results the section goes' );
		$this->assertSame( '', trim( do_blocks( $inserted( 'leitvia/teaser-featured-post' ) ) ), 'a query as root block' );
		$this->assertStringContainsString( '<h2', do_blocks( '<!-- wp:pattern {"slug":"leitvia/teaser-cards-3"} /-->' ) );
		$this->assertStringContainsString( '<h2', do_blocks( self::content( 'leitvia/teaser-posts-grid' ) ), 'without patternName the content stays' );

		// The related news of the theme and More entries of Studio the same way.
		$text    = '<!-- wp:query-no-results --><!-- wp:paragraph --><p>No posts yet.</p><!-- /wp:paragraph --><!-- /wp:query-no-results -->';
		$related = parse_blocks( '<!-- wp:group {"className":"leitvia-related-news"} --><div class="wp-block-group leitvia-related-news"><!-- wp:query --><div class="wp-block-query">' . $text . '</div><!-- /wp:query --></div><!-- /wp:group -->' )[0];
		$this->assertSame( '<div>x</div>', Leitvia\related_news_empty( '<div>x</div>', $related ) );
		$related['innerBlocks'][0]['innerBlocks'] = array();
		$this->assertSame( '', Leitvia\related_news_empty( '<div>x</div>', $related ) );
		$more = parse_blocks( '<!-- wp:query {"namespace":"' . LeitviaStudio\Model\Entry_View::MORE . '"} --><div class="wp-block-query">' . $text . '</div><!-- /wp:query -->' )[0];
		$this->assertSame( '<div>x</div>', LeitviaStudio\Model\Entry_View::hide_empty_more( '<div>x</div>', $more ) );
		$more['innerBlocks'] = array();
		$this->assertSame( '', LeitviaStudio\Model\Entry_View::hide_empty_more( '<div>x</div>', $more ) );

		self::factory()->post->create( array( 'post_title' => 'Notes from the print shop' ) );
		$this->assertStringContainsString( 'Notes from the print shop', do_blocks( '<!-- wp:pattern {"slug":"leitvia/teaser-posts-grid"} /-->' ) );
		$this->assertStringContainsString( 'Notes from the print shop', do_blocks( $inserted( 'leitvia/teaser-posts-list' ) ) );
	}

	/**
	 * The contract lists the blog parts as frame patterns of the page area.
	 */
	public function test_blog_parts_in_contract(): void {
		$patterns = leitvia_studio_contract()->data()['patterns'];
		foreach ( array( 'post-author', 'post-navigation', 'read-more', 'related-posts' ) as $name ) {
			$entry = wp_list_filter( $patterns, array( 'slug' => "leitvia/hidden-page-$name" ) );
			$this->assertCount( 1, $entry, $name );
			$entry = reset( $entry );
			$this->assertSame( array( 'page', 'frame' ), array( $entry['area'], $entry['composition']['role'] ), $name );
		}
	}

	/**
	 * Content of a file pattern read again, with values of post_details() a plugin sets through its filter.
	 *
	 * @param string                $slug    Pattern slug.
	 * @param array<string, string> $details Values by key.
	 */
	private static function content_with( string $slug, array $details = array() ): string {
		$set = static fn( array $values ): array => $details + $values;
		add_filter( 'leitvia_post_details', $set );
		unregister_block_pattern( $slug );
		_register_theme_block_patterns();
		$content = self::content( $slug );
		remove_filter( 'leitvia_post_details', $set );
		return $content;
	}

	/**
	 * Excerpt, date and the hint of the post card, in archives and related posts: all three by default, in the markup
	 * from before the setting; each one set to hidden goes, and nothing else. The title keeps the link of the card.
	 */
	public function test_parts_of_the_post_card(): void {
		$parts = array(
			'card_excerpt'   => array( '<!-- wp:post-excerpt {"excerptLength":25} /-->' ),
			'card_date'      => array( '<!-- wp:post-date {"metadata":{"bindings":{"datetime":{"source":"core/post-data","args":{"field":"date"}}}},"textColor":"ink-muted","fontSize":"meta"} /-->' ),
			'card_read_more' => array(
				'<!-- wp:paragraph {"className":"leitvia-card-cta","style":{"typography":{"fontWeight":"600","textDecoration":"underline"}},"textColor":"accent"} -->',
				'<p class="leitvia-card-cta has-accent-color has-text-color" style="font-weight:600;text-decoration:underline">Continue reading</p>',
				'<!-- /wp:paragraph -->',
			),
		);
		foreach ( array(
			'leitvia/hidden-page-post-card'     => array( "\n\t\t", '<!-- wp:post-title {"isLink":true} /-->' ),
			'leitvia/hidden-page-related-posts' => array( "\n\t\t\t\t", '<!-- wp:post-title {"level":3,"isLink":true} /-->' ),
		) as $slug => list( $break, $title ) ) {
			$default = self::content_with( $slug );
			$lines   = array_map( static fn( array $part ): string => $break . implode( $break, $part ), $parts );
			$this->assertStringContainsString( $break . $title . implode( '', $lines ) . substr( $break, 0, -1 ) . '</div>', $default, $slug );
			foreach ( $lines as $key => $part ) {
				$this->assertSame( str_replace( $part, '', $default ), self::content_with( $slug, array( $key => 'hidden' ) ), "$slug $key" );
			}
			$bare = self::content_with( $slug, array_fill_keys( array_keys( $parts ), 'hidden' ) );
			$this->assertSame( str_replace( $lines, '', $default ), $bare, $slug );
			$this->assertStringContainsString( $title, $bare );
			$this->assertSame( serialize_blocks( parse_blocks( $bare ) ), $bare, "$slug stays valid block markup" );
			self::content_with( $slug );
		}
	}

	/**
	 * The search lists its results as before by default, to the byte; with cards it shows the post card of the archives
	 * in their grid, a result without an image as a card of text.
	 */
	public function test_search_results(): void {
		$slug     = 'leitvia/hidden-page-search-results';
		$category = self::factory()->category->create( array( 'name' => 'Workshop' ) );
		$image    = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		$with     = self::factory()->post->create(
			array(
				'post_title'    => 'Letterpress on Fridays',
				'post_category' => array( $category ),
			)
		);
		set_post_thumbnail( $with, $image );
		self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Letterpress room',
			)
		);
		// The template before the setting.
		$before   = <<<'HTML'
	<!-- wp:query {"query":{"inherit":true},"layout":{"type":"default"}} -->
	<div class="wp-block-query">
		<!-- wp:post-template -->
			<!-- wp:post-date {"metadata":{"bindings":{"datetime":{"source":"core/post-data","args":{"field":"date"}}}}} /-->
			<!-- wp:post-title {"isLink":true} /-->
			<!-- wp:post-excerpt /-->
			<!-- wp:pattern {"slug":"leitvia/hidden-page-read-more"} /-->
		<!-- /wp:post-template -->
		<!-- wp:query-pagination {"paginationArrow":"arrow"} -->
			<!-- wp:query-pagination-previous /-->
			<!-- wp:query-pagination-numbers /-->
			<!-- wp:query-pagination-next /-->
		<!-- /wp:query-pagination -->
		<!-- wp:query-no-results -->
			<!-- wp:pattern {"slug":"leitvia/hidden-page-no-results"} /-->
		<!-- /wp:query-no-results -->
	</div>
	<!-- /wp:query -->
HTML;
		$template = (string) preg_replace( '#<!-- wp:template-part .*? /-->#', '', (string) file_get_contents( get_theme_file_path( 'templates/search.html' ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Template of the theme.
		$tag      = "\t" . '<!-- wp:pattern {"slug":"' . $slug . '"} /-->';
		$this->assertStringContainsString( $tag, $template );
		$render = function ( string $markup, string $search = 'Letterpress' ): string {
			$this->go_to( home_url( '/?s=' . $search ) );
			return self::without_counters( do_blocks( $markup ) );
		};

		self::content_with( $slug );
		$list = $render( $template );
		$this->assertStringContainsString( 'Letterpress on Fridays', $list );
		$this->assertSame( $render( str_replace( $tag, $before, $template ) ), $list );
		$this->assertSame( $render( str_replace( $tag, $before, $template ), 'nothing-has-this' ), $render( $template, 'nothing-has-this' ) );
		update_option( 'posts_per_page', 1 );
		$this->assertStringContainsString( 'wp-block-query-pagination', $render( $template ) );
		$this->assertSame( $render( str_replace( $tag, $before, $template ) ), $render( $template ) );
		update_option( 'posts_per_page', 10 );

		self::content_with( $slug, array( 'search_results' => 'cards' ) );
		$cards = $render( $template );
		self::content_with( $slug );
		$this->assertStringContainsString( '<div class="wp-block-query alignwide', $cards );
		$this->assertMatchesRegularExpression( '#<ul class="columns-3 [^"]*leitvia-post-grid[^"]*wp-block-post-template#', $cards );
		$this->assertSame( 2, substr_count( $cards, 'wp-block-group leitvia-post-card' ) );
		$items = array_slice( explode( '<li class="wp-block-post', $cards ), 1 );
		$this->assertCount( 2, $items );
		foreach ( $items as $item ) {
			$this->assertSame( str_contains( $item, 'Letterpress on Fridays' ) ? 1 : 0, substr_count( $item, '<img' ), 'only the result with an image has one' );
			$this->assertSame( str_contains( $item, 'Letterpress on Fridays' ) ? 1 : 0, substr_count( $item, '<figure' ), 'no empty frame' );
			$this->assertMatchesRegularExpression( '#<h2 class="wp-block-post-title"><a href="[^"]+"#', $item );
		}
		$this->assertStringContainsString( 'Workshop</a>', $cards );
	}

	/**
	 * Rendered HTML without the running numbers core counts up with every block of a request.
	 *
	 * @param string $html Rendered HTML.
	 */
	private static function without_counters( string $html ): string {
		return (string) preg_replace( '#(wp-elements-|wp-block-search__input-)\d+#', '$1', $html );
	}

	/**
	 * Attaches the filters of the post label, which the test case drops between tests.
	 */
	private static function attach_label(): void {
		add_filter( 'render_block_data', 'Leitvia\post_template_enter' );
		add_filter( 'render_block_core/post-template', 'Leitvia\post_template_leave' );
		add_filter( 'render_block_core/post-terms', 'Leitvia\post_label_before', 12, 3 );
		add_filter( 'render_block_core/post-title', 'Leitvia\post_label_before', 9, 3 );
		add_filter( 'post_link', 'Leitvia\latest_posts_link', PHP_INT_MAX, 2 );
		add_filter( 'render_block_core/latest-posts', 'Leitvia\latest_posts_label' );
	}

	/**
	 * In a list the label of a post stands as plain text before the heading with its title, only at that post and not
	 * in the admin. Without a label the markup stays as it was.
	 */
	public function test_label_in_lists(): void {
		$paid = self::factory()->post->create(
			array(
				'post_title' => 'A paid story',
				'post_date'  => '2026-01-01 10:00:00',
			)
		);
		self::factory()->post->create( array( 'post_title' => 'A story of our own' ) );
		$markup = '<!-- wp:pattern {"slug":"leitvia/teaser-posts-grid"} /-->';
		$latest = '<!-- wp:latest-posts /-->';
		$render = static fn(): array => array( self::without_counters( do_blocks( $markup ) ), do_blocks( $latest ) );
		$plain  = $render();
		self::attach_label();
		$this->assertSame( $plain, $render(), 'no label, no change' );

		add_filter( 'leitvia_post_label', static fn( string $label, int $post ): string => $post === $paid ? 'Ad <b>& partner</b>' : $label, 10, 2 );
		$class = 'class="has-ink-muted-color has-text-color has-meta-font-size">Ad &lt;b&gt;&amp; partner&lt;/b&gt;</';
		$html  = $render()[0];
		$this->assertSame( 1, substr_count( $html, 'Ad &lt;b&gt;' ) );
		$this->assertMatchesRegularExpression( '#<p ' . preg_quote( $class, '#' ) . 'p><h3 [^>]*wp-block-post-title[^>]*><a [^>]*>A paid story</a></h3>#', $html );
		$this->assertSame( $plain[0], str_replace( '<p ' . $class . 'p>', '', $html ) );

		foreach ( array( '', '/%postname%/' ) as $structure ) {
			$this->set_permalink_structure( $structure );
			$html = do_blocks( $latest );
			$this->assertSame( 1, substr_count( $html, 'Ad &lt;b&gt;' ), $structure );
			$this->assertMatchesRegularExpression( '#<li><div ' . preg_quote( $class, '#' ) . 'div><a class="wp-block-latest-posts__post-title" [^>]*>A paid story</a>#', $html );
		}
		$this->set_permalink_structure( '' );

		set_current_screen( 'edit-post' );
		$this->assertStringNotContainsString( 'Ad &lt;b&gt;', implode( '', $render() ), 'not in the admin' );
		set_current_screen( 'front' );
	}

	/**
	 * The labels of the block Latest Posts add no query, however many posts it lists, also with parameters in the links.
	 */
	public function test_label_of_latest_posts_needs_no_query(): void {
		self::factory()->post->create_many( 12 );
		$this->set_permalink_structure( '/%postname%/' );
		add_filter( 'post_link', static fn( string $url ): string => add_query_arg( 'b', 2, add_query_arg( 'a', 1, $url ) ) );
		self::attach_label();
		$queries = static function ( int $posts ): array {
			wp_cache_flush();
			wp_load_alloptions();
			$before = get_num_queries();
			$html   = do_blocks( '<!-- wp:latest-posts {"postsToShow":' . $posts . '} /-->' );
			return array( get_num_queries() - $before, substr_count( $html, '>Advertisement</div><a class="wp-block-latest-posts__post-title"' ) );
		};
		$queries( 3 ); // Once for what core looks up in the first render only.
		$three  = $queries( 3 );
		$twelve = $queries( 12 );
		add_filter( 'leitvia_post_label', static fn(): string => 'Advertisement' );
		$this->assertSame( array( array( $three[0], 3 ), array( $twelve[0], 12 ) ), array( $queries( 3 ), $queries( 12 ) ) );
		$this->assertSame( array( $three[0], 0, 0 ), array( $twelve[0], $three[1], $twelve[1] ) );
	}

	/**
	 * On its own page the label of a post stands once: before the category line, without one before the title, wherever
	 * the title stands, and again when the template renders a second time. Titles of other posts stay without.
	 */
	public function test_label_on_the_page_of_the_post(): void {
		self::attach_label();
		add_filter( 'leitvia_post_label', static fn(): string => 'Advertisement' );
		$label = '<p class="has-ink-muted-color has-text-color has-meta-font-size">Advertisement</p>';
		$terms = '<!-- wp:post-terms {"term":"category","className":"leitvia-primary-term"} /-->';
		$title = '<!-- wp:post-title {"level":1} /-->';
		$post  = static fn( array $categories ): int => self::factory()->post->create( array( 'post_category' => $categories ) );
		$news  = self::factory()->category->create( array( 'name' => 'News' ) );
		$open  = function ( int $id, string $markup ): string {
			$this->go_to( get_permalink( $id ) );
			return do_blocks( $markup );
		};

		$id = $post( array( $news ) );
		foreach ( array( 'first', 'second' ) as $run ) {
			$html = $open( $id, $terms . $title . '<!-- wp:post-terms {"term":"category"} /-->' );
			$this->assertStringStartsWith( $label . '<div class="taxonomy-category leitvia-primary-term', $html, $run );
			$this->assertSame( 1, substr_count( $html, $label ), $run );
		}

		$html = $open( $post( array( $news ) ), $title . $terms . '<!-- wp:post-title {"level":2} /-->' );
		$this->assertStringStartsWith( $label . '<h1 class="wp-block-post-title', $html, 'the category below the title' );
		$this->assertSame( 1, substr_count( $html, $label ) );

		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$html = $open( $page, $terms . $title );
		$this->assertSame( 1, substr_count( $html, $label ) );
		$this->assertStringContainsString( $label . '<h1 class="wp-block-post-title', $html, 'no category line' );

		// The template of the theme: once at the top, before the category in the header of the article.
		$template = (string) preg_replace( '#<!-- wp:template-part .*? /-->#', '', (string) file_get_contents( get_theme_file_path( 'templates/single.html' ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Template of the theme.
		$single   = $post( array( self::factory()->category->create() ) );
		$html     = $open( $single, $template );
		$this->assertSame( 1, substr_count( $html, $label ), 'no related posts, one label' );
		$this->assertMatchesRegularExpression( '#<header [^>]*>\s*' . preg_quote( $label, '#' ) . '<div [^>]*leitvia-primary-term#', $html );

		$this->go_to( get_permalink( $single ) );
		$other = new WP_Block(
			parse_blocks( $title )[0],
			array(
				'postId'   => $id,
				'postType' => 'post',
			)
		);
		$this->assertStringNotContainsString( $label, $other->render(), 'the title of another post' );
		$this->go_to( home_url( '/' ) );
		$this->assertStringNotContainsString(
			$label,
			( new WP_Block(
				parse_blocks( $title )[0],
				array(
					'postId'   => $id,
					'postType' => 'post',
				)
			) )->render(),
			'not on its page'
		);
	}
}
