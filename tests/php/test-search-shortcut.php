<?php
/**
 * Search shortcut: a search field with leitviaShortcut gets the marker, the hidden hint with its toggle and the module.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Blocks\Search_Shortcut;

/**
 * Without the attribute the search stays as core renders it; without scripting nothing of the shortcut shows.
 */
class Test_Search_Shortcut extends WP_UnitTestCase {

	/**
	 * Starts every test with an empty module queue.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_dequeue_script_module( Search_Shortcut::MODULE );
		Search_Shortcut::register_module();
	}

	/**
	 * Enqueued script modules.
	 *
	 * @return array<int, string>
	 */
	private static function queue(): array {
		$queue = ( new ReflectionProperty( WP_Script_Modules::class, 'queue' ) )->getValue( wp_script_modules() );
		return array_values( (array) $queue );
	}

	/**
	 * The attribute is registered, so the editor and agents keep it.
	 */
	public function test_attribute(): void {
		$this->assertSame( 'boolean', WP_Block_Type_Registry::get_instance()->get_registered( 'core/search' )->attributes['leitviaShortcut']['type'] );
	}

	/**
	 * The field gets the marker with the keys, but no aria-keyshortcuts before the module runs; the hint is hidden and
	 * holds the keys and a button that turns them off and on.
	 */
	public function test_marked_field_and_hidden_hint(): void {
		$html  = do_blocks( '<!-- wp:search {"label":"Search documentation","leitviaShortcut":true} /-->' );
		$input = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $input->next_tag( array( 'class_name' => 'wp-block-search__input' ) ) );
		$this->assertSame( 'Control+K Meta+K /', $input->get_attribute( 'data-leitvia-shortcut' ) );
		$this->assertNull( $input->get_attribute( 'aria-keyshortcuts' ) );
		$this->assertStringContainsString( '<p class="leitvia-search-shortcut" hidden><span class="leitvia-search-shortcut__keys">Shortcut: <kbd>/</kbd> or <kbd>Ctrl</kbd>+<kbd>K</kbd></span> <button type="button" class="leitvia-search-shortcut__toggle" data-on="Turn on search shortcuts" data-off="Turn off search shortcuts">Turn off search shortcuts</button></p>', $html );
		$this->assertContains( Search_Shortcut::MODULE, self::queue() );
	}

	/**
	 * A search without the attribute stays as it is and loads nothing.
	 */
	public function test_plain_search_unchanged(): void {
		$html = do_blocks( '<!-- wp:search {"label":"Search"} /-->' );
		$this->assertStringNotContainsString( 'leitvia-search-shortcut', $html );
		$this->assertStringNotContainsString( 'data-leitvia-shortcut', $html );
		$this->assertNotContains( Search_Shortcut::MODULE, self::queue() );
	}
}
