<?php
/**
 * Topic clusters, llms.txt, AI crawlers, redirects and the rating of the organization.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Admin\Settings;
use LeitviaStudio\Gateway\Composition;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\News\Schema;
use LeitviaStudio\Organization\Organization;
use LeitviaStudio\Seo\Category_Base;
use LeitviaStudio\Seo\Cluster;
use LeitviaStudio\Seo\Llms;
use LeitviaStudio\Seo\Redirects;

/**
 * Seo\Cluster, Seo\Llms, Seo\Redirects, the abilities set-page-structure, set-redirects and set-llms, the rating of
 * set-organization and the star check of update-seo, compose-page on an existing page.
 */
class Test_Seo_Cluster extends WP_UnitTestCase {

	/**
	 * Agent user at full autonomy and the abilities handed to core.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		_register_theme_block_patterns();
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
		// Full autonomy, settings and organization data included, so every write goes live.
		update_option(
			Gateway::OPTION,
			array(
				'profile'   => 'full',
				'overrides' => array(
					'areas' => array(
						'content'   => 'autonomous',
						'structure' => 'autonomous',
					),
					'kinds' => Gateway::KINDS,
				),
			) + Gateway::DEFAULTS
		);
		update_option( 'blog_public', '1' );
		update_option( 'blogname', 'Bike Shop' );
		self::unregister();
		wp_get_abilities();
		leitvia_studio()->reset_for_tests();
		do_action( 'wp_abilities_api_categories_init' );
		do_action( 'wp_abilities_api_init' );
	}

	/**
	 * Removes the abilities.
	 */
	public function tear_down(): void {
		self::unregister();
		parent::tear_down();
		leitvia_studio()->reset_for_tests();
	}

	/**
	 * Unregisters the abilities of Leitvia and the category.
	 */
	private static function unregister(): void {
		foreach ( wp_get_abilities() as $ability ) {
			if ( 'leitvia' === $ability->get_category() ) {
				wp_unregister_ability( $ability->get_name() );
			}
		}
		if ( wp_has_ability_category( 'leitvia' ) ) {
			wp_unregister_ability_category( 'leitvia' );
		}
	}

	/**
	 * A published page.
	 *
	 * @param string $title Title.
	 */
	private function page( string $title ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_excerpt' => $title . ' for small companies.',
			)
		);
	}

	/**
	 * Runs set-page-structure with the hash of the page.
	 *
	 * @param int                  $post  Page.
	 * @param array<string, mixed> $input Input.
	 * @return mixed
	 */
	private static function structure( int $post, array $input ) {
		return wp_get_ability( 'leitvia/set-page-structure' )->execute(
			$input + array(
				'post'      => $post,
				'base_hash' => \LeitviaStudio\Gateway\Hashes::document( $post ),
			)
		);
	}

	/**
	 * A page names its hub and its service through the ability; the breadcrumbs and the BreadcrumbList show Home, the
	 * hub and the page, the Service carries an Offer with a net price. A loop and an unknown frame are refused, and the
	 * change rolls back.
	 */
	public function test_hub_breadcrumbs_and_service(): void {
		$hub  = $this->page( 'Care' );
		$page = $this->page( 'Website care' );
		$done = self::structure(
			$page,
			array(
				'frame'   => 'service',
				'hub'     => $hub,
				'service' => array(
					'name'  => 'Website care',
					'price' => 29,
					'unit'  => 'per month',
				),
			)
		);
		$this->assertSame( 'live', $done['mode'], wp_json_encode( $done ) );
		$this->assertSame( array( $hub ), Cluster::hubs( $page ) );
		$this->assertSame( 'service', get_post_meta( $page, Composition::FRAME_META, true ) );
		$this->assert_rejected( 'hub', self::structure( $hub, array( 'hub' => $page ) ) );
		$this->assert_rejected( 'frame', self::structure( $page, array( 'frame' => 'no-such-frame' ) ) );

		$this->go_to( get_permalink( $page ) );
		$items = Cluster::breadcrumbs(
			array(
				array(
					'label' => 'Home',
					'url'   => home_url( '/' ),
				),
				array( 'label' => 'Website care' ),
			)
		);
		$this->assertSame( array( 'Home', 'Care', 'Website care' ), array_column( $items, 'label' ) );
		$graph = Schema::current()['@graph'];
		$types = array_column( $graph, '@type' );
		$this->assertSame( array( 'BreadcrumbList', 'Service', 'WebPage', 'WebSite' ), $types );
		$this->assertSame( get_permalink( $page ) . '#service', $graph[1]['@id'] );
		$this->assertSame( array( 'Bike Shop', 'Care', 'Website care' ), array_column( $graph[0]['itemListElement'], 'name' ) );
		$offer = $graph[1]['offers'];
		$this->assertSame( array( 29.0, 'EUR', false, 'per month' ), array( $offer['price'], $offer['priceCurrency'], $offer['priceSpecification']['valueAddedTaxIncluded'], $offer['priceSpecification']['unitText'] ) );

		$this->assertSame( 'rolled_back', wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $done['package'] ) )['state'] );
		$this->assertSame( array(), Cluster::hubs( $page ) );
		$this->assertNull( Cluster::service( $page ) );
	}

	/**
	 * A service with packages prints one Offer per package in an AggregateOffer with the lowest and highest price; a
	 * range prints an AggregateOffer; a range that ends below its start is refused.
	 */
	public function test_service_with_packages_and_range(): void {
		$page = $this->page( 'Care' );
		$done = self::structure(
			$page,
			array(
				'service' => array(
					'name'   => 'Website care',
					'unit'   => 'per month',
					'offers' => array(
						array(
							'name'  => 'Small',
							'price' => 29,
						),
						array(
							'name'        => 'Large',
							'price'       => 149,
							'description' => 'With weekly backups.',
							'unit'        => 'per month, billed yearly',
						),
					),
				),
			)
		);
		$this->assertSame( 'live', $done['mode'], wp_json_encode( $done ) );
		$this->assertSame( 29.0, Cluster::service( $page )['price'], 'the lowest package is the price from' );
		$node = Cluster::service_node( get_post( $page ), array( '@id' => 'org' ) );
		$this->assertSame( array( 'AggregateOffer', 29.0, 149.0, 2 ), array( $node['offers']['@type'], $node['offers']['lowPrice'], $node['offers']['highPrice'], $node['offers']['offerCount'] ) );
		$this->assertSame( array( 'Small', 'Large' ), array_column( $node['offers']['offers'], 'name' ) );
		$this->assertSame( 'per month', $node['offers']['offers'][0]['priceSpecification']['unitText'] );
		$this->assertSame( 'per month, billed yearly', $node['offers']['offers'][1]['priceSpecification']['unitText'] );

		$range = self::structure(
			$page,
			array(
				'service' => array(
					'name'      => 'Website care',
					'price'     => 89,
					'max_price' => 149,
				),
			)
		);
		$this->assertSame( 'live', $range['mode'], wp_json_encode( $range ) );
		$node = Cluster::service_node( get_post( $page ), array( '@id' => 'org' ) );
		$this->assertSame( array( 'AggregateOffer', 89.0, 149.0 ), array( $node['offers']['@type'], $node['offers']['lowPrice'], $node['offers']['highPrice'] ) );

		// A package with a range carries it in its price specification, highPrice is the top of every range.
		$ranges = self::structure(
			$page,
			array(
				'service' => array(
					'name'   => 'Website care',
					'offers' => array(
						array(
							'name'      => 'Small',
							'price'     => 29,
							'max_price' => 59,
						),
						array(
							'name'      => 'Large',
							'price'     => 149,
							'max_price' => 490,
						),
					),
				),
			)
		);
		$this->assertSame( 'live', $ranges['mode'], wp_json_encode( $ranges ) );
		$node = Cluster::service_node( get_post( $page ), array( '@id' => 'org' ) );
		$this->assertSame( array( 29.0, 490.0 ), array( $node['offers']['lowPrice'], $node['offers']['highPrice'] ) );
		$this->assertSame( array( 29.0, 59.0 ), array( $node['offers']['offers'][0]['priceSpecification']['minPrice'], $node['offers']['offers'][0]['priceSpecification']['maxPrice'] ) );
		$single = self::structure(
			$page,
			array(
				'service' => array(
					'name'      => 'Website care',
					'max_price' => 990,
					'offers'    => array(
						array(
							'name'  => 'Project',
							'price' => 490,
						),
					),
				),
			)
		);
		$this->assertSame( 'live', $single['mode'], wp_json_encode( $single ) );
		$node = Cluster::service_node( get_post( $page ), array( '@id' => 'org' ) );
		$this->assertSame( array( 490.0, 990.0, 1 ), array( $node['offers']['lowPrice'], $node['offers']['highPrice'], $node['offers']['offerCount'] ), 'max_price of the service counts with one package' );
		$this->assert_rejected(
			'service',
			self::structure(
				$page,
				array(
					'service' => array(
						'name'   => 'Website care',
						'offers' => array(
							array(
								'name'      => 'Small',
								'price'     => 59,
								'max_price' => 29,
							),
						),
					),
				)
			)
		);
		$this->assert_rejected(
			'service',
			self::structure(
				$page,
				array(
					'service' => array(
						'name'      => 'Website care',
						'price'     => 149,
						'max_price' => 89,
					),
				)
			)
		);
	}

	/**
	 * A page below an overview page that names another hub shows the hub, and the hub of the hub, not its parent:
	 * Home, hub of the hub, hub, page; a page without a hub keeps its parents.
	 */
	public function test_hub_wins_over_parent(): void {
		$overview = $this->page( 'Overview' );
		$top      = $this->page( 'Services' );
		$hub      = $this->page( 'Care' );
		$page     = $this->page( 'Website care' );
		$plain    = $this->page( 'Imprint' );
		wp_update_post(
			array(
				'ID'          => $page,
				'post_parent' => $overview,
			)
		);
		wp_update_post(
			array(
				'ID'          => $plain,
				'post_parent' => $overview,
			)
		);
		update_post_meta( $page, Cluster::HUB_META, $hub );
		update_post_meta( $hub, Cluster::HUB_META, $top );
		$this->assertSame( array( $top, $hub ), Cluster::hubs( $page ) );
		$this->assertSame( array(), Cluster::hubs( $plain ) );

		$this->go_to( get_permalink( $page ) );
		$core = array(
			array(
				'label' => 'Home',
				'url'   => home_url( '/' ),
			),
			array(
				'label' => 'Overview',
				'url'   => get_permalink( $overview ),
			),
			array( 'label' => 'Website care' ),
		);
		$this->assertSame( array( 'Home', 'Services', 'Care', 'Website care' ), array_column( Cluster::breadcrumbs( $core ), 'label' ) );
		$this->assertSame( array( 'Bike Shop', 'Services', 'Care', 'Website care' ), array_column( Cluster::trail( get_post( $page ) )['itemListElement'], 'name' ) );
		$this->assertSame( array( 'Bike Shop', 'Overview', 'Imprint' ), array_column( Cluster::trail( get_post( $plain ) )['itemListElement'], 'name' ) );
	}

	/**
	 * A short title and a group of the breadcrumbs through the ability: the trail reads Home, the hub by its short title,
	 * the group as text without a link and the page by its short title; the BreadcrumbList of the trail and the one of
	 * the visible crumbs name the same pages and leave the group out. The change rolls back.
	 */
	public function test_short_title_and_group_in_the_breadcrumbs(): void {
		$hub  = $this->page( 'Free tools for every admin' );
		$page = $this->page( 'Address checker: look up any record online' );
		$this->assertSame( 'live', self::structure( $hub, array( 'breadcrumb_title' => 'Tools' ) )['mode'] );
		$done = self::structure(
			$page,
			array(
				'hub'              => $hub,
				'breadcrumb_title' => 'Address checker',
				'breadcrumb_group' => 'Addresses and networks',
			)
		);
		$this->assertSame( 'live', $done['mode'], wp_json_encode( $done ) );

		$this->go_to( get_permalink( $page ) );
		$items = Cluster::breadcrumbs(
			array(
				array(
					'label' => 'Home',
					'url'   => home_url( '/' ),
				),
				array( 'label' => get_the_title( $page ) ),
			)
		);
		$this->assertSame( array( 'Home', 'Tools', 'Addresses and networks', 'Address checker' ), array_column( $items, 'label' ) );
		$this->assertArrayNotHasKey( 'url', $items[2] );
		$this->assertSame( array( 'Bike Shop', 'Tools', 'Address checker' ), array_column( Cluster::trail( get_post( $page ) )['itemListElement'], 'name' ) );
		Schema::remember_breadcrumbs( $items );
		$visible = Schema::visible_breadcrumbs();
		Schema::forget_breadcrumbs();
		$this->assertSame( array( 'Home', 'Tools', 'Address checker' ), array_column( $visible['itemListElement'], 'name' ) );
		$this->assertSame( get_permalink( $page ), $visible['itemListElement'][2]['item'] );

		$this->assertSame( 'rolled_back', wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $done['package'] ) )['state'] );
		$this->assertSame( '', get_post_meta( $page, Cluster::CRUMB_GROUP_META, true ) );
		$this->assertSame( '', get_post_meta( $page, Cluster::CRUMB_TITLE_META, true ) );
	}

	/**
	 * A page in another language than the site through the ability: its main region carries lang, the structured data
	 * names the language, the site search in English leaves it out and keeps the English page, and a word that is no
	 * language tag is refused. The change rolls back.
	 */
	public function test_language_of_the_content(): void {
		$terms   = $this->page( 'Nutzungsbedingungen Terms' );
		$english = $this->page( 'Terms of use' );
		$this->assertInstanceOf( \WP_Error::class, self::structure( $terms, array( 'language' => 'German' ) ) );
		$done = self::structure( $terms, array( 'language' => 'de-DE' ) );
		$this->assertSame( 'live', $done['mode'], wp_json_encode( $done ) );
		$this->assertSame( 'de-DE', \LeitviaStudio\Seo\Content_Language::of( $terms ) );
		$this->assertSame( 'de-DE', \LeitviaStudio\News\Schema::language( \LeitviaStudio\News\Schema::locale( get_post( $terms ) ) ) );

		$this->go_to( get_permalink( $terms ) );
		$main = '<!-- wp:group {"tagName":"main"} --><main class="wp-block-group"><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></main><!-- /wp:group -->';
		$this->assertStringContainsString( '<main lang="de-DE" class="wp-block-group', do_blocks( $main ) );
		$this->go_to( get_permalink( $english ) );
		$this->assertStringNotContainsString( 'lang=', do_blocks( $main ) );

		$this->go_to( home_url( '/?s=Terms' ) );
		$found = wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );
		$this->assertContains( $english, $found );
		$this->assertNotContains( $terms, $found );

		$this->assertSame( 'rolled_back', wp_get_ability( 'leitvia/rollback' )->execute( array( 'id' => $done['package'] ) )['state'] );
		$this->assertSame( '', \LeitviaStudio\Seo\Content_Language::of( $terms ) );
		$this->go_to( home_url( '/?s=Terms' ) );
		$this->assertContains( $terms, wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	/**
	 * A part of a page in another language: leitviaLang of a group becomes lang on its element, set by an edit like
	 * any attribute; a word that is no language tag or a block other than a group is refused, null takes it away.
	 */
	public function test_language_of_a_section(): void {
		$group = '<!-- wp:group {"leitviaLang":"en"} --><div class="wp-block-group"><!-- wp:paragraph --><p>Privacy Policy</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$this->assertStringContainsString( '<div lang="en" class="wp-block-group', do_blocks( $group ) );
		$this->assertStringNotContainsString( 'lang=', do_blocks( str_replace( '"leitviaLang":"en"', '"leitviaLang":"English"', $group ) ) );

		$plain = '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>Datenschutz</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$edit  = static fn( string $content, string $block, $lang ) => \LeitviaStudio\Gateway\Abilities\Build::edit(
			$content,
			array(
				array(
					'block'      => $block,
					'attributes' => array( 'leitviaLang' => $lang ),
				),
			),
			array( 'post' => 1 )
		);
		$set   = $edit( $plain, 'p:0', 'de-DE' );
		$this->assertIsString( $set, is_wp_error( $set ) ? $set->get_error_message() : '' );
		$this->assertStringContainsString( '"leitviaLang":"de-DE"', $set );
		$this->assertStringContainsString( '<div lang="de-DE" class="wp-block-group', do_blocks( $set ) );
		$this->assertStringNotContainsString( 'leitviaLang', (string) $edit( $set, 'p:0', null ) );
		$this->assertInstanceOf( \WP_Error::class, $edit( $plain, 'p:0', 'German' ) );
		$this->assertInstanceOf( \WP_Error::class, $edit( $plain, 'p:0.0', 'de' ), 'a paragraph takes no language' );
	}

	/**
	 * The llms.txt names the site, the hubs and the pages with a price; robots.txt keeps AI crawlers allowed until
	 * set-llms switches them off.
	 */
	public function test_llms_and_robots(): void {
		$hub  = $this->page( 'Care' );
		$page = $this->page( 'Website care' );
		update_post_meta( $hub, Composition::FRAME_META, 'hub' );
		update_post_meta(
			$page,
			Cluster::SERVICE_META,
			array(
				'name'  => 'Website care',
				'price' => 29.5,
			)
		);
		update_option( 'blogdescription', 'Websites for small companies' );
		$text = Llms::text();
		$this->assertStringStartsWith( "# Bike Shop\n\n> Websites for small companies\n", $text );
		$this->assertStringContainsString( '- [Care](' . get_permalink( $hub ) . '): Care for small companies.', $text );
		$this->assertStringContainsString( '- [Website care](' . get_permalink( $page ) . '): Website care for small companies. From 29.50 EUR, plus VAT.', $text );
		$this->assertStringNotContainsString( 'GPTBot', Llms::robots( "User-agent: *\nDisallow:\n", true ) );

		$this->apply(
			wp_get_ability( 'leitvia/set-llms' )->execute(
				array(
					'summary'     => 'Care for websites.',
					'ai_crawlers' => false,
					'base_hash'   => '',
				)
			)
		);
		$this->assertStringContainsString( '> Care for websites.', Llms::text() );
		$robots = Llms::robots( "User-agent: *\nDisallow:\n", true );
		$this->assertStringContainsString( "User-agent: GPTBot\n", $robots );
		$this->assertStringContainsString( "Disallow: /\n# llms.txt: " . home_url( '/llms.txt' ), $robots );
		$this->assertSame( 'x', Llms::robots( 'x', false ) );
	}

	/**
	 * An add-on adds a section to llms.txt through leitvia_studio_llms_sections; drafts and entries that are no posts
	 * stay out, a page already listed is not repeated.
	 */
	public function test_llms_sections_filter(): void {
		$hub   = $this->page( 'Care' );
		$guide = $this->page( 'Guide' );
		$draft = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Draft guide',
				'post_status' => 'draft',
			)
		);
		update_post_meta( $hub, Composition::FRAME_META, 'hub' );
		$add = static function ( array $sections ) use ( $hub, $guide, $draft ): array {
			$sections['Guides'] = array( get_post( $guide ), get_post( $draft ), get_post( $hub ), 'not a post' );
			return $sections;
		};
		add_filter( 'leitvia_studio_llms_sections', $add );
		$text = Llms::text();
		remove_filter( 'leitvia_studio_llms_sections', $add );
		$this->assertStringContainsString( "## Guides\n\n- [Guide](" . get_permalink( $guide ) . ')', $text );
		$this->assertStringNotContainsString( 'Draft guide', $text );
		$this->assertSame( 1, substr_count( $text, '[Care](' ) );
	}

	/**
	 * The ability set-page-structure stores the offerings a page names and clears them with null; an add-on gives the page its
	 * service through leitvia_studio_page_service, which the Service node and llms.txt then show; the term meta of an
	 * add-on joins the state of a term.
	 */
	public function test_offerings_and_service_filter(): void {
		$page = $this->page( 'Care' );
		$done = self::structure(
			$page,
			array(
				'offerings' => array(
					'line' => 'website-care',
					'skus' => array( 'CARE-S', 'CARE-M' ),
				),
			)
		);
		$this->assertSame( 'live', $done['mode'], wp_json_encode( $done ) );
		$this->assertSame(
			array(
				'line' => 'website-care',
				'skus' => array( 'CARE-S', 'CARE-M' ),
			),
			Cluster::offerings( $page )
		);
		$this->assertSame( 'website-care', wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $page ) ) )['items'][0]['structure']['offerings']['line'] );
		$this->assertNull( Cluster::service( $page ) );
		$this->assertSame( array(), Cluster::service_pages() );

		$service = static fn( $stored, int $id ) => Cluster::offerings( $id )['line'] ? array(
			'name'         => 'Website care',
			'description'  => '',
			'price'        => 29.0,
			'max_price'    => null,
			'currency'     => 'EUR',
			'vat_included' => false,
			'unit'         => 'per month',
			'offers'       => array(),
		) : $stored;
		add_filter( 'leitvia_studio_page_service', $service, 10, 2 );
		$node    = Cluster::service_node( get_post( $page ), array( '@id' => 'org' ) );
		$pages   = Cluster::service_pages();
		$text    = Llms::text();
		remove_filter( 'leitvia_studio_page_service', $service, 10 );
		$this->assertSame( 29.0, $node['offers']['price'] );
		$this->assertSame( array( $page ), wp_list_pluck( $pages, 'ID' ) );
		$this->assertStringContainsString( '[Care](' . get_permalink( $page ) . '): Care for small companies. From 29 EUR per month, plus VAT.', $text );

		self::structure( $page, array( 'offerings' => null ) );
		$this->assertSame( '', get_post_meta( $page, Cluster::OFFERINGS_META, true ) );
		$this->assertWPError( self::structure( $page, array( 'offerings' => array( 'skus' => array( '-bad' ) ) ) ), 'the schema refuses an article number' );

		register_taxonomy( 'my_line', 'post' );
		$term = (int) wp_insert_term( 'Care', 'my_line' )['term_id'];
		update_term_meta( $term, 'my_icon', 'wrench' );
		$keys  = static fn( array $keys ): array => array( 'my_line' => array( 'my_icon' ) ) + $keys;
		add_filter( 'leitvia_studio_term_meta', $keys );
		$state = \LeitviaStudio\Gateway\Pipeline::term_state( $term );
		remove_filter( 'leitvia_studio_term_meta', $keys );
		$this->assertSame( 'wrench', $state['term']['my_icon'] );
		$add = static fn( array $taxonomies ): array => array_merge( $taxonomies, array( 'my_line' ) );
		add_filter( 'leitvia_studio_gateway_taxonomies', $add );
		$this->assertNotContains( 'my_line', \LeitviaStudio\Gateway\Scope::taxonomies(), 'only taxonomies of the content model join the scope' );
		remove_filter( 'leitvia_studio_gateway_taxonomies', $add );
		unregister_taxonomy( 'my_line' );
	}

	/**
	 * On a site closed to search engines set-llms saves the wish and says why the file waits; get-seo shows the wish
	 * apart from what takes effect.
	 */
	public function test_llms_held_back_on_a_closed_site(): void {
		update_option( 'blog_public', '0' );
		$result = wp_get_ability( 'leitvia/set-llms' )->execute(
			array(
				'enabled'   => true,
				'base_hash' => '',
			)
		);
		// llms.txt is on by default, so the call changes nothing, but the answer still says why the file waits.
		$this->assertStringContainsString( 'open to search engines', (string) ( $result['notice'] ?? '' ), wp_json_encode( $result ) );
		$llms = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $this->page( 'About' ) ) ) )['llms'];
		$this->assertTrue( $llms['requested'] );
		$this->assertSame( \LeitviaStudio\Gateway\Abilities\Setup::settings_hash_of( \LeitviaStudio\Gateway\Abilities\Setup::LLMS_KEYS ), $llms['hash'], 'the base_hash of set-llms' );
		$this->assertFalse( $llms['enabled'] );
		$this->assertStringContainsString( 'open to search engines', $llms['held_back'] );
		update_option( 'blog_public', '1' );
		$this->assertTrue( Llms::enabled() );
		$this->assertSame( '', Llms::held_back() );
	}

	/**
	 * Beside Rank Math with its module llms.txt, get-seo names Rank Math as the one that answers /llms.txt and says how
	 * to take it over; set-llms with take_over makes Studio answer first, take_over false hands it back. A file llms.txt
	 * in the root folder answers before WordPress: get-seo names it, yoast when Yoast SEO wrote it.
	 */
	public function test_llms_beside_an_seo_plugin(): void {
		$read = fn(): array => wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $this->page( 'About' ) ) ) )['llms'];
		$this->assertSame( array( 'studio', true ), array( $read()['served_by'], $read()['enabled'] ) );
		add_filter( 'leitvia_studio_seo_adapter', static fn() => 'rank-math' );
		add_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );
		update_option( 'rank_math_modules', array( 'sitemap', 'llms-txt' ) );
		$llms = $read();
		$this->assertSame( array( 'rank_math', false, false ), array( $llms['served_by'], $llms['enabled'], $llms['take_over'] ) );
		$this->assertStringContainsString( 'Rank Math serves its own', $llms['held_back'] );
		$this->assertStringContainsString( 'take_over true', $llms['held_back'] );

		$result = wp_get_ability( 'leitvia/set-llms' )->execute(
			array(
				'take_over' => true,
				'base_hash' => '',
			)
		);
		$this->assertStringNotContainsString( 'Rank Math', is_array( $result ) ? (string) ( $result['notice'] ?? '' ) : 'error', 'take_over clears the reason' );
		$this->apply( $result );
		$this->assertSame( array( 'studio', true, true ), array( $read()['served_by'], $read()['enabled'], $read()['take_over'] ) );
		$this->assertTrue( Llms::enabled() );
		update_option( Settings::OPTION, array( 'llms_take_over' => false ) + (array) get_option( Settings::OPTION ) );
		$this->assertSame( 'rank_math', $read()['served_by'] );
		update_option( 'rank_math_modules', array( 'sitemap' ) );
		$this->assertSame( 'none', $read()['served_by'] );
		remove_all_filters( 'leitvia_studio_seo_adapter' );

		$file = ABSPATH . 'llms.txt';
		file_put_contents( $file, "# Site\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
		add_filter( 'leitvia_studio_seo_adapter', static fn() => 'yoast' );
		update_option( 'wpseo', array( 'enable_llms_txt' => true ) );
		$llms = $read();
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.
		$this->assertSame( array( 'yoast', false ), array( $llms['served_by'], $llms['enabled'] ) );
		$this->assertStringContainsString( 'root folder', $llms['held_back'] );
		remove_all_filters( 'leitvia_studio_seo_adapter' );
		remove_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );
	}

	/**
	 * The ability get-seo reads the rules for AI crawlers from the robots.txt WordPress serves with every plugin (a filter of
	 * robots_txt that blocks GPTBot counts), says who serves it and, with probe, fetches both addresses.
	 */
	public function test_robots_status(): void {
		$read   = fn( array $input = array() ): array => wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $this->page( 'About' ) ) ) + $input );
		$robots = $read()['robots'];
		$this->assertSame( array( 'wordpress', home_url( '/robots.txt' ), null ), array( $robots['served_by'], $robots['url'], $robots['status'] ) );
		$this->assertSame( array_fill_keys( Llms::AI_CRAWLERS, true ), $robots['ai_crawlers'] );
		$block    = static fn( $output ): string => $output . "\nUser-agent: GPTBot\nUser-agent: CCBot\nDisallow: /\n\nUser-agent: ClaudeBot\nDisallow: /private/\n";
		add_filter( 'robots_txt', $block );
		$crawlers = $read()['robots']['ai_crawlers'];
		remove_filter( 'robots_txt', $block );
		$this->assertSame( array( false, false, true, true ), array( $crawlers['GPTBot'], $crawlers['CCBot'], $crawlers['ClaudeBot'], $crawlers['PerplexityBot'] ) );
		update_option( Settings::OPTION, array( 'ai_crawlers' => false ) + (array) get_option( Settings::OPTION ) );
		$this->assertNotContains( true, $read()['robots']['ai_crawlers'], 'the setting ai_crawlers false blocks every one' );
		$this->assertSame(
			array(
				'a' => true,
				'b' => false,
				'c' => true,
			),
			Llms::allowed( "User-agent: *\nDisallow: /\nAllow: /\n\nUser-agent: b\nDisallow: /\n\nUser-agent: c\nDisallow:\n", array( 'a', 'b', 'c' ) ),
			'Allow wins a tie, an empty Disallow allows'
		);

		$fetched = array();
		$answer  = static function ( $pre, $args, $url ) use ( &$fetched ) {
			$fetched[] = $url;
			return array(
				'headers'  => array(),
				'body'     => '',
				'response' => array( 'code' => str_ends_with( $url, 'robots.txt' ) ? 404 : 200 ),
				'cookies'  => array(),
			);
		};
		add_filter( 'pre_http_request', $answer, 10, 3 );
		$probed = $read( array( 'probe' => true ) );
		remove_filter( 'pre_http_request', $answer, 10 );
		$this->assertSame( array( 404, 200 ), array( $probed['robots']['status'], $probed['llms']['status'] ) );
		$this->assertSame( array( home_url( '/llms.txt' ), home_url( '/robots.txt' ) ), $fetched );
	}

	/**
	 * The ability set-llms lists the latest posts with title and excerpt (news) and closes paths to every crawler in the group
	 * User-agent: * of robots.txt (disallow); a path without a leading slash or with a line break is refused.
	 */
	public function test_llms_news_and_robots_disallow(): void {
		$old = self::factory()->post->create(
			array(
				'post_title' => 'Older news',
				'post_date'  => '2026-01-01 10:00:00',
			)
		);
		$new = self::factory()->post->create(
			array(
				'post_title'   => 'Newer news',
				'post_excerpt' => '',
				'post_content' => '<!-- wp:paragraph --><p>What changed this week.</p><!-- /wp:paragraph -->',
				'post_date'    => '2026-02-01 10:00:00',
			)
		);
		$this->assertStringNotContainsString( 'Newer news', Llms::text(), 'no posts by default' );
		$this->assert_rejected(
			'disallow',
			wp_get_ability( 'leitvia/set-llms' )->execute(
				array(
					'disallow'  => array( '/downloads/', '/downloads/' ),
					'base_hash' => '',
				)
			)
		);
		$this->assertWPError(
			wp_get_ability( 'leitvia/set-llms' )->execute(
				array(
					'disallow'  => array( "/a/\nUser-agent: *" ),
					'base_hash' => '',
				)
			)
		);
		$this->apply(
			wp_get_ability( 'leitvia/set-llms' )->execute(
				array(
					'news'      => 1,
					'disallow'  => array( '/downloads/', '/*.pdf$' ),
					'base_hash' => '',
				)
			)
		);
		$text = Llms::text();
		$this->assertStringContainsString( "## Latest posts\n\n- [Newer news](" . get_permalink( $new ) . '): What changed this week.', $text );
		$this->assertStringNotContainsString( get_permalink( $old ), $text );
		$this->assertStringStartsWith( "User-agent: *\nDisallow: /downloads/\nDisallow: /*.pdf$\nDisallow: /wp-admin/\n", Llms::robots( "User-agent: *\nDisallow: /wp-admin/\n", true ) );
		$this->assertStringStartsWith( "Sitemap: x\n\nUser-agent: *\nDisallow: /downloads/\n", Llms::robots( "Sitemap: x\n", true ) );
		$llms = wp_get_ability( 'leitvia/get-seo' )->execute( array( 'posts' => array( $new ) ) )['llms'];
		$this->assertSame( array( 1, array( '/downloads/', '/*.pdf$' ) ), array( $llms['news'], $llms['disallow'] ) );
	}

	/**
	 * The ability set-organization takes a description and a logo for structured data apart from the logo of the header; a logo
	 * that is no image is refused. editorial_page sets the page of the editorial guidelines; without it the only page
	 * with the kind editorial counts.
	 */
	public function test_organization_description_logo_and_editorial_page(): void {
		$header = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$schema = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/2004-07-22-DSC_0008.jpg' );
		set_theme_mod( 'custom_logo', $header );
		$this->assert_rejected(
			'logo',
			wp_get_ability( 'leitvia/set-organization' )->execute(
				array(
					'logo'      => $this->page( 'Not an image' ),
					'base_hash' => '',
				)
			)
		);
		$this->apply(
			wp_get_ability( 'leitvia/set-organization' )->execute(
				array(
					'description' => 'Builds and looks after websites for small companies.',
					'logo'        => $schema,
					'base_hash'   => '',
				)
			)
		);
		$node = Organization::node();
		$this->assertSame( 'Builds and looks after websites for small companies.', $node['description'] );
		$this->assertStringContainsString( '2004-07-22-DSC_0008', $node['logo']['url'] );
		$this->assertSame( $header, (int) get_theme_mod( 'custom_logo' ), 'the header keeps its logo' );
		remove_theme_mod( 'custom_logo' );

		$this->assertSame( '', Schema::editorial_url() );
		$policy = $this->page( 'How we work' );
		update_post_meta( $policy, '_leitvia_page_kind', 'editorial' );
		$this->assertSame( get_permalink( $policy ), Schema::editorial_url(), 'the only editorial page' );
		$second = $this->page( 'Guidelines' );
		update_post_meta( $second, '_leitvia_page_kind', 'editorial' );
		$this->assertSame( '', Schema::editorial_url(), 'two editorial pages, none chosen' );
		$this->apply(
			wp_get_ability( 'leitvia/set-organization' )->execute(
				array(
					'editorial_page' => $second,
					'base_hash'      => '',
				)
			)
		);
		$this->assertSame( get_permalink( $second ), Schema::editorial_url() );
		$this->remove_added_uploads();
	}

	/**
	 * The ability set-permalinks waits for a person, warns when published posts move and sets the structure, the bases and
	 * tags for pages; a structure without a post tag is refused.
	 */
	public function test_set_permalinks(): void {
		self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_option( 'permalink_structure', '/%postname%/' );
		$result = wp_get_ability( 'leitvia/set-permalinks' )->execute(
			array(
				'structure'     => '/news/%postname%/',
				'category_base' => 'topic',
				'page_tags'     => true,
				'base_hash'     => '',
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertStringContainsString( 'leitvia/set-redirects', (string) ( $result['notice'] ?? '' ) );
		$this->assertSame( '/%postname%/', get_option( 'permalink_structure' ), 'nothing before a person applies it' );
		$this->apply( $result );
		$this->assertSame( '/news/%postname%/', get_option( 'permalink_structure' ) );
		$this->assertSame( 'topic', get_option( 'category_base' ) );
		$this->assertTrue( leitvia_studio_setting( 'page_tags' ), 'pages take tags' );
		$this->assertFalse( get_option( 'rewrite_rules' ), 'the rules are rebuilt on the next request' );
		$this->assert_rejected(
			'structure',
			wp_get_ability( 'leitvia/set-permalinks' )->execute(
				array(
					'structure' => '/%year%/',
					'base_hash' => '',
				)
			)
		);
		// A base of several levels, as Settings, Permalinks takes it: /wissen/thema/<slug>/.
		$this->apply(
			wp_get_ability( 'leitvia/set-permalinks' )->execute(
				array(
					'category_base' => '/wissen/thema/',
					'base_hash'     => '',
				)
			)
		);
		$this->assertSame( 'wissen/thema', get_option( 'category_base' ) );
		$this->assertFalse( get_option( 'rewrite_rules' ), 'the rules are rebuilt on the next request' );
		$this->assertWPError(
			wp_get_ability( 'leitvia/set-permalinks' )->execute(
				array(
					'category_base' => 'wissen//thema',
					'base_hash'     => '',
				)
			),
			'an empty level is refused'
		);
		$this->assert_rejected(
			'category_base',
			wp_get_ability( 'leitvia/set-permalinks' )->execute(
				array(
					'tag_base'  => 'wissen/thema',
					'base_hash' => '',
				)
			)
		);
	}

	/**
	 * Categories travel and travel/tests without a base, posts at /%postname%/%post_id%/, the rules rebuilt.
	 *
	 * @return array{0: int, 1: int} IDs of the parent and the child category.
	 */
	private function categories_without_base(): array {
		$this->set_permalink_structure( '/%postname%/%post_id%/' );
		// WordPress 7.2 leaves the category permastruct to the taxonomies, which take the structure only when created.
		create_initial_taxonomies();
		update_option( Settings::OPTION, array( 'category_no_base' => true ) );
		$parent = self::factory()->category->create( array( 'slug' => 'travel' ) );
		$child  = self::factory()->category->create(
			array(
				'slug'   => 'tests',
				'parent' => $parent,
			)
		);
		flush_rewrite_rules();
		return array( $parent, $child );
	}

	/**
	 * With category_no_base the links of categories lose /category/, parent and child; off, the base is back.
	 */
	public function test_category_link_without_base(): void {
		list( $parent, $child ) = $this->categories_without_base();
		$this->assertSame( home_url( '/travel/' ), get_category_link( $parent ) );
		$this->assertSame( home_url( '/travel/tests/' ), get_term_link( $child ) );
		$this->assertSame( home_url( '/travel/feed/' ), get_category_feed_link( $parent ) );
		update_option( Settings::OPTION, array( 'category_no_base' => false ) );
		$this->assertSame( home_url( '/category/travel/' ), get_category_link( $parent ) );
	}

	/**
	 * A category path answers with its archive, page 2 and feed included, and posts keep /%postname%/%post_id%/.
	 */
	public function test_category_path_resolves_to_archive(): void {
		list( $parent, $child ) = $this->categories_without_base();
		update_option( 'posts_per_page', 1 );
		$posts = self::factory()->post->create_many( 2, array( 'post_category' => array( $parent ) ) );
		$this->go_to( home_url( '/travel/' ) );
		$this->assertTrue( is_category() );
		$this->assertSame( $parent, get_queried_object_id() );
		$this->go_to( home_url( '/travel/page/2/' ) );
		$this->assertTrue( is_category() && is_paged(), 'page 2' );
		$this->assertSame( 2, (int) get_query_var( 'paged' ) );
		$this->go_to( home_url( '/travel/feed/' ) );
		$this->assertTrue( is_category() && is_feed(), 'feed' );
		$this->go_to( home_url( '/travel/tests/' ) );
		$this->assertSame( $child, get_queried_object_id() );
		$this->go_to( get_permalink( $posts[0] ) );
		$this->assertTrue( is_single(), 'a post stays a post' );
		$this->assertSame( $posts[0], get_queried_object_id() );
	}

	/**
	 * An old address under /category/ leads to the address without the base with 301, its page number kept.
	 */
	public function test_old_category_base_redirects(): void {
		list( $parent ) = $this->categories_without_base();
		update_option( 'posts_per_page', 1 );
		self::factory()->post->create_many( 2, array( 'post_category' => array( $parent ) ) );
		$to = '';
		add_filter(
			'wp_redirect',
			static function ( $location, $status ) use ( &$to ) {
				$to = $status . ' ' . $location;
				throw new \RuntimeException( 'redirected' );
			},
			10,
			2
		);
		$go = function ( string $path ) use ( &$to ): string {
			$to = '';
			$this->go_to( home_url( $path ) );
			try {
				Category_Base::maybe_redirect();
			} catch ( \RuntimeException $e ) {
				unset( $e );
			}
			return $to;
		};
		$this->assertSame( '301 ' . home_url( '/travel/' ), $go( '/category/travel/' ) );
		$this->assertSame( '301 ' . home_url( '/travel/page/2/' ), $go( '/category/travel/page/2/' ) );
		$this->assertSame( '', $go( '/travel/' ), 'the new address stays' );
		// A category with the slug category is at /category/ already and leads nowhere.
		$own = self::factory()->category->create( array( 'slug' => 'category' ) );
		flush_rewrite_rules();
		$this->assertSame( '', $go( '/category/' ), 'no loop' );
		$this->assertSame( $own, get_queried_object_id() );
	}

	/**
	 * A slug with an umlaut (stored as reise%c3%a4, as in a database imported from an old site; WordPress turns the
	 * umlaut of a new slug into a plain letter) answers with the escapes in uppercase, as browsers send them, and as
	 * raw UTF-8; a page with such a path wins its bare address.
	 */
	public function test_category_with_umlaut_resolves(): void {
		global $wpdb;
		list( $parent ) = $this->categories_without_base();
		$term_slug      = static function ( int $term, string $slug ) use ( $wpdb ): int {
			$wpdb->update( $wpdb->terms, array( 'slug' => $slug ), array( 'term_id' => $term ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A slug as an imported database holds it.
			clean_term_cache( $term, 'category' );
			return $term;
		};
		$umlaut         = $term_slug( self::factory()->category->create(), 'reise%c3%a4' );
		$child          = $term_slug( self::factory()->category->create( array( 'parent' => $parent ) ), 'gr%c3%bc%c3%9fe' );
		$term_slug( self::factory()->category->create(), 'stadtf%c3%bchrung' );
		$page = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		$wpdb->update( $wpdb->posts, array( 'post_name' => 'stadtf%c3%bchrung' ), array( 'ID' => $page ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A slug as an imported database holds it.
		clean_post_cache( $page );
		flush_rewrite_rules();
		$this->assertSame( home_url( '/reise%c3%a4/' ), get_category_link( $umlaut ) );
		foreach ( array( '/reise%C3%A4/', '/reiseä/', '/reise%c3%a4/' ) as $path ) {
			$this->go_to( home_url( $path ) );
			$this->assertTrue( is_category(), $path );
			$this->assertSame( $umlaut, get_queried_object_id(), $path );
		}
		$this->go_to( home_url( '/reise%C3%A4/page/2/' ) );
		$this->assertSame( 2, (int) get_query_var( 'paged' ) );
		$this->go_to( home_url( '/travel/gr%C3%BC%C3%9Fe/' ) );
		$this->assertSame( $child, get_queried_object_id() );
		$this->go_to( home_url( '/stadtf%C3%BChrung/' ) );
		$this->assertTrue( is_page(), 'the page wins' );
		$this->assertSame( $page, get_queried_object_id() );
	}

	/**
	 * A new child category drops the rules; once rebuilt, its path answers.
	 */
	public function test_rules_follow_new_child_category(): void {
		list( $parent ) = $this->categories_without_base();
		$this->assertNotEmpty( get_option( 'rewrite_rules' ) );
		$child = self::factory()->category->create(
			array(
				'slug'   => 'later',
				'parent' => $parent,
			)
		);
		$this->assertEmpty( get_option( 'rewrite_rules' ), 'the rules are rebuilt on the next request' );
		flush_rewrite_rules();
		$this->go_to( home_url( '/travel/later/' ) );
		$this->assertSame( $child, get_queried_object_id() );
		wp_update_term( $child, 'category', array( 'parent' => 0 ) );
		$this->assertEmpty( get_option( 'rewrite_rules' ), 'a moved category too' );
		flush_rewrite_rules();
		$this->go_to( home_url( '/later/' ) );
		$this->assertSame( $child, get_queried_object_id() );
	}

	/**
	 * The category_base "/" keeps the option empty, turns category_no_base on and names a category whose path a
	 * published page holds; the page keeps its address.
	 */
	public function test_collision_with_page_is_reported(): void {
		$this->set_permalink_structure( '/%postname%/%post_id%/' );
		update_option( 'category_base', 'topic' );
		$page = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_name'   => 'travel',
				'post_status' => 'publish',
			)
		);
		self::factory()->category->create( array( 'slug' => 'travel' ) );
		self::factory()->category->create( array( 'slug' => 'free' ) );
		$result = wp_get_ability( 'leitvia/set-permalinks' )->execute(
			array(
				'category_base' => '/',
				'base_hash'     => '',
			)
		);
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$notice = (string) ( $result['notice'] ?? '' );
		$this->assertStringContainsString( '/travel/', $notice );
		$this->assertStringNotContainsString( '/free/', $notice );
		$this->apply( $result );
		$this->assertSame( '', get_option( 'category_base' ) );
		$this->assertTrue( leitvia_studio_setting( 'category_no_base' ) );
		$this->assert_rejected(
			'category_base',
			wp_get_ability( 'leitvia/set-permalinks' )->execute(
				array(
					'category_base' => '//',
					'base_hash'     => '',
				)
			)
		);
		// "." fails the schema or the check, never falls back to the default.
		$this->assertWPError(
			wp_get_ability( 'leitvia/set-permalinks' )->execute(
				array(
					'category_base' => '.',
					'base_hash'     => '',
				)
			)
		);
		$this->assertTrue( leitvia_studio_setting( 'category_no_base' ), 'still without a base' );
		flush_rewrite_rules();
		$this->go_to( home_url( '/travel/' ) );
		$this->assertTrue( is_page(), 'the page wins' );
		$this->assertSame( $page, get_queried_object_id() );
		$this->go_to( home_url( '/free/' ) );
		$this->assertTrue( is_category() );
		// Another base turns the setting off again.
		$this->apply(
			wp_get_ability( 'leitvia/set-permalinks' )->execute(
				array(
					'category_base' => 'topic',
					'base_hash'     => '',
				)
			)
		);
		$this->assertFalse( leitvia_studio_setting( 'category_no_base' ) );
	}

	/**
	 * A row with a query matches requests that have its parameters with the same values; further parameters go along
	 * to the target, the row with the most parameters wins, and the exact query and the bare path work as before.
	 */
	public function test_redirect_query_subset(): void {
		$rows = Redirects::sanitize(
			array(
				array(
					'from' => '/order/?paket=OLD-1',
					'to'   => '/order/?paket=NEW-1',
				),
				array(
					'from' => '/order/?paket=OLD-1&von=hero',
					'to'   => '/thanks/',
				),
				array(
					'from' => '/moved/',
					'to'   => '/new/',
				),
			)
		);
		$to   = static fn( string $path, string $query ): ?string => Redirects::find( $rows, Redirects::path( $path ), Redirects::query( $query ) )['to'] ?? null;
		$this->assertSame( '/order/?paket=NEW-1', $to( '/order/', 'paket=OLD-1' ) );
		$this->assertSame( '/order/?paket=NEW-1&von=cards', $to( '/order/', 'von=cards&paket=OLD-1' ), 'von goes along' );
		$this->assertSame( '/thanks/', $to( '/order/', 'von=hero&paket=OLD-1' ), 'exact query' );
		$this->assertSame( '/thanks/?x=1', $to( '/order/', 'von=hero&paket=OLD-1&x=1' ), 'most parameters win' );
		$this->assertNull( $to( '/order/', 'paket=OLD-2&von=cards' ), 'another value' );
		$this->assertNull( $to( '/order/', '' ) );
		$this->assertSame( '/new/', $to( '/moved/', 'utm_source=x' ), 'a bare path matches any query' );
	}

	/**
	 * Redirects keep valid rows, find loops, and set-redirects refuses invalid rows and loops.
	 */
	public function test_redirects(): void {
		$rows = Redirects::sanitize(
			array(
				array(
					'from' => '/Old-Page/',
					'to'   => '/new-page/',
				),
				array(
					'from' => '/',
					'to'   => '/x/',
				),
				array(
					'from' => '/same/',
					'to'   => '/same',
				),
				array(
					'from' => '/away/',
					'to'   => 'http://example.com/',
				),
				array(
					'from'   => '/gone/',
					'status' => 410,
				),
				array(
					'from'   => '/gone-with-target/',
					'to'     => '/x/',
					'status' => 410,
				),
				array(
					'from'   => '/for-now/',
					'to'     => '/sale/',
					'status' => 302,
				),
				array(
					'from'   => '/teapot/',
					'to'     => '/x/',
					'status' => 418,
				),
				array(
					'from'   => '/no-target/',
					'status' => 301,
				),
			)
		);
		$this->assertSame(
			array(
				array(
					'from'   => '/old-page',
					'to'     => '/new-page/',
					'status' => 301,
				),
				array(
					'from'   => '/gone',
					'status' => 410,
				),
				array(
					'from'   => '/for-now',
					'to'     => '/sale/',
					'status' => 302,
				),
			),
			$rows
		);
		$this->assertSame(
			array(),
			Redirects::loops(
				array(
					array(
						'from'   => '/a',
						'to'     => '/b/',
						'status' => 301,
					),
					array(
						'from'   => '/b',
						'status' => 410,
					),
				)
			),
			'a 410 ends the chain'
		);
		$loop = array(
			array(
				'from' => '/a',
				'to'   => '/b/',
			),
			array(
				'from' => '/b',
				'to'   => '/A/',
			),
			array(
				'from' => '/c',
				'to'   => '/a/',
			),
		);
		$this->assertSame( array( '/a', '/b', '/c' ), Redirects::loops( $loop ) );

		$set = static fn( array $redirects ) => wp_get_ability( 'leitvia/set-redirects' )->execute(
			array(
				'redirects' => $redirects,
				'base_hash' => '',
			)
		);
		$this->assert_rejected( 'redirects', $set( $loop ) );
		$this->assert_rejected(
			'redirects',
			$set(
				array(
					array(
						'from' => '/',
						'to'   => '/x/',
					),
				)
			)
		);
		$this->assert_rejected(
			'redirects',
			$set(
				array(
					array(
						'from'   => '/gone/',
						'to'     => '/x/',
						'status' => 410,
					),
				)
			)
		);
		$this->apply( $set( $rows ) );
		$this->assertSame( $rows, leitvia_studio_setting( 'redirects' ) );

		// The answers: 410 turns the query into a 404 and says 410, 302 leads to its target.
		$codes = array();
		add_filter(
			'status_header',
			static function ( $header, $code ) use ( &$codes ) {
				$codes[] = (int) $code;
				return $header;
			},
			5,
			2
		);
		$this->go_to( home_url( '/gone/' ) );
		$_SERVER['REQUEST_URI'] = '/gone/';
		Redirects::gone();
		$this->assertTrue( is_404() );
		$this->assertContains( 410, $codes );
		$this->assertStringContainsString( '410 Gone', Redirects::status_gone( 'HTTP/1.1 404 Not Found', 404 ) );
		$to = '';
		add_filter(
			'wp_redirect',
			static function ( $location, $status ) use ( &$to ) {
				$to = $status . ' ' . $location;
				throw new \RuntimeException( 'redirected' );
			},
			10,
			2
		);
		$_SERVER['REQUEST_URI'] = '/for-now/?x=1';
		try {
			Redirects::maybe_redirect();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}
		$this->assertSame( '302 ' . home_url( '/sale/' ), $to );

		// A from with a query matches that query in any order of its parameters and comes before its bare path; other
		// queries fall back to the bare path. The bare start page stays no from, the start page with a query is one.
		$this->assertSame( '/?a=1&p=45', Redirects::from( '/?p=45&a=1' ) );
		$this->assertSame( '', Redirects::from( '/' ) );
		$this->assertSame( '', Redirects::from( '/x/?' ) );
		$query = Redirects::sanitize(
			array(
				array(
					'from' => '/?p=45',
					'to'   => '/news/first/',
				),
				array(
					'from' => '/media/?x=1&attachment_id=7',
					'to'   => '/photo/',
				),
				array(
					'from' => '/media/',
					'to'   => '/gallery/',
				),
			)
		);
		$this->assertCount( 3, $query );
		$this->apply( $set( $query ) );
		$go = static function ( string $uri ) use ( &$to ): string {
			$to                     = '';
			$_SERVER['REQUEST_URI'] = $uri;
			try {
				Redirects::maybe_redirect();
			} catch ( \RuntimeException $e ) {
				unset( $e );
			}
			return $to;
		};
		$this->assertSame( '301 ' . home_url( '/news/first/' ), $go( '/?p=45' ) );
		$this->assertSame( '301 ' . home_url( '/photo/' ), $go( '/media/?attachment_id=7&x=1' ) );
		$this->assertSame( '301 ' . home_url( '/gallery/' ), $go( '/media/?attachment_id=8' ) );
		$this->assertSame( '', $go( '/?p=46' ) );

		// A refused row is named by its from, a valid row with a query is not.
		$bad = $set(
			array(
				array(
					'from' => '/?p=45',
					'to'   => '/news/',
				),
				array(
					'from'   => '/?p=46',
					'to'     => '/news/',
					'status' => 410,
				),
			)
		);
		$this->assert_rejected( 'redirects', $bad );
		$this->assertStringContainsString( ': /?p=46.', $bad->get_error_message() );
		$this->assertStringNotContainsString( '/?p=45', $bad->get_error_message() );

		// At most MAX rows; the last one still answers.
		$many = array();
		for ( $i = 1; $i <= Redirects::MAX + 1; $i++ ) {
			$many[] = array(
				'from' => '/?attachment_id=' . $i,
				'to'   => '/media/',
			);
		}
		$many = Redirects::sanitize( $many );
		$this->assertCount( Redirects::MAX, $many );
		$this->apply( $set( $many ) );
		$this->assertSame( '301 ' . home_url( '/media/' ), $go( '/?attachment_id=' . Redirects::MAX ) );
		$this->assertSame( '', $go( '/?attachment_id=' . ( Redirects::MAX + 1 ) ) );
	}

	/**
	 * A rollback of set-redirects removes the redirects although the stored settings hold only the keys someone set:
	 * the snapshot replaces the option instead of merging into it. A key stored before keeps its value, and a change
	 * by a person after the agent still blocks the rollback.
	 */
	public function test_rollback_of_a_setting_removes_keys_set_after_the_snapshot(): void {
		delete_option( Settings::OPTION );
		update_option( Settings::OPTION, array( 'page_tags' => true ) );
		$rows   = Redirects::sanitize(
			array(
				array(
					'from' => '/old/',
					'to'   => '/new/',
				),
			)
		);
		$result = wp_get_ability( 'leitvia/set-redirects' )->execute(
			array(
				'redirects' => $rows,
				'base_hash' => '',
			)
		);
		$this->apply( $result );
		$this->assertSame( $rows, leitvia_studio_setting( 'redirects' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( Settings::OPTION, array( 'title_site_name' => false ) );
		$denied = Packages::rollback( $result['package'] );
		$this->assertWPError( $denied );
		$this->assertSame( 'leitvia_rollback_conflict', $denied->get_error_code() );
		// Removing the key again gives the same state, in the same key order, as the agent left it.
		update_option( Settings::OPTION, array( 'title_site_name' => null ) );

		$report = Packages::rollback( $result['package'] );
		$this->assertIsArray( $report, is_wp_error( $report ) ? wp_json_encode( $report->get_error_data() ) : '' );
		$this->assertSame( 'rolled_back', $report['state'] );
		$this->assertSame( array( 'page_tags' => true ), get_option( Settings::OPTION ) );
		$this->assertSame( array(), leitvia_studio_setting( 'redirects' ) );
	}

	/**
	 * The rating shows only when a person confirmed it, with count and source; a star in an SEO title must equal it.
	 */
	public function test_rating_and_star_title(): void {
		$set = static fn( $rating ) => wp_get_ability( 'leitvia/set-organization' )->execute(
			array(
				'aggregate_rating' => $rating,
				'base_hash'        => '',
			)
		);
		$this->apply(
			$set(
				array(
					'value'      => '4.8',
					'count'      => 31,
					'source_url' => 'https://reviews.example/bike-shop',
					'confirmed'  => false,
				)
			)
		);
		$this->assertArrayNotHasKey( 'aggregateRating', Organization::node() );
		$page   = $this->page( 'Repairs' );
		$update = static fn( string $title ) => wp_get_ability( 'leitvia/update-seo' )->execute(
			array(
				'post'      => $page,
				'title'     => $title,
				'base_hash' => \LeitviaStudio\Gateway\Hashes::document( $page ),
			)
		);
		$this->assert_rejected( 'unsupported_fact', $update( 'Repairs ★ 4.8' ) );

		$this->apply(
			$set(
				array(
					'value'      => '4.8',
					'count'      => 31,
					'source_url' => 'https://reviews.example/bike-shop',
					'confirmed'  => true,
				)
			)
		);
		$this->assertSame( array( 4.8, 31 ), array( Organization::node()['aggregateRating']['ratingValue'], Organization::node()['aggregateRating']['reviewCount'] ) );
		$this->assert_rejected( 'unsupported_fact', $update( 'Repairs ★ 5.0' ) );
		$this->assertSame( 'live', $update( 'Repairs ★ 4,8 from 31 reviews' )['mode'] );
		$this->apply( $set( null ) );
		$this->assertNull( Organization::rating() );
		$this->assertSame( '', Settings::get( 'organization_rating_source' ) );
	}

	/**
	 * The ability compose-page with post rebuilds an existing page in one step, so two heroes in between never meet a check;
	 * the page keeps its address and remembers the frame.
	 */
	public function test_compose_rebuilds_a_page(): void {
		$page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => 'about-us',
				'post_title'   => 'About',
				'post_content' => '<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">Old</h1><!-- /wp:heading -->',
			)
		);
		$done = wp_get_ability( 'leitvia/compose-page' )->execute(
			array(
				'post'      => $page,
				'title'     => 'About us',
				'frame'     => 'about',
				'sections'  => array(
					array( 'pattern' => 'leitvia/hero-editorial' ),
					array( 'pattern' => 'leitvia/content-two-columns' ),
					array( 'pattern' => 'leitvia/cta-contact' ),
				),
				'base_hash' => \LeitviaStudio\Gateway\Hashes::document( $page ),
			)
		);
		$this->assertIsArray( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		$this->assertSame( 'live', $done['mode'], wp_json_encode( $done ) );
		$post = get_post( $page );
		$this->assertSame( array( 'About us', 'about-us' ), array( $post->post_title, $post->post_name ) );
		$this->assertStringNotContainsString( '>Old<', $post->post_content );
		$this->assertSame( array( 'leitvia/hero-editorial', 'leitvia/content-two-columns', 'leitvia/cta-contact' ), Composition::sections( $post->post_content ) );
		$this->assertSame( array( 'about', 'page-landing' ), array( get_post_meta( $page, Composition::FRAME_META, true ), get_page_template_slug( $page ) ) );
	}

	/**
	 * The frame article under a page address gets the template page-article with byline and author box, and the page
	 * prints an Article with author and dates; a page marked article by set-page-structure takes the template too.
	 */
	public function test_article_frame_as_page(): void {
		$done = wp_get_ability( 'leitvia/compose-page' )->execute(
			array(
				'title'     => 'Accessible websites explained',
				'frame'     => 'article',
				'type'      => 'page',
				'sections'  => array( array( 'pattern' => 'leitvia/content-text' ) ),
				'base_hash' => '',
			)
		);
		$this->assertIsArray( $done, is_wp_error( $done ) ? $done->get_error_message() . wp_json_encode( $done->get_error_data() ) : '' );
		$page = (int) $done['target']['post'];
		$this->assertSame( array( 'page', 'article', 'page-article' ), array( get_post_type( $page ), get_post_meta( $page, Composition::FRAME_META, true ), get_page_template_slug( $page ) ) );
		$this->go_to( get_permalink( $page ) );
		$graph   = (array) ( \LeitviaStudio\News\Schema::current()['@graph'] ?? array() );
		$article = array_values( array_filter( $graph, static fn( array $node ): bool => 'Article' === $node['@type'] ) );
		$this->assertCount( 1, $article, wp_json_encode( $graph ) );
		$this->assertArrayHasKey( 'author', $article[0] );
		$this->assertArrayHasKey( 'datePublished', $article[0] );
		$other = $this->page( 'Long read' );
		update_post_meta( $other, Composition::FRAME_META, 'article' );
		$this->go_to( get_permalink( $other ) );
		$this->assertSame( 'page-article.php', apply_filters( 'page_template_hierarchy', array( 'page.php' ) )[0] );
	}

	/**
	 * Compose-page rebuilds an entry of the content model with a page of its own from sections: the content becomes the
	 * sections, the entry keeps its type and gets no page template or frame.
	 */
	public function test_compose_rebuilds_an_entry(): void {
		update_option( \LeitviaStudio\Model\Model::OPTION, json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/model/events.json' ), true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		\LeitviaStudio\Model\Model::forget();
		\LeitviaStudio\Model\Registrar::register();
		$entry = self::factory()->post->create(
			array(
				'post_type'    => 'event',
				'post_status'  => 'publish',
				'post_title'   => 'Spring ride',
				'post_content' => '<!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph -->',
			)
		);
		$done  = wp_get_ability( 'leitvia/compose-page' )->execute(
			array(
				'post'      => $entry,
				'title'     => 'Spring ride',
				'frame'     => 'article',
				'sections'  => array( array( 'pattern' => 'leitvia/content-text' ) ),
				'base_hash' => \LeitviaStudio\Gateway\Hashes::document( $entry ),
			)
		);
		$this->assertIsArray( $done, is_wp_error( $done ) ? $done->get_error_message() . wp_json_encode( $done->get_error_data() ) : '' );
		$post = get_post( $entry );
		$this->assertSame( 'event', $post->post_type );
		$this->assertStringNotContainsString( '>Old<', $post->post_content );
		$this->assertSame( array( 'leitvia/content-text' ), Composition::sections( $post->post_content ) );
		$this->assertSame( array( '', '' ), array( get_post_meta( $entry, Composition::FRAME_META, true ), get_page_template_slug( $entry ) ) );
		delete_option( \LeitviaStudio\Model\Model::OPTION );
		\LeitviaStudio\Model\Model::forget();
	}

	/**
	 * A service of the type software prints a SoftwareApplication with category, system, download and the
	 * organization as publisher; software fields on a plain service are refused.
	 */
	public function test_software_application(): void {
		$page = $this->page( 'Security plugin' );
		$done = self::structure(
			$page,
			array(
				'service' => array(
					'type'                 => 'software',
					'name'                 => 'Security plugin',
					'application_category' => 'SecurityApplication',
					'operating_system'     => 'WordPress',
					'download_url'         => 'https://wordpress.org/plugins/example/',
					'price'                => 0,
				),
			)
		);
		$this->assertSame( 'live', $done['mode'], wp_json_encode( $done ) );
		$this->assertSame( 'software', Cluster::service( $page )['type'] );
		$this->go_to( get_permalink( $page ) );
		$nodes = wp_list_filter( Schema::current()['@graph'], array( '@type' => 'SoftwareApplication' ) );
		$this->assertCount( 1, $nodes );
		$node = reset( $nodes );
		$this->assertSame( array( 'SecurityApplication', 'WordPress', 'https://wordpress.org/plugins/example/', 0.0 ), array( $node['applicationCategory'], $node['operatingSystem'], $node['downloadUrl'], $node['offers']['price'] ) );
		$this->assertSame( 'Bike Shop', $node['publisher']['name'] );
		$this->assertArrayNotHasKey( 'provider', $node );
		$this->assert_rejected(
			'service',
			self::structure(
				$page,
				array(
					'service' => array(
						'name'             => 'Care',
						'operating_system' => 'WordPress',
					),
				)
			)
		);
	}

	/**
	 * A page names its books: one Book each with author, ISBN, publisher and date, only what is named; get-seo shows
	 * them, an image that is none is refused and null clears the list.
	 */
	public function test_books(): void {
		$page = $this->page( 'Books' );
		$done = self::structure(
			$page,
			array(
				'books'   => array(
					array(
						'name'           => 'Repairing bikes',
						'author'         => 'Ada Example',
						'isbn'           => '978-3-16-148410-0',
						'publisher'      => 'Example Press',
						'date_published' => '2024-03',
						'url'            => 'https://example.org/repairing-bikes/',
					),
					array(
						'name'    => 'Riding in winter',
						'authors' => array( 'Ada Example', 'Ben Example' ),
					),
				),
				'service' => array(
					'name'     => 'Reading',
					'provider' => 'Ben Example',
				),
			)
		);
		$this->assertSame( 'live', $done['mode'], wp_json_encode( $done ) );
		// Ben has a profile and is the person of its @id, Ada is named only.
		update_option( 'leitvia_studio_settings', array( 'organization_people' => array( array( 'name' => 'Ben Example' ) ) ) );
		$this->assertCount( 2, Cluster::books( $page ) );
		$this->go_to( get_permalink( $page ) );
		$nodes = array_values( wp_list_filter( Schema::current()['@graph'], array( '@type' => 'Book' ) ) );
		$this->assertSame(
			array(
				'@type'         => 'Book',
				'@id'           => get_permalink( $page ) . '#book-repairing-bikes',
				'name'          => 'Repairing bikes',
				'author'        => array(
					'@type' => 'Person',
					'name'  => 'Ada Example',
				),
				'isbn'          => '978-3-16-148410-0',
				'publisher'     => array(
					'@type' => 'Organization',
					'name'  => 'Example Press',
				),
				'datePublished' => '2024-03',
				'url'           => 'https://example.org/repairing-bikes/',
			),
			$nodes[0]
		);
		$this->assertSame(
			array(
				'@type'  => 'Book',
				'@id'    => get_permalink( $page ) . '#book-riding-in-winter',
				'name'   => 'Riding in winter',
				'author' => array(
					array(
						'@type' => 'Person',
						'name'  => 'Ada Example',
					),
					array( '@id' => Organization::person_id( 'Ben Example' ) ),
				),
			),
			$nodes[1]
		);
		$service = array_values( wp_list_filter( Schema::current()['@graph'], array( '@type' => 'Service' ) ) )[0];
		$this->assertSame( array( 'Person', Organization::person_id( 'Ben Example' ) ), array( $service['provider']['@type'], $service['provider']['@id'] ) );
		delete_option( 'leitvia_studio_settings' );
		$this->assert_rejected(
			'books',
			self::structure(
				$page,
				array(
					'books' => array(
						array(
							'name'  => 'Repairing bikes',
							'image' => $page,
						),
					),
				)
			)
		);
		self::structure( $page, array( 'books' => null ) );
		$this->assertSame( array(), Cluster::books( $page ) );
	}

	/**
	 * A page without a kind, an article or an FAQ gets a WebPage that is part of the WebSite; with an AboutPage it gets
	 * none of its own.
	 */
	public function test_plain_page_gets_a_web_page(): void {
		$page = $this->page( 'Opening hours' );
		$this->go_to( get_permalink( $page ) );
		$graph = Schema::current()['@graph'] ?? array();
		$nodes = array_values( wp_list_filter( $graph, array( '@type' => 'WebPage' ) ) );
		$this->assertCount( 1, $nodes, (string) wp_json_encode( $graph ) );
		$this->assertSame( array( '@id' => home_url( '/#website' ) ), $nodes[0]['isPartOf'] );
		$this->assertSame( get_permalink( $page ), $nodes[0]['url'] );

		self::structure( $page, array( 'kind' => 'about' ) );
		$this->go_to( get_permalink( $page ) );
		$this->assertSame( array(), wp_list_filter( Schema::current()['@graph'] ?? array(), array( '@type' => 'WebPage' ) ) );
	}

	/**
	 * The kinds about and contact give a page an AboutPage or a ContactPage with the organization as main entity.
	 */
	public function test_about_and_contact_pages(): void {
		foreach ( array(
			'about'   => 'AboutPage',
			'contact' => 'ContactPage',
		) as $kind => $type ) {
			$page = $this->page( ucfirst( $kind ) );
			$this->assertSame( 'live', self::structure( $page, array( 'kind' => $kind ) )['mode'] );
			$this->go_to( get_permalink( $page ) );
			$nodes = wp_list_filter( Schema::current()['@graph'] ?? array(), array( '@type' => $type ) );
			$this->assertCount( 1, $nodes, $kind );
			$this->assertSame( 'Bike Shop', reset( $nodes )['mainEntity']['name'] );
		}
	}

	/**
	 * A profile of set-organization (people) makes the founder, the author of an article without an account and the
	 * main entity of the ProfilePage on its page one Person with the same @id, job title, image, profiles and topics.
	 */
	public function test_person_profile(): void {
		$about = $this->page( 'Ada Example' );
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->apply(
			wp_get_ability( 'leitvia/set-organization' )->execute(
				array(
					'founder'   => 'Ada Example',
					'people'    => array(
						array(
							'name'        => 'Ada Example',
							'job_title'   => 'Founder',
							'description' => 'Builds websites since 2009.',
							'image'       => $image,
							'same_as'     => array( 'https://www.linkedin.com/in/ada-example', 'https://github.com/ada-example' ),
							'knows_about' => array( 'WordPress', 'Accessibility' ),
							'page'        => $about,
						),
					),
					'base_hash' => '',
				)
			)
		);
		$this->assertSame( 'Founder', leitvia_studio_organization_details()['people'][0]['job_title'] );
		$this->assert_rejected(
			'people',
			wp_get_ability( 'leitvia/set-organization' )->execute(
				array(
					'people'    => array(
						array(
							'name'  => 'Ada Example',
							'image' => $about,
						),
					),
					'base_hash' => '',
				)
			)
		);
		$id = home_url( '/#person-ada-example' );
		$this->assertSame( $id, Organization::node()['founder']['@id'] );

		$this->go_to( get_permalink( $about ) );
		$profile = wp_list_filter( Schema::current()['@graph'], array( '@type' => 'ProfilePage' ) );
		$this->assertCount( 1, $profile );
		$person = reset( $profile )['mainEntity'];
		$this->assertSame( array( $id, 'Founder', get_permalink( $about ), 2, array( 'WordPress', 'Accessibility' ) ), array( $person['@id'], $person['jobTitle'], $person['url'], count( $person['sameAs'] ), $person['knowsAbout'] ) );
		$this->assertStringContainsString( 'canola', $person['image'] );

		$post = self::factory()->post->create( array( 'post_title' => 'News' ) );
		update_post_meta( $post, Schema::AUTHOR_NAME_META, 'Ada Example' );
		$this->go_to( get_permalink( $post ) );
		$article = wp_list_filter( Schema::current()['@graph'], array( '@type' => 'NewsArticle' ) );
		$this->assertSame( $id, reset( $article )['author'][0]['@id'] );
		// The graph carries the person once: the founder of the publisher is a reference to the author.
		$this->assertSame( 'Founder', reset( $article )['author'][0]['jobTitle'] );
		$this->assertSame( array( '@id' => $id ), reset( $article )['publisher']['founder'] );
		$this->assertSame( 1, substr_count( (string) wp_json_encode( Schema::current() ), '"jobTitle"' ) );

		// A post that names another page as author page, such as a booking page, makes no second ProfilePage while
		// the person has a profile page; an author without one gets it there.
		$booking = $this->page( 'Book a call' );
		update_post_meta( $post, Schema::AUTHOR_PAGE_META, (string) $booking );
		$this->assertSame( '', Organization::person_of_page( $booking ) );
		$this->go_to( get_permalink( $booking ) );
		$this->assertSame( array(), wp_list_filter( Schema::current()['@graph'], array( '@type' => 'ProfilePage' ) ) );
		update_post_meta( $post, Schema::AUTHOR_NAME_META, 'Bea Guest' );
		$this->assertSame( 'Bea Guest', Organization::person_of_page( $booking ) );
	}

	/**
	 * Applies the change package of a write as an administrator: settings always wait for a person.
	 *
	 * @param mixed $result Result of the write.
	 */
	private function apply( $result ): void {
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( 'package', $result['mode'], wp_json_encode( $result ) );
		$agent = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$report = Packages::apply( $result['package'] );
		wp_set_current_user( $agent );
		$this->assertSame( 'applied', $report['state'], wp_json_encode( $report ) );
	}

	/**
	 * Asserts a rejection for invalid input with the reason.
	 *
	 * @param string $reason Reason.
	 * @param mixed  $result Result.
	 */
	private function assert_rejected( string $reason, $result ): void {
		$this->assertWPError( $result );
		$this->assertSame( $reason, $result->get_error_data()['reason'] ?? '', $result->get_error_message() );
	}
}
