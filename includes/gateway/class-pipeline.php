<?php
/**
 * The one path for every write of an agent.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Gateway;

use LeitviaStudio\Gateway\Abilities\Commerce;
use LeitviaStudio\Gateway\Abilities\Content;
use LeitviaStudio\Model\Languages;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;
use LeitviaStudio\Settings\Registry;
use LeitviaStudio\Tokens\Compiler;
use LeitviaStudio\Tokens\Token_Sets;

defined( 'ABSPATH' ) || exit;

/**
 * Runs an operation through identity, scope, base hash, content safety, autonomy and checks, then writes it live, as
 * a draft or as a change package, with snapshot and audit entry. Every rejection comes from here with its data, see
 * Rejection.
 */
final class Pipeline {

	/**
	 * Post fields an operation reads and writes. comment_status takes open or closed only.
	 */
	public const POST_FIELDS = array( 'post_type', 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_name', 'post_parent', 'menu_order', 'comment_status' );

	/**
	 * Further fields an operation may set on a new post only: the MIME type and file of an attachment, meta (for
	 * example the template or lab metadata), terms (the theme and area of a template part in tax_input, terms of a
	 * content type in terms), the date, the author and the translations of Polylang (Model\Languages). A failed create
	 * deletes the post, so nothing of them needs restoring.
	 */
	public const CREATE_FIELDS = array( 'post_mime_type', 'file', 'meta_input', 'tax_input', 'terms', 'rows', 'post_date', 'post_author', 'translations', 'import_id' );

	/**
	 * Meta keys per post type that belong to the state of an existing post, under meta_input: hashed, snapshotted,
	 * written and rolled back like the post fields. The DTCG document is the content of a token set.
	 */
	public const META = array(
		'attachment'     => array( '_wp_attachment_image_alt', Content::AI_META, \LeitviaStudio\Media_Focal::META ),
		'leitvia_tokens' => array( Token_Sets::META ),
		// The own status of a Lab pattern, for set-pattern-status; approved stays a person's (see process()).
		'wp_block'       => array( '_leitvia_lab_status' ),
	);

	/**
	 * Term fields of the state of a term; TERM_META adds meta keys per taxonomy (the image of a product category).
	 */
	public const TERM_FIELDS = array( 'name', 'slug', 'description', 'parent' );

	public const TERM_META = array( 'product_cat' => array( 'thumbnail_id' ) );

	/**
	 * Meta keys of the state of a term of a taxonomy: TERM_META, what add-ons add and the SEO title and description of
	 * the active SEO plugin (Abilities\Seo::term_keys()).
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return list<string>
	 */
	public static function term_meta( string $taxonomy ): array {
		/**
		 * Filters the term meta keys that belong to the state of a term, by taxonomy, so writes through the pipeline set
		 * them, rollbacks restore them and hashes cover them. For example an icon of the terms of an add-on:
		 * $keys['my_addon_line'][] = 'my_addon_icon'.
		 *
		 * @param array<string, list<string>> $keys Meta keys by taxonomy.
		 */
		$keys = (array) apply_filters( 'leitvia_studio_term_meta', self::TERM_META );
		return array_values( array_unique( array_filter( array_map( 'strval', array_merge( (array) ( $keys[ $taxonomy ] ?? array() ), Abilities\Seo::term_keys() ) ) ) ) );
	}

	/**
	 * Options an operation may target: the organization data of the site, the reading settings, the pages a recipe
	 * connects and the options a recipe may turn off (see schemas/recipe.schema.json). Every option counts as
	 * organization data. The site settings of the content model are open as well, see model_setting(), and the options
	 * of add-ons, see addon_options(). The SEO texts of archives (Abilities\Seo::ARCHIVE_OPTION), those of terms in
	 * Yoast SEO (Abilities\Seo::YOAST_TERMS) and the details of the single post (Abilities\Setup::POST_DETAILS_OPTION)
	 * count as well.
	 */
	public const OPTIONS = array( 'blogname', 'blogdescription', 'date_format', 'time_format', 'site_logo', 'site_icon', 'show_on_front', 'page_on_front', 'page_for_posts', 'leitvia_studio_settings', 'default_pingback_flag', 'default_ping_status', 'default_comment_status', 'show_avatars', 'wp_page_for_privacy_policy', 'permalink_structure', 'category_base', 'tag_base', 'woocommerce_terms_page_id', 'woocommerce_feature_order_attribution_enabled', 'woocommerce_allow_tracking', 'woocommerce_show_marketplace_suggestions', 'woocommerce_feature_remote_logging_enabled', Abilities\Seo::ARCHIVE_OPTION, Abilities\Seo::YOAST_TERMS, Abilities\Setup::POST_DETAILS_OPTION );

	/**
	 * Core options that stay closed to add-ons, see protected_option().
	 */
	private const PROTECTED_OPTIONS = array( 'siteurl', 'home', 'active_plugins', 'active_sitewide_plugins', 'recently_activated', 'uninstall_plugins', 'users_can_register', 'default_role', 'admin_email', 'new_admin_email', 'adminhash', 'template', 'stylesheet', 'current_theme', 'allowedthemes', 'cron', 'secret_key', 'auth_key', 'auth_salt', 'secure_auth_key', 'secure_auth_salt', 'logged_in_key', 'logged_in_salt', 'nonce_key', 'nonce_salt', 'upload_path', 'upload_url_path', 'uploads_use_yearmonth_folders', 'permalink_structure', 'rewrite_rules', 'db_version', 'initial_db_version', 'wp_user_roles', 'mailserver_login', 'mailserver_pass', 'mailserver_url', 'fileupload_url', 'site_admins', 'registration', 'dashboard_widget_options', 'wp_force_deactivated_plugins' );

	/**
	 * Option of the content model. Model::save() validates and stores it, and like the Model screen it needs
	 * manage_options; it is no organization data.
	 */
	public const MODEL_OPTION = Model::OPTION;

	/**
	 * Post types whose content is theme.json data, not block markup: the block checks do not apply, the content must
	 * be a JSON object and holds no custom CSS unless the user may edit CSS.
	 */
	public const JSON_TYPES = array( 'wp_global_styles' );

	/**
	 * Characters of markup in the place of a rejection, see unsafe().
	 */
	private const EXCERPT_LENGTH = 80;

	/**
	 * Statuses visitors see.
	 */
	private const PUBLIC_STATUSES = array( 'publish', 'future' );

	/**
	 * Post types without a useful draft: core renders only published template parts and navigation menus, a draft
	 * template would replace the one of the theme all the same, and no ability publishes a draft. Under the level draft
	 * a new one waits in a package instead.
	 */
	private const NO_DRAFT = array( 'wp_template', 'wp_template_part', 'wp_navigation' );

	/**
	 * Whether a probe runs, see probe(): the steps up to the mode, without writing.
	 *
	 * @var bool
	 */
	private static bool $probe = false;

	/**
	 * Steps 1 to 7 of an operation without the write: the rejection the operation would get, else its result as the
	 * write would start it (mode, level, kinds, findings). No rate limit of writes (the caller counts as a read), no
	 * audit entry, no package, nothing written. A dry run that runs every check of the real write, see Import.
	 *
	 * @param Operation $op Operation.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function probe( Operation $op ) {
		self::$probe = true;
		try {
			return self::process( $op, 0, false );
		} finally {
			self::$probe = false;
		}
	}

	/**
	 * Runs an operation and writes its audit entry. Fires leitvia_studio_gateway_executed after a write or a package.
	 *
	 * A replay (package > 0) writes a stored operation of that package live: no rate limit (the call that applies the
	 * package counted) and no autonomy lock (whoever applies decided), except that an agent never replays a target of
	 * Autonomy::person_decides(); checks and capabilities apply as always. A
	 * rollback replay writes a snapshot back: content safety and checks are skipped because the state existed before,
	 * and the target key delete removes a post the package created.
	 *
	 * @param Operation $op       Operation.
	 * @param int       $package  Change package the operation is replayed from, 0 for a new operation.
	 * @param bool      $rollback Whether the replay restores a snapshot.
	 * @return array<string, mixed>|\WP_Error Result with mode (live, draft, package, unchanged), level, kinds, target, hash,
	 *                                        package, snapshot and the warnings in findings; or a rejection.
	 */
	public static function run( Operation $op, int $package = 0, bool $rollback = false ) {
		// A dry run of a recipe reports only; a step or an add-on that writes anyway is stopped here.
		if ( Recipes::dry() ) {
			return Rejection::make( 'leitvia_dry_run', __( 'A dry run writes nothing. Run the recipe without dryRun to write.', 'leitvia-studio' ), 409, 'dry_run', self::target( $op ), '', 'never' );
		}
		// The check after the write counts only contrast failures this write brings.
		Verify::remember();
		$result = self::process( $op, $package, $rollback );
		$error  = is_wp_error( $result );
		$code   = $error ? (string) $result->get_error_code() : '';
		Store::audit(
			array(
				'ability'     => $op->ability,
				'result'      => 'leitvia_execution_failed' === $code ? 'failed' : ( $error ? 'rejected' : 'ok' ),
				'code'        => $code,
				'object_type' => match ( true ) {
					'' !== $op->option() => 'option',
					isset( $op->target['term'] ) => 'term',
					$op->attribute() > 0 => 'attribute',
					$op->review() > 0    => 'review',
					default              => (string) ( get_post_type( $op->post_id() ) ? get_post_type( $op->post_id() ) : ( $op->target['post_type'] ?? '' ) ),
				},
				'object_id'   => $error ? max( $op->post_id(), $op->term(), $op->attribute(), $op->review() ) : (int) ( $result['target']['post'] ?? $result['target']['term'] ?? $result['target']['attribute'] ?? $result['target']['review'] ?? 0 ),
				'package_id'  => $error ? 0 : (int) $result['package'],
				'details'     => ( $error ? array() : array_intersect_key( $result, array_flip( array( 'mode', 'level', 'kinds', 'snapshot' ) ) ) + array_intersect_key( $op->target, array( 'option' => true ) ) ) + ( Abilities::batching() ? array( 'batched' => true ) : array() ),
			)
		);
		if ( ! $error ) {
			/**
			 * Fires after an operation was written live, as a draft or as a change package.
			 *
			 * @param Operation            $op     Operation.
			 * @param array<string, mixed> $result Result of Pipeline::run().
			 */
			do_action( 'leitvia_studio_gateway_executed', $op, $result );
		}
		return $result;
	}

	/**
	 * Hash of the current state of the target, '' when there is none.
	 *
	 * @param Operation $op      Operation.
	 * @param int|null  $post_id Post to hash instead of the target, for a post the operation created.
	 */
	public static function hash( Operation $op, ?int $post_id = null ): string {
		if ( '' !== $op->option() ) {
			return Hashes::of( (string) wp_json_encode( get_option( $op->option() ) ) );
		}
		if ( isset( $op->target['term'] ) ) {
			return Hashes::term( $post_id ?? $op->term() );
		}
		if ( isset( $op->target['attribute'] ) ) {
			return Commerce::attribute_hash( $op->attribute() );
		}
		if ( isset( $op->target['review'] ) ) {
			return Commerce::review_hash( $op->review() );
		}
		return Hashes::document( $post_id ?? $op->post_id() );
	}

	/**
	 * Whether a stored hash matches the current state of the target, see hash(); for a post a hash in the format before
	 * the template joined the state matches as well, unless the operation writes another template (Hashes::matches()). For
	 * an option a hash from before Studio 1.3.70 matches as well: it took an integer value as int from the cache after the
	 * write (absint of page_on_front), the database gives it back as a string. For a term a hash without the slug, from
	 * before Studio 1.3.75, matches as well; process() refuses it for a write that changes the slug.
	 *
	 * @param Operation   $op       Operation.
	 * @param string      $stored   Stored hash.
	 * @param string|null $template Template the operation writes, null when it writes none.
	 */
	public static function matches( Operation $op, string $stored, ?string $template = null ): bool {
		if ( $op->no_post() ) {
			$current = self::hash( $op );
			if ( '' === $current || hash_equals( $current, $stored ) ) {
				return '' !== $current;
			}
			if ( isset( $op->target['term'] ) ) {
				return hash_equals( Hashes::term( $op->term(), false ), $stored );
			}
			$value = '' !== $op->option() ? get_option( $op->option() ) : null;
			return is_string( $value ) && (string) (int) $value === $value && hash_equals( Hashes::of( (string) wp_json_encode( (int) $value ) ), $stored );
		}
		return Hashes::matches( $stored, $op->post_id(), $template );
	}

	/**
	 * Steps 1 to 3 of the pipeline, then decide().
	 *
	 * @param Operation $op       Operation.
	 * @param int       $package  Package of a replay, 0 for none.
	 * @param bool      $rollback Whether the replay restores a snapshot.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function process( Operation $op, int $package, bool $rollback ) {
		$target = self::target( $op );
		// 1. Identity: a real user with the capability, never user 0; rate limit.
		if ( ! Abilities::can_use() ) {
			return Rejection::make( 'leitvia_forbidden', __( 'Sign in as a user who may edit content.', 'leitvia-studio' ), 403, 'identity', $target, '', 'never' );
		}
		$limited = $package || self::$probe ? null : Abilities::rate_limit( get_current_user_id() );
		if ( $limited ) {
			return $limited;
		}
		// 2. Scope and the capability for this target.
		$before = self::before( $op, $package );
		if ( is_wp_error( $before ) ) {
			return $before;
		}
		// 3. Base hash.
		$current = $op->creates() ? '' : self::hash( $op );
		$stale   = static fn(): \WP_Error => Rejection::make(
			'leitvia_stale_hash',
			'' === $current
				? __( 'The target changed since it was read. Read it again and repeat the change on the current state.', 'leitvia-studio' )
				/* translators: %s: current hash of the target */
				: sprintf( __( 'The target changed since it was read. Read it again and repeat the change on the current state with base_hash %s.', 'leitvia-studio' ), $current ),
			409,
			'stale_hash',
			$target,
			'' !== $op->option() ? '' : 'leitvia/get-page-outline',
			'once',
			array( 'current_hash' => $current )
		);
		if ( ! $op->creates() && ! $op->creates_term() && ! self::matches( $op, $op->base_hash ) ) {
			return $stale();
		}
		// A base hash of the format before Studio 1.3.31 cannot see the template, see Hashes::matches().
		$legacy = ! $op->creates() && ! hash_equals( $current, $op->base_hash );
		// An earlier operation of the same package on this target: the change builds on the state it leaves.
		$follows = $package ? array() : Packages::follows( $op );
		$before  = $follows ? (array) $follows['state'] : $before;
		$after   = self::after( $op, $before );
		if ( is_wp_error( $after ) ) {
			return $follows ? self::in_package( $after, $op->package ) : $after;
		}
		// An approval is a person's; a rollback may bring back the one a person gave.
		$lab = (string) ( $after['meta_input']['_leitvia_lab_status'] ?? '' );
		if ( ! $rollback && 'approved' === $lab && (string) ( $before['meta_input']['_leitvia_lab_status'] ?? '' ) !== $lab ) {
			return Rejection::make( 'leitvia_out_of_scope', __( 'Only a person approves a pattern, in the Pattern Lab.', 'leitvia-studio' ), 403, 'status', $target, '', 'never' );
		}
		if ( $legacy && isset( $after['meta_input']['_wp_page_template'] ) && ! self::matches( $op, $op->base_hash, (string) $after['meta_input']['_wp_page_template'] ) ) {
			return $stale();
		}
		// A term hash without the slug cannot vouch for it: a write that changes the slug needs the current hash.
		// A state stored before Studio 1.3.75 has no slug, so there is none to compare.
		if ( $legacy && isset( $op->target['term'] ) && array_key_exists( 'slug', (array) ( $after['term'] ?? array() ) ) && ( $after['term']['slug'] ?? null ) !== ( $before['term']['slug'] ?? null ) ) {
			return $stale();
		}
		// A new term takes the slug it asks for or none: core would give it another one (norway-ferry-travel) in silence.
		$taken = $op->creates_term() ? get_term_by( 'slug', (string) ( $after['term']['slug'] ?? '' ), (string) $op->target['taxonomy'] ) : false;
		if ( $taken instanceof \WP_Term ) {
			return Block_Edit::invalid(
				'slug',
				/* translators: %d: term ID */
				sprintf( __( 'Term %d of this taxonomy has this slug already. Change that term with term, or choose another slug.', 'leitvia-studio' ), $taken->term_id ),
				$target + array( 'existing' => $taken->term_id ),
				'leitvia/list-content'
			);
		}
		$result = self::decide( $op, $before, $after, $package, $rollback, (int) ( $follows['id'] ?? 0 ) );
		// A file the change put in the private area belongs to nobody after a rejection or a probe; a stored one stays for a retry.
		if ( ( is_wp_error( $result ) || self::$probe ) && ! $package ) {
			Packages::discard_file( $after );
		}
		return $result;
	}

	/**
	 * Steps 4 to 8 of the pipeline.
	 *
	 * @param Operation            $op       Operation.
	 * @param array<string, mixed> $before   State before.
	 * @param array<string, mixed> $after    State after.
	 * @param int                  $package  Package of a replay, 0 for none.
	 * @param bool                 $rollback Whether the replay restores a snapshot.
	 * @param int                  $follows  ID of the operation in the open package whose state is the state before, 0
	 *                                       for none; the write then always goes into that package.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function decide( Operation $op, array $before, array $after, int $package, bool $rollback, int $follows = 0 ) {
		$target = self::target( $op );
		// 4. Content safety. Harmless rests of word processors are dropped first, see office(), but only from a text
		// this write changes: a change of meta, title or status leaves the stored content as it is. Unsafe content is
		// rejected with the first finding; safe content is written through the KSES of core, see execute().
		if ( ! $rollback && ! self::json( $after ) ) {
			foreach ( array( 'post_content', 'post_excerpt' ) as $field ) {
				if ( isset( $after[ $field ] ) && is_string( $after[ $field ] ) && ( $before[ $field ] ?? null ) !== $after[ $field ] ) {
					$after[ $field ] = self::office( $after[ $field ] );
				}
			}
			// Block markup agents often get wrong is repaired the same way, see Normalize, in product descriptions as in
			// any other content; a package shows the repair.
			if ( isset( $after['post_content'] ) && is_string( $after['post_content'] ) && ( $before['post_content'] ?? null ) !== $after['post_content'] ) {
				$after['post_content'] = Normalize::markup( $after['post_content'], is_string( $before['post_content'] ?? null ) ? $before['post_content'] : '', $op->post_id() );
			}
			if ( isset( $after['term']['description'] ) && is_string( $after['term']['description'] ) && ( $before['term']['description'] ?? null ) !== $after['term']['description'] ) {
				$after['term']['description'] = self::office( $after['term']['description'] );
			}
		}
		$unsafe = match ( true ) {
			$rollback                  => null,
			self::json( $after )       => self::unsafe_json( (string) $after['post_content'] ),
			// Term descriptions and product texts are classic HTML; the markup checks apply all the same.
			isset( $after['term'] )    => self::unsafe( (string) ( $after['term']['description'] ?? '' ), true, (string) ( $before['term']['description'] ?? '' ) ),
			// Names of an attribute and its values are plain text, see Commerce::describe_update_attribute().
			isset( $after['attribute'] ) => null,
			// A review changes by its rating, verified flag and status only; its text stays.
			isset( $after['review'] )    => null,
			// A block a product description holds already stays as it is, as in other content.
			isset( $after['product'] ) => self::unsafe( (string) $after['post_content'], true, (string) ( $before['post_content'] ?? '' ) ) ?? self::unsafe( (string) $after['post_excerpt'], true, (string) ( $before['post_excerpt'] ?? '' ) ),
			// Content that replaces classic content whole keeps no classic block (target replace, see update-content).
			// Only blocks the write changes count: a block stored as it is (a block of a plugin that is gone, with markup
			// KSES would cut) stays byte for byte, see stored_unsafe().
			default                    => self::unsafe( (string) ( $after['post_content'] ?? '' ), self::classic( $before ) && empty( $op->target['replace'] ), (string) ( $before['post_content'] ?? '' ) ),
		};
		// The theme prints title and excerpt as HTML. KSES of core covers them only for a user without unfiltered_html,
		// and a package is applied as the owner, so a script in a title would run on the site.
		foreach ( $unsafe || $rollback ? array() : array( 'post_title', 'post_excerpt' ) as $field ) {
			$text = $after[ $field ] ?? '';
			if ( ! $unsafe && is_string( $text ) && ( $before[ $field ] ?? '' ) !== $text && ! self::kses_safe( $text ) ) {
				$unsafe = array(
					'block'  => '',
					'reason' => 'markup',
				);
			}
		}
		if ( $unsafe ) {
			return Rejection::make(
				'leitvia_unsafe_content',
				( 'block_comment' === $unsafe['reason']
					? __( 'A block comment is broken: its attributes are no valid JSON, or the comment does not close. Send each block comment as serialize_block() writes it.', 'leitvia-studio' )
					: __( 'The content holds markup agents may not write: scripts, event attributes, Custom HTML blocks, classic blocks or Base64 data. Use registered blocks and media from the library.', 'leitvia-studio' ) ) . self::where( $unsafe ),
				422,
				$unsafe['reason'],
				array( 'block' => $unsafe['block'] ) + $target,
				'leitvia/list-blocks',
				'once',
				array( 'found' => $unsafe )
			);
		}
		// The check of an add-on option, see addon_options().
		$check = $rollback || '' === $op->option() ? null : ( self::addon_options()[ $op->option() ] ?? null );
		try {
			$valid = $check ? $check( $after['value'] ?? null ) : true;
		} catch ( \Throwable $e ) {
			unset( $e );
			$valid = false;
		}
		if ( true !== $valid ) {
			return Rejection::make( 'leitvia_invalid_input', is_wp_error( $valid ) ? $valid->get_error_message() : __( 'The value is not valid for this option.', 'leitvia-studio' ), 422, 'option', $target, '', 'never' );
		}
		// 5. Autonomy.
		$kinds = Autonomy::kinds( $op, $before, $after );
		$level = Autonomy::level( $op->area, $kinds, $op->target );
		if ( 'locked' === $level && ! $package ) {
			return Rejection::make( 'leitvia_locked', __( 'Agents may not change this area. A person can change the autonomy settings.', 'leitvia-studio' ), 403, 'autonomy', $target, '', 'never', array( 'kinds' => $kinds ) );
		}
		// Settings, the content model and the global styles reach the site only when a person applies them; an agent
		// never replays such an operation, whatever path it takes (apply-package, rollback).
		if ( $package && Gateway::is_agent() && ! Gateway::agent_decides() && Autonomy::person_decides( $op->target ) ) {
			return Rejection::make( 'leitvia_needs_human', __( 'A person has to decide on these operations: signed in to the WordPress admin, they apply the package at the link in inbox, or they run wp leitvia package apply <ID> --user=<their login> on the server. An application password or MCP never counts as a person, also for an administrator. Apply only operations whose area is autonomous for you.', 'leitvia-studio' ), 403, 'autonomy', $target, '', 'never', array( 'kinds' => $kinds ) );
		}
		// A change that leaves the target as it is (a recipe or task run again) writes nothing and queues nothing.
		if ( ! $package && ! $op->creates() && self::same( $before, $after ) ) {
			return array(
				'mode'     => $follows ? 'package' : 'unchanged',
				'level'    => $level,
				'kinds'    => $kinds,
				'target'   => $target,
				'hash'     => self::hash( $op ),
				'package'  => $follows ? Packages::find( $op->package ) : 0,
				'snapshot' => 0,
				'findings' => array(),
			);
		}
		// 6. Checks, counting only what this write brings: findings the target had before are not its business.
		$findings = $rollback ? array() : self::check( $op, $after );
		$findings = $findings && ! $op->creates() ? self::introduced( $findings, self::check( $op, $before ), (string) ( $after['post_content'] ?? '' ), (string) ( $before['post_content'] ?? '' ) ) : $findings;
		$findings = $findings ? Content_Checks::places( $findings, (string) ( $after['post_content'] ?? '' ) ) : $findings;
		$findings = $findings && ! $op->creates() ? self::skips_from_above( $findings, $before, $after ) : $findings;
		$errors   = array_values( array_filter( $findings, static fn( array $finding ): bool => 'warning' !== ( $finding['severity'] ?? 'error' ) ) );
		if ( $errors ) {
			return Rejection::make( 'leitvia_check_failed', __( 'Checks found problems. Fix them as each finding suggests and try again.', 'leitvia-studio' ), 422, 'checks', $target, Content_Checks::NEXT_ABILITY[ $errors[0]['check'] ?? '' ] ?? '', 'once', array( 'findings' => $findings ) );
		}
		// 7. Execution.
		// A package key from the caller always means a package: an agent may hold itself to more than the autonomy asks.
		// A setting that points to a page waiting in the package (target page, see Recipes) can only wait as well.
		// So can content whose featured image waits in the package (target media, see Abilities\Content), and a video
		// whose poster does (Abilities\Build), and a term whose parent waits in the package (target parent_term). The reading settings of a recipe run that settles join its package too, so
		// rolling the package back gives the site its earlier front page.
		$strict = '' !== $op->package && ( ! Recipes::collects( $op->package ) || isset( $op->target['page'] ) || isset( $op->target['media'] ) || isset( $op->target['parent_term'] ) || ( Recipes::settles( $op->package ) && in_array( $op->option(), Recipes::READING, true ) ) );
		$mode   = match ( true ) {
			$package > 0            => 'live',
			$follows > 0 || $strict => 'package',
			// Sample text and placeholders left from a pattern or kit are reported but hold nothing back: recipe pages carry
			// them on purpose until the person replaces them. So are marks of machine-written text: the agent tells the person.
			default                 => self::mode( $op, $level, $before, $after, (bool) array_filter( $findings, static fn( array $finding ): bool => ! in_array( $finding['check'] ?? '', array( 'leitvia/sample-text', 'leitvia/placeholders', 'leitvia/foreign-media', 'leitvia/hidden-section', 'leitvia/ai-tells' ), true ) && ! in_array( $finding['code'] ?? '', Content_Checks::NOTE_CODES, true ) ) ),
		};
		// The warnings of a token set come after the mode: they are reported but hold nothing back, since the set has to
		// exist before a person uploads its fonts and activates it again.
		$findings = $rollback ? $findings : array_merge( $findings, self::token_warnings( $op, $after ), self::addon_warnings( $op, $before, $after ) );
		$result   = array(
			'mode'     => $mode,
			'level'    => $level,
			'kinds'    => $kinds,
			'target'   => $target,
			'hash'     => '',
			'package'  => $package,
			'snapshot' => 0,
			'findings' => $findings,
		) + self::slug_change( $op, $after );
		if ( self::$probe ) {
			return $result;
		}
		if ( 'package' === $mode ) {
			// Nothing is written, so the target keeps its hash: the base_hash of the next change on it, also of one in
			// the same package (that one builds on the state this change leaves, see Packages::follows()).
			$result['hash'] = $op->creates() ? '' : self::hash( $op );
			$queued         = self::queued( $op, $after );
			if ( $queued ) {
				$result['package'] = $queued;
				return $result;
			}
			$package = Packages::add(
				$op->package,
				array(
					'ability'   => $op->ability,
					'area'      => $op->area,
					'target'    => $op->target,
					'base_hash' => $op->base_hash,
					'level'     => $level,
					'kinds'     => $kinds,
					'state'     => $after,
					'findings'  => $findings,
				) + ( $follows ? array( 'follows' => $follows ) : array() )
				// The hash per field of the post it starts from: applying tells which fields changed since (Packages::merged()).
				+ ( $follows || $op->creates() || $op->no_post() ? array() : array( 'base_fields' => Hashes::fields( $before ) ) )
			);
			if ( is_wp_error( $package ) ) {
				return self::failed( $target );
			}
			$result['package'] = $package;
			return $result;
		}
		if ( 'draft' === $mode && $op->creates() && in_array( $after['post_status'], self::PUBLIC_STATUSES, true ) ) {
			$after['post_status'] = 'draft';
		}
		$denied = self::publish_denied( $op, $before, $after, $rollback );
		if ( $denied ) {
			return $denied;
		}
		// 8. Snapshot, write; on any failure the previous state comes back.
		return self::execute( $op, $before, $after, $result, $rollback && ! empty( $op->target['delete'] ), $rollback || self::stored_unsafe( $op, $before, $after ), $rollback );
	}

	/**
	 * The field slug_changed with requested and slug when the post cannot have the slug of the state because another post uses it
	 * or core reserves it: slug is the address it gets, or gets on publishing, since core keeps duplicates in drafts.
	 * A new translation counts in its language where Polylang shares slugs (Languages::shared_slug()). Empty otherwise,
	 * also for what has no address.
	 *
	 * @param Operation            $op    Operation.
	 * @param array<string, mixed> $after State after.
	 * @return array<string, array{requested: string, slug: string}>
	 */
	private static function slug_change( Operation $op, array $after ): array {
		$wanted = (string) ( $after['post_name'] ?? '' );
		$type   = (string) ( $after['post_type'] ?? '' );
		// A post whose parent waits in its package gets its address under that parent only when it is applied.
		if ( '' === $wanted || 'attachment' === $type || ! is_post_type_viewable( $type ) || isset( $op->target['parent_source'] ) ) {
			return array();
		}
		$slug = Languages::shared_slug( wp_unique_post_slug( $wanted, $op->post_id(), 'publish', $type, (int) ( $after['post_parent'] ?? 0 ) ), $wanted, $after );
		return $slug === $wanted ? array() : array(
			'slug_changed' => array(
				'requested' => $wanted,
				'slug'      => $slug,
			),
		);
	}

	/**
	 * Skipped heading levels the write did not bring itself (Content_Checks::skips_from_above(): the heading is the same
	 * as before, something above it went) as warnings: removing an h3 before its h4 in one step of a change does not
	 * stop the change half way, and the warning names the heading and its level. A write with a warning waits in a
	 * change package, and audit-site reports what is left at the end.
	 *
	 * @param list<array<string, mixed>> $findings Findings of the state after.
	 * @param array<string, mixed>       $before   State before.
	 * @param array<string, mixed>       $after    State after.
	 * @return list<array<string, mixed>>
	 */
	private static function skips_from_above( array $findings, array $before, array $after ): array {
		$from_above = Content_Checks::skips_from_above( (string) ( $before['post_content'] ?? '' ), (string) ( $after['post_content'] ?? '' ) );
		foreach ( $findings as &$finding ) {
			if ( 'leitvia/headings' === ( $finding['check'] ?? '' ) && in_array( (string) ( $finding['message'] ?? '' ), $from_above[ (string) ( $finding['block'] ?? '' ) ] ?? array(), true ) ) {
				$finding['severity'] = 'warning';
				$finding['fix']      = (string) $finding['fix'] . ' ' . __( 'The heading was there before; a section above it went. Take out its subsections as well, from the last to the first, or change its level with leitvia/update-block.', 'leitvia-studio' );
			}
		}
		unset( $finding );
		return $findings;
	}

	/**
	 * Findings of the state after that the state before did not have, each finding before matching at most one after.
	 * A finding matches by check, severity, the content of its block (Content_Checks::block_keys()) and its message
	 * without digits: a section inserted above an old page shifts the path IDs (p:17 becomes p:18) and the leitviaIds a
	 * write assigns replace them, yet the raw values of the unchanged blocks below are no business of the write, and a
	 * page finding that names a count stays the same finding. Failing that, it matches as before by check, severity,
	 * block ID and the exact message, so a changed block keeps a finding it had. One more of the same counts as new.
	 *
	 * @param list<array<string, mixed>> $after          Findings of the state after.
	 * @param list<array<string, mixed>> $before         Findings of the state before.
	 * @param string                     $after_content  Block markup of the state after.
	 * @param string                     $before_content Block markup of the state before.
	 * @return list<array<string, mixed>>
	 */
	private static function introduced( array $after, array $before, string $after_content = '', string $before_content = '' ): array {
		$keys = static function ( array $finding, array $blocks ): array {
			$head  = array( $finding['check'] ?? '', $finding['severity'] ?? 'error' );
			$block = (string) ( $finding['block'] ?? '' );
			return array(
				(string) wp_json_encode( array_merge( $head, array( $blocks[ $block ] ?? $block, preg_replace( '/\d+/', '#', (string) ( $finding['message'] ?? '' ) ) ) ) ),
				(string) wp_json_encode( array_merge( $head, array( $block, (string) ( $finding['message'] ?? '' ) ) ) ),
			);
		};
		$now  = Content_Checks::block_keys( $after_content );
		$then = Content_Checks::block_keys( $before_content );
		$pool = array_map( static fn( array $finding ): array => $keys( $finding, $then ), $before );
		$new  = array();
		foreach ( $after as $finding ) {
			$wanted = $keys( $finding, $now );
			$match  = null;
			foreach ( array( 0, 1 ) as $by ) {
				foreach ( $pool as $index => $have ) {
					$match = null === $match && $have[ $by ] === $wanted[ $by ] ? $index : $match;
				}
			}
			if ( null === $match ) {
				$new[] = $finding;
				continue;
			}
			unset( $pool[ $match ] );
		}
		return $new;
	}

	/**
	 * Target for rejections and results.
	 *
	 * @param Operation $op Operation.
	 * @return array<string, mixed>
	 */
	private static function target( Operation $op ): array {
		if ( '' !== $op->option() ) {
			return array( 'option' => $op->option() );
		}
		if ( isset( $op->target['term'] ) ) {
			return array( 'term' => $op->term() );
		}
		if ( isset( $op->target['attribute'] ) ) {
			return array( 'attribute' => $op->attribute() );
		}
		if ( isset( $op->target['review'] ) ) {
			return array( 'review' => $op->review() );
		}
		return array( 'post' => $op->post_id() ) + array_intersect_key( $op->target, array( 'block' => true ) );
	}

	/**
	 * Current state of the target after the scope and capability checks: post fields, array( 'value' => … ) for an
	 * option, an empty array for a new post. A post the user may not edit (core asks manage_privacy_options for the
	 * privacy policy page) is open to a proposal: a write with a package key, outside a replay and a settled recipe run,
	 * only lands in the package, and the person who applies it needs the capability then; edit_posts of the post type
	 * is enough to propose.
	 *
	 * @param Operation $op      Operation.
	 * @param int       $package Package of a replay, 0 for none.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function before( Operation $op, int $package = 0 ) {
		$target    = self::target( $op );
		$out       = Rejection::make( 'leitvia_out_of_scope', __( 'Agents may not change this object. Only published or draft content of the allowed post types is open to them, content behind a password only to users who may edit it.', 'leitvia-studio' ), 403, 'scope', $target, '', 'never' );
		$forbidden = Rejection::make( 'leitvia_forbidden', __( 'Your user may not change this object.', 'leitvia-studio' ), 403, 'capability', $target, '', 'never' );
		if ( '' !== $op->option() ) {
			return in_array( $op->option(), self::OPTIONS, true ) || self::MODEL_OPTION === $op->option() || self::model_setting( $op->option() ) || isset( self::addon_options()[ $op->option() ] ) ? array( 'value' => get_option( $op->option() ) ) : $out;
		}
		if ( $op->creates_term() ) {
			// A new term starts empty, with every field the state of a term knows.
			$taxonomy = get_taxonomy( (string) ( $op->target['taxonomy'] ?? '' ) );
			if ( ! $taxonomy || ! in_array( $taxonomy->name, Scope::taxonomies(), true ) ) {
				return $out;
			}
			$fields = array_fill_keys( array_merge( self::TERM_FIELDS, self::term_meta( $taxonomy->name ) ), '' );
			return current_user_can( $taxonomy->cap->edit_terms ) ? array( 'term' => array( 'parent' => 0 ) + $fields ) : $forbidden;
		}
		if ( isset( $op->target['term'] ) ) {
			if ( ! Scope::term_readable( $op->term() ) ) {
				return $out;
			}
			return current_user_can( 'edit_term', $op->term() ) ? self::term_state( $op->term() ) : $forbidden;
		}
		if ( isset( $op->target['attribute'] ) ) {
			$state = Scope::commerce() ? Commerce::attribute_state( $op->attribute() ) : array();
			if ( ! $state ) {
				return $out;
			}
			// The capability of the terms of its taxonomy, as for a product category.
			$attribute = wc_get_attribute( $op->attribute() );
			$taxonomy  = $attribute ? get_taxonomy( $attribute->slug ) : false;
			return $taxonomy && current_user_can( $taxonomy->cap->edit_terms ) ? $state : $forbidden;
		}
		if ( isset( $op->target['review'] ) ) {
			$state = Scope::commerce() ? Commerce::review_state( $op->review() ) : array();
			if ( ! $state ) {
				return $out;
			}
			// A review agents cannot list (held, spam, trash) does not exist for them.
			if ( 'approved' !== $state['review']['status'] && ! Commerce::may_moderate_reviews() ) {
				return $out;
			}
			return Commerce::may_edit_review( $op->review() ) ? $state : $forbidden;
		}
		if ( $op->creates() ) {
			$type   = (string) ( $op->target['post_type'] ?? '' );
			$object = get_post_type_object( $type );
			if ( ! $object || ! in_array( $type, Scope::post_types(), true ) ) {
				return $out;
			}
			return current_user_can( $object->cap->create_posts ) ? array() : $forbidden;
		}
		// A post in the trash is open to the rollback of the trash-content that put it there, nothing else.
		$trashed = 'trash' === ( $op->target['remove'] ?? '' ) && 'trash' === get_post_status( $op->post_id() ) && in_array( (string) get_post_type( $op->post_id() ), Scope::post_types(), true );
		if ( ! $trashed && ! Scope::readable( $op->post_id() ) ) {
			return $out;
		}
		if ( ! current_user_can( 'edit_post', $op->post_id() ) ) {
			$object   = get_post_type_object( (string) get_post_type( $op->post_id() ) );
			$proposal = ! $package && '' !== $op->package && ! Recipes::collects( $op->package ) && $object && current_user_can( $object->cap->edit_posts );
			if ( ! $proposal ) {
				return $forbidden;
			}
		}
		// Trashing and deleting need delete_post. An agent holds no delete capability and only proposes (the change
		// waits for a person, Autonomy::person_decides()); whoever applies or rolls it back needs it.
		if ( isset( $op->target['remove'] ) && ! current_user_can( 'delete_post', $op->post_id() ) && ( $package || ! Gateway::is_agent() ) ) {
			return Gateway::is_agent() ? Rejection::make( 'leitvia_needs_human', __( 'A person has to bring this back: roll the package back in the inbox, or restore the entry from the trash in the WordPress admin.', 'leitvia-studio' ), 403, 'capability', $target, '', 'never' ) : $forbidden;
		}
		return self::state( $op->post_id() );
	}

	/**
	 * Options of add-ons that their own abilities write through the pipeline, by name the check of a new value: a
	 * callable that gets the value and returns true or a WP_Error. The check runs on every write but a rollback, also
	 * when a package is applied, so a value that waited in a package passes it again. The options of OPTIONS and of the
	 * content model keep their own rules and are left out. Such a write is a settings change: agents propose it, a
	 * person applies it (Autonomy::person_decides()). A check that throws counts as a refusal. Core options that
	 * matter for security never open, see protected_option(). An add-on creates its option before the first write, with autoload
	 * as it wants it; update_option() keeps that.
	 *
	 * @return array<string, callable>
	 */
	public static function addon_options(): array {
		/**
		 * Filters the options of add-ons the pipeline writes.
		 *
		 * @param array<mixed> $options Check of a new value by option name.
		 */
		$options = (array) apply_filters( 'leitvia_studio_gateway_options', array() );
		return array_filter(
			$options,
			static fn( $check, $name ): bool => is_string( $name ) && is_callable( $check ) && ! in_array( $name, self::OPTIONS, true ) && self::MODEL_OPTION !== $name && ! self::model_setting( $name ) && ! self::protected_option( $name ),
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * Whether an option is one that no filter opens to the pipeline: addresses, plugins, theme, users and roles, keys
	 * and salts, cron, uploads, the gateway settings and transients, and the auto_update_ options of plugins, themes
	 * and core (as a prefix). An add-on that names one gets nothing.
	 *
	 * @param string $option Option name.
	 */
	public static function protected_option( string $option ): bool {
		global $wpdb;
		return in_array( strtolower( $option ), array_map( 'strtolower', array_merge( self::PROTECTED_OPTIONS, array( $wpdb->prefix . 'user_roles', $wpdb->get_blog_prefix() . 'user_roles', Gateway::OPTION ) ) ), true ) || (bool) preg_match( '/^_(site_)?transient_|^auto_update_|_(key|salt)$/', strtolower( $option ) );
	}

	/**
	 * Whether an option is a site setting of the current content model (leitvia_site_<key>), which a building block may
	 * fill with its default value; it is organization data like the options of OPTIONS.
	 *
	 * @param string $option Option name.
	 */
	public static function model_setting( string $option ): bool {
		$key = str_starts_with( $option, Registrar::SETTING_PREFIX ) ? substr( $option, strlen( Registrar::SETTING_PREFIX ) ) : '';
		return '' !== $key && isset( Model::current()['settings'][ $key ] );
	}

	/**
	 * State of an existing post: the post fields and, for post types in META, those meta keys under meta_input; an
	 * empty array when the post does not exist.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>
	 */
	public static function state( int $post_id ): array {
		$post = $post_id ? get_post( $post_id, ARRAY_A ) : null;
		if ( ! $post ) {
			return array();
		}
		$state = array_intersect_key( $post, array_flip( self::POST_FIELDS ) );
		foreach ( self::META[ $post['post_type'] ] ?? array() as $key ) {
			$state['meta_input'][ $key ] = (string) get_post_meta( $post_id, $key, true );
		}
		if ( Commerce::handles( (string) $post['post_type'] ) ) {
			$state['product'] = Commerce::props( $post_id );
		}
		return $state + Content::state( $post_id, (string) $post['post_type'] );
	}

	/**
	 * State of a term: array( 'term' => … ) with TERM_FIELDS and the TERM_META of its taxonomy; an empty array when the
	 * term does not exist.
	 *
	 * @param int $term_id Term ID.
	 * @return array<string, mixed>
	 */
	public static function term_state( int $term_id ): array {
		$term = $term_id ? get_term( $term_id ) : null;
		if ( ! $term instanceof \WP_Term ) {
			return array();
		}
		$state = array(
			'name'        => $term->name,
			'slug'        => $term->slug,
			'description' => $term->description,
			'parent'      => (int) $term->parent,
		);
		foreach ( self::term_meta( $term->taxonomy ) as $key ) {
			$state[ $key ] = (string) get_term_meta( $term_id, $key, true );
		}
		return array( 'term' => $state );
	}

	/**
	 * State after the change, limited to the known fields; the post type never changes and the status stays in scope.
	 *
	 * @param Operation            $op     Operation.
	 * @param array<string, mixed> $before State before.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function after( Operation $op, array $before ) {
		$start = $before;
		if ( $op->creates() ) {
			$start = array(
				'post_type'      => (string) $op->target['post_type'],
				'post_title'     => '',
				'post_content'   => '',
				'post_excerpt'   => '',
				'post_status'    => 'publish',
				'post_name'      => '',
				'post_parent'    => 0,
				'menu_order'     => 0,
				// Comments stay closed unless the operation opens them: an agent builds pages and posts nobody moderates
				// yet. Reviews of a product keep the setting of the shop.
				'comment_status' => 'product' === $op->target['post_type'] ? get_default_comment_status( 'product' ) : 'closed',
			);
			// A new product brings the props of create-product, see Commerce::CREATE_PROPS.
			if ( 'product' === $op->target['post_type'] && Commerce::handles( 'product' ) ) {
				$start['product'] = Commerce::defaults();
			}
		}
		$after = ( $op->change )( $start );
		if ( is_wp_error( $after ) ) {
			return $after;
		}
		// An attachment whose file add-media replaces (target remove file) carries the new file in its state.
		$more  = $op->creates() ? self::CREATE_FIELDS : ( 'file' === ( $op->target['remove'] ?? '' ) ? array( 'file' ) : array() );
		$after = array_intersect_key( (array) $after, $start + array_flip( $more ) ) + $start;
		if ( ! $op->creates() && isset( $start['meta_input'] ) ) {
			// Only the meta keys of META; an existing post takes no other meta through the pipeline.
			$after['meta_input'] = array_intersect_key( (array) $after['meta_input'], $start['meta_input'] );
		}
		foreach ( array( 'product', 'term', 'terms', 'rows', 'attribute', 'review' ) as $key ) {
			// Only the props, term fields, taxonomies and repeaters the state knows.
			if ( isset( $start[ $key ] ) ) {
				$after[ $key ] = array_intersect_key( (array) $after[ $key ], $start[ $key ] ) + $start[ $key ];
			}
		}
		if ( $op->no_post() ) {
			return $after;
		}
		$after['post_type'] = $start['post_type'];
		// trash marks the state of trash-content and delete-media; execute() trashes or deletes the post.
		$statuses = array_merge( Scope::statuses( (string) $after['post_type'] ), isset( $op->target['remove'] ) ? array( 'trash' ) : array() );
		if ( ! in_array( $after['post_status'], $statuses, true ) ) {
			return Rejection::make( 'leitvia_out_of_scope', __( 'Agents may not set this status. Use draft, pending or publish.', 'leitvia-studio' ), 403, 'status', self::target( $op ), '', 'once' );
		}
		$comments = $after['comment_status'] ?? null;
		if ( ( $before['comment_status'] ?? null ) !== $comments && ! in_array( $comments, array( 'open', 'closed' ), true ) ) {
			return Block_Edit::invalid( 'comment_status', __( 'Use open or closed for comment_status.', 'leitvia-studio' ), self::target( $op ) );
		}
		return $after;
	}

	/**
	 * Whether the current content is classic content, the only place a classic block is allowed.
	 *
	 * @param array<string, mixed> $before State before.
	 */
	private static function classic( array $before ): bool {
		$content = (string) ( $before['post_content'] ?? '' );
		return '' !== trim( $content ) && ! has_blocks( $content );
	}

	/**
	 * The first block agents may not write, with its ID (metadata.leitviaId or path p:0.2.1), the reason and the place:
	 * tag and attribute ('' when the finding has none; a block attribute as dotted key such as metadata.name) and a
	 * short excerpt; null when the content is safe. Unsafe: core/html, a classic block outside classic content, Base64
	 * data, and any markup or attribute text that wp_kses_post() would change beyond entity and self-closing-tag spelling.
	 *
	 * A block whose own markup and attributes the content before holds as they are is not checked again (its inner
	 * blocks are): what is stored was written by a person or passed before, and a write elsewhere must not fail on it.
	 * A copy of such a block in the same post passes as well, on purpose: it brings no markup the post did not hold.
	 * Content the write leaves as it is (a change of meta, title or status) is not checked at all, classic content
	 * included, whose stored markup has no blocks to compare: an old inline style must not stop a write of meta.
	 * A stored block also counts as known when only the number of its inner blocks changed (remove, repeat, insert and
	 * move of update-block): its pieces of markup around them are the same, see own_part(). So does a stored block whose
	 * text alone changed (replace_text of update-block in an old classic block with inline styles): its tags, attributes
	 * and comment are the same, see frame(), and only the new text counts, which holds no markup. Content that held
	 * classic blocks before may change them while their number does not grow.
	 *
	 * @param string $content Block markup.
	 * @param bool   $classic Whether the current content is classic.
	 * @param string $before  Content before the write, '' for none.
	 * @return array{block: string, reason: string, tag: string, attribute: string, excerpt: string}|null
	 */
	public static function unsafe( string $content, bool $classic = false, string $before = '' ): ?array {
		if ( '' !== $before && $content === $before ) {
			return null;
		}
		$known  = array();
		$stored = '' !== $before && has_blocks( $before ) ? parse_blocks( $before ) : array();
		// Classic content has no blocks to compare, only the frame of its classic block, and only where it may stay
		// classic: content that replaces it whole (target replace) keeps no classic block.
		$frames = $stored ? self::frames( $stored ) : ( $classic && '' !== $before ? self::frames( parse_blocks( $before ) ) : array() );
		foreach ( array_merge( self::own_parts( $stored ), self::own_parts( $stored, true ), $frames ) as $part ) {
			$known[ $part ] = true;
		}
		$blocks = parse_blocks( $content );
		// Older content that mixes blocks with classic blocks keeps them: a correction in one of them (an address, an
		// alt text) passes as long as the content holds no more classic blocks than before. Their markup is checked.
		$count   = static fn( array $parsed ): int => count( array_filter( $parsed, static fn( array $block ): bool => in_array( (string) $block['blockName'], array( '', 'core/freeform' ), true ) && '' !== trim( (string) $block['innerHTML'] ) ) );
		$classic = $classic || ( $stored && $count( $stored ) > 0 && $count( $blocks ) <= $count( $stored ) );
		return self::unsafe_blocks( $blocks, 'p:', $classic, $known );
	}

	/**
	 * Keys of the own markup and attributes of every block, inner blocks included.
	 *
	 * @param array<int|string, array<string, mixed>> $blocks Parsed blocks.
	 * @param bool                                    $loose  Keys without the places of the inner blocks, see own_part().
	 * @return list<string>
	 */
	public static function own_parts( array $blocks, bool $loose = false ): array {
		$parts = array();
		foreach ( $blocks as $block ) {
			$parts[] = self::own_part( $block, $loose );
			array_push( $parts, ...self::own_parts( (array) $block['innerBlocks'], $loose ) );
		}
		return $parts;
	}

	/**
	 * Key of the own markup and attributes of a block. innerContent goes in whole, the places of the inner blocks (null)
	 * included: a stored block whose markup holds a separator must not match a new block that splits that markup around
	 * an inner block (<a href="java|script:..."> against <a href="java<!-- wp:x /-->script:...">).
	 *
	 * The loose key holds the pieces of markup alone, one by one, trimmed and without those of whitespace: a container
	 * that lost or gained an inner block keeps it. Pieces never join in it, so the split above still gives another key.
	 * shortcut: a container that lost its last inner block has one piece and no stored key, so old unsafe markup on it is reported; compare the joined pieces when that shows.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @param bool                 $loose Loose key.
	 */
	public static function own_part( array $block, bool $loose = false ): string {
		$pieces = array_values( (array) $block['innerContent'] );
		// The loose key trims each piece as well: a classic block of older content that moves on the top level keeps its
		// markup and only gains or loses the blank lines around it.
		$pieces = $loose ? array( 'loose', array_values( array_map( 'trim', array_filter( $pieces, static fn( $piece ): bool => is_string( $piece ) && '' !== trim( $piece ) ) ) ) ) : $pieces;
		return md5( (string) wp_json_encode( array( (string) $block['blockName'], $pieces, $block['attrs'] ) ) );
	}

	/**
	 * Keys of frame() of every block, inner blocks included.
	 *
	 * @param array<int|string, array<string, mixed>> $blocks Parsed blocks.
	 * @return list<string>
	 */
	private static function frames( array $blocks ): array {
		$keys = array();
		foreach ( $blocks as $block ) {
			$keys[] = self::frame( $block );
			array_push( $keys, ...self::frames( (array) $block['innerBlocks'] ) );
		}
		return $keys;
	}

	/**
	 * Key of the frame of a block: name, attributes and own markup with the text between tags left out. Tags with their
	 * attributes stay, and so does the content of script, style and textarea, which is code or a value, not text. Two
	 * blocks with the same frame differ in text alone, which can hold no tag: a run of text ends at the first <.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function frame( array $block ): string {
		$pieces = array();
		foreach ( (array) $block['innerContent'] as $piece ) {
			if ( ! is_string( $piece ) ) {
				$pieces[] = null;
				continue;
			}
			$raw   = '';
			$parts = (array) preg_split( '/(<[^>]*>)/', $piece, -1, PREG_SPLIT_DELIM_CAPTURE );
			foreach ( $parts as $index => $part ) {
				if ( 1 === $index % 2 ) {
					$raw = preg_match( '#^<(/?)(script|style|textarea)\b#i', (string) $part, $tag ) ? ( '' === $tag[1] ? strtolower( $tag[2] ) : '' ) : $raw;
				} elseif ( '' === $raw ) {
					$parts[ $index ] = '';
				}
			}
			$pieces[] = implode( '', $parts );
		}
		return 'frame:' . md5( (string) wp_json_encode( array( (string) $block['blockName'], $pieces, $block['attrs'] ) ) );
	}

	/**
	 * Whether the content after the write keeps stored markup that KSES would change (see unsafe()): then the write
	 * passes by the KSES filter of post content, so it stays byte for byte. That is content the write leaves as it is
	 * (classic content with an old inline style under a change of meta), and stored blocks KSES would change. unsafe()
	 * found every block the write changes safe, that is kept by KSES.
	 *
	 * @param Operation            $op     Operation.
	 * @param array<string, mixed> $before State before.
	 * @param array<string, mixed> $after  State after.
	 */
	private static function stored_unsafe( Operation $op, array $before, array $after ): bool {
		if ( $op->no_post() || self::json( $after ) || ! is_string( $after['post_content'] ?? null ) ) {
			return false;
		}
		$content = $after['post_content'];
		return ( ! $op->creates() && ( $before['post_content'] ?? null ) === $content ) || ( '' !== trim( $content ) && null !== self::unsafe_blocks( parse_blocks( $content ), 'p:', false ) );
	}

	/**
	 * Recursive part of unsafe().
	 *
	 * @param array<int|string, array<string, mixed>> $blocks  Parsed blocks.
	 * @param string                                  $path    Path prefix.
	 * @param bool                                    $classic Whether classic blocks are allowed.
	 * @param array<string, true>                     $known   Keys of own_part() of stored blocks, not checked.
	 * @return array{block: string, reason: string, tag: string, attribute: string, excerpt: string}|null
	 */
	private static function unsafe_blocks( array $blocks, string $path, bool $classic, array $known = array() ): ?array {
		foreach ( Block_Ids::blocks( $blocks ) as $index => $block ) {
			$name   = (string) ( $block['blockName'] ?? '' );
			$html   = implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) );
			$id     = Block_Ids::id( $block );
			$id     = '' !== $id ? $id : $path . $index;
			$reason = match ( true ) {
				isset( $known[ self::own_part( $block ) ] ) || isset( $known[ self::own_part( $block, true ) ] ) || isset( $known[ self::frame( $block ) ] ) => '',
				self::broken_comment( $block ) => 'block_comment',
				'core/html' === $name => 'html_block',
				( '' === $name || 'core/freeform' === $name ) && ! $classic && '' !== trim( $html ) => 'classic_block',
				(bool) preg_match( '/data:[^,"\'\s]*;base64/i', $html . wp_json_encode( $block['attrs'] ) ) => 'base64',
				! self::kses_safe( $html ) || ! self::html_urls_safe( $html ) || ! self::attributes_safe( (array) $block['attrs'] ) => 'markup',
				default => '',
			};
			if ( '' !== $reason ) {
				$place = in_array( $reason, array( 'markup', 'base64' ), true ) ? self::locate( $html, (array) $block['attrs'] ) : array();
				return array(
					'block'     => $id,
					'reason'    => $reason,
					'tag'       => $place['tag'] ?? '',
					'attribute' => $place['attribute'] ?? '',
					'excerpt'   => $place['excerpt'] ?? self::excerpt( trim( $html ) ),
				);
			}
			$inner = self::unsafe_blocks( (array) $block['innerBlocks'], $path . $index . '.', false, $known );
			if ( $inner ) {
				return $inner;
			}
		}
		return null;
	}

	/**
	 * Whether a parsed block comes from a broken block comment: attributes that are no valid JSON (core's parser gives
	 * null for them, and the save would drop them without a word) or a delimiter the parser could not read, which stays
	 * in the markup as text and shows on the page.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function broken_comment( array $block ): bool {
		return ( null !== $block['blockName'] && ! is_array( $block['attrs'] ) )
			|| (bool) preg_match( '#<!--\s*/?wp:#', implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) ) );
	}

	/**
	 * Whether any of the blocks or their inner blocks comes from a broken block comment, see broken_comment(). Code that
	 * parses and serializes markup before the pipeline checks it leaves such markup as it is, so the check sees it.
	 *
	 * @param array<int|string, array<string, mixed>> $blocks Parsed blocks.
	 */
	public static function broken_markup( array $blocks ): bool {
		foreach ( $blocks as $block ) {
			if ( self::broken_comment( $block ) || self::broken_markup( (array) $block['innerBlocks'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Tag, attribute and excerpt of the first unsafe place in a block: a tag wp_kses_post() does not allow, an attribute
	 * it would change or drop, a script URL or Base64 data, in the markup first, then in the block attributes. Without
	 * such a place (text that KSES changes) only the excerpt of the markup.
	 *
	 * @param string       $html  Own markup of the block.
	 * @param array<mixed> $attrs Block attributes.
	 * @return array{tag?: string, attribute?: string, excerpt: string}
	 */
	private static function locate( string $html, array $attrs ): array {
		$allowed = wp_kses_allowed_html( 'post' );
		$tags    = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$tag   = strtolower( (string) $tags->get_tag() );
			$names = (array) $tags->get_attribute_names_with_prefix( '' );
			$parts = array();
			foreach ( $names as $name ) {
				$value   = $tags->get_attribute( $name );
				$parts[] = is_string( $value ) ? $name . '="' . $value . '"' : $name;
			}
			$opening = self::excerpt( '<' . $tag . ( $parts ? ' ' . implode( ' ', $parts ) : '' ) . '>' );
			if ( ! isset( $allowed[ $tag ] ) ) {
				return array(
					'tag'       => $tag,
					'attribute' => '',
					'excerpt'   => $opening,
				);
			}
			foreach ( $names as $name ) {
				$value = $tags->get_attribute( $name );
				$text  = is_string( $value ) ? $value : '';
				if ( self::bad_value( $text ) || ! self::kses_safe( '<' . $tag . ' ' . $name . ( is_string( $value ) ? '="' . esc_attr( $value ) . '"' : '' ) . '>' ) ) {
					return array(
						'tag'       => $tag,
						'attribute' => $name,
						'excerpt'   => $opening,
					);
				}
			}
		}
		return self::locate_attrs( $attrs, '' ) ?? array( 'excerpt' => self::excerpt( trim( $html ) ) );
	}

	/**
	 * The first string of block attributes, by dotted key, that holds a script URL or Base64 data or that
	 * wp_kses_post() would change; null for none.
	 *
	 * @param array<mixed> $values Attributes.
	 * @param string       $prefix Key prefix.
	 * @return array{tag: string, attribute: string, excerpt: string}|null
	 */
	private static function locate_attrs( array $values, string $prefix ): ?array {
		foreach ( $values as $key => $value ) {
			if ( is_array( $value ) ) {
				$found = self::locate_attrs( $value, $prefix . $key . '.' );
				if ( $found ) {
					return $found;
				}
			} elseif ( is_string( $value ) && ( self::bad_value( $value ) || ! self::kses_safe( $value ) ) ) {
				return array(
					'tag'       => '',
					'attribute' => $prefix . $key,
					'excerpt'   => self::excerpt( $value ),
				);
			}
		}
		return null;
	}

	/**
	 * Whether a value holds Base64 data or is a script URL.
	 *
	 * @param string $value Value.
	 */
	private static function bad_value( string $value ): bool {
		return (bool) preg_match( '/data:[^,"\'\s]*;base64/i', $value ) || self::script_url( $value );
	}

	/**
	 * The first EXCERPT_LENGTH characters of a text, with an ellipsis when cut.
	 *
	 * @param string $text Text.
	 */
	private static function excerpt( string $text ): string {
		return mb_strlen( $text ) > self::EXCERPT_LENGTH ? mb_substr( $text, 0, self::EXCERPT_LENGTH ) . '…' : $text;
	}

	/**
	 * The place of a finding of unsafe(), as a sentence for the rejection with a space before it; '' for a finding of
	 * unsafe_json(), which has no place.
	 *
	 * @param array{block: string, reason: string, tag?: string, attribute?: string, excerpt?: string} $found Finding.
	 */
	private static function where( array $found ): string {
		if ( ! isset( $found['excerpt'] ) ) {
			return '';
		}
		$place = trim( ( '' !== ( $found['tag'] ?? '' ) ? '<' . $found['tag'] . '>' : '' ) . ' ' . ( $found['attribute'] ?? '' ) );
		return ' ' . ( '' !== $place
			/* translators: 1: block ID, 2: tag and attribute such as <b> style, 3: excerpt of the markup */
			? sprintf( __( 'First finding in block %1$s, %2$s: %3$s', 'leitvia-studio' ), $found['block'], $place, $found['excerpt'] )
			/* translators: 1: block ID, 2: excerpt of the markup */
			: sprintf( __( 'First finding in block %1$s: %2$s', 'leitvia-studio' ), $found['block'], $found['excerpt'] ) );
	}

	/**
	 * Content without the harmless rests a word processor leaves when text is pasted: mso-* declarations in style
	 * attributes (the attribute goes when nothing else is left) and empty <o:p> elements. Both would otherwise reject
	 * the whole write; an o:p with text stays and is rejected with its place.
	 * ponytail: splits declarations at every semicolon; a mso- style next to a url() with a semicolon in it breaks.
	 *
	 * @param string $content Block markup or classic HTML.
	 */
	public static function office( string $content ): string {
		if ( ! str_contains( $content, 'mso-' ) && ! str_contains( $content, '<o:p' ) ) {
			return $content;
		}
		$content = (string) preg_replace( '#<o:p>(?:\s|&nbsp;|&\#160;|\xC2\xA0)*</o:p>#i', '', $content );
		$tags    = new \WP_HTML_Tag_Processor( $content );
		while ( $tags->next_tag() ) {
			$style = $tags->get_attribute( 'style' );
			if ( ! is_string( $style ) || ! str_contains( strtolower( $style ), 'mso-' ) ) {
				continue;
			}
			$kept = array_filter( array_map( 'trim', explode( ';', $style ) ), static fn( string $rule ): bool => '' !== $rule && ! str_starts_with( strtolower( $rule ), 'mso-' ) );
			if ( $kept ) {
				// Joined as safecss_filter_attr() joins, so KSES keeps the attribute as it is.
				$tags->set_attribute( 'style', implode( ';', $kept ) );
			} else {
				$tags->remove_attribute( 'style' );
			}
		}
		// remove_attribute() leaves the space before it (<b >), which KSES would close up.
		return (string) preg_replace( '#<([a-z][^\s/>]*)\s+>#i', '<$1>', $tags->get_updated_html() );
	}

	/**
	 * Whether every string in block attributes, keys included, passes wp_kses_post() and holds no script URL. Core escapes URLs when it
	 * renders, but the editor shows attributes of the comment as they are.
	 *
	 * @param array<mixed> $attrs Attributes.
	 */
	private static function attributes_safe( array $attrs ): bool {
		foreach ( $attrs as $key => $value ) {
			$safe = match ( true ) {
				is_string( $key ) && ! self::kses_safe( $key ) => false,
				is_array( $value )  => self::attributes_safe( $value ),
				is_string( $value ) => self::kses_safe( $value ) && ! self::script_url( $value ),
				default             => true,
			};
			if ( ! $safe ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether no attribute in the markup holds a script URL. wp_kses_post() checks the protocol of URL attributes only;
	 * data attributes pass it, and scripts may read them as links.
	 *
	 * @param string $html Markup.
	 */
	private static function html_urls_safe( string $html ): bool {
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			foreach ( (array) $tags->get_attribute_names_with_prefix( '' ) as $name ) {
				$value = $tags->get_attribute( $name );
				if ( is_string( $value ) && self::script_url( $value ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Whether a value is a script URL (javascript:, vbscript:, livescript:) or holds one in url(), read as a browser
	 * reads it: character references decoded, also without semicolon, and whitespace and control characters dropped.
	 *
	 * @param string $value Value.
	 */
	private static function script_url( string $value ): bool {
		$value = (string) preg_replace_callback( '/&#(x[0-9a-f]+|[0-9]+);?/i', static fn( array $m ): string => (string) mb_chr( 'x' === strtolower( $m[1][0] ) ? (int) hexdec( substr( $m[1], 1 ) ) : (int) $m[1], 'UTF-8' ), $value );
		$plain = strtolower( (string) preg_replace( '/[\x00-\x20]+/', '', html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		return (bool) preg_match( '/(?:^|url\(["\']?)(?:java|vb|live)script:/', $plain );
	}

	/**
	 * Whether wp_kses_post() keeps the markup, apart from how it is spelled: see same_markup().
	 *
	 * @param string $html Markup.
	 */
	private static function kses_safe( string $html ): bool {
		add_filter( 'safecss_filter_attr_allow_css', array( self::class, 'allow_colors' ), 10, 2 );
		$kept = wp_kses_post( $html );
		remove_filter( 'safecss_filter_attr_allow_css', array( self::class, 'allow_colors' ), 10 );
		return self::same_markup( $kept, $html );
	}

	/**
	 * Whether two pieces of markup hold the same tags, attributes, values and text, read as the HTML API reads them:
	 * the order of attributes, entities, quotes, self-closing slashes and runs of white space do not count. Since
	 * WordPress 7.2 KSES writes URL attributes (href, src) after all others; a check of the markup as a string refused
	 * every image and every button whose URL came first, as core and the HTML API write them. Markup the HTML API
	 * cannot read to the end (an unclosed tag) never equals other markup.
	 *
	 * @param string $a Markup.
	 * @param string $b Markup.
	 */
	public static function same_markup( string $a, string $b ): bool {
		return self::canonical_markup( $a, true ) === self::canonical_markup( $b, true );
	}

	/**
	 * Markup as the HTML API reads it, for comparisons and hashes: tokens with tag names, attributes sorted by name,
	 * decoded values and text. Since WordPress 7.2 KSES sorts the attributes it keeps, so stored markup and the same
	 * markup as core or a pattern writes it differ as strings; compare or hash this instead, never the string.
	 * Markup the HTML API cannot read to the end (an unclosed tag) keeps its whole string, so it equals only itself.
	 *
	 * @param string $html  Markup.
	 * @param bool   $loose Also runs of white space in text and values count as one space (spelling KSES may change).
	 * @return list<array{0: string, 1: string|array<string, string>}>
	 */
	public static function canonical_markup( string $html, bool $loose = false ): array {
		$space  = static fn( string $text ): string => $loose ? (string) preg_replace( '/\s+/u', ' ', $text ) : $text;
		$tokens = new \WP_HTML_Tag_Processor( $html );
		$out    = array();
		while ( $tokens->next_token() ) {
			if ( '#tag' !== $tokens->get_token_type() ) {
				$out[] = array( (string) $tokens->get_token_type(), $space( (string) $tokens->get_modifiable_text() ) );
				continue;
			}
			$attrs = array();
			foreach ( (array) $tokens->get_attribute_names_with_prefix( '' ) as $name ) {
				$value          = $tokens->get_attribute( $name );
				$attrs[ $name ] = is_string( $value ) ? $space( $value ) : '';
			}
			ksort( $attrs );
			$out[] = array( ( $tokens->is_tag_closer() ? '/' : '' ) . $tokens->get_tag(), $attrs );
		}
		if ( $tokens->paused_at_incomplete_token() ) {
			$out[] = array( 'incomplete', $html );
		}
		return $out;
	}

	/**
	 * Lets a style declaration with rgb(), rgba(), hsl() or hsla() colors pass safecss_filter_attr(), which allows var()
	 * and calc() but no other parentheses. Only numbers, units, separators and none count as color arguments; the rest
	 * of the declaration meets the core check unchanged. Runs on safecss_filter_attr_allow_css during kses_safe() and the
	 * write in execute() only.
	 *
	 * @param bool   $allow Whether core allows the declaration.
	 * @param string $css   Declaration with url(), gradients, var() and calc() already removed.
	 */
	public static function allow_colors( $allow, $css ): bool {
		$rest = preg_replace( '/\b(?:rgba?|hsla?)\(\s*(?:[0-9.+%-]+(?:deg|turn|rad|grad)?|none|[\s,\/])*\)/i', '', (string) $css );
		return (bool) $allow || ( is_string( $rest ) && ! preg_match( '%[\\(&=}]|/\*%', $rest ) );
	}

	/**
	 * Findings of the registry checks with scope content and page, see Content_Checks::run(). The context has post,
	 * post_type, ability, the page kind and, for a new post, the template it will use; frame when the state names a page
	 * frame.
	 *
	 * @param Operation            $op    Operation.
	 * @param array<string, mixed> $after State after.
	 * @return list<array<string, mixed>>
	 */
	private static function check( Operation $op, array $after ): array {
		if ( $op->no_post() || self::json( $after ) ) {
			return array();
		}
		$context = array(
			'post'      => $op->post_id(),
			'post_type' => (string) $after['post_type'],
			'ability'   => $op->ability,
			// The bindings check reads a content model that waits in this package, see Content_Checks::bindings().
			'package'   => $op->package,
			// Title and excerpt for leitvia/ai-tells.
			'texts'     => array( $after['post_title'] ?? '', $after['post_excerpt'] ?? '' ),
		);
		if ( isset( $after['meta_input']['_wp_page_template'] ) ) {
			$context['template'] = (string) $after['meta_input']['_wp_page_template'];
		}
		// The page kind the write sets or the page has; a legal text keeps its wording, see Content_Checks::link_text().
		$context['kind'] = (string) ( $after['meta_input']['_leitvia_page_kind'] ?? ( $op->post_id() ? get_post_meta( $op->post_id(), '_leitvia_page_kind', true ) : '' ) );
		// The page frame the write gives the page counts, as the composition check reads it from the saved page later.
		if ( isset( $after['meta_input'][ Composition::FRAME_META ] ) ) {
			$context['frame'] = (string) $after['meta_input'][ Composition::FRAME_META ];
		}
		if ( isset( $after['meta_input'][ Composition::DESIGN_META ] ) ) {
			$context['design'] = (string) $after['meta_input'][ Composition::DESIGN_META ];
		}
		return array_merge( Content_Checks::run( (string) $after['post_content'], $context ), Abilities\Read_Audit::foreign_images( (string) $after['post_content'] ) );
	}

	/**
	 * Warnings of the token set checks (Compiler::check(), for example font_not_bundled) for a token set the operation
	 * creates or activates. check() skips JSON documents and Token_Sets::validate() keeps only errors, so without this
	 * an agent never heard of a font that falls back to the system font.
	 *
	 * @param Operation            $op    Operation.
	 * @param array<string, mixed> $after State after.
	 * @return list<array<string, mixed>>
	 */
	private static function token_warnings( Operation $op, array $after ): array {
		$doc = match ( true ) {
			isset( $op->target['token_set'] )                         => Compiler::document( (int) $op->target['token_set'] ),
			Token_Sets::POST_TYPE === ( $after['post_type'] ?? null ) => json_decode( (string) ( $after['meta_input'][ Token_Sets::META ] ?? '' ), true ),
			default                                                   => null,
		};
		return is_array( $doc ) ? array_values( wp_list_filter( Compiler::check( $doc ), array( 'severity' => 'warning' ) ) ) : array();
	}

	/**
	 * Warnings an add-on reports for a write, such as an article number another entry had. Like the token set warnings
	 * they come after the mode: reported in findings (and with the package), but they hold nothing back.
	 *
	 * @param Operation            $op     Operation.
	 * @param array<string, mixed> $before State before.
	 * @param array<string, mixed> $after  State after.
	 * @return list<array<string, mixed>>
	 */
	private static function addon_warnings( Operation $op, array $before, array $after ): array {
		/**
		 * Filters the warnings of a write. Return findings with check, severity warning and message; others are dropped.
		 *
		 * @param array<mixed>         $warnings Warnings, empty.
		 * @param Operation            $op       Operation.
		 * @param array<string, mixed> $before   State before.
		 * @param array<string, mixed> $after    State after.
		 */
		$warnings = (array) apply_filters( 'leitvia_studio_gateway_warnings', array(), $op, $before, $after );
		return array_values( array_filter( $warnings, static fn( $warning ): bool => is_array( $warning ) && 'warning' === ( $warning['severity'] ?? '' ) && '' !== (string) ( $warning['message'] ?? '' ) ) );
	}

	/**
	 * A rejection of a change that was checked against the state an open change package leaves for its target, not
	 * against the saved post: the message says so, data.package_key names the package. A repeated run of the same
	 * edits into that package then explains why find or a block is gone.
	 *
	 * @param \WP_Error $error Rejection of the change.
	 * @param string    $key   Package key.
	 */
	private static function in_package( \WP_Error $error, string $key ): \WP_Error {
		$data = $error->get_error_data();
		$data = ( is_array( $data ) ? $data : array() ) + array( 'package_key' => $key );
		/* translators: %s: key of the change package. */
		$note = sprintf( __( 'Checked against the state of the open change package %s, not against the saved post: an earlier operation of that package already changed it. Read that state with leitvia/get-package, or apply or discard the package before you repeat the change.', 'leitvia-studio' ), $key );
		return new \WP_Error( $error->get_error_code(), $error->get_error_message() . ' ' . $note, $data );
	}

	/**
	 * How the operation is carried out: package for "suggest" and for settings changes of users without
	 * manage_options; for "draft" new posts and changes to unpublished posts as drafts, everything public and new
	 * posts of NO_DRAFT as a package;
	 * for "autonomous" live, or a package when a check warned.
	 *
	 * @param Operation            $op       Operation.
	 * @param string               $level    Autonomy level.
	 * @param array<string, mixed> $before   State before.
	 * @param array<string, mixed> $after    State after.
	 * @param bool                 $warnings Whether checks warned.
	 */
	private static function mode( Operation $op, string $level, array $before, array $after, bool $warnings ): string {
		// Only people with manage_options change settings live; for agents a settings change waits for a person.
		if ( '' !== $op->option() && ! Gateway::is_person() ) {
			return 'package';
		}
		if ( 'autonomous' === $level ) {
			return $warnings ? 'package' : 'live';
		}
		// Terms and attributes have no draft; visitors see every change of one.
		if ( 'draft' !== $level || $op->no_post() ) {
			return 'package';
		}
		if ( $op->creates() && ! in_array( $after['post_type'], self::NO_DRAFT, true ) ) {
			return 'draft';
		}
		$public = in_array( $before['post_status'] ?? '', self::PUBLIC_STATUSES, true ) || in_array( $after['post_status'], self::PUBLIC_STATUSES, true );
		// An attachment has no draft (status inherit), and its caption shows under every published post with the image.
		$public = $public || ( 'attachment' === $after['post_type'] && (string) ( $before['post_excerpt'] ?? '' ) !== (string) ( $after['post_excerpt'] ?? '' ) );
		return $public ? 'package' : 'draft';
	}

	/**
	 * A rejection when the user may not make the post public or change the option, else null.
	 *
	 * @param Operation            $op       Operation.
	 * @param array<string, mixed> $before   State before.
	 * @param array<string, mixed> $after    State after.
	 * @param bool                 $rollback Whether the write restores a snapshot.
	 */
	private static function publish_denied( Operation $op, array $before, array $after, bool $rollback = false ): ?\WP_Error {
		$target = self::target( $op );
		if ( '' !== $op->option() ) {
			$allowed = current_user_can( 'manage_options' );
		} elseif ( $op->attribute() ) {
			// before() checked edit_product_terms, which covers values; name and sort order of the attribute itself are
			// settings of the taxonomy, as on the attributes screen of WooCommerce.
			$changes   = ( $before['attribute']['name'] ?? null ) !== ( $after['attribute']['name'] ?? null ) || ( $before['attribute']['order_by'] ?? null ) !== ( $after['attribute']['order_by'] ?? null );
			$attribute = wc_get_attribute( $op->attribute() );
			$taxonomy  = $attribute ? get_taxonomy( $attribute->slug ) : false;
			$allowed   = ! $changes || ( $taxonomy && current_user_can( $taxonomy->cap->manage_terms ) );
		} elseif ( $op->review() ) {
			// before() checked the capability WooCommerce asks for editing reviews. Without moderate_comments a write
			// only adds the stars a review lost (a rating where there was none); a new status, a new verified flag or
			// another rating changes what a customer said or how it counts, which is moderation.
			$old = (array) ( $before['review'] ?? array() );
			$new = (array) ( $after['review'] ?? array() );
			// A rollback puts back a state the review had.
			$allowed = $rollback || Commerce::may_moderate_reviews() || ( ( $old['status'] ?? null ) === ( $new['status'] ?? null ) && ( $old['verified'] ?? null ) === ( $new['verified'] ?? null ) && ( 0 === ( $old['rating'] ?? 0 ) || ( $old['rating'] ?? null ) === ( $new['rating'] ?? null ) ) );
		} elseif ( $op->no_post() ) {
			// before() checked edit_term.
			$allowed = true;
		} else {
			$publishes = in_array( $after['post_status'], self::PUBLIC_STATUSES, true ) && ! in_array( $before['post_status'] ?? '', self::PUBLIC_STATUSES, true );
			$object    = get_post_type_object( (string) $after['post_type'] );
			$allowed   = ! $publishes || ( $object && current_user_can( $object->cap->publish_posts ) );
		}
		if ( $allowed ) {
			return null;
		}
		if ( $op->attribute() || $op->review() ) {
			return Rejection::make( 'leitvia_forbidden', __( 'Your user may not change this object.', 'leitvia-studio' ), 403, 'capability', $target, '', 'never' );
		}
		return Rejection::make( 'leitvia_forbidden', __( 'Your user may not publish this.', 'leitvia-studio' ), 403, 'capability', $target, '', 'never' );
	}

	/**
	 * Writes the new state with a snapshot of the old one. Any error or exception restores the previous state. The hash
	 * of the result is read from what was stored, after core's filters ran.
	 *
	 * @param Operation            $op       Operation.
	 * @param array<string, mixed> $before   State before.
	 * @param array<string, mixed> $after    State after.
	 * @param array<string, mixed> $result   Result so far.
	 * @param bool                 $delete   Whether to delete the target post, the rollback of a post a package created.
	 * @param bool                 $snapshot Whether the write passes by KSES (a rollback, or stored blocks KSES would change).
	 * @param bool                 $rollback Whether the write restores a snapshot.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function execute( Operation $op, array $before, array $after, array $result, bool $delete = false, bool $snapshot = false, bool $rollback = false ) {
		$option = $op->option();
		$type   = match ( true ) {
			'' !== $option  => 'option',
			isset( $op->target['term'] ) => 'term',
			$op->attribute() > 0 => 'attribute',
			$op->review() > 0    => 'review',
			default              => (string) $after['post_type'],
		};
		$id = max( $op->post_id(), $op->term(), $op->attribute(), $op->review() );
		if ( ! $op->creates() && ! $op->creates_term() ) {
			$result['snapshot'] = Store::snapshot( $type, $id, $op->base_hash, $before, (int) $result['package'] );
			if ( ! $result['snapshot'] ) {
				return self::failed( $result['target'] );
			}
		}
		// The target remove of trash-content and delete-media, '' for a rollback, which writes the snapshot back.
		$remove = $rollback ? '' : (string) ( $op->target['remove'] ?? '' );
		if ( $delete && 'term' === $type ) {
			// The rollback of a term the package created.
			$term = get_term( $id );
			return $term instanceof \WP_Term && '' !== $term->taxonomy && true === wp_delete_term( $id, $term->taxonomy ) ? $result : self::failed( $result['target'] );
		}
		if ( $delete || 'delete' === $remove ) {
			// Forced: an attachment takes its files along, and agents cannot see the trash.
			return wp_delete_post( $id, true ) ? $result : self::failed( $result['target'] );
		}
		// A new attachment waits in the private area until now, see Packages::stash_file().
		$private = (string) ( $after['file'] ?? '' );
		// The file that replaces the one of an existing attachment takes its place after the write, see below.
		$swap = '' !== $private && ! $op->creates();
		if ( $swap ) {
			unset( $after['file'] );
		} elseif ( '' !== $private ) {
			$after = Packages::promote_file( $after );
			if ( ! $after ) {
				return self::failed( $result['target'] );
			}
		}
		$created = 0;
		$capture = static function ( $post_id ) use ( &$created ): void {
			$created = $created ? $created : (int) $post_id;
		};
		// New content goes through core's KSES like any write of a user without unfiltered_html; unsafe() rejected
		// before what KSES would change beyond entity and self-closing-tag spelling, with the same allow list, so KSES
		// keeps the content. The rgb(), rgba(), hsl() and hsla() colors that unsafe() accepts (allow_colors()) stay
		// allowed for this write as well. Whatever KSES still normalizes is what gets stored: the hash of the result is
		// read back from the post (hash() below), and later diffs, conflicts and snapshots start from that stored state.
		// A rollback and the restore after a failed write put back a snapshot of what was stored before, which may hold
		// markup a person with unfiltered_html wrote (a Custom HTML block on a page an agent replaced whole); KSES would
		// cut it, so only these writes pass by the KSES filter of post content. So do JSON documents (token sets, global
		// styles), which are no HTML: KSES would encode their strings, and unsafe_json() checked them instead.
		$html = ! $snapshot && ! self::json( $after );
		$kses = $html ? false : has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( false !== $kses ) {
			remove_filter( 'content_save_pre', 'wp_filter_post_kses', $kses );
		}
		if ( $html ) {
			add_filter( 'safecss_filter_attr_allow_css', array( self::class, 'allow_colors' ), 10, 2 );
		}
		$styles = has_filter( 'content_save_pre', 'wp_filter_global_styles_post' );
		if ( false !== $styles ) {
			remove_filter( 'content_save_pre', 'wp_filter_global_styles_post', $styles );
			add_filter( 'content_save_pre', array( self::class, 'filter_global_styles' ), $styles );
		}
		add_action( 'clean_post_cache', $capture, 1 );
		try {
			if ( self::MODEL_OPTION === $option ) {
				$failed = is_wp_error( Model::save( (array) $after['value'] ) );
			} elseif ( '' !== $option ) {
				self::write_option( $option, $after['value'] );
				$failed = false;
			} elseif ( $op->creates_term() ) {
				$id      = self::insert_term( (string) $op->target['taxonomy'], (array) $after['term'] );
				$created = $id;
				$failed  = ! $id;
			} elseif ( $op->term() ) {
				$failed = ! self::update_term( $id, (array) $after['term'] );
			} elseif ( $op->attribute() ) {
				$failed = ! Commerce::save_attribute( $id, (array) $after['attribute'] );
			} elseif ( $op->review() ) {
				$failed = ! Commerce::save_review( $id, (array) $after['review'] );
			} elseif ( isset( $op->target['token_set'] ) ) {
				// The compiler writes the same presets the change computed, plus the active set and its drift hash.
				$activated = Compiler::activate( (int) $op->target['token_set'] );
				$id        = is_wp_error( $activated ) ? 0 : (int) ( \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() )['ID'] ?? 0 );
				$failed    = ! $id;
			} else {
				$written = match ( true ) {
					// Core's trash keeps the status for the trash screen, frees the slug and empties the trash after
					// EMPTY_TRASH_DAYS; its untrash brings the comments back before the snapshot is written.
					'trash' === $remove        => wp_trash_post( $id ) ? $id : 0,
					$rollback && isset( $op->target['remove'] ) && 'trash' === get_post_status( $id ) => wp_untrash_post( $id ) ? self::update( $id, $after ) : 0,
					! $op->creates()           => self::update( $id, $after ),
					isset( $after['product'] ) => Commerce::create( $after ),
					default                    => wp_insert_post( wp_slash( Content::prepare( 0, $after ) ), true ),
				};
				$id     = is_wp_error( $written ) ? 0 : (int) $written;
				$failed = ! $id || ( $op->creates() && ! ( Content::set_terms( $id, $after ) && Content::set_rows( $id, $after ) && Languages::write( $id, $after ) ) );
			}
		} catch ( \Throwable $e ) {
			$failed = true;
		}
		remove_action( 'clean_post_cache', $capture, 1 );
		remove_filter( 'safecss_filter_attr_allow_css', array( self::class, 'allow_colors' ), 10 );
		if ( false !== $styles ) {
			remove_filter( 'content_save_pre', array( self::class, 'filter_global_styles' ), $styles );
			add_filter( 'content_save_pre', 'wp_filter_global_styles_post', $styles );
		}
		// A save that drops block attributes (core's KSES parses JSON that lost its backslashes as no attributes at
		// all) never passes silently: the write fails and names what got lost.
		$lost = $failed || $snapshot || $op->no_post() || self::json( $after ) || ! is_string( $after['post_content'] ?? null ) ? array() : self::lost_attributes( (string) $after['post_content'], (string) get_post_field( 'post_content', $id, 'raw' ) );
		if ( ! $lost && ! $failed && ! $snapshot && isset( $after['product'] ) ) {
			$lost = self::lost_attributes( (string) $after['post_excerpt'], (string) get_post_field( 'post_excerpt', $id, 'raw' ) );
		}
		$failed = $failed || (bool) $lost;
		// Only now that the write went through the old file goes: Packages::swap_file() deletes it with its sizes and
		// makes the metadata anew.
		$failed = $failed || ( $swap && ! Packages::swap_file( $id, $private ) );
		if ( $failed ) {
			self::without_kses( static fn() => self::restore( $op, $before, $created ) );
			if ( '' !== $private && ! $swap ) {
				wp_delete_file( (string) $after['file'] );
			}
		} elseif ( '' !== $private ) {
			Packages::discard_file( array( 'file' => $private ) );
			// The smaller sizes core makes on upload, so the image gets a srcset and phones load a small file; for a
			// video its length and size, as on upload.
			if ( $id && ! $swap && ( wp_attachment_is_image( $id ) || wp_attachment_is( 'video', $id ) ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, (string) $after['file'] ) );
			}
			// A plugin that fills the alt text of a new upload from its file name (on add_attachment or with the
			// metadata) writes after core stored the one of the operation: the alt text the operation names stays.
			$alt = $after['meta_input']['_wp_attachment_image_alt'] ?? '';
			if ( $id && ! $swap && is_string( $alt ) && '' !== $alt && get_post_meta( $id, '_wp_attachment_image_alt', true ) !== $alt ) {
				update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
			}
		}
		if ( false !== $kses ) {
			add_filter( 'content_save_pre', 'wp_filter_post_kses', $kses );
		}
		if ( $lost ) {
			return Rejection::make( 'leitvia_attributes_lost', __( 'Saving would drop attributes of these blocks, so nothing was changed. Send each block comment with its attributes as valid JSON, as serialize_block() writes it.', 'leitvia-studio' ), 422, 'attributes', $result['target'], '', 'once', array( 'lost' => $lost ) );
		}
		if ( $failed ) {
			return self::failed( $result['target'] );
		}
		if ( $op->creates() || $op->creates_term() ) {
			$result['target'][ $op->creates() ? 'post' : 'term' ] = $id;
			$result['snapshot']                                   = Store::snapshot( $type, $id, '', array(), (int) $result['package'] );
		}
		$result['hash'] = self::hash( $op, $id );
		return $result;
	}

	/**
	 * Attributes of the blocks of the sent markup that the stored markup lacks, per block in document order: block
	 * name, its position among all blocks (from 0) and the dotted keys; empty when every attribute arrived. A block
	 * the stored markup lacks lists all its keys. Added attributes (the block IDs) do not count.
	 *
	 * @param string $sent   Block markup of the write.
	 * @param string $stored Block markup as stored.
	 * @return list<array{block: string, index: int, attributes: list<string>}>
	 */
	public static function lost_attributes( string $sent, string $stored ): array {
		if ( ! str_contains( $sent, '<!-- wp:' ) ) {
			return array();
		}
		$flat  = static function ( array $blocks ) use ( &$flat ): array {
			$out = array();
			foreach ( $blocks as $block ) {
				if ( null !== $block['blockName'] ) {
					$out[] = $block;
				}
				array_push( $out, ...$flat( (array) $block['innerBlocks'] ) );
			}
			return $out;
		};
		$keys  = static function ( array $want, array $have, string $prefix ) use ( &$keys ): array {
			$missing = array();
			foreach ( $want as $key => $value ) {
				if ( ! array_key_exists( $key, $have ) ) {
					$missing[] = $prefix . $key;
				} elseif ( is_array( $value ) && is_array( $have[ $key ] ) ) {
					array_push( $missing, ...$keys( $value, $have[ $key ], $prefix . $key . '.' ) );
				}
			}
			return $missing;
		};
		$after = $flat( parse_blocks( $stored ) );
		$lost  = array();
		foreach ( $flat( parse_blocks( $sent ) ) as $index => $block ) {
			$same    = ( $after[ $index ]['blockName'] ?? null ) === $block['blockName'];
			$missing = $keys( (array) $block['attrs'], $same ? (array) $after[ $index ]['attrs'] : array(), '' );
			if ( $missing || ! $same ) {
				$lost[] = array(
					'block'      => (string) $block['blockName'],
					'index'      => $index,
					'attributes' => $missing,
				);
			}
		}
		return $lost;
	}

	/**
	 * Runs a write that puts back stored content, with the KSES filter of post content off for its duration.
	 *
	 * @param callable $write Write.
	 */
	private static function without_kses( callable $write ): void {
		$kses = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( false !== $kses ) {
			remove_filter( 'content_save_pre', 'wp_filter_post_kses', $kses );
		}
		try {
			$write();
		} finally {
			if ( false !== $kses ) {
				add_filter( 'content_save_pre', 'wp_filter_post_kses', $kses );
			}
		}
	}

	/**
	 * Writes fields of an existing post over its current row, so author, dates, MIME type, ping status and the other
	 * fields a state does not hold stay. page_template stays out: wp_insert_post() would validate it against the page
	 * templates again, which block templates of the theme may not pass. A write that changes meta only (update-seo,
	 * set-alt-text) writes the meta it changes and does not save the post again, see update_meta().
	 *
	 * @param int                  $id     Post ID.
	 * @param array<string, mixed> $fields Fields.
	 * @return int|\WP_Error
	 */
	private static function update( int $id, array $fields ) {
		if ( isset( $fields['product'] ) && Commerce::handles( (string) get_post_type( $id ) ) ) {
			return Commerce::save( $id, $fields );
		}
		$current = self::state( $id );
		// Stored states went through JSON, so the comparison is loose.
		if ( isset( $current['meta_input'], $fields['meta_input'] ) && array_diff_key( $current, array( 'meta_input' => true ) ) == array_diff_key( $fields, array( 'meta_input' => true ) ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- See above.
			return self::update_meta( $id, (array) $current['meta_input'], $fields );
		}
		$row      = array_diff_key( (array) get_post( $id, ARRAY_A ), array_flip( array( 'page_template', 'ancestors', 'post_category', 'tags_input' ) ) );
		$prepared = Content::prepare( $id, $fields );
		// Empty meta prepare() left out that the post has goes, so an empty value or a rollback to a key the post did not
		// have deletes it. Only what was there before the write: meta a hook adds during it (former_skus of an add-on) stays.
		$gone    = array_filter( array_keys( array_diff_key( (array) ( $fields['meta_input'] ?? array() ), (array) ( $prepared['meta_input'] ?? array() ) ) ), static fn( $key ): bool => metadata_exists( 'post', $id, (string) $key ) );
		$written = wp_insert_post( wp_slash( array( 'ID' => $id ) + $prepared + $row ), true );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		foreach ( $gone as $key ) {
			delete_post_meta( $id, (string) $key );
		}
		return Content::set_terms( $id, $fields ) && Content::set_rows( $id, $fields ) && Languages::write( $id, $fields ) ? $written : self::failed( array( 'post' => $id ) );
	}

	/**
	 * Writes the meta keys of a state whose value differs from the stored one, without saving the post: a save would
	 * let plugins act on it, such as Polylang copying date, order and parent onto the translations, which changes their
	 * hashes and the date visitors see. An empty value deletes the key, as in update(); as with the meta_input of
	 * wp_insert_post(), the result of each meta write is not checked.
	 *
	 * @param int                  $id      Post ID.
	 * @param array<string, mixed> $current Meta of the current state.
	 * @param array<string, mixed> $fields  Fields with meta_input.
	 */
	private static function update_meta( int $id, array $current, array $fields ): int {
		$kept = (array) ( Content::prepare( $id, $fields )['meta_input'] ?? array() );
		foreach ( (array) $fields['meta_input'] as $key => $value ) {
			$key = (string) $key;
			if ( ( $current[ $key ] ?? null ) == $value ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Stored states went through JSON.
				continue;
			}
			if ( array_key_exists( $key, $kept ) ) {
				update_post_meta( $id, $key, wp_slash( $value ) );
			} else {
				delete_post_meta( $id, $key );
			}
		}
		clean_post_cache( $id );
		return $id;
	}

	/**
	 * Runs a write of a term (wp_insert_term(), wp_update_term()) with the description kept as HTML. A description is
	 * the intro of an archive with paragraphs, headings and lists. Core cuts it to the short list of comment tags; it
	 * gets the list of post content instead, which the caller checked it against before.
	 *
	 * @param callable $write Write of the term.
	 * @return mixed What the write returns.
	 */
	public static function write_term( callable $write ) {
		$kses = has_filter( 'pre_term_description', 'wp_filter_kses' );
		if ( false !== $kses ) {
			remove_filter( 'pre_term_description', 'wp_filter_kses', $kses );
			add_filter( 'pre_term_description', 'wp_filter_post_kses', $kses );
		}
		try {
			return $write();
		} finally {
			if ( false !== $kses ) {
				remove_filter( 'pre_term_description', 'wp_filter_post_kses', $kses );
				add_filter( 'pre_term_description', 'wp_filter_kses', $kses );
			}
		}
	}

	/**
	 * Writes the fields of a term and the meta keys of TERM_META for its taxonomy.
	 *
	 * @param int                  $id     Term ID.
	 * @param array<string, mixed> $fields Term fields, see term_state().
	 */
	private static function update_term( int $id, array $fields ): bool {
		$term = get_term( $id );
		if ( ! $term instanceof \WP_Term ) {
			return false;
		}
		$args    = array_intersect_key( $fields, array_flip( self::TERM_FIELDS ) );
		$updated = self::write_term( static fn() => wp_update_term( $id, $term->taxonomy, wp_slash( $args ) ) );
		if ( is_wp_error( $updated ) ) {
			return false;
		}
		foreach ( self::term_meta( $term->taxonomy ) as $key ) {
			if ( array_key_exists( $key, $fields ) && '' === (string) $fields[ $key ] ) {
				delete_term_meta( $id, $key );
			} elseif ( array_key_exists( $key, $fields ) ) {
				update_term_meta( $id, $key, (string) $fields[ $key ] );
			}
		}
		return true;
	}

	/**
	 * Creates a term with the fields of its state and the meta keys of its taxonomy that are set.
	 *
	 * @param string               $taxonomy Taxonomy.
	 * @param array<string, mixed> $fields   Term fields, see term_state().
	 * @return int Term ID, 0 when core refused it.
	 */
	private static function insert_term( string $taxonomy, array $fields ): int {
		$args = array_intersect_key( $fields, array_flip( array( 'slug', 'description', 'parent' ) ) );
		$made = self::write_term( static fn() => wp_insert_term( wp_slash( (string) ( $fields['name'] ?? '' ) ), $taxonomy, wp_slash( $args ) ) );
		if ( ! is_array( $made ) ) {
			return 0;
		}
		$id   = (int) $made['term_id'];
		$meta = array_filter( array_intersect_key( $fields, array_flip( self::term_meta( $taxonomy ) ) ), static fn( $value ): bool => '' !== (string) $value );
		return ! $meta || self::update_term( $id, $meta ) ? $id : 0;
	}

	/**
	 * Writes an option. A site setting of the content model without a value before (false, as a rollback puts it back)
	 * is deleted: its sanitize callback would refuse false and keep the value of the write. An option of the settings
	 * register is replaced whole, as its sanitizing merges and would keep keys set after the snapshot.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Value.
	 */
	private static function write_option( string $option, $value ): void {
		if ( Registry::replace( $option, $value ) ) {
			return;
		}
		if ( false === $value && self::model_setting( $option ) ) {
			delete_option( $option );
			return;
		}
		update_option( $option, $value );
		// The cache keeps the sanitized value with its PHP type (absint of page_on_front gives an int), the next request
		// reads a string from the database. Read back now, so the hash after the write is the one a rollback sees later.
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( $option, 'options' );
	}

	/**
	 * Restores the state before a failed write: the old post fields or option value, or deletes a half-created post or term.
	 *
	 * @param Operation            $op      Operation.
	 * @param array<string, mixed> $before  State before.
	 * @param int                  $created ID of a post or term created before the failure, 0 for none.
	 */
	private static function restore( Operation $op, array $before, int $created ): void {
		try {
			if ( self::MODEL_OPTION === $op->option() ) {
				Model::save( (array) $before['value'] );
			} elseif ( '' !== $op->option() ) {
				self::write_option( $op->option(), $before['value'] );
			} elseif ( $op->creates_term() ) {
				$term = $created ? get_term( $created ) : null;
				if ( $term instanceof \WP_Term && '' !== $term->taxonomy ) {
					wp_delete_term( $created, $term->taxonomy );
				}
			} elseif ( $op->term() ) {
				self::update_term( $op->term(), (array) $before['term'] );
			} elseif ( $op->attribute() ) {
				Commerce::save_attribute( $op->attribute(), (array) $before['attribute'] );
			} elseif ( $op->review() ) {
				Commerce::save_review( $op->review(), (array) $before['review'] );
			} elseif ( $op->creates() ) {
				if ( $created ) {
					wp_delete_post( $created, true );
				}
			} else {
				self::update( $op->post_id(), $before );
			}
		} catch ( \Throwable $e ) {
			// The snapshot keeps the previous state for a person to restore.
			unset( $e );
		}
	}

	/**
	 * Saves global styles with filter_global_styles() in place of the filter of core.
	 *
	 * @param int          $id   Post of the global styles.
	 * @param array<mixed> $data Theme.json data.
	 * @return int|\WP_Error
	 */
	public static function save_global_styles( int $id, array $data ) {
		$styles = has_filter( 'content_save_pre', 'wp_filter_global_styles_post' );
		if ( false !== $styles ) {
			remove_filter( 'content_save_pre', 'wp_filter_global_styles_post', $styles );
			add_filter( 'content_save_pre', array( self::class, 'filter_global_styles' ), $styles );
		}
		try {
			return wp_update_post(
				wp_slash(
					array(
						'ID'           => $id,
						'post_content' => (string) wp_json_encode( $data ),
					)
				),
				true
			);
		} finally {
			if ( false !== $styles ) {
				remove_filter( 'content_save_pre', array( self::class, 'filter_global_styles' ), $styles );
				add_filter( 'content_save_pre', 'wp_filter_global_styles_post', $styles );
			}
		}
	}

	/**
	 * Core's filter of global styles for users without unfiltered_html, which also drops shadows with rgb() colors, see
	 * allow_colors(), and settings.custom: the font weights and the icon line width of a token set, the inverse colors of
	 * a dark variation. Those come back when they are plain values, which core prints as CSS custom properties.
	 *
	 * @param string $content Slashed content.
	 */
	public static function filter_global_styles( $content ): string {
		$colors = has_filter( 'safecss_filter_attr_allow_css', array( self::class, 'allow_colors' ) );
		add_filter( 'safecss_filter_attr_allow_css', array( self::class, 'allow_colors' ), 10, 2 );
		$filtered = wp_filter_global_styles_post( $content );
		if ( false === $colors ) {
			remove_filter( 'safecss_filter_attr_allow_css', array( self::class, 'allow_colors' ), 10 );
		}
		$custom = json_decode( wp_unslash( (string) $content ), true )['settings']['custom'] ?? null;
		$data   = json_decode( wp_unslash( (string) $filtered ), true );
		if ( ! is_array( $custom ) || ! is_array( $data ) || empty( $data['isGlobalStylesUserThemeJSON'] ) ) {
			return $filtered;
		}
		$plain  = static function ( array $values ) use ( &$plain ): array {
			$kept = array();
			foreach ( $values as $key => $value ) {
				$value = is_array( $value ) ? $plain( $value ) : $value;
				$safe  = is_array( $value ) ? array() !== $value : ( is_int( $value ) || is_float( $value ) || ( is_string( $value ) && preg_match( '/^[^<>{};\\\\]*$/', $value ) && ! preg_match( '/url\s*\(|expression\s*\(/i', $value ) ) );
				if ( $safe && preg_match( '/^[\w-]+$/', (string) $key ) ) {
					$kept[ $key ] = $value;
				}
			}
			return $kept;
		};
		$custom = $plain( $custom );
		if ( $custom ) {
			$data['settings']['custom'] = $custom;
		}
		return wp_slash( (string) wp_json_encode( $data ) );
	}

	/**
	 * Whether the state is theme.json data, see JSON_TYPES.
	 *
	 * @param array<string, mixed> $state State of a post.
	 */
	private static function json( array $state ): bool {
		return in_array( $state['post_type'] ?? '', self::JSON_TYPES, true );
	}

	/**
	 * Why theme.json content may not be written: no JSON object, or custom CSS from a user who may not edit CSS; null
	 * when it is safe.
	 *
	 * @param string $content Content.
	 * @return array{block: string, reason: string}|null
	 */
	private static function unsafe_json( string $content ): ?array {
		$data = json_decode( $content, true );
		if ( ! is_array( $data ) || array_is_list( $data ) ) {
			return array(
				'block'  => '',
				'reason' => 'json',
			);
		}
		$css = false;
		array_walk_recursive(
			$data,
			static function ( $value, $key ) use ( &$css ): void {
				$css = $css || 'css' === $key;
			}
		);
		return $css && ! current_user_can( 'edit_css' ) ? array(
			'block'  => '',
			'reason' => 'css',
		) : null;
	}

	/**
	 * ID of the open package with the operation's key that already holds the same change, 0 for none; repeating a
	 * task adds nothing twice.
	 *
	 * @param Operation            $op    Operation.
	 * @param array<string, mixed> $after State after.
	 */
	private static function queued( Operation $op, array $after ): int {
		$id = '' !== $op->package ? Packages::find( $op->package ) : 0;
		foreach ( $id ? Packages::operations( $id ) : array() as $entry ) {
			// Loose comparison: the stored entry went through JSON.
			if ( ( $entry['ability'] ?? '' ) === $op->ability && ( $entry['target'] ?? null ) == $op->target && ( $entry['state'] ?? null ) == $after ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
				return $id;
			}
		}
		return 0;
	}

	/**
	 * Whether two states are equal regardless of key order, of JSON spelling, of the block IDs core adds on save
	 * (Block_Ids) and of the order of HTML attributes in block markup (canonical_markup(), KSES of WordPress 7.2 sorts
	 * them); types count, so a doubtful case is a change.
	 *
	 * @param array<mixed> $a State.
	 * @param array<mixed> $b State.
	 */
	private static function same( array $a, array $b ): bool {
		$sort  = static function ( array $value ) use ( &$sort ): array {
			ksort( $value );
			return array_map( static fn( $item ) => is_array( $item ) ? $sort( $item ) : $item, $value );
		};
		$strip = static function ( array $blocks ) use ( &$strip ): array {
			foreach ( $blocks as &$block ) {
				unset( $block['attrs']['metadata']['leitviaId'] );
				if ( array() === ( $block['attrs']['metadata'] ?? null ) ) {
					unset( $block['attrs']['metadata'] );
				}
				$block['innerHTML']    = self::canonical_markup( (string) $block['innerHTML'] );
				$block['innerContent'] = array_map( static fn( $piece ) => is_string( $piece ) ? self::canonical_markup( $piece ) : $piece, (array) $block['innerContent'] );
				$block['innerBlocks']  = $strip( (array) $block['innerBlocks'] );
			}
			return $blocks;
		};
		$plain = static function ( array $state ) use ( $strip ): array {
			// Theme.json content compares as data: core re-encodes it on save for users without unfiltered_html (key order,
			// escaped slashes), which every site admin of a multisite network is. It also drops what it holds insecure
			// (block style variations), so both sides go through that filter before they compare.
			$json = self::json( $state ) && is_string( $state['post_content'] ?? null ) ? $state['post_content'] : null;
			if ( null !== $json && false !== has_filter( 'content_save_pre', 'wp_filter_global_styles_post' ) ) {
				$json = wp_unslash( self::filter_global_styles( wp_slash( $json ) ) );
			}
			$json = null === $json ? null : json_decode( $json, true );
			if ( is_array( $json ) ) {
				$state['post_content'] = $json;
			} elseif ( is_string( $state['post_content'] ?? null ) && str_contains( $state['post_content'], '<!-- wp:' ) ) {
				$state['post_content'] = $strip( parse_blocks( $state['post_content'] ) );
			}
			return $state;
		};
		return $sort( $plain( $a ) ) === $sort( $plain( $b ) );
	}

	/**
	 * Rejection leitvia_execution_failed.
	 *
	 * @param array<string, mixed> $target Target.
	 */
	private static function failed( array $target ): \WP_Error {
		return Rejection::make( 'leitvia_execution_failed', __( 'The change could not be saved; nothing was changed. Try again later.', 'leitvia-studio' ), 500, 'execution', $target, '', 'never' );
	}
}
