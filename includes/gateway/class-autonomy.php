<?php
/**
 * Autonomy levels of the gateway.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

defined( 'ABSPATH' ) || exit;

/**
 * Decides how far an agent may go: the level of the area (defaults of spec 7.5, profile, overrides), lowered to at most
 * "suggest" for prices, legal texts, slugs and organization data unless a human unlocked the kind. Settings, the
 * content model and the global styles of the site always stay at most "suggest" for agents, see person_decides().
 */
final class Autonomy {

	/**
	 * Default level per area, profile "standard".
	 */
	public const DEFAULTS = array(
		'content'     => 'draft',
		'corrections' => 'autonomous',
		'structure'   => 'draft',
		'design'      => 'suggest',
		'admin'       => 'locked',
	);

	/**
	 * Page kinds (meta _leitvia_page_kind) that hold legal texts.
	 */
	public const LEGAL_PAGES = array( 'imprint', 'privacy', 'terms', 'withdrawal', 'accessibility' );

	/**
	 * Blocks that are prices as a whole.
	 */
	public const PRICE_BLOCKS = array( 'leitvia/pricing', 'leitvia/pricing-plan' );

	/**
	 * A cell or header that names a currency or a price marks its column of leitvia/comparison-table as prices.
	 */
	private const PRICE_PATTERN = '/[€$£¥]|\b(?:EUR|USD|GBP|CHF)\b|price|preis/iu';

	/**
	 * Levels from lowest to highest.
	 */
	private const RANK = array(
		'locked'     => 0,
		'suggest'    => 1,
		'draft'      => 2,
		'autonomous' => 3,
	);

	/**
	 * Level of an area: profile "full" opens every area but admin, an override of a human wins. Admin (plugins, users,
	 * settings) and unknown areas stay locked whatever the settings say.
	 *
	 * @param string $area Area.
	 */
	public static function area_level( string $area ): string {
		$settings = Gateway::settings();
		$levels   = array();
		foreach ( self::DEFAULTS as $name => $default ) {
			$levels[ $name ] = (string) ( $settings['overrides']['areas'][ $name ] ?? ( 'full' === $settings['profile'] ? 'autonomous' : $default ) );
		}
		/**
		 * Filters the autonomy level per area after profile and overrides, for example to add the area of an add-on or
		 * to apply a policy shared by several sites. Levels are locked, suggest, draft or autonomous; admin and areas
		 * without a valid level stay locked.
		 *
		 * @param array<string, string> $levels   Level by area.
		 * @param array<string, mixed>  $settings Gateway settings.
		 */
		$level = (string) ( ( (array) apply_filters( 'leitvia_studio_gateway_areas', $levels, $settings ) )[ $area ] ?? 'locked' );
		return 'admin' === $area || ! isset( self::RANK[ $level ] ) ? 'locked' : $level;
	}

	/**
	 * Level of an operation in an area that touches these content kinds. For an agent, a target of person_decides()
	 * stays at most "suggest" whatever profile, overrides and filters say: the change waits for a person in the inbox.
	 *
	 * @param string               $area   Area.
	 * @param string[]             $kinds  Content kinds.
	 * @param array<string, mixed> $target Target of the operation, see Operation.
	 */
	public static function level( string $area, array $kinds, array $target = array() ): string {
		$level  = self::area_level( $area );
		$locked = array_diff( $kinds, (array) Gateway::settings()['overrides']['kinds'] );
		$person = Gateway::is_agent() && self::person_decides( $target );
		return ( $locked || $person ) && self::RANK[ $level ] > self::RANK['suggest'] ? 'suggest' : $level;
	}

	/**
	 * Whether only a person may let a change of this target reach the site: every option (site and reading settings,
	 * the content model declaration and its site details), the user global styles and the activation of a token set
	 * into them, since each one changes the whole site. So does removing content (target remove of trash-content and
	 * delete-media), since visitors lose it, and replacing the file of an attachment (target remove file of add-media
	 * with replace), since the old file is gone for good, and the status of a Lab pattern (target lab_status of
	 * set-pattern-status), which decides what new pages may use. Agents may propose these changes, never make them; no ability touches
	 * plugins, themes, users, roles or files outside the uploads at all.
	 *
	 * @param array<string, mixed> $target Target of the operation, see Operation.
	 */
	public static function person_decides( array $target ): bool {
		$post = (int) ( $target['post'] ?? 0 );
		$type = $post ? (string) get_post_type( $post ) : (string) ( $target['post_type'] ?? '' );
		return isset( $target['option'] ) || isset( $target['token_set'] ) || isset( $target['remove'] ) || isset( $target['lab_status'] ) || 'wp_global_styles' === $type;
	}

	/**
	 * Whether level a is higher than level b.
	 *
	 * @param string $a Level.
	 * @param string $b Level.
	 */
	public static function above( string $a, string $b ): bool {
		return self::RANK[ $a ] > self::RANK[ $b ];
	}

	/**
	 * Content kinds an operation touches: the ones the ability declares plus the detected ones.
	 *
	 * @param Operation            $op     Operation.
	 * @param array<string, mixed> $before State before, empty for a new object.
	 * @param array<string, mixed> $after  State after.
	 * @return list<string>
	 */
	public static function kinds( Operation $op, array $before, array $after ): array {
		$kinds = $op->kinds;
		if ( in_array( $op->option(), Pipeline::OPTIONS, true ) || Pipeline::model_setting( $op->option() ) ) {
			$kinds[] = 'organization';
		}
		if ( $op->post_id() ) {
			$id = $op->post_id();
			if ( in_array( get_post_meta( $id, '_leitvia_page_kind', true ), self::LEGAL_PAGES, true ) || (int) get_option( 'wp_page_for_privacy_policy' ) === $id ) {
				$kinds[] = 'legal';
			}
			// A new parent changes the address of a page as a new slug does.
			$parent = is_post_type_hierarchical( (string) ( $after['post_type'] ?? '' ) ) && (int) ( $before['post_parent'] ?? 0 ) !== (int) ( $after['post_parent'] ?? 0 );
			if ( $parent || (string) ( $before['post_name'] ?? '' ) !== (string) ( $after['post_name'] ?? '' ) ) {
				$kinds[] = 'slugs';
			}
		}
		if ( self::prices( (string) ( $before['post_content'] ?? '' ) ) !== self::prices( (string) ( $after['post_content'] ?? '' ) ) ) {
			$kinds[] = 'prices';
		}
		// A changed price or fee field of an entry, such as the price of a dish; a new entry brings its price with it.
		$text = static fn( $value ): string => is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
		foreach ( $before ? (array) ( $after['meta_input'] ?? array() ) : array() as $key => $value ) {
			if ( preg_match( '/(?:^|_)(?:price|fee)s?(?:_|$)/', (string) $key ) && $text( $value ) !== $text( $before['meta_input'][ $key ] ?? '' ) ) {
				$kinds[] = 'prices';
				break;
			}
		}
		/**
		 * Filters the content kinds of an operation, for example product prices of a commerce add-on. Known kinds are
		 * prices, legal, slugs and organization; each caps the level at "suggest" unless the settings allow more.
		 *
		 * @param string[]             $kinds  Content kinds.
		 * @param Operation            $op     Operation.
		 * @param array<string, mixed> $before State before.
		 * @param array<string, mixed> $after  State after.
		 */
		$kinds = (array) apply_filters( 'leitvia_studio_gateway_content_kind', $kinds, $op, $before, $after );
		return array_values( array_unique( array_map( 'strval', $kinds ) ) );
	}

	/**
	 * Everything in block markup that counts as a price, in document order: whole pricing blocks and the price columns
	 * of comparison tables. Moving other blocks around leaves it unchanged.
	 *
	 * @param string $content Block markup.
	 * @return list<mixed>
	 */
	private static function prices( string $content ): array {
		$found = array();
		$walk  = static function ( array $blocks ) use ( &$walk, &$found ): void {
			foreach ( $blocks as $block ) {
				$name = (string) ( $block['blockName'] ?? '' );
				if ( in_array( $name, self::PRICE_BLOCKS, true ) ) {
					$found[] = serialize_block( $block );
				} elseif ( 'leitvia/comparison-table' === $name ) {
					$found[] = self::price_columns( (array) $block['attrs'] );
				} else {
					$walk( (array) ( $block['innerBlocks'] ?? array() ) );
				}
			}
		};
		if ( has_blocks( $content ) ) {
			$walk( parse_blocks( $content ) );
		}
		return $found;
	}

	/**
	 * The computed column and every column whose header or cells name a currency or a price.
	 *
	 * @param array<string, mixed> $attrs Attributes of leitvia/comparison-table.
	 * @return array<string, mixed>
	 */
	private static function price_columns( array $attrs ): array {
		$rows    = array_merge( array( (array) ( $attrs['columns'] ?? array() ) ), (array) ( $attrs['rows'] ?? array() ) );
		$columns = array();
		foreach ( $rows as $row ) {
			foreach ( array_values( (array) $row ) as $index => $cell ) {
				$columns[ $index ][] = is_scalar( $cell ) ? (string) $cell : '';
			}
		}
		$prices = array_filter( $columns, static fn( array $cells ): bool => (bool) preg_match( self::PRICE_PATTERN, implode( ' ', $cells ) ) );
		return array(
			'columns'  => $prices,
			'computed' => $attrs['computed'] ?? null,
		);
	}
}
