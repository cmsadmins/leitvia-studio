import { store, getContext, getElement } from '@wordpress/interactivity';

const { state } = store( 'leitvia/marquee', {
	state: {
		get label() {
			return getContext().paused ? state.play : state.pause;
		},
	},
	actions: {
		toggle() {
			const context = getContext();
			context.paused = ! context.paused;
		},
	},
	callbacks: {
		// Motion only without reduced motion and without "Motion off" (accessibility bar on html, site setting on
		// body). The copy of the track closes the loop; it is hidden from assistive technology and out of the focus
		// order.
		init() {
			if (
				window.matchMedia( '(prefers-reduced-motion: reduce)' )
					.matches ||
				document.querySelector(
					':root.leitvia-motion-off, body.leitvia-motion-off'
				)
			) {
				return;
			}
			const { ref } = getElement();
			const track = ref.querySelector(
				'.wp-block-leitvia-marquee__track'
			);
			const copy = track.cloneNode( true );
			copy.setAttribute( 'aria-hidden', 'true' );
			copy.inert = true;
			copy.querySelectorAll( '[id]' ).forEach( ( el ) =>
				el.removeAttribute( 'id' )
			);
			track.after( copy );
			// A link reached by keyboard: the style sheet puts the band back at its start (:has(:focus-visible)), so the
			// link can scroll into view wherever the band stood (WCAG 2.4.7, 2.4.11). Left again, the band runs from the
			// start, unscrolled.
			const viewport = track.parentElement;
			viewport.addEventListener( 'focusin', ( { target } ) => {
				if ( target.matches( ':focus-visible' ) ) {
					target.scrollIntoView( {
						block: 'nearest',
						inline: 'center',
					} );
				}
			} );
			viewport.addEventListener( 'focusout', ( { relatedTarget } ) => {
				if ( ! viewport.contains( relatedTarget ) ) {
					viewport.scrollLeft = 0;
				}
			} );
			getContext().running = true;
		},
	},
} );
