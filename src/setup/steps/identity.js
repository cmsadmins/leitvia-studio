// Step 3: name, tagline and logo (media library, upload inside it) and the fields of the register with wizard
// "identity". Nothing is required; the preview shows [Site name] while the name is empty.
import { __ } from '@wordpress/i18n';
import { Button, TextControl } from '@wordpress/components';
import WizardFields from '../wizard-fields';

// Opens the media modal for one image and calls onPick with { id, url, alt }.

function pickLogo( onPick ) {
	const frame = window.wp.media( {
		title: __( 'Choose logo', 'leitvia-studio' ),
		button: { text: __( 'Use as logo', 'leitvia-studio' ) },
		library: { type: 'image' },
		multiple: false,
	} );
	frame.on( 'select', () => {
		const image = frame.state().get( 'selection' ).first().toJSON();
		onPick( {
			id: image.id,
			url: image.sizes?.medium?.url ?? image.url,
			alt: image.alt ?? '',
		} );
	} );
	frame.open();
}

/**
 * @param {Object}                    props
 * @param {Object}                    props.draft  Draft.
 * @param {(partial: Object) => void} props.update Draft update.
 * @param {Object}                    props.data   Data of the wizard: fields, logo, setLogo.
 */
export default function Identity( { draft, update, data } ) {
	const identity =
		draft.identity && ! Array.isArray( draft.identity )
			? draft.identity
			: {};
	const { logo, setLogo } = data;
	const has = Number( identity.logo ) > 0;
	const set = ( partial ) => update( { identity: partial } );

	return (
		<>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Site name', 'leitvia-studio' ) }
				value={ identity.name ?? '' }
				onChange={ ( name ) => set( { name } ) }
			/>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Tagline', 'leitvia-studio' ) }
				value={ identity.tagline ?? '' }
				onChange={ ( tagline ) => set( { tagline } ) }
			/>
			<div className="leitvia-setup__logo-field">
				<h3 className="leitvia-setup__label">
					{ __( 'Logo', 'leitvia-studio' ) }
				</h3>
				{ has && logo.id === identity.logo && logo.url && (
					<img
						className="leitvia-setup__logo-preview"
						src={ logo.url }
						alt=""
					/>
				) }
				<div className="leitvia-setup__logo-actions">
					<Button
						variant="secondary"
						onClick={ () =>
							pickLogo( ( picked ) => {
								setLogo( picked );
								set( { logo: picked.id } );
							} )
						}
					>
						{ has
							? __( 'Change logo', 'leitvia-studio' )
							: __( 'Choose logo', 'leitvia-studio' ) }
					</Button>
					{ has && (
						<Button
							variant="tertiary"
							onClick={ () => {
								setLogo( { id: 0, url: '', alt: '' } );
								set( { logo: 0 } );
							} }
						>
							{ __( 'Remove logo', 'leitvia-studio' ) }
						</Button>
					) }
				</div>
			</div>
			<WizardFields
				step="identity"
				title={ __( 'Name and logo', 'leitvia-studio' ) }
				draft={ draft }
				update={ update }
				fields={ data.fields }
			/>
		</>
	);
}
