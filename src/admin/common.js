// URLs, dates and error texts shared by the Studio screens.
import { Tooltip } from '@wordpress/components';
import {
	dateI18n,
	getSettings,
	gmdateI18n,
	humanTimeDiff,
} from '@wordpress/date';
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

// A timestamp from the server as UTC: Y-m-d H:i:s of the database gets the zone, ISO 8601 with a zone stays.
const utc = ( value ) =>
	/(?:Z|[+-]\d\d:?\d\d)$/i.test( value )
		? value
		: `${ value.replace( ' ', 'T' ) }Z`;

/**
 * Date and time of a timestamp in the date and time format and the time zone of the site (Settings, General).
 *
 * @param {string} value Y-m-d H:i:s in UTC, or ISO 8601.
 * @return {string} Text, '' without a value.
 */
export const formatDate = ( value ) =>
	value ? dateI18n( getSettings().formats.datetime, utc( value ) ) : '';

// A day without a time: Y-m-d, or midnight UTC as the Lab writes days (Lab_Controller::day()).
// shortcut: a real timestamp at exactly 00:00:00 UTC reads as a day too; pass a flag when that matters.
const DAY = /^(\d{4}-\d{2}-\d{2})(?:T00:00:00(?:Z|\+00:00)?)?$/;

/**
 * A timestamp in a list: relative, such as "2 hours ago", with the exact date and time as tooltip; a day without a
 * time shows only the date there, in UTC so it does not move to the day before or after.
 *
 * @param {Object} props
 * @param {string} props.value Y-m-d H:i:s in UTC, ISO 8601, or Y-m-d.
 */
export function RelativeTime( { value } ) {
	if ( ! value ) {
		return null;
	}
	const day = value.match( DAY )?.[ 1 ];
	const exact = day
		? gmdateI18n( getSettings().formats.date, `${ day }T00:00:00Z` )
		: formatDate( value );
	const relative = humanTimeDiff( day ? `${ day }T00:00:00Z` : utc( value ) );
	const time = (
		<time
			// Focusable only with a tooltip, so it opens from the keyboard too; it describes the time for screen readers.
			tabIndex={ exact === relative ? undefined : 0 }
			dateTime={ day ?? new Date( utc( value ) ).toISOString() }
		>
			{ relative }
		</time>
	);
	return exact === relative ? (
		time
	) : (
		<Tooltip text={ exact }>{ time }</Tooltip>
	);
}
