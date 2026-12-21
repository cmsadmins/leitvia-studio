<?php
/**
 * Blocks shown only to visitors who are logged in, or only to those who are not.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio;

defined( 'ABSPATH' ) || exit;

/**
 * The attribute leitviaVisibility of a button, a row of buttons, a group, a paragraph or a menu link: logged-in shows
 * the block only to visitors who are logged in, logged-out only to the others, such as "Log in" next to "Dashboard"
 * in the header. The attribute lives in the block comment; the page leaves the block out on the server, so a page
 * cache must not serve logged-in visitors (the usual setting of caching plugins).
 */
final class Visibility {

	public const ATTRIBUTE = 'leitviaVisibility';

	public const STATES = array( 'logged-in', 'logged-out' );

	public const BLOCKS = array( 'core/buttons', 'core/button', 'core/group', 'core/paragraph', 'core/navigation-link', 'core/navigation-submenu' );

	/**
	 * Registers the attribute on the blocks of BLOCKS, so the editor keeps it and agents may set it. Runs on
	 * register_block_type_args.
	 *
	 * @param array<string, mixed> $args Arguments of the block type.
	 * @param string               $name Block name.
	 * @return array<string, mixed>
	 */
	public static function args( $args, $name ) {
		if ( in_array( $name, self::BLOCKS, true ) ) {
			$args['attributes']                    = (array) ( $args['attributes'] ?? array() );
			$args['attributes'][ self::ATTRIBUTE ] = array(
				'type' => 'string',
				'enum' => self::STATES,
			);
		}
		return $args;
	}

	/**
	 * Leaves a block out whose visibility does not match the visitor. Runs on render_block.
	 *
	 * @param string               $content Rendered block.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function render( $content, $block ): string {
		$state = $block['attrs'][ self::ATTRIBUTE ] ?? '';
		if ( ( 'logged-in' === $state && ! is_user_logged_in() ) || ( 'logged-out' === $state && is_user_logged_in() ) ) {
			return '';
		}
		return (string) $content;
	}
}
