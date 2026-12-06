<?php
/**
 * Pattern "Entries as cards with filter": a heading above the entries of one post type as a grid of cards, with filter
 * chips above the grid (leitvia/query-filter) and a link to more entries below it (leitvia/load-more). Registered as
 * leitvia-studio/teaser-type-cards-filter. The query lists posts and filters by category; an overview of a post type of
 * the content model sets query.postType to that type and the facets to its taxonomy or fields, such as a range on a
 * number field.
 *
 * @package LeitviaStudio
 */

defined( 'ABSPATH' ) || exit;

ob_start();
?>
<!-- wp:group {"metadata":{"name":"Entries as cards with filter"},"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|xl","bottom":"var:preset|spacing|xl"}}},"backgroundColor":"surface","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull has-surface-background-color has-background" style="padding-top:var(--wp--preset--spacing--xl);padding-bottom:var(--wp--preset--spacing--xl)">
	<!-- wp:heading {"align":"wide","fontSize":"heading-l"} -->
	<h2 class="wp-block-heading alignwide has-heading-l-font-size"><?php echo esc_html__( 'Find a course that fits', 'leitvia-studio' ); ?></h2>
	<!-- /wp:heading -->
	<!-- wp:query {"queryId":160,"query":{"perPage":6,"pages":0,"offset":0,"postType":"post","order":"desc","orderBy":"date","author":"","search":"","exclude":[],"sticky":"ignore","inherit":false},"align":"wide","style":{"spacing":{"margin":{"top":"var:preset|spacing|l"}}}} -->
	<div class="wp-block-query alignwide">
		<!-- wp:leitvia/query-filter {"facets":[{"key":"category","control":"chips"}]} /-->
		<!-- wp:post-template {"leitviaAnimation":"stagger","style":{"spacing":{"blockGap":"var:preset|spacing|l"}},"layout":{"type":"grid","columnCount":3,"minimumColumnWidth":"17rem"}} -->
			<!-- wp:group {"className":"is-style-card","style":{"spacing":{"blockGap":"var:preset|spacing|xs"}}} -->
			<div class="wp-block-group is-style-card">
				<!-- wp:post-featured-image {"aspectRatio":"3/2","sizeSlug":"large","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|s"}}}} /-->
				<!-- wp:post-title {"level":3,"isLink":true,"style":{"elements":{"link":{"color":{"text":"var:preset|color|ink"}}}},"fontSize":"heading-s"} /-->
				<!-- wp:post-excerpt {"excerptLength":20,"textColor":"ink-muted"} /-->
				<!-- wp:read-more /-->
			</div>
			<!-- /wp:group -->
		<!-- /wp:post-template -->
		<!-- wp:leitvia/load-more /-->
		<!-- wp:query-no-results -->
			<!-- wp:paragraph {"textColor":"ink-muted"} -->
			<p class="has-ink-muted-color has-text-color"><?php echo esc_html__( 'There are no entries for this choice. Pick another topic or show all.', 'leitvia-studio' ); ?></p>
			<!-- /wp:paragraph -->
		<!-- /wp:query-no-results -->
	</div>
	<!-- /wp:query -->
</div>
<!-- /wp:group -->
<?php
return array(
	'title'       => __( 'Entries as cards with filter', 'leitvia-studio' ),
	'description' => __( 'Heading above the entries of one post type as a grid of cards with image, linked title, excerpt and a read-more link, filter chips above the grid and a link to more entries below it. Use as the overview of courses, properties, projects or other entries that visitors narrow down by topic or by a range of values.', 'leitvia-studio' ),
	'categories'  => array( 'query' ),
	'keywords'    => array( __( 'entries', 'leitvia-studio' ), __( 'cards', 'leitvia-studio' ), __( 'filter', 'leitvia-studio' ), __( 'load more', 'leitvia-studio' ), __( 'content model', 'leitvia-studio' ) ),
	'blockTypes'  => array( 'core/query' ),
	'content'     => (string) ob_get_clean(),
);
