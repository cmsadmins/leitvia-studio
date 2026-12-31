<?php
/**
 * The category page of the theme: chips of its children, lead post, rows of a topic and the template part above the list.
 *
 * @package LeitviaStudio
 */

/**
 * The template category.html with inc/blocks/categories.php, inc/blocks/query.php and inc/related-posts.php of the theme.
 */
class Test_Theme_Category extends WP_UnitTestCase {

	/**
	 * What the template got for the lead post and the part category-intro.
	 */
	private const ADDED = '<!-- wp:pattern {"slug":"leitvia/hidden-page-category-lead"} /--><!-- wp:template-part {"slug":"category-intro","align":"wide"} /-->';

	/**
	 * Choices of post_details() of the running test.
	 *
	 * @var array<string, string>
	 */
	private static array $details = array();

	/**
	 * Activates the theme and attaches the filters under test: functions.php may have been loaded by an earlier test
	 * class, whose hooks the test case has reset since.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		if ( ! function_exists( 'Leitvia\category_lead' ) ) {
			require_once get_theme_file_path( 'functions.php' );
		}
		add_filter( 'render_block_core/categories', 'Leitvia\category_chips_all', 10, 2 );
		add_filter( 'render_block_core/group', 'Leitvia\drop_empty_navigation' );
		add_filter( 'render_block_core/group', 'Leitvia\related_news_empty', 10, 2 );
		add_filter( 'render_block_context', 'Leitvia\related_query_context', 10, 3 );
		add_filter( 'query_loop_block_query_vars', 'Leitvia\term_query_vars', 10, 2 );
		add_action( 'pre_get_posts', 'Leitvia\category_lead_query' );
		add_filter( 'pre_render_block', 'Leitvia\category_lead_block', 10, 2 );
		add_filter( 'pre_render_block', 'Leitvia\category_lead_before_list', 10, 2 );
		add_filter( 'pre_render_block', 'Leitvia\category_intro_first_page', 10, 2 );
		add_filter( 'render_block_core/query', 'Leitvia\category_lead_list', 10, 3 );
		add_filter( 'render_block_core/template-part', 'Leitvia\drop_empty_template_part' );
		add_filter( 'wp_omit_loading_attr_threshold', 'Leitvia\eager_images' );
		self::$details = array();
		add_filter( 'leitvia_post_details', static fn( array $details ): array => self::$details + $details );
		update_option( 'posts_per_page', 3 );
		register_taxonomy( 'kind', 'post', array( 'public' => true ) );
	}

	/**
	 * Removes the taxonomy.
	 */
	public function tear_down(): void {
		unregister_taxonomy( 'kind' );
		parent::tear_down();
	}

	/**
	 * A category.
	 *
	 * @param string $name   Name.
	 * @param int    $parent Parent category.
	 */
	private static function category( string $name, int $parent = 0 ): int { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.parentFound -- As in wp_insert_term().
		return self::factory()->category->create(
			array(
				'name'   => $name,
				'parent' => $parent,
			)
		);
	}

	/**
	 * A post of a day in March 2026.
	 *
	 * @param string $title    Title.
	 * @param int    $category Category.
	 * @param int    $day      Day.
	 * @param string $kind     Term of the taxonomy kind, '' for none.
	 */
	private static function post( string $title, int $category, int $day, string $kind = '' ): int {
		$id = self::factory()->post->create(
			array(
				'post_title'    => $title,
				'post_category' => array( $category ),
				'post_date'     => sprintf( '2026-03-%02d 10:00:00', $day ),
			)
		);
		if ( '' !== $kind ) {
			wp_set_object_terms( $id, $kind, 'kind' );
		}
		return $id;
	}

	/**
	 * The main area of the template category as the current page shows it, its patterns read anew.
	 *
	 * @param string $without Markup to leave out of the template.
	 */
	private static function main( string $without = '' ): string {
		foreach ( array( 'category-chips', 'category-lead', 'post-card' ) as $name ) {
			if ( WP_Block_Patterns_Registry::get_instance()->is_registered( "leitvia/hidden-page-$name" ) ) {
				unregister_block_pattern( "leitvia/hidden-page-$name" );
			}
		}
		_register_theme_block_patterns();
		$template = (string) file_get_contents( get_theme_file_path( 'templates/category.html' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.
		self::assertSame( 1, substr_count( $template, self::ADDED ) );
		self::assertSame( 1, preg_match( '#<!-- wp:group \{"tagName":"main".*<!-- /wp:group -->#s', $template, $main ) );
		// Numbers in ids and layout classes count up with every render.
		return (string) preg_replace( '/(wp-container-[a-z-]+|wp-block-search__input-)\d+/', '$1N', do_blocks( '' === $without ? $main[0] : str_replace( $without, '', $main[0] ) ) );
	}

	/**
	 * Titles of the posts in a piece of HTML, in their order.
	 *
	 * @param string $html HTML.
	 * @return list<string>
	 */
	private static function titles( string $html ): array {
		preg_match_all( '#<h[2-3][^>]*wp-block-post-title[^>]*>(.*?)</h[2-3]>#s', $html, $found );
		return array_map( 'wp_strip_all_tags', $found[1] );
	}

	/**
	 * Saves content in a template part of the theme.
	 *
	 * @param string $slug    Slug of the part.
	 * @param string $content Content.
	 */
	private static function part( string $slug, string $content ): void {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_name'    => $slug,
				'post_title'   => $slug,
				'post_content' => $content,
			)
		);
		wp_set_object_terms( $id, 'leitvia', 'wp_theme' );
		wp_set_object_terms( $id, 'uncategorized', 'wp_template_part_area' );
	}

	/**
	 * A section with a heading above a query loop on posts.
	 *
	 * @param string $heading Heading.
	 * @param array  $query   Settings of the query besides type and order.
	 * @param string $space   Namespace of the query, '' for none.
	 * @param string $more    Blocks after the post template.
	 */
	private static function row( string $heading, array $query, string $space = '', string $more = '' ): string {
		$attrs = array(
			'queryId' => 9,
			'query'   => $query + array(
				'perPage'  => 6,
				'postType' => 'post',
				'order'    => 'desc',
				'orderBy'  => 'date',
				'inherit'  => false,
			),
		) + ( '' === $space ? array() : array( 'namespace' => $space ) );
		return '<!-- wp:group {"className":"leitvia-hide-empty"} --><div class="wp-block-group leitvia-hide-empty"><!-- wp:heading --><h2 class="wp-block-heading">' . $heading . '</h2><!-- /wp:heading --><!-- wp:query ' . wp_json_encode( $attrs ) . ' --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"level":3} /--><!-- /wp:post-template -->' . $more . '</div><!-- /wp:query --></div><!-- /wp:group -->';
	}

	/**
	 * With the defaults the page is the same, byte by byte, as from the template without the lead and the part: on the
	 * first and the second page, and with an empty category.
	 */
	public function test_defaults_change_nothing(): void {
		$garden = self::category( 'Garden' );
		$tools  = self::category( 'Tools', $garden );
		$empty  = self::category( 'Empty' );
		for ( $day = 1; $day <= 5; $day++ ) {
			self::post( "Note $day", $day % 2 ? $garden : $tools, $day, 'review' );
		}
		foreach ( array( get_category_link( $garden ), add_query_arg( 'paged', 2, get_category_link( $garden ) ), get_category_link( $empty ) ) as $url ) {
			$this->go_to( $url );
			$html = self::main();
			$this->assertSame( self::main( self::ADDED ), $html, $url );
			$this->assertStringContainsString( '>All</a>', $html );
		}
		$this->go_to( get_category_link( $garden ) );
		$this->assertSame( array( 'Note 5', 'Note 4', 'Note 3' ), self::titles( self::main() ) );
	}

	/**
	 * With category_chips children the chips of a category page are its direct children by name, also beyond the twelve
	 * largest and with posts only further below, without "All" and none marked as current.
	 */
	public function test_chips_name_the_children_of_the_category(): void {
		self::$details = array( 'category_chips' => 'children' );
		$garden        = self::category( 'Garden' );
		$tools         = self::category( 'Tools', $garden );
		$beds          = self::category( 'Beds', $garden );
		$raised        = self::category( 'Raised beds', $beds );
		self::category( 'No posts yet', $garden );
		self::post( 'Spade', $tools, 1 );
		self::post( 'Wooden bed', $raised, 2 );
		for ( $i = 1; $i <= 14; $i++ ) {
			self::factory()->post->create_many( 2, array( 'post_category' => array( self::category( sprintf( 'Topic %02d', $i ) ) ) ) );
		}

		$this->go_to( get_category_link( $garden ) );
		$html = self::main();
		$this->assertSame( 1, preg_match( '#<nav\b[^>]*aria-label="Categories".*?</nav>#s', $html, $nav ) );
		preg_match_all( '#<li class="cat-item[^"]*"><a href="([^"]*)"[^>]*>([^<]*)</a>#', $nav[0], $chips );
		$this->assertSame( array( 'Beds', 'Tools' ), $chips[2] );
		$this->assertSame( esc_url( get_category_link( $tools ) ), $chips[1][1] );
		$this->assertStringContainsString( 'is-style-chips', $nav[0] );
		$this->assertStringNotContainsString( 'aria-current', $nav[0] );

		$this->go_to( get_category_link( $beds ) );
		$this->assertSame( 1, preg_match_all( '#<li class="cat-item#', self::main() ), 'the one child of a child' );
	}

	/**
	 * Without children the row is left out with its navigation. The posts index and the archive of a tag keep all
	 * categories with "All".
	 */
	public function test_chips_of_children_elsewhere(): void {
		self::$details = array( 'category_chips' => 'children' );
		$garden        = self::category( 'Garden' );
		$tools         = self::category( 'Tools', $garden );
		$post          = self::post( 'Spade', $tools, 1 );
		self::post( 'Hedge', $garden, 2 );
		wp_set_post_tags( $post, 'steel' );

		$this->go_to( get_category_link( $tools ) );
		$html = self::main();
		$this->assertStringNotContainsString( 'aria-label="Categories"', $html );
		$this->assertStringNotContainsString( 'wp-block-categories', $html );

		$chips = '<!-- wp:categories {"className":"is-style-chips"} /-->';
		foreach ( array( home_url( '/' ), get_tag_link( get_term_by( 'slug', 'steel', 'post_tag' ) ) ) as $url ) {
			$this->go_to( $url );
			$html = do_blocks( $chips );
			$this->assertStringContainsString( '>All</a>', $html, $url );
			$this->assertStringContainsString( '>Garden</a>', $html, $url );
			$this->assertStringContainsString( '>Tools</a>', $html, $url );
		}
	}

	/**
	 * The latest post with the term, from a subcategory here, stands once above the list of the first page and in the
	 * list of no page; the pages count the posts that are left. One query finds it.
	 */
	public function test_lead_stands_above_the_list_once(): void {
		self::$details = array( 'category_lead' => 'kind:review' );
		$garden        = self::category( 'Garden' );
		$tools         = self::category( 'Tools', $garden );
		self::post( 'Note 1', $garden, 1, 'review' );
		self::post( 'Note 2', $garden, 2 );
		$lead = self::post( 'Spade test', $tools, 3, 'review' );
		for ( $day = 4; $day <= 7; $day++ ) {
			self::post( "Note $day", $garden, $day );
		}
		self::post( 'Elsewhere', self::category( 'Kitchen' ), 9, 'review' );

		$lookups = 0;
		$count   = static function ( string $sql ) use ( &$lookups ): string {
			$lookups += str_contains( $sql, 'term_relationships' ) && str_contains( $sql, 'LIMIT 0, 1' ) ? 1 : 0;
			return $sql;
		};
		add_filter( 'query', $count );
		$this->go_to( get_category_link( $garden ) );
		$this->assertSame( $lead, Leitvia\category_lead() );
		// Six posts are left for the list, two full pages of three; with the lead there would be a third page.
		$this->assertSame( array( 6, 2 ), array( (int) $GLOBALS['wp_query']->found_posts, (int) $GLOBALS['wp_query']->max_num_pages ) );
		$html = self::main();
		remove_filter( 'query', $count );
		$this->assertSame( 1, $lookups );
		$this->assertSame( array( 'Spade test', 'Note 7', 'Note 6', 'Note 5' ), self::titles( $html ) );
		$this->assertStringNotContainsString( 'Spade test', substr( $html, (int) strpos( $html, 'leitvia-post-grid' ) ) );
		$this->assertMatchesRegularExpression( '#<h2 class="[^"]*has-heading-m-font-size[^"]*"><a href="' . preg_quote( get_permalink( $lead ), '#' ) . '"#', $html );
		$this->assertSame( 2, substr_count( $html, 'wp-block-post-template ' ), 'the lead and the list' );
		// No image, no empty column beside the text.
		$this->assertDoesNotMatchRegularExpression( '#<div class="wp-block-column\b[^>]*>\s*</div>#', $html );

		$this->go_to( add_query_arg( 'paged', 2, get_category_link( $garden ) ) );
		$this->assertSame( array( 'Note 4', 'Note 2', 'Note 1' ), self::titles( self::main() ) );

		// A feed, the posts index and the archive of another taxonomy keep it.
		foreach ( array( get_category_feed_link( $garden ), home_url( '/' ), get_term_link( 'review', 'kind' ) ) as $url ) {
			$this->go_to( $url );
			$this->assertSame( 0, Leitvia\category_lead(), $url );
			$this->assertSame( array(), $GLOBALS['wp_query']->get( 'post__not_in' ), $url );
		}
	}

	/**
	 * The image of the lead loads at once with high priority, the images of the list below lazily, also in a template
	 * saved before it had the pattern of the lead.
	 */
	public function test_image_of_the_lead_loads_first(): void {
		self::$details = array( 'category_lead' => 'kind:review' );
		$garden        = self::category( 'Garden' );
		$image         = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		wp_update_attachment_metadata(
			$image,
			array(
				'width'  => 1600,
				'height' => 900,
				'file'   => (string) get_post_meta( $image, '_wp_attached_file', true ),
			)
		);
		foreach ( array( self::post( 'Spade test', $garden, 1, 'review' ), self::post( 'Note 2', $garden, 2 ), self::post( 'Note 3', $garden, 3 ) ) as $post ) {
			set_post_thumbnail( $post, $image );
		}
		// Core keeps all three for the page load; an earlier test may have set them.
		$threshold = wp_omit_loading_attr_threshold();
		wp_omit_loading_attr_threshold( true );
		$pages = array();
		foreach ( array( '', self::ADDED ) as $without ) {
			$this->go_to( get_category_link( $garden ) );
			wp_high_priority_element_flag( true );
			wp_increase_content_media_count( -wp_increase_content_media_count( 0 ) );
			$pages[] = self::main( $without );
		}
		add_filter( 'wp_omit_loading_attr_threshold', static fn(): int => $threshold, 99 );
		wp_omit_loading_attr_threshold( true );
		foreach ( $pages as $html ) {
			preg_match_all( '#<img\b[^>]*>#', $html, $images );
			$this->assertCount( 3, $images[0] );
			$this->assertStringContainsString( 'fetchpriority="high"', $images[0][0] );
			$this->assertStringNotContainsString( 'loading="lazy"', $images[0][0] );
			$this->assertStringContainsString( 'loading="lazy"', $images[0][1] );
			$this->assertStringContainsString( 'loading="lazy"', $images[0][2] );
			$this->assertSame( array( 'Spade test', 'Note 3', 'Note 2' ), self::titles( $html ) );
			$this->assertLessThan( strpos( $html, 'Spade test' ), strpos( $html, '<img' ) );
		}
	}

	/**
	 * Without such a term or post, or with a taxonomy that is gone, the page stays as it is.
	 */
	public function test_no_lead_without_a_post(): void {
		$garden = self::category( 'Garden' );
		self::post( 'Note 1', $garden, 1 );
		self::post( 'Elsewhere', self::category( 'Kitchen' ), 2, 'review' );
		$this->go_to( get_category_link( $garden ) );
		$before = self::main();
		foreach ( array( 'kind:review', 'kind:no-such-term', 'gone:review' ) as $term ) {
			self::$details = array( 'category_lead' => $term );
			$this->go_to( get_category_link( $garden ) );
			$this->assertSame( 0, Leitvia\category_lead(), $term );
			$this->assertSame( $before, self::main(), $term );
		}
	}

	/**
	 * A category whose only post is the lead shows it without an empty list and without the text for no results. A
	 * template saved before the pattern existed shows the lead above its list, once.
	 */
	public function test_lead_alone_and_in_a_saved_template(): void {
		self::$details = array( 'category_lead' => 'kind:review' );
		$garden        = self::category( 'Garden' );
		self::post( 'Spade test', $garden, 1, 'review' );
		$this->go_to( get_category_link( $garden ) );
		$html = self::main();
		$this->assertSame( array( 'Spade test' ), self::titles( $html ) );
		$this->assertStringNotContainsString( 'wp-block-query-no-results', $html );
		$this->assertStringNotContainsString( 'leitvia-post-grid', $html );

		self::post( 'Note 2', $garden, 2 );
		$this->go_to( get_category_link( $garden ) );
		$this->assertSame( array( 'Spade test', 'Note 2' ), self::titles( self::main( self::ADDED ) ) );
	}

	/**
	 * The part category-intro stands between the lead and the list of the first page and on no other page.
	 */
	public function test_intro_on_the_first_page_only(): void {
		self::$details = array( 'category_lead' => 'kind:review' );
		$garden        = self::category( 'Garden' );
		self::post( 'Spade test', $garden, 1, 'review' );
		for ( $day = 2; $day <= 6; $day++ ) {
			self::post( "Note $day", $garden, $day );
		}
		self::part( 'category-intro', '<!-- wp:paragraph --><p>Read this first.</p><!-- /wp:paragraph -->' );
		$this->go_to( get_category_link( $garden ) );
		$html = self::main();
		$this->assertMatchesRegularExpression( '#Spade test.*<div class="[^"]*wp-block-template-part[^"]*alignwide[^"]*">\s*<p[^>]*>Read this first\.</p>\s*</div>.*leitvia-post-grid#s', str_replace( 'alignwide wp-block-template-part', 'wp-block-template-part alignwide', $html ) );
		$this->go_to( add_query_arg( 'paged', 2, get_category_link( $garden ) ) );
		$html = self::main();
		$this->assertStringNotContainsString( 'Read this first.', $html );
		$this->assertStringNotContainsString( 'wp-block-template-part', $html );
	}

	/**
	 * Query loops list the posts of a term alone, with leitviaChildTerms those of its child terms too, in both formats
	 * of taxQuery and inside a group.
	 */
	public function test_child_terms_of_a_query(): void {
		$garden = self::category( 'Garden' );
		$tools  = self::category( 'Tools', $garden );
		self::post( 'Hedge', $garden, 1 );
		self::post( 'Spade', $tools, 2 );
		$this->go_to( home_url( '/' ) );
		$terms = array( 'category' => array( $garden ) );
		$this->assertSame( array( 'Hedge' ), self::titles( do_blocks( self::row( 'Garden', array( 'taxQuery' => $terms ) ) ) ) );
		foreach ( array( $terms, array( 'include' => $terms ) ) as $tax ) {
			$this->assertSame(
				array( 'Spade', 'Hedge' ),
				self::titles(
					do_blocks(
						self::row(
							'Garden',
							array(
								'taxQuery'          => $tax,
								'leitviaChildTerms' => true,
							)
						)
					)
				)
			);
		}
	}

	/**
	 * A query with the namespace leitvia/topic lists only posts of the category on screen and below it that match its
	 * own terms too, without the lead of the page; elsewhere its terms count alone. With a post format alone core joins
	 * the clauses with OR; the category still holds.
	 */
	public function test_topic_rows_follow_the_category(): void {
		$garden = self::category( 'Garden' );
		$tools  = self::category( 'Tools', $garden );
		$hall   = self::category( 'Kitchen' );
		self::post( 'Best spades', $tools, 1, 'best-of' );
		self::post( 'Best hedges', $garden, 2, 'best-of' );
		self::post( 'Best pans', $hall, 3, 'best-of' );
		self::post( 'Hedge news', $garden, 4 );
		$row = self::row( 'Best of', array( 'taxQuery' => array( 'kind' => array( get_term_by( 'slug', 'best-of', 'kind' )->term_id ) ) ), 'leitvia/topic' );

		$this->go_to( get_category_link( $garden ) );
		$this->assertSame( array( 'Best hedges', 'Best spades' ), self::titles( do_blocks( $row ) ) );
		$this->go_to( get_category_link( $tools ) );
		$this->assertSame( array( 'Best spades' ), self::titles( do_blocks( $row ) ) );
		$this->go_to( home_url( '/' ) );
		$this->assertSame( array( 'Best pans', 'Best hedges', 'Best spades' ), self::titles( do_blocks( $row ) ) );

		self::$details = array( 'category_lead' => 'kind:best-of' );
		$this->go_to( get_category_link( $garden ) );
		$this->assertSame( array( 'Best spades' ), self::titles( do_blocks( $row ) ), 'the lead is not listed again' );

		$video = self::post( 'Pan video', $hall, 5 );
		set_post_format( $video, 'video' );
		$this->assertSame( array( 'Hedge news', 'Best spades' ), self::titles( do_blocks( self::row( 'Texts', array( 'format' => array( 'standard' ) ), 'leitvia/topic' ) ) ) );
	}

	/**
	 * A group with the class leitvia-hide-empty is left out with its heading while no list in it has posts, inside a
	 * template part and around one too. A text for no results keeps it, wherever it stands.
	 */
	public function test_empty_sections_are_left_out(): void {
		$garden = self::category( 'Garden' );
		$empty  = self::category( 'Empty' );
		self::post( 'Hedge', $garden, 1 );
		$full = self::row( 'Garden', array( 'taxQuery' => array( 'category' => array( $garden ) ) ) );
		$none = self::row( 'Nothing', array( 'taxQuery' => array( 'category' => array( $empty ) ) ) );
		$text = self::row( 'Soon', array( 'taxQuery' => array( 'category' => array( $empty ) ) ), '', '<!-- wp:query-no-results --><!-- wp:paragraph --><p>Nothing yet.</p><!-- /wp:paragraph --><!-- /wp:query-no-results -->' );
		$this->go_to( home_url( '/' ) );
		$this->assertStringContainsString( 'Garden</h2>', do_blocks( $full ) );
		$this->assertSame( '', do_blocks( $none ) );
		$this->assertStringContainsString( 'Soon</h2>', do_blocks( $text ) );
		$this->assertStringContainsString( 'Nothing</h2>', do_blocks( str_replace( 'leitvia-hide-empty', 'other', $none ) ), 'any other group stays' );

		self::part( 'rows-full', $full . $none );
		self::part( 'rows-none', $none );
		self::part( 'rows-text', $text );
		$part = static fn( string $slug ): string => '<!-- wp:template-part {"slug":"' . $slug . '","theme":"leitvia"} /-->';
		$html = do_blocks( $part( 'rows-full' ) );
		$this->assertStringContainsString( 'Garden</h2>', $html );
		$this->assertStringNotContainsString( 'Nothing</h2>', $html );
		$this->assertSame( '', do_blocks( $part( 'rows-none' ) ), 'no wrapper of the part either' );
		$group = static fn( string $slug ): string => '<!-- wp:group {"className":"leitvia-hide-empty"} --><div class="wp-block-group leitvia-hide-empty"><!-- wp:heading --><h2 class="wp-block-heading">Rows</h2><!-- /wp:heading -->' . $part( $slug ) . '</div><!-- /wp:group -->';
		$this->assertStringContainsString( 'Rows</h2>', do_blocks( $group( 'rows-full' ) ) );
		$this->assertSame( '', do_blocks( $group( 'rows-none' ) ) );
		$this->assertStringContainsString( 'Nothing yet.', do_blocks( $group( 'rows-text' ) ) );
	}
}
