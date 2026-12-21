<?php
/**
 * Composition check of a page against the rhythm rules of the contract.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

use LeitviaStudio\Lab\Foreign_Patterns;
use LeitviaStudio\Lab\Status;

defined( 'ABSPATH' ) || exit;

/**
 * Port of scripts/lib/composition.mjs: same rules, same order of findings, same score. The fixtures in
 * tests/fixtures/composition keep PHP and Node equal. A page is the list of pattern slugs of its sections; patterns
 * with role frame are skipped, slugs the contract does not list count as unknownPattern. Approved Lab patterns
 * (block:<ID>) join the contract as labPatterns, see lab(); one without composition is known but outside the rhythm.
 * Lab patterns and patterns outside the contract that wait for approval join with pending: pendingPattern, no points.
 *
 * Blocks without a pattern are running text, see prose(): paragraphs, lists, images, galleries, accordions or a group
 * of them. They are no section and no finding; the sections before and after them are no neighbors, and an image, a
 * gallery or a video among them is a break. Only a layout built by hand (LAYOUT_BLOCKS) and text above the hero of a
 * template without a title stay unknownPattern.
 *
 * A saved page also hands in what its blocks set themselves: the ground of a section, see tones(), instead of the tone
 * of its pattern, and the sections with the media on the other side, see mirrored(). A media section, see media(), is
 * a break, stands outside the density run and repeats no neighbor that is none: the video or the wide image is the
 * change of pace, whatever its padding, layout and ground.
 *
 * A pattern may name in continues the patterns it continues as one section (price cards after the row of their parts):
 * next to one of them it repeats nothing. A saved section without a heading of its own, only headings of its entries
 * (h3 and below, see continued()), continues the one before it in the same way, such as tiles below a row of offers. The same pattern again on another
 * ground with its media on the other side, see mirrored(), starts the density run anew: alternating bands of text and
 * image are a change of pace. With a frame (type of a page frame) the page also needs a section for every
 * kind of its requires (missingSection) and gets a finding without points for every kind of its recommends it lacks
 * (recommendedSection); a section fills the kinds of provides of its pattern and the kind that is its role. Both carry
 * the index count( $slugs ), the end of the page, and the kind. A saved page names its frame in FRAME_META.
 *
 * Check leitvia/composition (scope page) warns when an agent write leaves a page below the minimum score of the
 * gateway settings and below the score it had before; a warning turns "autonomous" into a change package.
 */
final class Composition {

	public const CHECK = 'leitvia/composition';

	/**
	 * Post meta with the type of the page frame of a page, set by compose-page and set-page-structure.
	 */
	public const FRAME_META = '_leitvia_page_frame';

	/**
	 * Post meta with the reason a page follows an approved design (compose-page, set-page-structure with design): the
	 * check leitvia/composition then holds no write of it back below the minimum score.
	 */
	public const DESIGN_META = '_leitvia_design_reason';

	/**
	 * Findings about the sections a page frame needs or recommends; they name no section of the page.
	 */
	public const FRAME_RULES = array( 'missingSection', 'recommendedSection' );

	/**
	 * Replacement candidates named per finding.
	 */
	private const MAX_SUGGESTIONS = 3;

	/**
	 * Blocks without a pattern that fill the slots without roles of the frames contact and article (intro, toc) before
	 * the first section. Page frames on a template with a hero (hook in the intro slot) have no such slot.
	 */
	public const INTRO_BLOCKS = array( 'core/paragraph', 'core/heading', 'core/list', 'leitvia/table-of-contents' );

	/**
	 * Core blocks that lay out a section by hand. One of them without a pattern is no running text.
	 */
	public const LAYOUT_BLOCKS = array( 'core/columns', 'core/cover', 'core/media-text' );

	/**
	 * Blocks that break a run of plain sections when they stand in the running text.
	 */
	public const MEDIA_BLOCKS = array( 'core/image', 'core/gallery', 'core/video', 'core/embed' );

	/**
	 * Registers the check. Runs on leitvia_studio_init.
	 *
	 * @param \LeitviaStudio\Extension\Studio $studio Studio.
	 */
	public static function register( \LeitviaStudio\Extension\Studio $studio ): void {
		$studio->registry( 'checks' )->register(
			self::CHECK,
			array(
				'label'    => __( 'Page composition score', 'leitvia-studio' ),
				'scope'    => 'page',
				'callback' => array( self::class, 'page' ),
			),
			'leitvia-studio'
		);
	}

	/**
	 * Findings of the rules, like checkComposition() in Node: rule, index (position in slugs) and message.
	 *
	 * @param string[]             $slugs     Pattern slugs in page order.
	 * @param array<string, mixed> $contract  Contract data.
	 * @param string               $template  Template slug, '' to skip the hero template rule.
	 * @param array<int, string>   $tones     Tone per index in slugs from the blocks, see tones().
	 * @param int[]                $mirrored  Indexes in slugs of the sections with the media on the other side.
	 * @param string               $frame     Type of a page frame whose required and recommended kinds count, '' for none.
	 * @param int[]                $continued Indexes in slugs of the sections that continue the one before, see continued().
	 * @return list<array{rule: string, index: int, message: string, kind?: string}>
	 */
	public static function check( array $slugs, array $contract, string $template = '', array $tones = array(), array $mirrored = array(), string $frame = '', array $continued = array() ): array {
		$rules   = (array) ( $contract['compositionRules'] ?? array() );
		$by_slug = array();
		foreach ( array_merge( (array) ( $contract['patterns'] ?? array() ), (array) ( $contract['studioPatterns'] ?? array() ), (array) ( $contract['addonPatterns'] ?? array() ), (array) ( $contract['labPatterns'] ?? array() ) ) as $pattern ) {
			$by_slug[ $pattern['slug'] ] = $pattern;
		}
		$issues = array();
		$add    = static function ( string $rule, int $index, string $message ) use ( &$issues ): void {
			$issues[] = array(
				'rule'    => $rule,
				'index'   => $index,
				'message' => $message,
			);
		};

		$hero_templates = array();
		foreach ( (array) ( $contract['pageFrames'] ?? array() ) as $candidate ) {
			foreach ( $candidate['slots'] as $slot ) {
				if ( 'intro' === $slot['name'] && in_array( 'hook', $slot['roles'], true ) ) {
					$hero_templates[] = $candidate['template'];
				}
			}
		}
		// The dark twin of a template (page-dark, page-landing-dark) lays out the page as its light one does.
		$template = (string) preg_replace( '/-dark$/', '', $template );
		$titled   = ! in_array( $template, $hero_templates, true );
		$lead     = true;
		$fresh    = false;
		$relief   = false;
		$sections = array();
		foreach ( array_values( $slugs ) as $index => $slug ) {
			$pattern = $by_slug[ $slug ] ?? null;
			if ( isset( $pattern['pending'] ) ) {
				// The approval is no matter of design: a finding without points, the section counts as it will once approved.
				/* translators: 1: section number, 2: pattern reference. */
				$add( 'pendingPattern', $index, sprintf( __( 'Section %1$d uses %2$s, which waits for approval in the Pattern Lab; the score leaves the approval out.', 'leitvia-studio' ), $index + 1, $slug ) );
			}
			$prose = ! $pattern && self::prose( (string) $slug, $contract );
			$lead  = $lead && ! $pattern;
			if ( $prose && ( $titled || ! $lead ) ) {
				$fresh  = true;
				$relief = $relief || in_array( $slug, self::MEDIA_BLOCKS, true );
			} elseif ( $prose ) {
				/* translators: 1: section number, 2: block name, 3: template slug. */
				$add( 'unknownPattern', $index, sprintf( __( 'Section %1$d (%2$s) stands above the first section, but template %3$s starts with a hero; move it below the hero.', 'leitvia-studio' ), $index + 1, $slug, $template ) );
			} elseif ( ! $pattern && in_array( $slug, self::LAYOUT_BLOCKS, true ) ) {
				/* translators: 1: section number, 2: block name. */
				$add( 'unknownPattern', $index, sprintf( __( 'Section %1$d is a layout built by hand with %2$s; replace it with a pattern from leitvia/list-patterns. Text, lists, images, galleries and accordions between sections need no pattern.', 'leitvia-studio' ), $index + 1, $slug ) );
			} elseif ( ! $pattern ) {
				/* translators: 1: section number, 2: pattern slug. */
				$add( 'unknownPattern', $index, sprintf( __( 'Section %1$d uses unknown pattern %2$s; use a pattern from leitvia/list-patterns.', 'leitvia-studio' ), $index + 1, $slug ) );
			} elseif ( isset( $pattern['composition'] ) && 'frame' !== $pattern['composition']['role'] ) {
				if ( isset( $tones[ $index ] ) && 'image' !== ( $pattern['composition']['tone'] ?? '' ) ) {
					$pattern['composition']['tone'] = $tones[ $index ];
				}
				if ( in_array( $index, $mirrored, true ) ) {
					$pattern['composition']['layout'] = ( $pattern['composition']['layout'] ?? '' ) . '-mirrored';
				}
				$sections[] = $pattern + array(
					'index'    => $index,
					'n'        => $index + 1,
					'fresh'    => $fresh,
					'relief'   => $relief,
					'media'    => self::media( (string) $slug, $contract ),
					'headless' => in_array( $index, $continued, true ),
				);
				$fresh      = false;
				$relief     = false;
			}
		}

		$break_when = (array) ( $rules['breakWhen'] ?? array() );
		$is_break   = static function ( array $s ) use ( $break_when ): bool {
			if ( $s['media'] ) {
				return true;
			}
			foreach ( $break_when as $key => $values ) {
				if ( in_array( 'patterns' === $key ? $s['slug'] : ( $s['composition'][ $key ] ?? null ), (array) $values, true ) ) {
					return true;
				}
			}
			return false;
		};
		$hints      = array();
		foreach ( $break_when as $key => $values ) {
			$hints[] = ( 'patterns' === $key ? 'pattern' : $key ) . ' ' . self::or_list( (array) $values );
		}
		$hints[]    = 'a media section (video, gallery or wide image)';
		$break_hint = implode( '; ', $hints );
		$repeat     = (array) ( $rules['noAdjacentRepeat'] ?? array() );

		$plain_run   = 0;
		$run_start   = 0;
		$density_run = 0;
		$last_accent = null;
		$numbered    = 0;
		foreach ( $sections as $i => $s ) {
			$prev = $s['fresh'] ? null : ( $sections[ $i - 1 ] ?? null );
			$c    = $s['composition'];

			if ( '' !== $template && 'hero' === $s['area'] && ! in_array( $template, $hero_templates, true ) ) {
				/* translators: 1: section number, 2: template slug. */
				$add( 'heroTemplate', $s['index'], sprintf( __( 'Section %1$d is a hero, but template %2$s already provides the page title.', 'leitvia-studio' ), $s['n'], $template ) );
			}

			if ( ! empty( $rules['heroFirstOnly'] ) && 'hero' === $s['area'] && $i > 0 ) {
				/* translators: %d: section number. */
				$add( 'heroFirstOnly', $s['index'], sprintf( __( 'Section %d is a hero; only the first section may be a hero.', 'leitvia-studio' ), $s['n'] ) );
			}

			// A numbered sequence (kind numberedKind, steps): two in a row are a finding, a second one on the page a hint.
			if ( isset( $rules['numberedKind'] ) && in_array( $rules['numberedKind'], (array) ( $s['provides'] ?? array() ), true ) ) {
				if ( $prev && $prev['n'] === $numbered ) {
					/* translators: 1: section number, 2: next section number. */
					$add( 'numbered', $s['index'], sprintf( __( 'Sections %1$d and %2$d are both numbered sequences; merge them into one or replace one with a pattern without numbers.', 'leitvia-studio' ), $prev['n'], $s['n'] ) );
				} elseif ( $numbered ) {
					/* translators: 1: section number, 2: section number of the first numbered sequence. */
					$add( 'numberedPage', $s['index'], sprintf( __( 'Section %1$d is a second numbered sequence after section %2$d; one per page reads best, replace one with a pattern without numbers.', 'leitvia-studio' ), $s['n'], $numbered ) );
				}
				$numbered = $s['n'];
			}

			$joined = $prev && ( $s['headless'] || in_array( $prev['slug'], (array) ( $s['continues'] ?? array() ), true ) );
			if ( $prev && ! $joined && $prev['media'] === $s['media'] && $repeat && array_filter( $repeat, static fn( string $key ): bool => ( $prev['composition'][ $key ] ?? null ) !== ( $c[ $key ] ?? null ) ) === array() ) {
				$what = implode( '/', array_map( static fn( string $key ): string => (string) $c[ $key ], $repeat ) );
				/* translators: 1: section number, 2: next section number, 3: layout/tone. */
				$add( 'noAdjacentRepeat', $s['index'], sprintf( __( 'Sections %1$d and %2$d are both %3$s; give one of them another ground (backgroundColor surface or surface-alt on its outer block, or the block style Inverse), put its media on the other side (block style Media right), or move another section between them.', 'leitvia-studio' ), $prev['n'], $s['n'], $what ) );
			}

			$plain_run = $is_break( $s ) ? 0 : ( $s['relief'] ? 1 : $plain_run + 1 );
			if ( 1 === $plain_run ) {
				$run_start = $s['n'];
			}
			if ( isset( $rules['breakWithin'] ) && $plain_run === (int) $rules['breakWithin'] + 1 ) {
				/* translators: 1: first section number, 2: last section number, 3: list of breaks. */
				$add( 'breakWithin', $s['index'], sprintf( __( 'Sections %1$d to %2$d have no break; add one of: %3$s.', 'leitvia-studio' ), $run_start, $s['n'], $break_hint ) );
			}

			if ( 'accent' === $c['tone'] ) {
				$gap = (int) ( $rules['accentMinGap'] ?? 0 );
				if ( $last_accent && $i - $last_accent['i'] - 1 < $gap ) {
					/* translators: 1: section number, 2: next accent section number, 3: minimum gap. */
					$add( 'accentMinGap', $s['index'], sprintf( __( 'Sections %1$d and %2$d are both accent; keep at least %3$d sections between them.', 'leitvia-studio' ), $last_accent['n'], $s['n'], $gap ) );
				}
				$last_accent = array(
					'i' => $i,
					'n' => $s['n'],
				);
			}

			if ( $s['media'] ) {
				$density_run = 0;
				continue;
			}
			$alternates  = $prev && $prev['slug'] === $s['slug'] && ( $prev['composition']['tone'] ?? null ) !== ( $c['tone'] ?? null ) && ( $prev['composition']['layout'] ?? null ) !== ( $c['layout'] ?? null );
			$density_run = $prev && ! $prev['media'] && ! $alternates && $prev['composition']['density'] === $c['density'] ? $density_run + 1 : 1;
			if ( isset( $rules['maxDensityRun'] ) && $density_run === (int) $rules['maxDensityRun'] + 1 ) {
				/* translators: 1: section number, 2: number of sections, 3: density. */
				$add( 'maxDensityRun', $s['index'], sprintf( __( 'Section %1$d makes %2$d %3$s sections in a row; move a section of another density or a media section (video, gallery or wide image) between them.', 'leitvia-studio' ), $s['n'], $density_run, $c['density'] ) );
			}
		}

		$max = (int) ( $rules['maxSections'] ?? 0 );
		if ( $max > 0 && count( $sections ) > $max ) {
			/* translators: 1: number of sections, 2: maximum. */
			$add( 'maxSections', $sections[ $max ]['index'], sprintf( __( 'The page has %1$d sections; keep it at %2$d or fewer.', 'leitvia-studio' ), count( $sections ), $max ) );
		}

		$page_frame = self::frame( $frame, $contract );
		$filled     = array();
		foreach ( $sections as $s ) {
			$filled = array_merge( $filled, array_filter( (array) ( $s['provides'] ?? array() ), 'is_string' ), array( (string) ( $s['composition']['role'] ?? '' ) ) );
		}
		foreach ( array_combine( self::FRAME_RULES, array( 'requires', 'recommends' ) ) as $rule => $key ) {
			foreach ( array_values( array_diff( (array) ( $page_frame[ $key ] ?? array() ), $filled ) ) as $kind ) {
				$issues[] = array(
					'rule'    => $rule,
					'index'   => count( $slugs ),
					'message' => 'missingSection' === $rule
						/* translators: 1: page frame type, 2: section kind. */
						? sprintf( __( 'Page frame %1$s needs a section of kind %2$s; add a pattern that provides it (leitvia/list-patterns with provides %2$s).', 'leitvia-studio' ), $frame, $kind )
						/* translators: 1: page frame type, 2: section kind. */
						: sprintf( __( 'Page frame %1$s recommends a section of kind %2$s; add a pattern that provides it (leitvia/list-patterns with provides %2$s).', 'leitvia-studio' ), $frame, $kind ),
					'kind'    => (string) $kind,
				);
			}
		}

		return $issues;
	}

	/**
	 * Second part of the message for a page frame the contract does not list, after "The contract has no page frame of
	 * this type.": the frames it lists, and those without required sections, which also fit an internal page such as a
	 * style guide.
	 *
	 * @param array<string, mixed> $contract Contract data.
	 */
	public static function frame_list( array $contract ): string {
		$frames = array_filter( (array) ( $contract['pageFrames'] ?? array() ), 'is_array' );
		$free   = array_filter( $frames, static fn( array $frame ): bool => empty( $frame['requires'] ) );
		/* translators: 1: types of the page frames of the contract, such as home, service, about, 2: those of them without required sections. */
		return ' ' . sprintf( __( 'Page frames: %1$s. Without required sections: %2$s; one of these also fits an internal page such as a style guide.', 'leitvia-studio' ), implode( ', ', array_column( $frames, 'type' ) ), implode( ', ', array_column( $free, 'type' ) ) );
	}

	/**
	 * The page frame of a type, null for '' or a type the contract does not list.
	 *
	 * @param string               $type     Page frame type.
	 * @param array<string, mixed> $contract  Contract data.
	 * @return array<string, mixed>|null
	 */
	public static function frame( string $type, array $contract ): ?array {
		foreach ( '' === $type ? array() : (array) ( $contract['pageFrames'] ?? array() ) as $frame ) {
			if ( ( $frame['type'] ?? null ) === $type ) {
				return $frame;
			}
		}
		return null;
	}

	/**
	 * Findings and score, like scoreComposition() in Node: 100 minus compositionRules.scoring per finding, at least 0.
	 *
	 * @param string[]             $slugs     Pattern slugs in page order.
	 * @param array<string, mixed> $contract  Contract data.
	 * @param string               $template  Template slug or ''.
	 * @param array<int, string>   $tones     Tone per index in slugs, see tones().
	 * @param int[]                $mirrored  Indexes in slugs of the sections with the media on the other side.
	 * @param string               $frame     Type of a page frame, '' for none, see check().
	 * @param int[]                $continued Indexes in slugs of the sections that continue the one before, see continued().
	 * @return array{issues: list<array{rule: string, index: int, message: string, kind?: string}>, score: int}
	 */
	public static function score( array $slugs, array $contract, string $template = '', array $tones = array(), array $mirrored = array(), string $frame = '', array $continued = array() ): array {
		$issues  = self::check( $slugs, $contract, $template, $tones, $mirrored, $frame, $continued );
		$scoring = (array) ( $contract['compositionRules']['scoring'] ?? array() );
		$score   = 100;
		foreach ( $issues as $issue ) {
			$score -= (int) ( $scoring[ $issue['rule'] ] ?? 0 );
		}
		return array(
			'issues' => $issues,
			'score'  => max( 0, $score ),
		);
	}

	/**
	 * Score with concrete suggestions: per finding at a pattern section, up to three patterns of the same role, none
	 * deprecated, that remove the finding and raise the score when they replace that section; per kind a page frame
	 * needs or recommends, up to three patterns that provide it, to add (add).
	 *
	 * @param string[]             $slugs     Pattern slugs in page order.
	 * @param array<string, mixed> $contract  Contract data.
	 * @param string               $template  Template slug or ''.
	 * @param array<int, string>   $tones     Tone per index in slugs, see tones(); a replaced section loses its own.
	 * @param int[]                $mirrored  Indexes of the mirrored sections; a replaced section is not mirrored.
	 * @param string               $frame     Type of a page frame, '' for none, see check().
	 * @param int[]                $continued Indexes of the sections that continue the one before, see continued().
	 * @return array{issues: list<array<string, mixed>>, score: int, suggestions: list<array<string, mixed>>}
	 */
	public static function report( array $slugs, array $contract, string $template = '', array $tones = array(), array $mirrored = array(), string $frame = '', array $continued = array() ): array {
		$slugs                 = array_values( $slugs );
		$result                = self::score( $slugs, $contract, $template, $tones, $mirrored, $frame, $continued );
		$patterns              = array_merge( (array) ( $contract['patterns'] ?? array() ), (array) ( $contract['studioPatterns'] ?? array() ), (array) ( $contract['addonPatterns'] ?? array() ) );
		$roles                 = array_combine( array_column( $patterns, 'slug' ), array_column( array_column( $patterns, 'composition' ), 'role' ) );
		$replaced              = array_filter( array_combine( array_column( $patterns, 'slug' ), array_map( static fn( array $pattern ): bool => ! empty( $pattern['docs']['replacedBy'] ), $patterns ) ) );
		$result['suggestions'] = array();
		foreach ( $result['issues'] as $issue ) {
			if ( isset( $issue['kind'] ) ) {
				$kind                    = $issue['kind'];
				$add                     = array_slice( array_column( array_filter( $patterns, static fn( array $pattern ): bool => empty( $pattern['docs']['replacedBy'] ) && ( in_array( $kind, (array) ( $pattern['provides'] ?? array() ), true ) || ( $pattern['composition']['role'] ?? '' ) === $kind ) ), 'slug' ), 0, self::MAX_SUGGESTIONS );
				$result['suggestions'][] = array(
					'rule'         => $issue['rule'],
					'index'        => $issue['index'],
					'replace_with' => array(),
					'add'          => $add,
					/* translators: 1: finding, 2: pattern slugs. */
					'message'      => $add ? sprintf( __( '%1$s For example %2$s.', 'leitvia-studio' ), $issue['message'], self::or_list( $add ) ) : $issue['message'],
				);
				continue;
			}
			$role       = $roles[ $slugs[ $issue['index'] ] ] ?? '';
			$candidates = array();
			// ponytail: tries every pattern of the role, about 60 checks of a short list per finding; fine for pages.
			foreach ( $roles as $slug => $other ) {
				if ( '' === $role || $other !== $role || $slug === $slugs[ $issue['index'] ] || isset( $replaced[ $slug ] ) ) {
					continue;
				}
				$try                    = $slugs;
				$try[ $issue['index'] ] = $slug;
				$new                    = self::score( $try, $contract, $template, array_diff_key( $tones, array( $issue['index'] => true ) ), array_diff( $mirrored, array( $issue['index'] ) ), $frame, $continued );
				$same                   = array_filter( $new['issues'], static fn( array $found ): bool => $found['rule'] === $issue['rule'] && $found['index'] === $issue['index'] );
				if ( ! $same && $new['score'] > $result['score'] ) {
					$candidates[ $slug ] = $new['score'];
				}
			}
			arsort( $candidates );
			$replace = array_slice( array_keys( $candidates ), 0, self::MAX_SUGGESTIONS );
			$text    = $issue['message'];
			if ( $replace ) {
				/* translators: 1: finding, 2: section number, 3: pattern slugs. */
				$text = sprintf( __( '%1$s Replace section %2$d with %3$s.', 'leitvia-studio' ), $issue['message'], $issue['index'] + 1, self::or_list( $replace ) );
			}
			$result['suggestions'][] = array(
				'rule'         => $issue['rule'],
				'index'        => $issue['index'],
				'replace_with' => $replace,
				'message'      => $text,
			);
		}
		return $result;
	}

	/**
	 * Contract data with labPatterns: the approved Lab patterns among the slugs, each with area and composition of the
	 * theme pattern it varies, itself or through the Lab pattern it is a variant of, and the approved patterns outside
	 * the contract whose approval set a composition, with that composition and provides. Lab drafts, Lab patterns in
	 * review and unreviewed patterns outside the contract join with pending (their effective status): check() names them
	 * as pendingPattern without points, so the score rates the design and not the approval. Deprecated and deleted
	 * ones stay unknown.
	 *
	 * @param string[]             $slugs    Pattern slugs.
	 * @param array<string, mixed> $contract Contract data.
	 * @return array<string, mixed>
	 */
	public static function lab( array $slugs, array $contract ): array {
		$lab = array();
		foreach ( array_unique( $slugs ) as $slug ) {
			$slug = (string) $slug;
			$id   = preg_match( '/^block:([1-9]\d*)$/D', $slug, $match ) ? (int) $match[1] : 0;
			$ref  = $id ? $slug : 'pattern:' . $slug;
			$own  = $id && 'wp_block' === get_post_type( $id ) && 'trash' !== get_post_status( $id );
			if ( ( $own || ( ! $id && Foreign_Patterns::is_foreign( $slug ) ) ) && 'deprecated' !== Status::own( $ref ) && 'approved' !== Status::effective( $ref ) ) {
				$lab[] = array(
					'slug'    => $slug,
					'pending' => Status::effective( $ref ),
				) + ( $own ? self::source( $id, $contract ) : array( 'area' => '' ) );
			} elseif ( $own && 'approved' === Status::effective( $slug ) ) {
				$lab[] = array( 'slug' => $slug ) + self::source( $id, $contract );
			} elseif ( ! $id && Foreign_Patterns::is_foreign( $slug ) && 'approved' === Status::effective( 'pattern:' . $slug ) ) {
				$review = Foreign_Patterns::review( $slug );
				if ( null !== $review && $review['composition'] ) {
					$lab[] = array(
						'slug'        => $slug,
						'area'        => '', // The check reads area of every section.
						'composition' => $review['composition'],
						'provides'    => $review['provides'],
					);
				}
			}
		}
		$contract['labPatterns'] = $lab;
		return $contract;
	}

	/**
	 * Area and composition of the theme or Studio pattern a Lab pattern varies, itself or through the Lab pattern it is
	 * a variant of; empty for a Lab pattern of its own.
	 *
	 * @param int                  $id       Post ID of the Lab pattern.
	 * @param array<string, mixed> $contract Contract data.
	 * @return array<string, mixed>
	 */
	public static function source( int $id, array $contract ): array {
		$of   = (int) get_post_meta( $id, '_leitvia_lab_variant_of', true );
		$slug = (string) get_post_meta( $of ? $of : $id, '_leitvia_lab_source_pattern', true );
		foreach ( array_merge( (array) ( $contract['patterns'] ?? array() ), (array) ( $contract['studioPatterns'] ?? array() ), (array) ( $contract['addonPatterns'] ?? array() ) ) as $pattern ) {
			if ( '' !== $slug && ( $pattern['slug'] ?? null ) === $slug ) {
				return array_intersect_key( $pattern, array_flip( array( 'area', 'composition' ) ) );
			}
		}
		return array();
	}

	/**
	 * Section slugs of block markup: metadata.patternName of each root block (block:<ID> for a Lab pattern), the block
	 * name for a root block without one, or the name of the first block of LAYOUT_BLOCKS in it: a group around columns
	 * is a layout built by hand, a group around text is text. Template parts are frames and skipped. Content without
	 * any patternName is no composed page: empty list.
	 *
	 * @param string $content Block markup.
	 * @return list<string>
	 */
	public static function sections( string $content ): array {
		$slugs   = array();
		$pattern = false;
		foreach ( self::roots( $content ) as $block ) {
			$name    = (string) ( $block['blockName'] ?? '' );
			$from    = (string) ( $block['attrs']['metadata']['patternName'] ?? '' );
			$pattern = $pattern || '' !== $from;
			$ref     = Status::of_name( $from );
			$layout  = '' === $from ? self::find( array( $block ), static fn( array $inner ): bool => in_array( $inner['blockName'] ?? '', self::LAYOUT_BLOCKS, true ) ) : null;
			$name    = $layout ? (string) $layout['blockName'] : $name;
			$slugs[] = '' !== $from ? ( str_starts_with( $ref, 'block:' ) ? $ref : $from ) : ( '' !== $name ? $name : 'core/freeform' );
		}
		return $pattern ? $slugs : array();
	}

	/**
	 * Tones the root blocks of block markup set themselves, by index as in sections(): ink for the style Inverse or an
	 * ink ground, otherwise the ground as it is set, a palette slug such as accent, surface or surface-alt (also one of
	 * a kit), a custom color or a gradient. A stage pattern switched to Inverse is a dark band, not the light tone of
	 * its pattern, and a section moved from surface to surface-alt no longer repeats its neighbor.
	 *
	 * @param string $content Block markup.
	 * @return array<int, string>
	 */
	public static function tones( string $content ): array {
		$tones = array();
		foreach ( self::roots( $content ) as $index => $block ) {
			$attrs = (array) ( $block['attrs'] ?? array() );
			$bg    = $attrs['backgroundColor'] ?? $attrs['style']['color']['background'] ?? $attrs['gradient'] ?? $attrs['style']['color']['gradient'] ?? null;
			if ( 'ink' === $bg || self::has_class( $block, 'is-style-inverse' ) ) {
				$tones[ $index ] = 'ink';
			} elseif ( is_string( $bg ) && '' !== $bg ) {
				$tones[ $index ] = $bg;
			}
		}
		return $tones;
	}

	/**
	 * Indexes, as in sections(), of the sections whose media stands on the other side: a block with the style Media
	 * right or a Media & Text block with the media on the right, anywhere in the section. Such a section does not
	 * repeat the layout of a neighbor with the media on the left.
	 *
	 * @param string $content Block markup.
	 * @return list<int>
	 */
	public static function mirrored( string $content ): array {
		$test = static fn( array $block ): bool => self::has_class( $block, 'is-style-media-right' ) || ( 'core/media-text' === ( $block['blockName'] ?? '' ) && 'right' === ( $block['attrs']['mediaPosition'] ?? '' ) );
		return array_keys( array_filter( self::roots( $content ), static fn( array $block ): bool => null !== self::find( array( $block ), $test ) ) );
	}

	/**
	 * Indexes, as in sections(), of the sections without a heading of their own: headings of their entries (h3 and
	 * below) but no h1 or h2, such as tiles below the heading of the section before. They continue that section and
	 * repeat nothing next to it.
	 *
	 * @param string $content Block markup.
	 * @return list<int>
	 */
	public static function continued( string $content ): array {
		$level = static fn( array $block ): int => 'core/post-title' === ( $block['blockName'] ?? '' ) ? 1 : ( 'core/heading' === ( $block['blockName'] ?? '' ) ? (int) ( $block['attrs']['level'] ?? 2 ) : 0 );
		return array_keys(
			array_filter(
				self::roots( $content ),
				static fn( array $block ): bool => null === self::find( array( $block ), static fn( array $inner ): bool => in_array( $level( $inner ), array( 1, 2 ), true ) ) && null !== self::find( array( $block ), static fn( array $inner ): bool => $level( $inner ) > 2 )
			)
		);
	}

	/**
	 * Block IDs of the sections by index as in sections(), '' for a block without one.
	 *
	 * @param string $content Block markup.
	 * @return list<string>
	 */
	public static function ids( string $content ): array {
		return array_map( array( Block_Ids::class, 'id' ), self::roots( $content ) );
	}

	/**
	 * Whether a slug that is no pattern is running text: a core block outside LAYOUT_BLOCKS, a block of INTRO_BLOCKS
	 * or another registered block type (contract data may name them as proseBlocks, as the fixtures do).
	 *
	 * @param string               $slug     Slug of a section.
	 * @param array<string, mixed> $contract Contract data.
	 */
	private static function prose( string $slug, array $contract ): bool {
		if ( in_array( $slug, self::LAYOUT_BLOCKS, true ) ) {
			return false;
		}
		if ( str_starts_with( $slug, 'core/' ) || in_array( $slug, self::INTRO_BLOCKS, true ) ) {
			return true;
		}
		return isset( $contract['proseBlocks'] ) ? in_array( $slug, (array) $contract['proseBlocks'], true ) : \WP_Block_Type_Registry::get_instance()->is_registered( $slug );
	}

	/**
	 * Whether a pattern is a media section: its markup holds a video or an embed, or an image, a gallery or a cover
	 * aligned wide or full. Read from the registered pattern, so a new pattern counts without a list of names
	 * (contract data may name them as mediaPatterns, as the fixtures do).
	 * ponytail: judged by the markup of the pattern, not of the page; read the section of the page if edits ever
	 * remove or add the media of a section.
	 *
	 * @param string               $slug     Pattern slug, block:<ID> for a Lab pattern.
	 * @param array<string, mixed> $contract Contract data.
	 */
	private static function media( string $slug, array $contract ): bool {
		static $cache = array();
		if ( isset( $contract['mediaPatterns'] ) ) {
			return in_array( $slug, (array) $contract['mediaPatterns'], true );
		}
		if ( ! isset( $cache[ $slug ] ) ) {
			$pattern        = \WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );
			$content        = str_starts_with( $slug, 'block:' ) ? (string) get_post_field( 'post_content', (int) substr( $slug, 6 ), 'raw' ) : (string) ( is_array( $pattern ) ? ( $pattern['content'] ?? '' ) : '' );
			$cache[ $slug ] = null !== self::find(
				parse_blocks( $content ),
				static fn( array $block ): bool => 1 === preg_match( '#/(video|embed)$#D', (string) ( $block['blockName'] ?? '' ) )
					|| ( in_array( $block['blockName'] ?? '', array( 'core/image', 'core/gallery', 'core/cover' ), true ) && in_array( $block['attrs']['align'] ?? '', array( 'wide', 'full' ), true ) )
			);
		}
		return $cache[ $slug ];
	}

	/**
	 * Height in pixels at 1440 x 900 and 390 x 844 of what the measured models of docs.firstScreen leave out: the
	 * service bar of the header pattern header-utility (class leitvia-service-bar, above the stage) and the breadcrumbs
	 * of the test pages (below the header, missing on the front page).
	 * ponytail: measured once on the theme with the stages of tests/e2e/first-screen.spec.mjs; a header of its own
	 * build is not known.
	 */
	public const FIRST_SCREEN_EXTRA = array(
		'service_bar' => array(
			'1440x900' => 38,
			'390x844'  => 65,
		),
		'breadcrumbs' => array(
			'1440x900' => 56,
			'390x844'  => 48,
		),
	);

	/**
	 * Finding firstScreen (no points) for a saved page whose first section holds the h1 and a button: the first button
	 * ends below the first screen at 1440 x 900 or 390 x 844. A stage with a measured model (docs.firstScreen per size:
	 * characters per line and line height of the h1 and of the text, and the room, the growth in pixels the stage takes
	 * before the button leaves the window, below the breadcrumbs of a landing page) is judged by the lines its texts
	 * take: each line beyond the first of the heading and of each paragraph or list item before the button counts its
	 * line height, a service bar in the header counts too, and the front page gets the room of the breadcrumbs back
	 * (tests/e2e/first-screen.spec.mjs keeps the models true). Without a model the section is held to the lengths of
	 * docs.contentLength, else heading 70 and text 220 characters, and the finding only says the button may fall below.
	 * ponytail: lines from the average characters per line of a sample text; long words and other fonts shift them.
	 *
	 * @param string               $content  Block markup of the page.
	 * @param array<string, mixed> $contract Contract data.
	 * @param array<string, bool>  $page     service_bar (the header has one) and front (the page is the front page).
	 * @return array{rule: string, index: int, message: string}|null
	 */
	public static function first_screen( string $content, array $contract, array $page = array() ): ?array {
		$first = self::roots( $content )[0] ?? null;
		if ( ! $first || ! self::find( array( $first ), static fn( array $block ): bool => 'core/heading' === ( $block['blockName'] ?? '' ) && 1 === (int) ( $block['attrs']['level'] ?? 2 ) ) ) {
			return null;
		}
		$heading = 0;
		$texts   = array();
		$button  = false;
		$walk    = static function ( array $blocks ) use ( &$walk, &$heading, &$texts, &$button ): void {
			foreach ( $blocks as $block ) {
				$name = (string) ( $block['blockName'] ?? '' );
				if ( $button || 'core/buttons' === $name || 'core/button' === $name ) {
					$button = true;
					return;
				}
				$length = mb_strlen( trim( wp_strip_all_tags( (string) ( $block['innerHTML'] ?? '' ) ) ) );
				if ( 'core/heading' === $name && 1 === (int) ( $block['attrs']['level'] ?? 2 ) ) {
					$heading = $length;
				} elseif ( in_array( $name, array( 'core/paragraph', 'core/list-item' ), true ) && $length > 0 ) {
					$texts[] = $length;
				}
				$walk( (array) ( $block['innerBlocks'] ?? array() ) );
			}
		};
		$walk( array( $first ) );
		if ( ! $button ) {
			return null;
		}
		$slug = (string) ( $first['attrs']['metadata']['patternName'] ?? '' );
		$docs = array();
		foreach ( array( 'patterns', 'studioPatterns', 'addonPatterns' ) as $list ) {
			foreach ( (array) ( $contract[ $list ] ?? array() ) as $pattern ) {
				if ( '' !== $slug && ( $pattern['slug'] ?? '' ) === $slug ) {
					$docs = (array) ( $pattern['docs'] ?? array() );
				}
			}
		}
		$models = array_filter( (array) ( $docs['firstScreen'] ?? array() ), static fn( $model ): bool => is_array( $model ) && 5 === count( $model ) && min( $model ) > 0 );
		if ( $models ) {
			$over = array();
			foreach ( $models as $size => $model ) {
				[ $h_cpl, $h_line, $t_cpl, $t_line, $room ] = array_map( 'intval', array_values( $model ) );
				$grow                                       = ( max( 1, (int) ceil( $heading / $h_cpl ) ) - 1 ) * $h_line;
				foreach ( $texts as $text ) {
					$grow += ( (int) ceil( $text / $t_cpl ) - 1 ) * $t_line;
				}
				$grow += ! empty( $page['service_bar'] ) ? (int) ( self::FIRST_SCREEN_EXTRA['service_bar'][ $size ] ?? 0 ) : 0;
				$room += ! empty( $page['front'] ) ? (int) ( self::FIRST_SCREEN_EXTRA['breadcrumbs'][ $size ] ?? 0 ) : 0;
				if ( $grow > $room ) {
					/* translators: 1: window size such as 390 x 844, 2: pixels */
					$over[] = sprintf( __( 'at %1$s by about %2$d px', 'leitvia-studio' ), str_replace( 'x', ' x ', (string) $size ), $grow - $room );
				}
			}
			return $over ? array(
				'rule'    => 'firstScreen',
				'index'   => 0,
				/* translators: 1: list such as at 390 x 844 by about 120 px, 2: characters of the heading, 3: characters of the text before the button. */
				'message' => sprintf( __( 'The first button of the stage ends below the first screen %1$s (estimated from the lines of the heading, %2$d characters, and of the text before the button, %3$d characters). Shorten the heading or the text, or move the buttons above the text.', 'leitvia-studio' ), implode( ', ', $over ), $heading, array_sum( $texts ) ),
			) : null;
		}
		$length      = (array) ( $docs['contentLength'] ?? array() );
		$text        = array_sum( $texts );
		$max_heading = (int) ( $length['heading'][1] ?? 70 );
		$max_text    = (int) ( $length['text'][1] ?? 220 );
		if ( $heading <= $max_heading && $text <= $max_text ) {
			return null;
		}
		return array(
			'rule'    => 'firstScreen',
			'index'   => 0,
			/* translators: 1: characters of the heading, 2: most characters of the heading, 3: characters of the text before the button, 4: most characters of that text. */
			'message' => sprintf( __( 'The first button of the stage may fall below the first screen at 1440 x 900 or 390 x 844: the heading has %1$d characters (at most %2$d), the text before the button %3$d (at most %4$d). Shorten the heading or the text, or move the buttons above the text.', 'leitvia-studio' ), $heading, $max_heading, $text, $max_text ),
		);
	}

	/**
	 * First block, inner blocks included, that passes the test.
	 *
	 * @param array<int|string, array<string, mixed>> $blocks Parsed blocks.
	 * @param callable                                $test   Gets a block, returns bool.
	 * @return array<string, mixed>|null
	 */
	private static function find( array $blocks, callable $test ): ?array {
		foreach ( $blocks as $block ) {
			$found = $test( $block ) ? $block : self::find( (array) ( $block['innerBlocks'] ?? array() ), $test );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	/**
	 * Whether className of a block holds the class.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @param string               $name  Class name.
	 */
	private static function has_class( array $block, string $name ): bool {
		return in_array( $name, explode( ' ', (string) ( $block['attrs']['className'] ?? '' ) ), true );
	}

	/**
	 * Root blocks of block markup without template parts: the sections of sections() and tones().
	 *
	 * @param string $content Block markup.
	 * @return list<array<string, mixed>>
	 */
	private static function roots( string $content ): array {
		return array_values( array_filter( Block_Ids::blocks( parse_blocks( $content ) ), static fn( array $block ): bool => 'core/template-part' !== ( $block['blockName'] ?? '' ) ) );
	}

	/**
	 * Check leitvia/composition: a warning when the page scores below the minimum score and, for a write to an existing
	 * post, below the score of the saved page. Pages without patterns and post types without a front end are skipped.
	 *
	 * @param string               $content Block markup.
	 * @param array<string, mixed> $context post, post_type, ability, template, frame (else the frame of the saved page),
	 *                                      design (else the design reason of the saved page): with a reason no warning.
	 * @return list<array<string, mixed>>
	 */
	public static function page( string $content, array $context ): array {
		$contract = leitvia_studio_contract();
		$slugs    = is_post_type_viewable( (string) ( $context['post_type'] ?? '' ) ) ? self::sections( $content ) : array();
		$post     = (int) ( $context['post'] ?? 0 );
		$design   = (string) ( $context['design'] ?? ( $post ? get_post_meta( $post, self::DESIGN_META, true ) : '' ) );
		if ( ! $slugs || ! $contract->is_valid() || '' !== $design ) {
			return array();
		}
		$template = (string) ( $context['template'] ?? ( $post ? get_page_template_slug( $post ) : '' ) );
		$frame    = (string) ( $context['frame'] ?? ( $post ? get_post_meta( $post, self::FRAME_META, true ) : '' ) );
		// A write is measured against the saved page too; the audit reports the saved page as it is.
		$compare = $post && 'leitvia/audit-site' !== ( $context['ability'] ?? '' );
		$saved   = $compare ? self::sections( (string) get_post_field( 'post_content', $post, 'raw' ) ) : array();
		$data    = self::lab( array_merge( $slugs, $saved ), $contract->data() );
		$report  = self::report( $slugs, $data, $template, self::tones( $content ), self::mirrored( $content ), $frame, self::continued( $content ) );
		$min     = (int) Gateway::settings()['min_composition_score'];
		$raw     = $compare ? (string) get_post_field( 'post_content', $post, 'raw' ) : '';
		$before  = $compare ? self::score( $saved, $data, $template, self::tones( $raw ), self::mirrored( $raw ), $frame, self::continued( $raw ) )['score'] : 101;
		if ( $report['score'] >= $min || $report['score'] >= $before ) {
			return array();
		}
		return array(
			array(
				'check'       => self::CHECK,
				'severity'    => 'warning',
				'block'       => '',
				/* translators: 1: score, 2: minimum score. */
				'message'     => sprintf( __( 'The composition scores %1$d of 100, below the minimum of %2$d.', 'leitvia-studio' ), $report['score'], $min ),
				'fix'         => implode( ' ', array_column( $report['suggestions'], 'message' ) ),
				'score'       => $report['score'],
				'suggestions' => $report['suggestions'],
			),
		);
	}

	/**
	 * "a, b or c".
	 *
	 * @param string[] $values Values.
	 */
	private static function or_list( array $values ): string {
		$last = array_pop( $values );
		return $values ? implode( ', ', $values ) . ' or ' . $last : (string) $last;
	}
}
