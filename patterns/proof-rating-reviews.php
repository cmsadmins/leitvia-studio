<?php
/**
 * Pattern "Reviews with stars": a heading above three quiet cards, each a review with its stars, the value as text, the
 * review and its author (leitvia/rating). Registered as leitvia-studio/proof-rating-reviews. Each rating names the
 * reviewed item and its type, so Studio adds a schema.org Review per card (Rating::render()); reviews of the own
 * business get no stars in search results, so the item is a course, product or book, never the company itself.
 *
 * @package LeitviaStudio
 */

defined( 'ABSPATH' ) || exit;

$leitvia_studio_item    = __( 'Evening pottery course', 'leitvia-studio' );
$leitvia_studio_reviews = array(
	array( 5, __( 'Spring term 2026', 'leitvia-studio' ), __( 'I came with no experience and left with six bowls I actually use. The pace was calm and every question got a proper answer.', 'leitvia-studio' ), __( 'Hannah Kerr', 'leitvia-studio' ) ),
	array( 4.5, __( 'Weekend intensive', 'leitvia-studio' ), __( 'Two full days at the wheel, with enough time to fail and try again. I would have liked one more glazing session.', 'leitvia-studio' ), __( 'Marcus Lindqvist', 'leitvia-studio' ) ),
	array( 5, __( 'Autumn term 2025', 'leitvia-studio' ), __( 'Small group, good clay and a teacher who notices when you are stuck before you say it. I booked the next term straight away.', 'leitvia-studio' ), __( 'Priya Raman', 'leitvia-studio' ) ),
);

ob_start();
?>
<!-- wp:group {"metadata":{"name":"Reviews with stars"},"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|xl","bottom":"var:preset|spacing|xl"}}},"backgroundColor":"surface","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull has-surface-background-color has-background" style="padding-top:var(--wp--preset--spacing--xl);padding-bottom:var(--wp--preset--spacing--xl)">
	<!-- wp:group {"align":"wide","layout":{"type":"constrained","contentSize":"44rem","justifyContent":"left"}} -->
	<div class="wp-block-group alignwide">
		<!-- wp:heading {"fontSize":"heading-l"} -->
		<h2 class="wp-block-heading has-heading-l-font-size"><?php echo esc_html__( 'What participants say about the course', 'leitvia-studio' ); ?></h2>
		<!-- /wp:heading -->
		<!-- wp:paragraph {"textColor":"ink-muted"} -->
		<p class="has-ink-muted-color has-text-color"><?php echo esc_html__( 'Reviews from the feedback form at the end of each term, published with the consent of their authors.', 'leitvia-studio' ); ?></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->
	<!-- wp:group {"align":"wide","style":{"spacing":{"margin":{"top":"var:preset|spacing|l"},"blockGap":"var:preset|spacing|l"}},"layout":{"type":"grid","columnCount":3,"minimumColumnWidth":"17rem"}} -->
	<div class="wp-block-group alignwide" style="margin-top:var(--wp--preset--spacing--l)">
		<?php foreach ( $leitvia_studio_reviews as list( $leitvia_studio_value, $leitvia_studio_label, $leitvia_studio_body, $leitvia_studio_author ) ) : ?>
		<!-- wp:group {"className":"is-style-card"} -->
		<div class="wp-block-group is-style-card">
			<?php
			$leitvia_studio_rating = array(
				'rating'       => $leitvia_studio_value,
				'label'        => $leitvia_studio_label,
				'reviewBody'   => $leitvia_studio_body,
				'reviewAuthor' => $leitvia_studio_author,
				'itemName'     => $leitvia_studio_item,
				'itemType'     => 'Course',
			);
			?>
			<!-- wp:leitvia/rating <?php echo serialize_block_attributes( $leitvia_studio_rating ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block comment JSON, serialized as the editor does. ?> /-->
		</div>
		<!-- /wp:group -->
		<?php endforeach; ?>
	</div>
	<!-- /wp:group -->
</div>
<!-- /wp:group -->
<?php
return array(
	'title'       => __( 'Reviews with stars', 'leitvia-studio' ),
	'description' => __( 'Heading and a note on where the reviews come from above three cards, each with stars, the rating as text, a short review and its author, marked up as reviews of one course or product for search engines. Use on the page of a course, product or book that has real reviews.', 'leitvia-studio' ),
	'categories'  => array( 'testimonials' ),
	'keywords'    => array( __( 'reviews', 'leitvia-studio' ), __( 'rating', 'leitvia-studio' ), __( 'stars', 'leitvia-studio' ), __( 'testimonials', 'leitvia-studio' ) ),
	'content'     => (string) ob_get_clean(),
);
