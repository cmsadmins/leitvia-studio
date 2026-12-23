<?php
/**
 * JSON-LD nodes that blocks add while they render.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Collects schema.org nodes from blocks (FAQPage from leitvia/faq, Review from leitvia/rating) and prints them as one
 * graph in the head. Block themes render the template before wp_head, so the nodes are known by then. Separate from
 * News\Schema and its setting news_schema. Beside an SEO plugin Seo\Plugin_Graph takes the nodes into the graph of the
 * plugin or a script of their own, without a node of a type the plugin prints already.
 */
final class Schema_Nodes {

	/**
	 * Nodes of the current request by a hash of their JSON, so a block that renders twice adds its node once.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $nodes = array();

	/**
	 * Adds a node for the current request.
	 *
	 * @param array<string, mixed> $node Node with @type.
	 */
	public static function add( array $node ): void {
		self::$nodes[ md5( (string) wp_json_encode( $node ) ) ] = $node;
	}

	/**
	 * The graph of the current request, null when there is nothing to print.
	 *
	 * @return array{"@context": string, "@graph": list<array<string, mixed>>}|null
	 */
	public static function current(): ?array {
		if ( leitvia_studio_seo_plugin_active() ) {
			return null;
		}
		$nodes = self::merged( self::nodes() );
		return $nodes ? array(
			'@context' => 'https://schema.org',
			'@graph'   => $nodes,
		) : null;
	}

	/**
	 * The nodes of the current request after the filter leitvia_studio_schema_nodes, with or without an SEO plugin.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function nodes(): array {
		/**
		 * Filters the JSON-LD nodes that blocks added on this request. Also the place where a kit adds the node of its
		 * own entries (a Service on the page of a service): check the request and append the node. Beside an SEO plugin the
		 * nodes go into its graph (Seo\Plugin_Graph), so an add-on adds its nodes the same way in both cases.
		 *
		 * @param list<array<string, mixed>> $nodes Nodes.
		 */
		return array_values( array_filter( (array) apply_filters( 'leitvia_studio_schema_nodes', array_values( self::$nodes ) ), 'is_array' ) );
	}

	/**
	 * One node per @id in a graph: nodes that share an @id (the same Person as author of an article, founder of its
	 * publisher and main entity of the page) become one, the first in the graph, with the properties of the others where
	 * it has none; every later one is a reference of that @id, and a top-level node that is left as a reference goes. A
	 * reference alone never counts as a node, so a graph without doubles stays as it is.
	 *
	 * @param list<array<string, mixed>> $nodes Nodes.
	 * @return list<array<string, mixed>>
	 */
	public static function merged( array $nodes ): array {
		$full    = array();
		$collect = static function ( array $node ) use ( &$collect, &$full ): void {
			$id = $node['@id'] ?? null;
			if ( is_string( $id ) && count( $node ) > 1 ) {
				$full[ $id ] = ( $full[ $id ] ?? array() ) + $node;
			}
			foreach ( $node as $value ) {
				if ( is_array( $value ) ) {
					$collect( $value );
				}
			}
		};
		$collect( $nodes );
		$seen  = array();
		$emit  = static function ( array $node ) use ( &$emit, &$full, &$seen ): array {
			$id = $node['@id'] ?? null;
			if ( is_string( $id ) && count( $node ) > 1 ) {
				if ( isset( $seen[ $id ] ) ) {
					return array( '@id' => $id );
				}
				$seen[ $id ] = true;
				$node        = $full[ $id ];
			}
			return array_map( static fn( $value ) => is_array( $value ) ? $emit( $value ) : $value, $node );
		};
		$first = array_map( static fn( array $node ): bool => count( $node ) > 1, $nodes );
		$nodes = array_map( $emit, $nodes );
		return array_values( array_filter( $nodes, static fn( array $node, int $index ): bool => count( $node ) > 1 || ! $first[ $index ], ARRAY_FILTER_USE_BOTH ) );
	}

	/**
	 * Prints the graph. Runs on wp_head, after the template has rendered.
	 */
	public static function print(): void {
		$data = self::current();
		if ( $data ) {
			// JSON_HEX_TAG writes < and > as unicode escapes, so no text can close the script element.
			wp_print_inline_script_tag( (string) wp_json_encode( $data, JSON_HEX_TAG ), array( 'type' => 'application/ld+json' ) );
		}
	}

	/**
	 * Forgets the collected nodes, for tests and for a second render in the same request.
	 */
	public static function reset(): void {
		self::$nodes = array();
	}
}
