<?php
/**
 * Structured data of Studio beside Rank Math, Yoast SEO and other SEO plugins.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Blocks\Schema_Nodes;
use LeitviaStudio\Gateway\Abilities\Seo;
use LeitviaStudio\News\Schema;
use LeitviaStudio\Organization\Organization;
use LeitviaStudio\Seo\Plugin_Graph;

/**
 * The SEO plugins are stubbed: the filter of Studio says one is active, and their graph goes through their own filter
 * (rank_math/json_ld, wpseo_schema_graph) as they hand it over. Rank Math encodes its graph with wp_kses_post_deep().
 */
class Test_Seo_Plugin_Graph extends WP_UnitTestCase {

	/**
	 * Filter of Rank Math for its graph.
	 */
	private const RANK_MATH = 'rank_math/json_ld';

	/**
	 * Pretty permalinks and an SEO plugin.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		add_filter( 'leitvia_studio_seo_plugin_active', '__return_true' );
	}

	/**
	 * Forgets nodes, the plugin and the settings.
	 */
	public function tear_down(): void {
		Plugin_Graph::reset();
		Schema_Nodes::reset();
		remove_all_filters( 'leitvia_studio_seo_plugin_active' );
		delete_option( 'leitvia_studio_settings' );
		parent::tear_down();
	}

	/**
	 * Opens a page or post with content and renders it, as the template does before wp_head.
	 *
	 * @param array<string, mixed> $args Post arguments.
	 */
	private function open( array $args ): int {
		$id = self::factory()->post->create( $args + array( 'post_type' => 'page' ) );
		$this->go_to( get_permalink( $id ) );
		Schema_Nodes::reset();
		do_blocks( (string) get_post_field( 'post_content', $id ) );
		return $id;
	}

	/**
	 * A FAQ block with an ampersand in a question.
	 */
	private static function faq(): string {
		return "<!-- wp:leitvia/faq -->\n<div class=\"wp-block-leitvia-faq\"><!-- wp:details -->\n<details class=\"wp-block-details\"><summary>Tickets &amp; times?</summary><!-- wp:paragraph -->\n<p>Daily from 10 to 18.</p>\n<!-- /wp:paragraph --></details>\n<!-- /wp:details --></div>\n<!-- /wp:leitvia/faq -->";
	}

	/**
	 * The graph of Rank Math for a page, as it hands it over: organization, WebPage and a NewsArticle by the
	 * organization.
	 *
	 * @return array<string, mixed>
	 */
	private static function rank_math_graph(): array {
		return array(
			'publisher'   => array(
				'@type' => 'Organization',
				'@id'   => Organization::id(),
				'name'  => 'Glass & Light',
			),
			'WebPage'     => array(
				'@type' => 'WebPage',
				'@id'   => home_url( '/page/#webpage' ),
			),
			'richSnippet' => array(
				'@type'     => 'NewsArticle',
				'author'    => array(
					'@id'  => Organization::id(),
					'name' => 'Glass & Light',
				),
				'publisher' => array( '@id' => Organization::id() ),
			),
		);
	}

	/**
	 * Rank Math: the FAQPage of the block goes into a script of its own with the & as it is, exactly once, not into the
	 * graph Rank Math encodes; wp_head prints it. A FAQPage Rank Math has itself wins.
	 */
	public function test_faq_beside_rank_math(): void {
		$this->open( array( 'post_content' => self::faq() ) );
		$data = wp_kses_post_deep( (array) apply_filters( self::RANK_MATH, self::rank_math_graph(), null ) );
		$this->assertNotContains( 'FAQPage', array_column( $data, '@type' ) );
		$head = get_echo( 'wp_head' );
		$this->assertSame( 1, substr_count( $head, 'application/ld+json' ) );
		$this->assertSame( 1, substr_count( $head, '"FAQPage"' ) );
		$this->assertStringContainsString( '"name":"Tickets & times?"', $head );
		$this->assertStringNotContainsString( '&amp;', $head );

		Plugin_Graph::reset();
		apply_filters( self::RANK_MATH, self::rank_math_graph() + array( 'faq' => array( '@type' => 'FAQPage' ) ), null );
		$this->assertStringNotContainsString( 'FAQPage', get_echo( array( Plugin_Graph::class, 'print_fallback' ) ) );
	}

	/**
	 * Rank Math adds WebSite, WebPage and the organization only for a post type with a schema in its settings: the page of
	 * any other type keeps them beside Studio, a post with a schema the person chose and a search do not.
	 */
	public function test_global_entities_beside_rank_math(): void {
		$id = $this->open( array() );
		$this->assertTrue( apply_filters( 'rank_math/schema/add_global_entities', false, null ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Hook of Rank Math.
		update_post_meta( $id, 'rank_math_rich_snippet', 'off' );
		$this->assertFalse( apply_filters( 'rank_math/schema/add_global_entities', false, null ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Hook of Rank Math.
		$this->go_to( home_url( '/?s=leitvia' ) );
		$this->assertFalse( apply_filters( 'rank_math/schema/add_global_entities', false, null ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Hook of Rank Math.
	}

	/**
	 * A page of the kind about: Rank Math gives it an AboutPage about the organization, with the editorial principles on
	 * the organization, and without the article it adds to every page; a rich snippet the person chose keeps it.
	 */
	public function test_about_page_beside_rank_math(): void {
		$editorial = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Editorial principles',
			)
		);
		update_option( 'leitvia_studio_settings', array( 'editorial_page' => $editorial ) );
		$id = $this->open( array( 'post_title' => 'About us' ) );
		update_post_meta( $id, '_leitvia_page_kind', 'about' );
		$data = (array) apply_filters( self::RANK_MATH, self::rank_math_graph(), null );
		$this->assertSame( 'AboutPage', $data['WebPage']['@type'] );
		$this->assertSame( array( '@id' => Organization::id() ), $data['WebPage']['mainEntity'] );
		$this->assertArrayNotHasKey( 'richSnippet', $data, 'an about page is no article' );
		$this->assertSame( get_permalink( $editorial ), $data['publisher']['publishingPrinciples'] );
		$this->assertSame( '', get_echo( array( Plugin_Graph::class, 'print_fallback' ) ), 'the organization of Rank Math is the main entity, nothing to add' );

		update_post_meta( $id, 'rank_math_rich_snippet', 'article' );
		$this->assertArrayHasKey( 'richSnippet', (array) apply_filters( self::RANK_MATH, self::rank_math_graph(), null ) );
	}

	/**
	 * Rank Math names the organization as author of a post: the author becomes the Person of the profile by @id, the
	 * Person with the address of the profile page goes into the script with its name unencoded.
	 */
	public function test_author_beside_rank_math(): void {
		$profile = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Mara & team',
			)
		);
		update_option(
			'leitvia_studio_settings',
			array(
				'organization_people' => array(
					array(
						'name' => 'Mara Lind & Co',
						'page' => $profile,
					),
				),
			)
		);
		$user = self::factory()->user->create(
			array(
				'role'         => 'author',
				'display_name' => 'Mara Lind & Co',
			)
		);
		$this->open(
			array(
				'post_type'   => 'post',
				'post_author' => $user,
			)
		);
		$data = (array) apply_filters( self::RANK_MATH, self::rank_math_graph(), null );
		$this->assertSame( array( '@id' => Organization::person_id( 'Mara Lind & Co' ) ), $data['richSnippet']['author'] );
		$script = get_echo( array( Plugin_Graph::class, 'print_fallback' ) );
		$this->assertStringContainsString( '"@type":"Person"', $script );
		$this->assertStringContainsString( '"name":"Mara Lind & Co"', $script );
		$this->assertStringContainsString( '"url":' . wp_json_encode( get_permalink( $profile ) ), $script );
	}

	/**
	 * Yoast SEO: the Person and the ProfilePage in its graph, a list; a page type set in Yoast wins.
	 */
	public function test_profile_page_and_author_beside_yoast(): void {
		$page = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Mara',
			)
		);
		update_option(
			'leitvia_studio_settings',
			array(
				'organization_people' => array(
					array(
						'name' => 'Mara Lind',
						'page' => $page,
					),
				),
			)
		);
		$this->go_to( get_permalink( $page ) );
		$graph = array(
			array(
				'@type' => 'Organization',
				'@id'   => Organization::id(),
			),
			array(
				'@type' => array( 'WebPage', 'FAQPage' ),
				'@id'   => get_permalink( $page ),
			),
		);
		$out   = (array) apply_filters( 'wpseo_schema_graph', $graph, null );
		$this->assertTrue( array_is_list( $out ) );
		$this->assertSame( array( 'ProfilePage', 'FAQPage' ), $out[1]['@type'] );
		$this->assertSame( Organization::person_id( 'Mara Lind' ), $out[1]['mainEntity']['@id'] );
		$this->assertSame( 'Person', $out[2]['@type'] );
		$this->assertSame( '', get_echo( array( Plugin_Graph::class, 'print_fallback' ) ), 'Yoast printed everything' );

		update_post_meta( $page, '_yoast_wpseo_schema_page_type', 'WebPage' );
		$this->assertSame( array( 'WebPage', 'FAQPage' ), ( (array) apply_filters( 'wpseo_schema_graph', $graph, null ) )[1]['@type'] );

		$user = self::factory()->user->create( array( 'display_name' => 'Mara Lind' ) );
		$this->open(
			array(
				'post_type'   => 'post',
				'post_author' => $user,
			)
		);
		$out = (array) apply_filters(
			'wpseo_schema_graph',
			array(
				array(
					'@type'  => 'Article',
					'author' => array( '@id' => home_url( '/#/schema/person/1' ) ),
				),
			),
			null
		);
		$this->assertSame( Organization::person_id( 'Mara Lind' ), $out[0]['author']['@id'] );
		$this->assertSame( get_permalink( $page ), $out[1]['url'] );
	}

	/**
	 * The schema type of leitvia/update-seo (Seo::SCHEMA_META): beside Rank Math a page type becomes the type of its
	 * WebPage before the kind, an article type that of its article; without an SEO plugin News\Schema prints the same,
	 * and none leaves the article out.
	 */
	public function test_stored_schema_type(): void {
		$id = $this->open( array( 'post_title' => 'Visit' ) );
		update_post_meta( $id, '_leitvia_page_kind', 'about' );
		update_post_meta( $id, Seo::SCHEMA_META, 'ContactPage' );
		$data = (array) apply_filters( self::RANK_MATH, self::rank_math_graph(), null );
		$this->assertSame( 'ContactPage', $data['WebPage']['@type'] );
		update_post_meta( $id, Seo::SCHEMA_META, 'TechArticle' );
		update_post_meta( $id, 'rank_math_rich_snippet', 'article' );
		$data = (array) apply_filters( self::RANK_MATH, self::rank_math_graph(), null );
		$this->assertSame( 'TechArticle', $data['richSnippet']['@type'] );
		$this->assertSame( 'AboutPage', $data['WebPage']['@type'], 'an article type keeps the type of the kind' );

		remove_all_filters( 'leitvia_studio_seo_plugin_active' );
		$this->assertContains( 'TechArticle', array_column( Schema::current()['@graph'], '@type' ) );
		update_post_meta( $id, Seo::SCHEMA_META, 'ContactPage' );
		$types = array_column( Schema::current()['@graph'], '@type' );
		$this->assertContains( 'ContactPage', $types );
		$this->assertNotContains( 'AboutPage', $types );
		$post = $this->open(
			array(
				'post_type'  => 'post',
				'post_title' => 'Note',
			)
		);
		$this->assertContains( 'NewsArticle', array_column( Schema::current()['@graph'], '@type' ) );
		update_post_meta( $post, Seo::SCHEMA_META, 'none' );
		$this->assertNotContains( 'NewsArticle', array_column( Schema::current()['@graph'], '@type' ) );
	}

	/**
	 * The graph of Rank Math as it builds it for a post: the schema of the post (rank_math_rich_snippet) off leaves only
	 * the BreadcrumbList, article takes the article type of the post (rank_math_snippet_article_type), empty without one,
	 * no schema gives the default of the post type, an Article. Then the filter rank_math/json_ld.
	 *
	 * @param int  $id      Post ID.
	 * @param bool $article Whether the post type has an article by default.
	 * @return array<string, mixed>
	 */
	private static function rank_math_stub( int $id, bool $article = true ): array {
		$snippet    = (string) get_post_meta( $id, 'rank_math_rich_snippet', true );
		$breadcrumb = array(
			'@type' => 'BreadcrumbList',
			'@id'   => get_permalink( $id ) . '#breadcrumb',
		);
		if ( 'off' === $snippet ) {
			return (array) apply_filters( self::RANK_MATH, array( 'BreadcrumbList' => $breadcrumb ), null );
		}
		$graph = array(
			'publisher'      => array(
				'@type' => 'Organization',
				'@id'   => Organization::id(),
				'name'  => 'Glass & Light',
			),
			'WebSite'        => array(
				'@type' => 'WebSite',
				'@id'   => home_url( '/#website' ),
			),
			'WebPage'        => array(
				'@type' => 'WebPage',
				'@id'   => get_permalink( $id ) . '#webpage',
			),
			'BreadcrumbList' => $breadcrumb,
		);
		if ( 'article' === $snippet || ( '' === $snippet && $article ) ) {
			$graph['richSnippet'] = array(
				'@type'    => 'article' === $snippet ? (string) get_post_meta( $id, 'rank_math_snippet_article_type', true ) : 'Article',
				'headline' => get_the_title( $id ),
			);
		}
		return (array) apply_filters( self::RANK_MATH, $graph, null );
	}

	/**
	 * Types of a graph of Rank Math by key.
	 *
	 * @param array<string, mixed> $graph Graph.
	 * @return array<string, mixed>
	 */
	private static function types( array $graph ): array {
		return array_map( static fn( array $node ) => $node['@type'] ?? null, $graph );
	}

	/**
	 * The type of leitvia/update-seo beside Rank Math as it really builds its graph: a page type and none keep
	 * Organization, WebSite and BreadcrumbList and drop the article, an article type sets the type of the article (the
	 * article of Studio goes into the script when the graph has none), and no node is ever left without a type.
	 */
	public function test_schema_type_beside_rank_math_stub(): void {
		$id = $this->open( array( 'post_title' => 'Contact' ) );
		update_post_meta( $id, Seo::SCHEMA_META, 'ContactPage' );
		$this->assertSame(
			array(
				'publisher'      => 'Organization',
				'WebSite'        => 'WebSite',
				'WebPage'        => 'ContactPage',
				'BreadcrumbList' => 'BreadcrumbList',
			),
			self::types( self::rank_math_stub( $id ) )
		);
		update_post_meta( $id, Seo::SCHEMA_META, 'none' );
		$this->assertSame( array( 'Organization', 'WebSite', 'WebPage', 'BreadcrumbList' ), array_values( self::types( self::rank_math_stub( $id ) ) ) );
		update_post_meta( $id, Seo::SCHEMA_META, 'TechArticle' );
		$this->assertSame( 'TechArticle', self::types( self::rank_math_stub( $id ) )['richSnippet'] );

		// The first schema_type wrote article to Rank Math without an article type: the article came out with "@type": "".
		update_post_meta( $id, 'rank_math_rich_snippet', 'article' );
		update_post_meta( $id, Seo::SCHEMA_META, 'Article' );
		$this->assertSame( 'Article', self::types( self::rank_math_stub( $id ) )['richSnippet'], 'never an empty type' );
		delete_post_meta( $id, Seo::SCHEMA_META );
		$this->assertSame( 'Article', self::types( self::rank_math_stub( $id ) )['richSnippet'] );

		Plugin_Graph::reset();
		$post = $this->open(
			array(
				'post_type'  => 'post',
				'post_title' => 'Field notes',
			)
		);
		update_post_meta( $post, Seo::SCHEMA_META, 'NewsArticle' );
		$this->assertArrayNotHasKey( 'richSnippet', self::rank_math_stub( $post, false ) );
		$script = get_echo( array( Plugin_Graph::class, 'print_fallback' ) );
		$this->assertStringContainsString( '"@type":"NewsArticle"', $script, 'the article of Studio where Rank Math has none' );
		$this->assertStringContainsString( '"headline":"Field notes"', $script );
	}

	/**
	 * Heal once per site: takes back off and article the first schema_type wrote beside its type, deletes empty
	 * rank_math_rich_snippet and _leitvia_schema_type, keeps a schema a person chose in Rank Math. Afterwards Rank Math
	 * prints the whole graph again.
	 */
	public function test_heal_schema_meta(): void {
		$off     = $this->open( array( 'post_title' => 'About' ) );
		$article = self::factory()->post->create();
		$empty   = self::factory()->post->create();
		$chosen  = self::factory()->post->create();
		update_post_meta( $off, 'rank_math_rich_snippet', 'off' );
		update_post_meta( $off, Seo::SCHEMA_META, 'AboutPage' );
		update_post_meta( $article, 'rank_math_rich_snippet', 'article' );
		update_post_meta( $article, Seo::SCHEMA_META, 'BlogPosting' );
		update_post_meta( $empty, 'rank_math_rich_snippet', '' );
		update_post_meta( $empty, Seo::SCHEMA_META, '' );
		update_post_meta( $chosen, 'rank_math_rich_snippet', 'off' );
		$this->assertSame( array( 'BreadcrumbList' ), array_values( self::types( self::rank_math_stub( $off ) ) ), 'the damage: only the BreadcrumbList' );

		delete_option( Plugin_Graph::HEALED_OPTION );
		Plugin_Graph::heal();
		foreach ( array( $off, $article, $empty ) as $id ) {
			$this->assertFalse( metadata_exists( 'post', $id, 'rank_math_rich_snippet' ) );
		}
		$this->assertFalse( metadata_exists( 'post', $empty, Seo::SCHEMA_META ) );
		$this->assertSame( 'AboutPage', get_post_meta( $off, Seo::SCHEMA_META, true ), 'the type itself stays' );
		$this->assertSame( 'off', get_post_meta( $chosen, 'rank_math_rich_snippet', true ), 'a schema the person chose stays' );
		$this->assertSame( array( 'Organization', 'WebSite', 'AboutPage', 'BreadcrumbList' ), array_values( self::types( self::rank_math_stub( $off ) ) ) );

		update_post_meta( $empty, 'rank_math_rich_snippet', '' );
		Plugin_Graph::heal();
		$this->assertTrue( metadata_exists( 'post', $empty, 'rank_math_rich_snippet' ), 'only once per site' );
	}

	/**
	 * Another SEO plugin, whose graph Studio cannot read: the FAQPage prints, the article and breadcrumbs of an add-on do
	 * not. Without an SEO plugin Schema_Nodes prints and this class nothing.
	 */
	public function test_other_plugin_and_none(): void {
		$this->open( array( 'post_content' => self::faq() ) );
		Schema_Nodes::add( array( '@type' => 'TechArticle' ) );
		Schema_Nodes::add( array( '@type' => 'BreadcrumbList' ) );
		$script = get_echo( array( Plugin_Graph::class, 'print_fallback' ) );
		$this->assertStringContainsString( '"FAQPage"', $script );
		$this->assertStringNotContainsString( 'TechArticle', $script );
		$this->assertStringNotContainsString( 'BreadcrumbList', $script );

		remove_all_filters( 'leitvia_studio_seo_plugin_active' );
		$this->assertSame( '', get_echo( array( Plugin_Graph::class, 'print_fallback' ) ) );
		$this->assertNotNull( Schema_Nodes::current() );
	}
}
