// Number of open change packages. The count bubble next to the Inbox in the admin menu follows it at once, without a
// reload; decisions in the Inbox set it from the answer of the REST route (field open).
import { createReduxStore, register, select, subscribe } from '@wordpress/data';
import { _n, sprintf } from '@wordpress/i18n';

// The menu entry of Admin::INBOX_SLUG.
const MENU_LINK = '#adminmenu a[href$="page=leitvia-studio-ai"]';

export const store = createReduxStore( 'leitvia-studio/inbox', {
	reducer( state = window.leitviaStudioAdmin?.inboxOpen ?? 0, action ) {
		return 'SET_OPEN_COUNT' === action.type ? action.count : state;
	},
	actions: {
		setOpenCount: ( count ) => ( { type: 'SET_OPEN_COUNT', count } ),
	},
	selectors: {
		getOpenCount: ( state ) => state,
	},
} );

register( store );

let shown = select( store ).getOpenCount();
subscribe( () => {
	const count = select( store ).getOpenCount();
	if ( count === shown ) {
		return;
	}
	shown = count;
	const number = count.toLocaleString(
		document.documentElement.lang || undefined
	);
	// The markup of Admin::inbox_bubble(); without open packages the bubble goes, as after a reload.
	document
		.querySelectorAll( `${ MENU_LINK } .awaiting-mod` )
		.forEach( ( bubble ) => {
			bubble.className = `awaiting-mod count-${ count }`;
			bubble.style.display = count ? '' : 'none';
			bubble.querySelector( '.pending-count' ).textContent = number;
			bubble.querySelector( '.screen-reader-text' ).textContent = sprintf(
				/* translators: %s: number of change packages. */
				_n(
					'%s open change package in the Inbox',
					'%s open change packages in the Inbox',
					count,
					'leitvia-studio'
				),
				number
			);
		} );
}, store );
