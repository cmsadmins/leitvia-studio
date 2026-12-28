<?php
/**
 * Map block: the interactive map behind the consent placeholder.
 *
 * @package LeitviaStudio
 */

namespace LeitviaStudio\Blocks;

use LeitviaStudio\Consent\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * The saved HTML of leitvia/map is a list of places with links to OpenStreetMap and requests nothing. On render this
 * class puts the map canvas above the list, wrapped in the consent placeholder unless the tile server is the site
 * itself. view.js starts Leaflet once the canvas is in the page, so tiles load only after consent.
 *
 * Blocks that render this one on the server (Data map of Leitvia Pro) may pass two things the editor does not set: a
 * marker with url and linkText (and linkLabel, its accessible name) gets that link in its popup, and fit (1 to 19)
 * fits the map to the markers, zooming in at most that far, instead of keeping lat, lng and zoom.
 *
 * A map without markers shows the place of the organization (organization()) with its list, so a contact page needs
 * no coordinates of its own.
 */
final class Map {

	/**
	 * Adds the service openstreetmap to the consent placeholder. Runs on leitvia_studio_consent_services.
	 *
	 * @param array<string, array<string, mixed>> $services Known services.
	 * @return array<string, array<string, mixed>>
	 */
	public static function service( array $services ): array {
		$services['openstreetmap'] ??= array(
			'label'   => 'OpenStreetMap',
			'hosts'   => array( 'openstreetmap.org' ),
			'privacy' => 'https://osmfoundation.org/wiki/Privacy_Policy',
		);
		return $services;
	}

	/**
	 * Link to a point on openstreetmap.org.
	 *
	 * @param float $lat  Latitude.
	 * @param float $lng  Longitude.
	 * @param int   $zoom Zoom level.
	 */
	public static function link( float $lat, float $lng, int $zoom ): string {
		return sprintf( 'https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=%3$d/%1$s/%2$s', round( $lat, 6 ), round( $lng, 6 ), $zoom );
	}

	/**
	 * Link to the route planner of openstreetmap.org with a point as destination, the start left to the visitor.
	 *
	 * @param float $lat  Latitude.
	 * @param float $lng  Longitude.
	 * @param int   $zoom Zoom level.
	 */
	public static function directions( float $lat, float $lng, int $zoom ): string {
		return sprintf( 'https://www.openstreetmap.org/directions?to=%1$s%%2C%2$s#map=%3$d/%1$s/%2$s', round( $lat, 6 ), round( $lng, 6 ), $zoom );
	}

	/**
	 * Saved content of the block as save.js builds it: the heading (h2, '' for none) and the list of places, each with
	 * its title, address and link to OpenStreetMap at the zoom of the map. Block_Edit builds a changed map with it.
	 *
	 * @param string               $heading Content of the heading, HTML.
	 * @param array<string, mixed> $attrs   Attributes of the block comment.
	 */
	public static function places( string $heading, array $attrs ): string {
		$html  = '' !== trim( wp_strip_all_tags( $heading ) ) ? '<h2 class="wp-block-leitvia-map__heading">' . $heading . '</h2>' : '';
		$zoom  = (int) ( $attrs['zoom'] ?? 13 );
		$text  = (string) ( $attrs['linkText'] ?? 'View on OpenStreetMap' );
		$items = '';
		foreach ( (array) ( $attrs['markers'] ?? array() ) as $marker ) {
			$marker  = (array) $marker;
			$address = (string) ( $marker['address'] ?? '' );
			$items  .= '<li><strong>' . esc_html( (string) ( $marker['title'] ?? '' ) ) . '</strong>'
				. ( '' !== $address ? '<span>' . esc_html( $address ) . '</span>' : '' )
				. '<a href="' . esc_attr( self::link( (float) $marker['lat'], (float) $marker['lng'], $zoom ) ) . '">' . esc_html( $text ) . '</a></li>';
		}
		return $html . ( '' !== $items ? '<ul class="wp-block-leitvia-map__places">' . $items . '</ul>' : '' );
	}

	/**
	 * Inserts the map canvas, behind the consent placeholder, before the list of places. Runs on
	 * render_block_leitvia/map.
	 *
	 * @param string               $content Rendered block HTML.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public static function render( string $content, array $block ): string {
		// A map without places shows the place of the organization (setting organization_geo) with its list, built
		// before the links of the places turn into routes below.
		$own   = array_filter( (array) ( $block['attrs']['markers'] ?? array() ), 'is_array' );
		$place = $own ? array() : self::organization();
		if ( $place && ! str_contains( $content, 'wp-block-leitvia-map__places' ) ) {
			$block['attrs']['markers'] = array( $place );
			$block['attrs']['lat']     = $place['lat'];
			$block['attrs']['lng']     = $place['lng'];
			$block['attrs']['zoom']  ??= 16;
			$end                       = strrpos( $content, '</div>' );
			$content                   = false === $end ? $content : substr_replace( $content, self::places( '', (array) $block['attrs'] ), $end, 0 );
		}
		// The default link text is saved in the markup, in English; a text of its own stays.
		$content = str_replace( '>View on OpenStreetMap<', '>' . esc_html__( 'View on OpenStreetMap', 'leitvia-studio' ) . '<', $content );
		// The saved link of a place (link()) opens the route planner with the place as destination; the saved markup
		// stays as save.js builds it, so no block becomes invalid. The link of the placeholder below shows the map.
		$content = (string) preg_replace_callback(
			'#href="https://www\.openstreetmap\.org/\?mlat=(-?[0-9.]+)&(?:amp;|\#038;)?mlon=(-?[0-9.]+)\#map=([0-9]+)/[^"]*"#',
			static fn( array $found ): string => 'href="' . esc_attr( self::directions( (float) $found[1], (float) $found[2], (int) $found[3] ) ) . '"',
			$content
		);
		$attrs   = (array) ( $block['attrs'] ?? array() );
		$lat     = (float) ( $attrs['lat'] ?? 52.52 );
		$lng     = (float) ( $attrs['lng'] ?? 13.405 );
		$zoom    = max( 1, min( 19, (int) ( $attrs['zoom'] ?? 13 ) ) );
		$markers = array();
		foreach ( (array) ( $attrs['markers'] ?? array() ) as $marker ) {
			if ( is_array( $marker ) && is_numeric( $marker['lat'] ?? null ) && is_numeric( $marker['lng'] ?? null ) ) {
				$markers[] = array(
					'title'   => wp_strip_all_tags( (string) ( $marker['title'] ?? '' ) ),
					'address' => wp_strip_all_tags( (string) ( $marker['address'] ?? '' ) ),
					'lat'     => (float) $marker['lat'],
					'lng'     => (float) $marker['lng'],
				);
				$url       = esc_url_raw( (string) ( $marker['url'] ?? '' ), array( 'http', 'https' ) );
				$text      = wp_strip_all_tags( (string) ( $marker['linkText'] ?? '' ) );
				if ( '' !== $url && '' !== $text ) {
					$markers[ array_key_last( $markers ) ] += array(
						'url'       => $url,
						'linkText'  => $text,
						'linkLabel' => wp_strip_all_tags( (string) ( $marker['linkLabel'] ?? $text ) ),
					);
				}
			}
		}
		$fit = $markers ? max( 0, min( 19, (int) ( $attrs['fit'] ?? 0 ) ) ) : 0;
		// The tile URL is a template with the placeholders {z}, {x}, {y} and {s}. esc_url() strips curly braces, so the
		// view script could no longer fill them in; it is escaped as an attribute value instead. Settings::tile_url()
		// validated it before: https only, {z}, {x} and {y} present, no whitespace, quotes or angle brackets
		// (TILE_URL_PATTERN) and a valid URL once the placeholders are filled; anything else gives the default server.
		$tiles  = \LeitviaStudio\Admin\Settings::tile_url( leitvia_studio_setting( 'map_tile_url' ) );
		$canvas = sprintf(
			'<div class="wp-block-leitvia-map__canvas" role="region" aria-label="%1$s" data-tiles="%2$s" data-attribution="%3$s" data-view="%4$s" data-markers="%5$s" data-labels="%7$s"%6$s></div>',
			esc_attr__( 'Interactive map', 'leitvia-studio' ),
			esc_attr( $tiles ),
			// Shown below the map by view.js, see there.
			esc_attr( '<a href="https://leafletjs.com">Leaflet</a>, &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' ),
			esc_attr( (string) wp_json_encode( array( $lat, $lng, $zoom ) ) ),
			esc_attr( (string) wp_json_encode( $markers ) ),
			$fit ? ' data-fit="' . $fit . '"' : '',
			// Leaflet's own control labels are English; view.js gives them these, and the last four to its buttons that move the view.
			esc_attr( (string) wp_json_encode( array( __( 'Zoom in', 'leitvia-studio' ), __( 'Zoom out', 'leitvia-studio' ), __( 'Close popup', 'leitvia-studio' ), __( 'Move the view left', 'leitvia-studio' ), __( 'Move the view up', 'leitvia-studio' ), __( 'Move the view down', 'leitvia-studio' ), __( 'Move the view right', 'leitvia-studio' ) ) ) )
		);
		$service = Consent::service_for( $tiles );
		$map     = '' === $service ? $canvas : Consent::placeholder( $service, $canvas, self::link( $lat, $lng, $zoom ) );

		$at = strpos( $content, '<ul class="wp-block-leitvia-map__places"' );
		if ( false === $at ) {
			$at = strrpos( $content, '</div>' );
		}
		return false === $at ? $content : substr_replace( $content, $map, $at, 0 );
	}

	/**
	 * The place of the organization as a marker: the name of the site, its address and the coordinates of the setting
	 * organization_geo; an empty list while the coordinates are not set.
	 *
	 * @return array<string, string|float>
	 */
	public static function organization(): array {
		$details = \LeitviaStudio\Organization\Organization::details();
		if ( ! $details['geo'] ) {
			return array();
		}
		$town = trim( $details['postal_code'] . ' ' . $details['city'] );
		return array(
			'title'   => $details['name'],
			'address' => implode( ', ', array_filter( array( $details['street'], $town ) ) ),
			'lat'     => $details['geo'][0],
			'lng'     => $details['geo'][1],
		);
	}
}
