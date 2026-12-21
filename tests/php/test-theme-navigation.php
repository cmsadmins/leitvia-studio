<?php
/**
 * Navigation of the theme: the page of a submenu parent stays reachable where submenus open on click, and soft hyphens
 * stay out of document titles, feeds and breadcrumbs.
 *
 * @package LeitviaStudio
 */

/**
 * Filters submenu_parent_link, page_list_parent_links, navigation_fallback, without_soft_hyphens and plain_breadcrumbs of
 * functions.php.
 */
class Test_Theme_Navigation extends WP_UnitTestCase {

	/**
	 * Activates the Leitvia theme and makes sure its filters are attached.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		if ( ! function_exists( 'Leitvia\submenu_parent_link' ) ) {
			require_once get_theme_file_path( 'functions.php' );
		}
		// functions.php may have been loaded by an earlier test class, whose hooks the test case has reset since.
		if ( ! has_filter( 'render_block_core/navigation-submenu', 'Leitvia\submenu_parent_link' ) ) {
			add_filter( 'render_block_core/navigation-submenu', 'Leitvia\submenu_parent_link', 10, 2 );
			add_filter( 'render_block_core/page-list', 'Leitvia\page_list_items_in_navigation', 10, 3 );
			add_filter( 'render_block_core/page-list', 'Leitvia\page_list_parent_links' );
			add_filter( 'document_title', 'Leitvia\without_soft_hyphens' );
			add_filter( 'the_title_rss', 'Leitvia\without_soft_hyphens' );
			add_filter( 'block_core_breadcrumbs_items', 'Leitvia\plain_breadcrumbs' );
		}
	}

	/**
	 * A submenu that opens on click lists the page of its parent first, once, inside the submenu; a parent without an
	 * address and a submenu that opens on hover (where the parent is a link already) gain nothing.
	 */
	public function test_submenu_on_click_links_its_parent(): void {
		$submenu = static fn( string $url ): string => '<!-- wp:navigation-submenu {"label":"Services","url":"' . $url . '","kind":"custom"} --><!-- wp:navigation-link {"label":"Repairs","url":"/services/repairs/","kind":"custom"} /--><!-- /wp:navigation-submenu -->';
		$click   = do_blocks( '<!-- wp:navigation {"submenuVisibility":"click","overlayMenu":"never"} -->' . $submenu( '/services/' ) . '<!-- /wp:navigation -->' );
		$this->assertSame( 1, substr_count( $click, 'href="/services/"' ) );
		$this->assertMatchesRegularExpression( '#<ul[^>]*wp-block-navigation__submenu-container[^>]*><li class="wp-block-navigation-item wp-block-navigation-link"><a class="wp-block-navigation-item__content" href="/services/"><span class="wp-block-navigation-item__label">Services</span></a></li>#', $click );
		$this->assertLessThan( strpos( $click, 'href="/services/"' ), strpos( $click, 'wp-block-navigation-submenu__toggle' ), 'the button comes first' );

		$this->assertStringNotContainsString( 'wp-block-navigation-link"><a class="wp-block-navigation-item__content" href="#', do_blocks( '<!-- wp:navigation {"submenuVisibility":"click","overlayMenu":"never"} -->' . $submenu( '#' ) . '<!-- /wp:navigation -->' ) );
		$hover = do_blocks( '<!-- wp:navigation {"submenuVisibility":"hover","overlayMenu":"never"} -->' . $submenu( '/services/' ) . '<!-- /wp:navigation -->' );
		$this->assertSame( 1, substr_count( $hover, 'href="/services/"' ) );
	}

	/**
	 * The same for the page list a navigation without a menu falls back to: a page with child pages is the first entry
	 * of its own submenu.
	 */
	public function test_page_list_on_click_links_its_parent(): void {
		$parent = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Services',
			)
		);
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Repairs',
				'post_parent' => $parent,
			)
		);
		$navigation = do_blocks( '<!-- wp:navigation {"submenuVisibility":"click","overlayMenu":"never"} --><!-- wp:page-list /--><!-- /wp:navigation -->' );
		$this->assertMatchesRegularExpression( '#<ul[^>]*wp-block-navigation__submenu-container[^>]*><li class="wp-block-navigation-item wp-block-navigation-link"><a class="wp-block-navigation-item__content" href="' . preg_quote( esc_url( get_permalink( $parent ) ), '#' ) . '">#', $navigation );
		$this->assertSame( 1, substr_count( $navigation, 'href="' . esc_url( get_permalink( $parent ) ) . '"' ) );
	}

	/**
	 * The fallback of a navigation without a menu, the page list of every page, becomes links to the first top-level
	 * pages in menu order; a menu a person built stays as it is.
	 */
	public function test_fallback_shows_few_top_level_pages(): void {
		$first = 0;
		foreach ( range( 1, Leitvia\FALLBACK_PAGES + 2 ) as $i ) {
			$id    = self::factory()->post->create(
				array(
					'post_type'  => 'page',
					'post_title' => 'Page ' . $i,
					'menu_order' => $i - 20,
				)
			);
			$first = $first ? $first : $id;
		}
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Child',
				'post_parent' => $first,
				'menu_order'  => -30,
			)
		);
		$blocks = Leitvia\navigation_fallback( array( array( 'blockName' => 'core/page-list' ) ) );
		$this->assertSame( array( 'Page 1', 'Page 2', 'Page 3', 'Page 4', 'Page 5' ), array_column( array_column( $blocks, 'attrs' ), 'label' ) );
		$this->assertSame( get_permalink( $first ), $blocks[0]['attrs']['url'] );

		$own = array(
			array(
				'blockName' => 'core/navigation-link',
				'attrs'     => array( 'label' => 'Shop' ),
			),
		);
		$this->assertSame( $own, Leitvia\navigation_fallback( $own ) );
	}

	/**
	 * Soft hyphens of a title stay out of the document title, the feed and the breadcrumbs.
	 */
	public function test_soft_hyphens_stay_on_the_page(): void {
		$page = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Bar&shy;riere' . "\u{AD}" . 'frei&#173;heit',
			)
		);
		$this->go_to( get_permalink( $page ) );
		$this->assertStringStartsWith( 'Barrierefreiheit', wp_get_document_title() );
		$this->assertSame( 'Barrierefreiheit', get_the_title_rss( $page ) );
		$this->assertSame( array( array( 'label' => 'Barrierefreiheit' ) ), apply_filters( 'block_core_breadcrumbs_items', array( array( 'label' => get_the_title( $page ) ) ) ) );
	}

	/**
	 * A step without a link between the crumbs is plain text: only the last crumb keeps aria-current. A page with a
	 * Breadcrumbs block in its content (in its hero) shows that one; the block of the template outside the content
	 * renders nothing there, and on every other page it stays.
	 */
	public function test_breadcrumbs_in_the_content_and_one_current_crumb(): void {
		$html = '<nav class="wp-block-breadcrumbs"><ol><li><a href="/">Home</a></li><li><span aria-current="page">Group</span></li><li><span aria-current="page">Page</span></li></ol></nav>';
		$this->assertSame( 1, substr_count( Leitvia\one_current_crumb( $html ), 'aria-current' ) );
		$this->assertStringContainsString( '<span aria-current="page">Page</span>', Leitvia\one_current_crumb( $html ) );

		$own   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:breadcrumbs /--></div><!-- /wp:group -->',
			)
		);
		$plain = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$block = array( 'blockName' => 'core/breadcrumbs' );
		$this->go_to( get_permalink( $own ) );
		$this->assertSame( '', Leitvia\content_breadcrumbs_first( null, $block ) );
		// The block in the content renders while the content does.
		$inside = static fn(): string => null === Leitvia\content_breadcrumbs_first( null, $block ) ? 'rendered' : 'hidden';
		add_filter( 'the_content', $inside );
		$this->assertSame( 'rendered', apply_filters( 'the_content', '' ) );
		remove_filter( 'the_content', $inside );
		$this->go_to( get_permalink( $plain ) );
		$this->assertNull( Leitvia\content_breadcrumbs_first( null, $block ) );
	}

	/**
	 * The header button follows the menu items into the open menu, also in an overlay part with more below its menu
	 * (pattern navigation-overlay-dark): right after the list of the part, not lost.
	 */
	public function test_header_action_follows_the_menu_of_an_overlay_part(): void {
		$button = '<div class="wp-block-buttons is-style-header-action"><div class="wp-block-button"><a class="wp-block-button__link" href="/book/">Book</a></div></div>';
		$list   = '<ul class="wp-block-navigation__container"><li><a href="/a/">A</a></li></ul>';
		$part   = '<header><nav class="wp-block-navigation"><div class="wp-block-navigation__responsive-container"><div class="wp-block-navigation__responsive-close"><div class="wp-block-navigation__responsive-dialog"><div class="wp-block-navigation__responsive-container-content">' . $list . '<div class="wp-block-navigation__overlay-container"><div class="leitvia-overlay"><div class="wp-block-navigation">' . $list . '</div><div class="wp-block-group"><p><a href="/contact/">Write to us</a></p></div></div></div></div></div></div></div></nav>' . $button . '</header>';
		$html   = Leitvia\header_action_in_overlay( $part );
		$this->assertSame( 1, substr_count( $html, 'leitvia-overlay-action' ) );
		$this->assertStringContainsString( '</ul><div class="leitvia-overlay-end"><div class="wp-block-buttons leitvia-overlay-action">', $html );
		$this->assertGreaterThan( strpos( $html, 'wp-block-navigation__overlay-container' ), strpos( $html, 'leitvia-overlay-end' ) );

		$plain = '<header><nav class="wp-block-navigation"><div class="wp-block-navigation__responsive-container"><div class="wp-block-navigation__responsive-close"><div class="wp-block-navigation__responsive-dialog"><div class="wp-block-navigation__responsive-container-content">' . $list . '</div></div></div></div></nav>' . $button . '</header>';
		$this->assertStringContainsString( '</ul><div class="leitvia-overlay-end">', Leitvia\header_action_in_overlay( $plain ) );
	}

	/**
	 * The foot with the header copies takes the ground of the open menu: the ink of an overlay part
	 * (navigation-overlay-dark), so its buttons do not stand on a light band. Without a color it stays as it was.
	 */
	public function test_overlay_foot_takes_the_ground_of_the_menu(): void {
		$button = '<div class="wp-block-buttons is-style-header-action"><div class="wp-block-button"><a class="wp-block-button__link" href="/book/">Book</a></div></div>';
		$list   = '<ul class="wp-block-navigation__container"><li><a href="/a/">A</a></li></ul>';
		$part   = '<header><nav class="wp-block-navigation"><div class="wp-block-navigation__responsive-container"><div class="wp-block-navigation__responsive-close"><div class="wp-block-navigation__responsive-dialog"><div class="wp-block-navigation__responsive-container-content"><div class="wp-block-navigation__overlay-container"><div class="wp-block-group leitvia-overlay has-surface-color has-ink-background-color has-text-color has-background"><div class="wp-block-navigation">' . $list . '</div><div class="wp-block-group"><p><a href="/contact/">Write to us</a></p></div></div></div></div></div></div></div></nav>' . $button . '</header>';
		$this->assertStringContainsString( '<div class="leitvia-overlay-end" style="--leitvia-overlay-ground:var(--wp--preset--color--ink)">', Leitvia\header_action_in_overlay( $part ) );

		// A background of the header before the menu does not count, only one from the responsive container on.
		$plain = '<header class="has-accent-background-color"><nav class="wp-block-navigation"><div class="wp-block-navigation__responsive-container"><div class="wp-block-navigation__responsive-close"><div class="wp-block-navigation__responsive-dialog"><div class="wp-block-navigation__responsive-container-content">' . $list . '</div></div></div></div></nav>' . $button . '</header>';
		$this->assertStringContainsString( '</ul><div class="leitvia-overlay-end">', Leitvia\header_action_in_overlay( $plain ) );
	}
}
