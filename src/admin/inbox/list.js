// Inbox list: the change packages of agents ("changes" on screen), newest first, as a table with a filter by status.
// The title says what a package changes (label from the server), the task key stands below it. The packages of one
// recipe run form one row with its steps to unfold; ?run=<run ID> shows only that run, unfolded (the dialog Done of the
// Recipes screen links it). Below 782 px the list layout takes the place of the table.
import { __, _n, sprintf } from '@wordpress/i18n';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { useViewportMatch } from '@wordpress/compose';
import apiFetch from '@wordpress/api-fetch';
import { dispatch } from '@wordpress/data';
import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews/wp';
import { getQueryArg } from '@wordpress/url';
import { RelativeTime, errorText, screenUrl } from '../common';
import { notify } from '../notify';
import ConfirmDialog from '../confirm-dialog';
import Intro from '../intro';
import StatusBadge from '../status-badge';
import {
	STATES,
	STATE_INTENTS,
	checksText,
	inboxUrl,
	operationStatus,
	stateLabel,
	verifyText,
} from './common';
import { store as inboxStore } from './store';

const CAN_MANAGE = window.leitviaStudioAdmin?.canManage ?? true;

const DECIDABLE = [ 'open', 'partial' ];

// The recipe run the list is limited to, '' for all changes.
const RUN = getQueryArg( window.location.href, 'run' ) ?? '';

// The packages a row stands for: the steps of a recipe run, oldest first, or the package itself.
const members = ( item ) => item.steps ?? [ item ];

const decidable = ( item ) =>
	members( item ).filter( ( member ) => DECIDABLE.includes( member.state ) );

// The package a row opens: the first one that waits for a decision, else the newest.
const opened = ( item ) =>
	( decidable( item )[ 0 ] ?? members( item ).at( -1 ) ).id;

const titleOf = ( item ) => {
	if ( item.steps ) {
		return sprintf(
			/* translators: 1: title of the recipe, 2: number of steps. */
			_n(
				'Recipe %1$s: %2$d step',
				'Recipe %1$s: %2$d steps',
				item.steps.length,
				'leitvia-studio'
			),
			item.recipe.title,
			item.steps.length
		);
	}
	return (
		item.label ||
		item.title ||
		sprintf(
			/* translators: %d: change package ID. */
			__( 'Change %d', 'leitvia-studio' ),
			item.id
		)
	);
};

/**
 * One row per recipe run (run ID from the server) in place of its packages. The row takes the newest package as its
 * base, the state that still needs a decision and the sums of steps and findings.
 *
 * @param {Array<Object>} items Packages, newest first.
 * @return {Array<Object>} Rows.
 */
function groupRecipes( items ) {
	const rows = [];
	const runs = new Map();
	items.forEach( ( item ) => {
		if ( ! item.recipe ) {
			rows.push( item );
			return;
		}
		const run = item.recipe.run;
		if ( ! runs.has( run ) ) {
			const row = { ...item, id: `recipe-${ item.id }`, steps: [] };
			runs.set( run, row );
			rows.push( row );
		}
		runs.get( run ).steps.unshift( item );
	} );
	runs.forEach( ( row ) => {
		const states = row.steps.map( ( step ) => step.state );
		row.state =
			DECIDABLE.find( ( state ) => states.includes( state ) ) ??
			row.state;
		row.operations = {};
		row.steps.forEach( ( step ) =>
			Object.entries( step.operations ).forEach(
				( [ status, count ] ) =>
					( row.operations[ status ] =
						( row.operations[ status ] ?? 0 ) + count )
			)
		);
		const scores = row.steps
			.map( ( step ) => step.checks?.score )
			.filter( ( score ) => null !== score && undefined !== score );
		row.checks = {
			findings: row.steps.reduce(
				( sum, step ) => sum + ( step.checks?.findings ?? 0 ),
				0
			),
			score: scores.length ? Math.min( ...scores ) : null,
		};
	} );
	return rows;
}

const FIELDS = [
	{
		id: 'title',
		label: __( 'Title', 'leitvia-studio' ),
		enableHiding: false,
		enableGlobalSearch: true,
		getValue: ( { item } ) => `${ titleOf( item ) } ${ item.key ?? '' }`,
		render: ( { item } ) => (
			<div className="leitvia-studio-inbox__title">
				<a href={ inboxUrl( opened( item ) ) }>{ titleOf( item ) }</a>
				{ item.key && (
					<span className="leitvia-studio-inbox__key">
						{ item.key }
					</span>
				) }
				{ item.steps && (
					<details
						className="leitvia-studio-inbox__steps"
						open={ '' !== RUN }
					>
						<summary>
							{ __( 'Show steps', 'leitvia-studio' ) }
						</summary>
						<ol>
							{ item.steps.map( ( step ) => (
								<li key={ step.id }>
									<a href={ inboxUrl( step.id ) }>
										{ titleOf( step ) }
									</a>{ ' ' }
									<StatusBadge
										intent={ STATE_INTENTS[ step.state ] }
									>
										{ stateLabel( step.state ) }
									</StatusBadge>
								</li>
							) ) }
						</ol>
					</details>
				) }
			</div>
		),
	},
	{
		id: 'agent',
		label: __( 'Agent', 'leitvia-studio' ),
		enableGlobalSearch: true,
	},
	{
		id: 'created',
		label: __( 'Created', 'leitvia-studio' ),
		type: 'text',
		render: ( { item } ) => <RelativeTime value={ item.created } />,
	},
	{
		id: 'state',
		label: __( 'Status', 'leitvia-studio' ),
		elements: STATES,
		filterBy: { operators: [ 'is' ] },
		enableSorting: false,
		render: ( { item } ) => (
			<StatusBadge intent={ STATE_INTENTS[ item.state ] }>
				{ stateLabel( item.state ) }
			</StatusBadge>
		),
	},
	{
		id: 'operations',
		label: __( 'Steps', 'leitvia-studio' ),
		enableSorting: false,
		getValue: ( { item } ) =>
			Object.entries( item.operations )
				.filter( ( [ , count ] ) => count > 0 )
				.map( ( [ status, count ] ) =>
					sprintf(
						/* translators: 1: number of steps, 2: their status such as Open. */
						__( '%1$d %2$s', 'leitvia-studio' ),
						count,
						operationStatus( status ).toLowerCase()
					)
				)
				.join( ', ' ),
	},
	{
		id: 'checks',
		label: __( 'Check result', 'leitvia-studio' ),
		enableSorting: false,
		getValue: ( { item } ) => checksText( item.checks ),
	},
	{
		id: 'verify',
		label: __( 'Page check after the change', 'leitvia-studio' ),
		enableSorting: false,
		getValue: ( { item } ) => verifyText( item.verify ),
	},
];

const DEFAULT_VIEW = {
	type: 'table',
	search: '',
	filters: [],
	page: 1,
	perPage: 20,
	sort: { field: 'created', direction: 'desc' },
	titleField: 'title',
	fields: [ 'agent', 'created', 'state', 'operations', 'checks', 'verify' ],
	layout: {},
};

// The list layout of narrow screens shows the title with the state and the time below it.
const NARROW_FIELDS = [ 'state', 'created' ];

// The list layout is an ARIA grid: a row may only hold cells, so the links, the toggle of the steps and the focusable
// time of the fields stand in a gridcell there (axe aria-required-children). The table layout keeps its td.
const LIST_FIELDS = FIELDS.map( ( field ) =>
	field.render
		? {
				...field,
				render: ( props ) => (
					<div role="gridcell">{ field.render( props ) }</div>
				),
			}
		: field
);

/**
 * Applies or rejects the packages of a row one after the other, oldest first, and says how it went.
 *
 * @param {'apply'|'reject'} action Decision.
 * @param {Object}           item   Row.
 * @return {Promise<void>} Done.
 */
async function decide( action, item ) {
	// Counted per change package, the unit the Inbox shows; a recipe row holds several.
	let done = 0;
	let open = 0;
	for ( const member of decidable( item ) ) {
		try {
			const report = await apiFetch( {
				path: `/leitvia-studio/v1/packages/${ member.id }/${ action }`,
				method: 'POST',
			} );
			if ( Number.isInteger( report.open ) ) {
				dispatch( inboxStore ).setOpenCount( report.open );
			}
			if ( report.conflicts?.length || report.errors?.length ) {
				open++;
			} else {
				done++;
			}
		} catch ( error ) {
			notify(
				'error',
				errorText(
					error,
					__( 'The step could not be completed.', 'leitvia-studio' )
				)
			);
			return;
		}
	}
	if ( 'reject' === action ) {
		notify(
			'success',
			sprintf(
				/* translators: %d: number of changes. */
				_n(
					'%d change rejected.',
					'%d changes rejected.',
					done,
					'leitvia-studio'
				),
				done
			)
		);
		return;
	}
	const parts = [
		sprintf(
			/* translators: %d: number of changes. */
			_n(
				'%d change applied.',
				'%d changes applied.',
				done,
				'leitvia-studio'
			),
			done
		),
	];
	if ( open ) {
		parts.push(
			sprintf(
				/* translators: %d: number of changes. */
				_n(
					'%d change stays open; open it for details.',
					'%d changes stay open; open them for details.',
					open,
					'leitvia-studio'
				),
				open
			)
		);
	}
	notify( open ? 'error' : 'success', parts.join( ' ' ) );
}

/**
 * Modal of the actions Apply and Reject: what happens, Cancel and the button that does it.
 *
 * @param {'apply'|'reject'} action Decision.
 * @param {() => void}       reload Loads the list again.
 * @return {(props: Object) => Object} RenderModal of the action.
 */
const decisionModal = ( action, reload ) =>
	function DecisionModal( { items: [ item ], closeModal } ) {
		const [ busy, setBusy ] = useState( false );
		return (
			<ConfirmDialog
				modal={ false }
				confirmLabel={
					'apply' === action
						? __( 'Apply', 'leitvia-studio' )
						: __( 'Reject', 'leitvia-studio' )
				}
				isDestructive={ 'reject' === action }
				isBusy={ busy }
				onCancel={ closeModal }
				onConfirm={ async () => {
					setBusy( true );
					await decide( action, item );
					closeModal();
					reload();
				} }
			>
				<p>
					{ 'apply' === action
						? __(
								'Every open step of this change goes live. Open the change first to check the steps one by one.',
								'leitvia-studio'
							)
						: __(
								'The open steps of this change are not applied. Steps already applied stay.',
								'leitvia-studio'
							) }
				</p>
			</ConfirmDialog>
		);
	};

export default function InboxList() {
	const [ items, setItems ] = useState( null );
	const [ view, setView ] = useState( DEFAULT_VIEW );
	const narrow = useViewportMatch( 'medium', '<' );

	const load = useCallback(
		() =>
			apiFetch( { path: '/leitvia-studio/v1/packages' } )
				.then( ( data ) => setItems( groupRecipes( data ) ) )
				.catch( ( error ) => {
					setItems( [] );
					notify(
						'error',
						errorText(
							error,
							__(
								'The Inbox could not be loaded.',
								'leitvia-studio'
							)
						)
					);
				} ),
		[]
	);

	useEffect( () => {
		load();
	}, [ load ] );

	const actions = useMemo(
		() => [
			{
				id: 'view',
				label: __( 'View', 'leitvia-studio' ),
				isPrimary: true,
				callback: ( [ item ] ) =>
					window.location.assign( inboxUrl( opened( item ) ) ),
			},
			{
				id: 'apply',
				label: __( 'Apply', 'leitvia-studio' ),
				modalHeader: __( 'Apply this change?', 'leitvia-studio' ),
				isPrimary: true,
				isEligible: ( item ) => decidable( item ).length > 0,
				RenderModal: decisionModal( 'apply', load ),
			},
			{
				id: 'reject',
				label: __( 'Reject', 'leitvia-studio' ),
				modalHeader: __( 'Reject this change?', 'leitvia-studio' ),
				isPrimary: true,
				isEligible: ( item ) => decidable( item ).length > 0,
				RenderModal: decisionModal( 'reject', load ),
			},
		],
		[ load ]
	);

	// Narrow screens get the list layout; the view keeps the table settings for wider ones.
	const shown = useMemo(
		() =>
			narrow ? { ...view, type: 'list', fields: NARROW_FIELDS } : view,
		[ narrow, view ]
	);

	const { data, paginationInfo } = useMemo(
		() =>
			filterSortAndPaginate(
				( items ?? [] ).filter(
					( item ) => '' === RUN || RUN === item.recipe?.run
				),
				shown,
				FIELDS
			),
		[ items, shown ]
	);

	// The class carries the table styles of style.scss (headers and cells wrap).
	return (
		<div className="leitvia-studio-inbox">
			{ '' === RUN ? (
				<Intro screen="leitvia-studio-inbox">
					{ __(
						'Changes that agents propose wait here until you apply or reject them.',
						'leitvia-studio'
					) }
				</Intro>
			) : (
				<p>
					{ __(
						'The changes of one recipe run. Open a step to roll it back.',
						'leitvia-studio'
					) }{ ' ' }
					<a href={ screenUrl( 'leitvia-studio-inbox' ) }>
						{ __( 'Show all changes', 'leitvia-studio' ) }
					</a>
				</p>
			) }
			<DataViews
				data={ data }
				fields={ narrow ? LIST_FIELDS : FIELDS }
				view={ shown }
				onChangeView={ ( next ) =>
					setView(
						narrow
							? { ...next, type: view.type, fields: view.fields }
							: next
					)
				}
				actions={ actions }
				getItemId={ ( item ) => String( item.id ) }
				isLoading={ null === items }
				paginationInfo={ paginationInfo }
				defaultLayouts={ { table: {}, list: {} } }
				searchLabel={ __( 'Search changes', 'leitvia-studio' ) }
				empty={
					'' !== RUN ? (
						<p>
							{ __(
								'This run has no open or applied steps.',
								'leitvia-studio'
							) }{ ' ' }
							<a href={ screenUrl( 'leitvia-studio-inbox' ) }>
								{ __( 'Show all changes', 'leitvia-studio' ) }
							</a>
						</p>
					) : (
						<p>
							{ __(
								'No changes to review. Agents put a change here when the autonomy settings leave the decision to you.',
								'leitvia-studio'
							) }{ ' ' }
							{ CAN_MANAGE && (
								<a
									href={ screenUrl(
										'leitvia-studio-agents'
									) }
								>
									{ __(
										'Connect an agent',
										'leitvia-studio'
									) }
								</a>
							) }
						</p>
					)
				}
			/>
		</div>
	);
}
