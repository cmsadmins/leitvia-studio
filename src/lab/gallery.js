// Lab gallery: every theme pattern and every own wp_block pattern, as a grid of previews or as a table, with pattern
// export and import and the one-time build of the usage index.
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { useEffect, useMemo, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs, cleanForSlug } from '@wordpress/url';
import { speak } from '@wordpress/a11y';
import { DataViews } from '@wordpress/dataviews/wp';
import {
	Button,
	CheckboxControl,
	Flex,
	Modal,
	Notice,
	Spinner,
	VisuallyHidden,
} from '@wordpress/components';
import PreviewFrame from './preview-frame';
import { STATUSES, labUrl, settings, statusLabel } from './common';
import { notify } from '../admin/notify';
import Intro from '../admin/intro';
import ConfirmDialog from '../admin/confirm-dialog';
import More from '../admin/more';
import Loading from '../admin/loading';
import { RelativeTime, formatDate } from '../admin/common';
import StatusBadge from '../admin/status-badge';
import { countIssues, isOutdated } from './checks-panel';
import './style.scss';

// v3: views of v2 had no "Used on" and "Approval" fields; v2: views of v1 had no sort and no "Updated" field.
const STORAGE_KEY = `leitvia-studio-lab-view-${ settings.userId }-v3`;

// Own statuses an approval in the Lab moves to approved (Approval::FROM in includes/lab/class-approval.php).
const APPROVE_FROM = [ 'draft', 'review' ];

// Pages the confirmation names before it counts the rest.
const PAGES_NAMED = 10;

// Own patterns a person approves here: drafts and patterns in review, with the stamp the server checks.
const isApprovable = ( item ) =>
	'user' === item.source &&
	!! item.stamp &&
	APPROVE_FROM.includes( item.status );

const titleOf = ( item ) => item.title || item.ref;

// Own patterns, which a person may choose for an approval or for one of LIFECYCLE.
const isOwn = ( item ) => 'user' === item.source;

// What POST /patterns/status does with chosen patterns (Lifecycle::ACTIONS in includes/lab/class-lifecycle.php), and
// which of them the trash offers.
const LIFECYCLE = {
	draft: {
		trash: false,
		button: __( 'Back to draft', 'leitvia-studio' ),
		title: ( n ) =>
			sprintf(
				/* translators: %d: number of patterns. */
				_n(
					'Set %d pattern back to draft?',
					'Set %d patterns back to draft?',
					n,
					'leitvia-studio'
				),
				n
			),
		text: __(
			'Pages keep their copies and look as before. The patterns leave the inserter, and new pages cannot use them until you approve them again.',
			'leitvia-studio'
		),
		done: ( n ) =>
			sprintf(
				/* translators: %d: number of patterns. */
				_n(
					'%d pattern is a draft again.',
					'%d patterns are drafts again.',
					n,
					'leitvia-studio'
				),
				n
			),
	},
	trash: {
		trash: false,
		button: __( 'Move to trash', 'leitvia-studio' ),
		title: ( n ) =>
			sprintf(
				/* translators: %d: number of patterns. */
				_n(
					'Move %d pattern to the trash?',
					'Move %d patterns to the trash?',
					n,
					'leitvia-studio'
				),
				n
			),
		text: __(
			'Patterns that pages use stay where they are: deprecate them with a replacement instead. You can restore patterns from the trash.',
			'leitvia-studio'
		),
		done: ( n ) =>
			sprintf(
				/* translators: %d: number of patterns. */
				_n(
					'%d pattern moved to the trash.',
					'%d patterns moved to the trash.',
					n,
					'leitvia-studio'
				),
				n
			),
	},
	restore: {
		trash: true,
		button: __( 'Restore', 'leitvia-studio' ),
		title: ( n ) =>
			sprintf(
				/* translators: %d: number of patterns. */
				_n(
					'Restore %d pattern?',
					'Restore %d patterns?',
					n,
					'leitvia-studio'
				),
				n
			),
		text: __(
			'The patterns come back with the status they had.',
			'leitvia-studio'
		),
		done: ( n ) =>
			sprintf(
				/* translators: %d: number of patterns. */
				_n(
					'%d pattern restored.',
					'%d patterns restored.',
					n,
					'leitvia-studio'
				),
				n
			),
	},
	delete: {
		trash: true,
		button: __( 'Delete for good', 'leitvia-studio' ),
		title: ( n ) =>
			sprintf(
				/* translators: %d: number of patterns. */
				_n(
					'Delete %d pattern for good?',
					'Delete %d patterns for good?',
					n,
					'leitvia-studio'
				),
				n
			),
		text: __(
			'This cannot be undone. Their variants go with them.',
			'leitvia-studio'
		),
		done: ( n ) =>
			sprintf(
				/* translators: %d: number of patterns. */
				_n(
					'%d pattern deleted.',
					'%d patterns deleted.',
					n,
					'leitvia-studio'
				),
				n
			),
	},
};

// Patterns added within this many days carry the label "New".
const NEW_DAYS = 30;

const isNew = ( item ) =>
	!! item.added &&
	Date.now() - new Date( item.added ).getTime() < NEW_DAYS * 86400000;

// Tint of each pattern status in a StatusBadge; the word says the status.
const STATUS_INTENTS = {
	draft: 'default',
	review: 'info',
	approved: 'success',
	deprecated: 'warning',
};

const renderStatus =
	( key ) =>
	( { item } ) => (
		<StatusBadge intent={ STATUS_INTENTS[ item[ key ] ] ?? 'default' }>
			{ statusLabel( item[ key ], item[ `${ key }_label` ] ) }
		</StatusBadge>
	);

const DEFAULT_LAYOUTS = {
	grid: {
		mediaField: 'preview',
		fields: [
			'effective_status',
			'source',
			'modified',
			'used_on',
			'approval',
		],
		layout: { badgeFields: [ 'effective_status' ], aspectRatio: '4/3' },
	},
	table: {
		mediaField: undefined,
		fields: [
			'source',
			'status',
			'effective_status',
			'modified',
			'version',
			'categories',
			'variant_count',
			'checks',
			'used_on',
			'approval',
		],
		layout: {},
	},
};

const DEFAULT_VIEW = {
	type: 'grid',
	search: '',
	filters: [],
	page: 1,
	perPage: 20,
	sort: { field: 'modified', direction: 'desc' },
	titleField: 'title',
	...DEFAULT_LAYOUTS.grid,
};

function loadView() {
	try {
		const stored = JSON.parse( window.localStorage.getItem( STORAGE_KEY ) );
		return stored?.type ? { ...DEFAULT_VIEW, ...stored } : DEFAULT_VIEW;
	} catch {
		return DEFAULT_VIEW;
	}
}

// A link of the site audit opens the gallery filtered, for example ?status=draft,review&source=user.
function viewFromUrl( view ) {
	const params = new URLSearchParams( window.location.search );
	const status = params.get( 'status' );
	const source = params.get( 'source' );
	const search = params.get( 'search' );
	if ( ! status && ! source && null === search ) {
		return view;
	}
	return {
		...view,
		search: search ?? '',
		page: 1,
		filters: [
			...( status
				? [
						{
							field: 'status',
							operator: 'isAny',
							value: status.split( ',' ),
						},
					]
				: [] ),
			...( source
				? [ { field: 'source', operator: 'is', value: source } ]
				: [] ),
		],
	};
}

function saveView( view ) {
	try {
		window.localStorage.setItem( STORAGE_KEY, JSON.stringify( view ) );
	} catch {
		// Private windows and blocked storage only lose the remembered view.
	}
}

const FIELDS = [
	{
		id: 'title',
		label: __( 'Title', 'leitvia-studio' ),
		enableHiding: false,
		render: ( { item } ) => (
			<>
				<a href={ labUrl( item.ref ) }>{ item.title || item.ref }</a>
				{ item.same_title && (
					// Two patterns of the same title differ by their reference.
					<span className="leitvia-studio-gallery__ref">
						{ ' ' }
						{ item.ref }
					</span>
				) }
				{ isNew( item ) && (
					<>
						{ ' ' }
						<StatusBadge intent="info">
							{ __( 'New', 'leitvia-studio' ) }
						</StatusBadge>
					</>
				) }
			</>
		),
	},
	{
		id: 'modified',
		label: __( 'Updated', 'leitvia-studio' ),
		type: 'date',
		filterBy: false,
		render: ( { item } ) => <RelativeTime value={ item.modified } />,
	},
	{
		id: 'preview',
		label: __( 'Preview', 'leitvia-studio' ),
		enableSorting: false,
		render: ( { item } ) => (
			<PreviewFrame
				patternRef={ item.ref }
				width={ 1280 }
				title={ sprintf(
					/* translators: %s: pattern title. */
					__( 'Preview of %s', 'leitvia-studio' ),
					item.title
				) }
				decorative
			/>
		),
	},
	{
		id: 'source',
		label: __( 'Source', 'leitvia-studio' ),
		getValue: ( { item } ) =>
			'addon' === item.source
				? `addon:${ item.addon ?? '' }`
				: item.source,
		elements: [
			{ value: 'theme', label: __( 'Theme', 'leitvia-studio' ) },
			// Studio and add-ons with patterns, from the server; the rest of the plugins below.
			...( settings.patternSources ?? [] ),
			{
				value: 'addon:',
				label: __( 'Other plugins and core', 'leitvia-studio' ),
			},
			{ value: 'user', label: __( 'My patterns', 'leitvia-studio' ) },
		],
		filterBy: { operators: [ 'is' ] },
		enableSorting: false,
	},
	{
		id: 'status',
		label: __( 'Status', 'leitvia-studio' ),
		elements: STATUSES,
		filterBy: { operators: [ 'isAny' ] },
		enableSorting: false,
		render: renderStatus( 'status' ),
	},
	{
		id: 'effective_status',
		label: __( 'Effective status', 'leitvia-studio' ),
		elements: STATUSES,
		filterBy: false,
		enableSorting: false,
		render: renderStatus( 'effective_status' ),
	},
	{
		// Filter only: the server tells used from unused patterns with the usage index.
		id: 'used',
		label: __( 'Usage', 'leitvia-studio' ),
		getValue: ( { item } ) => ( item.used_on?.length ? 'used' : 'unused' ),
		elements: [
			{ value: 'used', label: __( 'Used', 'leitvia-studio' ) },
			{ value: 'unused', label: __( 'Unused', 'leitvia-studio' ) },
		],
		filterBy: { operators: [ 'is' ] },
		enableSorting: false,
	},
	{
		id: 'version',
		label: __( 'Version', 'leitvia-studio' ),
		enableSorting: false,
	},
	{
		id: 'categories',
		label: __( 'Categories', 'leitvia-studio' ),
		enableSorting: false,
		render: ( { item } ) => item.categories.join( ', ' ),
	},
	{
		id: 'variant_count',
		label: __( 'Variants', 'leitvia-studio' ),
		type: 'integer',
		enableSorting: false,
	},
	{
		id: 'checks',
		label: __( 'Checks', 'leitvia-studio' ),
		enableSorting: false,
		// Last accessibility check of the Lab (see checks-panel.js) and the token lint, one line each.
		render: ( { item } ) => {
			const axe = item.checks?.axe;
			let accessibility = __( 'Not checked', 'leitvia-studio' );
			if ( axe && item.checks.axe_checked_at ) {
				const count = countIssues( axe );
				accessibility = sprintf(
					/* translators: 1: check result such as No issues, 2: date of the check. */
					__( '%1$s (%2$s)', 'leitvia-studio' ),
					count
						? sprintf(
								/* translators: %d: number of accessibility issues. */
								_n(
									'%d issue',
									'%d issues',
									count,
									'leitvia-studio'
								),
								count
							)
						: __( 'No issues', 'leitvia-studio' ),
					formatDate( item.checks.axe_checked_at )
				);
				if ( isOutdated( item ) ) {
					accessibility = sprintf(
						/* translators: %s: result of the last check. */
						__( 'Outdated: %s', 'leitvia-studio' ),
						accessibility
					);
				}
			}
			const tokens = item.checks?.tokens?.count;
			let tokenText = __( 'Tokens not checked', 'leitvia-studio' );
			if ( undefined !== tokens ) {
				tokenText = tokens
					? sprintf(
							/* translators: %d: number of token findings. */
							_n(
								'%d token finding',
								'%d token findings',
								tokens,
								'leitvia-studio'
							),
							tokens
						)
					: __( 'No token findings', 'leitvia-studio' );
			}
			return (
				<>
					{ accessibility }
					<br />
					{ tokenText }
				</>
			);
		},
	},
];

// Posts that use a pattern, the first three linked at the section of the pattern.
function UsedOn( { pages } ) {
	if ( ! pages.length ) {
		return __( 'Not used on any page', 'leitvia-studio' );
	}
	const shown = pages.slice( 0, 3 );
	const rest = pages.length - shown.length;
	return (
		<span className="leitvia-studio-gallery__used-on">
			{ shown.map( ( page, index ) => (
				<span key={ page.id }>
					{ index > 0 && ', ' }
					<a href={ page.url }>
						{ page.title || __( '(no title)', 'leitvia-studio' ) }
					</a>
				</span>
			) ) }
			{ rest > 0 &&
				' ' +
					sprintf(
						/* translators: %d: number of further pages. */
						_n(
							'and %d more',
							'and %d more',
							rest,
							'leitvia-studio'
						),
						rest
					) }
		</span>
	);
}

const ACTIONS = [
	{
		id: 'open',
		label: _x( 'Open', 'verb: opens the pattern', 'leitvia-studio' ),
		isPrimary: true,
		callback: ( [ item ] ) => window.location.assign( labUrl( item.ref ) ),
	},
	{
		id: 'edit',
		label: __( 'Edit in editor', 'leitvia-studio' ),
		isEligible: ( item ) => 'user' === item.source && !! item.edit_url,
		callback: ( [ item ] ) => window.location.assign( item.edit_url ),
	},
	{
		id: 'export',
		label: __( 'Export', 'leitvia-studio' ),
		isEligible: ( item ) => 'user' === item.source,
		callback: ( [ item ] ) => exportPattern( item ),
	},
];

/**
 * Downloads the export file of a wp_block pattern, named like the files core exports.
 *
 * @param {Object} item Lab item.
 */
async function exportPattern( item ) {
	try {
		const data = await apiFetch( {
			path: `/leitvia-studio/v1/patterns/${ item.ref.slice( 6 ) }/export`,
		} );
		const url = URL.createObjectURL(
			new Blob( [ JSON.stringify( data, null, 2 ) ], {
				type: 'application/json',
			} )
		);
		const link = document.createElement( 'a' );
		link.href = url;
		link.download = `${ cleanForSlug( item.title ) || 'pattern' }.json`;
		link.click();
		// Revoked after the download has started; some browsers read the URL asynchronously.
		setTimeout( () => URL.revokeObjectURL( url ), 1000 );
	} catch ( error ) {
		notify(
			'error',
			error.message ??
				__( 'The pattern could not be exported.', 'leitvia-studio' )
		);
	}
}

function ImportDialog( { onClose, onImported } ) {
	const [ files, setFiles ] = useState( [] );
	const [ errors, setErrors ] = useState( [] );
	const [ isBusy, setIsBusy ] = useState( false );

	const submit = async ( event ) => {
		event.preventDefault();
		setIsBusy( true );
		const failed = [];
		let count = 0;
		for ( const file of files ) {
			try {
				const result = await apiFetch( {
					path: '/leitvia-studio/v1/patterns/import',
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: await file.text(),
				} );
				count++;
				if ( result.failed_variants ) {
					failed.push(
						sprintf(
							/* translators: 1: file name, 2: number of variants. */
							_n(
								'%1$s: the pattern was imported, but %2$d variant could not be saved.',
								'%1$s: the pattern was imported, but %2$d variants could not be saved.',
								result.failed_variants,
								'leitvia-studio'
							),
							file.name,
							result.failed_variants
						)
					);
				}
			} catch ( error ) {
				failed.push(
					sprintf(
						/* translators: 1: file name, 2: error message. */
						__( '%1$s: %2$s', 'leitvia-studio' ),
						file.name,
						error.message ??
							__(
								'The file could not be imported.',
								'leitvia-studio'
							)
					)
				);
			}
		}
		setIsBusy( false );
		if ( count ) {
			notify(
				'success',
				sprintf(
					/* translators: %d: number of imported patterns. */
					_n(
						'%d pattern imported.',
						'%d patterns imported.',
						count,
						'leitvia-studio'
					),
					count
				)
			);
			onImported();
		}
		setErrors( failed );
		if ( failed.length ) {
			speak( failed.join( ' ' ), 'assertive' );
		} else {
			onClose();
		}
	};

	return (
		<Modal
			title={ __( 'Import patterns', 'leitvia-studio' ) }
			onRequestClose={ onClose }
		>
			<form onSubmit={ submit }>
				<Flex
					direction="column"
					justify="flex-start"
					gap={ 4 }
					align="stretch"
				>
					<p>
						{ sprintf(
							/* translators: %s: product name. */
							__(
								'Choose pattern files exported from WordPress or %s, JSON of at most 1 MB each. Approved patterns arrive in review, because their origin is not checked.',
								'leitvia-studio'
							),
							settings.brand ?? 'Leitvia Studio'
						) }
					</p>
					{ !! errors.length && (
						<Notice status="error" isDismissible={ false }>
							<ul>
								{ errors.map( ( error ) => (
									<li key={ error }>{ error }</li>
								) ) }
							</ul>
						</Notice>
					) }
					<div>
						<label
							className="leitvia-studio-import__label"
							htmlFor="leitvia-studio-import-files"
						>
							{ __( 'Pattern files', 'leitvia-studio' ) }
						</label>
						<input
							id="leitvia-studio-import-files"
							type="file"
							accept=".json,application/json"
							multiple
							onChange={ ( event ) =>
								setFiles( Array.from( event.target.files ) )
							}
						/>
					</div>
					<Flex justify="flex-end">
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ onClose }
						>
							{ __( 'Cancel', 'leitvia-studio' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="primary"
							type="submit"
							isBusy={ isBusy }
							disabled={ ! files.length || isBusy }
							accessibleWhenDisabled
						>
							{ __( 'Import', 'leitvia-studio' ) }
						</Button>
					</Flex>
				</Flex>
			</form>
		</Modal>
	);
}

// The usage index starts empty; the button indexes every post once, in batches, until the server reports done.
function UsageIndexNotice() {
	const [ state, setState ] = useState(
		settings.usageIndex ? 'done' : 'incomplete'
	);
	if ( 'done' === state ) {
		return null;
	}
	const build = async () => {
		setState( 'building' );
		speak( __( 'Building the usage index.', 'leitvia-studio' ) );
		try {
			let batch = { done: false, next: 0 };
			while ( ! batch.done ) {
				batch = await apiFetch( {
					path: '/leitvia-studio/v1/usage/reindex',
					method: 'POST',
					data: { after: batch.next },
				} );
			}
			setState( 'done' );
			notify( 'success', __( 'Usage index built.', 'leitvia-studio' ) );
		} catch ( error ) {
			setState( 'incomplete' );
			notify(
				'error',
				error.message ??
					__(
						'The usage index could not be built.',
						'leitvia-studio'
					)
			);
		}
	};
	const message = __(
		'Usage index is incomplete: Studio does not know yet which posts and pages use each pattern.',
		'leitvia-studio'
	);
	// Notice turns children that are no string into text with renderToString, which runs the hooks of Flex, Button
	// and Spinner inside its own render; the spinner of the build then changes their number and React stops the
	// screen. The message as string avoids that.
	return (
		<Notice
			status="warning"
			isDismissible={ false }
			spokenMessage={ message }
		>
			<Flex justify="flex-start" wrap>
				<span>{ message }</span>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={ build }
					isBusy={ 'building' === state }
					disabled={ 'building' === state }
					accessibleWhenDisabled
				>
					{ __( 'Build index', 'leitvia-studio' ) }
				</Button>
				{ 'building' === state && <Spinner /> }
			</Flex>
		</Notice>
	);
}

/**
 * The pages that use the chosen patterns, the first PAGES_NAMED by title.
 *
 * @param {Object}        props
 * @param {Array<Object>} props.items Chosen Lab items.
 */
function PagesOf( { items } ) {
	const pages = [
		...new Map(
			items
				.flatMap( ( item ) => item.used_on ?? [] )
				.map( ( page ) => [ page.id, page ] )
		).values(),
	];
	const rest = pages.length - PAGES_NAMED;
	return (
		<>
			<p>
				{ pages.length
					? sprintf(
							/* translators: %d: number of pages. */
							_n(
								'Used on %d page:',
								'Used on %d pages:',
								pages.length,
								'leitvia-studio'
							),
							pages.length
						)
					: __(
							'None of them is used on a page yet.',
							'leitvia-studio'
						) }
			</p>
			{ pages.length > 0 && (
				<ul className="leitvia-studio-usage">
					{ pages.slice( 0, PAGES_NAMED ).map( ( page ) => (
						<li key={ page.id }>
							{ page.title ||
								__( '(no title)', 'leitvia-studio' ) }
						</li>
					) ) }
					{ rest > 0 && (
						<li>
							{ sprintf(
								/* translators: %d: number of further pages. */
								_n(
									'and %d more',
									'and %d more',
									rest,
									'leitvia-studio'
								),
								rest
							) }
						</li>
					) }
				</ul>
			) }
		</>
	);
}

/**
 * Confirmation of one of LIFECYCLE for the chosen patterns: how many, the pages that use them and what happens.
 *
 * @param {Object}        props
 * @param {string}        props.action    Key of LIFECYCLE.
 * @param {Array<Object>} props.items     Chosen Lab items.
 * @param {boolean}       props.isBusy    The request runs.
 * @param {() => void}    props.onConfirm Applies the action.
 * @param {() => void}    props.onCancel  Closes the dialog.
 */
function LifecycleDialog( { action, items, isBusy, onConfirm, onCancel } ) {
	const step = LIFECYCLE[ action ];
	return (
		<ConfirmDialog
			title={ step.title( items.length ) }
			confirmLabel={ step.button }
			isDestructive={ 'delete' === action || 'trash' === action }
			onConfirm={ onConfirm }
			onCancel={ onCancel }
			isBusy={ isBusy }
		>
			<PagesOf items={ items } />
			<p>{ step.text }</p>
			<More summary={ __( 'Chosen patterns', 'leitvia-studio' ) }>
				<ul className="leitvia-studio-usage">
					{ items.map( ( item ) => (
						<li key={ item.ref }>{ titleOf( item ) }</li>
					) ) }
				</ul>
			</More>
		</ConfirmDialog>
	);
}

/**
 * Confirmation of an approval of several patterns: how many, the pages that use them and what an approval does not do.
 *
 * @param {Object}        props
 * @param {Array<Object>} props.items     Chosen Lab items.
 * @param {boolean}       props.isBusy    The approval runs.
 * @param {() => void}    props.onConfirm Approves.
 * @param {() => void}    props.onCancel  Closes the dialog.
 */
function ApproveDialog( { items, isBusy, onConfirm, onCancel } ) {
	return (
		<ConfirmDialog
			title={ sprintf(
				/* translators: %d: number of patterns. */
				_n(
					'Approve %d pattern?',
					'Approve %d patterns?',
					items.length,
					'leitvia-studio'
				),
				items.length
			) }
			confirmLabel={ sprintf(
				/* translators: %d: number of patterns. */
				_n(
					'Approve %d pattern',
					'Approve %d patterns',
					items.length,
					'leitvia-studio'
				),
				items.length
			) }
			onConfirm={ onConfirm }
			onCancel={ onCancel }
			isBusy={ isBusy }
		>
			<PagesOf items={ items } />
			<p>
				{ __(
					'Approved patterns are ready for pages and agents may use them. The approval publishes no page and does not make the site public; the pages stay as they are.',
					'leitvia-studio'
				) }
			</p>
			<More summary={ __( 'Chosen patterns', 'leitvia-studio' ) }>
				<ul className="leitvia-studio-usage">
					{ items.map( ( item ) => (
						<li key={ item.ref }>{ titleOf( item ) }</li>
					) ) }
				</ul>
			</More>
		</ConfirmDialog>
	);
}

export default function Gallery() {
	const [ view, setView ] = useState( () => viewFromUrl( loadView() ) );
	const [ data, setData ] = useState( {
		items: [],
		totalItems: 0,
		totalPages: 0,
	} );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ isImporting, setIsImporting ] = useState( false );
	const [ reload, setReload ] = useState( 0 );
	// Chosen patterns by reference, across pages and filters, with the stamp each had when it was chosen.
	const [ selected, setSelected ] = useState( {} );
	const [ isConfirming, setIsConfirming ] = useState( false );
	// The trash of own patterns instead of the list, and the action of LIFECYCLE waiting for its confirmation.
	const [ trash, setTrash ] = useState( false );
	const [ asking, setAsking ] = useState( '' );
	const [ isApproving, setIsApproving ] = useState( false );
	const [ isCollecting, setIsCollecting ] = useState( false );
	// Patterns that changed since they were chosen, and those that failed, from the last approval.
	const [ changed, setChanged ] = useState( [] );
	const [ failed, setFailed ] = useState( [] );
	const count = Object.keys( selected ).length;

	const query = useMemo( () => {
		const filter = ( field ) =>
			view.filters?.find(
				( item ) => item.field === field && item.value?.length !== 0
			)?.value;
		return {
			search: view.search || undefined,
			status: filter( 'status' ),
			source: filter( 'source' ),
			used: filter( 'used' ),
			trash: trash || undefined,
			orderby: 'title' === view.sort?.field ? 'title' : 'modified',
			order: 'asc' === view.sort?.direction ? 'asc' : 'desc',
			page: view.page,
			per_page: view.perPage,
		};
	}, [ view, trash ] );

	useEffect( () => {
		let current = true;
		setIsLoading( true );
		apiFetch( {
			path: addQueryArgs( '/leitvia-studio/v1/patterns', query ),
			parse: false,
		} )
			.then( async ( response ) => {
				const items = await response.json();
				if ( current ) {
					setData( {
						items,
						totalItems: Number(
							response.headers.get( 'X-WP-Total' )
						),
						totalPages: Number(
							response.headers.get( 'X-WP-TotalPages' )
						),
					} );
				}
			} )
			.catch(
				( error ) =>
					current &&
					notify(
						'error',
						error.message ??
							__(
								'The patterns could not be loaded.',
								'leitvia-studio'
							)
					)
			)
			.finally( () => current && setIsLoading( false ) );
		return () => {
			current = false;
		};
	}, [ query, reload ] );

	const onChangeView = ( next ) => {
		setView( next );
		saveView( next );
	};

	const choose = ( items, chosen ) =>
		setSelected( ( current ) => {
			const next = { ...current };
			items.forEach( ( item ) => {
				if ( chosen ) {
					next[ item.ref ] = item;
				} else {
					delete next[ item.ref ];
				}
			} );
			return next;
		} );

	const announceCount = ( total ) =>
		speak(
			sprintf(
				/* translators: %d: number of chosen patterns. */
				_n(
					'%d pattern chosen.',
					'%d patterns chosen.',
					total,
					'leitvia-studio'
				),
				total
			)
		);

	// Every draft and pattern in review the filters find, on all pages of the list.
	const chooseFiltered = async () => {
		const statuses = (
			query.status?.length ? query.status : APPROVE_FROM
		).filter( ( status ) => APPROVE_FROM.includes( status ) );
		setIsCollecting( true );
		try {
			const found = [];
			for (
				let page = 1, pages = 1;
				statuses.length && page <= pages;
				page++
			) {
				const response = await apiFetch( {
					path: addQueryArgs( '/leitvia-studio/v1/patterns', {
						...query,
						status: statuses,
						page,
						per_page: 100,
					} ),
					parse: false,
				} );
				found.push( ...( await response.json() ) );
				pages = Number( response.headers.get( 'X-WP-TotalPages' ) );
			}
			const items = found.filter( isApprovable );
			if ( ! items.length ) {
				notify(
					'warning',
					__(
						'The filters find no drafts or patterns in review of your own.',
						'leitvia-studio'
					)
				);
				return;
			}
			choose( items, true );
			announceCount(
				new Set( [
					...Object.keys( selected ),
					...items.map( ( item ) => item.ref ),
				] ).size
			);
		} catch ( error ) {
			notify(
				'error',
				error.message ??
					__( 'The patterns could not be loaded.', 'leitvia-studio' )
			);
		} finally {
			setIsCollecting( false );
		}
	};

	/**
	 * Approves exactly the given patterns and updates them in the list, so filters, page and scroll position stay.
	 *
	 * @param {Array<Object>} items Lab items with ref and stamp.
	 * @return {Promise<void>}
	 */
	const approve = async ( items ) => {
		setIsApproving( true );
		try {
			const answer = await apiFetch( {
				path: '/leitvia-studio/v1/patterns/approve',
				method: 'POST',
				data: {
					items: items.map( ( { ref, stamp } ) => ( {
						ref,
						stamp,
					} ) ),
				},
			} );
			const fresh = new Map(
				answer.items.map( ( item ) => [ item.ref, item ] )
			);
			setData( ( current ) => ( {
				...current,
				items: current.items.map( ( item ) =>
					fresh.has( item.ref )
						? { ...item, ...fresh.get( item.ref ) }
						: item
				),
			} ) );
			const byRef = new Map(
				items.map( ( item ) => [ item.ref, item ] )
			);
			choose(
				[ ...answer.approved, ...answer.changed ].map(
					( ref ) => byRef.get( ref ) ?? { ref }
				),
				false
			);
			setChanged(
				answer.changed.map(
					( ref ) => fresh.get( ref ) ?? byRef.get( ref ) ?? { ref }
				)
			);
			setFailed(
				answer.failed.map( ( entry ) => ( {
					...entry,
					title: titleOf( byRef.get( entry.ref ) ?? entry ),
				} ) )
			);
			const parts = [
				sprintf(
					/* translators: %d: number of patterns. */
					_n(
						'%d pattern approved.',
						'%d patterns approved.',
						answer.approved.length,
						'leitvia-studio'
					),
					answer.approved.length
				),
			];
			if ( answer.changed.length ) {
				parts.push(
					sprintf(
						/* translators: %d: number of patterns. */
						_n(
							'%d pattern changed since you chose it and stays as it is; check it again.',
							'%d patterns changed since you chose them and stay as they are; check them again.',
							answer.changed.length,
							'leitvia-studio'
						),
						answer.changed.length
					)
				);
			}
			if ( answer.failed.length ) {
				parts.push(
					sprintf(
						/* translators: %d: number of patterns. */
						_n(
							'%d pattern could not be approved.',
							'%d patterns could not be approved.',
							answer.failed.length,
							'leitvia-studio'
						),
						answer.failed.length
					)
				);
			}
			notify(
				answer.changed.length || answer.failed.length
					? 'warning'
					: 'success',
				parts.join( ' ' )
			);
			setIsConfirming( false );
		} catch ( error ) {
			notify(
				'error',
				error.message ??
					__(
						'The patterns could not be approved.',
						'leitvia-studio'
					)
			);
		} finally {
			setIsApproving( false );
		}
	};

	/**
	 * Applies one of LIFECYCLE to the chosen patterns. Patterns that leave the list (trash, restore, delete) go from it,
	 * the others take their current state.
	 *
	 * @param {string}        action Key of LIFECYCLE.
	 * @param {Array<Object>} items  Chosen Lab items.
	 * @return {Promise<void>}
	 */
	const lifecycle = async ( action, items ) => {
		setIsApproving( true );
		try {
			const answer = await apiFetch( {
				path: '/leitvia-studio/v1/patterns/status',
				method: 'POST',
				data: { action, refs: items.map( ( { ref } ) => ref ) },
			} );
			const fresh = new Map(
				answer.items.map( ( item ) => [ item.ref, item ] )
			);
			const gone = new Set( 'draft' === action ? [] : answer.done );
			setData( ( current ) => ( {
				...current,
				totalItems: current.totalItems - gone.size,
				items: current.items
					.filter( ( item ) => ! gone.has( item.ref ) )
					.map( ( item ) =>
						fresh.has( item.ref )
							? { ...item, ...fresh.get( item.ref ) }
							: item
					),
			} ) );
			const byRef = new Map(
				items.map( ( item ) => [ item.ref, item ] )
			);
			choose(
				answer.done.map( ( ref ) => byRef.get( ref ) ?? { ref } ),
				false
			);
			setChanged( [] );
			setFailed(
				answer.failed.map( ( entry ) => ( {
					...entry,
					title: titleOf( byRef.get( entry.ref ) ?? entry ),
				} ) )
			);
			const parts = [ LIFECYCLE[ action ].done( answer.done.length ) ];
			if ( answer.failed.length ) {
				parts.push(
					sprintf(
						/* translators: %d: number of patterns. */
						_n(
							'%d pattern stays as it is.',
							'%d patterns stay as they are.',
							answer.failed.length,
							'leitvia-studio'
						),
						answer.failed.length
					)
				);
			}
			notify(
				answer.failed.length ? 'warning' : 'success',
				parts.join( ' ' )
			);
			setAsking( '' );
		} catch ( error ) {
			notify(
				'error',
				error.message ??
					__( 'The patterns could not be changed.', 'leitvia-studio' )
			);
		} finally {
			setIsApproving( false );
		}
	};

	// The button of a card disappears with its approval; the focus moves to the title of the card, without scrolling.
	const approveOne = async ( item ) => {
		await approve( [ item ] );
		document
			.querySelector(
				`.leitvia-studio-gallery a[href="${ window.CSS.escape(
					labUrl( item.ref )
				) }"]`
			)
			?.focus( { preventScroll: true } );
	};

	const fields = [
		...FIELDS,
		{
			id: 'used_on',
			label: __( 'Used on', 'leitvia-studio' ),
			enableSorting: false,
			filterBy: false,
			render: ( { item } ) => <UsedOn pages={ item.used_on ?? [] } />,
		},
		{
			id: 'approval',
			label: __( 'Approval', 'leitvia-studio' ),
			enableSorting: false,
			filterBy: false,
			render: ( { item } ) =>
				isOwn( item ) ? (
					<Flex
						className="leitvia-studio-gallery__approval"
						justify="flex-start"
						wrap
					>
						<CheckboxControl
							__nextHasNoMarginBottom
							label={
								<>
									{ __( 'Choose', 'leitvia-studio' ) }
									<VisuallyHidden>
										{ ' ' }
										{ titleOf( item ) }
									</VisuallyHidden>
								</>
							}
							checked={ !! selected[ item.ref ] }
							onChange={ ( chosen ) =>
								choose( [ item ], chosen )
							}
						/>
						{ isApprovable( item ) && ! trash && (
							<Button
								size="compact"
								variant="secondary"
								onClick={ () => approveOne( item ) }
								disabled={ isApproving }
								accessibleWhenDisabled
							>
								{ __( 'Approve', 'leitvia-studio' ) }
								<VisuallyHidden>
									{ ' ' }
									{ titleOf( item ) }
								</VisuallyHidden>
							</Button>
						) }
					</Flex>
				) : null,
		},
	];
	const onPage = data.items.filter( isOwn );
	const chosen = Object.values( selected );
	const approvable = chosen.filter( isApprovable );
	// The choice belongs to one list: switching between patterns and trash clears it.
	const showTrash = ( next ) => {
		setTrash( next );
		setSelected( {} );
		setFailed( [] );
		onChangeView( { ...view, page: 1 } );
	};

	return (
		<div className="leitvia-studio-gallery">
			<Intro screen="leitvia-studio">
				{ __(
					'Browse, check and approve the sections your pages are built from.',
					'leitvia-studio'
				) }
			</Intro>
			<Flex
				justify="flex-start"
				wrap
				className="leitvia-studio-gallery__header"
			>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={ () => setIsImporting( true ) }
				>
					{ __( 'Import patterns', 'leitvia-studio' ) }
				</Button>
				<p>
					{ __(
						'Export is available for My patterns only. Patterns of the theme and of plugins come with them.',
						'leitvia-studio'
					) }
				</p>
			</Flex>
			<UsageIndexNotice />
			{ isImporting && (
				<ImportDialog
					onClose={ () => setIsImporting( false ) }
					onImported={ () => setReload( reload + 1 ) }
				/>
			) }
			<Flex
				justify="flex-start"
				wrap
				className="leitvia-studio-gallery__header"
				role="group"
				aria-label={ __( 'Manage chosen patterns', 'leitvia-studio' ) }
			>
				<p>
					{ sprintf(
						/* translators: %d: number of chosen patterns. */
						_n(
							'%d pattern chosen',
							'%d patterns chosen',
							count,
							'leitvia-studio'
						),
						count
					) }
				</p>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={ () => {
						choose( onPage, true );
						announceCount(
							new Set( [
								...Object.keys( selected ),
								...onPage.map( ( item ) => item.ref ),
							] ).size
						);
					} }
					disabled={ ! onPage.length }
					accessibleWhenDisabled
				>
					{ __( 'Choose all on this page', 'leitvia-studio' ) }
				</Button>
				{ ! trash && (
					<Button
						__next40pxDefaultSize
						variant="secondary"
						onClick={ chooseFiltered }
						isBusy={ isCollecting }
						disabled={ isCollecting }
						accessibleWhenDisabled
					>
						{ __( 'Choose all filtered drafts', 'leitvia-studio' ) }
					</Button>
				) }
				<Button
					__next40pxDefaultSize
					variant="tertiary"
					onClick={ () => {
						setSelected( {} );
						announceCount( 0 );
					} }
					disabled={ ! count }
					accessibleWhenDisabled
				>
					{ __( 'Clear the choice', 'leitvia-studio' ) }
				</Button>
				{ ! trash && (
					<Button
						__next40pxDefaultSize
						variant="primary"
						onClick={ () => setIsConfirming( true ) }
						disabled={ ! approvable.length || isApproving }
						accessibleWhenDisabled
					>
						{ __( 'Approve chosen patterns', 'leitvia-studio' ) }
					</Button>
				) }
				{ Object.entries( LIFECYCLE )
					.filter( ( [ , step ] ) => step.trash === trash )
					.map( ( [ action, step ] ) => (
						<Button
							key={ action }
							__next40pxDefaultSize
							variant="secondary"
							isDestructive={ 'delete' === action }
							onClick={ () => setAsking( action ) }
							disabled={ ! count || isApproving }
							accessibleWhenDisabled
						>
							{ step.button }
						</Button>
					) ) }
				<Button
					__next40pxDefaultSize
					variant="tertiary"
					onClick={ () => showTrash( ! trash ) }
					isPressed={ trash }
				>
					{ trash
						? __( 'Back to the patterns', 'leitvia-studio' )
						: __( 'Show trash', 'leitvia-studio' ) }
				</Button>
			</Flex>
			{ !! asking && (
				<LifecycleDialog
					action={ asking }
					items={ chosen }
					isBusy={ isApproving }
					onConfirm={ () => lifecycle( asking, chosen ) }
					onCancel={ () => setAsking( '' ) }
				/>
			) }
			{ isConfirming && (
				<ApproveDialog
					items={ approvable }
					isBusy={ isApproving }
					onConfirm={ () => approve( approvable ) }
					onCancel={ () => setIsConfirming( false ) }
				/>
			) }
			{ !! changed.length && (
				<Notice
					status="warning"
					onRemove={ () => setChanged( [] ) }
					spokenMessage={ null }
				>
					<p>
						{ __(
							'These patterns changed since you chose them and were not approved. Open each one, check it again and approve it:',
							'leitvia-studio'
						) }
					</p>
					<ul className="leitvia-studio-usage">
						{ changed.map( ( item ) => (
							<li key={ item.ref }>
								<a href={ labUrl( item.ref ) }>
									{ titleOf( item ) }
								</a>
							</li>
						) ) }
					</ul>
				</Notice>
			) }
			{ !! failed.length && (
				<Notice
					status="error"
					onRemove={ () => setFailed( [] ) }
					spokenMessage={ null }
				>
					<ul className="leitvia-studio-usage">
						{ failed.map( ( entry ) => (
							<li key={ entry.ref }>
								{ sprintf(
									/* translators: 1: pattern title, 2: reason. */
									__( '%1$s: %2$s', 'leitvia-studio' ),
									entry.title,
									entry.message
								) }
							</li>
						) ) }
					</ul>
				</Notice>
			) }
			<DataViews
				data={ data.items }
				fields={ fields }
				view={ view }
				onChangeView={ onChangeView }
				actions={ ACTIONS }
				getItemId={ ( item ) => item.ref }
				isLoading={ isLoading }
				paginationInfo={ {
					totalItems: data.totalItems,
					totalPages: data.totalPages,
				} }
				defaultLayouts={ DEFAULT_LAYOUTS }
				searchLabel={ __( 'Search patterns', 'leitvia-studio' ) }
				// DataViews shows `empty` while the first page loads and its own spinner only after 400 ms.
				empty={
					isLoading ? (
						<Loading />
					) : (
						<p>
							{ __(
								'No patterns match. Clear the search and filters, or add patterns with "Import patterns".',
								'leitvia-studio'
							) }
						</p>
					)
				}
			/>
		</div>
	);
}
