<?php
/**
 * The menu of a navigation overlay gets the ref of the menu that opens it.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Overlay_Menu;

/**
 * Overlay_Menu on render_block_data.
 */
class Test_Overlay_Menu extends WP_UnitTestCase {

	/**
	 * A menu of the overlay part without ref and links takes the ref of the opening menu; one with a ref or links keeps
	 * what it has; a menu outside an overlay part stays as it is.
	 */
	public function test_overlay_menu_inherits_ref(): void {
		$nav     = static fn( array $attrs, array $inner = array() ): array => array(
			'blockName'   => 'core/navigation',
			'attrs'       => $attrs,
			'innerBlocks' => $inner,
		);
		$overlay = array( '_isWithinOverlayTemplatePart' => true );
		Overlay_Menu::inherit( $nav( array( 'overlay' => 'navigation-overlay' ) ) );
		$this->assertArrayNotHasKey( 'ref', Overlay_Menu::inherit( $nav( $overlay ) )['attrs'], 'an opening menu without ref hands on nothing' );

		Overlay_Menu::inherit( $nav( array( 'ref' => 42, 'overlay' => 'navigation-overlay' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One block.
		$this->assertSame( 42, Overlay_Menu::inherit( $nav( $overlay ) )['attrs']['ref'] );
		$this->assertSame( 7, Overlay_Menu::inherit( $nav( array( 'ref' => 7 ) + $overlay ) )['attrs']['ref'] );
		$this->assertArrayNotHasKey( 'ref', Overlay_Menu::inherit( $nav( $overlay, array( array( 'blockName' => 'core/navigation-link' ) ) ) )['attrs'] );
		$this->assertArrayNotHasKey( 'ref', Overlay_Menu::inherit( $nav( array() ) )['attrs'], 'a menu outside an overlay part' );
	}

	/**
	 * An opening menu without ref hands its own links to the menu of the overlay part, such as the text links of the app
	 * header, also when the part holds a menu with a ref; the next opening menu with a ref hands on the ref again.
	 */
	public function test_overlay_menu_inherits_links(): void {
		$link    = array(
			'blockName' => 'core/navigation-link',
			'attrs'     => array(
				'label' => 'Docs',
				'url'   => '/docs/',
			),
		);
		$overlay = array(
			'blockName'   => 'core/navigation',
			'attrs'       => array( '_isWithinOverlayTemplatePart' => true ),
			'innerBlocks' => array(),
		);
		Overlay_Menu::inherit(
			array(
				'blockName'   => 'core/navigation',
				'attrs'       => array( 'overlay' => 'navigation-overlay' ),
				'innerBlocks' => array( $link ),
			)
		);
		$menu = Overlay_Menu::inherit( $overlay );
		$this->assertSame( array( $link ), $menu['innerBlocks'] );
		$this->assertSame( array( null ), $menu['innerContent'] );
		$this->assertArrayNotHasKey( 'ref', $menu['attrs'] );
		// The part as the site editor saves it, with the ref of the site menu: the links of the app header still win.
		$saved = Overlay_Menu::inherit( array( 'attrs' => array( 'ref' => 2526 ) + $overlay['attrs'] ) + $overlay );
		$this->assertSame( array( $link ), $saved['innerBlocks'] );
		$this->assertArrayNotHasKey( 'ref', $saved['attrs'] );

		Overlay_Menu::inherit(
			array(
				'blockName'   => 'core/navigation',
				'attrs'       => array(
					'ref'     => 42,
					'overlay' => 'navigation-overlay',
				),
				'innerBlocks' => array(),
			)
		);
		$menu = Overlay_Menu::inherit( $overlay );
		$this->assertSame( 42, $menu['attrs']['ref'] );
		$this->assertSame( array(), $menu['innerBlocks'] );
	}
}
