<?php
/**
 * Gateway: the word on a menu button, the width of a column, the size of a button, line breaks in a text, italics in a
 * linked title, an image as a new block and extra surfaces in the token check of template parts.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Blocks\Mega_Menu;
use LeitviaStudio\Gateway\Abilities\Build;
use LeitviaStudio\Gateway\Block_Edit;
use LeitviaStudio\Gateway\Content_Checks;
use LeitviaStudio\Lab\Token_Lint;

/**
 * Block_Edit::apply(), Block_Edit::structure() and Token_Lint with the edits of a page in a grid look: MENU on the
 * menu button, a column of two thirds, a larger shape button, a claim over three lines, a linked title in italics and
 * the logo mark in the foot of a menu.
 */
class Test_Gateway_Layout_Edits extends WP_UnitTestCase {

	/**
	 * Leitvia theme with an extra surface in the token set.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		add_filter(
			'wp_theme_json_data_theme',
			static fn( $data ) => $data->update_with(
				array(
					'version'  => 3,
					'settings' => array(
						'color' => array(
							'palette' => array(
								array(
									'slug'  => 'surface-extra-mint',
									'name'  => 'Mint',
									'color' => '#5ee89a',
								),
							),
						),
					),
				)
			)
		);
		wp_clean_theme_json_cache();
	}

	/**
	 * Fresh theme.json data for the next test.
	 */
	public function tear_down(): void {
		remove_all_filters( 'wp_theme_json_data_theme' );
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	/**
	 * An extra surface of the token set is a preset of the theme for the token check, also in a template part; a
	 * surface the set lacks stays a finding.
	 */
	public function test_token_check_knows_the_extra_surfaces(): void {
		$rules = array_column( Token_Lint::lint_markup( '<!-- wp:group {"backgroundColor":"surface-extra-mint"} --><div class="wp-block-group has-surface-extra-mint-background-color has-background"></div><!-- /wp:group -->' ), 'rule' );
		$this->assertNotContains( 'no-unknown-preset', $rules );
		$rules = array_column( Token_Lint::lint_markup( '<!-- wp:group {"backgroundColor":"surface-extra-sky"} --><div class="wp-block-group"></div><!-- /wp:group -->' ), 'rule' );
		$this->assertContains( 'no-unknown-preset', $rules );
	}

	/**
	 * The colors accent-soft and on-accent-soft are block colors without a preset as well: the theme gives their classes the
	 * fallback, so the token check passes them, a group takes accent-soft and a heading on-accent-soft, and the contrast
	 * check compares their fallbacks.
	 */
	public function test_accent_soft_without_a_preset(): void {
		$markup = '<!-- wp:group {"backgroundColor":"accent-soft","layout":{"type":"constrained"}} --><div class="wp-block-group has-accent-soft-background-color has-background"><!-- wp:heading {"textColor":"on-accent-soft"} --><h2 class="wp-block-heading has-on-accent-soft-color has-text-color">Title</h2><!-- /wp:heading --></div><!-- /wp:group -->';
		$this->assertNotContains( 'no-unknown-preset', array_column( Token_Lint::lint_markup( $markup ), 'rule' ) );
		$this->assertSame( array(), Content_Checks::contrast( $markup, array( 'post_type' => 'page' ) ) );
		$group = Block_Edit::apply( '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div><!-- /wp:group -->', 'p:0', array( 'attributes' => array( 'backgroundColor' => 'accent-soft' ) ) );
		$this->assertIsString( $group, is_wp_error( $group ) ? $group->get_error_message() : '' );
		$this->assertStringContainsString( 'has-accent-soft-background-color has-background', $group );
		$heading = Block_Edit::apply( '<!-- wp:heading --><h2 class="wp-block-heading">Title</h2><!-- /wp:heading -->', 'p:0', array( 'attributes' => array( 'textColor' => 'on-accent-soft' ) ) );
		$this->assertIsString( $heading, is_wp_error( $heading ) ? $heading->get_error_message() : '' );
		$this->assertStringContainsString( 'has-on-accent-soft-color', $heading );
	}

	/**
	 * The field text on a navigation puts its word on the menu button and switches the icon off; the render shows it. A menu that
	 * opens the part navigation-overlay refuses overlay colors, which core ignores there.
	 */
	public function test_word_on_the_menu_button(): void {
		$markup  = '<!-- wp:navigation {"overlayMenu":"always","overlay":"navigation-overlay","overlayBackgroundColor":"surface","ariaLabel":"Main"} /-->';
		$content = Block_Edit::apply( $markup, 'p:0', array( 'text' => 'MENU' ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$attrs = parse_blocks( $content )[0]['attrs'];
		$this->assertSame( 'MENU', $attrs['leitviaMenuText'] );
		$this->assertFalse( $attrs['hasIcon'] );
		$this->assertWPError( Block_Edit::apply( $markup, 'p:0', array( 'text' => str_repeat( 'x', 31 ) ) ) );
		$this->assertWPError( Block_Edit::apply( $markup, 'p:0', array( 'attributes' => array( 'overlayBackgroundColor' => 'surface-extra-mint' ) ) ) );
		$this->assertIsString( Block_Edit::apply( $markup, 'p:0', array( 'attributes' => array( 'overlayMenu' => 'mobile' ) ) ) );

		$button = '<nav class="wp-block-navigation"><button aria-haspopup="dialog" class="wp-block-navigation__responsive-container-open always-shown">Menu</button></nav>';
		$this->assertStringContainsString( 'always-shown">MENU</button>', Mega_Menu::menu_text( $button, parse_blocks( $content )[0] ) );
		$this->assertSame( $button, Mega_Menu::menu_text( $button, array( 'attrs' => array( 'leitviaMenuText' => 'MENU' ) ) ), 'with the icon the button keeps it' );
	}

	/**
	 * An edit puts lines and a magnifier on the menu button, refuses another name and takes the icon away with null; a
	 * new header without the attribute keeps it.
	 */
	public function test_icon_of_the_menu_button(): void {
		$markup  = '<!-- wp:navigation {"overlayMenu":"always","ariaLabel":"Main"} /-->';
		$content = Block_Edit::apply( $markup, 'p:0', array( 'attributes' => array( 'leitviaMenuIcon' => 'menu-search' ) ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertSame( 'menu-search', parse_blocks( $content )[0]['attrs']['leitviaMenuIcon'] );
		$this->assertWPError( Block_Edit::apply( $markup, 'p:0', array( 'attributes' => array( 'leitviaMenuIcon' => 'search' ) ) ) );
		$this->assertSame( $markup, Block_Edit::apply( $content, 'p:0', array( 'attributes' => array( 'leitviaMenuIcon' => null ) ) ) );

		$kept = \LeitviaStudio\Gateway\Abilities\Setup::keep_navigation( '<!-- wp:navigation {"ref":4711} /-->', $content );
		$this->assertSame( 'menu-search', parse_blocks( $kept )[0]['attrs']['leitviaMenuIcon'] );
	}

	/**
	 * The attribute width on a column writes the attribute and flex-basis, keeps other styles; null removes both; no other unit.
	 */
	public function test_width_of_a_column(): void {
		$markup  = '<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column {"width":"33.33%","style":{"spacing":{"padding":{"top":"var:preset|spacing|s"}}}} --><div class="wp-block-column" style="padding-top:var(--wp--preset--spacing--s);flex-basis:33.33%"></div><!-- /wp:column --><!-- wp:column --><div class="wp-block-column"></div><!-- /wp:column --></div><!-- /wp:columns -->';
		$content = Block_Edit::apply( $markup, 'p:0.0', array( 'attributes' => array( 'width' => '75%' ) ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertStringContainsString( '<!-- wp:column {"width":"75%","style"', $content );
		$this->assertStringContainsString( 'style="padding-top:var(--wp--preset--spacing--s);flex-basis:75%"', $content );

		$content = Block_Edit::apply( $content, 'p:0.1', array( 'attributes' => array( 'width' => '25%' ) ) );
		$this->assertStringContainsString( '<!-- wp:column {"width":"25%"} --><div class="wp-block-column" style="flex-basis:25%">', $content );

		$content = Block_Edit::apply( $content, 'p:0.0', array( 'attributes' => array( 'width' => null ) ) );
		$this->assertStringNotContainsString( '"width":"75%"', $content );
		$this->assertStringContainsString( 'style="padding-top:var(--wp--preset--spacing--s)"', $content );

		$this->assertWPError( Block_Edit::apply( $markup, 'p:0.0', array( 'attributes' => array( 'width' => '300px' ) ) ) );
	}

	/**
	 * The attribute fontSize on a button: the size class on its link, has-custom-font-size on its wrapper, as the editor saves them.
	 */
	public function test_size_of_a_button(): void {
		$markup  = '<!-- wp:button {"className":"is-style-shape-triangle"} --><div class="wp-block-button is-style-shape-triangle"><a class="wp-block-button__link wp-element-button" href="/contact/">Get in touch</a></div><!-- /wp:button -->';
		$content = Block_Edit::apply( $markup, 'p:0', array( 'attributes' => array( 'fontSize' => 'body' ) ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertSame( 'body', parse_blocks( $content )[0]['attrs']['fontSize'] );
		$this->assertMatchesRegularExpression( '#<div class="[^"]*has-custom-font-size[^"]*"><a class="[^"]*has-body-font-size#', $content );

		$content = Block_Edit::apply( $content, 'p:0', array( 'attributes' => array( 'fontSize' => null ) ) );
		$this->assertStringNotContainsString( 'font-size', $content );
	}

	/**
	 * A new line or <br> in text becomes a br, other markup stays text; a link edit keeps the breaks.
	 */
	public function test_line_breaks_in_a_text(): void {
		$markup  = '<!-- wp:heading --><h2 class="wp-block-heading">Old</h2><!-- /wp:heading -->';
		$content = Block_Edit::apply( $markup, 'p:0', array( 'text' => "Brand\nyour<br/>Story <b>now</b>" ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertStringContainsString( '>Brand<br>your<br>Story &lt;b&gt;now&lt;/b&gt;</h2>', $content );

		$button  = '<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/old/">Go</a></div><!-- /wp:button -->';
		$content = Block_Edit::apply( $button, 'p:0', array( 'text' => "GET\nin\nTOUCH" ) );
		$this->assertStringContainsString( '>GET<br>in<br>TOUCH</a>', $content );
		$content = Block_Edit::apply( $content, 'p:0', array( 'url' => '/contact/' ) );
		$this->assertStringContainsString( 'href="/contact/">GET<br>in<br>TOUCH</a>', $content );
	}

	/**
	 * The field emphasis finds words inside a link when they stand nowhere outside one: a title linked as a whole.
	 */
	public function test_emphasis_inside_a_link(): void {
		$markup  = '<!-- wp:heading --><h2 class="wp-block-heading"><a href="/consulting/">Consulting</a></h2><!-- /wp:heading -->';
		$content = Block_Edit::apply( $markup, 'p:0', array( 'emphasis' => 'Consulting' ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertStringContainsString( '<a href="/consulting/"><em>Consulting</em></a>', $content );
	}

	/**
	 * An insert builds a core/image from an image of the media library; without image it is refused.
	 */
	public function test_insert_an_image(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id      = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$markup  = '<!-- wp:group --><div class="wp-block-group"><!-- wp:site-logo {"width":32} /--></div><!-- /wp:group -->';
		$content = Block_Edit::structure(
			$markup,
			'p:0.0',
			array(
				'insert'   => array(
					'block' => 'core/image',
					'image' => array(
						'id'         => $id,
						'decorative' => true,
					),
				),
				'position' => 'before',
			)
		);
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$image = parse_blocks( $content )[0]['innerBlocks'][0];
		$this->assertSame( 'core/image', $image['blockName'] );
		$this->assertSame( $id, $image['attrs']['id'] );
		$this->assertStringContainsString( 'wp-image-' . $id, $image['innerHTML'] );
		$this->assertStringContainsString( 'alt=""', $image['innerHTML'] );

		$this->assertWPError( Block_Edit::structure( $markup, 'p:0.0', array( 'insert' => array( 'block' => 'core/image' ) ) ) );

		// With a size the new image takes the file of that size.
		$sized = Block_Edit::structure(
			$markup,
			'p:0.0',
			array(
				'insert' => array(
					'block'      => 'core/image',
					'image'      => array(
						'id'         => $id,
						'decorative' => true,
					),
					'attributes' => array( 'sizeSlug' => 'medium' ),
				),
			)
		);
		$this->assertIsString( $sized, is_wp_error( $sized ) ? $sized->get_error_message() : '' );
		$image = parse_blocks( $sized )[0]['innerBlocks'][1];
		$this->assertSame( 'medium', $image['attrs']['sizeSlug'] );
		$this->assertStringContainsString( 'class="wp-block-image size-medium"', $image['innerHTML'] );
		$this->assertStringContainsString( 'src="' . wp_get_attachment_image_url( $id, 'medium' ) . '"', $image['innerHTML'] );

		// The image of a pattern is a file of the theme without an ID: image and sizeSlug of one edit give it the file of that size.
		$pattern = '<!-- wp:image {"sizeSlug":"full","linkDestination":"none"} --><figure class="wp-block-image size-full"><img src="https://example.org/theme/sample.webp" alt="Sample"/></figure><!-- /wp:image -->';
		$change  = array(
			'image'      => array(
				'id'  => $id,
				'alt' => 'Workshop',
			),
			'attributes' => array( 'sizeSlug' => 'medium' ),
		);
		foreach ( array( $pattern, (string) Block_Edit::apply( $pattern, 'p:0', array( 'image' => $change['image'] ) ) ) as $before ) {
			$edited = Block_Edit::apply( $before, 'p:0', $change );
			$this->assertIsString( $edited, is_wp_error( $edited ) ? $edited->get_error_message() : '' );
			$image = parse_blocks( $edited )[0];
			$this->assertSame( 'medium', $image['attrs']['sizeSlug'] );
			$this->assertStringContainsString( 'class="wp-block-image size-medium"', $image['innerHTML'] );
			$this->assertStringContainsString( 'src="' . wp_get_attachment_image_url( $id, 'medium' ) . '"', $image['innerHTML'] );
		}
	}

	/**
	 * A paragraph inserted right into a section with an intro group gets a group of the same align and layout around
	 * it, so it starts at the edge of the heading; a section without such a group keeps the paragraph as it is.
	 */
	public function test_inserted_text_follows_the_intro_of_its_section(): void {
		$para    = '<!-- wp:paragraph --><p>a</p><!-- /wp:paragraph -->';
		$intro   = '<!-- wp:group {"align":"wide","layout":{"type":"constrained","contentSize":"44rem","justifyContent":"left"}} --><div class="wp-block-group alignwide">' . $para . '</div><!-- /wp:group -->';
		$grid    = '<!-- wp:group {"align":"wide","layout":{"type":"grid","columnCount":2}} --><div class="wp-block-group alignwide">' . $para . '</div><!-- /wp:group -->';
		$section = static fn( string $inner ): string => '<!-- wp:group {"align":"full","layout":{"type":"constrained"}} --><div class="wp-block-group alignfull">' . $inner . '</div><!-- /wp:group -->';
		$insert  = array(
			'insert' => array(
				'block' => 'core/paragraph',
				'text'  => 'More on request',
			),
		);

		$content = Block_Edit::structure( $section( $intro . $grid ), 'p:0.1', $insert );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$new = parse_blocks( $content )[0]['innerBlocks'][2];
		$this->assertSame( 'core/group', $new['blockName'] );
		$this->assertSame( 'wide', $new['attrs']['align'] );
		$this->assertSame( 'left', $new['attrs']['layout']['justifyContent'] );
		$this->assertStringContainsString( '<div class="wp-block-group alignwide"><!-- wp:paragraph -->', $content );
		$this->assertStringContainsString( '<p>More on request</p>', $content );
		$this->assertStringContainsString( 'p:0.2.0', implode( ' ', Block_Edit::notices() ), 'the answer names the new path' );

		$content = Block_Edit::structure( $section( $para . $grid ), 'p:0.1', $insert );
		$this->assertSame( array(), Block_Edit::notices() );
		$this->assertSame( 'core/paragraph', parse_blocks( $content )[0]['innerBlocks'][2]['blockName'] );
	}

	/**
	 * The announcement bar takes its sentence and its one link as text, link_text and url, in an edit and in an insert.
	 */
	public function test_text_and_link_of_an_announcement_bar(): void {
		$bar    = '<!-- wp:leitvia/announcement-bar --><section class="wp-block-leitvia-announcement-bar alignfull" aria-label="Announcement"><p class="wp-block-leitvia-announcement-bar__text">New prices</p></section><!-- /wp:leitvia/announcement-bar -->';
		$change = array(
			'text'      => 'Open day on 14 November. See the program',
			'link_text' => 'See the program',
			'url'       => '/open-day/',
		);

		$content = Block_Edit::apply( $bar, 'p:0', $change );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertStringContainsString( '<p class="wp-block-leitvia-announcement-bar__text">Open day on 14 November. <a href="/open-day/">See the program</a></p>', $content );
		$this->assertStringContainsString( 'aria-label="Announcement"', $content );

		$group   = '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>a</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$content = Block_Edit::structure(
			$group,
			'p:0.0',
			array(
				'insert'   => array( 'block' => 'leitvia/announcement-bar' ) + $change,
				'position' => 'before',
			)
		);
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertStringContainsString( '<a href="/open-day/">See the program</a></p></section>', $content );
		$this->assertLessThan( strpos( $content, '<p>a</p>' ), strpos( $content, 'wp:leitvia/announcement-bar' ) );
	}

	/**
	 * A Logo row takes a font size step, the height of its logos; on render each logo gets a scale from its aspect
	 * ratio, a wide word mark below 1, a square sign above, an image without size none.
	 */
	public function test_logo_row_size_and_balance(): void {
		$row     = '<!-- wp:group {"className":"is-style-logos","layout":{"type":"flex","flexWrap":"wrap"}} --><div class="wp-block-group is-style-logos">'
			. '<!-- wp:image --><figure class="wp-block-image"><img src="/a.png" alt="Alpha" width="432" height="32"/></figure><!-- /wp:image -->'
			. '<!-- wp:image --><figure class="wp-block-image"><img src="/b.png" alt="Beta" width="64" height="64"/></figure><!-- /wp:image -->'
			. '<!-- wp:image --><figure class="wp-block-image"><img src="/c.png" alt="Gamma"/></figure><!-- /wp:image -->'
			. '</div><!-- /wp:group -->';
		$content = Block_Edit::apply( $row, 'p:0', array( 'attributes' => array( 'fontSize' => 'lead' ) ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertStringContainsString( 'has-lead-font-size', $content );

		$html = do_blocks( $content );
		// 13.5 to one beside a square sign: held to 1.5 times the width of a mark of three to one.
		$this->assertMatchesRegularExpression( '#<img [^>]*style="--leitvia-logo-scale:0.33"[^>]*alt="Alpha"#', $html );
		$this->assertMatchesRegularExpression( '#<img [^>]*style="--leitvia-logo-scale:1.25"[^>]*alt="Beta"#', $html );
		$this->assertDoesNotMatchRegularExpression( '#<img [^>]*leitvia-logo-scale[^>]*alt="Gamma"#', $html );
		$this->assertStringNotContainsString( 'leitvia-logo-scale', do_blocks( str_replace( 'is-style-logos', 'is-style-plain', $row ) ) );
		// An 11 to one word mark beside marks of three to one is about 1.5 times as wide as they are, not twice.
		$marks = '<!-- wp:group {"className":"is-style-logos"} --><div class="wp-block-group is-style-logos">'
			. '<!-- wp:image --><figure class="wp-block-image"><img src="/l.png" alt="Long" width="330" height="30"/></figure><!-- /wp:image -->'
			. '<!-- wp:image --><figure class="wp-block-image"><img src="/m.png" alt="Mark" width="96" height="32"/></figure><!-- /wp:image -->'
			. '<!-- wp:image --><figure class="wp-block-image"><img src="/n.png" alt="Next" width="96" height="32"/></figure><!-- /wp:image -->'
			. '</div><!-- /wp:group -->';
		$html  = do_blocks( $marks );
		$this->assertMatchesRegularExpression( '#<img [^>]*style="--leitvia-logo-scale:0.41"[^>]*alt="Long"#', $html );
		$this->assertMatchesRegularExpression( '#<img [^>]*style="--leitvia-logo-scale:1"[^>]*alt="Mark"#', $html );
		$this->assertStringNotContainsString( 'leitvia-logo-widest', $html );
		// A vertical stack names its widest logo, so the theme shows all at one height.
		$html = do_blocks( str_replace( '{"className":"is-style-logos"}', '{"className":"is-style-logos","layout":{"type":"flex","orientation":"vertical"}}', $marks ) );
		$this->assertMatchesRegularExpression( '#<div [^>]*style="--leitvia-logo-widest:11"#', $html );
	}

	/**
	 * A grid of cards with a logo alone in each Logo row, or of entries with an image of a height alone, names the
	 * widest lockup on the grid, so the theme shows them at one height; a logo beside others in its row and a nested
	 * grid do not count, and a grid without lockups stays as it is.
	 */
	public function test_grid_names_its_widest_lockup(): void {
		$card  = static fn( string $alt, int $width ): string => '<!-- wp:group --><div class="wp-block-group"><!-- wp:group {"className":"is-style-logos","layout":{"type":"flex","flexWrap":"nowrap"}} --><div class="wp-block-group is-style-logos"><!-- wp:image --><figure class="wp-block-image"><img src="/' . $alt . '.png" alt="' . $alt . '" width="' . $width . '" height="96"/></figure><!-- /wp:image --></div><!-- /wp:group --></div><!-- /wp:group -->';
		$entry = '<!-- wp:group --><div class="wp-block-group"><!-- wp:image {"height":"1.5rem"} --><figure class="wp-block-image is-resized"><img src="/e.png" alt="Entry" width="1440" height="96" style="height:1.5rem"/></figure><!-- /wp:image --></div><!-- /wp:group -->';
		$grid  = static fn( string $inner ): string => '<!-- wp:group {"style":{"spacing":{"margin":{"top":"1rem"}}},"layout":{"type":"grid","columnCount":3}} --><div class="wp-block-group" style="margin-top:1rem">' . $inner . '</div><!-- /wp:group -->';
		$this->assertStringContainsString( 'style="margin-top:1rem;--leitvia-logo-grid:16.04"', do_blocks( $grid( $card( 'Alpha', 1152 ) . $card( 'Beta', 1540 ) ) ) );
		$this->assertMatchesRegularExpression( '#<div class="wp-block-group[^"]*is-layout-grid[^"]*" style="margin-top:1rem;--leitvia-logo-grid:15"#', do_blocks( $grid( $entry ) ) );
		$row    = '<!-- wp:group {"className":"is-style-logos"} --><div class="wp-block-group is-style-logos"><!-- wp:image --><figure class="wp-block-image"><img src="/a.png" alt="A" width="960" height="96"/></figure><!-- /wp:image --><!-- wp:image --><figure class="wp-block-image"><img src="/b.png" alt="B" width="96" height="96"/></figure><!-- /wp:image --></div><!-- /wp:group -->';
		$nested = $grid( $card( 'Inner', 960 ) );
		$html   = do_blocks( $grid( $row . $nested ) );
		$this->assertSame( 1, substr_count( $html, '--leitvia-logo-grid' ), $html );
		$this->assertStringContainsString( '--leitvia-logo-grid:10', $html );
		$this->assertStringNotContainsString( '--leitvia-logo-grid', do_blocks( $grid( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' ) ) );
	}

	/**
	 * The edit nowrap keeps the words of a heading on one line; fontWeight sets the weight of a paragraph in comment and inline
	 * style, also on an inserted one, null takes it out, other values are refused.
	 */
	public function test_nowrap_and_font_weight(): void {
		$heading = '<!-- wp:heading --><h2 class="wp-block-heading">Unabhängige KI-Beratung</h2><!-- /wp:heading -->';
		$this->assertSame(
			'<!-- wp:heading --><h2 class="wp-block-heading">Unabhängige <span style="white-space:nowrap">KI-Beratung</span></h2><!-- /wp:heading -->',
			Block_Edit::apply( $heading, 'p:0', array( 'nowrap' => 'KI-Beratung' ) )
		);

		$text = '<!-- wp:paragraph --><p style="text-align:left">Opening hours</p><!-- /wp:paragraph -->';
		$bold = Block_Edit::apply( $text, 'p:0', array( 'attributes' => array( 'style' => array( 'typography' => array( 'fontWeight' => '600' ) ) ) ) );
		$this->assertIsString( $bold, is_wp_error( $bold ) ? $bold->get_error_message() : '' );
		$this->assertSame( '600', parse_blocks( $bold )[0]['attrs']['style']['typography']['fontWeight'] );
		$this->assertStringContainsString( '<p style="text-align:left;font-weight:600">', $bold );
		$plain = Block_Edit::apply( $bold, 'p:0', array( 'attributes' => array( 'style' => array( 'typography' => array( 'fontWeight' => null ) ) ) ) );
		$this->assertStringNotContainsString( 'font-weight', (string) $plain );
		$this->assertArrayNotHasKey( 'style', parse_blocks( (string) $plain )[0]['attrs'] );
		$this->assertWPError( Block_Edit::apply( $text, 'p:0', array( 'attributes' => array( 'style' => array( 'typography' => array( 'fontWeight' => '650' ) ) ) ) ) );

		$inserted = Block_Edit::structure(
			$text,
			'p:0',
			array(
				'insert' => array(
					'block'      => 'core/paragraph',
					'text'       => 'Closed on Sundays',
					'attributes' => array( 'style' => array( 'typography' => array( 'fontWeight' => '700' ) ) ),
				),
			),
			array()
		);
		$this->assertIsString( $inserted, is_wp_error( $inserted ) ? $inserted->get_error_message() : '' );
		$this->assertStringContainsString( '<p style="font-weight:700">Closed on Sundays</p>', $inserted );
	}

	/**
	 * The edits strong and code set passages of a new text in bold and as inline code, one or a list in order; the same words twice
	 * take the next free place. code stays out of links, strong goes into one; both take no font. The same in insert and
	 * in update-content (Build::edit()).
	 */
	public function test_strong_and_code(): void {
		$text  = '<!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph -->';
		$fresh = Block_Edit::apply(
			$text,
			'p:0',
			array(
				'text'   => 'Run wp plugin list --no-vulns, then --no-vulns again. Important: back up first.',
				'strong' => 'Important:',
				'code'   => array( 'wp plugin list --no-vulns', '--no-vulns' ),
			)
		);
		$this->assertSame( '<!-- wp:paragraph --><p>Run <code>wp plugin list --no-vulns</code>, then <code>--no-vulns</code> again. <strong>Important:</strong> back up first.</p><!-- /wp:paragraph -->', $fresh );

		$linked = '<!-- wp:paragraph --><p>See <a href="/docs/">npm ci</a></p><!-- /wp:paragraph -->';
		$this->assertWPError( Block_Edit::apply( $linked, 'p:0', array( 'code' => 'npm ci' ) ) );
		$this->assertStringContainsString( '<a href="/docs/"><strong>npm ci</strong></a>', (string) Block_Edit::apply( $linked, 'p:0', array( 'strong' => 'npm ci' ) ) );
		$font = array(
			'text' => 'Old',
			'font' => 'mono',
		);
		$this->assertWPError( Block_Edit::apply( $text, 'p:0', array( 'strong' => $font ) ) );
		$this->assertWPError( Block_Edit::apply( $text, 'p:0', array( 'code' => array( 'Old', 'Old' ) ) ) );

		// emphasis takes a list too, of words and of text with font, each at its next place not yet italic.
		$italic = Block_Edit::apply(
			$text,
			'p:0',
			array(
				'text'     => 'good work, good words',
				'emphasis' => array(
					'good',
					array(
						'text' => 'good',
						'font' => 'ui',
					),
				),
			)
		);
		$this->assertStringContainsString( '<p><em>good</em> work, <em class="has-ui-font-family">good</em> words</p>', (string) $italic );
		$this->assertStringContainsString( '<p><em>Old</em></p>', (string) Block_Edit::apply( $text, 'p:0', array( 'emphasis' => 'Old' ) ) );

		$inserted = Block_Edit::structure(
			'<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Old</li><!-- /wp:list-item --></ul><!-- /wp:list -->',
			'p:0.0',
			array(
				'insert' => array(
					'block' => 'core/list-item',
					'text'  => 'Check with wp core verify-checksums',
					'code'  => 'wp core verify-checksums',
				),
			),
			array()
		);
		$this->assertIsString( $inserted, is_wp_error( $inserted ) ? $inserted->get_error_message() : '' );
		$this->assertStringContainsString( '<li>Check with <code>wp core verify-checksums</code></li>', $inserted );

		$edited = Build::edit(
			$text,
			array(
				array(
					'block'    => 'p:0',
					'text'     => 'Price 129 € per year',
					'strong'   => array( '129 €' ),
					'emphasis' => array( 'per', 'year' ),
				),
			),
			array( 'post' => 1 )
		);
		$this->assertIsString( $edited, is_wp_error( $edited ) ? $edited->get_error_message() : '' );
		$this->assertStringContainsString( '<p>Price <strong>129 €</strong> <em>per</em> <em>year</em></p>', $edited );

		// The schemas take one passage and lists; an object without text stays refused.
		$this->assertTrue( rest_validate_value_from_schema( array( 'good', $font ), Build::emphasis_schema() ) );
		$this->assertTrue( rest_validate_value_from_schema( $font, Build::emphasis_schema() ) );
		$this->assertTrue( rest_validate_value_from_schema( 'good', Build::emphasis_schema() ) );
		$this->assertWPError( rest_validate_value_from_schema( array( array( 'font' => 'ui' ) ), Build::emphasis_schema() ) );
		$this->assertTrue( rest_validate_value_from_schema( array( '--no-vulns', '--force' ), Build::code_schema() ) );
	}

	/**
	 * A text with several links: link_text with url gives the link with these words another target, url "" takes it out
	 * and keeps the words; the other link and the formatting stay; words of no link are refused.
	 */
	public function test_link_text_and_url_with_several_links(): void {
		$text  = '<!-- wp:paragraph --><p>See <a href="/old-shop/" target="_blank" rel="noopener"><strong>the shop</strong></a> and <a href="/blog/">the blog</a>.</p><!-- /wp:paragraph -->';
		$moved = Block_Edit::apply(
			$text,
			'p:0',
			array(
				'link_text' => 'the shop',
				'url'       => 'https://shop.example.com/',
			)
		);
		$this->assertSame( '<!-- wp:paragraph --><p>See <a href="https://shop.example.com/" target="_blank" rel="noopener"><strong>the shop</strong></a> and <a href="/blog/">the blog</a>.</p><!-- /wp:paragraph -->', $moved );
		$loose = Block_Edit::apply(
			$text,
			'p:0',
			array(
				'link_text' => 'the blog',
				'url'       => '',
			)
		);
		$this->assertSame( '<!-- wp:paragraph --><p>See <a href="/old-shop/" target="_blank" rel="noopener"><strong>the shop</strong></a> and the blog.</p><!-- /wp:paragraph -->', $loose );
		$this->assertWPError(
			Block_Edit::apply(
				$text,
				'p:0',
				array(
					'link_text' => 'the forum',
					'url'       => '/forum/',
				)
			),
			'words of no link'
		);
		// The only link of a text goes the same way, with its formatting.
		$one = '<!-- wp:paragraph --><p>Read <a href="/old/"><em>the guide</em></a> first.</p><!-- /wp:paragraph -->';
		$this->assertSame(
			'<!-- wp:paragraph --><p>Read <em>the guide</em> first.</p><!-- /wp:paragraph -->',
			Block_Edit::apply(
				$one,
				'p:0',
				array(
					'link_text' => 'the guide',
					'url'       => '',
				)
			)
		);
	}

	/**
	 * The edit unlink takes the links without words out of a text and keeps the others; a text without one stays as it is, with a notice. remove
	 * and repeat work on a block of running text on the top level, not on a section of a pattern; remove never takes the last block.
	 */
	public function test_empty_link_and_top_level_block(): void {
		$text    = '<!-- wp:paragraph --><p>Listen to <a href="https://example.org/a/"></a><a href="/podcast/">the podcast</a> and <a href="/blog/">the blog</a>.</p><!-- /wp:paragraph -->';
		$content = Block_Edit::apply( $text, 'p:0', array( 'unlink' => true ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertStringContainsString( '<p>Listen to <a href="/podcast/">the podcast</a> and <a href="/blog/">the blog</a>.</p>', $content );
		$this->assertSame( $content, Block_Edit::apply( $content, 'p:0', array( 'unlink' => true ) ) );
		$this->assertStringContainsString( 'no link without words', implode( ' ', Block_Edit::notices() ) );

		$image   = '<!-- wp:image --><figure class="wp-block-image"><img src="https://example.org/a.png" alt=""/></figure><!-- /wp:image -->';
		$section = '<!-- wp:group {"metadata":{"patternName":"leitvia/content-text"},"align":"full"} --><div class="wp-block-group alignfull">' . $text . '</div><!-- /wp:group -->';
		$content = Block_Edit::structure( $text . "\n\n" . $image . "\n\n" . $section, 'p:1', array( 'remove' => true ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertStringNotContainsString( 'wp:image', $content );
		$this->assertStringContainsString( 'the podcast', $content );
		$this->assertWPError( Block_Edit::structure( $content, 'p:1', array( 'remove' => true ) ), 'a section stays' );
		$this->assertWPError( Block_Edit::structure( $image, 'p:0', array( 'remove' => true ) ), 'the last block stays' );
		$this->assertSame( 2, substr_count( (string) Block_Edit::structure( $text . $image, 'p:0', array( 'repeat' => 1 ) ), 'the podcast' ), 'repeat on the top level' );
		$this->assertWPError( Block_Edit::structure( $content, 'p:1', array( 'repeat' => 1 ) ), 'a section repeats only as a section' );
	}

	/**
	 * The attribute ref on a navigation names the menu it shows; a post that is no published menu is refused, null
	 * leaves the choice to core again.
	 */
	public function test_menu_of_a_navigation(): void {
		$menu   = self::factory()->post->create(
			array(
				'post_type'   => 'wp_navigation',
				'post_status' => 'publish',
			)
		);
		$draft  = self::factory()->post->create(
			array(
				'post_type'   => 'wp_navigation',
				'post_status' => 'draft',
			)
		);
		$markup = '<!-- wp:navigation {"overlayMenu":"mobile","ariaLabel":"Main"} /-->';

		$content = Block_Edit::apply( $markup, 'p:0', array( 'attributes' => array( 'ref' => $menu ) ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertSame( $menu, parse_blocks( $content )[0]['attrs']['ref'] );
		$this->assertSame( 'Main', parse_blocks( $content )[0]['attrs']['ariaLabel'] );
		$this->assertArrayNotHasKey( 'ref', parse_blocks( Block_Edit::apply( $content, 'p:0', array( 'attributes' => array( 'ref' => null ) ) ) )[0]['attrs'] );
		foreach ( array( $draft, self::factory()->post->create(), 999999 ) as $id ) {
			$this->assertWPError( Block_Edit::apply( $markup, 'p:0', array( 'attributes' => array( 'ref' => $id ) ) ), (string) $id );
		}
	}

	/**
	 * A social link takes service and url as attributes in its comment, null removes one; a service core does not
	 * know, an address without https and any other attribute are refused. An insert adds a link to the row.
	 */
	public function test_service_and_url_of_a_social_link(): void {
		$markup  = '<!-- wp:social-links --><ul class="wp-block-social-links"><!-- wp:social-link {"service":"mastodon"} /--></ul><!-- /wp:social-links -->';
		$content = Block_Edit::apply(
			$markup,
			'p:0.0',
			array(
				'attributes' => array(
					'service' => 'linkedin',
					'url'     => 'https://www.linkedin.com/company/example/',
				),
			)
		);
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertSame(
			array(
				'service' => 'linkedin',
				'url'     => 'https://www.linkedin.com/company/example/',
			),
			array_intersect_key( parse_blocks( $content )[0]['innerBlocks'][0]['attrs'], array_flip( array( 'service', 'url' ) ) )
		);
		$this->assertArrayNotHasKey( 'url', parse_blocks( Block_Edit::apply( $content, 'p:0.0', array( 'attributes' => array( 'url' => null ) ) ) )[0]['innerBlocks'][0]['attrs'] );
		foreach ( array( array( 'service' => 'no-such-network' ), array( 'url' => 'javascript:alert(1)' ), array( 'rel' => 'me' ) ) as $attrs ) {
			$this->assertWPError( Block_Edit::apply( $markup, 'p:0.0', array( 'attributes' => $attrs ) ), wp_json_encode( $attrs ) );
		}
		$content = Block_Edit::structure(
			$markup,
			'p:0.0',
			array(
				'insert' => array(
					'block'      => 'core/social-link',
					'attributes' => array(
						'service' => 'instagram',
						'url'     => 'https://www.instagram.com/example/',
					),
				),
			)
		);
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertStringContainsString( '<!-- wp:social-link {"service":"instagram","url":"https://www.instagram.com/example/"} /-->', $content );
		$this->assertWPError(
			Block_Edit::structure(
				$markup,
				'p:0.0',
				array(
					'insert' => array(
						'block'      => 'core/social-link',
						'attributes' => array( 'service' => 'no-such-network' ),
					),
				)
			)
		);
	}

	/**
	 * A menu takes a new link by insert (label and url in the comment, a script URL refused) and colors of roles for
	 * its bar; style null takes the fixed styles of a list away and keeps what is no part of style; a paragraph takes
	 * the contract class leitvia-card-cta beside its block styles; a heading the block style eyebrow.
	 */
	public function test_menu_links_fixed_styles_and_contract_classes(): void {
		if ( ! WP_Block_Styles_Registry::get_instance()->is_registered( 'core/heading', 'eyebrow' ) ) {
			if ( ! function_exists( 'Leitvia\register_block_style_variations' ) ) {
				require_once get_theme_file_path( 'functions.php' );
			}
			Leitvia\register_block_style_variations();
		}
		$menu    = '<!-- wp:navigation {"overlayMenu":"never"} --><!-- wp:navigation-link {"label":"Home","url":"/"} /--><!-- /wp:navigation -->';
		$content = Block_Edit::structure(
			$menu,
			'p:0.0',
			array(
				'insert' => array(
					'block'      => 'core/navigation-link',
					'attributes' => array(
						'label' => 'Kontakt',
						'url'   => '/kontakt/',
					),
				),
			)
		);
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertStringContainsString( '<!-- wp:navigation-link {"label":"Kontakt","url":"/kontakt/"} /-->', $content );
		$this->assertWPError( Block_Edit::apply( $content, 'p:0.1', array( 'attributes' => array( 'url' => 'javascript:alert(1)' ) ) ) );
		$colored = Block_Edit::apply( $menu, 'p:0', array( 'attributes' => array( 'textColor' => 'ink' ) ) );
		$this->assertIsString( $colored, is_wp_error( $colored ) ? $colored->get_error_message() : '' );
		$this->assertSame( 'ink', parse_blocks( $colored )[0]['attrs']['textColor'] );
		$this->assertWPError( Block_Edit::apply( $menu, 'p:0', array( 'attributes' => array( 'textColor' => 'stroke' ) ) ) );

		$list    = '<!-- wp:list {"style":{"spacing":{"padding":{"left":"2rem"}},"color":{"text":"#333333"}}} --><ul style="color:#333333;padding-left:2rem" class="wp-block-list has-text-color"><!-- wp:list-item --><li>One</li><!-- /wp:list-item --></ul><!-- /wp:list -->';
		$content = Block_Edit::apply( $list, 'p:0', array( 'attributes' => array( 'style' => null ) ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertStringStartsWith( '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item -->', $content );
		$column = '<!-- wp:column {"width":"40%","style":{"spacing":{"padding":{"top":"1rem"}}}} --><div class="wp-block-column" style="padding-top:1rem;flex-basis:40%"></div><!-- /wp:column -->';
		$this->assertSame( '<!-- wp:column {"width":"40%"} --><div class="wp-block-column" style="flex-basis:40%"></div><!-- /wp:column -->', Block_Edit::apply( $column, 'p:0', array( 'attributes' => array( 'style' => null ) ) ) );

		$cta     = '<!-- wp:paragraph --><p><a href="/visit/">Visit the exhibition</a></p><!-- /wp:paragraph -->';
		$content = Block_Edit::apply( $cta, 'p:0', array( 'attributes' => array( 'className' => 'leitvia-card-cta' ) ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertSame( '<!-- wp:paragraph {"className":"leitvia-card-cta"} --><p class="leitvia-card-cta"><a href="/visit/">Visit the exhibition</a></p><!-- /wp:paragraph -->', $content );
		$this->assertWPError( Block_Edit::apply( $cta, 'p:0', array( 'attributes' => array( 'className' => 'my-own-class' ) ) ) );
		$heading = Block_Edit::apply( '<!-- wp:heading --><h2 class="wp-block-heading">Service</h2><!-- /wp:heading -->', 'p:0', array( 'attributes' => array( 'className' => 'is-style-eyebrow' ) ) );
		$this->assertIsString( $heading, is_wp_error( $heading ) ? $heading->get_error_message() : '' );
		$this->assertStringContainsString( 'class="wp-block-heading is-style-eyebrow"', $heading );
	}

	/**
	 * Fixed colors of a button from older content: style {"color": null} removes them from the comment and the inline
	 * style of the link and keeps the radius; backgroundColor and textColor set a pair of roles and drop the fixed
	 * colors as well; a role alone, a pair that misses the contrast and any other style are refused.
	 */
	public function test_fixed_colors_of_a_button(): void {
		$markup = '<!-- wp:button {"style":{"color":{"background":"#028268","text":"#ffffff"},"border":{"radius":"4px"}}} --><div class="wp-block-button"><a class="wp-block-button__link has-text-color has-background wp-element-button" href="/visit/" style="border-radius:4px;color:#ffffff;background-color:#028268">Visit</a></div><!-- /wp:button -->';

		$content = Block_Edit::apply( $markup, 'p:0', array( 'attributes' => array( 'style' => array( 'color' => null ) ) ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertSame( '<!-- wp:button {"style":{"border":{"radius":"4px"}}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/visit/" style="border-radius:4px">Visit</a></div><!-- /wp:button -->', $content );

		$content = Block_Edit::apply(
			$markup,
			'p:0',
			array(
				'attributes' => array(
					'backgroundColor' => 'ink',
					'textColor'       => 'surface',
				),
			)
		);
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$block = parse_blocks( $content )[0];
		$this->assertSame( array( 'ink', 'surface' ), array( $block['attrs']['backgroundColor'], $block['attrs']['textColor'] ) );
		$this->assertArrayNotHasKey( 'color', $block['attrs']['style'] );
		$this->assertMatchesRegularExpression( '#<div class="wp-block-button"><a class="[^"]*has-ink-background-color[^"]*" href="/visit/" style="border-radius:4px">#', $content );
		$this->assertStringContainsString( 'has-surface-color', $content );
		$this->assertStringNotContainsString( '#028268', $content );

		$content = Block_Edit::apply(
			$content,
			'p:0',
			array(
				'attributes' => array(
					'backgroundColor' => null,
					'textColor'       => null,
				),
			)
		);
		$this->assertStringNotContainsString( 'has-', preg_replace( '/wp-block-button__link|wp-element-button/', '', (string) $content ) );

		foreach ( array(
			array( 'backgroundColor' => 'ink' ),
			array(
				'backgroundColor' => 'accent',
				'textColor'       => 'surface',
			),
			array( 'style' => null ),
			array( 'style' => array( 'border' => null ) ),
		) as $attributes ) {
			$this->assertWPError( Block_Edit::apply( $markup, 'p:0', array( 'attributes' => $attributes ) ), (string) wp_json_encode( $attributes ) );
		}
	}

	/**
	 * The featured image of a card takes an aspect ratio and an image size of the site in its comment; null gives back
	 * the default of core; an unknown ratio or size is refused. A query takes the namespace of its variation and keeps
	 * it on other edits.
	 */
	public function test_featured_image_and_query_variation(): void {
		$markup  = '<!-- wp:post-featured-image {"isLink":true} /-->';
		$content = Block_Edit::apply(
			$markup,
			'p:0',
			array(
				'attributes' => array(
					'aspectRatio' => '4/3',
					'sizeSlug'    => 'medium',
				),
			)
		);
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertSame(
			array(
				'aspectRatio' => '4/3',
				'sizeSlug'    => 'medium',
				'isLink'      => true,
			),
			parse_blocks( $content )[0]['attrs']
		);
		$this->assertSame(
			array( 'isLink' => true ),
			parse_blocks(
				(string) Block_Edit::apply(
					$content,
					'p:0',
					array(
						'attributes' => array(
							'aspectRatio' => null,
							'sizeSlug'    => null,
						),
					)
				)
			)[0]['attrs']
		);
		$this->assertWPError( Block_Edit::apply( $markup, 'p:0', array( 'attributes' => array( 'aspectRatio' => '5/4' ) ) ) );
		$this->assertWPError( Block_Edit::apply( $markup, 'p:0', array( 'attributes' => array( 'sizeSlug' => 'poster' ) ) ) );

		$query   = '<!-- wp:query {"queryId":2,"query":{"perPage":3,"postType":"post","inherit":false}} --><div class="wp-block-query"></div><!-- /wp:query -->';
		$content = Block_Edit::apply( $query, 'p:0', array( 'attributes' => array( 'namespace' => 'my-plugin/events' ) ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$content = Block_Edit::apply( $content, 'p:0', array( 'attributes' => array( 'query' => array( 'perPage' => 6 ) ) ) );
		$attrs   = parse_blocks( (string) $content )[0]['attrs'];
		$this->assertSame( array( 'my-plugin/events', 6, 'post' ), array( $attrs['namespace'], $attrs['query']['perPage'], $attrs['query']['postType'] ) );
		$this->assertWPError( Block_Edit::apply( $query, 'p:0', array( 'attributes' => array( 'namespace' => 'Events' ) ) ) );
	}

	/**
	 * The edit links sets several links in the text of a block that exists, as it does on a new one; a rejected input of an
	 * ability names every required property it lacks, and where it sent one the schema does not take.
	 */
	public function test_links_on_existing_text_and_all_missing(): void {
		$markup  = '<!-- wp:paragraph --><p>Imprint and privacy</p><!-- /wp:paragraph -->';
		$content = Block_Edit::apply(
			$markup,
			'p:0',
			array(
				'links' => array(
					array(
						'text' => 'Imprint',
						'url'  => '/imprint/',
					),
					array(
						'text' => 'privacy',
						'url'  => '/privacy/',
					),
				),
			)
		);
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertMatchesRegularExpression( '#<a href="[^"]*/imprint/">Imprint</a> and <a href="[^"]*/privacy/">privacy</a>#', $content );

		// An earlier test class may have unregistered the abilities of Leitvia: register them anew, as Test_Gateway_Setup does.
		foreach ( wp_get_abilities() as $ability ) {
			if ( 'leitvia' === $ability->get_category() ) {
				wp_unregister_ability( $ability->get_name() );
			}
		}
		if ( wp_has_ability_category( 'leitvia' ) ) {
			wp_unregister_ability_category( 'leitvia' );
		}
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
		$error = \LeitviaStudio\Gateway\Abilities::all_missing( new WP_Error( 'ability_invalid_input', 'first only' ), array( 'sections' => array( array( 'edits' => array() ) ) ), 'leitvia/compose-page' );
		$this->assertWPError( $error );
		$this->assertSame( array( 'input[title]', 'input[frame]', 'input[base_hash]', 'input[sections][0][pattern]' ), $error->get_error_data()['missing'] );
		$this->assertTrue( \LeitviaStudio\Gateway\Abilities::all_missing( true, array(), 'leitvia/compose-page' ) );

		$first = new WP_Error( 'ability_invalid_input', 'first only' );
		$error = \LeitviaStudio\Gateway\Abilities::all_missing(
			$first,
			array(
				'post'      => 1,
				'base_hash' => 'x',
				'depth'     => 2,
				'blocks'    => array(
					array( 'block' => 'p:0' ),
					array(
						'block'   => 'p:1',
						'caption' => 'Fine',
						'picture' => 7,
					),
				),
			),
			'leitvia/update-content'
		);
		$this->assertSame( 'ability_invalid_input', $error->get_error_code() );
		$this->assertStringStartsWith( 'first only input takes no depth. It takes post, ', $error->get_error_message() );
		$this->assertStringContainsString( ' input[blocks][1] takes no picture. It takes block, ', $error->get_error_message() );
		$this->assertSame( $first, \LeitviaStudio\Gateway\Abilities::all_missing( $first, array( 'post' => 0 ), 'leitvia/get-page-outline' ), 'nothing to add' );
	}

	/**
	 * Page numbers go into a query loop after its post template, with previous, numbers and next.
	 */
	public function test_insert_query_pagination(): void {
		$query   = '<!-- wp:query {"queryId":1,"query":{"perPage":10,"postType":"post","inherit":true}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query -->';
		$content = Block_Edit::structure( $query, 'p:0.0', array( 'insert' => array( 'block' => 'core/query-pagination' ) ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertSame( array( 'core/post-template', 'core/query-pagination' ), array_column( parse_blocks( $content )[0]['innerBlocks'], 'blockName' ) );
		$this->assertStringContainsString( '<!-- wp:query-pagination-numbers /-->', $content );
	}

	/**
	 * The attribute leitviaVisibility shows a button only to visitors logged in or not; null takes it away, a value outside the list
	 * is refused.
	 */
	public function test_visibility_by_login(): void {
		$markup  = '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/login/">Log in</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
		$content = Block_Edit::apply( $markup, 'p:0.0', array( 'attributes' => array( 'leitviaVisibility' => 'logged-out' ) ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertStringContainsString( '<!-- wp:button {"leitviaVisibility":"logged-out"} -->', $content );
		$this->assertWPError( Block_Edit::apply( $markup, 'p:0.0', array( 'attributes' => array( 'leitviaVisibility' => 'admins' ) ) ) );
		$this->assertStringContainsString( '<!-- wp:button -->', (string) Block_Edit::apply( $content, 'p:0.0', array( 'attributes' => array( 'leitviaVisibility' => null ) ) ) );

		wp_set_current_user( 0 );
		$this->assertStringContainsString( 'Log in', do_blocks( $content ) );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertStringNotContainsString( 'Log in', do_blocks( $content ) );
	}

	/**
	 * A shortcode in a text keeps its quotes, with text as with replace_text, so its attributes still parse; quotes
	 * outside it are escaped as before.
	 */
	public function test_shortcode_in_text_keeps_quotes(): void {
		$markup  = '<!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph -->';
		$content = (string) Block_Edit::apply( $markup, 'p:0', array( 'text' => 'Sites: [plugin_stat key="sites"] "now"' ) );
		$this->assertStringContainsString( '<p>Sites: [plugin_stat key="sites"] &quot;now&quot;</p>', $content );
		$content = (string) Block_Edit::apply(
			$content,
			'p:0',
			array(
				'replace_text' => array(
					'find' => 'Sites:',
					'with' => "[plugin_stat key='label']",
				),
			)
		);
		$this->assertStringContainsString( "<p>[plugin_stat key='label'] [plugin_stat key=\"sites\"]", $content );
	}

	/**
	 * A height alone (a logo lockup) is saved in rem, also when sent in px, with aspect ratio auto, so the theme keeps
	 * it and the width follows the file; a width beside it takes the auto ratio away again.
	 */
	public function test_image_height_alone(): void {
		$markup  = '<!-- wp:image {"sizeSlug":"full"} --><figure class="wp-block-image size-full"><img src="https://example.org/logo.png" alt="Logo"/></figure><!-- /wp:image -->';
		$content = Block_Edit::apply( $markup, 'p:0', array( 'attributes' => array( 'height' => '48px' ) ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$block = parse_blocks( $content )[0];
		$this->assertSame( array( '3rem', 'auto' ), array( $block['attrs']['height'], $block['attrs']['aspectRatio'] ) );
		$this->assertStringContainsString( 'style="aspect-ratio:auto;height:3rem"', $content );
		$this->assertStringContainsString( 'height:3rem', do_blocks( $content ) );

		$content = (string) Block_Edit::apply( $content, 'p:0', array( 'attributes' => array( 'width' => '10rem' ) ) );
		$this->assertArrayNotHasKey( 'aspectRatio', parse_blocks( $content )[0]['attrs'] );
	}

	/**
	 * The open menu (template part navigation-overlay and its patterns navigation-overlay-*) takes a new ground on its
	 * group as a pair of roles: ink alone brings surface as text, accent on-accent, an extra surface ink; a pair that
	 * misses the contrast and textColor alone are refused. Outside that part a group on the accent takes no ground.
	 */
	public function test_ground_of_the_open_menu(): void {
		$fill   = '<!-- wp:group {"className":"leitvia-overlay","backgroundColor":"accent","textColor":"on-accent","layout":{"type":"default"}} --><div class="wp-block-group leitvia-overlay has-on-accent-color has-accent-background-color has-text-color has-background"><!-- wp:paragraph --><p>Menu</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$target = array( 'part' => 'navigation-overlay' );

		$content = Block_Edit::apply( $fill, 'p:0', array( 'attributes' => array( 'backgroundColor' => 'ink' ) ), $target );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$attrs = parse_blocks( $content )[0]['attrs'];
		$this->assertSame( array( 'ink', 'surface' ), array( $attrs['backgroundColor'], $attrs['textColor'] ) );
		$classes = explode( ' ', (string) preg_replace( '/^.*?<div class="([^"]*)".*$/s', '$1', $content ) );
		sort( $classes );
		$this->assertSame( array( 'has-background', 'has-ink-background-color', 'has-surface-color', 'has-text-color', 'leitvia-overlay', 'wp-block-group' ), $classes );

		$mint = Block_Edit::apply(
			$content,
			'p:0',
			array(
				'attributes' => array(
					'backgroundColor' => 'surface-extra-mint',
					'textColor'       => 'ink',
				),
			),
			$target
		);
		$this->assertIsString( $mint, is_wp_error( $mint ) ? $mint->get_error_message() : '' );
		$this->assertStringNotContainsString( 'has-surface-color', $mint );
		$this->assertStringContainsString( 'has-surface-extra-mint-background-color', $mint );

		foreach ( array(
			array(
				'backgroundColor' => 'accent',
				'textColor'       => 'ink',
			),
			array( 'textColor' => 'surface' ),
			array( 'backgroundColor' => 'ink-muted' ),
		) as $attributes ) {
			$this->assertWPError( Block_Edit::apply( $fill, 'p:0', array( 'attributes' => $attributes ), $target ), (string) wp_json_encode( $attributes ) );
		}
		$this->assertWPError( Block_Edit::apply( $fill, 'p:0', array( 'attributes' => array( 'backgroundColor' => 'ink' ) ), array( 'part' => 'footer' ) ) );
	}

	/**
	 * A card of a query loop without call to action gets core/read-more by insert after its last block, with its words;
	 * teaser_read_more() adds one to every post template of cards that lacks it, in the one group of the card or in the
	 * post template itself, and leaves loops that have one. Lists of titles (title only, a block with display list) stay;
	 * block names one loop, which gets it even as a list.
	 */
	public function test_read_more_in_a_query_loop(): void {
		$card  = '<!-- wp:query {"queryId":1,"query":{"perPage":3,"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:group --><div class="wp-block-group"><!-- wp:post-title {"isLink":true} /--><!-- wp:post-excerpt /--></div><!-- /wp:group --><!-- /wp:post-template --></div><!-- /wp:query -->';
		$plain = '<!-- wp:query {"queryId":2,"query":{"perPage":3,"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"isLink":true} /--><!-- /wp:post-template --></div><!-- /wp:query -->';
		$done  = '<!-- wp:query {"queryId":3,"query":{"perPage":3,"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"isLink":true} /--><!-- wp:read-more /--><!-- /wp:post-template --></div><!-- /wp:query -->';
		$image = '<!-- wp:query {"queryId":4,"query":{"perPage":3,"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-featured-image /--><!-- wp:post-title {"isLink":true} /--><!-- /wp:post-template --></div><!-- /wp:query -->';
		$facts = '<!-- wp:query {"queryId":5,"query":{"perPage":3,"postType":"post","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:group --><div class="wp-block-group"><!-- wp:my-addon/event-row {"display":"list"} /--></div><!-- /wp:group --><!-- /wp:post-template --></div><!-- /wp:query -->';

		$content = Block_Edit::structure(
			$card,
			'p:0.0.0.1',
			array(
				'insert' => array(
					'block'      => 'core/read-more',
					'attributes' => array( 'content' => 'Visit the exhibition' ),
				),
			)
		);
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$this->assertStringContainsString( '<!-- wp:post-excerpt /--><!-- wp:read-more {"content":"Visit the exhibition"} /--></div>', $content );

		$added = Block_Edit::teaser_read_more( $card . $plain . $done . $image . $facts, 'Read the post' );
		$this->assertSame( 2, $added['loops'], 'the card with an excerpt and the one with an image' );
		$this->assertSame( 3, substr_count( $added['content'], '<!-- wp:read-more' ) );
		$this->assertMatchesRegularExpression( '#<!-- wp:post-excerpt /-->\s*<!-- wp:read-more \{"content":"Read the post"\} /-->\s*</div>#', $added['content'] );
		$this->assertMatchesRegularExpression( '#\{"isLink":true\} /-->\s*<!-- wp:read-more \{"content":"Read the post"\} /-->\s*<!-- /wp:post-template -->#', $added['content'] );
		$this->assertSame( 0, Block_Edit::teaser_read_more( $done, '' )['loops'] );
		$this->assertSame( 0, Block_Edit::teaser_read_more( $plain . $facts, '' )['loops'], 'lists of titles stay' );
		$this->assertSame( '<!-- wp:read-more /-->', serialize_blocks( array( parse_blocks( Block_Edit::teaser_read_more( $plain, '', 'p:0' )['content'] )[0]['innerBlocks'][0]['innerBlocks'][1] ) ) );
		$one = Block_Edit::teaser_read_more( $card . $plain, '', 'p:1' );
		$this->assertSame( 1, $one['loops'], 'block names the one loop' );
		$this->assertStringNotContainsString( '<!-- wp:post-excerpt /--><!-- wp:read-more', $one['content'] );
		$this->assertSame( 0, Block_Edit::teaser_read_more( $card, '', 'p:7' )['loops'], 'no such loop' );
	}

	/**
	 * Registers a block style for a test unless the theme did, and returns whether it did.
	 *
	 * @param string $block Block name.
	 * @param string $name  Style name.
	 */
	private static function style( string $block, string $name ): bool {
		$registered = WP_Block_Styles_Registry::get_instance()->is_registered( $block, $name );
		if ( ! $registered ) {
			register_block_style(
				$block,
				array(
					'name'  => $name,
					'label' => $name,
				)
			);
		}
		return $registered;
	}

	/**
	 * A grid of cells as a new block (layout grid, the lines class of the theme), the lines that stay when the cells lose
	 * their frame, a layout on a group that exists and a pair of photos in place of one image.
	 */
	public function test_grid_group_lines_and_gallery_pair(): void {
		$unframed = self::style( 'core/group', 'unframed' );
		$overlap  = self::style( 'core/gallery', 'collage-overlap' );
		$markup   = '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Menu</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$content  = Block_Edit::structure(
			$markup,
			'p:0.0',
			array(
				'insert' => array(
					'block'      => 'core/group',
					'attributes' => array(
						'align'     => 'wide',
						'className' => 'leitvia-grid-lines',
						'layout'    => array(
							'type'        => 'grid',
							'columnCount' => 4,
						),
					),
					'inner'      => array(
						array(
							'block' => 'core/paragraph',
							'text'  => 'Coffee',
						),
					),
				),
			)
		);
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$grid = parse_blocks( $content )[0]['innerBlocks'][1];
		$this->assertSame( array( 'align', 'className', 'layout' ), array_keys( $grid['attrs'] ) );
		$this->assertSame( 4, $grid['attrs']['layout']['columnCount'] );
		// The editor compares classes as a set, so their order in the markup does not matter.
		$this->assertMatchesRegularExpression( '#^<div class="wp-block-group (leitvia-grid-lines alignwide|alignwide leitvia-grid-lines)">#', $grid['innerHTML'] );

		// The cells lose their frame: the lines class may come along and stays once, or stays by itself.
		$both = Block_Edit::apply( $content, 'p:0.1', array( 'attributes' => array( 'className' => 'leitvia-grid-lines is-style-unframed' ) ) );
		$this->assertIsString( $both, is_wp_error( $both ) ? $both->get_error_message() : '' );
		$this->assertSame( 'leitvia-grid-lines is-style-unframed', parse_blocks( $both )[0]['innerBlocks'][1]['attrs']['className'] );
		$alone = Block_Edit::apply( $content, 'p:0.1', array( 'attributes' => array( 'className' => 'is-style-unframed' ) ) );
		$this->assertIsString( $alone, is_wp_error( $alone ) ? $alone->get_error_message() : '' );
		$this->assertSame( 1, substr_count( $alone, 'leitvia-grid-lines is-style-unframed"' ) );
		$this->assertWPError( Block_Edit::apply( $content, 'p:0.1', array( 'attributes' => array( 'className' => 'leitvia-other is-style-unframed' ) ) ) );

		// A layout on a group that exists lives in its comment, after className.
		$layout = Block_Edit::apply( $both, 'p:0.1', array( 'attributes' => array( 'layout' => array( 'type' => 'flex' ) ) ) );
		$this->assertIsString( $layout, is_wp_error( $layout ) ? $layout->get_error_message() : '' );
		$this->assertSame( array( 'type' => 'flex' ), parse_blocks( $layout )[0]['innerBlocks'][1]['attrs']['layout'] );
		$this->assertWPError( Block_Edit::apply( $both, 'p:0.1', array( 'attributes' => array( 'layout' => array( 'type' => 'masonry' ) ) ) ) );

		// A pair of photos replaces one image; a gallery of one is refused.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id    = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$photo = array(
			'block' => 'core/image',
			'image' => array(
				'id'  => $id,
				'alt' => 'Buffet with bread and cheese',
			),
		);
		$pair  = Block_Edit::structure(
			$markup,
			'p:0.0',
			array(
				'insert' => array(
					'block'      => 'core/gallery',
					'attributes' => array( 'className' => 'is-style-collage-overlap' ),
					'inner'      => array( $photo, $photo ),
				),
			)
		);
		$this->assertIsString( $pair, is_wp_error( $pair ) ? $pair->get_error_message() : '' );
		$gallery = parse_blocks( $pair )[0]['innerBlocks'][1];
		$this->assertSame( 'core/gallery', $gallery['blockName'] );
		$this->assertCount( 2, $gallery['innerBlocks'] );
		$this->assertStringContainsString( 'is-style-collage-overlap', $gallery['innerHTML'] );
		$this->assertStringContainsString( 'wp-image-' . $id, serialize_block( $gallery ) );
		$this->assertWPError(
			Block_Edit::structure(
				$markup,
				'p:0.0',
				array(
					'insert' => array(
						'block' => 'core/gallery',
						'inner' => array( $photo ),
					),
				)
			)
		);
		if ( ! $unframed ) {
			unregister_block_style( 'core/group', 'unframed' );
		}
		if ( ! $overlap ) {
			unregister_block_style( 'core/gallery', 'collage-overlap' );
		}
	}

	/**
	 * The gap of a grid lives in its comment and keeps its other fixed styles; a value outside the spacing steps is
	 * refused. A new gallery takes its column count, a new paragraph several links at once.
	 */
	public function test_grid_gap_gallery_columns_and_line_of_links(): void {
		$grid    = '<!-- wp:group {"className":"leitvia-grid-lines","style":{"spacing":{"margin":{"top":"var:preset|spacing|l"},"blockGap":"0"}},"layout":{"type":"grid","columnCount":4}} --><div class="wp-block-group leitvia-grid-lines" style="margin-top:var(--wp--preset--spacing--l)"><!-- wp:paragraph --><p>Coffee</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$content = Block_Edit::apply( $grid, 'p:0', array( 'attributes' => array( 'style' => array( 'spacing' => array( 'blockGap' => 'var:preset|spacing|m' ) ) ) ) );
		$this->assertIsString( $content, is_wp_error( $content ) ? $content->get_error_message() : '' );
		$style = parse_blocks( $content )[0]['attrs']['style'];
		$this->assertSame( 'var:preset|spacing|m', $style['spacing']['blockGap'] );
		$this->assertSame( 'var:preset|spacing|l', $style['spacing']['margin']['top'] );
		$this->assertStringContainsString( 'style="margin-top:var(--wp--preset--spacing--l)"', $content );
		$this->assertWPError( Block_Edit::apply( $grid, 'p:0', array( 'attributes' => array( 'style' => array( 'spacing' => array( 'blockGap' => '3rem' ) ) ) ) ) );
		$this->assertWPError( Block_Edit::apply( $grid, 'p:0', array( 'attributes' => array( 'style' => array( 'color' => array( 'background' => '#000' ) ) ) ) ) );

		$markup = '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Menu</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id    = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$photo = array(
			'block' => 'core/image',
			'image' => array(
				'id'  => $id,
				'alt' => 'Cake',
			),
		);
		$three = Block_Edit::structure(
			$markup,
			'p:0.0',
			array(
				'insert' => array(
					'block'      => 'core/gallery',
					'attributes' => array( 'columns' => 3 ),
					'inner'      => array( $photo, $photo, $photo ),
				),
			)
		);
		$this->assertIsString( $three, is_wp_error( $three ) ? $three->get_error_message() : '' );
		$gallery = parse_blocks( $three )[0]['innerBlocks'][1];
		$this->assertSame( 3, $gallery['attrs']['columns'] );
		$this->assertStringContainsString( 'columns-3', $gallery['innerHTML'] );

		$links = Block_Edit::structure(
			$markup,
			'p:0.0',
			array(
				'insert' => array(
					'block' => 'core/paragraph',
					'text'  => 'Cheese, wine and oil from the range.',
					'links' => array(
						array(
							'text' => 'Cheese',
							'url'  => '/range/cheese/',
						),
						array(
							'text' => 'wine',
							'url'  => '/range/wine/',
						),
					),
				),
			)
		);
		$this->assertIsString( $links, is_wp_error( $links ) ? $links->get_error_message() : '' );
		$this->assertStringContainsString( '<a href="/range/cheese/">Cheese</a>, <a href="/range/wine/">wine</a> and oil', $links );
	}

	/**
	 * An anchor moves from one block to another in one call: the check sees the result of all edits, in any order.
	 */
	public function test_anchor_moves_in_one_call(): void {
		$markup = '<!-- wp:group --><div id="menu" class="wp-block-group"><!-- wp:paragraph --><p>A</p><!-- /wp:paragraph --></div><!-- /wp:group -->'
			. '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>B</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$moved  = \LeitviaStudio\Gateway\Abilities\Build::edit(
			$markup,
			array(
				array(
					'block'  => 'p:1',
					'anchor' => 'menu',
				),
				array(
					'block'  => 'p:0',
					'anchor' => null,
				),
			),
			array()
		);
		$this->assertIsString( $moved, is_wp_error( $moved ) ? $moved->get_error_message() : '' );
		$this->assertMatchesRegularExpression( '#id="menu"[^>]*><!-- wp:paragraph --><p>B</p>#', $moved );
		$this->assertSame( 1, substr_count( $moved, 'id="menu"' ) );
		$twice = \LeitviaStudio\Gateway\Abilities\Build::edit(
			$markup,
			array(
				array(
					'block'  => 'p:1',
					'anchor' => 'menu',
				),
			),
			array()
		);
		$this->assertWPError( $twice );
	}
}
