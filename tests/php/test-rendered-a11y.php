<?php
/**
 * Accessibility of rendered HTML.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Rendered_A11y;

/**
 * Names of images, links and buttons, labels of form fields and the language of a text.
 */
class Test_Rendered_A11y extends WP_UnitTestCase {

	/**
	 * What has no name, as "kind what".
	 *
	 * @dataProvider provide_html
	 *
	 * @param string   $html     HTML.
	 * @param string[] $expected Findings.
	 */
	public function test_unnamed( string $html, array $expected ): void {
		$this->assertSame( $expected, array_map( static fn( array $found ): string => trim( $found['kind'] . ' ' . $found['what'] ), ( new Rendered_A11y( $html ) )->unnamed() ) );
	}

	/**
	 * HTML and what has no name in it.
	 *
	 * @return array<string, array{0: string, 1: list<string>}>
	 */
	public static function provide_html(): array {
		return array(
			'images'                 => array( '<img src="/u/a.jpg?x=1"><img src="b.jpg" alt=""><img alt src="c.jpg"><img src="d.jpg" role="presentation">', array( 'image a.jpg' ) ),
			'links by text and alt'  => array( '<a href="/a">Text</a><a href="/b"><img src="x.jpg" alt="Shop"></a><a href="/c"><img src="x.jpg" alt=""></a><a href="/d">&nbsp;</a><a name="x"></a>', array( 'link /c', 'link /d' ) ),
			'title of an svg'        => array( '<a href="/a"><svg><path d=""/><title>Home</title></svg></a><a href="/b"><svg aria-hidden="true"><title>Home</title></svg></a>', array( 'link /b' ) ),
			'icon font'              => array( '<a href="/a">' . "\u{F09A}" . '</a><a href="/b"><i class="fa"></i></a><a href="/c"><i class="fa"></i><span class="screen-reader-text">Facebook</span></a>', array( 'link /a', 'link /b' ) ),
			'aria'                   => array( '<a href="/a" aria-label="Shop"></a><a href="/b" aria-labelledby="t"></a><b id="t" hidden>Shop</b><button title="Close"></button>', array() ),
			'aria-labelledby gone'   => array( '<a href="/a" aria-labelledby="in-another-part"></a>', array() ),
			'name set by a script'   => array( '<button data-wp-text="state.label"></button><button data-wp-bind--aria-label="state.label"></button>', array() ),
			'buttons'                => array( '<button name="go"></button><input type="submit"><input type="button" name="b"><span role="button" id="s"></span><button>Go</button><label for="on">Newsletter</label><button id="on" role="switch"></button>', array( 'button go', 'button b', 'button s' ) ),
			'not reached'            => array( '<div aria-hidden="true"><button></button><img src="a.png"></div><p style="display: none"><input name="trap"></p><noscript><img src="b.png"></noscript><button hidden></button>', array() ),
			'fields with a label'    => array( '<label for="a">Mail</label><input id="a"><label>Name <input name="n"></label><input aria-label="Search" name="s"><input type="hidden" name="h"><input tabindex="-1" name="trap">', array() ),
			'fields without a label' => array( '<input name="q" placeholder="Search"><label><select name="s"><option>One</option></select></label><textarea name="t"></textarea><input type="checkbox" id="c"><label for="c"></label>', array( 'field q', 'field s', 'field t', 'field c' ) ),
			'broken HTML'            => array( '<p>open<a href="/a"><span>Text</a><textarea name="t">', array() ),
		);
	}

	/**
	 * The source is the class of the element, else of the nearest one around it.
	 */
	public function test_source(): void {
		$found = ( new Rendered_A11y( '<form class="old-form wide"><p><input name="q"></p><button class="old-form__send"></button></form><img src="a.png">' ) )->unnamed();
		$this->assertSame( array( 'old-form', 'old-form__send', '' ), array_column( $found, 'source' ) );
	}

	/**
	 * The language a text reads as counts against the one named around it; short texts, quotes and languages without a
	 * word list are left alone.
	 */
	public function test_languages(): void {
		$de    = str_repeat( 'Wir sind für Sie da und die Werkstatt ist mit der S-Bahn gut zu erreichen. ', 8 );
		$en    = str_repeat( 'We are here for you and the workshop is easy to reach with your bike. ', 8 );
		$found = static fn( string $html, string $language ): array => ( new Rendered_A11y( $html ) )->languages( $language );
		$this->assertSame( array( 'en' => 'de' ), $found( "<p>{$de}</p>", 'en_US' ) );
		$this->assertSame( array( 'de' => 'en' ), $found( "<p>{$en}</p>", 'de-DE' ) );
		$this->assertSame( array(), $found( "<p>{$de}</p>", 'de_DE_formal' ) );
		$this->assertSame( array(), $found( "<main lang=\"de\"><p>{$de}</p><div lang=\"en\">{$en}</div></main>", 'fr_FR' ) );
		$this->assertSame( array( 'en' => 'de' ), $found( "<p>{$de}</p><section lang=\"en-GB\">{$de}</section>", 'de_DE' ) );
		$this->assertSame( array(), $found( "<p>{$de}</p><p>{$en}</p>", 'de_DE' ), 'a page in two languages' );
		$this->assertSame( array(), $found( "<p>{$de}</p>", 'fi' ) );
		$this->assertSame( array(), $found( "<pre><code><span>{$en}</span></code></pre>", 'de_DE' ), 'code' );
		$this->assertSame( array(), $found( '<p>Wir sind für Sie da und die Werkstatt ist offen.</p>', 'en_US' ) );
	}
}
