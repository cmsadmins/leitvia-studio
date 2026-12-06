// Script module @leitvia/lightbox-focus (class-lightbox-focus.php): keeps Tab inside the open lightbox of core images.
// Core cycles between its close button and the previous and next buttons, but a single image hides the latter two,
// so Tab from "Close" left the dialog. This cycles over the buttons that are shown; core does the rest.
document.addEventListener(
	'keydown',
	( event ) => {
		const overlay = document.querySelector( '.wp-lightbox-overlay.active' );
		if ( 'Tab' !== event.key || ! overlay ) {
			return;
		}
		const buttons = [ ...overlay.querySelectorAll( 'button' ) ].filter(
			( button ) => ! button.hidden
		);
		const edge = event.shiftKey ? buttons[ 0 ] : buttons.at( -1 );
		const active = overlay.ownerDocument.activeElement;
		if (
			buttons.length &&
			( active === edge || ! overlay.contains( active ) )
		) {
			event.preventDefault();
			event.stopImmediatePropagation();
			( event.shiftKey ? buttons.at( -1 ) : buttons[ 0 ] ).focus();
		}
	},
	true
);

// Caption and position of the open image. The overlay of core stands inside the figure of its image, so the caption
// is that figure's figcaption; in a gallery the container of the image carries its position (number() in
// class-lightbox-focus.php). Core swaps the image in place for previous and next, so the source is found again by the
// address of the shown image. A line in the overlay with role="status" speaks the change; without a caption or
// position it stays empty and hidden.
const INFO = 'leitvia-lightbox-info';

function sourceOf( overlay ) {
	const shown = overlay.querySelector( 'img' )?.currentSrc;
	const containers = [
		...document.querySelectorAll( '.wp-lightbox-container' ),
	];
	return (
		containers.find(
			( container ) =>
				shown && container.querySelector( 'img' )?.currentSrc === shown
		) ??
		overlay.closest( 'figure' )?.querySelector( '.wp-lightbox-container' )
	);
}

function describe( overlay ) {
	let info = overlay.querySelector( `.${ INFO }` );
	if ( ! info ) {
		info = overlay.ownerDocument.createElement( 'p' );
		info.className = INFO;
		info.setAttribute( 'role', 'status' );
		overlay.append( info );
	}
	const source = sourceOf( overlay );
	const caption = (
		source?.closest( 'figure' )?.querySelector( 'figcaption' )
			?.textContent ?? ''
	).trim();
	const position = source?.dataset?.leitviaCounter;
	info.textContent = [ position, caption ].filter( Boolean ).join( ' · ' );
	info.hidden = ! info.textContent;
}

new window.MutationObserver( ( records ) => {
	for ( const { target } of records ) {
		const overlay = target.closest?.( '.wp-lightbox-overlay.active' );
		if ( overlay ) {
			describe( overlay );
		}
	}
} ).observe( document.body, {
	subtree: true,
	attributes: true,
	attributeFilter: [ 'class', 'src' ],
} );
