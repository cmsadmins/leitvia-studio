// Switch between the simple and the expert mode of the settings, with an (i) button that explains both. The choice is
// saved at once as user meta of the current user (Mode::META) and changes no setting.
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { speak } from '@wordpress/a11y';
import { Button, Dropdown, ToggleControl } from '@wordpress/components';
import { notify } from '../notify';
import HelpLink from './help-link';

/**
 * @param {Object}                 props
 * @param {string}                 props.mode     simple or expert.
 * @param {(mode: string) => void} props.onChange Called with the new mode, and with the old one when saving fails.
 * @param {string}                 props.docUrl   Doc page on the modes.
 */
export default function ModeSwitch( { mode, onChange, docUrl } ) {
	const expert = 'expert' === mode;
	const change = ( next ) => {
		onChange( next );
		speak(
			'expert' === next
				? __(
						'Expert mode on. Every setting is shown.',
						'leitvia-studio'
					)
				: __(
						'Expert mode off. Only the basic settings are shown.',
						'leitvia-studio'
					)
		);
		apiFetch( {
			path: '/wp/v2/users/me',
			method: 'POST',
			data: { meta: { leitvia_studio_mode: next } },
		} ).catch( () => {
			onChange( mode );
			notify(
				'error',
				__( 'The mode could not be saved.', 'leitvia-studio' )
			);
		} );
	};
	return (
		<div className="leitvia-studio-mode">
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Expert mode', 'leitvia-studio' ) }
				checked={ expert }
				onChange={ ( on ) => change( on ? 'expert' : 'simple' ) }
			/>
			{ /* The switch tells screen readers its state; the word is for the eye. */ }
			<span className="leitvia-studio-mode__state" aria-hidden="true">
				{ expert
					? __( 'on', 'leitvia-studio' )
					: __( 'off', 'leitvia-studio' ) }
			</span>
			<Dropdown
				popoverProps={ { placement: 'bottom-end' } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button
						size="compact"
						icon="info-outline"
						label={ __( 'About the modes', 'leitvia-studio' ) }
						aria-expanded={ isOpen }
						onClick={ onToggle }
					/>
				) }
				renderContent={ () => (
					<div className="leitvia-studio-mode__info">
						<p>
							{ __(
								'Simple shows only what every site needs. Leitvia sets the rest for you. Expert shows every setting. Nothing is lost when you switch back. This choice applies to your account only.',
								'leitvia-studio'
							) }
						</p>
						<HelpLink href={ docUrl } />
					</div>
				) }
			/>
		</div>
	);
}
