<?php
/**
 * Preview of whole recipe pages with the draft of the setup assistant, in the real theme.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Setup;

use LeitviaStudio\Admin\Settings;
use LeitviaStudio\Gateway\Abilities\Build;
use LeitviaStudio\Gateway\Placeholders;
use LeitviaStudio\Gateway\Recipes;
use LeitviaStudio\Tokens\Compiler;
use LeitviaStudio\Tokens\Dtcg;
use LeitviaStudio\Tokens\Look;

defined( 'ABSPATH' ) || exit;

/**
 * Answers ?leitvia_studio_preview=1&draft=<key>&recipe=<name>&setup_page=<slug>&_wpnonce=… for Lab\Preview::prepare(),
 * which checks the nonce and sends the headers. The page is the template of its frame (pageFrames[].template of the
 * contract) with header and footer from the recipe or the swaps of the draft, the post title as a heading and the
 * composed sections as the post content. setup_page=__front shows the real front page of the site. Both carry the look,
 * name, tagline, logo and company details of the draft, for this request only, and the marks setup-frame.js needs for
 * live changes and swaps. Nothing is written.
 */
final class Draft_Preview {

	/**
	 * Page slug of the real front page.
	 */
	public const FRONT = '__front';

	/**
	 * Live fields of the blocks that show name, tagline and logo of the site.
	 */
	private const FIELDS = array(
		'core/site-title'   => 'site_name',
		'core/site-tagline' => 'site_tagline',
		'core/site-logo'    => 'site_logo',
	);

	/**
	 * Checks the draft key and prepares the page: filters for this request and the block markup for the canvas.
	 *
	 * @param array<string, string> $query Query parameters draft, recipe and setup_page.
	 * @return array{filters: array<string, callable>, page: string}|\WP_Error
	 */
	public static function prepare( array $query ) {
		$user = Draft::user_of( $query['draft'] ?? '' );
		if ( ! $user || get_current_user_id() !== $user || ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'leitvia_studio_draft_forbidden', __( 'You are not allowed to preview this draft.', 'leitvia-studio' ), array( 'status' => 403 ) );
		}
		$draft  = Draft::get( $user );
		$name   = '' !== ( $query['recipe'] ?? '' ) ? (string) $query['recipe'] : (string) $draft['recipe'];
		$slug   = (string) ( $query['setup_page'] ?? '' );
		$entry  = leitvia_studio()->registry( 'recipes' )->get( $name );
		$recipe = $entry ? Recipes::document( $name, (string) $entry['path'] ) : null;
		$recipe = is_array( $recipe ) && 'leitvia-studio' === $entry['owner'] ? Recipes::localized( $recipe ) : $recipe;
		$page   = null;
		foreach ( is_array( $recipe ) ? (array) $recipe['pages'] : array() as $candidate ) {
			$page = (string) $candidate['slug'] === $slug ? $candidate : $page;
		}
		if ( ! is_array( $recipe ) || ( ! $page && self::FRONT !== $slug ) ) {
			return new \WP_Error( 'leitvia_studio_draft_missing', __( 'The recipe or the page does not exist.', 'leitvia-studio' ), array( 'status' => 404 ) );
		}
		$look = Look::theme_json( (array) $draft['look'] );
		if ( is_wp_error( $look ) ) {
			return new \WP_Error( $look->get_error_code(), $look->get_error_message(), array( 'status' => 422 ) );
		}

		$filters = self::filters( $draft, $look, $name, $recipe, dirname( (string) ( $entry['path'] ?? '' ) ) );
		// Placeholders::values() and the blocks read name and company details through these options while composing.
		foreach ( $filters as $hook => $callback ) {
			add_filter( $hook, $callback, 10, 2 );
		}
		$swaps = $draft['recipe'] === $name ? (array) $draft['swaps'] : array( 'sections' => array() );
		$built = $page ? self::page( $recipe, $page, $swaps ) : self::front();
		if ( is_wp_error( $built ) ) {
			foreach ( $filters as $hook => $callback ) {
				remove_filter( $hook, $callback, 10 );
			}
			return $built;
		}
		$filters['pre_get_document_title'] = static fn(): string => esc_html(
			/* translators: %s: title of the page in the preview. */
			sprintf( __( 'Preview: %s', 'leitvia-studio' ), $built['title'] )
		);
		self::enqueue();

		/**
		 * Filters the block markup of a page in the draft preview of the setup assistant, before it renders. An add-on
		 * adds what its recipes put on a page beyond the sections.
		 *
		 * @param string $markup Block markup of the whole page, template included.
		 * @param string $recipe Registry name of the recipe.
		 * @param string $page   Page slug of the recipe, __front for the real front page.
		 */
		$markup = (string) apply_filters( 'leitvia_studio_setup_preview_markup', $built['markup'], $name, $slug );
		return array(
			'filters' => $filters,
			'page'    => $markup,
		);
	}

	/**
	 * Filters of the request: the look and the token document over the user styles, name, tagline, logo and company
	 * details of the draft, and the marks of sections, header, footer and live fields.
	 *
	 * @param array<string, mixed> $draft  Draft.
	 * @param array<string, mixed> $look   Theme.json piece of the look, see Look::theme_json().
	 * @param string               $name   Registry name of the recipe.
	 * @param array<string, mixed> $recipe Recipe.
	 * @param string               $dir    Recipe folder.
	 * @return array<string, callable>
	 */
	private static function filters( array $draft, array $look, string $name, array $recipe, string $dir ): array {
		$doc = isset( $recipe['tokenSet'] ) ? Recipes::file( $dir, (string) $recipe['tokenSet'] ) : array();
		/**
		 * Filters the token document the draft preview lays over the look, like an active token set: a kit of an add-on
		 * brings its own. Null for none.
		 *
		 * @param array<string, mixed>|null $dtcg   Token document (DTCG), the tokenSet of the recipe by default.
		 * @param string                    $recipe Registry name of the recipe.
		 */
		$doc      = apply_filters( 'leitvia_studio_setup_preview_document', $doc ? $doc : null, $name );
		$settings = is_array( $doc ) ? Dtcg::to_settings( $doc, leitvia_studio_contract() ) : null;
		$settings = is_array( $settings ) ? $settings : null;
		$identity = (array) $draft['identity'];
		// pre_option, not option_: site_logo and the settings may not exist yet, and then option_ never runs.
		$company = array_replace( (array) get_option( Settings::OPTION, array() ), (array) $draft['company'] );

		return array(
			'wp_theme_json_data_user'        => static function ( \WP_Theme_JSON_Data $theme_json ) use ( $look, $settings, $doc ): \WP_Theme_JSON_Data {
				if ( $look ) {
					$theme_json = $theme_json->update_with( $look + array( 'version' => \WP_Theme_JSON::LATEST_SCHEMA ) );
				}
				// Laid over like an activation, as Lab\Preview does with a token set.
				return $settings && is_array( $doc ) ? new \WP_Theme_JSON_Data( Compiler::inverse( Compiler::lay_over( $theme_json->get_data(), $settings ), $doc ), 'custom' ) : $theme_json;
			},
			// Escaped as sanitize_option() stores them: core prints the tagline as it is.
			'pre_option_blogname'            => static fn(): string => esc_html( (string) $identity['name'] ),
			'pre_option_blogdescription'     => static fn(): string => esc_html( (string) $identity['tagline'] ),
			'pre_option_site_logo'           => static fn(): int => (int) $identity['logo'],
			'pre_option_' . Settings::OPTION => static fn(): array => $company,
			'render_block'                   => array( self::class, 'mark' ),
		);
	}

	/**
	 * Filter render_block: data-leitvia-section and data-leitvia-pattern on the sections, header and footer,
	 * data-leitvia-field on site title, tagline and logo.
	 *
	 * @param string               $html  Rendered block.
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function mark( string $html, array $block ): string {
		$name    = (string) $block['blockName'];
		$meta    = (array) ( $block['attrs']['metadata'] ?? array() );
		$section = $meta['leitviaSection'] ?? null;
		if ( null === $section && 'core/template-part' === $name && in_array( $block['attrs']['slug'] ?? '', array( 'header', 'footer' ), true ) ) {
			$section = $block['attrs']['slug'];
		}
		$attrs = array();
		if ( null !== $section ) {
			$attrs['data-leitvia-section'] = (string) $section;
			if ( is_int( $section ) && isset( $meta['patternName'] ) ) {
				$attrs['data-leitvia-pattern'] = (string) $meta['patternName'];
			}
		} elseif ( isset( self::FIELDS[ $name ] ) ) {
			$attrs['data-leitvia-field'] = self::FIELDS[ $name ];
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		if ( ! $attrs || ! $tags->next_tag() ) {
			return $html;
		}
		foreach ( $attrs as $attr => $value ) {
			$tags->set_attribute( $attr, $value );
		}
		return $tags->get_updated_html();
	}

	/**
	 * A recipe page in the template of its frame: header and footer swapped, title, sections with placeholders filled.
	 *
	 * @param array<string, mixed> $recipe Recipe.
	 * @param array<string, mixed> $page   Page of the recipe.
	 * @param array<string, mixed> $swaps  Swaps of the draft.
	 * @return array{markup: string, title: string}|\WP_Error
	 */
	private static function page( array $recipe, array $page, array $swaps ) {
		$slug     = (string) $page['slug'];
		$sections = array();
		foreach ( array_values( (array) $page['sections'] ) as $index => $section ) {
			$swapped    = $swaps['sections'][ $slug ][ $index ] ?? null;
			$sections[] = null !== $swapped ? array( 'pattern' => $swapped ) : ( is_string( $section ) ? array( 'pattern' => $section ) : $section );
		}
		$found = Build::sections( $sections );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$content = '';
		foreach ( $found as $index => $section ) {
			$markup = Build::compose( array( $section ) );
			if ( is_wp_error( $markup ) ) {
				return $markup;
			}
			$content .= self::tagged( $markup, $index );
		}
		$parts = array();
		foreach ( array( 'header', 'footer' ) as $part ) {
			$entry   = $recipe['templateParts'][ $part ] ?? null;
			$pattern = (string) ( $swaps[ $part ] ?? ( is_array( $entry ) ? ( $entry['pattern'] ?? '' ) : $entry ) );
			$found   = '' !== $pattern ? Build::pattern( $pattern ) : null;
			if ( ! is_array( $found ) ) {
				continue;
			}
			$markup = $found['content'];
			if ( ! isset( $swaps[ $part ] ) && is_array( $entry ) && ! empty( $entry['edits'] ) ) {
				$markup = Build::edit( $markup, (array) $entry['edits'], array( 'part' => $part ) );
				if ( is_wp_error( $markup ) ) {
					return $markup;
				}
			}
			$parts[ $part ] = $markup;
		}
		$title  = (string) $page['title'];
		$markup = self::fill_template( self::template( $page ), $content, $title, $parts );
		// Text edits arrive escaped with their placeholders intact; filled here, each value escaped in a marked span.
		// shortcut: a placeholder in an attribute of a pattern would break it; recipes put them in texts only.
		$markup = Placeholders::fill( $markup, Placeholders::values(), true );
		return array(
			'markup' => $markup,
			'title'  => $title,
		);
	}

	/**
	 * The real front page: its page in the template it uses, or the posts in the template home.
	 *
	 * @return array{markup: string, title: string}
	 */
	private static function front(): array {
		$id   = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || 'publish' !== $post->post_status ) {
			$template = get_block_template( get_stylesheet() . '//home' ) ?? get_block_template( get_stylesheet() . '//index' );
			return array(
				'markup' => $template ? $template->content : '',
				'title'  => (string) get_option( 'blogname' ),
			);
		}
		$title    = get_the_title( $post );
		$template = self::template( array( 'template' => get_page_template_slug( $post ) ? (string) get_page_template_slug( $post ) : 'front-page' ) );
		return array(
			'markup' => self::fill_template( $template, $post->post_content, $title, array() ),
			'title'  => $title,
		);
	}

	/**
	 * Markup of the template of a page: its own template, else the one of its frame, else page.
	 *
	 * @param array<string, mixed> $page Page of the recipe, or array( 'template' => slug ).
	 */
	private static function template( array $page ): string {
		$slug = (string) ( $page['template'] ?? '' );
		foreach ( (array) ( leitvia_studio_contract()->data()['pageFrames'] ?? array() ) as $frame ) {
			if ( '' === $slug && isset( $page['frame'] ) && ( $frame['type'] ?? null ) === $page['frame'] ) {
				// The frame article on a page address, as compose-page builds it.
				$slug = 'single' === ( $frame['template'] ?? '' ) ? 'page-article' : (string) ( $frame['template'] ?? '' );
			}
		}
		foreach ( array_unique( array_filter( array( $slug, 'page' ) ) ) as $candidate ) {
			$template = get_block_template( get_stylesheet() . '//' . $candidate );
			if ( $template && '' !== $template->content ) {
				return $template->content;
			}
		}
		return '<!-- wp:group {"tagName":"main","anchor":"main"} --><main id="main" class="wp-block-group"><!-- wp:post-title {"level":1} /--><!-- wp:post-content /--></main><!-- /wp:group -->';
	}

	/**
	 * Template markup with the template parts of the given parts, post title and post content replaced. Templates write
	 * these dynamic blocks self-closing, so they are replaced as they stand.
	 *
	 * @param string                $template Template markup.
	 * @param string                $content  Block markup of the post content.
	 * @param string                $title    Page title.
	 * @param array<string, string> $parts    Block markup of header and footer by part.
	 */
	private static function fill_template( string $template, string $content, string $title, array $parts ): string {
		return (string) preg_replace_callback(
			'#<!--\s+wp:(template-part|post-title|post-content)(\s+\{.*?\})?\s+/-->#s',
			static function ( array $tag ) use ( $content, $title, $parts ): string {
				$attrs = isset( $tag[2] ) ? (array) json_decode( trim( $tag[2] ), true ) : array();
				$slug  = (string) ( $attrs['slug'] ?? '' );
				if ( 'template-part' === $tag[1] ) {
					return isset( $parts[ $slug ] ) ? self::group( (string) ( $attrs['tagName'] ?? $slug ), 'wp-block-template-part', array( 'metadata' => array( 'leitviaSection' => $slug ) ), $parts[ $slug ] ) : $tag[0];
				}
				if ( 'post-title' === $tag[1] ) {
					$level = min( 6, max( 1, (int) ( $attrs['level'] ?? 2 ) ) );
					return sprintf( '<!-- wp:heading %1$s --><h%2$d class="wp-block-heading">%3$s</h%2$d><!-- /wp:heading -->', serialize_block_attributes( array( 'level' => $level ) ), $level, esc_html( $title ) );
				}
				$align = isset( $attrs['align'] ) ? ' align' . sanitize_html_class( (string) $attrs['align'] ) : '';
				return self::group( 'div', 'entry-content wp-block-post-content' . $align, array_intersect_key( $attrs, array_flip( array( 'align', 'layout' ) ) ) + array( 'className' => 'entry-content wp-block-post-content' ), $content );
			},
			$template
		);
	}

	/**
	 * A group block around block markup.
	 *
	 * @param string               $tag     Tag name.
	 * @param string               $classes Classes besides wp-block-group.
	 * @param array<string, mixed> $attrs   Attributes.
	 * @param string               $inner   Inner block markup.
	 */
	private static function group( string $tag, string $classes, array $attrs, string $inner ): string {
		$tag = preg_match( '/^[a-z][a-z0-9]*$/D', $tag ) ? $tag : 'div';
		return sprintf( '<!-- wp:group %1$s --><%2$s class="wp-block-group %3$s">%4$s</%2$s><!-- /wp:group -->', serialize_block_attributes( array( 'tagName' => $tag ) + $attrs ), $tag, esc_attr( $classes ), $inner );
	}

	/**
	 * Markup of a section with its index in metadata.leitviaSection on every root block, which mark() turns into
	 * data-leitvia-section.
	 *
	 * @param string $markup Block markup of the section.
	 * @param int    $index  Section index from 0.
	 */
	private static function tagged( string $markup, int $index ): string {
		$blocks = parse_blocks( $markup );
		foreach ( $blocks as $key => $block ) {
			if ( null !== $block['blockName'] ) {
				$blocks[ $key ]['attrs']['metadata'] = array( 'leitviaSection' => $index ) + (array) ( $block['attrs']['metadata'] ?? array() );
			}
		}
		return serialize_blocks( $blocks );
	}

	/**
	 * Loads build/setup-frame.js, the live changes and swap buttons of the assistant. Only draft previews load it.
	 */
	private static function enqueue(): void {
		$asset_file = dirname( LEITVIA_STUDIO_FILE ) . '/build/setup-frame.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;
		wp_enqueue_script(
			'leitvia-studio-setup-frame',
			plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'build/setup-frame.js',
			$asset['dependencies'],
			$asset['version'],
			array( 'in_footer' => true )
		);
	}
}
