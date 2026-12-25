// Tab Autonomy and checks of the Agents screen: the checks before and after every write and the autonomy of the
// gateway. Each form sends only its own keys to /leitvia-studio/v1/gateway/settings.
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { DataForm } from '../../form-controls';
import { Button, CheckboxControl, SelectControl } from '@wordpress/components';
import More from '../more';
import { AREAS, KINDS, LEVELS, formOf, pick, useSave } from './common';

const CHECK_FIELDS = [
	{
		id: 'verify',
		label: __( 'Check the page after each change', 'leitvia-studio' ),
		description: __(
			'Opens every changed page afterwards and undoes a change an agent made on its own if the page broke.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'min_composition_score',
		label: __( 'Minimum composition score', 'leitvia-studio' ),
		description: __(
			'From 0 to 100; a change that leaves the composition score of a page below this waits in the Inbox for you.',
			'leitvia-studio'
		),
		type: 'integer',
	},
];

const LIMIT_FIELDS = [
	{
		id: 'rate_per_minute',
		label: __( 'Changes per minute and agent', 'leitvia-studio' ),
		type: 'integer',
	},
	{
		id: 'read_rate_per_minute',
		label: __( 'Reads per minute and agent', 'leitvia-studio' ),
		type: 'integer',
	},
	{
		id: 'retention_days',
		label: __( 'Keep audit log and snapshots (days)', 'leitvia-studio' ),
		type: 'integer',
	},
	{
		id: 'max_table_mb',
		label: __( 'Largest size per table (MB)', 'leitvia-studio' ),
		type: 'integer',
	},
];

export function Checks( { access, gateway, onSaved } ) {
	const [ data, setData ] = useState( () =>
		pick( gateway.settings, CHECK_FIELDS )
	);
	const [ saving, save ] = useSave(
		( response ) => {
			setData( pick( response.settings, CHECK_FIELDS ) );
			onSaved( response );
		},
		__( 'Checks saved.', 'leitvia-studio' )
	);
	const counts = access.verify.counts;
	return (
		<form
			className="leitvia-studio-agents__panel"
			aria-labelledby="leitvia-studio-checks"
			onSubmit={ ( event ) => {
				event.preventDefault();
				save( data );
			} }
		>
			<h2 id="leitvia-studio-checks">
				{ __( 'Checks', 'leitvia-studio' ) }
			</h2>
			<div>
				<h3>{ __( 'Before every write', 'leitvia-studio' ) }</h3>
				<p>
					{ __(
						'Always on. An error stops the change and tells the agent how to fix it; a warning sends the change to the Inbox.',
						'leitvia-studio'
					) }
				</p>
				<ul className="leitvia-studio-agents__checks">
					{ access.checks.map( ( label ) => (
						<li key={ label }>{ label }</li>
					) ) }
				</ul>
			</div>
			<div>
				<h3>{ __( 'After every write', 'leitvia-studio' ) }</h3>
				<p>
					{ sprintf(
						/* translators: 1, 2, 3: numbers of checked pages. */
						__(
							'Last 30 days: %1$d passed, %2$d failed, %3$d could not be checked.',
							'leitvia-studio'
						),
						counts.ok ?? 0,
						counts.failed ?? 0,
						counts.unverifiable ?? 0
					) }
				</p>
			</div>
			<DataForm
				data={ data }
				fields={ CHECK_FIELDS }
				form={ formOf( CHECK_FIELDS ) }
				onChange={ ( edits ) =>
					setData( ( current ) => ( { ...current, ...edits } ) )
				}
			/>
			<More>
				<p>
					{ __(
						'The check after each change loads every changed page as a visitor sees it and checks the HTTP status, PHP messages, one h1, landmarks, raw block markup and contrast. A failed autonomous change is rolled back, any other one gets a note in the Inbox.',
						'leitvia-studio'
					) }
				</p>
				<p>
					{ __(
						'An autonomous change that leaves the composition score of a page below the minimum and below its previous score goes to the Inbox instead.',
						'leitvia-studio'
					) }
				</p>
			</More>
			<Button
				__next40pxDefaultSize
				type="submit"
				variant="primary"
				isBusy={ saving }
				disabled={ saving }
				accessibleWhenDisabled
			>
				{ __( 'Save checks', 'leitvia-studio' ) }
			</Button>
		</form>
	);
}

const AUTONOMY_KEYS = [
	'profile',
	'overrides',
	...LIMIT_FIELDS.map( ( f ) => f.id ),
];

export function Autonomy( { gateway, onSaved } ) {
	const [ data, setData ] = useState( gateway.settings );
	const [ confirm, setConfirm ] = useState( false );
	const [ saving, save ] = useSave(
		( response ) => {
			setData( response.settings );
			setConfirm( false );
			onSaved( response );
		},
		__( 'Autonomy settings saved.', 'leitvia-studio' )
	);

	const full = 'full' === data.profile;
	const toFull = full && 'full' !== gateway.settings.profile;
	const profileLevel = ( area ) =>
		full ? 'autonomous' : gateway.defaults[ area ];
	const setArea = ( area, level ) => {
		const areas = { ...data.overrides.areas };
		if ( level ) {
			areas[ area ] = level;
		} else {
			delete areas[ area ];
		}
		setData( { ...data, overrides: { ...data.overrides, areas } } );
	};
	const setKind = ( kind, on ) => {
		const kinds = data.overrides.kinds.filter( ( item ) => item !== kind );
		setData( {
			...data,
			overrides: {
				...data.overrides,
				kinds: on ? [ ...kinds, kind ] : kinds,
			},
		} );
	};

	const submit = ( event ) => {
		event.preventDefault();
		const settings = Object.fromEntries(
			AUTONOMY_KEYS.map( ( key ) => [ key, data[ key ] ] )
		);
		if ( ! full ) {
			settings.overrides = { ...settings.overrides, kinds: [] };
		}
		save( { ...settings, confirm } );
	};

	return (
		<form
			className="leitvia-studio-agents__panel"
			aria-labelledby="leitvia-studio-autonomy"
			onSubmit={ submit }
		>
			<h2 id="leitvia-studio-autonomy">
				{ __( 'Autonomy', 'leitvia-studio' ) }
			</h2>
			<p>
				{ __(
					'Autonomy decides which changes agents make on their own and which wait in the Inbox until you apply them.',
					'leitvia-studio'
				) }
			</p>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Profile', 'leitvia-studio' ) }
				help={ __(
					'Standard: agents fix small errors on their own, write content as drafts and propose design changes. Fully autonomous: agents change and publish content, structure and design without review, but settings, the content model, the active token set and the global styles still wait for a person.',
					'leitvia-studio'
				) }
				value={ data.profile }
				options={ [
					{
						value: 'standard',
						label: __( 'Standard', 'leitvia-studio' ),
					},
					{
						value: 'full',
						label: __( 'Fully autonomous', 'leitvia-studio' ),
					},
				] }
				onChange={ ( profile ) => setData( { ...data, profile } ) }
			/>
			{ toFull && (
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __(
						'I understand that agents then change and publish content without review.',
						'leitvia-studio'
					) }
					checked={ confirm }
					onChange={ setConfirm }
					required
				/>
			) }
			<div className="leitvia-studio-agents__table">
				<table className="widefat striped">
					<caption>
						{ __( 'Autonomy level per area', 'leitvia-studio' ) }
					</caption>
					<thead>
						<tr>
							<th scope="col">
								{ __( 'Area', 'leitvia-studio' ) }
							</th>
							<th scope="col">
								{ __( 'Level', 'leitvia-studio' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ gateway.areas.map( ( area ) => (
							<tr key={ area }>
								<th scope="row" id={ `leitvia-area-${ area }` }>
									{ AREAS[ area ] ?? area }
								</th>
								<td>
									{ 'admin' === area ? (
										__(
											'A person decides.',
											'leitvia-studio'
										)
									) : (
										<select
											aria-labelledby={ `leitvia-area-${ area }` }
											value={
												data.overrides.areas[ area ] ??
												''
											}
											onChange={ ( event ) =>
												setArea(
													area,
													event.target.value
												)
											}
										>
											<option value="">
												{ sprintf(
													/* translators: %s: autonomy level such as Draft. */
													__(
														'Profile default (%s)',
														'leitvia-studio'
													),
													LEVELS[
														profileLevel( area )
													]
												) }
											</option>
											{ gateway.levels.map( ( level ) => (
												<option
													key={ level }
													value={ level }
												>
													{ LEVELS[ level ] ?? level }
												</option>
											) ) }
										</select>
									) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
			<p>
				{ __(
					'Whatever the level, agents never change plugins, themes or users, and changes to settings, the content model, the active token set or the global styles wait in the Inbox until a person applies them.',
					'leitvia-studio'
				) }
			</p>
			{ full && (
				<fieldset>
					<legend>
						{ __(
							'Content kinds agents may change autonomously',
							'leitvia-studio'
						) }
					</legend>
					<p>
						{ __(
							'Without a tick, changes to this kind stay a suggestion for a person to decide.',
							'leitvia-studio'
						) }
					</p>
					{ gateway.kinds.map( ( kind ) => (
						<CheckboxControl
							key={ kind }
							__nextHasNoMarginBottom
							label={ KINDS[ kind ] ?? kind }
							checked={ data.overrides.kinds.includes( kind ) }
							onChange={ ( on ) => setKind( kind, on ) }
						/>
					) ) }
				</fieldset>
			) }
			<details className="leitvia-studio-agents__limits">
				<summary>{ __( 'Limits', 'leitvia-studio' ) }</summary>
				<DataForm
					data={ data }
					fields={ LIMIT_FIELDS }
					form={ formOf( LIMIT_FIELDS ) }
					onChange={ ( edits ) =>
						setData( ( current ) => ( { ...current, ...edits } ) )
					}
				/>
			</details>
			<Button
				__next40pxDefaultSize
				type="submit"
				variant="primary"
				isBusy={ saving }
				disabled={ saving }
				accessibleWhenDisabled
			>
				{ __( 'Save autonomy settings', 'leitvia-studio' ) }
			</Button>
		</form>
	);
}

// Plugins of the site that offer tools to agents (abilities marked for MCP); off until a person switches one on here.
// Without such a plugin the section says what would appear, so nobody searches for it.
export function PluginTools( { gateway, onSaved } ) {
	const [ on, setOn ] = useState( gateway.settings.plugin_tools );
	const [ saving, save ] = useSave(
		( response ) => {
			setOn( response.settings.plugin_tools );
			onSaved( response );
		},
		__( 'Tools of plugins saved.', 'leitvia-studio' )
	);
	return (
		<form
			className="leitvia-studio-agents__panel"
			aria-labelledby="leitvia-studio-plugin-tools"
			onSubmit={ ( event ) => {
				event.preventDefault();
				save( { plugin_tools: on } );
			} }
		>
			<h2 id="leitvia-studio-plugin-tools">
				{ __( 'Tools of other plugins', 'leitvia-studio' ) }
			</h2>
			<p>
				{ __(
					'Plugins can offer tools of their own to agents. They stay off until you switch them on here; an agent cannot do that itself.',
					'leitvia-studio'
				) }
			</p>
			{ gateway.plugins.length > 0 ? (
				<>
					<p>
						{ __(
							'These tools follow the rights and checks of their plugin. Their changes do not wait in the Inbox and cannot be rolled back one by one, so make a backup first.',
							'leitvia-studio'
						) }
					</p>
					{ gateway.plugins.map( ( { id, name, reads, writes } ) => (
						<CheckboxControl
							key={ id }
							__nextHasNoMarginBottom
							label={ name === id ? id : `${ name } (${ id })` }
							help={ [
								reads.length > 0 &&
									sprintf(
										/* translators: %s: names of tools. */
										__( 'Reads: %s.', 'leitvia-studio' ),
										reads.join( ', ' )
									),
								writes.length > 0 &&
									sprintf(
										/* translators: %s: names of tools. */
										__( 'Changes: %s.', 'leitvia-studio' ),
										writes.join( ', ' )
									),
							]
								.filter( Boolean )
								.join( ' ' ) }
							checked={ on.includes( id ) }
							onChange={ ( checked ) =>
								setOn(
									checked
										? [ ...on, id ]
										: on.filter( ( item ) => item !== id )
								)
							}
						/>
					) ) }
					<Button
						__next40pxDefaultSize
						type="submit"
						variant="primary"
						isBusy={ saving }
						disabled={ saving }
						accessibleWhenDisabled
					>
						{ __( 'Save tools of plugins', 'leitvia-studio' ) }
					</Button>
				</>
			) : (
				<p>
					{ __(
						'No active plugin offers tools for agents.',
						'leitvia-studio'
					) }
				</p>
			) }
		</form>
	);
}
