// Status messages of the Studio screens: a notice plus an announcement in the live region.
import { dispatch } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';
import { speak } from '@wordpress/a11y';

/**
 * Shows a status message and announces it in the live region.
 *
 * @param {'success'|'warning'|'error'} status  Kind of message; warnings stay as a notice until dismissed.
 * @param {string}                      message Text.
 * @param {Array<Object>}               actions Buttons or links ({ label, url } or { label, onClick }); a snackbar shows the first.
 * @param {string}                      id      ID of the notice; a new one with the same ID replaces it.
 */
export function notify( status, message, actions = [], id = undefined ) {
	dispatch( noticesStore ).createNotice( status, message, {
		type: 'success' === status ? 'snackbar' : 'default',
		speak: false,
		actions,
		// A snackbar with an action closes only by its own button: otherwise the whole snackbar is a button around the
		// action (axe nested-interactive) and it vanishes after 10 s before the action can be reached.
		explicitDismiss: actions.length > 0,
		id,
	} );
	speak( message, 'error' === status ? 'assertive' : 'polite' );
}
