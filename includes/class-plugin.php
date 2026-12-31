<?php
/**
 * Plugin bootstrap.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio;

defined( 'ABSPATH' ) || exit;

/**
 * Boots the plugin once on plugins_loaded.
 */
final class Plugin {

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Contract of the active theme, loaded once per request.
	 *
	 * @var Contract\Contract|null
	 */
	private static ?Contract\Contract $contract = null;

	/**
	 * The Extension API, created on boot.
	 *
	 * @var Extension\Studio|null
	 */
	private static ?Extension\Studio $studio = null;

	/**
	 * Wires the modules into WordPress. Safe to call more than once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		$studio = self::studio();
		add_action( 'init', array( $studio, 'initialize' ), 5 );
		add_action( 'init', array( $studio, 'register_blocks' ), 20 );
		add_action( 'wp_abilities_api_categories_init', array( $studio, 'register_ability_category' ) );
		add_action( 'wp_abilities_api_init', array( $studio, 'register_abilities' ) );
		add_filter( 'wp_ability_validate_input', array( Gateway\Abilities::class, 'all_missing' ), 10, 3 );
		add_action( 'rest_api_init', array( new Rest\Extensions_Controller( $studio ), 'register_routes' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'register_api_script' ) );

		// Modules hook in here, one call per module.
		add_action( 'switch_theme', array( self::class, 'forget_contract' ) );
		add_action( 'switch_theme', array( Contract\Child_Theme::class, 'carry_over' ), 10, 3 );
		add_action( 'switch_blog', array( self::class, 'forget_contract' ) );
		add_action( 'rest_api_init', static fn() => ( new Rest\Contract_Controller() )->register_routes() );
		add_action( 'init', array( Lab\Pattern_Meta::class, 'register' ) );
		add_filter( 'rest_pre_insert_wp_block', array( Lab\Pattern_Meta::class, 'validate_rest' ), 10, 2 );
		add_filter( 'rest_wp_block_query', array( Lab\Pattern_Meta::class, 'hide_variants_in_rest' ) );
		add_action( 'pre_get_posts', array( Lab\Pattern_Meta::class, 'hide_variants_in_admin' ) );
		add_action( 'leitvia_studio_init', array( Lab\Token_Lint::class, 'register_check' ) );
		add_action( 'save_post_wp_block', array( Lab\Token_Lint::class, 'store' ), 10, 2 );
		add_action( 'save_post_wp_block', array( Lab\Status::class, 'flush' ) );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( Lab\Status::class, 'flush_on_meta' ), 10, 3 );
		}
		add_action( 'switch_blog', array( Lab\Status::class, 'flush' ) );
		add_action( 'rest_api_init', static fn() => ( new Rest\Lab_Controller() )->register_routes() );
		add_action( 'init', array( Tokens\Token_Sets::class, 'register' ) );
		add_filter( 'map_meta_cap', array( Tokens\Token_Sets::class, 'map_meta_cap' ) );
		add_filter( 'wp_insert_post_data', array( Tokens\Token_Sets::class, 'force_private' ) );
		add_filter( 'rest_leitvia_tokens_collection_params', array( Tokens\Token_Sets::class, 'collection_params' ) );
		add_action( 'deleted_post', array( Tokens\Compiler::class, 'forget' ) );
		add_filter( 'get_edit_post_link', array( Tokens\Token_Sets::class, 'edit_link' ), 10, 3 );
		add_action( 'rest_api_init', static fn() => ( new Rest\Tokens_Controller() )->register_routes() );
		add_action( 'rest_api_init', array( Tokens\Fonts::class, 'register_routes' ) );
		foreach ( array( 'before_delete_post', 'wp_trash_post', 'untrashed_post' ) as $hook ) {
			add_action( $hook, array( Lab\Pattern_Meta::class, 'follow_original' ) );
		}
		foreach ( array( 'trashed_post', 'untrashed_post', 'deleted_post' ) as $hook ) {
			add_action( $hook, array( Lab\Status::class, 'flush' ) );
		}
		add_filter( 'wp_count_posts', array( Lab\Pattern_Meta::class, 'count_originals' ), 10, 2 );
		add_action( 'leitvia_studio_init', array( Tokens\Contrast::class, 'register_check' ) );
		add_action( 'leitvia_studio_init', array( Tokens\Sources::class, 'register' ) );
		add_filter( 'rest_pre_insert_leitvia_tokens', array( Tokens\Token_Sets::class, 'validate_rest' ), 10, 2 );
		// Token set preview on any front-end address, see Tokens\Set_Preview.
		Tokens\Set_Preview::boot();
		add_filter( 'wp_theme_json_data_user', array( Tokens\Overlays::class, 'apply' ), 20 );
		add_filter( 'render_block_data', array( Tokens\Dark_Logo::class, 'before' ) );
		add_filter( 'render_block_core/site-logo', array( Tokens\Dark_Logo::class, 'after' ) );
		add_filter( 'render_block_core/image', array( Tokens\Dark_Logo::class, 'image' ), 10, 2 );
		add_filter( 'rest_pre_insert_leitvia_tokens', array( Tokens\Overlays::class, 'validate_rest' ), 10, 2 );
		add_filter( 'wp_headers', array( Tokens\Overlays::class, 'headers' ) );
		add_action( 'parse_request', array( Tokens\Overlays::class, 'refresh' ), PHP_INT_MAX );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( Tokens\Overlays::class, 'forget_on_meta' ), 10, 3 );
		}
		add_action( 'transition_post_status', array( Tokens\Overlays::class, 'forget' ), 10, 3 );
		add_action( 'deleted_post', array( Tokens\Overlays::class, 'forget' ), 10, 2 );
		add_filter( 'rest_request_before_callbacks', array( Tokens\Site_Editor_Guard::class, 'validate_rest' ), 10, 3 );
		add_action( 'template_redirect', array( Lab\Preview::class, 'maybe_render' ), 0 );
		add_action( 'leitvia_studio_init', array( Admin\Admin::class, 'register_panels' ) );
		add_action( 'admin_menu', array( Admin\Admin::class, 'register_menu' ) );
		add_action( 'admin_page_access_denied', array( Admin\Admin::class, 'forward' ) );
		add_action( 'wp_admin_page_not_found', array( Admin\Admin::class, 'forward' ) );
		add_action( 'admin_init', array( Admin\Admin::class, 'forward' ) );
		add_action( 'admin_enqueue_scripts', array( Admin\Admin::class, 'enqueue' ), 20 );
		add_action( 'leitvia_studio_register_settings', array( Admin\Settings::class, 'register_sections' ) );
		// Sections come on init 5, after the text domain, so their labels translate; the options follow on init 20.
		add_action(
			'init',
			static function (): void {
				/**
				 * Fires on init 5 for adding sections to the settings register with
				 * leitvia_studio_register_settings_section().
				 */
				do_action( 'leitvia_studio_register_settings' );
			},
			5
		);
		add_action( 'init', array( Settings\Registry::class, 'register_all' ), 20 );
		add_filter( 'rest_pre_get_setting', array( Settings\Secrets::class, 'pre_get' ), 10, 2 );
		add_filter( 'rest_request_before_callbacks', array( Settings\Registry::class, 'validate_rest' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( Settings\Registry::class, 'display_rest' ), 10, 3 );
		add_action( 'rest_api_init', array( Settings\Actions::class, 'register_routes' ) );
		add_action( 'init', array( Settings\Mode::class, 'register' ) );
		// Core adds the admin hooks of the emoji loader after init, so admin_init removes those.
		add_action( 'init', array( Admin\Settings::class, 'remove_emoji_loader' ) );
		add_action( 'admin_init', array( Admin\Settings::class, 'remove_emoji_loader' ) );
		add_action( 'init', array( Admin\Settings::class, 'register_page_tags' ), 11 );
		add_action( 'pre_get_posts', array( Admin\Settings::class, 'page_tag_archive' ) );
		add_action( 'rest_api_init', array( Admin\Admin::class, 'register_routes' ) );
		add_action( 'leitvia_studio_screen_notes', array( Admin\Admin::class, 'pro_note' ) );
		// Setup assistant: hidden full-screen page, one redirect after the activation, draft and state routes.
		add_action( 'admin_menu', array( Setup\Setup::class, 'register_page' ) );
		add_action( 'admin_init', array( Setup\Setup::class, 'maybe_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( Setup\Setup::class, 'enqueue' ), 20 );
		add_filter( 'leitvia_studio_framed_pages', array( Setup\Setup::class, 'framed' ) );
		add_action( 'rest_api_init', array( Setup\Setup::class, 'register_routes' ) );
		Avatars\Avatars::boot();
		add_action( 'init', array( Gateway\Building_Blocks::class, 'refresh' ), 8 );
		add_action( 'init', array( Model\Setting_Aliases::class, 'maybe_migrate' ), 8 );
		add_action( 'init', array( Model\Registrar::class, 'register' ), 9 );
		add_action( 'init', array( Model\Registrar::class, 'maybe_flush' ), 999 );
		// With Polylang the types of the content model with pages of their own are translated like posts and pages.
		add_filter( 'pll_get_post_types', array( Model\Languages::class, 'post_types' ), 10, 2 );
		add_action( 'init', array( Model\Languages::class, 'settle' ), 998 );
		// Labels per language (languageLabels) where Polylang knows the language only from the content, after init.
		add_action( 'pll_language_defined', array( Model\Languages::class, 'relabel' ) );
		add_filter( 'wp_insert_post_data', array( Model\Registrar::class, 'force_inherit' ) );
		Model\Entries::register();
		add_action( 'enqueue_block_editor_assets', array( Model\Registrar::class, 'enqueue_editor' ) );
		add_filter( 'render_block_context', array( Model\Registrar::class, 'query_namespace' ), 10, 3 );
		add_filter( 'query_loop_block_query_vars', array( Model\Registrar::class, 'listed_query_vars' ), 9, 2 );
		add_filter( 'rest_prepare_post_type', array( Model\Registrar::class, 'listed_in_editor' ), 10, 3 );
		add_filter( 'query_loop_block_query_vars', array( Model\Registrar::class, 'children_query_vars' ), 10, 2 );
		add_action( 'init', array( Model\Entry_View::class, 'register' ), 20 );
		add_filter( 'query_loop_block_query_vars', array( Model\Entry_View::class, 'query_vars' ), 10, 2 );
		add_filter( 'render_block_core/query', array( Model\Entry_View::class, 'hide_empty_more' ), 10, 2 );
		add_filter( 'block_core_breadcrumbs_items', array( Model\Entry_View::class, 'breadcrumbs' ) );
		add_filter( 'render_block_core/group', array( Model\Entry_View::class, 'facts' ), 10, 2 );
		add_filter( 'render_block_core/group', array( Model\Entry_View::class, 'hide_empty_author' ), 10, 2 );
		add_filter( 'render_block_core/post-excerpt', array( Model\Entry_View::class, 'hide_made_excerpt' ), 10, 3 );
		add_filter( 'get_the_excerpt', array( Model\Entry_View::class, 'excerpt' ), 9, 2 );
		// Inline code of an excerpt keeps --json and straight quotes (wptexturize), cut from the content or written.
		add_filter( 'render_block_data', array( Blocks\Excerpt_Code::class, 'enter' ) );
		add_filter( 'render_block_core/post-excerpt', array( Blocks\Excerpt_Code::class, 'leave' ), 1 );
		add_filter( 'the_content', array( Blocks\Excerpt_Code::class, 'keep' ), 99 );
		add_filter( 'get_the_excerpt', array( Blocks\Excerpt_Code::class, 'keep' ), 11 );
		add_filter( 'render_block_core/post-featured-image', array( Model\Entry_View::class, 'featured_image' ), 10, 3 );
		add_filter( 'render_block_core/post-content', array( Model\Entry_View::class, 'entry_facts' ), 10, 3 );
		add_action( 'transition_post_status', array( Model\Registrar::class, 'follow_entry' ), 10, 3 );
		add_action( 'before_delete_post', array( Model\Registrar::class, 'trash_children' ), 10, 2 );
		add_filter( 'request', array( Model\Registrar::class, 'hand_over' ) );
		add_action( 'pre_get_posts', array( Model\Registrar::class, 'hide_kept_pages' ) );
		add_action( 'parse_tax_query', array( Model\Registrar::class, 'search_entries' ) );
		add_filter( 'map_meta_cap', array( Model\Registrar::class, 'map_row_caps' ), 10, 4 );
		add_action( 'switch_blog', array( Model\Model::class, 'forget' ) );
		add_action( 'rest_api_init', static fn() => ( new Rest\Model_Controller() )->register_routes() );
		add_action( 'rest_api_init', static fn() => ( new Rest\Recipes_Controller() )->register_routes() );
		add_action( 'rest_api_init', static fn() => ( new Rest\Building_Blocks_Controller() )->register_routes() );
		add_filter( 'render_block', array( Model\Building_Block_Views::class, 'hide_unmet' ), 10, 2 );
		add_action( 'manage_posts_extra_tablenav', array( Model\Building_Block_Views::class, 'list_notice' ) );
		add_action( 'admin_post_' . Model\Building_Block_Views::PAGE_ACTION, array( Model\Building_Block_Views::class, 'new_page' ) );
		add_filter( 'rest_request_before_callbacks', array( Model\Building_Block_Views::class, 'pattern_request' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_model_editor' ), 21 );
		add_action( 'init', array( Model\Bindings::class, 'register' ) );
		add_filter( 'block_bindings_supported_attributes_leitvia/icon', array( Model\Bindings::class, 'icon_attributes' ) );
		Model\Author_Name::boot();
		add_filter( 'render_block_core/list', array( Model\Bindings::class, 'list_items' ), 10, 3 );
		add_filter( 'get_block_type_uses_context', array( Model\Bindings::class, 'list_context' ), 10, 2 );
		add_filter( 'block_bindings_source_value', array( Model\Bindings::class, 'core_post_meta' ), 10, 5 );
		add_filter( 'register_block_type_args', array( Model\Field_Gallery::class, 'block_args' ), 10, 2 );
		add_filter( 'render_block_core/gallery', array( Model\Field_Gallery::class, 'render' ), 10, 3 );
		add_action( 'save_post', array( Lab\Usage_Index::class, 'index' ), 10, 2 );
		add_action( 'init', array( Admin\Admin::class, 'register_status_column' ), 20 );
		add_action( 'after_setup_theme', array( News\Image_Sizes::class, 'register' ) );
		add_action( 'wp_head', array( News\Schema::class, 'print' ) );
		add_filter( 'wp_insert_post_data', array( News\Modified::class, 'keep' ), 99, 2 );
		add_filter( 'block_core_breadcrumbs_items', array( Seo\Cluster::class, 'breadcrumbs' ) );
		add_filter( 'pre_render_block', array( Seo\Cluster::class, 'hide_breadcrumbs' ), 10, 2 );
		add_filter( 'render_block_core/group', array( Seo\Content_Language::class, 'main' ), 10, 2 );
		add_filter( 'register_block_type_args', array( Seo\Content_Language::class, 'args' ), 10, 2 );
		add_filter( 'render_block_core/group', array( Seo\Content_Language::class, 'section' ), 10, 2 );
		add_action( 'pre_get_posts', array( Seo\Content_Language::class, 'search' ) );
		add_filter( 'block_core_breadcrumbs_items', array( News\Schema::class, 'remember_breadcrumbs' ), PHP_INT_MAX );
		// llms.txt and the AI crawlers in robots.txt, redirects of moved addresses before canonical redirects.
		add_action( 'template_redirect', array( Seo\Llms::class, 'maybe_render' ), 0 );
		add_filter( 'robots_txt', array( Seo\Llms::class, 'robots' ), 30, 2 );
		add_action( 'template_redirect', array( Seo\Redirects::class, 'maybe_redirect' ), 0 );
		// Category addresses without a base (setting category_no_base), see Seo\Category_Base.
		add_filter( 'term_link', array( Seo\Category_Base::class, 'link' ), 10, 3 );
		add_filter( 'category_rewrite_rules', array( Seo\Category_Base::class, 'rules' ) );
		add_filter( 'request', array( Seo\Category_Base::class, 'prefer_page' ) );
		add_action( 'template_redirect', array( Seo\Category_Base::class, 'maybe_redirect' ), 0 );
		foreach ( array( 'created_category', 'edited_category', 'delete_category' ) as $hook ) {
			add_action( $hook, array( Seo\Category_Base::class, 'forget_rules' ) );
		}
		add_action( 'update_option_' . Admin\Settings::OPTION, array( Seo\Category_Base::class, 'setting_changed' ), 10, 2 );
		add_action( 'add_option_' . Admin\Settings::OPTION, static fn( $option, $value ) => Seo\Category_Base::setting_changed( array(), $value ), 10, 2 );
		add_action( 'wp', array( News\Schema::class, 'forget_breadcrumbs' ) );
		add_action( 'wp_head', array( News\Head::class, 'print' ), 5 );
		add_filter( 'pre_get_document_title', array( News\Head::class, 'title' ) );
		add_filter( 'document_title_separator', array( News\Head::class, 'separator' ) );
		add_filter( 'document_title_parts', array( News\Head::class, 'parts' ) );
		add_filter( 'wp_robots', array( News\Head::class, 'robots' ) );
		// After News\Schema, which takes these nodes into its graph and then removes this action.
		add_action( 'wp_head', array( Blocks\Schema_Nodes::class, 'print' ), 11 );
		// Beside an SEO plugin: the nodes of Studio into its graph, late, after the plugin added its own.
		add_filter( 'rank_math/json_ld', array( Seo\Plugin_Graph::class, 'rank_math' ), 99 );
		add_filter( 'rank_math/schema/add_global_entities', array( Seo\Plugin_Graph::class, 'global_entities' ) );
		add_action( 'init', array( Seo\Plugin_Graph::class, 'heal' ) );
		add_filter( 'wpseo_schema_graph', array( Seo\Plugin_Graph::class, 'yoast' ) );
		add_action( 'wp_head', array( Seo\Plugin_Graph::class, 'print_fallback' ), 99 );
		add_action( 'wp_head', array( self::class, 'defer_modules' ), 1 );
		// Start year and holder of the copyright line of the theme Leitvia, from the organization details.
		add_filter( 'leitvia_copyright', array( Organization\Organization::class, 'copyright' ) );
		add_filter( 'leitvia_related_terms', array( Seo\Related_News::class, 'terms' ), 10, 2 );
		add_filter( 'leitvia_related_fallback', array( Seo\Related_News::class, 'fallback' ), 10, 2 );
		add_filter( 'leitvia_editorial_url', static fn( $url ): string => '' !== (string) $url ? (string) $url : News\Schema::editorial_url() );
		add_action( 'init', array( News\Sitemap::class, 'register' ) );
		add_filter( 'query_vars', array( News\Sitemap::class, 'query_vars' ) );
		// Before redirect_canonical, which could add a trailing slash to the address.
		add_action( 'template_redirect', array( News\Sitemap::class, 'maybe_render' ), 1 );
		add_filter( 'robots_txt', array( News\Sitemap::class, 'robots' ), 20 );
		add_action( 'transition_post_status', array( News\Sitemap::class, 'forget' ), 10, 3 );
		add_action( 'rss2_ns', array( News\Feed::class, 'namespace' ) );
		add_action( 'rss2_item', array( News\Feed::class, 'item' ) );
		add_filter( 'leitvia_post_aside', array( News\Aside::class, 'top' ) );
		add_filter( 'leitvia_post_aside_end', array( News\Aside::class, 'end' ) );
		add_filter( 'leitvia_post_end', array( News\Aside::class, 'post_end' ) );
		add_filter( 'leitvia_post_details', array( Gateway\Abilities\Setup::class, 'post_details' ) );
		add_filter( 'leitvia_featured_image_place', array( Gateway\Abilities\Setup::class, 'featured_image_place' ), 10, 2 );
		add_action( 'wp_after_insert_post', array( Gateway\Abilities\Setup::class, 'privacy_page' ), 10, 2 );
		add_action( 'init', array( Date_Formats::class, 'maybe_apply' ) );
		add_filter( 'option_date_format', array( Date_Formats::class, 'per_language' ), 10, 2 );
		add_filter( 'option_time_format', array( Date_Formats::class, 'per_language' ), 10, 2 );
		add_action( 'leitvia_studio_init', array( Blocks\Blocks::class, 'register' ) );
		add_filter( 'block_categories_all', array( Blocks\Blocks::class, 'category' ) );
		add_filter( 'render_block_core/tabs', array( Blocks\Tabs::class, 'render_tabs' ) );
		add_filter( 'render_block_core/tab-panel', array( Blocks\Tabs::class, 'render_panel' ), 10, 2 );
		add_filter( 'render_block', array( Blocks\Blocks::class, 'highlight_style' ) );
		add_action( 'enqueue_block_assets', array( Blocks\Blocks::class, 'editor_highlight_style' ) );
		add_action( 'init', array( Blocks\Blocks::class, 'register_styles' ) );
		add_filter( 'render_block', array( Blocks\Blocks::class, 'section_style' ) );
		add_action( 'enqueue_block_assets', array( Blocks\Blocks::class, 'editor_section_style' ) );
		add_filter( 'register_block_type_args', array( Blocks\Animation::class, 'block_args' ), 10, 2 );
		add_filter( 'render_block', array( Blocks\Animation::class, 'render' ), 10, 2 );
		add_filter( 'render_block', array( Tokens\Compiler::class, 'ink_links' ), 10, 2 );
		add_filter( 'body_class', array( Blocks\Animation::class, 'body_class' ) );
		add_action( 'wp_enqueue_scripts', array( Blocks\Site_Motion::class, 'enqueue' ) );
		add_filter( 'render_block_data', array( Blocks\Marquee::class, 'state' ) );
		add_filter( 'render_block', array( Blocks\Logos::class, 'balance' ), 10, 2 );
		add_filter( 'image_editor_output_format', array( Media_Formats::class, 'webp' ), 10, 2 );
		add_filter( 'wp_generate_attachment_metadata', array( Media_Formats::class, 'full_webp' ), 10, 2 );
		add_filter( 'image_size_names_choose', array( Media_Formats::class, 'size_names' ) );
		add_action( 'init', array( Media_Focal::class, 'register' ) );
		add_filter( 'wp_content_img_tag', array( Media_Focal::class, 'content_img' ), 10, 3 );
		add_filter( 'wp_get_attachment_image_attributes', array( Media_Focal::class, 'image_attributes' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( Media_Focal::class, 'fields' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( Media_Focal::class, 'save' ), 10, 2 );
		add_filter( 'wp_kses_allowed_html', array( Blocks\Blocks::class, 'allow_inputs' ), 10, 2 );
		add_filter( 'render_block_leitvia/pricing', array( Blocks\Blocks::class, 'unique_pricing_group' ) );
		add_filter( 'render_block_leitvia/spotlight', array( Blocks\Blocks::class, 'spotlight_group' ) );
		add_filter( 'render_block_leitvia/comparison-table', array( Blocks\Blocks::class, 'figure_role' ) );
		add_filter( 'render_block_leitvia/faq', array( Blocks\Faq::class, 'render' ), 10, 2 );
		add_filter( 'render_block_core/group', array( Blocks\Faq::class, 'section' ), 10, 2 );
		add_action( 'init', array( Blocks\Faq::class, 'register_style' ) );
		add_filter( 'get_the_author_display_name', array( News\Schema::class, 'author_name' ), 10, 2 );
		add_filter( 'the_author', array( News\Schema::class, 'author_name' ) );
		add_filter( 'get_the_author_description', array( News\Schema::class, 'author_description' ), 10, 2 );
		add_filter( 'author_link', array( News\Schema::class, 'author_link' ), 10, 2 );
		add_filter( 'page_template_hierarchy', array( News\Schema::class, 'article_page_template' ) );
		// leitvia/set-permalinks writes the options; the rewrite rules follow on the next request, as after the screen.
		foreach ( array( 'permalink_structure', 'category_base', 'tag_base' ) as $option ) {
			add_action(
				'update_option_' . $option,
				static function (): void {
					delete_option( 'rewrite_rules' );
				}
			);
		}
		add_filter( 'leitvia_studio_schema_nodes', array( Blocks\Faq::class, 'merge' ) );
		add_filter( 'render_block_core/image', array( Blocks\Blocks::class, 'pattern_image_size' ) );
		add_filter( 'render_block_leitvia/announcement-bar', array( Blocks\Announcement_Bar::class, 'render' ) );
		add_filter( 'register_block_type_args', array( Blocks\Product_Compare::class, 'block_args' ), 10, 2 );
		add_action( 'init', array( Blocks\Blocks::class, 'patterns' ) );
		add_action( 'init', array( Blocks\Blocks::class, 'retired' ), 999 );
		add_action( 'init', array( Consent\Consent::class, 'register_module' ) );
		add_filter( 'render_block_core/embed', array( Consent\Consent::class, 'filter_embed' ), 10, 2 );
		add_filter( 'render_block', array( Consent\Consent::class, 'filter_legacy_embed' ), 10, 2 );
		add_filter( 'render_block_core/html', array( Consent\Consent::class, 'filter_iframes' ) );
		// Also in templates, which never pass the_content; before the button of Video_Loop, which waits with the video.
		add_filter( 'render_block_core/video', array( Consent\Consent::class, 'filter_iframes' ), 9 );
		add_filter( 'render_block_core/audio', array( Consent\Consent::class, 'filter_iframes' ) );
		add_filter( 'render_block_core/cover', array( Blocks\Consent_Embed::class, 'filter_cover' ), 9 );
		add_filter( 'the_content', array( Consent\Consent::class, 'filter_iframes' ), 12 );
		add_filter( 'render_block_leitvia/consent-settings', array( Consent\Consent::class, 'filter_settings_block' ) );
		add_filter( 'leitvia_consent_link', array( Consent\Consent_Link::class, 'attributes' ) );
		add_action( 'wp_footer', array( Consent\Consent_Link::class, 'dialog' ) );
		add_filter( 'wp_script_attributes', array( Consent\Scripts::class, 'script_attributes' ) );
		add_filter( 'wp_inline_script_attributes', array( Consent\Scripts::class, 'inline_attributes' ), 10, 2 );
		add_filter( 'script_loader_tag', array( Consent\Scripts::class, 'loader_tag' ), 999, 3 );
		add_action( 'wp_enqueue_scripts', array( Consent\Scripts::class, 'enqueue' ) );
		add_filter( 'wp_resource_hints', array( Consent\Scripts::class, 'resource_hints' ), 999 );
		add_filter( 'wp_preload_resources', array( Consent\Scripts::class, 'resource_hints' ), 999 );
		add_filter( 'render_block_data', array( Blocks\Table_Of_Contents::class, 'enter_content' ) );
		add_filter( 'render_block_core/post-content', array( Blocks\Table_Of_Contents::class, 'leave_content' ) );
		add_filter( 'render_block_core/heading', array( Blocks\Table_Of_Contents::class, 'add_id' ), 10, 2 );
		add_filter( 'render_block_core/column', array( Blocks\Table_Of_Contents::class, 'fill' ), 10, 2 );
		add_filter( 'render_block_core/group', array( Blocks\Table_Of_Contents::class, 'fill' ), 10, 2 );
		add_action( 'init', array( Blocks\Code_Copy::class, 'register_module' ) );
		add_filter( 'render_block_core/code', array( Blocks\Code_Copy::class, 'render' ), 10, 2 );
		add_filter( 'register_block_type_args', array( Blocks\Code_Copy::class, 'block_args' ), 10, 2 );
		add_action( 'init', array( Blocks\Search_Shortcut::class, 'register_module' ) );
		add_filter( 'register_block_type_args', array( Blocks\Search_Shortcut::class, 'block_args' ), 10, 2 );
		add_filter( 'render_block_core/search', array( Blocks\Search_Shortcut::class, 'render' ), 10, 2 );
		add_action( 'init', array( Blocks\Video_Loop::class, 'register_module' ) );
		add_filter( 'render_block_core/video', array( Blocks\Video_Loop::class, 'render' ) );
		add_filter( 'render_block_core/cover', array( Blocks\Video_Loop::class, 'render_cover' ) );
		add_filter( 'render_block_core/group', array( Blocks\Blocks::class, 'list_group' ), 10, 2 );
		add_filter( 'render_block_data', array( Blocks\Social_Profiles::class, 'fill' ) );
		// After plugins that swap the ref of a menu per language (priority 10).
		add_filter( 'render_block_data', array( Overlay_Menu::class, 'inherit' ), 20 );
		// Buttons, groups and menu links only for visitors who are logged in, or only for those who are not.
		add_filter( 'register_block_type_args', array( Visibility::class, 'args' ), 10, 2 );
		add_filter( 'render_block', array( Visibility::class, 'render' ), 10, 2 );
		add_filter( 'render_block_core/social-links', array( Blocks\Social_Profiles::class, 'drop_empty' ) );
		add_action( 'init', array( Blocks\Lightbox_Focus::class, 'register_module' ) );
		add_filter( 'render_block_core/image', array( Blocks\Lightbox_Focus::class, 'render' ), 20 );
		add_action( 'init', array( Blocks\Sticky_Header::class, 'register_module' ) );
		add_filter( 'render_block_core/group', array( Blocks\Sticky_Header::class, 'render' ), 10, 2 );
		add_filter( 'render_block_core/template-part', array( Blocks\Sticky_Header::class, 'render_part' ), 10, 2 );
		add_filter( 'default_wp_template_part_areas', array( Blocks\Mega_Menu::class, 'areas' ) );
		add_filter( 'register_block_type_args', array( Blocks\Mega_Menu::class, 'block_args' ), 10, 2 );
		add_filter( 'register_block_type_args', array( Blocks\Mega_Menu::class, 'link_args' ), 10, 2 );
		add_filter( 'render_block_core/navigation-link', array( Blocks\Mega_Menu::class, 'link_icon' ), 10, 2 );
		add_filter( 'render_block_core/navigation-submenu', array( Blocks\Mega_Menu::class, 'link_icon' ), 10, 2 );
		add_filter( 'register_block_type_args', array( Blocks\Blocks::class, 'render_callbacks' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( Blocks\Icon::class, 'editor_data' ) );
		add_action( 'enqueue_block_editor_assets', array( Blocks\Consent_Embed::class, 'editor_data' ) );
		add_action( 'enqueue_block_editor_assets', array( Blocks\Table_Of_Contents::class, 'editor_data' ) );
		add_action( 'switch_blog', array( Blocks\Icon::class, 'flush' ) );
		add_filter( 'render_block_core/navigation', array( Blocks\Mega_Menu::class, 'collapsible_overlay' ), 10, 2 );
		add_filter( 'render_block_core/navigation', array( Blocks\Mega_Menu::class, 'hover_submenus' ) );
		add_filter( 'render_block_core/navigation', array( Blocks\Mega_Menu::class, 'menu_text' ), 10, 2 );
		add_filter( 'query_loop_block_query_vars', array( Blocks\Query_Filter::class, 'query_vars' ), 10, 2 );
		add_filter( 'leitvia_studio_consent_services', array( Blocks\Map::class, 'service' ) );
		add_filter( 'render_block_leitvia/map', array( Blocks\Map::class, 'render' ), 10, 2 );
		add_filter( 'render_block_leitvia/wizard', array( Blocks\Wizard::class, 'render' ) );
		add_filter( 'render_block_leitvia/form-errors', array( Blocks\Form_Errors::class, 'render' ) );
		add_action( 'init', array( Easy_Language\Easy_Language::class, 'register' ) );
		add_filter( 'render_block_leitvia/a11y-bar', array( Easy_Language\Easy_Language::class, 'render_bar' ) );
		Gateway\Gateway::boot();
	}

	/**
	 * Moves the script modules of Leitvia behind everything the first paint needs, as core does for interactive blocks:
	 * low priority, at the end of the body. Block modules are queued by now, a block theme renders before wp_head.
	 */
	public static function defer_modules(): void {
		$modules = wp_script_modules();
		foreach ( $modules->get_queue() as $id ) {
			if ( str_contains( $id, 'leitvia' ) ) {
				$modules->set_fetchpriority( $id, 'low' );
				$modules->set_in_footer( $id, true );
			}
		}
	}

	/**
	 * Loads the CodeMirror JSON editor of core on the page Content, whose tab Content Model uses it;
	 * window.leitviaStudioCodeEditor holds its settings, false when the user turned syntax highlighting off.
	 */
	public static function enqueue_model_editor(): void {
		if ( 'leitvia-studio-content' === Admin\Admin::current_screen() ) {
			$settings = wp_enqueue_code_editor( array( 'type' => 'application/json' ) );
			wp_add_inline_script( 'leitvia-studio-admin', 'window.leitviaStudioCodeEditor = ' . wp_json_encode( $settings ) . ';', 'before' );
		}
	}

	/**
	 * Contract of the active theme.
	 */
	public static function contract(): Contract\Contract {
		self::$contract ??= Contract\Contract::for_active_theme();
		return self::$contract;
	}

	/**
	 * Drops the cached contract after a theme or site switch.
	 */
	public static function forget_contract(): void {
		self::$contract = null;
	}

	/**
	 * The Extension API instance.
	 */
	public static function studio(): Extension\Studio {
		self::$studio ??= new Extension\Studio();
		return self::$studio;
	}

	/**
	 * Registers the leitvia-studio-api script (window.leitviaStudio). Studio screens enqueue it or depend on it.
	 */
	public static function register_api_script(): void {
		$asset_file = dirname( LEITVIA_STUDIO_FILE ) . '/build/api.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;
		wp_register_script(
			'leitvia-studio-api',
			plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'build/api.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_set_script_translations( 'leitvia-studio-api', 'leitvia-studio' );
	}
}
