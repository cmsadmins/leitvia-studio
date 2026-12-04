import { store } from '@wordpress/interactivity';

store( 'leitvia/spotlight', {
	actions: {
		// One open point per spotlight. toggle does not bubble, so every <details> carries the directive.
		toggle( event ) {
			const details = event.target;
			if ( ! details.open ) {
				return;
			}
			details
				.closest( '.wp-block-leitvia-spotlight' )
				.querySelectorAll( 'details[open]' )
				.forEach( ( other ) => {
					if ( other !== details ) {
						other.open = false;
					}
				} );
		},
		// Escape closes the open point and returns focus to its summary.
		keydown( event ) {
			const details = event.target.closest( 'details[open]' );
			if ( 'Escape' === event.key && details ) {
				details.open = false;
				details.querySelector( 'summary' ).focus();
				event.preventDefault();
			}
		},
	},
} );

// Points on the image closer than one marker to another would cover each other, and a covered marker is no target of
// 24 px any more (WCAG 2.5.8, axe target-size). Such a spotlight keeps the list layout at that width (class is-list,
// style.scss) until it is wide enough. Centres in pixels from --x and --y of each point, as style.scss places them.
const crowded = ( spotlight ) => {
	const image = spotlight.querySelector( ':scope > .wp-block-image img' );
	const summary = spotlight.querySelector( ':scope > details > summary' );
	if ( ! image || ! summary ) {
		return false;
	}
	const size = parseFloat(
		window.getComputedStyle( summary, '::before' ).width
	);
	const { width, height } = image.getBoundingClientRect();
	const centres = [ ...spotlight.querySelectorAll( ':scope > details' ) ].map(
		( point ) => [
			( parseFloat( point.style.getPropertyValue( '--x' ) ) * width ) /
				100,
			( parseFloat( point.style.getPropertyValue( '--y' ) ) * height ) /
				100,
		]
	);
	return centres.some( ( [ x, y ], i ) =>
		centres
			.slice( i + 1 )
			.some(
				( [ u, v ] ) =>
					Math.abs( x - u ) < size && Math.abs( y - v ) < size
			)
	);
};

const observer = new window.ResizeObserver( ( entries ) =>
	entries.forEach( ( { target } ) =>
		target.classList.toggle( 'is-list', crowded( target ) )
	)
);
document
	.querySelectorAll( '.wp-block-leitvia-spotlight' )
	.forEach( ( spotlight ) => observer.observe( spotlight ) );
