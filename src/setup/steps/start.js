// Step 1: switch for the expert mode and the starting points as cards (radio group): the recipes of Studio, then the
// sources of add-ons (registerSetupStarter), or, without a source and with the Pro tab on, the greyed advertising cards
// of the Pro kits.
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import { CardGroup } from '../wizard-fields';
import { ProKits } from '../pro-box';

/**
 * Starting points of the sources of add-ons, in the order of their sources; a source that fails adds none. They load
 * again each time refresh turns true, so what a step before changed (an add-on that unlocks its kits) shows in the cards.
 *
 * @param {boolean} [refresh] Load again now, such as when the step Start opens; the last list stays until then.
 * @return {Array<Object>|null} Starting points, null while they load the first time.
 */
export function useStarters( refresh = true ) {
	const [ starters, setStarters ] = useState( null );
	const loaded = useRef( false );
	useEffect( () => {
		if ( loaded.current && ! refresh ) {
			return;
		}
		loaded.current = true;
		const sources = [
			...window.leitviaStudio.getSetupStarters().values(),
		].sort( ( a, b ) => a.order - b.order );
		Promise.all(
			sources.map( ( source ) =>
				Promise.resolve()
					.then( () => source.load() )
					.then( ( list ) => ( Array.isArray( list ) ? list : [] ) )
					.catch( () => [] )
			)
		).then( ( lists ) => setStarters( lists.flat() ) );
	}, [ refresh ] );
	return starters;
}

const media = ( image ) => (
	<span className="leitvia-setup-card__media" aria-hidden="true">
		{ image && <img src={ image } alt="" /> }
	</span>
);

// "7 pages: Home, Services, ...", the titles from the recipe in the language of the person.
const pagesLine = ( pages ) =>
	pages?.length
		? sprintf(
				/* translators: 1: number of pages, 2: their titles, comma separated. */
				_n(
					'%1$d page: %2$s',
					'%1$d pages: %2$s',
					pages.length,
					'leitvia-studio'
				),
				pages.length,
				pages.map( ( page ) => page.title ).join( ', ' )
			)
		: '';

/**
 * @param {Object}                    props
 * @param {Object}                    props.draft  Draft.
 * @param {(partial: Object) => void} props.update Draft update.
 * @param {Object}                    props.data   Data of the wizard: recipes, docs, proUrl, showPro, starters, proView, setProView.
 */
export default function Start( { draft, update, data } ) {
	const { ModeSwitch, getSetupStarters } = window.leitviaStudio;
	const { recipes, starters, proView, setProView } = data;
	const locked = ( starter ) => Boolean( starter.locked );
	const items = [
		...recipes.map( ( recipe ) => ( {
			value: recipe.name,
			label: recipe.title,
			hint: recipe.description,
			media: media( recipe.image ),
			meta: pagesLine( recipe.pages ),
			badge: 'free',
			disabled: ! recipe.available,
			reason: recipe.available ? '' : recipe.reason,
			extra: recipe.action ? (
				<a
					className="leitvia-setup-card__action"
					href={ recipe.action.url }
				>
					{ recipe.action.label }
				</a>
			) : null,
		} ) ),
		...( starters ?? [] ).map( ( starter ) => ( {
			value: starter.recipe,
			label: starter.title,
			hint: starter.description,
			media: media( starter.image ),
			badge: 'pro',
			disabled: locked( starter ),
			reason: locked( starter ) ? starter.lockReason : '',
			extra:
				locked( starter ) && starter.actionUrl ? (
					<a
						className="leitvia-setup-card__action"
						href={ starter.actionUrl }
						target="_blank"
						rel="noopener noreferrer"
					>
						{ starter.actionLabel }
						<span className="screen-reader-text">
							{ ' ' +
								__( '(opens in a new tab)', 'leitvia-studio' ) }
						</span>
					</a>
				) : null,
		} ) ),
	];

	return (
		<>
			<p>
				{ __(
					'Pick a starting point. It decides which pages you get, for example Home, Services, About, Contact and Imprint, how they are laid out and which sample texts they start with. Colours, fonts, your name and company details follow in the next steps. You can change everything later; nothing is saved before the last step.',
					'leitvia-studio'
				) }
			</p>
			<h3 className="leitvia-setup__label">
				{ __( 'Mode', 'leitvia-studio' ) }
			</h3>
			<ModeSwitch
				mode={ draft.mode }
				onChange={ ( mode ) => update( { mode } ) }
				docUrl={ data.docs?.start }
			/>
			<h3 className="leitvia-setup__label">
				{ __( 'Starting point', 'leitvia-studio' ) }
			</h3>
			<CardGroup
				label={ __( 'Starting point', 'leitvia-studio' ) }
				className="is-grid"
				value={ draft.recipe }
				items={ items }
				onChange={ ( recipe ) => {
					setProView( false );
					update( { recipe } );
				} }
			/>
			{ data.showPro && 0 === getSetupStarters().size && (
				<ProKits
					kits={ data.proKits }
					proUrl={ data.proUrl }
					shown={ proView }
					onShow={ ( slug ) =>
						setProView( slug === proView ? false : slug )
					}
				/>
			) }
		</>
	);
}
