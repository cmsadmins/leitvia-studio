// Recipe grid: every recipe, the base recipes of Studio and those of add-ons such as industry kits, as a card with a
// picture of its front page, one sentence, a note when it cannot be applied (with the way to change that) and the
// actions Preview and Apply. Preview opens the panel of detail.js; ?recipe=<name> opens it at once. Closing a dialog
// puts the focus back on the button that opened it (for the deep link: Preview of that card).
import { __, sprintf } from '@wordpress/i18n';
import { useMemo, useRef, useState } from '@wordpress/element';
import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews/wp';
import { Button, Flex } from '@wordpress/components';
import { STATUSES, recipeTitle, statusLabel, statusOf } from './common';
import { ApplyRecipe, RecipePanel } from './detail';
import { screenUrl } from '../common';
import StatusBadge from '../status-badge';

const CAN_MANAGE = window.leitviaStudioAdmin?.canManage ?? true;

const DEFAULT_VIEW = {
	type: 'grid',
	search: '',
	filters: [],
	page: 1,
	perPage: 24,
	sort: { field: 'title', direction: 'asc' },
	titleField: 'title',
	mediaField: 'image',
	descriptionField: 'summary',
	fields: [],
	// The pictures are 16:10 screenshots of the front pages; 3:2 keeps every card the same height.
	layout: { aspectRatio: '3/2' },
};

/**
 * The note of a recipe that cannot be applied: the missing plugin by name, else "Not available", with its action.
 *
 * @param {Object} props
 * @param {Object} props.item Recipe.
 */
function Note( { item } ) {
	if ( item.available ) {
		return null;
	}
	return (
		<p className="leitvia-studio-recipes__note">
			{ 'plugins_missing' === item.reasonCode
				? item.reason
				: statusLabel( item ) }
			{ item.action && (
				<>
					{ ' ' }
					<a href={ item.action.url }>{ item.action.label }</a>
				</>
			) }
		</p>
	);
}

export default function RecipeList( { items, initial = '' } ) {
	const [ view, setView ] = useState( DEFAULT_VIEW );
	const [ open, setOpen ] = useState( initial );
	const [ applying, setApplying ] = useState( '' );
	// The control that opened the panel or the apply flow.
	const trigger = useRef( null );
	const remember = ( element ) => {
		trigger.current = element;
	};
	// After the dialog is gone: Modal hands the focus back first, so this runs a frame later. A card the grid has drawn
	// anew (such as after a change of the width) gets the focus on the same button, Apply or Preview.
	const refocus = ( name ) =>
		window.requestAnimationFrame( () =>
			(
				( trigger.current?.isConnected && trigger.current ) ||
				document.querySelector(
					`[data-recipe-${
						trigger.current?.hasAttribute( 'data-recipe-apply' )
							? 'apply'
							: 'preview'
					}="${ window.CSS.escape( name ) }"]`
				)
			)?.focus()
		);
	const find = ( name ) =>
		( items ?? [] ).find( ( item ) => item.name === name );

	const fields = useMemo(
		() => [
			{
				id: 'image',
				label: __( 'Front page', 'leitvia-studio' ),
				enableSorting: false,
				enableHiding: false,
				render: ( { item } ) =>
					item.image ? (
						<img
							src={ item.image }
							alt=""
							width="640"
							height="400"
							loading="lazy"
						/>
					) : (
						<span className="leitvia-studio-recipes__no-image" />
					),
			},
			{
				id: 'title',
				label: __( 'Title', 'leitvia-studio' ),
				enableHiding: false,
				enableGlobalSearch: true,
				getValue: ( { item } ) => recipeTitle( item ),
				render: ( { item } ) => (
					<>
						{ recipeTitle( item ) }
						{ 'core' !== item.source && (
							<>
								{ ' ' }
								<StatusBadge intent="info">
									{ item.sourceLabel }
								</StatusBadge>
							</>
						) }
					</>
				),
			},
			{
				id: 'summary',
				label: __( 'Description', 'leitvia-studio' ),
				enableGlobalSearch: true,
				enableSorting: false,
				render: ( { item } ) => (
					<div className="leitvia-studio-recipes__card">
						<p>{ item.summary }</p>
						<Note item={ item } />
						<Flex justify="flex-start" wrap>
							<Button
								__next40pxDefaultSize
								variant="secondary"
								label={ sprintf(
									/* translators: %s: recipe title. */
									__( 'Preview %s', 'leitvia-studio' ),
									recipeTitle( item )
								) }
								showTooltip={ false }
								data-recipe-preview={ item.name }
								onClick={ ( event ) => {
									remember( event.currentTarget );
									setOpen( item.name );
								} }
							>
								{ __( 'Preview', 'leitvia-studio' ) }
							</Button>
							<Button
								__next40pxDefaultSize
								variant="primary"
								label={ sprintf(
									/* translators: %s: recipe title. */
									__( 'Apply %s', 'leitvia-studio' ),
									recipeTitle( item )
								) }
								showTooltip={ false }
								disabled={ ! item.available }
								accessibleWhenDisabled
								data-recipe-apply={ item.name }
								onClick={ ( event ) => {
									remember( event.currentTarget );
									setApplying( item.name );
								} }
							>
								{ __( 'Apply', 'leitvia-studio' ) }
							</Button>
						</Flex>
					</div>
				),
			},
			{
				id: 'status',
				label: __( 'Status', 'leitvia-studio' ),
				elements: STATUSES,
				filterBy: { operators: [ 'is' ] },
				enableSorting: false,
				getValue: ( { item } ) => statusOf( item ),
			},
		],
		[]
	);

	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( items ?? [], view, fields ),
		[ items, view, fields ]
	);
	const panel = find( open );
	const run = find( applying );
	return (
		<div className="leitvia-studio-recipes">
			<DataViews
				data={ data }
				fields={ fields }
				view={ view }
				onChangeView={ setView }
				getItemId={ ( item ) => item.name }
				onClickItem={ ( item ) => {
					// The focus comes back to Preview of that card.
					remember( null );
					setOpen( item.name );
				} }
				isItemClickable={ () => true }
				isLoading={ null === items }
				paginationInfo={ paginationInfo }
				defaultLayouts={ { grid: {} } }
				searchLabel={ __( 'Search recipes', 'leitvia-studio' ) }
				empty={
					<p>
						{ __(
							'No recipes are registered yet. Add-ons such as the kits of Leitvia Pro bring recipes; an agent can also set up pages without one.',
							'leitvia-studio'
						) }{ ' ' }
						{ CAN_MANAGE && (
							<a href={ screenUrl( 'leitvia-studio-agents' ) }>
								{ __( 'Connect an agent', 'leitvia-studio' ) }
							</a>
						) }
					</p>
				}
			/>
			{ panel && ! run && (
				<RecipePanel
					recipe={ panel }
					onClose={ () => {
						setOpen( '' );
						refocus( panel.name );
					} }
					onApply={ () => setApplying( panel.name ) }
				/>
			) }
			{ run && (
				<ApplyRecipe
					recipe={ run }
					onClose={ () => {
						setApplying( '' );
						setOpen( '' );
						refocus( run.name );
					} }
				/>
			) }
		</div>
	);
}
