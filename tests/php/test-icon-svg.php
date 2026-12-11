<?php
/**
 * Icons of the filter leitvia_studio_icons are cleaned on the server before the editor or the page prints them.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Blocks\Icon;

/**
 * Icon::clean() keeps the shapes and attributes of Icon::allowed_svg(); scripts, event attributes, styles and links
 * to other files go, both in the markup of the page and in window.leitviaStudioIcons of the editor picker.
 */
class Test_Icon_Svg extends WP_UnitTestCase {

	/**
	 * Removes the icons of the test.
	 */
	public function tear_down(): void {
		remove_all_filters( 'leitvia_studio_icons' );
		Icon::flush();
		parent::tear_down();
	}

	/**
	 * Script, event attributes, style, foreign elements and outside references are stripped; the shapes stay.
	 */
	public function test_script_and_on_attributes_are_stripped(): void {
		$dirty = '<script>alert(1)</script><style>path{fill:red}</style>'
			. '<path d="M1 1h2" onclick="alert(1)" onload="alert(2)" style="fill:red"/>'
			. '<foreignObject><div onmouseover="alert(3)">x</div></foreignObject>'
			. '<a href="javascript:alert(4)"><circle cx="12" cy="12" r="3"/></a>'
			. '<defs><path id="d" d="M0 0h1"/></defs><use href="#d"/><use href="https://evil.example/x.svg#a"/><use xlink:href="data:image/svg+xml;base64,AAAA"/>';
		add_filter( 'leitvia_studio_icons', static fn( array $set ): array => $set + array( 'brand-dirty' => array( 'svg' => $dirty ) ) );
		Icon::flush();

		$svg = Icon::custom()['brand-dirty']['svg'];
		foreach ( array( '<script', 'alert', '<style', 'onclick', 'onload', 'onmouseover', 'style=', 'foreignObject', '<div', '<a ', 'javascript:', 'evil.example', 'data:' ) as $needle ) {
			$this->assertStringNotContainsStringIgnoringCase( $needle, $svg, $needle );
		}
		$this->assertStringContainsString( '<path d="M1 1h2"/>', $svg );
		$this->assertStringContainsString( '<circle cx="12" cy="12" r="3"/>', $svg );
		$this->assertStringContainsString( '<defs><path id="d" d="M0 0h1"/></defs><use href="#d"/>', $svg );

		// The page prints the cleaned markup too.
		$this->assertStringNotContainsString( 'onclick', Icon::svg( 'brand-dirty' ) );
	}

	/**
	 * Clean markup of an add-on passes unchanged, attributes, colors and self-closing tags included.
	 */
	public function test_clean_markup_stays_as_it_is(): void {
		$clean = '<g transform="translate(2 2)"><path d="M4 4h16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="12" cy="12" r="3" fill="var(--leitvia-icon-accent, var(--wp--preset--color--accent))" stroke="none"/></g><polygon points="1 1 5 5 9 1" fill-rule="evenodd"/>';
		$this->assertSame( $clean, Icon::clean( $clean ) );
	}

	/**
	 * A two-tone icon stored while KSES of WordPress 7.2 dropped the slashes (shapes as open tags, sorted attributes,
	 * gradient names in lowercase) comes out with every shape closed again, so the lines draw next to the accent.
	 */
	public function test_icon_stored_without_slashes_is_repaired(): void {
		$broken = '<g transform="translate(2 2)"><path d="M4 4h16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" fill="var(--leitvia-icon-accent)" r="3"><rect height="4" width="4" x="1" y="1"></rect></g><defs><lineargradient id="g"><stop offset="0"></lineargradient></defs>';
		$this->assertSame(
			'<g transform="translate(2 2)"><path d="M4 4h16" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" fill="var(--leitvia-icon-accent)" r="3"/><rect height="4" width="4" x="1" y="1"/></g><defs><linearGradient id="g"><stop offset="0"/></linearGradient></defs>',
			Icon::clean( $broken )
		);
		$processor = new WP_HTML_Tag_Processor( '<svg>' . Icon::clean( $broken ) . '</svg>' );
		$closed    = 0;
		while ( $processor->next_tag() ) {
			$closed += in_array( $processor->get_tag(), array( 'PATH', 'CIRCLE', 'RECT', 'STOP' ), true ) && $processor->has_self_closing_flag() ? 1 : 0;
		}
		$this->assertSame( 4, $closed );
	}

	/**
	 * Gradients, clip paths, masks and symbols stay with their local references; url() to another file goes.
	 */
	public function test_gradient_icon_keeps_its_parts(): void {
		$gradient = '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1" gradientUnits="objectBoundingBox" gradientTransform="rotate(45)"><stop offset="0" stop-color="#000" stop-opacity="1"/><stop offset="1" stop-color="#fff"/></linearGradient><radialGradient id="r" cx="12" cy="12" r="6"><stop offset="0"/></radialGradient><clipPath id="c"><rect width="10" height="10"/></clipPath><mask id="m"><rect width="24" height="24" fill="#fff"/></mask><symbol id="s"><path d="M1 1h2"/></symbol></defs><path d="M2 2h20" fill="url(#g)" clip-path="url(#c)" mask="url(#m)"/><use href="#s"/>';
		$this->assertSame( $gradient, Icon::clean( $gradient ) );
		$this->assertSame( '<path d="M1 1h2"/>', Icon::clean( '<path d="M1 1h2" fill="url(https://evil.example/x.svg#g)" mask="url(data:image/svg+xml,x)"/>' ) );
	}

	/**
	 * Markup that holds nothing allowed is dropped like an empty entry.
	 */
	public function test_icon_without_allowed_shapes_is_dropped(): void {
		add_filter( 'leitvia_studio_icons', static fn( array $set ): array => $set + array( 'brand-script' => array( 'svg' => '<script>alert(1)</script>' ) ) );
		Icon::flush();
		$this->assertArrayNotHasKey( 'brand-script', Icon::custom() );
	}
}
