<?php
/**
 * SEO abilities: read and write the search data of posts, pages and entries through the active SEO plugin.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway\Abilities;

use LeitviaStudio\Gateway\Abilities;
use LeitviaStudio\Gateway\Block_Edit;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Outline;
use LeitviaStudio\Gateway\Rejection;
use LeitviaStudio\Gateway\Scope;
use LeitviaStudio\Gateway\Composition;
use LeitviaStudio\Organization\Organization;
use LeitviaStudio\Seo\Cluster;
use LeitviaStudio\Seo\Content_Language;
use LeitviaStudio\Seo\Related_News;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities leitvia/get-seo, leitvia/update-seo and leitvia/set-page-structure (page frame, hub and service of a page,
 * see Seo\Cluster). A small adapter maps title, description, robots and the social
 * fields to the post meta of Yoast SEO, Rank Math, SEOPress or The SEO Framework. The meta keys that update-seo writes
 * belong to the state of a content type (Content::state()), so they are hashed, packaged and rolled back like a title.
 * Title and description of categories, tags and other terms go to the term meta of Rank Math, SEOPress or Leitvia
 * Studio (TERM_META, part of the state of a term, Pipeline::term_meta()) or to the option of Yoast SEO (YOAST_TERMS).
 */
final class Seo {

	/**
	 * Most posts per call of get-seo.
	 */
	public const MAX_POSTS = 50;

	/**
	 * Most posts or terms per call of update-seo with items.
	 */
	public const MAX_ITEMS = 25;

	/**
	 * Most characters of a title and range of a description; search engines cut longer ones.
	 */
	public const TITLE_MAX = 60;

	/**
	 * Most characters of the title of the front page, which often joins the name of the site and its claim.
	 */
	public const FRONT_TITLE_MAX = 75;

	public const DESCRIPTION_MIN = 50;

	public const DESCRIPTION_MAX = 160;

	/**
	 * Most characters of a description derived from the text of a post; search engines show about this many.
	 */
	public const SUGGESTED_MAX = 155;

	/**
	 * Most characters of an Open Graph title and description; networks cut longer ones in the preview of a link.
	 */
	public const OG_TITLE_MAX = 90;

	public const OG_DESCRIPTION_MAX = 200;

	/**
	 * Option with SEO title and description of the archives of content types without an SEO plugin, by post type:
	 * array( '<type>' => array( 'title' => …, 'description' => … ) ). update-seo with archive writes it, News\Head prints it.
	 */
	public const ARCHIVE_OPTION = 'leitvia_studio_archive_seo';

	/**
	 * Supported SEO plugins: constant that marks them active, name, meta key per field and the value that switches
	 * noindex or nofollow on. Rank Math keeps robots as one list. All in One SEO keeps its data in a table of its own,
	 * Slim SEO in one meta field (slim_seo): both are detected so nothing writes or prints beside them, but not read. leitvia is no plugin: without an SEO plugin Studio keeps
	 * the fields itself and News\Head prints them.
	 */
	public const PLUGINS = array(
		'yoast'     => array(
			'constant' => 'WPSEO_VERSION',
			'name'     => 'Yoast SEO',
			'on'       => '1',
			'meta'     => array(
				'title'          => '_yoast_wpseo_title',
				'description'    => '_yoast_wpseo_metadesc',
				'noindex'        => '_yoast_wpseo_meta-robots-noindex',
				'nofollow'       => '_yoast_wpseo_meta-robots-nofollow',
				'canonical'      => '_yoast_wpseo_canonical',
				'og_title'       => '_yoast_wpseo_opengraph-title',
				'og_description' => '_yoast_wpseo_opengraph-description',
				'og_image'       => '_yoast_wpseo_opengraph-image',
				'focus_keyword'  => '_yoast_wpseo_focuskw',
				'schema'         => '_yoast_wpseo_schema_page_type',
				'article_schema' => '_yoast_wpseo_schema_article_type',
			),
		),
		'rank-math' => array(
			'constant' => 'RANK_MATH_VERSION',
			'name'     => 'Rank Math',
			'on'       => '',
			'meta'     => array(
				'title'          => 'rank_math_title',
				'description'    => 'rank_math_description',
				'robots'         => 'rank_math_robots',
				'canonical'      => 'rank_math_canonical_url',
				'og_title'       => 'rank_math_facebook_title',
				'og_description' => 'rank_math_facebook_description',
				'og_image'       => 'rank_math_facebook_image',
				'focus_keyword'  => 'rank_math_focus_keyword',
				'schema'         => 'rank_math_rich_snippet',
			),
		),
		'seopress'  => array(
			'constant' => 'SEOPRESS_VERSION',
			'name'     => 'SEOPress',
			'on'       => 'yes',
			'meta'     => array(
				'title'          => '_seopress_titles_title',
				'description'    => '_seopress_titles_desc',
				'noindex'        => '_seopress_robots_index',
				'nofollow'       => '_seopress_robots_follow',
				'canonical'      => '_seopress_robots_canonical',
				'og_title'       => '_seopress_social_fb_title',
				'og_description' => '_seopress_social_fb_desc',
				'og_image'       => '_seopress_social_fb_img',
				'focus_keyword'  => '_seopress_analysis_target_kw',
			),
		),
		'tsf'       => array(
			'constant' => 'THE_SEO_FRAMEWORK_VERSION',
			'name'     => 'The SEO Framework',
			'on'       => '1',
			'meta'     => array(
				'title'          => '_genesis_title',
				'description'    => '_genesis_description',
				'noindex'        => '_genesis_noindex',
				'nofollow'       => '_genesis_nofollow',
				'canonical'      => '_genesis_canonical_uri',
				'og_title'       => '_open_graph_title',
				'og_description' => '_open_graph_description',
				'og_image'       => '_social_image_url',
			),
		),
		'aioseo'    => array(
			'constant' => 'AIOSEO_VERSION',
			'name'     => 'All in One SEO',
			'on'       => '',
			'meta'     => array(),
		),
		'slim-seo'  => array(
			'constant' => 'SLIM_SEO_VER',
			'name'     => 'Slim SEO',
			'on'       => '',
			'meta'     => array(),
		),
		'leitvia'   => array(
			'constant' => 'LEITVIA_STUDIO_NO_SEO_PLUGIN',
			'name'     => 'Leitvia Studio',
			'on'       => '1',
			'meta'     => array(
				'title'          => '_leitvia_seo_title',
				'description'    => '_leitvia_seo_description',
				'noindex'        => '_leitvia_seo_noindex',
				'nofollow'       => '_leitvia_seo_nofollow',
				'og_title'       => '_leitvia_seo_og_title',
				'og_description' => '_leitvia_seo_og_description',
				'og_image'       => '_leitvia_seo_og_image',
				'schema'         => self::SCHEMA_META,
			),
		),
	);

	/**
	 * Term meta of SEO title and description of a term by plugin. Yoast SEO keeps them in the option YOAST_TERMS, The
	 * SEO Framework in one array of term meta, which the pipeline does not write.
	 */
	public const TERM_META = array(
		'rank-math' => array(
			'title'       => 'rank_math_title',
			'description' => 'rank_math_description',
		),
		'seopress'  => array(
			'title'       => '_seopress_titles_title',
			'description' => '_seopress_titles_desc',
		),
		'leitvia'   => array(
			'title'       => '_leitvia_seo_title',
			'description' => '_leitvia_seo_description',
		),
	);

	/**
	 * Option of Yoast SEO with the SEO data of terms: array( '<taxonomy>' => array( <term ID> => array( 'wpseo_title' =>
	 * …, 'wpseo_desc' => … ) ) ).
	 */
	public const YOAST_TERMS = 'wpseo_taxonomy_meta';

	/**
	 * Keys of YOAST_TERMS by field.
	 */
	private const YOAST_FIELDS = array(
		'title'       => 'wpseo_title',
		'description' => 'wpseo_desc',
	);

	/**
	 * Fields update-seo writes.
	 */
	private const WRITABLE = array( 'title', 'description', 'noindex', 'nofollow', 'robots', 'og_title', 'og_description', 'og_image', 'schema', 'article_schema' );

	/**
	 * Post meta with the schema type update-seo set (schema_type), '' for the default. Leitvia Studio prints it without
	 * an SEO plugin and hands it to the graph of Rank Math and Yoast SEO; read it with stored_schema_type().
	 */
	public const SCHEMA_META = '_leitvia_schema_type';

	/**
	 * Types of WebPage schema_type takes: the page itself is the thing, it carries no article.
	 */
	public const PAGE_TYPES = array( 'WebPage', 'AboutPage', 'ContactPage', 'ProfilePage', 'FAQPage', 'CollectionPage', 'ItemPage' );

	/**
	 * Types of Article schema_type takes.
	 */
	public const ARTICLE_TYPES = array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' );

	/**
	 * Every value of schema_type: a page type, an article type, none for no article and no type of its own (the plain
	 * WebPage of the SEO plugin), '' for the default of the plugin or of Leitvia Studio.
	 */
	public const SCHEMA_TYPES = array( '', 'none', 'WebPage', 'AboutPage', 'ContactPage', 'ProfilePage', 'FAQPage', 'CollectionPage', 'ItemPage', 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' );

	/**
	 * Post meta of the schema types of every plugin: part of the state of a post, counted by Hashes only once set.
	 */
	public const SCHEMA_KEYS = array( self::SCHEMA_META, '_yoast_wpseo_schema_page_type', '_yoast_wpseo_schema_article_type', 'rank_math_rich_snippet' );

	/**
	 * Plugins whose schema type update-seo writes: Yoast SEO and Rank Math in their own meta and graph, Leitvia Studio
	 * without an SEO plugin. SEOPress and The SEO Framework keep schema in settings of their own.
	 */
	private const SCHEMA_PLUGINS = array( 'yoast', 'rank-math', 'leitvia' );

	/**
	 * Number words in English, German, French and Spanish by number, as alternatives of a pattern: a page that writes
	 * sixteen says 16 (unsupported()).
	 * shortcut: 0 to 20, the tens, 100 and 1000 only; compounds such as dreiundzwanzig need digits on the page.
	 */
	private const NUMBER_WORDS = array(
		0    => 'zero|null|zéro|cero',
		1    => 'one|eins?|eine|un|une|uno|una',
		2    => 'two|zwei|deux|dos',
		3    => 'three|drei|trois|tres',
		4    => 'four|vier|quatre|cuatro',
		5    => 'five|fünf|cinq|cinco',
		6    => 'six|sechs|seis',
		7    => 'seven|sieben|sept|siete',
		8    => 'eight|acht|huit|ocho',
		9    => 'nine|neun|neuf|nueve',
		10   => 'ten|zehn|dix|diez',
		11   => 'eleven|elf|onze|once',
		12   => 'twelve|zwölf|douze|doce',
		13   => 'thirteen|dreizehn|treize|trece',
		14   => 'fourteen|vierzehn|quatorze|catorce',
		15   => 'fifteen|fünfzehn|quinze|quince',
		16   => 'sixteen|sechzehn|seize|dieciséis',
		17   => 'seventeen|siebzehn|dix-sept|diecisiete',
		18   => 'eighteen|achtzehn|dix-huit|dieciocho',
		19   => 'nineteen|neunzehn|dix-neuf|diecinueve',
		20   => 'twenty|zwanzig|vingt|veinte',
		30   => 'thirty|dreißig|trente|treinta',
		40   => 'forty|vierzig|quarante|cuarenta',
		50   => 'fifty|fünfzig|cinquante|cincuenta',
		60   => 'sixty|sechzig|soixante|sesenta',
		70   => 'seventy|siebzig|soixante-dix|setenta',
		80   => 'eighty|achtzig|quatre-vingts?|ochenta',
		90   => 'ninety|neunzig|quatre-vingt-dix|noventa',
		100  => 'hundred|hundert|cent|cien|ciento',
		1000 => 'thousand|tausend|mille|mil',
	);

	/**
	 * Texts update-seo writes, checked for length and facts.
	 */
	private const TEXTS = array( 'title', 'description', 'og_title', 'og_description' );

	/**
	 * Common variables of title templates per SEO plugin, by what they print: the title of the post or term, the
	 * separator, the name of the site and the number of the page (empty on the first one), see printed_length().
	 */
	private const TITLE_VARS = array(
		'yoast'     => array(
			'%%title%%'    => 'title',
			'%%sep%%'      => 'sep',
			'%%sitename%%' => 'site',
			'%%page%%'     => 'page',
		),
		'rank-math' => array(
			'%title%'    => 'title',
			'%sep%'      => 'sep',
			'%sitename%' => 'site',
			'%page%'     => 'page',
		),
		'seopress'  => array(
			'%%post_title%%'         => 'title',
			'%%sep%%'                => 'sep',
			'%%sitetitle%%'          => 'site',
			'%%current_pagination%%' => 'page',
		),
	);

	/**
	 * Registers the abilities. Runs on leitvia_studio_init.
	 */
	public static function register(): void {
		add_action( 'update_option_' . self::YOAST_TERMS, array( self::class, 'yoast_terms_changed' ), 10, 2 );
		$string = array( 'type' => 'string' );
		$bool   = array( 'type' => 'boolean' );
		$source = array(
			'type' => 'string',
			'enum' => array( 'stored', 'excerpt', 'term_description', 'content', 'template', 'none' ),
		);
		// What the plugin prints, see effective().
		$effective = array(
			'type'       => array( 'object', 'null' ),
			'properties' => array(
				'title'       => $string,
				'description' => $string,
				'source'      => array(
					'type'       => 'object',
					'properties' => array(
						'title'       => $source,
						'description' => $source,
					),
				),
			),
		);
		Abilities::read(
			'leitvia/get-seo',
			__( 'Get SEO data', 'leitvia-studio' ),
			__( 'Returns the SEO data of posts, pages, entries and terms from the active SEO plugin (Yoast SEO, Rank Math, SEOPress, The SEO Framework) or from Leitvia Studio without one: title, description, canonical, robots, Open Graph, schema type and what the page prints (effective). Also the details of the organization, redirects, llms.txt and robots.txt with their hashes. hash is the base_hash of leitvia/update-seo.', 'leitvia-studio' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'posts'   => array(
						'type'        => 'array',
						'minItems'    => 1,
						'maxItems'    => self::MAX_POSTS,
						'description' => __( 'IDs of posts, pages or entries from leitvia/list-content.', 'leitvia-studio' ),
						'items'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'terms'   => array(
						'type'        => 'array',
						'minItems'    => 1,
						'maxItems'    => self::MAX_POSTS,
						'description' => __( 'IDs of categories, tags or other terms from terms_of of leitvia/list-content.', 'leitvia-studio' ),
						'items'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'probe'   => array(
						'type'        => 'boolean',
						'description' => __( 'true fetches /llms.txt and /robots.txt from the site itself and reports their HTTP status under llms.status and robots.status.', 'leitvia-studio' ),
					),
					'preview' => array(
						'type'        => 'boolean',
						'description' => __( 'true adds the text of llms.txt (llms.preview, when it is asked for) and of robots.txt (robots.preview) as the site serves them once it is open to search engines, so they can be checked on a closed site before it goes live.', 'leitvia-studio' ),
					),
				),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'plugin'                 => array(
						'type'       => array( 'object', 'null' ),
						'properties' => array(
							'key'      => $string,
							'name'     => $string,
							'writable' => $bool,
						),
					),
					'notice'                 => $string,
					'items'                  => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'post'        => array( 'type' => 'integer' ),
								'type'        => $string,
								'status'      => $string,
								'title'       => $string,
								'url'         => $string,
								'hash'        => $string,
								'seo'         => array( 'type' => array( 'object', 'null' ) ),
								'effective'   => $effective,
								'defaults'    => array( 'type' => 'object' ),
								'schema_type' => array(
									'type' => array( 'string', 'null' ),
									'enum' => array_merge( array_values( array_filter( self::SCHEMA_TYPES ) ), array( null ) ),
								),
								'structure'   => array( 'type' => 'object' ),
							),
						),
					),
					'skipped'                => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
					'terms'                  => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'term'      => array( 'type' => 'integer' ),
								'taxonomy'  => $string,
								'name'      => $string,
								'url'       => $string,
								'hash'      => $string,
								'seo'       => array( 'type' => array( 'object', 'null' ) ),
								'effective' => $effective,
							),
						),
					),
					'indexable'              => $bool,
					'news_sitemap'           => array( 'type' => array( 'string', 'null' ) ),
					'news_sitemap_held_back' => $string,
					'redirects'              => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
					'llms'                   => array( 'type' => 'object' ),
					'robots'                 => array( 'type' => 'object' ),
					'news'                   => array(
						'type'        => 'object',
						'description' => __( 'The settings news_schema (schema) and news_categories (categories) of leitvia/set-organization.', 'leitvia-studio' ),
					),
					'organization_hash'      => $string + array( 'description' => __( 'Hash of the organization settings, the base_hash of leitvia/set-organization; writes of other settings leave it as it is.', 'leitvia-studio' ) ),
					'organization_languages' => array(
						'type'        => 'object',
						'description' => __( 'With Polylang: the values of set-organization language by language slug, which pages in that language show in place of organization.', 'leitvia-studio' ),
					),
					'organization'           => array(
						'type'       => 'object',
						'properties' => array(
							'type'             => array(
								'type' => 'string',
								'enum' => Organization::TYPES,
							),
							'name'             => $string,
							'url'              => $string,
							'description'      => $string,
							'logo'             => array( 'type' => 'integer' ),
							'street'           => $string,
							'postal_code'      => $string,
							'city'             => $string,
							'country'          => $string,
							'phone'            => $string,
							'email'            => $string,
							'contact_type'     => $string,
							'founding_date'    => $string,
							'founder'          => $string,
							'geo'              => array(
								'type'  => 'array',
								'items' => array( 'type' => 'number' ),
							),
							'copyright_since'  => $string,
							'copyright_holder' => $string,
							'area_served'      => array(
								'type'  => 'array',
								'items' => $string,
							),
							'opening_hours'    => array(
								'type'  => 'array',
								'items' => array(
									'type'       => 'object',
									'properties' => array(
										'days'   => array(
											'type'  => 'array',
											'items' => array(
												'type' => 'string',
												'enum' => Organization::DAYS,
											),
										),
										'opens'  => $string,
										'closes' => $string,
									),
								),
							),
							'same_as'          => array(
								'type'  => 'array',
								'items' => $string,
							),
							'people'           => array(
								'type'  => 'array',
								'items' => array( 'type' => 'object' ),
							),
							'aggregate_rating' => array( 'type' => array( 'object', 'null' ) ),
						),
					),
				),
			),
			array( self::class, 'get' ),
			details: __( 'Returns the SEO data of posts, pages and entries from the active SEO plugin. Supported are Yoast SEO, Rank Math, SEOPress and The SEO Framework. Per item: title, meta description, canonical, noindex, nofollow, Open Graph title, description and image, focus keyword and schema type. schema_type is the type set with leitvia/update-seo (a page type such as AboutPage, an article type such as NewsArticle, or none for no article), else what the SEO plugin keeps for the post, else the article type Leitvia Studio prints for a post without an SEO plugin (NewsArticle or BlogPosting); null where the plugin uses its default; structure holds the page frame, hub, service and offerings of a page (leitvia/set-page-structure). indexable says whether the site is open to search engines, news_sitemap is the address of the news sitemap of Leitvia Studio or null and news_sitemap_held_back why it is not served (site closed to search engines, setting off, another news sitemap plugin), an empty string while it is served; organization_hash is the base_hash of leitvia/set-organization, organization holds its details: type, name, url, description, logo (media ID, 0 for the logo of the header), address, phone, email, founding date, founder, people (profiles of persons), start year and holder of the copyright line, area served, opening hours, profiles and aggregate_rating. redirects lists the rows of leitvia/set-redirects, llms whether llms.txt was asked for (requested) and is served (enabled), held_back why a requested file is not served (site closed to search engines, SEO plugin), its address, which software answers it (served_by: studio, rank_math, yoast, file for a file in the root folder, none), whether Leitvia Studio serves it while an SEO plugin is active (take_over), summary, extra pages, the number of latest posts (news), the Disallow paths of robots.txt (disallow), whether AI crawlers may crawl and hash, the base_hash of leitvia/set-llms. robots says who answers robots.txt (served_by: WordPress or file), its address and, per AI crawler, whether the rules allow it (ai_crawlers, read from the robots.txt as WordPress builds it with every plugin, or from the file). With probe true both addresses are fetched from the site itself and status gives the HTTP status (0 when the request failed), so a server that answers 404 before WordPress shows; without it status is null. An empty value means the plugin falls back to its template. effective is what the page prints: title, description and source per field (stored, excerpt, term_description, content, template, none); null with SEOPress and The SEO Framework. defaults holds what WordPress itself would print and a description suggested from the excerpt; without an SEO plugin plugin names Leitvia Studio, with an unsupported one seo is null, and notice says why. hash is the base_hash of leitvia/update-seo. terms reads categories, tags and other terms by ID (terms_of of leitvia/list-content): name, taxonomy, address, hash, seo with the title and description the plugin keeps for the term (null where Leitvia Studio cannot read them) and effective. IDs that are no readable content or term come back under skipped.', 'leitvia-studio' )
		);
		$seo_fields = array(
			'post'           => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => __( 'Post ID from leitvia/list-content.', 'leitvia-studio' ),
			),
			'term'           => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => __( 'In place of post: the ID of a category, tag or other term from terms_of of leitvia/list-content; takes title and description only.', 'leitvia-studio' ),
			),
			'archive'        => array(
				'type'        => 'string',
				'maxLength'   => 20,
				'description' => __( 'In place of post: the key of a content type whose archive (the overview at its address, such as /docs/) takes the title and description, without an SEO plugin only. base_hash is empty then; like every setting it waits in a change package for a person.', 'leitvia-studio' ),
			),
			'title'          => array(
				'type'      => 'string',
				'maxLength' => 200,
			),
			'keep_length'    => array(
				'type'        => 'boolean',
				'description' => __( 'true takes a longer title as it is, for a title that ranks on the old site and moves along unchanged; the length is no reason to refuse then. Never for a new title.', 'leitvia-studio' ),
			),
			'description'    => array(
				'type'      => 'string',
				'maxLength' => 500,
			),
			'noindex'        => array(
				'type'        => 'boolean',
				'description' => __( 'Keep the page out of search results. false hands it back to the default of the plugin.', 'leitvia-studio' ),
			),
			'nofollow'       => array(
				'type'        => 'boolean',
				'description' => __( 'Ask search engines not to follow the links of the page.', 'leitvia-studio' ),
			),
			'og_title'       => array(
				'type'      => 'string',
				'maxLength' => 200,
			),
			'og_description' => array(
				'type'      => 'string',
				'maxLength' => 500,
			),
			'og_image'       => array(
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => __( 'ID of an image from leitvia/list-media for the preview when the page is shared, at least 1200 pixels wide; 0 hands it back to the featured image.', 'leitvia-studio' ),
			),
			'schema_type'    => array(
				'type'        => 'string',
				'enum'        => self::SCHEMA_TYPES,
				'description' => __( 'Type of the page in structured data. A page type (WebPage, AboutPage, ContactPage, ProfilePage, FAQPage, CollectionPage, ItemPage) makes the page that type with no article; an article type (Article, BlogPosting, NewsArticle, TechArticle) prints an article of that type; none prints no article; an empty string hands it back to the default. Yoast SEO keeps it as page and article type; beside Rank Math Leitvia Studio sets the type in its graph and leaves the schema of the post as it is, so Organization, WebSite and breadcrumbs stay; without an SEO plugin Leitvia Studio prints it; SEOPress and The SEO Framework refuse it.', 'leitvia-studio' ),
			),
		);
		Abilities::write(
			'leitvia/update-seo',
			__( 'Update SEO data', 'leitvia-studio' ),
			/* translators: 1: most characters of a title, 2: fewest characters of a description, 3: most characters of a description, 4: most characters of the title of the front page, 5: most characters of an Open Graph title, 6: most characters of an Open Graph description */
			sprintf( __( 'Writes SEO title, meta description, robots, Open Graph and schema type of one post, or title and description of a term, through the active SEO plugin, or through Leitvia Studio without one. Read with leitvia/get-seo first and send its hash as base_hash. A title has at most %1$d characters, a description %2$d to %3$d; every number must appear in the post, a star rating needs the confirmed rating of the organization.', 'leitvia-studio' ), self::TITLE_MAX, self::DESCRIPTION_MIN, self::DESCRIPTION_MAX, self::FRONT_TITLE_MAX, self::OG_TITLE_MAX, self::OG_DESCRIPTION_MAX ) . ' ' . __( 'Many posts go in items, one call.', 'leitvia-studio' ),
			'maintain',
			array(
				'destructive' => true,
				'idempotent'  => false,
			),
			array(
				'properties'           => $seo_fields + array(
					'items' => array(
						'type'        => 'array',
						'minItems'    => 1,
						'maxItems'    => self::MAX_ITEMS,
						'description' => __( 'In place of one post: posts or terms with their fields and base_hash, one call.', 'leitvia-studio' ),
						'items'       => array(
							'type'                 => 'object',
							'properties'           => array_map( static fn( array $field ): array => array_diff_key( $field, array( 'description' => true ) ), array_diff_key( $seo_fields, array( 'archive' => true ) ) ) + array(
								'base_hash' => array(
									'type'        => 'string',
									'description' => __( 'Hash of the post as last read.', 'leitvia-studio' ),
								),
							),
							'required'             => array( 'base_hash' ),
							'additionalProperties' => false,
						),
					),
				),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_update' ),
			false,
			/* translators: 1: most characters of a title, 2: fewest characters of a description, 3: most characters of a description, 4: most characters of the title of the front page, 5: most characters of an Open Graph title, 6: most characters of an Open Graph description */
			details: sprintf( __( 'Writes SEO title, meta description, robots and Open Graph of one post through the active SEO plugin. The heading of the page stays. og_title (at most %5$d characters) and og_description (at most %6$d) are the title and text of the preview when the page is shared, og_image its image as the ID of an image from leitvia/list-media (0 hands it back); without them the preview takes the SEO title and description and the featured image, else the logo or site icon. Without an SEO plugin Leitvia Studio prints them as Open Graph and Twitter Card tags. It covers posts, pages and entries in Yoast SEO, Rank Math, SEOPress or The SEO Framework; without an SEO plugin Leitvia Studio stores them and prints them in the head, the title as written, followed by " | " and the site name where it fits (leitvia/set-seo-titles); with another SEO plugin it is rejected with leitvia_no_seo_plugin. Read the post with leitvia/get-seo first and send its hash as base_hash. A title has at most %1$d characters as the page prints it (the front page %4$d, for the name of the site and its claim), a description %2$d to %3$d (else written with a notice); an empty string hands the field back to the template of the plugin, without a plugin to what WordPress prints. Say only what the page says: every number in title or description must appear in the title, excerpt or content of the post. A star rating (a number beside a star sign or written as 4.8/5) needs the confirmed aggregate_rating of leitvia/set-organization and must equal its value; its count of reviews counts as said, and so does a number a waiting change of the same package key brings to the page. schema_type sets the type of the page in structured data (AboutPage for an about page, none for no article), in Yoast SEO, Rank Math or Leitvia Studio. Autonomy and change packages work as for leitvia/update-content; a live write gets a change package for leitvia/rollback. term in place of post sets title and description of a category, tag or other term (the meta of its archive) in Rank Math, SEOPress or Yoast SEO, without an SEO plugin in Leitvia Studio; send the hash of the term from get-seo as base_hash. The facts count against the name and description of the term. Yoast SEO keeps them in a setting of its own, so there the change waits in a change package for a person; The SEO Framework is not supported for terms.', 'leitvia-studio' ), self::TITLE_MAX, self::DESCRIPTION_MIN, self::DESCRIPTION_MAX, self::FRONT_TITLE_MAX, self::OG_TITLE_MAX, self::OG_DESCRIPTION_MAX ) . ' ' . sprintf(
				/* translators: %d: most posts or terms per call. */
				__( 'items takes up to %d posts or terms with their own fields and base_hash: one call against the rate limit, one package, each item fails alone. News of a blog in own categories: news_categories of leitvia/set-organization, not schema_type per post.', 'leitvia-studio' ),
				self::MAX_ITEMS
			) . ' ' . __( 'notice names the items still open; a repeat of the whole call skips the done ones (mode unchanged).', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/set-page-structure',
			__( 'Set page structure', 'leitvia-studio' ),
			__( 'Sets what a page is within the site, for breadcrumbs, structured data, llms.txt and the composition check: kind (such as imprint), page frame, hub (the overview page it belongs to), breadcrumbs, the language of its text where it differs from the site, its translations with Polylang, and the service it offers with price, packages or software details. Use only what the page itself says; an empty value clears a field. Send the hash of leitvia/get-page-outline as base_hash.', 'leitvia-studio' ),
			'maintain',
			array(
				'destructive' => false,
				'idempotent'  => true,
			),
			array(
				'properties'           => array(
					'post'             => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'ID of a page from leitvia/list-content.', 'leitvia-studio' ),
					),
					'news'             => array(
						'type'                 => array( 'object', 'null' ),
						'description'          => __( 'Topic of the news of a page: categories and tags by ID or slug, as posts carry them (terms in leitvia/list-content). The pattern Related news on the page lists the latest posts with any of them, the latest posts when none has one. null clears it.', 'leitvia-studio' ),
						'properties'           => array(
							'categories' => array(
								'type'        => 'array',
								'maxItems'    => Related_News::MAX,
								'uniqueItems' => true,
								'items'       => array(
									'type'      => array( 'integer', 'string' ),
									'maxLength' => 200,
								),
							),
							'tags'       => array(
								'type'        => 'array',
								'maxItems'    => Related_News::MAX,
								'uniqueItems' => true,
								'items'       => array(
									'type'      => array( 'integer', 'string' ),
									'maxLength' => 200,
								),
							),
						),
						'additionalProperties' => false,
					),
					'frame'            => array(
						'type'        => 'string',
						'maxLength'   => 40,
						'description' => __( 'Type of a page frame of the contract, for example hub; empty clears it.', 'leitvia-studio' ),
					),
					'design'           => array(
						'type'        => 'string',
						'maxLength'   => 300,
						'description' => __( 'Why the page follows an approved design, not the composition rules, such as the design file or who approved it; the check then holds no write back for a low score. Empty clears it.', 'leitvia-studio' ),
					),
					'kind'             => array(
						'type'        => 'string',
						'enum'        => array_merge( array( '' ), Build::PAGE_KINDS ),
						'description' => __( 'Kind of the page, such as imprint or privacy for a legal text that was imported or written before; empty clears it. A legal kind (imprint, privacy, terms, withdrawal, accessibility) keeps the page at suggest: the change waits in a package for a person.', 'leitvia-studio' ),
					),
					'hub'              => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'description' => __( 'ID of the published overview page above this page; 0 clears it. For a post or an entry with a page of its own (such as documentation): the page of the service it is about, shown as a card beside or below it.', 'leitvia-studio' ),
					),
					'breadcrumbs'      => array(
						'type'        => 'boolean',
						'description' => __( 'false hides the breadcrumbs of the template on this page, post or entry, and their BreadcrumbList with them, such as on a page or an entry whose title section stands right below the header as in the design; true shows them again (the default).', 'leitvia-studio' ),
					),
					'breadcrumb_title' => array(
						'type'        => 'string',
						'maxLength'   => Cluster::CRUMB_MAX,
						'description' => __( 'Short title of the page in the breadcrumbs and their BreadcrumbList, also where it stands above other pages as their hub, such as the name of a tool whose page title adds a claim. Heading and SEO title stay; empty clears it.', 'leitvia-studio' ),
					),
					'breadcrumb_group' => array(
						'type'        => 'string',
						'maxLength'   => Cluster::CRUMB_MAX,
						'description' => __( 'A step of the breadcrumbs without a page of its own, shown as plain text right before the page, such as the group of the menu it stands in. The BreadcrumbList leaves it out; empty clears it.', 'leitvia-studio' ),
					),
					'language'         => array(
						'type'        => 'string',
						'maxLength'   => 35,
						'pattern'     => '^(' . substr( Content_Language::PATTERN, 1, -1 ) . ')?$',
						'description' => __( 'Language of the text of the page where it differs from the language of the site or of its translation plugin, as a BCP 47 tag such as de or de-DE, for a legal text in German on an English site. The main region of the page carries it as lang, the structured data as inLanguage, and the site search in another language leaves the page out; the address stays. Empty clears it.', 'leitvia-studio' ),
					),
					'translations'     => array(
						'type'                 => 'object',
						'minProperties'        => 1,
						'maxProperties'        => 20,
						'additionalProperties' => array(
							'type'    => array( 'integer', 'null' ),
							'minimum' => 1,
						),
						'description'          => __( 'With Polylang: translations by language slug, such as {"de": 878}. The ID of a post of the same type in that language links it as the translation, the ID of this post itself sets its own language, null unlinks the translation of that language; languages you leave out stay. leitvia/list-content and leitvia/get-page-outline show language and translations.', 'leitvia-studio' ),
					),
					'icon'             => array(
						'type'        => 'string',
						'maxLength'   => 40,
						'description' => __( 'Lead symbol of a hub: the name of an icon from leitvia/list-blocks (Lucide), shown by icon blocks bound to leitvia/page-symbol, such as the panel of the pattern hero-symbol; empty clears it.', 'leitvia-studio' ),
					),
					'service'          => array(
						'type'                 => array( 'object', 'null' ),
						'properties'           => array(
							'name'                 => array(
								'type'        => 'string',
								'minLength'   => 1,
								'maxLength'   => 200,
								'description' => __( 'Name of the service as the page names it.', 'leitvia-studio' ),
							),
							'provider'             => array(
								'type'        => 'string',
								'maxLength'   => 200,
								'description' => __( 'Name of the person who provides the service, where it is a person and not the organization. A name with a profile in people of leitvia/set-organization is that person.', 'leitvia-studio' ),
							),
							'description'          => array(
								'type'      => 'string',
								'maxLength' => 500,
							),
							'price'                => array(
								'type'    => array( 'number', 'null' ),
								'minimum' => 0,
							),
							'currency'             => array(
								'type'    => 'string',
								'pattern' => '^[A-Z]{3}$',
								'default' => 'EUR',
							),
							'vat_included'         => array(
								'type'        => 'boolean',
								'default'     => false,
								'description' => __( 'Whether the price includes VAT; false for a net price.', 'leitvia-studio' ),
							),
							'unit'                 => array(
								'type'        => 'string',
								'maxLength'   => 40,
								'description' => __( 'What the price is for, as the page says it, for example per month.', 'leitvia-studio' ),
							),
							'max_price'            => array(
								'type'        => array( 'number', 'null' ),
								'minimum'     => 0,
								'description' => __( 'Highest price of a range that starts at price, as the page says it.', 'leitvia-studio' ),
							),
							'type'                 => array(
								'type'        => 'string',
								'enum'        => Cluster::SERVICE_TYPES,
								'default'     => 'service',
								'description' => __( 'service (the default) prints a Service, software a SoftwareApplication, for a plugin or an app the page offers.', 'leitvia-studio' ),
							),
							'application_category' => array(
								'type'        => 'string',
								'maxLength'   => 60,
								'description' => __( 'With type software: the category of schema.org, for example BusinessApplication, SecurityApplication or DeveloperApplication.', 'leitvia-studio' ),
							),
							'operating_system'     => array(
								'type'        => 'string',
								'maxLength'   => 100,
								'description' => __( 'With type software: what it runs on, for example WordPress.', 'leitvia-studio' ),
							),
							'download_url'         => array(
								'type'        => 'string',
								'pattern'     => '^(https://.*)?$',
								'maxLength'   => 500,
								'description' => __( 'With type software: the https address of the download, such as the page of the plugin directory.', 'leitvia-studio' ),
							),
							'offers'               => array(
								'type'        => 'array',
								'maxItems'    => Cluster::MAX_OFFERS,
								'description' => __( 'The packages of the service as the page lists them, each with its own price.', 'leitvia-studio' ),
								'items'       => array(
									'type'                 => 'object',
									'properties'           => array(
										'name'        => array(
											'type'        => 'string',
											'minLength'   => 1,
											'maxLength'   => 120,
											'description' => __( 'Name of the package as the page names it.', 'leitvia-studio' ),
										),
										'price'       => array(
											'type'        => 'number',
											'minimum'     => 0,
											'description' => __( 'Price of the package as a number, in the currency of the service.', 'leitvia-studio' ),
										),
										'max_price'   => array(
											'type'        => 'number',
											'minimum'     => 0,
											'description' => __( 'Highest price of the package when its price is a range that starts at price, as the page says it.', 'leitvia-studio' ),
										),
										'description' => array(
											'type'      => 'string',
											'maxLength' => 300,
										),
										'unit'        => array(
											'type'      => 'string',
											'maxLength' => 40,
										),
									),
									'required'             => array( 'name', 'price' ),
									'additionalProperties' => false,
								),
							),
						),
						'required'             => array( 'name' ),
						'additionalProperties' => false,
					),
					'books'            => array(
						'type'        => array( 'array', 'null' ),
						'maxItems'    => Cluster::MAX_BOOKS,
						'description' => __( 'Books the page presents, each printed as a Book in structured data: name, and where the page states them author (a person), isbn, publisher, date_published (a year, a month or a day), image (ID of the cover from leitvia/list-media) and url (the address of the book, https). The list replaces the stored one; null or an empty list clears it.', 'leitvia-studio' ),
						'items'       => array(
							'type'                 => 'object',
							'properties'           => array(
								'name'           => array(
									'type'        => 'string',
									'minLength'   => 1,
									'maxLength'   => 200,
									'description' => __( 'Title of the book as the page prints it.', 'leitvia-studio' ),
								),
								'author'         => array(
									'type'      => 'string',
									'maxLength' => 200,
								),
								'authors'        => array(
									'type'        => 'array',
									'maxItems'    => 10,
									'items'       => array(
										'type'      => 'string',
										'minLength' => 1,
										'maxLength' => 200,
									),
									'description' => __( 'Authors of a book with more than one, in place of author. A name with a profile in people of leitvia/set-organization is that person, any other is printed by name alone.', 'leitvia-studio' ),
								),
								'isbn'           => array(
									'type'    => 'string',
									'pattern' => '^[0-9][0-9 -]{8,15}[0-9Xx]$',
								),
								'publisher'      => array(
									'type'      => 'string',
									'maxLength' => 200,
								),
								'date_published' => array(
									'type'    => 'string',
									'pattern' => '^[0-9]{4}(-[0-9]{2}(-[0-9]{2})?)?$',
								),
								'image'          => array(
									'type'    => 'integer',
									'minimum' => 1,
								),
								'url'            => array(
									'type'      => 'string',
									'pattern'   => '^https://',
									'maxLength' => 500,
								),
							),
							'required'             => array( 'name' ),
							'additionalProperties' => false,
						),
					),
					'offerings'        => array(
						'type'                 => array( 'object', 'null' ),
						'description'          => __( 'Offerings an add-on keeps that this page presents: line is the slug of a line of offerings, skus lists article numbers of single offerings (they win over line). Leitvia Studio stores the link; an add-on that keeps offerings shows them on the page and gives the page its service from them. null clears it.', 'leitvia-studio' ),
						'properties'           => array(
							'line' => array(
								'type'      => 'string',
								'maxLength' => 200,
								'pattern'   => '^[a-z0-9-]*$',
							),
							'skus' => array(
								'type'        => 'array',
								'maxItems'    => Cluster::MAX_SKUS,
								'uniqueItems' => true,
								'items'       => array(
									'type'    => 'string',
									'pattern' => Cluster::SKU,
								),
							),
						),
						'additionalProperties' => false,
					),
				),
				'required'             => array( 'post' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_structure' ),
			details: __( 'Sets what a page is within the site, for breadcrumbs, structured data, llms.txt and the composition check. kind is the kind of the page as compose-page sets it, such as imprint or privacy for a legal text that came in with leitvia/import-post; a legal kind keeps the page at suggest. frame is the type of a page frame of the contract (hub for the overview of a topic with offers, topic for a place or topic without offers, audience, service), so check-composition counts the sections that frame requires or recommends; compose-page sets it too. hub is the ID of the overview page the page belongs to: pages keep flat addresses, and the breadcrumbs (block and BreadcrumbList) show Home, the hub of the hub, the hub and the page; the hub wins over a parent page, and a page without a hub keeps the trail of its parents. breadcrumbs false hides the breadcrumbs of the template on this page alone, true shows them again. breadcrumb_title is the short title of the page in the breadcrumbs and the BreadcrumbList, here and below it as a hub, while heading and SEO title stay; breadcrumb_group a step without a page of its own, plain text right before the page and not in the BreadcrumbList. language is the language of the text of a page that differs from the site (de for a legal text in German on an English site): lang on the main region, inLanguage in the structured data, and no hit in the site search of another language. service is what the page offers: name, description, price as a number, currency (EUR), vat_included (false for a net price) and unit (per month); with a price Leitvia Studio prints a Service with an Offer and a UnitPriceSpecification, without an SEO plugin. type software makes it a SoftwareApplication (a plugin, an app) with application_category, operating_system and download_url, with or without a price (0 for free software). The kinds about and contact print an AboutPage and a ContactPage. max_price makes the price a range (from price up to max_price, an AggregateOffer); offers lists the packages of the service, each with name, price and optional max_price (its price is a range), description and unit (up to 10), printed as one Offer per package in an AggregateOffer with the lowest price and the highest of all prices and ranges, and price may then stay empty. offerings links the page to offerings an add-on keeps (line: slug of a line, skus: article numbers); such an add-on shows them on the page and takes the service of the page from them. Use only what the page itself says. An empty string, 0 or null clears a field. translations with Polylang links the post with its translations by language slug: the ID of a post of the same type that has that language, the ID of the post itself to set its own language (also on a post, page or entry), null to unlink; Polylang then prints hreflang and the language menu leads to the translation. Read the page with leitvia/get-page-outline first and send its hash as base_hash; autonomy and change packages work as for leitvia/update-content.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/set-seo-titles',
			__( 'Set SEO titles', 'leitvia-studio' ),
			/* translators: %d: most characters of a title. */
			sprintf( __( 'Sets whether titles in search results end with " | " and the site name, without an SEO plugin. site_name true (the default) adds it to the titles of pages, posts, entries and archives, stored with leitvia/update-seo or built by WordPress, as long as the whole title keeps to %d characters and does not name the site already; the front page keeps its stored title, and without one shows the site name and the tagline joined by " | ". false leaves a stored title as written and the others as WordPress builds them. base_hash is empty. Like every setting it waits in a change package for a person.', 'leitvia-studio' ), self::TITLE_MAX ),
			'setup',
			array(
				'destructive' => true,
				'idempotent'  => true,
			),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'site_name' => array(
						'type'        => 'boolean',
						'description' => __( 'true adds the site name where it fits, false leaves titles without it.', 'leitvia-studio' ),
					),
				),
				'required'             => array( 'site_name' ),
				'additionalProperties' => false,
			),
			array( self::class, 'describe_titles' )
		);
	}

	/**
	 * Operation of set-seo-titles: the setting title_site_name.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function describe_titles( array $input ): array {
		$on = (bool) $input['site_name'];
		return array(
			'area'      => 'structure',
			'target'    => array( 'option' => \LeitviaStudio\Admin\Settings::OPTION ),
			'base_hash' => \LeitviaStudio\Gateway\Hashes::of( (string) wp_json_encode( get_option( \LeitviaStudio\Admin\Settings::OPTION ) ) ),
			'change'    => static fn( array $state ): array => array( 'value' => array( 'title_site_name' => $on ) + (array) $state['value'] ),
		);
	}

	/**
	 * Operation of set-page-structure: the meta Composition::FRAME_META, Cluster::HUB_META, Cluster::SERVICE_META and
	 * Cluster::OFFERINGS_META of a page, checked before anything changes.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_structure( array $input ) {
		$post   = (int) ( $input['post'] ?? 0 );
		$target = array( 'post' => $post );
		$type   = get_post_type( $post );
		// Posts and entries with a page of their own (docs, a type of the content model) take only the hub and breadcrumbs.
		$entry = is_string( $type ) && 'page' !== $type && in_array( $type, Content::types(), true ) && is_post_type_viewable( $type );
		if ( $entry && Scope::readable( $post ) && array_diff( array_keys( $input ), array( 'post', 'hub', 'breadcrumbs', 'translations', 'base_hash', 'package' ) ) ) {
			return Block_Edit::invalid( 'post', __( 'A post or an entry takes only hub, the page of the service it is about, breadcrumbs and translations.', 'leitvia-studio' ), $target );
		}
		if ( ! ( 'page' === $type || $entry ) || ! Scope::readable( $post ) ) {
			return Block_Edit::invalid( 'post', __( 'Set the structure of a page agents can read.', 'leitvia-studio' ), $target, 'leitvia/list-content' );
		}
		$meta = array();
		if ( array_key_exists( 'frame', $input ) ) {
			$frame = (string) $input['frame'];
			if ( '' !== $frame && ! Composition::frame( $frame, leitvia_studio_contract()->data() ) ) {
				return Block_Edit::invalid( 'frame', __( 'The contract has no page frame of this type.', 'leitvia-studio' ) . Composition::frame_list( leitvia_studio_contract()->data() ), $target, 'leitvia/get-contract' );
			}
			$meta[ Composition::FRAME_META ] = $frame;
		}
		if ( array_key_exists( 'design', $input ) ) {
			$meta[ Composition::DESIGN_META ] = sanitize_text_field( (string) $input['design'] );
		}
		if ( array_key_exists( 'kind', $input ) ) {
			if ( 'page' !== $type ) {
				return Block_Edit::invalid( 'kind', __( 'Only pages have a kind.', 'leitvia-studio' ), $target );
			}
			$meta['_leitvia_page_kind'] = (string) $input['kind'];
		}
		if ( array_key_exists( 'breadcrumbs', $input ) ) {
			$meta[ Cluster::NO_BREADCRUMBS_META ] = false === $input['breadcrumbs'] ? '1' : '';
		}
		foreach ( array(
			'breadcrumb_title' => Cluster::CRUMB_TITLE_META,
			'breadcrumb_group' => Cluster::CRUMB_GROUP_META,
			'language'         => Content_Language::META,
		) as $key => $meta_key ) {
			if ( array_key_exists( $key, $input ) ) {
				$meta[ $meta_key ] = sanitize_text_field( (string) $input[ $key ] );
			}
		}
		if ( array_key_exists( 'hub', $input ) ) {
			$hub = (int) $input['hub'];
			if ( $hub && ( 'page' !== get_post_type( $hub ) || 'publish' !== get_post_status( $hub ) || (int) get_option( 'page_on_front' ) === $hub ) ) {
				return Block_Edit::invalid( 'hub', __( 'The hub is a published page other than the front page.', 'leitvia-studio' ), $target + array( 'hub' => $hub ), 'leitvia/list-content' );
			}
			if ( $hub && Cluster::loops( $post, $hub ) ) {
				return Block_Edit::invalid( 'hub', __( 'This hub would lead back to the page itself; a page cannot be above its own hub.', 'leitvia-studio' ), $target + array( 'hub' => $hub ) );
			}
			$meta[ Cluster::HUB_META ] = $hub ? $hub : '';
		}
		if ( array_key_exists( 'icon', $input ) ) {
			$icon = (string) $input['icon'];
			if ( '' !== $icon && ! isset( \LeitviaStudio\Blocks\Icon::icons()[ $icon ] ) ) {
				return Block_Edit::invalid( 'icon', __( 'There is no icon of this name; leitvia/list-blocks names the icons.', 'leitvia-studio' ), $target + array( 'icon' => $icon ), 'leitvia/list-blocks' );
			}
			$meta[ Cluster::ICON_META ] = $icon;
		}
		if ( array_key_exists( 'service', $input ) ) {
			$service = is_array( $input['service'] ) ? $input['service'] : array();
			$price   = isset( $service['price'] ) && is_numeric( $service['price'] ) ? (float) $service['price'] : null;
			$max     = isset( $service['max_price'] ) && is_numeric( $service['max_price'] ) ? (float) $service['max_price'] : null;
			$prices  = array_map( static fn( $offer ): float => (float) ( $offer['price'] ?? 0 ), (array) ( $service['offers'] ?? array() ) );
			$low     = $price ?? ( $prices ? min( $prices ) : null );
			if ( null !== $max && ( null === $low || $max < $low ) ) {
				return Block_Edit::invalid( 'service', __( 'max_price is the top of a range: send price as its start, not higher than max_price.', 'leitvia-studio' ), $target );
			}
			$offers = array();
			foreach ( array_slice( (array) ( $service['offers'] ?? array() ), 0, Cluster::MAX_OFFERS ) as $offer ) {
				$cost = (float) ( $offer['price'] ?? 0 );
				$top  = isset( $offer['max_price'] ) && is_numeric( $offer['max_price'] ) ? (float) $offer['max_price'] : null;
				if ( null !== $top && $top < $cost ) {
					return Block_Edit::invalid( 'service', __( 'max_price of a package is the top of its range: send price as its start, not higher than max_price.', 'leitvia-studio' ), $target );
				}
				$offers[] = array_filter(
					array(
						'name'        => sanitize_text_field( (string) ( $offer['name'] ?? '' ) ),
						'price'       => $cost,
						'max_price'   => $top,
						'description' => sanitize_text_field( (string) ( $offer['description'] ?? '' ) ),
						'unit'        => sanitize_text_field( (string) ( $offer['unit'] ?? '' ) ),
					),
					static fn( $value ): bool => '' !== $value && null !== $value
				);
			}
			$software = 'software' === ( $service['type'] ?? '' );
			if ( ! $software && array_intersect_key( $service, array_flip( array( 'application_category', 'operating_system', 'download_url' ) ) ) ) {
				return Block_Edit::invalid( 'service', __( 'application_category, operating_system and download_url belong to type software.', 'leitvia-studio' ), $target );
			}
			$meta[ Cluster::SERVICE_META ] = $service ? array_filter(
				array(
					'type'                 => $software ? 'software' : '',
					'application_category' => sanitize_text_field( (string) ( $service['application_category'] ?? '' ) ),
					'operating_system'     => sanitize_text_field( (string) ( $service['operating_system'] ?? '' ) ),
					'download_url'         => esc_url_raw( (string) ( $service['download_url'] ?? '' ), array( 'https' ) ),
					'name'                 => sanitize_text_field( (string) $service['name'] ),
					'provider'             => $software ? '' : sanitize_text_field( (string) ( $service['provider'] ?? '' ) ),
					'description'          => sanitize_text_field( (string) ( $service['description'] ?? '' ) ),
					'price'                => $price,
					'max_price'            => $max,
					'currency'             => (string) ( $service['currency'] ?? 'EUR' ),
					'vat_included'         => ! empty( $service['vat_included'] ),
					'unit'                 => sanitize_text_field( (string) ( $service['unit'] ?? '' ) ),
					'offers'               => $offers,
				),
				static fn( $value ): bool => null !== $value && '' !== $value && array() !== $value
			) : '';
		}
		if ( array_key_exists( 'books', $input ) ) {
			if ( 'page' !== $type ) {
				return Block_Edit::invalid( 'books', __( 'Only pages present books.', 'leitvia-studio' ), $target );
			}
			$books = array();
			foreach ( array_slice( (array) $input['books'], 0, Cluster::MAX_BOOKS ) as $book ) {
				$image = (int) ( $book['image'] ?? 0 );
				if ( $image && ! wp_attachment_is_image( $image ) ) {
					return Block_Edit::invalid( 'books', __( 'image of a book is the ID of an image from leitvia/list-media.', 'leitvia-studio' ), $target + array( 'image' => $image ), 'leitvia/list-media' );
				}
				$books[] = array_filter(
					array(
						'name'           => sanitize_text_field( (string) ( $book['name'] ?? '' ) ),
						'author'         => sanitize_text_field( (string) ( $book['author'] ?? '' ) ),
						'authors'        => array_values( array_filter( array_map( 'sanitize_text_field', array_filter( (array) ( $book['authors'] ?? array() ), 'is_string' ) ) ) ),
						'isbn'           => sanitize_text_field( (string) ( $book['isbn'] ?? '' ) ),
						'publisher'      => sanitize_text_field( (string) ( $book['publisher'] ?? '' ) ),
						'date_published' => sanitize_text_field( (string) ( $book['date_published'] ?? '' ) ),
						'image'          => $image,
						'url'            => esc_url_raw( (string) ( $book['url'] ?? '' ), array( 'https' ) ),
					)
				);
			}
			$meta[ Cluster::BOOKS_META ] = $books ? $books : '';
		}
		if ( array_key_exists( 'offerings', $input ) ) {
			$offerings                       = is_array( $input['offerings'] ) ? $input['offerings'] : array();
			$line                            = sanitize_title( (string) ( $offerings['line'] ?? '' ) );
			$skus                            = array_values( array_unique( array_map( 'strval', (array) ( $offerings['skus'] ?? array() ) ) ) );
			$meta[ Cluster::OFFERINGS_META ] = '' === $line && ! $skus ? '' : array_filter(
				array(
					'line' => $line,
					'skus' => $skus,
				)
			);
		}
		if ( array_key_exists( 'news', $input ) ) {
			if ( 'page' !== get_post_field( 'post_type', $post ) ) {
				return Block_Edit::invalid( 'news', __( 'Only a page names the topic of its news; a post takes the related posts of its categories.', 'leitvia-studio' ), $target );
			}
			$news = array();
			foreach ( Related_News::TAXONOMIES as $key => $taxonomy ) {
				$ids = array();
				foreach ( (array) ( $input['news'][ $key ] ?? array() ) as $name ) {
					$term = is_int( $name ) ? get_term( $name, $taxonomy ) : get_term_by( 'slug', sanitize_title( (string) $name ), $taxonomy );
					if ( ! $term instanceof \WP_Term ) {
						return Block_Edit::invalid( 'news', __( 'Name categories and tags that exist, by ID or slug as posts carry them in leitvia/list-content.', 'leitvia-studio' ), $target + array( $key => $name ), 'leitvia/list-content' );
					}
					$ids[] = $term->term_id;
				}
				$news[ $key ] = array_slice( array_values( array_unique( $ids ) ), 0, Related_News::MAX );
			}
			$meta[ Related_News::META ] = array_filter( $news ) ? array_filter( $news ) : '';
		}
		$translations = isset( $input['translations'] ) ? (array) $input['translations'] : null;
		if ( null !== $translations && ( ! $translations || ! \LeitviaStudio\Model\Languages::managed( (string) $type ) ) ) {
			return Block_Edit::invalid( 'translations', __( 'translations need Polylang, a type Polylang translates and at least one language.', 'leitvia-studio' ), $target );
		}
		if ( ! $meta && null === $translations ) {
			return Block_Edit::invalid( 'change', __( 'Name what to change: kind, frame, hub, icon, service, books, offerings, news, breadcrumbs, breadcrumb_title, breadcrumb_group, language or translations.', 'leitvia-studio' ), $target );
		}
		return array(
			'area'   => 'content',
			'target' => $target,
			// A page that becomes a legal text waits for a person like one that is one already (Autonomy).
			'kinds'  => in_array( $meta['_leitvia_page_kind'] ?? '', \LeitviaStudio\Gateway\Autonomy::LEGAL_PAGES, true ) ? array( 'legal' ) : array(),
			'record' => true,
			'change' => static function ( array $state ) use ( $meta, $translations, $post, $target ) {
				$state = array( 'meta_input' => $meta + (array) ( $state['meta_input'] ?? array() ) ) + $state;
				return null === $translations ? $state : \LeitviaStudio\Model\Languages::change( $state, $translations, $post, $target );
			},
		);
	}

	/**
	 * Key of the active SEO plugin, leitvia without one, '' when an SEO plugin is active that Studio does not know.
	 */
	public static function plugin(): string {
		$found = '';
		foreach ( self::PLUGINS as $key => $plugin ) {
			if ( defined( $plugin['constant'] ) ) {
				$found = $key;
				break;
			}
		}
		/**
		 * Filters the SEO plugin whose meta Leitvia Studio reads and writes: yoast, rank-math, seopress, tsf, aioseo, slim-seo, or
		 * '' for none, which means Studio itself unless an SEO plugin it does not know is active.
		 *
		 * @param string $found Key of the detected plugin.
		 */
		$key = (string) apply_filters( 'leitvia_studio_seo_adapter', $found );
		if ( isset( self::PLUGINS[ $key ] ) ) {
			return $key;
		}
		return leitvia_studio_seo_plugin_active() ? '' : 'leitvia';
	}

	/**
	 * Whether an SEO plugin is active whose meta Leitvia Studio writes.
	 */
	public static function writable(): bool {
		$key = self::plugin();
		return '' !== $key && array() !== self::PLUGINS[ $key ]['meta'];
	}

	/**
	 * Meta keys update-seo writes for the active plugin; part of the state of a content type.
	 *
	 * @return list<string>
	 */
	public static function keys(): array {
		$key = self::plugin();
		if ( '' === $key ) {
			return array();
		}
		$keys = array_values( array_intersect_key( self::PLUGINS[ $key ]['meta'], array_flip( self::WRITABLE ) ) );
		return in_array( $key, self::SCHEMA_PLUGINS, true ) ? array_values( array_unique( array_merge( $keys, array( self::SCHEMA_META ) ) ) ) : $keys;
	}

	/**
	 * Post meta key of the primary category in the active SEO plugin, '' where Studio knows none.
	 */
	public static function primary_key(): string {
		return array(
			'rank-math' => 'rank_math_primary_category',
			'yoast'     => '_yoast_wpseo_primary_category',
		)[ self::plugin() ] ?? '';
	}

	/**
	 * Schema type update-seo set for a post (one of SCHEMA_TYPES), '' for the default. News\Schema prints it without an
	 * SEO plugin; with Rank Math or Yoast SEO the type of their WebPage or article node follows it.
	 *
	 * @param int $post Post ID.
	 */
	public static function stored_schema_type( int $post ): string {
		$type = (string) get_post_meta( $post, self::SCHEMA_META, true );
		return in_array( $type, self::SCHEMA_TYPES, true ) ? $type : '';
	}

	/**
	 * Term meta keys of SEO title and description of the active plugin, empty where terms keep them elsewhere; part of
	 * the state of a term, see Pipeline::term_meta().
	 *
	 * @return list<string>
	 */
	public static function term_keys(): array {
		return array_values( self::TERM_META[ self::plugin() ] ?? array() );
	}

	/**
	 * SEO title and description the active plugin keeps for a term, null where Leitvia Studio cannot read them.
	 *
	 * @param \WP_Term $term Term.
	 * @return array{title: string, description: string}|null
	 */
	private static function term_values( \WP_Term $term ): ?array {
		$key = self::plugin();
		if ( 'yoast' === $key ) {
			$all  = get_option( self::YOAST_TERMS );
			$data = is_array( $all ) ? (array) ( $all[ $term->taxonomy ][ $term->term_id ] ?? array() ) : array();
			return array_map( static fn( string $field ): string => (string) ( $data[ $field ] ?? '' ), self::YOAST_FIELDS );
		}
		if ( ! isset( self::TERM_META[ $key ] ) ) {
			return null;
		}
		return array_map( static fn( string $meta ): string => (string) get_term_meta( $term->term_id, $meta, true ), self::TERM_META[ $key ] );
	}

	/**
	 * Lets Yoast SEO build the indexable of each term whose entry in YOAST_TERMS changed, as it does after the term
	 * screen saves; its own save on that screen (edit_term) needs nothing. Runs on update_option_wpseo_taxonomy_meta.
	 *
	 * @param mixed $before Value before.
	 * @param mixed $after  Value after.
	 */
	public static function yoast_terms_changed( $before, $after ): void {
		if ( ! defined( 'WPSEO_VERSION' ) || doing_action( 'edit_term' ) || doing_action( 'edited_term' ) ) {
			return;
		}
		$before = is_array( $before ) ? $before : array();
		foreach ( is_array( $after ) ? $after : array() as $taxonomy => $terms ) {
			foreach ( (array) $terms as $id => $data ) {
				$term = get_term( (int) $id, (string) $taxonomy );
				if ( $term instanceof \WP_Term && ( $before[ $taxonomy ][ $id ] ?? null ) !== $data ) {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook, as after a save of the term.
					do_action( 'edited_term', $term->term_id, $term->term_taxonomy_id, $term->taxonomy, array() );
				}
			}
		}
	}

	/**
	 * Execute callback of get-seo.
	 *
	 * @param mixed $input Input.
	 * @return array<string, mixed>
	 */
	public static function get( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$ids     = array_slice( array_values( array_unique( array_map( 'intval', (array) ( $input['posts'] ?? array() ) ) ) ), 0, self::MAX_POSTS );
		$terms   = array();
		$skipped = array();
		foreach ( array_slice( array_values( array_unique( array_map( 'intval', (array) ( $input['terms'] ?? array() ) ) ) ), 0, self::MAX_POSTS ) as $id ) {
			$term = get_term( $id );
			if ( ! $term instanceof \WP_Term || ! Scope::term_readable( $id ) ) {
				$skipped[] = $id;
				continue;
			}
			$link    = get_term_link( $term );
			$terms[] = array(
				'term'      => $id,
				'taxonomy'  => $term->taxonomy,
				'name'      => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'url'       => is_string( $link ) ? $link : '',
				'hash'      => Hashes::term( $id ),
				'seo'       => self::term_values( $term ),
				'effective' => self::effective( $term, (array) self::term_values( $term ) ),
			);
		}
		$key      = self::plugin();
		$writable = self::writable();
		$probe    = ! empty( $input['probe'] );
		$preview  = ! empty( $input['preview'] );
		$items    = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || ! Scope::readable( $post ) || ! in_array( $post->post_type, Content::types(), true ) ) {
				$skipped[] = $id;
				continue;
			}
			$item = array(
				'post'        => $id,
				'type'        => $post->post_type,
				'status'      => $post->post_status,
				'title'       => html_entity_decode( $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'url'         => (string) get_permalink( $post ),
				'hash'        => Hashes::document( $id ),
				'seo'         => $writable ? self::values( $id, $key ) : null,
				'effective'   => $writable ? self::effective( $post, self::values( $id, $key ) ) : null,
				'defaults'    => self::defaults( $post ),
				'schema_type' => self::schema_type( $post ),
			) + ( 'page' === $post->post_type ? array(
				'structure' => array(
					'frame'            => (string) get_post_meta( $id, Composition::FRAME_META, true ),
					'hub'              => (int) get_post_meta( $id, Cluster::HUB_META, true ),
					'icon'             => (string) get_post_meta( $id, Cluster::ICON_META, true ),
					'breadcrumbs'      => '1' !== get_post_meta( $id, Cluster::NO_BREADCRUMBS_META, true ),
					'breadcrumb_title' => (string) get_post_meta( $id, Cluster::CRUMB_TITLE_META, true ),
					'breadcrumb_group' => (string) get_post_meta( $id, Cluster::CRUMB_GROUP_META, true ),
					'language'         => Content_Language::of( $id ),
					'service'          => Cluster::service( $id ),
					'books'            => Cluster::books( $id ),
					'offerings'        => Cluster::offerings( $id ),
					'news'             => Related_News::of( $id ),
				),
			) : array() ) + ( 'page' !== $post->post_type && is_post_type_viewable( $post->post_type ) ? array(
				'structure' => array(
					'hub'         => (int) get_post_meta( $id, Cluster::HUB_META, true ),
					'breadcrumbs' => '1' !== get_post_meta( $id, Cluster::NO_BREADCRUMBS_META, true ),
				),
			) : array() );
			if ( isset( $item['structure'] ) ) {
				/**
				 * Filters structure of a page or entry in leitvia/get-seo, so an add-on shows what it adds to the
				 * structured data of the post.
				 *
				 * @param array<string, mixed> $structure Structure of the item.
				 * @param \WP_Post             $post      Post of the item.
				 */
				$item['structure'] = (array) apply_filters( 'leitvia_studio_seo_structure', $item['structure'], $post );
			}
			$items[] = $item;
		}
		$notice = match ( true ) {
			'' === $key => __( 'The active SEO plugin is not supported. defaults shows what WordPress prints; the description is only a suggestion from the excerpt. leitvia/update-seo needs Yoast SEO, Rank Math, SEOPress or The SEO Framework.', 'leitvia-studio' ),
			'leitvia' === $key => __( 'No SEO plugin is active. Leitvia Studio stores title, description, robots and the Open Graph fields from leitvia/update-seo and prints them, with Open Graph and Twitter Card tags on every page; an empty title means page title and site name. The canonical of single pages comes from WordPress; focus keyword needs an SEO plugin.', 'leitvia-studio' ),
			/* translators: %s: name of the SEO plugin. */
			! $writable => sprintf( __( '%s keeps its data in a place of its own, which Leitvia Studio does not read or write. defaults shows what WordPress would print.', 'leitvia-studio' ), self::PLUGINS[ $key ]['name'] ),
			default     => '',
		};
		return array(
			'plugin'                 => '' === $key ? null : array(
				'key'      => $key,
				'name'     => self::PLUGINS[ $key ]['name'],
				'writable' => $writable,
			),
			'notice'                 => $notice,
			'items'                  => $items,
			'skipped'                => $skipped,
			'terms'                  => $terms,
			'indexable'              => (bool) get_option( 'blog_public' ),
			'news_sitemap'           => \LeitviaStudio\News\Sitemap::enabled() ? \LeitviaStudio\News\Sitemap::url() : null,
			'news_sitemap_held_back' => \LeitviaStudio\News\Sitemap::held_back(),
			'news'                   => array(
				'schema'     => (bool) leitvia_studio_setting( 'news_schema' ),
				'categories' => array_map( 'intval', (array) leitvia_studio_setting( 'news_categories' ) ),
			),
			'organization'           => Organization::details(),
			'organization_hash'      => Setup::settings_hash_of( Setup::ORGANIZATION_KEYS ),
			'organization_languages' => (object) Organization::languages(),
			'redirects'              => array_values( (array) leitvia_studio_setting( 'redirects' ) ),
			'llms'                   => array(
				'requested'   => (bool) leitvia_studio_setting( 'llms_txt' ),
				'enabled'     => \LeitviaStudio\Seo\Llms::enabled(),
				'held_back'   => leitvia_studio_setting( 'llms_txt' ) ? \LeitviaStudio\Seo\Llms::held_back() : '',
				'url'         => \LeitviaStudio\Seo\Llms::url(),
				'served_by'   => \LeitviaStudio\Seo\Llms::served_by(),
				'take_over'   => (bool) leitvia_studio_setting( 'llms_take_over' ),
				'status'      => $probe ? \LeitviaStudio\Seo\Llms::probe( '/llms.txt' ) : null,
				'summary'     => (string) leitvia_studio_setting( 'llms_summary' ),
				'pages'       => array_map( 'intval', (array) leitvia_studio_setting( 'llms_pages' ) ),
				'ai_crawlers' => (bool) leitvia_studio_setting( 'ai_crawlers' ),
				'news'        => (int) leitvia_studio_setting( 'llms_news' ),
				'disallow'    => array_values( (array) leitvia_studio_setting( 'robots_disallow' ) ),
				'hash'        => Setup::settings_hash_of( Setup::LLMS_KEYS ),
			) + ( $preview && leitvia_studio_setting( 'llms_txt' ) ? array( 'preview' => \LeitviaStudio\Seo\Llms::text() ) : array() ),
			'robots'                 => \LeitviaStudio\Seo\Llms::robots_status( $probe ) + ( $preview ? array( 'preview' => \LeitviaStudio\Seo\Llms::virtual_robots( true ) ) : array() ),
		);
	}

	/**
	 * Schema type of a post: the one update-seo set (stored_schema_type()), else what the SEO plugin keeps for it (the
	 * page and article type of Yoast SEO, none where Rank Math has its schema off), else default_schema_type(); null
	 * where the plugin uses its default.
	 *
	 * @param \WP_Post $post Post.
	 */
	private static function schema_type( \WP_Post $post ): ?string {
		$stored = self::stored_schema_type( $post->ID );
		if ( '' !== $stored ) {
			return $stored;
		}
		$plugin  = self::plugin();
		$page    = 'yoast' === $plugin ? (string) get_post_meta( $post->ID, '_yoast_wpseo_schema_page_type', true ) : '';
		$article = 'yoast' === $plugin ? (string) get_post_meta( $post->ID, '_yoast_wpseo_schema_article_type', true ) : '';
		return match ( true ) {
			'rank-math' === $plugin && 'off' === get_post_meta( $post->ID, 'rank_math_rich_snippet', true ) => 'none',
			in_array( $article, self::ARTICLE_TYPES, true ) => $article,
			in_array( $page, self::PAGE_TYPES, true ) => $page,
			'None' === $article => 'none',
			default => self::default_schema_type( $post ),
		};
	}

	/**
	 * Article type Leitvia Studio prints for a post by default, null for other content, with the setting news_schema
	 * off or an SEO plugin active.
	 *
	 * @param \WP_Post $post Post.
	 */
	private static function default_schema_type( \WP_Post $post ): ?string {
		return 'post' === $post->post_type && leitvia_studio_setting( 'news_schema' ) && ! leitvia_studio_seo_plugin_active() ? ( \LeitviaStudio\News\Schema::is_news( $post ) ? 'NewsArticle' : 'BlogPosting' ) : null;
	}

	/**
	 * Title and meta description the active SEO plugin prints for a post or term archive, each with its source: stored
	 * (the own value of seo), excerpt, term_description (the description of the term, such as Rank Math takes by its
	 * template %term_description%), content (Leitvia Studio without an SEO plugin, from the text), template (the
	 * template of the plugin or the title WordPress builds) or none, when nothing is printed. null where Leitvia Studio
	 * cannot work it out: SEOPress and The SEO Framework, or a plugin whose code is not loaded.
	 *
	 * @param \WP_Post|\WP_Term    $subject Post or term.
	 * @param array<string, mixed> $stored Stored title and description, see values() and term_values().
	 * @return array{title: string, description: string, source: array{title: string, description: string}}|null
	 */
	private static function effective( \WP_Post|\WP_Term $subject, array $stored ): ?array {
		$term  = $subject instanceof \WP_Term;
		$own   = array_map(
			static fn( string $field ): string => trim( (string) ( $stored[ $field ] ?? '' ) ),
			array(
				'title'       => 'title',
				'description' => 'description',
			)
		);
		$texts = null;
		try {
			self::rank_math_variables();
			$texts = match ( self::plugin() ) {
				'yoast'     => function_exists( 'YoastSEO' ) ? self::yoast_texts( $term ? YoastSEO()->meta->for_term( $subject->term_id ) : YoastSEO()->meta->for_post( $subject->ID ) ) : null,
				// The order of Rank Math (Paper\Taxonomy, Paper\Singular): own value, for a post the excerpt, then the template.
				'rank-math' => class_exists( '\RankMath\Paper\Paper' ) ? array(
					'title'       => '' !== $own['title'] ? $own['title'] : (string) \RankMath\Paper\Paper::get_from_options( $term ? "tax_{$subject->taxonomy}_title" : "pt_{$subject->post_type}_title", $subject, $term ? '' : '%title% %sep% %sitename%' ),
					'description' => '' !== $own['description'] ? $own['description'] : ( ! $term && '' !== trim( $subject->post_excerpt ) && '' === $subject->post_password ? $subject->post_excerpt : (string) \RankMath\Paper\Paper::get_from_options( $term ? "tax_{$subject->taxonomy}_description" : "pt_{$subject->post_type}_description", $subject ) ),
				) : null,
				'leitvia'   => self::effective_leitvia( $subject, $own ),
				default     => null,
			};
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		if ( null === $texts ) {
			return null;
		}
		$plain   = static fn( string $text ): string => trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		$texts   = array_map( $plain, $texts );
		$excerpt = $term ? '' : $plain( $subject->post_excerpt );
		$about   = $term ? $plain( $subject->description ) : '';
		// A plugin may cut a long text, so the source is the text that starts with what is printed.
		$from   = static fn( string $whole, string $text ): bool => '' !== $whole && str_starts_with( $whole, rtrim( $text, '. …' ) );
		$source = static fn( string $field, string $text ): string => match ( true ) {
			'' === $text => 'none',
			// A stored title may get the site name after it, a long description may be cut.
			'' !== $own[ $field ] && ( str_starts_with( $text, $plain( $own[ $field ] ) ) || $from( $plain( $own[ $field ] ), $text ) ) => 'stored',
			'description' === $field && $from( $about, $text ) => 'term_description',
			'description' === $field && $from( $excerpt, $text ) => 'excerpt',
			'description' === $field && 'leitvia' === self::plugin() => 'content',
			default => 'template',
		};
		return $texts + array(
			'source' => array(
				'title'       => $source( 'title', $texts['title'] ),
				'description' => $source( 'description', $texts['description'] ),
			),
		);
	}

	/**
	 * Sets up the variables of Rank Math for the next post or term. Rank Math sets them up on wp or
	 * admin_enqueue_scripts, which a REST or MCP request never runs, and keeps their values for the whole request.
	 */
	private static function rank_math_variables(): void {
		if ( 'rank-math' === self::plugin() && function_exists( 'rank_math' ) ) {
			$vars = rank_math()->variables ?? null;
			if ( is_object( $vars ) && method_exists( $vars, 'setup' ) ) {
				$vars->setup();
			}
		}
		if ( class_exists( '\\RankMath\\Replace_Variables\\Replacer' ) ) {
			\RankMath\Replace_Variables\Replacer::$replacements_cache = array();
		}
	}

	/**
	 * Characters of a title as the page prints it: variables of the SEO plugin (TITLE_VARS, such as %sep% and
	 * %sitename% of Rank Math) count with their output. Rank Math and Yoast SEO replace them where their code is loaded;
	 * otherwise the common ones are replaced here and any other variable counts as written.
	 *
	 * @param string               $title  Title.
	 * @param array<string, mixed> $target Target with post or term.
	 */
	public static function printed_length( string $title, array $target ): int {
		$key  = self::plugin();
		$vars = self::TITLE_VARS[ $key ] ?? array();
		if ( ! $vars || ! str_contains( $title, '%' ) ) {
			return mb_strlen( $title );
		}
		$id      = (int) ( $target['post'] ?? 0 );
		$subject = $id ? get_post( $id ) : ( isset( $target['term'] ) ? get_term( (int) $target['term'] ) : null );
		$subject = $subject instanceof \WP_Post || $subject instanceof \WP_Term ? $subject : null;
		$printed = null;
		try {
			if ( 'rank-math' === $key && class_exists( '\\RankMath\\Helper' ) ) {
				self::rank_math_variables();
				$printed = (string) \RankMath\Helper::replace_vars( $title, $subject ?? array() );
			} elseif ( 'yoast' === $key && function_exists( 'wpseo_replace_vars' ) ) {
				$printed = (string) wpseo_replace_vars( $title, $subject ?? array() );
			}
		} catch ( \Throwable $e ) {
			unset( $e );
			$printed = null;
		}
		if ( null === $printed ) {
			// shortcut: the separator of Yoast SEO without its code is its default, the dash.
			$sep = match ( $key ) {
				'rank-math' => ( (array) get_option( 'rank-math-options-titles' ) )['title_separator'] ?? '-',
				'seopress'  => ( (array) get_option( 'seopress_titles_option_name' ) )['seopress_titles_sep'] ?? '-',
				default     => '-',
			};
			$values  = array(
				'title' => $subject instanceof \WP_Term ? $subject->name : ( $subject ? $subject->post_title : null ),
				'sep'   => html_entity_decode( (string) $sep, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'site'  => get_bloginfo( 'name' ),
				'page'  => '',
			);
			$printed = strtr( $title, array_filter( array_map( static fn( string $what ): ?string => $values[ $what ], $vars ), 'is_string' ) );
		}
		return mb_strlen( trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $printed ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) );
	}

	/**
	 * Title and description of a meta object of Yoast SEO (YoastSEO()->meta->for_post() or for_term()).
	 *
	 * @param object $meta Meta of Yoast SEO, whose fields are magic properties.
	 * @return array{title: string, description: string}
	 */
	private static function yoast_texts( object $meta ): array {
		$field = static fn( string $name ): string => (string) $meta->$name;
		return array(
			'title'       => $field( 'title' ),
			'description' => $field( 'description' ),
		);
	}

	/**
	 * Title and description News\Head prints without an SEO plugin: the stored title as written, with the site name
	 * where the setting title_site_name adds it, else the title WordPress builds (defaults()); the stored description,
	 * else for a post one from its excerpt or text. A term archive gets the description of the term.
	 *
	 * @param \WP_Post|\WP_Term     $subject Post or term.
	 * @param array<string, string> $own    Stored title and description.
	 * @return array{title: string, description: string}
	 */
	private static function effective_leitvia( \WP_Post|\WP_Term $subject, array $own ): array {
		$front = $subject instanceof \WP_Post && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $subject->ID;
		$name  = html_entity_decode( $subject instanceof \WP_Term ? $subject->name : $subject->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$built = $subject instanceof \WP_Post ? (string) self::defaults( $subject )['title'] : $name . ' - ' . get_bloginfo( 'name' );
		$title = match ( true ) {
			$front                                             => '' !== $own['title'] ? $own['title'] : $built,
			(bool) leitvia_studio_setting( 'title_site_name' ) => \LeitviaStudio\News\Head::with_site_name( '' !== $own['title'] ? $own['title'] : $name ),
			default                                            => '' !== $own['title'] ? $own['title'] : $built,
		};
		return array(
			'title'       => $title,
			'description' => match ( true ) {
				'' !== $own['description']   => $own['description'],
				$subject instanceof \WP_Term => self::suggested_term_description( $subject ),
				default                      => self::suggested_description( $subject ),
			},
		);
	}

	/**
	 * Values the plugin stores for a post; empty strings where it uses its template.
	 *
	 * @param int    $id  Post ID.
	 * @param string $key Plugin key.
	 * @return array<string, mixed>
	 */
	private static function values( int $id, string $key ): array {
		$plugin = self::PLUGINS[ $key ];
		$get    = static fn( string $field ) => isset( $plugin['meta'][ $field ] ) ? get_post_meta( $id, $plugin['meta'][ $field ], true ) : '';
		$robots = self::robots( $plugin, static fn( string $field ) => $get( $field ) );
		$values = array();
		// article_schema is a field of Yoast SEO alone.
		foreach ( array( 'title', 'description', 'canonical', 'og_title', 'og_description', 'og_image', 'focus_keyword', 'schema', 'article_schema' ) as $field ) {
			$value            = $get( $field );
			$values[ $field ] = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
		}
		return $values + $robots;
	}

	/**
	 * Flags noindex and nofollow from the stored values of a plugin.
	 *
	 * @param array<string, mixed> $plugin Entry of PLUGINS.
	 * @param callable             $get    Stored value of a field.
	 * @return array{noindex: bool, nofollow: bool}
	 */
	private static function robots( array $plugin, callable $get ): array {
		if ( isset( $plugin['meta']['robots'] ) ) {
			$list = array_map( 'strval', (array) $get( 'robots' ) );
			return array(
				'noindex'  => in_array( 'noindex', $list, true ),
				'nofollow' => in_array( 'nofollow', $list, true ),
			);
		}
		return array(
			'noindex'  => $plugin['on'] === (string) $get( 'noindex' ),
			'nofollow' => $plugin['on'] === (string) $get( 'nofollow' ),
		);
	}

	/**
	 * What WordPress prints without an SEO plugin, and a description suggested from the excerpt or the text.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private static function defaults( \WP_Post $post ): array {
		$separator = (string) apply_filters( 'document_title_separator', '-' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
		$site      = (string) get_bloginfo( 'name' );
		$front     = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID;
		$title     = $front ? trim( $site . ' ' . $separator . ' ' . get_bloginfo( 'description' ), ' ' . $separator ) : $post->post_title . ' ' . $separator . ' ' . $site;
		$text      = self::suggested_description( $post );
		$schema    = array_filter( array( self::default_schema_type( $post ) ) );
		return array(
			'title'       => html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'description' => $text,
			'canonical'   => (string) get_permalink( $post ),
			'noindex'     => ! get_option( 'blog_public' ) || 'publish' !== $post->post_status,
			'schema'      => $schema,
		);
	}

	/**
	 * A description from the excerpt of a post, else from the first 40 words of its text, without shortcodes and
	 * markup. A text over DESCRIPTION_MAX characters is cut to SUGGESTED_MAX and ends with its last whole sentence within the limit, or,
	 * with no end of a sentence after the first 50 characters, at a word. '' for a post behind a password. News\Head
	 * prints it as meta description while none is stored.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function suggested_description( \WP_Post $post ): string {
		if ( '' !== $post->post_password ) {
			return '';
		}
		$text = '' !== trim( $post->post_excerpt ) ? strip_shortcodes( $post->post_excerpt ) : wp_trim_words( excerpt_remove_blocks( strip_shortcodes( $post->post_content ) ), 40, '' );
		return self::shortened( Outline::plain( $text, false ) );
	}

	/**
	 * A description of a term archive from the description of the term, shortened as suggested_description() does, ''
	 * without one. News\Head prints it as meta description while none is stored.
	 *
	 * @param \WP_Term $term Term.
	 */
	public static function suggested_term_description( \WP_Term $term ): string {
		return self::shortened( Outline::plain( strip_shortcodes( $term->description ), false ) );
	}

	/**
	 * A plain text cut to the length of a description, see suggested_description().
	 *
	 * @param string $text Plain text.
	 */
	private static function shortened( string $text ): string {
		// A text written to the limit of a description stays whole.
		if ( mb_strlen( $text ) > self::DESCRIPTION_MAX ) {
			$text = mb_substr( $text, 0, self::SUGGESTED_MAX + 1 );
			$text = (string) preg_replace( '/\s+\S*$/u', '', $text );
			// shortcut: a sentence ends at a period after three letters or at ! or ?, so "ca." and "3." end none; a list of abbreviations per language when a cut after "usw." or "etc." shows.
			if ( preg_match( '/^(.{50,}(?:\p{L}{3}\.|[!?])[\x{201C}\x{201D}\x{00AB}\x{00BB}")]?)\s/us', $text . ' ', $sentence ) ) {
				$text = $sentence[1];
			}
		}
		return $text;
	}

	/**
	 * Operation of update-seo.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_update( array $input ) {
		if ( isset( $input['items'] ) ) {
			if ( isset( $input['post'] ) || isset( $input['term'] ) || isset( $input['archive'] ) ) {
				return Block_Edit::invalid( 'items', __( 'Send either items or one post, term or archive, not both.', 'leitvia-studio' ) );
			}
			// One operation per item as a batch (Abilities::execute_batch()), each with the hash of its own read.
			return array(
				'batch' => array_map(
					static function ( $item ) {
						$item  = (array) $item;
						$parts = self::describe_update( array_diff_key( $item, array( 'items' => true ) ) );
						return is_wp_error( $parts ) ? $parts : $parts + array( 'base_hash' => (string) ( $item['base_hash'] ?? '' ) );
					},
					array_slice( array_values( (array) $input['items'] ), 0, self::MAX_ITEMS )
				),
			);
		}
		if ( isset( $input['archive'] ) ) {
			return self::describe_archive( $input );
		}
		if ( isset( $input['term'] ) ) {
			return self::describe_term( $input );
		}
		$post   = (int) ( $input['post'] ?? 0 );
		$target = array( 'post' => $post );
		if ( ! $post ) {
			return Block_Edit::invalid( 'post', __( 'Name the post with post, a term with term, or a content type with archive.', 'leitvia-studio' ), $target, 'leitvia/list-content' );
		}
		$key = self::plugin();
		if ( '' === $key || array() === self::PLUGINS[ $key ]['meta'] ) {
			return Rejection::make( 'leitvia_no_seo_plugin', __( 'No SEO plugin Leitvia Studio can write to is active (Yoast SEO, Rank Math, SEOPress or The SEO Framework). Change the excerpt with leitvia/update-content instead, or ask a person to install one.', 'leitvia-studio' ), 422, 'seo_plugin', $target, 'leitvia/update-content', 'never' );
		}
		$none  = null;
		$notes = array();
		$texts = self::texts( $input, $target, $none, $notes );
		if ( is_wp_error( $texts ) ) {
			return $texts;
		}
		$flags = array_map( 'boolval', array_intersect_key( $input, array_flip( array( 'noindex', 'nofollow' ) ) ) );
		$image = array_key_exists( 'og_image', $input ) ? (int) $input['og_image'] : null;
		if ( $image && ! wp_attachment_is_image( $image ) ) {
			return Block_Edit::invalid( 'og_image', __( 'og_image is the ID of an image from leitvia/list-media, or 0.', 'leitvia-studio' ), $target + array( 'og_image' => $image ), 'leitvia/list-media' );
		}
		$schema = isset( $input['schema_type'] ) ? (string) $input['schema_type'] : null;
		if ( null !== $schema && ! in_array( $schema, self::SCHEMA_TYPES, true ) ) {
			/* translators: %s: comma-separated schema types. */
			return Block_Edit::invalid( 'schema_type', sprintf( __( 'schema_type is one of: %s, or an empty string for the default.', 'leitvia-studio' ), implode( ', ', array_filter( self::SCHEMA_TYPES ) ) ), $target );
		}
		if ( null !== $schema && ! in_array( $key, self::SCHEMA_PLUGINS, true ) ) {
			/* translators: %s: name of the SEO plugin. */
			return Rejection::make( 'leitvia_no_seo_plugin', sprintf( __( '%s keeps the schema type in its own settings, where Leitvia Studio cannot write it. Report the wish to the person.', 'leitvia-studio' ), self::PLUGINS[ $key ]['name'] ), 422, 'seo_plugin', $target, '', 'never' );
		}
		if ( ! $texts && ! $flags && null === $image && null === $schema ) {
			return Block_Edit::invalid( 'change', __( 'Name what to change: title, description, noindex, nofollow, og_title, og_description, og_image or schema_type.', 'leitvia-studio' ), $target );
		}
		$plugin  = self::PLUGINS[ $key ];
		$pending = self::pending_text( (string) ( $input['package'] ?? '' ), $post );
		return array(
			'area'   => 'content',
			'target' => $target,
			'record' => true,
			'notice' => implode( ' ', (array) $notes ),
			'change' => static function ( array $state ) use ( $plugin, $texts, $flags, $image, $schema, $key, $target, $pending ) {
				$meta = (array) ( $state['meta_input'] ?? array() );
				if ( ! array_key_exists( $plugin['meta']['title'], $meta ) ) {
					return Block_Edit::invalid( 'post_type', __( 'SEO data can change on posts, pages and entries only.', 'leitvia-studio' ), $target );
				}
				$none  = null;
				$state = self::write_texts( $state, $texts, $target, $none, $pending );
				if ( is_wp_error( $state ) ) {
					return $state;
				}
				$state = self::write_flags( $state, $flags, $schema );
				$meta  = (array) $state['meta_input'];
				// Leitvia Studio keeps the ID of the image, the SEO plugins its address; every plugin of PLUGINS has og_image.
				if ( null !== $image ) {
					$meta[ $plugin['meta']['og_image'] ] = ! $image ? '' : ( 'leitvia' === $key ? (string) $image : (string) wp_get_attachment_url( $image ) );
				}
				$state['meta_input'] = $meta;
				return $state;
			},
		);
	}

	/**
	 * State with noindex and nofollow and the schema type written to the meta of the active SEO plugin, as update-seo
	 * writes them. Shared by update-seo, create-content and compose-page.
	 *
	 * @param array<string, mixed> $state  State of the post.
	 * @param array<string, bool>  $flags  noindex and nofollow that were sent.
	 * @param string|null          $schema Schema type, null to keep it.
	 * @return array<string, mixed>
	 */
	public static function write_flags( array $state, array $flags, ?string $schema ): array {
		$key    = self::plugin();
		$plugin = self::PLUGINS[ $key ] ?? null;
		if ( ! $plugin || ( ! $flags && null === $schema ) ) {
			return $state;
		}
		$meta = (array) ( $state['meta_input'] ?? array() );
		if ( $flags && isset( $plugin['meta']['robots'] ) ) {
			$list  = array_values( array_filter( array_map( 'strval', (array) ( $meta[ $plugin['meta']['robots'] ] ?? array() ) ) ) );
			$flags = $flags + self::robots( $plugin, static fn() => $list );
			$list  = array_values( array_diff( $list, array( 'index', 'noindex', 'nofollow' ) ) );
			array_unshift( $list, $flags['noindex'] ? 'noindex' : 'index' );
			$meta[ $plugin['meta']['robots'] ] = $flags['nofollow'] ? array_merge( $list, array( 'nofollow' ) ) : $list;
		}
		foreach ( $flags as $field => $on ) {
			if ( isset( $plugin['meta'][ $field ] ) ) {
				$meta[ $plugin['meta'][ $field ] ] = $on ? $plugin['on'] : '';
			}
		}
		$state['meta_input'] = null !== $schema ? self::schema_meta( $key, $schema ) + $meta : $meta;
		return $state;
	}

	/**
	 * Schema of seo in create-content and compose-page: SEO title, meta description, noindex and schema type of the new
	 * page, checked and written as by update-seo.
	 *
	 * @return array<string, mixed>
	 */
	public static function page_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'title'       => array(
					'type'      => 'string',
					'maxLength' => 200,
				),
				'description' => array(
					'type'      => 'string',
					'maxLength' => 500,
				),
				'noindex'     => array(
					'type'        => 'boolean',
					'description' => __( 'Keep the page out of search results, such as a thank-you page after a form.', 'leitvia-studio' ),
				),
				'schema_type' => array(
					'type'        => 'string',
					'enum'        => self::SCHEMA_TYPES,
					'description' => __( 'Type of the page in structured data, as schema_type of leitvia/update-seo.', 'leitvia-studio' ),
				),
			),
			'additionalProperties' => false,
			'description'          => __( 'SEO title, meta description, noindex and schema type, checked and written as by leitvia/update-seo, so no second call is needed. With an unsupported SEO plugin they are left out and notice says so.', 'leitvia-studio' ),
		);
	}

	/**
	 * Checked seo of create-content or compose-page (page_schema()): texts, flags and schema type, empty where no SEO
	 * plugin Leitvia Studio can write to is active (then $notes says so). A rejection when a text is invalid.
	 *
	 * @param array<string, mixed> $seo    seo of the input.
	 * @param array<string, mixed> $target Target for rejections.
	 * @param string[]             $notes  Notices, filled.
	 * @return array{texts: array<string, string>, flags: array<string, bool>, schema: string|null}|\WP_Error
	 */
	public static function page_seo( array $seo, array $target, array &$notes ) {
		$empty = array(
			'texts'  => array(),
			'flags'  => array(),
			'schema' => null,
		);
		if ( ! $seo ) {
			return $empty;
		}
		$none  = null;
		$found = array();
		$texts = self::texts( $seo, $target, $none, $found );
		if ( is_wp_error( $texts ) ) {
			return $texts;
		}
		if ( ! self::writable() ) {
			$notes[] = __( 'No SEO plugin Leitvia Studio can write to is active, so the SEO title and description were left out.', 'leitvia-studio' );
			return $empty;
		}
		$schema = isset( $seo['schema_type'] ) ? (string) $seo['schema_type'] : null;
		if ( null !== $schema && ! in_array( self::plugin(), self::SCHEMA_PLUGINS, true ) ) {
			/* translators: %s: name of the SEO plugin. */
			$notes[] = sprintf( __( '%s keeps the schema type in its own settings, where Leitvia Studio cannot write it. Report the wish to the person.', 'leitvia-studio' ), self::PLUGINS[ self::plugin() ]['name'] );
			$schema  = null;
		}
		$notes = array_merge( $notes, array_map( 'strval', (array) $found ) );
		return array(
			'texts'  => $texts,
			'flags'  => array_map( 'boolval', array_intersect_key( $seo, array( 'noindex' => true ) ) ),
			'schema' => $schema,
		);
	}

	/**
	 * State with the checked seo of page_seo() written to the meta of the SEO plugin.
	 *
	 * @param array<string, mixed>                                                                 $state  State.
	 * @param array{texts: array<string, string>, flags: array<string, bool>, schema: string|null} $seo    Checked seo.
	 * @param array<string, mixed>                                                                 $target Target for rejections.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function write_page( array $state, array $seo, array $target ) {
		$state = self::write_texts( $state, $seo['texts'], $target );
		return is_wp_error( $state ) ? $state : self::write_flags( $state, $seo['flags'], $seo['schema'] );
	}

	/**
	 * Meta of a schema type (SCHEMA_TYPES) for a plugin of SCHEMA_PLUGINS: always SCHEMA_META, with Yoast SEO its page
	 * type (WebPage for an article) and article type (None for a page type or none). Rank Math keeps its own schema of
	 * the post (rank_math_rich_snippet): off there drops Organization, WebSite and WebPage from its graph, so the type
	 * reaches its graph through Seo\Plugin_Graph on rank_math/json_ld instead. An empty type empties them all, back to
	 * the default of the plugin; the pipeline deletes empty meta.
	 *
	 * @param string $key  Plugin key.
	 * @param string $type Schema type.
	 * @return array<string, string>
	 */
	private static function schema_meta( string $key, string $type ): array {
		$article = in_array( $type, self::ARTICLE_TYPES, true );
		$meta    = array( self::SCHEMA_META => $type );
		if ( 'yoast' === $key ) {
			$meta['_yoast_wpseo_schema_page_type']    = '' === $type || 'none' === $type ? '' : ( $article ? 'WebPage' : $type );
			$meta['_yoast_wpseo_schema_article_type'] = '' === $type ? '' : ( $article ? $type : 'None' );
		}
		return $meta;
	}

	/**
	 * Operation of update-seo with term: SEO title and description of a term in the term meta of the active plugin
	 * (TERM_META, the state of the term) or, with Yoast SEO, in its option YOAST_TERMS, which as a setting waits for a
	 * person. The numbers of the texts must appear in the name or description of the term; an empty string hands the
	 * field back to the template of the plugin.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_term( array $input ) {
		$id     = (int) $input['term'];
		$target = array( 'term' => $id );
		$term   = get_term( $id );
		if ( ! $term instanceof \WP_Term || ! Scope::term_readable( $id ) ) {
			return Rejection::make( 'leitvia_out_of_scope', __( 'Agents may not change this term. Categories, tags and taxonomies of the content model are open to them.', 'leitvia-studio' ), 403, 'scope', $target, 'leitvia/list-content', 'never' );
		}
		$key = self::plugin();
		if ( 'yoast' !== $key && ! isset( self::TERM_META[ $key ] ) ) {
			return Rejection::make( 'leitvia_no_seo_plugin', __( 'The active SEO plugin keeps the SEO data of terms where Leitvia Studio cannot write it (Rank Math, SEOPress, Yoast SEO and no SEO plugin are supported). Change the description of the term with leitvia/update-term instead, or report the wish to the person.', 'leitvia-studio' ), 422, 'seo_plugin', $target, 'leitvia/update-term', 'never' );
		}
		if ( array_intersect_key( $input, array_flip( array( 'post', 'noindex', 'nofollow', 'og_title', 'og_description', 'og_image', 'schema_type' ) ) ) ) {
			return Block_Edit::invalid( 'term', __( 'A term takes title and description only.', 'leitvia-studio' ), $target );
		}
		$none  = null;
		$notes = array();
		$texts = self::texts( $input, $target, $none, $notes );
		if ( is_wp_error( $texts ) ) {
			return $texts;
		}
		if ( ! $texts ) {
			return Block_Edit::invalid( 'change', __( 'Name what to change: title or description.', 'leitvia-studio' ), $target );
		}
		// The facts of the texts count against what the archive says: the name and description of the term.
		$checked = self::write_texts(
			array(
				'post_title'   => $term->name,
				'post_content' => $term->description,
			),
			$texts,
			$target
		);
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		if ( 'yoast' === $key ) {
			return array(
				'area'      => 'content',
				'target'    => array( 'option' => self::YOAST_TERMS ) + $target,
				'base_hash' => Hashes::of( (string) wp_json_encode( get_option( self::YOAST_TERMS ) ) ),
				'notice'    => implode( ' ', (array) $notes ),
				'change'    => static function ( array $state ) use ( $term, $texts ): array {
					$all  = is_array( $state['value'] ?? null ) ? $state['value'] : array();
					$data = (array) ( $all[ $term->taxonomy ][ $term->term_id ] ?? array() );
					foreach ( $texts as $field => $text ) {
						$data[ self::YOAST_FIELDS[ $field ] ] = $text;
					}
					$all[ $term->taxonomy ][ $term->term_id ] = array_filter( $data, static fn( $value ): bool => '' !== $value );
					return array( 'value' => $all );
				},
			);
		}
		$meta = self::TERM_META[ $key ];
		return array(
			'area'   => 'content',
			'target' => $target,
			'record' => true,
			'notice' => implode( ' ', (array) $notes ),
			'change' => static function ( array $state ) use ( $meta, $texts ): array {
				foreach ( $texts as $field => $text ) {
					$state['term'][ $meta[ $field ] ] = $text;
				}
				return $state;
			},
		);
	}

	/**
	 * Operation of update-seo with archive: title and description of the archive of a public content type in
	 * ARCHIVE_OPTION, an empty string removes one. Without an SEO plugin only: a plugin keeps archive titles in its own
	 * settings.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_archive( array $input ) {
		$type   = (string) $input['archive'];
		$target = array( 'archive' => $type );
		if ( 'leitvia' !== self::plugin() ) {
			return Rejection::make( 'leitvia_no_seo_plugin', __( 'The SEO plugin keeps the titles of archives in its own settings; report the wish to the person.', 'leitvia-studio' ), 422, 'seo_plugin', $target, '', 'never' );
		}
		$object = get_post_type_object( $type );
		if ( ! $object || ! $object->public || ! $object->has_archive ) {
			return Block_Edit::invalid( 'archive', __( 'archive names a public content type with an archive, as leitvia/get-content-model lists them.', 'leitvia-studio' ), $target, 'leitvia/get-content-model' );
		}
		if ( array_intersect_key( $input, array_flip( array( 'post', 'noindex', 'nofollow', 'og_title', 'og_description', 'og_image', 'schema_type' ) ) ) ) {
			return Block_Edit::invalid( 'archive', __( 'An archive takes title and description only.', 'leitvia-studio' ), $target );
		}
		$none  = null;
		$notes = array();
		$texts = self::texts( $input, $target, $none, $notes );
		if ( is_wp_error( $texts ) ) {
			return $texts;
		}
		if ( ! $texts ) {
			return Block_Edit::invalid( 'change', __( 'Name what to change: title or description.', 'leitvia-studio' ), $target );
		}
		return array(
			'area'      => 'content',
			'target'    => array( 'option' => self::ARCHIVE_OPTION ) + $target,
			'base_hash' => Hashes::of( (string) wp_json_encode( get_option( self::ARCHIVE_OPTION ) ) ),
			'notice'    => implode( ' ', (array) $notes ),
			'change'    => static function ( array $state ) use ( $type, $texts ): array {
				$all          = is_array( $state['value'] ?? null ) ? $state['value'] : array();
				$all[ $type ] = array_filter( $texts + (array) ( $all[ $type ] ?? array() ), static fn( $text ): bool => '' !== $text );
				return array( 'value' => array_filter( $all ) );
			},
		);
	}

	/**
	 * SEO title and description of an input with whitespace collapsed, checked for length; shared by update-seo and
	 * the seo field of create-content.
	 *
	 * @param array<string, mixed> $input    Input with title and description.
	 * @param array<string, mixed> $target   Target for rejections.
	 * @param list<string>|null    $warnings With an array, lengths that are off are added there instead of refusing.
	 * @param list<string>|null    $notices  Notes on a description outside DESCRIPTION_MIN to DESCRIPTION_MAX, which is
	 *                                       written all the same: the wording may be the one a person set.
	 * @return array<string, string>|\WP_Error
	 */
	public static function texts( array $input, array $target, ?array &$warnings = null, ?array &$notices = null ) {
		$texts = array_filter( array_intersect_key( $input, array_flip( self::TEXTS ) ), 'is_string' );
		$texts = array_map( static fn( string $text ): string => trim( (string) preg_replace( '/\s+/u', ' ', $text ) ), $texts );
		$found = array();
		$max   = (int) ( $target['post'] ?? 0 ) && (int) get_option( 'page_on_front' ) === (int) $target['post'] && 'page' === get_option( 'show_on_front' ) ? self::FRONT_TITLE_MAX : self::TITLE_MAX;
		// keep_length: a title that ranks on the old site moves along as it is. The length is the one the page prints.
		$printed = isset( $texts['title'] ) ? self::printed_length( $texts['title'], $target ) : 0;
		if ( $printed > $max && empty( $input['keep_length'] ) ) {
			/* translators: 1: characters of the title as the page prints it, 2: most characters */
			$found[] = sprintf( __( 'The title has %1$d characters as the page prints it; search results cut it after about %2$d. Shorten it.', 'leitvia-studio' ), $printed, $max );
		}
		$length = isset( $texts['description'] ) ? mb_strlen( $texts['description'] ) : 0;
		if ( $length && ( $length < self::DESCRIPTION_MIN || $length > self::DESCRIPTION_MAX ) ) {
			/* translators: 1: characters of the description, 2: fewest characters, 3: most characters */
			$note = sprintf( __( 'The description has %1$d characters; search results show %2$d to %3$d best. It is written as sent; unless a person chose the wording, summarize what the page offers in one or two sentences.', 'leitvia-studio' ), $length, self::DESCRIPTION_MIN, self::DESCRIPTION_MAX );
			if ( null !== $warnings ) {
				$warnings[] = $note;
			} else {
				$notices   = (array) $notices;
				$notices[] = $note;
			}
		}
		if ( isset( $texts['og_title'] ) && mb_strlen( $texts['og_title'] ) > self::OG_TITLE_MAX ) {
			/* translators: %d: most characters */
			$found[] = sprintf( __( 'The Open Graph title is too long; networks cut it after about %d characters. Shorten it.', 'leitvia-studio' ), self::OG_TITLE_MAX );
		}
		if ( isset( $texts['og_description'] ) && mb_strlen( $texts['og_description'] ) > self::OG_DESCRIPTION_MAX ) {
			/* translators: %d: most characters */
			$found[] = sprintf( __( 'The Open Graph description has at most %d characters. Keep one or two sentences.', 'leitvia-studio' ), self::OG_DESCRIPTION_MAX );
		}
		// A migration takes the texts of the live site as they are and only reports what is off (warnings given).
		if ( $found && null === $warnings ) {
			return Block_Edit::invalid( 'length', $found[0], $target );
		}
		$warnings = array_merge( (array) $warnings, $found );
		return $texts;
	}

	/**
	 * State with SEO title and description in the meta of the active plugin, after the fact check against the title,
	 * excerpt and content of the state. A state without a writable plugin comes back unchanged. With warnings given (a
	 * migration takes the texts of the live site), a fact the page does not say is a warning and the texts are written;
	 * a text with a star rating that is not the confirmed one stays out, as a rating nobody checked is never shown.
	 *
	 * @param array<string, mixed>  $state    State of a post.
	 * @param array<string, string> $texts    Texts from texts().
	 * @param array<string, mixed>  $target   Target for rejections.
	 * @param list<string>|null     $warnings Warnings instead of rejections, null to reject.
	 * @param string                $pending  Text that waiting operations bring to the post, see pending_text().
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function write_texts( array $state, array $texts, array $target, ?array &$warnings = null, string $pending = '' ) {
		if ( ! $texts || ! self::writable() ) {
			return $state;
		}
		$meta  = self::PLUGINS[ self::plugin() ]['meta'];
		$stars = self::stars( implode( ' ', $texts ) );
		if ( $stars ) {
			/* translators: %s: numbers */
			$message = sprintf( __( 'The star rating %s is not the confirmed rating of the organization. Set it with aggregate_rating in leitvia/set-organization after a person checked it at its source, or leave the star out.', 'leitvia-studio' ), implode( ', ', $stars ) );
			if ( null === $warnings ) {
				return Block_Edit::invalid( 'unsupported_fact', $message, $target, 'leitvia/set-organization' );
			}
			$warnings[] = $message;
			$texts      = array_filter( $texts, static fn( string $text ): bool => ! self::stars( $text ) );
		}
		$unsupported = self::unsupported( implode( ' ', $texts ), $state, $target, $pending );
		if ( $unsupported ) {
			/* translators: %s: numbers */
			$message = sprintf( __( 'The page does not say %s. Use only facts from the title, excerpt or content of the post.', 'leitvia-studio' ), implode( ', ', $unsupported ) );
			if ( null === $warnings ) {
				return Block_Edit::invalid( 'unsupported_fact', $message, $target, 'leitvia/get-page-outline' );
			}
			$warnings[] = $message;
		}
		foreach ( $texts as $field => $text ) {
			if ( isset( $meta[ $field ] ) ) {
				$state['meta_input'][ $meta[ $field ] ] = $text;
			}
		}
		return $state;
	}

	/**
	 * Title, excerpt and content that waiting operations on a post bring, in the packages of the current user with this
	 * key that are open or applied in part: what the page will say once the package is applied counts as said. A
	 * package applied in part takes no new writes, so an operation of the same key starts a new one and does not build
	 * on the waiting state (Packages::follows()); its facts count all the same. '' without a key.
	 *
	 * @param string $key  Package key of the write.
	 * @param int    $post Post ID.
	 */
	private static function pending_text( string $key, int $post ): string {
		if ( '' === $key || ! $post ) {
			return '';
		}
		$ids  = get_posts(
			array(
				'post_type'      => \LeitviaStudio\Gateway\Packages::POST_TYPE,
				'post_status'    => 'private',
				'author'         => get_current_user_id(),
				'fields'         => 'ids',
				'posts_per_page' => 20,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few packages per user.
					array(
						'key'   => \LeitviaStudio\Gateway\Packages::KEY_META,
						'value' => $key,
					),
					array(
						'key'     => \LeitviaStudio\Gateway\Packages::STATE_META,
						'value'   => array( 'open', 'partial' ),
						'compare' => 'IN',
					),
				),
			)
		);
		$text = '';
		foreach ( $ids as $id ) {
			foreach ( \LeitviaStudio\Gateway\Packages::operations( (int) $id ) as $entry ) {
				if ( 'open' === \LeitviaStudio\Gateway\Packages::status( $entry ) && (int) ( $entry['target']['post'] ?? 0 ) === $post ) {
					$state = (array) ( $entry['state'] ?? array() );
					$text .= ' ' . ( $state['post_title'] ?? '' ) . ' ' . ( $state['post_excerpt'] ?? '' ) . ' ' . ( $state['post_content'] ?? '' );
				}
			}
		}
		return $text;
	}

	/**
	 * Star ratings of a text (a number beside ★ or written as n/5) that differ from the confirmed rating of the
	 * organization; every one of them while no rating is confirmed.
	 *
	 * @param string $text New title and description.
	 * @return list<string>
	 */
	private static function stars( string $text ): array {
		preg_match_all( '#★\s*(\d+(?:[.,]\d+)?)|(\d+(?:[.,]\d+)?)\s*(?:★|/\s*5(?![\d.,]))#u', $text, $matches, PREG_SET_ORDER );
		$rating = Organization::confirmed_rating();
		$wrong  = array();
		foreach ( $matches as $match ) {
			$number = '' !== ( $match[1] ?? '' ) ? $match[1] : (string) ( $match[2] ?? '' );
			if ( ! $rating || abs( (float) str_replace( ',', '.', $number ) - (float) $rating['value'] ) > 0.001 ) {
				$wrong[] = $number;
			}
		}
		return array_values( array_unique( $wrong ) );
	}

	/**
	 * Numbers of a text that the title, excerpt and content of the post do not contain. A number is the commonest fact
	 * a summary invents (prices, years, counts). The year the post appears in and the year of its last change count as
	 * said: the page shows its date, and a new post without a date appears now.
	 * A confirmed rating of the organization counts as said, see stars() for the star itself. The page says a number
	 * also as a word (NUMBER_WORDS) and through the output of its shortcodes, as visitors read it.
	 * ponytail: numbers only; names and claims without digits pass, the skill asks agents to keep to the page.
	 *
	 * @param string               $text   New title and description.
	 * @param array<string, mixed> $state  State of the post.
	 * @param array<string, mixed> $target  Target with the post ID, 0 for a new post.
	 * @param string               $pending Text that waiting operations bring to the post.
	 * @return list<string>
	 */
	private static function unsupported( string $text, array $state, array $target, string $pending = '' ): array {
		$post   = (int) ( $target['post'] ?? 0 );
		$date   = (string) ( $state['post_date'] ?? '' );
		$years  = substr( '' !== $date ? $date : current_time( 'mysql' ), 0, 4 ) . ' ' . ( $post ? substr( (string) get_post_field( 'post_modified', $post, 'raw' ), 0, 4 ) : '' );
		$source = (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( ( $state['post_title'] ?? '' ) . ' ' . ( $state['post_excerpt'] ?? '' ) . ' ' . Outline::plain( (string) ( $state['post_content'] ?? '' ) ) . ' ' . $pending . ' ' . get_bloginfo( 'name' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . ' ' . $years;
		// A confirmed rating is a fact of the site: its value (also with a comma, and the 5 of n/5) and its count.
		$rating = Organization::confirmed_rating();
		if ( $rating ) {
			$source .= ' ' . $rating['value'] . ' ' . str_replace( '.', ',', $rating['value'] ) . ' 5 ' . $rating['count'];
		}
		preg_match_all( '/\d+(?:[.,:]\d+)*/u', $text, $numbers );
		$said = static fn( string $number ): bool => str_contains( $source, $number ) || ( isset( self::NUMBER_WORDS[ $number ] ) && 1 === preg_match( '/(?<![\p{L}-])(?:' . self::NUMBER_WORDS[ $number ] . ')(?![\p{L}-])/iu', $source ) );
		return array_values( array_unique( array_filter( $numbers[0], static fn( string $number ): bool => ! $said( $number ) ) ) );
	}
}
