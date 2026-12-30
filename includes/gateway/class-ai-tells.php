<?php
/**
 * Marks of machine-written text.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

defined( 'ABSPATH' ) || exit;

/**
 * The countable part of the anti-AI gate of the skill leitvia-page (references/text-gates.md): dashes and dots as
 * punctuation, arrows, emojis, stock phrases, umlauts written as ae, oe, ue, and promises of accessibility. The phrases
 * lie in ai-tells.json, which scripts/check-texts.mjs reads as well.
 */
final class Ai_Tells {

	/**
	 * Marks a finding names at most.
	 */
	private const SHOWN = 3;

	/**
	 * Characters shown on each side of a mark.
	 */
	private const AROUND = 20;

	/**
	 * Signs: dashes, a spaced hyphen, a spaced middle dot, arrows, pictographs (check marks and crosses in tables are none).
	 */
	private const SIGNS = '/[\x{2012}-\x{2015}]|(?<=\S) [-\x{B7}] (?=\S)|->|[\x{2190}-\x{21FF}\x{27A1}\x{27F5}-\x{27FF}\x{2B05}-\x{2B07}]|[\x{1F000}-\x{1FAFF}\x{231A}\x{231B}\x{23E9}-\x{23FA}\x{2600}-\x{2712}\x{2714}\x{2716}\x{2718}-\x{27A0}\x{2B1B}\x{2B1C}\x{2B50}\x{2B55}]/u';

	/**
	 * Patterns built from ai-tells.json: words, then promise.
	 *
	 * @var array{0: string, 1: string}|null
	 */
	private static ?array $patterns = null;

	/**
	 * The marks of a text, each with the words around it.
	 *
	 * @param string $text Plain text.
	 * @return list<string>
	 */
	public static function marks( string $text ): array {
		if ( '' === trim( $text ) ) {
			return array();
		}
		[ $words, $promise ] = self::patterns();
		$marks               = array();
		foreach ( array( self::SIGNS, $words, $promise ) as $pattern ) {
			preg_match_all( $pattern, $text, $found, PREG_OFFSET_CAPTURE );
			foreach ( $found[0] ?? array() as [ $hit, $at ] ) {
				$before = substr( $text, 0, $at );
				$after  = substr( $text, $at + strlen( $hit ) );
				// A denial and a question promise nothing.
				if ( $pattern === $promise && ( preg_match( '/(?<!\p{L})(?:not|never|nicht|nie|niemals|kein\p{L}*) (?:\p{L}+ )?$/iu', $before ) || preg_match( '/^[^.!?]*\?/', $after ) ) ) {
					continue;
				}
				$marks[] = trim( (string) preg_replace( '/\s+/u', ' ', mb_substr( $before, -self::AROUND ) . $hit . mb_substr( $after, 0, self::AROUND ) ) );
			}
		}
		return $marks;
	}

	/**
	 * The marks as one string for a message, the first SHOWN in quotes.
	 *
	 * @param string[] $marks Marks.
	 */
	public static function shown( array $marks ): string {
		$list = '"' . implode( '", "', array_slice( $marks, 0, self::SHOWN ) ) . '"';
		$more = count( $marks ) - self::SHOWN;
		/* translators: 1: quoted places in a text, 2: number of further places. */
		return $more > 0 ? sprintf( __( '%1$s and %2$d more', 'leitvia-studio' ), $list, $more ) : $list;
	}

	/**
	 * What an agent does with the marks; the person hears of them in any case.
	 */
	public static function fix(): string {
		return __( 'Your own text: write it again with leitvia/update-block, a comma or a new sentence for a dash, the concrete fact for a stock phrase. Text that was there before, a quote or a legal text: leave it, name the places to the person and offer to rewrite them. Tell the person about the marks in your answer in any case.', 'leitvia-studio' );
	}

	/**
	 * The patterns of ai-tells.json.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function patterns(): array {
		if ( null === self::$patterns ) {
			$rules   = (array) wp_json_file_decode( __DIR__ . '/ai-tells.json', array( 'associative' => true ) );
			$phrases = array_map( static fn( string $phrase ): string => str_replace( '\*', '\p{L}*', preg_quote( $phrase, '/' ) ), (array) ( $rules['phrases'] ?? array() ) );
			// Words with ä, ö or ü only: ss for ß is the spelling of Switzerland.
			$umlauts = preg_grep( '/[äöü]/u', (array) ( $rules['umlauts'] ?? array() ) );
			$ascii   = array_map(
				static fn( string $word ): string => strtr(
					$word,
					array(
						'ä' => 'ae',
						'ö' => 'oe',
						'ü' => 'ue',
						'ß' => 'ss',
					)
				),
				is_array( $umlauts ) ? $umlauts : array()
			);

			self::$patterns = array(
				'/(?<![\p{L}\p{N}])(?:' . implode( '|', array_merge( $phrases, $ascii ) ) . ')(?![\p{L}\p{N}])/iu',
				'/(?<!\p{L})' . (string) ( $rules['claim'] ?? '(?!)' ) . '(?!\p{L})/iu',
			);
		}
		return self::$patterns;
	}
}
