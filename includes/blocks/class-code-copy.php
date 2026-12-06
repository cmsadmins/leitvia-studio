<?php
/**
 * Code copy: a "Copy code" button for core/code, shown once the script module runs, and a head with file name and
 * language.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Wraps the code block with a hidden button and a live region. The script module @leitvia/code-copy loads only on
 * pages with a code block, shows the button and copies the text of <code>. Without scripting nothing changes for the
 * visitor: no button, the code stays selectable. The wrapper takes over the alignment class, so wide code stays wide.
 * A code block with a file name or language (attributes leitviaFile and leitviaLanguage) gets a head above the code
 * that shows them and holds the bar of the button.
 */
final class Code_Copy {

	public const MODULE = '@leitvia/code-copy';

	/**
	 * Registers the script module. Runs on init.
	 */
	public static function register_module(): void {
		$asset_file = dirname( LEITVIA_STUDIO_FILE ) . '/build/code-copy/view.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;
		wp_register_script_module( self::MODULE, plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'build/code-copy/view.js', $asset['dependencies'], $asset['version'] );
		wp_register_style( 'leitvia-code-copy', plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'assets/code-copy.css', array(), LEITVIA_STUDIO_VERSION );
		// With its path core can print it inside the document instead of a blocking link.
		wp_style_add_data( 'leitvia-code-copy', 'path', dirname( LEITVIA_STUDIO_FILE ) . '/assets/code-copy.css' );
	}

	/**
	 * Adds the attributes leitviaFile and leitviaLanguage to core/code. Runs on register_block_type_args.
	 *
	 * @param array<string, mixed> $args Block type arguments.
	 * @param string               $name Block name.
	 * @return array<string, mixed>
	 */
	public static function block_args( array $args, string $name ): array {
		if ( 'core/code' === $name ) {
			$args['attributes'] = (array) ( $args['attributes'] ?? array() ) + array(
				'leitviaFile'     => array(
					'type'        => 'string',
					'description' => 'File name shown in the head above the code, for example functions.php; empty for none.',
				),
				'leitviaLanguage' => array(
					'type'        => 'string',
					'description' => 'Language shown in the head above the code, for example PHP or Bash; empty for none.',
				),
			);
		}
		return $args;
	}

	/**
	 * Runs on render_block_core/code. A code block with a name (metadata.name, "Rename" in the editor) gives its button
	 * that name after the visible text, so a page with many code blocks has one distinct button name per block and the
	 * name still starts with the visible label (WCAG 2.5.3).
	 *
	 * @param string               $content Rendered block HTML.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function render( string $content, array $block = array() ): string {
		$tags = new \WP_HTML_Tag_Processor( $content );
		if ( is_admin() || ! $tags->next_tag( array( 'tag_name' => 'pre' ) ) ) {
			return $content;
		}
		preg_match( '/\balign(?:wide|full)\b/', (string) $tags->get_attribute( 'class' ), $align );
		wp_enqueue_script_module( self::MODULE );
		wp_enqueue_style( 'leitvia-code-copy' );
		$name = trim( (string) ( $block['attrs']['metadata']['name'] ?? '' ) );
		$bar  = sprintf(
			'<div class="leitvia-code-copy__bar"><span class="leitvia-code-copy__status" role="status" data-copied="%1$s" data-failed="%2$s"></span><button type="button" class="leitvia-code-copy__button"%4$s hidden>%3$s</button></div>',
			esc_attr__( 'Copied', 'leitvia-studio' ),
			esc_attr__( 'Copy failed, select the code and copy it manually', 'leitvia-studio' ),
			esc_html__( 'Copy code', 'leitvia-studio' ),
			/* translators: %s: name of the code block, such as the icon the code inserts. */
			'' === $name ? '' : sprintf( ' aria-label="%s"', esc_attr( sprintf( __( 'Copy code: %s', 'leitvia-studio' ), $name ) ) )
		);
		$head = '';
		foreach ( array(
			'file'     => 'leitviaFile',
			'language' => 'leitviaLanguage',
		) as $part => $attribute ) {
			$text  = trim( (string) ( $block['attrs'][ $attribute ] ?? '' ) );
			$head .= '' === $text ? '' : '<span class="leitvia-code-copy__' . $part . '">' . esc_html( $text ) . '</span>';
		}
		// With a head the bar sits in it, beside file and language, instead of over the first line of the code.
		return sprintf(
			'<div class="%1$s">%2$s</div>',
			esc_attr( trim( 'leitvia-code-copy ' . ( $align[0] ?? '' ) ) ),
			'' === $head ? $content . $bar : '<div class="leitvia-code-copy__head">' . $head . $bar . '</div>' . $content
		);
	}
}
