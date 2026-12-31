<?php
/**
 * Table of contents: list, generated ids, patterns, escaping.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Blocks\Table_Of_Contents;
use LeitviaStudio\Gateway\Abilities\Setup;
use LeitviaStudio\News\Aside;

/**
 * Renders posts through core/post-content, like a template does, so the heading filter sees the content render.
 */
class Test_Table_Of_Contents extends WP_UnitTestCase {

	/**
	 * Post of the last render_post().
	 *
	 * @var int
	 */
	private int $post_id = 0;

	/**
	 * Saved heading markup.
	 *
	 * @param int    $level  Heading level.
	 * @param string $text   Heading HTML.
	 * @param string $anchor Own id, empty for none.
	 */
	private static function heading( int $level, string $text, string $anchor = '' ): string {
		$attrs = array_filter(
			array(
				'level'  => 2 === $level ? null : $level,
				'anchor' => '' === $anchor ? null : $anchor,
			)
		);
		$id    = '' === $anchor ? '' : ' id="' . $anchor . '"';
		return '<!-- wp:heading' . ( $attrs ? ' ' . wp_json_encode( $attrs ) : '' ) . " -->\n<h{$level} class=\"wp-block-heading\"{$id}>{$text}</h{$level}>\n<!-- /wp:heading -->\n";
	}

	/**
	 * Creates a post and renders it through core/post-content.
	 *
	 * @param string $content Post content.
	 */
	private function render_post( string $content ): string {
		Table_Of_Contents::forget();
		$this->post_id = self::factory()->post->create( array( 'post_content' => $content ) );
		return $this->render_part( 1 );
	}

	/**
	 * Renders a part of the post of the last render_post() through core/post-content, as the address of that part does.
	 *
	 * @param int $part Part, from 1.
	 */
	private function render_part( int $part ): string {
		$id = $this->post_id;
		$this->go_to( 1 === $part ? get_permalink( $id ) : add_query_arg( 'page', $part, get_permalink( $id ) ) );
		setup_postdata( get_post( $id ) );
		$GLOBALS['post'] = get_post( $id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The loop of a template.
		return do_blocks( '<!-- wp:post-content /-->' );
	}

	/**
	 * Removes the test pattern.
	 */
	public function tear_down(): void {
		unregister_block_pattern( 'leitvia-test/toc' );
		parent::tear_down();
	}

	/**
	 * (1) Levels 2 and 3 as nested lists in a nav named by its visible heading; level 4 stays out.
	 */
	public function test_nested_list_in_labelled_nav(): void {
		$html = $this->render_post( "<!-- wp:leitvia/table-of-contents /-->\n" . self::heading( 2, 'Start' ) . self::heading( 3, 'Install' ) . self::heading( 4, 'Deep' ) . self::heading( 2, 'Use' ) );
		$this->assertMatchesRegularExpression( '#<nav [^>]*aria-labelledby="([^"]+)"[^>]*><h2 id="\1" class="wp-block-leitvia-table-of-contents__title">On this page</h2>#', $html );
		$this->assertStringContainsString( '<ol><li><a href="#start">Start</a><ol><li><a href="#install">Install</a></li></ol></li><li><a href="#use">Use</a></li></ol></nav>', $html );
		$this->assertStringNotContainsString( 'href="#deep"', $html );
	}

	/**
	 * (2) Headings without an id get a stable, unique id; own anchors stay; levels 2 to 4 when set.
	 */
	public function test_ids_are_added_unique_and_own_anchors_stay(): void {
		$content = '<!-- wp:leitvia/table-of-contents {"levels":[2,3,4]} /-->' . "\n" . self::heading( 2, 'Usage' ) . self::heading( 3, 'Setup', 'own' ) . self::heading( 2, 'Usage' ) . self::heading( 4, 'Own' ) . self::heading( 2, 'own' );
		$html    = $this->render_post( $content );
		$this->assertStringContainsString( '<h2 id="usage" class="wp-block-heading">Usage</h2>', $html );
		$this->assertStringContainsString( '<h2 id="usage-2" class="wp-block-heading">Usage</h2>', $html );
		$this->assertStringContainsString( '<h3 class="wp-block-heading" id="own">Setup</h3>', $html );
		$this->assertStringContainsString( '<h4 id="own-2" class="wp-block-heading">Own</h4>', $html );
		$this->assertStringContainsString( '<h2 id="own-3" class="wp-block-heading">own</h2>', $html );
		$this->assertStringContainsString( 'href="#usage-2"', $html );
		$this->assertStringContainsString( 'href="#own"', $html );
		$this->assertSame( $html, $this->render_post( $content ), 'same ids on every render' );
	}

	/**
	 * (2) A shortcode in a heading, such as a price, shows resolved in the list and in the generated id, never raw.
	 */
	public function test_shortcodes_in_headings_are_resolved(): void {
		add_shortcode( 'leitvia_test_price', static fn(): string => '<strong>149 Euro</strong>' );
		$html = $this->render_post( "<!-- wp:leitvia/table-of-contents /-->\n" . self::heading( 2, 'Plan from [leitvia_test_price]' ) . self::heading( 2, 'Use' ) );
		remove_shortcode( 'leitvia_test_price' );
		$this->assertStringContainsString( '<li><a href="#plan-from-149-euro">Plan from 149 Euro</a></li>', $html );
		$this->assertStringContainsString( '<h2 id="plan-from-149-euro" class="wp-block-heading">', $html );
		$this->assertStringNotContainsString( 'leitvia_test_price', (string) strstr( $html, '</nav>', true ), 'the list carries no shortcode' );
	}

	/**
	 * (2) Non-breaking spaces of a heading (U+00A0 as entity or character, U+202F) stay in the list, so "ab 14,90 €" does
	 * not break in a narrow column; the generated id stays the one of plain spaces.
	 */
	public function test_non_breaking_spaces_stay(): void {
		$html = $this->render_post( "<!-- wp:leitvia/table-of-contents /-->\n" . self::heading( 2, "Care ab&nbsp;14,90\u{202F}€ a month" ) . self::heading( 2, "Plan  ab\u{00A0}9" ) );
		$this->assertStringContainsString( '<a href="#' . sanitize_title( 'Care ab 14,90 € a month' ) . "\">Care ab\u{00A0}14,90\u{202F}€ a month</a>", $html );
		$this->assertStringContainsString( "<a href=\"#plan-ab-9\">Plan ab\u{00A0}9</a>", $html, 'plain spaces still collapse' );
	}

	/**
	 * (2) Without a table of contents in the post, headings stay as saved.
	 */
	public function test_no_ids_without_table_of_contents(): void {
		$html = $this->render_post( self::heading( 2, 'Usage' ) . self::heading( 2, 'More' ) );
		$this->assertStringContainsString( '<h2 class="wp-block-heading">Usage</h2>', $html );
	}

	/**
	 * (2) A table of contents in the template before the content, as a column beside it, lists the headings of a post
	 * without one, at its own levels, and the headings get the ids it links to.
	 */
	public function test_table_of_contents_in_the_template(): void {
		$this->render_post( self::heading( 2, 'Usage' ) . self::heading( 3, 'Setup' ) . self::heading( 4, 'Deep' ) );
		Table_Of_Contents::forget();
		$html = do_blocks( '<!-- wp:leitvia/table-of-contents {"levels":[2,3,4]} /--><!-- wp:post-content /-->' );
		$this->assertStringContainsString( '<a href="#deep">Deep</a>', $html );
		$this->assertStringContainsString( '<h2 id="usage" class="wp-block-heading">Usage</h2>', $html );
		$this->assertStringContainsString( '<h4 id="deep" class="wp-block-heading">Deep</h4>', $html );
	}

	/**
	 * (2) An empty column with the class leitvia-toc (theme template page-legal) takes the table of contents of the h2 in
	 * the style Lines; a column with content of its own and one without the class stay as they are.
	 */
	public function test_place_in_the_template_takes_the_list(): void {
		$this->render_post( self::heading( 2, 'Provider' ) . self::heading( 3, 'Address' ) . self::heading( 2, 'Liability' ) );
		Table_Of_Contents::forget();
		$html = do_blocks( '<!-- wp:column {"className":"leitvia-toc"} --><div class="wp-block-column leitvia-toc"></div><!-- /wp:column --><!-- wp:post-content /-->' );
		// Core adds its layout classes to the column (is-layout-flow and the rest).
		$this->assertMatchesRegularExpression( '#<div class="wp-block-column leitvia-toc[^"]*"><nav [^>]*class="[^"]*is-style-lines#', $html );
		$this->assertStringContainsString( '<a href="#liability">Liability</a>', $html );
		$this->assertStringNotContainsString( 'href="#address"', $html, 'h2 only' );
		$this->assertStringContainsString( '<h2 id="provider" class="wp-block-heading">Provider</h2>', $html );

		Table_Of_Contents::forget();
		$plain = do_blocks( '<!-- wp:column --><div class="wp-block-column"></div><!-- /wp:column -->' );
		$this->assertStringNotContainsString( '<nav', $plain );
	}

	/**
	 * (2) A long list in the place of a template: the title above, the list closed in details for phones and the same
	 * list open after it for the column beside the text; CSS displays one of the two. Elsewhere it stays one details.
	 */
	public function test_long_list_in_the_place_is_open_beside_the_text(): void {
		$this->render_post( implode( '', array_map( static fn( int $i ): string => self::heading( 2, 'Clause ' . $i ), range( 1, Table_Of_Contents::COLLAPSE_FROM ) ) ) );
		Table_Of_Contents::forget();
		$html = do_blocks( '<!-- wp:column {"className":"leitvia-toc"} --><div class="wp-block-column leitvia-toc"></div><!-- /wp:column --><!-- wp:post-content /-->' );
		$this->assertStringContainsString( '<h2 id="leitvia-toc-title" class="wp-block-leitvia-table-of-contents__title">On this page</h2><details class="wp-block-leitvia-table-of-contents__details is-narrow"><summary><span class="wp-block-leitvia-table-of-contents__total">12 sections</span></summary><ol><li><a href="#clause-1">Clause 1</a>', $html );
		$this->assertStringContainsString( '</ol></details><ol><li><a href="#clause-1">Clause 1</a>', $html );
		$this->assertSame( 1, substr_count( $html, 'id="leitvia-toc-title"' ), 'one title' );

		$css = (string) file_get_contents( dirname( LEITVIA_STUDIO_FILE ) . '/build/blocks/table-of-contents/style-index.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local build file.
		$this->assertMatchesRegularExpression( '#\.wp-block-leitvia-table-of-contents__details\.is-narrow\+ol\{display:none\}#', $css );
	}

	/**
	 * (2) Signs without a Latin form drop out of a generated id instead of turning it into section: a legal heading
	 * keeps a readable slug, a heading of nothing else falls back to section, numbered when it repeats.
	 */
	public function test_signs_drop_out_of_the_id(): void {
		$html = $this->render_post( "<!-- wp:leitvia/table-of-contents /-->\n" . self::heading( 2, 'Angaben gemäß § 5 DDG (vormals § 5 TMG)' ) . self::heading( 2, '§' ) . self::heading( 2, '§§' ) );
		$this->assertStringContainsString( '<h2 id="angaben-gemas-5-ddg-vormals-5-tmg" class="wp-block-heading">', $html );
		$this->assertStringContainsString( '<a href="#section">§</a>', $html );
		$this->assertStringContainsString( '<a href="#section-2">§§</a>', $html );
	}

	/**
	 * (3) Fewer than two entries render nothing.
	 */
	public function test_fewer_than_two_entries_render_nothing(): void {
		$html = $this->render_post( "<!-- wp:leitvia/table-of-contents /-->\n" . self::heading( 2, 'Only' ) . self::heading( 4, 'Deep' ) );
		$this->assertStringNotContainsString( '<nav', $html );
	}

	/**
	 * (4) Headings in theme patterns and synced patterns count and get their ids.
	 */
	public function test_patterns_and_synced_patterns_count(): void {
		register_block_pattern(
			'leitvia-test/toc',
			array(
				'title'   => 'TOC test',
				'content' => self::heading( 2, 'From pattern' ),
			)
		);
		$synced = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => self::heading( 3, 'From synced' ),
			)
		);
		$html   = $this->render_post( "<!-- wp:leitvia/table-of-contents /-->\n<!-- wp:pattern {\"slug\":\"leitvia-test/toc\"} /-->\n<!-- wp:block {\"ref\":{$synced}} /-->" );
		$this->assertStringContainsString( '<a href="#from-pattern">From pattern</a><ol><li><a href="#from-synced">From synced</a>', $html );
		$this->assertStringContainsString( '<h2 id="from-pattern" class="wp-block-heading">', $html );
		$this->assertStringContainsString( '<h3 id="from-synced" class="wp-block-heading">', $html );
	}

	/**
	 * (6) Display companion adds a hidden chapter button with a progress bar and a modal dialog with the same list;
	 * inline, the default and an unknown value render the list alone.
	 */
	public function test_companion_adds_button_and_dialog(): void {
		$headings = self::heading( 2, 'Start' ) . self::heading( 2, 'Use' );
		$html     = $this->render_post( '<!-- wp:leitvia/table-of-contents {"display":"companion"} /-->' . "\n" . $headings );
		$list     = '<ol><li><a href="#start">Start</a></li><li><a href="#use">Use</a></li></ol>';
		$this->assertMatchesRegularExpression( '#<nav [^>]*class="[^"]*\bis-display-companion\b#', $html );
		$this->assertStringContainsString( '<div class="wp-block-leitvia-table-of-contents__companion" hidden data-count="Section %1$d of %2$d">', $html );
		$this->assertStringContainsString( '<button type="button" class="wp-block-leitvia-table-of-contents__open" aria-haspopup="dialog"><span class="wp-block-leitvia-table-of-contents__label">Chapters</span>', $html );
		$this->assertStringContainsString( 'role="progressbar" aria-label="Reading progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"', $html );
		$this->assertMatchesRegularExpression( '#<dialog class="wp-block-leitvia-table-of-contents__dialog" aria-labelledby="(leitvia-toc-dialog-\d+)"><div class="wp-block-leitvia-table-of-contents__sheet"><h2 id="\1" class="wp-block-leitvia-table-of-contents__title">On this page</h2>#', $html );
		$this->assertStringContainsString( '</h2>' . $list . '<button type="button" class="wp-block-leitvia-table-of-contents__close">Close</button>', $html );
		$this->assertSame( 2, substr_count( $html, $list ), 'the list in the flow and in the dialog' );

		foreach ( array( '', ' {"display":"inline"}', ' {"display":"floating"}' ) as $attrs ) {
			$plain = $this->render_post( '<!-- wp:leitvia/table-of-contents' . $attrs . ' /-->' . "\n" . $headings );
			$this->assertStringContainsString( $list . '</nav>', $plain, $attrs );
			$this->assertStringNotContainsString( '<dialog', $plain, $attrs );
			$this->assertStringNotContainsString( 'is-display-companion', $plain, $attrs );
		}
	}

	/**
	 * (5) Heading text and ids are escaped; markup in a heading becomes plain text.
	 */
	public function test_output_is_escaped(): void {
		$html = $this->render_post( "<!-- wp:leitvia/table-of-contents /-->\n" . self::heading( 2, 'A &lt;b&gt; &amp; <em>c</em>' ) . self::heading( 2, 'Quote', 'x&quot;onmouseover=&quot;y' ) );
		$this->assertStringContainsString( '>A &lt;b&gt; &amp; c</a>', $html );
		$this->assertStringNotContainsString( '"onmouseover', $html );
	}

	/**
	 * Inline code of a heading stays code in its entry, so the typography of WordPress leaves --json and straight
	 * quotes as written; the id comes from the text as before, a heading without code stays plain text.
	 */
	public function test_entry_keeps_inline_code(): void {
		$html = $this->render_post( "<!-- wp:leitvia/table-of-contents /-->\n" . self::heading( 2, '<code>status --json</code>' ) . self::heading( 2, 'Press <kbd>Ctrl</kbd> and run <code class="x">a "b" &amp; &lt;c&gt;</code> now' ) . self::heading( 2, 'Plain -- text' ) );
		$this->assertStringContainsString( '<a href="#status-json"><code>status --json</code></a>', $html );
		$this->assertStringContainsString( '>Press <kbd>Ctrl</kbd> and run <code>a &quot;b&quot; &amp; &lt;c&gt;</code> now</a>', $html );
		$this->assertStringContainsString( '<code>status --json</code></a>', wptexturize( $html ) );
		$this->assertStringContainsString( '>Plain &#8212; text</a>', $html, 'text outside code is set as before' );
	}

	/**
	 * Three parts: the table of contents in part 1, Arrival in parts 1 and 2, an own id in part 3 and an h4 with an
	 * own id there that the list leaves out.
	 *
	 * @param string $attrs Attributes of the table of contents, JSON with a leading space or empty.
	 */
	private static function three_parts( string $attrs = '' ): string {
		$next = "<!-- wp:nextpage -->\n<!--nextpage-->\n<!-- /wp:nextpage -->\n";
		return '<!-- wp:leitvia/table-of-contents' . $attrs . " /-->\n"
			. self::heading( 2, 'Arrival' ) . self::heading( 3, 'Ferry' ) . $next
			. self::heading( 2, 'Highlands' ) . self::heading( 2, 'Arrival' ) . $next
			. self::heading( 2, 'Islands', 'isles' ) . self::heading( 4, 'Deep', 'deep' ) . self::heading( 2, 'Departure' );
	}

	/**
	 * (7) In part 2 of three, scope all groups the entries by part: the part links lead to their parts, the current
	 * one with aria-current page; entries of parts 1 and 3 link to the address of their part plus the anchor, those of
	 * part 2 to the anchor alone. The list stands at the top of part 2, which has none of its own, and the second
	 * Arrival gets its id, not the one of part 1.
	 */
	public function test_parts_link_to_their_part(): void {
		$this->render_post( self::three_parts() );
		$html = $this->render_part( 2 );
		$one  = home_url( '/?p=' ) . $this->post_id;
		$this->assertStringContainsString(
			'<ol><li><a href="' . $one . '">Part 1</a><ol><li><a href="' . $one . '#arrival">Arrival</a><ol><li><a href="' . $one . '#ferry">Ferry</a></li></ol></li></ol></li>'
			. '<li><a href="' . $one . '&#038;page=2" aria-current="page">Part 2</a><ol><li><a href="#highlands">Highlands</a></li><li><a href="#arrival-2">Arrival</a></li></ol></li>'
			. '<li><a href="' . $one . '&#038;page=3">Part 3</a><ol><li><a href="' . $one . '&#038;page=3#isles">Islands</a></li><li><a href="' . $one . '&#038;page=3#departure">Departure</a></li></ol></li></ol></nav>',
			$html
		);
		$this->assertMatchesRegularExpression( '#^<div [^>]*class="[^"]*\bwp-block-post-content\b[^"]*"[^>]*><nav #', $html, 'the list at the top of the part' );
		$this->assertSame( 1, substr_count( $html, '<nav ' ) );
		$this->assertStringContainsString( '<h2 id="highlands" class="wp-block-heading">Highlands</h2>', $html );
		$this->assertStringContainsString( '<h2 id="arrival-2" class="wp-block-heading">Arrival</h2>', $html );
		$this->assertStringNotContainsString( 'Ferry</h3>', $html, 'part 1 does not render in part 2' );
	}

	/**
	 * (7) With pretty permalinks the parts are /<slug>/<n>/; in part 1 its own entries link to the anchor alone and
	 * the list in the flow is not repeated.
	 */
	public function test_parts_with_pretty_permalinks(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$html = $this->render_post( self::three_parts() );
		$url  = get_permalink( $this->post_id );
		$this->assertStringContainsString( '<a href="' . $url . '" aria-current="page">Part 1</a><ol><li><a href="#arrival">Arrival</a>', $html );
		$this->assertStringContainsString( '<li><a href="' . $url . '2/#arrival-2">Arrival</a></li>', $html );
		$this->assertStringContainsString( '<li><a href="' . $url . '3/#departure">Departure</a></li>', $html );
		$this->assertStringContainsString( '<h2 id="arrival" class="wp-block-heading">Arrival</h2>', $html );
		$this->assertSame( 1, substr_count( $html, '<nav ' ) );
	}

	/**
	 * (7) Scope part lists the current part alone, without part links; a post without parts ignores the scope.
	 */
	public function test_scope_part_lists_the_current_part(): void {
		$this->render_post( self::three_parts( ' {"scope":"part"}' ) );
		$html = $this->render_part( 3 );
		$this->assertStringContainsString( '<ol><li><a href="#isles">Islands</a></li><li><a href="#departure">Departure</a></li></ol></nav>', $html );
		$this->assertStringNotContainsString( 'Part 1', $html );
		$this->assertStringNotContainsString( 'arrival', $html );

		$plain = $this->render_post( '<!-- wp:leitvia/table-of-contents {"scope":"part"} /-->' . "\n" . self::heading( 2, 'Start' ) . self::heading( 2, 'Use' ) );
		$this->assertStringContainsString( '<ol><li><a href="#start">Start</a></li><li><a href="#use">Use</a></li></ol></nav>', $plain );
	}

	/**
	 * (8) anchor_url() for add-ons: in part 2, an anchor of part 1 or 3 gets the address of its part, generated ids,
	 * own ids and own ids of headings outside the list alike; an anchor of part 2 and an unknown one stay #anchor, so
	 * does every anchor of a post without parts. A leading # is allowed.
	 */
	public function test_anchor_url_for_add_ons(): void {
		$this->render_post( self::three_parts() );
		$id  = $this->post_id;
		$one = home_url( '/?p=' ) . $id;
		$this->render_part( 2 );
		$this->assertSame( $one . '#ferry', Table_Of_Contents::anchor_url( $id, 'ferry' ) );
		$this->assertSame( $one . '&page=3#isles', Table_Of_Contents::anchor_url( get_post( $id ), '#isles' ) );
		$this->assertSame( $one . '&page=3#deep', Table_Of_Contents::anchor_url( $id, 'deep' ) );
		$this->assertSame( '#arrival-2', Table_Of_Contents::anchor_url( $id, 'arrival-2' ) );
		$this->assertSame( '#nowhere', Table_Of_Contents::anchor_url( $id, 'nowhere' ) );

		$this->render_post( "<!-- wp:leitvia/table-of-contents /-->\n" . self::heading( 2, 'Start' ) );
		$this->assertSame( '#start', Table_Of_Contents::anchor_url( $this->post_id, 'start' ) );
		$this->assertSame( '#x', Table_Of_Contents::anchor_url( 0, 'x' ) );
	}

	/**
	 * (9) A long list starts closed: from COLLAPSE_FROM entries the title and the number of sections are the summary of
	 * a details around the list, the nav stays named by the title. One entry fewer renders open as before.
	 */
	public function test_long_list_renders_closed(): void {
		$headings = static fn( int $n ): string => implode( '', array_map( static fn( int $i ): string => self::heading( 1 === $i % 3 ? 2 : 3, 'Section ' . $i ), range( 1, $n ) ) );
		$long     = $this->render_post( "<!-- wp:leitvia/table-of-contents /-->\n" . $headings( Table_Of_Contents::COLLAPSE_FROM ) );
		$this->assertMatchesRegularExpression( '#<nav [^>]*aria-labelledby="leitvia-toc-title"[^>]*><details class="wp-block-leitvia-table-of-contents__details"><summary><h2 id="leitvia-toc-title" class="wp-block-leitvia-table-of-contents__title">On this page</h2> <span class="wp-block-leitvia-table-of-contents__total">12 sections</span></summary><ol><li><a href="\#section-1">Section 1</a><ol>#', $long );
		$this->assertStringContainsString( '</ol></details></nav>', $long );
		$this->assertStringNotContainsString( '<details open', $long );

		$short = $this->render_post( "<!-- wp:leitvia/table-of-contents /-->\n" . $headings( Table_Of_Contents::COLLAPSE_FROM - 1 ) );
		$this->assertStringNotContainsString( '<details', $short );
		$this->assertStringContainsString( '<h2 id="leitvia-toc-title" class="wp-block-leitvia-table-of-contents__title">On this page</h2><ol>', $short );
	}

	/**
	 * Saves choices of leitvia/set-post-details with the theme Leitvia active.
	 *
	 * @param array<string, string> $details Values by key.
	 */
	private static function details( array $details ): void {
		switch_theme( 'leitvia' );
		require_once get_theme_file_path( 'inc/post-details.php' );
		update_option( Setup::POST_DETAILS_OPTION, $details );
	}

	/**
	 * (11) Beside the text of a post contents collapsed renders the title and the list twice, closed for small screens
	 * and open for the column, for a short list and a long one: one name on the nav, no id twice. The stylesheet shows
	 * one of the two, with the breakpoint of the post columns of the theme.
	 */
	public function test_collapsed_beside_the_text(): void {
		self::details( array( 'contents' => 'collapsed' ) );
		$title = '<h2 class="wp-block-leitvia-table-of-contents__title">On this page</h2>';
		foreach ( array( 2, Table_Of_Contents::COLLAPSE_FROM + 1 ) as $count ) {
			$this->render_post( implode( '', array_map( static fn( int $i ): string => self::heading( 2, 'Clause ' . $i ), range( 1, $count ) ) ) );
			Table_Of_Contents::forget();
			$html = do_blocks( Aside::top( '' ) . '<!-- wp:post-content /-->' );
			$list = '<ol>' . implode( '', array_map( static fn( int $i ): string => "<li><a href=\"#clause-$i\">Clause $i</a></li>", range( 1, $count ) ) ) . '</ol>';
			$this->assertMatchesRegularExpression( '#<nav [^>]*class="[^"]*\bleitvia-toc-collapsed\b[^"]*"#', $html );
			$this->assertStringContainsString( '<details class="wp-block-leitvia-table-of-contents__details"><summary>' . $title . ' <span class="wp-block-leitvia-table-of-contents__total">' . $count . ' sections</span></summary>' . $list . '</details>' . $title . $list . '</nav>', $html );
			$this->assertSame( 1, preg_match_all( '#<nav [^>]*aria-label="On this page"#', $html ) );
			$this->assertStringNotContainsString( 'leitvia-toc-title', $html, 'no id to repeat, no second name' );
			$this->assertStringContainsString( '<h2 id="clause-2" class="wp-block-heading">', $html );
		}

		$css = (string) file_get_contents( dirname( LEITVIA_STUDIO_FILE ) . '/build/blocks/table-of-contents/style-index.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local build file.
		$this->assertMatchesRegularExpression( '#@media\s*\(width\s*>=\s*64rem\)\s*\{\.leitvia-toc-collapsed>details\{display:none\}\}#', $css );
		$this->assertMatchesRegularExpression( '#@media\s*\(width\s*<\s*64rem\)\s*\{\.leitvia-toc-collapsed>details\s*~\s*:is\(h2,\s*ol\)\{display:none\}\}#', $css );
	}

	/**
	 * (11) By default the block beside the text is the one before, byte for byte, and a table of contents set in the
	 * text ignores collapsed.
	 */
	public function test_auto_and_the_text_stay_as_before(): void {
		$content = "<!-- wp:leitvia/table-of-contents /-->\n" . self::heading( 2, 'Start' ) . self::heading( 2, 'Use' );
		$before  = $this->render_post( $content );
		$this->assertMatchesRegularExpression( '#<nav [^>]*><h2 id="leitvia-toc-title" class="wp-block-leitvia-table-of-contents__title">On this page</h2><ol>#', $before );
		self::details( array() );
		$this->assertSame( '<!-- wp:leitvia/table-of-contents /-->', Aside::top( '' ) );
		self::details( array( 'contents' => 'auto' ) );
		$this->assertSame( '<!-- wp:leitvia/table-of-contents /-->', Aside::top( '' ) );
		self::details( array( 'contents' => 'collapsed' ) );
		$this->assertSame( $before, $this->render_post( $content ) );
	}

	/**
	 * (12) contents_heading names every table of contents, escaped: in the flow, in the closed line, in the dialog of the
	 * companion and in the preview of the editor.
	 */
	public function test_name_of_the_site(): void {
		self::details( array( 'contents_heading' => 'In "short" <b>' ) );
		$name     = 'In &quot;short&quot; &lt;b&gt;';
		$headings = self::heading( 2, 'Start' ) . self::heading( 2, 'Use' );
		$html     = $this->render_post( '<!-- wp:leitvia/table-of-contents {"display":"companion"} /-->' . "\n" . $headings );
		$this->assertStringContainsString( '<h2 id="leitvia-toc-title" class="wp-block-leitvia-table-of-contents__title">' . $name . '</h2>', $html );
		$this->assertMatchesRegularExpression( '#<h2 id="leitvia-toc-dialog-\d+" class="wp-block-leitvia-table-of-contents__title">' . $name . '</h2>#', $html );
		$this->assertStringNotContainsString( 'On this page', $html );

		self::details(
			array(
				'contents'         => 'collapsed',
				'contents_heading' => 'In "short" <b>',
			)
		);
		$this->render_post( $headings );
		Table_Of_Contents::forget();
		$html = do_blocks( Aside::top( '' ) . '<!-- wp:post-content /-->' );
		$this->assertStringContainsString( 'aria-label="' . $name . '"', $html );
		$this->assertStringContainsString( '<summary><h2 class="wp-block-leitvia-table-of-contents__title">' . $name . '</h2>', $html );

		$this->assertSame( 10, has_action( 'enqueue_block_editor_assets', array( Table_Of_Contents::class, 'editor_data' ) ) );
		$handle = generate_block_asset_handle( Table_Of_Contents::BLOCK, 'editorScript' );
		wp_register_script( $handle, false, array(), '1', true ); // Test_Consent_Scripts empties the registry; does nothing when the script is there.
		Table_Of_Contents::editor_data();
		$data = implode( '', (array) wp_scripts()->get_inline_script_data( $handle, 'before' ) );
		$this->assertStringContainsString( 'window.leitviaStudioContentsHeading = "In \"short\" \u003Cb\u003E";', $data );
	}

	/**
	 * (10) The opened long list scrolls in itself: in the sticky post sidebar of the theme its end stays in reach.
	 */
	public function test_opened_list_scrolls_in_itself(): void {
		$css = (string) file_get_contents( dirname( LEITVIA_STUDIO_FILE ) . '/build/blocks/table-of-contents/style-index.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local build file.
		$this->assertMatchesRegularExpression( '#\.wp-block-leitvia-table-of-contents__details\[open\]>ol\{[^}]*max-height:50vh[^}]*overflow-y:auto#', $css );
	}
}
