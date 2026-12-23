// Status messages of the Studio screens: a notice plus an announcement in the live region.
import { dispatch } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';
import { speak } from '@wordpress/a11y';

const SNACKBAR_MS = 10_000;
const timers = {};
let count = 0;

/**
 * Shows a status message and announces it in the live region.
 *
 * @param {'success'|'warning'|'error'} status  Kind of message; warnings stay as a notice until dismissed.
 * @param {string}                      message Text.
 * @param {Array<Object>}               actions Buttons or links ({ label, url } or { label, onClick }); a snackbar shows the first.
 * @param {string}                      id      ID of the notice; a new one with the same ID replaces it.
 */
export function notify(
	status,
	message,
	actions = [],
	id = `leitvia-studio-${ ++count }`
) {
	clearTimeout( timers[ id ] );
	dispatch( noticesStore ).createNotice( status, message, {
		type: 'success' === status ? 'snackbar' : 'default',
		speak: false,
		actions,
		// Without this the whole snackbar is a button named "Dismiss this notice" over its message (WCAG 2.5.3) and around
		// its action (axe nested-interactive).
		explicitDismiss: true,
		id,
	} );
	// One without an action still goes by itself; one with an action stays until it is used or dismissed.
	if ( 'success' === status && ! actions.length ) {
		timers[ id ] = setTimeout(
			() => dispatch( noticesStore ).removeNotice( id ),
			SNACKBAR_MS
		);
	}
	speak( message, 'error' === status ? 'assertive' : 'polite' );
}
