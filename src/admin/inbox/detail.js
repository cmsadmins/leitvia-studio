// Inbox detail: one change package with its preview before and after (detail/preview.js), what each operation changes
// in plain words (detail/fields.js) with the technical diff folded below (detail/technical.js), a checkbox per open
// operation, and the buttons to apply the selected operations, reject the package or roll it back. Applied steps keep
// their changes with the time they went live. Status messages go to the live region; after applying they link to the
// page, after a rollback they offer to apply it again.
import { __, _n, sprintf } from '@wordpress/i18n';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { dispatch } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';
import { Button, CheckboxControl, Flex, Notice } from '@wordpress/components';
import Breadcrumbs from '../breadcrumbs';
import { errorText, formatDate } from '../common';
import ConfirmDialog from '../confirm-dialog';
import Loading from '../loading';
import More from '../more';
import { notify } from '../notify';
import { AREAS, KINDS, LEVELS } from '../agents/common';
import {
	checksText,
	findingText,
	inboxUrl,
	operationStatus,
	stateLabel,
	verifyText,
} from './common';
import PackagePreview from './detail/preview';
import { Fields, StylesSummary } from './detail/fields';
import Technical from './detail/technical';
import { store as inboxStore } from './store';

const path = ( id, action = '' ) =>
	`/leitvia-studio/v1/packages/${ id }${ action ? '/' + action : '' }`;

// What a request does with the package while it runs (busy of the detail), by the action of this page.
const ACTIVITY = {
	apply: 'applying',
	rollback: 'rolling_back',
	reject: 'rejecting',
};

/**
 * Sentence for the live region while the package is applied, rolled back or rejected.
 *
 * @param {string} activity applying, rolling_back, rejecting, busy or ''.
 * @return {string} Text, '' while nothing runs.
 */
function busyText( activity ) {
	if ( 'rolling_back' === activity ) {
		return __(
			'This change is being rolled back. The page updates when it is done.',
			'leitvia-studio'
		);
	}
	if ( 'rejecting' === activity ) {
		return __(
			'This change is being rejected. The page updates when it is done.',
			'leitvia-studio'
		);
	}
	return activity
		? __(
				'This change is being applied. With many steps this takes a while; the page updates when it is done.',
				'leitvia-studio'
			)
		: '';
}

const selectable = ( item ) =>
	'open' === item.status || 'conflict' === item.status;

/**
 * What applying did, step by step.
 *
 * @param {Object} report Answer of the apply route.
 * @return {string} Text.
 */
function appliedText( report ) {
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
}

/**
 * Links to the post the first of these steps wrote: view it and edit it.
 *
 * @param {Object|undefined} pkg Package as loaded after the step.
 * @param {number[]}         ids Steps.
 * @return {Array<Object>} Actions of a notice.
 */
function pageLinks( pkg, ids ) {
	const applied = pkg?.items?.find(
		( item ) => ids.includes( item.id ) && item.applied?.url
	)?.applied;
	return applied
		? [
				{
					label: __( 'View page', 'leitvia-studio' ),
					url: applied.url,
				},
				applied.edit && {
					label: __( 'Edit', 'leitvia-studio' ),
					url: applied.edit,
				},
			].filter( Boolean )
		: [];
}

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
			{ item.applied?.at && (
				<p>
					{ sprintf(
						/* translators: %s: date and time. */
						__( 'Applied on %s', 'leitvia-studio' ),
						formatDate( item.applied.at )
					) }
				</p>
			) }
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
					{ item.conflict.fields?.length > 0 && (
						<p>
							{ sprintf(
								/* translators: %s: comma-separated field names such as post_date. */
								__( 'Changed since: %s', 'leitvia-studio' ),
								item.conflict.fields.join( ', ' )
							) }
						</p>
					) }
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
			{ item.styles && <StylesSummary item={ item } /> }
			{ ( ! item.styles || item.diff_error ) && <Fields item={ item } /> }
			<Technical item={ item } />
		</section>
	);
}

export default function InboxDetail( { id } ) {
	const [ pkg, setPackage ] = useState( null );
	const [ selected, setSelected ] = useState( [] );
	const [ busy, setBusy ] = useState( '' );
	const [ rollbackConflicts, setRollbackConflicts ] = useState( [] );
	const [ rejecting, setRejecting ] = useState( false );
	const [ rollingBack, setRollingBack ] = useState( false );
	const [ reapplying, setReapplying ] = useState( false );
	// One decision at a time: Undo sits in the snackbar and in the notice, both may be clicked.
	const running = useRef( false );
	// The messages of this package replace each other.
	const noticeId = `leitvia-studio-package-${ id }`;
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
					return data;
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

	// Another request applies, rolls back or rejects the package: read it again until it is done.
	useEffect( () => {
		if ( ! pkg?.busy ) {
			return;
		}
		const timer = setTimeout( load, 5000 );
		return () => clearTimeout( timer );
	}, [ pkg, load ] );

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

	/**
	 * Sends a decision, shows the new state and says how it went.
	 *
	 * @param {string}                                 action  apply, reject or rollback.
	 * @param {Object}                                 data    Body of the request.
	 * @param {(report: Object) => string}             done    Text from the answer.
	 * @param {(report: Object, pkg: Object) => Array} actions Buttons of the message from the answer and the package loaded after it.
	 */
	const run = async ( action, data, done, actions = () => [] ) => {
		if ( running.current ) {
			return;
		}
		running.current = true;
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
			if ( Number.isInteger( result?.open ) ) {
				dispatch( inboxStore ).setOpenCount( result.open );
			}
			const status =
				result.conflicts?.length || result.errors?.length
					? 'error'
					: 'success';
			const text = done( result );
			setOutcome( { status, text } );
			const links = actions( result, await load() );
			// A snackbar holds one action; the notice next to the buttons keeps them all.
			notify( status, text, links.slice( 0, 1 ), noticeId );
			setOutcome( { status, text, actions: links } );
		} catch ( error ) {
			setRollbackConflicts( error.data?.conflicts ?? [] );
			notify(
				'error',
				errorText(
					error,
					__( 'The step could not be completed.', 'leitvia-studio' )
				)
			);
			// A request that timed out may still run on the server: the package says so (busy) and is read again.
			load();
		} finally {
			setBusy( '' );
			running.current = false;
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
		run(
			'apply',
			{ operations: selected },
			appliedText,
			( report, fresh ) => pageLinks( fresh, report.applied )
		);
	};

	const rollback = () =>
		run(
			'rollback',
			{},
			() => __( 'Change rolled back.', 'leitvia-studio' ),
			// Only while the package can come back (a file of add-media is gone after the first apply).
			( report, fresh ) =>
				fresh?.reapply
					? [
							{
								label: __( 'Undo', 'leitvia-studio' ),
								onClick: () => {
									dispatch( noticesStore ).removeNotice(
										noticeId
									);
									run(
										'apply',
										{ operations: report.rolled_back },
										appliedText,
										( applied, again ) =>
											pageLinks( again, applied.applied )
									);
								},
							},
						]
					: []
		).then( () => setRollingBack( false ) );
	// What a rollback does, one sentence per target (steps on the same target say the same).
	const consequences = [
		...new Set(
			pkg.items
				.filter( ( item ) => 'applied' === item.status && item.undo )
				.map( ( item ) => item.undo )
		),
	];

	const open = pkg.items.filter( selectable );
	const activity = ACTIVITY[ busy ] ?? pkg.busy ?? '';
	const blocked = '' !== activity;
	const canDecide = [ 'open', 'partial' ].includes( pkg.state );
	const canRollBack = [ 'applied', 'partial' ].includes( pkg.state );
	// After a reload Undo is gone; a rolled back package that can come back offers it here.
	const canReapply = 'rolled_back' === pkg.state && pkg.reapply;
	const reapply = () =>
		run(
			'apply',
			{
				operations: pkg.items
					.filter( ( item ) => 'rolled_back' === item.status )
					.map( ( item ) => item.id ),
			},
			appliedText,
			( report, fresh ) => pageLinks( fresh, report.applied )
		).then( () => setReapplying( false ) );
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
			<PackagePreview previews={ pkg.previews } open={ canDecide } />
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
							disabled={ blocked }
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
							disabled={ blocked }
							accessibleWhenDisabled
							onClick={ () => setRejecting( true ) }
						>
							{ __( 'Reject', 'leitvia-studio' ) }
						</Button>
					) }
					{ canReapply && (
						<Button
							__next40pxDefaultSize
							variant="secondary"
							isBusy={ 'apply' === busy }
							disabled={ blocked }
							accessibleWhenDisabled
							onClick={ () => setReapplying( true ) }
						>
							{ __( 'Apply again', 'leitvia-studio' ) }
						</Button>
					) }
					{ canRollBack && (
						<Button
							__next40pxDefaultSize
							variant="secondary"
							isBusy={ 'rollback' === busy }
							disabled={ blocked }
							accessibleWhenDisabled
							onClick={ () => setRollingBack( true ) }
						>
							{ __( 'Roll back', 'leitvia-studio' ) }
						</Button>
					) }
				</Flex>
				<p className="leitvia-studio-inbox__busy" role="status">
					{ busyText( activity ) }
				</p>
			</form>
			{ outcome && (
				<Notice
					status={ outcome.status }
					isDismissible={ false }
					actions={ outcome.actions }
				>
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
			{ reapplying && (
				<ConfirmDialog
					title={ __( 'Apply this change?', 'leitvia-studio' ) }
					confirmLabel={ __( 'Apply again', 'leitvia-studio' ) }
					isBusy={ 'apply' === busy }
					onCancel={ () => setReapplying( false ) }
					onConfirm={ reapply }
				>
					<p>
						{ __(
							'The steps that were rolled back go live again.',
							'leitvia-studio'
						) }
					</p>
				</ConfirmDialog>
			) }
			{ rollingBack && (
				<ConfirmDialog
					title={ __( 'Roll back this change?', 'leitvia-studio' ) }
					confirmLabel={ __( 'Roll back', 'leitvia-studio' ) }
					isDestructive
					isBusy={ 'rollback' === busy }
					onCancel={ () => setRollingBack( false ) }
					onConfirm={ rollback }
				>
					{ consequences.length > 1 ? (
						<ul>
							{ consequences.map( ( text ) => (
								<li key={ text }>{ text }</li>
							) ) }
						</ul>
					) : (
						<p>
							{ consequences[ 0 ] ??
								__(
									'The applied steps go back to their earlier state.',
									'leitvia-studio'
								) }
						</p>
					) }
				</ConfirmDialog>
			) }
		</div>
	);
}
