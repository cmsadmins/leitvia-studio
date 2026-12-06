<?php
/**
 * REST route /leitvia-studio/v1/recipes for the Recipes screen.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Rest;

use LeitviaStudio\Gateway\Building_Blocks;
use LeitviaStudio\Gateway\Recipes;
use LeitviaStudio\Setup\Setup;

defined( 'ABSPATH' ) || exit;

/**
 * Lists every registered recipe as leitvia/list-recipes does, plus its source and the plan read from its recipe file:
 * what applying it sets up, limited to the parts, pages and building blocks of the request. With dryRun each recipe
 * that can be applied also gets the dry run of leitvia/apply-recipe: every step with new, replace, exists, package or
 * waiting and the parts it replaces, written nowhere. Applying goes through the ability itself
 * (POST /wp-abilities/v1/abilities/leitvia/apply-recipe/run), so autonomy, change package, rate limit and audit apply as
 * for an agent.
 */
final class Recipes_Controller {

	/**
	 * Registers the route. Runs on rest_api_init.
	 */
	public function register_routes(): void {
		$names = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);
		register_rest_route(
			'leitvia-studio/v1',
			'/recipes',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => static fn(): bool => current_user_can( 'edit_theme_options' ),
					'args'                => array(
						'recipe'         => array(
							'type'        => 'string',
							'description' => __( 'Only this recipe.', 'leitvia-studio' ),
						),
						'parts'          => array(
							'type'  => 'array',
							'items' => array(
								'type' => 'string',
								'enum' => Recipes::PARTS,
							),
						),
						'pages'          => $names,
						'buildingBlocks' => $names,
						'dryRun'         => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				'schema' => array( self::class, 'schema' ),
			)
		);
	}

	/**
	 * Every recipe (or the one asked for) with source (core or add-on, with the add-on label), plan and, with dryRun,
	 * the dry run. A dry run walks every step of a recipe, so it needs the one recipe: 400 without it.
	 *
	 * @param \WP_REST_Request|null $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_items( ?\WP_REST_Request $request = null ) {
		$addons = leitvia_studio()->extensions()->all();
		$only   = $request ? (string) $request->get_param( 'recipe' ) : '';
		if ( '' === $only && $request && $request->get_param( 'dryRun' ) ) {
			return new \WP_Error( 'rest_missing_callback_param', __( 'A dry run needs the name of one recipe.', 'leitvia-studio' ), array( 'status' => 400 ) );
		}
		$input = array();
		foreach ( array( 'parts', 'pages', 'buildingBlocks' ) as $param ) {
			if ( $request && null !== $request->get_param( $param ) ) {
				$input[ $param ] = (array) $request->get_param( $param );
			}
		}
		$items = array();
		foreach ( Recipes::all() as $item ) {
			if ( '' !== $only && $only !== $item['name'] ) {
				continue;
			}
			$entry  = leitvia_studio()->registry( 'recipes' )->get( $item['name'] );
			$path   = (string) ( $entry['path'] ?? '' );
			$recipe = Recipes::document( $item['name'], $path );
			$core   = 'leitvia-studio' === $item['owner'];
			// The plan names the pages in the language of the person, as the list does.
			$recipe = $core && ! is_wp_error( $recipe ) ? Recipes::listed( $recipe ) : $recipe;
			$row    = $item + array(
				'source'      => $core ? 'core' : 'addon',
				'sourceLabel' => $core ? '' : (string) ( $addons[ $item['owner'] ]['label'] ?? $item['owner'] ),
				'summary'     => (string) ( $entry['summary'] ?? $item['description'] ),
				'image'       => self::image( $item['name'], (array) $entry ),
				'demo'        => esc_url_raw( (string) ( $entry['demo'] ?? '' ) ),
				'action'      => $item['available'] ? null : self::action( $item, (array) $entry ),
				'plan'        => is_wp_error( $recipe ) ? null : self::plan( $recipe, dirname( $path ), Recipes::selection( $input, $recipe ), $item['name'] ),
			);
			if ( $request && $request->get_param( 'dryRun' ) ) {
				$dry           = $item['available'] ? Recipes::apply( $item['name'], '', $input + array( 'dryRun' => true ) ) : null;
				$row['dryRun'] = is_array( $dry ) ? $dry : null;
			}
			$items[] = $row;
		}
		return new \WP_REST_Response( $items );
	}

	/**
	 * Preview image of a recipe, a picture of its front page: image of the registry entry, for a base recipe its start
	 * image of the setup assistant (assets/setup/<name>.webp); '' while there is none.
	 *
	 * @param string               $name  Registry name.
	 * @param array<string, mixed> $entry Registry entry.
	 */
	private static function image( string $name, array $entry ): string {
		if ( isset( $entry['image'] ) ) {
			return esc_url_raw( (string) $entry['image'] );
		}
		$file = 'assets/setup/' . basename( $name ) . '.webp';
		return 'leitvia-studio' === ( $entry['owner'] ?? '' ) && is_readable( dirname( LEITVIA_STUDIO_FILE ) . '/' . $file ) ? plugin_dir_url( LEITVIA_STUDIO_FILE ) . $file : '';
	}

	/**
	 * The way to make an unavailable recipe available: install or activate the plugin it requires, else the action of
	 * its registry entry (label and url, such as where an add-on unlocks it); null for none.
	 *
	 * @param array<string, mixed> $item  Recipe of Recipes::all().
	 * @param array<string, mixed> $entry Registry entry.
	 * @return array{label: string, url: string}|null
	 */
	private static function action( array $item, array $entry ): ?array {
		$plugin = Setup::plugin_action( (array) $item['requires'] );
		if ( $plugin ) {
			return $plugin;
		}
		$own = (array) ( $entry['action'] ?? array() );
		return isset( $own['label'], $own['url'] ) ? array(
			'label' => (string) $own['label'],
			'url'   => esc_url_raw( (string) $own['url'] ),
		) : null;
	}

	/**
	 * What a recipe sets up, in the order apply-recipe runs its steps, limited to a selection of Recipes::selection().
	 *
	 * @param array<string, mixed>      $recipe Recipe checked against the schema.
	 * @param string                    $dir    Recipe folder.
	 * @param array<string, mixed>|null $sel    Selection, null for everything.
	 * @param string                    $name   Registry name of the recipe, for leitvia_studio_recipe_model.
	 * @return array<string, mixed>
	 */
	public static function plan( array $recipe, string $dir, ?array $sel = null, string $name = '' ): array {
		$sel    = $sel ?? Recipes::selection( array(), $recipe );
		$has    = static fn( string $part ): bool => in_array( $part, (array) $sel['parts'], true );
		$titles = array_column( (array) $recipe['pages'], 'title', 'slug' );
		$labels = static fn( array $slugs ): array => array_values( array_map( static fn( $slug ): string => (string) ( $titles[ $slug ] ?? $slug ), $slugs ) );
		$model  = isset( $recipe['contentModel'] ) && $has( 'buildingBlocks' ) && $sel['contentModel'] ? Recipes::model( $dir, (string) $recipe['contentModel'], $name ) : array();
		$types  = array();
		foreach ( array( 'postTypes', 'taxonomies' ) as $section ) {
			foreach ( (array) ( $model[ $section ] ?? array() ) as $key => $declared ) {
				$types[] = (string) ( $declared['label'] ?? $key );
			}
		}
		$blocks = array();
		foreach ( $has( 'buildingBlocks' ) ? (array) $sel['buildingBlocks'] : array() as $name ) {
			$block    = leitvia_studio()->registry( 'building_blocks' )->get( (string) $name );
			$blocks[] = array(
				'name'      => (string) $name,
				'title'     => (string) ( $block['title'] ?? $name ),
				'installed' => $block && Building_Blocks::installed( $block ),
			);
		}
		$settings = array();
		foreach ( (array) ( $recipe['reading'] ?? array() ) + (array) ( $recipe['connect'] ?? array() ) + (array) ( $recipe['options'] ?? array() ) as $option => $value ) {
			if ( $has( in_array( $option, Recipes::READING, true ) ? 'frontPage' : 'options' ) ) {
				$settings[] = (string) $option;
			}
		}
		$pages = array_filter( (array) $recipe['pages'], static fn( array $page ): bool => $has( 'pages' ) && in_array( (string) $page['slug'], (array) $sel['pages'], true ) );
		$parts = array_filter( (array) ( $recipe['templateParts'] ?? array() ), static fn( $part ): bool => $has( (string) $part ), ARRAY_FILTER_USE_KEY );
		return array(
			'contentModel'     => $types,
			'buildingBlocks'   => $blocks,
			'tokenSet'         => isset( $recipe['tokenSet'] ) && $has( 'design' ) ? (string) $recipe['title'] : '',
			'variation'        => $has( 'design' ) ? (string) ( $recipe['variation'] ?? '' ) : '',
			'templateParts'    => (object) array_map( static fn( $part ): string => (string) ( is_array( $part ) ? ( $part['pattern'] ?? '' ) : $part ), $parts ),
			'pages'            => array_values(
				array_map(
					static fn( array $page ): array => array(
						'slug'     => (string) $page['slug'],
						'title'    => (string) $page['title'],
						'parent'   => (string) ( $titles[ $page['parent'] ?? '' ] ?? '' ),
						'sections' => count( (array) $page['sections'] ),
					),
					$pages
				)
			),
			'navigation'       => $has( 'navigation' ) ? $labels( (array) ( $recipe['navigation'] ?? array() ) ) : array(),
			'footerNavigation' => $has( 'footer' ) ? $labels( (array) ( $recipe['footerNavigation'] ?? array() ) ) : array(),
			'settings'         => $settings,
		);
	}

	/**
	 * Schema of one recipe in the list.
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		$string = array(
			'type'     => 'string',
			'readonly' => true,
		);
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'leitvia-studio-recipe',
			'type'       => 'object',
			'properties' => array(
				'name'        => $string,
				'owner'       => $string,
				'label'       => $string,
				'title'       => $string,
				'description' => $string,
				'requires'    => array(
					'type'     => 'array',
					'readonly' => true,
				),
				'pages'       => array(
					'type'     => 'array',
					'items'    => array( 'type' => 'string' ),
					'readonly' => true,
				),
				'available'   => array(
					'type'     => 'boolean',
					'readonly' => true,
				),
				'reason'      => array( 'description' => __( 'Why the recipe cannot be applied, empty when it can.', 'leitvia-studio' ) ) + $string,
				'source'      => array( 'enum' => array( 'core', 'addon' ) ) + $string,
				'sourceLabel' => $string,
				'summary'     => array( 'description' => __( 'One sentence on the recipe for its card.', 'leitvia-studio' ) ) + $string,
				'image'       => array( 'description' => __( 'Address of a picture of its front page, empty for none.', 'leitvia-studio' ) ) + $string,
				'demo'        => array( 'description' => __( 'Address of a live demo, empty for none.', 'leitvia-studio' ) ) + $string,
				'action'      => array(
					'description' => __( 'What makes an unavailable recipe available: label and url, null for none.', 'leitvia-studio' ),
					'type'        => array( 'object', 'null' ),
					'readonly'    => true,
				),
				'plan'        => array(
					'description' => __( 'What applying the recipe sets up, null when its file cannot be read.', 'leitvia-studio' ),
					'type'        => array( 'object', 'null' ),
					'readonly'    => true,
				),
				'dryRun'      => array(
					'description' => __( 'The dry run of leitvia/apply-recipe, with dryRun only.', 'leitvia-studio' ),
					'type'        => array( 'object', 'null' ),
					'readonly'    => true,
				),
			),
		);
	}
}
