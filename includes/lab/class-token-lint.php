<?php
/**
 * Token lint for pattern markup.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Lab;

defined( 'ABSPATH' ) || exit;

/**
 * Finds raw values where design tokens belong, and preset slugs the theme does not have. The rules and expressions match lintMarkup() in
 * scripts/lib/lint-rules.mjs; tests/fixtures/token-lint-cases.json keeps both in step.
 */
final class Token_Lint {

	/**
	 * Findings kept per pattern; the count stays complete.
	 */
	public const MAX_FINDINGS = 200;

	/**
	 * Rule => PCRE, in the order of lintMarkup(). No u flag: \b, \d and \w stay ASCII as in JavaScript.
	 */
	public const RULES = array(
		'no-hex'          => '/(?<!&)(?<!href=["\'])#(?:[0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})\b(?![\w-])/i',
		'no-px'           => '/\b\d+(?:\.\d+)?px\b/',
		'no-important'    => '/!\s*important/i',
		'no-digit-preset' => '/--wp--preset--[a-z-]+--\d+-?[a-z]/i',
		// Not a color derived from a role (oklch(from var(…)), nor the fully transparent one the editor writes on a mark.
		'no-raw-color'    => '/\b(?:rgba?|hsla?|hwb|oklch|oklab|lch|lab)\((?!\s*from\s+(?:var|color-mix)\()(?!(?:[^(),]*,){3}\s*0(?:\.0+)?%?\s*\)|[^()\/]*\/\s*0(?:\.0+)?%?\s*\))[^()"]*\)?/i',
	);

	/**
	 * Where a plain word is a color: style.color and style.border of block attributes, style attributes and style
	 * elements. Same expression as COLOR_SCOPE in lint-rules.mjs.
	 */
	private const COLOR_SCOPE = '/"(?:color|border)":\{[^{}]*\}|\sstyle=(?:"[^"]*"|\'[^\']*\')|<style\b[^>]*>[\s\S]*?<\/style>/i';

	/**
	 * A color by its name there, such as lightgray or white; reported as no-raw-color. Same expression as COLOR_NAME in
	 * lint-rules.mjs.
	 */
	private const COLOR_NAME = '/(?:"(?:text|background|color)":"|(?<![\w-])(?:color|background(?=\s*:\s*[a-z]+\s*[;"\'}])|(?:background|outline|border(?:-(?:top|right|bottom|left))?)-color|fill|stroke)\s*:\s*)(?!(?:transparent|currentcolor|inherit|initial|unset|revert|none|var)\b)([a-z]{3,})(?![\w(:-])/i';

	/**
	 * Readable text and addresses are no style context: text nodes, the values of alt, title, aria-label and placeholder,
	 * and addresses (src, srcset, href, poster, data-src, the block attributes url, href, src and poster, CSS url()) are
	 * blanked before the rules run, so "Suite #5000" in a paragraph or a file name like 800px-sample.jpg stays as
	 * written. <style> elements, style attributes and other block attributes stay. Same expression as PROSE in
	 * lintMarkup().
	 */
	public const PROSE = '/(<style\b[^>]*>[\s\S]*?<\/style>)|(>)([^<]+)|(\s(?:alt|title|aria-label|placeholder|src|srcset|href|poster|data-src|data-srcset)="|"(?:url|href|src|poster)":")([^"]*)|(url\(\s*["\']?)([^)"\']*)/i';

	/**
	 * A preset reference in block attributes or CSS, and the slug attributes of blocks, as PRESET in lintMarkup(). The
	 * attribute slug starts with a letter, so a custom size in style.typography ("fontSize":"2rem") is no preset.
	 */
	public const PRESET = '/var:preset\|(color|spacing|font-size|font-family|shadow|border-radius)\|([a-z0-9-]+)|--wp--preset--(color|spacing|font-size|font-family|shadow|border-radius)--([a-z0-9-]+)|"(textColor|backgroundColor|borderColor|fontSize|fontFamily)":"([a-z][a-z0-9-]*)"/';

	/**
	 * Slug attributes of blocks => preset type.
	 */
	private const ATTR_TYPES = array(
		'textColor'       => 'color',
		'backgroundColor' => 'color',
		'borderColor'     => 'color',
		'fontSize'        => 'font-size',
		'fontFamily'      => 'font-family',
	);

	/**
	 * Lints block markup.
	 *
	 * @param string $content Block markup.
	 * @return list<array{rule: string, match: string}>
	 */
	public static function lint_markup( string $content ): array {
		$content  = self::without_prose( $content );
		$findings = array();
		foreach ( self::RULES as $rule => $regex ) {
			preg_match_all( $regex, $content, $matches );
			foreach ( $matches[0] as $match ) {
				$findings[] = array(
					'rule'  => $rule,
					'match' => $match,
				);
			}
		}
		preg_match_all( self::COLOR_SCOPE, $content, $scopes );
		foreach ( $scopes[0] as $scope ) {
			preg_match_all( self::COLOR_NAME, $scope, $names );
			foreach ( $names[1] as $name ) {
				$findings[] = array(
					'rule'  => 'no-raw-color',
					'match' => $name,
				);
			}
		}
		foreach ( self::unknown_presets( $content ) as $match ) {
			$findings[] = array(
				'rule'  => 'no-unknown-preset',
				'match' => $match,
			);
		}
		return $findings;
	}

	/**
	 * Blanks readable text (see PROSE) with spaces of the same length.
	 *
	 * @param string $content Block markup.
	 */
	public static function without_prose( string $content ): string {
		return (string) preg_replace_callback(
			self::PROSE,
			// Match groups: 1 a style element (kept whole), 2 and 3 a text node, 4 and 5 a readable attribute or an
			// address, 6 and 7 a CSS url().
			static function ( array $m ): string {
				if ( isset( $m[7] ) ) {
					return $m[6] . str_repeat( ' ', strlen( $m[7] ) );
				}
				if ( isset( $m[5] ) ) {
					return $m[4] . str_repeat( ' ', strlen( $m[5] ) );
				}
				if ( isset( $m[3] ) ) {
					return '>' . str_repeat( ' ', strlen( $m[3] ) );
				}
				return $m[0];
			},
			$content
		);
	}

	/**
	 * Rule no-unknown-preset: preset slugs that are neither a role of the contract of the active theme nor one of its
	 * coreAliases. The theme has no such preset, so the value renders nothing (ink text on an unknown background stays
	 * ink on ink). The extra surfaces of the active token set (surface-extra-<name>) are colors of the theme as well,
	 * in pages and in template parts alike; lintMarkup() in JavaScript knows no token set and leaves them to this side.
	 * Slugs that mix digits and letters are left to no-digit-preset. Without a contract nothing is known and the rule
	 * stays silent.
	 *
	 * @param string $content Block markup.
	 * @return list<string> Matches.
	 */
	private static function unknown_presets( string $content ): array {
		$known = self::known_presets();
		if ( ! $known ) {
			return array();
		}
		preg_match_all( self::PRESET, $content, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL );
		$found = array();
		foreach ( $matches as $m ) {
			[ $type, $slug ] = self::preset_of( $m );
			if ( ! in_array( $slug, $known[ $type ] ?? array(), true ) && ! preg_match( '/^\d+-?[a-z]/', $slug ) ) {
				$found[] = (string) $m[0];
			}
		}
		return $found;
	}

	/**
	 * Preset slugs the active theme has, by type: the roles of the contract, its coreAliases, the extra surfaces of the
	 * token set and the optional roles a block may take as a color (Block_Edit::SOFT_COLORS, the theme gives them their
	 * fallback); empty without a contract.
	 *
	 * @return array<string, list<string>>
	 */
	public static function known_presets(): array {
		$contract = leitvia_studio_contract();
		$known    = $contract->preset_roles();
		if ( ! $known ) {
			return array();
		}
		foreach ( $contract->core_aliases() as $type => $aliases ) {
			$known[ $type ] = array_merge( $known[ $type ] ?? array(), array_map( 'strval', array_keys( $aliases ) ) );
		}
		$known['color'] = array_merge( $known['color'] ?? array(), \LeitviaStudio\Gateway\Block_Edit::extra_surfaces(), array_values( \LeitviaStudio\Gateway\Block_Edit::SOFT_COLORS ) );
		return $known;
	}

	/**
	 * Preset type and slug of a match of PRESET.
	 *
	 * @param array<int, string|null> $m Match groups.
	 * @return array{0: string, 1: string}
	 */
	private static function preset_of( array $m ): array {
		if ( isset( $m[1] ) ) {
			return array( $m[1], (string) $m[2] );
		}
		if ( isset( $m[3] ) ) {
			return array( $m[3], (string) $m[4] );
		}
		return array( self::ATTR_TYPES[ (string) $m[5] ], (string) $m[6] );
	}

	/**
	 * The roles that may stand in for an unknown preset: the role slugs of its type, comma separated.
	 *
	 * @param string $found Match of no-unknown-preset, such as var:preset|color|white.
	 */
	public static function roles_for( string $found ): string {
		if ( ! preg_match( self::PRESET, $found, $m, PREG_UNMATCHED_AS_NULL ) ) {
			return '';
		}
		$type = self::preset_of( $m )[0];
		return implode( ', ', leitvia_studio_contract()->preset_roles()[ $type ] ?? array() );
	}

	/**
	 * Lint result as stored in _leitvia_lab_checks.tokens: the full count and at most MAX_FINDINGS findings.
	 *
	 * @param string $content Block markup.
	 * @return array{count: int, findings: list<array{rule: string, match: string}>}
	 */
	public static function result( string $content ): array {
		$findings = self::lint_markup( $content );
		return array(
			'count'    => count( $findings ),
			'findings' => array_slice( $findings, 0, self::MAX_FINDINGS ),
		);
	}

	/**
	 * Registers the check leitvia/tokens. Runs on leitvia_studio_init.
	 *
	 * @param \LeitviaStudio\Extension\Studio $studio Studio.
	 */
	public static function register_check( \LeitviaStudio\Extension\Studio $studio ): void {
		$studio->registry( 'checks' )->register(
			'leitvia/tokens',
			array(
				'label'    => __( 'Design tokens', 'leitvia-studio' ),
				'scope'    => 'pattern',
				'callback' => array( self::class, 'lint_markup' ),
			),
			'leitvia-studio'
		);
	}

	/**
	 * Stores the lint result in _leitvia_lab_checks.tokens. Runs on save_post_wp_block; writes meta only, so
	 * save_post does not fire again.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public static function store( int $post_id, \WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$checks               = get_post_meta( $post_id, '_leitvia_lab_checks', true );
		$checks               = is_array( $checks ) ? $checks : array();
		$checks['tokens']     = self::result( $post->post_content );
		$checks['checked_at'] = gmdate( 'c' );
		update_post_meta( $post_id, '_leitvia_lab_checks', wp_slash( $checks ) );
	}
}
