<?php
/**
 * Block diff of change package operations.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

defined( 'ABSPATH' ) || exit;

/**
 * Compares two states block by block: blocks are matched by metadata.leitviaId, then by the hash of name, attributes
 * and own markup (so IDs assigned on save do not count as changes), then blocks without ID by type and parent. Each
 * change is added, removed, moved or changed with the text before and after (for a block without text its label,
 * address or image) and the changed attributes with their values. No character diff: memory grows with the number of
 * blocks, not with their length. Other fields (title, status, slug, an option value, theme.json content) are one entry
 * each with the id field:<name>, a value with keys one per changed key (field:<name>.<key>.<key>). A block entry names
 * its block type (block) and its number among the blocks of that type on the page (nth, after the change, for a removed
 * block before it); an added or removed block without text lists all its attributes.
 */
final class Diff {

	/**
	 * Largest operation in bytes (state before plus state after).
	 */
	public const MAX_BYTES = MB_IN_BYTES;

	/**
	 * Characters of text per side and entry.
	 */
	private const TEXT_LENGTH = 300;

	/**
	 * Post fields compared as text besides the content.
	 */
	private const FIELDS = array( 'post_title', 'post_excerpt', 'post_status', 'post_name', 'post_parent', 'menu_order', 'post_date', 'terms', 'meta_input', 'rows', 'translations', 'product', 'term', 'attribute', 'review', 'value' );

	/**
	 * Diff of a stored operation against the current state of its target. A delete-media shows one entry file with the
	 * change removed: file name and size before, and after the sentence that the file goes for good. An add-media with
	 * replace shows the same entry with the change changed and the size of the new file.
	 *
	 * @param array<string, mixed> $entry Stored operation.
	 * @param int                  $max   Size limit in bytes.
	 * @return list<array<string, mixed>>|\WP_Error
	 */
	public static function operation( array $entry, int $max = self::MAX_BYTES ) {
		// Delete-media deletes the attachment with its files for good; the status trash of its state is only the mark
		// the pipeline reads. The diff says what happens, with the file and its size.
		// Add-media with replace changes no post field, only the file (target remove file).
		$post   = (int) ( $entry['target']['post'] ?? 0 );
		$remove = 'attachment' === get_post_type( $post ) ? (string) ( $entry['target']['remove'] ?? '' ) : '';
		$file   = (string) get_attached_file( $post );
		$old    = wp_basename( $file ) . ' (' . size_format( (int) wp_filesize( $file ) ) . ')';
		if ( 'delete' === $remove ) {
			return array( self::entry( 'file', 'removed', $old, __( 'Deleted for good with all its sizes. A rollback does not bring the file back.', 'leitvia-studio' ) ) );
		}
		if ( 'file' === $remove ) {
			/* translators: %s: size of the new file, such as 2 MB */
			return array( self::entry( 'file', 'changed', $old, sprintf( __( 'A new file (%s) under the same ID and address. The old file is gone for good; a rollback does not bring it back.', 'leitvia-studio' ), size_format( (int) wp_filesize( (string) ( $entry['state']['file'] ?? '' ) ) ) ) ) );
		}
		return self::states( self::before( $entry ), (array) $entry['state'], $max );
	}

	/**
	 * Current state of the target of a stored operation.
	 *
	 * @param array<string, mixed> $entry Stored operation.
	 * @return array<string, mixed>
	 */
	public static function before( array $entry ): array {
		return self::current( new Operation( (string) $entry['ability'], (string) $entry['area'], (array) $entry['target'], (string) $entry['base_hash'], static fn( array $state ): array => $state ) );
	}

	/**
	 * Readable summary of a change to the global styles: the color and font presets whose value changes, each with
	 * slug, name, before and after ('' where the preset is missing on that side). Presets come from the theme
	 * (settings of theme.json) with the user presets of the state laid over them.
	 *
	 * @param array<string, mixed> $before State before (post_content is the global styles JSON).
	 * @param array<string, mixed> $after  State after.
	 * @param array<string, mixed> $theme  Settings of the theme, as WP_Theme_JSON::get_settings() returns them.
	 * @return array{colors: list<array<string, string>>, fonts: list<array<string, string>>}
	 */
	public static function styles( array $before, array $after, array $theme = array() ): array {
		$lists = array(
			'colors' => array( 'color', 'palette', 'color' ),
			'fonts'  => array( 'typography', 'fontFamilies', 'fontFamily' ),
		);
		$old   = json_decode( (string) ( $before['post_content'] ?? '' ), true );
		$new   = json_decode( (string) ( $after['post_content'] ?? '' ), true );
		$out   = array(
			'colors' => array(),
			'fonts'  => array(),
		);
		foreach ( $lists as $key => list( $section, $list, $field ) ) {
			$presets     = static function ( $settings ) use ( $section, $list, $field ): array {
				$map = array();
				foreach ( (array) ( $settings[ $section ][ $list ]['theme'] ?? array() ) as $preset ) {
					if ( is_array( $preset ) && is_scalar( $preset['slug'] ?? null ) && is_scalar( $preset[ $field ] ?? null ) ) {
						$map[ (string) $preset['slug'] ] = array( (string) ( $preset['name'] ?? $preset['slug'] ), (string) $preset[ $field ] );
					}
				}
				return $map;
			};
			$base        = $presets( $theme );
			$a           = $presets( is_array( $old ) ? ( $old['settings'] ?? array() ) : array() ) + $base;
			$b           = $presets( is_array( $new ) ? ( $new['settings'] ?? array() ) : array() ) + $base;
			$out[ $key ] = array();
			foreach ( array_keys( $b + $a ) as $slug ) {
				if ( ( $a[ $slug ][1] ?? '' ) !== ( $b[ $slug ][1] ?? '' ) ) {
					$out[ $key ][] = array(
						'slug'   => (string) $slug,
						'name'   => (string) ( $b[ $slug ][0] ?? $a[ $slug ][0] ),
						'before' => (string) ( $a[ $slug ][1] ?? '' ),
						'after'  => (string) ( $b[ $slug ][1] ?? '' ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Current state of an operation's target: array( 'value' => … ) for an option, the post fields for a post, an
	 * empty array for a new or missing post.
	 *
	 * @param Operation $op Operation.
	 * @return array<string, mixed>
	 */
	public static function current( Operation $op ): array {
		if ( '' !== $op->option() ) {
			return array( 'value' => get_option( $op->option() ) );
		}
		if ( isset( $op->target['term'] ) ) {
			return Pipeline::term_state( $op->term() );
		}
		if ( isset( $op->target['attribute'] ) ) {
			return Abilities\Commerce::attribute_state( $op->attribute() );
		}
		if ( isset( $op->target['review'] ) ) {
			return Abilities\Commerce::review_state( $op->review() );
		}
		return Pipeline::state( $op->post_id() );
	}

	/**
	 * Changes from one state to another: per entry id, change (added, removed, moved, changed), before_text,
	 * after_text and attrs_changed. leitvia_too_large when both states together exceed the limit.
	 *
	 * @param array<string, mixed> $before State before.
	 * @param array<string, mixed> $after  State after.
	 * @param int                  $max    Size limit in bytes.
	 * @return list<array<string, mixed>>|\WP_Error
	 */
	public static function states( array $before, array $after, int $max = self::MAX_BYTES ) {
		$size = strlen( (string) wp_json_encode( $before ) ) + strlen( (string) wp_json_encode( $after ) );
		if ( $size > $max ) {
			/* translators: %d: size limit in kilobytes */
			return Rejection::make( 'leitvia_too_large', sprintf( __( 'The change is too large to compare (more than %d KB). Split it into smaller changes.', 'leitvia-studio' ), (int) ( $max / KB_IN_BYTES ) ), 413, 'size', array(), '', 'once', array( 'bytes' => $size ) );
		}
		$changes = array();
		$fields  = self::FIELDS;
		$blocks  = isset( $after['post_content'] ) && ! in_array( $after['post_type'] ?? '', Pipeline::JSON_TYPES, true )
			&& has_blocks( (string) $after['post_content'] . (string) ( $before['post_content'] ?? '' ) );
		if ( isset( $after['post_content'] ) && ! $blocks ) {
			$fields[] = 'post_content';
		}
		foreach ( $fields as $field ) {
			if ( ! array_key_exists( $field, $after ) || ( array_key_exists( $field, $before ) && $before[ $field ] == $after[ $field ] ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Stored states went through JSON.
				continue;
			}
			$changes = array_merge( $changes, self::field( 'field:' . $field, $before[ $field ] ?? '', $after[ $field ], array_key_exists( $field, $before ), 2 ) );
		}
		if ( $blocks ) {
			$changes = array_merge( $changes, self::blocks( (string) ( $before['post_content'] ?? '' ), (string) $after['post_content'] ) );
		}
		return $changes;
	}

	/**
	 * The changes of a diff for people: per entry key (the diff id), label in plain words ("Title", "Paragraph 2" for the
	 * second paragraph of the page, after the change or for a removed block before it, "Written by AI"), change and the text before and after. Entries whose text stays the same (moved blocks, changed
	 * attributes only) or that are empty on both sides are left out; the technical diff keeps them. An entry counts as
	 * added only when it was empty before, as removed only when it is empty after.
	 *
	 * @param list<array<string, mixed>> $diff Entries of states() or operation().
	 * @return list<array{key: string, label: string, change: string, before: string, after: string}>
	 */
	public static function fields( array $diff ): array {
		$out = array();
		foreach ( $diff as $entry ) {
			$key    = (string) ( $entry['id'] ?? '' );
			$block  = (string) ( $entry['block'] ?? '' );
			$path   = '' === $block && str_starts_with( $key, 'field:' ) ? explode( '.', substr( $key, 6 ) ) : array();
			$before = self::readable( $path, trim( (string) ( $entry['before_text'] ?? '' ) ) );
			$after  = self::readable( $path, trim( (string) ( $entry['after_text'] ?? '' ) ) );
			if ( $before === $after ) {
				continue;
			}
			if ( '' !== $block ) {
				$type  = \WP_Block_Type_Registry::get_instance()->get_registered( $block );
				$title = $type && '' !== (string) $type->title ? (string) $type->title : $block;
				$nth   = (int) ( $entry['nth'] ?? 0 );
				// An entry without its number (a diff from before nth) carries the kind of block only.
				/* translators: 1: kind of block such as Paragraph, 2: its number among the blocks of that kind on the page. */
				$label = $nth ? sprintf( __( '%1$s %2$d', 'leitvia-studio' ), $title, $nth ) : $title;
			} else {
				$label = $path ? self::field_label( $path ) : $key;
			}
			$out[] = array(
				'key'    => $key,
				'label'  => $label,
				'change' => '' === $before ? 'added' : ( '' === $after ? 'removed' : 'changed' ),
				'before' => $before,
				'after'  => $after,
			);
		}
		return $out;
	}

	/**
	 * Plain name of a field of the diff, by its path without field: (post_title, meta_input.leitvia_ai_generated,
	 * value.postTypes.service). Unknown names and keys stay as they are.
	 *
	 * @param string[] $path Field name and keys.
	 */
	private static function field_label( array $path ): string {
		$names = array(
			'post_title'   => __( 'Title', 'leitvia-studio' ),
			'post_excerpt' => __( 'Excerpt', 'leitvia-studio' ),
			'post_status'  => __( 'Status', 'leitvia-studio' ),
			'post_name'    => __( 'Address (slug)', 'leitvia-studio' ),
			'post_parent'  => __( 'Parent page', 'leitvia-studio' ),
			'menu_order'   => __( 'Order', 'leitvia-studio' ),
			'post_date'    => __( 'Date', 'leitvia-studio' ),
			'post_content' => __( 'Content', 'leitvia-studio' ),
			'terms'        => __( 'Categories and tags', 'leitvia-studio' ),
			'value'        => __( 'Setting', 'leitvia-studio' ),
			'rows'         => __( 'Table rows', 'leitvia-studio' ),
			'translations' => __( 'Translations', 'leitvia-studio' ),
			'product'      => __( 'Product data', 'leitvia-studio' ),
			'term'         => __( 'Category or tag', 'leitvia-studio' ),
			'attribute'    => __( 'Product attribute', 'leitvia-studio' ),
			'review'       => __( 'Review', 'leitvia-studio' ),
		);
		$meta  = array(
			Abilities\Content::AI_META       => __( 'Written by AI', 'leitvia-studio' ),
			Abilities\Content::SOURCES_META  => __( 'Sources', 'leitvia-studio' ),
			'_wp_attachment_image_alt'       => __( 'Alternative text', 'leitvia-studio' ),
			\LeitviaStudio\Media_Focal::META => __( 'Focal point', 'leitvia-studio' ),
			'_thumbnail_id'                  => __( 'Featured image', 'leitvia-studio' ),
			'_wp_page_template'              => __( 'Template', 'leitvia-studio' ),
			Abilities\Import::MODIFIED_META  => __( 'Last change on the old site', 'leitvia-studio' ),
		);
		$field = array_shift( $path );
		if ( 'meta_input' === $field && $path ) {
			$name = (string) array_shift( $path );
			return $path ? $name . ': ' . implode( ' / ', $path ) : ( $meta[ $name ] ?? $name );
		}
		$label = $names[ $field ] ?? (string) $field;
		/* translators: 1: name of a field such as Setting, 2: the keys inside it. */
		return $path ? sprintf( __( '%1$s: %2$s', 'leitvia-studio' ), $label, implode( ' / ', $path ) ) : $label;
	}

	/**
	 * A value of the diff for people: the name of a post status, Yes and No for the AI mark.
	 *
	 * @param string[] $path Field name and keys, empty for a block.
	 * @param string   $text Value as text.
	 */
	private static function readable( array $path, string $text ): string {
		if ( '' === $text ) {
			return '';
		}
		if ( array( 'post_status' ) === $path ) {
			$status = get_post_status_object( $text );
			return $status ? (string) $status->label : $text;
		}
		if ( array( 'meta_input', Abilities\Content::AI_META ) === $path ) {
			return in_array( strtolower( $text ), array( '0', 'false', 'no' ), true ) ? __( 'No', 'leitvia-studio' ) : __( 'Yes', 'leitvia-studio' );
		}
		return $text;
	}

	/**
	 * Entries of one changed field. A value with keys (an option such as the content model or the Studio settings, the
	 * fields of a post) gives one entry per changed key, two levels deep (field:value.postTypes.<type>), each with its
	 * whole value, so a person reads what changes without a cut. A long text shows from shortly before its first
	 * difference: cut at the start alone, a change further down would look like no change.
	 *
	 * @param string $id    Entry ID.
	 * @param mixed  $old   Value before.
	 * @param mixed  $next  Value after.
	 * @param bool   $had   Whether the value existed before.
	 * @param int    $depth Levels of keys left to split.
	 * @return list<array<string, mixed>>
	 */
	private static function field( string $id, $old, $next, bool $had, int $depth ): array {
		$keyed = static fn( $value ): bool => is_array( $value ) && $value && ! wp_is_numeric_array( $value );
		if ( $depth && $keyed( $next ) && ( $keyed( $old ) || ! $old ) ) {
			$old = is_array( $old ) ? $old : array();
			$out = array();
			foreach ( array_keys( $next + $old ) as $key ) {
				if ( ! array_key_exists( $key, $next ) ) {
					$out[] = self::entry( $id . '.' . $key, 'removed', self::text( $old[ $key ], PHP_INT_MAX ), '' );
				} elseif ( ! array_key_exists( $key, $old ) || $old[ $key ] != $next[ $key ] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- Stored states went through JSON.
					$out = array_merge( $out, self::field( $id . '.' . $key, $old[ $key ] ?? '', $next[ $key ], $had && array_key_exists( $key, $old ), $depth - 1 ) );
				}
			}
			return $out;
		}
		$change = $had ? 'changed' : 'added';
		$before = self::text( $old, PHP_INT_MAX );
		$after  = self::text( $next, PHP_INT_MAX );
		if ( is_array( $old ) || is_array( $next ) ) {
			return array( self::entry( $id, $change, $before, $after ) );
		}
		return array( self::entry( $id, $change, ...self::window( $before, $after ) ) );
	}

	/**
	 * Before and after of a long text from shortly before their first difference, at most TEXT_LENGTH each: cut at the
	 * start alone, a change further down would look like no change.
	 *
	 * @param string $before Whole text before.
	 * @param string $after  Whole text after.
	 * @return array{0: string, 1: string}
	 */
	private static function window( string $before, string $after ): array {
		$same = mb_strlen( mb_strcut( $before, 0, strspn( $before ^ $after, "\0" ) ) );
		$from = max( mb_strlen( $before ), mb_strlen( $after ) ) > self::TEXT_LENGTH ? max( 0, $same - 60 ) : 0;
		return array( mb_substr( $before, $from, self::TEXT_LENGTH ), mb_substr( $after, $from, self::TEXT_LENGTH ) );
	}

	/**
	 * Block changes between two documents.
	 *
	 * @param string $before Markup before.
	 * @param string $after  Markup after.
	 * @return list<array<string, mixed>>
	 */
	private static function blocks( string $before, string $after ): array {
		$old = self::flatten( parse_blocks( $before ), 'p:', '' );
		$new = self::flatten( parse_blocks( $after ), 'p:', '' );
		// New key => old key: first by stable ID, then by equal content among the rest.
		$pairs = array();
		foreach ( $new as $key => $node ) {
			if ( $key === $node['id'] && isset( $old[ $key ] ) ) {
				$pairs[ $key ] = $key;
			}
		}
		$free = array_diff_key( $old, array_flip( $pairs ) );
		foreach ( $new as $key => $node ) {
			if ( isset( $pairs[ $key ] ) ) {
				continue;
			}
			foreach ( $free as $old_key => $candidate ) {
				if ( $candidate['hash'] === $node['hash'] ) {
					$pairs[ $key ] = $old_key;
					unset( $free[ $old_key ] );
					break;
				}
			}
		}
		// A block without ID that kept its type and parent but not its content is the same block, changed.
		foreach ( $new as $key => $node ) {
			if ( isset( $pairs[ $key ] ) || '' !== $node['id'] ) {
				continue;
			}
			$parent = '' === $node['parent'] ? '' : ( $pairs[ $node['parent'] ] ?? null );
			foreach ( $free as $old_key => $candidate ) {
				if ( $candidate['name'] === $node['name'] && $candidate['parent'] === $parent ) {
					$pairs[ $key ] = $old_key;
					unset( $free[ $old_key ] );
					break;
				}
			}
		}
		// Number of each block among the blocks of its type on its side, in document order: Paragraph 3 is the third.
		$nth      = static function ( array $nodes ): array {
			$seen = array();
			return array_map(
				static function ( array $node ) use ( &$seen ): int {
					$seen[ $node['name'] ] = ( $seen[ $node['name'] ] ?? 0 ) + 1;
					return $seen[ $node['name'] ];
				},
				$nodes
			);
		};
		$old_nth  = $nth( $old );
		$new_nth  = $nth( $new );
		$old_rank = self::ranks( $old, array_flip( $pairs ), array() );
		$new_rank = self::ranks( $new, $pairs, $pairs );
		$changes  = array();
		// An added or removed block without text (a list of entries, a group of a template part) shows its attributes,
		// so it still says what it is and does. Blocks with text keep the answer small: a new page adds hundreds.
		$whole = static function ( array $node, bool $added ): array {
			$values = array();
			foreach ( '' === $node['text'] ? $node['attrs'] : array() as $name => $value ) {
				$values[ (string) $name ] = $added ? array(
					'before' => '',
					'after'  => self::text( $value ),
				) : array(
					'before' => self::text( $value ),
					'after'  => '',
				);
			}
			return $values;
		};
		foreach ( $new as $key => $node ) {
			if ( ! isset( $pairs[ $key ] ) ) {
				$values    = $whole( $node, true );
				$changes[] = self::entry( self::label( $key, $node ), 'added', '', mb_substr( $node['text'], 0, self::TEXT_LENGTH ), array_map( 'strval', array_keys( $values ) ), $values, $node['name'] ) + array( 'nth' => $new_nth[ $key ] );
				continue;
			}
			$was = $old[ $pairs[ $key ] ];
			if ( $was['hash'] !== $node['hash'] ) {
				$attrs  = array_keys( array_diff_key( $node['attrs'], $was['attrs'] ) + array_diff_key( $was['attrs'], $node['attrs'] ) );
				$common = array_keys( array_intersect_key( $node['attrs'], $was['attrs'] ) );
				$attrs  = array_merge( $attrs, array_filter( $common, static fn( $name ): bool => $node['attrs'][ $name ] != $was['attrs'][ $name ] ) ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- Attribute values from JSON.
				$values = array();
				foreach ( $attrs as $name ) {
					$values[ (string) $name ] = array(
						'before' => self::text( $was['attrs'][ $name ] ?? '' ),
						'after'  => self::text( $node['attrs'][ $name ] ?? '' ),
					);
				}
				[ $text_before, $text_after ] = self::window( $was['text'], $node['text'] );
				$changes[]                    = self::entry( self::label( $key, $node ), 'changed', $text_before, $text_after, array_map( 'strval', $attrs ), $values, $node['name'] ) + array( 'nth' => $new_nth[ $key ] );
			} elseif ( $old_rank[ $pairs[ $key ] ] !== $new_rank[ $key ] ) {
				$changes[] = self::entry( self::label( $key, $node ), 'moved', mb_substr( $was['text'], 0, self::TEXT_LENGTH ), mb_substr( $node['text'], 0, self::TEXT_LENGTH ), array(), array(), $node['name'] ) + array( 'nth' => $new_nth[ $key ] );
			}
		}
		foreach ( array_diff_key( $old, array_flip( $pairs ) ) as $key => $node ) {
			$values    = $whole( $node, false );
			$changes[] = self::entry( self::label( $key, $node ), 'removed', mb_substr( $node['text'], 0, self::TEXT_LENGTH ), '', array_map( 'strval', array_keys( $values ) ), $values, $node['name'] ) + array( 'nth' => $old_nth[ $key ] );
		}
		return $changes;
	}

	/**
	 * Blocks in document order by key (the stable ID, else the path): id, parent key, attributes without the ID,
	 * own text and the hash of name, attributes and own markup (Pipeline::canonical_markup(): stored markup that KSES of
	 * WordPress 7.2 wrote with sorted attributes is the same block as the markup of a pattern).
	 *
	 * @param array<int|string, array<string, mixed>> $blocks Parsed blocks.
	 * @param string                                  $path   Path prefix.
	 * @param string                                  $owner  Key of the parent block.
	 * @return array<string, array<string, mixed>>
	 */
	private static function flatten( array $blocks, string $path, string $owner ): array {
		$nodes = array();
		foreach ( Block_Ids::blocks( $blocks ) as $index => $block ) {
			$id    = Block_Ids::id( $block );
			$attrs = (array) $block['attrs'];
			unset( $attrs['metadata']['leitviaId'] );
			if ( array() === ( $attrs['metadata'] ?? null ) ) {
				unset( $attrs['metadata'] );
			}
			$html          = implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) );
			$key           = '' !== $id && ! isset( $nodes[ $id ] ) ? $id : $path . $index;
			$nodes[ $key ] = array(
				'id'     => $id,
				'name'   => (string) $block['blockName'],
				'parent' => $owner,
				'attrs'  => $attrs,
				'text'   => self::own_text( $html, $attrs, (string) $block['blockName'] ),
				'hash'   => Hashes::of( array( $block['blockName'], $attrs, Pipeline::canonical_markup( $html ) ) ),
			);
			$nodes        += self::flatten( (array) $block['innerBlocks'], $path . $index . '.', $key );
		}
		return $nodes;
	}

	/**
	 * Position of each matched block: its parent, as a key of the old side, and its index among the matched blocks of
	 * that parent. Added and removed neighbours do not shift it.
	 *
	 * @param array<string, array<string, mixed>> $nodes     Blocks of one side.
	 * @param array<string, string>               $matched   Keys of matched blocks of this side (as array keys).
	 * @param array<string, string>               $translate New key => old key, empty for the old side.
	 * @return array<string, string>
	 */
	private static function ranks( array $nodes, array $matched, array $translate ): array {
		$ranks = array();
		$seen  = array();
		foreach ( $nodes as $key => $node ) {
			if ( ! isset( $matched[ $key ] ) ) {
				continue;
			}
			$parent = (string) $node['parent'];
			if ( $translate && '' !== $parent ) {
				$parent = $translate[ $parent ] ?? 'new:' . $parent;
			}
			$seen[ $parent ] = ( $seen[ $parent ] ?? -1 ) + 1;
			$ranks[ $key ]   = $parent . '#' . $seen[ $parent ];
		}
		return $ranks;
	}

	/**
	 * One entry.
	 *
	 * @param string                                              $id     Block or field ID.
	 * @param string                                              $change added, removed, moved or changed.
	 * @param string                                              $before Text before.
	 * @param string                                              $after  Text after.
	 * @param string[]                                            $attrs  Names of changed attributes.
	 * @param array<string, array{before: string, after: string}> $values Value before and after of each changed attribute.
	 * @param string                                              $block  Block name of a block entry, '' for a field.
	 * @return array<string, mixed>
	 */
	private static function entry( string $id, string $change, string $before, string $after, array $attrs = array(), array $values = array(), string $block = '' ): array {
		return array(
			'id'            => $id,
			'change'        => $change,
			'before_text'   => $before,
			'after_text'    => $after,
			'attrs_changed' => $attrs,
			'attrs'         => $values,
			'block'         => $block,
		);
	}

	/**
	 * ID shown for a block: the stable ID, else the path.
	 *
	 * @param string               $key  Key.
	 * @param array<string, mixed> $node Block.
	 */
	private static function label( string $key, array $node ): string {
		return '' !== $node['id'] ? (string) $node['id'] : $key;
	}

	/**
	 * Whole text of a block for the diff: its own text, else what a person recognizes it by: label and address of a link
	 * such as a navigation link, alt text and file of an image. In code and preformatted text a line break counts as a
	 * space, so lines that a change joins or splits still differ, and only tags go: text that looks like markup, such as
	 * <?php or the content of a <script> shown as code, stays text.
	 *
	 * @param string               $html  Own markup.
	 * @param array<string, mixed> $attrs Attributes.
	 * @param string               $name  Block name.
	 */
	private static function own_text( string $html, array $attrs, string $name ): string {
		if ( in_array( $name, array( 'core/code', 'core/preformatted', 'core/verse' ), true ) ) {
			$text = (string) preg_replace( array( '#<br\s*/?>#i', '#</?[a-z][^>]*>#i' ), array( ' ', '' ), $html );
			return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		}
		$text = self::text( $html, PHP_INT_MAX );
		if ( '' !== $text ) {
			return $text;
		}
		$parts = array_filter( array_intersect_key( $attrs, array_flip( array( 'label', 'url', 'alt' ) ) ), 'is_scalar' );
		$tags  = new \WP_HTML_Tag_Processor( $html );
		if ( $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
			$parts[] = $tags->get_attribute( 'alt' );
			$parts[] = $tags->get_attribute( 'src' );
		}
		return self::text( implode( ' ', array_filter( $parts, 'is_string' ) ) );
	}

	/**
	 * Short plain text of markup or a value.
	 *
	 * @param mixed $value  Markup, scalar or array.
	 * @param int   $length Longest text in characters.
	 */
	private static function text( $value, int $length = self::TEXT_LENGTH ): string {
		$text = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', $text ) ), 0, $length );
	}
}
