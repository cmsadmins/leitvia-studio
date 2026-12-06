// The intro of a Studio screen: one sentence and the link "How does it work?" to its page of the documentation
// (window.leitviaStudioAdmin.docs by screen, Admin::DOCS in PHP); the explanations live there, not on the screen.
import { __ } from '@wordpress/i18n';
import HelpLink from './settings/help-link';

/**
 * @param {Object}                    props
 * @param {string}                    props.screen   Screen module, such as leitvia-studio-inbox (leitvia-studio is the Lab).
 * @param {import('react').ReactNode} props.children The sentence.
 */
export default function Intro( { screen, children } ) {
	return (
		<p className="leitvia-studio-intro">
			{ children }{ ' ' }
			<HelpLink href={ window.leitviaStudioAdmin?.docs?.[ screen ] }>
				{ __( 'How does it work?', 'leitvia-studio' ) }
			</HelpLink>
		</p>
	);
}
