// One settings section (a tab): title, intro, its visible fields, each with its help, doc link and "Reset to default",
// and in simple mode the number of settings Leitvia sets on its own. Fields render on DataForm unless a registered
// control takes them; a section with a registered component renders that instead, with the buttons of its actions.
// Below the fields come the buttons of the section's actions, and the error of its validate callback shows at its
// field or above the fields.
import { __, _n, sprintf } from '@wordpress/i18n';
import { RawHTML, useEffect, useState } from '@wordpress/element';
import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';
import { DataForm } from '../../form-controls';
import { Button } from '@wordpress/components';
import { errorText } from '../common';
import ConfirmDialog from '../confirm-dialog';
import { notify } from '../notify';
import HelpLink from './help-link';
import { autoCount, visibleFields } from './model.mjs';

/**
 * Value of a field with the edits: the edited one, its auto value or default after a reset (null), else the saved one.
 *
 * @param {Object} field Field of the settings data.
 * @param {Object} edits Edited values by field ID.
 * @return {unknown} Value.
 */
export function valueOf( field, edits ) {
	if ( ! ( field.id in edits ) ) {
		return field.value;
	}
	if ( null !== edits[ field.id ] ) {
		return edits[ field.id ];
	}
	return 'auto' in field ? field.auto : field.default;
}

// Name of the control of a field: its own, else the one of its type (a list of fixed values gets checkboxes), else
// none (DataForm renders it).
const controlOf = ( field ) =>
	field.control ??
	( 'array' === field.type && field.items?.enum ? 'choices' : null ) ??
	{ secret: 'secret', media: 'media', array: 'lines' }[ field.type ] ??
	null;

// The field as DataForm takes it; enums with up to three values are radio buttons, longer ones a select.
function formField( field ) {
	const elements = field.enum.length
		? field.enum.map( ( value ) => ( {
				value,
				label: field.labels?.[ value ] ?? value,
			} ) )
		: undefined;
	let Edit;
	if ( 'boolean' === field.type ) {
		Edit = 'toggle';
	} else if ( elements ) {
		Edit = elements.length > 3 ? 'select' : 'radio';
	}
	return {
		id: field.id,
		label: field.label,
		description: field.help,
		type:
			{ boolean: 'boolean', integer: 'integer', number: 'number' }[
				field.type
			] ?? 'text',
		Edit,
		elements,
	};
}

/**
 * Button of an action of the section: asks first when the action has a confirmation, then runs it on the server and
 * passes the section's new values on. The button keeps the focus and is busy while the action runs.
 *
 * @param {Object}                                         props
 * @param {string}                                         props.section  Section ID.
 * @param {Object}                                         props.action   Action: id, label, confirm.
 * @param {(values: Object, description?: string) => void} props.onValues Called with the stored values and the description of the section afterwards.
 */
function ActionButton( { section, action, onValues } ) {
	const [ isBusy, setIsBusy ] = useState( false );
	const [ isAsking, setIsAsking ] = useState( false );
	const run = async () => {
		setIsAsking( false );
		setIsBusy( true );
		try {
			const response = await apiFetch( {
				path: `/leitvia-studio/v1/settings/${ section }/actions/${ action.id }`,
				method: 'POST',
			} );
			onValues( response.values ?? {}, response.description );
			notify(
				'success',
				response.message || __( 'Done', 'leitvia-studio' )
			);
		} catch ( error ) {
			notify(
				'error',
				errorText(
					error,
					__( 'The action could not be run.', 'leitvia-studio' )
				)
			);
		} finally {
			setIsBusy( false );
		}
	};
	return (
		<>
			<Button
				__next40pxDefaultSize
				variant="secondary"
				isBusy={ isBusy }
				aria-busy={ isBusy }
				disabled={ isBusy }
				accessibleWhenDisabled
				onClick={ () =>
					action.confirm ? setIsAsking( true ) : run()
				}
			>
				{ action.label }
			</Button>
			{ isAsking && (
				<ConfirmDialog
					title={ action.label }
					confirmLabel={ action.label }
					onConfirm={ run }
					onCancel={ () => setIsAsking( false ) }
				>
					<p>{ action.confirm }</p>
				</ConfirmDialog>
			) }
		</>
	);
}

/**
 * @param {Object}                                         props
 * @param {Object}                                         props.section  Section of the settings data.
 * @param {string}                                         props.mode     simple or expert.
 * @param {Set<string>}                                    props.revealed Expert fields the search opened in simple mode.
 * @param {Object}                                         props.edits    Edited values by field ID; null resets a field.
 * @param {(edits: Object) => void}                        props.onChange Called with changed fields; undefined drops an edit.
 * @param {Object|null}                                    props.error    Error of the section's validate callback: message and field.
 * @param {(values: Object, description?: string) => void} props.onValues Called with the stored values and the description of the section after an action.
 * @param {(key: string, dirty: boolean) => void}          props.onDirty  Called when a component or control with a save of
 *                                                                        its own holds unsaved changes or no longer does.
 */
export default function SettingsSection( {
	section,
	mode,
	revealed = new Set(),
	edits,
	onChange,
	error = null,
	onValues = () => {},
	onDirty = () => {},
} ) {
	const Component = window.leitviaStudio
		.getSettingsComponents()
		.get( section.component );
	const controls = window.leitviaStudio.getSettingsControls();
	const hidden = autoCount( section, mode );
	// Counts the resets: controls with text of their own, such as a list, render anew with the default.
	const [ resets, setResets ] = useState( 0 );
	const fields = Component ? [] : visibleFields( section, mode, revealed );
	// An error without a field shown here goes above the fields.
	const atField =
		!! error?.field && fields.some( ( field ) => field.id === error.field );
	// Ties the error to the inputs of its field; DataForm and the controls take no ARIA props, so it goes on the DOM.
	useEffect( () => {
		if ( ! atField ) {
			return;
		}
		const id = `leitvia-setting-${ error.field }-error`;
		const inputs = document.querySelectorAll(
			`#leitvia-setting-${ error.field } :is(input:not([type="hidden"]), select, textarea)`
		);
		const describedBy = ( input ) =>
			( input.getAttribute( 'aria-describedby' ) ?? '' )
				.split( ' ' )
				.filter( ( token ) => token && token !== id );
		inputs.forEach( ( input ) => {
			input.setAttribute( 'aria-invalid', 'true' );
			input.setAttribute(
				'aria-describedby',
				[ ...describedBy( input ), id ].join( ' ' )
			);
		} );
		return () =>
			inputs.forEach( ( input ) => {
				input.removeAttribute( 'aria-invalid' );
				const rest = describedBy( input );
				if ( rest.length ) {
					input.setAttribute( 'aria-describedby', rest.join( ' ' ) );
				} else {
					input.removeAttribute( 'aria-describedby' );
				}
			} );
	}, [ atField, error ] );

	const renderField = ( field ) => {
		const isSet =
			field.id in edits ? null !== edits[ field.id ] : field.isSet;
		const Control = controls.get( controlOf( field ) );
		const change = ( value ) => onChange( { [ field.id ]: value } );
		const wrapper = `leitvia-setting-${ field.id }`;
		return (
			<div
				key={ field.id }
				id={ wrapper }
				className="leitvia-studio-setting"
				tabIndex={ -1 }
			>
				{ Control ? (
					<Control
						key={ resets }
						field={ field }
						onDirty={ ( dirty ) =>
							onDirty( `${ section.id }.${ field.id }`, dirty )
						}
						// A secret gets only its edit; the saved mask stays in field.value.
						value={
							'secret' === field.type
								? edits[ field.id ]
								: valueOf( field, edits )
						}
						onChange={ change }
					/>
				) : (
					<DataForm
						data={ { [ field.id ]: valueOf( field, edits ) } }
						fields={ [ formField( field ) ] }
						form={ {
							layout: { type: 'regular' },
							fields: [ field.id ],
						} }
						onChange={ onChange }
					/>
				) }
				{ atField && error.field === field.id && (
					<p
						id={ `${ wrapper }-error` }
						className="leitvia-studio-setting__error"
					>
						{ error.message }
					</p>
				) }
				<HelpLink href={ field.docUrl } />
				{ isSet && 'secret' !== field.type && (
					<Button
						variant="link"
						className="leitvia-studio-setting__reset"
						aria-label={ sprintf(
							/* translators: %s: label of the setting. */
							__( 'Reset to default: %s', 'leitvia-studio' ),
							field.label
						) }
						onClick={ () => {
							change( null );
							setResets( ( n ) => n + 1 );
							speak(
								sprintf(
									/* translators: %s: label of the setting. */
									__(
										'%s is back to its default. Save to keep it.',
										'leitvia-studio'
									),
									field.label
								)
							);
							// The button goes away; the focus stays at the field.
							document.getElementById( wrapper )?.focus();
						} }
					>
						{ __( 'Reset to default', 'leitvia-studio' ) }
					</Button>
				) }
			</div>
		);
	};

	return (
		<section
			className="leitvia-studio-settings__section"
			aria-labelledby={ `leitvia-section-${ section.id }` }
		>
			<h2 id={ `leitvia-section-${ section.id }` }>{ section.title }</h2>
			{ section.intro && <p>{ section.intro }</p> }
			{ section.description && (
				// Cleaned on the server (Registry::description_html()): paragraphs, links and strong.
				<RawHTML className="leitvia-studio-settings__description">
					{ section.description }
				</RawHTML>
			) }
			<HelpLink href={ section.docUrl } />
			{ error && ! atField && (
				<p className="leitvia-studio-settings__error">
					{ error.message }
				</p>
			) }
			{ Component ? (
				<Component
					section={ section }
					values={ Object.fromEntries(
						section.fields.map( ( field ) => [
							field.id,
							valueOf( field, edits ),
						] )
					) }
					onChange={ onChange }
					onValues={ onValues }
					onDirty={ ( dirty ) => onDirty( section.id, dirty ) }
				/>
			) : (
				<div className="leitvia-studio-settings__fields">
					{ fields.map( renderField ) }
				</div>
			) }
			{ hidden > 0 && ! Component && (
				<p className="leitvia-studio-settings__auto">
					{ sprintf(
						/* translators: %d: number of settings. */
						_n(
							'%d setting in this section is set by Leitvia. Switch to expert mode to change it.',
							'%d settings in this section are set by Leitvia. Switch to expert mode to change them.',
							hidden,
							'leitvia-studio'
						),
						hidden
					) }
				</p>
			) }
			{ section.actions?.length > 0 && ! Component && (
				<div className="leitvia-studio-settings__actions">
					{ section.actions.map( ( action ) => (
						<ActionButton
							key={ action.id }
							section={ section.id }
							action={ action }
							onValues={ onValues }
						/>
					) ) }
				</div>
			) }
		</section>
	);
}
