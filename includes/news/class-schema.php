<?php
/**
 * JSON-LD for posts, author archives and the front page.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\News;

use WP_Post;
use WP_Term;
use WP_User;
use LeitviaStudio\Organization\Organization;

defined( 'ABSPATH' ) || exit;

/**
 * Prints one JSON-LD block in the head, always an @graph: on single posts the article (NewsArticle for news posts, see
 * is_news(), else BlogPosting) with author and publisher plus a BreadcrumbList; on the posts page, on category and
 * tag archives and on date archives a CollectionPage listing the posts of the page, on the term archives with a
 * BreadcrumbList; on pages a
 * BreadcrumbList through their parents or hubs, the Service or SoftwareApplication they offer (Seo\Cluster) and, by
 * their kind, an AboutPage or ContactPage, or a ProfilePage on the page about a person (page_node()); a ProfilePage on
 * author archives; on the front page a WebSite that names the organization by @id and the organization as a node of
 * its own, an Organization or a LocalBusiness with address, opening hours and profiles from the settings
 * (Organization). Off with the setting news_schema and whenever an SEO plugin is active, so a page never carries two
 * article nodes; beside Rank Math and Yoast SEO, Seo\Plugin_Graph gives their graph the page type, the author and
 * the editorial principles from here. Every Person carries the @id of Organization::person_id(), so founder, author and profile name one
 * person. Open Graph is Head, the news sitemap Sitemap.
 */
final class Schema {

	/**
	 * Smallest publisher logo, width and height in pixels.
	 */
	public const LOGO_MIN = 112;

	/**
	 * Smallest width of an original that stands in for missing crops, the width of the crops in Image_Sizes.
	 */
	public const IMAGE_MIN_WIDTH = 1200;

	/**
	 * Longest headline Google asks for in article structured data, in characters.
	 */
	public const HEADLINE_MAX = 110;

	/**
	 * Items of the breadcrumbs block of this request, see remember_breadcrumbs().
	 *
	 * @var array<int, mixed>
	 */
	private static array $trail = array();

	/**
	 * Prints the JSON-LD for the current request. Runs on wp_head.
	 */
	public static function print(): void {
		$data = self::current();
		if ( $data ) {
			// JSON_HEX_TAG writes < and > as unicode escapes, so no title can close the script element.
			wp_print_inline_script_tag( (string) wp_json_encode( $data, JSON_HEX_TAG ), array( 'type' => 'application/ld+json' ) );
			// The graph holds the nodes of the blocks already.
			remove_action( 'wp_head', array( \LeitviaStudio\Blocks\Schema_Nodes::class, 'print' ), 11 );
		}
	}

	/**
	 * Structured data for the current request as one @graph, null when there is none to print.
	 *
	 * @return array{"@context": string, "@graph": list<array<string, mixed>>}|null
	 */
	public static function current(): ?array {
		if ( ! leitvia_studio_setting( 'news_schema' ) || leitvia_studio_seo_plugin_active() ) {
			return null;
		}
		$object = get_queried_object();
		$nodes  = array();
		if ( is_front_page() ) {
			$nodes = array( self::website(), self::organization() );
		} elseif ( is_singular( 'post' ) && $object instanceof WP_Post ) {
			$nodes = array( self::article( $object ), self::breadcrumbs( $object ) );
		} elseif ( is_author() && $object instanceof WP_User ) {
			$nodes = array( self::profile_page( $object ) );
		} elseif ( is_home() ) {
			$nodes = array( self::collection_page( null ) );
		} elseif ( ( is_category() || is_tag() ) && $object instanceof WP_Term ) {
			$nodes = array( self::collection_page( $object ), self::breadcrumbs( $object ) );
		} elseif ( is_date() ) {
			$nodes = array( self::collection_page( null, self::date_archive() ) );
		} elseif ( is_page() && $object instanceof WP_Post ) {
			$nodes = array_values( array_filter( array( self::page_node( $object ), self::is_article_page( $object ) ? self::article( $object ) : null, \LeitviaStudio\Seo\Cluster::trail( $object ), \LeitviaStudio\Seo\Cluster::service_node( $object, self::organization() ), ...\LeitviaStudio\Seo\Cluster::book_nodes( $object ) ) ) );
		}
		$nodes = $object instanceof WP_Post && is_singular() ? self::typed( $nodes, $object ) : $nodes;
		// The trail the page shows wins over the computed one and gives pages and entries of other types theirs.
		$visible = is_front_page() ? null : self::visible_breadcrumbs();
		if ( $visible ) {
			$nodes   = array_values( array_filter( $nodes, static fn( array $node ): bool => 'BreadcrumbList' !== $node['@type'] ) );
			$nodes[] = $visible;
		}
		// One graph per page: the nodes of blocks (FAQPage, Review) join it, every page node is part of the WebSite, and
		// the WebSite stands on every page under one @id.
		$nodes = array_merge( $nodes, \LeitviaStudio\Blocks\Schema_Nodes::nodes() );
		// A page without a kind of its own, an article or an FAQ still gets its page node, so every page is part of the
		// WebSite; schema type none set for the post keeps it out.
		$typed = array_filter( $nodes, static fn( array $node ): bool => is_string( $node['@type'] ?? null ) && ( str_ends_with( $node['@type'], 'Page' ) || in_array( $node['@type'], array( 'Article', 'NewsArticle', 'BlogPosting', 'TechArticle' ), true ) ) );
		if ( ! is_front_page() && is_page() && $object instanceof WP_Post && ! $typed && 'none' !== \LeitviaStudio\Gateway\Abilities\Seo::stored_schema_type( $object->ID ) ) {
			$nodes[] = array(
				'@type'      => 'WebPage',
				'url'        => (string) get_permalink( $object ),
				'name'       => self::text( get_the_title( $object ) ),
				'inLanguage' => self::language( self::locale( $object ) ),
			);
		}
		foreach ( $nodes as $index => $node ) {
			if ( is_string( $node['@type'] ?? null ) && str_ends_with( $node['@type'], 'Page' ) ) {
				$nodes[ $index ] += array( 'isPartOf' => array( '@id' => self::website_id() ) );
			}
		}
		if ( ! is_front_page() ) {
			$nodes[] = self::website();
		}
		$nodes = \LeitviaStudio\Blocks\Schema_Nodes::merged( $nodes );
		return $nodes ? array(
			'@context' => 'https://schema.org',
			'@graph'   => $nodes,
		) : null;
	}

	/**
	 * Nodes with the schema type set for the post by leitvia/update-seo (Seo::stored_schema_type()): none drops the
	 * article, an article type gives the article that type (a page gets one), a page type drops the article and gives
	 * the page node that type (a page node of its own where the post has none). '' keeps the nodes.
	 *
	 * @param list<array<string, mixed>> $nodes Nodes.
	 * @param WP_Post                    $post  Post or page.
	 * @return list<array<string, mixed>>
	 */
	public static function typed( array $nodes, WP_Post $post ): array {
		$type = \LeitviaStudio\Gateway\Abilities\Seo::stored_schema_type( $post->ID );
		if ( '' === $type ) {
			return $nodes;
		}
		$article  = in_array( $type, \LeitviaStudio\Gateway\Abilities\Seo::ARTICLE_TYPES, true );
		$articles = array( 'Article', 'NewsArticle', 'BlogPosting', 'TechArticle' );
		$found    = false;
		foreach ( $nodes as $index => $node ) {
			if ( in_array( $node['@type'] ?? '', $articles, true ) ) {
				if ( ! $article ) {
					unset( $nodes[ $index ] );
					continue;
				}
				$nodes[ $index ]['@type'] = $type;
				$found                    = true;
			} elseif ( ! $article && 'none' !== $type && in_array( $node['@type'] ?? '', array( 'AboutPage', 'ContactPage', 'ProfilePage' ), true ) ) {
				$nodes[ $index ]['@type'] = $type;
				$found                    = true;
			}
		}
		if ( ! $found && 'none' !== $type ) {
			$nodes[] = $article ? array( '@type' => $type ) + self::article( $post ) : array(
				'@type'      => $type,
				'url'        => (string) get_permalink( $post ),
				'name'       => self::text( get_the_title( $post ) ),
				'inLanguage' => self::language( self::locale( $post ) ),
			);
		}
		return array_values( $nodes );
	}

	/**
	 * Whether a post is news: a post (post type post) in one of the categories of the setting news_categories, or any
	 * post while that setting is empty.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function is_news( WP_Post $post ): bool {
		if ( 'post' !== $post->post_type ) {
			return false;
		}
		/**
		 * Categories whose posts are news articles (NewsArticle instead of BlogPosting, entries of the news sitemap).
		 * Empty makes every post news.
		 *
		 * @param array<int|string> $categories Category IDs, slugs or names. Default the setting news_categories.
		 */
		$news = (array) apply_filters( 'leitvia_studio_news_categories', (array) leitvia_studio_setting( 'news_categories' ) );
		return ! $news || has_category( $news, $post );
	}

	/**
	 * Whether a page is an article under a page address: composed with the page frame article or given the template
	 * page-article. It shows author and dates as a post does, and its structured data is an Article.
	 *
	 * @param WP_Post $post Page.
	 */
	public static function is_article_page( WP_Post $post ): bool {
		return 'page' === $post->post_type && ( 'article' === get_post_meta( $post->ID, \LeitviaStudio\Gateway\Composition::FRAME_META, true ) || 'page-article' === get_page_template_slug( $post ) );
	}

	/**
	 * A page with the frame article and the default template takes the template page-article of the theme, when the
	 * theme has one: set-page-structure can mark a page as an article without touching its template. Runs on
	 * page_template_hierarchy.
	 *
	 * @param mixed $templates Template candidates.
	 * @return mixed
	 */
	public static function article_page_template( $templates ) {
		$post = get_queried_object();
		if ( ! is_array( $templates ) || ! $post instanceof WP_Post || '' !== get_page_template_slug( $post ) || ! self::is_article_page( $post ) ) {
			return $templates;
		}
		array_unshift( $templates, 'page-article.php' );
		return $templates;
	}

	/**
	 * NewsArticle for news posts (is_news()), Article for an article page (is_article_page()), else BlogPosting.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	public static function article( WP_Post $post ): array {
		$url  = (string) get_permalink( $post );
		$data = array(
			'@type'               => self::is_news( $post ) ? 'NewsArticle' : ( 'page' === $post->post_type ? 'Article' : 'BlogPosting' ),
			'headline'            => self::headline( self::text( get_the_title( $post ) ) ),
			'url'                 => $url,
			'mainEntityOfPage'    => array(
				'@type' => 'WebPage',
				'@id'   => $url,
			),
			// The same calls as the datetime attribute of the post date block, ISO 8601 with the site's offset.
			'datePublished'       => get_the_date( 'c', $post ),
			'dateModified'        => get_the_modified_date( 'c', $post ),
			'inLanguage'          => self::language( self::locale( $post ) ),
			'isAccessibleForFree' => true,
			'author'              => array( self::author( $post ) ),
			'publisher'           => self::organization(),
		);
		// An account that carries the name of the organization writes for it: the author is the organization, no person.
		if ( 0 === strcasecmp( (string) ( $data['author'][0]['name'] ?? $data['publisher']['name'] ), (string) $data['publisher']['name'] ) ) {
			$data['author'] = array( array( '@id' => Organization::id() ) );
		}
		$excerpt = self::text( $post->post_excerpt );
		if ( '' !== $excerpt ) {
			$data['description'] = $excerpt;
		}
		$section = self::section( $post );
		if ( $section ) {
			$data['articleSection'] = self::text( $section->name );
		}
		$thumbnail = (int) get_post_thumbnail_id( $post );
		$thumbnail = (int) get_theme_mod( 'custom_logo' ) !== $thumbnail ? $thumbnail : 0;
		$images    = $thumbnail ? Image_Sizes::urls( $thumbnail ) : array();
		// An image uploaded before Studio registered its crops has none of them: the original stands in when it is at
		// least as wide as the crops.
		$original = $thumbnail && ! $images ? wp_get_attachment_image_src( $thumbnail, 'full' ) : false;
		if ( $original && $original[1] >= self::IMAGE_MIN_WIDTH ) {
			$images = array( $original[0] );
		}
		if ( $images ) {
			$data['image'] = $images;
		}
		return $data;
	}

	/**
	 * Name and address of the year, month or day archive of the request.
	 *
	 * @return array{name: string, url: string}
	 */
	public static function date_archive(): array {
		$year  = (int) get_query_var( 'year' );
		$month = (int) get_query_var( 'monthnum' );
		$day   = (int) get_query_var( 'day' );
		return array(
			'name' => self::text( wp_strip_all_tags( get_the_archive_title() ) ),
			'url'  => (string) ( is_day() ? get_day_link( $year, $month, $day ) : ( is_month() ? get_month_link( $year, $month ) : get_year_link( $year ) ) ),
		);
	}

	/**
	 * CollectionPage of the posts page, a category or tag archive or a date archive: title, address, language and the
	 * posts of the main query in their order, after the lead post the theme shows above the list of a category.
	 *
	 * @param WP_Term|null                          $term    Category or tag of the archive, null for the posts page.
	 * @param array{name: string, url: string}|null $archive Name and address of a date archive (date_archive()).
	 * @return array<string, mixed>
	 */
	public static function collection_page( ?WP_Term $term, ?array $archive = null ): array {
		global $wp_query;
		$page  = (int) get_option( 'page_for_posts' );
		$posts = array_values( (array) ( $wp_query->posts ?? array() ) );
		// The theme takes the lead post out of the main query and shows it on the first page only.
		$lead = function_exists( 'Leitvia\category_lead' ) && ! is_paged() ? \Leitvia\category_lead() : 0;
		if ( $lead ) {
			array_unshift( $posts, $lead );
		}
		$items = array();
		foreach ( $posts as $index => $post ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'url'      => (string) get_permalink( $post ),
			);
		}
		return array(
			'@type'      => 'CollectionPage',
			'name'       => $archive ? $archive['name'] : self::text( $term ? $term->name : ( $page ? get_the_title( $page ) : get_bloginfo( 'name' ) ) ),
			'url'        => $archive ? $archive['url'] : ( $term ? self::term_link( $term ) : ( $page ? (string) get_permalink( $page ) : home_url( '/' ) ) ),
			'inLanguage' => self::language( get_locale() ),
			'mainEntity' => array(
				'@type'           => 'ItemList',
				'itemListElement' => $items,
			),
		);
	}

	/**
	 * BreadcrumbList of a post or a category or tag archive: start page, posts page when there is one, the category of
	 * the post (as in articleSection) or the archive term, then the post.
	 *
	 * @param WP_Post|WP_Term $target Post or term.
	 * @return array<string, mixed>
	 */
	public static function breadcrumbs( WP_Post|WP_Term $target ): array {
		$trail = array( array( self::text( get_bloginfo( 'name' ) ), home_url( '/' ) ) );
		$page  = (int) get_option( 'page_for_posts' );
		if ( $page && 'publish' === get_post_status( $page ) ) {
			$trail[] = array( self::text( get_the_title( $page ) ), (string) get_permalink( $page ) );
		}
		$term = $target instanceof WP_Post ? self::section( $target ) : $target;
		if ( $term ) {
			$trail[] = array( self::text( $term->name ), self::term_link( $term ) );
		}
		if ( $target instanceof WP_Post ) {
			$trail[] = array( self::text( get_the_title( $target ) ), (string) get_permalink( $target ) );
		}
		// A posts page named like the category ("News" and the category News) gives two neighbours with one name. The
		// earlier one stays, unless the later one is the target itself; the theme drops the same crumb on screen.
		$last = count( $trail ) - 1;
		for ( $i = $last; $i > 0; $i-- ) {
			if ( isset( $trail[ $i ], $trail[ $i - 1 ] ) && 0 === strcasecmp( $trail[ $i ][0], $trail[ $i - 1 ][0] ) ) {
				unset( $trail[ $i === $last ? $i - 1 : $i ] );
			}
		}
		$items = array();
		foreach ( array_values( $trail ) as $index => list( $name, $url ) ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'name'     => $name,
				'item'     => $url,
			);
		}
		return array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		);
	}

	/**
	 * Remembers the items of the breadcrumbs block as the page prints them. Runs last on block_core_breadcrumbs_items;
	 * the template renders before wp_head, so print() finds them.
	 *
	 * @param mixed $items Breadcrumb items, each with label and, except for the current page, url.
	 * @return mixed
	 */
	public static function remember_breadcrumbs( $items ) {
		self::$trail = is_array( $items ) ? $items : array();
		return $items;
	}

	/**
	 * A new request starts without a trail (action wp).
	 */
	public static function forget_breadcrumbs(): void {
		self::$trail = array();
	}

	/**
	 * BreadcrumbList from the breadcrumbs the page shows, so both name the same trail; null when the page shows none
	 * or a single item. The current page has no link on screen; here it carries its own address, as the computed trail
	 * does, so a reader that requires item on every entry takes the list. A step without a link before the last (a
	 * group without a page of its own, Cluster::CRUMB_GROUP_META) is text on screen only and stays out.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function visible_breadcrumbs(): ?array {
		$items  = array();
		$object = get_queried_object();
		$here   = $object instanceof WP_Post ? (string) get_permalink( $object ) : ( $object instanceof WP_Term ? self::term_link( $object ) : '' );
		$end    = array_key_last( self::$trail );
		foreach ( self::$trail as $index => $crumb ) {
			$name = is_array( $crumb ) && ( $index === $end || '' !== (string) ( $crumb['url'] ?? '' ) ) ? self::text( (string) ( $crumb['label'] ?? '' ) ) : '';
			if ( '' !== $name ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => count( $items ) + 1,
					'name'     => $name,
				) + array_filter( array( 'item' => (string) ( $crumb['url'] ?? '' ) ) );
			}
		}
		$last = count( $items ) - 1;
		if ( $last > 0 && ! isset( $items[ $last ]['item'] ) && '' !== $here ) {
			$items[ $last ]['item'] = $here;
		}
		return count( $items ) > 1 ? array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		) : null;
	}

	/**
	 * Address of the page of the setting editorial_page (its translation under Polylang), '' when it is not published.
	 * Without the setting the only published page with the page kind editorial (in the current language under
	 * Polylang); with none or several, ''. The theme reads it through the filter leitvia_editorial_url.
	 */
	public static function editorial_url(): string {
		$page = (int) leitvia_studio_setting( 'editorial_page' );
		if ( ! $page ) {
			return self::kind_url( 'editorial' );
		}
		$translated = function_exists( 'pll_get_post' ) ? (int) pll_get_post( $page ) : 0;
		$page       = $translated ? $translated : $page;
		return 'publish' === get_post_status( $page ) ? (string) get_permalink( $page ) : '';
	}

	/**
	 * Address of the only published page of a page kind (in the current language under Polylang); with none or several,
	 * ''.
	 *
	 * @param string $kind Page kind of set-page-structure.
	 */
	private static function kind_url( string $kind ): string {
		$pages = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => 'publish',
				'posts_per_page'   => 2,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'meta_key'         => '_leitvia_page_kind', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Few pages carry a kind.
				'meta_value'       => $kind, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Same.
				'suppress_filters' => false,
			)
		);
		return 1 === count( $pages ) ? (string) get_permalink( (int) $pages[0] ) : '';
	}

	/**
	 * Page that speaks for the organization as author: the editorial guidelines (editorial_url()), else the only page
	 * of the kind about; '' without one.
	 */
	public static function organization_url(): string {
		$url = self::editorial_url();
		return '' !== $url ? $url : self::kind_url( 'about' );
	}

	/**
	 * Whether an author of that public name writes as the organization: no profile of the name while the site keeps
	 * profiles with pages (leitvia/set-organization people), such as an editorial account "Editorial team".
	 *
	 * @param string $name Public name of the author.
	 */
	public static function writes_as_organization( string $name ): bool {
		return ! Organization::profile( $name ) && (bool) array_filter( array_column( Organization::people(), 'page' ) );
	}

	/**
	 * Locale of a post: its Polylang language, else the site locale.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function locale( WP_Post $post ): string {
		// A page whose text is in another language than the site names it (set-page-structure language).
		$tag = \LeitviaStudio\Seo\Content_Language::of( $post->ID );
		if ( '' !== $tag ) {
			return str_replace( '-', '_', $tag );
		}
		$locale = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $post->ID, 'locale' ) : '';
		return is_string( $locale ) && '' !== $locale ? $locale : get_locale();
	}

	/**
	 * BCP 47 tag of a WordPress locale: de_DE and de_DE_formal give de-DE, fr gives fr.
	 *
	 * @param string $locale WordPress locale.
	 */
	public static function language( string $locale ): string {
		$parts = explode( '_', $locale );
		return isset( $parts[1] ) && preg_match( '/^[A-Z]{2}$/', $parts[1] ) ? $parts[0] . '-' . $parts[1] : $parts[0];
	}

	/**
	 * Address of a term archive, '' when there is none.
	 *
	 * @param WP_Term $term Term.
	 */
	private static function term_link( WP_Term $term ): string {
		$link = get_term_link( $term );
		return is_string( $link ) ? $link : '';
	}

	/**
	 * Category that names the section of a post: its first category, none when that is only the default category.
	 *
	 * @param WP_Post $post Post.
	 */
	private static function section( WP_Post $post ): ?WP_Term {
		$categories = get_the_category( $post->ID );
		if ( ! $categories || ( 1 === count( $categories ) && (int) get_option( 'default_category' ) === $categories[0]->term_id ) ) {
			return null;
		}
		return $categories[0];
	}

	/**
	 * ProfilePage of an author archive.
	 *
	 * @param WP_User $user Author.
	 * @return array<string, mixed>
	 */
	public static function profile_page( WP_User $user ): array {
		return array(
			'@type'      => 'ProfilePage',
			'mainEntity' => self::person( $user->ID, false ),
		);
	}

	/**
	 * Page types of the page kinds of set-page-structure that schema.org has a type of WebPage for.
	 */
	public const KIND_TYPES = array(
		'about'   => 'AboutPage',
		'contact' => 'ContactPage',
	);

	/**
	 * WebPage node of a page that is about someone or something: a ProfilePage with the Person as main entity on the
	 * page about a person (Organization::person_of_page()), else an AboutPage or ContactPage by its kind (KIND_TYPES)
	 * with the organization as main entity; null for other pages.
	 *
	 * @param WP_Post $page Page.
	 * @return array<string, mixed>|null
	 */
	public static function page_node( WP_Post $page ): ?array {
		$url    = (string) get_permalink( $page );
		$person = Organization::person_of_page( $page->ID );
		$type   = '' !== $person ? 'ProfilePage' : ( self::KIND_TYPES[ (string) get_post_meta( $page->ID, '_leitvia_page_kind', true ) ] ?? '' );
		if ( '' === $type ) {
			return null;
		}
		return array(
			'@type'      => $type,
			'url'        => $url,
			'name'       => self::text( get_the_title( $page ) ),
			'inLanguage' => self::language( self::locale( $page ) ),
			'mainEntity' => '' !== $person ? Organization::person( $person, $url ) : self::organization(),
		);
	}

	/**
	 * The @id of the WebSite, the same on every page.
	 */
	public static function website_id(): string {
		return home_url( '/#website' );
	}

	/**
	 * WebSite of every page: @id (website_id()), name, address, tagline when there is one, the organization by its @id.
	 *
	 * @return array<string, mixed>
	 */
	public static function website(): array {
		$data        = array(
			'@type'     => 'WebSite',
			'@id'       => self::website_id(),
			'name'      => self::text( get_bloginfo( 'name' ) ),
			'url'       => home_url( '/' ),
			'publisher' => array( '@id' => Organization::id() ),
		);
		$description = self::text( get_bloginfo( 'description' ) );
		if ( '' !== $description ) {
			$data['description'] = $description;
		}
		return $data;
	}

	/**
	 * Post meta with the name of an author without an account, from a migration (leitvia/import-post author_name).
	 */
	public const AUTHOR_NAME_META = '_leitvia_author_name';

	/**
	 * Post meta with the ID of a page about the author of AUTHOR_NAME_META (leitvia/update-content author_page).
	 */
	public const AUTHOR_PAGE_META = '_leitvia_author_page';

	/**
	 * A headline of at most HEADLINE_MAX characters: a longer title is cut at the last word that fits, with an
	 * ellipsis.
	 *
	 * @param string $title Plain title.
	 */
	public static function headline( string $title ): string {
		if ( mb_strlen( $title ) <= self::HEADLINE_MAX ) {
			return $title;
		}
		$cut   = mb_substr( $title, 0, self::HEADLINE_MAX - 1 );
		$space = mb_strrpos( $cut, ' ' );
		return rtrim( false !== $space && $space > self::HEADLINE_MAX / 2 ? mb_substr( $cut, 0, $space ) : $cut, ' ,;:.-' ) . '…';
	}

	/**
	 * Address of the published page about the author of a post without an account (AUTHOR_PAGE_META), '' without one.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function author_page_url( WP_Post $post ): string {
		$page = (int) get_post_meta( $post->ID, self::AUTHOR_PAGE_META, true );
		return $page && 'page' === get_post_type( $page ) && 'publish' === get_post_status( $page ) ? (string) get_permalink( $page ) : '';
	}

	/**
	 * The author link of a post whose author has no account and a page of their own (AUTHOR_PAGE_META) leads to that
	 * page, in the byline and the author box as in the structured data; without one to the page of the profile of that
	 * name, else to the archive of a user with that public name, else nowhere (archive_of()). A user account whose public name has a profile
	 * with a published page (leitvia/set-organization people) links to that page on every post instead of the author
	 * archive, without a write per post. An account that writes as the organization (writes_as_organization(), as the
	 * structured data has it) links to the page of the organization (organization_url()), without one to nothing, so
	 * the byline never leads to an archive whose address carries the login. Runs on author_link, after
	 * Model\Author_Name::link().
	 *
	 * @param mixed $link    Address of the author archive.
	 * @param mixed $user_id User ID.
	 * @return mixed
	 */
	public static function author_link( $link, $user_id = 0 ) {
		$post = get_post();
		$own  = $post && (int) $user_id === (int) $post->post_author ? trim( (string) get_post_meta( $post->ID, self::AUTHOR_NAME_META, true ) ) : '';
		if ( '' !== $own ) {
			$page = self::author_page_url( $post );
			$page = '' !== $page ? $page : Organization::page( $own );
			// shortcut: no archive of its own for a name without an account; the name links nowhere unless a user has it.
			return '' !== $page ? $page : self::archive_of( $own, (int) $user_id, (string) $link );
		}
		if ( ! (int) $user_id ) {
			return $link;
		}
		$name = \LeitviaStudio\Model\Author_Name::of( (int) $user_id );
		$page = Organization::page( $name );
		if ( '' !== $page ) {
			return $page;
		}
		return self::writes_as_organization( $name ) ? self::organization_url() : $link;
	}

	/**
	 * Address of the author archive of the user whose public name is the name of an author without an account, ''
	 * without one: the archive of the user who wrote the post only when that user has the name.
	 *
	 * @param string $name    Name of AUTHOR_NAME_META.
	 * @param int    $user_id Author of the post.
	 * @param string $link    Address of the archive of that author.
	 */
	private static function archive_of( string $name, int $user_id, string $link ): string {
		if ( \LeitviaStudio\Model\Author_Name::of( $user_id ) === $name ) {
			return $link;
		}
		$users = get_users(
			array(
				'search'         => $name,
				'search_columns' => array( 'display_name' ),
				'number'         => 5,
				'fields'         => 'ID',
			)
		);
		foreach ( $users as $id ) {
			if ( \LeitviaStudio\Model\Author_Name::of( (int) $id ) === $name ) {
				return (string) get_author_posts_url( (int) $id );
			}
		}
		return '';
	}

	/**
	 * The author of a post: the Person of a name without an account (AUTHOR_NAME_META) with the address of their page
	 * (AUTHOR_PAGE_META) when there is one, else of its user.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private static function author( WP_Post $post ): array {
		$name = self::text( (string) get_post_meta( $post->ID, self::AUTHOR_NAME_META, true ) );
		return '' !== $name ? Organization::person( $name, self::author_page_url( $post ) ) : self::person( (int) $post->post_author );
	}

	/**
	 * The author name of a post that names an author without an account shows that name, as core/post-author-name and
	 * the byline print it. Runs on get_the_author_display_name.
	 *
	 * @param mixed $name    Display name.
	 * @param mixed $user_id User ID asked for, false for the author of the current post.
	 * @return mixed
	 */
	public static function author_name( $name, $user_id = false ) {
		$post = get_post();
		if ( ! $post || ( $user_id && (int) $user_id !== (int) $post->post_author ) ) {
			return $name;
		}
		$own = (string) get_post_meta( $post->ID, self::AUTHOR_NAME_META, true );
		return '' !== $own ? $own : $name;
	}

	/**
	 * The biography of an author is the description of the profile of the same name (Organization::people()), where it
	 * has one: core/post-author-biography and the author box show the text of leitvia/set-organization in place of the
	 * field of the user account, which no ability writes. The name is the one the byline shows, so an author without
	 * an account gets the text of its own profile and without one none: the biography of the account that wrote the post
	 * belongs to someone else. Screens of the admin keep the stored one. Runs on get_the_author_description.
	 *
	 * @param mixed $text    Biography of the account.
	 * @param mixed $user_id User ID asked for, false for the author of the current post.
	 * @return mixed
	 */
	public static function author_description( $text, $user_id = false ) {
		if ( is_admin() ) {
			return $text;
		}
		$profile = Organization::profile( (string) get_the_author_meta( 'display_name', $user_id ) );
		if ( $profile && '' !== $profile['description'] ) {
			return $profile['description'];
		}
		// An author archive is about the account itself, whatever name its latest post carries.
		$post = is_author() ? null : get_post();
		if ( ! $post || ( $user_id && (int) $user_id !== (int) $post->post_author ) ) {
			return $text;
		}
		$own = trim( (string) get_post_meta( $post->ID, self::AUTHOR_NAME_META, true ) );
		return '' === $own || \LeitviaStudio\Model\Author_Name::of( (int) $post->post_author ) === $own ? $text : '';
	}

	/**
	 * Person of a user account: the profile of the same name (Organization::person(), the address of its page as url)
	 * with the author archive as url where it has no page and the biography of the account where it has none. The
	 * website of the account goes in as sameAs only with the setting author_website (a private site needs consent). As
	 * author of an article, an account without a profile while the site keeps profiles with pages (an editorial account
	 * such as "Editorial team") is the organization, so no person of that name shows up.
	 *
	 * @param int  $user_id   User ID.
	 * @param bool $as_author Whether the node is the author of an article; false for the person of an author archive.
	 * @return array<string, mixed>
	 */
	private static function person( int $user_id, bool $as_author = true ): array {
		$name = self::text( get_the_author_meta( 'display_name', $user_id ) );
		if ( $as_author && self::writes_as_organization( $name ) ) {
			return array( '@id' => Organization::id() );
		}
		$website = leitvia_studio_setting( 'author_website' ) ? esc_url_raw( (string) get_the_author_meta( 'user_url', $user_id ) ) : '';
		return Organization::person(
			$name,
			get_author_posts_url( $user_id ),
			array(
				'description' => self::text( get_the_author_meta( 'description', $user_id ) ),
				'sameAs'      => '' !== $website ? array( $website ) : array(),
			)
		);
	}

	/**
	 * The organization node (Organization::node()) with the editorial principles (editorial_url()) when there are some:
	 * the publisher of articles and the node of its own on the front page.
	 *
	 * @return array<string, mixed>
	 */
	private static function organization(): array {
		$organization = Organization::node();
		$principles   = self::editorial_url();
		if ( '' !== $principles ) {
			$organization['publishingPrinciples'] = $principles;
		}
		return $organization;
	}

	/**
	 * Plain text as readers see it: shortcodes resolved (a price in a sentence), no tags, entities decoded, no soft
	 * hyphens.
	 *
	 * @param string $html Text that may contain markup, shortcodes or entities.
	 */
	public static function text( string $html ): string {
		$html = str_contains( $html, '[' ) ? do_shortcode( $html ) : $html;
		return trim( str_replace( "\u{AD}", '', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}
}
