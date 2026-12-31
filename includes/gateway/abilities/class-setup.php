<?php
/**
 * Setup abilities: token sets, style variations, content types, navigation, template parts and templates.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway\Abilities;

use LeitviaStudio\Gateway\Abilities;
use LeitviaStudio\Gateway\Block_Edit;
use LeitviaStudio\Gateway\Content_Checks;
use LeitviaStudio\Gateway\Hashes;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Admin\Settings;
use LeitviaStudio\Blocks\Icon;
use LeitviaStudio\Blocks\Mega_Menu;
use LeitviaStudio\Consent\Consent;
use LeitviaStudio\Gateway\Pipeline;
use LeitviaStudio\Gateway\Recipes;
use LeitviaStudio\Gateway\Rejection;
use LeitviaStudio\Gateway\Scope;
use LeitviaStudio\Model\Bindings;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;
use LeitviaStudio\Model\Setting_Aliases;
use LeitviaStudio\Organization\Organization;
use LeitviaStudio\Tokens\Compiler;
use LeitviaStudio\Tokens\Token_Sets;

defined( 'ABSPATH' ) || exit;

/**
 * Abilities leitvia/create-token-set, leitvia/activate-token-set, leitvia/set-variation, leitvia/define-content-type,
 * leitvia/update-site-values, leitvia/update-navigation, leitvia/update-template-part, leitvia/update-template,
 * leitvia/set-site-identity, leitvia/set-motion, leitvia/set-front-page, leitvia/get-consent-providers and leitvia/set-consent-providers.
 * Each one describes an operation for Pipeline::run() with the Studio building blocks: token sets with the contrast
 * lock, the compiler, the content model. Token sets and global styles belong to the area design, the rest to structure.
 */
final class Setup {

	/**
	 * Templates of WooCommerce for product categories and tags, open to update-template while WooCommerce is active.
	 */
	private const SHOP_TERM_TEMPLATES = array( 'taxonomy-product_cat', 'taxonomy-product_tag' );

	/**
	 * Option of set-post-details: the texts and choices of the single post that the theme Leitvia reads through the
	 * filter leitvia_post_details, only the keys set (the others keep the default of the theme).
	 */
	public const POST_DETAILS_OPTION = 'leitvia_studio_post_details';

	/**
	 * Keys of the Studio settings set-organization writes (organization_ is a prefix), see settings_hash_of().
	 */
	public const ORGANIZATION_KEYS = array( 'organization_', 'editorial_page', 'formal_address', 'news_schema', 'news_categories' );

	/**
	 * Keys of the Studio settings set-llms writes, see settings_hash_of().
	 */
	public const LLMS_KEYS = array( 'llms_txt', 'llms_summary', 'llms_pages', 'llms_news', 'llms_take_over', 'robots_disallow', 'ai_crawlers' );

	/**
	 * Values of set-post-details with a list of choices, by key; the other keys are texts.
	 */
	public const POST_DETAILS_CHOICES = array(
		'related_by'          => array( 'categories', 'primary', 'tags' ),
		'image_ratio'         => array( 'auto', '1', '4/3', '3/2', '16/9', '21/9' ),
		'featured_image'      => self::FEATURED_IMAGE_PLACES,
		'page_featured_image' => self::FEATURED_IMAGE_PLACES,
		'author'              => self::POST_DETAIL_SWITCH,
		'reading_time'        => self::POST_DETAIL_SWITCH,
		'author_box'          => self::POST_DETAIL_SWITCH,
		'updated'             => self::POST_DETAIL_SWITCH,
		'byline'              => array( 'sidebar', 'title' ),
		'author_photo'        => self::POST_DETAIL_SWITCH,
		'comments_count'      => self::POST_DETAIL_SWITCH,
		'excerpt'             => self::POST_DETAIL_SWITCH,
		'breadcrumb_title'    => self::POST_DETAIL_SWITCH,
		'tags'                => self::POST_DETAIL_SWITCH,
		'post_navigation'     => self::POST_DETAIL_SWITCH,
		'contents'            => array( 'auto', 'collapsed' ),
		'card_excerpt'        => self::POST_DETAIL_SWITCH,
		'card_date'           => self::POST_DETAIL_SWITCH,
		'card_read_more'      => self::POST_DETAIL_SWITCH,
		'search_results'      => array( 'list', 'cards' ),
		'category_chips'      => array( 'all', 'children' ),
	);

	/**
	 * Values of set-post-details that are texts, by key; with POST_DETAILS_CHOICES all its fields.
	 */
	public const POST_DETAILS_TEXTS = array( 'published_label', 'updated_label', 'related_heading', 'contents_heading', 'category_lead' );

	/**
	 * Choices of the parts of a single post that set-post-details switches on and off: the author in byline and sidebar,
	 * the reading time in the byline and the author box below the text.
	 */
	public const POST_DETAIL_SWITCH = array( 'shown', 'hidden' );

	/**
	 * Places of the featured image on the page of its own post in the theme Leitvia: top (where the template has it),
	 * after_first (after the first block of the content, such as the lead or the first section) or hidden.
	 */
	public const FEATURED_IMAGE_PLACES = array( 'top', 'after_first', 'hidden' );

	/**
	 * Post meta with the place of the featured image of one post (leitvia/update-content featured_image_place), over the
	 * choice of set-post-details for its type; not set while the post follows that choice.
	 */
	public const FEATURED_IMAGE_META = '_leitvia_featured_image_place';

	/**
	 * Settings of a core/navigation in a template part that update-template-part keeps, see keep_navigation().
	 */
	/**
	 * The model a building block adds right now (Building_Blocks::model_step()), so define-content-type takes the
	 * showInAbilities the block declares itself: the person who applies the building block decides on it with the block.
	 *
	 * @var array<string, mixed>|null
	 */
	public static ?array $building_block = null;

	/**
	 * Input migration of define-content-type and add-building-block.
	 *
	 * @return array<string, mixed>
	 */
	public static function migration_schema(): array {
		return array(
			'type'        => 'boolean',
			'default'     => false,
			'description' => __( 'True when a published page has the base of the type now, such as a section of a migrated site: the type takes no address that a published page has until an entry of the type with that path is published, and the archive follows once no published page has the base.', 'leitvia-studio' ),
		);
	}

	public const NAVIGATION_KEEP = array( 'submenuVisibility', 'overlay', 'overlayMenu', 'overlayBackgroundColor', 'overlayTextColor', 'ariaLabel', 'leitviaMenuIcon' );

	/**
	 * Blocks a navigation may hold at its own level and inside submenus.
	 */
	public const NAVIGATION_BLOCKS = array( 'core/navigation-link', 'core/navigation-submenu', 'core/page-list', 'leitvia/mega-menu' );

	/**
	 * Registers the abilities. Runs on leitvia_studio_init.
	 */
	public static function register(): void {
		$replace = array(
			'destructive' => true,
			'idempotent'  => false,
		);
		$add     = array(
			'destructive' => false,
			'idempotent'  => false,
		);
		$object  = array(
			'type'                 => 'object',
			'additionalProperties' => false,
		);
		Abilities::write(
			'leitvia/create-token-set',
			__( 'Create token set', 'leitvia-studio' ),
			__( 'Creates a token set from a DTCG document. Start from the document leitvia/get-tokens returns; base_hash is empty for the new set. It must compile against the contract and pass every token set check; contrast findings name the failing pair and the ratio it needs. Optional: group size (page widths), tokens iconStroke and eyebrowCase (none or uppercase). Look at it with leitvia/preview-token-set, activate it with leitvia/activate-token-set.', 'leitvia-studio' ),
			'setup',
			$add,
			array(
				'properties' => array(
					'title'    => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 200,
						'description' => __( 'Name of the new token set.', 'leitvia-studio' ),
					),
					'document' => array(
						'type'        => 'object',
						'description' => __( 'DTCG token document, as leitvia/get-tokens returns it.', 'leitvia-studio' ),
					),
				),
				'required'   => array( 'title', 'document' ),
			) + $object,
			array( self::class, 'describe_create_token_set' )
		);
		Abilities::write(
			'leitvia/activate-token-set',
			__( 'Activate token set', 'leitvia-studio' ),
			__( 'Writes the presets of a token set into the global styles of the active theme. The set ID comes from leitvia/create-token-set or the sets of leitvia/get-tokens. The base hash is the hash of the global styles. leitvia/get-tokens returns it as hash.', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'set' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'Token set ID from the sets of leitvia/get-tokens or from leitvia/create-token-set.', 'leitvia-studio' ),
					),
				),
				'required'   => array( 'set' ),
			) + $object,
			array( self::class, 'describe_activate_token_set' )
		);
		Abilities::write(
			'leitvia/set-variation',
			__( 'Set style variation', 'leitvia-studio' ),
			__( 'Applies a style variation of the contract to the global styles of the active theme: a full variation replaces them, a colors or typography variation replaces only its part. Names come from the style variations of leitvia/get-contract. heading and body set fonts of leitvia/list-fonts for headings and text over that. It replaces the presets of an active token set, which notice then names: set the variation first and the token set after it. The base hash is the hash of the global styles. leitvia/get-tokens returns it as hash.', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'variation'   => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9-]+$',
						'description' => __( 'Slug of a style variation from leitvia/get-contract.', 'leitvia-studio' ),
					),
					'colors'      => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9-]+$',
						'description' => __( 'Slug of a colors variation laid over the style variation.', 'leitvia-studio' ),
					),
					'typography'  => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9-]+$',
						'description' => __( 'Slug of a typography variation laid over the style variation.', 'leitvia-studio' ),
					),
					'heading'     => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9-]+$',
						'description' => __( 'Slug of a font from leitvia/list-fonts for headings, laid over the variations: it replaces the font of the preset heading.', 'leitvia-studio' ),
					),
					'body'        => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9-]+$',
						'description' => __( 'Slug of a font from leitvia/list-fonts for text, laid over the variations: it replaces the font of the preset body.', 'leitvia-studio' ),
					),
					'accent_font' => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9-]+$',
						'description' => __( 'Slug of a font from leitvia/list-fonts for the accent role (fontFamily accent: lettering such as a founding year or a claim), laid over the variations; without it the role follows the font of the headings.', 'leitvia-studio' ),
					),
					'accent'      => array(
						'type'        => 'string',
						'pattern'     => '^#[0-9a-fA-F]{6}$',
						'description' => __( 'Own accent color as #rrggbb. Leitvia picks white or ink as text color on it and refuses colors where neither reaches 4.5:1.', 'leitvia-studio' ),
					),
				),
				'required'   => array( 'variation' ),
			) + $object,
			array( self::class, 'describe_set_variation' )
		);
		Abilities::write(
			'leitvia/set-posts-page',
			__( 'Set posts page', 'leitvia-studio' ),
			__( 'Makes an existing page the posts page of the reading settings, the address that lists all posts; 0 clears it. base_hash is empty. The page must exist, so create it first and wait until a package with it is applied. Like every setting it waits in a change package for a person. It takes effect with a static front page; notice says so while the site has none, or while the page is not published.', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'page' => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'description' => __( 'ID of a page from leitvia/list-content, 0 to clear the setting.', 'leitvia-studio' ),
					),
				),
				'required'   => array( 'page' ),
			) + $object,
			array( self::class, 'describe_set_posts_page' )
		);
		Abilities::write(
			'leitvia/set-permalinks',
			__( 'Set permalinks', 'leitvia-studio' ),
			/* translators: %postname%, %post_id%, %year%, %monthnum% and %category% are permalink tags of WordPress, keep them as they are. */
			__( 'Sets the permalink structure of posts and the bases of category and tag addresses, as in Settings, Permalinks, for a migration that keeps old addresses; page_tags lets pages take tags. Only the fields you send change; base_hash is empty. Like every setting it waits in a change package for a person; notice warns when published posts change their address (leitvia/set-redirects).', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'structure'     => array(
						'type'        => 'string',
						'maxLength'   => 200,
						'pattern'     => '^/[A-Za-z0-9%_/.-]*$',
						/* translators: The words between percent signs are permalink tags of WordPress, keep them as they are. */
						'description' => __( 'Permalink structure of posts with tags such as %postname%, %post_id%, %year%, %monthnum%, %category%, starting with a slash.', 'leitvia-studio' ),
					),
					'category_base' => array(
						'type'        => 'string',
						'maxLength'   => 100,
						'pattern'     => '^/?([a-z0-9-]+(/[a-z0-9-]+)*)?/?$',
						'description' => __( 'Base of category addresses, such as topic or several levels as knowledge/topic, empty for category, / for none (/travel/tests/).', 'leitvia-studio' ),
					),
					'tag_base'      => array(
						'type'        => 'string',
						'maxLength'   => 100,
						'pattern'     => '^/?([a-z0-9-]+(/[a-z0-9-]+)*)?/?$',
						'description' => __( 'Base of tag addresses, such as keyword or several levels as knowledge/keyword, empty for tag.', 'leitvia-studio' ),
					),
					'page_tags'     => array(
						'type'        => 'boolean',
						'description' => __( 'Whether pages take tags as posts do (Studio setting page_tags, off by default).', 'leitvia-studio' ),
					),
				),
			) + $object,
			array( self::class, 'describe_set_permalinks' ),
			/* translators: %postname%, %post_id%, %year%, %monthnum% and %category% are permalink tags of WordPress, keep them as they are. */
			details: __( 'Sets the permalink structure of posts and the bases of category and tag addresses, as in Settings, Permalinks, for a migration that keeps the addresses of the old site: structure such as /news/%postname%/ or /%postname%/ (needs %postname% or %post_id%), category_base and tag_base such as topic, or several levels as knowledge/topic for addresses like /knowledge/topic/<slug>/ (empty for the default; the two must differ). category_base / drops the base, as on a site whose SEO plugin stripped it: categories answer at /<parent>/<child>/ with /page/N/ and feed, an old address under /category/ leads there with 301, the rules follow new and moved categories, and notice names categories whose address a published page holds (the page wins). Pages keep their addresses, posts take the structure. page_tags true lets pages take tags too, and tag archives then list posts and pages. Only the fields you send change; the rewrite rules are rebuilt on the next request. base_hash is empty. Like every setting it waits in a change package for a person; notice warns when published posts change their address, which leitvia/set-redirects can lead from the old addresses.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/set-privacy-page',
			__( 'Set privacy policy page', 'leitvia-studio' ),
			__( 'Makes an existing page the privacy policy page of the site; 0 clears it. Contact forms, comment forms and the footer link to it. A page published with kind privacy becomes it by itself while no other published page is it. base_hash is required and stays empty (""). The page must exist, so create it first and wait until a package with it is applied. Like every setting it waits in a change package for a person. notice says so while the page is not published, and leitvia/audit-site reports contact forms without such a page.', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'page' => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'description' => __( 'ID of a page from leitvia/list-content, 0 to clear the setting.', 'leitvia-studio' ),
					),
				),
				'required'   => array( 'page' ),
			) + $object,
			array( self::class, 'describe_set_privacy_page' )
		);
		Abilities::write(
			'leitvia/set-organization',
			__( 'Set organization details', 'leitvia-studio' ),
			__( 'Sets the details of the organization behind the site: type, description, logo, editorial page, address, contacts, founding, founder, people, copyright line, area served, opening hours, profiles, a confirmed rating and the form of address of default texts. Leitvia Studio prints them as structured data without an SEO plugin. Only the fields you send change; use only facts the person gave or the site shows. base_hash is organization_hash of leitvia/get-seo.', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'language'         => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9_-]+$',
						'description' => __( 'With Polylang: the slug of a language, such as de. The fields sent (only description, contact_type, founder, copyright_holder, area_served and people) then hold for pages in that language and replace the values for all languages there; an empty value hands a field back to them.', 'leitvia-studio' ),
					),
					'type'             => array(
						'type' => 'string',
						'enum' => Organization::TYPES,
					),
					'description'      => array(
						'type'        => 'string',
						'maxLength'   => Organization::DESCRIPTION_MAX,
						'description' => __( 'What the organization does, in one or two sentences as the site says it.', 'leitvia-studio' ),
					),
					'logo'             => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'description' => __( 'ID of a raster image from leitvia/list-media as logo in structured data, 0 for the logo of the header.', 'leitvia-studio' ),
					),
					'editorial_page'   => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'description' => __( 'ID of the page with the editorial guidelines from leitvia/list-content, 0 to clear the setting.', 'leitvia-studio' ),
					),
					'news_schema'      => array(
						'type'        => 'boolean',
						'description' => __( 'false: no structured data of Leitvia Studio for front page, posts and author pages.', 'leitvia-studio' ),
					),
					'news_categories'  => array(
						'type'        => 'array',
						'items'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'description' => __( 'IDs of the categories whose posts are news (NewsArticle, news sitemap), the others a BlogPosting; empty: every post. Set it in place of schema_type per post.', 'leitvia-studio' ),
					),
					'street'           => array( 'type' => 'string' ),
					'postal_code'      => array( 'type' => 'string' ),
					'city'             => array( 'type' => 'string' ),
					'country'          => array(
						'type'    => 'string',
						'pattern' => '^([A-Z]{2})?$',
					),
					'phone'            => array( 'type' => 'string' ),
					'email'            => array( 'type' => 'string' ),
					'contact_type'     => array(
						'type'        => 'string',
						'maxLength'   => 60,
						'description' => __( 'What phone and email are for, printed as contactType of the ContactPoint, such as customer service, sales or technical support; empty means customer service.', 'leitvia-studio' ),
					),
					'founding_date'    => array(
						'type'    => 'string',
						'pattern' => Organization::DATE,
					),
					'founder'          => array(
						'type'      => 'string',
						'maxLength' => 200,
					),
					'geo'              => array(
						'type'        => 'string',
						'pattern'     => Organization::GEO,
						'description' => __( 'Latitude and longitude of the place in degrees, a comma between, such as 48.10933, 11.73288; empty clears it. A map without markers shows this place with the name and address of the site, and a local business prints it as geo.', 'leitvia-studio' ),
					),
					'people'           => array(
						'type'        => 'array',
						'maxItems'    => Organization::MAX_PEOPLE,
						'description' => __( 'The people behind the site, such as the founder and the authors; the list replaces the saved one, an empty list removes all. The name links a profile to the founder and to authors of the same name.', 'leitvia-studio' ),
						'items'       => array(
							'type'                 => 'object',
							'properties'           => array(
								'name'        => array(
									'type'        => 'string',
									'minLength'   => 1,
									'maxLength'   => 200,
									'description' => __( 'Name of the person as the site writes it.', 'leitvia-studio' ),
								),
								'job_title'   => array(
									'type'        => 'string',
									'maxLength'   => 200,
									'description' => __( 'Role or title as the site names it, for example Founder and managing director.', 'leitvia-studio' ),
								),
								'description' => array(
									'type'        => 'string',
									'maxLength'   => 1000,
									'description' => __( 'Short biography as the site says it: experience, qualifications.', 'leitvia-studio' ),
								),
								'image'       => array(
									'type'        => 'integer',
									'minimum'     => 0,
									'description' => __( 'ID of a portrait from leitvia/list-media, 0 for none.', 'leitvia-studio' ),
								),
								'same_as'     => array(
									'type'        => 'array',
									'maxItems'    => Organization::MAX_PERSON_ENTRIES,
									'description' => __( 'Profiles of the person on other sites, https addresses.', 'leitvia-studio' ),
									'items'       => array(
										'type'    => 'string',
										'pattern' => '^https://',
									),
								),
								'knows_about' => array(
									'type'        => 'array',
									'maxItems'    => Organization::MAX_PERSON_ENTRIES,
									'description' => __( 'Topics the person knows about, as the site names them.', 'leitvia-studio' ),
									'items'       => array(
										'type'      => 'string',
										'maxLength' => 100,
									),
								),
								'page'        => array(
									'type'        => 'integer',
									'minimum'     => 0,
									'description' => __( 'ID of the page about the person, such as the author page; it gets a ProfilePage, and the name of a user account with the same public name links there instead of the author archive. 0 for none.', 'leitvia-studio' ),
								),
							),
							'required'             => array( 'name' ),
							'additionalProperties' => false,
						),
					),
					'copyright_since'  => array(
						'type'    => 'string',
						'pattern' => Organization::YEAR,
					),
					'copyright_holder' => array(
						'type'      => 'string',
						'maxLength' => 200,
					),
					'area_served'      => array(
						'type'     => 'array',
						'maxItems' => 50,
						'items'    => array( 'type' => 'string' ),
					),
					'opening_hours'    => array(
						'type'     => 'array',
						'maxItems' => 14,
						'items'    => array(
							'type'                 => 'object',
							'properties'           => array(
								'days'   => array(
									'type'        => 'array',
									'description' => __( 'Days of the week the times apply to, in English: Monday to Sunday.', 'leitvia-studio' ),
									'minItems'    => 1,
									'items'       => array(
										'type' => 'string',
										'enum' => Organization::DAYS,
									),
								),
								'opens'  => array(
									'type'        => 'string',
									'description' => __( 'Opening time as HH:MM, 24-hour clock.', 'leitvia-studio' ),
									'pattern'     => Organization::TIME,
								),
								'closes' => array(
									'type'        => 'string',
									'description' => __( 'Closing time as HH:MM, 24-hour clock.', 'leitvia-studio' ),
									'pattern'     => Organization::TIME,
								),
							),
							'required'             => array( 'days', 'opens', 'closes' ),
							'additionalProperties' => false,
						),
					),
					'same_as'          => array(
						'type'     => 'array',
						'maxItems' => 50,
						'items'    => array(
							'type'    => 'string',
							'pattern' => '^https://',
						),
					),
					'address'          => array(
						'type'        => 'string',
						'enum'        => array( 'informal', 'formal' ),
						'description' => __( 'informal (du) or formal (Sie).', 'leitvia-studio' ),
					),
					'aggregate_rating' => array(
						'type'                 => array( 'object', 'null' ),
						'properties'           => array(
							'value'      => array(
								'type'        => 'string',
								'pattern'     => '^([1-4](\\.\\d)?|5(\\.0)?)$',
								'description' => __( 'Average rating from 1 to 5 with a dot, for example 4.8.', 'leitvia-studio' ),
							),
							'count'      => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'description' => __( 'Number of reviews the rating comes from.', 'leitvia-studio' ),
							),
							'source_url' => array(
								'type'        => 'string',
								'pattern'     => '^https://',
								'description' => __( 'Address of the page where the rating is shown, such as the profile on a review site.', 'leitvia-studio' ),
							),
							'confirmed'  => array(
								'type'        => 'boolean',
								'description' => __( 'true only when a person compared value and count with the source.', 'leitvia-studio' ),
							),
						),
						'required'             => array( 'value', 'count', 'source_url', 'confirmed' ),
						'additionalProperties' => false,
					),
				),
			) + $object,
			array( self::class, 'describe_set_organization' ),
			details: __( 'Sets the details of the organization behind the site: kind of business (type, Organization, NGO for a club, an association or a charity, or a type of LocalBusiness; type falls back to Organization), a description of what it does (description, at most 500 characters, printed as description of the Organization or LocalBusiness), a logo for structured data (logo, ID of a raster image from leitvia/list-media of at least 112 pixels each way, 0 for the logo of the header; search engines show it on white, so a header with a light logo on a dark background can hand them a dark one), the page with the editorial guidelines (editorial_page, ID of a page, 0 clears it; printed as publishingPrinciples of the organization, also as publisher of news posts, and linked from the author box of the theme; without it the only published page with the page kind editorial counts, with several none), address, phone, email, founding date (founding_date, YYYY, YYYY-MM or YYYY-MM-DD), founder or owner (founder, a person, printed as schema.org founder), people (people, profiles with name, job_title, description, image as media ID, same_as with https profiles, knows_about with topics, page as the ID of the page about the person, where the author name of a user with the same public name links on every post instead of the author archive; the list replaces the saved one, at most 10; Leitvia Studio prints each as a Person with one @id for the founder of the same name, the author of articles with the same author name and the main entity of a ProfilePage on its page), the copyright line of the footer (copyright_since, the first year as YYYY, and copyright_holder, the name after the years; the theme Leitvia then shows the first year, a dash, the current year and the holder), area served (area_served, places), opening hours or service times (opening_hours, rows of days with opens and closes as HH:MM; a local business prints them as openingHoursSpecification, every type as hoursAvailable of the ContactPoint), what phone and email are for (contact_type, contactType of the ContactPoint that every type with a phone or an email gets, customer service by default), profiles on other sites (same_as, https addresses), the rating on a review site (aggregate_rating: value 1 to 5, count of reviews, source_url where it is shown, confirmed true only after a person checked it there; printed as aggregateRating and allowed as a star in SEO titles only when confirmed, with count and source; null removes it) and how the default texts visitors read address them (address: informal, the default, or formal, in German du or Sie; it covers messages, hints, confirmations and emails of forms and the dialog of the privacy settings, also those of add-ons that register their texts; a site language such as de_DE_formal is formal anyway). Leitvia Studio prints them as structured data on the front page and as publisher of posts while no SEO plugin is active; the name stays that of the site, the logo too unless logo names one. Only the fields you send change, an empty string or an empty list clears one. leitvia/get-seo returns the current values and organization_hash, the base_hash; an empty base_hash writes over the current state. Use only facts the person gave or the site shows; never guess opening hours. Like every setting it waits in a change package for a person. With Polylang language sets description, contact_type, founder, copyright_holder, area_served and people for pages in one language (get-seo shows them under organization_languages); without people of their own, people link the translation of their page in that language.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/set-redirects',
			__( 'Set redirects', 'leitvia-studio' ),
			/* translators: %d: most rows */
			sprintf( __( 'Sets the redirects of moved and removed addresses: rows of from (a path of this site, optionally with a query), status (301, 302 or 410) and to. The list replaces the saved one, at most %d rows; read it with leitvia/get-seo. Loops and redirects of the start page are refused. Inactive while an SEO plugin is active. base_hash is empty; it waits in a change package for a person.', 'leitvia-studio' ), \LeitviaStudio\Seo\Redirects::MAX ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'redirects' => array(
						'type'        => 'array',
						'maxItems'    => \LeitviaStudio\Seo\Redirects::MAX,
						'description' => __( 'Every redirect of the site; the list replaces the saved one.', 'leitvia-studio' ),
						'items'       => array(
							'type'                 => 'object',
							'properties'           => array(
								'from'   => array(
									'type'        => 'string',
									'pattern'     => '^/',
									'maxLength'   => 300,
									'description' => __( 'Old path of this site, for example /old-page/, with a query when the old address had one, for example /?p=45.', 'leitvia-studio' ),
								),
								'to'     => array(
									'type'        => 'string',
									'pattern'     => '^(/|https://)',
									'maxLength'   => 500,
									'description' => __( 'New path of this site or an https address; needed for 301 and 302, left out for 410.', 'leitvia-studio' ),
								),
								'status' => array(
									'type'        => 'integer',
									'enum'        => \LeitviaStudio\Seo\Redirects::STATUSES,
									'default'     => 301,
									'description' => __( '301 moved for good, 302 moved for a while, 410 gone for good.', 'leitvia-studio' ),
								),
							),
							'required'             => array( 'from' ),
							'additionalProperties' => false,
						),
					),
				),
				'required'   => array( 'redirects' ),
			) + $object,
			array( self::class, 'describe_set_redirects' ),
			/* translators: %d: most rows */
			details: sprintf( __( 'Sets the redirects of moved and removed addresses, for a migration or a new structure. Rows of from, a path of this site such as /old-page/, status and to. A from with a query, such as /?p=45 or /?attachment_id=123 of an old site, matches every request with these parameters and values (in any order) and comes before the row of its bare path; further parameters of the request, such as ?von= of a button, go along to to, and of several rows the one with the most parameters wins; a from without a query matches its path with any query. status 301 (the default) moves for good, 302 for a while; both need to, a path of this site or an https address. status 410 says the page is gone for good (search engines drop it faster than a 404) and takes no to; the visitor sees the 404 page of the theme. The list replaces the saved one (at most %d rows, read the current one with leitvia/get-seo); an empty list removes all. A request of a from path gets its answer before the page loads; a trailing slash and the case do not matter. Rows that lead back to a path they passed (a loop) are refused, as are the start page as from, a target equal to its from and a 410 with a target. Inactive while an SEO plugin is active, which brings its own redirects. base_hash is empty. Like every setting it waits in a change package for a person.', 'leitvia-studio' ), \LeitviaStudio\Seo\Redirects::MAX )
		);
		Abilities::write(
			'leitvia/set-llms',
			__( 'Set llms.txt and AI crawlers', 'leitvia-studio' ),
			/* translators: 1: most characters of the summary, 2: most latest posts, 3: most Disallow paths */
			sprintf( __( 'Sets llms.txt, the file that tells AI assistants what the site is about (summary, pages, latest posts), whether robots.txt lets AI crawlers in, and paths closed to every crawler (disallow). Only on a site open to search engines; next to an SEO plugin only with take_over true. Only the fields you send change. base_hash is llms.hash of leitvia/get-seo. Waits in a change package for a person.', 'leitvia-studio' ), \LeitviaStudio\Admin\Settings::SUMMARY_MAX, \LeitviaStudio\Seo\Llms::MAX_NEWS, \LeitviaStudio\Seo\Llms::MAX_DISALLOW ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'enabled'     => array( 'type' => 'boolean' ),
					'summary'     => array(
						'type'      => 'string',
						'maxLength' => \LeitviaStudio\Admin\Settings::SUMMARY_MAX,
					),
					'pages'       => array(
						'type'     => 'array',
						'maxItems' => \LeitviaStudio\Seo\Llms::MAX_PAGES,
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'ai_crawlers' => array(
						'type'        => 'boolean',
						'description' => __( 'false disallows the crawlers of AI search and assistants in robots.txt.', 'leitvia-studio' ),
					),
					'take_over'   => array(
						'type'        => 'boolean',
						'description' => __( 'true serves the llms.txt of Leitvia Studio while an SEO plugin is active, in place of the one of the plugin; false (the default) leaves /llms.txt to the plugin.', 'leitvia-studio' ),
					),
					'news'        => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'maximum'     => \LeitviaStudio\Seo\Llms::MAX_NEWS,
						'description' => __( 'Number of latest posts llms.txt lists with title and excerpt, 0 for none.', 'leitvia-studio' ),
					),
					'disallow'    => array(
						'type'        => 'array',
						'maxItems'    => \LeitviaStudio\Seo\Llms::MAX_DISALLOW,
						'description' => __( 'Paths robots.txt closes to every crawler, such as /downloads/; the list replaces the saved one.', 'leitvia-studio' ),
						'items'       => array(
							'type'    => 'string',
							'pattern' => \LeitviaStudio\Seo\Llms::DISALLOW_PATTERN,
						),
					),
				),
			) + $object,
			array( self::class, 'describe_set_llms' ),
			/* translators: 1: most characters of the summary, 2: most latest posts, 3: most Disallow paths */
			details: sprintf( __( 'Sets llms.txt, the file at the root of the site that tells AI assistants what the site is about, and whether robots.txt lets AI crawlers in. llms.txt is built on each request: the site name, summary (at most %1$d characters, empty for the tagline), the pages with the page frame hub, the pages with a service and price (leitvia/set-page-structure), the extra pages of pages (IDs, published) and, with news above 0, that many latest posts with title and excerpt (at most %2$d, 0 by default). enabled switches the file off and on, ai_crawlers false disallows the crawlers of AI search and assistants in robots.txt (default true, they may crawl as every other crawler). disallow closes paths of the site to every crawler in robots.txt, such as /downloads/ (each with a leading slash, no spaces or line breaks, at most %3$d; the list replaces the saved one, an empty list removes all). Only on a site open to search engines and, while an SEO plugin is active (Rank Math serves an llms.txt of its own), only with take_over true, which makes Leitvia Studio answer /llms.txt before the plugin; enabled false or take_over false hands the address back to the plugin. A file llms.txt in the root folder of the site (Yoast SEO writes one) answers before WordPress, so neither helps there. Otherwise the setting is saved and notice says what holds the file back; get-seo shows llms.requested, llms.enabled, llms.held_back and llms.served_by. Only the fields you send change. base_hash is llms.hash of leitvia/get-seo, or empty. Like every setting it waits in a change package for a person.', 'leitvia-studio' ), \LeitviaStudio\Admin\Settings::SUMMARY_MAX, \LeitviaStudio\Seo\Llms::MAX_NEWS, \LeitviaStudio\Seo\Llms::MAX_DISALLOW )
		);
		Abilities::write(
			'leitvia/set-post-details',
			__( 'Set post details', 'leitvia-studio' ),
			/* translators: %s stays as it is, the place of the date in the label. */
			__( 'Sets texts and choices of every single post in the theme Leitvia (date labels, related posts, featured image, author with photo, dates, excerpt, tags, table of contents), of the post card, the search and category pages. Only the fields you send change; "" brings back the default. leitvia/get-template with template single returns the values in effect. base_hash is empty; it waits in a change package for a person.', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties'    => array(
					'published_label'     => array(
						'type'        => 'string',
						'maxLength'   => 60,
						'pattern'     => '^$|^[^%]*%s[^%]*$',
						/* translators: %s stays as it is, the place of the date in the label. */
						'description' => __( 'Label of the publish date with the placeholder of the date, such as Published %s; "" for the default.', 'leitvia-studio' ),
					),
					'updated_label'       => array(
						'type'        => 'string',
						'maxLength'   => 60,
						'pattern'     => '^$|^[^%]*%s[^%]*$',
						/* translators: %s stays as it is, the place of the date in the label. */
						'description' => __( 'Label of the date of the last update with the placeholder of the date, such as As of %s; "" for the default.', 'leitvia-studio' ),
					),
					'related_heading'     => array(
						'type'        => 'string',
						'maxLength'   => 80,
						'description' => __( 'Heading of the related posts, such as More from this category; "" for the default.', 'leitvia-studio' ),
					),
					'related_by'          => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['related_by'],
						'description' => __( 'Where the related posts come from: categories (the default), primary or tags.', 'leitvia-studio' ),
					),
					'image_ratio'         => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['image_ratio'],
						'description' => __( 'Aspect ratio of the featured image above the text, 16/9 by default; auto keeps the ratio of each image.', 'leitvia-studio' ),
					),
					'featured_image'      => array(
						'type'        => 'string',
						'enum'        => self::FEATURED_IMAGE_PLACES,
						'description' => __( 'Where the featured image stands on the page of a post: top (the default), after_first (after the first block of the content, such as the lead) or hidden.', 'leitvia-studio' ),
					),
					'page_featured_image' => array(
						'type'        => 'string',
						'enum'        => self::FEATURED_IMAGE_PLACES,
						'description' => __( 'Where the featured image stands on a page: top (the default), after_first (after the first section of the content) or hidden.', 'leitvia-studio' ),
					),
					'author'              => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAIL_SWITCH,
						'description' => __( 'The author (By name) in the byline and the sidebar of a post: shown (the default) or hidden, such as for posts that are dates of a shop.', 'leitvia-studio' ),
					),
					'reading_time'        => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAIL_SWITCH,
						'description' => __( 'The reading time in the byline of a post: shown (the default) or hidden.', 'leitvia-studio' ),
					),
					'author_box'          => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAIL_SWITCH,
						'description' => __( 'The box About the author below a post and a page with the template page-article: shown (the default) or hidden.', 'leitvia-studio' ),
					),
					'updated'             => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['updated'],
						'description' => __( 'The date of the last update in byline and sidebar: shown (the default) or hidden. The structured data keep it.', 'leitvia-studio' ),
					),
					'byline'              => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['byline'],
						'description' => __( 'Where author and dates stand on large screens: sidebar (beside the text, the default) or title (one line under the title at every width).', 'leitvia-studio' ),
					),
					'author_photo'        => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['author_photo'],
						'description' => __( 'The photo of the author from the media library in the byline, the box About the author and on the author page: hidden (the default) or shown. An author without a photo there shows none; nothing loads from Gravatar.', 'leitvia-studio' ),
					),
					'comments_count'      => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['comments_count'],
						'description' => __( 'The number of comments with a link to them at the end of the byline: hidden (the default) or shown. Posts closed for comments show none.', 'leitvia-studio' ),
					),
					'excerpt'             => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['excerpt'],
						'description' => __( 'The own excerpt under the title of a post: shown (the default) or hidden. Cards and search engines keep it.', 'leitvia-studio' ),
					),
					'breadcrumb_title'    => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['breadcrumb_title'],
						'description' => __( 'The title of the post as the last step of its breadcrumbs: shown (the default) or hidden.', 'leitvia-studio' ),
					),
					'tags'                => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['tags'],
						'description' => __( 'The tags below the text of a post: shown (the default) or hidden, such as when tags only pick posts for the start page.', 'leitvia-studio' ),
					),
					'post_navigation'     => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['post_navigation'],
						'description' => __( 'The links to the previous and next post: shown (the default) or hidden.', 'leitvia-studio' ),
					),
					'contents'            => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['contents'],
						'description' => __( 'The table of contents beside the text of a post: auto (the default, closed from 12 entries) or collapsed (one closed line above the text on small screens however short it is, always open beside the text on large ones).', 'leitvia-studio' ),
					),
					'contents_heading'    => array(
						'type'        => 'string',
						'maxLength'   => 40,
						'description' => __( 'Name of every table of contents, such as Contents; "" for the default On this page.', 'leitvia-studio' ),
					),
					'card_excerpt'        => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['card_excerpt'],
						'description' => __( 'The excerpt on the post card of archives, search and related posts: shown (the default) or hidden.', 'leitvia-studio' ),
					),
					'card_date'           => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['card_date'],
						'description' => __( 'The date on that card: shown (the default) or hidden.', 'leitvia-studio' ),
					),
					'card_read_more'      => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['card_read_more'],
						'description' => __( 'The line Continue reading on that card: shown (the default) or hidden. The title links the whole card either way.', 'leitvia-studio' ),
					),
					'search_results'      => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['search_results'],
						'description' => __( 'How the search lists its results: list (the default, without images) or cards (the post card with its image).', 'leitvia-studio' ),
					),
					'category_chips'      => array(
						'type'        => 'string',
						'enum'        => self::POST_DETAILS_CHOICES['category_chips'],
						'description' => __( 'The chips on a category page: all categories (the default) or only the children of the current one; a category without children shows none.', 'leitvia-studio' ),
					),
					'category_lead'       => array(
						'type'        => 'string',
						'maxLength'   => 120,
						'pattern'     => '^$|^[a-z0-9_-]+:[^\\s:]+$',
						'description' => __( 'A term as taxonomy:slug, such as format:test: its latest post in the category or below opens the category page as a large card and is left out of the list; "" for none (the default).', 'leitvia-studio' ),
					),
				),
				'minProperties' => 1,
			) + $object,
			array( self::class, 'describe_set_post_details' ),
			/* translators: %s stays as it is, the place of the date in the label. */
			details: __( 'Sets texts and choices of every single post in the theme Leitvia: the labels before the publish and update date in byline and sidebar, such as "As of %s" for the date of the last update, the heading of the related posts below the post, where they come from (categories: all categories of the post, primary: its primary category from Yoast SEO or Rank Math, else its first, tags: its tags) the aspect ratio of the featured image above the text (auto keeps the ratio of each image) and where the featured image stands on the page of its post (featured_image) and of a page (page_featured_image): top where the template has it, after_first after the first block of the content (the lead or the first section), hidden for none; one post or page takes its own with featured_image_place of leitvia/update-content. author, reading_time and author_box (shown or hidden) switch the author in byline and sidebar, the reading time in the byline and the box About the author below the text, for posts that are no articles, such as the dates of a shop; the dates stay. updated, byline, author_photo, comments_count, excerpt, breadcrumb_title, tags, post_navigation, contents and contents_heading shape the rest of the post, card_excerpt, card_date and card_read_more the post card of archives, search_results the search, category_chips and category_lead the category pages: use them instead of a changed template, which gets no updates of the theme any more. Only the fields you send change; "" brings back the default of the theme. leitvia/get-template with template single returns the values in effect as post_details. Blocks before or after the text or in the sidebar go into the template parts post-before-content, post-after-content and post-aside, blocks above the list of a category page into category-intro; all four are empty at first (leitvia/update-template-part). base_hash is empty. Like every setting it waits in a change package for a person.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/set-motion',
			__( 'Set motion', 'leitvia-studio' ),
			__( 'Sets the motion of the whole site: off, subtle (the default) or bold, the strength of every effect on scroll without leitviaMotion, so all pages move alike. Change this setting when a person wants more or less motion, not single blocks. reading_progress and page_transition switch two more motions of the site. base_hash is empty. Like every setting it waits in a change package for a person.', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'motion'           => array(
						'type'        => 'string',
						'enum'        => \LeitviaStudio\Blocks\Animation::SITE,
						'description' => __( 'off, subtle or bold.', 'leitvia-studio' ),
					),
					'reading_progress' => array(
						'type'        => 'boolean',
						'description' => __( 'A thin line in the accent color at the lower edge of the header that grows as a post or an article page scrolls. For long reads, guides and blogs; off for short pages.', 'leitvia-studio' ),
					),
					'page_transition'  => array(
						'type'        => 'boolean',
						'description' => __( 'From one page of the site to the next the old content fades out in 100 ms and the new one fades in after it in 150 ms, one after the other, so no two headings stand over each other; header and footer stand still. For sites that should feel of one piece; off in calm sectors.', 'leitvia-studio' ),
					),
				),
				'required'   => array( 'motion' ),
			) + $object,
			array( self::class, 'describe_set_motion' ),
			details: __( 'Sets the motion of the whole site: off (no effect on scroll and no hover motion of the theme), subtle (800 ms, the default) or bold (twice the way, 1200 ms). It is the strength and duration of every effect of leitviaAnimation without leitviaMotion, so one setting keeps the motion of all pages the same. When a person wants more or less motion, change this setting instead of giving single blocks effects or leitviaMotion. reading_progress and page_transition switch the two motions of the whole site, both off by default and both without effect while motion is off; send motion as it is to change only them. base_hash is empty. Like every setting it waits in a change package for a person.', 'leitvia-studio' )
		);
		$image = array(
			'type'    => 'integer',
			'minimum' => 0,
		);
		Abilities::write(
			'leitvia/set-site-identity',
			__( 'Set site identity', 'leitvia-studio' ),
			__( 'Sets the site title, the tagline, the logo (with logo_dark for a dark token set) and the site icon, which core/site-title, core/site-tagline and core/site-logo show. logo and icon are image IDs from leitvia/list-media or leitvia/add-media, 0 removes them. Only the fields you send change. base_hash is empty. Like every setting it waits in a change package for a person.', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'title'     => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 200,
					),
					'tagline'   => array(
						'type'      => 'string',
						'maxLength' => 300,
					),
					'logo'      => $image,
					'icon'      => $image,
					'logo_dark' => $image,
				),
			) + $object,
			array( self::class, 'describe_set_site_identity' ),
			details: __( 'Sets the site title, the tagline, the logo and the site icon. logo and icon are image IDs from leitvia/list-media or leitvia/add-media, 0 removes them. The logo is the one core/site-logo shows in the header and WordPress hands out as custom logo, the title is the text of core/site-title and the start of every page title in the browser, the tagline that of core/site-tagline; so the header needs no image block for the logo. The icon is the small image of browser tabs and bookmarks, square and at least 512 pixels wide; notice says so otherwise. logo_dark is a light version of the logo that core/site-logo shows instead while the active token set has a dark background (surface). Only the fields you send change, an empty string clears the tagline. base_hash is empty. Like every setting it waits in a change package for a person.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/set-front-page',
			__( 'Set front page', 'leitvia-studio' ),
			__( 'Makes an existing page the static front page; 0 shows the latest posts there again. The front page is the page the address of the site shows. base_hash is empty. The page must exist, so create it first and wait until a package with it is applied; the posts page cannot be the front page as well. Like every setting it waits in a change package for a person. notice says so while the page is not published. Set the posts page with leitvia/set-posts-page.', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'page' => array(
						'type'        => 'integer',
						'minimum'     => 0,
						'description' => __( 'ID of a page from leitvia/list-content, 0 for the latest posts.', 'leitvia-studio' ),
					),
				),
				'required'   => array( 'page' ),
			) + $object,
			array( self::class, 'describe_set_front_page' )
		);
		$provider = array(
			'type'                 => 'object',
			'properties'           => array(
				'key'     => array(
					'type'        => 'string',
					'description' => __( 'Key from leitvia/get-consent-providers; send it to keep a provider, so "Always allow" of visitors stays with it. A new provider gets one from its label.', 'leitvia-studio' ),
				),
				'label'   => array(
					'type'        => 'string',
					'minLength'   => 1,
					'description' => __( 'Name of the provider, as the consent placeholder shows it.', 'leitvia-studio' ),
				),
				'hosts'   => array(
					'type'        => 'array',
					'minItems'    => 1,
					'maxItems'    => Consent::MAX_HOSTS,
					'description' => __( 'Host names of the embedded content, such as maps.example.com; subdomains count as well, the own site never.', 'leitvia-studio' ),
					'items'       => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 253,
					),
				),
				'purpose' => array(
					'type'        => 'string',
					'description' => __( 'One sentence on what the content does, shown in the placeholder.', 'leitvia-studio' ),
				),
				'privacy' => array(
					'type'        => 'string',
					'pattern'     => '^(https://.*)?$',
					'description' => __( 'https address of the privacy policy of the provider.', 'leitvia-studio' ),
				),
			),
			'required'             => array( 'label', 'hosts' ),
			'additionalProperties' => false,
		);
		Abilities::read(
			'leitvia/get-consent-providers',
			__( 'Get consent providers', 'leitvia-studio' ),
			__( 'Returns the providers of embedded content from the privacy settings. providers holds key, label, hosts, purpose and privacy of each, services the services the consent placeholder knows without an entry (key and label, such as YouTube), hash the base_hash of leitvia/set-consent-providers. Content from a host of a provider or service waits behind a consent placeholder named after it.', 'leitvia-studio' ),
			$object + array( 'properties' => array() ),
			array(
				'type'       => 'object',
				'required'   => array( 'providers', 'services', 'hash' ),
				'properties' => array(
					'providers' => array(
						'type'        => 'array',
						'description' => __( 'Providers saved under Settings, Privacy.', 'leitvia-studio' ),
						'items'       => $provider,
					),
					'services'  => array(
						'type'        => 'array',
						'description' => __( 'Services the consent placeholder knows without an entry.', 'leitvia-studio' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'key'   => array( 'type' => 'string' ),
								'label' => array( 'type' => 'string' ),
							),
						),
					),
					'hash'      => array(
						'type'        => 'string',
						'description' => __( 'Hash of the providers, the base_hash of leitvia/set-consent-providers.', 'leitvia-studio' ),
					),
				),
			),
			static fn(): array => self::consent_providers()
		);
		Abilities::write(
			'leitvia/set-consent-providers',
			__( 'Set consent providers', 'leitvia-studio' ),
			/* translators: %d: most providers */
			sprintf( __( 'Replaces the providers of embedded content in the privacy settings. Send the whole list, at most %d; a provider you leave out is removed. Read them with leitvia/get-consent-providers first, send its hash as base_hash and the key of every provider that stays. A built-in service such as YouTube needs no entry. Hosts lose scheme, port and path; a provider without a valid host of another site is rejected. Use only providers the site embeds and privacy policies the provider publishes. Like every setting it waits in a change package for a person.', 'leitvia-studio' ), Consent::MAX_PROVIDERS ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'providers' => array(
						'type'        => 'array',
						'maxItems'    => Consent::MAX_PROVIDERS,
						'description' => __( 'The whole new list of providers; an empty list removes all.', 'leitvia-studio' ),
						'items'       => $provider,
					),
				),
				'required'   => array( 'providers' ),
			) + $object,
			array( self::class, 'describe_set_consent_providers' )
		);
		Abilities::write(
			'leitvia/define-content-type',
			__( 'Define content type', 'leitvia-studio' ),
			__( 'Adds entries to the content model (postTypes, taxonomies, relations, settings) and keeps the others; an entry that exists is merged, and nothing is removed through this ability. Read the declaration with leitvia/get-content-model first; its hash is the base_hash. A new address that a published page or another public type already has is refused; with migration true a published page keeps its addresses until entries replace it. adoptedPostTypes opens post types of other plugins to the abilities without registering them again.', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'declaration' => array(
						'type'        => 'object',
						'description' => __( 'Content model declaration with the entries to add or replace, see leitvia/get-content-model.', 'leitvia-studio' ),
					),
					'migration'   => self::migration_schema(),
				),
				'required'   => array( 'declaration' ),
			) + $object,
			array( self::class, 'describe_define_content_type' ),
			details: __( 'Adds entries to the content model (postTypes, taxonomies, relations, settings) and keeps the others. An entry that exists is merged: the input sets its own keys and fields, fields, repeaters and supports it does not name stay, and the postTypes of a taxonomy are joined; relations and settings are replaced whole. Nothing is removed through this ability: an entry, field, repeater or supports value can only be removed by a person on the Model screen. Read the declaration with leitvia/get-content-model first. The base hash is the hash of the content model. leitvia/get-content-model returns it as hash. showInAbilities stays a decision of a person: agents may not change it, but the declaration of leitvia/get-content-model may come back whole, with its showInAbilities and the unchanged entries declared in code. A new address (slug, or the key) that a published page or another public type already has is refused: the subpages of such a page would lead to a 404. With migration true a published page may keep the base while the type moves in: each address stays with its published page until an entry of the type with that path is published, and the archive follows once no published page has the base (set that page to draft, which keeps its subpages working; trash renames its slug). keepPages false on the type hands every address to it; hideKeptPages true on a type with keepPages, also one of a building block, leaves its kept pages out of the site search in every language. languageLabels on a type or taxonomy names it per Polylang language ({"de": {"label": "Dokumentation"}}) for breadcrumbs, archive title and structured data. postLabel true on a taxonomy marks its posts: the theme Leitvia shows their terms as plain text before the title in lists and at the top of the post, such as Advertisement for a paid one. adoptedPostTypes lists post types of other plugins with show_in_rest and a screen in the admin, such as news of a news plugin or its products without pages of their own: agents then list them and change their entries (leitvia/list-content, leitvia/update-content with content, SEO and template) and their templates single-<type> and archive-<type> (leitvia/update-template), while the type stays as its plugin registered it and new entries come from that plugin; posts, pages and types of the content model are no adopted types.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/update-site-values',
			__( 'Update site values', 'leitvia-studio' ),
			__( 'Sets values of site settings of the content model declared with bindable true, which blocks show on every page through the binding source leitvia/setting, such as opening hours. values names them by key; the others stay. leitvia/get-content-model returns settings_values and settings_hash, the base_hash. Waits in a change package for a person; leitvia/rollback undoes it once applied.', 'leitvia-studio' ),
			'setup',
			array(
				'destructive' => true,
				'idempotent'  => false,
			),
			array(
				'properties' => array(
					'values' => array(
						'type'                 => 'object',
						'minProperties'        => 1,
						'maxProperties'        => 50,
						'description'          => __( 'New values by setting key, for example {"opening_hours": "Mon to Fri 8 to 18"}; only settings with bindable true, and date_format and time_format of the site (PHP date characters, such as j. F Y).', 'leitvia-studio' ),
						'additionalProperties' => array( 'type' => array( 'string', 'number', 'boolean' ) ),
					),
				),
				'required'   => array( 'values' ),
			) + $object,
			array( self::class, 'describe_update_site_values' ),
			details: __( 'Sets values of site settings of the content model declared with bindable true, the values blocks show on every page through the binding source leitvia/setting, such as opening hours or a phone number. values names them by key; the settings you leave out stay. Each value follows the field type of its setting, an empty string empties a text. leitvia/get-content-model returns the values as settings_values and their hash as settings_hash, the base_hash. Like every setting it waits in a change package for a person, and leitvia/rollback undoes it once applied. Declare a new setting with leitvia/define-content-type first. date_format and time_format set the formats of WordPress for dates and times, such as j. F Y and H:i; with Polylang a page in another language shows the formats of its language while nobody chose them.', 'leitvia-studio' )
		);
		$icon = array(
			'type'        => 'string',
			'pattern'     => '^[a-z][a-z0-9-]*$',
			'maxLength'   => 60,
			'description' => __( 'Name of an icon from the icon set (enum of the attribute icon of leitvia/icon in leitvia/list-blocks), shown before the text in the accent color and hidden from screen readers; at most one per item, the text still names the target. Leave it out for none.', 'leitvia-studio' ),
		);
		$item = array(
			'type'                 => 'object',
			'properties'           => array(
				'label'       => array(
					'type'        => 'string',
					'maxLength'   => 100,
					'description' => __( 'Text of the link; it names the target. Empty only for a mega menu with image: the image is the whole label then.', 'leitvia-studio' ),
				),
				'url'         => array(
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 2000,
					'description' => __( 'Address of this site, https, mailto: or tel:. An item with sub items may leave it out: it then only opens its submenu. A mega menu needs it: the overview page of its topic, the link without JavaScript.', 'leitvia-studio' ),
				),
				'type'        => array(
					'type'        => 'string',
					'enum'        => array( 'link', 'mega' ),
					'description' => __( 'link (the default): a link, or a submenu with items. mega: a mega menu item, a link to url with a button beside it that opens the template part panel; fill the panel first with leitvia/update-template-part.', 'leitvia-studio' ),
				),
				'panel'       => array(
					'type'        => 'string',
					'pattern'     => '^[a-z0-9-]+$',
					'description' => __( 'Only with type mega: name of the panel, a template part in the area Mega menu, such as mega-menu-services; leitvia/get-contract lists them under megaMenu.panels.', 'leitvia-studio' ),
				),
				'description' => array(
					'type'        => 'string',
					'maxLength'   => 200,
					'description' => __( 'Only with type mega: a short text below the label, left out by most menus.', 'leitvia-studio' ),
				),
				'image'       => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => __( 'Only with type mega: ID of an image of the media library (leitvia/list-media), such as a product word mark, shown in place of the icon. Beside a label it is decorative; with an empty label it is the whole label, so its alt text names the link and must not be empty.', 'leitvia-studio' ),
				),
				'icon'        => $icon,
				'items'       => array(
					'type'     => 'array',
					'maxItems' => 30,
					'items'    => array(
						'type'                 => 'object',
						'properties'           => array(
							'label' => array(
								'type'        => 'string',
								'minLength'   => 1,
								'maxLength'   => 100,
								'description' => __( 'Text of the link; it names the target.', 'leitvia-studio' ),
							),
							'url'   => array(
								'type'        => 'string',
								'minLength'   => 1,
								'maxLength'   => 2000,
								'description' => __( 'Address of this site, https, mailto: or tel:.', 'leitvia-studio' ),
							),
							'icon'  => $icon,
						),
						'required'             => array( 'label', 'url' ),
						'additionalProperties' => false,
					),
				),
			),
			'required'             => array( 'label' ),
			'additionalProperties' => false,
		);
		Abilities::write(
			'leitvia/update-navigation',
			__( 'Update navigation', 'leitvia-studio' ),
			__( 'Replaces the links of a navigation menu, by default the one published last: items with one level of sub items, or block markup. Links point to this site, use https, mailto: or tel: and need a text that names their target; type mega with panel makes a mega menu; create true makes another menu, title names or renames one. The change publishes the menu. The base hash is the hash of the menu from hashes.navigation of leitvia/get-contract, empty when the site has none or for a new one.', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'navigation' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'items'      => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => 30,
						'items'    => $item,
					),
					'content'    => array(
						'type'      => 'string',
						'minLength' => 1,
					),
					'create'     => array(
						'type'        => 'boolean',
						'description' => __( 'true makes another menu with items or content; base_hash is empty.', 'leitvia-studio' ),
					),
					'title'      => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 100,
						'description' => __( 'Title of the menu; alone it renames the menu.', 'leitvia-studio' ),
					),
				),
			) + $object,
			array( self::class, 'describe_update_navigation' ),
			details: __( 'Replaces the links of a navigation menu, by default the one published last, which headers without a chosen menu show. Send items (with one level of sub items) or block markup of navigation links, submenus, page lists and mega menus. Links point to this site, use https, mailto: or tel:, and need a text that names their target. An item with type mega and panel is a mega menu: a link to the overview page in url and a button that opens the panel, a template part in the area Mega menu that leitvia/update-template-part fills first (part mega-menu-<name>, pattern and edits). icon puts an icon of the icon set (enum of the attribute icon of leitvia/icon in leitvia/list-blocks) before the text of an item or sub item. The change publishes the menu, a draft one too, since core shows no draft menu. The base hash is the hash of the menu, empty when the site has none. leitvia/get-contract returns it per published menu under hashes.navigation. create true makes another menu, such as one for a second language; target.post is its ID, the ref for core/navigation. title names or renames a menu.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/update-template-part',
			__( 'Update template part', 'leitvia-studio' ),
			__( 'Replaces a template part of the contract, such as header, footer or a panel of a mega menu (mega-menu-<name>), with a pattern made for its area and edits at block IDs, or with changed block markup; edits without pattern change the part as it is. The change publishes the part. The base hash is the hash of the part from hashes.templateParts of leitvia/get-contract.', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties' => array(
					'part'    => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9-]+$',
						'description' => __( 'Name of a template part from leitvia/get-contract, such as header or footer, or of a mega menu panel, such as mega-menu-services.', 'leitvia-studio' ),
					),
					'pattern' => array( 'type' => 'string' ),
					'edits'   => array( 'description' => __( 'Edits as in the sections of leitvia/compose-page: with pattern at block IDs of the pattern, alone at block IDs or path IDs (p:0.1) of the part as it is, which keeps everything else of the part. Not with content.', 'leitvia-studio' ) ) + Build::edits_schema(),
					'content' => array(
						'type'      => 'string',
						'minLength' => 1,
					),
					'delete'  => array(
						'type'        => 'boolean',
						'description' => __( 'Only for a saved panel of a mega menu (mega-menu-<name>) and without pattern, edits or content: moves the panel to the trash, refused while a mega menu item of a menu, template or template part opens it. A rollback brings it back.', 'leitvia-studio' ),
					),
				),
				'required'   => array( 'part' ),
			) + $object,
			array( self::class, 'describe_update_template_part' ),
			details: __( 'Replaces a template part of the contract, such as header, footer or sidebar, with a pattern made for its area or with changed block markup. Part names come from leitvia/get-contract; with Polylang <part>-<language> (header-de) is the part the theme shows for that language and is created in the area of its part. A panel of a mega menu is a part named mega-menu-<name> (or one listed under megaMenu.panels of leitvia/get-contract), created in the area Mega menu on the first write; fill it with a pattern of megaMenu.patterns and edits, then link it with leitvia/update-navigation (type mega, panel); delete true moves a panel no mega menu item opens to the trash. Patterns come from leitvia/list-patterns; edits change the pattern at block IDs of leitvia/get-pattern first, as the sections of leitvia/compose-page do, so a footer or header needs no markup of its own; edits without pattern and content change the part as it is, as leitvia/update-block does on a page. The change publishes the part, a draft one too: core shows no draft part, so where the area level is draft it waits in a change package. The base hash is the hash of the template part. leitvia/get-contract returns it per part under hashes.templateParts.', 'leitvia-studio' )
		);
		Abilities::write(
			'leitvia/update-template',
			__( 'Update template', 'leitvia-studio' ),
			__( 'Replaces a template, such as single or page-landing, with a template pattern made for it or with changed block markup; slugs come from the templates of leitvia/get-contract and the theme. Templates for single posts and pages keep a core/post-content block. The change publishes the template. The base hash is the hash of the saved template, empty while only the file of the theme exists (hashes.templates of leitvia/get-contract).', 'leitvia-studio' ),
			'setup',
			$replace,
			array(
				'properties' => array(
					// Template slugs of core and WooCommerce may hold an underscore: taxonomy-product_cat, taxonomy-product_tag.
					'template' => array(
						'type'        => 'string',
						'pattern'     => '^[a-z0-9_-]+$',
						'description' => __( 'Template slug from leitvia/get-contract or of the theme, such as single or taxonomy-product_cat.', 'leitvia-studio' ),
					),
					'pattern'  => array( 'type' => 'string' ),
					'content'  => array(
						'type'      => 'string',
						'minLength' => 1,
					),
				),
				'required'   => array( 'template' ),
			) + $object,
			array( self::class, 'describe_update_template' ),
			details: __( 'Replaces a template with a template pattern made for it or with changed block markup. Slugs, such as single, single-product or taxonomy-product_cat, come from the templates of leitvia/get-contract and the templates the theme ships; WooCommerce templates need WooCommerce. single-<type> and archive-<type> are open for each post type of the content model and each one it adopts (adoptedPostTypes), archive-<type> when the type has an archive; core falls back to single and archive without them. To show the entries of one type without comments or the author box, read single with leitvia/get-template and send its markup as content of single-<type> without the core/comments block and the core/pattern leitvia/hidden-page-post-author. A pattern fits when its templateTypes hold the slug, for single-<type> and archive-<type> also single or archive; the rejection leitvia_unknown_pattern lists the patterns that fit in patterns. Templates for single posts and pages keep a core/post-content block. The change publishes the template; where the area level is draft a new one waits in a change package. A rollback restores the template as it was, the one of the theme when there was no saved one. The base hash is the hash of the saved template, empty when the theme template has not been saved yet. leitvia/get-contract returns it per template under hashes.templates.', 'leitvia-studio' )
		);
	}

	/**
	 * Operation of create-token-set.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function describe_create_token_set( array $input ): array {
		$json = (string) wp_json_encode( $input['document'] ?? array() );
		// The same title and document again (a recipe applied twice) target the set that exists; nothing is added.
		$same = array_filter(
			get_posts(
				array(
					'post_type'      => Token_Sets::POST_TYPE,
					'post_status'    => 'private',
					'title'          => (string) ( $input['title'] ?? '' ),
					'fields'         => 'ids',
					'posts_per_page' => 20,
					'no_found_rows'  => true,
				)
			),
			static fn( int $id ): bool => json_decode( (string) get_post_meta( $id, Token_Sets::META, true ), true ) == ( $input['document'] ?? array() ) // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Key order of the stored JSON may differ.
		);
		if ( $same ) {
			return array(
				'area'   => 'design',
				'target' => array( 'post' => (int) reset( $same ) ),
				'change' => static fn( array $state ): array => $state,
			);
		}
		return array(
			'area'   => 'design',
			'target' => array(
				'post'      => 0,
				'post_type' => Token_Sets::POST_TYPE,
			),
			'change' => static function ( array $state ) use ( $json, $input ) {
				$valid = Token_Sets::validate( $json );
				if ( is_wp_error( $valid ) ) {
					return self::token_findings( $valid );
				}
				return array(
					'post_title'  => (string) $input['title'],
					'post_status' => 'private',
					'meta_input'  => array( Token_Sets::META => $json ),
				) + $state;
			},
		);
	}

	/**
	 * Operation of activate-token-set.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_activate_token_set( array $input ) {
		$set = (int) ( $input['set'] ?? 0 );
		if ( Token_Sets::POST_TYPE !== get_post_type( $set ) || ! Scope::readable( $set ) ) {
			return Block_Edit::invalid( 'set', __( 'There is no token set with this ID.', 'leitvia-studio' ), array( 'post' => $set ), 'leitvia/get-tokens' );
		}
		return self::styles(
			array( 'token_set' => $set ),
			static function ( array $data ) use ( $set ) {
				$styles = Compiler::styles( $set, $data );
				if ( is_wp_error( $styles ) && 'leitvia_studio_token_set_invalid' === $styles->get_error_code() ) {
					return self::token_findings( $styles );
				}
				return is_wp_error( $styles ) ? Block_Edit::invalid( 'set', $styles->get_error_message(), array( 'post' => $set ), 'leitvia/get-tokens' ) : $styles;
			}
		);
	}

	/**
	 * Operation of set-variation.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_set_variation( array $input ) {
		$slug = (string) ( $input['variation'] ?? '' );
		$kind = '';
		foreach ( leitvia_studio_contract()->variations() as $variation ) {
			if ( ( $variation['slug'] ?? null ) === $slug ) {
				$kind = (string) ( $variation['kind'] ?? 'full' );
			}
		}
		if ( '' === $kind || null === \LeitviaStudio\Tokens\Look::variation( $slug ) ) {
			return Block_Edit::invalid( 'variation', __( 'The contract has no style variation with this slug.', 'leitvia-studio' ), array( 'variation' => $slug ), 'leitvia/get-contract' );
		}
		$data = \LeitviaStudio\Tokens\Look::theme_json(
			array(
				'variation'   => $slug,
				'colors'      => $input['colors'] ?? '',
				'typography'  => $input['typography'] ?? '',
				'heading'     => $input['heading'] ?? '',
				'body'        => $input['body'] ?? '',
				'accent_font' => $input['accent_font'] ?? '',
				'accent'      => $input['accent'] ?? '',
			)
		);
		if ( is_wp_error( $data ) ) {
			$field = str_starts_with( (string) $data->get_error_code(), 'leitvia_accent_' ) ? 'accent' : (string) ( $data->get_error_data()['field'] ?? 'variation' );
			return Block_Edit::invalid( $field, $data->get_error_message(), array( 'variation' => $slug ), 'leitvia/get-contract' );
		}
		$accent = (string) ( $input['accent'] ?? '' );
		$weak   = '' === $accent ? null : \LeitviaStudio\Tokens\Look::weak_accent( \LeitviaStudio\Tokens\Look::palette( $data ) );
		if ( $weak ) {
			/* translators: 1: accent color, 2: finding, such as: accent on surface: 2.1:1, needs 4.5:1, 3: color to use instead. */
			return Block_Edit::invalid( 'accent', sprintf( __( 'The accent color %1$s is hard to read on this site: %2$s. The nearest readable tone is %3$s; ask the person before you change a brand color.', 'leitvia-studio' ), $accent, $weak['message'], $weak['color'] ), array( 'variation' => $slug ), 'leitvia/get-contract' );
		}
		return self::styles(
			array(),
			static fn( array $current ): array => array(
				'version'                     => \WP_Theme_JSON::LATEST_SCHEMA,
				'isGlobalStylesUserThemeJSON' => true,
			) + ( 'full' === $kind ? $data : self::merge( $current, $data ) )
		) + array( 'notice' => self::replaced_set( $kind, $data ) );
	}

	/**
	 * Notice of set-variation when it replaces presets of the active token set, which leitvia/get-tokens then reports
	 * as drift: a full variation replaces all of them, a partial one those of its preset lists. '' otherwise.
	 *
	 * @param string       $kind Kind of the variation.
	 * @param array<mixed> $data Variation data.
	 */
	private static function replaced_set( string $kind, array $data ): string {
		$set     = (int) get_option( Compiler::ACTIVE_OPTION );
		$applied = get_option( Compiler::HASH_OPTION );
		// The active set belongs to the theme it was written for (Compiler::drift()).
		if ( ! $set || ! is_array( $applied ) || get_stylesheet() !== ( $applied['theme'] ?? null ) ) {
			return '';
		}
		// A full variation replaces every preset; a partial one the lists it carries, typography ones count as fonts.
		$colors = 'full' === $kind;
		$fonts  = $colors;
		foreach ( \LeitviaStudio\Tokens\Dtcg::GROUPS as list( $section, $list ) ) {
			if ( isset( $data['settings'][ $section ][ $list ] ) ) {
				$colors = $colors || 'typography' !== $section;
				$fonts  = $fonts || 'typography' === $section;
			}
		}
		if ( ! $colors && ! $fonts ) {
			return '';
		}
		if ( $colors && $fonts ) {
			/* translators: 1: title of the token set, 2: its ID */
			$message = __( 'The variation replaces the presets of the active token set %1$s (ID %2$d), so colors and fonts no longer follow it and leitvia/get-tokens reports drift. To keep the token set, set the variation first and the token set after it: once this change is applied, activate it again with leitvia/activate-token-set (set %2$d).', 'leitvia-studio' );
		} elseif ( $colors ) {
			/* translators: 1: title of the token set, 2: its ID */
			$message = __( 'The variation replaces the colors of the active token set %1$s (ID %2$d), so colors no longer follow it and leitvia/get-tokens reports drift. To keep the token set, set the variation first and the token set after it: once this change is applied, activate it again with leitvia/activate-token-set (set %2$d).', 'leitvia-studio' );
		} else {
			/* translators: 1: title of the token set, 2: its ID */
			$message = __( 'The variation replaces the fonts of the active token set %1$s (ID %2$d), so fonts no longer follow it and leitvia/get-tokens reports drift. To keep the token set, set the variation first and the token set after it: once this change is applied, activate it again with leitvia/activate-token-set (set %2$d).', 'leitvia-studio' );
		}
		// The title as saved: get_the_title() adds "Private:" to a set, which is always private.
		return sprintf( $message, get_post_field( 'post_title', $set ), $set );
	}

	/**
	 * Operation of set-posts-page: the option page_for_posts, a page of the site or 0.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_set_posts_page( array $input ) {
		$page   = (int) ( $input['page'] ?? 0 );
		$target = array( 'option' => 'page_for_posts' );
		if ( $page && ( 'page' !== get_post_type( $page ) || ! Scope::readable( $page ) ) ) {
			return Block_Edit::invalid( 'page', __( 'There is no page with this ID that agents can read. Take the ID from leitvia/list-content.', 'leitvia-studio' ), $target + array( 'page' => $page ), 'leitvia/list-content' );
		}
		if ( $page && (int) get_option( 'page_on_front' ) === $page ) {
			return Block_Edit::invalid( 'page', __( 'The front page cannot be the posts page as well. Use another page.', 'leitvia-studio' ), $target + array( 'page' => $page ) );
		}
		$notices = array(
			$page && 'page' !== get_option( 'show_on_front' ) ? __( 'The posts page takes effect once the site has a static front page.', 'leitvia-studio' ) : '',
			$page && 'publish' !== get_post_status( $page ) ? __( 'The page is not published yet, so its address shows nothing to visitors.', 'leitvia-studio' ) : '',
		);
		return array(
			'area'      => 'structure',
			'target'    => $target,
			'base_hash' => Hashes::of( (string) wp_json_encode( get_option( 'page_for_posts' ) ) ),
			'notice'    => implode( ' ', array_filter( $notices ) ),
			'change'    => static fn(): array => array( 'value' => (string) $page ),
		);
	}

	/**
	 * Operation of set-privacy-page: the option wp_page_for_privacy_policy, a page of the site or 0.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_set_privacy_page( array $input ) {
		$page   = (int) ( $input['page'] ?? 0 );
		$target = array( 'option' => 'wp_page_for_privacy_policy' );
		if ( $page && ( 'page' !== get_post_type( $page ) || ! Scope::readable( $page ) ) ) {
			return Block_Edit::invalid( 'page', __( 'There is no page with this ID that agents can read. Take the ID from leitvia/list-content.', 'leitvia-studio' ), $target + array( 'page' => $page ), 'leitvia/list-content' );
		}
		return array(
			'area'      => 'structure',
			'target'    => $target,
			'base_hash' => Hashes::of( (string) wp_json_encode( get_option( 'wp_page_for_privacy_policy' ) ) ),
			'notice'    => $page && 'publish' !== get_post_status( $page ) ? __( 'The page is not published yet, so forms show no link to it.', 'leitvia-studio' ) : '',
			'change'    => static fn(): array => array( 'value' => (string) $page ),
		);
	}

	/**
	 * Operation of set-organization: the fields of the input over the saved Studio settings, which sanitize them
	 * (Settings::sanitize_value()).
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_set_organization( array $input ) {
		if ( isset( $input['language'] ) ) {
			return self::describe_organization_language( $input );
		}
		$fields = array();
		foreach ( Organization::FIELDS as $field ) {
			if ( isset( $input[ $field ] ) ) {
				$fields[ 'organization_' . $field ] = $input[ $field ];
			}
		}
		if ( array_key_exists( 'aggregate_rating', $input ) ) {
			$rating = is_array( $input['aggregate_rating'] ) ? $input['aggregate_rating'] : array();
			foreach ( Organization::RATING_FIELDS as $key => $setting ) {
				$fields[ $setting ] = $rating[ $key ] ?? Settings::DEFAULTS[ $setting ];
			}
		}
		if ( isset( $input['address'] ) ) {
			$fields[ \LeitviaStudio\Address::SETTING ] = 'formal' === $input['address'];
		}
		$target = array( 'option' => Settings::OPTION );
		if ( isset( $input['editorial_page'] ) ) {
			$page = (int) $input['editorial_page'];
			if ( $page && ( 'page' !== get_post_type( $page ) || ! Scope::readable( $page ) ) ) {
				return Block_Edit::invalid( 'editorial_page', __( 'There is no page with this ID that agents can read. Take the ID from leitvia/list-content.', 'leitvia-studio' ), $target + array( 'page' => $page ), 'leitvia/list-content' );
			}
			$fields['editorial_page'] = $page;
		}
		if ( isset( $input['news_schema'] ) ) {
			$fields['news_schema'] = (bool) $input['news_schema'];
		}
		if ( isset( $input['news_categories'] ) ) {
			$categories = array_values( array_unique( array_map( 'intval', (array) $input['news_categories'] ) ) );
			if ( array_filter( $categories, static fn( int $term ): bool => ! term_exists( $term, 'category' ) ) ) {
				return Block_Edit::invalid( 'news_categories', __( 'news_categories takes IDs of categories of this site; terms_of of leitvia/list-content lists them.', 'leitvia-studio' ), $target, 'leitvia/list-content' );
			}
			$fields['news_categories'] = $categories;
		}
		$logo = (int) ( $input['logo'] ?? 0 );
		$size = $logo && wp_attachment_is_image( $logo ) ? wp_get_attachment_image_src( $logo, 'full' ) : false;
		if ( $logo && ( ! $size || min( $size[1], $size[2] ) < \LeitviaStudio\News\Schema::LOGO_MIN ) ) {
			/* translators: %d: fewest pixels */
			return Block_Edit::invalid( 'logo', sprintf( __( 'logo is the ID of a raster image (PNG, JPEG or WebP) from leitvia/list-media of at least %d pixels each way.', 'leitvia-studio' ), \LeitviaStudio\News\Schema::LOGO_MIN ), $target + array( 'image' => $logo ), 'leitvia/list-media' );
		}
		foreach ( (array) ( $input['people'] ?? array() ) as $person ) {
			$image = (int) ( $person['image'] ?? 0 );
			$page  = (int) ( $person['page'] ?? 0 );
			if ( $image && ! wp_attachment_is_image( $image ) ) {
				return Block_Edit::invalid( 'people', __( 'image of a person is the ID of an image from leitvia/list-media.', 'leitvia-studio' ), $target + array( 'image' => $image ), 'leitvia/list-media' );
			}
			if ( $page && 'page' !== get_post_type( $page ) ) {
				return Block_Edit::invalid( 'people', __( 'page of a person is the ID of a page from leitvia/list-content.', 'leitvia-studio' ), $target + array( 'page' => $page ), 'leitvia/list-content' );
			}
		}
		if ( ! $fields ) {
			/* translators: %s: list of field names. */
			return Block_Edit::invalid( 'change', sprintf( __( 'Name what to change: %s.', 'leitvia-studio' ), implode( ', ', array_merge( Organization::FIELDS, array( 'editorial_page', 'aggregate_rating', 'address', 'news_schema', 'news_categories' ) ) ) ), $target );
		}
		$base = self::settings_base( $input, self::ORGANIZATION_KEYS, 'leitvia/get-seo' );
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		return array(
			'area'      => 'structure',
			'target'    => $target,
			'base_hash' => $base,
			'change'    => static fn( array $state ): array => array( 'value' => $fields + (array) $state['value'] ),
		);
	}

	/**
	 * Operation of set-organization with language: the fields of Organization::LANGUAGE_FIELDS for pages in that
	 * language of Polylang, kept in the setting Organization::LANGUAGES. A value replaces the one for all languages
	 * there, an empty one removes it, so the value for all languages applies again; the fields left out stay.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function describe_organization_language( array $input ) {
		$target   = array( 'option' => Settings::OPTION );
		$language = (string) $input['language'];
		$known    = \LeitviaStudio\Model\Languages::list();
		if ( ! in_array( $language, $known, true ) ) {
			return Block_Edit::invalid( 'language', __( 'language is the slug of a language of Polylang; the site has no such language or no Polylang.', 'leitvia-studio' ), $target + array( 'language' => $language ) );
		}
		$other = array_diff( array_keys( $input ), Organization::LANGUAGE_FIELDS, array( 'language', 'base_hash', 'package' ) );
		if ( $other ) {
			/* translators: 1: fields set with language, 2: fields sent */
			return Block_Edit::invalid( 'language', sprintf( __( 'With language only these fields take a value of their own: %1$s. Send the others without language (%2$s).', 'leitvia-studio' ), implode( ', ', Organization::LANGUAGE_FIELDS ), implode( ', ', $other ) ), $target );
		}
		$values = array();
		foreach ( array_intersect_key( $input, array_flip( Organization::LANGUAGE_FIELDS ) ) as $field => $value ) {
			$values[ $field ] = Settings::sanitize_value( 'organization_' . $field, $value );
		}
		foreach ( (array) ( $values['people'] ?? array() ) as $person ) {
			$page = (int) ( $person['page'] ?? 0 );
			if ( $page && 'page' !== get_post_type( $page ) ) {
				return Block_Edit::invalid( 'people', __( 'page of a person is the ID of a page from leitvia/list-content.', 'leitvia-studio' ), $target + array( 'page' => $page ), 'leitvia/list-content' );
			}
		}
		if ( ! $values ) {
			/* translators: %s: list of field names. */
			return Block_Edit::invalid( 'change', sprintf( __( 'Name what to change: %s.', 'leitvia-studio' ), implode( ', ', Organization::LANGUAGE_FIELDS ) ), $target );
		}
		$base = self::settings_base( $input, self::ORGANIZATION_KEYS, 'leitvia/get-seo' );
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		return array(
			'area'      => 'structure',
			'target'    => $target,
			'base_hash' => $base,
			'change'    => static function ( array $state ) use ( $language, $values ): array {
				$all  = (array) ( $state['value'][ Organization::LANGUAGES ] ?? array() );
				$mine = (array) ( $all[ $language ] ?? array() );
				foreach ( $values as $field => $value ) {
					if ( '' === $value || array() === $value ) {
						unset( $mine[ $field ] );
					} else {
						$mine[ $field ] = $value;
					}
				}
				if ( $mine ) {
					$all[ $language ] = $mine;
				} else {
					unset( $all[ $language ] );
				}
				return array( 'value' => array( Organization::LANGUAGES => $all ) + (array) $state['value'] );
			},
		);
	}

	/**
	 * Hash of some keys of the Studio settings, the base_hash of an ability that writes only those: a write of other
	 * settings leaves it as it is. Prefix keys end in _ (organization_).
	 *
	 * @param string[] $keys Setting keys and prefixes.
	 */
	public static function settings_hash_of( array $keys ): string {
		$all  = (array) get_option( Settings::OPTION, array() );
		$mine = array_filter( $all, static fn( $key ): bool => (bool) array_filter( $keys, static fn( string $own ): bool => str_ends_with( $own, '_' ) ? str_starts_with( (string) $key, $own ) : $own === $key ), ARRAY_FILTER_USE_KEY );
		ksort( $mine );
		return Hashes::of( (string) wp_json_encode( (object) $mine ) );
	}

	/**
	 * The base hash of the pipeline for an ability that writes some keys of the Studio settings, one rule for all of
	 * them: an empty base_hash writes over the current settings, the hash of its keys (settings_hash_of(), as the read
	 * ability shows it) checks only them, so writes of other settings in between never make it stale, and the hash of
	 * all settings of older calls still holds while nothing changed. Any other is stale.
	 *
	 * @param array<string, mixed> $input Input.
	 * @param string[]             $keys  Setting keys and prefixes the ability writes.
	 * @param string               $read  Ability that shows the hash.
	 * @return string|\WP_Error
	 */
	public static function settings_base( array $input, array $keys, string $read ) {
		$all   = Hashes::of( (string) wp_json_encode( get_option( Settings::OPTION ) ) );
		$mine  = self::settings_hash_of( $keys );
		$given = (string) ( $input['base_hash'] ?? '' );
		if ( '' === $given || hash_equals( $mine, $given ) || hash_equals( $all, $given ) ) {
			return $all;
		}
		return Rejection::make(
			'leitvia_stale_hash',
			/* translators: 1: current hash, 2: name of a read ability */
			sprintf( __( 'These settings changed since they were read. Read them again with %2$s and repeat the change with base_hash %1$s, or send no base_hash to write over the current values.', 'leitvia-studio' ), $mine, $read ),
			409,
			'stale_hash',
			array( 'option' => Settings::OPTION ),
			$read,
			'once',
			array( 'current_hash' => $mine )
		);
	}

	/**
	 * Operation of set-redirects: the setting redirects over the saved Studio settings, after Redirects::sanitize()
	 * and the check for loops; a row the sanitizer drops is refused, so nothing changes silently.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_set_redirects( array $input ) {
		$target = array( 'option' => Settings::OPTION );
		$given  = array_values( (array) ( $input['redirects'] ?? array() ) );
		$rows   = \LeitviaStudio\Seo\Redirects::sanitize( $given );
		if ( count( $rows ) !== count( $given ) ) {
			$kept = array_column( $rows, 'from' );
			$bad  = array_values( array_filter( array_map( static fn( $row ): string => is_array( $row ) ? (string) ( $row['from'] ?? '' ) : '', $given ), static fn( string $from ): bool => ! in_array( \LeitviaStudio\Seo\Redirects::from( $from ), $kept, true ) ) );
			/* translators: %s: paths */
			return Block_Edit::invalid( 'redirects', sprintf( __( 'These rows are no valid redirect: %s. from is a path of the site, with or without a query, other than the bare start page, used once; status is 301, 302 or 410; to is another path or an https address for 301 and 302 and left out for 410.', 'leitvia-studio' ), implode( ', ', $bad ) ), $target );
		}
		$loops = \LeitviaStudio\Seo\Redirects::loops( $rows );
		if ( $loops ) {
			/* translators: %s: paths */
			return Block_Edit::invalid( 'redirects', sprintf( __( 'These redirects lead back to themselves: %s. Point each to the final address.', 'leitvia-studio' ), implode( ', ', $loops ) ), $target );
		}
		return array(
			'area'      => 'structure',
			'target'    => $target,
			'base_hash' => Hashes::of( (string) wp_json_encode( get_option( Settings::OPTION ) ) ),
			'change'    => static fn( array $state ): array => array( 'value' => array( 'redirects' => $rows ) + (array) $state['value'] ),
		);
	}

	/**
	 * Operation of set-llms: llms_txt, llms_summary, llms_pages, llms_news, robots_disallow and ai_crawlers over the
	 * saved Studio settings. A Disallow path the sanitizer would drop is refused, so nothing changes silently.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_set_llms( array $input ) {
		$target = array( 'option' => Settings::OPTION );
		$fields = array();
		foreach ( array(
			'enabled'     => 'llms_txt',
			'summary'     => 'llms_summary',
			'pages'       => 'llms_pages',
			'ai_crawlers' => 'ai_crawlers',
			'news'        => 'llms_news',
			'disallow'    => 'robots_disallow',
			'take_over'   => 'llms_take_over',
		) as $key => $setting ) {
			if ( array_key_exists( $key, $input ) ) {
				$fields[ $setting ] = $input[ $key ];
			}
		}
		foreach ( (array) ( $fields['llms_pages'] ?? array() ) as $page ) {
			if ( 'publish' !== get_post_status( (int) $page ) || '' !== get_post_field( 'post_password', (int) $page ) || ! Scope::readable( (int) $page ) ) {
				return Block_Edit::invalid( 'pages', __( 'llms.txt lists published pages and posts agents can read only.', 'leitvia-studio' ), $target + array( 'post' => (int) $page ), 'leitvia/list-content' );
			}
		}
		$paths = array_values( (array) ( $fields['robots_disallow'] ?? array() ) );
		$bad   = array_diff( array_map( 'strval', $paths ), \LeitviaStudio\Seo\Llms::disallow_paths( $paths ) );
		if ( $bad || count( array_unique( array_map( 'strval', $paths ) ) ) !== count( $paths ) ) {
			/* translators: %s: paths */
			return Block_Edit::invalid( 'disallow', sprintf( __( 'These Disallow paths are not valid or come twice: %s. Each starts with a slash and has no spaces, line breaks or #.', 'leitvia-studio' ), implode( ', ', $bad ? $bad : array_diff_assoc( $paths, array_unique( $paths ) ) ) ), $target );
		}
		if ( ! $fields ) {
			return Block_Edit::invalid( 'change', __( 'Name what to change: enabled, summary, pages, news, disallow, ai_crawlers or take_over.', 'leitvia-studio' ), $target );
		}
		$on   = array_key_exists( 'llms_txt', $fields ) ? (bool) $fields['llms_txt'] : (bool) leitvia_studio_setting( 'llms_txt' );
		$over = array_key_exists( 'llms_take_over', $fields ) ? (bool) $fields['llms_take_over'] : null;
		$base = self::settings_base( $input, self::LLMS_KEYS, 'leitvia/get-seo' );
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		return array(
			'area'      => 'structure',
			'target'    => $target,
			'base_hash' => $base,
			'notice'    => $on ? \LeitviaStudio\Seo\Llms::held_back( $over ) : '',
			'change'    => static fn( array $state ): array => array( 'value' => $fields + (array) $state['value'] ),
		);
	}

	/**
	 * Operation of set-post-details: the fields sent over the saved ones in POST_DETAILS_OPTION, "" removes a field.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_set_post_details( array $input ) {
		$fields = array_map( static fn( $value ): string => trim( (string) $value ), array_intersect_key( $input, self::POST_DETAILS_CHOICES + array_flip( self::POST_DETAILS_TEXTS ) ) );
		if ( ! $fields ) {
			/* translators: %s: field names */
			return Block_Edit::invalid( 'change', sprintf( __( 'Name what to change: %s.', 'leitvia-studio' ), implode( ', ', array_merge( self::POST_DETAILS_TEXTS, array_keys( self::POST_DETAILS_CHOICES ) ) ) ), array() );
		}
		foreach ( array( 'published_label', 'updated_label' ) as $key ) {
			if ( '' !== ( $fields[ $key ] ?? '' ) && 1 !== substr_count( $fields[ $key ], '%s' ) ) {
				/* translators: 1: field name, 2: the placeholder %s. */
				return Block_Edit::invalid( $key, sprintf( __( '%1$s holds %2$s once, the place of the date.', 'leitvia-studio' ), $key, '%s' ), array() );
			}
		}
		$lead = explode( ':', $fields['category_lead'] ?? '' );
		if ( isset( $lead[1] ) && ! get_term_by( 'slug', $lead[1], $lead[0] ) ) {
			/* translators: %s: taxonomy:slug */
			return Block_Edit::invalid( 'category_lead', sprintf( __( 'There is no term %s. Write it as taxonomy:slug of a term of this site.', 'leitvia-studio' ), $fields['category_lead'] ), array() );
		}
		return array(
			'area'      => 'structure',
			'target'    => array( 'option' => self::POST_DETAILS_OPTION ),
			'base_hash' => Hashes::of( (string) wp_json_encode( get_option( self::POST_DETAILS_OPTION ) ) ),
			'change'    => static fn( array $state ): array => array( 'value' => array_filter( $fields + ( is_array( $state['value'] ) ? $state['value'] : array() ), static fn( $value ): bool => '' !== $value ) ),
		);
	}

	/**
	 * The saved values of set-post-details over those of the theme. Runs on leitvia_post_details.
	 *
	 * @param mixed $details Values of the theme by key.
	 * @return array<string, mixed>
	 */
	public static function post_details( $details ): array {
		$saved = get_option( self::POST_DETAILS_OPTION );
		return array_filter( is_array( $saved ) ? $saved : array(), 'is_string' ) + (array) $details;
	}

	/**
	 * Published pages of the kind privacy of this request, see privacy_page().
	 *
	 * @var list<int>
	 */
	private static array $privacy_pages = array();

	/**
	 * A page of the kind privacy (compose-page, create-content or update-content with kind privacy) becomes the privacy
	 * policy page of the site once it is published, while no other published page is that: WordPress sets a draft of
	 * its own on install, which would keep the forms without a link. A published privacy page stays until
	 * leitvia/set-privacy-page changes it. Runs on wp_after_insert_post; the option changes on shutdown, after a change
	 * package that sets it itself (the step connect of a recipe) is applied with the hash it was made with.
	 *
	 * @param int   $post_id Post ID.
	 * @param mixed $post    Post.
	 */
	public static function privacy_page( int $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || 'page' !== $post->post_type || 'publish' !== $post->post_status || 'privacy' !== get_post_meta( $post_id, '_leitvia_page_kind', true ) ) {
			return;
		}
		if ( ! self::$privacy_pages ) {
			add_action( 'shutdown', array( self::class, 'settle_privacy_page' ) );
		}
		self::$privacy_pages[] = $post_id;
	}

	/**
	 * Makes the first privacy page of privacy_page() that is still published the privacy policy page while no published page is that. Runs on
	 * shutdown.
	 */
	public static function settle_privacy_page(): void {
		$pages               = array_values( array_filter( self::$privacy_pages, static fn( int $page ): bool => 'publish' === get_post_status( $page ) ) );
		self::$privacy_pages = array();
		$current             = (int) get_option( 'wp_page_for_privacy_policy' );
		if ( $pages && ( ! $current || 'publish' !== get_post_status( $current ) ) ) {
			update_option( 'wp_page_for_privacy_policy', $pages[0] );
		}
	}

	/**
	 * The place of the featured image a post has of its own (FEATURED_IMAGE_META) over the choice for its type. Runs on
	 * leitvia_featured_image_place.
	 *
	 * @param mixed $place   Place from the post details of the theme.
	 * @param mixed $post_id Post ID.
	 * @return mixed
	 */
	public static function featured_image_place( $place, $post_id = 0 ) {
		$own = (string) get_post_meta( (int) $post_id, self::FEATURED_IMAGE_META, true );
		return in_array( $own, self::FEATURED_IMAGE_PLACES, true ) ? $own : $place;
	}

	/**
	 * Operation of set-motion: the site setting motion and the settings reading_progress and page_transition that were
	 * sent, over the saved Studio settings.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function describe_set_motion( array $input ): array {
		$values = array_intersect_key( $input, array_flip( array( 'motion', 'reading_progress', 'page_transition' ) ) );
		return array(
			'area'      => 'structure',
			'target'    => array( 'option' => Settings::OPTION ),
			'base_hash' => Hashes::of( (string) wp_json_encode( get_option( Settings::OPTION ) ) ),
			'change'    => static fn( array $state ): array => array( 'value' => $values + (array) $state['value'] ),
		);
	}

	/**
	 * Operations of set-permalinks: permalink_structure, category_base, tag_base and the Studio settings page_tags and
	 * category_no_base, one per field sent. A structure needs a tag that names one post. While the site has published
	 * posts and the structure changes, notice says that their addresses move. category_base "/" empties the option and
	 * turns category_no_base on (Seo\Category_Base), and notice names the category paths a published page holds; any
	 * other category_base turns it off.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_set_permalinks( array $input ) {
		$target = array( 'option' => 'permalink_structure' );
		$ops    = array();
		if ( array_key_exists( 'structure', $input ) ) {
			$structure = '/' . trim( (string) $input['structure'], '/' ) . '/';
			if ( ! preg_match( '/%(postname|post_id)%/', $structure ) ) {
				return Block_Edit::invalid( 'structure', __( 'A permalink structure names one post with %postname% or %post_id%, such as /news/%postname%/.', 'leitvia-studio' ), $target );
			}
			$posts  = (int) wp_count_posts( 'post' )->publish;
			$notice = (string) get_option( 'permalink_structure' ) !== $structure && $posts
				/* translators: %d: number of published posts. */
				? sprintf( _n( '%d published post changes its address. Lead the old address to the new one with leitvia/set-redirects, so links and search results keep working.', '%d published posts change their addresses. Lead the old addresses to the new ones with leitvia/set-redirects, so links and search results keep working.', $posts, 'leitvia-studio' ), $posts )
				: '';
			$ops[] = self::option_op( 'permalink_structure', $structure, $notice );
		}
		// "/" means no base: the WordPress option stays empty and the Studio setting category_no_base takes over.
		$no_base = array_key_exists( 'category_base', $input ) ? '/' === trim( (string) $input['category_base'] ) : null;
		// Anything else that cleans to nothing ("//", ".") would fall back to the default without a word.
		if ( false === $no_base && '' !== trim( (string) $input['category_base'] ) && '' === implode( '', array_map( 'sanitize_title', explode( '/', (string) $input['category_base'] ) ) ) ) {
			return Block_Edit::invalid( 'category_base', __( 'Send / for category addresses without a base, empty for the default or a base such as topic.', 'leitvia-studio' ), array( 'option' => 'category_base' ) );
		}
		// A base may have several levels (knowledge/topic), as Settings, Permalinks allows; each level is a slug.
		$bases = array();
		foreach ( array( 'category_base', 'tag_base' ) as $key ) {
			$bases[ $key ] = array_key_exists( $key, $input )
				? implode( '/', array_filter( array_map( 'sanitize_title', explode( '/', (string) $input[ $key ] ) ) ) )
				: trim( (string) get_option( $key ), '/' );
		}
		if ( '' !== $bases['category_base'] && $bases['category_base'] === $bases['tag_base'] ) {
			return Block_Edit::invalid( 'category_base', __( 'Categories and tags need different bases, or their addresses would collide.', 'leitvia-studio' ), array( 'option' => 'category_base' ) );
		}
		foreach ( $bases as $key => $base ) {
			if ( array_key_exists( $key, $input ) ) {
				$ops[] = self::option_op( $key, $base, 'category_base' === $key && $no_base ? self::category_collisions() : '' );
			}
		}
		$values = array_key_exists( 'page_tags', $input ) ? array( 'page_tags' => (bool) $input['page_tags'] ) : array();
		if ( null !== $no_base && (bool) leitvia_studio_setting( 'category_no_base' ) !== $no_base ) {
			$values['category_no_base'] = $no_base;
		}
		if ( $values ) {
			$ops[] = array(
				'area'      => 'structure',
				'target'    => array( 'option' => Settings::OPTION ),
				'base_hash' => Hashes::of( (string) wp_json_encode( get_option( Settings::OPTION ) ) ),
				'change'    => static fn( array $state ): array => array( 'value' => $values + (array) $state['value'] ),
			);
		}
		if ( ! $ops ) {
			return Block_Edit::invalid( 'change', __( 'Name what to change: structure, category_base, tag_base or page_tags.', 'leitvia-studio' ), $target );
		}
		return 1 === count( $ops ) ? $ops[0] : array( 'batch' => $ops );
	}

	/**
	 * Notice of category_base "/": the category paths a published page holds too, whose page keeps the bare address;
	 * '' for none.
	 */
	private static function category_collisions(): string {
		$paths = array_map( static fn( string $path ): string => '/' . $path . '/', \LeitviaStudio\Seo\Category_Base::collisions() );
		return $paths
			/* translators: %s: list of addresses such as /travel/. */
			? sprintf( __( 'A published page has the same address as a category: %s. The page keeps the address and the category archive stays out of reach there; change the slug of the page or the category.', 'leitvia-studio' ), implode( ', ', $paths ) )
			: '';
	}

	/**
	 * One operation on an option of Pipeline::OPTIONS that sets it to a value, with the hash of its current value.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  New value.
	 * @param string $notice Notice for the result, '' for none.
	 * @return array<string, mixed>
	 */
	private static function option_op( string $option, $value, string $notice = '' ): array {
		return array(
			'area'      => 'structure',
			'target'    => array( 'option' => $option ),
			'base_hash' => Hashes::of( (string) wp_json_encode( get_option( $option ) ) ),
			'notice'    => $notice,
			'change'    => static fn(): array => array( 'value' => $value ),
		);
	}

	/**
	 * Operations of set-site-identity: blogname, blogdescription, site_logo, site_icon and the setting logo_dark (logo
	 * on a dark surface, see Tokens\Dark_Logo), one per field sent. Core
	 * returns site_logo as theme mod custom_logo as well (_override_custom_logo_theme_mod()), so core/site-logo and
	 * get_custom_logo() show the same image. Images are checked before anything runs, so a call changes all its fields
	 * or none.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_set_site_identity( array $input ) {
		$options = array(
			'title'     => 'blogname',
			'tagline'   => 'blogdescription',
			'logo'      => 'site_logo',
			'icon'      => 'site_icon',
			'logo_dark' => Settings::OPTION,
		);
		$batch   = array();
		foreach ( array_intersect_key( $options, $input ) as $field => $option ) {
			$target = array( 'option' => $option );
			if ( 'title' === $field || 'tagline' === $field ) {
				$value = sanitize_text_field( (string) $input[ $field ] );
				if ( 'title' === $field && '' === $value ) {
					return Block_Edit::invalid( 'title', __( 'The site title cannot be empty.', 'leitvia-studio' ), $target );
				}
				$batch[] = self::option_op( $option, $value );
				continue;
			}
			$id = (int) $input[ $field ];
			if ( $id && ( ! wp_attachment_is_image( $id ) || ! Scope::readable( $id ) ) ) {
				return Block_Edit::invalid( $field, __( 'The ID is no image of the media library.', 'leitvia-studio' ), $target + array( 'image' => $id ), 'leitvia/list-media' );
			}
			if ( 'logo_dark' === $field ) {
				$batch[] = array( 'change' => static fn( array $state ): array => array( 'value' => array( 'logo_dark' => $id ) + (array) $state['value'] ) ) + self::option_op( $option, null );
				continue;
			}
			$size    = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;
			$small   = 'icon' === $field && $size && ( (int) $size[1] !== (int) $size[2] || (int) $size[1] < 512 );
			$batch[] = self::option_op( $option, $id, $small ? __( 'The site icon should be square and at least 512 pixels wide, or browsers show it blurred or cut. leitvia/crop-media with the whole image as rectangle, square true and min_size 512 makes such a copy with a transparent margin.', 'leitvia-studio' ) : '' );
		}
		if ( ! $batch ) {
			/* translators: %s: list of field names. */
			return Block_Edit::invalid( 'change', sprintf( __( 'Name what to change: %s.', 'leitvia-studio' ), implode( ', ', array_keys( $options ) ) ), array( 'option' => 'blogname' ) );
		}
		return array( 'batch' => $batch );
	}

	/**
	 * Operations of set-front-page: show_on_front page with page_on_front the page, or show_on_front posts with
	 * page_on_front 0.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_set_front_page( array $input ) {
		$page   = (int) ( $input['page'] ?? 0 );
		$target = array( 'option' => 'page_on_front' );
		if ( $page && ( 'page' !== get_post_type( $page ) || ! Scope::readable( $page ) ) ) {
			return Block_Edit::invalid( 'page', __( 'There is no page with this ID that agents can read. Take the ID from leitvia/list-content.', 'leitvia-studio' ), $target + array( 'page' => $page ), 'leitvia/list-content' );
		}
		if ( $page && (int) get_option( 'page_for_posts' ) === $page ) {
			return Block_Edit::invalid( 'page', __( 'The posts page cannot be the front page as well. Use another page, or move the posts page first with leitvia/set-posts-page.', 'leitvia-studio' ), $target + array( 'page' => $page ), 'leitvia/set-posts-page' );
		}
		return array(
			'batch' => array(
				self::option_op( 'show_on_front', $page ? 'page' : 'posts' ),
				self::option_op( 'page_on_front', (string) $page, $page && 'publish' !== get_post_status( $page ) ? __( 'The page is not published yet, so the address of the site shows nothing to visitors.', 'leitvia-studio' ) : '' ),
			),
		);
	}

	/**
	 * Output of get-consent-providers: the saved providers, the other services the placeholder knows and the hash.
	 *
	 * @return array<string, mixed>
	 */
	public static function consent_providers(): array {
		$providers = Consent::sanitize_providers( leitvia_studio_setting( 'consent_providers' ) );
		$saved     = array_flip( array_column( $providers, 'key' ) );
		$services  = array();
		foreach ( array_diff_key( Consent::services(), $saved ) as $key => $service ) {
			$services[] = array(
				'key'   => (string) $key,
				'label' => (string) ( $service['label'] ?? $key ),
			);
		}
		return array(
			'providers' => $providers,
			'services'  => $services,
			'hash'      => Hashes::of( (string) wp_json_encode( $providers ) ),
		);
	}

	/**
	 * Operation of set-consent-providers: the list sanitized as the settings page does (Consent::sanitize_providers())
	 * in place of the saved one. A provider the sanitizing would drop is rejected, so nothing vanishes unnoticed.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_set_consent_providers( array $input ) {
		$target  = array( 'option' => Settings::OPTION );
		$current = (string) self::consent_providers()['hash'];
		$given   = (string) ( $input['base_hash'] ?? '' );
		// One rule for the settings abilities (settings_base()): an empty base_hash writes over the current list.
		if ( '' !== $given && ! hash_equals( $current, $given ) ) {
			return Rejection::make(
				'leitvia_stale_hash',
				/* translators: %s: current hash of the providers */
				sprintf( __( 'The providers changed since they were read. Read them with leitvia/get-consent-providers and repeat the change on the current list with base_hash %s.', 'leitvia-studio' ), $current ),
				409,
				'stale_hash',
				$target,
				'leitvia/get-consent-providers',
				'once',
				array( 'current_hash' => $current )
			);
		}
		$given   = array_values( (array) ( $input['providers'] ?? array() ) );
		$dropped = array();
		foreach ( $given as $i => $provider ) {
			if ( ! Consent::sanitize_providers( array( $provider ) ) ) {
				$dropped[] = (string) ( $i + 1 );
			}
		}
		if ( $dropped ) {
			return Block_Edit::invalid(
				'providers',
				/* translators: %s: positions of the providers in the list, such as 1, 3 */
				sprintf( __( 'These providers of the list have no name or no valid host of another site, such as maps.example.com: %s.', 'leitvia-studio' ), implode( ', ', $dropped ) ),
				$target,
				'leitvia/get-consent-providers'
			);
		}
		$clean = Consent::sanitize_providers( $given );
		return array(
			'area'      => 'structure',
			'target'    => $target,
			'base_hash' => Hashes::of( (string) wp_json_encode( get_option( Settings::OPTION ) ) ),
			'change'    => static fn( array $state ): array => array( 'value' => array( 'consent_providers' => $clean ) + (array) $state['value'] ),
		);
	}

	/**
	 * Operation of define-content-type: the entries of the input over the stored declaration, see merge_entry(). An
	 * entry keeps the showInAbilities a person set. The declaration of get-content-model may come back whole: a
	 * showInAbilities equal to the one in effect and an unchanged entry declared in code pass, only a change of them is
	 * refused.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_define_content_type( array $input ) {
		$decl      = (array) ( $input['declaration'] ?? array() );
		$reference = self::$building_block ?? Model::current();
		$code      = Model::code();
		$check     = $decl;
		foreach ( Model::SECTIONS as $section ) {
			foreach ( (array) ( $decl[ $section ] ?? array() ) as $key => $entry ) {
				if ( is_array( $entry ) && isset( $code[ $section ][ $key ] ) && $code[ $section ][ $key ] == $entry ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Same entry, order of keys aside.
					unset( $decl[ $section ][ $key ], $check[ $section ][ $key ] );
				} elseif ( is_array( $entry ) && array_key_exists( 'showInAbilities', $entry ) && (bool) ( $reference[ $section ][ $key ]['showInAbilities'] ?? false ) === (bool) $entry['showInAbilities'] ) {
					unset( $check[ $section ][ $key ]['showInAbilities'] );
				}
			}
		}
		if ( self::has_key( $check, 'showInAbilities' ) ) {
			return Rejection::make( 'leitvia_forbidden_field', __( 'Agents may not change showInAbilities. Whether content is open to AI abilities is the decision of a person; send the value leitvia/get-content-model returns or remove the field, and try again.', 'leitvia-studio' ), 403, 'show_in_abilities', array( 'option' => Pipeline::MODEL_OPTION ) );
		}
		// A building block keeps the address the site stored for its entry, such as one a recipe gave it.
		$from_block = null !== self::$building_block;
		// A migration lets published pages keep their addresses until entries replace them, see Registrar::hand_over().
		if ( ! empty( $input['migration'] ) ) {
			foreach ( (array) ( $decl['postTypes'] ?? array() ) as $key => $entry ) {
				if ( is_array( $entry ) ) {
					$decl['postTypes'][ $key ]['keepPages'] = true;
				}
			}
		}
		$reasons = array_filter( array_map( static fn( $type ): string => is_string( $type ) ? Scope::closed_reason( $type ) : '', (array) ( $decl[ Model::ADOPTED ] ?? array() ) ) );
		return array(
			'area'   => 'structure',
			'notice' => $reasons ? __( 'Still closed to agents after this change:', 'leitvia-studio' ) . ' ' . implode( ' ', $reasons ) : '',
			'target' => array( 'option' => Pipeline::MODEL_OPTION ),
			'change' => static function ( array $state ) use ( $decl, $from_block ) {
				$stored = is_array( $state['value'] ) ? $state['value'] : array();
				$merged = array( 'version' => 1 );
				foreach ( Model::SECTIONS as $section ) {
					$kept    = (array) ( $stored[ $section ] ?? array() );
					$entries = (array) ( $decl[ $section ] ?? array() );
					foreach ( $entries as $key => $entry ) {
						if ( is_array( $entry ) && isset( $kept[ $key ] ) && is_array( $kept[ $key ] ) ) {
							$entries[ $key ] = self::merge_entry( $section, $kept[ $key ], $from_block ? array_diff_key( $entry, array( 'slug' => true ) ) : $entry );
						}
						if ( is_array( $entry ) && isset( $kept[ $key ]['showInAbilities'] ) ) {
							$entries[ $key ]['showInAbilities'] = $kept[ $key ]['showInAbilities'];
						}
					}
					if ( $entries + $kept ) {
						$merged[ $section ] = $entries + $kept;
					}
				}
				$adopted = Model::join_adopted( $stored, $decl );
				if ( $adopted ) {
					$merged[ Model::ADOPTED ] = $adopted;
				}
				$valid = Model::save( $merged, true );
				if ( is_wp_error( $valid ) ) {
					$findings = array();
					foreach ( (array) ( $valid->get_error_data()['errors'] ?? array() ) as $error ) {
						$findings[] = array(
							'check'    => 'leitvia/content-model',
							'severity' => 'error',
							'block'    => (string) ( $error['path'] ?? '' ),
							'message'  => (string) ( $error['message'] ?? $valid->get_error_message() ),
							'fix'      => __( 'Change the entry at this path of the declaration.', 'leitvia-studio' ),
						);
					}
					return self::check_failed( array( 'option' => Pipeline::MODEL_OPTION ), $findings, 'leitvia/get-content-model' );
				}
				$clashes = self::address_clashes( $decl, $merged );
				if ( $clashes ) {
					return self::check_failed( array( 'option' => Pipeline::MODEL_OPTION ), $clashes, 'leitvia/list-content' );
				}
				return array( 'value' => $merged );
			},
		);
	}

	/**
	 * Findings for entries of the input that take an address another one has: the base of a published page (its
	 * subpages would lead to a 404, since the rules of the type come first) or of another public post type or
	 * taxonomy. Only an address the entry does not have yet counts, so a known clash does not block other changes. A
	 * post type with keepPages leaves each address to its page until an entry takes it (Registrar::hand_over()), so a
	 * page is no clash for it.
	 *
	 * @param array<string, mixed> $decl   Declaration of the input.
	 * @param array<string, mixed> $merged Declaration after the change.
	 * @return list<array<string, string>>
	 */
	private static function address_clashes( array $decl, array $merged ): array {
		$taken = array();
		foreach ( array_merge( get_post_types( array( 'public' => true ), 'objects' ), get_taxonomies( array( 'public' => true ), 'objects' ) ) as $object ) {
			// A type the content model registered but the model after the change no longer holds leaves its address.
			$section = $object instanceof \WP_Post_Type ? 'postTypes' : 'taxonomies';
			$owned   = 'postTypes' === $section ? Registrar::owns_post_type( $object->name ) : Registrar::owns_taxonomy( $object->name );
			if ( $owned && ! isset( $merged[ $section ][ $object->name ] ) ) {
				continue;
			}
			$rewrite = $object->rewrite;
			if ( is_array( $rewrite ) && '' !== trim( (string) ( $rewrite['slug'] ?? '' ), '/' ) ) {
				$taken[ self::address( (string) $rewrite['slug'], ! empty( $rewrite['with_front'] ) ) ][ $object->name ] = $object->name;
			}
		}
		$planned = array();
		foreach ( array( 'postTypes', 'taxonomies' ) as $section ) {
			foreach ( (array) ( $merged[ $section ] ?? array() ) as $key => $entry ) {
				$entry = (array) $entry;
				$open  = ! empty( $entry['public'] ) && ( 'taxonomies' === $section || ( $entry['singlePages'] ?? true ) );
				if ( $open ) {
					$planned[ $section ][ (string) $key ] = self::address( (string) ( $entry['slug'] ?? $key ), ! empty( $entry['withFront'] ) );
				}
			}
		}
		$findings = array();
		foreach ( array( 'postTypes', 'taxonomies' ) as $section ) {
			foreach ( array_keys( (array) ( $decl[ $section ] ?? array() ) ) as $key ) {
				$key  = (string) $key;
				$base = $planned[ $section ][ $key ] ?? '';
				if ( '' === $base || isset( $taken[ $base ][ $key ] ) ) {
					continue;
				}
				$others = array_values( $taken[ $base ] ?? array() );
				foreach ( $planned as $other_section => $entries ) {
					foreach ( $entries as $other => $address ) {
						if ( $address === $base && ( $other_section !== $section || $other !== $key ) ) {
							$others[] = $other;
						}
					}
				}
				$page    = get_page_by_path( $base );
				$keeps   = 'postTypes' === $section && ! empty( $merged['postTypes'][ $key ]['keepPages'] );
				$page    = $page instanceof \WP_Post && 'publish' === $page->post_status && ! $keeps ? $page : null;
				$message = match ( true ) {
					null !== $page => sprintf(
						/* translators: 1: address such as /services/, 2: page title, 3: page ID */
						__( 'The address %1$s belongs to the published page %2$s (ID %3$d). Its subpages would lead to a 404 once the content type takes the address.', 'leitvia-studio' ),
						'/' . $base . '/',
						$page->post_title,
						$page->ID
					),
					/* translators: 1: address such as /services/, 2: names of post types or taxonomies */
					(bool) $others => sprintf( __( 'The address %1$s belongs to %2$s already.', 'leitvia-studio' ), '/' . $base . '/', implode( ', ', array_unique( $others ) ) ),
					default => '',
				};
				if ( '' !== $message ) {
					$findings[] = array(
						'check'    => 'leitvia/content-model',
						'severity' => 'error',
						'block'    => '/' . $section . '/' . $key . '/slug',
						'message'  => $message,
						'fix'      => null !== $page
							/* translators: %d: page ID */
							? sprintf( __( 'To move the pages over one by one, repeat the call with migration true: each address stays with its page until an entry with that path is published. Or give page %d another slug with leitvia/update-content (slug) or move it under another parent, then repeat the call. Or choose another slug for the content type.', 'leitvia-studio' ), $page->ID )
							: __( 'Choose another slug, or move or rename the page first.', 'leitvia-studio' ),
					);
				}
			}
		}
		return $findings;
	}

	/**
	 * Path of the archive address of a slug, without slashes around it: with the prefix of the post permalinks when
	 * with_front is on.
	 *
	 * @param string $slug       Rewrite slug.
	 * @param bool   $with_front Whether the prefix of the post permalinks comes first.
	 */
	private static function address( string $slug, bool $with_front ): string {
		global $wp_rewrite;
		$front = $with_front && $wp_rewrite instanceof \WP_Rewrite ? trim( (string) $wp_rewrite->front, '/' ) : '';
		return trim( ( '' !== $front ? $front . '/' : '' ) . trim( $slug, '/' ), '/' );
	}

	/**
	 * Stored values of the site settings of the content model with bindable true, by key; null for a value never set.
	 * The binding source leitvia/setting shows them to every visitor, so reading them reveals nothing.
	 *
	 * @return array<string, mixed>
	 */
	public static function site_settings(): array {
		$values = array();
		foreach ( (array) ( Model::current()['settings'] ?? array() ) as $key => $setting ) {
			if ( ! empty( $setting['bindable'] ) ) {
				$values[ (string) $key ] = get_option( Registrar::SETTING_PREFIX . $key, null );
			}
		}
		return $values;
	}

	/**
	 * Hash of the values of the bindable site settings, the base hash of update-site-values.
	 *
	 * @param array<string, mixed>|null $values Values from site_settings(), read again when null.
	 */
	public static function settings_hash( ?array $values = null ): string {
		return Hashes::of( (string) wp_json_encode( (object) ( $values ?? self::site_settings() ) ) );
	}

	/**
	 * Operations of update-site-values: one option operation per value, checked against the field type of its
	 * setting before anything runs, so a call changes all its settings or none. The base hash covers all bindable
	 * settings; each operation then carries the hash of its option, as the pipeline checks it.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_update_site_values( array $input ) {
		$settings = (array) ( Model::current()['settings'] ?? array() );
		$values   = (array) ( $input['values'] ?? array() );
		if ( ! $values ) {
			return Block_Edit::invalid( 'values', __( 'Name at least one setting in values.', 'leitvia-studio' ), array(), 'leitvia/get-content-model' );
		}
		$current = self::settings_hash();
		$given   = (string) ( $input['base_hash'] ?? '' );
		// One rule for the settings abilities (settings_base()): an empty base_hash writes over the current values.
		if ( '' !== $given && ! hash_equals( $current, $given ) ) {
			return Rejection::make(
				'leitvia_stale_hash',
				/* translators: %s: current hash of the site settings */
				sprintf( __( 'The site settings changed since they were read. Read them with leitvia/get-content-model and repeat the change on the current values with base_hash %s.', 'leitvia-studio' ), $current ),
				409,
				'stale_hash',
				array(),
				'leitvia/get-content-model',
				'once',
				array( 'current_hash' => $current )
			);
		}
		$batch = array();
		foreach ( $values as $key => $value ) {
			// The date and time format of the site (PHP date characters, such as j. F Y), options of WordPress itself.
			if ( in_array( $key, array( 'date_format', 'time_format' ), true ) ) {
				$format = is_string( $value ) ? trim( $value ) : '';
				if ( '' === $format || strlen( $format ) > 40 || wp_strip_all_tags( $format ) !== $format ) {
					return Block_Edit::invalid( 'value', __( 'A date or time format is a short text of PHP date characters, such as j. F Y or H:i.', 'leitvia-studio' ), array( 'option' => $key ) );
				}
				$batch[] = array(
					'area'      => 'structure',
					'target'    => array( 'option' => $key ),
					'base_hash' => Hashes::of( (string) wp_json_encode( get_option( $key ) ) ),
					'change'    => static fn(): array => array( 'value' => sanitize_option( $key, $format ) ),
				);
				continue;
			}
			// An old key of a renamed setting writes the new one (Setting_Aliases).
			$key    = Setting_Aliases::resolve( (string) $key );
			$option = Registrar::SETTING_PREFIX . $key;
			$target = array(
				'option'  => $option,
				'setting' => $key,
			);
			$field  = $settings[ $key ] ?? null;
			if ( ! is_array( $field ) || empty( $field['bindable'] ) ) {
				$bindable = array_map( 'strval', array_keys( self::site_settings() ) );
				return Block_Edit::invalid(
					'setting',
					$bindable
						/* translators: %s: list of setting keys */
						? sprintf( __( 'The content model has no bindable site setting with this key. Use one of these: %s.', 'leitvia-studio' ), implode( ', ', $bindable ) )
						: __( 'The content model has no bindable site setting. Declare one with bindable true through leitvia/define-content-type first.', 'leitvia-studio' ),
					$target,
					'leitvia/get-content-model'
				);
			}
			$schema = Registrar::schema_for( $field )[1];
			$value  = 'datetime' === $field['type'] && is_string( $value ) ? Registrar::datetime( $value ) : $value;
			// An empty string empties a text, also an email or a web address, whose format it is not.
			$valid = '' === $value && 'string' === ( $schema['type'] ?? '' ) && ! isset( $schema['enum'] ) ? true : rest_validate_value_from_schema( $value, $schema, $key );
			if ( is_wp_error( $valid ) ) {
				return Block_Edit::invalid( 'value', $valid->get_error_message(), $target, 'leitvia/get-content-model' );
			}
			$value = rest_sanitize_value_from_schema( $value, $schema, $key );
			if ( 'image' === $field['type'] && $value && ( ! wp_attachment_is_image( (int) $value ) || ! Scope::readable( (int) $value ) ) ) {
				return Block_Edit::invalid( 'value', __( 'The ID is no image of the media library.', 'leitvia-studio' ), $target, 'leitvia/list-media' );
			}
			$item = array(
				'area'      => 'structure',
				'target'    => array( 'option' => $option ),
				'base_hash' => Hashes::of( (string) wp_json_encode( get_option( $option ) ) ),
				'change'    => static fn(): array => array( 'value' => $value ),
			);
			// Phone, email and address show the business details while those are set: the value is stored, the caller
			// learns that visitors do not see it.
			if ( null !== Bindings::organization( $key ) ) {
				$fields  = 'address' === $key ? array( 'organization_street', 'organization_postal_code', 'organization_city' ) : array( 'organization_' . $key );
				$message = sprintf(
					/* translators: 1: setting key, for example phone; 2: ability name */
					__( 'The value of %1$s is stored, but pages show the business details of the site instead. Change those with %2$s.', 'leitvia-studio' ),
					$key,
					'leitvia/set-organization'
				);
				$item['notice']  = $message;
				$item['notices'] = array(
					array(
						'code'         => 'setting_shadowed_by_organization',
						'setting'      => $key,
						'organization' => $fields,
						'ability'      => 'leitvia/set-organization',
						'message'      => $message,
					),
				);
			}
			$batch[] = $item;
		}
		return array( 'batch' => $batch );
	}

	/**
	 * A stored entry of the content model with the entry of the input over it. Post types and taxonomies merge at field
	 * level, so a declaration that is added again (a recipe or building block) keeps what a person added: the input sets
	 * its own keys and fields, every field, repeater and supports value it does not name stays, and the postTypes of a
	 * taxonomy are joined. Relations and settings are replaced whole, as they have no parts of their own; only the
	 * renamedFrom of a setting is joined, so a second building block that declares the same setting keeps the old keys
	 * of the first reachable.
	 *
	 * @param string               $section Section of the content model.
	 * @param array<string, mixed> $kept    Stored entry.
	 * @param array<string, mixed> $entry   Entry of the input.
	 * @return array<string, mixed>
	 */
	public static function merge_entry( string $section, array $kept, array $entry ): array {
		if ( 'settings' === $section && ( isset( $kept['renamedFrom'] ) || isset( $entry['renamedFrom'] ) ) ) {
			$entry['renamedFrom'] = array_values( array_unique( array_merge( (array) ( $kept['renamedFrom'] ?? array() ), (array) ( $entry['renamedFrom'] ?? array() ) ) ) );
		}
		if ( ! in_array( $section, array( 'postTypes', 'taxonomies' ), true ) ) {
			return $entry;
		}
		$merged = $entry + $kept;
		$join   = static fn( string $key ): array => array_values( array_unique( array_merge( (array) ( $kept[ $key ] ?? array() ), (array) ( $entry[ $key ] ?? array() ) ) ) );
		if ( 'taxonomies' === $section ) {
			$merged['postTypes'] = $join( 'postTypes' );
			return $merged;
		}
		if ( isset( $kept['supports'], $entry['supports'] ) ) {
			$merged['supports'] = $join( 'supports' );
		}
		if ( isset( $kept['fields'] ) || isset( $entry['fields'] ) ) {
			$merged['fields'] = array_merge( (array) ( $kept['fields'] ?? array() ), (array) ( $entry['fields'] ?? array() ) );
		}
		if ( isset( $kept['repeaters'] ) || isset( $entry['repeaters'] ) ) {
			$repeaters = (array) ( $kept['repeaters'] ?? array() );
			foreach ( (array) ( $entry['repeaters'] ?? array() ) as $key => $repeater ) {
				$old               = (array) ( $repeaters[ $key ] ?? array() );
				$repeaters[ $key ] = (array) $repeater + $old;
				if ( isset( $old['fields'] ) || isset( $repeater['fields'] ) ) {
					$repeaters[ $key ]['fields'] = array_merge( (array) ( $old['fields'] ?? array() ), (array) ( $repeater['fields'] ?? array() ) );
				}
			}
			$merged['repeaters'] = $repeaters;
		}
		return $merged;
	}

	/**
	 * Operation of update-navigation.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_update_navigation( array $input ) {
		$create = ! empty( $input['create'] );
		$title  = isset( $input['title'] ) ? sanitize_text_field( (string) $input['title'] ) : null;
		$links  = isset( $input['items'] ) || isset( $input['content'] );
		if ( ( isset( $input['items'] ) && isset( $input['content'] ) ) || ( ! $links && ( $create || null === $title ) ) ) {
			return Block_Edit::invalid( 'change', __( 'Send either items or content; title alone renames a menu.', 'leitvia-studio' ) );
		}
		$id = (int) ( $input['navigation'] ?? 0 );
		if ( $create && $id ) {
			return Block_Edit::invalid( 'navigation', __( 'create makes a new menu: leave out navigation.', 'leitvia-studio' ), array( 'post' => $id ) );
		}
		if ( $id && 'wp_navigation' !== get_post_type( $id ) ) {
			return Block_Edit::invalid( 'navigation', __( 'There is no navigation menu with this ID.', 'leitvia-studio' ), array( 'post' => $id ) );
		}
		if ( ! $id && ! $create ) {
			$latest = get_posts(
				array(
					'post_type'      => 'wp_navigation',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$id     = (int) ( $latest[0] ?? 0 );
		}
		foreach ( (array) ( $input['items'] ?? array() ) as $index => $item ) {
			$invalid = self::invalid_item( (array) $item, (int) $index );
			if ( $invalid ) {
				return $invalid;
			}
		}
		if ( ! $links && ! $id ) {
			return Block_Edit::invalid( 'navigation', __( 'The site has no menu to rename; make one with items or content.', 'leitvia-studio' ) );
		}
		$content = match ( true ) {
			isset( $input['content'] ) => (string) $input['content'],
			isset( $input['items'] )   => serialize_blocks( self::links( (array) $input['items'] ) ),
			default                    => null,
		};
		$target = $id ? array( 'post' => $id ) : array(
			'post'      => 0,
			'post_type' => 'wp_navigation',
		);
		return array(
			'area'   => 'structure',
			'target' => $target,
			'notice' => $create ? __( 'target.post is the ID of the new menu: set it as ref of core/navigation in the part that shows it, such as header-de, with leitvia/update-template-part.', 'leitvia-studio' ) : '',
			'change' => static function ( array $state ) use ( $content, $target, $title ) {
				$findings = null === $content ? array() : self::navigation_findings( parse_blocks( $content ), 'p:' );
				if ( $findings ) {
					return self::check_failed( $target, $findings, 'leitvia/list-blocks' );
				}
				$new = null !== $title ? array( 'post_title' => $title ) : ( $state['post_title'] ? array() : array( 'post_title' => __( 'Navigation', 'leitvia-studio' ) ) );
				// Core renders only a published menu: a draft one (from an earlier run) is published with the change.
				return ( null === $content ? array() : array( 'post_content' => $content ) ) + array( 'post_status' => 'publish' ) + $new + $state;
			},
		);
	}

	/**
	 * Operation of update-template-part.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_update_template_part( array $input ) {
		$name  = (string) ( $input['part'] ?? '' );
		$area  = null;
		$title = '';
		// With Polylang the theme shows <part>-<language> (header-de) in place of <part> while that language is shown.
		$languages = function_exists( 'pll_languages_list' ) ? (array) pll_languages_list( array( 'fields' => 'slug' ) ) : array();
		foreach ( (array) ( leitvia_studio_contract()->data()['templateParts'] ?? array() ) as $part ) {
			$base = (string) ( $part['name'] ?? '' );
			if ( $base === $name || ( str_starts_with( $name, $base . '-' ) && in_array( substr( $name, strlen( $base ) + 1 ), $languages, true ) ) ) {
				$area  = (string) ( $part['area'] ?? 'uncategorized' );
				$title = $base === $name ? '' : ucfirst( $base ) . ' (' . substr( $name, strlen( $base ) + 1 ) . ')';
			}
			if ( $base === $name ) {
				break;
			}
		}
		// Panels of mega menus are no part of the contract: a saved part in the area mega-menu or a new mega-menu-<name>.
		if ( null === $area && Mega_Menu::is_panel( $name ) ) {
			$area  = 'mega-menu';
			$title = ucfirst( str_replace( '-', ' ', $name ) );
		}
		if ( null === $area ) {
			return Block_Edit::invalid( 'part', __( 'The contract has no template part with this name. Panels of mega menus are named mega-menu-<name>.', 'leitvia-studio' ), array( 'part' => $name ), 'leitvia/get-contract' );
		}
		if ( ! empty( $input['delete'] ) ) {
			return self::delete_panel( $name, $area, $input );
		}
		// Edits alone change the part as it is stored, or as the theme ships it.
		$template = get_block_template( get_stylesheet() . '//' . $name, 'wp_template_part' );
		// A new part that waits in the open package of this key: edits build on it, and the write takes its place there
		// (Packages::add()), so applying creates one part and not <part>-2.
		$waiting = $template && $template->wp_id ? array() : Packages::waiting_create( '' !== (string) ( $input['package'] ?? '' ) ? Packages::operations( Packages::find( (string) $input['package'] ) ) : array(), 'wp_template_part', $name );
		if ( $waiting ) {
			$template = (object) array(
				'content' => (string) ( $waiting['state']['post_content'] ?? '' ),
				'title'   => (string) ( $waiting['state']['post_title'] ?? $name ),
				'wp_id'   => 0,
			);
		}
		$stored = ! empty( $input['edits'] ) && ! isset( $input['pattern'] ) && ! isset( $input['content'] ) && $template;
		if ( ! $stored && isset( $input['pattern'] ) === isset( $input['content'] ) ) {
			return Block_Edit::invalid( 'change', __( 'Send either a pattern or content.', 'leitvia-studio' ), array( 'part' => $name ) );
		}
		$content = (string) ( $input['content'] ?? '' );
		if ( isset( $input['pattern'] ) ) {
			$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( (string) $input['pattern'] );
			$fits    = $pattern && ( in_array( 'core/template-part/' . $area, (array) ( $pattern['blockTypes'] ?? array() ), true ) || array_intersect( array( $name, $area ), (array) ( $pattern['categories'] ?? array() ) ) );
			if ( ! $fits && 'mega-menu' === $area ) {
				return Rejection::make( 'leitvia_unknown_pattern', __( 'There is no pattern with this name for a mega menu panel. Use one of the patterns the rejection lists in patterns.', 'leitvia-studio' ), 404, 'pattern', array( 'pattern' => (string) $input['pattern'] ), 'leitvia/get-contract', 'once', array( 'patterns' => array_column( Mega_Menu::panel_patterns(), 'name' ) ) );
			}
			if ( ! $fits ) {
				return Rejection::make( 'leitvia_unknown_pattern', __( 'There is no pattern with this name for this template part. List the patterns of its area and use one of them.', 'leitvia-studio' ), 404, 'pattern', array( 'pattern' => (string) $input['pattern'] ), 'leitvia/list-patterns' );
			}
			$content = Block_Edit::pattern_content( (string) $input['pattern'] );
			if ( ! empty( $input['edits'] ) ) {
				$content = Build::edit( $content, (array) $input['edits'], array( 'part' => $name ) );
				if ( is_wp_error( $content ) ) {
					return $content;
				}
			}
			// A recipe links the sample links itself (Recipes::linked_part(), the kits of add-ons by their label).
			$content = '' === Recipes::running() ? self::without_sample_links( $content ) : $content;
		} elseif ( $stored ) {
			$content = Build::edit( (string) $template->content, (array) $input['edits'], array( 'part' => $name ) );
			if ( is_wp_error( $content ) ) {
				return $content;
			}
		} elseif ( ! empty( $input['edits'] ) ) {
			return Block_Edit::invalid( 'change', __( 'Edits change a pattern or, sent alone, the part as it is: send them without content, or send the changed markup as content.', 'leitvia-studio' ), array( 'part' => $name ) );
		}
		if ( isset( $input['content'] ) && $template ) {
			$content = self::keep_navigation( $content, (string) $template->content );
		}
		$id     = $template && $template->wp_id ? (int) $template->wp_id : 0;
		$target = $id ? array( 'post' => $id ) : array(
			'post'      => 0,
			'post_type' => 'wp_template_part',
		);
		// A part the theme ships as a file only gets a post with the terms core finds it by.
		$new = $id ? array() : array(
			'post_title' => $template ? (string) $template->title : ( '' !== $title ? $title : $name ),
			'post_name'  => $name,
			'tax_input'  => array(
				'wp_theme'              => array( get_stylesheet() ),
				'wp_template_part_area' => array( $area ),
			),
		);
		return array(
			'area'   => 'structure',
			'target' => $target,
			// Core renders only a published part: a draft one (from an earlier run) is published with the change.
			'change' => static fn( array $state ): array => array(
				'post_content' => $content,
				'post_status'  => 'publish',
			) + $new + $state,
		);
	}

	/**
	 * Markup of a template part pattern without the sample links of its menus: a navigation link without an address
	 * (or to "#", as the theme wrote them before 1.2.59) leads nowhere on the site, so it goes. Links within the page
	 * such as #leitvia-consent stay. A menu left without links shows the menu of the site, as core does for an empty one;
	 * leitvia/update-navigation sets its links. Markup with a broken block comment stays as it is for the pipeline.
	 *
	 * @param string $content Block markup.
	 */
	public static function without_sample_links( string $content ): string {
		if ( ! preg_match( '/<!-- wp:navigation-link \{(?:(?!"url":)[^\n])*? \/-->|"url":"#"/', $content ) ) {
			return $content;
		}
		$blocks = parse_blocks( $content );
		if ( Pipeline::broken_markup( $blocks ) ) {
			return $content;
		}
		$walk = static function ( array $blocks, bool $menu ) use ( &$walk ): array {
			$kept = array();
			foreach ( $blocks as $block ) {
				if ( $menu && 'core/navigation-link' === $block['blockName'] && in_array( (string) ( $block['attrs']['url'] ?? '' ), array( '', '#' ), true ) ) {
					continue;
				}
				$inner = $walk( (array) $block['innerBlocks'], $menu || 'core/navigation' === $block['blockName'] );
				if ( count( $inner ) !== count( (array) $block['innerBlocks'] ) ) {
					// The places of the inner blocks in the markup: as many as stay, the markup around them as it was.
					$chunks = array();
					$slot   = 0;
					foreach ( (array) $block['innerContent'] as $chunk ) {
						if ( null !== $chunk ) {
							$chunks[] = $chunk;
						} elseif ( $slot++ < count( $inner ) ) {
							$chunks[] = null;
						}
					}
					$block['innerContent'] = $chunks;
				}
				$block['innerBlocks'] = $inner;
				$kept[]               = $block;
			}
			return $kept;
		};
		return serialize_blocks( $walk( $blocks, false ) );
	}

	/**
	 * Operation of update-template-part with delete: the saved panel with the status trash, which the pipeline writes
	 * through wp_trash_post() and a rollback through wp_untrash_post() (target remove), as trash-content does. Only
	 * panels of mega menus go: header, footer and the other parts of the contract are part of every page.
	 *
	 * @param string               $name  Part name.
	 * @param string               $area  Area of the part.
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function delete_panel( string $name, string $area, array $input ) {
		$target = array( 'part' => $name );
		if ( 'mega-menu' !== $area ) {
			return Block_Edit::invalid( 'delete', __( 'Only a panel of a mega menu can be deleted; the other template parts belong to every page. Replace the part with a pattern instead.', 'leitvia-studio' ), $target );
		}
		if ( isset( $input['pattern'] ) || isset( $input['content'] ) || ! empty( $input['edits'] ) ) {
			return Block_Edit::invalid( 'delete', __( 'delete goes alone, without pattern, edits or content.', 'leitvia-studio' ), $target );
		}
		$template = get_block_template( get_stylesheet() . '//' . $name, 'wp_template_part' );
		if ( ! $template || ! $template->wp_id ) {
			return Rejection::make( 'leitvia_not_found', __( 'There is no saved panel with this name. leitvia/get-contract lists the panels under megaMenu.panels.', 'leitvia-studio' ), 404, 'part', $target, 'leitvia/get-contract' );
		}
		if ( ! EMPTY_TRASH_DAYS ) {
			return Block_Edit::invalid( 'trash', __( 'This site keeps no trash, so WordPress would delete the panel for good. A person can delete it in the Site Editor.', 'leitvia-studio' ), $target );
		}
		$places = Mega_Menu::used_by( $name );
		if ( $places ) {
			return Block_Edit::invalid(
				'in_use',
				/* translators: %s: list of navigation menu IDs and template IDs */
				sprintf( __( 'A mega menu item still opens this panel: %s. Point the item to another panel or make it a link with leitvia/update-navigation first.', 'leitvia-studio' ), implode( ', ', $places ) ),
				$target + array( 'used_by' => $places ),
				'leitvia/update-navigation'
			);
		}
		return array(
			'area'   => 'structure',
			'target' => array(
				'post'   => (int) $template->wp_id,
				'remove' => 'trash',
			),
			'record' => true,
			'change' => static fn( array $state ): array => array( 'post_status' => 'trash' ) + $state,
		);
	}

	/**
	 * Content of a template part with the settings of its navigation kept: a core/navigation in the new content gets
	 * each of NAVIGATION_KEEP that the first navigation of the part had and it lacks (agents often send only the ref or
	 * the links, and the menu would lose its overlay, its submenus on click and its name). A value it sets stays.
	 * Patterns in the part are read through, since the theme ships its header as a pattern.
	 *
	 * @param string $content New content.
	 * @param string $old     Current content of the part.
	 */
	public static function keep_navigation( string $content, string $old ): string {
		$keep = array_intersect_key( self::first_navigation( parse_blocks( $old ) ), array_flip( self::NAVIGATION_KEEP ) );
		if ( ! $keep || ! str_contains( $content, 'wp:navigation' ) ) {
			return $content;
		}
		$blocks = parse_blocks( $content );
		// Serializing would drop attributes that are no valid JSON; the pipeline rejects such markup as sent.
		if ( Pipeline::broken_markup( $blocks ) ) {
			return $content;
		}
		$changed = false;
		$walk    = static function ( array $blocks ) use ( &$walk, $keep, &$changed ): array {
			foreach ( $blocks as &$block ) {
				if ( 'core/navigation' === $block['blockName'] && array_diff_key( $keep, (array) $block['attrs'] ) ) {
					$block['attrs'] = (array) $block['attrs'] + $keep;
					$changed        = true;
				}
				$block['innerBlocks'] = $walk( (array) $block['innerBlocks'] );
			}
			return $blocks;
		};
		$blocks  = $walk( $blocks );
		return $changed ? serialize_blocks( $blocks ) : $content;
	}

	/**
	 * Attributes of the first core/navigation of blocks, core/pattern blocks read through; empty without one.
	 *
	 * @param array<int|string, array<string, mixed>> $blocks Parsed blocks.
	 * @param int                                     $depth  Patterns read through so far.
	 * @return array<string, mixed>
	 */
	private static function first_navigation( array $blocks, int $depth = 0 ): array {
		foreach ( $blocks as $block ) {
			if ( 'core/navigation' === $block['blockName'] ) {
				return (array) $block['attrs'];
			}
			$inner = (array) $block['innerBlocks'];
			if ( 'core/pattern' === $block['blockName'] && $depth < 3 ) {
				$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( (string) ( $block['attrs']['slug'] ?? '' ) );
				$inner   = $pattern ? parse_blocks( (string) $pattern['content'] ) : array();
			}
			$found = self::first_navigation( $inner, $depth + ( 'core/pattern' === $block['blockName'] ? 1 : 0 ) );
			if ( $found ) {
				return $found;
			}
		}
		return array();
	}

	/**
	 * Operation of update-template. Like update-template-part for wp_template: slugs of the contract (shop templates
	 * only while their plugins are active), of the templates the theme or a plugin registers and category-<slug> or
	 * tag-<slug> of core, patterns whose templateTypes hold the slug.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function describe_update_template( array $input ) {
		$slug     = (string) ( $input['template'] ?? '' );
		$contract = array_column( (array) ( leitvia_studio_contract()->data()['templates'] ?? array() ), null, 'slug' );
		$known    = isset( $contract[ $slug ] ) ? '' === Recipes::missing( (array) $contract[ $slug ] ) : in_array( $slug, wp_list_pluck( get_block_templates(), 'slug' ), true );
		// The templates of product categories and tags are in the hierarchy of WooCommerce, which falls back to
		// archive-product; WooCommerce may not list them before one is saved.
		$known = $known || ( in_array( $slug, self::SHOP_TERM_TEMPLATES, true ) && '' === Recipes::missing( array( 'requires' => array( 'woocommerce' ) ) ) );
		// One category or tag of its own (category-<slug>, tag-<slug>) is in the hierarchy of core, which falls back to
		// category or archive; a topic hub with an offer of its own starts there.
		$known = $known || (bool) preg_match( '/^(category|tag)-[a-z0-9-]+$/', $slug );
		// single-<type> and archive-<type> of a post type of the content model or one it adopts are in the hierarchy of
		// core, which falls back to single and archive.
		$type  = self::type_template( $slug );
		$known = $known || '' !== $type;
		if ( ! $known ) {
			return Block_Edit::invalid( 'template', __( 'Use a template of the contract or of the theme, or single-<type> and archive-<type> of a post type agents may change (archive only with an archive). WooCommerce templates need WooCommerce.', 'leitvia-studio' ), array( 'template' => $slug ), 'leitvia/get-contract' );
		}
		if ( isset( $input['pattern'] ) === isset( $input['content'] ) ) {
			return Block_Edit::invalid( 'change', __( 'Send either a pattern or content.', 'leitvia-studio' ), array( 'template' => $slug ) );
		}
		$content = (string) ( $input['content'] ?? '' );
		if ( isset( $input['pattern'] ) ) {
			$registry = \WP_Block_Patterns_Registry::get_instance();
			// A template of a post type also takes the patterns of single or archive, the templates core falls back to.
			$generic = '' !== $type ? (string) strstr( $slug, '-', true ) : $slug;
			$fits    = static fn( $pattern ): bool => is_array( $pattern ) && (bool) array_intersect( array( $slug, $generic ), (array) ( $pattern['templateTypes'] ?? array() ) );
			$pattern = $registry->get_registered( (string) $input['pattern'] );
			if ( ! is_array( $pattern ) || ! $fits( $pattern ) ) {
				// leitvia/list-patterns lists the patterns of the contract, template patterns of add-ons are not among them.
				$names = array_values( wp_list_pluck( array_filter( $registry->get_all_registered(), $fits ), 'name' ) );
				return Rejection::make( 'leitvia_unknown_pattern', __( 'There is no pattern with this name for this template. Use one of the patterns the rejection lists in patterns.', 'leitvia-studio' ), 404, 'pattern', array( 'pattern' => (string) $input['pattern'] ), '', 'once', array( 'patterns' => $names ) );
			}
			$content = Block_Edit::pattern_content( (string) $input['pattern'] );
		}
		// A template for single posts and pages that drops the content block shows every post without its text.
		$file = get_block_file_template( get_stylesheet() . '//' . $slug );
		$show = preg_match( '/^(page|single)(-|$)/', $slug ) && ( ! $file || self::shows_content( parse_blocks( (string) $file->content ) ) );
		if ( $show && ! self::shows_content( parse_blocks( $content ) ) ) {
			return Block_Edit::invalid( 'post_content', __( 'This template shows a single post or page: keep a core/post-content block in it, also inside a group or pattern.', 'leitvia-studio' ), array( 'template' => $slug ) );
		}
		$trashed = get_posts(
			array(
				'post_type'      => 'wp_template',
				'post_status'    => 'trash',
				// Core adds __trashed to the slug of a post it moves to the trash.
				'post_name__in'  => array( $slug, $slug . '__trashed' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One template.
					array(
						'taxonomy' => 'wp_theme',
						'field'    => 'name',
						'terms'    => get_stylesheet(),
					),
				),
			)
		);
		if ( $trashed ) {
			return Block_Edit::invalid( 'trashed', __( 'The saved version of this template is in the trash. A person restores it or empties the trash in the Site Editor first.', 'leitvia-studio' ), array( 'template' => $slug ) );
		}
		$template = get_block_template( get_stylesheet() . '//' . $slug );
		$id       = $template && $template->wp_id ? (int) $template->wp_id : 0;
		$target   = $id ? array( 'post' => $id ) : array(
			'post'      => 0,
			'post_type' => 'wp_template',
		);
		// A template the theme ships as a file only gets a post with the term core finds it by.
		$new = $id ? array() : array(
			'post_title' => $template ? (string) $template->title : $slug,
			'post_name'  => $slug,
			'tax_input'  => array( 'wp_theme' => array( get_stylesheet() ) ),
		);
		return array(
			'area'   => 'structure',
			'target' => $target,
			// A live write gets a package too, so leitvia/rollback undoes it and the template of the theme comes back.
			'record' => true,
			'change' => static fn( array $state ): array => array(
				'post_content' => $content,
				'post_status'  => 'publish',
			) + $new + $state,
		);
	}

	/**
	 * The post type of a template slug single-<type> or archive-<type>: a type of the content model or one it adopts
	 * (Content::types()), for archive-<type> one with an archive. '' for any other slug.
	 *
	 * @param string $slug Template slug.
	 */
	public static function type_template( string $slug ): string {
		if ( ! preg_match( '/^(single|archive)-([a-z0-9_-]+)$/', $slug, $match ) || in_array( $match[2], array( 'post', 'page' ), true ) || ! in_array( $match[2], Content::types(), true ) ) {
			return '';
		}
		$object = get_post_type_object( $match[2] );
		return $object && is_post_type_viewable( $object ) && ( 'single' === $match[1] || $object->has_archive ) ? $match[2] : '';
	}

	/**
	 * Whether blocks hold core/post-content, also inside other blocks and registered patterns (core/pattern).
	 *
	 * @param array<mixed> $blocks Parsed blocks.
	 * @param int          $depth  Patterns resolved so far, against patterns that include themselves.
	 */
	private static function shows_content( array $blocks, int $depth = 0 ): bool {
		foreach ( $blocks as $block ) {
			$name = (string) ( $block['blockName'] ?? '' );
			if ( 'core/post-content' === $name || self::shows_content( (array) ( $block['innerBlocks'] ?? array() ), $depth ) ) {
				return true;
			}
			$pattern = 'core/pattern' === $name && $depth < 5 ? \WP_Block_Patterns_Registry::get_instance()->get_registered( (string) ( $block['attrs']['slug'] ?? '' ) ) : null;
			if ( is_array( $pattern ) && self::shows_content( parse_blocks( (string) ( $pattern['content'] ?? '' ) ), $depth + 1 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Operation on the user global styles of the active theme, a new post when there is none yet.
	 *
	 * @param array<string, mixed> $target Further target keys, token_set for an activation.
	 * @param callable             $build  Gets the current data, returns the new data or a WP_Error.
	 * @return array<string, mixed>
	 */
	private static function styles( array $target, callable $build ): array {
		$post = \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() );
		$id   = (int) ( $post['ID'] ?? 0 );
		$new  = $id ? array() : array(
			'post_title'  => 'Custom Styles',
			'post_name'   => 'wp-global-styles-' . rawurlencode( get_stylesheet() ),
			'post_status' => 'publish',
			'tax_input'   => array( 'wp_theme' => array( get_stylesheet() ) ),
		);
		return array(
			'area'   => 'design',
			'target' => ( $id ? array( 'post' => $id ) : array(
				'post'      => 0,
				'post_type' => 'wp_global_styles',
			) ) + $target,
			'change' => static function ( array $state ) use ( $build, $new ) {
				$current = json_decode( (string) $state['post_content'], true );
				$data    = $build( is_array( $current ) ? $current : array() );
				return is_wp_error( $data ) ? $data : array( 'post_content' => (string) wp_json_encode( $data ) ) + $new + $state;
			},
		);
	}

	/**
	 * The data with each section of the partial variation laid over it; lists such as palettes are replaced whole.
	 *
	 * @param array<mixed> $data    Current data.
	 * @param array<mixed> $partial Variation data.
	 * @return array<mixed>
	 */
	public static function merge( array $data, array $partial ): array {
		foreach ( $partial as $key => $value ) {
			$data[ $key ] = is_array( $value ) && ! array_is_list( $value ) && is_array( $data[ $key ] ?? null ) ? self::merge( $data[ $key ], $value ) : $value;
		}
		return $data;
	}

	/**
	 * Rejection for an item of update-navigation that does not fit its type: a mega menu needs a panel that exists, an
	 * overview link and no sub items; panel and description belong to a mega menu only. Null when it fits.
	 *
	 * @param array<string, mixed> $item  Item.
	 * @param int                  $index Position in items.
	 */
	private static function invalid_item( array $item, int $index ): ?\WP_Error {
		$target = array( 'item' => $index );
		if ( 'mega' !== ( $item['type'] ?? 'link' ) ) {
			if ( isset( $item['panel'] ) || isset( $item['description'] ) || isset( $item['image'] ) ) {
				return Block_Edit::invalid( 'panel', __( 'panel, description and image belong to an item with type mega.', 'leitvia-studio' ), $target );
			}
			return '' === trim( (string) ( $item['label'] ?? '' ) ) ? Block_Edit::invalid( 'label', __( 'A link needs label, the text that names its target.', 'leitvia-studio' ), $target ) : null;
		}
		$image = (int) ( $item['image'] ?? 0 );
		if ( $image && ! wp_attachment_is_image( $image ) ) {
			return Block_Edit::invalid( 'image', __( 'image is no image of the media library. Take an ID from leitvia/list-media.', 'leitvia-studio' ), $target, 'leitvia/list-media' );
		}
		// The alt text, not the title fallback of Mega_Menu::image(): a file name as title names nothing.
		if ( '' === trim( (string) ( $item['label'] ?? '' ) ) && ( ! $image || '' === trim( (string) get_post_meta( $image, '_wp_attachment_image_alt', true ) ) ) ) {
			return Block_Edit::invalid( 'label', __( 'A mega menu without label needs image with an alt text, which then names the link. Send label, or set the alt text of the image with leitvia/set-alt-text first.', 'leitvia-studio' ), $target );
		}
		if ( ! empty( $item['items'] ) ) {
			return Block_Edit::invalid( 'items', __( 'A mega menu shows its panel, not sub items. Put the links in the panel, or make the item a submenu without type mega.', 'leitvia-studio' ), $target );
		}
		if ( '' === (string) ( $item['url'] ?? '' ) ) {
			return Block_Edit::invalid( 'url', __( 'A mega menu needs url, the overview page of its topic: without JavaScript and for search engines the item is that link.', 'leitvia-studio' ), $target );
		}
		$panel = (string) ( $item['panel'] ?? '' );
		if ( '' === $panel || ! isset( Mega_Menu::panels()[ $panel ] ) ) {
			return Block_Edit::invalid( 'panel', __( 'There is no mega menu panel with this name. Create and fill it with leitvia/update-template-part (part mega-menu-<name> and a pattern for the area Mega menu) first.', 'leitvia-studio' ), $target + array( 'part' => $panel ), 'leitvia/get-contract' );
		}
		return null;
	}

	/**
	 * Navigation blocks of items: links, submenus and mega menus, each with its icon.
	 *
	 * @param array<mixed> $items Items with label, url, type, panel, description, image, icon and sub items.
	 * @return list<array{blockName: string, attrs: array<string, string|int>, innerBlocks: list<array<string, mixed>>, innerHTML: string, innerContent: list<null>}>
	 */
	private static function links( array $items ): array {
		$blocks = array();
		foreach ( $items as $item ) {
			if ( 'mega' === ( $item['type'] ?? 'link' ) ) {
				$blocks[] = array(
					'blockName'    => 'leitvia/mega-menu',
					'attrs'        => array_filter(
						array(
							'label'       => (string) $item['label'],
							'url'         => (string) ( $item['url'] ?? '' ),
							'slug'        => (string) ( $item['panel'] ?? '' ),
							'description' => (string) ( $item['description'] ?? '' ),
							'icon'        => (string) ( $item['icon'] ?? '' ),
							'imageId'     => (int) ( $item['image'] ?? 0 ),
						),
						static fn( $value ): bool => '' !== $value && 0 !== $value
					),
					'innerBlocks'  => array(),
					'innerHTML'    => '',
					'innerContent' => array(),
				);
				continue;
			}
			$inner    = self::links( (array) ( $item['items'] ?? array() ) );
			$blocks[] = array(
				'blockName'    => $inner ? 'core/navigation-submenu' : 'core/navigation-link',
				'attrs'        => array_filter(
					array(
						'label'       => (string) $item['label'],
						'url'         => (string) ( $item['url'] ?? '' ),
						'kind'        => 'custom',
						'leitviaIcon' => (string) ( $item['icon'] ?? '' ),
					),
					static fn( string $value ): bool => '' !== $value
				),
				'innerBlocks'  => $inner,
				'innerHTML'    => '',
				'innerContent' => $inner ? array_fill( 0, count( $inner ), null ) : array(),
			);
		}
		return $blocks;
	}

	/**
	 * Findings for navigation markup: only NAVIGATION_BLOCKS at the navigation level and in submenus (a mega menu holds
	 * what it likes), link targets on this site, https, mailto: or tel:, and the link text check of the content checks.
	 *
	 * @param array<int|string, array<string, mixed>> $blocks Parsed blocks.
	 * @param string                                  $path   Path prefix.
	 * @return list<array<string, mixed>>
	 */
	private static function navigation_findings( array $blocks, string $path ): array {
		$findings = array();
		$index    = 0;
		foreach ( $blocks as $block ) {
			$name = (string) ( $block['blockName'] ?? '' );
			if ( '' === $name && '' === trim( (string) ( $block['innerHTML'] ?? '' ) ) ) {
				continue;
			}
			$id = (string) ( $block['attrs']['metadata']['leitviaId'] ?? $path . $index );
			++$index;
			if ( ! in_array( $name, self::NAVIGATION_BLOCKS, true ) ) {
				$findings[] = self::finding( $id, __( 'A navigation holds only navigation links, submenus, page lists and mega menus.', 'leitvia-studio' ), __( 'Remove the block or turn it into a navigation link.', 'leitvia-studio' ) );
				continue;
			}
			$url  = (string) ( $block['attrs']['url'] ?? '' );
			$icon = (string) ( $block['attrs']['leitviaIcon'] ?? $block['attrs']['icon'] ?? '' );
			if ( '' !== $icon && ! isset( Icon::icons()[ $icon ] ) ) {
				$findings[] = self::finding( $id, __( 'The icon is not in the icon set.', 'leitvia-studio' ), __( 'Use a name from the icon set (enum of the attribute icon of leitvia/icon in leitvia/list-blocks), or leave the icon out.', 'leitvia-studio' ) );
			}
			// A submenu without an address is a button that opens its links, as for a group like Specialities.
			if ( 'core/navigation-link' === $name || 'leitvia/mega-menu' === $name || ( 'core/navigation-submenu' === $name && '' !== $url ) ) {
				if ( ! self::link_target( $url ) ) {
					$findings[] = self::finding( $id, __( 'The link goes to another site without https, or to no page.', 'leitvia-studio' ), __( 'Link to a page of this site, an https address, an email address (mailto:) or a phone number (tel:).', 'leitvia-studio' ) );
				}
				$label = (string) ( $block['attrs']['label'] ?? '' );
				if ( '' === trim( $label ) && 'leitvia/mega-menu' === $name ) {
					// Without a label the alt text of its image names the mega menu (Mega_Menu::image()).
					$label = (string) get_post_meta( (int) ( $block['attrs']['imageId'] ?? 0 ), '_wp_attachment_image_alt', true );
				}
				$link = '<!-- wp:paragraph --><p><a href="' . esc_url( $url ) . '">' . esc_html( wp_strip_all_tags( $label ) ) . '</a></p><!-- /wp:paragraph -->';
				foreach ( Content_Checks::link_text( $link, array( 'post_type' => 'page' ) ) as $finding ) {
					$findings[] = array( 'block' => $id ) + $finding;
				}
			}
			if ( 'core/navigation-submenu' === $name ) {
				array_push( $findings, ...self::navigation_findings( (array) $block['innerBlocks'], $path . ( $index - 1 ) . '.' ) );
			}
		}
		return $findings;
	}

	/**
	 * Whether a link target is on this site (a path or the own host), uses https, or is an email address (mailto:) or a
	 * phone number (tel:). A backslash never: browsers read /\host as another host.
	 *
	 * @param string $url URL.
	 */
	private static function link_target( string $url ): bool {
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( str_contains( $url, '\\' ) ) {
			return false;
		}
		if ( 'mailto' === $scheme ) {
			return (bool) is_email( rawurldecode( explode( '?', substr( $url, 7 ) )[0] ) );
		}
		if ( 'tel' === $scheme ) {
			return (bool) preg_match( '#^\+?[0-9][0-9 ().\-/]{2,30}$#D', rawurldecode( substr( $url, 4 ) ) );
		}
		if ( ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ) || '#' . \LeitviaStudio\Consent\Consent_Link::ID === $url ) {
			return true;
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host || ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}
		return 'https' === $scheme || strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) === $host;
	}

	/**
	 * A navigation finding.
	 *
	 * @param string $block   Block ID.
	 * @param string $message Message.
	 * @param string $fix     Fix.
	 * @return array<string, string>
	 */
	private static function finding( string $block, string $message, string $fix ): array {
		return array(
			'check'    => 'leitvia/navigation',
			'severity' => 'error',
			'block'    => $block,
			'message'  => $message,
			'fix'      => $fix,
		);
	}

	/**
	 * Rejection leitvia_check_failed for the findings of a token set, each with a fix; contrast findings name the
	 * colors to change and the ratio the pair needs.
	 *
	 * @param \WP_Error $error Error of Token_Sets::validate().
	 */
	private static function token_findings( \WP_Error $error ): \WP_Error {
		$findings = array();
		foreach ( (array) ( $error->get_error_data()['findings'] ?? array() ) as $finding ) {
			$data       = (array) ( $finding['data'] ?? array() );
			$findings[] = $finding + array(
				'fix' => 'contrast' === ( $finding['code'] ?? '' )
					/* translators: 1: foreground role, 2: background role, 3: required ratio. */
					? sprintf( __( 'Darken or lighten %1$s or %2$s until the pair reaches %3$s:1.', 'leitvia-studio' ), (string) ( $data['fg'] ?? '' ), (string) ( $data['bg'] ?? '' ), (string) ( $data['min'] ?? '' ) )
					: __( 'Correct the token document as the message says.', 'leitvia-studio' ),
			);
		}
		return self::check_failed( array(), $findings, 'leitvia/get-tokens' );
	}

	/**
	 * Rejection leitvia_check_failed in the format of the pipeline.
	 *
	 * @param array<string, mixed>       $target       Target.
	 * @param list<array<string, mixed>> $findings     Findings.
	 * @param string                     $next_ability Next ability.
	 */
	private static function check_failed( array $target, array $findings, string $next_ability ): \WP_Error {
		return Rejection::make( 'leitvia_check_failed', __( 'Checks found problems. Fix them as each finding suggests and try again.', 'leitvia-studio' ), 422, 'checks', $target, $next_ability, 'once', array( 'findings' => $findings ) );
	}

	/**
	 * Whether a key occurs anywhere in nested arrays.
	 *
	 * @param array<mixed> $data Data.
	 * @param string       $key  Key.
	 */
	private static function has_key( array $data, string $key ): bool {
		foreach ( $data as $name => $value ) {
			if ( $key === $name || ( is_array( $value ) && self::has_key( $value, $key ) ) ) {
				return true;
			}
		}
		return false;
	}
}
