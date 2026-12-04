// URLs and error texts shared by the Studio screens.
import { addQueryArgs } from '@wordpress/url';

// Screens that are tabs of a group page: page slug and tab (Admin::groups() in PHP).
const TABS = {
	'leitvia-studio-inbox': [ 'leitvia-studio-ai', 'inbox' ],
	'leitvia-studio-agents': [ 'leitvia-studio-ai', 'agents' ],
	'leitvia-studio-recipes': [ 'leitvia-studio-ai', 'recipes' ],
	'leitvia-studio-tokens': [ 'leitvia-studio', 'tokens' ],
	'leitvia-studio': [ 'leitvia-studio', 'lab' ],
	'leitvia-studio-model': [ 'leitvia-studio-content', 'model' ],
};

/**
 * URL of a Studio screen, for links between the screens and back from a detail view.
 *
 * @param {string} slug   Screen, for example leitvia-studio-tokens, or the page slug of Settings.
 * @param {Object} [args] More query arguments such as { set: 12 }; empty values are left out.
 * @return {string} URL.
 */
export const screenUrl = ( slug, args = {} ) => {
	const [ page, tab ] = TABS[ slug ] ?? [ slug ];
	return addQueryArgs( 'admin.php', {
		page,
		tab,
		...Object.fromEntries(
			Object.entries( args ).filter( ( [ , value ] ) => value )
		),
	} );
};

/**
 * Message of a failed request, else the fallback.
 *
 * @param {?Object} error    Error thrown by apiFetch.
 * @param {string}  fallback Text when the error has no message.
 * @return {string} Text.
 */
export const errorText = ( error, fallback ) => error?.message ?? fallback;
