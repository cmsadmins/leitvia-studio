<?php
/**
 * Map block.
 *
 * @package LeitviaStudio
 */

/**
 * The map requests nothing before consent: the canvas with the tile URL sits in the <template> of the placeholder,
 * the list of places and the links stay in the page, and the tile URL setting only takes https URLs with {z}, {x}, {y}.
 */
class Test_Map extends WP_UnitTestCase {

	private const BLOCK = '<!-- wp:leitvia/map {"lat":52.5,"lng":13.4,"zoom":12,"markers":[{"title":"Office <b>Berlin</b>","address":"Main street 1","lat":52.52,"lng":13.405}]} --><div class="wp-block-leitvia-map is-height-medium"><h2 class="wp-block-leitvia-map__heading">Find us</h2><ul class="wp-block-leitvia-map__places"><li><strong>Office Berlin</strong><span>Main street 1</span><a href="https://www.openstreetmap.org/?mlat=52.52&amp;mlon=13.405#map=12/52.52/13.405">View on OpenStreetMap</a></li></ul></div><!-- /wp:leitvia/map -->';

	/**
	 * Deletes the settings.
	 */
	public function tear_down(): void {
		delete_option( 'leitvia_studio_settings' );
		parent::tear_down();
	}

	/**
	 * Markup outside every <template>, the part a browser loads.
	 *
	 * @param string $html Rendered HTML.
	 */
	private static function live( string $html ): string {
		return (string) preg_replace( '#<template\b.*?</template>#s', '', $html );
	}

	/**
	 * Without consent no tile host outside the template.
	 */
	public function test_without_consent_no_tile_host_outside_the_template(): void {
		$html = do_blocks( self::BLOCK );
		$this->assertStringContainsString( 'data-leitvia-service="openstreetmap"', $html );
		$this->assertStringContainsString( 'Load content from OpenStreetMap', $html );
		$this->assertStringContainsString( 'https://osmfoundation.org/wiki/Privacy_Policy', $html );
		$this->assertStringNotContainsString( 'tile.openstreetmap.org', self::live( $html ) );
		$this->assertStringNotContainsString( 'wp-block-leitvia-map__canvas', self::live( $html ) );
		$this->assertMatchesRegularExpression( '#<template data-leitvia-consent="openstreetmap"><div class="wp-block-leitvia-map__canvas"[^>]* data-tiles="https://tile.openstreetmap.org/\{z\}/\{x\}/\{y\}.png"#', $html );
	}

	/**
	 * List and links stay and the map comes first.
	 */
	public function test_list_and_links_stay_and_the_map_comes_first(): void {
		$html = self::live( do_blocks( self::BLOCK ) );
		$this->assertStringContainsString( '<strong>Office Berlin</strong><span>Main street 1</span>', $html );
		$this->assertStringContainsString( '<a href="https://www.openstreetmap.org/directions?to=52.52%2C13.405#map=12/52.52/13.405">View on OpenStreetMap</a>', $html, 'the link of a place plans the route to it' );
		$this->assertStringContainsString( 'href="https://www.openstreetmap.org/?mlat=52.5&#038;mlon=13.4#map=12/52.5/13.4">Open on OpenStreetMap</a>', $html );
		$this->assertLessThan( strpos( $html, '<ul class="wp-block-leitvia-map__places"' ), strpos( $html, 'class="leitvia-consent"' ) );
		$this->assertGreaterThan( strpos( $html, '<h2' ), strpos( $html, 'class="leitvia-consent"' ) );
	}

	/**
	 * The default link text saved in the markup follows the language of the site, an own text stays.
	 */
	public function test_saved_default_link_follows_the_language(): void {
		$german  = static fn( string $translation, string $text ): string => 'View on OpenStreetMap' === $text ? 'Auf OpenStreetMap ansehen' : $translation;
		add_filter( 'gettext', $german, 10, 2 );
		$default = \LeitviaStudio\Blocks\Map::render( '<div class="wp-block-leitvia-map"><a href="#">View on OpenStreetMap</a></div>', array( 'attrs' => array() ) );
		$own     = \LeitviaStudio\Blocks\Map::render( '<div class="wp-block-leitvia-map"><a href="#">Route planen</a></div>', array( 'attrs' => array() ) );
		remove_filter( 'gettext', $german, 10 );
		$this->assertStringContainsString( '>Auf OpenStreetMap ansehen<', $default );
		$this->assertStringContainsString( '>Route planen<', $own );
	}

	/**
	 * Marker data is plain text.
	 */
	public function test_marker_data_is_plain_text(): void {
		$html = do_blocks( self::BLOCK );
		$this->assertStringContainsString( 'data-markers="[{&quot;title&quot;:&quot;Office Berlin&quot;,&quot;address&quot;:&quot;Main street 1&quot;,&quot;lat&quot;:52.52,&quot;lng&quot;:13.405}]"', $html );
		$this->assertStringContainsString( 'data-view="[52.5,13.4,12]"', $html );
	}

	/**
	 * A caller on the server may give markers a link for the popup and fit the map to the markers; a link needs an
	 * http or https address and a text, and fit needs markers.
	 */
	public function test_marker_links_and_fit_from_the_server(): void {
		$marker = array(
			'title'     => 'North',
			'lat'       => 53.55,
			'lng'       => 9.99,
			'url'       => 'https://example.org/north/',
			'linkText'  => 'View post',
			'linkLabel' => 'View post: North',
		);
		$bad    = array(
			'url'      => 'javascript:alert(1)',
			'linkText' => 'x',
		) + $marker;
		$html   = \LeitviaStudio\Blocks\Map::render(
			'<div class="wp-block-leitvia-map"></div>',
			array(
				'attrs' => array(
					'fit'     => 25,
					'markers' => array( $marker, $bad ),
				),
			)
		);
		$this->assertStringContainsString( '&quot;url&quot;:&quot;https:\/\/example.org\/north\/&quot;,&quot;linkText&quot;:&quot;View post&quot;,&quot;linkLabel&quot;:&quot;View post: North&quot;}', $html );
		$this->assertSame( 1, substr_count( $html, 'linkText' ) );
		$this->assertStringContainsString( 'data-fit="19"', $html );
		$this->assertStringNotContainsString( 'data-fit', do_blocks( self::BLOCK ) );
	}

	/**
	 * A map without markers shows the place of the organization with its list, once the coordinates are set; without
	 * them it stays as it is. A coordinate outside the earth is not kept.
	 */
	public function test_map_without_markers_shows_the_organization(): void {
		$empty = '<!-- wp:leitvia/map --><div class="wp-block-leitvia-map is-height-medium"><h2 class="wp-block-leitvia-map__heading">Find us</h2></div><!-- /wp:leitvia/map -->';
		$this->assertStringNotContainsString( 'wp-block-leitvia-map__places', do_blocks( $empty ) );
		update_option(
			'leitvia_studio_settings',
			array(
				'organization_geo'         => '48.10933, 11.73288',
				'organization_street'      => 'Market street 3',
				'organization_postal_code' => '85540',
				'organization_city'        => 'Haar',
			)
		);
		$html = self::live( do_blocks( $empty ) );
		$this->assertStringContainsString( '<span>Market street 3, 85540 Haar</span>', $html );
		$this->assertStringContainsString( 'directions?to=48.10933%2C11.73288#map=16/', $html, 'the link of the place plans the route' );
		$this->assertStringContainsString( (string) wp_json_encode( array( 48.10933, 11.73288, 16 ) ), html_entity_decode( do_blocks( $empty ) ) );
		$this->assertStringContainsString( 'Office Berlin', do_blocks( self::BLOCK ), 'markers of its own stay' );
		$this->assertStringNotContainsString( 'Market street', do_blocks( self::BLOCK ) );
		$this->assertSame( '', \LeitviaStudio\Admin\Settings::sanitize_value( 'organization_geo', '95.1, 11.7' ) );
		$this->assertSame( '48.1, -11.7', \LeitviaStudio\Admin\Settings::sanitize_value( 'organization_geo', ' 48.1, -11.7 ' ) );
	}

	/**
	 * Tile url setting is validated.
	 */
	public function test_tile_url_setting_is_validated(): void {
		$this->assertSame( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', leitvia_studio_setting( 'map_tile_url' ) );
		foreach ( array( 'http://tiles.example.org/{z}/{x}/{y}.png', 'https://tiles.example.org/{z}/{x}.png', 'https://tiles.example.org/{z}/{x}/{y}.png" onload="x', 'javascript:alert(1)//{z}{x}{y}', 'https:// /{z}/{x}/{y}' ) as $bad ) {
			update_option( 'leitvia_studio_settings', array( 'map_tile_url' => $bad ) );
			$this->assertSame( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', leitvia_studio_setting( 'map_tile_url' ), $bad );
		}
		update_option( 'leitvia_studio_settings', array( 'map_tile_url' => 'https://tiles.example.org/{z}/{x}/{y}.png' ) );
		$this->assertSame( 'https://tiles.example.org/{z}/{x}/{y}.png', leitvia_studio_setting( 'map_tile_url' ) );
		// An invalid URL keeps the last valid one.
		update_option( 'leitvia_studio_settings', array( 'map_tile_url' => 'ftp://x/{z}/{x}/{y}' ) );
		$this->assertSame( 'https://tiles.example.org/{z}/{x}/{y}.png', leitvia_studio_setting( 'map_tile_url' ) );

		// Another tile server is named after its host in the placeholder.
		$html = do_blocks( self::BLOCK );
		$this->assertStringContainsString( 'data-leitvia-service="tiles.example.org"', $html );
		$this->assertStringNotContainsString( 'tiles.example.org/{z}', self::live( $html ) );
	}

	/**
	 * Rest refuses an invalid tile url.
	 */
	public function test_rest_refuses_an_invalid_tile_url(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_body_params( array( 'leitvia_studio_settings' => array( 'map_tile_url' => 'http://tiles.example.org/{z}/{x}/{y}.png' ) ) );
		$this->assertSame( 400, rest_do_request( $request )->get_status() );
	}

	/**
	 * Tiles from the site itself need no placeholder.
	 */
	public function test_tiles_from_the_site_itself_need_no_placeholder(): void {
		update_option( 'leitvia_studio_settings', array( 'map_tile_url' => 'https://' . wp_parse_url( home_url(), PHP_URL_HOST ) . '/tiles/{z}/{x}/{y}.png' ) );
		$html = do_blocks( self::BLOCK );
		$this->assertStringNotContainsString( 'leitvia-consent', $html );
		$this->assertStringContainsString( '<div class="wp-block-leitvia-map__canvas" role="region" aria-label="Interactive map"', $html );
	}

	/**
	 * An agent sets coordinates, zoom, markers, height, heading and link text when it inserts the map: the list of
	 * places is built from them, nothing of the catalog example stays, and still no tile host loads before consent.
	 * The labels of the map controls are translatable.
	 */
	public function test_agents_set_the_map_on_insert(): void {
		$block = \LeitviaStudio\Gateway\Block_Edit::build(
			array(
				'block'      => 'leitvia/map',
				'attributes' => array(
					'heading'  => 'Workshop',
					'lat'      => 48.1,
					'lng'      => 11.5,
					'zoom'     => 14,
					'height'   => 'small',
					'linkText' => 'Directions',
					'markers'  => array(
						array(
							'title'   => 'Workshop',
							'address' => 'Main street 1',
							'lat'     => 48.1,
							'lng'     => 11.5,
						),
					),
				),
			),
			array( 'post' => 1 ),
			''
		);
		$this->assertIsArray( $block, is_wp_error( $block ) ? $block->get_error_message() : '' );
		$saved = serialize_block( $block );
		$this->assertStringContainsString( '"zoom":14', $saved );
		$this->assertStringContainsString( '<div class="wp-block-leitvia-map is-height-small"><h2 class="wp-block-leitvia-map__heading">Workshop</h2><ul class="wp-block-leitvia-map__places"><li><strong>Workshop</strong><span>Main street 1</span><a href="https://www.openstreetmap.org/?mlat=48.1&amp;mlon=11.5#map=14/48.1/11.5">Directions</a></li></ul></div>', $saved );
		$this->assertStringNotContainsString( 'Alexanderplatz', $saved );
		$this->assertStringNotContainsString( 'Our office', $saved );

		$german = static fn( string $translation, string $text ): string => 'Zoom in' === $text ? 'Hineinzoomen' : $translation;
		add_filter( 'gettext', $german, 10, 2 );
		$html   = do_blocks( $saved );
		remove_filter( 'gettext', $german, 10 );
		$this->assertStringNotContainsString( 'tile.openstreetmap.org', self::live( $html ) );
		$this->assertStringContainsString( 'data-view="[48.1,11.5,14]"', $html );
		$this->assertStringContainsString( 'data-labels="[&quot;Hineinzoomen&quot;,&quot;Zoom out&quot;,&quot;Close popup&quot;,&quot;Move the view left&quot;,&quot;Move the view up&quot;,&quot;Move the view down&quot;,&quot;Move the view right&quot;]"', $html );
	}
}
