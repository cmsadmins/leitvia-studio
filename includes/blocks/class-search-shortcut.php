<?php
/**
 * Search shortcut: / and Ctrl+K (Cmd+K) focus a search field, such as the one beside a documentation.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * A core/search with the attribute leitviaShortcut gets the marker data-leitvia-shortcut on its field and a hidden hint
 * after it with the keys and a button that turns them off and on (WCAG 2.1.4, the choice stays in the browser). The
 * script module @leitvia/search-shortcut shows the hint and, outside of form fields, focuses the field on / or Ctrl+K,
 * opening the disclosures around it. No dialog and no index in the browser: the field sends the search of the site.
 * Without scripting nothing changes.
 */
final class Search_Shortcut {

	public const MODULE = '@leitvia/search-shortcut';

	/**
	 * Keys of the shortcut in the notation of aria-keyshortcuts, which the module sets while they are on.
	 */
	public const KEYS = 'Control+K Meta+K /';

	/**
	 * Registers the script module and its style. Runs on init.
	 */
	public static function register_module(): void {
		$asset_file = dirname( LEITVIA_STUDIO_FILE ) . '/build/search-shortcut/view.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;
		wp_register_script_module( self::MODULE, plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'build/search-shortcut/view.js', $asset['dependencies'], $asset['version'] );
		wp_register_style( 'leitvia-search-shortcut', plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'assets/search-shortcut.css', array(), LEITVIA_STUDIO_VERSION );
		wp_style_add_data( 'leitvia-search-shortcut', 'path', dirname( LEITVIA_STUDIO_FILE ) . '/assets/search-shortcut.css' );
	}

	/**
	 * Adds the attribute leitviaShortcut to core/search. Runs on register_block_type_args.
	 *
	 * @param array<string, mixed> $args Block type arguments.
	 * @param string               $name Block name.
	 * @return array<string, mixed>
	 */
	public static function block_args( array $args, string $name ): array {
		if ( 'core/search' === $name ) {
			$args['attributes']                    = (array) ( $args['attributes'] ?? array() );
			$args['attributes']['leitviaShortcut'] = array(
				'type'        => 'boolean',
				'description' => 'True: / and Ctrl+K (Cmd+K) focus this field from anywhere outside a form field, with a hint below it whose button turns the keys off. For the one main search of a page, such as the search beside a documentation.',
			);
		}
		return $args;
	}

	/**
	 * Marks the field and adds the hint. Runs on render_block_core/search.
	 *
	 * @param string               $content Rendered block HTML.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function render( string $content, array $block = array() ): string {
		if ( is_admin() || empty( $block['attrs']['leitviaShortcut'] ) ) {
			return $content;
		}
		$tags = new \WP_HTML_Tag_Processor( $content );
		if ( ! $tags->next_tag( array( 'class_name' => 'wp-block-search__input' ) ) ) {
			return $content;
		}
		$tags->set_attribute( 'data-leitvia-shortcut', self::KEYS );
		wp_enqueue_script_module( self::MODULE );
		wp_enqueue_style( 'leitvia-search-shortcut' );
		$off = __( 'Turn off search shortcuts', 'leitvia-studio' );
		return $tags->get_updated_html() . sprintf(
			'<p class="leitvia-search-shortcut" hidden><span class="leitvia-search-shortcut__keys">%1$s</span> <button type="button" class="leitvia-search-shortcut__toggle" data-on="%2$s" data-off="%3$s">%4$s</button></p>',
			/* translators: 1: the key /, 2: the keys Ctrl and K */
			sprintf( esc_html__( 'Shortcut: %1$s or %2$s', 'leitvia-studio' ), '<kbd>/</kbd>', '<kbd>Ctrl</kbd>+<kbd>K</kbd>' ),
			esc_attr__( 'Turn on search shortcuts', 'leitvia-studio' ),
			esc_attr( $off ),
			esc_html( $off )
		);
	}
}
