// Settings screen: every section of the settings register (Registry::client_data(), window.leitviaStudioAdmin.settings)
// as a tab, with the search over both levels and the switch of the expert mode in the head and the save bar at the
// foot. Saving sends per option only the fields that changed, so values others wrote meanwhile stay; the values then
// come back from the response. An error of a section's validate callback opens its tab and stays at its field until
// the next save; the edits stay. Without Leitvia Pro and under the own brand (proTab) the last tab names what Pro adds.
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { ExternalLink } from '@wordpress/components';
import { addQueryArgs, getQueryArg } from '@wordpress/url';
import { errorText } from '../common';
import { notify } from '../notify';
import Tabs, { setTabInUrl } from '../tabs';
import '../settings/controls';
import Extras from '../settings/extras';
import ModeSwitch from '../settings/mode-switch';
import { changes } from '../settings/model.mjs';
import SaveBar from '../settings/save-bar';
import SettingsSearch from '../settings/settings-search';
import SettingsSection from '../settings/settings-section';

export const title = __( 'Settings', 'leitvia-studio' );

export const intro = __(
	'Choose how Studio works on this site and which outside services the browsers of your visitors may contact.',
	'leitvia-studio'
);

const DATA = window.leitviaStudioAdmin?.settings ?? { sections: [] };

// The earlier tab "Design and search" held what Business and SEO holds now; its links open that tab.
if ( 'design' === getQueryArg( window.location.href, 'tab' ) ) {
	window.history.replaceState(
		window.history.state,
		'',
		addQueryArgs( window.location.href, { tab: 'business' } )
	);
}

// Saved values of the fields of an option, the form changes() compares the edits with.
const savedOf = ( sections, option ) =>
	Object.fromEntries(
		sections
			.filter( ( section ) => section.option === option )
			.flatMap( ( section ) => section.fields )
			.map( ( field ) => [ field.id, field.value ] )
	);

// A field with the value an option holds now: the stored one, else auto or default; secrets as their mask.
function fromStored( field, stored ) {
	if ( 'secret' === field.type ) {
		const value = stored[ field.id ] ?? { set: false, last4: '' };
		return { ...field, value, isSet: value.set };
	}
	const isSet = field.id in stored;
	let value = 'auto' in field ? field.auto : field.default;
	if ( isSet ) {
		value = stored[ field.id ];
	}
	return { ...field, value, isSet };
}

function ProTab( { url } ) {
	return (
		<section className="leitvia-studio-settings__section">
			<h2>{ __( 'Leitvia Pro', 'leitvia-studio' ) }</h2>
			<p>
				{ __(
					'Leitvia Pro adds kits for whole industry websites, forms with orders and bookings, and data sources.',
					'leitvia-studio'
				) }
			</p>
			<ExternalLink href={ url }>
				{ __( 'See Leitvia Pro', 'leitvia-studio' ) }
			</ExternalLink>
		</section>
	);
}

export default function Settings() {
	const [ sections, setSections ] = useState( DATA.sections );
	const [ mode, setMode ] = useState( DATA.mode );
	// Edits by option and field; null resets a field.
	const [ edits, setEdits ] = useState( {} );
	// Expert fields the search opened in simple mode, for this visit only.
	const [ revealed, setRevealed ] = useState( () => new Set() );
	const [ isSaving, setIsSaving ] = useState( false );
	// Error of a validate callback from the last save: section, field and message.
	const [ invalid, setInvalid ] = useState( null );
	// Counts the saves: the sections render anew with the cleaned values, so text areas drop what the server dropped.
	const [ saves, setSaves ] = useState( 0 );
	// Mounts the tabs anew after the search put another tab into the URL.
	const [ opened, setOpened ] = useState( 0 );
	const focusField = useRef( null );
	// Components and controls with a save of their own that hold unsaved changes, by key; they keep their drafts
	// across the remount after a save and a change of tab, so only the bar and the browser need to know.
	const [ dirty, setDirty ] = useState( {} );
	const own = Object.values( dirty ).filter( Boolean ).length;

	const pending = Object.fromEntries(
		Object.entries( edits ).map( ( [ option, values ] ) => [
			option,
			changes( savedOf( sections, option ), values ),
		] )
	);
	const count = Object.values( pending ).reduce(
		( sum, values ) => sum + Object.keys( values ).length,
		0
	);

	// After the search opened a field: scroll to it and focus it once its tab shows it.
	useEffect( () => {
		const element =
			focusField.current &&
			document.getElementById(
				`leitvia-setting-${ focusField.current }`
			);
		if ( ! element ) {
			return;
		}
		focusField.current = null;
		element.scrollIntoView( {
			block: 'center',
			behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' )
				.matches
				? 'auto'
				: 'smooth',
		} );
		(
			element.querySelector( 'input, select, textarea, button' ) ??
			element
		).focus( { preventScroll: true } );
	} );

	const edit = ( option ) => ( values ) => {
		// A changed value ends the error shown at it.
		setInvalid( ( current ) =>
			current?.field &&
			current.field in values &&
			sections.some(
				( section ) =>
					section.id === current.section && section.option === option
			)
				? null
				: current
		);
		setEdits( ( current ) => {
			const next = { ...current[ option ], ...values };
			Object.keys( values )
				.filter( ( key ) => undefined === values[ key ] )
				.forEach( ( key ) => delete next[ key ] );
			return { ...current, [ option ]: next };
		} );
	};

	const save = async () => {
		const data = Object.fromEntries(
			Object.entries( pending ).filter(
				( [ , values ] ) => Object.keys( values ).length
			)
		);
		setIsSaving( true );
		setInvalid( null );
		try {
			// leitvia_screen: the values come back as the screen edits them (display of the fields, Registry::display_rest()).
			const response = await apiFetch( {
				path: '/wp/v2/settings?leitvia_screen=1',
				method: 'POST',
				data,
			} );
			const fields = sections.flatMap( ( section ) =>
				section.fields.map( ( field ) => [ section.option, field ] )
			);
			// Descriptions a callable builds come anew for the saved sections (Registry::display_rest()).
			const descriptions = response.leitvia_descriptions ?? {};
			setSections( ( current ) =>
				// An option the response leaves out (null when it fails its schema) keeps what the screen had.
				current.map( ( section ) =>
					response[ section.option ]
						? {
								...section,
								description:
									descriptions[ section.id ] ??
									section.description,
								fields: section.fields.map( ( field ) =>
									fromStored(
										field,
										response[ section.option ]
									)
								),
							}
						: section
				)
			);
			// Edits made while the request ran stay; the sent ones are done.
			setEdits( ( current ) =>
				Object.fromEntries(
					Object.entries( current ).map( ( [ option, values ] ) => [
						option,
						Object.fromEntries(
							Object.entries( values ).filter(
								( [ key, value ] ) =>
									JSON.stringify( value ) !==
									JSON.stringify( data[ option ]?.[ key ] )
							)
						),
					] )
				)
			);
			setSaves( ( n ) => n + 1 );
			notify( 'success', __( 'Changes saved', 'leitvia-studio' ) );
			// Entries the server dropped as invalid or over its limit, such as a provider without a valid host.
			fields.forEach( ( [ option, field ] ) => {
				const sent = data[ option ]?.[ field.id ];
				const kept = response[ option ]?.[ field.id ] ?? [];
				const dropped =
					Array.isArray( sent ) && sent.length - kept.length;
				if ( dropped > 0 ) {
					notify(
						'warning',
						sprintf(
							/* translators: 1: number of entries, 2: label of the setting. */
							_n(
								'%1$d entry of "%2$s" was not saved: it is incomplete or over the limit.',
								'%1$d entries of "%2$s" were not saved: they are incomplete or over the limit.',
								dropped,
								'leitvia-studio'
							),
							dropped,
							field.label
						)
					);
				}
			} );
		} catch ( error ) {
			if ( error?.data?.section ) {
				setInvalid( {
					section: error.data.section,
					field: error.data.field,
					message: error.message,
				} );
				if ( error.data.field ) {
					pick( {
						sectionId: error.data.section,
						fieldId: error.data.field,
					} );
				} else {
					setTabInUrl( error.data.section );
					setOpened( ( n ) => n + 1 );
				}
			}
			notify(
				'error',
				errorText(
					error,
					__( 'The settings could not be saved.', 'leitvia-studio' )
				)
			);
		} finally {
			setIsSaving( false );
		}
	};

	// Takes the stored values a section action answers with.
	// After an action: the stored values and, when the answer has it, the description built anew (a state it changed).
	const takeValues = ( id ) => ( stored, description ) =>
		setSections( ( current ) =>
			current.map( ( section ) =>
				section.id === id
					? {
							...section,
							description:
								undefined === description
									? section.description
									: description,
							fields: section.fields.map( ( field ) =>
								fromStored( field, stored )
							),
						}
					: section
			)
		);

	const pick = ( { sectionId, fieldId } ) => {
		setRevealed( ( current ) => new Set( current ).add( fieldId ) );
		focusField.current = fieldId;
		setTabInUrl( sectionId );
		setOpened( ( n ) => n + 1 );
	};

	const tabs = [
		...sections.map( ( section ) => ( {
			name: section.id,
			title: section.title,
		} ) ),
		...( ! DATA.proTab
			? []
			: [
					{
						name: 'pro',
						title: __( 'Pro', 'leitvia-studio' ),
						className: 'is-locked',
					},
				] ),
	];

	return (
		<div className="leitvia-studio-settings">
			<div className="leitvia-studio-settings__bar">
				<SettingsSearch sections={ sections } onPick={ pick } />
				<ModeSwitch
					mode={ mode }
					onChange={ setMode }
					docUrl={ DATA.modesUrl }
				/>
			</div>
			<div className="leitvia-studio-settings__form">
				<Tabs key={ opened } tabs={ tabs } overflow>
					{ ( { name } ) => {
						const section = sections.find(
							( item ) => item.id === name
						);
						if ( ! section ) {
							return <ProTab url={ DATA.proUrl } />;
						}
						return (
							<>
								<SettingsSection
									key={ saves }
									section={ section }
									mode={ mode }
									revealed={ revealed }
									edits={ edits[ section.option ] ?? {} }
									onChange={ edit( section.option ) }
									error={
										invalid?.section === section.id
											? invalid
											: null
									}
									onValues={ takeValues( section.id ) }
									onDirty={ ( key, value ) =>
										setDirty( ( current ) =>
											Boolean( current[ key ] ) === value
												? current
												: { ...current, [ key ]: value }
										)
									}
								/>
								<Extras section={ section.id } />
							</>
						);
					} }
				</Tabs>
			</div>
			<SaveBar
				count={ count }
				own={ own }
				isBusy={ isSaving }
				onSave={ save }
			/>
		</div>
	);
}
