<?php
/**
 * State, pages, redirect and routes of the setup assistant.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Setup;

use LeitviaStudio\Admin\Admin;
use LeitviaStudio\Gateway\Recipes;
use LeitviaStudio\Settings\Docs;
use LeitviaStudio\Settings\Registry;
use LeitviaStudio\Tokens\Look;

defined( 'ABSPATH' ) || exit;

/**
 * The setup assistant is a hidden full-screen page (admin.php?page=leitvia-setup); the page Start of the menu opens it
 * again. After a single activation of Studio by a person who may manage options it opens once by itself, never after
 * a bulk activation, in the network admin, through WP-CLI, AJAX or REST, or when the person finished or skipped it.
 * The option leitvia_studio_setup holds the state: '' (never opened), started, skipped or done.
 */
final class Setup {

	/**
	 * Option with the state.
	 */
	public const OPTION = 'leitvia_studio_setup';

	/**
	 * States the routes accept; '' is the state before the first visit.
	 */
	public const STATES = array( 'started', 'skipped', 'done' );

	/**
	 * Page slug of the assistant.
	 */
	public const PAGE = 'leitvia-setup';

	/**
	 * Page slug of Start.
	 */
	public const START = Admin::START_SLUG;

	/**
	 * Transient with the ID of the user who activated Studio, read once on the next admin request.
	 */
	public const REDIRECT = '_leitvia_studio_setup_redirect';

	/**
	 * Steps of the assistant and their anchors on the doc page setup. A step of an add-on links to the anchor of its name.
	 */
	private const DOCS = array(
		'start'    => 'start',
		'look'     => 'look',
		'identity' => 'name-and-logo',
		'company'  => 'company',
		'pages'    => 'pages',
	);

	/**
	 * State of the assistant: '', started, skipped or done.
	 */
	public static function state(): string {
		$state = get_option( self::OPTION, '' );
		return in_array( $state, self::STATES, true ) ? $state : '';
	}

	/**
	 * Remembers who activated Studio, for one redirect on the next admin request. Runs on activation; a network wide
	 * activation, WP-CLI, AJAX and REST leave no mark.
	 *
	 * @param bool $network_wide Whether the plugin is activated for the whole network.
	 */
	public static function activate( bool $network_wide = false ): void {
		// AJAX (dependency cards of the plugins screen) and REST (wp/v2/plugins) activate without a page to leave.
		if ( $network_wide || ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_ajax() || wp_is_serving_rest_request() || ! get_current_user_id() ) {
			return;
		}
		set_transient( self::REDIRECT, get_current_user_id(), MINUTE_IN_SECONDS );
	}

	/**
	 * Whether this request of a user opens the assistant after the activation: the user activated Studio alone (not in
	 * bulk), may manage options, is not in the network admin, CLI or an AJAX request, and has neither finished nor
	 * skipped the assistant.
	 *
	 * @param int                  $user_id       User of the request.
	 * @param array<string, mixed> $query         Query arguments of the request.
	 * @param bool                 $network_admin Whether the request is in the network admin.
	 * @param bool                 $cli           Whether the request runs in WP-CLI.
	 * @param bool                 $ajax          Whether the request is an AJAX or REST request.
	 */
	public static function should_redirect( int $user_id, array $query, bool $network_admin, bool $cli, bool $ajax ): bool {
		return $user_id > 0
			&& (int) get_transient( self::REDIRECT ) === $user_id
			&& ! isset( $query['activate-multi'] )
			&& ! $network_admin && ! $cli && ! $ajax
			&& user_can( $user_id, 'manage_options' )
			&& in_array( self::state(), array( '', 'started' ), true );
	}

	/**
	 * Opens the assistant once after the activation. The mark goes on the first admin request that is no AJAX
	 * request, whether it redirects or not. Runs on admin_init.
	 */
	public static function maybe_redirect(): void {
		$ajax = wp_doing_ajax() || wp_is_serving_rest_request();
		if ( $ajax || false === get_transient( self::REDIRECT ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads whether this was a bulk activation.
		$redirect = self::should_redirect( get_current_user_id(), wp_unslash( $_GET ), is_network_admin(), defined( 'WP_CLI' ) && WP_CLI, $ajax );
		delete_transient( self::REDIRECT );
		if ( $redirect && wp_safe_redirect( leitvia_studio_setup_url() ) ) {
			exit;
		}
	}

	/**
	 * Saves the state.
	 *
	 * @param string $state started, skipped or done.
	 */
	public static function set_state( string $state ): void {
		if ( in_array( $state, self::STATES, true ) ) {
			// The literal name (self::OPTION) is what tests/unit/settings-scan.test.mjs allows.
			update_option( 'leitvia_studio_setup', $state );
		}
	}

	/**
	 * Adds the assistant as a page without a menu entry. Runs on admin_menu.
	 */
	public static function register_page(): void {
		$hook = add_submenu_page( '', __( 'Setup', 'leitvia-studio' ), __( 'Setup', 'leitvia-studio' ), 'manage_options', self::PAGE, array( self::class, 'render' ) );
		if ( $hook ) {
			add_action( 'load-' . $hook, array( self::class, 'load' ) );
		}
	}

	/**
	 * Before the assistant renders: the state becomes started on the first visit, the body gets the full-screen class
	 * and the browser a title. Runs on load-{hook}.
	 */
	public static function load(): void {
		if ( '' === self::state() ) {
			self::set_state( 'started' );
		}
		// A page without a menu entry has no title of its own in admin-header.php.
		$GLOBALS['title'] = __( 'Setup', 'leitvia-studio' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The title of the admin page.
		add_filter( 'admin_body_class', static fn( string $classes ): string => $classes . ' leitvia-setup-fullscreen' );
	}

	/**
	 * Adds the assistant to the add-on screens that get the Studio stylesheet. Runs on leitvia_studio_framed_pages.
	 *
	 * @param mixed $pages Page slugs.
	 * @return array<mixed>
	 */
	public static function framed( $pages ): array {
		return array_merge( (array) $pages, array( self::PAGE ) );
	}

	/**
	 * The frame of the assistant; without JavaScript a sentence and links to Start and Settings.
	 */
	public static function render(): void {
		printf(
			'<div id="leitvia-setup-root" class="leitvia-setup"><p>%1$s</p><p><a href="%2$s">%3$s</a> | <a href="%4$s">%5$s</a></p></div>',
			esc_html__( 'The setup assistant needs JavaScript. You can set up the site under Start and Settings as well.', 'leitvia-studio' ),
			esc_url( leitvia_studio_start_url() ),
			esc_html__( 'Start', 'leitvia-studio' ),
			esc_url( admin_url( 'admin.php?page=leitvia-studio-settings' ) ),
			esc_html__( 'Settings', 'leitvia-studio' )
		);
	}

	/**
	 * Loads the data of the assistant (window.leitviaSetup) with the Studio API, the media modal and the assistant
	 * (build/setup.js), and lets add-ons load their steps and starting points. Runs on admin_enqueue_scripts.
	 */
	public static function enqueue(): void {
		if ( self::PAGE !== ( $GLOBALS['plugin_page'] ?? '' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_script( 'leitvia-studio-api' );
		wp_add_inline_script( 'leitvia-studio-api', 'window.leitviaSetup = ' . wp_json_encode( self::client_data( get_current_user_id() ) ) . ';', 'before' );
		wp_enqueue_media();
		$asset_file = dirname( LEITVIA_STUDIO_FILE ) . '/build/setup.asset.php';
		if ( is_readable( $asset_file ) ) {
			$asset = require $asset_file;
			$url   = plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'build/';
			wp_enqueue_script( 'leitvia-studio-setup', $url . 'setup.js', array_merge( $asset['dependencies'], array( 'leitvia-studio-api' ) ), $asset['version'], true );
			wp_set_script_translations( 'leitvia-studio-setup', 'leitvia-studio' );
			// After the Studio stylesheet of framed pages (Admin::enqueue()), whose link and focus rules it refines.
			wp_enqueue_style( 'leitvia-studio-setup', $url . 'style-setup.css', array( 'leitvia-studio-admin' ), $asset['version'] );
			wp_style_add_data( 'leitvia-studio-setup', 'rtl', 'replace' );
		}
		/**
		 * Fires on the page of the setup assistant, for add-ons that add steps or starting points with
		 * window.leitviaStudio.registerSetupStep() and registerSetupStarter(). Their script depends on leitvia-studio-api.
		 */
		do_action( 'leitvia_studio_setup_enqueue' );
	}

	/**
	 * Data of the assistant: draft, key and preview addresses, recipes of Studio, look choices, the fields of the
	 * settings register the assistant asks for, state, step, the addresses it links to and the brand of its head.
	 *
	 * @param int $user User ID.
	 * @return array<string, mixed>
	 */
	public static function client_data( int $user ): array {
		$draft    = Draft::get( $user );
		$key      = Draft::key( $user );
		$settings = Registry::client_data( $user );
		$fields   = array();
		foreach ( $settings['sections'] as $section ) {
			foreach ( $section['fields'] as $field ) {
				if ( '' !== $field['wizard'] ) {
					$fields[] = $field + array( 'section' => $section['id'] );
				}
			}
		}
		$locale = get_user_locale( $user );
		$brand  = leitvia_studio_brand();
		// The Leitvia logo under the default brand; another brand shows its logo or, without one, its name.
		$leitvia = '' === $brand['logo_url'] && __( 'Leitvia Studio', 'leitvia-studio' ) === $brand['name'];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which step to open.
		$step = sanitize_key( wp_unslash( (string) ( $_GET['step'] ?? '' ) ) );
		return array(
			'draft'    => $draft,
			'key'      => $key,
			'previews' => Draft::previews( $draft, $key ),
			'recipes'  => self::recipes(),
			'look'     => Look::choices(),
			'fonts'    => \LeitviaStudio\Tokens\Fonts::state(),
			'fields'   => $fields,
			'settings' => $settings,
			'state'    => self::state(),
			'step'     => $step,
			'startUrl' => leitvia_studio_start_url(),
			'siteUrl'  => home_url( '/' ),
			'adminUrl' => admin_url(),
			'proUrl'   => Admin::pro_url( $locale ),
			'showPro'  => $settings['proTab'],
			'docs'     => array_map( static fn( string $anchor ): string => Docs::url( 'setup#' . $anchor, $locale ), self::DOCS ),
			'docsPage' => Docs::url( 'setup', $locale ),
			'patterns' => self::patterns(),
			'proKits'  => self::pro_kits(),
			'logo'     => self::logo( (int) $draft['identity']['logo'] ),
			'brand'    => array(
				'name'  => $brand['name'],
				'logo'  => $leitvia ? plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'assets/leitvia-logo-dark.svg' : $brand['logo_url'],
				'alt'   => $leitvia ? __( 'Leitvia', 'leitvia-studio' ) : $brand['name'],
				'width' => $leitvia ? 97 : 0,
			),
		);
	}

	/**
	 * The advertising list of the kits a Pro add-on brings, for the greyed cards of step 1: a fixed list with a title, a
	 * sentence and the starting image (assets/setup/kits/<slug>.webp, '' while it is missing) of each. No kit data
	 * beyond this; the real kits come from the add-on's starting points and replace these cards.
	 *
	 * @return list<array{slug: string, title: string, description: string, image: string}>
	 */
	public static function pro_kits(): array {
		$kits = array(
			'association'      => array( __( 'Association and club', 'leitvia-studio' ), __( 'Events as an agenda, membership fees as cards, the board by position and donations by transfer.', 'leitvia-studio' ) ),
			'events'           => array( __( 'Events and conference', 'leitvia-studio' ), __( 'A countdown to the doors, the programme by day, speakers with their talks, tickets as cards and the venue.', 'leitvia-studio' ) ),
			'health-practice'  => array( __( 'Medical practice', 'leitvia-studio' ), __( 'Opens with phone number and opening hours, then services, team, a map behind consent and a page in easy language.', 'leitvia-studio' ) ),
			'law-firm'         => array( __( 'Law firm', 'leitvia-studio' ), __( 'Laid out like a letterhead, with practice areas as a numbered index, team roles and legal guides.', 'leitvia-studio' ) ),
			'portfolio'        => array( __( 'Agency and portfolio', 'leitvia-studio' ), __( 'A statement on the home page, case studies with results, work with filters, prints in editions and an enquiry form.', 'leitvia-studio' ) ),
			'public-authority' => array( __( 'Public authority', 'leitvia-studio' ), __( 'Site search first, then services by life situation, offices, notices and pages in easy and sign language.', 'leitvia-studio' ) ),
			'publisher'        => array( __( 'Publisher and magazine', 'leitvia-studio' ), __( 'A lead article, sections, authors, editorial standards and letters from readers.', 'leitvia-studio' ) ),
			'real-estate'      => array( __( 'Real estate agency', 'leitvia-studio' ), __( 'Opens with the newest property, then listings with filters, floor plans, energy certificates and cost calculators.', 'leitvia-studio' ) ),
			'restaurant'       => array( __( 'Restaurant and cafe', 'leitvia-studio' ), __( 'A menu like a printed card with prices and allergens, seasonal menus, events and reservations.', 'leitvia-studio' ) ),
			'saas'             => array( __( 'Software and SaaS', 'leitvia-studio' ), __( 'A product page with a live status board, features, integrations, pricing and a changelog.', 'leitvia-studio' ) ),
			'salon'            => array( __( 'Salon and barber', 'leitvia-studio' ), __( 'A price list with durations, the team with their specialties, guest reviews and booking online.', 'leitvia-studio' ) ),
			'trades'           => array( __( 'Trades and building', 'leitvia-studio' ), __( 'Services with lead times and warranties, finished projects, customer reviews and an emergency line.', 'leitvia-studio' ) ),
		);
		$dir  = dirname( LEITVIA_STUDIO_FILE ) . '/assets/setup/kits/';
		$list = array();
		foreach ( $kits as $slug => $text ) {
			$list[] = array(
				'slug'        => $slug,
				'title'       => $text[0],
				'description' => $text[1],
				'image'       => is_readable( $dir . $slug . '.webp' ) ? plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'assets/setup/kits/' . $slug . '.webp' : '',
			);
		}
		return $list;
	}

	/**
	 * The logo of the draft as the preview needs it (the page gets its address over postMessage).
	 *
	 * @param int $id Attachment ID, 0 for none.
	 * @return array{id: int, url: string, alt: string}
	 */
	private static function logo( int $id ): array {
		return array(
			'id'  => $id,
			'url' => $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '',
			'alt' => $id ? (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) : '',
		);
	}

	/**
	 * The way to the first required plugin that is not active: activate it on the plugins screen when it is
	 * installed, else the search for it on the screen to add plugins; null without the right or without one.
	 *
	 * @param string[] $requires Slugs of the required plugins.
	 * @return array{label: string, url: string}|null
	 */
	private static function plugin_action( array $requires ): ?array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( $requires as $slug ) {
			foreach ( array_keys( get_plugins() ) as $file ) {
				if ( dirname( $file ) === $slug || basename( $file, '.php' ) === $slug ) {
					if ( is_plugin_active( $file ) ) {
						continue 2;
					}
					return current_user_can( 'activate_plugins' ) ? array(
						'label' => __( 'Activate the plugin', 'leitvia-studio' ),
						'url'   => admin_url( 'plugins.php?plugin_status=inactive' ),
					) : null;
				}
			}
			return current_user_can( 'install_plugins' ) ? array(
				'label' => __( 'Install the plugin', 'leitvia-studio' ),
				'url'   => admin_url( 'plugin-install.php?tab=search&type=term&s=' . rawurlencode( $slug ) ),
			) : null;
		}
		return null;
	}

	/**
	 * Recipes of Studio for the cards of the assistant, in the language of the person: name, title, description,
	 * whether it can be applied and why not, its starting image (assets/setup/<recipe>.webp, '' while it is missing)
	 * and its pages with whether the site has them already.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function recipes(): array {
		$dir  = dirname( LEITVIA_STUDIO_FILE ) . '/assets/setup/';
		$list = array();
		foreach ( Recipes::all() as $item ) {
			if ( 'leitvia-studio' !== $item['owner'] ) {
				continue;
			}
			$entry  = leitvia_studio()->registry( 'recipes' )->get( $item['name'] );
			$recipe = Recipes::document( $item['name'], (string) ( $entry['path'] ?? '' ) );
			$pages  = array();
			$found  = array();
			foreach ( is_wp_error( $recipe ) ? array() : (array) Recipes::listed( $recipe )['pages'] as $page ) {
				$slug           = (string) $page['slug'];
				$found[ $slug ] = Recipes::find( $page, (int) ( $found[ (string) ( $page['parent'] ?? '' ) ] ?? 0 ) );
				$pages[]        = array(
					'slug'   => $slug,
					'title'  => (string) $page['title'],
					'exists' => $found[ $slug ] > 0,
				);
			}
			$image  = basename( $item['name'] ) . '.webp';
			$list[] = array(
				'name'        => $item['name'],
				'title'       => $item['title'],
				'description' => $item['description'],
				'available'   => $item['available'],
				'reason'      => $item['reason'],
				'action'      => $item['available'] ? null : self::plugin_action( (array) $item['requires'] ),
				'image'       => is_readable( $dir . $image ) ? plugin_dir_url( LEITVIA_STUDIO_FILE ) . 'assets/setup/' . $image : '',
				'pages'       => $pages,
			);
		}
		return $list;
	}

	/**
	 * Registered patterns by their first category, the one a swap must keep (see Recipes::swappable()). A pattern with a
	 * sample link (a link without address or to #) is marked: swapped in without the edits of the recipe, the checks of
	 * compose-page would refuse its page, so the swap skips it (nextPattern() in model.mjs).
	 *
	 * @return array<string, list<array{slug: string, title: string, sample: bool}>>
	 */
	private static function patterns(): array {
		$out = array();
		foreach ( \WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
			$category = (string) ( ( (array) ( $pattern['categories'] ?? array() ) )[0] ?? '' );
			if ( '' !== $category ) {
				$out[ $category ][] = array(
					'slug'   => (string) $pattern['name'],
					'title'  => (string) $pattern['title'],
					'sample' => (bool) preg_match( '/<a\b(?![^>]*\bhref=)[^>]*>|\bhref=["\']#["\']/i', (string) ( $pattern['content'] ?? '' ) ),
				);
			}
		}
		return $out;
	}

	/**
	 * Data of the page Start: state, address of the assistant and the status of home page, imprint, privacy policy and
	 * accessibility statement, followed by the rows of leitvia_studio_start_status.
	 *
	 * @return array{state: string, setupUrl: string, status: list<array{label: string, status: string, url: string}>}
	 */
	public static function start_data(): array {
		$front  = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$rows   = array(
			array( __( 'Home page', 'leitvia-studio' ), $front && ! in_array( get_post_status( $front ), array( false, 'trash' ), true ) ? $front : 0 ),
			array(
				__( 'Imprint', 'leitvia-studio' ),
				Recipes::find(
					array(
						'slug' => 'imprint',
						'kind' => 'imprint',
					),
					0
				),
			),
			array(
				__( 'Privacy policy', 'leitvia-studio' ),
				Recipes::find(
					array(
						'slug' => 'privacy',
						'kind' => 'privacy',
					),
					0
				),
			),
			array(
				__( 'Accessibility statement', 'leitvia-studio' ),
				Recipes::find(
					array(
						'slug' => 'accessibility',
						'kind' => 'accessibility',
					),
					0
				),
			),
		);
		$status = array();
		foreach ( $rows as list( $label, $id ) ) {
			$status[] = array(
				'label'  => $label,
				'status' => $id ? 'ok' : 'todo',
				'url'    => $id ? (string) get_edit_post_link( $id, 'raw' ) : leitvia_studio_setup_url( 'pages' ),
			);
		}
		/**
		 * Filters the status rows of the page Start.
		 *
		 * @param array<mixed> $status Rows, each with label, status (ok or todo) and the address that opens or sets
		 *                             it up.
		 */
		$status = (array) apply_filters( 'leitvia_studio_start_status', $status );
		return array(
			'state'    => self::state(),
			'setupUrl' => leitvia_studio_setup_url(),
			'status'   => array_values(
				array_map(
					static fn( array $row ): array => array(
						'label'  => (string) ( $row['label'] ?? '' ),
						'status' => 'ok' === ( $row['status'] ?? '' ) ? 'ok' : 'todo',
						'url'    => esc_url_raw( (string) ( $row['url'] ?? '' ) ),
					),
					array_filter( $status, static fn( $row ): bool => is_array( $row ) && '' !== (string) ( $row['label'] ?? '' ) )
				)
			),
		);
	}

	/**
	 * Registers /leitvia-studio/v1/setup/draft (GET, POST) and /setup/state (POST), all for who may manage options.
	 * Runs on rest_api_init.
	 */
	public static function register_routes(): void {
		$allowed = static fn(): bool => current_user_can( 'manage_options' );
		register_rest_route(
			'leitvia-studio/v1',
			'/setup/draft',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static fn(): \WP_REST_Response => new \WP_REST_Response( self::draft_response( get_current_user_id() ) ),
					'permission_callback' => $allowed,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'save_draft' ),
					'permission_callback' => $allowed,
				),
				'schema' => static fn(): array => array(
					'$schema'    => 'http://json-schema.org/draft-04/schema#',
					'title'      => 'leitvia-studio-setup-draft',
					'type'       => 'object',
					'properties' => array(
						'draft'    => array(
							'description' => __( 'Draft of the setup assistant of the current user.', 'leitvia-studio' ),
							'type'        => 'object',
						),
						'key'      => array(
							'description' => __( 'Key of the preview of the draft.', 'leitvia-studio' ),
							'type'        => 'string',
							'readonly'    => true,
						),
						'previews' => array(
							'description' => __( 'Preview addresses by page.', 'leitvia-studio' ),
							'type'        => 'object',
							'readonly'    => true,
						),
					),
				),
			)
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/setup/state',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => static function ( \WP_REST_Request $request ): \WP_REST_Response {
						$state = (string) $request['state'];
						self::set_state( $state );
						if ( 'done' === $state ) {
							delete_user_meta( get_current_user_id(), Draft::META );
						}
						return new \WP_REST_Response( array( 'state' => self::state() ) );
					},
					'permission_callback' => $allowed,
					'args'                => array(
						'state' => array(
							'type'     => 'string',
							'enum'     => self::STATES,
							'required' => true,
						),
					),
				),
				'schema' => static fn(): array => array(
					'$schema'    => 'http://json-schema.org/draft-04/schema#',
					'title'      => 'leitvia-studio-setup-state',
					'type'       => 'object',
					'properties' => array(
						'state' => array(
							'description' => __( 'State of the setup assistant.', 'leitvia-studio' ),
							'type'        => 'string',
							'readonly'    => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Merges a partial draft into the one of the current user. A look that Look::theme_json() refuses (an accent
	 * without enough contrast, for example) is not saved: 400 with the message and the field.
	 *
	 * @param \WP_REST_Request $request Request with the partial draft as JSON body.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function save_draft( \WP_REST_Request $request ) {
		$user    = get_current_user_id();
		$partial = (array) $request->get_json_params();
		if ( is_array( $partial['look'] ?? null ) ) {
			$look = Look::theme_json( array_replace( Draft::get( $user )['look'], Draft::sanitize( array( 'look' => $partial['look'] ) )['look'] ) );
			if ( is_wp_error( $look ) ) {
				$data = (array) $look->get_error_data();
				return new \WP_Error(
					$look->get_error_code(),
					$look->get_error_message(),
					array(
						'status' => 400,
						'field'  => (string) ( $data['field'] ?? 'accent' ),
					)
				);
			}
		}
		Draft::update( $user, $partial );
		return new \WP_REST_Response( self::draft_response( $user ) );
	}

	/**
	 * Draft, key and preview addresses of a user.
	 *
	 * @param int $user User ID.
	 * @return array{draft: array<string, mixed>, key: string, previews: array<string, string>}
	 */
	private static function draft_response( int $user ): array {
		$draft = Draft::get( $user );
		$key   = Draft::key( $user );
		return array(
			'draft'    => $draft,
			'key'      => $key,
			'previews' => Draft::previews( $draft, $key ),
		);
	}
}
