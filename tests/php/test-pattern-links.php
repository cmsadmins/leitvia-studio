<?php
/**
 * Root-relative links of patterns on a site below a path (an installation in a folder, a demo under /saas/).
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Abilities\Build;
use LeitviaStudio\Gateway\Abilities\Read_Design;
use LeitviaStudio\Gateway\Block_Edit;

/**
 * Block_Edit::links() gives root-relative links the path of the site once, like Block_Edit::url() for one link; patterns
 * taken from the registry into a page (Build::pattern()) and returned by get-pattern carry the fixed links.
 */
class Test_Pattern_Links extends WP_UnitTestCase {

	private const SLUG = 'leitvia-test/links';

	/**
	 * Markup with every kind of link.
	 */
	private const HTML = '<!-- wp:paragraph --><p><a href="/incident/feed/">a</a><a href="/saas/x/">b</a><a href="//cdn.example.com/x">c</a><a href="https://example.com/y">d</a><a href="/">e</a><a href="/saas">f</a><a href="/saas?x=1">g</a><a href="/saas#a">h</a><a href="/saasy/">i</a></p><!-- /wp:paragraph -->';

	/**
	 * The markup on a site below /saas.
	 */
	private const FIXED = '<!-- wp:paragraph --><p><a href="/saas/incident/feed/">a</a><a href="/saas/x/">b</a><a href="//cdn.example.com/x">c</a><a href="https://example.com/y">d</a><a href="/saas/">e</a><a href="/saas">f</a><a href="/saas?x=1">g</a><a href="/saas#a">h</a><a href="/saas/saasy/">i</a></p><!-- /wp:paragraph -->';

	/**
	 * Home URL before the test.
	 *
	 * @var string
	 */
	private string $home = '';

	/**
	 * A pattern with the links, offered for pages so get-pattern knows it.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->home = (string) get_option( 'home' );
		register_block_pattern(
			self::SLUG,
			array(
				'title'         => 'Links',
				'content'       => self::HTML,
				'templateTypes' => array( 'page' ),
			)
		);
	}

	/**
	 * Removes the pattern and puts the home URL back.
	 */
	public function tear_down(): void {
		unregister_block_pattern( self::SLUG );
		update_option( 'home', $this->home );
		parent::tear_down();
	}

	/**
	 * At the root of the domain nothing changes; below /saas every root-relative link gets the path once, and links of
	 * the path itself with a query or fragment stay, as url() keeps them.
	 */
	public function test_links_get_the_path_of_the_site(): void {
		$this->assertSame( self::HTML, Block_Edit::links( self::HTML ) );
		add_filter( 'option_home', static fn(): string => 'http://example.org/saas', 11 ); // After _config_wp_home(): WP_HOME is set in wp-env.
		$this->assertSame( self::FIXED, Block_Edit::links( self::HTML ) );
		$this->assertSame( self::FIXED, Block_Edit::links( self::FIXED ) );
		foreach ( array( '/saas?x=1', '/saas#a', '/saas', '/saas/x/' ) as $url ) {
			$this->assertSame( $url, Block_Edit::url( $url ), $url );
		}
		$this->assertSame( '/saas/saasy/', Block_Edit::url( '/saasy/' ) );
	}

	/**
	 * The builder compose-page and the others take the pattern with fixed links.
	 */
	public function test_build_pattern_fixes_links(): void {
		add_filter( 'option_home', static fn(): string => 'http://example.org/saas', 11 ); // After _config_wp_home(): WP_HOME is set in wp-env.
		$this->assertSame( self::FIXED, Build::pattern( self::SLUG )['content'] );
	}

	/**
	 * The ability get-pattern returns the markup an agent copies with fixed links.
	 */
	public function test_get_pattern_fixes_links(): void {
		add_filter( 'option_home', static fn(): string => 'http://example.org/saas', 11 ); // After _config_wp_home(): WP_HOME is set in wp-env.
		$this->assertSame( self::FIXED, Read_Design::pattern( self::SLUG, 'full' )['content'] );
	}
}
