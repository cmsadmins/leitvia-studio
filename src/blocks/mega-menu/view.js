// Mega menu (leitvia/mega-menu): APG disclosure navigation on top of the server markup (class-mega-menu.php).
// Without this module the item is a link to its overview page and the panel shows while the focus is in the item
// (style.scss). With it (data-ready on the item), a button next to the link opens the
// panel: Escape closes it and returns focus to the button, focus leaving the item closes it, only one panel is open.
// Hover opens after 150 ms and closes 300 ms after the pointer left, so the pointer may cross the gap to the panel.
// In the overlay each column head of the panel (class leitvia-mega-menu-head) gets a button that shows its column,
// a second level of the accordion; Escape inside an open column closes it first.
//
// In the overlay of a navigation the server marked with data-leitvia-collapsible (a submenu or a mega menu,
// Mega_Menu::collapsible_overlay()), the core submenus become collapsible the same way. Core keeps
// them open there (state.isSubmenuOpen is true while the overlay is open), so this module takes over their toggles
// while the overlay is open and leaves the desktop menu to core.
const hover = window.matchMedia( '(hover: hover) and (pointer: fine)' );
const FOCUSABLE =
	'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select, textarea, [tabindex]:not([tabindex^="-"])';
const menus = [];
const inOverlay = ( el ) => !! el.closest( '.is-menu-open' );
// Core submenus that open on click beside a mega menu: the server bound core's own hover actions to two events
// (Mega_Menu::hover_submenus()), sent from here with the delays of the panels, so core keeps their state.
const SUBMENUS = '[data-wp-on--leitviaopen]';

// A button in each column head that has something to show below it, after the title; the label pattern comes from the server
// (%s submenu, as on the button of the item). It only shows in the overlay (style.scss).
function columns( panel, button ) {
	const name = panel.dataset.columnLabel || '%s';
	for ( const head of panel.querySelectorAll(
		'.wp-block-column > .leitvia-mega-menu-head'
	) ) {
		const column = head.parentElement;
		// A head with nothing to show below it (no text, image or link, such as an empty list) stays a plain head:
		// a button that opens nothing reads as broken.
		const content = [ ...column.children ].filter(
			( el ) =>
				el !== head &&
				( el.textContent.trim() ||
					el.matches( FOCUSABLE ) ||
					el.querySelector( `img, svg, ${ FOCUSABLE }` ) )
		);
		if ( ! content.length ) {
			continue;
		}
		const toggler = document.createElement( 'button' );
		toggler.type = 'button';
		toggler.className = 'wp-block-leitvia-mega-menu__column-toggle';
		toggler.setAttribute( 'aria-expanded', 'false' );
		toggler.setAttribute(
			'aria-label',
			name.replace( '%s', head.textContent.trim() )
		);
		toggler.innerHTML = button.innerHTML;
		toggler.addEventListener( 'click', () => {
			const open = column.classList.toggle( 'is-collapsed' );
			toggler.setAttribute( 'aria-expanded', String( ! open ) );
			if ( ! open ) {
				reveal( column, toggler );
			}
		} );
		column.classList.add( 'is-collapsed' );
		head.append( toggler );
	}
}

// In the overlay what just opened moves above the fixed foot of the menu at once: all of it where it fits, but never so
// far that the button just used leaves the top of the menu (its scroll padding); what does not fit between button and
// foot scrolls on from there.
function reveal( area, button ) {
	const scroller = button.closest( '.is-menu-open' );
	if ( ! area || ! scroller ) {
		return;
	}
	area.scrollIntoView( { block: 'nearest', behavior: 'instant' } );
	const over =
		scroller.getBoundingClientRect().top +
		( parseFloat(
			window.getComputedStyle( scroller ).scrollPaddingBlockStart
		) || 0 ) -
		button.getBoundingClientRect().top;
	if ( over > 0 ) {
		scroller.scrollBy( { top: -over, behavior: 'instant' } );
	}
}

// On the desktop one panel is open at a time. In the overlay the others stay as they are: closing a panel above would
// pull the list away under the button just used (WCAG 2.4.7).
function toggle( menu, open, byHover = false ) {
	clearTimeout( menu.timer );
	if ( open && ! inOverlay( menu.item ) ) {
		menus.forEach( ( other ) => other !== menu && toggle( other, false ) );
		document
			.querySelectorAll( SUBMENUS )
			.forEach( ( item ) =>
				item.dispatchEvent( new Event( 'leitviaclose' ) )
			);
	}
	menu.byHover = open && byHover;
	menu.button.setAttribute( 'aria-expanded', String( open ) );
	menu.panel.hidden = ! open;
	if ( open ) {
		fit( menu.panel );
	}
	if ( open && inOverlay( menu.item ) ) {
		reveal( menu.panel, menu.button );
	}
}

// A wide panel (four columns or more, or columns beside a promo box on the dark band or a card) lines up with the row
// of the header around the menu, or stands in the middle of the window; another one moves sideways until it stays
// 16 px inside the window. A tall one scrolls inside itself from 16 px above the bottom of the window, so no link
// ends up below it (WCAG 2.4.11).
const WIDE =
	'.wp-block-column:nth-child(4), .wp-block-column:not(:only-child) > :is(.is-style-inverse, .is-style-card-accent):only-child';

function fit( panel ) {
	panel.style.removeProperty( '--leitvia-mega-shift' );
	panel.style.removeProperty( '--leitvia-mega-max' );
	panel.style.removeProperty( '--leitvia-mega-width' );
	panel.style.removeProperty( '--leitvia-mega-drop' );
	if ( inOverlay( panel ) ) {
		return;
	}
	// A wide panel takes the width of the row of the header around the menu and lines up with it. It opens below the
	// row, not below the navigation, which is lower than a button at the end of the row: the panel would cut that off.
	const wide = panel.querySelector( WIDE );
	const row = wide && panel.closest( '.alignwide' );
	if ( row ) {
		panel.style.setProperty(
			'--leitvia-mega-width',
			`${ row.getBoundingClientRect().width }px`
		);
		const nav = panel.closest( '.wp-block-navigation' );
		panel.style.setProperty(
			'--leitvia-mega-drop',
			`${ Math.max(
				0,
				row.getBoundingClientRect().bottom -
					nav.getBoundingClientRect().bottom
			) }px`
		);
	}
	const box = panel.getBoundingClientRect();
	panel.style.setProperty(
		'--leitvia-mega-max',
		`${ Math.max( 160, window.innerHeight - box.top - 16 ) }px`
	);
	const room = document.documentElement.clientWidth;
	// A wide panel without a header row around it stands in the middle of the window, as the wide content does; a
	// narrower one starts below its item (the end of the item in a right-to-left page) and moves only until it stays
	// 16 px inside the window.
	const item = panel.parentElement.getBoundingClientRect();
	const rtl = 'rtl' === window.getComputedStyle( panel ).direction;
	let shift = rtl ? item.right - box.right : item.left - box.left;
	shift = Math.max( 16 - box.left, Math.min( shift, room - 16 - box.right ) );
	if ( row ) {
		shift = row.getBoundingClientRect().left - box.left;
	} else if ( wide ) {
		shift = ( room - box.width ) / 2 - box.left;
	}
	if ( shift ) {
		panel.style.setProperty( '--leitvia-mega-shift', `${ shift }px` );
	}
}

for ( const item of document.querySelectorAll(
	'.wp-block-leitvia-mega-menu'
) ) {
	const button = item.querySelector(
		':scope > .wp-block-leitvia-mega-menu__toggle'
	);
	const panel = item.querySelector(
		':scope > .wp-block-leitvia-mega-menu__panel'
	);
	if ( ! button || ! panel ) {
		continue;
	}
	const menu = { item, button, panel, timer: 0, byHover: false };
	panel.hidden = true;
	item.dataset.ready = '';
	columns( panel, button );
	const later = ( open, delay ) => {
		clearTimeout( menu.timer );
		menu.timer = setTimeout( () => toggle( menu, open, true ), delay );
	};
	menus.push( menu );
	button.hidden = false;
	button.addEventListener( 'click', () =>
		// A click on a panel that hover just opened keeps it open.
		toggle(
			menu,
			menu.byHover || 'true' !== button.getAttribute( 'aria-expanded' )
		)
	);
	item.addEventListener( 'keydown', ( event ) => {
		const column = event.target.closest( '.wp-block-column' );
		const head = column?.querySelector(
			':scope > .leitvia-mega-menu-head .wp-block-leitvia-mega-menu__column-toggle'
		);
		if (
			'Escape' === event.key &&
			inOverlay( item ) &&
			head &&
			head !== event.target &&
			'true' === head.getAttribute( 'aria-expanded' )
		) {
			event.stopPropagation();
			head.focus();
			head.click();
		} else if ( 'Escape' === event.key && ! panel.hidden ) {
			event.stopPropagation();
			// Focus first: hiding the focused element would move focus to the body and close the overlay.
			button.focus();
			toggle( menu, false );
		}
	} );
	item.addEventListener( 'focusout', ( event ) => {
		if (
			event.relatedTarget &&
			! item.contains( event.relatedTarget ) &&
			! inOverlay( item )
		) {
			toggle( menu, false );
		}
	} );
	item.addEventListener( 'pointerenter', ( event ) => {
		if (
			'mouse' === event.pointerType &&
			hover.matches &&
			! inOverlay( item ) &&
			( panel.hidden || menu.byHover )
		) {
			later( true, 150 );
		}
	} );
	item.addEventListener( 'pointerleave', ( event ) => {
		if ( 'mouse' === event.pointerType && menu.byHover ) {
			later( false, 300 );
		} else if ( panel.hidden ) {
			clearTimeout( menu.timer );
		}
	} );
}

for ( const item of document.querySelectorAll( SUBMENUS ) ) {
	let timer = 0;
	const later = ( open, delay ) => {
		clearTimeout( timer );
		timer = setTimeout( () => {
			if ( open ) {
				menus.forEach( ( menu ) => toggle( menu, false ) );
			}
			item.dispatchEvent(
				new Event( open ? 'leitviaopen' : 'leitviaclose' )
			);
		}, delay );
	};
	item.addEventListener(
		'pointerenter',
		( event ) =>
			'mouse' === event.pointerType &&
			hover.matches &&
			! inOverlay( item ) &&
			later( true, 150 )
	);
	item.addEventListener(
		'pointerleave',
		( event ) => 'mouse' === event.pointerType && later( false, 300 )
	);
}

document.addEventListener( 'click', ( event ) => {
	menus.forEach(
		( menu ) =>
			! menu.item.contains( event.target ) &&
			! inOverlay( menu.item ) &&
			toggle( menu, false )
	);
} );

for ( const container of document.querySelectorAll(
	'.wp-block-navigation__responsive-container'
) ) {
	if ( ! container.closest( '[data-leitvia-collapsible]' ) ) {
		continue;
	}
	container.classList.add( 'has-leitvia-collapsible' );
	// The fixed foot of the overlay (leitvia-overlay-end of the theme) hands its height to the scroll padding, so the
	// focus never ends up below it (WCAG 2.4.11).
	const end = container.querySelector( '.leitvia-overlay-end' );
	if ( end ) {
		new window.ResizeObserver( () =>
			container.style.setProperty(
				'--leitvia-overlay-end-height',
				`${ end.offsetHeight }px`
			)
		).observe( end );
	}
	const expanded = new Set();
	const isOpen = () => container.classList.contains( 'is-menu-open' );
	const toggles = () =>
		container.querySelectorAll( '.wp-block-navigation-submenu__toggle' );
	const sync = () => {
		for ( const button of isOpen() ? toggles() : [] ) {
			const value = String( expanded.has( button ) );
			if ( button.getAttribute( 'aria-expanded' ) !== value ) {
				button.setAttribute( 'aria-expanded', value );
			}
		}
	};
	let wasOpen = false;
	// Core sets aria-expanded="true" on every toggle when the overlay opens; this puts back the state kept here.
	// The overlay opens with every group closed except the ones that lead to the current page.
	new window.MutationObserver( () => {
		if ( isOpen() && ! wasOpen ) {
			expanded.clear();
			for ( const button of toggles() ) {
				if (
					button
						.closest( '.has-child' )
						?.classList.contains( 'current-menu-ancestor' )
				) {
					expanded.add( button );
				}
			}
			menus.forEach(
				( menu ) =>
					container.contains( menu.item ) && toggle( menu, false )
			);
		}
		wasOpen = isOpen();
		sync();
	} ).observe( container, {
		attributes: true,
		subtree: true,
		attributeFilter: [ 'class', 'aria-expanded' ],
	} );

	// Capture phase: core's own click handler on the toggle never runs while the overlay is open.
	container.addEventListener(
		'click',
		( event ) => {
			// The label of a group without an address (a link without href) toggles like the chevron beside it.
			const button =
				event.target.closest(
					'.wp-block-navigation-submenu__toggle'
				) ??
				event.target
					.closest( '.has-child > a:not([href])' )
					?.parentElement.querySelector(
						':scope > .wp-block-navigation-submenu__toggle'
					);
			if ( ! button || ! isOpen() ) {
				return;
			}
			event.stopPropagation();
			button.focus();
			if ( ! expanded.delete( button ) ) {
				expanded.add( button );
			}
			sync();
			if ( expanded.has( button ) ) {
				reveal(
					button
						.closest( '.has-child' )
						?.querySelector(
							':scope > .wp-block-navigation__submenu-container'
						),
					button
				);
			}
		},
		true
	);

	container.addEventListener(
		'keydown',
		( event ) => {
			if ( ! isOpen() ) {
				return;
			}
			const active = event.target;
			if ( 'Escape' === event.key ) {
				// The nearest open group around the focus closes; with none open, core closes the overlay.
				for (
					let item = active.closest( '.has-child' );
					item && container.contains( item );
					item = item.parentElement.closest( '.has-child' )
				) {
					const button = item.querySelector(
						':scope > .wp-block-navigation-submenu__toggle'
					);
					if ( expanded.has( button ) ) {
						event.stopPropagation();
						button.focus();
						expanded.delete( button );
						sync();
						return;
					}
				}
			} else if ( 'Tab' === event.key ) {
				// Core's focus trap knows only what was visible when the overlay opened.
				event.stopPropagation();
				const list = [
					...container.querySelectorAll( FOCUSABLE ),
				].filter( ( el ) =>
					el.checkVisibility( { checkVisibilityCSS: true } )
				);
				const target = event.shiftKey
					? active === list[ 0 ] && list.at( -1 )
					: active === list.at( -1 ) && list[ 0 ];
				if ( target ) {
					event.preventDefault();
					target.focus();
				}
			}
		},
		true
	);
}

// A navigation of the header whose items no longer fit one row (the last item below the first) shows its menu button
// and opens as overlay, as core does below 600 px, instead of breaking the header into two rows; a navigation in the
// content may wrap. Measured with the full row each time the
// window changes or the fonts arrive, so it comes back as soon as the row fits again; an open overlay stays.
for ( const nav of document.querySelectorAll(
	'nav[data-leitvia-collapsible]:not(.is-vertical)'
) ) {
	const list = nav.querySelector(
		'.wp-block-navigation__responsive-container .wp-block-navigation__container'
	);
	if (
		! list ||
		! nav.closest( 'header' ) ||
		nav.parentElement.closest( '.wp-block-navigation' ) ||
		! nav.querySelector( '.wp-block-navigation__responsive-container-open' )
	) {
		continue;
	}
	const crowd = () => {
		if ( nav.querySelector( '.is-menu-open' ) ) {
			return;
		}
		nav.classList.remove( 'is-leitvia-crowded' );
		const [ first, last ] = [
			list.firstElementChild,
			list.lastElementChild,
		].map( ( item ) => item?.getBoundingClientRect() );
		nav.classList.toggle(
			'is-leitvia-crowded',
			first?.height > 0 && last.top >= first.bottom
		);
	};
	crowd();
	window.addEventListener( 'resize', crowd );
	document.fonts?.ready.then( crowd );
}
