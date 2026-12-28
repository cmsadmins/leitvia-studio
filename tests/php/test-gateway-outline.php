<?php
/**
 * Page outline and single blocks for agents.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Block_Ids;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Outline;

/**
 * Abilities leitvia/get-page-outline and leitvia/get-block: tree, references, path IDs, rejections, budget.
 */
class Test_Gateway_Outline extends WP_UnitTestCase {

	/**
	 * Most milliseconds an outline of 500 blocks may take.
	 */
	private const MAX_MS = 200;

	/**
	 * Most bytes of memory an outline of 500 blocks may take.
	 */
	private const MAX_BYTES = 8 * MB_IN_BYTES;

	/**
	 * Agent user and the abilities handed to core.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		wp_get_abilities();
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	/**
	 * A page, optionally saved without the ID filter as older content would be.
	 *
	 * @param string $content Content.
	 * @param bool   $ids     Whether the save assigns IDs.
	 * @param array  $args    Further post fields.
	 */
	private function page( string $content, bool $ids = true, array $args = array() ): int {
		if ( ! $ids ) {
			remove_filter( 'wp_insert_post_data', array( Block_Ids::class, 'on_save' ), 20 );
		}
		$id = self::factory()->post->create(
			$args + array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Outline',
				'post_content' => $content,
			)
		);
		add_filter( 'wp_insert_post_data', array( Block_Ids::class, 'on_save' ), 20, 2 );
		return $id;
	}

	/**
	 * Runs an ability.
	 *
	 * @param string               $name  Ability name.
	 * @param array<string, mixed> $input Input.
	 * @return mixed
	 */
	private static function ability( string $name, array $input ) {
		return wp_get_ability( $name )->execute( $input );
	}

	/**
	 * Document fields and per block id, name, pattern, text, bytes, hash and children; references stay references.
	 */
	public function test_outline(): void {
		$long    = str_repeat( 'Lorem ipsum ', 20 );
		$content = '<!-- wp:group {"metadata":{"leitviaId":"grp00001","patternName":"leitvia/hero"}} --><div class="wp-block-group"><!-- wp:paragraph {"metadata":{"leitviaId":"par00001"}} --><p><strong>Bold</strong> &amp; ' . $long . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->'
			. "\n\n" . '<!-- wp:block {"ref":42,"metadata":{"leitviaId":"ref00001"}} /-->'
			. "\n\n" . '<!-- wp:pattern {"slug":"leitvia/cta","metadata":{"leitviaId":"pat00001"}} /-->'
			. "\n\n" . '<!-- wp:template-part {"slug":"footer","metadata":{"leitviaId":"tpl00001"}} /-->';
		$page    = $this->page( $content );
		update_post_meta( $page, '_leitvia_page_kind', 'contact' );
		update_post_meta( $page, '_wp_page_template', 'page-wide' );

		$outline = self::ability( 'leitvia/get-page-outline', array( 'post' => $page ) );
		$this->assertSame( Hashes::document( $page ), $outline['hash'] );
		$this->assertSame( array( $page, 'Outline', 'publish', 'page-wide', 'contact' ), array( $outline['id'], $outline['title'], $outline['status'], $outline['template'], $outline['kind'] ) );
		$this->assertSame( array( 'grp00001', 'ref00001', 'pat00001', 'tpl00001' ), array_column( $outline['blocks'], 'id' ) );
		$this->assertSame( array( 'pattern:leitvia/hero', 'block:42', 'pattern:leitvia/cta', null ), array_column( $outline['blocks'], 'pattern' ) );
		$this->assertSame( get_stylesheet() . '//footer', $outline['blocks'][3]['ref'] );
		$this->assertSame( array(), $outline['blocks'][1]['children'], 'synced pattern not inline' );

		$paragraph = $outline['blocks'][0]['children'][0];
		$block     = parse_blocks( get_post_field( 'post_content', $page, 'raw' ) )[0]['innerBlocks'][0];
		$this->assertSame( 'par00001', $paragraph['id'] );
		$this->assertTrue( $paragraph['id_stable'] );
		$this->assertSame( 'core/paragraph', $paragraph['name'] );
		$this->assertSame( mb_substr( 'Bold & ' . trim( $long ), 0, 80 ), $paragraph['text'] );
		$this->assertSame( substr( hash( 'sha256', 'Bold & ' . trim( $long ) ), 0, 16 ), $paragraph['text_hash'], 'a cut text carries the hash of the whole text' );
		$this->assertTrue( $paragraph['text_truncated'], 'a cut text says so' );
		$this->assertSame( mb_strlen( 'Bold & ' . trim( $long ) ), $paragraph['text_length'] );
		$this->assertSame( strlen( serialize_block( $block ) ), $paragraph['bytes'] );
		$this->assertSame( Hashes::block( $block ), $paragraph['hash'] );
		$this->assertSame( array(), $paragraph['children'] );
	}

	/**
	 * A block with links lists their targets, its own only: the url of a navigation link and every href of its markup,
	 * sample links to "#" included. Blocks without links have no key links.
	 */
	public function test_outline_links(): void {
		$content = '<!-- wp:navigation --><!-- wp:navigation-link {"label":"Imprint","url":"#","kind":"custom"} /--><!-- wp:navigation-link {"label":"About","url":"https://example.org/about/","kind":"custom"} /--><!-- /wp:navigation -->'
			. '<!-- wp:paragraph --><p>Write to <a href="mailto:hello@example.org">hello@example.org</a> or <a href="/contact/">use the form</a>.</p><!-- /wp:paragraph -->'
			. '<!-- wp:paragraph --><p>No link.</p><!-- /wp:paragraph -->';
		$outline = self::ability( 'leitvia/get-page-outline', array( 'post' => $this->page( $content, false ) ) );
		$this->assertSame( array( 'Imprint', 'About' ), array_column( $outline['blocks'][0]['children'], 'text' ), 'a menu entry shows its label' );
		$this->assertArrayNotHasKey( 'links', $outline['blocks'][0] );
		$this->assertSame( array( '#' ), $outline['blocks'][0]['children'][0]['links'] );
		$this->assertSame( array( 'https://example.org/about/' ), $outline['blocks'][0]['children'][1]['links'] );
		$this->assertSame( array( 'mailto:hello@example.org', '/contact/' ), $outline['blocks'][1]['links'] );
		$this->assertArrayNotHasKey( 'links', $outline['blocks'][2] );
		$this->assertArrayNotHasKey( 'text_hash', $outline['blocks'][2], 'a text that is not cut has no hash' );
		$this->assertArrayNotHasKey( 'text_truncated', $outline['blocks'][2] );
	}

	/**
	 * The text of a block is the one the page shows: a shortcode such as a bound price resolved, non-breaking spaces
	 * kept. A shortcode block keeps its shortcode, so an agent sees which one it is. A line break reads as a space.
	 */
	public function test_outline_text_as_shown(): void {
		add_shortcode( 'leitvia_test_price', static fn(): string => "<strong>149\u{00A0}€</strong>" );
		$content = '<!-- wp:paragraph --><p>Setup once for ab&nbsp;[leitvia_test_price]  only.</p><!-- /wp:paragraph -->'
			. '<!-- wp:shortcode -->[leitvia_test_price]<!-- /wp:shortcode -->'
			. '<!-- wp:paragraph --><p>Tip: one line.<br>Always two.</p><!-- /wp:paragraph -->';
		$outline = self::ability( 'leitvia/get-page-outline', array( 'post' => $this->page( $content, false ) ) );
		remove_shortcode( 'leitvia_test_price' );
		$this->assertSame( "Setup once for ab\u{00A0}149\u{00A0}€ only.", $outline['blocks'][0]['text'] );
		$this->assertSame( '[leitvia_test_price]', $outline['blocks'][1]['text'] );
		$this->assertSame( 'Tip: one line. Always two.', $outline['blocks'][2]['text'] );
	}

	/**
	 * Image and cover blocks name their image: attachment ID from the attributes, else from wp-image-<id>, alt text or
	 * null without alt attribute, and the decorative mark of Leitvia or of core (isDecorative). A cover without an image and other blocks have no key image.
	 */
	public function test_outline_images(): void {
		$loaf    = self::factory()->attachment->create_object( 'loaf.png', 0, array( 'post_mime_type' => 'image/png' ) );
		$content = '<!-- wp:image {"id":' . $loaf . '} --><figure class="wp-block-image"><img src="/loaf.png" alt="A loaf" class="wp-image-' . $loaf . '"/></figure><!-- /wp:image -->'
			. '<!-- wp:image {"metadata":{"leitviaDecorative":true}} --><figure class="wp-block-image"><img src="/a.png" alt="" class="wp-image-' . $loaf . '"/></figure><!-- /wp:image -->'
			. '<!-- wp:image {"isDecorative":true} --><figure class="wp-block-image"><img src="/a.png" alt="" class="wp-image-' . $loaf . '" role="none"/></figure><!-- /wp:image -->'
			. '<!-- wp:image --><figure class="wp-block-image"><img src="https://elsewhere.example/b.png"/></figure><!-- /wp:image -->'
			. '<!-- wp:cover {"url":"/loaf.png","id":' . $loaf . '} --><div class="wp-block-cover"><img class="wp-block-cover__image-background wp-image-' . $loaf . '" alt="Bakery" src="/loaf.png" data-object-fit="cover"/><div class="wp-block-cover__inner-container"><!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph --></div></div><!-- /wp:cover -->'
			. '<!-- wp:cover {"customOverlayColor":"#000"} --><div class="wp-block-cover"><span aria-hidden="true" class="wp-block-cover__background"></span><div class="wp-block-cover__inner-container"></div></div><!-- /wp:cover -->'
			. '<!-- wp:paragraph --><p>No image.</p><!-- /wp:paragraph -->';
		$outline = self::ability( 'leitvia/get-page-outline', array( 'post' => $this->page( $content, false ) ) );
		$images  = array_map( static fn( array $node ) => $node['image'] ?? null, $outline['blocks'] );
		$this->assertSame(
			array(
				array(
					'id'         => $loaf,
					'alt'        => 'A loaf',
					'decorative' => false,
				),
				array(
					'id'         => $loaf,
					'alt'        => '',
					'decorative' => true,
				),
				array(
					'id'         => $loaf,
					'alt'        => '',
					'decorative' => true,
				),
				array(
					'id'         => 0,
					'alt'        => null,
					'decorative' => false,
				),
				array(
					'id'         => $loaf,
					'alt'        => 'Bakery',
					'decorative' => false,
				),
				null,
				null,
			),
			$images
		);
	}

	/**
	 * Detail slots gives one line per block in place of the tree, with the pattern, the template part and the ID of the
	 * image where the block has them; the head with the document hash stays, also with posts.
	 */
	public function test_outline_slots(): void {
		$loaf    = self::factory()->attachment->create_object( 'loaf.png', 0, array( 'post_mime_type' => 'image/png' ) );
		$content = '<!-- wp:group {"metadata":{"patternName":"leitvia/hero"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Read <a href="/more/">more</a></p><!-- /wp:paragraph --></div><!-- /wp:group -->'
			. '<!-- wp:image {"id":' . $loaf . '} --><figure class="wp-block-image"><img src="/loaf.png" alt="A loaf"/></figure><!-- /wp:image -->'
			. '<!-- wp:image --><figure class="wp-block-image"><img src="https://elsewhere.example/b.png" alt="Far"/></figure><!-- /wp:image -->'
			. '<!-- wp:template-part {"slug":"footer","theme":"leitvia"} /-->';
		$page    = $this->page( $content, false );
		$slots   = self::ability(
			'leitvia/get-page-outline',
			array(
				'post'   => $page,
				'detail' => 'slots',
			)
		);
		$this->assertArrayNotHasKey( 'blocks', $slots );
		$this->assertSame( array( $page, Hashes::document( $page ) ), array( $slots['id'], $slots['hash'] ) );
		$this->assertSame(
			array(
				'p:0 group [pattern:leitvia/hero]',
				'  p:0.0 paragraph: Read more -> /more/',
				'p:1 image [img ' . $loaf . ' alt=A loaf]',
				'p:2 image [img alt=Far]',
				'p:3 template-part [part:leitvia//footer]',
			),
			$slots['slots']
		);
		$several = self::ability(
			'leitvia/get-page-outline',
			array(
				'posts'  => array( $page ),
				'detail' => 'slots',
			)
		);
		$this->assertSame( $slots['slots'], $several['items'][0]['slots'] );
	}

	/**
	 * Older content without IDs gets path IDs, marked unstable; reading never writes them.
	 */
	public function test_path_ids_without_writing(): void {
		$content = "<!-- wp:group -->\n<div class=\"wp-block-group\"><!-- wp:paragraph -->\n<p>A</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>B</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:group -->\n\n<!-- wp:separator /-->";
		$page    = $this->page( $content, false );
		$outline = self::ability( 'leitvia/get-page-outline', array( 'post' => $page ) );
		$this->assertSame( array( 'p:0', 'p:1' ), array_column( $outline['blocks'], 'id' ) );
		$this->assertSame( array( 'p:0.0', 'p:0.1' ), array_column( $outline['blocks'][0]['children'], 'id' ) );
		$this->assertFalse( $outline['blocks'][0]['id_stable'] );
		$block = self::ability(
			'leitvia/get-block',
			array(
				'post'  => $page,
				'block' => 'p:0.1',
			)
		);
		$this->assertSame( "\n<p>B</p>\n", $block['inner_html'] );
		$this->assertFalse( $block['id_stable'] );
		$this->assertSame( $content, get_post_field( 'post_content', $page, 'raw' ) );
	}

	/**
	 * Ability get-block returns attributes, own markup, markup with children, hash and children; an unknown ID points to
	 * the outline.
	 */
	public function test_get_block(): void {
		$page  = $this->page( '<!-- wp:group {"metadata":{"leitviaId":"grp00001"},"align":"wide"} --><div class="wp-block-group alignwide"><!-- wp:paragraph {"metadata":{"leitviaId":"par00001"}} --><p>Hi</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
		$block = self::ability(
			'leitvia/get-block',
			array(
				'post'  => $page,
				'block' => 'grp00001',
			)
		);
		$this->assertSame( 'core/group', $block['name'] );
		$this->assertSame( 'wide', $block['attributes']->align );
		$this->assertSame( '<div class="wp-block-group alignwide"></div>', $block['inner_html'] );
		$this->assertSame( get_post_field( 'post_content', $page, 'raw' ), $block['markup'], 'the whole block with its children' );
		$this->assertSame( Hashes::block( parse_blocks( get_post_field( 'post_content', $page, 'raw' ) )[0] ), $block['hash'] );
		$this->assertSame( array( 'par00001' ), $block['children'] );
		$this->assertSame( array(), $block['attachments'] );
		$this->assertSame( Hashes::document( $page ), $block['document_hash'] );

		$missing = self::ability(
			'leitvia/get-block',
			array(
				'post'  => $page,
				'block' => 'zzzzzzzz',
			)
		);
		$this->assertWPError( $missing );
		$this->assertSame( 'leitvia_not_found', $missing->get_error_code() );
		$this->assertSame( 'leitvia/get-page-outline', $missing->get_error_data()['next_ability'] );
		$this->assertSame( 404, $missing->get_error_data()['status'] );
	}

	/**
	 * A Custom HTML block as a person with unfiltered_html stores it (HTML comment, script, shortcode, iframe) comes back
	 * whole in get-block, by leitviaId and by path; an empty one is a rejection, not an empty result.
	 */
	public function test_get_block_custom_html(): void {
		$html    = "\n<!-- Map of the region -->\n<div class=\"map\">[karte id=\"5\" zoom=\"7\"]</div>\n<script>window.mapConfig = { zoom: 7, a: \"<b>\" };</script>\n<iframe src=\"https://maps.example/embed?q=1&amp;z=7\" title=\"Map\"></iframe>\n";
		$content = '<!-- wp:paragraph {"metadata":{"leitviaId":"par00002"}} --><p>Intro</p><!-- /wp:paragraph -->' . "\n\n" . '<!-- wp:html {"metadata":{"leitviaId":"htm00001"}} -->' . $html . '<!-- /wp:html -->' . "\n\n" . '<!-- wp:html -->' . "\n" . '<!-- /wp:html -->';
		$page    = $this->page( 'Placeholder' );
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $page ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Content written as by a user with unfiltered_html.
		clean_post_cache( $page );
		foreach ( array( 'htm00001', 'p:1' ) as $id ) {
			$block = self::ability(
				'leitvia/get-block',
				array(
					'post'  => $page,
					'block' => $id,
				)
			);
			$this->assertIsArray( $block, $id );
			$this->assertSame( 'core/html', $block['name'], $id );
			$this->assertSame( $html, $block['inner_html'], $id );
			$this->assertSame( '<!-- wp:html {"metadata":{"leitviaId":"htm00001"}} -->' . $html . '<!-- /wp:html -->', $block['markup'], $id );
		}
		$empty = self::ability(
			'leitvia/get-block',
			array(
				'post'  => $page,
				'block' => 'p:2',
			)
		);
		$this->assertWPError( $empty );
		$this->assertSame( 'leitvia_empty_block', $empty->get_error_code() );
		$this->assertSame( 'leitvia/get-page-outline', $empty->get_error_data()['next_ability'] );
	}

	/**
	 * Classic content is one block core/freeform in get-block as in the outline; get-block names the attachments of its
	 * images by URL or by the class wp-image-<id>, and leaves out foreign images and classes of non-attachments.
	 */
	public function test_get_block_classic_content(): void {
		$loaf    = self::factory()->attachment->create_object( 'loaf.png', 0, array( 'post_mime_type' => 'image/png' ) );
		$oven    = self::factory()->attachment->create_object( 'oven.png', 0, array( 'post_mime_type' => 'image/png' ) );
		$other   = self::factory()->post->create();
		$by_url  = wp_get_attachment_url( $loaf );
		$sized   = str_replace( 'oven.png', 'oven-1024x683.png', wp_get_attachment_url( $oven ) );
		$content = "Before.\n\n<img src=\"{$by_url}\" alt=\"\" />\n\n[caption id=\"attachment_{$oven}\"]<img class=\"size-large wp-image-{$oven}\" src=\"{$sized}\" alt=\"\" /> Oven[/caption]\n\n<img src=\"https://elsewhere.example/a.png\" alt=\"\" />\n\n<img class=\"wp-image-{$other}\" src=\"/b.png\" alt=\"\" />";
		$page    = $this->page( $content );
		$outline = self::ability( 'leitvia/get-page-outline', array( 'post' => $page ) );
		$block   = self::ability(
			'leitvia/get-block',
			array(
				'post'  => $page,
				'block' => 'p:0',
			)
		);
		$this->assertSame( 'core/freeform', $outline['blocks'][0]['name'] );
		$this->assertSame( 'core/freeform', $block['name'] );
		// As stored: KSES of WordPress 7.2 sorts the attributes and drops the slash of <img />.
		$content = (string) get_post_field( 'post_content', $page, 'raw' );
		$this->assertSame( $content, $block['inner_html'] );
		$this->assertSame( $content, $block['markup'] );
		$this->assertSame(
			array(
				array(
					'id'  => $loaf,
					'url' => $by_url,
				),
				array(
					'id'  => $oven,
					'url' => $sized,
				),
			),
			$block['attachments']
		);
	}

	/**
	 * Private, missing and out-of-scope posts are rejected alike; a password alone keeps out no one who may edit the post.
	 */
	public function test_out_of_scope(): void {
		$content = '<!-- wp:paragraph --><p>Secret</p><!-- /wp:paragraph -->';
		register_post_type( 'lv_other' );
		$posts = array(
			'private' => $this->page( $content, true, array( 'post_status' => 'private' ) ),
			'type'    => $this->page( $content, true, array( 'post_type' => 'lv_other' ) ),
			'missing' => 999999,
		);
		foreach ( $posts as $case => $post ) {
			$inputs = array(
				'leitvia/get-page-outline' => array( 'post' => $post ),
				'leitvia/get-block'        => array(
					'post'  => $post,
					'block' => 'p:0',
				),
			);
			foreach ( $inputs as $ability => $input ) {
				$result = self::ability( $ability, $input );
				$this->assertWPError( $result, "{$case} {$ability}" );
				$this->assertSame( 'leitvia_out_of_scope', $result->get_error_code(), "{$case} {$ability}" );
			}
		}
		unregister_post_type( 'lv_other' );
	}

	/**
	 * 500 blocks stay inside the time and memory budget.
	 */
	public function test_budget(): void {
		$content = '';
		for ( $i = 0; $i < 100; $i++ ) {
			$content .= "<!-- wp:group -->\n<div class=\"wp-block-group\"><!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Section {$i}</h2>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>" . str_repeat( 'Some text for the section. ', 8 ) . "</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:columns -->\n<div class=\"wp-block-columns\"><!-- wp:column -->\n<div class=\"wp-block-column\"></div>\n<!-- /wp:column --></div>\n<!-- /wp:columns --></div>\n<!-- /wp:group -->\n\n";
		}
		$page = $this->page( $content );
		$this->assertCount( 500, self::ids( get_post_field( 'post_content', $page, 'raw' ) ) );
		clean_post_cache( $page );
		memory_reset_peak_usage();
		$memory  = memory_get_usage();
		$start   = hrtime( true );
		$outline = Outline::page( $page );
		$ms      = ( hrtime( true ) - $start ) / 1e6;
		$bytes   = memory_get_peak_usage() - $memory;
		$this->assertCount( 100, $outline['blocks'] );
		$this->assertLessThan( self::MAX_MS, $ms, "{$ms} ms" );
		$this->assertLessThan( self::MAX_BYTES, $bytes, "{$bytes} bytes" );
	}

	/**
	 * IDs in a content.
	 *
	 * @param string $content Block markup.
	 * @return list<string>
	 */
	private static function ids( string $content ): array {
		preg_match_all( '/"leitviaId":"[0-9a-z]{8}"/', $content, $found );
		return $found[0];
	}
}
