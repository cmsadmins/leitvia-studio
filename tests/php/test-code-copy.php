<?php
/**
 * Code copy: hidden button, live region, module only with code, file name and language as head.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Blocks\Code_Copy;

/**
 * The button exists in the markup but stays hidden until the script module runs.
 */
class Test_Code_Copy extends WP_UnitTestCase {

	/**
	 * Starts every test with an empty module queue.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_dequeue_script_module( Code_Copy::MODULE );
		Code_Copy::register_module();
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
	 * The code block gets a hidden, named button and an empty live region with both messages; terminal style too.
	 */
	public function test_button_is_hidden_and_named(): void {
		foreach ( array( '', ' is-style-terminal' ) as $style ) {
			$html = do_blocks( '<!-- wp:code --><pre class="wp-block-code' . $style . '"><code>npm ci</code></pre><!-- /wp:code -->' );
			$this->assertStringContainsString( '<pre class="wp-block-code' . $style . '"', $html );
			$this->assertStringContainsString( '<button type="button" class="leitvia-code-copy__button" hidden>Copy code</button>', $html );
			$this->assertMatchesRegularExpression( '#<span class="leitvia-code-copy__status" role="status" data-copied="Copied" data-failed="Copy failed, select the code and copy it manually"></span>#', $html );
		}
	}

	/**
	 * A named code block names its button after the visible text; without a name the button keeps its text as name.
	 */
	public function test_named_block_names_its_button(): void {
		$html = do_blocks( '<!-- wp:code {"metadata":{"name":"phone"}} --><pre class="wp-block-code"><code>x</code></pre><!-- /wp:code -->' );
		$this->assertStringContainsString( '<button type="button" class="leitvia-code-copy__button" aria-label="Copy code: phone" hidden>Copy code</button>', $html );
	}

	/**
	 * A group saved as a list keeps its list role; other groups stay as they are.
	 */
	public function test_list_group_gets_list_role(): void {
		$this->assertStringContainsString( '<ul role="list" class="wp-block-group', do_blocks( '<!-- wp:group {"tagName":"ul"} --><ul class="wp-block-group"></ul><!-- /wp:group -->' ) );
		$this->assertStringNotContainsString( 'role=', do_blocks( '<!-- wp:group --><div class="wp-block-group"></div><!-- /wp:group -->' ) );
	}

	/**
	 * Wide code stays wide: the wrapper takes the alignment class.
	 */
	public function test_wrapper_keeps_alignment(): void {
		$html = do_blocks( '<!-- wp:code {"align":"wide"} --><pre class="wp-block-code alignwide"><code>x</code></pre><!-- /wp:code -->' );
		$this->assertStringStartsWith( '<div class="leitvia-code-copy alignwide">', $html );
	}

	/**
	 * The module loads only with a code block on the page.
	 */
	public function test_module_only_with_code(): void {
		do_blocks( '<!-- wp:paragraph --><p>No code.</p><!-- /wp:paragraph -->' );
		$this->assertNotContains( Code_Copy::MODULE, self::queue() );
		do_blocks( '<!-- wp:code --><pre class="wp-block-code"><code>x</code></pre><!-- /wp:code -->' );
		$this->assertContains( Code_Copy::MODULE, self::queue() );
	}

	/**
	 * File name and language show as a head above the code, with the bar of the button in it; without both the
	 * markup stays as before. Both are attributes of core/code, so the editor and agents keep them.
	 */
	public function test_head_with_file_and_language(): void {
		$this->assertArrayHasKey( 'leitviaFile', WP_Block_Type_Registry::get_instance()->get_registered( 'core/code' )->attributes );
		$this->assertArrayHasKey( 'leitviaLanguage', WP_Block_Type_Registry::get_instance()->get_registered( 'core/code' )->attributes );
		$html = do_blocks( '<!-- wp:code {"leitviaFile":"functions.php","leitviaLanguage":"PHP <b>"} --><pre class="wp-block-code"><code>x</code></pre><!-- /wp:code -->' );
		$this->assertStringStartsWith( '<div class="leitvia-code-copy"><div class="leitvia-code-copy__head"><span class="leitvia-code-copy__file">functions.php</span><span class="leitvia-code-copy__language">PHP &lt;b&gt;</span><div class="leitvia-code-copy__bar">', $html );
		$this->assertStringEndsWith( '</div></div><pre class="wp-block-code"><code>x</code></pre></div>', $html );
		$only = do_blocks( '<!-- wp:code {"leitviaLanguage":"Bash"} --><pre class="wp-block-code"><code>x</code></pre><!-- /wp:code -->' );
		$this->assertStringNotContainsString( '__file', $only );
		$this->assertStringContainsString( '<span class="leitvia-code-copy__language">Bash</span>', $only );
		$this->assertStringNotContainsString( '__head', do_blocks( '<!-- wp:code --><pre class="wp-block-code"><code>x</code></pre><!-- /wp:code -->' ) );
	}
}
