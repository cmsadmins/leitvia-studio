<?php
/**
 * Byline, sidebar, author box and author page of the theme with the choices of post_details().
 *
 * @package LeitviaStudio
 */

/**
 * Patterns hidden-page-post-*, inc/post-byline.php and the switches in inc/blocks of the theme: every default leaves
 * the markup as it was, every other value changes its own part only.
 */
class Test_Theme_Byline extends WP_UnitTestCase {

	/**
	 * Author with a page of their own.
	 *
	 * @var int
	 */
	private int $author;

	/**
	 * Post of the author.
	 *
	 * @var int
	 */
	private int $post;

	/**
	 * Activates the theme, attaches its filters again and creates a post of an author whose slug is not the login.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		if ( ! function_exists( 'Leitvia\author_photo' ) ) {
			require_once get_theme_file_path( 'functions.php' );
		}
		// functions.php may have been loaded by an earlier test class, whose hooks the test case has reset since.
		_register_theme_block_patterns();
		add_filter( 'render_block_core/template-part', 'Leitvia\drop_empty_template_part' );
		add_filter( 'render_block_core/group', 'Leitvia\post_aside_scroll_region', 10, 2 );
		add_filter( 'render_block_core/group', 'Leitvia\byline_under_title', 10, 2 );
		add_filter( 'render_block_core/group', 'Leitvia\drop_empty_post_aside', 10, 2 );
		add_filter( 'pre_option_show_avatars', 'Leitvia\show_author_photo' );
		add_filter( 'pre_wp_get_loading_optimization_attributes', 'Leitvia\author_photo_loading', 10, 4 );
		add_filter( 'render_block_core/avatar', 'Leitvia\author_photo', 10, 3 );
		add_filter( 'render_block_core/query-title', 'Leitvia\author_page_photo', 10, 2 );
		add_filter( 'render_block_core/post-excerpt', 'Leitvia\own_excerpt_only', 10, 3 );
		add_filter( 'pre_render_block', 'Leitvia\hidden_post_tags', 10, 3 );
		add_filter( 'render_block_data', 'Leitvia\post_template_enter' );
		add_filter( 'render_block_core/post-template', 'Leitvia\post_template_leave' );
		add_filter( 'block_core_breadcrumbs_items', 'Leitvia\distinct_breadcrumbs', 20 );
		add_filter( 'block_core_breadcrumbs_items', 'Leitvia\breadcrumbs_without_title', 30 );
		$this->author = self::factory()->user->create(
			array(
				'role'          => 'author',
				'user_login'    => 'k7-mara',
				'user_nicename' => 'mara-lindqvist',
				'display_name'  => 'Mara Lindqvist',
				'description'   => 'Mara writes about accessible publishing.',
			)
		);
		$this->post   = self::factory()->post->create( array( 'post_author' => $this->author ) );
	}

	/**
	 * Removes the uploaded pictures.
	 */
	public function tear_down(): void {
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * Sets choices of post_details() for the rest of the test.
	 *
	 * @param array<string, string> $details Values by key.
	 */
	private static function details( array $details ): void {
		add_filter( 'leitvia_post_details', static fn( array $defaults ): array => $details + $defaults );
	}

	/**
	 * Markup of a theme pattern as a new request reads it; the registry keeps the content once read.
	 *
	 * @param string $name File name without extension.
	 */
	private static function pattern( string $name ): string {
		ob_start();
		include get_theme_file_path( 'patterns/' . $name . '.php' );
		return (string) ob_get_clean();
	}

	/**
	 * Renders blocks on the page of the post.
	 *
	 * @param string $markup Block markup.
	 */
	private function render( string $markup ): string {
		$this->go_to( get_permalink( $this->post ) );
		return do_blocks( $markup );
	}

	/**
	 * Name in the head of the author page, as the template author has it.
	 */
	private function author_title(): string {
		$this->go_to( add_query_arg( 'author', $this->author, home_url( '/' ) ) );
		return do_blocks( '<!-- wp:query-title {"type":"archive","showPrefix":false} /-->' );
	}

	/**
	 * Gives the author a profile picture from the media library.
	 */
	private function upload_photo(): void {
		update_user_option( $this->author, 'leitvia_avatar', self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 ) );
	}

	/**
	 * With the default of every choice the four patterns print byte for byte the markup from before the choices. A
	 * deliberate change of a pattern gets its new checksum here.
	 */
	public function test_defaults_leave_the_markup_as_it_was(): void {
		foreach ( array( 'leitvia_post_aside', 'leitvia_post_aside_end', 'leitvia_editorial_url' ) as $filter ) {
			remove_all_filters( $filter );
		}
		foreach ( array(
			'byline'     => '87961a783e511f0e8cb02fa894318ebc',
			'aside'      => '822ed4bf356783c0b5e37346fba444d7',
			'author'     => 'ec3cf78dcf7c2a145701ba609901707a',
			'navigation' => '429c1f011fd2776a610b99822ca6dc51',
		) as $name => $checksum ) {
			$this->assertSame( $checksum, md5( self::pattern( 'hidden-page-post-' . $name ) ), $name );
		}
		// The new part is empty and stands right before the next block, so it leaves no space either.
		$this->assertSame( '', do_blocks( '<!-- wp:template-part {"slug":"post-before-content"} /-->' ) );
		$single = (string) file_get_contents( get_theme_file_path( 'templates/single.html' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.
		$this->assertStringContainsString( "/-->\n\n\t\t" . '<!-- wp:template-part {"slug":"post-before-content"} /--><!-- wp:group {"metadata":{"name":"Text and sidebar"}', $single );

		$this->upload_photo();
		$this->assertSame( '<h1 class="wp-block-query-title">Mara Lindqvist</h1>', $this->author_title() );
	}

	/**
	 * The date of the last update leaves byline and sidebar, the publish date stays.
	 */
	public function test_updated_hidden(): void {
		self::details( array( 'updated' => 'hidden' ) );
		foreach ( array( 'byline', 'aside' ) as $name ) {
			$markup = self::pattern( 'hidden-page-post-' . $name );
			$this->assertStringContainsString( '"field":"date"', $markup, $name );
			$this->assertStringNotContainsString( '"field":"modified"', $markup, $name );
		}
	}

	/**
	 * The byline under the title shows at every width in both templates that have it and the sidebar has no details; a
	 * sidebar with nothing else in it is left out. Other blocks for small screens keep their class.
	 */
	public function test_byline_under_the_title(): void {
		remove_all_filters( 'leitvia_post_aside' );
		$groups = array();
		foreach ( array( 'single', 'page-article' ) as $template ) {
			$source = (string) file_get_contents( get_theme_file_path( 'templates/' . $template . '.html' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.
			$this->assertSame( 1, preg_match( '#<!-- wp:group \{"metadata":\{"name":"Byline on small screens"\}.*?<!-- /wp:group -->#s', $source, $match ), $template );
			$groups[] = $match[0];
		}
		$card = '<!-- wp:group {"className":"leitvia-narrow-only"} --><div class="wp-block-group leitvia-narrow-only"><!-- wp:paragraph --><p>Card</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		foreach ( $groups as $group ) {
			$this->assertStringContainsString( 'leitvia-narrow-only', $this->render( $group ), 'sidebar is the default' );
		}
		$this->assertStringContainsString( 'About this post', $this->render( self::pattern( 'hidden-page-post-aside' ) ) );

		self::details( array( 'byline' => 'title' ) );
		foreach ( $groups as $group ) {
			$html = $this->render( $group );
			$this->assertStringContainsString( 'leitvia-byline', $html );
			$this->assertStringNotContainsString( 'leitvia-narrow-only', $html );
		}
		$this->assertStringContainsString( 'leitvia-narrow-only', $this->render( $card ) );
		$aside = self::pattern( 'hidden-page-post-aside' );
		$this->assertStringNotContainsString( 'Post details', $aside );
		$this->assertSame( '', trim( $this->render( $aside ) ), 'no empty landmark' );
		add_filter( 'leitvia_post_aside', static fn(): string => '<!-- wp:paragraph --><p>Contents</p><!-- /wp:paragraph -->' );
		$this->assertStringContainsString( '<p class="wp-block-paragraph">Contents</p>', $this->render( self::pattern( 'hidden-page-post-aside' ) ) );
	}

	/**
	 * Byline, sidebar, author box and the author card of Studio show the round picture from the media library before the
	 * name. It is decorative: empty alt, a link to the page of the name outside tab order and accessibility tree. The
	 * author page shows it without a link.
	 */
	public function test_author_photo(): void {
		$this->upload_photo();
		self::details( array( 'author_photo' => 'shown' ) );
		$page = get_author_posts_url( $this->author );
		$card = (string) WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia-studio/author-card' )['content'];
		foreach ( array(
			'byline' => array( self::pattern( 'hidden-page-post-byline' ), 24 ),
			'aside'  => array( self::pattern( 'hidden-page-post-aside' ), 24 ),
			'author' => array( self::pattern( 'hidden-page-post-author' ), 64 ),
			'card'   => array( $card, 64 ),
		) as $name => list( $markup, $size ) ) {
			$html = $this->render( $markup );
			$this->assertSame( 1, substr_count( $html, '<img' ), $name );
			$tags = new WP_HTML_Tag_Processor( $html );
			$tags->next_tag( 'img' );
			$this->assertSame( array( '', (string) $size, (string) $size ), array( $tags->get_attribute( 'alt' ), $tags->get_attribute( 'width' ), $tags->get_attribute( 'height' ) ), $name );
			$this->assertStringStartsWith( wp_get_upload_dir()['baseurl'], $tags->get_attribute( 'src' ), $name );
			$this->assertStringContainsString( 'border-radius:var(--wp--preset--border-radius--pill)', $tags->get_attribute( 'style' ), $name );
			$tags = new WP_HTML_Tag_Processor( $html );
			$tags->next_tag( array( 'class_name' => 'wp-block-avatar__link' ) );
			$this->assertSame( array( $page, 'true', '-1' ), array( $tags->get_attribute( 'href' ), $tags->get_attribute( 'aria-hidden' ), $tags->get_attribute( 'tabindex' ) ), $name );
			$tags->next_tag( array( 'class_name' => 'wp-block-post-author-name__link' ) );
			$this->assertSame( array( $page, null ), array( $tags->get_attribute( 'href' ), $tags->get_attribute( 'tabindex' ) ), $name );
		}
		$this->assertStringContainsString( '"flexWrap":"wrap"}} -->' . "\n\t" . '<div class="wp-block-group">' . "\n\t\t" . '<!-- wp:avatar', self::pattern( 'hidden-page-post-byline' ), 'a long name goes to the next line' );
		$box = $this->render( self::pattern( 'hidden-page-post-author' ) );
		$this->assertMatchesRegularExpression( '#About the author</h2>.*<img.*Mara Lindqvist.*Mara writes about#s', $box, 'the order of the box stays' );

		$this->assertMatchesRegularExpression( '#^<div class="[^"]*leitvia-author-photo[^"]*"><img [^>]*alt=(["\'])\1[^>]*></div><h1#', $this->author_title() );
	}

	/**
	 * No picture of this site, no photo: without one, with Gravatar allowed, without Leitvia Studio and for a post with
	 * the name of an author without an account. The name stays.
	 */
	public function test_no_photo_without_a_local_picture(): void {
		self::details( array( 'author_photo' => 'shown' ) );
		$byline = self::pattern( 'hidden-page-post-byline' );
		$box    = self::pattern( 'hidden-page-post-author' );
		$none   = function ( string $message ) use ( $byline, $box ): void {
			foreach ( array( $byline, $box ) as $markup ) {
				$html = $this->render( $markup );
				$this->assertStringContainsString( 'wp-block-post-author-name', $html, $message );
				$this->assertStringNotContainsString( 'avatar', $html, $message );
			}
			$html = $this->author_title();
			$this->assertStringContainsString( 'Mara Lindqvist</h1>', $html, $message );
			$this->assertStringNotContainsString( 'avatar', $html, $message );
		};
		$none( 'no placeholder' );
		update_option( 'leitvia_studio_settings', array( 'allow_gravatar' => true ) );
		$none( 'no Gravatar' );
		remove_all_filters( 'pre_get_avatar_data' );
		$none( 'no Studio' );

		add_filter( 'pre_get_avatar_data', array( LeitviaStudio\Avatars\Avatars::class, 'filter_data' ), 10, 2 );
		$this->upload_photo();
		$this->assertStringContainsString( '<img', $this->render( $byline ) );
		update_post_meta( $this->post, '_leitvia_author_name', 'Ada Example' );
		$html = $this->render( $byline );
		$this->assertStringContainsString( 'Ada Example', $html );
		$this->assertStringNotContainsString( '<img', $html, 'not the face of the account' );
		// The page of the account itself is not about the author of its latest post.
		$this->assertStringContainsString( '<img', $this->author_title() );
	}

	/**
	 * The featured image below the byline keeps its high priority with the photo of the author, for an author without a
	 * picture, for a post that names an author without an account and without Leitvia Studio. The photo loads lazily.
	 */
	public function test_photo_leaves_the_priority_to_the_featured_image(): void {
		$image = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		wp_update_attachment_metadata(
			$image,
			array(
				'width'  => 1600,
				'height' => 900,
				'file'   => (string) get_post_meta( $image, '_wp_attached_file', true ),
			)
		);
		set_post_thumbnail( $this->post, $image );
		self::details( array( 'author_photo' => 'shown' ) );
		// Core keeps the threshold, the flag and the count for the page load; an earlier test may have set them.
		$threshold = wp_omit_loading_attr_threshold();
		$one       = static fn(): int => 1;
		add_filter( 'wp_omit_loading_attr_threshold', $one, 98 );
		wp_omit_loading_attr_threshold( true );
		$images = function (): array {
			wp_high_priority_element_flag( true );
			wp_increase_content_media_count( -wp_increase_content_media_count( 0 ) );
			$this->go_to( get_permalink( $this->post ) );
			// A block template of a single post renders inside the loop.
			the_post();
			preg_match_all( '#<img\b[^>]*>#', do_blocks( self::pattern( 'hidden-page-post-byline' ) . '<!-- wp:post-featured-image /-->' ), $found );
			return $found[0];
		};
		$html   = array( 'without a picture' => $images() );
		$this->upload_photo();
		$html['with a picture'] = $images();
		update_post_meta( $this->post, '_leitvia_author_name', 'Ada Example' );
		$html['without an account'] = $images();
		remove_all_filters( 'pre_get_avatar_data' );
		$html['without Studio'] = $images();
		remove_filter( 'wp_omit_loading_attr_threshold', $one, 98 );
		add_filter( 'wp_omit_loading_attr_threshold', static fn(): int => $threshold, 99 );
		wp_omit_loading_attr_threshold( true );

		$this->assertSame( array( 1, 2, 1, 1 ), array_values( array_map( 'count', $html ) ) );
		foreach ( $html as $case => $found ) {
			$this->assertStringContainsString( 'wp-post-image', end( $found ), $case );
			$this->assertStringContainsString( 'fetchpriority="high"', end( $found ), $case );
			$this->assertStringNotContainsString( 'loading=', end( $found ), $case );
		}
		$this->assertStringContainsString( "loading='lazy'", $html['with a picture'][0] );
	}

	/**
	 * With avatars switched off for the site the photo still shows, pictures beside comments and other avatar blocks do
	 * not. An author without a page has a photo without a link.
	 */
	public function test_photo_with_avatars_off_and_without_author_page(): void {
		$this->upload_photo();
		self::details( array( 'author_photo' => 'shown' ) );
		update_option( 'show_avatars', 0 );
		$comment = self::factory()->comment->create(
			array(
				'comment_post_ID' => $this->post,
				'user_id'         => $this->author,
			)
		);
		$html    = $this->render( self::pattern( 'hidden-page-post-byline' ) . '<!-- wp:avatar {"size":24} /-->' );
		$this->assertSame( 1, substr_count( $html, '<img' ) );
		$this->assertFalse( get_avatar( get_comment( $comment ) ) );
		$this->assertSame( 0, (int) get_option( 'show_avatars' ) );

		wp_update_user(
			array(
				'ID'            => $this->author,
				'user_nicename' => 'k7-mara',
			)
		);
		$html = $this->render( self::pattern( 'hidden-page-post-byline' ) );
		$this->assertStringContainsString( '<img', $html );
		$this->assertStringNotContainsString( '<a', $html );
	}

	/**
	 * The number of comments ends the byline with a link to them; a post closed for comments has none.
	 */
	public function test_comments_count(): void {
		self::details( array( 'comments_count' => 'shown' ) );
		self::factory()->comment->create_many( 2, array( 'comment_post_ID' => $this->post ) );
		wp_update_comment_count_now( $this->post );
		$byline = self::pattern( 'hidden-page-post-byline' );
		$html   = $this->render( $byline );
		$this->assertMatchesRegularExpression( '#wp-block-post-comments-link"><a href=[^>]*\#comments>2 comments<span class="screen-reader-text"> on [^<]*</span></a></div>\s*</div>\s*$#', $html );
		wp_update_post(
			array(
				'ID'             => $this->post,
				'comment_status' => 'closed',
			)
		);
		$this->assertStringNotContainsString( 'comments', $this->render( $byline ) );
	}

	/**
	 * The own excerpt leaves the place under the title and stays on cards; the post navigation goes.
	 */
	public function test_excerpt_and_post_navigation(): void {
		wp_update_post(
			array(
				'ID'           => $this->post,
				'post_excerpt' => 'Written by hand.',
			)
		);
		$lead = '<!-- wp:post-excerpt {"className":"leitvia-own-excerpt"} /-->';
		$this->assertStringContainsString( 'Written by hand.', $this->render( $lead ) );
		self::details(
			array(
				'excerpt'         => 'hidden',
				'post_navigation' => 'hidden',
			)
		);
		$this->assertSame( '', $this->render( $lead ) );
		$this->assertStringContainsString( 'Written by hand.', $this->render( '<!-- wp:post-excerpt /-->' ) );
		$this->assertSame( '', self::pattern( 'hidden-page-post-navigation' ) );
	}

	/**
	 * The trail of a post ends with the link to its category, also on a later page of the post; pages keep their title.
	 */
	public function test_breadcrumbs_without_the_title(): void {
		$news = self::factory()->category->create( array( 'name' => 'News' ) );
		wp_update_post(
			array(
				'ID'            => $this->post,
				'post_title'    => 'Grids in print',
				'post_content'  => 'One<!--nextpage-->Two',
				'post_category' => array( $news ),
			)
		);
		$page   = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Contact',
			)
		);
		$crumbs = function ( string $url ): string {
			$this->go_to( $url );
			return do_blocks( '<!-- wp:breadcrumbs /-->' );
		};
		$post   = get_permalink( $this->post );
		$this->assertStringContainsString( '<span aria-current="page">Grids in print</span>', $crumbs( $post ) );

		self::details( array( 'breadcrumb_title' => 'hidden' ) );
		foreach ( array( $post, add_query_arg( 'page', 2, $post ) ) as $url ) {
			$html = $crumbs( $url );
			$this->assertStringEndsWith( '<li><a href="' . esc_url( get_category_link( $news ) ) . '">News</a></li></ol></nav>', $html, $url );
			$this->assertStringNotContainsString( 'aria-current', $html, $url );
		}
		$this->assertStringContainsString( '<span aria-current="page">Contact</span>', $crumbs( get_permalink( $page ) ) );
	}

	/**
	 * The tag list in the article of the template goes; one in a card, in a template part and in the content stays.
	 */
	public function test_tags_hidden(): void {
		wp_set_post_tags( $this->post, array( 'Paper' ) );
		$tags    = '<!-- wp:post-terms {"term":"post_tag"} /-->';
		$article = static fn( string $inner ): string => '<!-- wp:group {"tagName":"article"} --><article class="wp-block-group">' . $inner . '</article><!-- /wp:group -->';
		$card    = '<!-- wp:query {"query":{"perPage":1}} --><div class="wp-block-query"><!-- wp:post-template -->' . $article( $tags ) . '<!-- /wp:post-template --></div><!-- /wp:query -->';
		$single  = (string) file_get_contents( get_theme_file_path( 'templates/single.html' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.
		$this->assertStringContainsString( "\t\t" . $tags . "\n\t</article>", $single, 'the list stands right in the article' );
		$this->assertStringContainsString( 'Paper', $this->render( $article( $tags ) ) );

		self::details( array( 'tags' => 'hidden' ) );
		$this->assertStringNotContainsString( 'Paper', $this->render( $article( $tags ) ) );
		$this->assertStringContainsString( 'Paper', $this->render( $card ), 'card' );
		$this->assertStringContainsString( 'Paper', $this->render( $tags ), 'template part' );
		the_post();
		$this->assertStringContainsString( 'Paper', apply_filters( 'the_content', $article( $tags ) ), 'content' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter of core.
	}
}
