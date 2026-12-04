// Bar at the lower edge of a settings screen: the number of unsaved changes and the save button, and the parts with a
// save button of their own (such as a list of an add-on) that hold unsaved changes. While anything is open, the
// browser asks before the page is left.
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect } from '@wordpress/element';
import { Button } from '@wordpress/components';

/**
 * @param {Object}     props
 * @param {number}     props.count  Unsaved changes.
 * @param {number}     props.own    Parts with a save button of their own that hold unsaved changes.
 * @param {boolean}    props.isBusy Saving runs.
 * @param {() => void} props.onSave Saves the changes.
 */
export default function SaveBar( { count, own = 0, isBusy, onSave } ) {
	const open = count + own;
	useEffect( () => {
		if ( ! open ) {
			return;
		}
		const warn = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ open ] );

	return (
		<div className="leitvia-studio-save-bar">
			<p>
				{ count
					? sprintf(
							/* translators: %d: number of changes. */
							_n(
								'%d unsaved change',
								'%d unsaved changes',
								count,
								'leitvia-studio'
							),
							count
						)
					: __( 'No unsaved changes', 'leitvia-studio' ) }
				{ own > 0 &&
					' ' +
						sprintf(
							/* translators: %d: number of parts of the screen, such as a list. */
							_n(
								'%d part with its own save button has unsaved changes.',
								'%d parts with their own save button have unsaved changes.',
								own,
								'leitvia-studio'
							),
							own
						) }
			</p>
			<Button
				__next40pxDefaultSize
				variant="primary"
				isBusy={ isBusy }
				disabled={ isBusy || ! count }
				accessibleWhenDisabled
				onClick={ onSave }
			>
				{ __( 'Save changes', 'leitvia-studio' ) }
			</Button>
		</div>
	);
}
