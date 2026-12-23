<?php
/**
 * Read ability for the composition check.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway\Abilities;

use LeitviaStudio\Gateway;

defined( 'ABSPATH' ) || exit;

/**
 * Ability leitvia/check-composition: findings, score and suggestions for a list of pattern slugs or a saved page.
 */
final class Read_Composition {

	public const MAX_SLUGS = 40;

	/**
	 * Registers the ability. Runs on leitvia_studio_init.
	 */
	public static function register(): void {
		$finding = array(
			'type'       => 'object',
			'properties' => array(
				'rule'    => array( 'type' => 'string' ),
				'index'   => array( 'type' => 'integer' ),
				'block'   => array( 'type' => 'string' ),
				'message' => array( 'type' => 'string' ),
				'kind'    => array( 'type' => 'string' ),
			),
		);
		Gateway\Abilities::read(
			'leitvia/check-composition',
			__( 'Check composition', 'leitvia-studio' ),
			__( 'Scores a page against the composition rules of the contract: pattern slugs in page order, or a post ID to read the sections of a saved page. With frame the page also needs the sections its page frame requires. Returns the findings (rule, section index, what to do), the score from 100 down, the minimum score for autonomous writes and per finding up to three patterns that would fix it.', 'leitvia-studio' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'slugs'     => array(
						'type'     => 'array',
						'items'    => array(
							'type'      => 'string',
							'maxLength' => 100,
						),
						'maxItems' => self::MAX_SLUGS,
					),
					'tones'     => array(
						'type'                 => 'object',
						'description'          => __( 'Tone per 0-based index in slugs for sections whose ground an edit changes, for example {"2": "ink"} for a third section with className is-style-inverse, or the slug of its backgroundColor such as surface-alt. With post it replaces what the page sets for that section. An empty tone ("") keeps the tone of the pattern, or of the page with post.', 'leitvia-studio' ),
						'additionalProperties' => array(
							'type'    => 'string',
							'pattern' => '^[a-z0-9-]{0,40}$',
						),
					),
					'mirrored'  => array(
						'type'        => 'array',
						'description' => __( '0-based indexes in slugs of the sections an edit gives the block style Media right, for example [3]. A saved page reads them from its blocks.', 'leitvia-studio' ),
						'items'       => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'maxItems'    => self::MAX_SLUGS,
					),
					'continued' => array(
						'type'        => 'array',
						'description' => __( '0-based indexes in slugs of the sections an edit leaves only the h3 of their entries, such as tiles below offers: they continue the section before. A saved page reads them from its blocks.', 'leitvia-studio' ),
						'items'       => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'maxItems'    => self::MAX_SLUGS,
					),
					'post'      => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'template'  => array(
						'type'        => 'string',
						'maxLength'   => 100,
						'description' => __( 'Template slug, for example page-landing; for a post its saved template is used.', 'leitvia-studio' ),
					),
					'frame'     => array(
						'type'        => 'string',
						'maxLength'   => 40,
						'description' => __( 'Type of a page frame of the contract, for example hub or service, whose required and recommended sections count; for a post the frame it was composed for.', 'leitvia-studio' ),
					),
					'design'    => array(
						'type'        => 'string',
						'maxLength'   => 300,
						'description' => __( 'Reason of an approved design (design of compose-page or set-page-structure); with one, min_score holds nothing back.', 'leitvia-studio' ),
					),
				),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'sections'     => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'issues'       => array(
						'type'  => 'array',
						'items' => $finding,
					),
					'score'        => array( 'type' => 'integer' ),
					'frame'        => array( 'type' => 'string' ),
					'min_score'    => array( 'type' => 'integer' ),
					'design'       => array( 'type' => 'string' ),
					'suggestions'  => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
					'unregistered' => array( 'type' => 'object' ),
				),
			),
			array( self::class, 'check' ),
			details: __( 'Scores a page against the composition rules of the contract: pass pattern slugs in page order (block:<ID> for a Lab pattern; only approved ones count as known), or a post ID to read the sections of a saved page from metadata.patternName. A saved page counts as built: the ground each section sets (backgroundColor, block style Inverse) instead of the tone of its pattern, and the side of its media (block style Media right); a section with only the h3 of its entries continues the one before, and the same pattern on another ground and side starts the density run anew. With slugs, name them yourself: tones for the sections an edit will give another ground, mirrored for those it will give the block style Media right, continued for those whose heading it removes, each by 0-based index. Text, lists, images, galleries and accordions between the sections are running text and no finding. A section with a video, a gallery or a wide image is a break and stands outside the density run. With frame (or the frame a saved page was composed for) the page also needs a section of every kind the page frame requires (missingSection, 10 points) and is told about the kinds it recommends (recommendedSection, no points); both carry the kind and the index after the last section, and their suggestions name patterns to add. Returns the findings (rule, 0-based section index, for a post the block ID, and what to do), the score from 100 down, the minimum score for autonomous writes and per finding up to three patterns that would fix it. For a post also unregistered: block types that render nothing, the finding newsTopic (no points) when the page has the pattern Related news without a topic of its news, and the finding firstScreen (no points) when the first button of the stage ends below the first screen at 1440 x 900 or 390 x 844: estimated from the lines of the heading and the text before it with the measured model of the stage pattern and the service bar of the header, or for a stage without a model from the lengths its pattern allows.', 'leitvia-studio' )
		);
	}

	/**
	 * Execute callback.
	 *
	 * @param mixed $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function check( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$post     = (int) ( $input['post'] ?? 0 );
		$template = sanitize_key( (string) ( $input['template'] ?? '' ) );
		$frame    = sanitize_key( (string) ( $input['frame'] ?? '' ) );
		$unknown  = array();
		$tones    = array();
		$mirrored = array();
		$joined   = array();
		$ids      = array();
		if ( $post ) {
			if ( ! Gateway\Scope::readable( $post ) ) {
				return Gateway\Rejection::make( 'leitvia_out_of_scope', __( 'Agents may not read this object. Only published or draft content of the allowed post types is open to them, content behind a password only to users who may edit it.', 'leitvia-studio' ), 403, 'scope', array( 'post' => $post ), '', 'never' );
			}
			$content  = (string) get_post_field( 'post_content', $post, 'raw' );
			$slugs    = Gateway\Composition::sections( $content );
			$tones    = Gateway\Composition::tones( $content );
			$mirrored = Gateway\Composition::mirrored( $content );
			$joined   = Gateway\Composition::continued( $content );
			$ids      = Gateway\Composition::ids( $content );
			$template = '' !== $template ? $template : (string) get_page_template_slug( $post );
			$frame    = '' !== $frame ? $frame : (string) get_post_meta( $post, Gateway\Composition::FRAME_META, true );
			$unknown  = Gateway\Content_Checks::unregistered_types( $content );
		} else {
			$slugs = array_slice( array_map( 'strval', (array) ( $input['slugs'] ?? array() ) ), 0, self::MAX_SLUGS );
		}
		foreach ( (array) ( $input['tones'] ?? array() ) as $index => $tone ) {
			// An empty tone is the standard: the tone of the pattern, or what the saved page sets.
			if ( isset( $slugs[ (int) $index ] ) && is_string( $tone ) && preg_match( '/^[a-z0-9-]{1,40}$/D', $tone ) ) {
				$tones[ (int) $index ] = $tone;
			}
		}
		$mirrored = array_merge( $mirrored, array_map( 'intval', (array) ( $input['mirrored'] ?? array() ) ) );
		$joined   = array_merge( $joined, array_map( 'intval', (array) ( $input['continued'] ?? array() ) ) );
		if ( ! $slugs ) {
			// A page of Custom HTML has no sections to score; the finding of the audit says what it is instead.
			$own = $post ? Read_Audit::own_build( (string) get_post_field( 'post_content', $post, 'raw' ) ) : array();
			return Gateway\Rejection::make( 'leitvia_invalid_input', __( 'Pass pattern slugs, or a post whose sections come from patterns.', 'leitvia-studio' ) . ( $own ? ' ' . $own[0]['message'] . ' ' . $own[0]['fix'] : '' ), 400, 'input', $post ? array( 'post' => $post ) : array(), 'leitvia/list-patterns', 'once', ( $unknown ? array( 'unregistered' => $unknown ) : array() ) + ( $own ? array( 'findings' => $own ) : array() ) );
		}
		$data = leitvia_studio_contract()->data();
		if ( '' !== $frame && ! Gateway\Composition::frame( $frame, $data ) ) {
			return Gateway\Rejection::make( 'leitvia_invalid_input', __( 'The contract has no page frame of this type.', 'leitvia-studio' ) . Gateway\Composition::frame_list( $data ), 400, 'frame', $post ? array( 'post' => $post ) : array(), 'leitvia/get-contract', 'once' );
		}
		$report = Gateway\Composition::report( $slugs, Gateway\Composition::lab( $slugs, $data ), $template, $tones, $mirrored, $frame, $joined );
		foreach ( array( 'issues', 'suggestions' ) as $key ) {
			foreach ( $report[ $key ] as $at => $item ) {
				if ( '' !== ( $ids[ $item['index'] ] ?? '' ) ) {
					$report[ $key ][ $at ]['block'] = $ids[ $item['index'] ];
				}
			}
		}
		// The section Related news without a topic costs no points; the finding says what it shows instead.
		$news = $post ? \LeitviaStudio\Seo\Related_News::untopical( $post, (string) get_post_field( 'post_content', $post, 'raw' ) ) : null;
		if ( $news ) {
			$index              = (int) array_search( 'leitvia/teaser-related-news', $slugs, true );
			$report['issues'][] = array(
				'rule'    => 'newsTopic',
				'index'   => $index,
				'message' => $news['message'] . ' ' . $news['fix'],
			) + ( '' !== ( $ids[ $index ] ?? '' ) ? array( 'block' => $ids[ $index ] ) : array() );
		}
		// The first button of the stage out of the first screen costs no points either; the finding says what to shorten.
		$header = $post ? get_block_template( get_stylesheet() . '//header', 'wp_template_part' ) : null;
		$screen = $post ? Gateway\Composition::first_screen(
			(string) get_post_field( 'post_content', $post, 'raw' ),
			$data,
			array(
				'service_bar' => $header && str_contains( (string) $header->content, 'leitvia-service-bar' ),
				'front'       => (int) get_option( 'page_on_front' ) === $post,
			)
		) : null;
		if ( $screen ) {
			$report['issues'][] = $screen + ( '' !== ( $ids[0] ?? '' ) ? array( 'block' => $ids[0] ) : array() );
		}
		// A design exception: the score stays as it is, but no write is held back below min_score.
		$design = sanitize_text_field( (string) ( $input['design'] ?? ( $post ? get_post_meta( $post, Gateway\Composition::DESIGN_META, true ) : '' ) ) );
		return ( $unknown ? array( 'unregistered' => $unknown ) : array() ) + array( 'sections' => $slugs ) + ( '' !== $frame ? array( 'frame' => $frame ) : array() ) + $report + array( 'min_score' => (int) Gateway\Gateway::settings()['min_composition_score'] ) + ( '' !== $design ? array( 'design' => $design ) : array() );
	}
}
