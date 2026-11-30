// Script module @leitvia/sticky-header (includes/blocks/class-sticky-header.php): measures the header the theme keeps
// at the top of the screen. Its height goes to --leitvia-sticky-header-height on html, the scroll padding of the theme
// that keeps focused elements and jump targets below the header (WCAG 2.4.11); a header taller than a quarter of the
// window gets data-leitvia-header-tall on html, and the theme lets it scroll away (WCAG 1.4.10). The height does not
// depend on whether the header sticks, so nothing moves on the page. A service bar on top of the header (class
// leitvia-service-bar) hands its height in as --leitvia-service-bar-height: on phones the theme lets it scroll away
// and only the row below it sticks. The first row of a header in two rows (class leitvia-header-top) hands its height
// in as --leitvia-header-top-height: from 600 px the theme lets it scroll away, and only the bar below it counts
// for a header taller than a quarter of the window; below, where both rows share one line, the height is 0. An
// address with an anchor (a link from another page) scrolls to its target before the height is known, with the
// padding of the theme for an unmeasured header (a quarter of the window): once the first height is set, the target
// scrolls into view again with the measured padding, so it stops right below the header. Only on a fresh visit, never
// after a reload or back and forward, where the browser restores where the visitor was.
const root = document.documentElement;
const header = document.querySelector( '.wp-site-blocks > header' );
// The announcement bar of Studio scrolls away like a service bar, as first block of the header or of its group.
const bar = header?.querySelector(
	':scope > * > .leitvia-service-bar:first-child, :scope > .wp-block-leitvia-announcement-bar:first-child, :scope > * > .wp-block-leitvia-announcement-bar:first-child'
);
const top = header?.querySelector(
	':scope > * > .leitvia-header-top:first-child'
);

// A custom property on html inherits to every element: each change restyles the whole page. So all sizes are read
// first and only changed values are written, in one go: at most one style pass per change of the header, none when
// a resize leaves its height as it was.
const set = ( name, value ) => {
	if ( root.style.getPropertyValue( name ) !== value ) {
		root.style.setProperty( name, value );
	}
};

if ( header ) {
	let jumped = false;
	const update = () => {
		const height = header.getBoundingClientRect().height;
		// The first row of a header in two rows scrolls away: only the bar below it covers the page. Below 600 px the
		// theme sets both rows on one line, which sticks as a whole: nothing scrolls away there.
		const below = top?.nextElementSibling?.getBoundingClientRect().top;
		const first =
			top &&
			undefined !== below &&
			top.getBoundingClientRect().bottom <= below + 1
				? Math.floor( top.getBoundingClientRect().height )
				: 0;
		// Rounded like the header: the offset (header minus bar) is the visible row rounded up, never a pixel short of
		// it. The bar counts from the top of the header, so the padding of a group above it scrolls away with it.
		const row = bar
			? Math.ceil(
					height -
						( bar.getBoundingClientRect().bottom -
							header.getBoundingClientRect().top )
				)
			: 0;
		set( '--leitvia-sticky-header-height', `${ Math.ceil( height ) }px` );
		if ( bar ) {
			set(
				'--leitvia-service-bar-height',
				`${ Math.ceil( height ) - row }px`
			);
		}
		if ( top ) {
			set( '--leitvia-header-top-height', `${ first }px` );
		}
		root.toggleAttribute(
			'data-leitvia-header-tall',
			height - first > window.innerHeight / 4
		);
		if ( ! jumped ) {
			jumped = true;
			const [ visit ] =
				window.performance.getEntriesByType( 'navigation' );
			if ( ! visit || 'navigate' === visit.type ) {
				document.querySelector( ':target' )?.scrollIntoView();
			}
		}
	};
	new window.ResizeObserver( update ).observe( header );
	window.addEventListener( 'resize', update );
}
