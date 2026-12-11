<?php
/**
 * Block bindings sources of the content model.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;

/**
 * The sources leitvia/meta, leitvia/setting and leitvia/relation render declared, readable values, escaped, and nothing else.
 */
class Test_Bindings extends WP_UnitTestCase {

	/**
	 * Stores the fixture and registers it; renders as an anonymous visitor.
	 */
	public function set_up(): void {
		parent::set_up();
		update_option( Model::OPTION, json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/model/events.json' ), true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		Model::forget();
		Registrar::register();
		update_option( 'date_format', 'd.m.Y' );
		update_option( 'time_format', 'H:i' );
		wp_set_current_user( 0 );
	}

	/**
	 * Unregisters the settings and drops the cached model.
	 */
	public function tear_down(): void {
		foreach ( array( 'company_phone', 'company_email' ) as $key ) {
			unregister_setting( Registrar::SETTINGS_GROUP, Registrar::SETTING_PREFIX . $key );
		}
		Model::forget();
		parent::tear_down();
	}

	/**
	 * Renders a paragraph whose content is bound, with "Fallback" as saved content.
	 *
	 * @param string               $source  Source name.
	 * @param array<string, mixed> $args    Source arguments.
	 * @param int                  $post_id Post of the block context.
	 */
	private function paragraph( string $source, array $args, int $post_id = 0 ): string {
		$attrs = array(
			'metadata' => array(
				'bindings' => array(
					'content' => array(
						'source' => $source,
						'args'   => $args,
					),
				),
			),
		);
		$html  = $this->render( '<!-- wp:paragraph ' . wp_json_encode( $attrs ) . ' --><p>Fallback</p><!-- /wp:paragraph -->', $post_id );
		// Core adds the block class to the paragraph since 7.0.
		return str_replace( '<p class="wp-block-paragraph">', '<p>', $html );
	}

	/**
	 * Renders block markup with the post as context.
	 *
	 * @param string $markup  Block markup.
	 * @param int    $post_id Post ID.
	 */
	private function render( string $markup, int $post_id ): string {
		$block = new WP_Block(
			parse_blocks( $markup )[0],
			array(
				'postId'   => $post_id,
				'postType' => (string) get_post_type( $post_id ),
			)
		);
		return trim( $block->render() );
	}

	/**
	 * Creates a published event with meta.
	 *
	 * @param array<string, mixed> $meta Meta values.
	 * @param array<string, mixed> $post Post fields.
	 */
	private function event( array $meta, array $post = array() ): int {
		return self::factory()->post->create(
			$post + array(
				'post_type'   => 'event',
				'post_status' => 'publish',
				'meta_input'  => $meta,
			)
		);
	}

	/**
	 * A text field renders on the event.
	 */
	public function test_meta_renders_field(): void {
		$event = $this->event( array( 'event_venue' => 'Hall 2' ) );
		$this->assertSame( '<p>Hall 2</p>', $this->paragraph( 'leitvia/meta', array( 'key' => 'event_venue' ), $event ) );
	}

	/**
	 * Dates follow the site format, select fields show their label, numbers stay as stored.
	 */
	public function test_meta_formats_date_and_select(): void {
		$event = $this->event(
			array(
				'event_start' => '2026-11-05T18:30:00',
				'event_level' => 'advanced',
				'event_price' => 12.5,
			)
		);
		$this->assertSame( '<p>05.11.2026 18:30</p>', $this->paragraph( 'leitvia/meta', array( 'key' => 'event_start' ), $event ) );
		$this->assertSame( '<p>Advanced</p>', $this->paragraph( 'leitvia/meta', array( 'key' => 'event_level' ), $event ) );
		$this->assertSame( '<p>12.5</p>', $this->paragraph( 'leitvia/meta', array( 'key' => 'event_price' ), $event ) );
	}

	/**
	 * Keys the model does not declare keep the saved content, even when the meta exists.
	 */
	public function test_undeclared_keys_fall_back(): void {
		$event = $this->event( array( 'event_venue' => 'Hall 2' ) );
		update_post_meta( $event, 'secret_note', 'Do not show' );
		update_post_meta( $event, '_edit_lock', '123:1' );
		foreach ( array( 'secret_note', '_edit_lock', 'event_speakers', '' ) as $key ) {
			$this->assertSame( '<p>Fallback</p>', $this->paragraph( 'leitvia/meta', array( 'key' => $key ), $event ), $key );
		}
		// A post of a type outside the model has no declared fields.
		$post = self::factory()->post->create( array( 'meta_input' => array( 'event_venue' => 'Hall 2' ) ) );
		$this->assertSame( '<p>Fallback</p>', $this->paragraph( 'leitvia/meta', array( 'key' => 'event_venue' ), $post ) );
	}

	/**
	 * Drafts, private posts and password-protected posts stay closed to visitors; an editor reads the draft.
	 */
	public function test_unreadable_posts_fall_back(): void {
		$args   = array( 'key' => 'event_venue' );
		$meta   = array( 'event_venue' => 'Hall 2' );
		$draft  = $this->event( $meta, array( 'post_status' => 'draft' ) );
		$secret = $this->event( $meta, array( 'post_status' => 'private' ) );
		$locked = $this->event( $meta, array( 'post_password' => 'secret' ) );
		foreach ( array( $draft, $secret, $locked ) as $post ) {
			$this->assertSame( '<p>Fallback</p>', $this->paragraph( 'leitvia/meta', $args, $post ), get_post_status( $post ) );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( '<p>Fallback</p>', $this->paragraph( 'leitvia/meta', $args, $draft ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '<p>Hall 2</p>', $this->paragraph( 'leitvia/meta', $args, $draft ) );
	}

	/**
	 * A repeater row is readable when its entry is.
	 */
	public function test_repeater_row_follows_entry(): void {
		$args = array( 'key' => 'session_speaker' );
		foreach ( array(
			'publish' => '<p>Mara</p>',
			'draft'   => '<p>Fallback</p>',
		) as $status => $expected ) {
			$event = $this->event( array(), array( 'post_status' => $status ) );
			$row   = self::factory()->post->create(
				array(
					'post_type'   => 'event_session',
					'post_parent' => $event,
					'meta_input'  => array( 'session_speaker' => 'Mara' ),
				)
			);
			$this->assertSame( $expected, $this->paragraph( 'leitvia/meta', $args, $row ), $status );
		}
	}

	/**
	 * A setting declared as bindable renders; undeclared options and settings without the flag never do.
	 */
	public function test_setting(): void {
		update_option( 'leitvia_site_company_phone', '+49 30 123456' );
		update_option( 'leitvia_site_secret', 'hidden' );
		$this->assertSame( '<p><a href="tel:+4930123456">+49 30 123456</a></p>', $this->paragraph( 'leitvia/setting', array( 'key' => 'company_phone' ) ) );
		foreach ( array( 'secret', 'admin_email', 'company_email' ) as $key ) {
			$this->assertSame( '<p>Fallback</p>', $this->paragraph( 'leitvia/setting', array( 'key' => $key ) ), $key );
		}
	}

	/**
	 * Title, field and URL of a related person; a missing index or a trashed person falls back.
	 */
	public function test_relation(): void {
		$person = self::factory()->post->create(
			array(
				'post_type'   => 'person',
				'post_status' => 'publish',
				'post_title'  => 'Mara Lindqvist',
				'meta_input'  => array( 'person_role' => 'Keynote speaker' ),
			)
		);
		$event  = $this->event( array( 'event_speakers' => array( $person ) ) );
		$args   = array( 'relation' => 'event_speakers' );
		$this->assertSame( '<p>Mara Lindqvist</p>', $this->paragraph( 'leitvia/relation', $args + array( 'field' => 'title' ), $event ) );
		$this->assertSame( '<p>Keynote speaker</p>', $this->paragraph( 'leitvia/relation', $args + array( 'field' => 'person_role' ), $event ) );
		$this->assertSame( '<p>Mara Lindqvist</p>', $this->paragraph( 'leitvia/relation', $args, $event ), 'title is the default field' );
		$this->assertSame( '<p>' . esc_html( get_permalink( $person ) ) . '</p>', $this->paragraph( 'leitvia/relation', $args + array( 'field' => 'url' ), $event ) );
		$this->assertSame( '<p>Fallback</p>', $this->paragraph( 'leitvia/relation', $args + array( 'index' => 5 ), $event ) );
		$this->assertSame( '<p>Fallback</p>', $this->paragraph( 'leitvia/relation', $args + array( 'field' => 'event_venue' ), $event ), 'field of another type' );

		$button = '<!-- wp:button {"metadata":{"bindings":{"url":{"source":"leitvia/relation","args":{"relation":"event_speakers","field":"url"}},"text":{"source":"leitvia/relation","args":{"relation":"event_speakers","field":"title"}}}}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Speaker</a></div><!-- /wp:button -->';
		$html   = $this->render( $button, $event );
		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $person ) ) . '"', $html );
		$this->assertStringContainsString( '>Mara Lindqvist</a>', $html );

		wp_trash_post( $person );
		$this->assertSame( '<p>Fallback</p>', $this->paragraph( 'leitvia/relation', $args, $event ) );
	}

	/**
	 * A relation target of a core post type is readable like any other post: published pages show, drafts do not.
	 */
	public function test_relation_to_core_post_type(): void {
		$decl                            = get_option( Model::OPTION );
		$decl['relations']['event_page'] = array(
			'label' => 'Page',
			'from'  => 'event',
			'to'    => 'page',
		);
		update_option( Model::OPTION, $decl );
		Model::forget();
		$page  = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Venue guide',
			)
		);
		$draft = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		$args  = array( 'relation' => 'event_page' );
		$this->assertSame( '<p>Venue guide</p>', $this->paragraph( 'leitvia/relation', $args, $this->event( array( 'event_page' => array( $page ) ) ) ) );
		$this->assertSame( '<p>Fallback</p>', $this->paragraph( 'leitvia/relation', $args, $this->event( array( 'event_page' => array( $draft ) ) ) ) );
	}

	/**
	 * A declared field without a value empties the block; only undeclared or unreadable values keep the saved content.
	 */
	public function test_empty_declared_field_gives_empty_string(): void {
		$event = $this->event( array( 'event_level' => 'unknown' ) );
		$this->assertSame( '<p></p>', $this->paragraph( 'leitvia/meta', array( 'key' => 'event_venue' ), $event ) );
		$this->assertSame( '<p></p>', $this->paragraph( 'leitvia/meta', array( 'key' => 'event_level' ), $event ) );
		$this->assertSame( '<p></p>', $this->paragraph( 'leitvia/setting', array( 'key' => 'company_phone' ) ) );
	}

	/**
	 * Prefix and suffix go around a value, escaped like it, and stay away from an empty value and from a URL.
	 */
	public function test_meta_prefix_and_suffix(): void {
		$event = $this->event( array( 'event_price' => 45 ) );
		$this->assertSame(
			'<p>45 €</p>',
			$this->paragraph(
				'leitvia/meta',
				array(
					'key'    => 'event_price',
					'suffix' => ' €',
				),
				$event
			)
		);
		$this->assertSame(
			'<p>&lt;b&gt;EUR 45</p>',
			$this->paragraph(
				'leitvia/meta',
				array(
					'key'    => 'event_price',
					'prefix' => '<b>EUR ',
				),
				$event
			)
		);
		$this->assertSame(
			'<p></p>',
			$this->paragraph(
				'leitvia/meta',
				array(
					'key'    => 'event_venue',
					'suffix' => ' €',
				),
				$event
			)
		);
	}

	/**
	 * Line breaks of a textarea field become <br> in HTML attributes and stay plain text elsewhere.
	 */
	public function test_textarea_keeps_line_breaks(): void {
		$decl = get_option( Model::OPTION );
		$decl['postTypes']['event']['fields']['event_notes'] = array(
			'type'  => 'textarea',
			'label' => 'Notes',
		);
		update_option( Model::OPTION, $decl );
		Model::forget();
		$event = $this->event(
			array(
				'event_notes' => 'Doors 18:00
<Bring ID>',
			)
		);
		$this->assertSame(
			'<p>Doors 18:00<br>
&lt;Bring ID&gt;</p>',
			$this->paragraph( 'leitvia/meta', array( 'key' => 'event_notes' ), $event )
		);
		$image = new WP_Block(
			parse_blocks( '<!-- wp:image --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image -->' )[0],
			array( 'postId' => $event )
		);
		$this->assertSame(
			'Doors 18:00
<Bring ID>',
			LeitviaStudio\Model\Bindings::meta_value( array( 'key' => 'event_notes' ), $image, 'alt' )
		);
	}

	/**
	 * A list bound to a textarea field gets one item per line, escaped; an empty field leaves no list, a field the model
	 * does not know keeps the saved items.
	 */
	public function test_list_from_a_textarea_field(): void {
		$decl = get_option( Model::OPTION );
		$decl['postTypes']['event']['fields']['event_scope'] = array(
			'type'  => 'textarea',
			'label' => 'Scope',
		);
		update_option( Model::OPTION, $decl );
		Model::forget();
		$event = $this->event( array( 'event_scope' => "Audit\r\n\r\n<Report>\nTalk" ) );
		$list  = static fn( string $key ): string => '<!-- wp:list {"ordered":true,"className":"is-style-x","metadata":{"bindings":{"content":{"source":"leitvia/meta","args":{"key":"' . $key . '"}}}}} --><ol class="is-style-x wp-block-list"><!-- wp:list-item --><li>Sample</li><!-- /wp:list-item --></ol><!-- /wp:list -->';
		$this->assertSame( '<ol class="is-style-x wp-block-list"><li>Audit</li><li>&lt;Report&gt;</li><li>Talk</li></ol>', trim( $this->render( $list( 'event_scope' ), $event ) ) );
		$this->assertSame( '', trim( $this->render( $list( 'event_scope' ), $this->event( array() ) ) ) );
		$this->assertStringContainsString( 'Sample', $this->render( $list( 'event_other' ), $event ) );
	}

	/**
	 * A related draft stays closed to visitors.
	 */
	public function test_relation_to_unreadable_post_falls_back(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$person = self::factory()->post->create(
			array(
				'post_type'   => 'person',
				'post_status' => 'draft',
				'post_title'  => 'Hidden person',
			)
		);
		$event  = $this->event( array( 'event_speakers' => array( $person ) ) );
		wp_set_current_user( 0 );
		$this->assertSame( '<p>Fallback</p>', $this->paragraph( 'leitvia/relation', array( 'relation' => 'event_speakers' ), $event ) );
	}

	/**
	 * An image binds its URL and alt text to the poster.
	 */
	public function test_image_url_and_alt(): void {
		$image = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png' );
		update_post_meta( $image, '_wp_attachment_image_alt', 'Poster "Night" & more' );
		$event = $this->event( array( 'event_poster' => $image ) );
		$bind  = array(
			'source' => 'leitvia/meta',
			'args'   => array( 'key' => 'event_poster' ),
		);
		$attrs = array(
			'metadata' => array(
				'bindings' => array(
					'url' => $bind,
					'alt' => $bind,
				),
			),
		);
		$html  = $this->render( '<!-- wp:image ' . wp_json_encode( $attrs ) . ' --><figure class="wp-block-image"><img src="" alt=""/></figure><!-- /wp:image -->', $event );
		$this->assertStringContainsString( 'src="' . esc_url( wp_get_attachment_url( $image ) ) . '"', $html );
		$this->assertStringContainsString( 'alt="Poster &quot;Night&quot; &amp; more"', $html );
		$block = new WP_Block( parse_blocks( '<!-- wp:image /-->' )[0], array( 'postId' => $event ) );
		$this->assertSame( (string) $image, LeitviaStudio\Model\Bindings::meta_value( $bind['args'], $block, 'id' ) );
	}

	/**
	 * Markup in a field shows as text, also a value stored before fields were sanitized on write.
	 */
	public function test_output_is_escaped(): void {
		$event = $this->event( array() );
		remove_all_filters( 'sanitize_post_meta_event_venue_for_event' );
		update_post_meta( $event, 'event_venue', '<script>alert(1)</script><b>Hall</b>' );
		$html = $this->paragraph( 'leitvia/meta', array( 'key' => 'event_venue' ), $event );
		$this->assertSame( '<p>&lt;script&gt;alert(1)&lt;/script&gt;&lt;b&gt;Hall&lt;/b&gt;</p>', $html );
	}

	/**
	 * Without the sources, as after deactivating Studio, core renders the saved content.
	 */
	public function test_without_source_core_renders_saved_content(): void {
		$event = $this->event( array( 'event_venue' => 'Hall 2' ) );
		unregister_block_bindings_source( 'leitvia/meta' );
		try {
			$this->assertSame( '<p>Fallback</p>', $this->paragraph( 'leitvia/meta', array( 'key' => 'event_venue' ), $event ) );
		} finally {
			unregister_block_bindings_source( 'leitvia/setting' );
			unregister_block_bindings_source( 'leitvia/relation' );
			unregister_block_bindings_source( 'leitvia/page-symbol' );
			LeitviaStudio\Model\Bindings::register();
		}
	}

	/**
	 * The pattern Entries of a type with the post type of the model and paragraphs bound to its fields and relation lists the
	 * entries with their values, as the skill leitvia-page shows it; posts of other types stay out.
	 */
	public function test_entry_list_pattern_lists_entries_with_fields(): void {
		$speaker = self::factory()->post->create(
			array(
				'post_type'   => 'person',
				'post_title'  => 'Ada Brandt',
				'post_status' => 'publish',
			)
		);
		$this->event(
			array(
				'event_venue'    => 'Hall 2',
				'event_level'    => 'advanced',
				'event_speakers' => array( $speaker ),
			),
			array( 'post_title' => 'Spring walk' )
		);
		self::factory()->post->create( array( 'post_title' => 'A blog post' ) );
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'leitvia-studio/teaser-type-entries' );
		$this->assertIsArray( $pattern );
		$field   = static fn( string $source, string $args ): string => sprintf( '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"%s","args":%s}}}} --><p></p><!-- /wp:paragraph -->', $source, $args );
		$excerpt = '<!-- wp:post-excerpt {"excerptLength":30,"textColor":"ink-muted"} /-->';
		$this->assertStringContainsString( $excerpt, $pattern['content'] );
		$markup = str_replace(
			array( '"postType":"post"', $excerpt ),
			array( '"postType":"event"', $field( 'leitvia/meta', '{"key":"event_venue"}' ) . $field( 'leitvia/meta', '{"key":"event_level"}' ) . $field( 'leitvia/relation', '{"relation":"event_speakers"}' ) ),
			$pattern['content']
		);
		$html   = do_blocks( $markup );
		$this->assertStringContainsString( 'Spring walk', $html );
		$this->assertStringContainsString( '>Hall 2</p>', $html );
		$this->assertStringContainsString( '>Advanced</p>', $html );
		$this->assertStringContainsString( '>Ada Brandt</p>', $html );
		$this->assertStringNotContainsString( 'A blog post', $html );
	}

	/**
	 * A date bound to datetime of core/post-date stays machine-readable with the German date format (j. F Y), so core
	 * reads it with strtotime() and prints it in the format of the block; text keeps the site format. A time has no day
	 * to name, a select gives its key to a machine-readable attribute.
	 */
	public function test_post_date_datetime_stays_iso(): void {
		update_option( 'date_format', 'j. F Y' );
		$switched = switch_to_locale( 'de_DE' );
		try {
			$event = $this->event(
				array(
					'event_start' => '2026-11-05T18:30:00',
					'event_level' => 'advanced',
				)
			);
			$html  = $this->render( '<!-- wp:post-date {"metadata":{"bindings":{"datetime":{"source":"leitvia/meta","args":{"key":"event_start","suffix":" Uhr"}}}}} /-->', $event );
			$this->assertMatchesRegularExpression( '#<time datetime="2026-11-05T18:30:00[^"]*">5\. [^<]+ 2026</time>#', $html, 'core prints the date, no affixes on the attribute' );
			$this->assertSame( '<p>5. ' . wp_date( 'F', (int) strtotime( '2026-11-05' ) ) . ' 2026 18:30</p>', $this->paragraph( 'leitvia/meta', array( 'key' => 'event_start' ), $event ) );

			$date = new WP_Block( parse_blocks( '<!-- wp:post-date /-->' )[0], array( 'postId' => $event ) );
			$this->assertSame( 'advanced', LeitviaStudio\Model\Bindings::meta_value( array( 'key' => 'event_level' ), $date, 'datetime' ) );
			$row  = self::factory()->post->create(
				array(
					'post_type'   => 'event_session',
					'post_parent' => $event,
					'meta_input'  => array( 'session_time' => '09:30' ),
				)
			);
			$date = new WP_Block( parse_blocks( '<!-- wp:post-date /-->' )[0], array( 'postId' => $row ) );
			$this->assertSame( '', LeitviaStudio\Model\Bindings::meta_value( array( 'key' => 'session_time' ), $date, 'datetime' ) );
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * An image field gives the caption and the title of the media library to caption and title, and to a text its
	 * title; never the URL as text.
	 */
	public function test_image_caption_and_title(): void {
		$image = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png' );
		wp_update_post(
			array(
				'ID'           => $image,
				'post_title'   => 'Night poster',
				'post_excerpt' => 'Poster of the night walk',
			)
		);
		$event = $this->event( array( 'event_poster' => $image ) );
		$block = new WP_Block( parse_blocks( '<!-- wp:image /-->' )[0], array( 'postId' => $event ) );
		$args  = array( 'key' => 'event_poster' );
		$this->assertSame( 'Poster of the night walk', LeitviaStudio\Model\Bindings::meta_value( $args, $block, 'caption' ) );
		$this->assertSame( 'Night poster', LeitviaStudio\Model\Bindings::meta_value( $args, $block, 'title' ) );
		$this->assertSame( '<p>Night poster</p>', $this->paragraph( 'leitvia/meta', $args, $event ) );
		$this->assertSame( wp_get_attachment_url( $image ), LeitviaStudio\Model\Bindings::meta_value( $args, $block, 'url' ) );
	}

	/**
	 * The source core/post-meta on a field of the content model shows what leitvia/meta shows: the label of an option,
	 * the date in the site format. A relation keeps the saved content.
	 */
	public function test_core_post_meta_on_model_field_is_formatted(): void {
		$person = self::factory()->post->create(
			array(
				'post_type'   => 'person',
				'post_status' => 'publish',
			)
		);
		$event  = $this->event(
			array(
				'event_start'    => '2026-11-05T18:30:00',
				'event_level'    => 'advanced',
				'event_speakers' => array( $person ),
			)
		);
		$this->assertSame( '<p>Advanced</p>', $this->paragraph( 'core/post-meta', array( 'key' => 'event_level' ), $event ) );
		$this->assertSame( '<p>05.11.2026 18:30</p>', $this->paragraph( 'core/post-meta', array( 'key' => 'event_start' ), $event ) );
		$this->assertSame( '<p>Fallback</p>', $this->paragraph( 'core/post-meta', array( 'key' => 'event_speakers' ), $event ) );
	}

	/**
	 * On a type without single pages core treats entries as not viewable and gives visitors nothing; core/post-meta
	 * shows the field like leitvia/meta.
	 */
	public function test_core_post_meta_listed_only_type_shows_to_visitor(): void {
		$model                     = get_option( Model::OPTION );
		$model['postTypes']['faq'] = array(
			'label'         => 'FAQs',
			'singularLabel' => 'FAQ',
			'public'        => true,
			'singlePages'   => false,
			'fields'        => array(
				'faq_answer' => array(
					'type'  => 'text',
					'label' => 'Answer',
				),
			),
		);
		update_option( Model::OPTION, $model );
		Model::forget();
		Registrar::register();
		$faq = self::factory()->post->create(
			array(
				'post_type'   => 'faq',
				'post_status' => 'publish',
				'meta_input'  => array( 'faq_answer' => 'Yes, every Sunday.' ),
			)
		);
		$this->assertFalse( is_post_publicly_viewable( $faq ) );
		$this->assertSame( '<p>Yes, every Sunday.</p>', $this->paragraph( 'core/post-meta', array( 'key' => 'faq_answer' ), $faq ) );
		$this->assertSame( '<p>Yes, every Sunday.</p>', $this->paragraph( 'leitvia/meta', array( 'key' => 'faq_answer' ), $faq ) );
		unregister_post_type( 'faq' );
	}

	/**
	 * Meta of another plugin stays as core reads it.
	 */
	public function test_core_post_meta_foreign_key_untouched(): void {
		register_post_meta(
			'post',
			'lv_test_raw',
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
			)
		);
		try {
			$post = self::factory()->post->create( array( 'meta_input' => array( 'lv_test_raw' => 'advanced' ) ) );
			$this->assertSame( '<p>advanced</p>', $this->paragraph( 'core/post-meta', array( 'key' => 'lv_test_raw' ), $post ) );
			$this->assertSame( 'kept', apply_filters( 'block_bindings_source_value', 'kept', 'core/post-meta', array( 'key' => 'lv_test_raw' ), new WP_Block( parse_blocks( '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->' )[0], array( 'postId' => $post ) ), 'content' ) );
		} finally {
			unregister_post_meta( 'post', 'lv_test_raw' );
		}
	}
}
