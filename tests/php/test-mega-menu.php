<?php
/**
 * Mega menu block: template part area and server markup.
 *
 * @package LeitviaStudio
 */

/**
 * The item is a link; with its template part it gets a hidden disclosure button and a hidden panel.
 */
class Test_Mega_Menu extends WP_UnitTestCase {

	/**
	 * Block markup with the given attributes.
	 *
	 * @param array<string, string> $attrs Block attributes.
	 */
	private static function block( array $attrs ): string {
		return get_comment_delimited_block_content( 'leitvia/mega-menu', $attrs, '' );
	}

	/**
	 * Creates the template part mega-test of the active theme in the area mega-menu.
	 */
	private function part(): void {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_name'    => 'mega-test',
				'post_title'   => 'Mega test',
				'post_content' => '<!-- wp:paragraph --><p>Panel content</p><!-- /wp:paragraph -->',
			)
		);
		wp_set_post_terms( $id, get_stylesheet(), 'wp_theme' );
		wp_set_post_terms( $id, 'mega-menu', 'wp_template_part_area' );
	}

	/**
	 * The area mega-menu is available for template parts.
	 */
	public function test_area_is_registered(): void {
		$this->assertContains( 'mega-menu', array_column( get_allowed_block_template_part_areas(), 'area' ) );
		$this->assertSame( 'mega-menu', _filter_block_template_part_area( 'mega-menu' ) );
	}

	/**
	 * Link, button with aria-expanded and aria-controls, panel with the template part; button and panel hidden.
	 */
	public function test_renders_link_button_and_panel(): void {
		$this->part();
		$html = do_blocks(
			self::block(
				array(
					'label' => 'Products',
					'url'   => '/products/',
					'slug'  => 'mega-test',
				)
			)
		);
		$this->assertMatchesRegularExpression( '#^<li class="wp-block-navigation-item wp-block-leitvia-mega-menu"><a class="wp-block-navigation-item__content" href="/products/"><span class="wp-block-navigation-item__label">Products</span></a>#', $html );
		$this->assertMatchesRegularExpression( '#<button type="button" class="wp-block-leitvia-mega-menu__toggle" aria-expanded="false" aria-controls="(leitvia-mega-menu-\d+)" aria-label="Products submenu" hidden>.*</button><div id="\1" class="wp-block-leitvia-mega-menu__panel" data-column-label="%s column">#s', $html );
		$this->assertStringContainsString( 'Panel content</p>', $html );
		$this->assertStringEndsWith( '</div></li>', $html );
	}

	/**
	 * An icon of the set stands before the text, decorative; an unknown name draws nothing. Navigation links and
	 * submenus get it through leitviaIcon, before their own text only.
	 */
	public function test_icons_before_the_text(): void {
		$html = do_blocks(
			self::block(
				array(
					'label' => 'Products',
					'url'   => '/products/',
					'icon'  => 'layers',
				)
			)
		);
		$this->assertMatchesRegularExpression( '#<a class="wp-block-navigation-item__content" href="/products/"><svg class="leitvia-icon leitvia-icon--layers"[^>]*aria-hidden="true"[^>]*>.*</svg><span class="wp-block-navigation-item__label">Products</span></a>#s', $html );
		$this->assertStringNotContainsString( '<svg', do_blocks( self::block( array( 'label' => 'Products', 'url' => '/products/', 'icon' => 'no-such-icon' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One block.

		$menu = do_blocks( '<!-- wp:navigation --><!-- wp:navigation-submenu {"label":"About","url":"/about/","leitviaIcon":"users"} --><!-- wp:navigation-link {"label":"Team","url":"/team/"} /--><!-- /wp:navigation-submenu --><!-- wp:navigation-link {"label":"Contact","url":"/contact/","leitviaIcon":"mail"} /--><!-- /wp:navigation -->' );
		$this->assertSame( 1, substr_count( $menu, 'leitvia-icon--users' ) );
		$this->assertSame( 1, substr_count( $menu, 'leitvia-icon--mail' ) );
		$this->assertSame( 2, substr_count( $menu, '<svg class="leitvia-icon ' ) );
		$this->assertMatchesRegularExpression( '#leitvia-icon--mail"[^>]*>.*?</svg><span class="wp-block-navigation-item__label">Contact#s', $menu );
		$this->assertArrayHasKey( 'leitviaIcon', WP_Block_Type_Registry::get_instance()->get_registered( 'core/navigation-link' )->attributes );
	}

	/**
	 * The attribute leitviaMenuIcon with menu-search puts lines and a magnifier on the menu button and says so in its
	 * name; the rest of the navigation stays. Without it, with another value or with a word on the button nothing changes.
	 */
	public function test_menu_button_with_lines_and_magnifier(): void {
		$menu    = static fn( string $attrs ): string => (string) preg_replace( '/modal-\d+|aria-label="[^"]* \d+"/', '', do_blocks( '<!-- wp:navigation {"overlayMenu":"always"' . $attrs . '} --><!-- wp:navigation-link {"label":"Contact","url":"/contact/"} /--><!-- /wp:navigation -->' ) );
		$button  = '#<button [^>]*wp-block-navigation__responsive-container-open[^>]*>.*?</button>#s';
		$default = $menu( '' );
		$this->assertStringContainsString( 'aria-label="Open menu"', $default );
		$this->assertSame( $default, $menu( ',"leitviaMenuIcon":"lines"' ) );

		$search = $menu( ',"leitviaMenuIcon":"menu-search"' );
		$this->assertSame( 1, preg_match( $button, $search, $found ) );
		$this->assertStringContainsString( 'aria-label="Open menu and search"', $found[0] );
		$this->assertStringNotContainsString( 'aria-label="Open menu"', $found[0] );
		$this->assertStringContainsString( 'data-wp-on--click="actions.openMenuOnClick"', $found[0] );
		$this->assertSame( 1, substr_count( $found[0], '<svg' ) );
		$this->assertMatchesRegularExpression( '#<svg width="24" height="24"[^>]*viewBox="0 0 24 24" aria-hidden="true" focusable="false">.*stroke="currentColor".*<circle#', $found[0] );
		$this->assertSame( preg_replace( $button, '', $default, 1 ), preg_replace( $button, '', $search, 1 ), 'only the button changes' );

		$word = $menu( ',"hasIcon":false,"leitviaMenuText":"MENU","leitviaMenuIcon":"menu-search"' );
		$this->assertMatchesRegularExpression( '#responsive-container-open[^>]*>MENU</button>#', $word );
		$this->assertStringNotContainsString( 'Open menu and search', $word );
		$this->assertArrayHasKey( 'leitviaMenuIcon', WP_Block_Type_Registry::get_instance()->get_registered( 'core/navigation' )->attributes );
	}

	/**
	 * An edit sets the icon of a link of a menu that holds its links itself, such as the app header (update-template-part
	 * with edits): a name of the set is taken and drawn, an unknown one refused, null takes it away. The menu takes the
	 * overlay part as its open menu.
	 */
	public function test_icon_edit_of_a_menu_link(): void {
		$menu = '<!-- wp:navigation {"overlayMenu":"never"} --><!-- wp:navigation-link {"label":"Docs","url":"/docs/","kind":"custom"} /--><!-- /wp:navigation -->';
		$edit = static fn( string $content, $icon ) => \LeitviaStudio\Gateway\Abilities\Build::edit(
			$content,
			array(
				array(
					'block'      => 'p:0.0',
					'attributes' => array( 'leitviaIcon' => $icon ),
				),
			),
			array( 'part' => 'header-app' )
		);
		$set  = $edit( $menu, 'book-open' );
		$this->assertIsString( $set, is_wp_error( $set ) ? $set->get_error_message() : '' );
		$this->assertStringContainsString( '"leitviaIcon":"book-open"', $set );
		$this->assertStringContainsString( 'leitvia-icon--book-open', do_blocks( $set ) );
		$this->assertInstanceOf( WP_Error::class, $edit( $menu, 'no-such-icon' ) );
		$this->assertStringNotContainsString( 'leitviaIcon', (string) $edit( $set, null ) );

		// The same menu opens the overlay part of the theme on phones, as the header does.
		$part = \LeitviaStudio\Gateway\Abilities\Build::edit(
			$menu,
			array(
				array(
					'block'      => 'p:0',
					'attributes' => array(
						'overlayMenu' => 'mobile',
						'overlay'     => 'navigation-overlay',
					),
				),
			),
			array( 'part' => 'header-app' )
		);
		$this->assertIsString( $part, is_wp_error( $part ) ? $part->get_error_message() : '' );
		$this->assertStringContainsString( '"overlay":"navigation-overlay"', $part );
	}

	/**
	 * Without JavaScript every link of the panel is in the HTML: the panel carries no hidden attribute, the stylesheet
	 * shows it while the focus is in the item.
	 */
	public function test_panel_links_without_javascript(): void {
		$this->part();
		$html = do_blocks( self::block( array( 'label' => 'Products', 'url' => '/products/', 'slug' => 'mega-test' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One block.
		$this->assertDoesNotMatchRegularExpression( '#class="wp-block-leitvia-mega-menu__panel"[^>]*hidden#', $html );
		$this->assertStringContainsString( 'Panel content', $html );
	}

	/**
	 * Without the template part only the link remains, without a notice.
	 */
	public function test_missing_part_leaves_the_link(): void {
		$html = do_blocks(
			self::block(
				array(
					'label' => 'Products',
					'url'   => '/products/',
					'slug'  => 'gone',
				)
			)
		);
		$this->assertSame( '<li class="wp-block-navigation-item wp-block-leitvia-mega-menu"><a class="wp-block-navigation-item__content" href="/products/"><span class="wp-block-navigation-item__label">Products</span></a></li>', $html );
	}

	/**
	 * Label, description and URL are escaped.
	 */
	public function test_output_is_escaped(): void {
		$html = do_blocks(
			self::block(
				array(
					'label'       => '<script>x()</script>A & B',
					'url'         => 'javascript:alert(1)',
					'description' => '"><img src=x onerror=y>',
				)
			)
		);
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
		$this->assertStringContainsString( '&lt;script&gt;x()&lt;/script&gt;A &amp; B', $html );
	}

	/**
	 * Navigation markup with inline submenus.
	 *
	 * @param array<int, int>      $groups Links per submenu.
	 * @param bool                 $nested Whether the last submenu sits inside the first.
	 * @param array<string, mixed> $attrs  Navigation attributes.
	 */
	private static function navigation( array $groups, bool $nested = false, array $attrs = array() ): string {
		$subs = array();
		foreach ( $groups as $i => $links ) {
			$items  = str_repeat( '<!-- wp:navigation-link {"label":"Link","url":"/link/"} /-->', $links );
			$subs[] = get_comment_delimited_block_content( 'core/navigation-submenu', array( 'label' => "Group $i" ), $items );
		}
		if ( $nested && count( $subs ) > 1 ) {
			$last    = array_pop( $subs );
			$subs[0] = str_replace( '<!-- /wp:navigation-submenu -->', $last . '<!-- /wp:navigation-submenu -->', $subs[0] );
		}
		return get_comment_delimited_block_content( 'core/navigation', $attrs, implode( '', $subs ) );
	}

	/**
	 * Every navigation with a submenu is marked, a navigation without one or without an overlay is not.
	 */
	public function test_long_or_nested_navigation_is_collapsible(): void {
		$marked = static fn( string $markup ): bool => str_contains( do_blocks( $markup ), 'data-leitvia-collapsible' );
		$this->assertTrue( $marked( self::navigation( array( 2 ) ) ) );
		$this->assertFalse( $marked( get_comment_delimited_block_content( 'core/navigation', array(), '<!-- wp:navigation-link {"label":"Link","url":"/link/"} /-->' ) ) );
		$this->assertTrue( $marked( self::navigation( array( 2, 2 ), true ) ) );
		$this->assertFalse( $marked( self::navigation( array( 2, 2 ), true, array( 'overlayMenu' => 'never' ) ) ) );
	}

	/**
	 * The filter forces the behaviour on or off.
	 */
	public function test_filter_decides(): void {
		add_filter( 'leitvia_studio_collapsible_overlay', '__return_true' );
		$this->assertStringContainsString( 'data-leitvia-collapsible', do_blocks( get_comment_delimited_block_content( 'core/navigation', array(), '<!-- wp:navigation-link {"label":"Link","url":"/link/"} /-->' ) ) );
		remove_filter( 'leitvia_studio_collapsible_overlay', '__return_true' );
		add_filter( 'leitvia_studio_collapsible_overlay', '__return_false' );
		$this->assertStringNotContainsString( 'data-leitvia-collapsible', do_blocks( self::navigation( array( 2, 2 ), true ) ) );
		remove_filter( 'leitvia_studio_collapsible_overlay', '__return_false' );
	}

	/**
	 * Beside a mega menu with a panel, a submenu that opens on click binds core's hover actions to the two events
	 * view.js sends; without a mega menu it opens on click only.
	 */
	public function test_click_submenus_open_on_hover_beside_a_mega_menu(): void {
		$this->part();
		$click = array(
			'submenuVisibility'   => 'click',
			'openSubmenusOnClick' => true,
		);
		$sub   = get_comment_delimited_block_content( 'core/navigation-submenu', array( 'label' => 'Group' ), '<!-- wp:navigation-link {"label":"Link","url":"/link/"} /-->' );
		$mega  = self::block(
			array(
				'label' => 'Products',
				'url'   => '/products/',
				'slug'  => 'mega-test',
			)
		);
		$html  = do_blocks( get_comment_delimited_block_content( 'core/navigation', $click, $mega . $sub ) );
		$this->assertStringContainsString( 'open-on-click', $html );
		// The order of the two attributes is up to the tag processor of core.
		foreach ( array( 'data-wp-on--leitviaopen="actions.openMenuOnHover"', 'data-wp-on--leitviaclose="actions.closeMenuOnHover"' ) as $bind ) {
			$this->assertSame( substr_count( $html, 'open-on-click' ), substr_count( $html, $bind ), $bind );
		}
		$this->assertStringNotContainsString( 'leitviaopen', do_blocks( get_comment_delimited_block_content( 'core/navigation', $click, $sub ) ) );
	}

	/**
	 * An image of the media library stands in place of the icon: decorative beside a text, the name of the link
	 * (its alt text) without one, then also in the label of the button.
	 */
	public function test_image_in_place_of_the_icon(): void {
		$this->part();
		$id = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		update_post_meta( $id, '_wp_attachment_image_alt', 'Product mark' );
		$attrs = array(
			'label'   => 'Products',
			'url'     => '/products/',
			'icon'    => 'layers',
			'imageId' => $id,
		);
		$html  = do_blocks( self::block( $attrs ) );
		$this->assertMatchesRegularExpression( '#<a class="wp-block-navigation-item__content" href="/products/"><img[^>]*class="leitvia-menu-image"[^>]*alt=""[^>]*/?><span class="wp-block-navigation-item__label">Products</span></a>#', $html );
		$this->assertStringNotContainsString( 'leitvia-icon--layers', $html );
		$attrs['label'] = '';
		$attrs['slug']  = 'mega-test';
		$html           = do_blocks( self::block( $attrs ) );
		$this->assertMatchesRegularExpression( '#<a class="wp-block-navigation-item__content" href="/products/"><img[^>]*alt="Product mark"[^>]*/?></a>#', $html );
		$this->assertStringContainsString( 'aria-label="Product mark submenu"', $html );
	}

	/**
	 * A panel that renders nothing to see opens nothing: the item stays a plain link without button and panel.
	 */
	public function test_empty_panel_is_no_disclosure(): void {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_name'    => 'mega-empty',
				'post_title'   => 'Mega empty',
				'post_content' => '<!-- wp:group --><div class="wp-block-group"></div><!-- /wp:group -->',
			)
		);
		wp_set_post_terms( $id, get_stylesheet(), 'wp_theme' );
		wp_set_post_terms( $id, 'mega-menu', 'wp_template_part_area' );
		$html = do_blocks(
			self::block(
				array(
					'label' => 'Products',
					'url'   => '/products/',
					'slug'  => 'mega-empty',
				)
			)
		);
		$this->assertStringNotContainsString( 'wp-block-leitvia-mega-menu__toggle', $html );
		$this->assertStringNotContainsString( 'wp-block-leitvia-mega-menu__panel', $html );
	}

	/**
	 * The marked entry of mega-menu-image-entries is the background color of its group, no setting of the grid: an
	 * edit at the path ID of an entry takes it off (backgroundColor null) or puts it on another entry (accent-soft).
	 */
	public function test_marked_image_entry_moves_by_edit(): void {
		$content = WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia-studio/mega-menu-image-entries' )['content'];
		$off     = LeitviaStudio\Gateway\Block_Edit::apply( $content, 'p:0.0.0.0.0', array( 'attributes' => array( 'backgroundColor' => null ) ) );
		$this->assertIsString( $off, is_wp_error( $off ) ? $off->get_error_message() : '' );
		$this->assertStringNotContainsString( 'has-accent-soft-background-color', $off );
		$moved = LeitviaStudio\Gateway\Block_Edit::apply( $off, 'p:0.0.0.0.2', array( 'attributes' => array( 'backgroundColor' => 'accent-soft' ) ) );
		$this->assertIsString( $moved, is_wp_error( $moved ) ? $moved->get_error_message() : '' );
		$panel   = array_values( array_filter( parse_blocks( $moved ), static fn( array $block ): bool => null !== $block['blockName'] ) )[0];
		$entries = $panel['innerBlocks'][0]['innerBlocks'][0]['innerBlocks'][0]['innerBlocks'];
		$this->assertSame( array( null, null, 'accent-soft' ), array_map( static fn( array $entry ) => $entry['attrs']['backgroundColor'] ?? null, array_slice( $entries, 0, 3 ) ) );
		$this->assertSame( array( 'leitvia-mega-menu-media' ), array_unique( array_column( array_column( $entries, 'attrs' ), 'className' ) ) );
	}
}
