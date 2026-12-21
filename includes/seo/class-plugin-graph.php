<?php
/**
 * Structured data of Studio beside an SEO plugin.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Seo;

use LeitviaStudio\Blocks\Schema_Nodes;
use LeitviaStudio\News\Schema;
use LeitviaStudio\Organization\Organization;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * An SEO plugin prints the graph of a page (WebSite, WebPage, article, organization, breadcrumbs), so Studio prints
 * none of these then (News\Schema, Schema_Nodes). What only Studio knows still reaches the page:
 *
 * - The nodes of blocks and add-ons (leitvia_studio_schema_nodes: FAQPage, Review, Service, JobPosting and so on) the
 *   graph has no node of the same type for; an article of an add-on (TechArticle) counts as a second article and stays
 *   out. The BreadcrumbList the page shows when the plugin prints none, and the Service of a page (Cluster).
 * - In the graph itself: the WebPage of a page with the kind about or contact becomes an AboutPage or ContactPage, the
 *   page about a person a ProfilePage with the Person as main entity. Such a page is no article, so the article the
 *   plugin adds to every page (Rank Math) goes. The article of a post or article page names its author as the Person of
 *   Studio (Organization::person(), with the address of the profile page), and the organization of the plugin gets the
 *   editorial principles (publishingPrinciples). A type the person chose in the plugin for this page wins: the rich
 *   snippet of Rank Math (rank_math_rich_snippet) keeps the article, the page and article type of Yoast
 *   (_yoast_wpseo_schema_page_type, _yoast_wpseo_schema_article_type) the page type and the article.
 * - The type of leitvia/update-seo (Seo::SCHEMA_META) beside Rank Math: a page type becomes the type of its WebPage and
 *   drops the article, none drops the article, an article type becomes the type of its article (the article of Studio
 *   when the graph has none). Organization, WebSite and BreadcrumbList stay; a node without a type never stays.
 *
 * Yoast SEO takes the nodes into its graph (wpseo_schema_graph). Rank Math passes its graph through wp_kses_post_deep(),
 * which writes every & of a text as &amp;: only references (@id), types and addresses change in its graph, the nodes
 * with text go into a script of their own (print_fallback()), named by @id from the graph. Any other SEO plugin
 * (SEOPress, All in One SEO, The SEO Framework, Slim SEO) gets that script with the nodes of types such plugins never print, see
 * PLUGIN_TYPES. Without an SEO plugin News\Schema and Schema_Nodes print everything, this class prints nothing.
 */
final class Plugin_Graph {

	/**
	 * Types an SEO plugin prints itself: beside a plugin whose graph Studio cannot read, nodes of these stay out.
	 */
	public const PLUGIN_TYPES = array( 'WebSite', 'WebPage', 'CollectionPage', 'AboutPage', 'ContactPage', 'ProfilePage', 'Organization', 'LocalBusiness', 'Person', 'BreadcrumbList', 'Article', 'NewsArticle', 'BlogPosting', 'TechArticle' );

	/**
	 * Article types: a page carries one article, so one of the graph keeps ours out.
	 */
	public const ARTICLES = array( 'Article', 'NewsArticle', 'BlogPosting', 'TechArticle', 'Report', 'ScholarlyArticle' );

	/**
	 * Whether Rank Math or Yoast took the nodes of this request.
	 *
	 * @var bool
	 */
	private static bool $handed = false;

	/**
	 * Nodes Rank Math left to the script of print_fallback().
	 *
	 * @var list<array<string, mixed>>
	 */
	private static array $own = array();

	/**
	 * Rank Math: references, types and addresses in its graph, the nodes with text into the script of print_fallback().
	 * Runs on rank_math/json_ld, priority 99, after Rank Math added its own nodes.
	 *
	 * @param mixed $data Nodes by key.
	 * @return mixed
	 */
	public static function rank_math( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		[ $data, self::$own ] = self::pick( $data, true );
		return $data;
	}

	/**
	 * Rank Math leaves WebSite, WebPage and the organization out of the page of a post type it has no schema for (a type
	 * registered after its setup, such as docs or offering, or one set to none): a node of Studio there named an
	 * organization the page never defined. The graph of the site stays; a schema a person chose for the post
	 * (rank_math_rich_snippet) decides as before. Runs on rank_math/schema/add_global_entities.
	 *
	 * @param mixed $add Whether Rank Math adds them.
	 * @return mixed
	 */
	public static function global_entities( $add ) {
		return $add || ( is_singular() && ! metadata_exists( 'post', get_queried_object_id(), 'rank_math_rich_snippet' ) );
	}

	/**
	 * Yoast SEO: the nodes in its graph, a list. Runs on wpseo_schema_graph.
	 *
	 * @param mixed $graph Nodes.
	 * @return mixed
	 */
	public static function yoast( $graph ) {
		if ( ! is_array( $graph ) ) {
			return $graph;
		}
		[ $graph, $nodes ] = self::pick( $graph, false );
		return array_values( array_merge( $graph, $nodes ) );
	}

	/**
	 * Prints the nodes Rank Math left out, or beside another SEO plugin the nodes of types it never prints. Runs on
	 * wp_head, priority 99, after the head of the SEO plugins.
	 */
	public static function print_fallback(): void {
		$nodes = match ( true ) {
			self::$handed                      => self::$own,
			leitvia_studio_seo_plugin_active() => array_values( array_filter( Schema_Nodes::nodes(), static fn( array $node ): bool => ! array_intersect( (array) ( $node['@type'] ?? array() ), self::PLUGIN_TYPES ) ) ),
			default                            => array(),
		};
		if ( $nodes ) {
			$data = array(
				'@context' => 'https://schema.org',
				'@graph'   => $nodes,
			);
			// JSON_HEX_TAG writes < and > as unicode escapes, so no text can close the script element.
			wp_print_inline_script_tag( (string) wp_json_encode( $data, JSON_HEX_TAG ), array( 'type' => 'application/ld+json' ) );
		}
	}

	/**
	 * Option that marks heal() as done on this site.
	 */
	public const HEALED_OPTION = 'leitvia_studio_schema_meta_healed';

	/**
	 * Once per site: takes back the schema of Rank Math that the first version of leitvia/update-seo schema_type wrote
	 * (rank_math_rich_snippet off for a page type or none, article for an article type), which left only the
	 * BreadcrumbList or an article without a type in its graph, and deletes the empty values its rollback wrote in place
	 * of missing ones. A schema a person chose in Rank Math stays, so does every other value. Runs on init.
	 */
	public static function heal(): void {
		if ( get_option( self::HEALED_OPTION ) ) {
			return;
		}
		global $wpdb;
		$meta = \LeitviaStudio\Gateway\Abilities\Seo::SCHEMA_META;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one pass over the meta of every post, once per site.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.post_id, r.meta_key, r.meta_value, l.meta_value AS type FROM {$wpdb->postmeta} r LEFT JOIN {$wpdb->postmeta} l ON l.post_id = r.post_id AND l.meta_key = %s WHERE r.meta_key IN ( 'rank_math_rich_snippet', %s ) AND r.meta_value IN ( '', 'off', 'article' )",
				$meta,
				$meta
			)
		);
		foreach ( (array) $rows as $row ) {
			$type    = (string) $row->type;
			$article = in_array( $type, \LeitviaStudio\Gateway\Abilities\Seo::ARTICLE_TYPES, true );
			$ours    = '' !== $type && 'rank_math_rich_snippet' === $row->meta_key && ( $article ? 'article' : 'off' ) === $row->meta_value;
			if ( '' === $row->meta_value || $ours ) {
				delete_post_meta( (int) $row->post_id, (string) $row->meta_key );
			}
		}
		update_option( self::HEALED_OPTION, 1, true );
	}

	/**
	 * Forgets what the SEO plugin took, for tests and a second request in the same process.
	 */
	public static function reset(): void {
		self::$handed = false;
		self::$own    = array();
	}

	/**
	 * The graph of the plugin with the changes of the class docblock, and the nodes of Studio it does not have.
	 *
	 * @param array<int|string, mixed> $graph     Nodes of the plugin, by key or as a list.
	 * @param bool                     $rank_math Whether the graph is that of Rank Math, which has no meta for the type of
	 *                                            its WebPage: the type of leitvia/update-seo goes in here. Yoast SEO
	 *                                            reads its own meta, which update-seo writes as well.
	 * @return array{0: array<int|string, mixed>, 1: list<array<string, mixed>>}
	 */
	private static function pick( array $graph, bool $rank_math ): array {
		self::$handed = true;
		$types        = array();
		$ids          = array();
		foreach ( $graph as $node ) {
			if ( is_array( $node ) ) {
				$types = array_merge( $types, (array) ( $node['@type'] ?? array() ) );
				$ids[] = (string) ( $node['@id'] ?? '' );
			}
		}
		$has   = static fn( array $of ): bool => (bool) array_intersect( $of, $types ) || ( array_intersect( $of, self::ARTICLES ) && array_intersect( $types, self::ARTICLES ) );
		$nodes = array_values( array_filter( Schema_Nodes::nodes(), static fn( array $node ): bool => ! $has( (array) ( $node['@type'] ?? array() ) ) ) );
		$post  = get_queried_object();
		if ( ! leitvia_studio_setting( 'news_schema' ) || ! $post instanceof WP_Post || ! is_singular() ) {
			return array( $graph, $nodes );
		}
		$organization = in_array( Organization::id(), $ids, true ) ? array( '@id' => Organization::id() ) : null;
		$visible      = $has( array( 'BreadcrumbList' ) ) ? null : Schema::visible_breadcrumbs();
		$service      = 'page' === $post->post_type ? Cluster::service_node( $post, $organization ?? Organization::node() ) : null;
		// Books of the page, unless the SEO plugin prints a Book itself.
		$books        = 'page' === $post->post_type && ! $has( array( 'Book' ) ) ? Cluster::book_nodes( $post ) : array();
		$nodes        = array_merge( $nodes, array_values( array_filter( array( $visible, $service ) ) ), $books );
		$chosen       = static fn( string $key ): bool => '' !== (string) get_post_meta( $post->ID, $key, true );
		$page         = 'page' === $post->post_type ? Schema::page_node( $post ) : null;
		$set          = $rank_math ? \LeitviaStudio\Gateway\Abilities\Seo::stored_schema_type( $post->ID ) : '';
		$page_type    = in_array( $set, \LeitviaStudio\Gateway\Abilities\Seo::PAGE_TYPES, true ) ? $set : '';
		$article_type = in_array( $set, \LeitviaStudio\Gateway\Abilities\Seo::ARTICLE_TYPES, true ) ? $set : '';
		// A type set with leitvia/update-seo decides: an article type keeps the article, a page type and none drop it.
		$keep_article = '' !== $set ? '' !== $article_type : ! $page || Schema::is_article_page( $post ) || $chosen( 'rank_math_rich_snippet' ) || $chosen( '_yoast_wpseo_schema_article_type' );
		$author       = $keep_article ? Schema::article( $post )['author'][0] : array();
		$person       = isset( $author['@type'] ) ? $author : null;
		$principles   = Schema::editorial_url();
		$articles     = 0;
		foreach ( $graph as $key => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$of = array_filter( array_map( 'strval', (array) ( $node['@type'] ?? array() ) ) );
			if ( ! $of ) {
				// A node without a type is invalid: Rank Math prints its article so when the article type of the post is
				// empty. With an article to keep it becomes one, else it goes.
				if ( ! $keep_article || ( ! isset( $node['headline'] ) && 'richSnippet' !== $key ) ) {
					unset( $graph[ $key ] );
					continue;
				}
				$of                     = array( '' !== $article_type ? $article_type : 'Article' );
				$graph[ $key ]['@type'] = $of[0];
			}
			if ( array_intersect( $of, self::ARTICLES ) ) {
				if ( ! $keep_article ) {
					unset( $graph[ $key ] );
					continue;
				}
				++$articles;
				if ( '' !== $article_type ) {
					$graph[ $key ]['@type'] = $article_type;
				}
				// The author by reference only: a name in the graph of Rank Math would come back with &amp;.
				if ( $person || ( $organization && isset( $author['@id'] ) ) ) {
					$graph[ $key ]['author'] = array( '@id' => (string) $author['@id'] );
				}
			}
			// The type set with leitvia/update-seo wins over the kind of the page.
			$as = '' !== $page_type ? $page_type : (string) ( $page['@type'] ?? '' );
			if ( '' !== $as && in_array( 'WebPage', $of, true ) && ! $chosen( '_yoast_wpseo_schema_page_type' ) ) {
				$graph[ $key ]['@type'] = 1 === count( $of ) ? $as : array_map( static fn( string $type ): string => 'WebPage' === $type ? $as : $type, $of );
			}
			if ( $page && in_array( 'WebPage', $of, true ) && ! $chosen( '_yoast_wpseo_schema_page_type' ) ) {
				$entity = (array) $page['mainEntity'];
				if ( 'Person' === ( $entity['@type'] ?? '' ) ) {
					$person = $entity;
				} elseif ( ! $organization ) {
					$nodes[] = $entity;
				}
				$graph[ $key ]['mainEntity'] = array( '@id' => (string) ( $entity['@id'] ?? Organization::id() ) );
			}
			if ( '' !== $principles && Organization::id() === ( $node['@id'] ?? '' ) && ! isset( $node['publishingPrinciples'] ) ) {
				$graph[ $key ]['publishingPrinciples'] = $principles;
			}
		}
		// An article type the graph has no article for (Rank Math without a schema for this post type): the article of
		// Studio, into the script of print_fallback() like every node with text.
		if ( '' !== $article_type && ! $articles && ! array_filter( $nodes, static fn( array $node ): bool => (bool) array_intersect( (array) ( $node['@type'] ?? array() ), self::ARTICLES ) ) ) {
			$nodes[] = array( '@type' => $article_type ) + Schema::article( $post );
		}
		if ( $person ) {
			$nodes[] = $person;
		}
		return array( $graph, $nodes );
	}
}
