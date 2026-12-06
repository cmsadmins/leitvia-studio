// Inbox detail: one change package with the diff of each operation, a checkbox per open operation, and the buttons to
// apply the selected operations, reject the package or roll it back. Status messages go to the live region.
import { __, _n, sprintf } from '@wordpress/i18n';
import { useCallback, useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Button, CheckboxControl, Flex, Notice } from '@wordpress/components';
import Breadcrumbs from '../breadcrumbs';
import { errorText } from '../common';
import ConfirmDialog from '../confirm-dialog';
import Loading from '../loading';
import More from '../more';
import { notify } from '../notify';
import { AREAS, KINDS, LEVELS } from '../agents/common';
import {
	changeLabel,
	checksText,
	findingText,
	formatDate,
	inboxUrl,
	operationStatus,
	stateLabel,
	verifyText,
} from './common';

const path = ( id, action = '' ) =>
	`/leitvia-studio/v1/packages/${ id }${ action ? '/' + action : '' }`;

const selectable = ( item ) =>
	'open' === item.status || 'conflict' === item.status;

/**
 * Sentence about a target someone changed: who saved it last.
 *
 * @param {string} who  Display name of the last editor, may be empty.
 * @param {string} when What the change came after.
 * @return {string} Text.
 */
function conflictText( who, when ) {
	return who
		? sprintf(
				/* translators: 1: name of a person, 2: for example "after the agent read it". */
				__( 'Changed by %1$s %2$s.', 'leitvia-studio' ),
				who,
				when
			)
		: sprintf(
				/* translators: %s: for example "after the agent read it". */
				__( 'Changed %s.', 'leitvia-studio' ),
				when
			);
}

/**
 * Both hashes of a conflict, for experts in a details block.
 *
 * @param {Object} props
 * @param {string} props.before Hash the operation expects.
 * @param {string} props.now    Current hash.
 */
function Hashes( { before, now } ) {
	return (
		<More>
			<p>
				{ sprintf(
					/* translators: 1: hash expected, 2: current hash. */
					__(
						'Expected hash: %1$s. Current hash: %2$s.',
						'leitvia-studio'
					),
					before,
					now || __( 'none, the target is gone', 'leitvia-studio' )
				) }
			</p>
		</More>
	);
}

/**
 * An attribute of a diff entry with its value: before → after, or the one side there is.
 *
 * @param {string} name   Attribute name.
 * @param {Object} values Before and after as text, may be missing.
 * @return {string} Text.
 */
const attributeText = ( name, values ) => {
	const sides = [ values?.before, values?.after ].filter( Boolean );
	return sides.length ? `${ name }: ${ sides.join( ' → ' ) }` : name;
};

function Diff( { item } ) {
	if ( item.diff_error ) {
		return (
			<p>
				{ __(
					'The changes of this step cannot be shown. Use the preview.',
					'leitvia-studio'
				) }
			</p>
		);
	}
	if ( ! item.diff?.length ) {
		return null;
	}
	return (
		<div className="leitvia-studio-inbox__diff">
			<table className="widefat striped">
				<caption>
					{ sprintf(
						/* translators: %d: step number. */
						__( 'Changes of step %d', 'leitvia-studio' ),
						item.id
					) }
				</caption>
				<thead>
					<tr>
						<th scope="col">
							{ __( 'Change', 'leitvia-studio' ) }
						</th>
						<th scope="col">
							{ __( 'Block or field', 'leitvia-studio' ) }
						</th>
						<th scope="col">
							{ __( 'Before', 'leitvia-studio' ) }
						</th>
						<th scope="col">{ __( 'After', 'leitvia-studio' ) }</th>
					</tr>
				</thead>
				<tbody>
					{ item.diff.map( ( change, index ) => (
						<tr key={ index }>
							<td>
								{ changeLabel( change.change ) }
								{ change.attrs_changed?.length > 0 && (
									<>
										<br />
										{ sprintf(
											/* translators: %s: list of attribute names. */
											__(
												'Attributes: %s',
												'leitvia-studio'
											),
											change.attrs_changed
												.map( ( name ) =>
													attributeText(
														name,
														change.attrs?.[ name ]
													)
												)
												.join( ', ' )
										) }
									</>
								) }
							</td>
							<td>
								<code>{ change.id }</code>
								{ change.block && (
									<>
										<br />
										<code>{ change.block }</code>
									</>
								) }
							</td>
							<td>{ change.before_text }</td>
							<td>{ change.after_text }</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

/**
 * One side of a preset change: a swatch for colors, always with the value as text.
 *
 * @param {Object}  props       Props.
 * @param {string}  props.value Hex color or font family, '' when missing.
 * @param {boolean} props.color Whether the value is a color.
 */
function Value( { value, color } ) {
	if ( ! value ) {
		return __( 'none', 'leitvia-studio' );
	}
	return (
		<>
			{ color && (
				<span
					className="leitvia-studio-inbox__swatch"
					style={ { background: value } }
					aria-hidden="true"
				/>
			) }
			<code>{ value }</code>
		</>
	);
}

/**
 * Global styles in words: what the operation activates and the colors and fonts that change.
 *
 * @param {Object} props      Props.
 * @param {Object} props.item Operation with styles.
 */
function StylesSummary( { item } ) {
	const { token_set: set, colors = [], fonts = [] } = item.styles;
	const tables = [
		[
			colors,
			true,
			/* translators: %d: step number. */
			__( 'Colors that change with step %d', 'leitvia-studio' ),
			__( 'Color', 'leitvia-studio' ),
		],
		[
			fonts,
			false,
			/* translators: %d: step number. */
			__( 'Fonts that change with step %d', 'leitvia-studio' ),
			__( 'Font', 'leitvia-studio' ),
		],
	];
	return (
		<>
			<p>
				{ set
					? sprintf(
							/* translators: %s: title of a token set. */
							__(
								'Activates the token set %s. Colors, fonts and spacing of the whole site change; check the preview before you apply.',
								'leitvia-studio'
							),
							set
						)
					: __(
							'Changes the global styles. Colors, fonts and spacing of the whole site can change; check the preview before you apply.',
							'leitvia-studio'
						) }
			</p>
			{ tables.map(
				( [ rows, color, caption, label ] ) =>
					rows.length > 0 && (
						<div
							className="leitvia-studio-inbox__diff"
							key={ label }
						>
							<table className="widefat striped">
								<caption>
									{ sprintf( caption, item.id ) }
								</caption>
								<thead>
									<tr>
										<th scope="col">{ label }</th>
										<th scope="col">
											{ __( 'Before', 'leitvia-studio' ) }
										</th>
										<th scope="col">
											{ __( 'After', 'leitvia-studio' ) }
										</th>
									</tr>
								</thead>
								<tbody>
									{ rows.map( ( row ) => (
										<tr key={ row.slug }>
											<th scope="row">{ row.name }</th>
											<td>
												<Value
													value={ row.before }
													color={ color }
												/>
											</td>
											<td>
												<Value
													value={ row.after }
													color={ color }
												/>
											</td>
										</tr>
									) ) }
								</tbody>
							</table>
						</div>
					)
			) }
		</>
	);
}

function Operation( { item, checked, onToggle } ) {
	const heading = `leitvia-studio-op-${ item.id }`;
	const facts = [
		sprintf(
			/* translators: %s: status of the step. */
			__( 'Status: %s', 'leitvia-studio' ),
			operationStatus( item.status )
		),
		sprintf(
			/* translators: %s: area such as Content. */
			__( 'Area: %s', 'leitvia-studio' ),
			AREAS[ item.area ] ?? item.area
		),
		sprintf(
			/* translators: %s: autonomy level such as Draft. */
			__( 'Autonomy level: %s', 'leitvia-studio' ),
			LEVELS[ item.level ] ?? item.level
		),
	];
	if ( item.kinds?.length ) {
		facts.push(
			sprintf(
				/* translators: %s: list of content kinds such as Prices. */
				__( 'Content kinds: %s', 'leitvia-studio' ),
				item.kinds.map( ( kind ) => KINDS[ kind ] ?? kind ).join( ', ' )
			)
		);
	}
	return (
		<section
			className="leitvia-studio-inbox__operation"
			aria-labelledby={ heading }
		>
			<h4 id={ heading }>
				{ sprintf(
					/* translators: %d: step number. */
					__( 'Step %d', 'leitvia-studio' ),
					item.id
				) }
			</h4>
			{ selectable( item ) && (
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ sprintf(
						/* translators: %d: step number. */
						__( 'Apply step %d', 'leitvia-studio' ),
						item.id
					) }
					checked={ checked }
					onChange={ onToggle }
				/>
			) }
			<p>{ facts.join( '. ' ) }.</p>
			<More>
				<p>
					{ sprintf(
						/* translators: %s: ability name such as leitvia/update-content. */
						__( 'Ability: %s', 'leitvia-studio' ),
						item.ability
					) }
				</p>
			</More>
			{ item.conflict && (
				<Notice status="warning" isDismissible={ false }>
					<p>
						{ conflictText(
							item.modified_by,
							__( 'after the agent read it', 'leitvia-studio' )
						) }
					</p>
					<Hashes
						before={ item.conflict.base_hash }
						now={ item.conflict.current_hash }
					/>
				</Notice>
			) }
			{ item.error && (
				<Notice status="error" isDismissible={ false }>
					{ item.error.message }
				</Notice>
			) }
			{ item.findings?.length > 0 && (
				<>
					<h5>{ __( 'Check findings', 'leitvia-studio' ) }</h5>
					<ul>
						{ item.findings.map( ( finding, index ) => (
							<li key={ index }>{ findingText( finding ) }</li>
						) ) }
					</ul>
				</>
			) }
			{ item.styles ? (
				<>
					<StylesSummary item={ item } />
					<More
						summary={ __( 'Technical changes', 'leitvia-studio' ) }
					>
						<Diff item={ item } />
					</More>
				</>
			) : (
				<Diff item={ item } />
			) }
		</section>
	);
}

export default function InboxDetail( { id } ) {
	const [ pkg, setPackage ] = useState( null );
	const [ selected, setSelected ] = useState( [] );
	const [ busy, setBusy ] = useState( '' );
	const [ rollbackConflicts, setRollbackConflicts ] = useState( [] );
	const [ rejecting, setRejecting ] = useState( false );
	// The last result stays next to the buttons; the snackbar below the fold is gone after a few seconds.
	const [ outcome, setOutcome ] = useState( null );

	const load = useCallback(
		() =>
			apiFetch( { path: path( id ) } )
				.then( ( data ) => {
					setPackage( data );
					setSelected(
						data.items
							.filter( selectable )
							.map( ( item ) => item.id )
					);
				} )
				.catch( ( error ) => {
					setPackage( false );
					notify(
						'error',
						errorText(
							error,
							__(
								'The change could not be loaded.',
								'leitvia-studio'
							)
						)
					);
				} ),
		[ id ]
	);

	useEffect( () => {
		load();
	}, [ load ] );

	if ( null === pkg ) {
		return <Loading />;
	}
	const inbox = [ __( 'Inbox', 'leitvia-studio' ), inboxUrl() ];
	if ( ! pkg ) {
		return (
			<Breadcrumbs
				parent={ inbox }
				current={ __( 'Unknown change', 'leitvia-studio' ) }
			/>
		);
	}

	const run = async ( action, data, done ) => {
		setBusy( action );
		setRollbackConflicts( [] );
		setOutcome( null );
		try {
			const result = await apiFetch( {
				path: path( id, action ),
				method: 'POST',
				data,
			} );
			// The answer has the new state: show it and hide the buttons at once, the full reload can take a while.
			// So do the steps: applied, in conflict or rolled back, without their checkbox.
			if ( result?.state ) {
				const stepStatus = {};
				( result.applied ?? [] ).forEach(
					( op ) => ( stepStatus[ op ] = 'applied' )
				);
				( result.conflicts ?? [] ).forEach(
					( conflict ) => ( stepStatus[ conflict.op ] = 'conflict' )
				);
				( result.rolled_back ?? [] ).forEach(
					( op ) => ( stepStatus[ op ] = 'rolled_back' )
				);
				setPackage( ( current ) => ( {
					...current,
					state: result.state,
					items: current.items.map( ( item ) =>
						stepStatus[ item.id ]
							? { ...item, status: stepStatus[ item.id ] }
							: item
					),
				} ) );
				setSelected( ( current ) =>
					current.filter( ( op ) => 'applied' !== stepStatus[ op ] )
				);
			}
			const status =
				result.conflicts?.length || result.errors?.length
					? 'error'
					: 'success';
			const text = done( result );
			notify( status, text );
			setOutcome( { status, text } );
			await load();
		} catch ( error ) {
			setRollbackConflicts( error.data?.conflicts ?? [] );
			notify(
				'error',
				errorText(
					error,
					__( 'The step could not be completed.', 'leitvia-studio' )
				)
			);
		} finally {
			setBusy( '' );
		}
	};

	const apply = ( event ) => {
		event.preventDefault();
		if ( ! selected.length ) {
			notify(
				'error',
				__( 'Select at least one step.', 'leitvia-studio' )
			);
			return;
		}
		run( 'apply', { operations: selected }, ( report ) => {
			const parts = [
				sprintf(
					/* translators: %d: number of steps. */
					_n(
						'%d step applied.',
						'%d steps applied.',
						report.applied.length,
						'leitvia-studio'
					),
					report.applied.length
				),
			];
			if ( report.conflicts.length ) {
				parts.push(
					sprintf(
						/* translators: %d: number of steps. */
						_n(
							'%d step has a conflict.',
							'%d steps have a conflict.',
							report.conflicts.length,
							'leitvia-studio'
						),
						report.conflicts.length
					)
				);
			}
			if ( report.errors.length ) {
				parts.push(
					sprintf(
						/* translators: %d: number of steps. */
						_n(
							'%d step was refused.',
							'%d steps were refused.',
							report.errors.length,
							'leitvia-studio'
						),
						report.errors.length
					)
				);
			}
			return parts.join( ' ' );
		} );
	};

	const open = pkg.items.filter( selectable );
	const canDecide = [ 'open', 'partial' ].includes( pkg.state );
	const canRollBack = [ 'applied', 'partial' ].includes( pkg.state );
	const facts = [
		[ __( 'Status', 'leitvia-studio' ), stateLabel( pkg.state ) ],
		[ __( 'Agent', 'leitvia-studio' ), pkg.agent ],
		[ __( 'Created', 'leitvia-studio' ), formatDate( pkg.created ) ],
		[ __( 'Check result', 'leitvia-studio' ), checksText( pkg.checks ) ],
		[
			__( 'Page check after the change', 'leitvia-studio' ),
			verifyText( pkg.verify ),
		],
	];

	return (
		<div className="leitvia-studio-inbox">
			<Breadcrumbs parent={ inbox } current={ pkg.title } />
			<h2>{ pkg.title }</h2>
			<dl className="leitvia-studio-facts">
				{ facts.map( ( [ term, value ] ) => (
					<div key={ term }>
						<dt>{ term }</dt>
						<dd>{ value }</dd>
					</div>
				) ) }
			</dl>
			{ pkg.preview && (
				<p>
					<a
						href={ pkg.preview }
						target="_blank"
						rel="noopener noreferrer"
					>
						{ __(
							'Preview the changes (opens in a new tab)',
							'leitvia-studio'
						) }
					</a>
				</p>
			) }
			{ pkg.verify?.findings?.length > 0 && (
				<>
					<h3>
						{ __( 'Findings after writing', 'leitvia-studio' ) }
					</h3>
					<ul>
						{ pkg.verify.findings.map( ( finding, index ) => (
							<li key={ index }>{ findingText( finding ) }</li>
						) ) }
					</ul>
				</>
			) }
			{ rollbackConflicts.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					<ul>
						{ rollbackConflicts.map( ( conflict ) => (
							<li key={ conflict.op }>
								{ sprintf(
									/* translators: 1: step number, 2: sentence about the change. */
									__( 'Step %1$d: %2$s', 'leitvia-studio' ),
									conflict.op,
									conflictText(
										pkg.items.find(
											( item ) => item.id === conflict.op
										)?.modified_by,
										__(
											'after the change was applied',
											'leitvia-studio'
										)
									)
								) }
								<Hashes
									before={ conflict.applied_hash }
									now={ conflict.current_hash }
								/>
							</li>
						) ) }
					</ul>
				</Notice>
			) }
			<form onSubmit={ apply }>
				<h3>{ __( 'Steps', 'leitvia-studio' ) }</h3>
				{ pkg.items.map( ( item ) => (
					<Operation
						key={ item.id }
						item={ item }
						checked={ selected.includes( item.id ) }
						onToggle={ ( on ) =>
							setSelected( ( current ) =>
								on
									? [ ...current, item.id ]
									: current.filter(
											( value ) => value !== item.id
										)
							)
						}
					/>
				) ) }
				<Flex justify="flex-start" wrap>
					{ canDecide && open.length > 0 && (
						<Button
							__next40pxDefaultSize
							type="submit"
							variant="primary"
							isBusy={ 'apply' === busy }
							disabled={ '' !== busy }
							accessibleWhenDisabled
						>
							{ __( 'Apply selected', 'leitvia-studio' ) }
						</Button>
					) }
					{ canDecide && (
						<Button
							__next40pxDefaultSize
							variant="secondary"
							isBusy={ 'reject' === busy }
							disabled={ '' !== busy }
							accessibleWhenDisabled
							onClick={ () => setRejecting( true ) }
						>
							{ __( 'Reject', 'leitvia-studio' ) }
						</Button>
					) }
					{ canRollBack && (
						<Button
							__next40pxDefaultSize
							variant="secondary"
							isBusy={ 'rollback' === busy }
							disabled={ '' !== busy }
							accessibleWhenDisabled
							onClick={ () =>
								run( 'rollback', {}, () =>
									__(
										'Change rolled back.',
										'leitvia-studio'
									)
								)
							}
						>
							{ __( 'Roll back', 'leitvia-studio' ) }
						</Button>
					) }
				</Flex>
			</form>
			{ outcome && (
				<Notice status={ outcome.status } isDismissible={ false }>
					{ outcome.text }
				</Notice>
			) }
			{ rejecting && (
				<ConfirmDialog
					title={ __( 'Reject this change?', 'leitvia-studio' ) }
					confirmLabel={ __( 'Reject', 'leitvia-studio' ) }
					isDestructive
					isBusy={ 'reject' === busy }
					onCancel={ () => setRejecting( false ) }
					onConfirm={ () =>
						run( 'reject', {}, () =>
							__( 'Change rejected.', 'leitvia-studio' )
						).then( () => setRejecting( false ) )
					}
				>
					<p>
						{ __(
							'The open steps of this change are not applied. Steps already applied stay.',
							'leitvia-studio'
						) }
					</p>
				</ConfirmDialog>
			) }
		</div>
	);
}
