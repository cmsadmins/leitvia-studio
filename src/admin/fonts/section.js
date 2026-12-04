// Section Fonts of the settings (includes/settings/sections/fonts.php): the font picker on the fonts in effect, saved
// into the global styles through POST leitvia-studio/v1/fonts.
import apiFetch from '@wordpress/api-fetch';
import { Button, Spinner } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { notify } from '../notify';

export default function FontsSection( { onDirty } ) {
	const { FontPicker } = window.leitviaStudio;
	const [ state, setState ] = useState( null );
	const [ choice, setChoice ] = useState( { heading: '', body: '' } );
	const [ busy, setBusy ] = useState( false );

	const take = ( response ) => {
		setState( response );
		setChoice( response.current );
	};

	useEffect( () => {
		apiFetch( { path: '/leitvia-studio/v1/fonts' } ).then(
			take,
			( error ) => notify( 'error', error.message )
		);
	}, [] );

	const dirty =
		!! state &&
		( choice.heading !== state.current.heading ||
			choice.body !== state.current.body );
	// onDirty is a new function on every render of the section; only a change of dirty counts.
	// eslint-disable-next-line react-hooks/exhaustive-deps
	useEffect( () => onDirty( dirty ), [ dirty ] );

	if ( ! state ) {
		return <Spinner />;
	}

	return (
		<>
			<FontPicker
				fonts={ state.fonts }
				pairs={ state.pairs }
				heading={ choice.heading }
				body={ choice.body }
				expert
				onChange={ ( { heading, body } ) =>
					setChoice( { heading, body } )
				}
				onFonts={ ( fonts ) => setState( { ...state, fonts } ) }
			/>
			<p>
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={ ! dirty || busy }
					accessibleWhenDisabled
					onClick={ () => {
						setBusy( true );
						apiFetch( {
							path: '/leitvia-studio/v1/fonts',
							method: 'POST',
							data: choice,
						} ).then(
							( response ) => {
								setBusy( false );
								take( response );
								notify(
									'success',
									__( 'Fonts saved.', 'leitvia-studio' )
								);
							},
							( error ) => {
								setBusy( false );
								notify( 'error', error.message );
							}
						);
					} }
				>
					{ __( 'Save fonts', 'leitvia-studio' ) }
				</Button>
			</p>
		</>
	);
}
