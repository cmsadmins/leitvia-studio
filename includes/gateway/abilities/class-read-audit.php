<?php
/**
 * Read ability for the site audit.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway\Abilities;

use LeitviaStudio\Blocks\Animation;
use LeitviaStudio\Blocks\Mega_Menu;
use LeitviaStudio\Gateway;
use LeitviaStudio\Lab\Status;
use LeitviaStudio\News\Schema;
use LeitviaStudio\Organization\Organization;

defined( 'ABSPATH' ) || exit;

/**
 * Ability leitvia/audit-site: the content checks over published content, page by page, plus classic content,
 * deprecated patterns, token drift, internal links without a target, links of the rendered page that lead nowhere, what
 * a screen reader finds no name or label for on the rendered page (unnamed()) and a page language its text does not have,
 * pages that look like legal texts without a page kind, placeholders left on legal pages, uneven motion (motion()) and
 * buttons with fixed colors (button_colors()). The first page adds findings about the whole site under site: a site
 * closed to search engines, change packages left open for more than a day, a missing imprint, contact or editorial page, and recent news without a large image or
 * whose author has no biography, and saved templates that replace a file of the theme (replaces_file()).
 */
final class Read_Audit {

	public const MAX_LIMIT = 20;

	/**
	 * Fewest characters of Custom HTML that make a page or template a layout of its own, see own_build().
	 */
	public const CUSTOM_MIN = 200;

	/**
	 * Seconds one page of the audit may take before it ends early with the cursor.
	 */
	public const TIME_BUDGET = 10;

	/**
	 * Places a finding of unnamed() lists at most.
	 */
	public const PLACES_LISTED = 5;

	/**
	 * Slugs that look like a legal text, with the page kind they should carry.
	 */
	public const LEGAL_SLUGS = array(
		'imprint'                         => 'imprint',
		'impressum'                       => 'imprint',
		'legal-notice'                    => 'imprint',
		'privacy'                         => 'privacy',
		'privacy-policy'                  => 'privacy',
		'datenschutz'                     => 'privacy',
		'datenschutzerklaerung'           => 'privacy',
		'datenschutzerklarung'            => 'privacy',
		'terms'                           => 'terms',
		'terms-of-service'                => 'terms',
		'terms-and-conditions'            => 'terms',
		'agb'                             => 'terms',
		'withdrawal'                      => 'withdrawal',
		'cancellation-policy'             => 'withdrawal',
		'widerruf'                        => 'withdrawal',
		'widerrufsbelehrung'              => 'withdrawal',
		'accessibility'                   => 'accessibility',
		'accessibility-statement'         => 'accessibility',
		'barrierefreiheit'                => 'accessibility',
		'erklaerung-zur-barrierefreiheit' => 'accessibility',
		'barrierefreiheitserklaerung'     => 'accessibility',
	);

	/**
	 * Slugs of the editorial and contact page, with their page kind; site() also accepts the imprint slugs of
	 * LEGAL_SLUGS.
	 */
	public const PAGE_SLUGS = array(
		'redaktion'        => 'editorial',
		'editorial-policy' => 'editorial',
		'editorial'        => 'editorial',
		'wie-wir-arbeiten' => 'editorial',
		'kontakt'          => 'contact',
		'contact'          => 'contact',
	);

	/**
	 * Pages a site with news needs, see site().
	 */
	public const NEWS_PAGES = array( 'imprint', 'contact', 'editorial' );

	/**
	 * Recent news posts site() checks for image and author biography.
	 */
	public const NEWS_CHECKED = 20;

	/**
	 * Media IDs the finding leitvia/media-alt names at most.
	 */
	public const MEDIA_LISTED = 100;

	/**
	 * Most blocks with a striking effect (zoom, slide, wipe, blur, mask) on one page, see motion().
	 */
	public const MOTION_STRIKING = 3;

	/**
	 * Most animated blocks on one page, as the skill allows on a home page, see motion().
	 */
	public const MOTION_MAX = 6;

	/**
	 * Headings with a question mark outside an FAQ from which the audit suggests the block style faq (leitvia/faq-headings).
	 */
	public const LOOSE_QUESTIONS = 3;

	/**
	 * Most kinds of scroll effect besides parallax on one page (text that lights up, a line that draws, an image in
	 * depth), see motion(). More turn the page into a show.
	 */
	public const MOTION_SCROLL = 2;

	/**
	 * Preset types in markup and the global settings that list their slugs.
	 */
	private const PRESETS = array(
		'color'     => array( 'color', 'palette' ),
		'font-size' => array( 'typography', 'fontSizes' ),
		'spacing'   => array( 'spacing', 'spacingSizes' ),
	);

	/**
	 * Registers the ability. Runs on leitvia_studio_init.
	 */
	public static function register(): void {
		Gateway\Abilities::read(
			'leitvia/audit-site',
			__( 'Audit site', 'leitvia-studio' ),
			__( 'Runs the content checks (headings, alt text, link text, anchors, block validity, tokens, contrast, landmarks, foreign media and schema, legal texts, motion and more) over published content, at most 20 posts per call in ID order. The first page also returns site-wide findings in site. Pass next as after for the following page; next is null at the end. Fix what it reports with the abilities each finding names.', 'leitvia-studio' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'after' => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'default'     => 0,
						'description' => __( 'Start after this post ID, the next value of the previous call.', 'leitvia-studio' ),
					),
					'limit' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => self::MAX_LIMIT,
						'default'     => 10,
						'description' => __( 'Posts per call.', 'leitvia-studio' ),
					),
				),
				'additionalProperties' => false,
				'default'              => (object) array(),
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'items' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
					'next'  => array( 'type' => array( 'integer', 'null' ) ),
					'site'  => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
				),
			),
			static fn( $input ) => self::audit( (int) ( $input['after'] ?? 0 ), (int) ( $input['limit'] ?? 10 ) ),
			false,
			null,
			true,
			details: __( 'Runs the content checks (headings, alt text, link text, #anchor links, block validity, unregistered blocks, tokens, contrast, one h1 and landmarks) over published content, at most 20 posts per call in ID order. Also reports structured data of its own in the content beside the graph of Studio (leitvia/foreign-schema, with the types and the block; a Review or AggregateRating the site gives itself is an error), media of other hosts per block (leitvia/foreign-media: images, an error, as they load before consent; video, audio and iframes a warning while the consent placeholder holds them back), classic content without blocks, deprecated patterns, preset slugs missing from the active tokens, internal links that lead to no page or to the old address of a renamed post, links that lead nowhere (empty href, # without target) on the rendered page outside content and template parts, with their class (a notice when a plugin or shortcode in the content prints them or the page is not shown at its address), pages that look like legal texts without a page kind, placeholders left on legal pages (square brackets such as [Organization name] and sentences that say they are a placeholder), a page with the pattern Related news but no topic of its news (leitvia/related-news: it shows the posts with the page as hub, posts in a category or tag with the slug of the page, else the latest posts of the site), and uneven motion (leitvia/motion): leitviaMotion other than the site setting, fade and rise on one page, more than one kind of striking effect, more than 3 striking or 6 animated blocks. The first page (after 0) also returns site: an error when the site is closed to search engines outside a local or staging site, a warning when Gravity Forms loads a captcha from another host (a captcha add-on or a reCAPTCHA field), a warning for open or partly applied change packages older than a day (leitvia/stale-package), an error per header or footer part with such links and one with its menu links without a target, a warning with the IDs of images of the media library without alt text that published content uses (in its markup or as featured image), warnings for a missing imprint, contact or editorial page while there are posts, and for the latest 20 news posts without a featured image of at least 1200 px width or whose author has no biography, and for authors whose archive slug is their login. Pass next as after for the following page; next is null at the end.', 'leitvia-studio' ) . ' ' . __( 'Also links by post ID (leitvia/query-link), Custom HTML pages and templates (leitvia/custom-render) with forms (leitvia/own-form), links of an imported post waiting for the import (a notice), and on the site leitvia/theme-missing and leitvia/sample-content.', 'leitvia-studio' ) . ' ' . __( 'Also what a screen reader finds no name for in the rendered HTML of each page and of the header, footer and mega menu parts, whatever block, shortcode or plugin prints it: images without alt (leitvia/image-alt), links (leitvia/link-name) and buttons (leitvia/button-name) without a name, form fields without a label (leitvia/field-label), an error where the content holds them, else a warning; images of the library a block shows without alt text (a notice); and text in another language than the page names (leitvia/page-language). Not measured: contrast of text on images, videos and gradients, and what a script adds in the browser; look at those on the page.', 'leitvia-studio' ) . ' ' . __( 'Also FAQ data in the content that names questions the page does not show (leitvia/faq-schema, an error), and three or more headings ending with a question mark outside an FAQ (leitvia/faq-headings, a notice: the block style faq of a group makes them an FAQ).', 'leitvia-studio' ) . ' ' . __( 'Also marks of machine-written text (leitvia/ai-tells, one notice per page, none on legal texts): always tell the person.', 'leitvia-studio' ) . ' ' . __( 'On the site also one notice with the saved templates and template parts that replace a file of the theme and differ from it (leitvia/template-override); header, footer and the empty parts of the theme are there to be filled and do not count.', 'leitvia-studio' )
		);
	}

	/**
	 * One page of the audit: per post its ID, type, title, slug, path, page kind and findings, and the cursor.
	 *
	 * @param int $after Post ID to start after.
	 * @param int $limit Posts per page, 1 to MAX_LIMIT.
	 * @return array{items: list<array<string, mixed>>, next: int|null, site?: list<array<string, mixed>>}
	 */
	public static function audit( int $after, int $limit ): array {
		$page = self::page( $after, $limit );
		return 0 === $after ? $page + array( 'site' => self::site() ) : $page;
	}

	/**
	 * One page of posts with their findings.
	 *
	 * @param int $after Post ID to start after.
	 * @param int $limit Posts per page.
	 * @return array{items: list<array<string, mixed>>, next: int|null}
	 */
	private static function page( int $after, int $limit ): array {
		global $wpdb;
		$limit = max( 1, min( self::MAX_LIMIT, $limit ) );
		$types = array_values( array_filter( Gateway\Scope::post_types(), static fn( string $type ): bool => 'attachment' !== $type && is_post_type_viewable( $type ) && post_type_supports( $type, 'editor' ) ) );
		if ( ! $types ) {
			return array(
				'items' => array(),
				'next'  => null,
			);
		}
		// ponytail: one indexed query per page by ID; WP_Query has no "ID greater than" without a posts_where filter.
		$ids   = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cursor over IDs, posts are read through get_post().
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND ID > %d AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') ORDER BY ID ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built per type.
				array_merge( array( $after ), $types, array( $limit + 1 ) )
			)
		);
		$more  = count( $ids ) > $limit;
		$ids   = array_slice( array_map( 'intval', $ids ), 0, $limit );
		$items = array();
		$start = microtime( true );
		$last  = (int) end( $ids );
		$done  = 0;
		$n     = 0;
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post && Gateway\Scope::readable( $post ) ) {
				$items[] = self::item( $post );
			}
			/** Progress of the page, one report per post; see includes/mcp/class-progress.php. */
			do_action( 'leitvia_studio_progress', ++$n, count( $ids ), '' );
			$done = $id;
			// Each post renders its page; past the time budget the page ends early and the cursor goes on from here.
			if ( microtime( true ) - $start > self::TIME_BUDGET ) {
				$more = $more || $done !== $last;
				break;
			}
		}
		return array(
			'items' => $items,
			'next'  => $more ? $done : null,
		);
	}

	/**
	 * Audit result of one post.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private static function item( \WP_Post $post ): array {
		$kind     = (string) get_post_meta( $post->ID, '_leitvia_page_kind', true );
		$findings = Gateway\Content_Checks::run(
			$post->post_content,
			array(
				'post'      => $post->ID,
				'post_type' => $post->post_type,
				'ability'   => 'leitvia/audit-site',
				'kind'      => $kind,
				'texts'     => array( $post->post_title, $post->post_excerpt ),
			)
		);
		foreach ( Status::refs( $post->post_content ) as $ref ) {
			if ( 'deprecated' === Status::own( $ref ) ) {
				/* translators: %s: pattern reference. */
				$findings[] = self::finding( 'leitvia/deprecated-pattern', sprintf( __( 'The page uses the deprecated pattern %s.', 'leitvia-studio' ), $ref ), __( 'Replace it with leitvia/replace-pattern.', 'leitvia-studio' ) );
				continue;
			}
			$successor = str_starts_with( $ref, 'pattern:' ) ? (string) ( leitvia_studio_contract()->any_pattern( substr( $ref, 8 ) )['docs']['successor'] ?? '' ) : '';
			if ( '' !== $successor ) {
				/* translators: 1: pattern reference, 2: slug of its successor. */
				$findings[] = self::finding( 'leitvia/successor-pattern', sprintf( __( 'The page uses %1$s; its successor %2$s gives each entry an icon of its own.', 'leitvia-studio' ), $ref, $successor ), __( 'Switch each section with leitvia/replace-pattern (block, without pattern): texts, links, icons and the number of entries move over. Then give each entry its own icon.', 'leitvia-studio' ), 'notice' );
			}
		}
		foreach ( self::drift( $post->post_content ) as $preset ) {
			/* translators: %s: preset type and slug. */
			$findings[] = self::finding( 'leitvia/token-drift', sprintf( __( 'The preset %s is missing from the active tokens.', 'leitvia-studio' ), $preset ), __( 'Remove the presets of an earlier theme from the post with leitvia/fix-presets (items with this post and its hash), so its blocks take the colors and sizes of the theme; or give one block a preset from leitvia/get-tokens with leitvia/update-block.', 'leitvia-studio' ) );
		}
		$buttons = self::button_colors( $post->post_content );
		if ( $buttons ) {
			$low        = array_filter( $buttons, static fn( ?float $ratio ): bool => null !== $ratio && $ratio < 4.5 );
			$findings[] = self::finding(
				'leitvia/button-color',
				$low
					/* translators: 1: number of buttons, 2: lowest contrast ratio, such as 2.9. */
					? sprintf( _n( '%1$d button has fixed colors that miss the contrast of 4.5:1 for its text (lowest %2$s:1).', '%1$d buttons have fixed colors, some miss the contrast of 4.5:1 for their text (lowest %2$s:1).', count( $buttons ), 'leitvia-studio' ), count( $buttons ), number_format( (float) min( $low ), 1 ) )
					/* translators: %d: number of buttons. */
					: sprintf( _n( '%d button has fixed colors instead of the colors of the theme; they do not follow the token set.', '%d buttons have fixed colors instead of the colors of the theme; they do not follow the token set.', count( $buttons ), 'leitvia-studio' ), count( $buttons ) ),
				__( 'Give them the colors of the theme with leitvia/fix-button-colors (items with this post and its hash, a package key to check the diff first), or one button with leitvia/update-block and attributes {"style": {"color": null}}.', 'leitvia-studio' ),
				$low ? 'error' : 'warning'
			);
		}
		$consent  = (bool) leitvia_studio_setting( 'consent_embeds' );
		$rendered = array(
			'postId'   => $post->ID,
			'postType' => $post->post_type,
		);
		foreach ( self::foreign_media( $post->post_content, $rendered ) as $block => $media ) {
			// Images load at once; video, audio and iframes wait behind the consent placeholder while the setting is on.
			$waits      = $consent && ! isset( $media['image'] );
			$kinds      = implode( ', ', array_keys( $media ) );
			$hosts      = implode( ', ', array_unique( array_merge( ...array_values( $media ) ) ) );
			$findings[] = array( 'block' => $block ) + self::finding(
				'leitvia/foreign-media',
				$waits
					/* translators: 1: kinds of media, such as video, iframe, 2: host names. */
					? sprintf( __( 'The block embeds media from another host (%1$s from %2$s). It loads only after the visitor agrees, through the consent placeholder, and then sends the IP address of the visitor to that host.', 'leitvia-studio' ), $kinds, $hosts )
					/* translators: 1: kinds of media, such as image, video, 2: host names. */
					: sprintf( __( 'The block loads media from another host (%1$s from %2$s) in the browser of every visitor before anyone agrees, which sends the IP address of the visitor to that host.', 'leitvia-studio' ), $kinds, $hosts ),
				__( 'Take an image into the media library with leitvia/add-media (url of the image, alt text) and point the content to the new file with leitvia/localize-media; the alt text stays. Host a video on this site the same way, or put a video, audio file or player of another host into leitvia/consent-embed with leitvia/update-block (replace with block leitvia/consent-embed, url and title).', 'leitvia-studio' ),
				$waits ? 'warning' : 'error'
			);
		}
		foreach ( self::foreign_schema( $post->post_content, $rendered ) as $block => $schema ) {
			$rating     = (bool) array_intersect( $schema['types'], array( 'Review', 'AggregateRating' ) );
			$findings[] = array( 'block' => $block ) + self::finding(
				'leitvia/foreign-schema',
				$rating
					/* translators: 1: schema types, 2: source (block name and class of the script). */
					? sprintf( __( 'The content holds structured data of its own beside the graph of Leitvia Studio (%1$s, from %2$s), with a rating the site gives itself. Search engines treat such self-serving reviews as spam and may drop the rich results of the site.', 'leitvia-studio' ), implode( ', ', $schema['types'] ), $schema['source'] )
					/* translators: 1: schema types, 2: source (block name and class of the script). */
					: sprintf( __( 'The content holds structured data of its own beside the graph of Leitvia Studio (%1$s, from %2$s). Two graphs for one page can contradict each other.', 'leitvia-studio' ), implode( ', ', $schema['types'] ), $schema['source'] ),
				__( 'Remove the block with the script with leitvia/update-block (remove), and describe the page with leitvia/set-page-structure or leitvia/update-seo (schema_type) instead; real reviews of customers go into the rating block.', 'leitvia-studio' ),
				$rating ? 'error' : 'warning'
			);
		}
		$page  = self::rendered( $post );
		$shown = null;
		foreach ( self::foreign_schema( $post->post_content, $rendered ) as $block => $schema ) {
			if ( ! $schema['questions'] ) {
				continue;
			}
			// The text a visitor reads, scripts left out: the page as rendered, else the content.
			if ( null === $shown ) {
				$shown = self::plain( '' !== $page['html'] ? $page['html'] : do_blocks( $post->post_content ) );
			}
			$only = array_values( array_filter( $schema['questions'], static fn( string $question ): bool => '' !== self::plain( $question ) && ! str_contains( $shown, self::plain( $question ) ) ) );
			if ( $only ) {
				$findings[] = array( 'block' => $block ) + self::finding(
					'leitvia/faq-schema',
					/* translators: 1: source (block name and class of the script), 2: questions, separated by " / ". */
					sprintf( __( 'The FAQ data in the content (from %1$s) names questions the page does not show: %2$s. Structured data has to match the visible text; search engines may drop the rich results of the site for it.', 'leitvia-studio' ), $schema['source'], implode( ' / ', $only ) ),
					__( 'Remove the block with the script with leitvia/update-block (remove). Visible questions give the FAQ data themselves: as leitvia/faq, or as headings in a group with the block style faq.', 'leitvia-studio' ),
					'error'
				);
			}
		}
		$asked = self::loose_questions( parse_blocks( $post->post_content ) );
		if ( $asked >= self::LOOSE_QUESTIONS ) {
			$findings[] = self::finding(
				'leitvia/faq-headings',
				/* translators: %d: number of headings. */
				sprintf( _n( '%d heading asks a question outside an FAQ, so the page gives no FAQ data for it.', '%d headings ask questions outside an FAQ, so the page gives no FAQ data for them.', $asked, 'leitvia-studio' ), $asked ),
				__( 'When the page answers them right below, give the group around the questions the block style faq with leitvia/update-block (attributes {"className": "is-style-faq"}; with a style of its own send both, such as "is-style-inverse is-style-faq"), or wrap them in a group with that style. The answers stay open. Leave headings that are no real questions of visitors as they are.', 'leitvia-studio' ),
				'notice'
			);
		}
		$lost = self::lost_characters( $post->post_title, $post->post_content );
		if ( $lost ) {
			$findings[] = self::finding(
				'leitvia/lost-characters',
				/* translators: %s: places in the text, such as "Gr??e aus Haar", separated by " / ". */
				sprintf( __( 'Title, text or alt texts hold characters that got lost, usually umlauts or dashes after a move of the database without utf8mb4: three or more question marks in a row or the replacement character. Visitors and search engines see them as they are: %s', 'leitvia-studio' ), implode( ' / ', $lost ) ),
				__( 'Write the words again: in a block with leitvia/update-content (blocks with replace_text, find the broken word and with the right one), the title with title, alt texts with leitvia/set-alt-text. Read the post with leitvia/get-page-outline first.', 'leitvia-studio' ),
				str_contains( implode( '', $lost ), "\u{FFFD}" ) ? 'error' : 'warning'
			);
		}
		$covers = str_contains( $post->post_content, '"customOverlayColor"' ) ? self::cover_colors( $post->post_content ) : 0;
		if ( $covers ) {
			$findings[] = self::finding(
				'leitvia/cover-color',
				/* translators: %d: number of covers. */
				sprintf( _n( '%d cover has a fixed overlay color instead of a color role; it does not follow the token set, and its texts may miss the contrast in another palette.', '%d covers have a fixed overlay color instead of a color role; they do not follow the token set, and their texts may miss the contrast in another palette.', $covers, 'leitvia-studio' ), $covers ),
				__( 'Give them a ground of the palette with leitvia/fix-cover-colors (items with this post and its hash, a package key to check the diff first), or one cover with leitvia/update-block and attributes {"overlayColor": "<role>"}.', 'leitvia-studio' )
			);
		}
		foreach ( self::motion( $post->post_content ) as $message ) {
			$findings[] = self::finding( 'leitvia/motion', $message, __( 'Keep one motion on every page: one entry effect, fade, for sections, stagger for cards and grids, parallax for covers. Remove the other effects and every leitviaMotion with leitvia/update-block ("leitviaAnimation": "none", "leitviaMotion": null). For more or less motion ask for leitvia/set-motion.', 'leitvia-studio' ) );
		}
		$context = array(
			'postId'   => $post->ID,
			'postType' => $post->post_type,
		);
		// An imported post links posts of the old site that may not be imported yet; their links wait for them.
		$imported = '' !== (string) get_post_meta( $post->ID, Import::SOURCE_META, true );
		foreach ( self::broken_links( self::bound_links( parse_blocks( $post->post_content ), $context ) ) as $href => $to ) {
			$findings[] = match ( true ) {
				/* translators: 1: link, 2: current address. */
				'' !== $to => self::finding( 'leitvia/broken-link', sprintf( __( 'The link %1$s leads to the old address of %2$s.', 'leitvia-studio' ), $href, $to ), __( 'Repair it with leitvia/repair-links and auto.', 'leitvia-studio' ) ),
				/* translators: %s: link. */
				$imported => self::finding( 'leitvia/broken-link', sprintf( __( 'The link %s waits for its post: it leads to no page of this site yet.', 'leitvia-studio' ), $href ), self::waiting_fix(), 'notice' ) + array( 'waiting' => 'import' ),
				/* translators: %s: link. */
				default => self::finding( 'leitvia/broken-link', sprintf( __( 'The link %s leads to no page of this site.', 'leitvia-studio' ), $href ), __( 'Repair it with leitvia/repair-links and the page the link text names, or ask the person where it should go.', 'leitvia-studio' ) ),
			};
		}
		$by_id = self::query_links( $post->post_content );
		if ( $by_id ) {
			/* translators: %s: links, separated by commas. */
			$findings[] = self::finding( 'leitvia/query-link', sprintf( __( 'Links name a post by its ID instead of its address: %s.', 'leitvia-studio' ), implode( ', ', $by_id ) ), self::query_fix() );
		}
		array_push( $findings, ...self::own_build( $post->post_content ) );
		// Links of the blocks of the content are leitvia/anchors and leitvia/link-text; here what renders around them.
		$links  = array_filter( self::empty_links( $post, $page ), static fn( array $link ): bool => 'content' !== $link['in'] );
		$html   = new Gateway\Rendered_A11y( $page['html'] );
		$silent = array_merge( self::unnamed( $html, $post->post_content, array_column( wp_list_filter( $findings, array( 'severity' => 'error' ) ), 'check' ) ), self::silent_images( $page['images'] ), self::language( $html, $post ) );
		$hidden = $links || $silent ? self::hidden( $post ) : '';
		foreach ( $links as $link ) {
			$output  = 'output' === $link['in'];
			$message = match ( true ) {
				/* translators: 1: link text, 2: href, 3: class of the element the link comes from. */
				$output && '' !== $link['source'] => sprintf( __( 'The content shows the link "%1$s" with the address "%2$s", which leads nowhere. It is no block of the page: a shortcode or a block of a plugin prints it (element with the class "%3$s").', 'leitvia-studio' ), $link['text'], $link['href'], $link['source'] ),
				/* translators: 1: link text, 2: href. */
				$output => sprintf( __( 'The content shows the link "%1$s" with the address "%2$s", which leads nowhere. It is no block of the page: a shortcode or a block of a plugin prints it.', 'leitvia-studio' ), $link['text'], $link['href'] ),
				/* translators: 1: link text, 2: href, 3: class of the element the link comes from. */
				'' !== $link['source'] => sprintf( __( 'The page shows the link "%1$s" with the address "%2$s", which leads nowhere. It is not in the content; it comes from the element with the class "%3$s" (template or plugin).', 'leitvia-studio' ), $link['text'], $link['href'], $link['source'] ),
				/* translators: 1: link text, 2: href. */
				default => sprintf( __( 'The page shows the link "%1$s" with the address "%2$s", which leads nowhere. It is not in the content; it comes from the template or a plugin.', 'leitvia-studio' ), $link['text'], $link['href'] ),
			};
			$fix = $output
				? __( 'A note, no error: the plugin decides about the link. Ask a person about the setting of the plugin, or replace the shortcode with blocks with leitvia/update-content.', 'leitvia-studio' )
				: __( 'Find the plugin setting or the block of the template that prints the link and give it its target, for example the page a legal plugin links to. Plugin settings are for a person.', 'leitvia-studio' );
			if ( '' !== $hidden ) {
				/* translators: %s: why visitors do not see the page, such as "its address shows Changelog (ID 2707)". */
				$message .= ' ' . sprintf( __( 'Visitors do not see this page: %s.', 'leitvia-studio' ), $hidden );
				$fix      = __( 'A note, no error: the page is kept but not shown. Ask the person whether it may go to the trash (leitvia/trash-content).', 'leitvia-studio' );
			}
			$findings[] = self::finding( 'leitvia/empty-link', $message, $fix, $output || '' !== $hidden ? 'notice' : 'error' );
		}
		foreach ( $silent as $finding ) {
			$findings[] = array_merge( $finding, '' !== $hidden ? array( 'severity' => 'notice' ) : array() );
		}
		$news = \LeitviaStudio\Seo\Related_News::untopical( $post->ID, $post->post_content );
		if ( $news ) {
			$findings[] = self::finding( 'leitvia/related-news', $news['message'], $news['fix'] );
		}
		if ( '' !== trim( $post->post_content ) && ! has_blocks( $post->post_content ) ) {
			$findings[] = self::finding( 'leitvia/classic-content', __( 'The page holds classic content without blocks.', 'leitvia-studio' ), __( 'Turn it into blocks with leitvia/update-content and content.', 'leitvia-studio' ) );
		}
		if ( has_block( 'leitvia/contact-form', $post ) && ! str_contains( $post->post_content, '"privacyNote":false' ) && '' === get_privacy_policy_url() ) {
			$findings[] = self::finding( 'leitvia/privacy-page', __( 'The contact form promises a note on data use with a link, but the site has no published privacy policy page, so the link is missing.', 'leitvia-studio' ), __( 'Publish the page, then ask for leitvia/set-privacy-page; a person applies it.', 'leitvia-studio' ) );
		}
		// Legal texts are pages; a docs or glossary entry with the slug imprint explains the term.
		$legal    = 'page' === $post->post_type ? ( self::LEGAL_SLUGS[ $post->post_name ] ?? '' ) : '';
		$findings = self::ai_tells( $findings, '' !== $legal );
		if ( in_array( '' !== $kind ? $kind : $legal, self::LEGAL_SLUGS, true ) ) {
			foreach ( self::placeholders( $post->post_content ) as $placeholder ) {
				/* translators: %s: placeholder in square brackets, or a sentence that says it is a placeholder. */
				$findings[] = self::finding( 'leitvia/legal-placeholder', sprintf( __( 'The legal text still holds the placeholder %s.', 'leitvia-studio' ), $placeholder ), __( 'Replace it with the fact the person supplied, or list it as open for the person.', 'leitvia-studio' ) );
			}
		}
		if ( '' === $kind && '' !== $legal ) {
			/* translators: %s: page kind. */
			$findings[] = self::finding( 'leitvia/page-kind', sprintf( __( 'The page looks like a legal text but has no page kind; expected %s.', 'leitvia-studio' ), $legal ), __( 'A person sets the page kind so legal texts stay at "suggest".', 'leitvia-studio' ) );
		}
		return array(
			'post'     => $post->ID,
			'type'     => $post->post_type,
			'title'    => html_entity_decode( $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'slug'     => $post->post_name,
			'path'     => (string) wp_make_link_relative( (string) get_permalink( $post ) ),
			'kind'     => $kind,
			'findings' => $findings,
		);
	}

	/**
	 * The findings with one notice for the page in place of a leitvia/ai-tells per block, so a long text does not push the
	 * other findings out of a report; none on a legal text.
	 *
	 * @param list<array<string, mixed>> $findings Findings of the page.
	 * @param bool                       $legal    Whether the slug names a legal text.
	 * @return list<array<string, mixed>>
	 */
	private static function ai_tells( array $findings, bool $legal ): array {
		$tells = array_values( wp_list_filter( $findings, array( 'check' => 'leitvia/ai-tells' ) ) );
		$rest  = array_values( wp_list_filter( $findings, array( 'check' => 'leitvia/ai-tells' ), 'NOT' ) );
		if ( ! $tells || $legal ) {
			return $rest;
		}
		$blocks = array_filter( array_column( $tells, 'block' ) );
		/* translators: 1: number of blocks, 2: what the first of them says. */
		$message = sprintf( _n( '%1$d text of this page carries marks readers take for machine-written. %2$s', '%1$d texts of this page carry marks readers take for machine-written. The first: %2$s', count( $tells ), 'leitvia-studio' ), count( $tells ), $tells[0]['message'] );
		$rest[]  = self::finding( 'leitvia/ai-tells', $message, Gateway\Ai_Tells::fix(), 'notice' ) + array( 'blocks' => array_slice( array_values( $blocks ), 0, 20 ) );
		return $rest;
	}

	/**
	 * One warning per cause instead of one per page: patterns published content uses that wait for an approval
	 * (unreviewed), approved ones with a part that waits (changed) and ones that no longer exist (unknown), each with
	 * the number of pages, the list of patterns with their pages (patterns), the address of the Pattern Lab (url) and
	 * the way there; the page composition score leaves the approval out (pendingPattern, Gateway\Composition::lab()).
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function waiting_patterns(): array {
		$where    = \LeitviaStudio\Lab\Approval::where(
			array(
				'source' => 'user',
				'status' => 'draft,review',
			)
		);
		$findings = array();
		foreach ( \LeitviaStudio\Lab\Approval::waiting() as $kind => $patterns ) {
			$count = count( $patterns );
			$pages = count( array_unique( array_merge( ...array_column( $patterns, 'pages' ) ) ) );
			/* translators: %d: number of pages. */
			$on = sprintf( _n( '%d page', '%d pages', $pages, 'leitvia-studio' ), $pages );
			if ( 'unknown' === $kind ) {
				/* translators: 1: number of patterns, 2: number of pages such as 3 pages. */
				$message = sprintf( _n( '%1$d pattern used on %2$s no longer exists or is not registered.', '%1$d patterns used on %2$s no longer exist or are not registered.', $count, 'leitvia-studio' ), $count, $on );
				$fix     = __( 'Replace each section with leitvia/replace-pattern, or restore the pattern.', 'leitvia-studio' );
			} else {
				$message = 'changed' === $kind
					/* translators: 1: number of patterns, 2: number of pages such as 3 pages. */
					? sprintf( _n( '%1$d approved pattern used on %2$s contains patterns that wait for approval.', '%1$d approved patterns used on %2$s contain patterns that wait for approval.', $count, 'leitvia-studio' ), $count, $on )
					/* translators: 1: number of patterns, 2: number of pages such as 3 pages. */
					: sprintf( _n( '%1$d pattern on %2$s waits for approval.', '%1$d patterns on %2$s wait for approval.', $count, 'leitvia-studio' ), $count, $on );
				/* translators: 1: way through the admin menu, 2: address of the Pattern Lab, 3: roles such as Administrator. */
				$fix = sprintf( __( 'A person approves them in the Pattern Lab, one by one or all at once: %1$s (%2$s). It takes the role %3$s. Agents cannot approve patterns; until then the page composition score leaves the approval out.', 'leitvia-studio' ), $where['path'], $where['url'], $where['roles'] );
			}
			$findings[] = self::finding( 'leitvia/pattern-approval', $message, $fix ) + array(
				'kind'     => $kind,
				'url'      => $where['url'],
				'patterns' => array_slice( $patterns, 0, \LeitviaStudio\Lab\Approval::LISTED ),
			);
		}
		return $findings;
	}

	/**
	 * Whether a saved template or template part replaces a file of the active theme or its parent and differs from it.
	 * Header, footer and the parts the theme ships empty are there to be filled.
	 *
	 * @param \WP_Block_Template               $template Template or template part.
	 * @param 'wp_template'|'wp_template_part' $type     Its type.
	 */
	private static function replaces_file( \WP_Block_Template $template, string $type ): bool {
		$file = 'custom' === $template->source && $template->has_theme_file ? get_block_file_template( $template->id, $type ) : null;
		return $file && '' !== trim( (string) $file->content ) && ! in_array( $file->area, array( 'header', 'footer' ), true )
			&& array() !== Gateway\Diff::states( array( 'post_content' => (string) $file->content ), array( 'post_content' => (string) $template->content ) );
	}

	/**
	 * Findings about the whole site. Error: closed to search engines (blog_public 0) on a production site; local,
	 * development and staging sites and the Playground are left alone. Error: a header or footer template part with
	 * links that lead nowhere (Content_Checks::empty_links()), such as the placeholder links of a footer pattern, and what
	 * a screen reader finds no name for in the parts (unnamed()) or a color pair in them that misses the contrast.
	 * Warning: Gravity Forms with a captcha of another host (Consent\Gravity_Forms::captchas()). Warning: images of the
	 * media library without alt text that published content uses (images_without_alt()). Warning: an author whose slug
	 * is the login (Model\Author_Name::exposes_login()), which has no author archive then. Warning: no published
	 * imprint, contact or editorial page (by page kind or slug) while there are published posts; one of the latest news
	 * posts without a featured image of at least 1200 px width; an author of those without a biography. Notice: saved
	 * templates and template parts that replace a file of the theme (replaces_file()).
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function site(): array {
		$findings = array();
		/**
		 * Whether the site is a preview, test or staging copy, where a site closed to search engines is no finding.
		 *
		 * @param bool $preview Default: the environment type is not production.
		 */
		if ( ! get_option( 'blog_public' ) && ! apply_filters( 'leitvia_studio_preview_site', 'production' !== wp_get_environment_type() ) ) {
			$findings[] = self::finding( 'leitvia/search-blocked', __( 'The site asks search engines not to index it, so no page appears in search results or Google News.', 'leitvia-studio' ), __( 'A person turns off "Discourage search engines from indexing this site" under Settings, Reading.', 'leitvia-studio' ), 'error' );
		}
		$theme = get_template();
		if ( 'leitvia' !== $theme ) {
			/* translators: %s: slug of the active theme. */
			$findings[] = self::finding( 'leitvia/theme-missing', sprintf( __( 'The active theme is %s, not Leitvia or its child theme: patterns, tokens, templates and the checks of Leitvia Studio do not reach the pages.', 'leitvia-studio' ), $theme ), __( 'Have Leitvia or Leitvia Child activated again before any other change: a person under Appearance, Themes, or the repair tool of the host. Never build pages, templates or forms around another theme.', 'leitvia-studio' ), 'error' );
		}
		$samples = self::sample_content();
		if ( $samples ) {
			/* translators: %s: titles and IDs of posts and pages, separated by commas. */
			$findings[] = self::finding( 'leitvia/sample-content', sprintf( __( 'The sample content of WordPress is published: %s. Visitors and search engines see it.', 'leitvia-studio' ), implode( ', ', $samples ) ), __( 'Ask the person, then move it to the trash with leitvia/trash-content.', 'leitvia-studio' ), 'error' );
		}
		$replaced = array();
		foreach ( array( 'wp_template', 'wp_template_part' ) as $type ) {
			foreach ( get_block_templates( array(), $type ) as $template ) {
				array_push( $findings, ...self::own_build( (string) $template->content, (string) $template->slug ) );
				if ( self::replaces_file( $template, $type ) ) {
					$replaced[] = sprintf( '"%s" (%s)', $template->title, $template->slug );
				}
			}
		}
		if ( $replaced ) {
			/* translators: %s: titles and slugs of templates and template parts, separated by commas. */
			$findings[] = self::finding( 'leitvia/template-override', sprintf( __( 'These saved templates and template parts replace a file of the theme and differ from it: %s. Updates of the theme do not reach them.', 'leitvia-studio' ), implode( ', ', $replaced ) ), __( 'Ask the person whether each is still wanted. To get the version of the theme back, a person opens it in the Site Editor (Appearance, Editor) and chooses Reset. Many wishes need no template of their own: leitvia/set-post-details sets the details posts show, and the empty template parts of the theme, such as post-after-content, take blocks with leitvia/update-template-part.', 'leitvia-studio' ), 'notice' );
		}
		$captchas = \LeitviaStudio\Consent\Gravity_Forms::captchas();
		if ( $captchas ) {
			/* translators: %s: captcha add-ons and forms with a reCAPTCHA field. */
			$findings[] = self::finding( 'leitvia/form-captcha', sprintf( __( 'Gravity Forms loads a captcha from another host: %s. The captcha sends the IP address and details of the device of every visitor of a form page to the provider, before anyone agrees.', 'leitvia-studio' ), implode( ', ', $captchas ) ), __( 'A person deactivates the captcha add-on or removes the reCAPTCHA field and keeps the honeypot of Gravity Forms on against spam.', 'leitvia-studio' ) );
		}
		foreach ( self::part_links() as $part => $found ) {
			if ( $found['links'] ) {
				/* translators: 1: slug of the template part, 2: texts of the links. */
				$findings[] = self::finding( 'leitvia/empty-link', sprintf( __( 'The template part %1$s has links that lead nowhere (empty href or # without target): %2$s.', 'leitvia-studio' ), $part, implode( ', ', $found['links'] ) ), __( 'Give each link its target with leitvia/update-template-part, or remove it.', 'leitvia-studio' ), 'error' );
			}
			if ( $found['menu'] ) {
				/* translators: 1: slug of the template part, 2: labels of the menu links. */
				$findings[] = self::finding( 'leitvia/empty-link', sprintf( __( 'The template part %1$s has menu links without a target (no address or # alone): %2$s.', 'leitvia-studio' ), $part, implode( ', ', $found['menu'] ) ), __( 'Give each menu link its url with leitvia/update-template-part (edits at the path IDs of the links), or remove it.', 'leitvia-studio' ), 'error' );
			}
			foreach ( $found['checks'] as $finding ) {
				/* translators: %s: slug of the template part. */
				$finding['message'] .= ' ' . sprintf( __( 'Template part: %s.', 'leitvia-studio' ), $part );
				$findings[]          = $finding;
			}
		}
		array_push( $findings, ...self::mega_menus(), ...self::waiting_patterns() );
		$terms = self::term_h1();
		if ( $terms ) {
			/* translators: %s: names of terms with their taxonomy, separated by commas. */
			$findings[] = self::finding( 'leitvia/term-heading', sprintf( __( 'The description of these terms holds an h1: %s. Their archive has its title as the h1 already; the theme Leitvia shows the description h1 as an h2, other themes and feeds do not.', 'leitvia-studio' ), implode( ', ', $terms ) ), __( 'Make each h1 of the description an h2 with leitvia/update-term.', 'leitvia-studio' ) );
		}
		$images = self::images_without_alt();
		if ( $images ) {
			$listed     = array_slice( $images, 0, self::MEDIA_LISTED );
			$more       = count( $images ) - count( $listed );
			$findings[] = self::finding(
				'leitvia/media-alt',
				/* translators: 1: number of images, 2: their media IDs, separated by commas. */
				sprintf( _n( '%1$d image of the media library has no alt text but is used in published content or as a featured image: %2$s. Wherever it takes the alt text of the library (featured images, galleries, cards of query loops), screen readers get no description.', '%1$d images of the media library have no alt text but are used in published content or as a featured image: %2$s. Wherever they take the alt text of the library (featured images, galleries, cards of query loops), screen readers get no description.', count( $images ), 'leitvia-studio' ), count( $images ), implode( ', ', $listed ) . ( $more ? ' …' : '' ) ),
				__( 'Look at each image with leitvia/list-media (include with the IDs) and write an alt text that describes it with leitvia/set-alt-text; an image that only decorates gets the decorative mark where it is placed.', 'leitvia-studio' )
			);
		}
		$stale = Gateway\Packages::stale( current_user_can( 'manage_options' ) ? 0 : get_current_user_id() );
		if ( $stale ) {
			$findings[] = self::finding(
				'leitvia/stale-package',
				/* translators: %s: IDs and titles of the change packages. */
				sprintf( __( 'Change packages wait for more than a day: %s. Their changes are not on the site yet.', 'leitvia-studio' ), implode( ', ', array_map( static fn( array $package ): string => sprintf( '%d "%s"', $package['id'], $package['title'] ), $stale ) ) ),
				__( 'Check each with leitvia/get-package; let a person apply it in the inbox, or discard it with leitvia/reject-package when the change was made another way.', 'leitvia-studio' )
			);
		}
		$exposed = array_filter(
			// Only posts fill an author archive; pages alone (a fresh kit site) give no address to reach.
			get_users( array( 'has_published_posts' => array( 'post' ) ) ),
			static fn( \WP_User $user ): bool => ! in_array( Gateway\Gateway::ROLE, (array) $user->roles, true ) && \LeitviaStudio\Model\Author_Name::exposes_login( $user )
		);
		if ( $exposed ) {
			$findings[] = self::finding(
				'leitvia/author-login',
				/* translators: %s: display names and user IDs of authors, separated by commas. */
				sprintf( __( 'The address of the author archive of these authors would be their login name: %s. Leitvia Studio therefore links their name to their profile page or the page of the organization, or not at all, and their author archive answers 404, so the login, which an attacker needs to guess passwords, does not become public.', 'leitvia-studio' ), implode( ', ', array_map( static fn( \WP_User $user ): string => sprintf( '%s (%d)', \LeitviaStudio\Model\Author_Name::stored( $user->ID ), $user->ID ), $exposed ) ) ),
				__( 'A person gives each account a slug of its own that is not the login, such as first and last name, for example with WP-CLI: wp user update <ID> --user_nicename=<first-last>. No ability changes users.', 'leitvia-studio' )
			);
		}
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'posts_per_page'   => self::NEWS_CHECKED,
				'lang'             => '',
				'suppress_filters' => false,
			)
		);
		if ( ! $posts ) {
			return $findings;
		}
		$names = array(
			'imprint'   => __( 'imprint', 'leitvia-studio' ),
			'contact'   => __( 'contact page', 'leitvia-studio' ),
			'editorial' => __( 'editorial guidelines', 'leitvia-studio' ),
		);
		foreach ( array_diff( self::NEWS_PAGES, self::pages() ) as $kind ) {
			/* translators: %s: kind of page, for example imprint. */
			$findings[] = self::finding( 'leitvia/missing-page', sprintf( __( 'The site publishes posts but has no published %s; search engines and Google News look for it to judge who stands behind the news.', 'leitvia-studio' ), $names[ $kind ] ), __( 'Create it with leitvia/create-content and its kind, with facts the person supplies.', 'leitvia-studio' ) );
		}
		$authors = array();
		foreach ( $posts as $post ) {
			if ( ! \LeitviaStudio\News\Schema::is_news( $post ) || ! Gateway\Scope::readable( $post ) ) {
				continue;
			}
			$image = wp_get_attachment_image_src( (int) get_post_thumbnail_id( $post ), 'full' );
			if ( ! $image || $image[1] < \LeitviaStudio\News\Schema::IMAGE_MIN_WIDTH ) {
				/* translators: 1: post title, 2: post ID, 3: width in pixels. */
				$findings[] = self::finding( 'leitvia/news-image', sprintf( __( 'The news post "%1$s" (%2$d) has no featured image of at least %3$d px width, which Google News and Discover need for a large preview.', 'leitvia-studio' ), $post->post_title, $post->ID, \LeitviaStudio\News\Schema::IMAGE_MIN_WIDTH ), __( 'Set a larger featured image with leitvia/update-content.', 'leitvia-studio' ) );
			}
			$name = trim( (string) get_post_meta( $post->ID, Schema::AUTHOR_NAME_META, true ) );
			$name = '' !== $name ? $name : \LeitviaStudio\Model\Author_Name::stored( (int) $post->post_author );
			$key  = mb_strtolower( $name );
			if ( ! isset( $authors[ $key ] ) && ! self::has_bio( $post, $name ) ) {
				$authors[ $key ] = true;
				/* translators: %s: author name. */
				$findings[] = self::finding( 'leitvia/author-bio', sprintf( __( 'The author %s writes news but has no biography; readers and search engines cannot see who they are.', 'leitvia-studio' ), $name ), __( 'Give the person a profile with a description (leitvia/set-organization people) or a published page about them (author_page of leitvia/update-content, or page of the profile). An author with an account can also add a biography in their profile.', 'leitvia-studio' ) );
			}
		}
		return $findings;
	}

	/**
	 * IDs of images of the media library without alt text that published content of the types agents read uses: as
	 * featured image or in its markup (the class wp-image-<ID> of core image blocks), by ID. Images a block prints from its
	 * attributes come with the page that shows them, see silent_images(). A block marked decorative
	 * (Content_Checks::decorative()) is no use, so an image placed only as decoration is no finding.
	 * ponytail: reads the markup of every published post that holds wp-image-; on sites with tens of thousands of posts
	 * that is slow, then keep a usage index instead.
	 *
	 * @return list<int>
	 */
	private static function images_without_alt(): array {
		global $wpdb;
		$types = array_values( array_diff( Gateway\Scope::post_types(), array( 'attachment' ) ) );
		if ( ! $types ) {
			return array();
		}
		$in     = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$used   = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One read for the audit.
			$wpdb->prepare( "SELECT DISTINCT m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_thumbnail_id' AND p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN ($in)", $types ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders for the types.
		);
		$markup = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One read for the audit.
			$wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND post_type IN ($in) AND post_content LIKE %s", array_merge( $types, array( '%' . $wpdb->esc_like( 'wp-image-' ) . '%' ) ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders for the types.
		);
		foreach ( $markup as $content ) {
			preg_match_all( '/\bwp-image-(\d+)\b/', (string) $content, $matches );
			// An image block marked decorative has an empty alt on purpose: a use there is none.
			$uses = array_count_values( $matches[1] );
			foreach ( self::decorative_images( parse_blocks( (string) $content ) ) as $id ) {
				$uses[ $id ] = ( $uses[ $id ] ?? 0 ) - 1;
			}
			array_push( $used, ...array_keys( array_filter( $uses, static fn( int $count ): bool => $count > 0 ) ) );
		}
		$ids = array_values( array_filter( array_unique( array_map( 'intval', $used ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One read for the audit.
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE %s AND p.ID IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") AND ( m.meta_value IS NULL OR TRIM( m.meta_value ) = '' ) ORDER BY p.ID", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders for the IDs.
				array_merge( array( $wpdb->esc_like( 'image/' ) . '%' ), $ids )
			)
		);
		return array_values( array_map( 'intval', $rows ) );
	}

	/**
	 * Media IDs of the image blocks marked decorative (Content_Checks::decorative()), once per block, inner blocks included.
	 *
	 * @param array<mixed> $blocks Parsed blocks.
	 * @return list<string>
	 */
	private static function decorative_images( array $blocks ): array {
		$ids = array();
		foreach ( $blocks as $block ) {
			if ( Gateway\Content_Checks::decorative( $block ) && preg_match( '/\bwp-image-(\d+)\b/', implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) ), $match ) ) {
				$ids[] = $match[1];
			}
			array_push( $ids, ...self::decorative_images( (array) $block['innerBlocks'] ) );
		}
		return $ids;
	}

	/**
	 * Whether the author of a news post has a biography: a published author page (author_page), a profile of the same
	 * name (leitvia/set-organization people) with a description or a published page, or, for an author with an
	 * account and no name of their own, the biography of the account.
	 *
	 * @param \WP_Post $post News post.
	 * @param string   $name Name of the author.
	 */
	private static function has_bio( \WP_Post $post, string $name ): bool {
		if ( '' !== Schema::author_page_url( $post ) ) {
			return true;
		}
		$profile = Organization::profile( $name );
		if ( $profile && ( '' !== trim( $profile['description'] ) || ( $profile['page'] && 'publish' === get_post_status( $profile['page'] ) ) ) ) {
			return true;
		}
		return '' === (string) get_post_meta( $post->ID, Schema::AUTHOR_NAME_META, true ) && '' !== trim( (string) get_the_author_meta( 'description', (int) $post->post_author ) );
	}

	/**
	 * Texts of the links that lead nowhere per header and footer template part, by slug (links), and apart from them
	 * the labels of menu links without a target (menu) and the findings of unnamed() and of the contrast check on the
	 * part (checks); parts without any are left out. Navigation blocks are not
	 * rendered, as in Content_Checks::render_post(); the links a navigation holds itself (no menu of its own, such as
	 * the text links of the app header) count when they have no address or only "#", a sample link of a pattern,
	 * which core renders as a link without href.
	 *
	 * @return array<string, array{links: list<string>, menu: list<string>, checks: list<array<string, mixed>>}>
	 */
	private static function part_links(): array {
		$menu  = array();
		$skip  = static function ( $pre, array $block ) use ( &$menu ) {
			if ( 'core/navigation' !== $block['blockName'] ) {
				return $pre;
			}
			array_push( $menu, ...self::unlinked( (array) $block['innerBlocks'] ) );
			return '';
		};
		$parts = array();
		add_filter( 'pre_render_block', $skip, 10, 2 );
		ob_start();
		try {
			foreach ( array( 'header', 'footer', 'mega-menu' ) as $area ) {
				foreach ( get_block_templates( array( 'area' => $area ), 'wp_template_part' ) as $part ) {
					/**
					 * Labels the pre_render_block filter above adds by reference while the part renders.
					 *
					 * @var list<string> $menu
					 */
					$menu = array();
					// verify-ignore: readonly -- renders the part in memory for its links; render callbacks write at most caches.
					$html  = do_blocks( (string) $part->content );
					$links = Gateway\Content_Checks::empty_links( $html );
					$texts = array_values( array_unique( array_map( static fn( array $link ): string => '' !== $link['text'] ? $link['text'] : '"' . $link['href'] . '"', $links ) ) );
					// The color pairs are in the block markup, so only a part someone changed has them, not one that names a pattern.
					$checks = array_merge( self::unnamed( new Gateway\Rendered_A11y( $html ), (string) $part->content ), Gateway\Content_Checks::contrast( (string) $part->content, array( 'post_type' => 'wp_template_part' ) ) );
					if ( $texts || $menu || $checks ) {
						$parts[ (string) $part->slug ] = array(
							'links'  => $texts,
							'menu'   => array_values( array_unique( $menu ) ),
							'checks' => $checks,
						);
					}
				}
			}
		} finally {
			ob_end_clean();
			remove_filter( 'pre_render_block', $skip, 10 );
		}
		return $parts;
	}

	/**
	 * Labels of the navigation links of a menu (submenus included) without an address or with "#" alone.
	 *
	 * @param array<int|string, mixed> $blocks Parsed inner blocks of a navigation.
	 * @return list<string>
	 */
	private static function unlinked( array $blocks ): array {
		$labels = array();
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			if ( 'core/navigation-link' === ( $block['blockName'] ?? '' ) && in_array( trim( (string) ( $block['attrs']['url'] ?? '' ) ), array( '', '#' ), true ) ) {
				$labels[] = trim( wp_strip_all_tags( (string) ( $block['attrs']['label'] ?? '' ) ) );
			}
			array_push( $labels, ...self::unlinked( (array) ( $block['innerBlocks'] ?? array() ) ) );
		}
		return $labels;
	}

	/**
	 * Findings about mega menus. Error: a panel (template part in the area mega-menu) without a link, so the item opens
	 * an empty panel; a mega menu item of a published navigation whose panel does not exist, or that has no overview
	 * link, which is all visitors without JavaScript and search engines get. The filter
	 * leitvia_studio_mega_menu_findings adds the findings of an add-on per panel, such as a price without its product.
	 * Links of panels that lead nowhere are findings of part_links().
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function mega_menus(): array {
		$findings = array();
		$panels   = Mega_Menu::panels();
		foreach ( $panels as $slug => $part ) {
			ob_start();
			try {
				// verify-ignore: readonly -- renders the panel in memory for its links; render callbacks write at most caches.
				$html = do_blocks( (string) $part->content );
			} finally {
				ob_end_clean();
			}
			if ( ! self::has_link( $html ) ) {
				/* translators: %s: slug of the template part. */
				$findings[] = self::finding( 'leitvia/mega-menu', sprintf( __( 'The mega menu panel %s has no links, so its item opens an empty panel.', 'leitvia-studio' ), $slug ), __( 'Fill the panel with leitvia/update-template-part and a pattern from megaMenu.patterns of leitvia/get-contract.', 'leitvia-studio' ), 'error' );
			}
			/**
			 * Filters the findings of leitvia/audit-site about one mega menu panel, so an add-on adds its own, such as a
			 * price that names no product. Each finding has check, severity (error or warning), block, message and fix.
			 *
			 * @param array<mixed>               $found Findings about the panel, empty by default.
			 * @param \WP_Block_Template         $part  The panel.
			 * @param string                     $html  The rendered panel.
			 */
			foreach ( (array) apply_filters( 'leitvia_studio_mega_menu_findings', array(), $part, $html ) as $finding ) {
				if ( is_array( $finding ) && isset( $finding['check'], $finding['message'] ) ) {
					$findings[] = $finding + array(
						'severity' => 'warning',
						'block'    => '',
						'fix'      => '',
					);
				}
			}
		}
		$menus = get_posts(
			array(
				'post_type'      => 'wp_navigation',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'no_found_rows'  => true,
			)
		);
		foreach ( $menus as $menu ) {
			foreach ( self::mega_items( parse_blocks( $menu->post_content ) ) as $attrs ) {
				$label = (string) ( $attrs['label'] ?? '' );
				$slug  = (string) ( $attrs['slug'] ?? '' );
				if ( '' === $slug || ! isset( $panels[ $slug ] ) ) {
					/* translators: 1: text of the menu item, 2: name of the panel. */
					$findings[] = self::finding( 'leitvia/mega-menu', sprintf( __( 'The mega menu item %1$s names the panel "%2$s", which does not exist, so it opens nothing.', 'leitvia-studio' ), $label, $slug ), __( 'Create the panel with leitvia/update-template-part (part mega-menu-<name>) or name one of megaMenu.panels in leitvia/update-navigation.', 'leitvia-studio' ), 'error' );
				}
				if ( '' === (string) ( $attrs['url'] ?? '' ) ) {
					/* translators: %s: text of the menu item. */
					$findings[] = self::finding( 'leitvia/mega-menu', sprintf( __( 'The mega menu item %s has no overview link; without JavaScript and for search engines it leads nowhere.', 'leitvia-studio' ), $label ), __( 'Give it the overview page of its topic as url with leitvia/update-navigation.', 'leitvia-studio' ), 'error' );
				}
			}
		}
		return $findings;
	}

	/**
	 * Terms of the taxonomies agents may read whose description holds an h1, as "name (taxonomy)", at most 20; their
	 * archive prints the description below its title, the h1 of the page.
	 *
	 * @return list<string>
	 */
	private static function term_h1(): array {
		global $wpdb;
		$taxonomies = Gateway\Scope::taxonomies();
		if ( ! $taxonomies ) {
			return array();
		}
		// One query over all descriptions instead of loading every term of a site with hundreds of categories.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One read for the audit.
			$wpdb->prepare(
				"SELECT t.name, tt.taxonomy FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.description LIKE %s AND tt.taxonomy IN (" . implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) ) . ') ORDER BY t.name LIMIT 20', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders for the taxonomies.
				array_merge( array( '%' . $wpdb->esc_like( '<h1' ) . '%' ), $taxonomies )
			),
			ARRAY_A
		);
		return array_values( array_map( static fn( array $row ): string => html_entity_decode( (string) $row['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) . ' (' . $row['taxonomy'] . ')', (array) $rows ) );
	}

	/**
	 * Whether HTML holds a link with a target, not empty and not only a fragment (#).
	 *
	 * @param string $html HTML.
	 */
	private static function has_link( string $html ): bool {
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( array( 'tag_name' => 'a' ) ) ) {
			$href = trim( (string) $tags->get_attribute( 'href' ) );
			if ( '' !== $href && ! str_starts_with( $href, '#' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Attributes of every leitvia/mega-menu in parsed blocks, also inside submenus.
	 *
	 * @param array<int|string, array<string, mixed>> $blocks Parsed blocks.
	 * @return list<array<string, mixed>>
	 */
	private static function mega_items( array $blocks ): array {
		$found = array();
		foreach ( $blocks as $block ) {
			if ( 'leitvia/mega-menu' === ( $block['blockName'] ?? '' ) ) {
				$found[] = (array) $block['attrs'];
			}
			array_push( $found, ...self::mega_items( (array) ( $block['innerBlocks'] ?? array() ) ) );
		}
		return $found;
	}

	/**
	 * Kinds of NEWS_PAGES that a published page has, by page kind or by slug, in any language.
	 *
	 * @return list<string>
	 */
	private static function pages(): array {
		$slugs = array_filter( self::LEGAL_SLUGS + self::PAGE_SLUGS, static fn( string $kind ): bool => in_array( $kind, self::NEWS_PAGES, true ) );
		$query = array(
			'post_type'        => 'page',
			'post_status'      => 'publish',
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'lang'             => '',
			'suppress_filters' => false,
		);
		$found = array();
		foreach ( get_posts( $query + array( 'post_name__in' => array_keys( $slugs ) ) ) as $id ) {
			$found[] = $slugs[ get_post_field( 'post_name', (int) $id ) ] ?? '';
		}
		$kinds = get_posts(
			$query + array(
				'meta_key'     => '_leitvia_page_kind', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Few pages carry a kind.
				'meta_value'   => self::NEWS_PAGES, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Few pages carry a kind.
				'meta_compare' => 'IN',
			)
		);
		foreach ( $kinds as $id ) {
			$found[] = (string) get_post_meta( (int) $id, '_leitvia_page_kind', true );
		}
		return array_values( array_unique( array_intersect( $found, self::NEWS_PAGES ) ) );
	}

	/**
	 * Internal links of the content that lead to no post, archive or file: link => '' for none, or the current address
	 * when the link names the old slug of a renamed post. Nothing is requested.
	 *
	 * @param string $content Block markup.
	 * @return array<string, string>
	 */
	private static function broken_links( string $content ): array {
		$tags   = new \WP_HTML_Tag_Processor( $content );
		$broken = array();
		// resolve() gives null for a link without a target, '' for one that leads somewhere.
		while ( $tags->next_tag( array( 'tag_name' => 'a' ) ) ) {
			$href = $tags->get_attribute( 'href' );
			$href = is_string( $href ) ? trim( $href ) : '';
			$to   = '' !== $href && ! isset( $broken[ $href ] ) && Maintain::internal( $href ) ? Maintain::resolve( $href ) : '';
			if ( '' !== $to ) {
				$broken[ $href ] = (string) $to;
			}
		}
		return $broken;
	}

	/**
	 * Own markup of the blocks, with each block whose url a binding fills (Block_Edit::binding()) rendered in the
	 * context of the blocks around it, so its link is the bound one visitors follow, not the saved one.
	 *
	 * @param array<int|string, array<string, mixed>> $blocks  Parsed blocks.
	 * @param array<string, mixed>                    $context Context the blocks around them provide.
	 */
	private static function bound_links( array $blocks, array $context ): string {
		$registry = \WP_Block_Type_Registry::get_instance();
		$html     = '';
		foreach ( $blocks as $block ) {
			if ( '' !== Gateway\Block_Edit::binding( $block, 'url' ) ) {
				// verify-ignore: readonly -- renders the one bound block in memory for its link, no HTTP request.
				$html .= ( new \WP_Block( $block, $context ) )->render();
				continue;
			}
			$type  = $registry->get_registered( (string) $block['blockName'] );
			$inner = $context;
			foreach ( (array) ( $type->provides_context ?? array() ) as $key => $attribute ) {
				$inner[ $key ] = $block['attrs'][ $attribute ] ?? $type->attributes[ $attribute ]['default'] ?? null;
			}
			$index = 0;
			foreach ( (array) $block['innerContent'] as $chunk ) {
				$html .= is_string( $chunk ) ? $chunk : self::bound_links( array( $block['innerBlocks'][ $index++ ] ), $inner );
			}
		}
		return $html;
	}

	/**
	 * Links of a post that lead nowhere (Content_Checks::empty_links()) on its rendered page, each with in: content when
	 * the blocks of the content hold it, output when the content prints it as it renders (a shortcode, a block of a
	 * plugin, a filter of the_content), page when the template or a plugin around the content prints it. A link dead on
	 * the page is dead in the content alone too, since the content has fewer ids. A post visitors cannot see, or one
	 * without a template, has the links of its content only.
	 *
	 * @param \WP_Post                                                     $post Post.
	 * @param array{html: string, content: string, images: list<int>}|null $page Its rendered(), null to render it here.
	 * @return list<array{href: string, text: string, source: string, in: string}>
	 */
	public static function empty_links( \WP_Post $post, ?array $page = null ): array {
		// The page shows texts of the content through wptexturize(), so curly quotes count as the same text.
		$key     = static fn( array $link ): string => $link['href'] . '|' . wptexturize( $link['text'] );
		$content = Gateway\Content_Checks::empty_links( $post->post_content );
		$page  ??= self::rendered( $post );
		$html    = $page['html'];
		$shown   = $page['content'];
		$known   = array_flip( array_map( $key, $content ) );
		$output  = array_flip( array_map( $key, '' !== $shown ? Gateway\Content_Checks::empty_links( $shown ) : array() ) );
		$links   = array();
		foreach ( '' !== $html ? Gateway\Content_Checks::empty_links( $html ) : $content as $link ) {
			$links[ $key( $link ) ] ??= $link + array( 'in' => isset( $known[ $key( $link ) ] ) ? 'content' : ( isset( $output[ $key( $link ) ] ) ? 'output' : 'page' ) );
		}
		return array_values( $links );
	}

	/**
	 * A post rendered once for all checks of its page: the page as visitors see it (html, '' for a post they cannot see
	 * or one without a template), what its content prints in there (content), and the IDs of the images of the media
	 * library blocks print with an empty alt since the library has no text for them (images; featured images are
	 * findings of site()).
	 *
	 * @param \WP_Post $post Post.
	 * @return array{html: string, content: string, images: list<int>}
	 */
	private static function rendered( \WP_Post $post ): array {
		$shown  = '';
		$images = array();
		// First on the rendered content, before filters of plugins that print next to it (a note of a legal plugin).
		$grab = static function ( $out ) use ( &$shown ) {
			$shown .= (string) $out;
			return $out;
		};
		$look = static function ( $attr, $image ) use ( &$images ) {
			$attrs = (array) $attr + array(
				'alt'   => '',
				'class' => '',
			);
			if ( '' === trim( (string) $attrs['alt'] ) && ! str_contains( (string) $attrs['class'], 'wp-post-image' ) && ! isset( $attrs['role'] ) && ! isset( $attrs['aria-hidden'] ) && $image instanceof \WP_Post && '' === trim( (string) get_post_meta( $image->ID, '_wp_attachment_image_alt', true ) ) ) {
				$images[ $image->ID ] = $image->ID;
			}
			return $attr;
		};
		add_filter( 'render_block_core/post-content', $grab, PHP_INT_MIN );
		add_filter( 'wp_get_attachment_image_attributes', $look, PHP_INT_MAX, 2 );
		// verify-ignore: readonly -- render_post() renders the page in memory with do_blocks(), no HTTP request; render callbacks write at most caches.
		$html = is_post_publicly_viewable( $post ) ? Gateway\Content_Checks::render_post( $post ) : '';
		remove_filter( 'render_block_core/post-content', $grab, PHP_INT_MIN );
		remove_filter( 'wp_get_attachment_image_attributes', $look, PHP_INT_MAX );
		return array(
			'html'    => $html,
			'content' => $shown,
			'images'  => array_values( $images ),
		);
	}

	/**
	 * Findings of what a screen reader has no name for in rendered HTML (Rendered_A11y::unnamed()), one per kind, apart
	 * for what the saved markup holds, which an agent can mend (error), and what a template, a shortcode or a plugin
	 * prints, which it often cannot (warning). What leitvia/alt-text or leitvia/link-text report as an error of the saved
	 * markup already is left out.
	 *
	 * @param Gateway\Rendered_A11y $html   Rendered HTML.
	 * @param string                $saved  Block markup it comes from.
	 * @param string[]              $errors Checks that found an error in the saved markup.
	 * @return list<array<string, string>>
	 */
	private static function unnamed( Gateway\Rendered_A11y $html, string $saved, array $errors = array() ): array {
		$key    = static fn( array $place ): string => $place['kind'] . '|' . $place['what'];
		$places = array();
		$found  = $html->unnamed();
		$own    = $found ? array_flip( array_map( $key, ( new Gateway\Rendered_A11y( $saved ) )->unnamed() ) ) : array();
		foreach ( $found as $place ) {
			$severity = isset( $own[ $key( $place ) ] ) ? 'error' : 'warning';
			if ( 'warning' === $severity || ! in_array( array( 'image' => 'leitvia/alt-text', 'link' => 'leitvia/link-text' )[ $place['kind'] ] ?? '', $errors, true ) ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Two pairs.
				$places[ $place['kind'] ][ $severity ][] = trim( $place['what'] . ( '' !== $place['source'] ? ' .' . $place['source'] : '' ) );
			}
		}
		$findings = array();
		foreach ( $places as $kind => $by_severity ) {
			foreach ( $by_severity as $severity => $all ) {
				$count = count( $all );
				$names = array_values( array_unique( array_filter( $all ) ) );
				$list  = $names ? implode( ', ', array_slice( $names, 0, self::PLACES_LISTED ) ) . ( count( $names ) > self::PLACES_LISTED ? ' …' : '' ) : '-';

				$findings[] = match ( $kind ) {
					'image'  => self::finding(
						'leitvia/image-alt',
						/* translators: 1: number of images, 2: their files with the class of the element around them. */
						sprintf( _n( '%1$d image has no alt attribute in the rendered HTML, so a screen reader may read out its file name: %2$s.', '%1$d images have no alt attribute in the rendered HTML, so a screen reader may read out their file names: %2$s.', $count, 'leitvia-studio' ), $count, $list ),
						__( 'An image of the content gets its alt text with leitvia/set-alt-text (post, src with the address of the image, alt). Any other comes from a template, a shortcode or a plugin: give the image an alt text in the media library (leitvia/set-alt-text with image), or ask a person about the setting of the plugin.', 'leitvia-studio' ),
						$severity
					),
					'link'   => self::finding(
						'leitvia/link-name',
						/* translators: 1: number of links, 2: their addresses with the class of the element. */
						sprintf( _n( '%1$d link has no name in the rendered HTML, so a screen reader only says "link": %2$s.', '%1$d links have no name in the rendered HTML, so a screen reader only says "link": %2$s.', $count, 'leitvia-studio' ), $count, $list ),
						__( 'Give the link a text, or its image an alt text that names the target. An icon link of a plugin needs an aria-label: look for its label in the block or in the settings of the plugin, or ask a person.', 'leitvia-studio' ),
						$severity
					),
					'button' => self::finding(
						'leitvia/button-name',
						/* translators: 1: number of buttons, 2: their names or the class of the element. */
						sprintf( _n( '%1$d button has no name in the rendered HTML, so a screen reader only says "button": %2$s.', '%1$d buttons have no name in the rendered HTML, so a screen reader only says "button": %2$s.', $count, 'leitvia-studio' ), $count, $list ),
						__( 'Give the button a text that says what it does, or its image an alt text. An icon button of a plugin needs an aria-label: look for its label in the block or in the settings of the plugin, or ask a person.', 'leitvia-studio' ),
						$severity
					),
					default  => self::finding(
						'leitvia/field-label',
						/* translators: 1: number of form fields, 2: their names with the class of the element. */
						sprintf( _n( '%1$d form field has no label in the rendered HTML: %2$s. A placeholder is no label, it goes as soon as someone types.', '%1$d form fields have no label in the rendered HTML: %2$s. A placeholder is no label, it goes as soon as someone types.', $count, 'leitvia-studio' ), $count, $list ),
						__( 'Give each field a visible label in the settings of the form. When the plugin has none for it, ask a person, or use a form block of the site such as leitvia/contact-form.', 'leitvia-studio' ),
						$severity
					),
				};
			}
		}
		return $findings;
	}

	/**
	 * Notice about images of the media library that blocks of the page print from their attributes (a gallery, a recipe)
	 * with an empty alt, since the library has no text for them; none of them may need one.
	 *
	 * @param int[] $images Media IDs, see rendered().
	 * @return list<array<string, string>>
	 */
	private static function silent_images( array $images ): array {
		return ! $images ? array() : array(
			self::finding(
				'leitvia/media-alt',
				/* translators: 1: number of images, 2: their media IDs, separated by commas. */
				sprintf( _n( 'Blocks of the page show %1$d image of the media library that has no alt text there, so screen readers skip it: %2$s.', 'Blocks of the page show %1$d images of the media library that have no alt text there, so screen readers skip them: %2$s.', count( $images ), 'leitvia-studio' ), count( $images ), implode( ', ', array_slice( $images, 0, self::MEDIA_LISTED ) ) . ( count( $images ) > self::MEDIA_LISTED ? ' …' : '' ) ),
				__( 'Look at each image with leitvia/list-media (include with the IDs). One that says something gets an alt text with leitvia/set-alt-text; leave it empty when the image only decorates or the text beside it says the same.', 'leitvia-studio' ),
				'notice'
			),
		);
	}

	/**
	 * Warning when the text of a page reads as another language than its HTML names (Rendered_A11y::languages()): the
	 * one of the page (leitvia/set-page-structure), of Polylang or of the site; a lang on a section counts for its text.
	 *
	 * @param Gateway\Rendered_A11y $html Rendered page.
	 * @param \WP_Post              $post Post.
	 * @return list<array<string, string>>
	 */
	private static function language( Gateway\Rendered_A11y $html, \WP_Post $post ): array {
		$findings = array();
		foreach ( $html->languages( \LeitviaStudio\News\Schema::locale( $post ) ) as $named => $seen ) {
			$findings[] = self::finding(
				'leitvia/page-language',
				/* translators: 1: language code the HTML names, such as en, 2: language code of the text, such as de. */
				sprintf( __( 'The HTML names the language %1$s, but the text reads as %2$s. Screen readers pronounce it wrong, and translation tools and search engines take it for the wrong language.', 'leitvia-studio' ), $named, $seen ),
				__( 'Check the language of the text. When all pages have it, a person sets the site language under Settings, General; one page gets its own with language of leitvia/set-page-structure, a part of a page with leitviaLang on its group.', 'leitvia-studio' )
			);
		}
		return $findings;
	}

	/**
	 * Why visitors do not see a published post at its address, '' when they do: a redirect of Studio answers its path,
	 * or the address shows another post (a page whose path a docs entry or a post type of a plugin took over, as after
	 * a migration). A translation of the post at that address counts as the post.
	 *
	 * @param \WP_Post $post Post.
	 */
	private static function hidden( \WP_Post $post ): string {
		$url  = (string) get_permalink( $post );
		$home = \LeitviaStudio\Seo\Redirects::path( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$path = \LeitviaStudio\Seo\Redirects::path( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$path = '/' !== $home && str_starts_with( $path, $home . '/' ) ? substr( $path, strlen( $home ) ) : $path;
		$rows = leitvia_studio_seo_plugin_active() ? array() : (array) leitvia_studio_setting( 'redirects' );
		$row  = $rows && '' !== $path ? \LeitviaStudio\Seo\Redirects::find( $rows, $path, '' ) : null;
		if ( is_array( $row ) ) {
			/* translators: %s: target of the redirect, or 410 for a page marked as gone. */
			return sprintf( __( 'its address is redirected (%s)', 'leitvia-studio' ), (string) ( $row['to'] ?? '410' ) );
		}
		$shown = url_to_postid( $url );
		$same  = function_exists( 'pll_get_post_translations' ) ? array_map( 'intval', (array) pll_get_post_translations( $post->ID ) ) : array();
		if ( $shown && $shown !== $post->ID && ! in_array( $shown, $same, true ) ) {
			/* translators: 1: title of the post at the address, 2: its ID. */
			return sprintf( __( 'its address shows %1$s (ID %2$d)', 'leitvia-studio' ), html_entity_decode( get_the_title( $shown ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $shown );
		}
		return '';
	}

	/**
	 * Placeholders in the text of a legal page, each once: square brackets such as [Organization name] or [date], and
	 * sentences that say they are a placeholder. Shortcodes that are registered are no placeholders. Each block starts
	 * a new line, so a sentence ends with its block.
	 *
	 * @param string $content Block markup.
	 * @return list<string>
	 */
	private static function placeholders( string $content ): array {
		$text = html_entity_decode( wp_strip_all_tags( (string) preg_replace( '/<!--.*?-->/s', "\n", $content ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		preg_match_all( '/\[([^\[\]\n]{2,120})\]/u', $text, $matches );
		$found = array();
		foreach ( $matches[1] as $inner ) {
			if ( ! shortcode_exists( strtok( $inner, ' ' ) ) ) {
				$found[ '[' . $inner . ']' ] = true;
			}
		}
		// Text that says it is a placeholder, as the legal pages of the recipes do ("Placeholder: …", "This page is a
		// placeholder …") and those of the kits ("Open question: …"), in the languages of the catalogs (English, German,
		// French, Spanish): the sentence once.
		preg_match_all( '/(?:\b(?:open question|offene frage|question ouverte|pregunta abierta)[\s\x{00A0}\x{202F}]?:[^\n]*|[^.!?:\n]*\b(?:placeholder|platzhalter|espace réservé|marcador de posición)(?!\p{L})[^.!?\n]*)/iu', $text, $said );
		foreach ( $said[0] as $sentence ) {
			$found[ mb_substr( trim( $sentence ), 0, 120 ) ] = true;
		}
		return array_keys( $found );
	}

	/**
	 * What makes the motion of a page uneven, one message each: blocks with a strength (leitviaMotion) other than the
	 * site setting motion, so their durations differ; fade and rise side by side; more than one kind of striking effect
	 * (zoom, slide, wipe, blur, mask and those add-ons mark striking); more than MOTION_SCROLL kinds of scroll effect
	 * besides parallax; more than MOTION_STRIKING striking or MOTION_MAX animated blocks. The blocks of one section
	 * with an effect an add-on marks grouped (the icons of a row that draw themselves) count as one. Stagger and
	 * parallax are part of the motion of any site. A block with fade, rise or stagger inside a block whose entry effect
	 * moves it already (rise on a card of a staggered grid a pattern brings) moves twice: one message names it with its
	 * ID, the block around it and the section, and it counts no further. Nothing while the site setting is off, since
	 * nothing moves then.
	 *
	 * @param string $content Block markup.
	 * @return list<string>
	 */
	public static function motion( string $content ): array {
		$site = Animation::site();
		if ( 'off' === $site ) {
			return array();
		}
		$known   = Animation::effects();
		$effects = array();
		$other   = 0;
		$grouped = array();
		$twice   = array();
		$blocks  = array();
		foreach ( Gateway\Block_Ids::blocks( parse_blocks( $content ) ) as $section => $block ) {
			$name     = (string) ( $block['attrs']['metadata']['patternName'] ?? $block['blockName'] ?? '' );
			$blocks[] = array( $block, $section, 'p:' . $section, null, $name );
		}
		while ( $blocks ) {
			list( $block, $section, $path, $around, $label ) = array_shift( $blocks );
			$attrs = (array) ( $block['attrs'] ?? array() );
			$name  = (string) ( $block['blockName'] ?? '' );
			$id    = Gateway\Block_Ids::id( $block );
			$id    = '' !== $id ? $id : $path;
			// As Animation::render(): the reveal block by its own effect, excluded blocks never.
			$effect = 'leitvia/reveal' === $name ? (string) ( $attrs['effect'] ?? 'rise' ) : ( in_array( $name, Animation::EXCLUDED, true ) ? '' : ( $attrs['leitviaAnimation'] ?? '' ) );
			$effect = is_string( $effect ) && isset( $known[ $effect ] ) ? $effect : '';
			$inner  = array();
			foreach ( Gateway\Block_Ids::blocks( (array) ( $block['innerBlocks'] ?? array() ) ) as $index => $child ) {
				$inner[] = array( $child, $section, $path . '.' . $index, '' !== $effect && 'entry' === $known[ $effect ]['kind'] ? array( $id, $effect ) : $around, $label );
			}
			$blocks = array_merge( $inner, $blocks );
			if ( '' === $effect ) {
				continue;
			}
			$strength = $attrs['leitviaMotion'] ?? $site;
			$other   += (int) ( in_array( $strength, Animation::STRENGTHS, true ) && $strength !== $site );
			// A grouped effect counts once per section and not at all beside another effect of the section, such as drawn icons in a section that fades in.
			if ( $known[ $effect ]['grouped'] && ! empty( $grouped[ $section ] ) ) {
				continue;
			}
			if ( $around && in_array( $effect, array( 'fade', 'rise', 'stagger' ), true ) ) {
				/* translators: 1: block ID, 2: block name, 3: effect, 4: block ID of the block around it, 5: its effect, 6: pattern or block of the section. */
				$twice[] = sprintf( __( 'Block %1$s (%2$s) has %3$s inside block %4$s, whose %5$s moves it already, so it moves twice (section %6$s). Remove the inner effect; patterns bring their effects.', 'leitvia-studio' ), $id, $name, $effect, $around[0], $around[1], $label );
				continue;
			}
			$grouped[ $section ][ $effect ] = true;
			$effects[]                      = $effect;
		}
		$striking = array_values( array_filter( $effects, static fn( string $effect ): bool => $known[ $effect ]['striking'] ) );
		$kinds    = array_unique( $striking );
		$scroll   = array_unique( array_filter( $effects, static fn( string $effect ): bool => 'scroll' === $known[ $effect ]['kind'] && 'parallax' !== $effect ) );
		$messages = $twice;
		if ( $other ) {
			/* translators: 1: number of blocks, 2: site setting motion. */
			$messages[] = sprintf( _n( '%1$d animated block has a strength of its own (leitviaMotion) instead of the site setting %2$s, so its duration differs.', '%1$d animated blocks have a strength of their own (leitviaMotion) instead of the site setting %2$s, so their durations differ.', $other, 'leitvia-studio' ), $other, $site );
		}
		if ( ! array_diff( array( 'fade', 'rise' ), $effects ) ) {
			$messages[] = __( 'Sections fade in and rise on the same page.', 'leitvia-studio' );
		}
		if ( count( $kinds ) > 1 ) {
			/* translators: %s: list of effects. */
			$messages[] = sprintf( __( 'The page mixes striking effects: %s.', 'leitvia-studio' ), implode( ', ', $kinds ) );
		}
		if ( count( $scroll ) > self::MOTION_SCROLL ) {
			/* translators: 1: list of effects, 2: maximum. */
			$messages[] = sprintf( __( 'The page mixes scroll effects: %1$s; at most %2$d kinds besides parallax.', 'leitvia-studio' ), implode( ', ', $scroll ), self::MOTION_SCROLL );
		}
		if ( count( $striking ) > self::MOTION_STRIKING ) {
			/* translators: 1: number of blocks, 2: maximum. */
			$messages[] = sprintf( __( '%1$d blocks have a striking effect, more than %2$d.', 'leitvia-studio' ), count( $striking ), self::MOTION_STRIKING );
		}
		if ( count( $effects ) > self::MOTION_MAX ) {
			/* translators: 1: number of blocks, 2: maximum. */
			$messages[] = sprintf( __( '%1$d blocks are animated, more than %2$d.', 'leitvia-studio' ), count( $effects ), self::MOTION_MAX );
		}
		return $messages;
	}

	/**
	 * Presets the markup names that the active global settings do not define, as "type/slug".
	 *
	 * @param string $content Block markup.
	 * @return list<string>
	 */
	private static function drift( string $content ): array {
		preg_match_all( '/(?:var:preset\|([a-z-]+)\||--wp--preset--([a-z-]+?)--)([a-z0-9-]+)/', $content, $matches, PREG_SET_ORDER );
		preg_match_all( '/"(textColor|backgroundColor|borderColor|fontSize)":"([a-z0-9-]+)"/', $content, $attrs, PREG_SET_ORDER );
		$used = array();
		foreach ( $matches as $match ) {
			$used[] = array( '' !== $match[1] ? $match[1] : $match[2], $match[3] );
		}
		foreach ( $attrs as $attr ) {
			$used[] = array( 'fontSize' === $attr[1] ? 'font-size' : 'color', $attr[2] );
		}
		$known   = array();
		$missing = array();
		foreach ( $used as [ $type, $slug ] ) {
			if ( ! isset( self::PRESETS[ $type ] ) ) {
				continue;
			}
			$known[ $type ] ??= self::slugs( self::PRESETS[ $type ] );
			if ( ! isset( $known[ $type ][ $slug ] ) ) {
				$missing[ "{$type}/{$slug}" ] = true;
			}
		}
		return array_keys( $missing );
	}

	/**
	 * Images of other hosts as warnings of a write: the browser of every visitor asks that host before anyone agrees.
	 *
	 * @param string $content Block markup.
	 * @return list<array<string, mixed>>
	 */
	public static function foreign_images( string $content ): array {
		$findings = array();
		foreach ( self::foreign_media( $content ) as $block => $media ) {
			if ( isset( $media['image'] ) ) {
				$findings[] = array( 'block' => $block ) + self::finding(
					'leitvia/foreign-media',
					/* translators: %s: host names. */
					sprintf( __( 'The block loads an image from %s in the browser of every visitor before anyone agrees, which sends the IP address of the visitor there.', 'leitvia-studio' ), implode( ', ', array_unique( $media['image'] ) ) ),
					__( 'Take the image into the media library with leitvia/add-media (url, alt text) and point the content to the new file with leitvia/localize-media.', 'leitvia-studio' ),
					'warning'
				);
			}
		}
		return $findings;
	}

	/**
	 * Media of other hosts that the saved content embeds, per block (leitviaId, else path ID): by kind (image, video,
	 * audio, iframe) the host names. Images are img with src and srcset, picture sources, url() in a style attribute and
	 * the background image of a block; video and audio count with their sources and poster. Hosts of the own site and
	 * of the filter leitvia_studio_own_hosts (Consent::service_for()) are no other hosts; core/embed and
	 * leitvia/consent-embed keep their address in the block comment and render behind the consent placeholder. With a
	 * context, a dynamic block counts with what it renders (markup()), such as the player of a podcast plugin that keeps
	 * its address in an attribute.
	 *
	 * @param string                    $content Block markup.
	 * @param array<string, mixed>|null $context Block context (postId, postType) to render dynamic blocks with, null for the saved markup only.
	 * @return array<string, array<string, list<string>>>
	 */
	public static function foreign_media( string $content, ?array $context = null ): array {
		$found = array();
		$add   = static function ( string $block, string $kind, string $url ) use ( &$found ): void {
			$url = trim( html_entity_decode( $url, ENT_QUOTES ) );
			$url = str_starts_with( $url, '//' ) ? 'https:' . $url : $url;
			if ( '' !== \LeitviaStudio\Consent\Consent::service_for( $url ) ) {
				$found[ $block ][ $kind ][] = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			}
		};
		$walk  = static function ( array $blocks, string $prefix ) use ( &$walk, $add, $context ): void {
			foreach ( Gateway\Block_Ids::blocks( $blocks ) as $index => $block ) {
				$id   = '' !== Gateway\Block_Ids::id( $block ) ? Gateway\Block_Ids::id( $block ) : $prefix . $index;
				$back = $block['attrs']['style']['background']['backgroundImage']['url'] ?? '';
				if ( is_string( $back ) ) {
					$add( $id, 'image', $back );
				}
				[ $html, $inner ] = self::markup( $block, $context );
				$tags             = new \WP_HTML_Tag_Processor( $html );
				$in               = 'image';
				while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
					$tag = strtolower( (string) $tags->get_tag() );
					if ( in_array( $tag, array( 'video', 'audio', 'picture' ), true ) ) {
						$in = $tags->is_tag_closer() || 'picture' === $tag ? 'image' : $tag;
					}
					if ( $tags->is_tag_closer() ) {
						continue;
					}
					$kind = match ( $tag ) {
						'img', 'source', 'track' => 'img' === $tag ? 'image' : $in,
						'video', 'audio'         => $tag,
						'iframe', 'embed'        => 'iframe',
						default                  => '',
					};
					foreach ( array( 'src', 'poster', 'data' ) as $name ) {
						$url = $tags->get_attribute( $name );
						if ( '' !== $kind && is_string( $url ) ) {
							$add( $id, $kind, $url );
						}
					}
					$set = $tags->get_attribute( 'srcset' );
					foreach ( is_string( $set ) ? explode( ',', $set ) : array() as $candidate ) {
						$add( $id, 'image', (string) strtok( trim( $candidate ), ' ' ) );
					}
					$style = $tags->get_attribute( 'style' );
					if ( is_string( $style ) && preg_match_all( '/url\(\s*[\'"]?([^\'")]+)/i', $style, $urls ) ) {
						foreach ( $urls[1] as $url ) {
							$add( $id, 'image', $url );
						}
					}
				}
				if ( $inner ) {
					$walk( (array) $block['innerBlocks'], $prefix . $index . '.' );
				}
			}
		};
		$walk( parse_blocks( $content ), 'p:' );
		return array_map( static fn( array $kinds ): array => array_map( static fn( array $hosts ): array => array_values( array_unique( $hosts ) ), $kinds ), $found );
	}

	/**
	 * Script elements with JSON-LD in the saved content, per block (leitviaId, else path ID): the schema types they
	 * name, nested and in @graph included, and the source as block name with the class of the script. With a context,
	 * a dynamic block counts with what it renders (markup()), such as the script a plugin block prints.
	 *
	 * @param string                    $content Block markup.
	 * @param array<string, mixed>|null $context Block context (postId, postType) to render dynamic blocks with, null for the saved markup only.
	 * @return array<string, array{types: list<string>, source: string, questions: list<string>}>
	 */
	public static function foreign_schema( string $content, ?array $context = null ): array {
		$found     = array();
		$types     = static function ( $data ) use ( &$types ): array {
			if ( ! is_array( $data ) ) {
				return array();
			}
			$own = isset( $data['@type'] ) ? (array) $data['@type'] : array();
			foreach ( $data as $value ) {
				$own = array_merge( $own, $types( $value ) );
			}
			return array_values( array_unique( array_filter( $own, 'is_string' ) ) );
		};
		$questions = static function ( $data ) use ( &$questions ): array {
			if ( ! is_array( $data ) ) {
				return array();
			}
			$own = in_array( 'Question', (array) ( $data['@type'] ?? array() ), true ) && is_string( $data['name'] ?? null ) ? array( $data['name'] ) : array();
			foreach ( $data as $value ) {
				$own = array_merge( $own, $questions( $value ) );
			}
			return $own;
		};
		$walk      = static function ( array $blocks, string $prefix ) use ( &$walk, &$found, $types, $questions, $context ): void {
			foreach ( Gateway\Block_Ids::blocks( $blocks ) as $index => $block ) {
				$id               = '' !== Gateway\Block_Ids::id( $block ) ? Gateway\Block_Ids::id( $block ) : $prefix . $index;
				[ $html, $inner ] = self::markup( $block, $context );
				$tags             = new \WP_HTML_Tag_Processor( $html );
				while ( $tags->next_tag( array( 'tag_name' => 'script' ) ) ) {
					if ( 'application/ld+json' !== strtolower( trim( (string) $tags->get_attribute( 'type' ) ) ) ) {
						continue;
					}
					$class        = trim( (string) $tags->get_attribute( 'class' ) );
					$data         = json_decode( $tags->get_modifiable_text(), true );
					$found[ $id ] = array(
						'types'     => array_values( array_unique( array_merge( $found[ $id ]['types'] ?? array(), $types( $data ) ) ) ),
						'source'    => trim( ( null !== $block['blockName'] ? (string) $block['blockName'] : 'core/freeform' ) . ( '' !== $class ? ' .' . $class : '' ) ),
						'questions' => array_values( array_unique( array_merge( $found[ $id ]['questions'] ?? array(), $questions( $data ) ) ) ),
					);
				}
				if ( $inner ) {
					$walk( (array) $block['innerBlocks'], $prefix . $index . '.' );
				}
			}
		};
		$walk( parse_blocks( $content ), 'p:' );
		return $found;
	}

	/**
	 * Text of HTML as a visitor reads it, for comparisons: without tags and scripts, entities decoded, spaces folded,
	 * lower case.
	 *
	 * @param string $html HTML or text.
	 */
	private static function plain( string $html ): string {
		return mb_strtolower( trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) );
	}

	/**
	 * Headings that end with a question mark outside an FAQ (leitvia/faq, core/details, a group with the block style
	 * faq), counted.
	 *
	 * @param array<int|string, array<string, mixed>> $blocks Parsed blocks.
	 */
	public static function loose_questions( array $blocks ): int {
		$count = 0;
		foreach ( $blocks as $block ) {
			$name = (string) ( $block['blockName'] ?? '' );
			if ( in_array( $name, array( 'leitvia/faq', 'core/details' ), true ) || \LeitviaStudio\Blocks\Faq::marked( $block ) ) {
				continue;
			}
			if ( 'core/heading' === $name && str_ends_with( trim( wp_strip_all_tags( (string) $block['innerHTML'] ) ), '?' ) ) {
				++$count;
			}
			$count += self::loose_questions( (array) ( $block['innerBlocks'] ?? array() ) );
		}
		return $count;
	}

	/**
	 * Places with lost characters in the title, the text and the alt texts of a post, at most five, each a few words
	 * around it: three or more question marks in a row, or the replacement character U+FFFD, both what is left of
	 * umlauts and dashes after a move of the database without utf8mb4.
	 *
	 * @param string $title   Title of the post.
	 * @param string $content Block markup.
	 * @return list<string>
	 */
	public static function lost_characters( string $title, string $content ): array {
		$texts = array( $title, html_entity_decode( wp_strip_all_tags( (string) preg_replace( '/<!--.*?-->/s', ' ', $content ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$tags  = new \WP_HTML_Tag_Processor( $content );
		while ( $tags->next_tag( array( 'tag_name' => 'img' ) ) ) {
			$texts[] = (string) $tags->get_attribute( 'alt' );
		}
		$places = array();
		foreach ( $texts as $text ) {
			if ( preg_match_all( '/\S{0,20}(?:\?{3,}|\x{FFFD})\S{0,20}/u', $text, $matches ) ) {
				$places = array_merge( $places, $matches[0] );
			}
		}
		return array_slice( array_values( array_unique( $places ) ), 0, 5 );
	}

	/**
	 * Markup of a block for the checks of other hosts, and whether its inner blocks still need a walk of their own: the
	 * saved markup; with a context, a dynamic block of a plugin or of core renders with it and its output stands for
	 * the block and its inner blocks. core/embed and leitvia/consent-embed stay with their saved markup, they render
	 * behind the consent placeholder. A render that fails counts as the saved markup.
	 *
	 * @param array<string, mixed>      $block   Parsed block.
	 * @param array<string, mixed>|null $context Block context, null for the saved markup only.
	 * @return array{0: string, 1: bool}
	 */
	private static function markup( array $block, ?array $context ): array {
		$saved = implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) );
		$name  = (string) ( $block['blockName'] ?? '' );
		$type  = '' !== $name ? \WP_Block_Type_Registry::get_instance()->get_registered( $name ) : null;
		if ( null === $context || ! $type || ! $type->is_dynamic() || in_array( $name, array( 'core/embed', 'leitvia/consent-embed' ), true ) ) {
			return array( $saved, true );
		}
		try {
			return array( ( new \WP_Block( $block, $context ) )->render(), false );
		} catch ( \Throwable $error ) {
			return array( $saved, true );
		}
	}

	/**
	 * Slugs of a preset list of the global settings, theme, default and custom origins together.
	 *
	 * @param string[] $path Settings path.
	 * @return array<string, true>
	 */
	private static function slugs( array $path ): array {
		$slugs = array();
		foreach ( (array) wp_get_global_settings( $path ) as $origin ) {
			foreach ( is_array( $origin ) ? $origin : array() as $preset ) {
				if ( isset( $preset['slug'] ) ) {
					$slugs[ (string) $preset['slug'] ] = true;
				}
			}
		}
		return $slugs;
	}

	/**
	 * Buttons with fixed colors (style.color) in content that render a button (a link or button element with the class
	 * wp-block-button__link), each with the contrast of its text on its ground: the fixed
	 * value where it has one, else the button color of the theme (elements.button). null where a side cannot be read,
	 * such as a gradient.
	 *
	 * @param string $content Block markup.
	 * @return list<float|null>
	 */
	public static function button_colors( string $content ): array {
		$theme   = (array) wp_get_global_styles( array( 'elements', 'button', 'color' ) );
		$palette = array_column( (array) wp_get_global_settings( array( 'color', 'palette', 'theme' ) ), 'color', 'slug' );
		// A preset as the hex value of the palette: var(--wp--preset--color--ink) or var:preset|color|ink, the first role
		// the palette has in a fallback chain such as var(--wp--preset--color--button, var(--wp--preset--color--ink)).
		$value  = static function ( $color ) use ( $palette ): string {
			preg_match_all( '/(?:--color--|\|color\|)([a-z0-9-]+)/', (string) $color, $slugs );
			foreach ( $slugs[1] as $slug ) {
				if ( isset( $palette[ $slug ] ) ) {
					return (string) $palette[ $slug ];
				}
			}
			return $slugs[1] ? '' : (string) $color;
		};
		$ratios = array();
		$walk   = static function ( array $blocks ) use ( &$walk, &$ratios, $theme, $value ): void {
			foreach ( $blocks as $block ) {
				$color = (array) ( $block['attrs']['style']['color'] ?? array() );
				// Only a button with its link element shows the colors; a button without one (only text, such as
				// <strong>) has no shape to paint, and fix-button-colors leaves it, see Block_Edit::without_fixed_colors().
				$link = ( new \WP_HTML_Tag_Processor( (string) ( $block['innerContent'][0] ?? '' ) ) )->next_tag( array( 'class_name' => 'wp-block-button__link' ) );
				if ( 'core/button' === $block['blockName'] && $color && $link ) {
					$ratio    = isset( $color['gradient'] ) ? null : \LeitviaStudio\Tokens\Contrast::ratio( $value( $color['text'] ?? $theme['text'] ?? '' ), $value( $color['background'] ?? $theme['background'] ?? '' ) );
					$ratios[] = is_float( $ratio ) ? round( $ratio, 2 ) : null;
				}
				$walk( (array) $block['innerBlocks'] );
			}
		};
		$walk( parse_blocks( $content ) );
		return $ratios;
	}

	/**
	 * Number of covers with a fixed overlay color (customOverlayColor) in content.
	 *
	 * @param string $content Block markup.
	 */
	private static function cover_colors( string $content ): int {
		$walk = static function ( array $blocks ) use ( &$walk ): int {
			$count = 0;
			foreach ( $blocks as $block ) {
				$count += (int) ( 'core/cover' === $block['blockName'] && '' !== (string) ( $block['attrs']['customOverlayColor'] ?? '' ) );
				$count += $walk( (array) $block['innerBlocks'] );
			}
			return $count;
		};
		return $walk( parse_blocks( $content ) );
	}

	/**
	 * Fix of a link that waits for the import of its post (leitvia/broken-link with waiting import).
	 */
	public static function waiting_fix(): string {
		return __( 'This post is not imported yet. Leave the link; import the post first. Never point it at the old domain.', 'leitvia-studio' ) . ' ' . __( 'Once every post is imported and the link still leads nowhere, repair it with leitvia/repair-links.', 'leitvia-studio' );
	}

	/**
	 * Fix of links that name a post by its ID, see query_links().
	 */
	public static function query_fix(): string {
		return __( 'Repair them with leitvia/repair-links and auto; without post it repairs such links on every post of the site in one call.', 'leitvia-studio' );
	}

	/**
	 * Links of markup that name a published post by its ID instead of its address (Gateway\Normalize::permalink_of()).
	 *
	 * @param string $content Block markup.
	 * @return list<string>
	 */
	public static function query_links( string $content ): array {
		$found = array();
		$tags  = str_contains( $content, 'p=' ) ? new \WP_HTML_Tag_Processor( $content ) : null;
		while ( $tags && $tags->next_tag( array( 'tag_name' => 'a' ) ) ) {
			$href = $tags->get_attribute( 'href' );
			if ( is_string( $href ) && '' !== Gateway\Normalize::permalink_of( trim( $href ) ) ) {
				$found[] = trim( $href );
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * Findings of markup built past the patterns: mostly Custom HTML, a layout of its own (leitvia/custom-render), and a
	 * form of its own in a Custom HTML block (leitvia/own-form) instead of a form block with spam protection, privacy
	 * note and error messages.
	 *
	 * @param string $content Block markup.
	 * @param string $where   Slug of the template or template part the markup belongs to, '' for the content of a post.
	 * @return list<array<string, mixed>>
	 */
	public static function own_build( string $content, string $where = '' ): array {
		$html     = str_contains( $content, '<!-- wp:html' ) ? self::custom_html( parse_blocks( $content ) ) : '';
		$findings = array();
		if ( strlen( $html ) >= self::CUSTOM_MIN && strlen( $html ) * 2 > strlen( trim( $content ) ) ) {
			$findings[] = self::finding(
				'leitvia/custom-render',
				'' === $where
					/* translators: 1: characters of Custom HTML, 2: characters of the whole content. */
					? sprintf( __( 'Most of the page is Custom HTML (%1$d of %2$d characters): a layout of its own outside the patterns, tokens and checks of the site.', 'leitvia-studio' ), strlen( $html ), strlen( trim( $content ) ) )
					/* translators: 1: slug of the template, 2: characters of Custom HTML, 3: characters of the whole template. */
					: sprintf( __( 'Most of the template %1$s is Custom HTML (%2$d of %3$d characters): a layout of its own outside the patterns, tokens and checks of the site.', 'leitvia-studio' ), $where, strlen( $html ), strlen( trim( $content ) ) ),
				__( 'Rebuild it from patterns: a page with leitvia/compose-page and its texts, a template or part with leitvia/update-template or leitvia/update-template-part; a look the patterns lack goes into the site styles of the child theme. Ask the person before the layout of its own goes.', 'leitvia-studio' )
			);
		}
		if ( false !== stripos( $html, '<form' ) ) {
			$findings[] = self::finding(
				'leitvia/own-form',
				'' === $where
					? __( 'The page has a form of its own in a Custom HTML block, without the spam protection, privacy note and error messages of the form blocks.', 'leitvia-studio' )
					/* translators: %s: slug of the template. */
					: sprintf( __( 'The template %s has a form of its own in a Custom HTML block, without the spam protection, privacy note and error messages of the form blocks.', 'leitvia-studio' ), $where ),
				__( 'Replace it with the block leitvia/contact-form or another form block of the site, and ask the person where its messages go.', 'leitvia-studio' )
			);
		}
		return $findings;
	}

	/**
	 * The markup of every Custom HTML block of a block tree.
	 *
	 * @param array<int|string, array<string, mixed>> $blocks Parsed blocks.
	 */
	private static function custom_html( array $blocks ): string {
		$html = '';
		foreach ( $blocks as $block ) {
			$html .= 'core/html' === ( $block['blockName'] ?? '' ) ? (string) $block['innerHTML'] : self::custom_html( (array) ( $block['innerBlocks'] ?? array() ) );
		}
		return $html;
	}

	/**
	 * Published posts and pages that are the sample content of WordPress ("Hello world!", "Sample Page"), in English
	 * or in the language WordPress was installed in: slug and title of the sample.
	 *
	 * @return list<string> Title and ID of each.
	 */
	private static function sample_content(): array {
		// phpcs:disable WordPress.WP.I18n -- The strings of WordPress itself, as wp_install_defaults() wrote them.
		$samples = array(
			'post' => array( array( 'hello-world', 'Hello world!' ), array( translate_with_gettext_context( 'hello-world', 'Default post slug', 'default' ), translate( 'Hello world!', 'default' ) ) ),
			'page' => array( array( 'sample-page', 'Sample Page' ), array( translate( 'sample-page', 'default' ), translate( 'Sample Page', 'default' ) ) ),
		);
		// phpcs:enable WordPress.WP.I18n
		$found = array();
		foreach ( $samples as $type => $pairs ) {
			$posts = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'post_name__in'  => array_unique( array_map( 'sanitize_title', array_column( $pairs, 0 ) ) ),
					'posts_per_page' => 10,
					'lang'           => '',
				)
			);
			foreach ( $posts as $post ) {
				if ( in_array( $post->post_title, array_column( $pairs, 1 ), true ) ) {
					$found[] = sprintf( '"%s" (%d)', $post->post_title, $post->ID );
				}
			}
		}
		return $found;
	}

	/**
	 * One audit-only finding on the whole page or site, a warning unless said otherwise.
	 *
	 * @param string $check    Check name.
	 * @param string $message  What is wrong.
	 * @param string $fix      How to fix it.
	 * @param string $severity error, warning or notice.
	 * @return array<string, string>
	 */
	private static function finding( string $check, string $message, string $fix, string $severity = 'warning' ): array {
		return array(
			'check'    => $check,
			'severity' => $severity,
			'block'    => '',
			'message'  => $message,
			'fix'      => $fix,
		);
	}
}
