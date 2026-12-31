<?php
/**
 * Mega menu: a navigation item that opens a template part as its panel.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Renders leitvia/mega-menu and registers the template part area mega-menu for its panels.
 *
 * What core 7.1.3 does, checked on the system before building this:
 * - core/navigation lists its children in allowedBlocks. A block that names core/navigation in `parent` is allowed
 *   too (the editor accepts a block when either list allows it). On the front end the navigation puts every child
 *   that renders an <li> into its list, so this block renders an <li> itself.
 * - Submenus with submenuVisibility "click" are buttons bound to state.isSubmenuOpen of the store core/navigation.
 *   Escape closes an open submenu and returns focus to its toggle; the store is locked, so other code cannot reuse it.
 * - In the overlay (overlayMenu "mobile" or "always", core/navigation-overlay-close in custom overlays) the getter
 *   isSubmenuOpen is true for every submenu while the overlay is open, and core's CSS shows every submenu and hides
 *   the chevrons. A long menu becomes one flat list in which group labels read like links. view.js makes those
 *   submenus collapsible in navigations that hold a mega menu or are too long to scan (collapsible_overlay()) and
 *   leaves everything outside the overlay to core.
 */
final class Mega_Menu {

	/**
	 * Prefix of new panels: update-template-part creates a part named mega-menu-<name> in the area mega-menu.
	 */
	public const PANEL_PREFIX = 'mega-menu-';

	/**
	 * Core navigation blocks that get the attribute leitviaIcon.
	 */
	public const ICON_BLOCKS = array( 'core/navigation-link', 'core/navigation-submenu' );

	/**
	 * Adds the area mega-menu. Runs on default_wp_template_part_areas.
	 *
	 * @param array<int, array<string, string>> $areas Template part areas.
	 * @return array<int, array<string, string>>
	 */
	public static function areas( array $areas ): array {
		$areas[] = array(
			'area'        => 'mega-menu',
			'label'       => _x( 'Mega menu', 'template part area', 'leitvia-studio' ),
			'description' => __( 'Panels of mega menu items in the navigation: columns with headings and links, designed in the Site Editor.', 'leitvia-studio' ),
			'icon'        => 'layout',
			'area_tag'    => 'div',
		);
		return $areas;
	}

	/**
	 * Gives the block its render callback. Runs on register_block_type_args.
	 *
	 * @param array<string, mixed> $args Block type arguments.
	 * @param string               $name Block name.
	 * @return array<string, mixed>
	 */
	public static function block_args( array $args, string $name ): array {
		if ( 'leitvia/mega-menu' === $name ) {
			$args['render_callback'] = array( self::class, 'render' );
		}
		return $args;
	}

	/**
	 * Without the template part the item is only the link. With it, the panel follows in the HTML, so search engines,
	 * crawlers and visitors without JavaScript reach every link: until view.js runs (it sets data-ready on the item),
	 * the stylesheet shows the panel while the focus or the pointer is in the item, and Tab walks from the link into it.
	 * The button stays hidden until view.js runs. An icon (attribute icon, a name of the icon set) or a small image
	 * (attribute imageId, an image of the media library such as a product word mark, in place of the icon) stands
	 * before the text. Beside a text both are decorative; an image without a text is the whole label, so its alt text
	 * (else the title of the image) names the link. A template part that renders nothing to see opens no panel: the
	 * item stays a plain link, never an empty disclosure.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public static function render( array $attributes ): string {
		$label       = (string) ( $attributes['label'] ?? '' );
		$url         = (string) ( $attributes['url'] ?? '' );
		$slug        = sanitize_title( (string) ( $attributes['slug'] ?? '' ) );
		$description = (string) ( $attributes['description'] ?? '' );
		$image       = self::image( (int) ( $attributes['imageId'] ?? 0 ), '' === trim( $label ) );
		$icon        = '' === $image['html'] ? self::icon( (string) ( $attributes['icon'] ?? '' ) ) : $image['html'];
		$name        = '' === trim( $label ) ? $image['name'] : $label;
		$text        = $icon . ( '' === trim( $label ) ? '' : '<span class="wp-block-navigation-item__label">' . esc_html( $label ) . '</span>' )
			. ( '' === $description ? '' : '<span class="wp-block-navigation-item__description">' . esc_html( $description ) . '</span>' );
		$html        = '' === $url
			? '<span class="wp-block-navigation-item__content">' . $text . '</span>'
			: '<a class="wp-block-navigation-item__content" href="' . esc_url( $url ) . '">' . $text . '</a>';

		$part  = '' === $slug ? null : get_block_template( get_stylesheet() . '//' . $slug, 'wp_template_part' );
		$panel = $part ? do_blocks(
			get_comment_delimited_block_content(
				'core/template-part',
				array(
					'slug'  => $slug,
					'theme' => get_stylesheet(),
				),
				''
			)
		) : '';
		if ( '' !== trim( wp_strip_all_tags( $panel ) ) || preg_match( '#<(?:img|svg|input|select|textarea|button)\b#i', $panel ) ) {
			$id    = wp_unique_id( 'leitvia-mega-menu-' );
			$html .= sprintf(
				'<button type="button" class="wp-block-leitvia-mega-menu__toggle" aria-expanded="false" aria-controls="%1$s" aria-label="%2$s" hidden><svg viewBox="0 0 12 12" aria-hidden="true" focusable="false"><path d="M1.5 4L6 8l4.5-4" stroke-width="1.5"></path></svg></button><div id="%1$s" class="wp-block-leitvia-mega-menu__panel" data-column-label="%4$s">%3$s</div>',
				esc_attr( $id ),
				/* translators: %s: Menu item text. */
				esc_attr( sprintf( __( '%s submenu', 'leitvia-studio' ), wp_strip_all_tags( $name ) ) ),
				$panel,
				/* translators: %s: Text of a column head in a mega menu panel. */
				esc_attr( __( '%s column', 'leitvia-studio' ) )
			);
		}
		return '<li ' . get_block_wrapper_attributes( array( 'class' => 'wp-block-navigation-item' ) ) . '>' . $html . '</li>';
	}

	/**
	 * A small image of the media library for a menu item, in place of its icon. Beside a text it is decorative (empty
	 * alt), since the text names the link. Without a text it is the whole label: its alt text, else the title of the
	 * image, names the link. Loads the stylesheet of the block, which sizes it next to the text.
	 *
	 * @param int  $id    Attachment ID, 0 for none.
	 * @param bool $label Whether the image is the whole label (the item has no text).
	 * @return array{html: string, name: string} Image markup ('' for none or no image) and the accessible name.
	 */
	public static function image( int $id, bool $label ): array {
		if ( $id <= 0 || ! wp_attachment_is_image( $id ) ) {
			return array(
				'html' => '',
				'name' => '',
			);
		}
		$alt  = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$name = '' === $alt ? trim( wp_strip_all_tags( get_the_title( $id ) ) ) : $alt;
		$html = wp_get_attachment_image(
			$id,
			'medium',
			false,
			array(
				'class'    => 'leitvia-menu-image',
				'alt'      => $label ? $name : '',
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		);
		if ( '' !== $html ) {
			wp_enqueue_style( 'leitvia-mega-menu-style' );
		}
		return array(
			'html' => $html,
			'name' => $name,
		);
	}

	/**
	 * Decorative SVG of an icon of the set (Icon::svg()) for a menu item, '' for none or an unknown name. Loads the
	 * stylesheet of the block, which sizes it next to the text and colours it in the accent role.
	 *
	 * @param string $name Icon name.
	 */
	public static function icon( string $name ): string {
		$svg = '' === $name ? '' : Icon::svg( $name );
		if ( '' !== $svg ) {
			wp_enqueue_style( 'leitvia-mega-menu-style' );
		}
		return $svg;
	}

	/**
	 * Adds the attribute leitviaIcon to navigation links and submenus. Runs on register_block_type_args.
	 *
	 * @param array<string, mixed> $args Block type arguments.
	 * @param string               $name Block name.
	 * @return array<string, mixed>
	 */
	public static function link_args( array $args, string $name ): array {
		if ( in_array( $name, self::ICON_BLOCKS, true ) ) {
			$args['attributes']                = (array) ( $args['attributes'] ?? array() );
			$args['attributes']['leitviaIcon'] = array(
				'type'        => 'string',
				'description' => 'Name of an icon of the set (enum of the attribute icon of leitvia/icon in leitvia/list-blocks) shown before the text, decorative; at most one per item.',
			);
		}
		if ( 'core/navigation' === $name ) {
			$args['attributes']                    = (array) ( $args['attributes'] ?? array() );
			$args['attributes']['leitviaMenuText'] = array(
				'type'        => 'string',
				'description' => 'Word on the menu button in place of the word Menu of core, with hasIcon false; edit text of leitvia/update-block.',
			);
			$args['attributes']['leitviaMenuIcon'] = array(
				'type'        => 'string',
				'enum'        => array( 'menu-search' ),
				'description' => 'Icon on the menu button in place of the lines of core: menu-search shows lines and a magnifier, for a menu that opens with a search field. Not with hasIcon false.',
			);
		}
		return $args;
	}

	/**
	 * Lines and a magnifier in one icon of 24 px, in the stroke width of the menu icon of core. The group turns off the
	 * fill the stylesheet of core gives the svg.
	 */
	private const MENU_SEARCH = '<svg width="24" height="24" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><g fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 5.75h17M2 12h5M2 18.25h5"></path><circle cx="14" cy="14" r="4.5"></circle><path d="m17.2 17.2 3.6 3.6"></path></g></svg>';

	/**
	 * Puts the word of the attribute leitviaMenuText on the menu button of a navigation that shows a word (hasIcon
	 * false) in place of the word Menu of core, such as MENU in a header of grid cells. The button names the menu by its
	 * text, so the word is its name for screen readers too. A button with an icon takes the one of leitviaMenuIcon and
	 * a name that says search. Runs on render_block_core/navigation.
	 *
	 * @param string               $content Rendered navigation.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function menu_text( string $content, array $block ): string {
		if ( false !== ( $block['attrs']['hasIcon'] ?? true ) ) {
			return 'menu-search' !== ( $block['attrs']['leitviaMenuIcon'] ?? '' ) ? $content : (string) preg_replace_callback(
				'#(<button\b[^>]*\bwp-block-navigation__responsive-container-open\b[^>]*>)<svg\b.*?</svg>#s',
				static function ( array $m ): string {
					$tags = new \WP_HTML_Tag_Processor( $m[1] );
					$tags->next_tag();
					$tags->set_attribute( 'aria-label', __( 'Open menu and search', 'leitvia-studio' ) );
					return $tags->get_updated_html() . self::MENU_SEARCH;
				},
				$content,
				1
			);
		}
		$text = trim( (string) ( $block['attrs']['leitviaMenuText'] ?? '' ) );
		if ( '' === $text ) {
			return $content;
		}
		return (string) preg_replace_callback(
			'#(<button\b[^>]*\bwp-block-navigation__responsive-container-open\b[^>]*>)[^<]*(</button>)#',
			static fn( array $m ): string => $m[1] . esc_html( $text ) . $m[2],
			$content,
			1
		);
	}

	/**
	 * Puts the icon of the attribute leitviaIcon before the text of a navigation link or submenu, the first label of
	 * the item (the labels of its children come later). Runs on render_block_core/navigation-link and
	 * render_block_core/navigation-submenu.
	 *
	 * @param string               $content Rendered item.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function link_icon( string $content, array $block ): string {
		$svg   = self::icon( (string) ( $block['attrs']['leitviaIcon'] ?? '' ) );
		$label = '<span class="wp-block-navigation-item__label">';
		$at    = strpos( $content, $label );
		return '' === $svg || false === $at ? $content : substr_replace( $content, $svg . $label, $at, strlen( $label ) );
	}

	/**
	 * Template parts in the area mega-menu of the active theme, saved ones and those of the theme, by slug.
	 *
	 * @return array<string, \WP_Block_Template>
	 */
	public static function panels(): array {
		$panels = array();
		foreach ( get_block_templates( array( 'area' => 'mega-menu' ), 'wp_template_part' ) as $part ) {
			$panels[ (string) $part->slug ] = $part;
		}
		return $panels;
	}

	/**
	 * Registered patterns for panels (blockTypes core/template-part/mega-menu): name, title and description.
	 *
	 * @return list<array{name: string, title: string, description: string}>
	 */
	public static function panel_patterns(): array {
		$out = array();
		foreach ( \WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
			if ( in_array( 'core/template-part/mega-menu', (array) ( $pattern['blockTypes'] ?? array() ), true ) ) {
				$out[] = array(
					'name'        => (string) $pattern['name'],
					'title'       => (string) $pattern['title'],
					'description' => (string) ( $pattern['description'] ?? '' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Whether a name may be a panel that update-template-part creates or fills: a saved part in the area mega-menu, or
	 * a new name with the prefix PANEL_PREFIX.
	 *
	 * @param string $name Template part slug.
	 */
	public static function is_panel( string $name ): bool {
		return isset( self::panels()[ $name ] ) || ( str_starts_with( $name, self::PANEL_PREFIX ) && strlen( $name ) > strlen( self::PANEL_PREFIX ) );
	}

	/**
	 * Places whose mega menu items open a panel: the IDs of navigation menus and the IDs of templates and template parts
	 * (the file ones of the theme included) with a leitvia/mega-menu whose slug is the panel. Drafts count, since a
	 * person may publish them.
	 *
	 * @param string $slug Panel slug.
	 * @return list<string>
	 */
	public static function used_by( string $slug ): array {
		$has    = static function ( array $blocks ) use ( &$has, $slug ): bool {
			foreach ( $blocks as $block ) {
				if ( ( 'leitvia/mega-menu' === ( $block['blockName'] ?? '' ) && sanitize_title( (string) ( $block['attrs']['slug'] ?? '' ) ) === $slug ) || $has( (array) ( $block['innerBlocks'] ?? array() ) ) ) {
					return true;
				}
			}
			return false;
		};
		$places = array();
		$menus  = get_posts(
			array(
				'post_type'      => 'wp_navigation',
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => 100,
				'no_found_rows'  => true,
			)
		);
		foreach ( $menus as $menu ) {
			if ( str_contains( $menu->post_content, 'wp:leitvia/mega-menu' ) && $has( parse_blocks( $menu->post_content ) ) ) {
				$places[] = (string) $menu->ID;
			}
		}
		foreach ( array( 'wp_template_part', 'wp_template' ) as $type ) {
			foreach ( get_block_templates( array(), $type ) as $template ) {
				$content = (string) $template->content;
				if ( str_contains( $content, 'wp:leitvia/mega-menu' ) && $has( parse_blocks( $content ) ) ) {
					$places[] = (string) $template->id;
				}
			}
		}
		return $places;
	}

	/**
	 * Marks a navigation whose overlay gets collapsible submenus and loads the view module and style for it. On by
	 * default for every navigation with a submenu or a mega menu: core keeps submenus open in the overlay while their
	 * chevron still turns, which reads as broken. The filter leitvia_studio_collapsible_overlay decides last. Without JavaScript nothing changes. Runs on
	 * render_block_core/navigation.
	 *
	 * @param string               $content Rendered navigation.
	 * @param array<string, mixed> $block   Parsed navigation block.
	 */
	public static function collapsible_overlay( string $content, array $block ): string {
		$attrs = (array) ( $block['attrs'] ?? array() );
		if ( 'never' === ( $attrs['overlayMenu'] ?? 'mobile' ) ) {
			return $content;
		}
		$inner = (array) ( $block['innerBlocks'] ?? array() );
		if ( ! $inner ) {
			// Core renders the referenced navigation or, without a reference, its fallback.
			$post  = empty( $attrs['ref'] ) ? \WP_Navigation_Fallback::get_fallback() : get_post( (int) $attrs['ref'] );
			$inner = $post instanceof \WP_Post ? parse_blocks( $post->post_content ) : array();
		}
		$count = self::count( $inner, 0 );
		/**
		 * Filters whether the overlay of this navigation gets collapsible submenus.
		 *
		 * @param bool                 $collapsible Default: a submenu or a mega menu.
		 * @param array<string, mixed> $block       Parsed navigation block.
		 */
		if ( ! apply_filters( 'leitvia_studio_collapsible_overlay', $count['mega'] || $count['links'] > 0, $block ) ) {
			return $content;
		}
		$tags = new \WP_HTML_Tag_Processor( $content );
		if ( ! $tags->next_tag( array( 'tag_name' => 'nav' ) ) ) {
			return $content;
		}
		$tags->set_attribute( 'data-leitvia-collapsible', '' );
		Animation::enqueue_module( 'leitvia/mega-menu' );
		wp_enqueue_style( 'leitvia-mega-menu-style' );
		return $tags->get_updated_html();
	}

	/**
	 * Beside a mega menu with a panel, the submenus that open on click open on hover as well, as the panel does, so
	 * one menu bar has one way to open. The items bind the hover actions of core (store core/navigation, which keeps
	 * aria-expanded) to two events of their own; view.js sends them with the delays of the panels and never in the
	 * overlay. Click and keyboard stay as they are. Runs on render_block_core/navigation.
	 *
	 * @param string $content Rendered navigation.
	 */
	public static function hover_submenus( string $content ): string {
		if ( ! str_contains( $content, 'wp-block-leitvia-mega-menu__panel' ) || ! str_contains( $content, 'open-on-click' ) ) {
			return $content;
		}
		$tags = new \WP_HTML_Tag_Processor( $content );
		while ( $tags->next_tag(
			array(
				'tag_name'   => 'li',
				'class_name' => 'open-on-click',
			)
		) ) {
			$tags->set_attribute( 'data-wp-on--leitviaopen', 'actions.openMenuOnHover' );
			$tags->set_attribute( 'data-wp-on--leitviaclose', 'actions.closeMenuOnHover' );
		}
		return $tags->get_updated_html();
	}

	/**
	 * Counts in a list of parsed blocks: mega menus, submenus inside submenus and links inside submenus.
	 *
	 * @param array<int, mixed> $blocks Parsed blocks.
	 * @param int               $depth  Number of submenus around the list.
	 * @return array{mega: bool, nested: bool, links: int}
	 */
	private static function count( array $blocks, int $depth ): array {
		$count = array(
			'mega'   => false,
			'nested' => false,
			'links'  => 0,
		);
		foreach ( $blocks as $inner ) {
			$name = (string) ( $inner['blockName'] ?? '' );
			$sub  = 'core/navigation-submenu' === $name;
			if ( $depth > 0 && ( $sub || 'core/navigation-link' === $name ) ) {
				++$count['links'];
			}
			$found           = self::count( (array) ( $inner['innerBlocks'] ?? array() ), $depth + ( $sub ? 1 : 0 ) );
			$count['mega']   = $count['mega'] || $found['mega'] || 'leitvia/mega-menu' === $name;
			$count['nested'] = $count['nested'] || $found['nested'] || ( $sub && $depth > 0 );
			$count['links'] += $found['links'];
		}
		return $count;
	}
}
