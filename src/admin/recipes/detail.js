// Recipe panel and apply flow of the Recipes screen. The panel shows one recipe beside the grid: its picture, what it
// sets up, a link to its live demo and the Apply button. Applying asks first: "What to take over" ticks every part on a
// fresh site and only the content (building blocks, sample entries, pages) on a site in use, and the dialog names what
// the selection replaces (from a dry run). It runs the ability leitvia/apply-recipe through the Abilities API, the same
// path an agent takes; for a person the change package is applied at once (input settle), with the front page in it, so
// rolling it back in the Inbox restores the earlier one. The run ends in the dialog "Done": the site, the editor of its
// front page, what is new with View and Edit, the run in the Inbox and "Add more parts". A package applied in part
// (answer field partial) is listed with its errors. Steps and codes of add-ons are named by the filter
// leitvia_studio_recipe_step_labels (window.leitviaStudioAdmin.recipeLabels).
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import {
	Button,
	CheckboxControl,
	ExternalLink,
	Flex,
	Modal,
	Notice,
	Spinner,
} from '@wordpress/components';
import { errorText, screenUrl } from '../common';
import ConfirmDialog from '../confirm-dialog';
import { notify } from '../notify';
import { inboxUrl } from '../inbox/common';
import { recipeTitle, sourceLabel, statusLabel } from './common';

const RUN = '/wp-abilities/v1/abilities/leitvia/apply-recipe/run';

// Reading settings of a recipe (Recipes::READING); the other settings belong to the part options.
const READING = [ 'show_on_front', 'page_on_front', 'page_for_posts' ];

// What a person can take over from a recipe, in the parts of Recipes::PARTS. content: ticked on a site that is in use,
// so its design, header, footer, navigation and front page stay; a fresh site gets everything (fresh_site()).
const CHOICES = [
	{
		id: 'buildingBlocks',
		parts: [ 'buildingBlocks' ],
		label: __( 'Building blocks', 'leitvia-studio' ),
		content: true,
		has: ( plan ) =>
			plan.contentModel.length > 0 || plan.buildingBlocks.length > 0,
	},
	{
		id: 'samples',
		parts: [ 'samples' ],
		label: __( 'Sample entries', 'leitvia-studio' ),
		content: true,
		has: ( plan ) =>
			plan.contentModel.length > 0 || plan.buildingBlocks.length > 0,
	},
	{
		id: 'pages',
		parts: [ 'pages' ],
		label: __( 'Pages', 'leitvia-studio' ),
		content: true,
		has: ( plan ) => plan.pages.length > 0,
	},
	{
		id: 'design',
		parts: [ 'design' ],
		label: __( 'Design: colors and fonts', 'leitvia-studio' ),
		has: ( plan ) => !! ( plan.tokenSet || plan.variation ),
	},
	{
		id: 'frame',
		parts: [ 'header', 'footer' ],
		label: __( 'Header and footer', 'leitvia-studio' ),
		has: ( plan ) => Object.keys( plan.templateParts ?? {} ).length > 0,
	},
	{
		id: 'navigation',
		parts: [ 'navigation' ],
		label: __( 'Navigation', 'leitvia-studio' ),
		has: ( plan ) =>
			plan.navigation.length > 0 || plan.footerNavigation.length > 0,
	},
	{
		id: 'frontPage',
		parts: [ 'frontPage' ],
		label: __( 'Set as front page', 'leitvia-studio' ),
		has: ( plan ) => plan.settings.includes( 'show_on_front' ),
	},
	{
		id: 'options',
		parts: [ 'options' ],
		label: __( 'Comment and privacy settings', 'leitvia-studio' ),
		has: ( plan ) =>
			plan.settings.some( ( option ) => ! READING.includes( option ) ),
	},
];

/**
 * The choices a recipe offers, from its plan; none for a recipe without one.
 *
 * @param {Object} recipe Recipe of the list.
 * @return {Array<Object>} Choices.
 */
const offered = ( recipe ) =>
	recipe.plan
		? CHOICES.filter( ( choice ) => choice.has( recipe.plan ) )
		: [];

/**
 * Choices ticked at first: everything on a fresh site, else the content only.
 *
 * @param {Object} recipe Recipe of the list.
 * @return {Array<string>} IDs of the choices.
 */
export const defaultChoices = ( recipe ) =>
	offered( recipe )
		.filter(
			( choice ) =>
				window.leitviaStudioAdmin?.recipesFresh || choice.content
		)
		.map( ( choice ) => choice.id );

/**
 * The parts of a run for the ticked choices; a part the recipe offers no choice for follows the defaults. null for a
 * recipe without a plan, so the run takes everything.
 *
 * @param {Object}        recipe Recipe of the list.
 * @param {Array<string>} chosen IDs of the ticked choices.
 * @return {Array<string>|null} Parts.
 */
const partsOf = ( recipe, chosen ) => {
	if ( ! recipe.plan ) {
		return null;
	}
	const shown = offered( recipe ).map( ( choice ) => choice.id );
	const fresh = !! window.leitviaStudioAdmin?.recipesFresh;
	return CHOICES.filter( ( choice ) =>
		shown.includes( choice.id )
			? chosen.includes( choice.id )
			: fresh || choice.content
	).flatMap( ( choice ) => choice.parts );
};

const STEPS = {
	contentModel: __( 'Content model', 'leitvia-studio' ),
	tokenSet: __( 'Token set', 'leitvia-studio' ),
	variation: __( 'Style variation', 'leitvia-studio' ),
	templateParts: __( 'Header and footer', 'leitvia-studio' ),
	pages: __( 'Page', 'leitvia-studio' ),
	navigation: __( 'Navigation', 'leitvia-studio' ),
	reading: __( 'Reading settings', 'leitvia-studio' ),
	connect: __( 'Page setting', 'leitvia-studio' ),
	options: __( 'Setting', 'leitvia-studio' ),
	blockSettings: __( 'Site setting', 'leitvia-studio' ),
	blockEntries: __( 'Sample entry', 'leitvia-studio' ),
	defaults: __( 'WordPress sample content to the trash', 'leitvia-studio' ),
};

const STEP_STATUSES = {
	live: __( 'Live', 'leitvia-studio' ),
	draft: __( 'Draft', 'leitvia-studio' ),
	package: __( 'Waits in the Inbox', 'leitvia-studio' ),
	unchanged: __( 'Unchanged', 'leitvia-studio' ),
	exists: __( 'Kept as it is', 'leitvia-studio' ),
	waiting: __( 'Waiting', 'leitvia-studio' ),
	unavailable: __( 'Not available', 'leitvia-studio' ),
	rejected: __( 'Rejected', 'leitvia-studio' ),
	new: __( 'New', 'leitvia-studio' ),
	replace: __( 'Replaced', 'leitvia-studio' ),
};

const CODES = {
	parent_missing: __(
		'The parent page is not on the site yet.',
		'leitvia-studio'
	),
	page_missing: __( 'The page is not on the site yet.', 'leitvia-studio' ),
	ability_missing: __(
		'This step is not available on this site.',
		'leitvia-studio'
	),
	model_pending: __(
		'Waits until the content types are set up.',
		'leitvia-studio'
	),
	relation_pending: __( 'Waits for an entry it links to.', 'leitvia-studio' ),
	terms_pending: __(
		'Waits for its terms, which a person who may manage them adds.',
		'leitvia-studio'
	),
	building_block_missing: __(
		'The building block is not available on this site.',
		'leitvia-studio'
	),
};

// What a dry run reports as replaced, by part of the recipe.
const REPLACED = {
	design: __( 'Design: colors and fonts', 'leitvia-studio' ),
	header: __( 'Header', 'leitvia-studio' ),
	footer: __( 'Footer', 'leitvia-studio' ),
	navigation: __( 'Navigation', 'leitvia-studio' ),
	frontPage: __( 'Front page', 'leitvia-studio' ),
	options: __( 'Comment and privacy settings', 'leitvia-studio' ),
};

const ADDON_LABELS = window.leitviaStudioAdmin?.recipeLabels ?? {};

const stepLabel = ( name ) =>
	STEPS[ name ] ?? ADDON_LABELS.steps?.[ name ] ?? name;

const codeLabel = ( code ) =>
	CODES[ code ] ?? ADDON_LABELS.codes?.[ code ] ?? code;

const targetText = ( target ) =>
	Object.values( target ?? {} )
		.filter( ( value ) => 'string' === typeof value && value )
		.join( ', ' );

function Facts( { facts } ) {
	return (
		<dl className="leitvia-studio-facts">
			{ facts
				.filter( ( [ , value ] ) => value )
				.map( ( [ term, value ] ) => (
					<div key={ term }>
						<dt>{ term }</dt>
						<dd>{ value }</dd>
					</div>
				) ) }
		</dl>
	);
}

/**
 * What applying the recipe sets up: content types, design, header and footer, pages and navigation.
 *
 * @param {Object} props
 * @param {Object} props.recipe Recipe of the list.
 */
function Creates( { recipe } ) {
	const { plan } = recipe;
	if ( ! plan ) {
		return null;
	}
	const parts = plan.templateParts ?? {};
	const list = ( values ) => values.join( ', ' );
	return (
		<section aria-labelledby="leitvia-studio-recipes-creates">
			<h2 id="leitvia-studio-recipes-creates">
				{ __( 'What gets set up', 'leitvia-studio' ) }
			</h2>
			<Facts
				facts={ [
					[
						__( 'Pages', 'leitvia-studio' ),
						list( plan.pages.map( ( page ) => page.title ) ),
					],
					[
						__( 'Content types', 'leitvia-studio' ),
						list( plan.contentModel ),
					],
					[ __( 'Token set', 'leitvia-studio' ), plan.tokenSet ],
					[
						__( 'Style variation', 'leitvia-studio' ),
						plan.variation,
					],
					[ __( 'Header', 'leitvia-studio' ), parts.header ],
					[ __( 'Footer', 'leitvia-studio' ), parts.footer ],
					[
						__( 'Navigation', 'leitvia-studio' ),
						list( plan.navigation ),
					],
					[
						__( 'Settings', 'leitvia-studio' ),
						list( plan.settings ),
					],
				] }
			/>
			<p>
				{ __(
					'Pages that exist, and header, footer, navigation or style changed since a recipe wrote them, are kept.',
					'leitvia-studio'
				) }
				{ 'core' !== recipe.source &&
					' ' +
						__(
							'The add-on can add further steps, such as sample content and images.',
							'leitvia-studio'
						) }
			</p>
		</section>
	);
}

/**
 * Why the recipe cannot be applied and the way to change that (install the plugin, unlock it), if any.
 *
 * @param {Object} props
 * @param {Object} props.recipe Recipe of the list.
 */
export function Unavailable( { recipe } ) {
	if ( recipe.available ) {
		return null;
	}
	return (
		<Notice status="warning" isDismissible={ false }>
			{ recipe.reason }
			{ recipe.action && (
				<>
					{ ' ' }
					<a href={ recipe.action.url }>{ recipe.action.label }</a>
				</>
			) }
		</Notice>
	);
}

/**
 * One recipe in a panel beside the grid: picture, description, what it sets up, the live demo and Apply.
 *
 * @param {Object}     props
 * @param {Object}     props.recipe  Recipe of the list.
 * @param {() => void} props.onApply Starts the apply flow.
 * @param {() => void} props.onClose Closes the panel.
 */
export function RecipePanel( { recipe, onApply, onClose } ) {
	return (
		<Modal
			title={ recipeTitle( recipe ) }
			onRequestClose={ onClose }
			className="leitvia-studio-recipes__panel"
			overlayClassName="leitvia-studio-recipes__panel-overlay"
		>
			<Flex direction="column" gap={ 4 } align="stretch">
				{ recipe.image && (
					<img
						className="leitvia-studio-recipes__panel-image"
						src={ recipe.image }
						alt=""
						width="640"
						height="400"
					/>
				) }
				<p>{ recipe.description }</p>
				<Facts
					facts={ [
						[
							__( 'Source', 'leitvia-studio' ),
							sourceLabel( recipe ),
						],
						[
							__( 'Status', 'leitvia-studio' ),
							statusLabel( recipe ),
						],
					] }
				/>
				<Unavailable recipe={ recipe } />
				<Creates recipe={ recipe } />
				{ recipe.demo && (
					<p>
						<ExternalLink href={ recipe.demo }>
							{ __( 'View the live demo', 'leitvia-studio' ) }
						</ExternalLink>
					</p>
				) }
				<Flex justify="flex-end">
					<Button
						__next40pxDefaultSize
						variant="primary"
						disabled={ ! recipe.available }
						accessibleWhenDisabled
						onClick={ onApply }
					>
						{ __( 'Apply recipe', 'leitvia-studio' ) }
					</Button>
				</Flex>
			</Flex>
		</Modal>
	);
}

function Result( { result } ) {
	const applied = result.applied ?? [];
	// Steps that went live with a package of the run; what went live directly has no rollback.
	const undoable = result.steps.filter( ( step ) =>
		applied.includes( step.package )
	).length;
	return (
		<>
			{ result.created?.length > 0 && (
				<section aria-labelledby="leitvia-studio-recipes-created">
					<h2 id="leitvia-studio-recipes-created">
						{ __( 'New on your site', 'leitvia-studio' ) }
					</h2>
					<ul className="leitvia-studio-recipes__created">
						{ result.created.map( ( item ) => (
							<li key={ item.post }>
								{ item.title ||
									__(
										'(no title)',
										'leitvia-studio'
									) }{ ' ' }
								{ item.url && (
									<a href={ item.url }>
										{ __( 'View', 'leitvia-studio' ) }
									</a>
								) }{ ' ' }
								{ item.edit && (
									<a href={ item.edit }>
										{ __( 'Edit', 'leitvia-studio' ) }
									</a>
								) }
							</li>
						) ) }
					</ul>
				</section>
			) }
			{ undoable > 0 && (
				<p>
					{ sprintf(
						/* translators: %d: number of steps. */
						_n(
							'%d step of this run can be rolled back in the Inbox.',
							'%d steps of this run can be rolled back in the Inbox.',
							undoable,
							'leitvia-studio'
						),
						undoable
					) }{ ' ' }
					<a
						href={
							result.run
								? screenUrl( 'leitvia-studio-inbox', {
										run: result.run,
									} )
								: inboxUrl( applied.at( -1 ) )
						}
					>
						{ __( 'Open this run in the Inbox', 'leitvia-studio' ) }
					</a>
				</p>
			) }
			{ result.package > 0 && (
				<p>
					<a href={ inboxUrl( result.package ) }>
						{ __(
							'Review the changes in the Inbox',
							'leitvia-studio'
						) }
					</a>
				</p>
			) }
			{ result.partial?.map( ( { package: id, errors } ) => (
				<div key={ id }>
					<p>
						{ __(
							'Some changes could not be applied. They wait in the Inbox:',
							'leitvia-studio'
						) }{ ' ' }
						<a href={ inboxUrl( id ) }>
							{ __(
								'Review the rest in the Inbox',
								'leitvia-studio'
							) }
						</a>
					</p>
					<ul>
						{ errors.map( ( error, index ) => (
							<li key={ index }>
								{ error.message || codeLabel( error.code ) }
							</li>
						) ) }
					</ul>
				</div>
			) ) }
			<details>
				<summary>{ __( 'Steps', 'leitvia-studio' ) }</summary>
				<table className="widefat striped">
					<caption>{ __( 'Steps', 'leitvia-studio' ) }</caption>
					<thead>
						<tr>
							<th scope="col">
								{ __( 'Step', 'leitvia-studio' ) }
							</th>
							<th scope="col">
								{ __( 'Target', 'leitvia-studio' ) }
							</th>
							<th scope="col">
								{ __( 'Status', 'leitvia-studio' ) }
							</th>
							<th scope="col">
								{ __( 'Note', 'leitvia-studio' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ result.steps.map( ( step, index ) => (
							<tr key={ index }>
								<td>{ stepLabel( step.step ) }</td>
								<td>{ targetText( step.target ) }</td>
								<td>
									{ STEP_STATUSES[ step.status ] ??
										step.status }
								</td>
								<td>
									{ step.message || codeLabel( step.code ) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</details>
		</>
	);
}

/**
 * Sentence on a finished run: how many steps went live and how many wait in the change package of the Inbox.
 *
 * @param {Object} result Answer of leitvia/apply-recipe.
 * @return {string} Text.
 */
function summary( result ) {
	const count = ( statuses ) =>
		result.steps.filter( ( step ) => statuses.includes( step.status ) )
			.length;
	const live = count( [ 'live', 'draft' ] );
	const waiting = count( [ 'package' ] );
	const parts = [
		sprintf(
			/* translators: %d: number of steps. */
			_n(
				'Recipe applied: %d step written.',
				'Recipe applied: %d steps written.',
				live,
				'leitvia-studio'
			),
			live
		),
	];
	if ( waiting ) {
		parts.push(
			sprintf(
				/* translators: %d: number of steps. */
				_n(
					'%d step waits in the Inbox.',
					'%d steps wait in the Inbox.',
					waiting,
					'leitvia-studio'
				),
				waiting
			)
		);
	}
	return parts.join( ' ' );
}

/**
 * What applying the recipe replaces on this site, from its dry run: a list of parts, or that nothing is replaced.
 *
 * @param {Object}        props
 * @param {Object|null}   props.preview  Answer of the dry run, null while it loads.
 * @param {string}        props.error    Message when the dry run failed.
 * @param {Array<string>} props.replaces Parts the dry run replaces.
 */
function Replaces( { preview, error, replaces } ) {
	if ( error ) {
		return (
			<p>
				{ __(
					'It could not be checked what the recipe replaces. Applying it can replace the design, header, footer, navigation and front page.',
					'leitvia-studio'
				) }
			</p>
		);
	}
	if ( ! preview ) {
		return (
			<p>
				<Spinner />
				{ __(
					'Checking what the recipe changes on this site.',
					'leitvia-studio'
				) }
			</p>
		);
	}
	if ( ! replaces.length ) {
		return (
			<p>
				{ __(
					'Nothing on the site is replaced. The recipe adds what is missing.',
					'leitvia-studio'
				) }
			</p>
		);
	}
	return (
		<>
			<p>
				{ __(
					'Applying the recipe replaces these parts of your site:',
					'leitvia-studio'
				) }
			</p>
			<ul>
				{ replaces.map( ( part ) => (
					<li key={ part }>{ REPLACED[ part ] ?? part }</li>
				) ) }
			</ul>
		</>
	);
}

/**
 * Applying one recipe: the confirmation with "What to take over" and the dry run, the run, and the dialog "Done" with
 * what is new and "Add more parts", which asks again with the parts left out ticked.
 *
 * @param {Object}     props
 * @param {Object}     props.recipe  Recipe of the list.
 * @param {() => void} props.onClose Ends the flow.
 */
export function ApplyRecipe( { recipe, onClose } ) {
	const [ chosen, setChosen ] = useState( () => defaultChoices( recipe ) );
	const [ busy, setBusy ] = useState( false );
	const [ result, setResult ] = useState( null );
	const [ preview, setPreview ] = useState( null );
	const [ previewError, setPreviewError ] = useState( '' );
	const choices = offered( recipe );
	const parts = partsOf( recipe, chosen );
	const key = ( parts ?? [] ).join( ',' );
	const nothing = null !== parts && ! parts.length;

	// The dry run of the selection says what applying replaces now, again whenever the selection changes.
	useEffect( () => {
		if ( result || nothing ) {
			return;
		}
		let current = true;
		setPreview( null );
		setPreviewError( '' );
		apiFetch( {
			path: addQueryArgs( '/leitvia-studio/v1/recipes', {
				recipe: recipe.name,
				dryRun: true,
				...( parts ? { parts } : {} ),
			} ),
		} )
			.then( ( items ) => {
				if ( current ) {
					setPreview( items?.[ 0 ]?.dryRun ?? null );
					setPreviewError( items?.[ 0 ]?.dryRun ? '' : 'missing' );
				}
			} )
			.catch( ( error ) => {
				if ( current ) {
					setPreviewError( errorText( error, 'failed' ) );
				}
			} );
		return () => {
			current = false;
		};
		// key stands for parts, which is a new array each render.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ recipe.name, key, result ] );

	const title = recipeTitle( recipe );
	const apply = async () => {
		setBusy( true );
		try {
			const answer = await apiFetch( {
				path: RUN,
				method: 'POST',
				data: {
					input: {
						recipe: recipe.name,
						settle: true,
						...( parts ? { parts } : {} ),
					},
				},
			} );
			setResult( answer );
			// The site is in use now: a further run ticks only the content.
			if ( window.leitviaStudioAdmin ) {
				window.leitviaStudioAdmin.recipesFresh = false;
			}
			notify(
				answer.partial?.length ||
					answer.steps.some( ( step ) => 'rejected' === step.status )
					? 'error'
					: 'success',
				summary( answer )
			);
		} catch ( error ) {
			notify(
				'error',
				errorText(
					error,
					__( 'The recipe could not be applied.', 'leitvia-studio' )
				)
			);
			onClose();
		} finally {
			setBusy( false );
		}
	};

	if ( result ) {
		const rest = choices
			.map( ( choice ) => choice.id )
			.filter( ( id ) => ! chosen.includes( id ) );
		return (
			<Modal
				title={ __( 'Done', 'leitvia-studio' ) }
				onRequestClose={ onClose }
				size="medium"
			>
				<Flex direction="column" gap={ 4 } align="stretch">
					<p>{ summary( result ) }</p>
					<Flex justify="flex-start" wrap>
						{ result.front?.url && (
							<Button
								__next40pxDefaultSize
								variant="primary"
								href={ result.front.url }
							>
								{ __( 'View site', 'leitvia-studio' ) }
							</Button>
						) }
						{ result.front?.edit && (
							<Button
								__next40pxDefaultSize
								variant="secondary"
								href={ result.front.edit }
							>
								{ __( 'Edit front page', 'leitvia-studio' ) }
							</Button>
						) }
						{ rest.length > 0 && (
							<Button
								__next40pxDefaultSize
								variant="secondary"
								onClick={ () => {
									setChosen( rest );
									setResult( null );
								} }
							>
								{ __( 'Add more parts', 'leitvia-studio' ) }
							</Button>
						) }
					</Flex>
					<Result result={ result } />
				</Flex>
			</Modal>
		);
	}

	return (
		<ConfirmDialog
			title={ sprintf(
				/* translators: %s: recipe title. */
				__( 'Apply the recipe %s?', 'leitvia-studio' ),
				title
			) }
			confirmLabel={ __( 'Apply', 'leitvia-studio' ) }
			onCancel={ busy ? () => {} : onClose }
			onConfirm={ apply }
			isBusy={ busy || ( ! nothing && ! preview && ! previewError ) }
			isDisabled={ nothing }
		>
			{ choices.length > 0 && (
				<fieldset className="leitvia-studio-recipes__choices">
					<legend>
						{ __( 'What to take over', 'leitvia-studio' ) }
					</legend>
					{ choices.map( ( choice ) => (
						<CheckboxControl
							__nextHasNoMarginBottom
							key={ choice.id }
							label={ choice.label }
							checked={ chosen.includes( choice.id ) }
							disabled={ busy }
							onChange={ ( on ) =>
								setChosen( ( ids ) =>
									on
										? [ ...ids, choice.id ]
										: ids.filter(
												( id ) => id !== choice.id
											)
								)
							}
						/>
					) ) }
				</fieldset>
			) }
			<div aria-live="polite">
				{ nothing ? (
					<p>
						{ __(
							'Tick at least one part to apply.',
							'leitvia-studio'
						) }
					</p>
				) : (
					<Replaces
						preview={ preview }
						error={ previewError }
						replaces={ preview?.replaces ?? [] }
					/>
				) }
			</div>
			<p>
				{ __(
					'The recipe applies at once; the Inbox lists what you can roll back. Existing pages are kept, and the recipe can run again.',
					'leitvia-studio'
				) }
			</p>
			<div role="status">
				{ busy && (
					<p>
						<Spinner />
						{ __( 'Applying the recipe.', 'leitvia-studio' ) }
					</p>
				) }
			</div>
		</ConfirmDialog>
	);
}
