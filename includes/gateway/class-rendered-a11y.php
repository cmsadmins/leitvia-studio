<?php
/**
 * Accessibility of rendered HTML: images, names of links and buttons, labels of form fields, language of the text.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

defined( 'ABSPATH' ) || exit;

/**
 * Reads HTML once and finds what a screen reader has no name for, in the output of blocks, shortcodes and plugins alike.
 * The name follows the accessible name computation of the W3C for the usual cases: aria-labelledby, aria-label, alt, the
 * title of an svg, label, text, title. Elements a screen reader never reaches (hidden, inert, aria-hidden, display none,
 * noscript, template) are left out, and so is what only the browser can tell: an aria-labelledby whose element is not
 * in the HTML and a name a script sets (data-wp-text, data-wp-bind) count as a name. When in doubt there is no finding.
 */
final class Rendered_A11y {

	/**
	 * Attributes that are read.
	 */
	private const ATTRIBUTES = array( 'id', 'class', 'role', 'alt', 'title', 'type', 'name', 'value', 'for', 'href', 'src', 'lang', 'style', 'hidden', 'inert', 'tabindex', 'aria-hidden', 'aria-label', 'aria-labelledby', 'data-wp-text', 'data-wp-bind--aria-label', 'data-wp-bind--alt' );

	/**
	 * Elements whose content the tag processor reads as one piece, without a closing tag of their own.
	 */
	private const ATOMIC = array( 'SCRIPT', 'STYLE', 'TITLE', 'TEXTAREA', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'XMP' );

	/**
	 * Fewest frequent words of another language before languages() reports it, and how many times more frequent they
	 * have to be than those of the language the HTML names: a quote or a part in another language is no finding.
	 */
	private const WORDS_MIN    = 25;
	private const WORDS_FACTOR = 5;

	/**
	 * Frequent short words by language, those that tell the languages apart.
	 */
	private const WORDS = array(
		'en' => array( 'the', 'and', 'of', 'to', 'with', 'for', 'you', 'your', 'our', 'this', 'that', 'are', 'from', 'is' ),
		'de' => array( 'der', 'die', 'das', 'und', 'ist', 'mit', 'für', 'nicht', 'eine', 'sie', 'wir', 'auf', 'den', 'von' ),
		'fr' => array( 'le', 'les', 'des', 'et', 'est', 'une', 'pour', 'dans', 'vous', 'nous', 'avec', 'sur', 'du', 'qui' ),
		'es' => array( 'el', 'los', 'las', 'y', 'una', 'para', 'con', 'por', 'del', 'su', 'es', 'más', 'que', 'se' ),
		'it' => array( 'il', 'di', 'che', 'per', 'della', 'sono', 'gli', 'nel', 'alla', 'dei', 'anche', 'con', 'una', 'è' ),
		'nl' => array( 'het', 'een', 'en', 'van', 'voor', 'met', 'niet', 'zijn', 'wij', 'uw', 'deze', 'ook', 'de', 'op' ),
		'pt' => array( 'o', 'os', 'uma', 'para', 'com', 'não', 'por', 'dos', 'da', 'você', 'mais', 'em', 'que', 'do' ),
		'pl' => array( 'się', 'na', 'nie', 'do', 'jest', 'oraz', 'dla', 'przez', 'że', 'jak', 'są', 'od', 'w', 'z' ),
	);

	/**
	 * Elements in document order: tag, attributes, parent, children (index of an element or text), off (never reached
	 * by a screen reader) and lang ('' while none is named). The first one stands for the document.
	 *
	 * @var list<array{tag: string, attrs: array<string, string>, parent: int, children: list<int|string>, off: bool, lang: string}>
	 */
	private array $elements = array(
		array(
			'tag'      => '',
			'attrs'    => array(),
			'parent'   => -1,
			'children' => array(),
			'off'      => false,
			'lang'     => '',
		),
	);

	/**
	 * Index of the first element with each ID.
	 *
	 * @var array<string, int>
	 */
	private array $ids = array();

	/**
	 * Indexes of the labels by the ID of their field.
	 *
	 * @var array<string, list<int>>
	 */
	private array $labels = array();

	/**
	 * Reads the HTML.
	 *
	 * @param string $html HTML, a whole page, a template part or block markup.
	 */
	public function __construct( string $html ) {
		$tags  = new \WP_HTML_Tag_Processor( $html );
		$stack = array( 0 );
		$svg   = 0;
		while ( $tags->next_token() ) {
			$type   = $tags->get_token_type();
			$parent = end( $stack );
			if ( '#text' === $type && '' !== trim( $tags->get_modifiable_text() ) ) {
				$this->elements[ $parent ]['children'][] = $tags->get_modifiable_text();
			}
			if ( '#tag' !== $type ) {
				continue;
			}
			$tag = (string) $tags->get_tag();
			if ( $tags->is_tag_closer() ) {
				// The innermost open element of that name and everything inside it close.
				for ( $at = count( $stack ) - 1; $at > 0; $at-- ) {
					if ( $this->elements[ $stack[ $at ] ]['tag'] === $tag ) {
						$stack = array_slice( $stack, 0, $at );
						$svg   = $at <= $svg ? 0 : $svg;
						break;
					}
				}
				continue;
			}
			$index = $this->add( $tag, $this->attributes( $tags ), $parent );
			if ( in_array( $tag, self::ATOMIC, true ) ) {
				if ( in_array( $tag, array( 'TITLE', 'TEXTAREA' ), true ) ) {
					$this->elements[ $index ]['children'][] = $tags->get_modifiable_text();
				}
				continue;
			}
			if ( \WP_HTML_Processor::is_void( $tag ) || ( $svg && $tags->has_self_closing_flag() ) ) {
				continue;
			}
			$stack[] = $index;
			$svg     = ! $svg && 'SVG' === $tag ? count( $stack ) - 1 : $svg;
		}
	}

	/**
	 * Images without an alt attribute, links and buttons without a name and form fields without a label, in document
	 * order; kind is image, link, button or field. what names the element: the file of the image, the address of the
	 * link, name or id of the field; source is the class of the element or of the nearest one around it that has one.
	 *
	 * @return list<array{kind: string, what: string, source: string}>
	 */
	public function unnamed(): array {
		$found = array();
		foreach ( $this->elements as $index => $element ) {
			$kind = $element['off'] ? '' : self::kind( $element );
			if ( '' === $kind || '' !== $this->name( $index ) || ( in_array( $kind, array( 'field', 'button' ), true ) && $this->labelled( $index ) ) ) {
				continue;
			}
			$attrs   = $element['attrs'];
			$found[] = array(
				'kind'   => $kind,
				'what'   => match ( $kind ) {
					'image'  => wp_basename( (string) strtok( $attrs['src'] ?? '', '?' ) ),
					'link'   => $attrs['href'] ?? '',
					default  => $attrs['name'] ?? $attrs['id'] ?? '',
				},
				'source' => $this->source( $index ),
			);
		}
		return $found;
	}

	/**
	 * Languages the text reads as although the HTML names another one: the language named (primary subtag) => the one
	 * of the text. Text in an element with a lang of its own counts for that language, code counts for none.
	 *
	 * @param string $language Language of the document, for text without a lang around it.
	 * @return array<string, string>
	 */
	public function languages( string $language ): array {
		$texts = array();
		foreach ( $this->elements as $element ) {
			if ( $element['off'] || in_array( $element['tag'], array( 'TEXTAREA', 'TITLE' ), true ) ) {
				continue;
			}
			$named           = strtolower( (string) strtok( '' !== $element['lang'] ? $element['lang'] : $language, '-_' ) );
			$texts[ $named ] = ( $texts[ $named ] ?? '' ) . ' ' . implode( ' ', array_filter( $element['children'], 'is_string' ) );
		}
		$found = array();
		foreach ( array_intersect_key( $texts, self::WORDS ) as $named => $text ) {
			preg_match_all( '/\p{L}+/u', mb_strtolower( $text ), $words );
			$counts = array_count_values( $words[0] );
			$hits   = array_map( static fn( array $frequent ): int => array_sum( array_intersect_key( $counts, array_flip( $frequent ) ) ), self::WORDS );
			$most   = max( $hits );
			if ( $most >= self::WORDS_MIN && $most >= self::WORDS_FACTOR * $hits[ $named ] ) {
				$found[ $named ] = (string) array_search( $most, $hits, true );
			}
		}
		return $found;
	}

	/**
	 * Adds an element and returns its index.
	 *
	 * @param string                $tag          Tag name in upper case.
	 * @param array<string, string> $attrs        Attributes.
	 * @param int                   $parent_index Index of the element around it.
	 */
	private function add( string $tag, array $attrs, int $parent_index ): int {
		$index            = count( $this->elements );
		$this->elements[] = array(
			'tag'      => $tag,
			'attrs'    => $attrs,
			'parent'   => $parent_index,
			'children' => array(),
			'off'      => $this->elements[ $parent_index ]['off'] || self::unreachable( $tag, $attrs ),
			// zxx: no language, for code and all that highlights it.
			'lang'     => in_array( $tag, array( 'CODE', 'PRE' ), true ) ? 'zxx' : ( $attrs['lang'] ?? $this->elements[ $parent_index ]['lang'] ),
		);

		$this->elements[ $parent_index ]['children'][] = $index;
		if ( '' !== ( $attrs['id'] ?? '' ) ) {
			$this->ids[ $attrs['id'] ] ??= $index;
		}
		if ( 'LABEL' === $tag && '' !== ( $attrs['for'] ?? '' ) ) {
			$this->labels[ $attrs['for'] ][] = $index;
		}
		return $index;
	}

	/**
	 * The attributes that are read, those without a value as ''.
	 *
	 * @param \WP_HTML_Tag_Processor $tags Processor on an opening tag.
	 * @return array<string, string>
	 */
	private function attributes( \WP_HTML_Tag_Processor $tags ): array {
		$attrs = array();
		foreach ( array_intersect( self::ATTRIBUTES, (array) $tags->get_attribute_names_with_prefix( '' ) ) as $name ) {
			$value          = $tags->get_attribute( $name );
			$attrs[ $name ] = is_string( $value ) ? trim( $value ) : '';
		}
		return $attrs;
	}

	/**
	 * Whether a screen reader never reaches the element and what is in it.
	 *
	 * @param string                $tag   Tag name.
	 * @param array<string, string> $attrs Attributes.
	 */
	private static function unreachable( string $tag, array $attrs ): bool {
		return in_array( $tag, array( 'NOSCRIPT', 'TEMPLATE' ), true )
			|| isset( $attrs['hidden'] ) || isset( $attrs['inert'] )
			|| 'true' === strtolower( $attrs['aria-hidden'] ?? '' )
			|| ( isset( $attrs['style'] ) && preg_match( '/(?:display\s*:\s*none|visibility\s*:\s*hidden)/i', $attrs['style'] ) );
	}

	/**
	 * Kind of an element that needs a name, '' for any other.
	 *
	 * @param array{tag: string, attrs: array<string, string>, parent: int, children: list<int|string>, off: bool, lang: string} $element Element.
	 */
	private static function kind( array $element ): string {
		$attrs = $element['attrs'];
		$role  = strtolower( (string) strtok( $attrs['role'] ?? '', ' ' ) );
		$type  = 'INPUT' === $element['tag'] ? strtolower( $attrs['type'] ?? '' ) : '';
		return match ( true ) {
			in_array( $role, array( 'none', 'presentation' ), true ) => '',
			'IMG' === $element['tag']                                => isset( $attrs['alt'] ) ? '' : 'image',
			'hidden' === $type                                       => '',
			in_array( $type, array( 'button', 'submit', 'reset', 'image' ), true ), 'BUTTON' === $element['tag'], 'button' === $role => 'button',
			in_array( $element['tag'], array( 'INPUT', 'SELECT', 'TEXTAREA' ), true ) => 'field',
			'link' === $role, 'A' === $element['tag'] && isset( $attrs['href'] ) => 'link',
			default                                                  => '',
		};
	}

	/**
	 * Accessible name of an element, '' for none.
	 *
	 * @param int  $index  Index.
	 * @param bool $follow Whether aria-labelledby counts, not again inside of one.
	 * @param bool $all    Whether hidden elements count, as they do in a text aria-labelledby or for points to.
	 */
	private function name( int $index, bool $follow = true, bool $all = false ): string {
		[ 'tag' => $tag, 'attrs' => $attrs, 'children' => $children ] = $this->elements[ $index ];
		if ( $follow && '' !== ( $attrs['aria-labelledby'] ?? '' ) ) {
			$name = '';
			foreach ( (array) preg_split( '/\s+/', $attrs['aria-labelledby'] ) as $id ) {
				// An ID that is not in this HTML may stand in a part that was left out, such as a menu.
				$name .= isset( $this->ids[ $id ] ) ? $this->name( $this->ids[ $id ], false, true ) : $id;
			}
			if ( '' !== $name ) {
				return $name;
			}
		}
		$name = $attrs['aria-label'] ?? '';
		// A name a script sets shows only in the browser.
		$name = '' !== $name ? $name : ( $attrs['data-wp-bind--aria-label'] ?? $attrs['data-wp-text'] ?? '' );
		if ( '' !== $name ) {
			return $name;
		}
		$name = match ( $tag ) {
			'IMG', 'AREA' => $attrs['alt'] ?? $attrs['data-wp-bind--alt'] ?? '',
			// A browser names submit and reset itself while they have no value.
			'INPUT'       => match ( strtolower( $attrs['type'] ?? '' ) ) {
				'image'           => $attrs['alt'] ?? '',
				'submit', 'reset' => $attrs['value'] ?? 'submit',
				'button'          => $attrs['value'] ?? '',
				default           => '',
			},
			default       => '',
		};
		foreach ( in_array( $tag, array( 'SELECT', 'TEXTAREA' ), true ) ? array() : $children as $child ) {
			$name .= is_string( $child ) ? $child : ( $all || ! $this->elements[ $child ]['off'] ? $this->name( $child, false, $all ) : '' );
		}
		// Spaces, zero width characters and the glyphs of icon fonts say nothing.
		$name = trim( preg_replace( '/[\s\x{00A0}\x{200B}-\x{200D}\x{2060}\x{FEFF}\x{E000}-\x{F8FF}]+/u', ' ', $name ) ?? $name );
		return '' !== $name ? $name : ( $attrs['title'] ?? '' );
	}

	/**
	 * Whether a form field or button without a name of its own has a label that points to it or one around it. A field a
	 * person cannot reach with the keyboard (tabindex -1), such as a spam trap, needs none. A placeholder is no label.
	 *
	 * @param int $index Index.
	 */
	private function labelled( int $index ): bool {
		$attrs = $this->elements[ $index ]['attrs'];
		if ( '-1' === ( $attrs['tabindex'] ?? '' ) && 'field' === self::kind( $this->elements[ $index ] ) ) {
			return true;
		}
		$labels = $this->labels[ $attrs['id'] ?? '' ] ?? array();
		for ( $at = $this->elements[ $index ]['parent']; $at > 0; $at = $this->elements[ $at ]['parent'] ) {
			if ( 'LABEL' === $this->elements[ $at ]['tag'] ) {
				$labels[] = $at;
			}
		}
		foreach ( $labels as $label ) {
			if ( '' !== $this->name( $label, true, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Class of the element or of the nearest one around it that has one, '' when none has.
	 *
	 * @param int $index Index.
	 */
	private function source( int $index ): string {
		for ( $at = $index; $at > 0; $at = $this->elements[ $at ]['parent'] ) {
			$class = (string) strtok( $this->elements[ $at ]['attrs']['class'] ?? '', " \t\r\n" );
			if ( '' !== $class ) {
				return $class;
			}
		}
		return '';
	}
}
