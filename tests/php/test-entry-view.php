<?php
/**
 * Single view of entries of the content model.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Model\Entry_View;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;

/**
 * Template single-<type> without byline and reading time, the section "More <type>", the facts list and a byline that
 * hides without an author.
 */
class Test_Entry_View extends WP_UnitTestCase {

	/**
	 * Registers the model fixture and the templates; renders as an anonymous visitor.
	 */
	public function set_up(): void {
		parent::set_up();
		update_option( Model::OPTION, json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/model/events.json' ), true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		Model::forget();
		Registrar::register();
		Entry_View::register();
		wp_set_current_user( 0 );
	}

	/**
	 * Unregisters the templates and drops the cached model.
	 */
	public function tear_down(): void {
		foreach ( array( 'event', 'person' ) as $type ) {
			if ( WP_Block_Templates_Registry::get_instance()->is_registered( 'leitvia-studio//single-' . $type ) ) {
				unregister_block_template( 'leitvia-studio//single-' . $type );
			}
		}
		unset( $GLOBALS['post'] );
		Model::forget();
		parent::tear_down();
	}

	/**
	 * A published entry of a type.
	 *
	 * @param string               $type  Post type.
	 * @param string               $title Title.
	 * @param array<string, mixed> $meta  Meta values.
	 */
	private function entry( string $type, string $title, array $meta = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => $type,
				'post_title'  => $title,
				'post_status' => 'publish',
				'meta_input'  => $meta,
			)
		);
	}

	/**
	 * Every public type of the model gets single-<type> with the title as h1 and without byline and reading time;
	 * repeater types get none.
	 */
	public function test_template_per_public_type(): void {
		$registry = WP_Block_Templates_Registry::get_instance();
		$this->assertTrue( $registry->is_registered( 'leitvia-studio//single-person' ) );
		$this->assertFalse( $registry->is_registered( 'leitvia-studio//single-event_session' ) );
		$template = $registry->get_registered( 'leitvia-studio//single-event' );
		$this->assertInstanceOf( WP_Block_Template::class, $template );
		$this->assertSame( 'single-event', $template->slug );
		$this->assertSame( array( 'event' ), $template->post_types );
		$this->assertStringContainsString( '<!-- wp:post-title {"level":1,', $template->content );
		$this->assertStringContainsString( '"postType":"event"', $template->content );
		$this->assertStringContainsString( '>More events</h2>', $template->content );
		$this->assertStringContainsString( '<!-- wp:post-content {"align":"full",', $template->content, 'wide and full blocks of the content reach the width of the entry' );
		foreach ( array( 'post-author-name', 'post-time-to-read', 'post-date', 'hidden-page-post-byline' ) as $absent ) {
			$this->assertStringNotContainsString( $absent, $template->content, $absent );
		}
		$this->assertSame( $template->content, serialize_blocks( parse_blocks( $template->content ) ), 'markup as the serializer writes it' );
	}

	/**
	 * "More <type>" lists other entries of the type without the current one, and disappears with its heading when
	 * there is no other entry.
	 */
	public function test_more_entries(): void {
		$template = WP_Block_Templates_Registry::get_instance()->get_registered( 'leitvia-studio//single-event' );
		preg_match( '#<!-- wp:query .*<!-- /wp:query -->#s', $template->content, $query );
		$this->assertNotEmpty( $query );

		$current         = $this->entry( 'event', 'Spring walk' );
		$GLOBALS['post'] = get_post( $current ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The single view sets the current entry.
		$this->assertSame( '', trim( do_blocks( $query[0] ) ), 'no other entry, no section' );

		$this->entry( 'event', 'Autumn walk' );
		$this->entry( 'person', 'Ada Brandt' );
		$html = do_blocks( $query[0] );
		$this->assertStringContainsString( 'More events', $html );
		$this->assertStringContainsString( 'Autumn walk', $html );
		$this->assertStringNotContainsString( 'Spring walk', $html );
		$this->assertStringNotContainsString( 'Ada Brandt', $html );
	}

	/**
	 * The single page as the front end renders it, with the query nested in main: "More events" leaves the current
	 * entry out there too. A copy of the query attribute in render_block_data did not reach a nested post template.
	 */
	public function test_rendered_single_page_leaves_the_current_entry_out(): void {
		global $_wp_current_template_id, $_wp_current_template_content;
		$current = $this->entry( 'event', 'Spring walk' );
		$this->entry( 'event', 'Autumn walk' );
		$this->go_to( get_permalink( $current ) );
		$this->assertTrue( is_singular( 'event' ) );
		$template                     = WP_Block_Templates_Registry::get_instance()->get_registered( 'leitvia-studio//single-event' );
		$_wp_current_template_id      = $template->id;
		$_wp_current_template_content = $template->content;
		$html                         = get_the_block_template_html();
		$_wp_current_template_id      = null;
		$_wp_current_template_content = null;
		$more                         = (string) strstr( $html, 'More events' );
		$this->assertNotSame( '', $more, 'section More events rendered' );
		$this->assertStringContainsString( 'Autumn walk', $more );
		$this->assertStringNotContainsString( 'Spring walk', $more );
	}

	/**
	 * Breadcrumbs of an entry of a type without archive name the first published page with a query of the type
	 * between Home and the entry; a type with archive keeps the archive link of core alone.
	 */
	public function test_breadcrumbs_link_the_overview_page(): void {
		$home  = array(
			'label' => 'Home',
			'url'   => home_url( '/' ),
		);
		$entry = array( 'label' => 'Ada Brandt' );
		$query = '<!-- wp:query {"query":{"perPage":10,"postType":"person"}} --><div class="wp-block-query"></div><!-- /wp:query -->';
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Draft people',
				'post_status'  => 'draft',
				'post_content' => $query,
			)
		);
		$overview = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Our team',
				'post_status'  => 'publish',
				'post_content' => $query,
			)
		);

		$this->go_to( get_permalink( $this->entry( 'person', 'Ada Brandt' ) ) );
		$items = Entry_View::breadcrumbs( array( $home, $entry ) );
		$this->assertCount( 3, $items );
		$this->assertSame( 'Our team', $items[1]['label'] );
		$this->assertSame( get_permalink( $overview ), $items[1]['url'] );
		$this->assertSame( $entry, $items[2] );

		$this->go_to( get_permalink( $this->entry( 'event', 'Spring walk' ) ) );
		$this->assertSame( array( $home, $entry ), Entry_View::breadcrumbs( array( $home, $entry ) ), 'archive of core, no page' );

		$this->go_to( get_permalink( $overview ) );
		$this->assertSame( array( $home, $entry ), Entry_View::breadcrumbs( array( $home, $entry ) ), 'pages stay as they are' );
	}

	/**
	 * The pattern Entry facts renders as a description list with the label as dt and the bound value as dd; the
	 * suffix adds the currency to a value and stays away from an empty one.
	 */
	public function test_facts_pattern_is_a_description_list(): void {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia-studio/content-entry-facts' );
		$this->assertIsArray( $pattern );
		$event  = $this->entry(
			'event',
			'Spring walk',
			array(
				'event_start' => '2026-11-05T18:30:00',
				'event_price' => 12.5,
			)
		);
		$markup = str_replace( array( '"entry_date"', '"entry_price"', '"entry_places"' ), array( '"event_start"', '"event_price"', '"event_venue"' ), $pattern['content'] );
		$block  = new WP_Block(
			parse_blocks( $markup )[0],
			array(
				'postId'   => $event,
				'postType' => 'event',
			)
		);
		$html   = $block->render();
		$this->assertMatchesRegularExpression( '#<dl\b[^>]*class="[^"]*is-style-leitvia-facts#', $html );
		$this->assertSame( 3, substr_count( $html, '<dt' ) );
		$this->assertSame( 3, substr_count( $html, '<dd' ) );
		$this->assertStringNotContainsString( '<p', $html );
		$this->assertMatchesRegularExpression( '#<dt[^>]*>Price</dt>\s*<dd[^>]*>12.5 €</dd>#', $html );
		$this->assertMatchesRegularExpression( '#<dt[^>]*>Free places</dt>\s*<dd[^>]*></dd>#', $html, 'empty field, no suffix' );
		$this->assertSame( substr_count( $html, '<div' ), substr_count( $html, '</div>' ) );
		$this->assertSame( 1, substr_count( $html, '</dl>' ) );
	}

	/**
	 * A byline group with the author block disappears when the post type has no author support; with an author it stays.
	 */
	public function test_byline_without_author(): void {
		$byline = '<!-- wp:group {"layout":{"type":"flex","flexWrap":"nowrap"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>By</p><!-- /wp:paragraph --><!-- wp:post-author-name /--></div><!-- /wp:group -->';
		$render = static function ( int $id ) use ( $byline ): string {
			$block = new WP_Block(
				parse_blocks( $byline )[0],
				array(
					'postId'   => $id,
					'postType' => (string) get_post_type( $id ),
				)
			);
			return $block->render();
		};
		$author = self::factory()->user->create( array( 'display_name' => 'Ada Brandt' ) );
		$post   = self::factory()->post->create( array( 'post_author' => $author ) );
		$this->assertStringContainsString( 'Ada Brandt', $render( $post ) );
		$this->assertStringContainsString( '>By</p>', $render( $post ) );
		$this->assertSame( '', $render( $this->entry( 'event', 'Spring walk' ) ) );
	}

	/**
	 * On the page of an entry the excerpt WordPress makes from the content goes, so the start of the content does not
	 * show twice; a written excerpt stays, and so does the excerpt of another entry (kit real-estate, R17).
	 */
	public function test_made_excerpt_hides_on_the_page_of_its_entry(): void {
		$made    = self::factory()->post->create(
			array(
				'post_type'    => 'person',
				'post_title'   => 'Ada Brandt',
				'post_status'  => 'publish',
				'post_excerpt' => '',
				'post_content' => '<!-- wp:paragraph --><p>Ada leads the walks.</p><!-- /wp:paragraph -->',
			)
		);
		$written = self::factory()->post->create(
			array(
				'post_type'    => 'person',
				'post_title'   => 'Ben Ott',
				'post_status'  => 'publish',
				'post_excerpt' => 'Guide since 2019.',
			)
		);
		$block   = static fn( int $id ): WP_Block => new WP_Block( array( 'blockName' => 'core/post-excerpt' ), array( 'postId' => $id ) );
		$this->go_to( get_permalink( $made ) );
		$this->assertSame( '', Entry_View::hide_made_excerpt( '<p>Ada leads the walks.</p>', array(), $block( $made ) ) );
		$this->assertSame( '<p>Guide since 2019.</p>', Entry_View::hide_made_excerpt( '<p>Guide since 2019.</p>', array(), $block( $written ) ) );
		$this->go_to( get_permalink( $written ) );
		$this->assertSame( '<p>Guide since 2019.</p>', Entry_View::hide_made_excerpt( '<p>Guide since 2019.</p>', array(), $block( $written ) ) );
	}

	/**
	 * A written excerpt the content starts with does not show twice on the page of the entry (kit events, E30).
	 */
	public function test_excerpt_that_starts_the_content_hides(): void {
		$same  = self::factory()->post->create(
			array(
				'post_type'    => 'event',
				'post_title'   => 'Opening',
				'post_status'  => 'publish',
				'post_excerpt' => 'Ten years of audits.',
				'post_content' => '<!-- wp:paragraph --><p>Ten years of audits. What we learned.</p><!-- /wp:paragraph -->',
			)
		);
		$block = new WP_Block( array( 'blockName' => 'core/post-excerpt' ), array( 'postId' => $same ) );
		$this->go_to( get_permalink( $same ) );
		$this->assertSame( '', Entry_View::hide_made_excerpt( '<p>Ten years of audits.</p>', array(), $block ) );
		wp_update_post(
			array(
				'ID'           => $same,
				'post_excerpt' => 'What the day brings.',
			)
		);
		$this->assertSame( '<p>What the day brings.</p>', Entry_View::hide_made_excerpt( '<p>What the day brings.</p>', array(), $block ) );
	}

	/**
	 * The excerpt WordPress makes from content with a facts list leaves the list out, so a teaser does not run into
	 * its labels (kit real-estate, R25); a written excerpt stays.
	 */
	public function test_made_excerpt_leaves_the_facts_list_out(): void {
		$facts = '<!-- wp:group {"className":"is-style-leitvia-facts"} --><div class="wp-block-group is-style-leitvia-facts"><!-- wp:paragraph --><p>Role</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Partner</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$id    = self::factory()->post->create(
			array(
				'post_type'    => 'person',
				'post_status'  => 'publish',
				'post_excerpt' => '',
				'post_content' => '<!-- wp:paragraph --><p>Schools have room.</p><!-- /wp:paragraph -->' . $facts,
			)
		);
		$this->assertSame( 'Schools have room.', trim( get_the_excerpt( $id ) ) );
		$event = self::factory()->post->create(
			array(
				'post_type'    => 'event',
				'post_status'  => 'publish',
				'post_excerpt' => 'Written.',
				'post_content' => $facts,
			)
		);
		$this->assertSame( 'Written.', get_the_excerpt( $event ) );
	}

	/**
	 * On the page of an entry the facts of its type come before the content: fields by label, start and end as one
	 * span, a term and a linked entry named singular, a relation by the type it links, in both directions; yes or no
	 * fields, images, consent and fields with facts false stay out; a format of the model formats the value. Content with its own facts list and other entries get none (S32, E30, E32).
	 */
	public function test_facts_of_the_entry_before_its_content(): void {
		$model                                 = Model::current();
		$fields                                = $model['postTypes']['event']['fields'];
		$model['postTypes']['event']['fields'] = array(
			'event_start' => $fields['event_start'],
			'event_end'   => array(
				'type'  => 'datetime',
				'label' => 'End',
			),
		) + $fields + array(
			'event_lat'  => array(
				'type'  => 'number',
				'label' => 'Latitude',
				'facts' => false,
			),
			'event_home' => array(
				'type'  => 'boolean',
				'label' => 'Show on the home page',
			),
			'consent_on' => array(
				'type'  => 'date',
				'label' => 'Consent given on',
			),
		);
		$model['postTypes']['event']['fields']['event_price'] += array(
			'format' => 'money',
			'unit'   => '€',
		);
		update_option( Model::OPTION, $model );
		Model::forget();
		Registrar::register();
		$ada   = $this->entry( 'person', 'Ada Brandt' );
		$ben   = $this->entry( 'person', 'Ben Ott' );
		$event = $this->entry(
			'event',
			'Spring walk',
			array(
				'event_start'    => '2026-11-05T18:30:00',
				'event_end'      => '2026-11-05T20:00:00',
				'event_venue'    => 'Old mill & yard',
				'event_price'    => 12.5,
				'event_level'    => 'beginner',
				'event_lat'      => 48.137,
				'event_home'     => '1',
				'consent_on'     => '2026-01-01',
				'event_speakers' => array( $ada ),
			)
		);
		wp_set_object_terms( $event, 'Walk', 'event_type' );
		$render = static fn( int $id, string $html = '<div class="entry-content">Text</div>' ): string => Entry_View::entry_facts( $html, array(), new WP_Block( array( 'blockName' => 'core/post-content' ), array( 'postId' => $id ) ) );

		$this->go_to( get_permalink( $event ) );
		$html = $render( $event );
		$this->assertStringStartsWith( '<dl class="leitvia-entry-facts is-style-leitvia-facts">', $html );
		$this->assertStringEndsWith( '</dl><div class="entry-content">Text</div>', $html );
		$this->assertStringContainsString( '<dt>Period</dt><dd>November 5, 2026 6:30 pm to November 5, 2026 8:00 pm</dd>', $html );
		$this->assertStringNotContainsString( '<dt>End</dt>', $html );
		$this->assertStringContainsString( '<dt>Venue</dt><dd>Old mill &amp; yard</dd>', $html );
		$this->assertStringContainsString( '<dt>Price</dt><dd>12.50' . "\u{00A0}" . '€</dd>', $html, 'format and unit of the model' );
		$this->assertStringContainsString( '<dt>Level</dt><dd>Beginner</dd>', $html );
		$this->assertStringContainsString( '<dt>Event type</dt><dd>Walk</dd>', $html );
		$this->assertStringContainsString( '<dt>Person</dt><dd><a href="' . esc_url( get_permalink( $ada ) ) . '">Ada Brandt</a></dd>', $html );
		foreach ( array( 'Show on the home page', 'Consent', 'Poster', 'Speakers', 'Latitude' ) as $absent ) {
			$this->assertStringNotContainsString( $absent, $html, $absent );
		}
		$this->assertSame( 'x', $render( $ada, 'x' ), 'another entry than the one on screen' );
		// entryFacts false on the type turns the list off.
		$model = get_option( Model::OPTION );
		update_option( Model::OPTION, array_replace_recursive( $model, array( 'postTypes' => array( 'event' => array( 'entryFacts' => false ) ) ) ) );
		Model::forget();
		$this->assertSame( 'x', $render( $event, 'x' ), 'entryFacts false' );
		update_option( Model::OPTION, $model );
		Model::forget();

		$this->go_to( get_permalink( $ada ) );
		$this->assertStringContainsString( '<dt>Event</dt><dd><a href="' . esc_url( get_permalink( $event ) ) . '">Spring walk</a></dd>', $render( $ada, '' ), 'the other end of the relation' );
		$this->go_to( get_permalink( $ben ) );
		$this->assertSame( 'x', $render( $ben, 'x' ), 'nothing to show' );

		// A field the content shows through a binding is not repeated in the list.
		wp_update_post(
			array(
				'ID'           => $event,
				'post_content' => '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"leitvia/meta","args":{"key":"event_venue"}}}}} --><p></p><!-- /wp:paragraph --><!-- wp:heading {"metadata":{"bindings":{"content":{"source":"leitvia/relation","args":{"relation":"event_speakers","field":"title"}}}}} --><h2 class="wp-block-heading"></h2><!-- /wp:heading -->',
			)
		);
		$this->go_to( get_permalink( $event ) );
		$html = $render( $event );
		$this->assertStringNotContainsString( '<dt>Venue</dt>', $html );
		$this->assertStringNotContainsString( '<dt>Person</dt>', $html, 'a bound relation' );
		$this->assertStringContainsString( '<dt>Level</dt><dd>Beginner</dd>', $html );

		wp_update_post(
			array(
				'ID'           => $event,
				'post_content' => '<!-- wp:group {"className":"is-style-leitvia-facts"} --><div class="wp-block-group is-style-leitvia-facts"></div><!-- /wp:group -->',
			)
		);
		$this->go_to( get_permalink( $event ) );
		$this->assertSame( 'x', $render( $event, 'x' ), 'the content has its own facts list' );
	}

	/**
	 * On the page of an entry a featured image fills the 16:9 frame only when it is wide and in landscape; a square
	 * monogram keeps its format at most 384 px wide, a small landscape image at its own width (S27, E31).
	 */
	public function test_small_or_upright_featured_image_keeps_its_format(): void {
		$event = $this->entry( 'event', 'Spring walk' );
		$image = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', $event );
		set_post_thumbnail( $event, $image );
		$block    = parse_blocks( '<!-- wp:post-featured-image {"aspectRatio":"16/9","align":"wide"} /-->' )[0];
		$instance = new WP_Block( $block, array( 'postId' => $event ) );
		$size     = static function ( int $width, int $height ) use ( $image ): void {
			$meta           = (array) wp_get_attachment_metadata( $image );
			$meta['width']  = $width;
			$meta['height'] = $height;
			wp_update_attachment_metadata( $image, $meta );
		};
		$this->go_to( get_permalink( $event ) );

		$size( 512, 512 );
		$html = Entry_View::featured_image( '<figure>cropped</figure>', $block, $instance );
		$this->assertStringContainsString( Entry_View::NATURAL, $html );
		$this->assertStringContainsString( 'width:384px', $html );
		$this->assertStringNotContainsString( 'aspect-ratio', $html );
		$this->assertStringNotContainsString( 'alignwide', $html );

		$size( 800, 450 );
		$this->assertStringContainsString( 'width:800px', Entry_View::featured_image( '<figure>cropped</figure>', $block, $instance ) );

		$size( 1600, 900 );
		$this->assertSame( '<figure>cropped</figure>', Entry_View::featured_image( '<figure>cropped</figure>', $block, $instance ), 'wide enough' );

		$size( 512, 512 );
		$this->go_to( home_url( '/' ) );
		$this->assertSame( '<figure>cropped</figure>', Entry_View::featured_image( '<figure>cropped</figure>', $block, $instance ), 'lists keep the crop' );
	}
}
