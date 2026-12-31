<?php
/**
 * Ability leitvia/import-post: HTML and builder shortcodes into core blocks, images into the media library once,
 * author mapping, the update of a post imported before, the dry run and the hosts images may come from.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Abilities\Import;
use LeitviaStudio\Gateway\Gateway;

/**
 * Images come from a fake HTTP answer with the bytes of the avatar fixture; nothing leaves the test site.
 */
class Test_Gateway_Import extends WP_UnitTestCase {

	const SOURCE = 'https://old.example/news/opening/';

	/**
	 * Addresses the HTTP API was asked for.
	 *
	 * @var list<string>
	 */
	private array $requests = array();

	/**
	 * Agent with the profile full, the abilities and the fake image host.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		update_option( Gateway::OPTION, array( 'profile' => 'full' ) + Gateway::DEFAULTS );
		wp_get_abilities();
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
		$this->requests = array();
		add_filter(
			'pre_http_request',
			function ( $pre, array $args, string $url ) {
				$this->requests[] = $url;
				if ( ! empty( $args['filename'] ) && str_ends_with( $url, '.pdf' ) ) {
					// A PDF, or text that only calls itself one.
					$bytes = str_contains( $url, 'fake' ) ? '<?php echo 1;' : '%PDF-1.4 1 0 obj << /Type /Catalog >> endobj trailer << /Root 1 0 R >> %%EOF';
					file_put_contents( $args['filename'], $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary file of the fake download.
				} elseif ( ! empty( $args['filename'] ) && str_ends_with( $url, '.mp4' ) ) {
					// The start of an MP4 file: a file type box with brand mp42, as fileinfo reads it.
					file_put_contents( $args['filename'], "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat( "\x00", 64 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary file of the fake download.
				} elseif ( ! empty( $args['filename'] ) ) {
					copy( dirname( __DIR__ ) . '/fixtures/avatar.png', $args['filename'] );
				}
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => '',
					'headers'  => array( 'content-type' => 'image/png' ),
					'cookies'  => array(),
					'filename' => $args['filename'] ?? null,
				);
			},
			10,
			3
		);
	}

	/**
	 * Abilities off again.
	 */
	public function tear_down(): void {
		foreach ( wp_get_abilities() as $ability ) {
			if ( 'leitvia' === $ability->get_category() ) {
				wp_unregister_ability( $ability->get_name() );
			}
		}
		if ( wp_has_ability_category( 'leitvia' ) ) {
			wp_unregister_ability_category( 'leitvia' );
		}
		parent::tear_down();
		leitvia_studio()->reset_for_tests();
	}

	/**
	 * Content of an Impreza page with WPBakery rows, a heading that skips levels, a list, a table, a quote, a video,
	 * a link to the old host and shortcodes of other plugins.
	 */
	private static function builder(): string {
		return '[vc_row][vc_column width="1/2"][vc_column_text]<h1>Opening</h1><p>We open in <strong>May</strong>. <a href="https://old.example/about/">About us</a> and <a href="#">nothing</a>.</p>[/vc_column_text][/vc_column]'
			. '[vc_column width="1/2"][vc_single_image image="55"][vc_btn title="Contact" link="url:%2Fcontact%2F|title:Contact|"][/vc_column][/vc_row]'
			. '[vc_row][vc_column][vc_empty_space height="32px"][us_text text="Our hours" tag="h4"]<ul><li>Monday<ul><li>Morning</li></ul></li><li>Friday</li></ul>'
			. '<table><tr><th>Day</th><th>Time</th></tr><tr><td>Mon</td><td>9-17</td></tr></table>'
			. '<blockquote><p>Great place.</p></blockquote>[us_btn label="Book" link="%7B%22url%22%3A%22https%3A%2F%2Fbook.example%2F%22%7D"]'
			. '[vc_video link="https://www.youtube.com/watch?v=abcdef12345"][contact-form-7 id="12"][plugin_box]Kept text[/plugin_box][/vc_column][/vc_row]';
	}

	/**
	 * Every part becomes a core block, no shortcode stays, and what did not carry over is in the report.
	 */
	public function test_converts_html_and_builder_shortcodes(): void {
		$import = new Import( self::SOURCE, array( 'old.example' ), false, array( '55' => 'https://old.example/wp-content/uploads/hall.png' ), true );
		$blocks = $import->convert( self::builder() );
		$this->assertStringNotContainsString( '[', $blocks, 'no shortcode left' );
		$this->assertSame( $blocks, serialize_blocks( parse_blocks( $blocks ) ), 'well formed block markup' );
		$names = array();
		$walk  = static function ( array $items ) use ( &$walk, &$names ): void {
			foreach ( $items as $block ) {
				if ( $block['blockName'] ) {
					$names[] = $block['blockName'];
				}
				$walk( $block['innerBlocks'] );
			}
		};
		$walk( parse_blocks( $blocks ) );
		$this->assertSame( array(), array_filter( $names, static fn( string $name ): bool => ! str_starts_with( $name, 'core/' ) ) );
		foreach ( array( 'core/columns', 'core/column', 'core/heading', 'core/paragraph', 'core/image', 'core/buttons', 'core/list', 'core/list-item', 'core/table', 'core/quote', 'core/embed' ) as $name ) {
			$this->assertContains( $name, $names, $name );
		}
		$this->assertSame( 2, substr_count( $blocks, '<!-- wp:column -->' ) );
		$this->assertStringContainsString( '<h2 class="wp-block-heading">Opening</h2>', $blocks, 'h1 becomes h2' );
		$this->assertStringContainsString( '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Our hours</h3>', $blocks, 'h4 after h2 becomes h3' );
		$this->assertStringContainsString( '<a href="/about/">About us</a>', $blocks );
		$this->assertStringContainsString( 'and nothing.', $blocks, 'a link to # keeps its text' );
		$this->assertStringContainsString( 'href="/contact/">Contact</a>', $blocks );
		$this->assertStringContainsString( 'href="https://book.example/">Book</a>', $blocks );
		$this->assertStringContainsString( '<li>Monday<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Morning</li>', $blocks );
		$this->assertStringContainsString( '<thead><tr><th>Day</th><th>Time</th></tr></thead><tbody><tr><td>Mon</td><td>9-17</td></tr></tbody>', $blocks );
		$this->assertStringContainsString( 'https://www.youtube.com/watch?v=abcdef12345', $blocks );
		$this->assertStringContainsString( 'Kept text', $blocks );
		$this->assertStringContainsString( 'src="https://old.example/wp-content/uploads/hall.png"', $blocks, 'the dry run shows the source image' );
		$report = $import->report();
		$this->assertSame( 1, $report['links'], 'the link to the old host; /contact/ is a path already' );
		$this->assertSame( array( 'vc_empty_space' => 1 ), $report['dropped'] );
		$this->assertContains( 'contact-form-7', array_column( $report['unmapped'], 'name' ) );
		$this->assertSame( array( 1, 4 ), array_column( $report['headings'], 'from' ) );
	}

	/**
	 * Rendered HTML of a slider or form plugin: scripts, styles, noscript, templates and forms leave no visible text,
	 * also inside a paragraph or an svg, and the report counts them.
	 */
	public function test_code_elements_leave_no_text(): void {
		$import = new Import( self::SOURCE, array( 'old.example' ), false, array(), true );
		$blocks = $import->convert(
			'<p>Welcome<script>var revapi = jQuery("#rev_slider").show();</script></p>'
			. '<style>.rs-layer{color:red}</style><noscript>Enable JavaScript</noscript>'
			. '<form id="gform_1"><label>Your name</label><input name="n"><button>Send</button></form>'
			. '<template><p>Hidden row</p></template><svg><script>alert(1)</script><title>Logo</title></svg>'
			. '<p>Open daily.</p><script type="text/javascript">gform.initializeOnLoaded( function() {'
		);
		$this->assertStringContainsString( 'Welcome', $blocks );
		$this->assertStringContainsString( 'Open daily.', $blocks );
		foreach ( array( 'revapi', 'rs-layer', 'Enable JavaScript', 'Your name', 'Send', 'Hidden row', 'alert', 'gform' ) as $code ) {
			$this->assertStringNotContainsString( $code, $blocks, $code );
		}
		$this->assertSame(
			array(
				'script'   => 3,
				'style'    => 1,
				'noscript' => 1,
				'form'     => 1,
				'template' => 1,
			),
			$import->report()['removed']
		);
	}

	/**
	 * A migration keeps the texts of the live site: SEO texts of the wrong length, a linked image without alt and an
	 * author without an account go through with notes in the report instead of failing the import.
	 */
	public function test_import_keeps_live_values_with_notes(): void {
		$result = wp_get_ability( Import::NAME )->execute(
			array(
				'source'      => self::SOURCE,
				'post_type'   => 'post',
				'title'       => 'Opening in May',
				'content'     => '<p>We open in May.</p><p><a href="https://book.example/"><img src="https://old.example/wp-content/uploads/2024/05/hall.png" alt=""></a></p>',
				'status'      => 'publish',
				'author'      => 'Maria Example',
				'author_name' => 'Maria Example',
				'seo'         => array(
					'title'       => 'Opening in May: the new hall of the shop is open for everyone from Monday',
					'description' => 'Short.',
				),
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() . wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertSame( 'created', $result['report']['action'] );
		$this->assertCount( 2, $result['report']['seo'], wp_json_encode( $result['report'] ) );
		$this->assertSame( 'https://book.example/', $result['report']['unlinked'][0]['link'] );
		$this->assertSame( 1, $result['report']['unlinked'][0]['image'] );
		$post = Import::find( self::SOURCE );
		$this->assertStringNotContainsString( 'book.example', get_post_field( 'post_content', $post ) );
		$this->assertSame( 'Maria Example', get_post_meta( $post, \LeitviaStudio\News\Schema::AUTHOR_NAME_META, true ) );
		$this->go_to( get_permalink( $post ) );
		the_post();
		$this->assertSame( 'Maria Example', get_the_author() );
	}

	/**
	 * Import call with the minimum of input.
	 *
	 * @param array<string, mixed> $extra Further input.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function import_id( array $extra ) {
		return wp_get_ability( Import::NAME )->execute(
			$extra + array(
				'post_type' => 'post',
				'content'   => '<p>Text</p>',
			)
		);
	}

	/**
	 * A free ID of the old site becomes the ID of the new post.
	 */
	public function test_import_keeps_free_old_id(): void {
		$result = $this->import_id(
			array(
				'source' => 'https://old.example/a/',
				'title'  => 'A',
				'id'     => 987654,
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( 'A', get_post( 987654 )->post_title );
		$this->assertTrue( $result['report']['id']['kept'] );
		$this->assertSame( 987654, Import::find( 'https://old.example/a/' ) );
	}

	/**
	 * The ID survives the plan: a create that waits in a package gets it when a person applies the package.
	 */
	public function test_old_id_survives_package(): void {
		$result = $this->import_id(
			array(
				'source'    => 'https://old.example/p/',
				'post_type' => 'page',
				'title'     => 'Imprint',
				'kind'      => 'imprint',
				'status'    => 'publish',
				'id'        => 987670,
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( 'package', $result['mode'], 'a legal text waits for a person' );
		$this->assertNull( get_post( 987670 ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$applied = \LeitviaStudio\Gateway\Packages::apply( (int) $result['package'] );
		$this->assertSame( array(), $applied['errors'], wp_json_encode( $applied ) );
		$this->assertSame( 'Imprint', get_post( 987670 )->post_title );
	}

	/**
	 * The time of the last change on the old site stays with the post, local and GMT: published at once, published
	 * later from a draft, and after a second import. New words in the draft take the time of the site.
	 */
	public function test_import_keeps_the_time_of_the_last_change(): void {
		update_option( 'timezone_string', 'Europe/Berlin' );
		$import = fn( string $slug, array $extra = array() ) => $this->import_id(
			$extra + array(
				'source'   => 'https://old.example/' . $slug . '/',
				'title'    => 'Changed ' . $slug,
				'date'     => '2019-03-01T10:00:00',
				'modified' => '2021-07-04T18:30:00',
			)
		);
		$times  = static function ( string $slug ): array {
			$post = get_post( Import::find( 'https://old.example/' . $slug . '/' ) );
			return array( $post->post_status, $post->post_date, $post->post_modified, $post->post_modified_gmt );
		};
		$kept   = array( 'publish', '2019-03-01 10:00:00', '2021-07-04 18:30:00', '2021-07-04 16:30:00' );

		$result = $import( 'live', array( 'status' => 'publish' ) );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame(
			array(
				'requested' => '2021-07-04 18:30:00',
				'kept'      => true,
				'reason'    => '',
			),
			$result['report']['modified']
		);
		$this->assertSame( $kept, $times( 'live' ) );

		$again = $import( 'live', array( 'modified' => '2022-01-01' ) );
		$this->assertIsArray( $again, is_wp_error( $again ) ? $again->get_error_message() : '' );
		$this->assertSame( array( false, 'update' ), array( $again['report']['modified']['kept'], $again['report']['modified']['reason'] ) );
		$this->assertSame( $kept, $times( 'live' ), 'a second import leaves the time alone' );

		$this->assertIsArray( $import( 'later' ) );
		$this->assertSame( array( 'draft' ) + $kept, $times( 'later' ) );
		$later = Import::find( 'https://old.example/later/' );
		wp_update_post(
			array(
				'ID'          => $later,
				'post_status' => 'publish',
			)
		);
		$this->assertSame( $kept, $times( 'later' ), 'a person publishes the draft' );

		$this->assertIsArray( $import( 'agent' ) );
		$agent = Import::find( 'https://old.example/agent/' );
		$done  = wp_get_ability( 'leitvia/update-content' )->execute(
			array(
				'post'      => $agent,
				'status'    => 'publish',
				'date'      => '2019-03-01T10:00:00',
				'base_hash' => \LeitviaStudio\Gateway\Hashes::document( $agent ),
			)
		);
		$this->assertIsArray( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		$this->assertSame( $kept, $times( 'agent' ), 'an agent publishes the draft with its date' );

		$this->assertIsArray( $import( 'edited' ) );
		$edited = array(
			'ID'           => Import::find( 'https://old.example/edited/' ),
			'post_content' => '<!-- wp:paragraph --><p>New words</p><!-- /wp:paragraph -->',
		);
		wp_update_post( $edited );
		$this->assertGreaterThan( '2026-01-01', $times( 'edited' )[2] );
		wp_update_post( array( 'post_status' => 'publish' ) + $edited );
		$this->assertGreaterThan( '2026-01-01', $times( 'edited' )[2], 'the old time does not come back' );
	}

	/**
	 * The time of the last change waits in a change package too and is there once a person applies it.
	 */
	public function test_time_of_the_last_change_survives_package(): void {
		$result = $this->import_id(
			array(
				'source'    => 'https://old.example/legal/',
				'post_type' => 'page',
				'title'     => 'Imprint',
				'kind'      => 'imprint',
				'status'    => 'publish',
				'date'      => '2018-05-25',
				'modified'  => '2020-02-29 08:15',
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( 'package', $result['mode'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$applied = \LeitviaStudio\Gateway\Packages::apply( (int) $result['package'] );
		$this->assertSame( array(), $applied['errors'], wp_json_encode( $applied ) );
		$post = get_post( Import::find( 'https://old.example/legal/' ) );
		$this->assertSame( array( 'publish', '2018-05-25 00:00:00', '2020-02-29 08:15:00' ), array( $post->post_status, $post->post_date, $post->post_modified ) );
	}

	/**
	 * A time before the date of the post, or without a date to compare, is not kept and the report says so, also in the
	 * dry run; a day that does not exist and a time in the future are refused.
	 */
	public function test_time_of_the_last_change_has_limits(): void {
		$input  = array(
			'source'   => 'https://old.example/planned/',
			'title'    => 'Planned',
			'date'     => '2021-05-01T09:00:00',
			'modified' => '2021-04-28T12:00:00',
		);
		$before = array(
			'requested' => '2021-04-28 12:00:00',
			'kept'      => false,
			'reason'    => 'before_date',
		);
		$dry    = $this->import_id( array( 'dry_run' => true ) + $input );
		$this->assertSame( $before, $dry['report']['modified'] );
		$this->assertSame( $before, $this->import_id( $input )['report']['modified'] );
		$post = get_post( Import::find( 'https://old.example/planned/' ) );
		$this->assertSame( '2021-05-01 09:00:00', $post->post_modified );
		$this->assertFalse( metadata_exists( 'post', $post->ID, Import::MODIFIED_META ) );
		$this->assertSame( $before, $this->import_id( array( 'source' => 'https://old.example/undated/' ) + array_diff_key( $input, array( 'date' => true ) ) )['report']['modified'] );

		foreach ( array( '2021-02-31', gmdate( 'Y-m-d', time() + 2 * DAY_IN_SECONDS ) ) as $wrong ) {
			foreach ( array( true, false ) as $dry ) {
				$refused = $this->import_id(
					array(
						'source'   => 'https://old.example/wrong/',
						'modified' => $wrong,
						'dry_run'  => $dry,
					) + $input
				);
				$this->assertWPError( $refused, $wrong );
				$this->assertSame( array( 'leitvia_invalid_input', 'modified' ), array( $refused->get_error_code(), $refused->get_error_data()['reason'] ) );
			}
		}
		$this->assertSame( 0, Import::find( 'https://old.example/wrong/' ) );
	}

	/**
	 * The input comment_status opens or closes the comments of an imported post; without it, without modified and without a
	 * caption everything is as before: closed, changed at its date, no new meta and no new part of the report.
	 */
	public function test_comments_and_defaults_of_an_import(): void {
		$url    = 'https://old.example/wp-content/uploads/plain.png';
		$import = function ( string $slug, array $extra = array() ) use ( $url ): array {
			$result = $this->import_id(
				$extra + array(
					'source'         => 'https://old.example/' . $slug . '/',
					'title'          => 'Comments ' . $slug,
					'date'           => '2020-01-02',
					'featured_image' => array(
						'url' => $url,
						'alt' => 'The hall seen from the street',
					),
				)
			);
			$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
			return array( get_post( Import::find( 'https://old.example/' . $slug . '/' ) ), $result );
		};
		$this->assertSame( 'open', $import( 'open', array( 'comment_status' => 'open' ) )[0]->comment_status );
		$this->assertSame( 'closed', $import( 'closed', array( 'comment_status' => 'closed' ) )[0]->comment_status );
		$this->assertSame( 'closed', $import( 'open', array( 'comment_status' => 'closed' ) )[0]->comment_status, 'a second import' );

		[ $post, $result ] = $import( 'default' );
		$this->assertSame( array( 'closed', '2020-01-02 00:00:00' ), array( $post->comment_status, $post->post_modified ) );
		$this->assertFalse( metadata_exists( 'post', $post->ID, Import::MODIFIED_META ) );
		$this->assertSame( '', get_post( Import::find( $url, 'attachment' ) )->post_excerpt );
		$this->assertSame( array(), array_intersect( array( 'modified', 'caption_kept' ), array_keys( $result['report'] ) ) );
	}

	/**
	 * The caption of a featured image this import loads goes to the media library with simple links only. An image that
	 * was there before keeps what it has, with a caption or without one, and the report names the text, in the dry run too.
	 */
	public function test_caption_of_the_featured_image(): void {
		$url    = 'https://old.example/wp-content/uploads/credit.png';
		$import = fn( string $slug, string $caption, array $extra = array() ) => $this->import_id(
			$extra + array(
				'source'         => 'https://old.example/' . $slug . '/',
				'title'          => 'Caption ' . $slug,
				'featured_image' => array(
					'url'     => $url,
					'alt'     => 'The hall seen from the street',
					'caption' => $caption,
				),
			)
		);
		$first  = $import( 'first', ' Photo: <a href="https://old.example/press/" onclick="x()" class="y">Press</a>, <em>May</em> <script>alert(1)</script><span>2020</span> ' );
		$this->assertIsArray( $first, is_wp_error( $first ) ? $first->get_error_message() : '' );
		$id     = Import::find( $url, 'attachment' );
		$stored = 'Photo: <a href="/press/">Press</a>, <em>May</em> 2020';
		$this->assertSame( $stored, get_post( $id )->post_excerpt );
		$this->assertArrayNotHasKey( 'caption_kept', $first['report'] );

		$second = $import( 'second', 'Photo: somebody else' );
		$this->assertSame( $stored, get_post( $id )->post_excerpt, 'the caption that is there stays' );
		$this->assertSame(
			array(
				array(
					'id'      => $id,
					'caption' => 'Photo: somebody else',
				),
			),
			$second['report']['caption_kept']
		);

		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => '',
			)
		);
		foreach ( array( true, false ) as $dry ) {
			$reused = $import( 'third', 'Photo: later', array( 'dry_run' => $dry ) );
			$this->assertSame( array( $id ), array_column( $reused['report']['caption_kept'], 'id' ) );
			$this->assertSame( '', get_post( $id )->post_excerpt, 'an image that was there stays as it is' );
		}
	}

	/**
	 * In the standard profile an import never changes what published posts show: neither an import that ends as a draft
	 * nor one that is refused writes the caption of an image that was there. An image the refused import loaded itself
	 * has it, no post shows that one yet.
	 */
	public function test_caption_of_an_image_in_use_stays(): void {
		update_option( Gateway::OPTION, Gateway::DEFAULTS );
		$old    = 'https://old.example/wp-content/uploads/in-use.png';
		$new    = 'https://old.example/wp-content/uploads/new.png';
		$import = fn( string $slug, string $url, array $extra = array() ) => $this->import_id(
			$extra + array(
				'source'         => 'https://old.example/' . $slug . '/',
				'title'          => 'In use ' . $slug,
				'featured_image' => array(
					'url'     => $url,
					'alt'     => 'The hall seen from the street',
					'caption' => 'Photo: Press',
				),
			)
		);
		$image  = self::factory()->attachment->create_upload_object( dirname( __DIR__ ) . '/fixtures/avatar.png', 0 );
		update_post_meta( $image, Import::SOURCE_META, $old );
		set_post_thumbnail( self::factory()->post->create(), $image );

		$draft = $import( 'draft', $old );
		$this->assertSame( 'draft', $draft['mode'] );
		$this->assertSame(
			array(
				array(
					'id'      => $image,
					'caption' => 'Photo: Press',
				),
			),
			$draft['report']['caption_kept']
		);
		$this->assertSame( '', get_post( $image )->post_excerpt );

		$wrong = array( 'date' => '2021-02-31' );
		$this->assertWPError( $import( 'refused', $old, $wrong ) );
		$this->assertSame( '', get_post( $image )->post_excerpt );
		$this->assertWPError( $import( 'refused', $new, $wrong ) );
		$this->assertSame( 'Photo: Press', get_post( Import::find( $new, 'attachment' ) )->post_excerpt );
	}

	/**
	 * A legal text comes in word for word: a vague link text in it is a warning, not a rejection.
	 */
	public function test_legal_text_keeps_vague_link_text(): void {
		$result = $this->import_id(
			array(
				'source'    => 'https://old.example/privacy/',
				'post_type' => 'page',
				'title'     => 'Privacy',
				'kind'      => 'privacy',
				'content'   => '<p>You can object <a href="https://example.org/object/">here</a>.</p>',
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
	}

	/**
	 * A taken ID is reported and the post gets a new one; a second import of the source ignores id.
	 */
	public function test_import_reports_taken_id_and_creates_new_post(): void {
		$taken  = self::factory()->attachment->create();
		$result = $this->import_id(
			array(
				'source' => 'https://old.example/b/',
				'title'  => 'B',
				'id'     => $taken,
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertFalse( $result['report']['id']['kept'] );
		$this->assertSame( 'taken', $result['report']['id']['reason'] );
		$this->assertNotSame( $taken, Import::find( 'https://old.example/b/' ) );

		$again = $this->import_id(
			array(
				'source' => 'https://old.example/b/',
				'title'  => 'B2',
				'id'     => 987660,
			)
		);
		$this->assertSame( 'update', $again['report']['id']['reason'] );
		$this->assertNull( get_post( 987660 ) );
	}

	/**
	 * The dry run reports the ID and writes nothing.
	 */
	public function test_dry_run_reports_id_without_writing(): void {
		$result = $this->import_id(
			array(
				'source'  => 'https://old.example/c/',
				'title'   => 'C',
				'id'      => 987655,
				'dry_run' => true,
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertTrue( $result['report']['id']['kept'] );
		$this->assertNull( get_post( 987655 ) );
	}

	/**
	 * The first call creates the post with its images in the library, the author found by login and the source kept;
	 * the second call with the same source updates it and reuses the images.
	 */
	public function test_import_creates_then_updates(): void {
		self::factory()->category->create( array( 'name' => 'News' ) );
		$editor = self::factory()->user->create(
			array(
				'role'       => 'editor',
				'user_login' => 'robin',
			)
		);
		$input  = array(
			'source'         => self::SOURCE,
			'post_type'      => 'post',
			'title'          => 'Opening in May',
			'content'        => '<p>We open in May.</p><p><img src="https://old.example/wp-content/uploads/2024/05/hall-1024x683.png" alt="The new hall"></p>',
			'slug'           => 'opening',
			'date'           => '2024-05-02T10:00:00',
			'status'         => 'publish',
			'author'         => 'robin',
			'terms'          => array( 'category' => array( 'News' ) ),
			'featured_image' => array(
				'url' => 'https://old.example/wp-content/uploads/2024/05/hall.png',
				'alt' => 'The new hall',
			),
		);
		$result = wp_get_ability( Import::NAME )->execute( $input );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() . wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertSame( 'created', $result['report']['action'] );
		$this->assertSame( array( 'https://old.example/wp-content/uploads/2024/05/hall.png' ), array_values( array_unique( $this->requests ) ), 'the original without the size suffix, once ' . wp_json_encode( $result['report'] ) );
		$post = Import::find( self::SOURCE );
		$this->assertGreaterThan( 0, $post );
		$this->assertSame( $editor, (int) get_post_field( 'post_author', $post ) );
		$this->assertSame( '2024-05-02 10:00:00', get_post_field( 'post_date', $post ) );
		$this->assertSame( 'opening', get_post_field( 'post_name', $post ) );
		$this->assertSame( array( 'News' ), wp_get_post_terms( $post, 'category', array( 'fields' => 'names' ) ) );
		$this->assertGreaterThan( 0, Import::find( 'https://old.example/wp-content/uploads/2024/05/hall.png', 'attachment' ) );
		$content = Import::find( 'https://old.example/wp-content/uploads/2024/05/hall-1024x683.png', 'attachment' );
		$this->assertGreaterThan( 0, $content );
		$this->assertStringContainsString( '"id":' . $content, get_post_field( 'post_content', $post ) );
		$this->assertStringContainsString( 'alt="The new hall"', get_post_field( 'post_content', $post ) );
		$this->assertStringNotContainsString( 'old.example', get_post_field( 'post_content', $post ) );
		$this->assertGreaterThan( 0, (int) get_post_thumbnail_id( $post ) );

		$this->requests = array();
		$again          = wp_get_ability( Import::NAME )->execute( array( 'title' => 'Opening in June' ) + $input );
		$this->assertIsArray( $again, is_wp_error( $again ) ? $again->get_error_message() : '' );
		$this->assertSame( 'updated', $again['report']['action'] );
		$this->assertSame( $post, Import::find( self::SOURCE ) );
		$this->assertSame( 'Opening in June', get_the_title( $post ) );
		$this->assertSame( array(), $this->requests, 'images imported before are reused' );
		$this->assertCount(
			1,
			get_posts(
				array(
					'post_type'   => 'post',
					'title'       => 'Opening in June',
					'post_status' => 'any',
				)
			)
		);
	}

	/**
	 * A child page finds its parent by the old address; an unknown author leaves the post with the agent.
	 */
	public function test_parent_source_and_unknown_author(): void {
		$parent = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => 'https://old.example/services/',
				'post_type' => 'page',
				'title'     => 'Services',
				'content'   => '<p>What we do.</p>',
			)
		);
		$this->assertIsArray( $parent, is_wp_error( $parent ) ? $parent->get_error_message() : '' );
		$child = wp_get_ability( Import::NAME )->execute(
			array(
				'source'        => 'https://old.example/services/repairs/',
				'post_type'     => 'page',
				'title'         => 'Repairs',
				'content'       => '<p>We repair.</p>',
				'parent_source' => 'https://old.example/services/',
				'author'        => 'nobody@example.org',
			)
		);
		$this->assertIsArray( $child, is_wp_error( $child ) ? $child->get_error_message() : '' );
		$this->assertSame( Import::find( 'https://old.example/services/' ), (int) get_post_field( 'post_parent', Import::find( 'https://old.example/services/repairs/' ) ) );
		$this->assertArrayHasKey( 'author', $child['report'] );
	}

	/**
	 * A legal text comes in with its kind: it waits for a person, as compose-page with a legal kind does; with the
	 * override for legal texts it is written with the kind, and a second import sets the kind on the same page. Only
	 * pages take a kind.
	 */
	public function test_import_with_page_kind(): void {
		$import = static fn( string $kind, string $type = 'page' ) => wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => 'https://old.example/privacy/',
				'post_type' => $type,
				'title'     => 'Privacy policy',
				'content'   => '<p>We keep your data safe.</p>',
				'kind'      => $kind,
			)
		);
		$queued = $import( 'privacy' );
		$this->assertIsArray( $queued, is_wp_error( $queued ) ? $queued->get_error_message() : '' );
		$this->assertSame( 'package', $queued['mode'], 'a legal text waits for a person' );
		$this->assertWPError( $import( 'privacy', 'post' ) );

		$settings                       = get_option( Gateway::OPTION );
		$settings['overrides']['kinds'] = array( 'legal' );
		update_option( Gateway::OPTION, $settings );
		$created = $import( 'privacy' );
		$this->assertIsArray( $created, is_wp_error( $created ) ? $created->get_error_message() : '' );
		$page = Import::find( 'https://old.example/privacy/' );
		$this->assertSame( 'privacy', get_post_meta( $page, '_leitvia_page_kind', true ) );
		$updated = $import( 'imprint' );
		$this->assertIsArray( $updated, is_wp_error( $updated ) ? $updated->get_error_message() : '' );
		$this->assertSame( array( $page, 'imprint' ), array( Import::find( 'https://old.example/privacy/' ), get_post_meta( $page, '_leitvia_page_kind', true ) ) );
	}

	/**
	 * Text in square brackets that is no shortcode stays: a rewrite flag, a placeholder, a character class, a key name;
	 * inside pre and code nothing changes, not even a builder shortcode. Known shortcodes still go.
	 */
	public function test_square_brackets_that_are_no_shortcodes(): void {
		$import = new Import( self::SOURCE, array( 'old.example' ), false, array(), true );
		$blocks = $import->convert(
			'<p>RewriteRule ^old$ /new [R=301,L] and the folder [web_root]/wp.</p>'
			. '<pre><code>location ~* [a-z0-9_-]+ { [vc_row]kept[/vc_row] }</code></pre>'
			. '<p>Sign with [signed-by=/etc/apt/key.gpg] and <code>[gallery]</code>.</p>'
			. '<p>Before[gallery ids="1,2"][plugin_box id="3"]Box text[/plugin_box] after.</p>'
		);
		foreach ( array( '[R=301,L]', '[web_root]/wp', '[a-z0-9_-]+', '[vc_row]kept[/vc_row]', '[signed-by=/etc/apt/key.gpg]', '<code>[gallery]</code>' ) as $text ) {
			$this->assertStringContainsString( $text, $blocks, $text );
		}
		$this->assertStringNotContainsString( 'ids="1,2"', $blocks );
		$this->assertStringNotContainsString( 'plugin_box', $blocks );
		$this->assertStringContainsString( 'Box text', $blocks );
		$this->assertTrue( Import::is_shortcode( 'vc_column_text' ) );
		$this->assertTrue( Import::is_shortcode( 'et_pb_section' ) );
		$this->assertFalse( Import::is_shortcode( 'web_root' ) );
	}

	/**
	 * The author_name holds on every import, also on a second one with the same source, and update-content takes it;
	 * an empty one gives the post its user again.
	 */
	public function test_author_name_on_update(): void {
		$input = array(
			'source'    => self::SOURCE,
			'post_type' => 'post',
			'title'     => 'Opening in May',
			'content'   => '<p>We open in May.</p>',
			'status'    => 'publish',
		);
		$first = wp_get_ability( Import::NAME )->execute( $input );
		$this->assertIsArray( $first, is_wp_error( $first ) ? $first->get_error_message() : '' );
		$post = Import::find( self::SOURCE );
		$this->assertSame( '', get_post_meta( $post, \LeitviaStudio\News\Schema::AUTHOR_NAME_META, true ) );
		$again = wp_get_ability( Import::NAME )->execute( $input + array( 'author_name' => 'Maria Example' ) );
		$this->assertIsArray( $again, is_wp_error( $again ) ? $again->get_error_message() : '' );
		$this->assertNotSame( 'unchanged', $again['mode'] );
		$this->assertSame( 'Maria Example', get_post_meta( $post, \LeitviaStudio\News\Schema::AUTHOR_NAME_META, true ) );
		$update = wp_get_ability( 'leitvia/update-content' )->execute(
			array(
				'post'        => $post,
				'author_name' => 'Robin Example',
				'base_hash'   => \LeitviaStudio\Gateway\Hashes::document( $post ),
			)
		);
		$this->assertIsArray( $update, is_wp_error( $update ) ? $update->get_error_message() : '' );
		$this->assertSame( 'Robin Example', get_post_meta( $post, \LeitviaStudio\News\Schema::AUTHOR_NAME_META, true ) );
		$clear = wp_get_ability( 'leitvia/update-content' )->execute(
			array(
				'post'        => $post,
				'author_name' => '',
				'base_hash'   => \LeitviaStudio\Gateway\Hashes::document( $post ),
			)
		);
		$this->assertIsArray( $clear, is_wp_error( $clear ) ? $clear->get_error_message() : '' );
		$this->assertSame( '', get_post_meta( $post, \LeitviaStudio\News\Schema::AUTHOR_NAME_META, true ) );
	}

	/**
	 * A parent that waits in the same open package gives its child the parent when the package is applied, also for
	 * children with the same slug in two branches; a parent nobody imported rejects the call instead of a page at the
	 * top level.
	 */
	public function test_parent_source_in_open_package(): void {
		$import = static fn( string $source, string $title, string $slug, string $above = '' ) => wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => 'https://old.example/' . $source,
				'post_type' => 'page',
				'title'     => $title,
				'slug'      => $slug,
				'content'   => '<p>' . $title . '.</p>',
				'status'    => 'publish',
				'package'   => 'migration',
			) + ( '' !== $above ? array( 'parent_source' => 'https://old.example/' . $above ) : array() )
		);
		foreach ( array( array( 'a/', 'Guide A', 'guide-a' ), array( 'b/', 'Guide B', 'guide-b' ), array( 'a/faq/', 'FAQ', 'faq', 'a/' ), array( 'b/faq/', 'FAQ', 'faq', 'b/' ) ) as $args ) {
			$result = $import( ...$args );
			$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
			$this->assertSame( 'package', $result['mode'] );
		}
		$this->assertArrayHasKey( 'parent', $result['report'] );
		$applied = \LeitviaStudio\Gateway\Packages::apply( (int) $result['package'] );
		$this->assertIsArray( $applied );
		$this->assertSame( array(), $applied['errors'], wp_json_encode( $applied ) );
		foreach ( array( 'a', 'b' ) as $branch ) {
			$parent = Import::find( 'https://old.example/' . $branch . '/' );
			$child  = Import::find( 'https://old.example/' . $branch . '/faq/' );
			$this->assertSame( $parent, (int) get_post_field( 'post_parent', $child ), $branch );
			$this->assertSame( 'faq', get_post_field( 'post_name', $child ), $branch );
		}
		$orphan = $import( 'c/faq/', 'FAQ', 'faq', 'c/' );
		$this->assertWPError( $orphan );
		$this->assertSame( 'parent_source', $orphan->get_error_data()['reason'] ?? '' );
	}

	/**
	 * A description of the live site with a fact the page does not say warns in report.seo; the import goes on.
	 */
	public function test_seo_fact_check_warns(): void {
		$result = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => self::SOURCE,
				'post_type' => 'post',
				'title'     => 'Opening in May',
				'content'   => '<p>We open in May with a new hall for our customers and a café.</p>',
				'seo'       => array( 'description' => 'Since 1998 we serve 4000 customers a year in our shop; from May with a new hall for everyone and a café.' ),
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() . wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertStringContainsString( '1998', implode( ' ', (array) $result['report']['seo'] ) );
		$this->assertGreaterThan( 0, Import::find( self::SOURCE ) );
	}

	/**
	 * The dry run writes and loads nothing and shows the markup.
	 */
	public function test_dry_run(): void {
		$count  = (int) wp_count_posts( 'post' )->draft;
		$result = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => self::SOURCE,
				'post_type' => 'post',
				'title'     => 'Opening',
				'content'   => self::builder(),
				'dry_run'   => true,
			)
		);
		$this->assertIsArray( $result );
		$this->assertSame( 'unchanged', $result['mode'] );
		$this->assertSame( 'create', $result['report']['action'] );
		$this->assertStringContainsString( '<!-- wp:columns -->', $result['report']['content'] );
		$this->assertSame( $count, (int) wp_count_posts( 'post' )->draft );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * The dry run runs the checks of the import: a link text the import refuses fails the dry run the same way, with the
	 * markup in the data of the rejection; a clean source passes with an empty list of findings and imports.
	 */
	public function test_dry_run_runs_the_checks_of_the_import(): void {
		$input = array(
			'source'    => self::SOURCE,
			'post_type' => 'post',
			'title'     => 'Opening',
			'content'   => '<p>The menu is <a href="https://example.org/menu/">here</a>.</p>',
		);
		$dry   = wp_get_ability( Import::NAME )->execute( $input + array( 'dry_run' => true ) );
		$this->assertWPError( $dry );
		$real = wp_get_ability( Import::NAME )->execute( $input );
		$this->assertWPError( $real );
		$this->assertSame( array( 'leitvia_check_failed', 'leitvia_check_failed' ), array( $dry->get_error_code(), $real->get_error_code() ) );
		$this->assertSame( array_column( $real->get_error_data()['findings'], 'check' ), array_column( $dry->get_error_data()['findings'], 'check' ) );
		$this->assertStringContainsString( '<!-- wp:paragraph -->', $dry->get_error_data()['report']['content'] );
		$this->assertSame( 0, Import::find( self::SOURCE ), 'nothing written' );

		$input['content'] = '<p>The menu is <a href="https://example.org/menu/">on the menu page</a>.</p>';
		$dry              = wp_get_ability( Import::NAME )->execute( $input + array( 'dry_run' => true ) );
		$this->assertIsArray( $dry, is_wp_error( $dry ) ? $dry->get_error_message() : '' );
		$this->assertSame( array( 'unchanged', array() ), array( $dry['mode'], $dry['findings'] ) );
		$this->assertSame( 0, Import::find( self::SOURCE ) );
		$this->assertIsArray( wp_get_ability( Import::NAME )->execute( $input ) );
		$this->assertGreaterThan( 0, Import::find( self::SOURCE ), 'the import goes through' );
	}

	/**
	 * The dry run refuses a post type the import refuses, instead of answering create.
	 */
	public function test_dry_run_refuses_unknown_post_type(): void {
		$result = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => self::SOURCE,
				'post_type' => 'no_such_type',
				'title'     => 'Opening',
				'content'   => '<p>Text.</p>',
				'dry_run'   => true,
			)
		);
		$this->assertWPError( $result );
		$real = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => self::SOURCE,
				'post_type' => 'no_such_type',
				'title'     => 'Opening',
				'content'   => '<p>Text.</p>',
			)
		);
		$this->assertWPError( $real );
		$this->assertSame( $real->get_error_code(), $result->get_error_code(), 'same rejection as the import' );
		$this->assertSame( $real->get_error_message(), $result->get_error_message() );
	}

	/**
	 * Heading anchors stay as the attribute anchor (id on the heading, an empty a before it or in it), links to an
	 * anchor stay, and anchors no heading takes and links without an address are listed in report.unmapped.
	 */
	public function test_heading_anchors_and_fragment_links(): void {
		$import = new Import( self::SOURCE, array( 'old.example' ), false, array(), true );
		$blocks = $import->convert(
			'<p><a id="intro"></a></p><h2>Intro</h2><p>See <a href="#intro">the intro</a> and <a href="#">nothing</a>.</p>'
			. '<h3 id="my part">Part</h3><h3><a name="named">Named</a></h3>'
			. '<div id="box"><p>Text</p></div><span id="lost"></span><p>Between</p><h2>Plain</h2>'
		);
		$this->assertSame( $blocks, serialize_blocks( parse_blocks( $blocks ) ), 'well formed block markup' );
		$this->assertStringContainsString( '<h2 class="wp-block-heading" id="intro">Intro</h2>', $blocks, 'empty a before the heading' );
		$this->assertStringContainsString( '<h3 class="wp-block-heading" id="my-part">Part</h3>', $blocks, 'id of the heading, spaces as hyphens' );
		$this->assertStringContainsString( '<h3 class="wp-block-heading" id="named">Named</h3>', $blocks, 'a name in the heading' );
		$this->assertStringContainsString( '<h2 class="wp-block-heading">Plain</h2>', $blocks, 'text in between leaves the anchor out' );
		$this->assertStringContainsString( '<a href="#intro">the intro</a>', $blocks, 'a link to an anchor stays' );
		$this->assertStringContainsString( 'and nothing.', $blocks );
		$anchors = array_values( array_filter( $import->report()['unmapped'], static fn( array $item ): bool => 'anchor' === $item['kind'] ) );
		$this->assertSame( array( '#box', '#lost' ), array_column( $anchors, 'text' ) );
		$this->assertContains( 'nothing', array_column( $import->report()['unmapped'], 'text' ), 'the link without an address' );
	}

	/**
	 * The FAQ part of an old post becomes the block FAQ, with questions as h3 or bold paragraphs and answers of
	 * paragraphs and lists; the text after it and a part without answers stay as they were; faq false keeps it all.
	 */
	public function test_faq_part_becomes_faq_block(): void {
		$html   = '<p>Intro.</p><h2>Häufige Fragen zur Wartung</h2>'
			. '<h3>How often are updates?</h3><p>Every week.</p><ul><li>Core</li><li>Plugins</li></ul>'
			. '<p><strong>Who does the backup?</strong></p><p>We do, every night.</p>'
			. '<p><b>Is there a contract?</b><br>No, it runs monthly.</p>'
			. '<h2>Contact</h2><p>Write to us.</p>'
			. '<h2>FAQ</h2><p>No questions yet.</p>';
		$input  = array(
			'source'    => self::SOURCE,
			'post_type' => 'post',
			'title'     => 'Care',
			'content'   => $html,
			'dry_run'   => true,
		);
		$result = wp_get_ability( Import::NAME )->execute( $input );
		$this->assertIsArray( $result );
		$markup = $result['report']['content'];
		$this->assertSame( 3, $result['report']['faq'] );
		$this->assertSame( 1, substr_count( $markup, '<!-- wp:leitvia/faq -->' ) );
		$this->assertStringContainsString( '<h2 class="wp-block-heading">Häufige Fragen zur Wartung</h2><!-- /wp:heading -->', $markup );
		$this->assertStringContainsString( '<summary>How often are updates?</summary><!-- wp:paragraph --><p>Every week.</p><!-- /wp:paragraph -->', $markup );
		$this->assertStringContainsString( '<li>Plugins</li>', $markup );
		$this->assertStringContainsString( '<summary>Who does the backup?</summary>', $markup );
		$this->assertStringContainsString( '<summary>Is there a contract?</summary><!-- wp:paragraph --><p>No, it runs monthly.</p>', $markup );
		$this->assertLessThan( strpos( $markup, '>Contact</h2>' ), strpos( $markup, '<!-- /wp:leitvia/faq -->' ), 'the next h2 ends the part' );
		$this->assertStringContainsString( '<p>No questions yet.</p>', $markup, 'a part without questions stays' );
		$this->assertStringNotContainsString( '<h3', $markup );
		$blocks = array_values( array_filter( parse_blocks( $markup ), static fn( array $b ): bool => null !== $b['blockName'] ) );
		$this->assertSame( 'leitvia/faq', $blocks[2]['blockName'] );
		$this->assertSame( array( 'core/details', 'core/details', 'core/details' ), array_column( $blocks[2]['innerBlocks'], 'blockName' ) );
		$this->assertSame( array( 'core/paragraph', 'core/list' ), array_column( $blocks[2]['innerBlocks'][0]['innerBlocks'], 'blockName' ) );

		$kept = wp_get_ability( Import::NAME )->execute( array( 'faq' => false ) + $input );
		$this->assertStringNotContainsString( 'wp:leitvia/faq', $kept['report']['content'] );
		$this->assertArrayNotHasKey( 'faq', $kept['report'] );
	}

	/**
	 * Images of other hosts are not loaded unless media_hosts names them.
	 */
	public function test_foreign_image_hosts(): void {
		$input  = array(
			'source'    => 'https://old.example/gallery/',
			'post_type' => 'post',
			'title'     => 'Gallery',
			'content'   => '<p>Our team.</p><p><img src="https://cdn.example/team.png" alt="The team"></p>',
		);
		$result = wp_get_ability( Import::NAME )->execute( $input );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( array(), $this->requests );
		$this->assertStringContainsString( 'cdn.example', wp_json_encode( $result['report']['unmapped'] ) );
		$this->assertStringNotContainsString( 'cdn.example', get_post_field( 'post_content', Import::find( 'https://old.example/gallery/' ) ) );
		$again = wp_get_ability( Import::NAME )->execute( $input + array( 'media_hosts' => array( 'cdn.example' ) ) );
		$this->assertIsArray( $again, is_wp_error( $again ) ? $again->get_error_message() : '' );
		$this->assertSame( array( 'https://cdn.example/team.png' ), $this->requests );
	}

	/**
	 * A long guide with 57 photos in a gallery of the block editor, a classic gallery, a numbered list (one step with a
	 * nested list) and paragraphs, one photo used again and one as another size: the first call loads 30 and writes
	 * nothing, the second goes on and writes the post with every photo in its place, a second import doubles nothing.
	 */
	public function test_long_guide_in_steps(): void {
		$url      = static fn( int $n, string $size = '' ): string => 'https://old.example/wp-content/uploads/2024/05/photo-' . $n . $size . '.png';
		$img      = static fn( int $n, string $size = '' ): string => '<img src="' . $url( $n, $size ) . '" alt="Step ' . $n . '">';
		$expected = array();
		$html     = '<p>What you need.</p><figure class="wp-block-gallery has-nested-images">';
		foreach ( range( 1, 12 ) as $n ) {
			$html      .= '<figure class="wp-block-image">' . $img( $n ) . '<figcaption>Photo ' . $n . '</figcaption></figure>';
			$expected[] = $n;
		}
		$html .= '<figcaption class="blocks-gallery-caption">Material</figcaption></figure><div id="gallery-1" class="gallery gallery-columns-3">';
		foreach ( range( 13, 21 ) as $n ) {
			$html      .= '<dl class="gallery-item"><dt class="gallery-icon"><a href="' . $url( $n ) . '">' . $img( $n, '-150x150' ) . '</a></dt><dd class="wp-caption-text gallery-caption">Detail ' . $n . '</dd></dl>';
			$expected[] = $n;
		}
		$html .= '</div><ol>';
		foreach ( range( 22, 31 ) as $n ) {
			$html      .= '<li>Step ' . ( $n - 21 ) . ': sew. ' . $img( $n ) . ( 26 === $n ? '<ul><li>Tip ' . $img( 32 ) . '</li></ul>' : '' ) . '</li>';
			$expected[] = $n;
			if ( 26 === $n ) {
				$expected[] = 32;
			}
		}
		$html .= '</ol>';
		foreach ( range( 33, 57 ) as $n ) {
			$html      .= '<p>Then part ' . $n . '.<br>' . $img( $n ) . '</p>';
			$expected[] = $n;
		}
		$html      .= '<p>As in the first photo:</p><p>' . $img( 7 ) . '</p><div><span>Close up: ' . $img( 40, '-300x200' ) . '</span></div><p>Done.</p>';
		$expected[] = 7;
		$expected[] = 40;
		$input      = array(
			'source'    => 'https://old.example/guides/bag/',
			'post_type' => 'post',
			'title'     => 'Sewing a sports bag',
			'content'   => $html,
			'status'    => 'publish',
		);
		$library    = static fn(): int => count(
			get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'fields'         => 'ids',
					'posts_per_page' => -1,
				)
			)
		);
		$before     = $library();
		$this->assertSame( 59, Import::count_images( $html ) );

		$first = wp_get_ability( Import::NAME )->execute( $input );
		$this->assertIsArray( $first, is_wp_error( $first ) ? $first->get_error_message() : '' );
		$this->assertSame( 'unchanged', $first['mode'] );
		$this->assertSame( 'continue', $first['report']['action'] );
		$this->assertSame( 30, $first['report']['images']['loaded'] );
		$this->assertSame( 0, Import::find( $input['source'] ), 'no post with gaps' );
		$this->assertSame( $before + 30, $library() );

		$second = wp_get_ability( Import::NAME )->execute( $input );
		$this->assertIsArray( $second, is_wp_error( $second ) ? $second->get_error_message() : '' );
		$this->assertSame( 'created', $second['report']['action'], wp_json_encode( $second['report']['unmapped'] ) );
		$this->assertSame( array(), $second['report']['unmapped'] );
		$this->assertSame(
			array(
				'found'  => 59,
				'placed' => 59,
			),
			$second['report']['images']
		);
		$this->assertSame( $before + 57, $library(), 'one attachment per photo, also for the photo used again and the other size' );
		$content = (string) get_post_field( 'post_content', Import::find( $input['source'] ) );
		preg_match_all( '/<!-- wp:image \{"id":(\d+)/', $content, $ids );
		$this->assertSame( array_map( static fn( int $n ): int => Import::find( $url( $n ), 'attachment' ), $expected ), array_map( 'intval', $ids[1] ), 'every photo in the order of the source' );
		$this->assertSame( 2, substr_count( $content, '<!-- wp:gallery ' ) );
		$this->assertMatchesRegularExpression( '/<figure (?=[^>]*\bid="gallery-1")(?=[^>]*wp-block-gallery)/', $content, 'the gallery keeps its anchor' );
		$this->assertStringContainsString( 'Detail 13</figcaption>', $content );
		$this->assertStringContainsString( 'Material</figcaption>', $content );
		$lists = array_values( array_filter( parse_blocks( $content ), static fn( array $block ): bool => 'core/list' === $block['blockName'] ) );
		$this->assertSame( array( 0, 2, 3, 4, 5, 6, 7, 8, 9, 10 ), array_map( static fn( array $block ): int => (int) ( $block['attrs']['start'] ?? 0 ), $lists ), 'the numbered list goes on after each photo' );
		$this->assertMatchesRegularExpression( '/<ol (?=[^>]*\bstart="2")[^>]*>/', $content );
		$this->assertStringNotContainsString( 'old.example', $content );
		$this->assertSame( $content, serialize_blocks( parse_blocks( $content ) ) );

		$this->requests = array();
		$again          = wp_get_ability( Import::NAME )->execute( $input );
		$this->assertIsArray( $again, is_wp_error( $again ) ? $again->get_error_message() : '' );
		$this->assertSame( 'updated', $again['report']['action'] );
		$this->assertSame( array(), $this->requests );
		$this->assertSame( $before + 57, $library() );
	}

	/**
	 * A call that loads images for longer than its time stops after the current one and says so, so a client gets an answer
	 * before it gives up; the repeats go on until the post stands.
	 */
	public function test_slow_images_in_steps(): void {
		add_filter( 'leitvia_studio_import_seconds', '__return_zero' );
		$input = array(
			'source'    => 'https://old.example/guides/slow/',
			'post_type' => 'post',
			'title'     => 'Slow server',
			'content'   => '<p>Text.</p>' . implode( '', array_map( static fn( int $n ): string => '<p><img src="https://old.example/wp-content/uploads/2024/05/slow-' . $n . '.png" alt="Part ' . $n . '"></p>', range( 1, 3 ) ) ),
		);
		$steps = array();
		foreach ( range( 1, 3 ) as $step ) {
			$result  = wp_get_ability( Import::NAME )->execute( $input );
			$steps[] = $result['report']['action'];
		}
		$this->assertSame( array( 'continue', 'continue', 'created' ), $steps );
	}

	/**
	 * The type chosen before the import lands as the schema type of the post, and a link to a file of the old site that
	 * sits at another path here follows the file.
	 */
	public function test_schema_type_and_links_to_files(): void {
		$pdf = self::factory()->attachment->create_object(
			array(
				'file'           => '2026/12/guide.pdf',
				'post_mime_type' => 'application/pdf',
				'post_title'     => 'Guide',
			)
		);
		update_post_meta( $pdf, Import::SOURCE_META, 'https://old.example/wp-content/uploads/2013/12/Guide.pdf' );
		$result = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => 'https://old.example/recipes/brownies/',
				'post_type' => 'post',
				'title'     => 'Brownies',
				'content'   => '<p>The <a href="https://old.example/wp-content/uploads/2013/12/Guide.pdf">guide as PDF</a> and <a href="https://old.example/about/">about us</a>.</p>',
				'status'    => 'publish',
				'seo'       => array( 'schema_type' => 'BlogPosting' ),
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$post = Import::find( 'https://old.example/recipes/brownies/' );
		$this->assertSame( 'BlogPosting', \LeitviaStudio\Gateway\Abilities\Seo::stored_schema_type( $post ) );
		$content = (string) get_post_field( 'post_content', $post );
		$this->assertStringContainsString( 'href="' . wp_parse_url( (string) wp_get_attachment_url( $pdf ), PHP_URL_PATH ) . '">guide as PDF', $content );
		$this->assertStringContainsString( 'href="/about/"', $content );
	}

	/**
	 * A PDF a link names comes into the library with the post and the link follows it; a file that only calls itself
	 * a PDF stays out and is named in unmapped, as every image the result lacks.
	 */
	public function test_documents_of_links(): void {
		$result = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => 'https://old.example/recipes/cake/',
				'post_type' => 'post',
				'title'     => 'Cake',
				'content'   => '<p>The <a href="https://old.example/wp-content/uploads/2013/12/Manual.pdf">manual</a> and the <a href="https://old.example/wp-content/uploads/2013/12/fake.pdf">other one</a>.</p>',
				'status'    => 'publish',
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$pdf = Import::find( 'https://old.example/wp-content/uploads/2013/12/Manual.pdf', 'attachment' );
		$this->assertGreaterThan( 0, $pdf );
		$this->assertSame( 'application/pdf', get_post_mime_type( $pdf ) );
		$content = (string) get_post_field( 'post_content', Import::find( 'https://old.example/recipes/cake/' ) );
		$this->assertStringContainsString( 'href="' . wp_parse_url( (string) wp_get_attachment_url( $pdf ), PHP_URL_PATH ) . '">manual', $content );
		$this->assertSame( 0, Import::find( 'https://old.example/wp-content/uploads/2013/12/fake.pdf', 'attachment' ) );
		$this->assertContains( 'file', array_column( $result['report']['unmapped'], 'kind' ), wp_json_encode( $result['report']['unmapped'] ) );
	}

	/**
	 * Asserts an a element with these attributes in any order (and no rel when $rel is null), around $inner.
	 *
	 * @param string      $html  Markup.
	 * @param string      $href  Address.
	 * @param string|null $rel   Value of rel, null for none.
	 * @param string      $inner Start of the content of the link.
	 * @param string      $css   Class of the link, '' for any.
	 */
	private function assert_link( string $html, string $href, ?string $rel, string $inner, string $css = '' ): void {
		$attr = static fn( string $name, string $value ): string => '(?=[^>]*\\s' . $name . '="' . preg_quote( $value, '#' ) . '")';
		$this->assertMatchesRegularExpression(
			'#<a' . $attr( 'href', $href ) . ( null === $rel ? '(?![^>]*\\srel=)' : $attr( 'rel', $rel ) ) . ( '' === $css ? '' : $attr( 'class', $css ) ) . '[^>]*>' . preg_quote( $inner, '#' ) . '#',
			$html,
			$href
		);
	}

	/**
	 * Links keep the rel tokens of partner and user links, lower case and each once; other tokens and target go. The
	 * link around an image keeps them too.
	 */
	public function test_rel_tokens_survive_import(): void {
		$import = new Import( self::SOURCE, array( 'old.example' ), false, array(), true );
		$blocks = $import->convert( '<p>Our <a href="https://partner.example/offer/" rel="Sponsored nofollow external NOFOLLOW noopener" target="_blank">partner offer</a>, a <a href="https://forum.example/" rel="ugc noreferrer">forum post</a> and <a href="https://old.example/about/" rel="author">about us</a>.</p>' );
		$this->assert_link( $blocks, 'https://partner.example/offer/', 'sponsored nofollow noopener', 'partner offer</a>' );
		$this->assert_link( $blocks, 'https://forum.example/', 'ugc noreferrer', 'forum post</a>' );
		$this->assert_link( $blocks, '/about/', null, 'about us</a>' );
		$this->assertStringNotContainsString( 'target=', $blocks, 'target stays dropped' );

		$image = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => self::SOURCE,
				'post_type' => 'post',
				'title'     => 'Opening',
				'content'   => '<p>The test winner.</p><figure class="wp-block-image"><a href="https://partner.example/kettle/" rel="nofollow Sponsored" target="_blank"><img src="https://old.example/wp-content/uploads/kettle.png" alt="Kettle of the test"></a></figure>',
				'status'    => 'publish',
			)
		);
		$this->assertIsArray( $image, is_wp_error( $image ) ? $image->get_error_message() . wp_json_encode( $image->get_error_data() ) : '' );
		$content = (string) get_post_field( 'post_content', Import::find( self::SOURCE ) );
		$this->assert_link( $content, 'https://partner.example/kettle/', 'nofollow sponsored', '<img ' );
		$this->assertStringContainsString( '"linkDestination":"custom"', $content );
		$this->assertSame( $content, serialize_blocks( parse_blocks( $content ) ) );

		// The nearest a counts, also around a picture.
		$picture = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => 'https://old.example/tests/pans/',
				'post_type' => 'post',
				'title'     => 'Pans',
				'content'   => '<p>The test winner.</p><p><a href="https://partner.example/pan/" rel="sponsored"><picture><source srcset="https://old.example/wp-content/uploads/pan.webp" type="image/webp"><img src="https://old.example/wp-content/uploads/pan.png" alt="Pan of the test"></picture></a></p>',
				'status'    => 'publish',
			)
		);
		$this->assertIsArray( $picture, is_wp_error( $picture ) ? $picture->get_error_message() . wp_json_encode( $picture->get_error_data() ) : '' );
		$this->assert_link( (string) get_post_field( 'post_content', Import::find( 'https://old.example/tests/pans/' ) ), 'https://partner.example/pan/', 'sponsored', '<img ' );
	}

	/**
	 * Links on the source host below a prefix of keep_absolute keep the old address; other links become paths.
	 */
	public function test_keep_absolute_keeps_affiliate_path(): void {
		$result = wp_get_ability( Import::NAME )->execute(
			array(
				'source'        => self::SOURCE,
				'post_type'     => 'post',
				'title'         => 'Opening',
				'content'       => '<p>Buy the <a href="https://old.example/go/coffee-maker/" rel="sponsored nofollow">coffee maker of the test</a>, see the <a href="https://old.example/recommends/grinder">grinder of the test</a> and <a href="https://old.example/about/">about us</a>.</p>',
				'keep_absolute' => array( '/go/', '/recommends/' ),
				'dry_run'       => true,
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() . wp_json_encode( $result->get_error_data() ) : '' );
		$content = $result['report']['content'];
		$this->assert_link( $content, 'https://old.example/go/coffee-maker/', 'sponsored nofollow', 'coffee maker of the test</a>' );
		$this->assert_link( $content, 'https://old.example/recommends/grinder', null, 'grinder of the test</a>' );
		$this->assert_link( $content, '/about/', null, 'about us</a>' );
		$this->assertSame( 1, $result['report']['links'], 'only the link that became a path' );

		// A product image linked to the affiliate path keeps the old address and its rel too.
		$image = wp_get_ability( Import::NAME )->execute(
			array(
				'source'        => 'https://old.example/tests/kettles/',
				'post_type'     => 'post',
				'title'         => 'Kettles',
				'content'       => '<p>The test winner.</p><p><a href="https://old.example/go/kettle/" rel="sponsored"><img src="https://old.example/wp-content/uploads/kettle.png" alt="Kettle of the test"></a></p>',
				'status'        => 'publish',
				'keep_absolute' => array( '/go/' ),
			)
		);
		$this->assertIsArray( $image, is_wp_error( $image ) ? $image->get_error_message() . wp_json_encode( $image->get_error_data() ) : '' );
		$this->assert_link( (string) get_post_field( 'post_content', Import::find( 'https://old.example/tests/kettles/' ) ), 'https://old.example/go/kettle/', 'sponsored', '<img ' );

		$import = new Import( self::SOURCE, array( 'old.example' ), false, array(), true );
		$this->assertStringContainsString( 'href="/go/coffee-maker/"', $import->convert( '<p><a href="https://old.example/go/coffee-maker/">coffee maker</a></p>' ), 'without keep_absolute as before' );
	}

	/**
	 * Rendered core buttons become core/buttons and core/button with address, text, rel, the classes of the wrapper
	 * (styles that exist only) and the justification as layout.
	 */
	public function test_rendered_button_becomes_core_button(): void {
		$import = new Import( self::SOURCE, array( 'old.example' ), false, array(), true );
		$blocks = $import->convert(
			'<p>Intro.</p><div class="wp-block-buttons is-content-justification-center is-layout-flex wp-block-buttons-is-layout-flex">'
			. "\n" . '<div class="wp-block-button is-style-outline is-style-squared deal-button"><a class="wp-block-button__link wp-element-button" href="https://partner.example/deal/" target="_blank" rel="noreferrer noopener sponsored">To the <strong>deal</strong></a></div>'
			. "\n" . '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://old.example/contact/">Contact</a></div>' . "\n" . '</div>'
		);
		$this->assertSame( $blocks, serialize_blocks( parse_blocks( $blocks ) ), 'well formed block markup' );
		$top = array_values( array_filter( parse_blocks( $blocks ), static fn( array $b ): bool => null !== $b['blockName'] ) );
		$this->assertSame( array( 'core/paragraph', 'core/buttons' ), array_column( $top, 'blockName' ) );
		$this->assertSame(
			array(
				'type'           => 'flex',
				'justifyContent' => 'center',
			),
			$top[1]['attrs']['layout']
		);
		$this->assertSame( array( 'core/button', 'core/button' ), array_column( $top[1]['innerBlocks'], 'blockName' ) );
		$this->assertSame( array( 'className' => 'is-style-outline deal-button' ), $top[1]['innerBlocks'][0]['attrs'], 'unknown styles go' );
		$this->assertSame( array(), $top[1]['innerBlocks'][1]['attrs'] );
		$first = $top[1]['innerBlocks'][0]['innerHTML'];
		$this->assertStringStartsWith( '<div class="wp-block-button is-style-outline deal-button"><a', $first );
		$this->assert_link( $first, 'https://partner.example/deal/', 'noreferrer noopener sponsored', 'To the <strong>deal</strong></a></div>', 'wp-block-button__link wp-element-button' );
		$this->assertStringNotContainsString( 'target=', $first );
		$this->assert_link( $top[1]['innerBlocks'][1]['innerHTML'], '/contact/', null, 'Contact</a></div>', 'wp-block-button__link wp-element-button' );
		$this->assertStringNotContainsString( 'wp:paragraph --><p>Contact', $blocks, 'no paragraph with a text link' );

		// A class name with -- (BEM) is escaped in the block comment as core writes it, so the comment holds.
		$bem = $import->convert( '<div class="wp-block-buttons"><div class="wp-block-button card--wide"><a class="wp-block-button__link wp-element-button" href="https://partner.example/deal/">Deal</a></div></div>' );
		$this->assertStringNotContainsString( '{"className":"card--wide"}', $bem );
		$this->assertSame( 'card--wide', parse_blocks( $bem )[0]['innerBlocks'][0]['attrs']['className'] );
	}

	/**
	 * Once the domain moves to the new site, the affiliate paths the import kept absolute are internal links: the
	 * prefixes recorded by the import make repair-links leave them as they are and the audit report no broken link.
	 */
	public function test_kept_affiliate_paths_pass_repair_and_audit(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$dry = wp_get_ability( Import::NAME )->execute(
			array(
				'source'        => 'https://old.example/tests/mills/',
				'post_type'     => 'post',
				'title'         => 'Mills',
				'content'       => '<p>Text.</p>',
				'keep_absolute' => array( '/go/' ),
				'dry_run'       => true,
			)
		);
		$this->assertIsArray( $dry );
		$this->assertSame( array(), Import::kept_absolute(), 'the dry run records nothing' );
		$result = wp_get_ability( Import::NAME )->execute(
			array(
				'source'        => 'https://old.example/tests/mills/',
				'post_type'     => 'post',
				'title'         => 'Mills',
				'content'       => '<p>The <a href="https://old.example/go/mill/" rel="sponsored">mill of the test</a>.</p>',
				'status'        => 'publish',
				'keep_absolute' => array( '/go/', '/recommends/' ),
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( array( '/go/', '/recommends/' ), Import::kept_absolute() );
		$this->assertSame( '', \LeitviaStudio\Gateway\Abilities\Maintain::resolve( '/go/mill/' ) );
		$this->assertSame( '', \LeitviaStudio\Gateway\Abilities\Maintain::resolve( home_url( '/recommends/grinder' ) ) );
		$this->assertNull( \LeitviaStudio\Gateway\Abilities\Maintain::resolve( '/gone/' ) );
		$this->assertNull( \LeitviaStudio\Gateway\Abilities\Maintain::resolve( '/Go/mill/' ), 'the prefix matches case and all' );

		$page  = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>The <a href="/go/mill/">mill of the test</a>, the <a href="' . home_url( '/recommends/grinder/' ) . '">grinder of the test</a> and a <a href="/gone/">gone page</a>.</p><!-- /wp:paragraph -->',
			)
		);
		$items = array_column( \LeitviaStudio\Gateway\Abilities\Read_Audit::audit( 0, 20 )['items'], null, 'post' );
		$found = array_values( array_filter( $items[ $page ]['findings'] ?? array(), static fn( array $finding ): bool => 'leitvia/broken-link' === $finding['check'] ) );
		$this->assertSame( array( 'The link /gone/ leads to no page of this site.' ), array_column( $found, 'message' ) );

		$repair = wp_get_ability( 'leitvia/repair-links' )->execute(
			array(
				'post'      => $page,
				'auto'      => true,
				'base_hash' => \LeitviaStudio\Gateway\Hashes::document( $page ),
			)
		);
		$this->assertWPError( $repair, 'nothing to repair' );
		$data = (array) $repair->get_error_data();
		$this->assertSame( 'nothing_to_repair', $data['reason'] ?? '', wp_json_encode( $data ) );
		$this->assertSame( array( '/gone/' ), $data['report']['unresolved'] ?? null, 'the kept paths are no unresolved links' );
		$this->assertStringContainsString( 'href="/go/mill/"', (string) get_post_field( 'post_content', $page ) );
	}

	/**
	 * Elements with a class of strip go with their whole content before the conversion, their images count nowhere,
	 * and report.stripped counts them per class; a class that only starts the same stays.
	 */
	public function test_strip_removes_marked_elements(): void {
		$result = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => self::SOURCE,
				'post_type' => 'post',
				'title'     => 'Opening',
				'content'   => '<p>We open in May.</p><div class="ad-slot top"><p>Buy now</p><div class="ad-slot"><img src="https://old.example/wp-content/uploads/banner.png" alt="Banner"></div></div>'
					. '<p class="no-ad-slot">Kept paragraph.</p><aside class="related-box"><p>Read also</p><img src="https://old.example/wp-content/uploads/teaser.png" alt="Teaser"></aside><p>Come by.</p><span class="ad-slot">Ad</span>',
				'strip'     => array( 'ad-slot', 'related-box', 'newsletter-box' ),
				'dry_run'   => true,
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() . wp_json_encode( $result->get_error_data() ) : '' );
		$content = $result['report']['content'];
		foreach ( array( 'Buy now', 'banner.png', 'Read also', 'teaser.png', '>Ad<' ) as $gone ) {
			$this->assertStringNotContainsString( $gone, $content, $gone );
		}
		foreach ( array( 'We open in May.', 'Kept paragraph.', 'Come by.' ) as $kept ) {
			$this->assertStringContainsString( $kept, $content, $kept );
		}
		$this->assertSame(
			array(
				'ad-slot'        => 2,
				'related-box'    => 1,
				'newsletter-box' => 0,
			),
			$result['report']['stripped'],
			'the inner ad-slot went with the outer one'
		);
		$this->assertSame(
			array(
				'found'  => 0,
				'placed' => 0,
			),
			$result['report']['images']
		);
		$this->assertNotContains( 'image', array_column( $result['report']['unmapped'], 'kind' ) );

		// Around a removed element the HTML stays byte for byte: entities are no characters afterwards.
		$import = new Import( self::SOURCE, array( 'old.example' ), false, array(), true );
		$kept   = "<p>Price&nbsp;list &amp; more, Grüße &#8211; <a href=\"https://shop.example/?a=1&amp;b=2\">the shop list</a></p>\n";
		$this->assertSame( $kept . "\n" . '<p>A&nbsp;B</p>', $import->strip( $kept . '<div class="ad-slot"><p>Ad&nbsp;here</p></div>' . "\n" . '<p>A&nbsp;B</p>', array( 'ad-slot' ) ) );
		$this->assertSame( 1, $import->report()['stripped']['ad-slot'] );
	}

	/**
	 * The input keep_absolute takes path prefixes that start and end with /, strip takes class names, each up to 20.
	 */
	public function test_keep_absolute_and_strip_are_validated(): void {
		$input = array(
			'source'    => self::SOURCE,
			'post_type' => 'post',
			'title'     => 'Opening',
			'content'   => '<p>Text.</p>',
			'dry_run'   => true,
		);
		foreach ( array(
			array( 'keep_absolute' => array( 'go/' ) ),
			array( 'keep_absolute' => array( '/go' ) ),
			array( 'keep_absolute' => array( '/' ) ),
			array( 'keep_absolute' => array( 'https://old.example/go/' ) ),
			array( 'keep_absolute' => array_map( static fn( int $n ): string => '/p' . $n . '/', range( 1, 21 ) ) ),
			array( 'strip' => array( 'Ad Slot' ) ),
			array( 'strip' => array( '.ad-slot' ) ),
			array( 'strip' => array_map( static fn( int $n ): string => 'ad-' . $n, range( 1, 21 ) ) ),
		) as $bad ) {
			$result = wp_get_ability( Import::NAME )->execute( $bad + $input );
			$this->assertWPError( $result, wp_json_encode( $bad ) );
			$this->assertSame( 'ability_invalid_input', $result->get_error_code(), wp_json_encode( $bad ) );
		}
		$this->assertIsArray(
			wp_get_ability( Import::NAME )->execute(
				array(
					'keep_absolute' => array( '/go/', '/recommends/partner/' ),
					'strip'         => array( 'ad-slot', 'ad_box2' ),
				) + $input
			)
		);
	}

	/**
	 * A file name with a size in px (800px-sample.png) is an address, no style value: the token check lets it pass.
	 */
	public function test_file_name_with_px_passes_the_token_check(): void {
		$result = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => 'https://old.example/px/',
				'post_type' => 'post',
				'title'     => 'Sample',
				'content'   => '<p>Text.</p><figure class="wp-block-image"><img src="https://old.example/wp-content/uploads/800px-sample.png" alt="A sample"></figure>',
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() . wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertStringContainsString( '800px-sample', (string) get_post_field( 'post_content', Import::find( 'https://old.example/px/' ) ) );
		$this->assertSame( array(), \LeitviaStudio\Lab\Token_Lint::lint_markup( '<img src="/800px-a.png" srcset="/800px-a.png 800w"/><a href="/1200px-b.pdf">b</a>' ) );
		$this->assertCount( 1, \LeitviaStudio\Lab\Token_Lint::lint_markup( '<div style="background:url(/600px-c.png);padding:12px"></div>' ), 'the padding, not the address' );
	}

	/**
	 * A video of the source host comes into the library and stays as core/video with its caption; a video of another
	 * host and one without an address are in report.unmapped with what they had.
	 */
	public function test_videos_come_into_the_library(): void {
		$clip   = 'https://old.example/wp-content/uploads/clip.mp4';
		$result = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => 'https://old.example/clip/',
				'post_type' => 'post',
				'title'     => 'Clip',
				'content'   => '<p>Watch.</p><figure class="wp-block-video"><video controls src="' . $clip . '"></video><figcaption>The clip</figcaption></figure>'
					. '<figure class="wp-block-video"><video><source src="https://cdn.example/other.mp4" type="video/mp4"></video></figure><video></video>',
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() . wp_json_encode( $result->get_error_data() ) : '' );
		$id = Import::find( $clip, 'attachment' );
		$this->assertGreaterThan( 0, $id );
		$this->assertSame( 'video/mp4', get_post_mime_type( $id ) );
		$content = (string) get_post_field( 'post_content', Import::find( 'https://old.example/clip/' ) );
		$this->assertStringContainsString( '<!-- wp:video {"id":' . $id . ',', $content );
		$this->assertStringContainsString( '<figure class="wp-block-video"><video controls src="' . wp_get_attachment_url( $id ) . '"></video><figcaption class="wp-element-caption">The clip</figcaption></figure><!-- /wp:video -->', $content );
		$this->assertSame( $content, serialize_blocks( parse_blocks( $content ) ) );
		$this->assertStringNotContainsString( 'old.example', $content );
		$videos = array_values( wp_list_filter( $result['report']['unmapped'], array( 'kind' => 'video' ) ) );
		$this->assertCount( 2, $videos, wp_json_encode( $result['report']['unmapped'] ) );
		$this->assertStringContainsString( 'https://cdn.example/other.mp4', $videos[0]['text'] );
	}

	/**
	 * An image loaded before takes the alt text the import sends, from the HTML and from featured_image; a rejected
	 * import names the files it loaded in the data of the rejection.
	 */
	public function test_reused_image_takes_the_alt_text_sent(): void {
		$src    = 'https://old.example/wp-content/uploads/alt.png';
		$import = static fn( string $path, string $content, array $extra = array() ) => wp_get_ability( Import::NAME )->execute(
			$extra + array(
				'source'    => 'https://old.example/' . $path . '/',
				'post_type' => 'post',
				'title'     => 'Alt ' . $path,
				'content'   => $content,
			)
		);
		$this->assertIsArray( $import( 'one', '<p>One.</p><p><img src="' . $src . '" alt="Old text"></p>' ) );
		$id     = Import::find( $src, 'attachment' );
		$this->assertSame( 'Old text', get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$featured = array(
			'featured_image' => array(
				'url' => $src,
				'alt' => 'Featured text',
			),
		);
		$this->assertIsArray( $import( 'two', '<p>Two.</p><p><img src="' . $src . '" alt="New text"></p>' ) );
		$this->assertSame( 'New text', get_post_meta( $id, '_wp_attachment_image_alt', true ), 'alt of the HTML' );
		$this->assertIsArray( $import( 'three', '<p>Three.</p>', $featured ) );
		$this->assertSame( 'Featured text', get_post_meta( $id, '_wp_attachment_image_alt', true ), 'alt of featured_image' );
		$this->assertIsArray( $import( 'four', '<p>Four.</p><p><img src="' . $src . '"></p>' ) );
		$this->assertSame( 'Featured text', get_post_meta( $id, '_wp_attachment_image_alt', true ), 'no alt sent, none changed' );

		// Without the right to edit the attachment its alt text stays, and the report says so.
		$deny = static fn( array $caps, string $cap, int $user, array $args ): array => 'edit_post' === $cap && (int) ( $args[0] ?? 0 ) === $id ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $deny, 10, 4 );
		$kept = $import( 'six', '<p>Six.</p><p><img src="' . $src . '" alt="Foreign text"></p>' );
		remove_filter( 'map_meta_cap', $deny, 10 );
		$this->assertIsArray( $kept, is_wp_error( $kept ) ? $kept->get_error_message() : '' );
		$this->assertSame( 'Featured text', get_post_meta( $id, '_wp_attachment_image_alt', true ), 'no right, no change' );
		$this->assertSame( array( $id ), array_column( $kept['report']['alt_kept'] ?? array(), 'id' ), wp_json_encode( $kept['report'] ) );

		$fresh    = 'https://old.example/wp-content/uploads/fresh.png';
		$rejected = $import( 'five', '<p>The menu is <a href="https://example.org/menu/">here</a>.</p><p><img src="' . $fresh . '" alt="Fresh"></p>' );
		$this->assertWPError( $rejected );
		$this->assertSame( array( Import::find( $fresh, 'attachment' ) ), $rejected->get_error_data()['media'] ?? null, wp_json_encode( $rejected->get_error_data() ) );
	}

	/**
	 * An img without src and data-src is no image found; report.unmapped names it as an image without an address.
	 */
	public function test_img_without_address(): void {
		$result = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => self::SOURCE,
				'post_type' => 'post',
				'title'     => 'Empty',
				'content'   => '<p>Text.</p><p><img /></p><p><img src="" alt="Nothing"></p>',
				'dry_run'   => true,
			)
		);
		$this->assertIsArray( $result );
		$this->assertSame( 0, $result['report']['images']['found'] );
		$images = array_values( wp_list_filter( $result['report']['unmapped'], array( 'kind' => 'image' ) ) );
		$this->assertCount( 2, $images, wp_json_encode( $result['report']['unmapped'] ) );
		$this->assertSame( array( 'img', 'img' ), array_column( $images, 'name' ) );
		$this->assertStringNotContainsString( 'not in the result', wp_json_encode( $images ) );
	}

	/**
	 * The input slug takes what WordPress stores, percent encoding included; without slug the post keeps the slug of its source.
	 */
	public function test_slug_with_percent_encoding(): void {
		$base = array(
			'post_type' => 'post',
			'title'     => 'Clean air',
			'content'   => '<p>Text.</p>',
			'status'    => 'publish',
		);
		$this->assertIsArray( wp_get_ability( Import::NAME )->execute( array( 'source' => 'https://old.example/news/clean-co%E2%82%82/' ) + $base ) );
		$this->assertSame( 'clean-co%e2%82%82', get_post_field( 'post_name', Import::find( 'https://old.example/news/clean-co%E2%82%82/' ) ), 'slug of the source' );
		$this->assertIsArray(
			wp_get_ability( Import::NAME )->execute(
				array(
					'source' => 'https://old.example/?p=5',
					'slug'   => 'cleaner-co%e2%82%82',
				) + $base
			)
		);
		$this->assertSame( 'cleaner-co%e2%82%82', get_post_field( 'post_name', Import::find( 'https://old.example/?p=5' ) ) );
		foreach ( array( 'Clean Air', 'co%zz', 'a/b' ) as $bad ) {
			$this->assertWPError(
				wp_get_ability( Import::NAME )->execute(
					array(
						'source' => 'https://old.example/bad/',
						'slug'   => $bad,
					) + $base
				),
				$bad
			);
		}
	}

	/**
	 * An ID just above the next free ID of the site gets a warning in report.id, also in the dry run: the images of the
	 * import and other writes may take it first. An ID below it does not.
	 */
	public function test_id_close_to_the_next_id_warns(): void {
		$last  = self::factory()->post->create();
		$input = array(
			'post_type' => 'post',
			'title'     => 'Near',
			'content'   => '<p>Text.</p><p><img src="https://old.example/wp-content/uploads/near.png" alt="The hall seen from the street"></p>',
			'dry_run'   => true,
		);
		$near  = wp_get_ability( Import::NAME )->execute(
			array(
				'source' => 'https://old.example/near/',
				'id'     => $last + 10,
			) + $input
		);
		$this->assertIsArray( $near );
		$this->assertTrue( $near['report']['id']['kept'] );
		$this->assertNotEmpty( $near['report']['id']['warning'] ?? '', wp_json_encode( $near['report']['id'] ) );
		$low = 1;
		while ( get_post( $low ) ) {
			++$low;
		}
		$free = wp_get_ability( Import::NAME )->execute(
			array(
				'source' => 'https://old.example/low/',
				'id'     => $low,
			) + $input
		);
		$this->assertTrue( $free['report']['id']['kept'] );
		$this->assertArrayNotHasKey( 'warning', $free['report']['id'] );

		// A database without information_schema (SQLite) still warns from the highest ID; without that, no warning.
		$broken = static fn( string $part ): callable => static fn( string $query ): string => str_contains( $query, $part ) ? 'SELECT nothing FROM no_such_table' : $query;
		$schema = $broken( 'information_schema' );
		add_filter( 'query', $schema );
		$sqlite = wp_get_ability( Import::NAME )->execute(
			array(
				'source' => 'https://old.example/near/',
				'id'     => $last + 10,
			) + $input
		);
		remove_filter( 'query', $schema );
		$this->assertNotEmpty( $sqlite['report']['id']['warning'] ?? '', wp_json_encode( $sqlite ) );
		$max = $broken( 'MAX(ID)' );
		add_filter( 'query', $max );
		$none = wp_get_ability( Import::NAME )->execute(
			array(
				'source' => 'https://old.example/low/',
				'id'     => 7,
			) + $input
		);
		remove_filter( 'query', $max );
		$this->assertArrayNotHasKey( 'warning', $none['report']['id'] ?? array(), wp_json_encode( $none ) );
	}

	/**
	 * Converts HTML as the dry run does and checks that the markup is well formed.
	 *
	 * @param string $html HTML of the source.
	 * @return array{0: string, 1: list<string>, 2: list<array<string, string>>} Markup, names of the blocks at the top level without core/, report.unmapped.
	 */
	private function converted( string $html ): array {
		$import = new Import( self::SOURCE, array( 'old.example' ), false, array(), true );
		$blocks = $import->convert( $html );
		$this->assertSame( $blocks, serialize_blocks( parse_blocks( $blocks ) ), 'well formed block markup' );
		$names = array_values( array_filter( array_column( parse_blocks( $blocks ), 'blockName' ) ) );
		return array( $blocks, array_map( static fn( string $name ): string => substr( $name, 5 ), $names ), $import->report()['unmapped'] );
	}

	/**
	 * An img element of the old site.
	 *
	 * @param string $name File name without extension.
	 */
	private static function img( string $name ): string {
		return '<img src="https://old.example/wp-content/uploads/' . $name . '.png" alt="The ' . $name . '">';
	}

	/**
	 * A heading holds no media: images and films in it follow it, and its words stay apart.
	 */
	public function test_media_in_a_heading_follow_it(): void {
		$film                          = '<iframe src="https://www.youtube.com/embed/abcdef12345"></iframe>';
		[ $blocks, $names, $unmapped ] = $this->converted( '<h2>Our<a href="https://partner.example/">' . self::img( 'hall' ) . '</a>hall ' . $film . '</h2><p>Text.</p><h3>' . self::img( 'door' ) . '</h3>' );
		$this->assertSame( array( 'heading', 'image', 'embed', 'paragraph', 'image' ), $names );
		$this->assertStringContainsString( '<h2 class="wp-block-heading">Our hall</h2>', $blocks );
		$this->assertStringContainsString( 'hall.png', $blocks );
		$this->assertStringContainsString( 'door.png', $blocks );
		$this->assertSame( array(), $unmapped );
	}

	/**
	 * Films stay at their place in a paragraph, a list, a table and on their own, each once; a frame of another service
	 * becomes a link, and what no block takes is in report.unmapped with its address.
	 */
	public function test_frames_outside_a_figure(): void {
		$film                          = static fn( int $n ): string => '<iframe width="560" height="315" src="https://www.youtube.com/embed/abcdef1234' . $n . '" allowfullscreen></iframe>';
		[ $blocks, $names, $unmapped ] = $this->converted( '<p>Before' . $film( 1 ) . 'after.</p>' . $film( 2 ) . '<p>' . $film( 3 ) . '</p><p>Low <strong>and' . $film( 4 ) . 'high</strong></p>' );
		$this->assertSame( array( 'paragraph', 'embed', 'paragraph', 'embed', 'embed', 'paragraph', 'embed', 'paragraph' ), $names );
		$this->assertStringContainsString( '<p>Before</p>', $blocks );
		$this->assertStringContainsString( '<p>after.</p>', $blocks );
		$this->assertStringContainsString( '<p>Low <strong>and</strong></p>', $blocks );
		$this->assertStringContainsString( '<p><strong>high</strong></p>', $blocks );
		$this->assertStringNotContainsString( '<iframe', $blocks );
		$this->assertSame( array(), $unmapped );

		[ $blocks, $names ] = $this->converted( '<ol><li>One ' . $film( 1 ) . '</li><li>Two<ul><li>Deep ' . $film( 2 ) . '</li></ul></li></ol><table><tr><td>Cell ' . $film( 3 ) . '<table><tr><td>Inner ' . $film( 4 ) . '</td></tr></table></td></tr></table>' );
		$this->assertSame( array( 'list', 'embed', 'list', 'embed', 'table', 'embed', 'embed' ), $names );
		foreach ( range( 1, 4 ) as $n ) {
			$this->assertSame( 1, substr_count( $blocks, '"url":"https://www.youtube.com/watch?v=abcdef1234' . $n ), 'film ' . $n );
		}

		[ $blocks, $names, $unmapped ] = $this->converted( '<p>The way <iframe src="https://maps.example/embed?x=1"></iframe></p><p>Listen <audio src="https://old.example/a.mp3"></audio> now</p><div id="player"><object><param name="movie" value="https://films.example/v/1"></object></div>' );
		$this->assertSame( array( 'paragraph', 'paragraph', 'paragraph' ), $names );
		$this->assertStringContainsString( '<p><a href="https://maps.example/embed?x=1">', $blocks, 'behind a link, as every other frame' );
		$this->assertStringContainsString( '<p>Listen now</p>', $blocks, 'what stays out does not split the text' );
		$this->assertSame( array( 'iframe', 'audio', 'object', 'div' ), array_column( $unmapped, 'name' ), wp_json_encode( $unmapped ) );
		$this->assertStringContainsString( 'https://old.example/a.mp3', $unmapped[1]['text'] );
		$this->assertStringContainsString( 'https://films.example/v/1', $unmapped[2]['text'] );

		[ , $names, $unmapped ] = $this->converted( '<figure>' . self::img( 'still' ) . $film( 5 ) . '</figure>' );
		$this->assertSame( array( 'image' ), $names );
		$this->assertSame( array( 'https://www.youtube.com/embed/abcdef12345' ), array_column( $unmapped, 'text' ), 'a second medium of a figure is named' );
	}

	/**
	 * A list right in a list, as old HTML writes it, belongs to the item before it; without one it stands on its own. Text
	 * and paragraphs between the items become items.
	 */
	public function test_lists_right_in_a_list(): void {
		[ $blocks, $names, $unmapped ] = $this->converted( '<ul><li>Bread</li><ul><li>Rye</li><ol><li>Sour</li></ol></ul><li>Rolls</li></ul>' );
		$this->assertSame( array( 'list' ), $names );
		$list = parse_blocks( $blocks )[0];
		$this->assertCount( 2, $list['innerBlocks'], 'Bread and Rolls' );
		$inner = $list['innerBlocks'][0]['innerBlocks'][0];
		$this->assertSame( array( 'core/list', 'core/list' ), array( $inner['blockName'], $inner['innerBlocks'][0]['innerBlocks'][0]['blockName'] ) );
		$this->assertStringContainsString( '<li>Rye<!-- wp:list {"ordered":true} --><ol class="wp-block-list"><!-- wp:list-item --><li>Sour</li>', $blocks );
		$this->assertSame( array(), $unmapped );

		[ $blocks, $names ] = $this->converted( '<ul><ul><li>First</li></ul><li>Second<ul><ul><li>Third</li></ul></ul></li></ul>' );
		$this->assertSame( array( 'list', 'list' ), $names );
		$this->assertStringContainsString( '<li>First</li>', $blocks );
		$this->assertStringContainsString( '<li>Third</li>', $blocks );
		$this->assertStringNotContainsString( '<li><', $blocks, 'no empty bullet' );

		[ $blocks, $names ] = $this->converted( '<ol><li>One ' . self::img( 'one' ) . '</li><ul><li>Tip ' . self::img( 'tip' ) . '</li></ul><p>Loose</p><li>Two</li></ol>' );
		$this->assertSame( array( 'list', 'image', 'list', 'image', 'list' ), $names );
		$this->assertStringContainsString( '<!-- wp:list {"ordered":true,"start":2} -->', $blocks );
		$this->assertStringContainsString( '<li>Loose</li>', $blocks );
	}

	/**
	 * The caption of a table stays, from the table itself and from its figure, with images in the cells too, and so does
	 * the caption of a film.
	 */
	public function test_captions_of_tables_and_films(): void {
		$rows = '<tr><td>Mon</td><td>9-17</td></tr>';
		$end  = '</table><figcaption class="wp-element-caption">%s</figcaption></figure><!-- /wp:table -->';
		$this->assertStringContainsString( sprintf( $end, 'Our <strong>hours</strong>' ), $this->converted( '<table><caption>Our <strong>hours</strong></caption>' . $rows . '</table>' )[0] );
		$this->assertStringContainsString( sprintf( $end, 'Hours' ), $this->converted( '<figure class="wp-block-table"><table>' . $rows . '</table><figcaption>Hours</figcaption></figure>' )[0] );
		$this->assertStringContainsString( sprintf( $end, 'Inside Outside' ), $this->converted( '<figure class="wp-block-table"><table><caption>Inside</caption>' . $rows . '</table><figcaption>Outside</figcaption></figure>' )[0] );

		[ $blocks, $names ] = $this->converted( '<figure class="wp-block-table"><table><tr><td>Oak ' . self::img( 'oak' ) . '</td><td>Elm ' . self::img( 'elm' ) . '</td></tr></table><figcaption>Woods</figcaption></figure>' );
		$this->assertSame( array( 'table', 'image', 'image' ), $names, 'images in the cells make it no image and no gallery' );
		$this->assertStringContainsString( '<td>Oak</td><td>Elm</td>', $blocks );
		$this->assertStringContainsString( sprintf( $end, 'Woods' ), $blocks );
		$this->assertSame( array( 'image', 'image' ), $this->converted( '<table><tr><td>' . self::img( 'oak' ) . '</td><td>' . self::img( 'elm' ) . '</td></tr></table>' )[1], 'no empty table is left of a grid of images' );

		$film = '<figure class="wp-block-embed"><div><iframe src="%s"></iframe></div><figcaption>The film</figcaption></figure>';
		$this->assertStringContainsString( '</div><figcaption class="wp-element-caption">The film</figcaption></figure><!-- /wp:embed -->', $this->converted( sprintf( $film, 'https://player.vimeo.com/video/123456' ) )[0] );
		$this->assertStringContainsString( '<p>The film</p>', $this->converted( sprintf( $film, 'https://films.example/1' ) )[0] );
	}

	/**
	 * A classic caption (.wp-caption-text, the shortcode caption) goes to the image right before it in every form themes
	 * and plugins write it; with text in between or without an image it stays text.
	 */
	public function test_captions_of_classic_images(): void {
		$img     = self::img( 'hall' );
		$caption = 'Our <em>hall</em>';
		$linked  = '<a href="https://partner.example/">' . $img . '</a>';
		foreach ( array(
			'<div id="attachment_5" class="wp-caption alignnone" style="width: 310px">' . $img . '<p id="caption-attachment-5" class="wp-caption-text">' . $caption . '</p></div>',
			'<div class="wp-caption">' . $linked . '<p class="wp-caption-text">' . $caption . '</p></div>',
			'<p>' . $linked . '<br><span class="wp-caption-text">' . $caption . '</span></p>',
			'<p><span class="wp-caption">' . $img . '<span class="wp-caption-text">' . $caption . '</span></span></p>',
			'<p>' . $img . '</p><p class="wp-caption-text">' . $caption . '</p>',
			'<figure class="wp-caption">' . $img . '<figcaption class="wp-caption-text">' . $caption . '</figcaption></figure>',
			'<div class="gallery"><dl class="gallery-item"><dt>' . $linked . '</dt><dd class="wp-caption-text gallery-caption">' . $caption . '</dd></dl></div>',
			'[caption id="attachment_5" align="alignnone" width="310"]' . $linked . ' ' . $caption . '[/caption]',
			'[caption id="attachment_5" caption="Our &lt;em&gt;hall&lt;/em&gt;"]' . $img . '[/caption]',
		) as $html ) {
			[ $blocks, $names ] = $this->converted( $html );
			$this->assertSame( array( 'image' ), $names, $html );
			$this->assertStringContainsString( '<figcaption class="wp-element-caption">' . $caption . '</figcaption></figure><!-- /wp:image -->', $blocks, $html );
		}

		[ $blocks, $names ] = $this->converted( '<p>Look: ' . $img . '<span class="wp-caption-text">First</span> and go on. ' . self::img( 'door' ) . '</p><p>Text</p><p class="wp-caption-text">Alone</p>' );
		$this->assertSame( array( 'paragraph', 'image', 'paragraph', 'image', 'paragraph', 'paragraph' ), $names );
		$this->assertStringContainsString( 'First</figcaption>', $blocks );
		$this->assertStringContainsString( '<p>Alone</p>', $blocks );
		$this->assertSame( array( 'list', 'image' ), $this->converted( '<ul><li>Item <div class="wp-caption">' . $img . '<p class="wp-caption-text">' . $caption . '</p></div></li></ul>' )[1] );
		$this->assertContains( '#caption-attachment-5', array_column( $this->converted( '<p>' . $img . '</p><p id="caption-attachment-5" class="wp-caption-text">Hall</p>' )[2], 'text' ), 'its anchor stays in the report' );

		// An image that does not load takes no words along: the report names its caption, in a figure and a gallery too.
		$import = new Import( self::SOURCE, array( 'old.example' ), false );
		$other  = '<img src="https://cdn.example/%d.png" alt="Hall">';
		$this->assertSame( '', $import->convert( '<p>' . sprintf( $other, 1 ) . '</p><p class="wp-caption-text">One</p><figure>' . sprintf( $other, 2 ) . sprintf( $other, 3 ) . '<figcaption>Two</figcaption></figure><figure>' . sprintf( $other, 4 ) . '<figcaption>Three</figcaption></figure><figure><video src="https://cdn.example/5.mp4"></video><figcaption>Four</figcaption></figure>' ) );
		$this->assertSame( array( 'One', 'Two', 'Three', 'Four' ), array_column( array_values( wp_list_filter( $import->report()['unmapped'], array( 'name' => 'figcaption' ) ) ), 'text' ) );
	}

	/**
	 * Images in the middle of a paragraph keep their place between the words; one that does not load leaves a space.
	 */
	public function test_images_in_the_middle_of_a_paragraph(): void {
		[ $blocks, $names, $unmapped ] = $this->converted( '<p>' . self::img( 'first' ) . 'Press the<a href="https://old.example/about/">green' . self::img( 'knob' ) . 'knob</a> and wait.<br>' . self::img( 'last' ) . '&nbsp;</p>' );
		$this->assertSame( array( 'image', 'paragraph', 'image', 'paragraph', 'image' ), $names );
		$this->assertStringContainsString( '<p>Press the<a href="/about/">green</a></p>', $blocks );
		$this->assertStringContainsString( '<p><a href="/about/">knob</a> and wait.</p>', $blocks );
		$this->assertLessThan( strpos( $blocks, 'knob.png' ), strpos( $blocks, 'first.png' ) );
		$this->assertLessThan( strpos( $blocks, 'last.png' ), strpos( $blocks, 'knob.png' ) );
		$this->assertSame( array(), $unmapped );
		$this->assertStringContainsString( '<p>One two</p>', $this->converted( '<p>One<img>two</p>' )[0] );
		$this->assertSame( array( 'paragraph' ), $this->converted( '<p>One <a name="part"></a><acronym>two</acronym> three</p>' )[1], 'only media split a paragraph' );
	}

	/**
	 * The whole import of old HTML with media in every text: every image is placed once, nothing is lost in silence, and
	 * the write passes the checks.
	 */
	public function test_import_of_old_html_loses_nothing(): void {
		$result = wp_get_ability( Import::NAME )->execute(
			array(
				'source'    => 'https://old.example/guides/old/',
				'post_type' => 'post',
				'title'     => 'Old guide',
				'content'   => '<p>Start' . self::img( 'a' ) . 'here.</p><h2>Part ' . self::img( 'b' ) . '</h2><p>Text.</p><ul><li>One</li><ul><li>Deep ' . self::img( 'c' ) . '</li></ul></ul>'
					. '<table><caption>Hours ' . self::img( 'd' ) . '</caption><tr><td>Mon ' . self::img( 'e' ) . '</td></tr></table><figure>' . self::img( 'f' ) . '<figcaption>Note ' . self::img( 'g' ) . '</figcaption></figure>'
					. '<div class="wp-caption">' . self::img( 'h' ) . '<p class="wp-caption-text">Classic</p></div>',
				'status'    => 'publish',
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() . wp_json_encode( $result->get_error_data() ) : '' );
		$this->assertSame( array( 8, 8 ), array_values( $result['report']['images'] ) );
		$this->assertSame( array(), $result['report']['unmapped'] );
		$this->assertCount( 8, array_unique( $this->requests ) );
	}
}
