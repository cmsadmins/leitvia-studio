// Runs in the draft preview of the setup assistant (Setup\Draft_Preview loads it there only). Takes live changes from
// the assistant without a new render: CSS variables (leitvia-setup:vars) and texts of name, tagline, logo and company
// details (leitvia-setup:fields). In expert mode (leitvia-setup:init) every section, header and footer gets two buttons
// that ask the assistant for the previous or next pattern (leitvia-setup:swap). Reports ready and the page height.
// Messages count only between this page and its parent on the same origin. Links and forms stay inert. Only color
// presets with color values and a logo on the site's own origin get through, so no message makes the page load
// anything from another host.
import { frameVars, onAccent, ownOrigin } from './setup/model.mjs';

const origin = window.location.origin;
const host = window.parent !== window ? window.parent : null;
let labels = {};

const send = ( message ) => host?.postMessage( message, origin );

const STYLE = `
.leitvia-setup-swap{position:absolute;top:8px;right:8px;z-index:100;display:flex;gap:4px;opacity:0}
[data-leitvia-section]:hover>.leitvia-setup-swap,[data-leitvia-section]:focus-within>.leitvia-setup-swap{opacity:1}
.leitvia-setup-swap button{min-width:44px;min-height:44px;padding:0 8px;font:700 18px/1 sans-serif;background:#fff;color:#000;border:1px solid #000;cursor:pointer}
.leitvia-setup-swap button:focus-visible{outline:3px solid #B84A00;outline-offset:2px}
`;

const ACCENT = '--wp--preset--color--accent';

function setVars( vars ) {
	const style = document.documentElement.style;
	for ( const [ name, value ] of frameVars( vars ) ) {
		if ( '' === value ) {
			style.removeProperty( name );
		} else {
			style.setProperty( name, value );
		}
	}
	// Text on the accent follows it as Look::on_accent() would choose it; the server render does the same on reload.
	if ( frameVars( vars ).some( ( [ name ] ) => ACCENT === name ) ) {
		style.removeProperty( '--wp--preset--color--on-accent' );
		const read = ( name ) =>
			window
				.getComputedStyle( document.documentElement )
				.getPropertyValue( name )
				.trim();
		const on = onAccent(
			read( ACCENT ),
			read( '--wp--preset--color--ink' ) || '#111111'
		);
		if ( on ) {
			style.setProperty( '--wp--preset--color--on-accent', on );
		}
	}
}

function setFields( fields ) {
	for ( const [ name, value ] of Object.entries( fields ?? {} ) ) {
		document
			.querySelectorAll(
				`[data-leitvia-field="${ window.CSS.escape( name ) }"]`
			)
			.forEach( ( element ) => {
				if ( 'site_logo' === name ) {
					const image = element.querySelector( 'img' );
					if ( image ) {
						const url = ownOrigin( value?.url, origin );
						image.removeAttribute( 'srcset' );
						image.hidden = ! url;
						// An empty src would request the page itself.
						if ( url ) {
							image.src = url;
						}
						image.alt = value?.alt ?? '';
					}
					return;
				}
				const text =
					'string' === typeof value && '' !== value
						? value
						: `[${ labels[ name ] ?? name }]`;
				// The site title keeps its link to the front page.
				( element.querySelector( 'a' ) ?? element ).textContent = text;
			} );
	}
}

function swapButtons( expert ) {
	document
		.querySelectorAll( '.leitvia-setup-swap' )
		.forEach( ( bar ) => bar.remove() );
	if ( ! expert ) {
		return;
	}
	if ( ! document.getElementById( 'leitvia-setup-swap-style' ) ) {
		const style = document.createElement( 'style' );
		style.id = 'leitvia-setup-swap-style';
		style.textContent = STYLE;
		document.head.append( style );
	}
	document
		.querySelectorAll( '[data-leitvia-section]' )
		.forEach( ( section ) => {
			const bar = document.createElement( 'div' );
			bar.className = 'leitvia-setup-swap';
			for ( const [ direction, label, symbol ] of [
				[ -1, labels.previous, '←' ],
				[ 1, labels.next, '→' ],
			] ) {
				const button = document.createElement( 'button' );
				button.type = 'button';
				button.textContent = symbol;
				button.setAttribute( 'aria-label', label ?? symbol );
				button.addEventListener( 'click', () =>
					send( {
						type: 'leitvia-setup:swap',
						section: section.dataset.leitviaSection,
						pattern: section.dataset.leitviaPattern ?? '',
						direction,
					} )
				);
				bar.append( button );
			}
			// A sticky header keeps its position; the bar sits in the section, first in its tab order.
			if ( 'static' === window.getComputedStyle( section ).position ) {
				section.style.position = 'relative';
			}
			section.prepend( bar );
		} );
}

window.addEventListener( 'message', ( event ) => {
	if ( event.origin !== origin || ! host || event.source !== host ) {
		return;
	}
	const data = event.data ?? {};
	if ( 'leitvia-setup:vars' === data.type ) {
		setVars( data.vars );
	} else if ( 'leitvia-setup:fields' === data.type ) {
		setFields( data.fields );
	} else if ( 'leitvia-setup:init' === data.type ) {
		labels = data.labels ?? {};
		swapButtons( Boolean( data.expert ) );
	}
} );

// Preview only: nothing navigates away or submits, as in the Lab preview.
document.addEventListener(
	'click',
	( event ) => {
		if ( event.target.closest?.( 'a[href]' ) ) {
			event.preventDefault();
		}
	},
	true
);
document.addEventListener(
	'submit',
	( event ) => event.preventDefault(),
	true
);

new window.ResizeObserver( () =>
	send( {
		type: 'leitvia-setup:height',
		height: document.documentElement.scrollHeight,
	} )
).observe( document.documentElement );

send( { type: 'leitvia-setup:ready' } );
