<?php
/**
 * Pattern "Mega menu with image entries and a promo box": entries of a small image (a product word mark or a
 * picture), a linked title and one line in a grid of two columns with rows of one height, a row of plain links with
 * icons below them, and a promo box on the dark band (block style Inverse) beside both over the whole height of the
 * panel. The panel takes the width of the header row and starts at its edge. The first entry stands on accent-soft,
 * the one most people start with. The mark is the background color of the entry group, no setting of the grid: an
 * edit at the path ID of an entry with attributes backgroundColor null takes it off (all entries of the same weight),
 * accent-soft puts it on another entry; a panel of several grids marks one entry at most. Every entry keeps the same
 * padding with or without it. Registered as leitvia-studio/mega-menu-image-entries (Blocks::patterns()).
 *
 * Each entry is a group with the class leitvia-mega-menu-media: the image stands at a height of 2.5rem beside the
 * title, a word mark as wide as it needs; a lockup given a height of its own (height without width in the image block,
 * such as 1.5rem) keeps that height and takes the width of its aspect ratio. Where an entry is too narrow for it, all
 * lockups of the grid stand at the height at which the widest fits its entry, the box of each as large as the logo
 * (the theme with --leitvia-logo-grid from Leitvia Studio). A lockup of 12:1 to 16:1 at 1.5rem needs about 300 to
 * 400 px: for the full height keep the grid at two columns (columns 2 on the grid, not three). The image is decorative (empty alt), since the title beside it names the
 * link; an entry whose image is the whole label (a word mark without a title) needs its link on the image and the
 * product name as alt. In place of an image an entry may hold a leitvia/icon. Without a promo, remove its column; the
 * grid then takes the whole width. In the mobile overlay the panel lists the entries one below the other.
 *
 * @package LeitviaStudio
 */

defined( 'ABSPATH' ) || exit;

ob_start();
?>
<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|m"}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch"}} -->
<div class="wp-block-group">
	<!-- wp:columns {"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|m","left":"var:preset|spacing|l"}}}} -->
	<div class="wp-block-columns">
		<!-- wp:column {"style":{"spacing":{"blockGap":"var:preset|spacing|m"}}} -->
		<div class="wp-block-column">
			<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|xs"}},"layout":{"type":"grid","columnCount":2,"minimumColumnWidth":"14rem"}} -->
			<div class="wp-block-group">
				<!-- wp:group {"className":"leitvia-mega-menu-media","style":{"spacing":{"blockGap":"var:preset|spacing|s"}},"backgroundColor":"accent-soft","layout":{"type":"flex","flexWrap":"nowrap"}} -->
				<div class="wp-block-group leitvia-mega-menu-media has-accent-soft-background-color has-background">
					<!-- wp:image {"aspectRatio":"1","scale":"cover","sizeSlug":"thumbnail","linkDestination":"none","metadata":{"leitviaDecorative":true}} -->
					<figure class="wp-block-image size-thumbnail"><img src="<?php echo esc_url( plugins_url( 'assets/images/landscape.webp', LEITVIA_STUDIO_FILE ) ); ?>" alt="" style="aspect-ratio:1;object-fit:cover"/></figure>
					<!-- /wp:image -->
					<!-- wp:group {"style":{"spacing":{"blockGap":"0"}},"layout":{"type":"flex","orientation":"vertical"}} -->
					<div class="wp-block-group">
						<!-- wp:paragraph -->
						<p><a href="<?php echo esc_url( home_url( '/products/' ) ); ?>"><?php echo esc_html__( 'Analytics', 'leitvia-studio' ); ?></a></p>
						<!-- /wp:paragraph -->
						<!-- wp:paragraph {"textColor":"ink-muted","fontSize":"meta"} -->
						<p class="has-ink-muted-color has-text-color has-meta-font-size"><?php echo esc_html__( 'Reports on visits and sales in one view.', 'leitvia-studio' ); ?></p>
						<!-- /wp:paragraph -->
					</div>
					<!-- /wp:group -->
				</div>
				<!-- /wp:group -->
				<!-- wp:group {"className":"leitvia-mega-menu-media","style":{"spacing":{"blockGap":"var:preset|spacing|s"}},"layout":{"type":"flex","flexWrap":"nowrap"}} -->
				<div class="wp-block-group leitvia-mega-menu-media">
					<!-- wp:image {"aspectRatio":"1","scale":"cover","sizeSlug":"thumbnail","linkDestination":"none","metadata":{"leitviaDecorative":true}} -->
					<figure class="wp-block-image size-thumbnail"><img src="<?php echo esc_url( plugins_url( 'assets/images/landscape.webp', LEITVIA_STUDIO_FILE ) ); ?>" alt="" style="aspect-ratio:1;object-fit:cover"/></figure>
					<!-- /wp:image -->
					<!-- wp:group {"style":{"spacing":{"blockGap":"0"}},"layout":{"type":"flex","orientation":"vertical"}} -->
					<div class="wp-block-group">
						<!-- wp:paragraph -->
						<p><a href="<?php echo esc_url( home_url( '/products/' ) ); ?>"><?php echo esc_html__( 'Monitoring', 'leitvia-studio' ); ?></a></p>
						<!-- /wp:paragraph -->
						<!-- wp:paragraph {"textColor":"ink-muted","fontSize":"meta"} -->
						<p class="has-ink-muted-color has-text-color has-meta-font-size"><?php echo esc_html__( 'Alerts before your visitors notice a problem.', 'leitvia-studio' ); ?></p>
						<!-- /wp:paragraph -->
					</div>
					<!-- /wp:group -->
				</div>
				<!-- /wp:group -->
				<!-- wp:group {"className":"leitvia-mega-menu-media","style":{"spacing":{"blockGap":"var:preset|spacing|s"}},"layout":{"type":"flex","flexWrap":"nowrap"}} -->
				<div class="wp-block-group leitvia-mega-menu-media">
					<!-- wp:image {"aspectRatio":"1","scale":"cover","sizeSlug":"thumbnail","linkDestination":"none","metadata":{"leitviaDecorative":true}} -->
					<figure class="wp-block-image size-thumbnail"><img src="<?php echo esc_url( plugins_url( 'assets/images/landscape.webp', LEITVIA_STUDIO_FILE ) ); ?>" alt="" style="aspect-ratio:1;object-fit:cover"/></figure>
					<!-- /wp:image -->
					<!-- wp:group {"style":{"spacing":{"blockGap":"0"}},"layout":{"type":"flex","orientation":"vertical"}} -->
					<div class="wp-block-group">
						<!-- wp:paragraph -->
						<p><a href="<?php echo esc_url( home_url( '/products/' ) ); ?>"><?php echo esc_html__( 'Backups', 'leitvia-studio' ); ?></a></p>
						<!-- /wp:paragraph -->
						<!-- wp:paragraph {"textColor":"ink-muted","fontSize":"meta"} -->
						<p class="has-ink-muted-color has-text-color has-meta-font-size"><?php echo esc_html__( 'Daily copies, restored with one click.', 'leitvia-studio' ); ?></p>
						<!-- /wp:paragraph -->
					</div>
					<!-- /wp:group -->
				</div>
				<!-- /wp:group -->
				<!-- wp:group {"className":"leitvia-mega-menu-media","style":{"spacing":{"blockGap":"var:preset|spacing|s"}},"layout":{"type":"flex","flexWrap":"nowrap"}} -->
				<div class="wp-block-group leitvia-mega-menu-media">
					<!-- wp:image {"aspectRatio":"1","scale":"cover","sizeSlug":"thumbnail","linkDestination":"none","metadata":{"leitviaDecorative":true}} -->
					<figure class="wp-block-image size-thumbnail"><img src="<?php echo esc_url( plugins_url( 'assets/images/landscape.webp', LEITVIA_STUDIO_FILE ) ); ?>" alt="" style="aspect-ratio:1;object-fit:cover"/></figure>
					<!-- /wp:image -->
					<!-- wp:group {"style":{"spacing":{"blockGap":"0"}},"layout":{"type":"flex","orientation":"vertical"}} -->
					<div class="wp-block-group">
						<!-- wp:paragraph -->
						<p><a href="<?php echo esc_url( home_url( '/products/' ) ); ?>"><?php echo esc_html__( 'Security', 'leitvia-studio' ); ?></a></p>
						<!-- /wp:paragraph -->
						<!-- wp:paragraph {"textColor":"ink-muted","fontSize":"meta"} -->
						<p class="has-ink-muted-color has-text-color has-meta-font-size"><?php echo esc_html__( 'Firewall and malware scan for every site.', 'leitvia-studio' ); ?></p>
						<!-- /wp:paragraph -->
					</div>
					<!-- /wp:group -->
				</div>
				<!-- /wp:group -->
				<!-- wp:group {"className":"leitvia-mega-menu-media","style":{"spacing":{"blockGap":"var:preset|spacing|s"}},"layout":{"type":"flex","flexWrap":"nowrap"}} -->
				<div class="wp-block-group leitvia-mega-menu-media">
					<!-- wp:image {"aspectRatio":"1","scale":"cover","sizeSlug":"thumbnail","linkDestination":"none","metadata":{"leitviaDecorative":true}} -->
					<figure class="wp-block-image size-thumbnail"><img src="<?php echo esc_url( plugins_url( 'assets/images/landscape.webp', LEITVIA_STUDIO_FILE ) ); ?>" alt="" style="aspect-ratio:1;object-fit:cover"/></figure>
					<!-- /wp:image -->
					<!-- wp:group {"style":{"spacing":{"blockGap":"0"}},"layout":{"type":"flex","orientation":"vertical"}} -->
					<div class="wp-block-group">
						<!-- wp:paragraph -->
						<p><a href="<?php echo esc_url( home_url( '/products/' ) ); ?>"><?php echo esc_html__( 'Forms', 'leitvia-studio' ); ?></a></p>
						<!-- /wp:paragraph -->
						<!-- wp:paragraph {"textColor":"ink-muted","fontSize":"meta"} -->
						<p class="has-ink-muted-color has-text-color has-meta-font-size"><?php echo esc_html__( 'Contact and order forms without extra plugins.', 'leitvia-studio' ); ?></p>
						<!-- /wp:paragraph -->
					</div>
					<!-- /wp:group -->
				</div>
				<!-- /wp:group -->
				<!-- wp:group {"className":"leitvia-mega-menu-media","style":{"spacing":{"blockGap":"var:preset|spacing|s"}},"layout":{"type":"flex","flexWrap":"nowrap"}} -->
				<div class="wp-block-group leitvia-mega-menu-media">
					<!-- wp:image {"aspectRatio":"1","scale":"cover","sizeSlug":"thumbnail","linkDestination":"none","metadata":{"leitviaDecorative":true}} -->
					<figure class="wp-block-image size-thumbnail"><img src="<?php echo esc_url( plugins_url( 'assets/images/landscape.webp', LEITVIA_STUDIO_FILE ) ); ?>" alt="" style="aspect-ratio:1;object-fit:cover"/></figure>
					<!-- /wp:image -->
					<!-- wp:group {"style":{"spacing":{"blockGap":"0"}},"layout":{"type":"flex","orientation":"vertical"}} -->
					<div class="wp-block-group">
						<!-- wp:paragraph -->
						<p><a href="<?php echo esc_url( home_url( '/products/' ) ); ?>"><?php echo esc_html__( 'Newsletter', 'leitvia-studio' ); ?></a></p>
						<!-- /wp:paragraph -->
						<!-- wp:paragraph {"textColor":"ink-muted","fontSize":"meta"} -->
						<p class="has-ink-muted-color has-text-color has-meta-font-size"><?php echo esc_html__( 'Send updates to the people who asked for them.', 'leitvia-studio' ); ?></p>
						<!-- /wp:paragraph -->
					</div>
					<!-- /wp:group -->
				</div>
				<!-- /wp:group -->
			</div>
			<!-- /wp:group -->
			<!-- wp:group {"className":"leitvia-mega-menu-footer","style":{"border":{"top":{"color":"var:preset|color|stroke","width":"0.0625rem"}},"spacing":{"padding":{"top":"var:preset|spacing|s"},"blockGap":"var:preset|spacing|m"}},"fontSize":"meta","layout":{"type":"flex","flexWrap":"wrap"}} -->
			<div class="wp-block-group leitvia-mega-menu-footer has-meta-font-size" style="border-top-color:var(--wp--preset--color--stroke);border-top-width:0.0625rem;padding-top:var(--wp--preset--spacing--s)">
				<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|xs"}},"layout":{"type":"flex","flexWrap":"nowrap"}} -->
				<div class="wp-block-group">
					<!-- wp:leitvia/icon {"icon":"book-open","textColor":"accent","fontSize":"body"} /-->
					<!-- wp:paragraph -->
					<p><a href="<?php echo esc_url( home_url( '/docs/' ) ); ?>"><?php echo esc_html__( 'Documentation', 'leitvia-studio' ); ?></a></p>
					<!-- /wp:paragraph -->
				</div>
				<!-- /wp:group -->
				<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|xs"}},"layout":{"type":"flex","flexWrap":"nowrap"}} -->
				<div class="wp-block-group">
					<!-- wp:leitvia/icon {"icon":"message-circle","textColor":"accent","fontSize":"body"} /-->
					<!-- wp:paragraph -->
					<p><a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>"><?php echo esc_html__( 'Support', 'leitvia-studio' ); ?></a></p>
					<!-- /wp:paragraph -->
				</div>
				<!-- /wp:group -->
				<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|xs"}},"layout":{"type":"flex","flexWrap":"nowrap"}} -->
				<div class="wp-block-group">
					<!-- wp:leitvia/icon {"icon":"calendar","textColor":"accent","fontSize":"body"} /-->
					<!-- wp:paragraph -->
					<p><a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>"><?php echo esc_html__( 'Book a demo', 'leitvia-studio' ); ?></a></p>
					<!-- /wp:paragraph -->
				</div>
				<!-- /wp:group -->
			</div>
			<!-- /wp:group -->
		</div>
		<!-- /wp:column -->
		<!-- wp:column -->
		<div class="wp-block-column">
			<!-- wp:group {"className":"is-style-inverse","style":{"spacing":{"blockGap":"var:preset|spacing|s"}},"layout":{"type":"flex","orientation":"vertical"}} -->
			<div class="wp-block-group is-style-inverse">
				<!-- wp:paragraph {"className":"is-style-eyebrow"} -->
				<p class="is-style-eyebrow"><?php echo esc_html__( 'New', 'leitvia-studio' ); ?></p>
				<!-- /wp:paragraph -->
				<!-- wp:heading {"fontSize":"lead"} -->
				<h2 class="wp-block-heading has-lead-font-size"><?php echo esc_html__( 'All tools in one plan', 'leitvia-studio' ); ?></h2>
				<!-- /wp:heading -->
				<!-- wp:paragraph {"fontSize":"meta"} -->
				<p class="has-meta-font-size"><?php echo esc_html__( 'Every product above for one monthly price, with support included.', 'leitvia-studio' ); ?></p>
				<!-- /wp:paragraph -->
				<!-- wp:buttons -->
				<div class="wp-block-buttons">
					<!-- wp:button -->
					<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( home_url( '/pricing/' ) ); ?>"><?php echo esc_html__( 'See the plans', 'leitvia-studio' ); ?></a></div>
					<!-- /wp:button -->
				</div>
				<!-- /wp:buttons -->
			</div>
			<!-- /wp:group -->
		</div>
		<!-- /wp:column -->
	</div>
	<!-- /wp:columns -->
</div>
<!-- /wp:group -->
<?php
return array(
	'title'       => __( 'Mega menu with image entries and a promo box', 'leitvia-studio' ),
	'description' => __( 'Entries of a small image or product logo, a linked title and one line in two columns of even rows, the first one marked, a row of links with icons below them and a promo box on the dark band beside both over the whole height, for the panel of a mega menu.', 'leitvia-studio' ),
	'categories'  => array( 'header' ),
	'keywords'    => array( __( 'mega menu', 'leitvia-studio' ), __( 'navigation', 'leitvia-studio' ), __( 'products', 'leitvia-studio' ), __( 'logos', 'leitvia-studio' ) ),
	'blockTypes'  => array( 'core/template-part/mega-menu' ),
	'content'     => (string) ob_get_clean(),
);
