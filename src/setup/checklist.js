// The checklist after the setup (done page and page Start) as rows of the StatusList. A missing address leaves the row
// without a link.
import { __, _x } from '@wordpress/i18n';

/**
 * @param {Object} urls         { home, imprint, privacy }: edit addresses of the pages, '' for a page that is not there.
 * @param {string} urls.home
 * @param {string} urls.imprint
 * @param {string} urls.privacy
 * @return {Array<Object>} Rows for StatusList.
 */
export function checklistRows( { home = '', imprint = '', privacy = '' } ) {
	const row = ( name, text, link ) => ( {
		name,
		state: 'info',
		title: __( 'to do', 'leitvia-studio' ),
		text,
		link,
		linkText: link ? _x( 'Open', 'link to a page', 'leitvia-studio' ) : '',
	} );
	return [
		row(
			__( 'Open the home page in the editor', 'leitvia-studio' ),
			'',
			home
		),
		row( __( 'Check the imprint', 'leitvia-studio' ), '', imprint ),
		row( __( 'Check the privacy policy', 'leitvia-studio' ), '', privacy ),
		row(
			__( 'Replace the sample texts', 'leitvia-studio' ),
			__(
				'The pages arrive with sample texts of the recipe. Replace them with your own.',
				'leitvia-studio'
			),
			home
		),
	];
}
