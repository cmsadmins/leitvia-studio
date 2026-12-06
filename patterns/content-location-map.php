<?php
/**
 * Pattern "Location with map": a heading, the address and how to get there next to a map with the place
 * (leitvia/map). Registered as leitvia-studio/content-location-map. The saved map is the list of places with a link to
 * OpenStreetMap; the interactive map loads only after the visitor agrees (Map::render()). Agents set lat, lng, zoom
 * and markers of the map to the real place.
 *
 * @package LeitviaStudio
 */

defined( 'ABSPATH' ) || exit;

$leitvia_studio_place = __( 'Our workshop', 'leitvia-studio' );
$leitvia_studio_addr  = __( '4 Harbour Lane, Bristol BS1 4RN', 'leitvia-studio' );
$leitvia_studio_link  = __( 'View on OpenStreetMap', 'leitvia-studio' );
$leitvia_studio_map   = array(
	'lat'     => 51.4495,
	'lng'     => -2.5973,
	'zoom'    => 15,
	'markers' => array(
		array(
			'title'   => $leitvia_studio_place,
			'address' => $leitvia_studio_addr,
			'lat'     => 51.4495,
			'lng'     => -2.5973,
		),
	),
);
// The editor leaves an attribute at its default out of the block comment; a translated link text is no default.
if ( 'View on OpenStreetMap' !== $leitvia_studio_link ) {
	$leitvia_studio_map['linkText'] = $leitvia_studio_link;
}

ob_start();
?>
<!-- wp:group {"metadata":{"name":"Location with map"},"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|xl","bottom":"var:preset|spacing|xl"}}},"backgroundColor":"surface","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull has-surface-background-color has-background" style="padding-top:var(--wp--preset--spacing--xl);padding-bottom:var(--wp--preset--spacing--xl)">
	<!-- wp:columns {"verticalAlignment":"center","align":"wide","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|l","left":"var:preset|spacing|xxl"}}}} -->
	<div class="wp-block-columns alignwide are-vertically-aligned-center">
		<!-- wp:column {"verticalAlignment":"center","width":"45%"} -->
		<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:45%">
			<!-- wp:heading {"fontSize":"heading-l"} -->
			<h2 class="wp-block-heading has-heading-l-font-size"><?php echo esc_html__( 'Find us by the harbour', 'leitvia-studio' ); ?></h2>
			<!-- /wp:heading -->
			<!-- wp:paragraph {"fontSize":"lead"} -->
			<p class="has-lead-font-size"><?php echo esc_html( $leitvia_studio_addr ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:paragraph {"textColor":"ink-muted"} -->
			<p class="has-ink-muted-color has-text-color"><?php echo esc_html__( 'Ten minutes on foot from Temple Meads station along the river. The ferry stops at Prince Street, two doors down.', 'leitvia-studio' ); ?></p>
			<!-- /wp:paragraph -->
			<!-- wp:paragraph {"textColor":"ink-muted"} -->
			<p class="has-ink-muted-color has-text-color"><?php echo esc_html__( 'The entrance is level with the street. Bicycle racks are at the door, the nearest car park is on Wapping Road.', 'leitvia-studio' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:column -->
		<!-- wp:column {"verticalAlignment":"center","width":"55%"} -->
		<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:55%">
			<!-- wp:leitvia/map <?php echo serialize_block_attributes( $leitvia_studio_map ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment JSON, serialized as the editor does. ?> -->
			<div class="wp-block-leitvia-map is-height-medium"><ul class="wp-block-leitvia-map__places"><li><strong><?php echo esc_html( $leitvia_studio_place ); ?></strong><span><?php echo esc_html( $leitvia_studio_addr ); ?></span><a href="https://www.openstreetmap.org/?mlat=51.4495&amp;mlon=-2.5973#map=15/51.4495/-2.5973"><?php echo esc_html( $leitvia_studio_link ); ?></a></li></ul></div>
			<!-- /wp:leitvia/map -->
		</div>
		<!-- /wp:column -->
	</div>
	<!-- /wp:columns -->
</div>
<!-- /wp:group -->
<?php
return array(
	'title'       => __( 'Location with map', 'leitvia-studio' ),
	'description' => __( 'Heading, address and two short paragraphs on how to get there next to a map of the place, which loads only after the visitor agrees; until then the address and a link to OpenStreetMap stand in its place. Use on contact, visit or about pages of a business with one address.', 'leitvia-studio' ),
	'categories'  => array( 'contact' ),
	'keywords'    => array( __( 'map', 'leitvia-studio' ), __( 'location', 'leitvia-studio' ), __( 'address', 'leitvia-studio' ), __( 'directions', 'leitvia-studio' ), __( 'contact', 'leitvia-studio' ) ),
	'content'     => (string) ob_get_clean(),
);
