<?php
/**
 * Site recipes: bundles of setup and pages, applied as one change package.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

use LeitviaStudio\Tokens\Compiler;
use LeitviaStudio\Tokens\Token_Sets;

defined( 'ABSPATH' ) || exit;

/**
 * Recipes live in the Studio registry recipes (label, path to a recipe.json, see schemas/recipe.schema.json). Studio
 * registers its base recipes there like an add-on would. Applying a recipe calls the setup and build abilities with
 * one package key, so every operation that does not go live lands in the same change package; with a key from the
 * caller nothing goes live (see Pipeline). Reading settings and the data-saving options run through Pipeline::run() as
 * option operations; one that points to a page waiting in the package is set when the package is applied (see
 * Packages::apply()). Nothing is written past the pipeline.
 *
 * Steps and the abilities they call, in this order: contentModel (leitvia/define-content-type with declaration),
 * tokenSet (leitvia/create-token-set with title and document), variation (leitvia/set-variation with variation),
 * templateParts (leitvia/update-template-part with part and pattern, or with content when the pattern holds sample
 * links without an address: the footer gets the pages of footerNavigation instead, a part with edits gets them as a page section
 * does), pages (leitvia/compose-page), navigation (leitvia/update-navigation with items of label and url), reading,
 * connect (settings that point to recipe pages) and options. A step whose ability is not registered is reported as unavailable.
 * The building blocks a recipe lists (buildingBlocks) are added after the content model, see Building_Blocks.
 *
 * A run takes a selection of parts (PARTS): buildingBlocks (content model and building blocks), samples (their sample
 * entries), design (token set and style variation), header, footer, pages (all or some slugs), navigation, frontPage
 * (reading settings) and options (connect and options). A dry run reports what each selected step would do and writes
 * nothing. A person who runs a recipe without a package key and asks to settle (input settle, see may_settle()) chose
 * its parts, so what collects in the package is applied at once, audited and with rollback, as for a building block;
 * every other run gets the autonomy and the rest waits in the package.
 *
 * Add-ons localise a recipe through the filters leitvia_studio_recipe_document (the recipe right after its file is
 * read, see document()) and leitvia_studio_recipe_model (its content model declaration before it is written, see
 * model()).
 */
final class Recipes {

	/**
	 * Base recipes, folders under recipes/.
	 */
	public const BASE = array( 'blog', 'company', 'publication', 'documentation', 'shop' );

	/**
	 * Options a recipe may set: reading settings and, from the schema, options that can only be turned off.
	 */
	public const READING = array( 'show_on_front', 'page_on_front', 'page_for_posts' );

	/**
	 * Settings that point to a recipe page: the privacy policy page and the terms page of WooCommerce.
	 */
	public const CONNECT = array( 'wp_page_for_privacy_policy', 'woocommerce_terms_page_id' );

	/**
	 * What the recipes wrote, by part (variation, navigation, part:<name>): the post and its hash after the write, or
	 * the package and operation that waits for it. A part changed since then is kept on the next run.
	 */
	public const WRITES_OPTION = 'leitvia_studio_recipe_writes';

	/**
	 * Parts a run can be limited to, see selection().
	 */
	public const PARTS = array( 'buildingBlocks', 'samples', 'design', 'header', 'footer', 'pages', 'navigation', 'frontPage', 'options' );

	/**
	 * Part of the steps of Studio; a template part step belongs to the part it writes (header, footer).
	 */
	private const STEP_PARTS = array(
		'contentModel'  => 'buildingBlocks',
		'blockSettings' => 'buildingBlocks',
		'blockEntries'  => 'samples',
		'tokenSet'      => 'design',
		'variation'     => 'design',
		'pages'         => 'pages',
		'navigation'    => 'navigation',
		'reading'       => 'frontPage',
		'connect'       => 'options',
		'options'       => 'options',
		'defaults'      => 'pages',
	);

	/**
	 * Package key of the recipe run without a key from the caller: it collects what the autonomy puts into a package.
	 *
	 * @var string
	 */
	private static string $collect = '';

	/**
	 * Whether the run that collects settles: a person asked for it, see may_settle().
	 *
	 * @var bool
	 */
	private static bool $settle = false;

	/**
	 * Reports of Packages::apply() by package ID of the packages the run that collects settled so far.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static array $settled = array();

	/**
	 * Whether a dry run is under way: Pipeline::run() then refuses every operation, so no step and no add-on writes.
	 *
	 * @var bool
	 */
	private static bool $dry = false;

	/**
	 * The recipe run under way: registry name, "#" and a UUID of the run, '' for none. Packages::add() notes it on the
	 * packages it makes, so two runs of the same recipe stay apart in the Inbox.
	 *
	 * @var string
	 */
	private static string $running = '';

	/**
	 * Registers the base recipes in the registry recipes. Runs on leitvia_studio_init.
	 *
	 * @param \LeitviaStudio\Extension\Studio $studio Studio.
	 */
	public static function register( \LeitviaStudio\Extension\Studio $studio ): void {
		$labels = array(
			'blog'          => __( 'Blog', 'leitvia-studio' ),
			'company'       => __( 'Company', 'leitvia-studio' ),
			'documentation' => __( 'Documentation', 'leitvia-studio' ),
			'publication'   => __( 'Publication', 'leitvia-studio' ),
			'shop'          => __( 'Shop', 'leitvia-studio' ),
		);
		// Live demos built from the base recipes; company has none.
		$demos = array(
			'blog'          => 'travel-blog',
			'documentation' => 'docs',
			'publication'   => 'news',
			'shop'          => 'shop',
		);
		foreach ( self::BASE as $name ) {
			$studio->registry( 'recipes' )->register(
				'leitvia/' . $name,
				array(
					'label' => $labels[ $name ],
					'path'  => dirname( LEITVIA_STUDIO_FILE ) . '/recipes/' . $name . '/recipe.json',
				) + ( isset( $demos[ $name ] ) ? array( 'demo' => leitvia_studio_brand()['demo_url'] . $demos[ $name ] . '/' ) : array() ),
				'leitvia-studio'
			);
		}
	}

	/**
	 * Every registered recipe for listing: name, owner, label, title, description, requires, pages, available and
	 * the reason when it is not, in words (reason) and as a code (reasonCode, see reason_code()).
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function all(): array {
		$list = array();
		foreach ( leitvia_studio()->registry( 'recipes' )->all() as $name => $entry ) {
			$recipe = self::document( (string) $name, (string) $entry['path'] );
			$error  = is_wp_error( $recipe ) ? $recipe->get_error_message() : self::unavailable( $name, $recipe );
			// The list is for the person: title and description in the language of the user, see listed().
			$recipe = ! is_wp_error( $recipe ) && 'leitvia-studio' === $entry['owner'] ? self::listed( $recipe ) : $recipe;
			$list[] = array(
				'name'        => $name,
				'owner'       => (string) $entry['owner'],
				'label'       => (string) $entry['label'],
				'title'       => is_wp_error( $recipe ) ? '' : (string) $recipe['title'],
				'description' => is_wp_error( $recipe ) ? '' : (string) $recipe['description'],
				'requires'    => is_wp_error( $recipe ) ? array() : (array) ( $recipe['requires'] ?? array() ),
				'pages'       => is_wp_error( $recipe ) ? array() : array_column( (array) $recipe['pages'], 'slug' ),
				'available'   => '' === $error,
				'reason'      => $error,
				'reasonCode'  => '' === $error ? '' : ( is_wp_error( $recipe ) ? 'invalid' : self::reason_code( (string) $name, $recipe ) ),
			);
		}
		return $list;
	}

	/**
	 * Labels of add-on steps and codes for the screens that show recipe steps: steps and codes, each by name. Studio
	 * names its own steps in the screen.
	 *
	 * @return array{steps: array<string, string>, codes: array<string, string>}
	 */
	public static function labels(): array {
		/**
		 * Filters the labels of recipe steps and their codes, for example the steps an add-on adds through
		 * leitvia_studio_recipe_steps. Labels are translated, one or a few words for a step, one sentence for a code.
		 *
		 * @param array<string, mixed> $labels Labels: steps and codes, each an array of labels by step name or code.
		 */
		$labels = (array) apply_filters(
			'leitvia_studio_recipe_step_labels',
			array(
				'steps' => array(),
				'codes' => array(),
			)
		);
		$clean  = static fn( $labels_of ): array => array_map( 'strval', array_filter( (array) $labels_of, 'is_scalar' ) );
		return array(
			'steps' => $clean( $labels['steps'] ?? array() ),
			'codes' => $clean( $labels['codes'] ?? array() ),
		);
	}

	/**
	 * A recipe file checked against the schema.
	 *
	 * @param string $path Path to recipe.json.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function load( string $path ) {
		$recipe = is_readable( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local recipe file.
		if ( ! is_array( $recipe ) ) {
			return Block_Edit::invalid( 'recipe', __( 'The recipe file is missing or no valid JSON.', 'leitvia-studio' ) );
		}
		$valid = rest_validate_value_from_schema( $recipe, self::schema(), 'recipe' );
		return is_wp_error( $valid ) ? Block_Edit::invalid( 'recipe', $valid->get_error_message() ) : $recipe;
	}

	/**
	 * A registered recipe as runs, dry runs, the plan and the list use it: the file checked against the schema, then
	 * passed through leitvia_studio_recipe_document. Runs and dry runs translate the texts of a recipe of Studio into
	 * the language of the site, see localized().
	 *
	 * @param string $name Registry name of the recipe.
	 * @param string $path Path to recipe.json.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function document( string $name, string $path ) {
		$recipe = self::load( $path );
		if ( is_wp_error( $recipe ) ) {
			return $recipe;
		}
		/**
		 * Filters a recipe right after its file is read, for runs, dry runs, the plan of the Recipes screen and the list:
		 * an add-on localises page titles, section edits, navigation labels, title and description here. The recipe
		 * keeps the shape of schemas/recipe.schema.json; page slugs stay, since runs find pages by them.
		 *
		 * @param array<string, mixed> $recipe Recipe.
		 * @param string               $name   Registry name of the recipe.
		 */
		return (array) apply_filters( 'leitvia_studio_recipe_document', $recipe, $name );
	}

	/**
	 * A recipe of Studio with its texts in the language of the site (get_locale(), not the language of the person who
	 * runs it), as runs and dry runs write them: title, description, page titles (which also label navigation and
	 * footer links) and the text of every edit. Lists for the person keep the language of the user, see headline().
	 * recipe-strings.php lists these texts for the extraction.
	 *
	 * @param array<string, mixed> $recipe Recipe.
	 * @return array<string, mixed>
	 */
	public static function localized( array $recipe ): array {
		return Placeholders::in_site_locale(
			static function () use ( $recipe ): array {
				// phpcs:ignore WordPress.WP.I18n.LowLevelTranslationFunction,WordPress.WP.I18n.NonSingularStringLiteralText -- The texts are listed in recipe-strings.php.
				$text   = static fn( $value ): string => translate( (string) $value, 'leitvia-studio' );
				$edits  = static function ( $section ) use ( $text ) {
					foreach ( is_array( $section ) ? (array) ( $section['edits'] ?? array() ) : array() as $index => $edit ) {
						if ( isset( $edit['text'] ) ) {
							$section['edits'][ $index ]['text'] = $text( $edit['text'] );
						}
					}
					return $section;
				};
				$recipe = self::headline( $recipe );
				foreach ( (array) $recipe['pages'] as $index => $page ) {
					$recipe['pages'][ $index ]['title']    = $text( $page['title'] );
					$recipe['pages'][ $index ]['sections'] = array_map( $edits, (array) $page['sections'] );
				}
				if ( isset( $recipe['templateParts'] ) ) {
					$recipe['templateParts'] = array_map( $edits, (array) $recipe['templateParts'] );
				}
				return $recipe;
			}
		);
	}

	/**
	 * A recipe of Studio as lists for the person show it: title, description and page titles in the current language,
	 * which is the language of the user on admin screens and in REST requests of the admin.
	 *
	 * @param array<string, mixed> $recipe Recipe.
	 * @return array<string, mixed>
	 */
	public static function listed( array $recipe ): array {
		$recipe = self::headline( $recipe );
		foreach ( (array) $recipe['pages'] as $index => $page ) {
			// phpcs:ignore WordPress.WP.I18n.LowLevelTranslationFunction,WordPress.WP.I18n.NonSingularStringLiteralText -- The texts are listed in recipe-strings.php.
			$recipe['pages'][ $index ]['title'] = translate( (string) $page['title'], 'leitvia-studio' );
		}
		return $recipe;
	}

	/**
	 * Title (context "recipe title") and description of a recipe of Studio in the current language.
	 *
	 * @param array<string, mixed> $recipe Recipe.
	 * @return array<string, mixed>
	 */
	private static function headline( array $recipe ): array {
		// phpcs:disable WordPress.WP.I18n.LowLevelTranslationFunction,WordPress.WP.I18n.NonSingularStringLiteralText -- The texts are listed in recipe-strings.php.
		$recipe['title']       = translate_with_gettext_context( (string) $recipe['title'], 'recipe title', 'leitvia-studio' );
		$recipe['description'] = translate( (string) $recipe['description'], 'leitvia-studio' );
		// phpcs:enable
		return $recipe;
	}

	/**
	 * The content model declaration of a recipe (its contentModel file) as it is written, planned and dry run: passed
	 * through leitvia_studio_recipe_model.
	 *
	 * @param string $dir  Recipe folder.
	 * @param string $path Path of the declaration, relative to the folder.
	 * @param string $name Registry name of the recipe.
	 * @return array<mixed>
	 */
	public static function model( string $dir, string $path, string $name ): array {
		$declaration = self::file( $dir, $path );
		/**
		 * Filters the content model declaration of a recipe before leitvia/define-content-type writes it, and in the
		 * plan and the dry run: an add-on localises the labels of post types, taxonomies, fields, relations and
		 * settings here. Keys stay as they are.
		 *
		 * @param array<mixed> $declaration Declaration.
		 * @param string       $name        Registry name of the recipe.
		 */
		return (array) apply_filters( 'leitvia_studio_recipe_model', $declaration, $name );
	}

	/**
	 * The JSON schema of a recipe.
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		static $schema = null;
		$schema      ??= (array) json_decode( (string) file_get_contents( dirname( LEITVIA_STUDIO_FILE ) . '/schemas/recipe.schema.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of the plugin.
		return $schema;
	}

	/**
	 * Why a recipe cannot be applied here: the required plugins that are not active, or ''.
	 *
	 * @param array<string, mixed> $recipe Recipe.
	 */
	public static function missing( array $recipe ): string {
		$active  = array_merge( (array) get_option( 'active_plugins', array() ), array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		$slugs   = array_map( static fn( $file ): string => '.' === dirname( (string) $file ) ? basename( (string) $file, '.php' ) : dirname( (string) $file ), $active );
		$missing = array_diff( (array) ( $recipe['requires'] ?? array() ), $slugs );
		if ( ! $missing ) {
			return '';
		}
		// An installed plugin goes by its name (WooCommerce), one the site does not have by its slug.
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$names = array();
		foreach ( get_plugins() as $file => $plugin ) {
			$slug           = '.' === dirname( $file ) ? basename( $file, '.php' ) : dirname( $file );
			$names[ $slug ] = (string) $plugin['Name'];
		}
		$missing = array_map( static fn( $slug ): string => $names[ $slug ] ?? (string) $slug, $missing );
		/* translators: %s: comma-separated plugin names. */
		return sprintf( __( 'Requires the plugins: %s.', 'leitvia-studio' ), implode( ', ', $missing ) );
	}

	/**
	 * Why a registered recipe cannot be applied here: the plugins it requires and what an add-on adds, or ''.
	 *
	 * @param string               $name   Registry name of the recipe.
	 * @param array<string, mixed> $recipe Recipe.
	 */
	private static function unavailable( string $name, array $recipe ): string {
		/**
		 * Filters why a recipe cannot be applied on this site; '' lets it apply. list-recipes shows the reason, and
		 * apply-recipe refuses with it.
		 *
		 * @param string               $reason Reason, '' when the recipe can be applied.
		 * @param string               $name   Registry name of the recipe.
		 * @param array<string, mixed> $recipe Recipe.
		 */
		return (string) apply_filters( 'leitvia_studio_recipe_unavailable', self::missing( $recipe ), $name, $recipe );
	}

	/**
	 * Code of the reason a recipe cannot be applied, for agents that decide by it: plugins_missing while plugins it
	 * requires are missing, else unavailable, unless an add-on names its own code.
	 *
	 * @param string               $name   Registry name of the recipe.
	 * @param array<string, mixed> $recipe Recipe.
	 */
	private static function reason_code( string $name, array $recipe ): string {
		$code = '' !== self::missing( $recipe ) ? 'plugins_missing' : 'unavailable';
		/**
		 * Filters the code of the reason a recipe cannot be applied, which list-recipes shows as reasonCode next to the
		 * reason in words. Codes are lower case with underscores.
		 *
		 * @param string               $code   plugins_missing or unavailable.
		 * @param string               $name   Registry name of the recipe.
		 * @param array<string, mixed> $recipe Recipe.
		 */
		$code = (string) apply_filters( 'leitvia_studio_recipe_unavailable_code', $code, $name, $recipe );
		return preg_match( '/^[a-z0-9_]+$/', $code ) ? $code : 'unavailable';
	}

	/**
	 * Applies a recipe. Pages that exist (same page kind, else same slug and parent) or wait in the open package are
	 * skipped, as are the variation, template parts and navigation changed since a recipe wrote them and the variation
	 * while a token set is active, so a second run adds nothing twice and resets nothing.
	 *
	 * @param string               $name      Registry name of the recipe.
	 * @param string               $package   Package key, '' for recipe-<name>.
	 * @param array<string, mixed> $selection Optional parts, pages, buildingBlocks and dryRun, see selection(), slugs,
	 *                                        see renamed(), and overrides, see overridden().
	 * @param bool                 $settle    Apply what collects at once where may_settle() allows it.
	 * @return array<string, mixed>|\WP_Error Recipe name, package ID (0 when everything went live) and the steps with
	 *                                        their status (live, draft, package, unchanged, exists, waiting,
	 *                                        unavailable or rejected) and part. A dry run reports new, replace,
	 *                                        exists, package or waiting, with dryRun and the parts it replaces. A
	 *                                        settled run adds applied and partial, see outcome(). A run that writes
	 *                                        adds front: url of the site and edit, the editor of its static front
	 *                                        page ('' for none).
	 */
	public static function apply( string $name, string $package = '', array $selection = array(), bool $settle = false ) {
		$entry = leitvia_studio()->registry( 'recipes' )->get( $name );
		if ( ! $entry ) {
			return Rejection::make( 'leitvia_unknown_recipe', __( 'There is no recipe with this name. List the recipes and use one of them.', 'leitvia-studio' ), 404, 'recipe', array( 'recipe' => $name ), 'leitvia/list-recipes' );
		}
		$recipe = self::document( $name, (string) $entry['path'] );
		if ( is_wp_error( $recipe ) ) {
			return $recipe;
		}
		$missing = self::unavailable( $name, $recipe );
		if ( '' !== $missing ) {
			return Rejection::make( 'leitvia_recipe_unavailable', $missing, 422, 'requires', array( 'recipe' => $name ), 'leitvia/list-recipes', 'never' );
		}
		// What a run writes is content of the site, in its language.
		if ( 'leitvia-studio' === $entry['owner'] ) {
			$recipe = self::localized( $recipe );
		}
		$recipe = self::overridden( $recipe, (array) ( $selection['overrides'] ?? array() ) );
		if ( is_wp_error( $recipe ) ) {
			return $recipe;
		}
		$slugs  = array_map( 'strval', (array) ( $selection['slugs'] ?? array() ) );
		$recipe = self::renamed( $recipe, $slugs );
		if ( is_wp_error( $recipe ) ) {
			return $recipe;
		}
		if ( isset( $selection['pages'] ) ) {
			$selection['pages'] = array_map( static fn( $slug ): string => $slugs[ (string) $slug ] ?? (string) $slug, (array) $selection['pages'] );
		}
		$key = '' !== $package ? $package : substr( 'recipe-' . str_replace( '/', '-', $name ), 0, 64 );
		$sel = self::selection( $selection, $recipe );
		$run = static fn() => self::run( $name, $recipe, $key, dirname( (string) $entry['path'] ), $sel );
		if ( $sel['dryRun'] ) {
			$previous  = self::$dry;
			self::$dry = true;
			try {
				return $run();
			} finally {
				self::$dry = $previous;
			}
		}
		// One run counts once against the rate limit, as a batch does: its steps are many writes of one call, which
		// do not count, and the run leaves one entry that does.
		$previous      = self::$running;
		self::$running = $name . '#' . wp_generate_uuid4();
		try {
			$result = Abilities::as_one( '' !== $package ? $run : static fn() => self::collecting( $key, $run, $settle ) );
		} finally {
			self::$running = $previous;
		}
		if ( ! is_wp_error( $result ) ) {
			Store::audit(
				array(
					'ability'    => 'leitvia/apply-recipe',
					'result'     => 'ok',
					'package_id' => (int) ( $result['package'] ?? 0 ),
					'details'    => array( 'steps' => count( (array) ( $result['steps'] ?? array() ) ) ),
				)
			);
		}
		return $result;
	}

	/**
	 * The recipe run under way: registry name, "#" and a UUID of the run, '' for none, see apply().
	 */
	public static function running(): string {
		return self::$running;
	}

	/**
	 * Whether a dry run of a recipe is under way, see apply(): nothing may write.
	 */
	public static function dry(): bool {
		return self::$dry;
	}

	/**
	 * Runs writes that collect in the package of the key: the autonomy decides what goes live, the rest waits in that
	 * one package, see Pipeline. A key from the caller instead puts everything into its package. With settle, and when
	 * may_settle() allows it, Building_Blocks::settle() applies the package during the run, and areas at the level draft
	 * count as autonomous, so new pages are published instead of left as drafts.
	 *
	 * @param string   $key    Package key.
	 * @param callable $run    The writes.
	 * @param bool     $settle Whether the caller asked to apply what collects at once.
	 * @return mixed What the writes return.
	 */
	public static function collecting( string $key, callable $run, bool $settle = false ) {
		$previous      = array( self::$collect, self::$settle, self::$settled );
		self::$collect = $key;
		self::$settle  = $settle && self::may_settle();
		self::$settled = array();
		// A settling person chose the parts: what the autonomy would leave as a draft goes live like the package does.
		$live = static fn( array $levels ): array => array_map( static fn( $level ) => 'draft' === $level ? 'autonomous' : $level, $levels );
		if ( self::$settle ) {
			add_filter( 'leitvia_studio_gateway_areas', $live, PHP_INT_MAX );
		}
		try {
			return $run();
		} finally {
			remove_filter( 'leitvia_studio_gateway_areas', $live, PHP_INT_MAX );
			[ self::$collect, self::$settle, self::$settled ] = $previous;
		}
	}

	/**
	 * Whether a run may apply its package at once: a person decides (Gateway::person_decides()), or an agent on a host
	 * that lets it decide (Gateway::agent_decides()). Other agents, scripts and MCP clients of an administrator get the
	 * autonomy, and what may not go live waits for a person in the Inbox.
	 */
	public static function may_settle(): bool {
		return Gateway::person_decides() || Gateway::agent_decides();
	}

	/**
	 * Whether the run that collects in the key settles, see collecting(). Add-on steps of leitvia_studio_recipe_steps
	 * ask this before they apply the package or rely on what the run applied.
	 *
	 * @param string $key Package key.
	 */
	public static function settles( string $key ): bool {
		return self::$settle && self::collects( $key );
	}

	/**
	 * Notes the report of Packages::apply() for a package the run settled, see Building_Blocks::settle().
	 *
	 * @param int                  $id     Package ID.
	 * @param array<string, mixed> $report Report.
	 */
	public static function settled( int $id, array $report ): void {
		self::$settled[ $id ] = $report;
	}

	/**
	 * The package of the run that settles in the key and was applied only in part, 0 for none: later writes of the run
	 * join it instead of a second package with the same key, see Packages::find().
	 *
	 * @param string $key Package key.
	 */
	public static function partial( string $key ): int {
		if ( ! self::settles( $key ) ) {
			return 0;
		}
		foreach ( array_keys( self::$settled ) as $id ) {
			if ( 'partial' === Packages::state( $id ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * What the run settled so far: applied (IDs of the packages applied in full) and partial (package and errors of
	 * each package that was applied in part or not at all; it is not in applied), each only when not empty.
	 *
	 * @return array{applied?: list<int>, partial?: list<array{package: int, errors: list<array<string, mixed>>}>}
	 */
	public static function outcome(): array {
		$out = array();
		foreach ( self::$settled as $id => $report ) {
			if ( 'applied' === $report['state'] ) {
				$out['applied'][] = $id;
				continue;
			}
			$conflicts        = array_map(
				static fn( $conflict ): array => array(
					'op'      => (int) ( $conflict['op'] ?? 0 ),
					'code'    => 'leitvia_stale_hash',
					'message' => __( 'The target changed since it was read. Read it again and repeat the change on the current state.', 'leitvia-studio' ),
				),
				(array) $report['conflicts']
			);
			$out['partial'][] = array(
				'package' => $id,
				'errors'  => array_values( array_merge( (array) $report['errors'], $conflicts ) ),
			);
		}
		return $out;
	}

	/**
	 * The recipe with the overrides of the caller: look (variation, colors, typography, heading, body, accent) replaces the variation
	 * and goes whole to leitvia/set-variation, templateParts names another pattern per part, sections another pattern
	 * per page slug of the recipe and section index (from 0). A swapped part or section loses its edits. Each pattern is
	 * checked by swappable().
	 *
	 * @param array<string, mixed> $recipe    Recipe.
	 * @param array<string, mixed> $overrides Overrides: look, templateParts and sections, each optional.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function overridden( array $recipe, array $overrides ) {
		// overridden: parts this run writes differently from the last run of the recipe, see plan().
		if ( ! empty( $overrides['look'] ) && ! isset( $overrides['look']['variation'] ) && ! isset( $recipe['variation'] ) ) {
			return Block_Edit::invalid( 'overrides', __( 'overrides.look needs a variation, since this recipe has none to lay colors, typography or accent over.', 'leitvia-studio' ), array(), 'leitvia/get-contract' );
		}
		if ( ! empty( $overrides['look'] ) ) {
			$recipe['look']         = (array) $overrides['look'];
			$recipe['overridden'][] = 'variation';
		}
		$name_of = static fn( $entry ): string => (string) ( is_array( $entry ) ? ( $entry['pattern'] ?? '' ) : $entry );
		foreach ( (array) ( $overrides['templateParts'] ?? array() ) as $part => $pattern ) {
			$error = self::swappable( $name_of( $recipe['templateParts'][ $part ] ?? '' ), (string) $pattern );
			if ( $error ) {
				return $error;
			}
			$recipe['templateParts'][ $part ] = (string) $pattern;
			$recipe['overridden'][]           = 'part:' . $part;
		}
		$pages = array_flip( array_map( 'strval', array_column( (array) $recipe['pages'], 'slug' ) ) );
		foreach ( (array) ( $overrides['sections'] ?? array() ) as $slug => $swaps ) {
			foreach ( (array) $swaps as $number => $pattern ) {
				$page = $pages[ (string) $slug ] ?? null;
				if ( null === $page || ! isset( $recipe['pages'][ $page ]['sections'][ (int) $number ] ) ) {
					return Block_Edit::invalid( 'overrides', __( 'overrides.sections names a page slug or section index the recipe does not have. Use the page slugs of leitvia/list-recipes and count the sections from 0.', 'leitvia-studio' ), array( 'page' => (string) $slug ), 'leitvia/list-recipes' );
				}
				$error = self::swappable( $name_of( $recipe['pages'][ $page ]['sections'][ (int) $number ] ), (string) $pattern );
				if ( $error ) {
					return $error;
				}
				$recipe['pages'][ $page ]['sections'][ (int) $number ] = (string) $pattern;
			}
		}
		return $recipe;
	}

	/**
	 * Why a pattern may not replace another one in a recipe, null when it may: it must be registered and have the same
	 * first category, so a hero stays a hero and a header a header.
	 *
	 * @param string $old Pattern of the recipe.
	 * @param string $swap Pattern of the override.
	 */
	private static function swappable( string $old, string $swap ): ?\WP_Error {
		$registry = \WP_Block_Patterns_Registry::get_instance();
		$first    = static fn( string $name ): string => (string) ( ( (array) ( $registry->get_registered( $name )['categories'] ?? array() ) )[0] ?? '' );
		if ( $registry->is_registered( $swap ) && $registry->is_registered( $old ) && '' !== $first( $old ) && $first( $old ) === $first( $swap ) ) {
			return null;
		}
		return Rejection::make(
			'leitvia_override_pattern',
			/* translators: 1: pattern of the override, 2: pattern it replaces */
			sprintf( __( 'The pattern %1$s cannot replace %2$s: it must be registered and have the same first category. List the patterns and pick one of that category.', 'leitvia-studio' ), $swap, '' !== $old ? $old : '-' ),
			422,
			'overrides',
			array(
				'pattern'  => $swap,
				'replaces' => $old,
			),
			'leitvia/list-patterns',
			'never'
		);
	}

	/**
	 * The recipe with other slugs for its pages: every place that names a page follows (parents, navigation, footer,
	 * reading settings, connections and links of edits that start with /), so the run needs no other change. A page
	 * that has no kind is found by its slug, so a later run sends the same slugs.
	 *
	 * @param array<string, mixed>  $recipe Recipe.
	 * @param array<string, string> $slugs  New slug by slug of the recipe.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function renamed( array $recipe, array $slugs ) {
		if ( ! $slugs ) {
			return $recipe;
		}
		$known = array_map( 'strval', array_column( (array) $recipe['pages'], 'slug' ) );
		$after = array_map( static fn( string $slug ): string => $slugs[ $slug ] ?? $slug, $known );
		if ( array_diff( array_keys( $slugs ), $known ) ) {
			return Block_Edit::invalid( 'slugs', __( 'slugs names a page the recipe does not have. Use the page slugs of leitvia/list-recipes as keys.', 'leitvia-studio' ), array(), 'leitvia/list-recipes' );
		}
		if ( count( $after ) !== count( array_unique( $after ) ) ) {
			return Block_Edit::invalid( 'slugs', __( 'Two pages of the recipe would get the same slug.', 'leitvia-studio' ) );
		}
		$page = static fn( $slug ): string => $slugs[ (string) $slug ] ?? (string) $slug;
		$link = static function ( string $url ) use ( $slugs ): string {
			foreach ( str_starts_with( $url, '/' ) ? $slugs : array() as $old => $new ) {
				$url = (string) preg_replace( '~(?<=/)' . preg_quote( (string) $old, '~' ) . '(?=[/?#]|$)~', $new, $url );
			}
			return $url;
		};
		$edit = static function ( array $edits ) use ( $link ): array {
			foreach ( $edits as $index => $change ) {
				if ( isset( $change['url'] ) ) {
					$edits[ $index ]['url'] = $link( (string) $change['url'] );
				}
			}
			return $edits;
		};
		foreach ( (array) $recipe['pages'] as $index => $entry ) {
			$recipe['pages'][ $index ]['slug'] = $page( $entry['slug'] );
			// Add-ons find their own plan of the page by the slug of the recipe.
			$recipe['pages'][ $index ]['recipeSlug'] = (string) $entry['slug'];
			if ( isset( $entry['parent'] ) ) {
				$recipe['pages'][ $index ]['parent'] = $page( $entry['parent'] );
			}
			foreach ( (array) $entry['sections'] as $number => $section ) {
				if ( is_array( $section ) && isset( $section['edits'] ) ) {
					$recipe['pages'][ $index ]['sections'][ $number ]['edits'] = $edit( (array) $section['edits'] );
				}
			}
		}
		foreach ( (array) ( $recipe['templateParts'] ?? array() ) as $part => $pattern ) {
			if ( is_array( $pattern ) && isset( $pattern['edits'] ) ) {
				$recipe['templateParts'][ $part ]['edits'] = $edit( (array) $pattern['edits'] );
			}
		}
		foreach ( array( 'navigation', 'footerNavigation', 'connect' ) as $list ) {
			if ( isset( $recipe[ $list ] ) ) {
				$recipe[ $list ] = array_map( $page, (array) $recipe[ $list ] );
			}
		}
		foreach ( array( 'page_on_front', 'page_for_posts' ) as $option ) {
			if ( isset( $recipe['reading'][ $option ] ) ) {
				$recipe['reading'][ $option ] = $page( $recipe['reading'][ $option ] );
			}
		}
		return $recipe;
	}

	/**
	 * Whether the key is the one a recipe run without a key from the caller collects in, see Pipeline.
	 *
	 * @param string $key Package key.
	 */
	public static function collects( string $key ): bool {
		return '' !== self::$collect && self::$collect === $key;
	}

	/**
	 * The steps of apply(): the parts of the selection, each written through its ability, or in a dry run reported with
	 * what it would do: new, replace (something on the site is overwritten), exists (kept), package or waiting.
	 *
	 * @param string               $name   Registry name of the recipe.
	 * @param array<string, mixed> $recipe Recipe.
	 * @param string               $key    Package key.
	 * @param string               $dir    Recipe folder.
	 * @param array<string, mixed> $sel    Selection, see selection().
	 * @return array<string, mixed>
	 */
	private static function run( string $name, array $recipe, string $key, string $dir, array $sel ): array {
		$dry   = (bool) $sel['dryRun'];
		$has   = static fn( string $part ): bool => in_array( $part, (array) $sel['parts'], true );
		$steps = array();
		// A person who asked to settle chose the parts and decides on packages anyway: what collects is applied at once,
		// after the content model (so the entries find their types) and at the end, as Building_Blocks::add() does.
		// settle() does nothing in every other run.
		$settle = static function () use ( &$steps, $key ): void {
			$steps = Building_Blocks::settle( $steps, $key );
		};
		$call   = static function ( string $step, string $ability, array $input, string $plan = 'new' ) use ( &$steps, $key, $dry ): array {
			$steps[] = $dry ? self::step( $step, $ability, $plan, self::target( $input ) ) : self::call( $step, $ability, $input + array( 'package' => $key ) );
			/** Progress of the run, one report per step; see includes/mcp/class-progress.php. */
			do_action( 'leitvia_studio_progress', count( $steps ), 0, $step );
			return $steps[ count( $steps ) - 1 ];
		};
		if ( isset( $recipe['contentModel'] ) && $has( 'buildingBlocks' ) && $sel['contentModel'] ) {
			$model = self::model( $dir, (string) $recipe['contentModel'], $name );
			$call( 'contentModel', 'leitvia/define-content-type', array( 'declaration' => $model ), Building_Blocks::installed( array( 'model' => $model ) ) ? 'exists' : 'new' );
			$settle();
		}
		foreach ( $has( 'buildingBlocks' ) ? (array) $sel['buildingBlocks'] : array() as $block_name ) {
			$block = leitvia_studio()->registry( 'building_blocks' )->get( (string) $block_name );
			if ( ! $block ) {
				$steps[] = self::step( 'contentModel', Building_Blocks::ABILITY, 'unavailable', array( 'building_block' => (string) $block_name ), 'building_block_missing' );
				continue;
			}
			$steps[] = Building_Blocks::model_step( (string) $block_name, $block, $key, $dry );
			$settle();
			$steps = array_merge( $steps, Building_Blocks::content_steps( $block, $has( 'samples' ), $key, $dry ) );
		}
		if ( isset( $recipe['tokenSet'] ) && $has( 'design' ) ) {
			$call(
				'tokenSet',
				'leitvia/create-token-set',
				array(
					'title'    => (string) $recipe['title'],
					'document' => self::file( $dir, (string) $recipe['tokenSet'] ),
				),
				self::token_set_exists( (string) $recipe['title'] ) ? 'exists' : 'new'
			);
		}
		// A look of the caller replaces the variation of the recipe and goes to set-variation whole.
		$look = array_filter( array_map( 'strval', (array) ( $recipe['look'] ?? array() ) ) ) + ( isset( $recipe['variation'] ) ? array( 'variation' => (string) $recipe['variation'] ) : array() );
		if ( isset( $look['variation'] ) && $has( 'design' ) ) {
			// An active token set replaces the presets of a variation; setting the variation again would undo the brand.
			if ( (int) get_option( Compiler::ACTIVE_OPTION ) || self::changed( 'variation' ) ) {
				$steps[] = self::step( 'variation', 'leitvia/set-variation', 'exists', array( 'variation' => $look['variation'] ) );
			} else {
				self::remember( 'variation', $call( 'variation', 'leitvia/set-variation', $look, self::plan( 'variation', $recipe ) ) );
			}
		}
		$at      = count( $steps );
		$failed  = array();
		$pages   = array();
		$planned = array();
		$queued  = self::queued( $key );
		$values  = Placeholders::values();
		$labels  = Placeholders::labels();
		foreach ( (array) $recipe['pages'] as $page ) {
			$slug   = (string) $page['slug'];
			$parent = (string) ( $page['parent'] ?? '' );
			$wanted = $has( 'pages' ) && in_array( $slug, (array) $sel['pages'], true );
			// A page left out of the selection is looked up all the same, for its child pages, links and settings.
			if ( '' !== $parent && empty( $pages[ $parent ] ) && ! isset( $planned[ $parent ] ) ) {
				if ( $wanted ) {
					$steps[]  = self::step( 'pages', 'leitvia/compose-page', 'waiting', array( 'slug' => $slug ), 'parent_missing' );
					$failed[] = $slug;
				}
				continue;
			}
			$pages[ $slug ] = isset( $planned[ $parent ] ) ? 0 : self::find( $page, (int) ( $pages[ $parent ] ?? 0 ) );
			if ( ! $wanted ) {
				continue;
			}
			if ( $pages[ $slug ] || in_array( 'page:' . $slug, $queued, true ) ) {
				$steps[] = self::step(
					'pages',
					'leitvia/compose-page',
					$pages[ $slug ] ? 'exists' : 'package',
					array(
						'slug' => $slug,
						'post' => $pages[ $slug ],
					)
				);
				continue;
			}
			if ( $dry ) {
				$steps[]          = self::step( 'pages', 'leitvia/compose-page', 'new', array( 'slug' => $slug ) );
				$planned[ $slug ] = true;
				continue;
			}
			$input = array_intersect_key( $page, array_flip( array( 'title', 'frame', 'kind', 'slug', 'template' ) ) ) + array(
				'sections' => array_map( static fn( $section ): array => is_string( $section ) ? array( 'pattern' => $section ) : self::filled( $section, $values, $labels ), (array) $page['sections'] ),
			);
			if ( '' !== $parent ) {
				$input['parent'] = $pages[ $parent ];
			}
			$result         = $call( 'pages', 'leitvia/compose-page', $input );
			$pages[ $slug ] = in_array( $result['status'], array( 'live', 'draft' ), true ) ? (int) $result['target']['post'] : 0;
			if ( ! $pages[ $slug ] && 'package' !== $result['status'] ) {
				$failed[] = $slug;
			}
		}
		$written = count( $steps );

		// Recipe pages this run creates or that wait in its package, without those it could not create (rejected, or
		// waiting for their parent). Links of the navigation and the footer to other recipe pages that are not on the site
		// are left out, so a run links no page it does not create. The parts are written after the pages for that and
		// stay before them in the report.
		$coming = array_diff(
			array_merge(
				$has( 'pages' ) ? array_map( 'strval', (array) $sel['pages'] ) : array(),
				array_map( static fn( string $item ): string => substr( $item, 5 ), (array) preg_grep( '/^page:/', self::queued( $key ) ) )
			),
			$failed
		);
		foreach ( (array) ( $recipe['templateParts'] ?? array() ) as $part => $pattern ) {
			if ( ! $has( (string) $part ) ) {
				continue;
			}
			// A part names its pattern, or the pattern with edits at block IDs as a page section does: the button and the
			// service bar of a header pattern have no address until the recipe gives them targets.
			$edits   = is_array( $pattern ) ? (array) ( $pattern['edits'] ?? array() ) : array();
			$pattern = is_array( $pattern ) ? (string) ( $pattern['pattern'] ?? '' ) : (string) $pattern;
			// A part changed after the recipe wrote it (by hand, by a kit or by an agent) is kept, like a page that exists.
			// _leitvia_recipe_hash: the record of earlier Studio versions.
			$saved = get_block_template( get_stylesheet() . '//' . $part, 'wp_template_part' );
			$wrote = $saved && $saved->wp_id ? (string) get_post_meta( (int) $saved->wp_id, '_leitvia_recipe_hash', true ) : '';
			if ( self::changed( 'part:' . $part ) || ( '' !== $wrote && md5( $saved->content ) !== $wrote ) ) {
				$steps[] = self::step( 'templateParts', 'leitvia/update-template-part', 'exists', array( 'part' => (string) $part ) );
				continue;
			}
			// Only a recipe that names footerNavigation rewrites the sample links; without it the pattern stays as it is, so
			// a kit can still put its own pages in place of those links.
			$part_content = 'footer' === $part && ! empty( $recipe['footerNavigation'] )
				? self::linked_part( $pattern, self::links( (array) $recipe['footerNavigation'], $recipe, array(), $coming ) )
				: '';
			if ( $edits ) {
				$part_content = Abilities\Build::edit( '' !== $part_content ? $part_content : Block_Edit::pattern_content( $pattern ), $edits, array( 'part' => (string) $part ) );
				if ( is_wp_error( $part_content ) ) {
					$steps[] = self::result( 'templateParts', 'leitvia/update-template-part', $part_content, array( 'part' => (string) $part ) );
					continue;
				}
			}
			self::remember(
				'part:' . $part,
				$call(
					'templateParts',
					'leitvia/update-template-part',
					array( 'part' => (string) $part ) + ( '' !== $part_content ? array( 'content' => $part_content ) : array( 'pattern' => $pattern ) ),
					$saved && $saved->wp_id ? self::plan( 'part:' . $part, $recipe ) : 'new'
				)
			);
		}
		$parts = array_splice( $steps, $written );
		array_splice( $steps, $at, 0, $parts );
		if ( ! empty( $recipe['navigation'] ) && $has( 'navigation' ) ) {
			if ( self::changed( 'navigation' ) ) {
				$steps[] = self::step( 'navigation', 'leitvia/update-navigation', 'exists', array() );
			} else {
				$items = self::links( (array) $recipe['navigation'], $recipe, $pages, $coming );
				// Without any of its pages the navigation waits for them; a menu needs at least one link.
				if ( $items ) {
					self::remember( 'navigation', $call( 'navigation', 'leitvia/update-navigation', array( 'items' => $items ), self::navigation_plan() ) );
				} else {
					$steps[] = self::step( 'navigation', 'leitvia/update-navigation', 'waiting', array(), 'page_missing' );
				}
			}
		}
		// A static front page waits together with its page: show_on_front alone would show an empty front page.
		$front = (string) ( $recipe['reading']['page_on_front'] ?? '' );
		$alone = '' !== $front && empty( $pages[ $front ] ) && ! isset( $planned[ $front ] ) && ! in_array( 'page:' . $front, self::queued( $key ), true );
		foreach ( (array) ( $recipe['reading'] ?? array() ) + (array) ( $recipe['connect'] ?? array() ) + (array) ( $recipe['options'] ?? array() ) as $option => $value ) {
			if ( ! $has( in_array( $option, self::READING, true ) ? 'frontPage' : 'options' ) ) {
				continue;
			}
			$steps[] = 'show_on_front' === $option && 'page' === (string) $value && $alone
				? self::step( 'reading', 'leitvia/apply-recipe', 'waiting', array( 'option' => 'show_on_front' ), 'page_missing' )
				: self::option( (string) $option, (string) $value, $pages, $key, in_array( 'option:' . $option, $queued, true ), $dry ? $planned : null );
		}
		// The sample content of the WordPress install, untouched since, is proposed for the trash with the recipe pages,
		// in a package of its own: a key the run does not collect always waits, and settling the run leaves it open.
		$defaults = self::defaults_key( $key );
		$package  = Packages::find( $defaults );
		$waiting  = array_map( static fn( array $op ): int => (int) ( $op['target']['post'] ?? 0 ), $package ? Packages::operations( $package ) : array() );
		foreach ( $has( 'pages' ) ? self::install_defaults( $recipe, $pages, $planned ) : array() as $id ) {
			if ( in_array( $id, $waiting, true ) ) {
				$steps[] = self::step( 'defaults', 'leitvia/trash-content', 'package', array( 'post' => $id ) );
				continue;
			}
			$step = $call(
				'defaults',
				'leitvia/trash-content',
				array(
					'post'    => $id,
					'package' => $defaults,
				)
			);
			if ( ! empty( $step['package'] ) && get_post_field( 'post_title', (int) $step['package'], 'raw' ) === $defaults ) {
				wp_update_post(
					wp_slash(
						array(
							'ID'         => (int) $step['package'],
							'post_title' => __( 'WordPress sample content to the trash', 'leitvia-studio' ),
						)
					)
				);
			}
		}
		if ( $dry ) {
			/**
			 * Filters the steps of a dry run of a recipe (leitvia/apply-recipe with dryRun) before the report. An add-on
			 * adds what its own steps would do, in the shape of the other steps with the status new, replace, exists,
			 * package or waiting, and writes nothing. Add-ons that do not use this filter add nothing to a dry run.
			 *
			 * @param list<array<string, mixed>> $steps  Steps so far.
			 * @param string                     $name   Registry name of the recipe.
			 * @param array<string, mixed>       $recipe Recipe.
			 * @param string                     $key    Package key of the run.
			 * @param array<string, int>         $pages  Page IDs by recipe slug, 0 for a page that is not on the site yet.
			 * @param array<string, mixed>       $sel    Selection: parts, pages, buildingBlocks, contentModel and dryRun.
			 */
			$steps = (array) apply_filters( 'leitvia_studio_recipe_plan_steps', $steps, $name, $recipe, $key, $pages, $sel );
		} else {
			// A person's run applies what collected so far, so add-on steps find pages, samples and the model live.
			$settle();
			foreach ( self::$settled ? (array) $recipe['pages'] : array() as $page ) {
				$slug = (string) $page['slug'];
				if ( isset( $pages[ $slug ] ) && ! $pages[ $slug ] ) {
					$pages[ $slug ] = self::find( $page, (int) ( $pages[ (string) ( $page['parent'] ?? '' ) ] ?? 0 ) );
				}
			}
			/**
			 * Filters the steps of a recipe run before the report. An add-on adds the steps of its own recipes here, each
			 * written through an ability or Pipeline::run() with the package key, in the shape of the other steps (step,
			 * ability, status, target, code, package), and skips those whose part is not in the selection. In a person's
			 * run what collected before is applied already, and what the add-on collects is applied after the filter.
			 *
			 * @param list<array<string, mixed>> $steps  Steps so far.
			 * @param string                     $name   Registry name of the recipe.
			 * @param array<string, mixed>       $recipe Recipe.
			 * @param string                     $key    Package key of the run.
			 * @param array<string, int>         $pages  Page IDs by recipe slug, 0 for a page that is not on the site yet.
			 * @param array<string, mixed>       $sel    Selection: parts, pages, buildingBlocks, contentModel and dryRun.
			 */
			$steps = (array) apply_filters( 'leitvia_studio_recipe_steps', $steps, $name, $recipe, $key, $pages, $sel );
			$settle();
		}
		$steps = array_map( static fn( $step ): array => (array) $step + array( 'part' => self::part_of( (array) $step ) ), $steps );
		// A page that went live with the package of a settled run gets its ID in its step, found by its slug above: the
		// setup assistant and the done dialog link it from there.
		foreach ( $dry ? array() : $steps as $index => $step ) {
			$slug = (string) ( $step['target']['slug'] ?? '' );
			if ( 'pages' === ( $step['step'] ?? '' ) && 'live' === ( $step['status'] ?? '' ) && empty( $step['target']['post'] ) && ! empty( $pages[ $slug ] ) ) {
				$steps[ $index ]['target']['post'] = (int) $pages[ $slug ];
			}
		}
		// The package of the run, without the proposal of the defaults, which waits apart.
		$ids = array_filter( array_column( wp_list_filter( $steps, array( 'step' => 'defaults' ), 'NOT' ), 'package' ) );
		// The Inbox shows the post title of a package, which is the key: recipe-leitvia-shop says little to a person. A key from the caller stays.
		$label = (string) ( leitvia_studio()->registry( 'recipes' )->get( $name )['label'] ?? $name );
		foreach ( $dry || ! str_starts_with( $key, 'recipe-' ) ? array() : array_unique( array_merge( $ids, array( Packages::find( $key ) ) ) ) as $id ) {
			if ( $id && get_post_field( 'post_title', (int) $id, 'raw' ) === $key ) {
				wp_update_post(
					wp_slash(
						array(
							'ID'         => (int) $id,
							/* translators: %s: name of the recipe, such as "Shop" */
							'post_title' => sprintf( __( 'Recipe %s', 'leitvia-studio' ), $label ),
						)
					)
				);
			}
		}
		// A settled run lists the packages it applied at once (each rolls back in the Inbox) and those applied in part.
		$out = array(
			'recipe'  => $name,
			'package' => $dry ? 0 : ( $ids && ! self::settles( $key ) ? (int) max( $ids ) : Packages::find( $key ) ),
			'steps'   => $steps,
		) + self::outcome();
		if ( $dry ) {
			$out['dryRun']   = true;
			$out['replaces'] = array_values( array_unique( array_filter( array_column( wp_list_filter( $steps, array( 'status' => 'replace' ) ), 'part' ) ) ) );
		} else {
			// The end state in one field: nothing waits in a package and no step waits or was rejected. With package 0
			// and complete false another run changes nothing; a person has to act on the steps that wait or were rejected.
			$out['complete'] = 0 === (int) $out['package'] && ! array_filter( $steps, static fn( array $step ): bool => in_array( $step['status'] ?? '', array( 'waiting', 'rejected' ), true ) );
			// Where the site starts now: its address, and the editor of the static front page ('' while it shows posts).
			$front          = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
			$out['front']   = array(
				'url'  => home_url( '/' ),
				'edit' => $front ? (string) get_edit_post_link( $front, 'raw' ) : '',
			);
			$out['run']     = self::$running;
			$out['created'] = self::created( $steps );
		}
		return $out;
	}

	/**
	 * What a run created and is on the site now, once each: post, title, url (only while public) and edit. Pages of a
	 * settled run carry their ID in the step (see apply()).
	 *
	 * @param list<array<string, mixed>> $steps Steps of the run.
	 * @return list<array{post: int, title: string, url: string, edit: string}>
	 */
	private static function created( array $steps ): array {
		$out = array();
		foreach ( $steps as $step ) {
			$id   = in_array( $step['status'] ?? '', array( 'live', 'draft' ), true ) ? (int) ( $step['target']['post'] ?? 0 ) : 0;
			$post = $id && ! isset( $out[ $id ] ) ? get_post( $id ) : null;
			if ( ! $post || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$type       = get_post_type_object( $post->post_type );
			$out[ $id ] = array(
				'post'  => $id,
				'title' => html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'url'   => 'publish' === $post->post_status && $type && $type->public ? (string) get_permalink( $post ) : '',
				'edit'  => (string) get_edit_post_link( $id, 'raw' ),
			);
		}
		return array_values( $out );
	}

	/**
	 * Whether the site is still as WordPress installed it: the theme Leitvia itself (no child or other theme), no static
	 * front page, no published page or post of its own (the sample page and Hello world of the install do not count) and
	 * no global styles of the user. The Recipes screen then ticks every part of a recipe, else only the content, so
	 * design, header, footer, navigation and front page of a running site stay.
	 */
	public static function fresh_site(): bool {
		if ( 'leitvia' !== get_stylesheet() || ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) ) ) {
			return false;
		}
		// At most one page and one post are samples of the install, so two of each are enough to find one of the site's own.
		$posts = get_posts(
			array(
				'post_type'   => array( 'page', 'post' ),
				'post_status' => 'publish',
				'numberposts' => 3,
			)
		);
		foreach ( $posts as $post ) {
			if ( ! self::install_sample( $post ) ) {
				return false;
			}
		}
		// A wp_global_styles post exists once the Site Editor was opened; only styles or settings in it count.
		$user = \WP_Theme_JSON_Resolver::get_user_data()->get_raw_data();
		return ! array_filter( array_diff_key( $user, array_flip( array( 'version', 'isGlobalStylesUserThemeJSON' ) ) ) );
	}

	/**
	 * The selection of a run from the input of apply-recipe: parts (PARTS, all by default), pages (slugs of the recipe,
	 * all by default), buildingBlocks (names the recipe lists, all by default), dryRun, and contentModel: whether the
	 * content model file of the recipe is written, only while no subset of building blocks was asked for.
	 *
	 * @param array<string, mixed> $input  Input with parts, pages, buildingBlocks and dryRun, each optional.
	 * @param array<string, mixed> $recipe Recipe.
	 * @return array{parts: list<string>, pages: list<string>, buildingBlocks: list<string>, contentModel: bool, dryRun: bool}
	 */
	public static function selection( array $input, array $recipe ): array {
		$pages  = array_map( 'strval', array_column( (array) $recipe['pages'], 'slug' ) );
		$blocks = array_values( array_map( 'strval', (array) ( $recipe['buildingBlocks'] ?? array() ) ) );
		return array(
			'parts'          => isset( $input['parts'] ) ? array_values( array_intersect( self::PARTS, (array) $input['parts'] ) ) : self::PARTS,
			'pages'          => isset( $input['pages'] ) ? array_values( array_intersect( $pages, (array) $input['pages'] ) ) : $pages,
			'buildingBlocks' => isset( $input['buildingBlocks'] ) ? array_values( array_intersect( $blocks, (array) $input['buildingBlocks'] ) ) : $blocks,
			'contentModel'   => ! isset( $input['buildingBlocks'] ) || ! $blocks,
			'dryRun'         => ! empty( $input['dryRun'] ),
		);
	}

	/**
	 * Part of a step of the report, '' for a step of an add-on that names none.
	 *
	 * @param array<string, mixed> $step Step.
	 */
	private static function part_of( array $step ): string {
		$step_name = (string) ( $step['step'] ?? '' );
		if ( 'templateParts' === $step_name ) {
			return (string) ( $step['target']['part'] ?? '' );
		}
		return self::STEP_PARTS[ $step_name ] ?? '';
	}

	/**
	 * Whether a token set with this title exists, the one a run of the recipe created.
	 *
	 * @param string $title Title of the recipe.
	 */
	private static function token_set_exists( string $title ): bool {
		return (bool) get_posts(
			array(
				'post_type'   => Token_Sets::POST_TYPE,
				'post_status' => 'any',
				'title'       => $title,
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);
	}

	/**
	 * Links to pages by slug, label and url each: a recipe page by its title, at its address or, while it is not on the
	 * site yet but comes in this run, at the address its slug gives it; a recipe page that is neither on the site nor
	 * coming is left out. Another slug links to the published page of the site with that path, such as the shop page of
	 * WooCommerce, and is left out without one.
	 *
	 * @param string[]             $slugs  Page slugs in order.
	 * @param array<string, mixed> $recipe Recipe.
	 * @param array<string, int>   $pages  Page IDs by recipe slug, 0 for a page that is not on the site yet; a slug
	 *                                     missing here is looked up.
	 * @param string[]             $coming Slugs of recipe pages this run creates or that wait in its package.
	 * @return list<array{label: string, url: string}>
	 */
	private static function links( array $slugs, array $recipe, array $pages, array $coming ): array {
		$items  = array();
		$titles = array_column( (array) $recipe['pages'], 'title', 'slug' );
		$byslug = array_column( (array) $recipe['pages'], null, 'slug' );
		foreach ( $slugs as $slug ) {
			$slug = (string) $slug;
			if ( isset( $titles[ $slug ] ) ) {
				$id = $pages[ $slug ] ?? self::find( (array) $byslug[ $slug ], 0 );
				if ( ! $id && ! in_array( $slug, $coming, true ) ) {
					continue;
				}
				// The ID only decides whether the page is linked; the address stays as before, so a second run writes
				// the same part and reports it unchanged.
				$items[] = array(
					'label' => (string) $titles[ $slug ],
					'url'   => ! empty( $pages[ $slug ] ) ? (string) get_permalink( $pages[ $slug ] ) : home_url( '/' . $slug . '/' ),
				);
				continue;
			}
			$post = get_page_by_path( $slug );
			if ( $post && 'publish' === $post->post_status ) {
				$items[] = array(
					'label' => get_the_title( $post ),
					'url'   => (string) get_permalink( $post ),
				);
			}
		}
		return $items;
	}

	/**
	 * Markup of a template part pattern without its sample links: every navigation link without an address (or to "#",
	 * as the theme wrote them before 1.2.59) is dropped, the first navigation gets the links instead, and a navigation
	 * left without links is dropped, since core would fill it with every page. '' when the pattern has no such link, so
	 * the part is written from the pattern itself.
	 *
	 * @param string                                  $pattern Pattern name.
	 * @param list<array{label: string, url: string}> $links   Links for the first navigation.
	 */
	private static function linked_part( string $pattern, array $links ): string {
		$content = Block_Edit::pattern_content( $pattern );
		if ( ! preg_match( '/<!-- wp:navigation-link \{(?:(?!"url":)[^\n])*? \/-->|"url":"#"/', $content ) ) {
			return '';
		}
		$markup = '';
		foreach ( parse_blocks( $content ) as $block ) {
			$markup .= self::replace_links( $block, $links );
		}
		return $markup;
	}

	/**
	 * Markup of a parsed block with its sample navigation links replaced, see linked_part(); '' to drop it. Inner
	 * blocks are serialized into the inner content of their parent.
	 *
	 * @param array{blockName: string|null, attrs: array<string, mixed>, innerBlocks: array<int, mixed>, innerHTML: string, innerContent: array<int, string|null>} $block Parsed block.
	 * @param list<array{label: string, url: string}>                                                                                                              $links Links for the first navigation; emptied once it got them.
	 */
	private static function replace_links( array $block, array &$links ): string {
		if ( 'core/navigation' === $block['blockName'] ) {
			$kept = array_filter( $block['innerBlocks'], static fn( $inner ): bool => is_array( $inner ) && ! ( 'core/navigation-link' === $inner['blockName'] && in_array( $inner['attrs']['url'] ?? '', array( '', '#' ), true ) ) );
			// Links within the page, such as the Cookie settings link of the footers (#leitvia-consent), stay last.
			$own  = array_filter( $kept, static fn( array $inner ): bool => str_starts_with( (string) ( $inner['attrs']['url'] ?? '' ), '#' ) );
			$kept = array_map( 'serialize_block', array_diff_key( $kept, $own ) );
			foreach ( $links as $link ) {
				$kept[] = '<!-- wp:navigation-link ' . serialize_block_attributes(
					array(
						'label' => $link['label'],
						'url'   => $link['url'],
						'kind'  => 'custom',
					)
				) . ' /-->';
			}
			$kept  = array_merge( $kept, array_map( 'serialize_block', $own ) );
			$links = array();
			if ( ! $kept ) {
				return '';
			}
			$block['innerContent'] = array( "\n" . implode( "\n", $kept ) . "\n" );
		} else {
			$next = 0;
			foreach ( $block['innerContent'] as $index => $chunk ) {
				if ( null === $chunk ) {
					$block['innerContent'][ $index ] = self::replace_links( $block['innerBlocks'][ $next++ ], $links );
				}
			}
		}
		$block['innerBlocks'] = array();
		return serialize_block( $block );
	}

	/**
	 * Records what a step of the variation, a template part or the navigation wrote: the post and its hash when it is on
	 * the site (live, unchanged), the package and operation when it waits.
	 *
	 * @param string               $name Part: variation, navigation or part:<name>.
	 * @param array<string, mixed> $step Step of the run.
	 */
	private static function remember( string $name, array $step ): void {
		$post   = (int) ( $step['target']['post'] ?? 0 );
		$record = null;
		if ( in_array( $step['status'], array( 'live', 'unchanged' ), true ) && $post ) {
			$record = array(
				'post' => $post,
				'hash' => Hashes::document( $post ),
			);
		} elseif ( 'package' === $step['status'] && $step['package'] ) {
			$part = str_starts_with( $name, 'part:' ) ? substr( $name, 5 ) : null;
			foreach ( Packages::operations( (int) $step['package'] ) as $op ) {
				if ( $op['ability'] === $step['ability'] && ( null === $part || ( $op['state']['post_name'] ?? '' ) === $part ) ) {
					$record = array(
						'package' => (int) $step['package'],
						'op'      => (int) $op['id'],
					);
				}
			}
		}
		if ( $record ) {
			$writes          = (array) get_option( self::WRITES_OPTION, array() );
			$writes[ $name ] = $record;
			update_option( self::WRITES_OPTION, $writes, false );
		}
	}

	/**
	 * Whether a part changed after a recipe wrote it: its post now has another hash than the write left. A write that
	 * still waits in a package, or was never applied, counts as not written, so the run proposes it again.
	 *
	 * @param string $name Part: variation, navigation or part:<name>.
	 */
	private static function changed( string $name ): bool {
		[ $current, $hash ] = self::hashes( $name );
		return '' !== $current && $hash !== $current;
	}

	/**
	 * Plan of a dry run for a part a recipe writes whole: unchanged while it holds what a recipe wrote, else replace.
	 *
	 * @param string $name Part: variation, navigation or part:<name>.
	 */
	private static function planned( string $name ): string {
		[ $current, $hash ] = self::hashes( $name );
		return '' !== $current && $hash === $current ? 'unchanged' : 'replace';
	}

	/**
	 * Plan of a dry run for a part, see planned(); a part an override changes is replaced, since the run writes
	 * something else than the recipe wrote before.
	 *
	 * @param string               $name   Part: variation or part:<name>.
	 * @param array<string, mixed> $recipe Recipe with overrides, see overridden().
	 */
	private static function plan( string $name, array $recipe ): string {
		return in_array( $name, (array) ( $recipe['overridden'] ?? array() ), true ) ? 'replace' : self::planned( $name );
	}

	/**
	 * Hash of the post a recipe wrote for a part now and right after the write, '' each when there is none.
	 *
	 * @param string $name Part: variation, navigation or part:<name>.
	 * @return array{0: string, 1: string}
	 */
	private static function hashes( string $name ): array {
		$record = (array) ( ( (array) get_option( self::WRITES_OPTION, array() ) )[ $name ] ?? array() );
		if ( isset( $record['package'] ) ) {
			$entry  = array_column( Packages::operations( (int) $record['package'] ), null, 'id' )[ (int) $record['op'] ] ?? array();
			$record = (array) ( $entry['applied'] ?? array() );
		}
		return array( empty( $record['post'] ) ? '' : Hashes::document( (int) $record['post'] ), (string) ( $record['hash'] ?? '' ) );
	}

	/**
	 * Runs one ability and turns its answer into a step.
	 *
	 * @param string               $step    Step name.
	 * @param string               $ability Ability name.
	 * @param array<string, mixed> $input   Input without base_hash.
	 * @return array<string, mixed>
	 */
	public static function call( string $step, string $ability, array $input ): array {
		$target = self::target( $input );
		// wp_get_ability() alone would raise a notice for a missing ability.
		$handler = wp_has_ability( $ability ) ? wp_get_ability( $ability ) : null;
		if ( ! $handler ) {
			return self::step( $step, $ability, 'unavailable', $target, 'ability_missing' );
		}
		$result = $handler->execute( $input + array( 'base_hash' => '' ) );
		// A recipe replaces template parts, navigation, styles and model entries as a whole. On a target that exists it
		// repeats once with the hash the rejection reports, as the retry rule "once" lets an agent do.
		if ( is_wp_error( $result ) && 'leitvia_stale_hash' === $result->get_error_code() ) {
			$result = $handler->execute( array( 'base_hash' => (string) ( $result->get_error_data()['current_hash'] ?? '' ) ) + $input );
		}
		return self::result( $step, $ability, $result, $target );
	}

	/**
	 * Target of a step for the report: slug, part, variation and post of the input.
	 *
	 * @param array<string, mixed> $input Input of the ability.
	 * @return array<string, mixed>
	 */
	private static function target( array $input ): array {
		return array_intersect_key( $input, array_flip( array( 'slug', 'part', 'variation', 'post' ) ) );
	}

	/**
	 * A step from a pipeline result or rejection.
	 *
	 * @param string               $step    Step name.
	 * @param string               $ability Ability name.
	 * @param mixed                $result  Result of the ability.
	 * @param array<string, mixed> $target  Target for the report.
	 * @return array<string, mixed>
	 */
	public static function result( string $step, string $ability, $result, array $target ): array {
		if ( is_wp_error( $result ) ) {
			// The findings and the next ability of the rejection stay with the step, so the caller sees what to fix.
			$data = (array) $result->get_error_data();
			return self::step( $step, $ability, 'rejected', $target, (string) $result->get_error_code() ) + array( 'message' => $result->get_error_message() ) + array_filter(
				array(
					'findings'     => array_values( (array) ( $data['findings'] ?? array() ) ),
					'next_ability' => (string) ( $data['next_ability'] ?? '' ),
				)
			);
		}
		$result = (array) $result;
		return array( 'package' => (int) ( $result['package'] ?? 0 ) ) + self::step( $step, $ability, (string) ( $result['mode'] ?? 'live' ), (array) ( $result['target'] ?? array() ) + $target ) + array_intersect_key( $result, array( 'slug_changed' => true ) );
	}

	/**
	 * One step of the report.
	 *
	 * @param string               $step    Step name.
	 * @param string               $ability Ability name.
	 * @param string               $status  Status.
	 * @param array<string, mixed> $target  Target.
	 * @param string               $code    Reason or error code.
	 * @return array<string, mixed>
	 */
	public static function step( string $step, string $ability, string $status, array $target, string $code = '' ): array {
		return array(
			'step'    => $step,
			'ability' => $ability,
			'status'  => $status,
			'target'  => $target,
			'code'    => $code,
			'package' => 0,
		);
	}

	/**
	 * Whether a run would overwrite a value of the user: the current value is not empty and differs. A static front
	 * page is the user's only when show_on_front says page; the page for posts never counts, so it cannot block the
	 * front page.
	 *
	 * @param string $option Option name.
	 * @param string $value  Value the recipe sets; for a page option the ID or slug of a page.
	 */
	private static function overwrites( string $option, string $value ): bool {
		$current = (string) get_option( $option );
		switch ( $option ) {
			case 'page_for_posts':
				return false;
			case 'show_on_front':
				return 'page' === $current && (int) get_option( 'page_on_front' ) > 0 && $current !== $value;
			case 'page_on_front':
				return 'page' === get_option( 'show_on_front' ) && (int) $current > 0 && $current !== $value;
			default:
				return '' !== $current && '0' !== $current && $current !== $value;
		}
	}

	/**
	 * Plan of a dry run for the navigation: see planned() when a recipe wrote it, replace for a menu with content that
	 * no recipe wrote, else new.
	 */
	private static function navigation_plan(): string {
		if ( '' !== self::hashes( 'navigation' )[0] ) {
			return self::planned( 'navigation' );
		}
		foreach ( get_posts(
			array(
				'post_type'      => 'wp_navigation',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 20,
				'no_found_rows'  => true,
			)
		) as $menu ) {
			if ( '' !== trim( $menu->post_content ) ) {
				return 'replace';
			}
		}
		return 'new';
	}

	/**
	 * Sets one reading setting, page connection or data-saving option through the pipeline; page slugs become page IDs.
	 *
	 * @param string                   $option  Option name.
	 * @param string                   $value   Value, a page slug for the page options.
	 * @param array<string, int>       $pages   Page IDs by recipe slug, 0 when not created yet.
	 * @param string                   $key     Package key.
	 * @param bool                     $queued  Whether the open package already sets the option.
	 * @param array<string, bool>|null $planned Slugs of the pages a dry run would create, null for a run that writes.
	 * @return array<string, mixed>
	 */
	private static function option( string $option, string $value, array $pages, string $key, bool $queued, ?array $planned = null ): array {
		$target = array( 'option' => $option );
		$step   = in_array( $option, self::READING, true ) ? 'reading' : ( in_array( $option, self::CONNECT, true ) ? 'connect' : 'options' );
		if ( in_array( $option, array_merge( array( 'page_on_front', 'page_for_posts' ), self::CONNECT ), true ) ) {
			if ( ! empty( $pages[ $value ] ) ) {
				$value = (string) $pages[ $value ];
			} elseif ( isset( $planned[ $value ] ) ) {
				return self::step( $step, 'leitvia/apply-recipe', self::overwrites( $option, $value ) ? 'replace' : 'new', $target + array( 'page' => $value ) );
			} elseif ( in_array( 'page:' . $value, self::queued( $key ), true ) ) {
				// The page waits in the package: the stored value is its slug until applying the package sets its ID.
				$target['page'] = $value;
			} else {
				return self::step( $step, 'leitvia/apply-recipe', 'waiting', $target, 'page_missing' );
			}
		}
		if ( $queued || (string) get_option( $option ) === $value ) {
			return self::step( $step, 'leitvia/apply-recipe', $queued ? 'package' : 'exists', $target );
		}
		if ( null !== $planned ) {
			return self::step( $step, 'leitvia/apply-recipe', self::overwrites( $option, $value ) ? 'replace' : 'new', $target );
		}
		$op = new Operation( 'leitvia/apply-recipe', 'structure', $target, Hashes::of( (string) wp_json_encode( get_option( $option ) ) ), static fn(): array => array( 'value' => $value ), array(), $key );
		return self::result( $step, 'leitvia/apply-recipe', Pipeline::run( $op ), $target );
	}

	/**
	 * The section with the company data in its texts, see Placeholders.
	 *
	 * @param array<string, mixed>  $section Section with pattern and edits.
	 * @param array<string, string> $values  Values, see Placeholders::values().
	 * @param array<string, string> $labels  Labels, see Placeholders::labels().
	 * @return array<string, mixed>
	 */
	private static function filled( array $section, array $values, array $labels ): array {
		foreach ( (array) ( $section['edits'] ?? array() ) as $index => $edit ) {
			if ( isset( $edit['text'] ) ) {
				$section['edits'][ $index ]['text'] = Placeholders::fill( (string) $edit['text'], $values, false, $labels );
			}
		}
		return $section;
	}

	/**
	 * ID of an existing page of the recipe: the page of the same kind, else the one with the same slug and parent.
	 *
	 * @param array<string, mixed> $page      Recipe page.
	 * @param int                  $parent_id Parent page ID.
	 */
	public static function find( array $page, int $parent_id ): int {
		$statuses = array_values( array_diff( Scope::STATUSES, array( 'inherit' ) ) );
		// The privacy page of WordPress counts, a draft too: it is linked, not copied. Only the draft every install brings,
		// never edited, does not: the recipe writes its own page in its place and points the setting to it (connect).
		// get_post( 0 ) would return the global post.
		$privacy_id = (int) get_option( 'wp_page_for_privacy_policy' );
		$privacy    = 'privacy' === ( $page['kind'] ?? '' ) && $privacy_id > 0 ? get_post( $privacy_id ) : null;
		if ( $privacy && 'page' === $privacy->post_type && 'trash' !== $privacy->post_status && ! self::install_draft( $privacy ) ) {
			return $privacy->ID;
		}
		if ( isset( $page['kind'] ) ) {
			$ids = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => $statuses,
					'meta_key'       => '_leitvia_page_kind', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One indexed lookup per recipe page.
					'meta_value'     => (string) $page['kind'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Same.
					'fields'         => 'ids',
					'posts_per_page' => 1,
					'no_found_rows'  => true,
				)
			);
			if ( $ids ) {
				return (int) $ids[0];
			}
		}
		$path = ( $parent_id ? get_page_uri( $parent_id ) . '/' : '' ) . $page['slug'];
		$post = get_page_by_path( $path );
		return $post && in_array( $post->post_status, $statuses, true ) ? $post->ID : 0;
	}

	/**
	 * Package key of the proposal to put the sample content of the WordPress install in the trash, see run().
	 *
	 * @param string $key Package key of the run.
	 */
	private static function defaults_key( string $key ): string {
		return substr( $key, 0, 55 ) . '-defaults';
	}

	/**
	 * Whether a post is the sample post or sample page of the WordPress install as core wrote it: its text equals the
	 * text of wp_install_defaults() in the language of the site (markup aside, which changed between versions), and it
	 * has no comment but the sample comment of core.
	 *
	 * @param \WP_Post $post Post Hello world or page Sample Page.
	 */
	private static function install_sample( \WP_Post $post ): bool {
		$text = static fn( string $html ): string => trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		// phpcs:disable WordPress.WP.I18n -- The texts core installs, in the language of the install (wp_install_defaults()).
		// shortcut: the texts of WordPress 6.x; a network with its own first_post or first_page keeps its samples.
		$texts = 'post' === $post->post_type
			? array( __( 'Welcome to WordPress. This is your first post. Edit or delete it, then start writing!' ) )
			: array(
				__( "This is an example page. It's different from a blog post because it will stay in one place and will show up in your site navigation (in most themes). Most people start with an About page that introduces them to potential site visitors. It might say something like this:" ),
				__( "Hi there! I'm a bike messenger by day, aspiring actor by night, and this is my website. I live in Los Angeles, have a great dog named Jack, and I like pi&#241;a coladas. (And gettin' caught in the rain.)" ),
				__( '...or something like this:' ),
				__( 'The XYZ Doohickey Company was founded in 1971, and has been providing quality doohickeys to the public ever since. Located in Gotham City, XYZ employs over 2,000 people and does all kinds of awesome things for the Gotham community.' ),
				sprintf( __( 'As a new WordPress user, you should go to <a href="%s">your dashboard</a> to delete this page and create new pages for your content. Have fun!' ), admin_url() ),
			);
		// phpcs:enable WordPress.WP.I18n
		if ( $text( $post->post_content ) !== $text( implode( ' ', $texts ) ) ) {
			return false;
		}
		$comments = get_comments(
			array(
				'post_id' => $post->ID,
				'status'  => array( 'approve', 'hold', 'spam', 'trash' ),
				'number'  => 2,
			)
		);
		return ! $comments || ( 1 === count( $comments ) && 'wapuu@wordpress.example' === $comments[0]->comment_author_email );
	}

	/**
	 * IDs of the sample content of the WordPress install that a recipe run proposes for the trash, each only as core
	 * created it and never saved since (post_modified equals post_date, text and comments see install_sample()): the
	 * post Hello world, the Sample Page, and the privacy policy draft (install_draft()) once the privacy page of the recipe is on the site, or planned in a dry run, and
	 * the setting no longer points to the draft. A page a setting uses stays; a site without trash keeps everything.
	 *
	 * @param array<string, mixed>     $recipe  Recipe.
	 * @param array<string, int>       $pages   Page IDs by recipe slug, 0 when not created yet.
	 * @param array<string, bool>|null $planned Slugs of the pages a dry run would create.
	 * @return list<int>
	 */
	private static function install_defaults( array $recipe, array $pages, ?array $planned ): array {
		if ( ! EMPTY_TRASH_DAYS ) {
			return array();
		}
		$find  = static fn( string $type, string $status, array $slugs ): array => get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => $status,
				'post_name__in'  => array_values( array_unique( $slugs ) ),
				'posts_per_page' => 5,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		$posts = array_merge(
			// phpcs:disable WordPress.WP.I18n -- The slugs core gave the samples in the language of the install.
			$find( 'post', 'publish', array( 'hello-world', sanitize_title( _x( 'hello-world', 'Default post slug' ) ) ) ),
			$find( 'page', 'publish', array( 'sample-page', __( 'sample-page' ) ) )
			// phpcs:enable WordPress.WP.I18n
		);
		$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
		foreach ( (array) ( $recipe['pages'] ?? array() ) as $page ) {
			$slug = (string) ( $page['slug'] ?? '' );
			if ( 'privacy' !== ( $page['kind'] ?? '' ) || ( empty( $pages[ $slug ] ) && ! isset( $planned[ $slug ] ) ) ) {
				continue;
			}
			// While the setting points to the draft, trash-content refuses it; the run after the setting changed proposes it.
			foreach ( $find( 'page', 'draft', array( 'privacy-policy', translate( 'privacy-policy' ) ) ) as $draft ) { // phpcs:ignore WordPress.WP.I18n -- The slug core gave the draft.
				if ( self::install_draft( $draft ) && ( $draft->ID !== $privacy || isset( $planned[ $slug ] ) ) ) {
					$posts[] = $draft;
				}
			}
		}
		$used = array_map( 'intval', array( get_option( 'page_on_front' ), get_option( 'page_for_posts' ) ) );
		$ids  = array();
		foreach ( $posts as $post ) {
			// The privacy policy draft is checked by install_draft(), the published samples by their text.
			$sample = 'draft' === $post->post_status || self::install_sample( $post );
			if ( $sample && $post->post_modified_gmt === $post->post_date_gmt && ! in_array( $post->ID, $used, true ) ) {
				$ids[] = $post->ID;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Whether a page is the privacy policy draft of the WordPress install as it came: a draft under the slug core gives
	 * it, never saved again and without a page kind of Leitvia.
	 *
	 * @param \WP_Post $post Page.
	 */
	public static function install_draft( \WP_Post $post ): bool {
		return 'draft' === $post->post_status
			&& in_array( $post->post_name, array( 'privacy-policy', translate( 'privacy-policy' ) ), true ) // phpcs:ignore WordPress.WP.I18n -- The slug core gave the draft in the language of the install.
			&& $post->post_modified === $post->post_date
			&& '' === (string) get_post_meta( $post->ID, '_leitvia_page_kind', true );
	}

	/**
	 * What waits in the open package with this key: page:<slug> for pages, option:<name> for settings.
	 *
	 * @param string $key Package key.
	 * @return list<string>
	 */
	private static function queued( string $key ): array {
		$id = Packages::find( $key );
		return array_map(
			static fn( array $op ): string => isset( $op['target']['option'] ) ? 'option:' . $op['target']['option'] : 'page:' . ( $op['state']['post_name'] ?? '' ),
			$id ? Packages::operations( $id ) : array()
		);
	}

	/**
	 * A JSON file next to the recipe, never outside its folder.
	 *
	 * @param string $dir  Recipe folder.
	 * @param string $path Relative path.
	 * @return array<mixed>
	 */
	public static function file( string $dir, string $path ): array {
		$file = realpath( $dir . '/' . $path );
		$root = realpath( $dir );
		if ( ! $file || ! $root || ! str_starts_with( $file, trailingslashit( $root ) ) ) {
			return array();
		}
		return (array) json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local recipe file.
	}
}
