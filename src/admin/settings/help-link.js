// Link to a page of the documentation, in the language of the user (Docs::url() builds the address).
import { __ } from '@wordpress/i18n';
import { ExternalLink } from '@wordpress/components';

/**
 * @param {Object} props
 * @param {string} props.href       Address of the doc page; nothing renders without one.
 * @param {string} [props.children] Link text instead of "More in the docs".
 */
export default function HelpLink( { href, children } ) {
	if ( ! href ) {
		return null;
	}
	return (
		<ExternalLink className="leitvia-studio-help-link" href={ href }>
			{ children ?? __( 'More in the docs', 'leitvia-studio' ) }
		</ExternalLink>
	);
}
