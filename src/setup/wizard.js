// Frame of the setup assistant, full screen: on the left a panel of 400 px with logo, "Set up later", the steps, the
// step and Back/Next; on the right the preview. Below 782 px the panel comes first and the preview follows in a region
// that can be hidden. A step change moves the focus to the heading of the step and announces it; Next is never locked.
// Steps of add-ons come from window.leitviaStudio.registerSetupStep() (model.mjs orders them).
import apiFetch from '@wordpress/api-fetch';
import { speak } from '@wordpress/a11y';
import { __, _x, sprintf } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import { addQueryArgs } from '@wordpress/url';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import Notices from '../admin/notices';
import { progressLabel, stepsOf, swapOf } from './model.mjs';
import Preview, { useDraft } from './preview';
import { ProPreview } from './pro-box';
import Company from './steps/company';
import Done from './steps/done';
import Identity from './steps/identity';
import Look from './steps/look';
import Pages from './steps/pages';
import Start, { useStarters } from './steps/start';

// The steps of Free.
const FREE = () => ( {
	start: {
		title: __( 'Start', 'leitvia-studio' ),
		heading: __( 'What kind of website is it?', 'leitvia-studio' ),
		Component: Start,
	},
	look: { title: __( 'Look', 'leitvia-studio' ), Component: Look },
	identity: {
		title: __( 'Name and logo', 'leitvia-studio' ),
		short: __( 'Name', 'leitvia-studio' ),
		Component: Identity,
	},
	company: {
		title: __( 'Company details', 'leitvia-studio' ),
		short: _x( 'Company', 'short name of a setup step', 'leitvia-studio' ),
		Component: Company,
	},
	pages: { title: __( 'Pages', 'leitvia-studio' ), Component: Pages },
} );

const obj = ( value ) =>
	value && 'object' === typeof value && ! Array.isArray( value ) ? value : {};

/**
 * Logo of the brand: the Leitvia logo, the image of another brand (filter leitvia_studio_brand) or its name.
 *
 * @param {Object} props
 * @param {Object} props.brand { name, logo, alt, width }; width only for the Leitvia logo.
 */
function Brand( { brand } ) {
	return brand.logo ? (
		<img
			className="leitvia-setup__logo"
			src={ brand.logo }
			alt={ brand.alt }
			height="24"
			width={ brand.width || undefined }
		/>
	) : (
		<span className="leitvia-setup__brand">{ brand.name }</span>
	);
}

/**
 * @param {Object} props
 * @param {Object} props.data window.leitviaSetup.
 */
export default function Wizard( { data } ) {
	const { draft, previews, errors, update, flush } = useDraft( data );
	// The slug of a greyed Pro kit card shows its picture in the preview area, false for none; the logo keeps its address for the live preview.
	const [ proView, setProView ] = useState( false );
	const [ logo, setLogo ] = useState( data.logo );
	// Fonts of the site; More fonts adds to them, the preview reads their families.
	const [ fonts, setFonts ] = useState( data.fonts?.fonts ?? [] );
	const { getSetupSteps, HelpLink, notify } = window.leitviaStudio;
	const registered = useMemo( getSetupSteps, [ getSetupSteps ] );
	const steps = useMemo(
		() =>
			stepsOf(
				[ ...registered ].map( ( [ name, step ] ) => ( {
					name,
					order: step.order,
					before: Boolean( step.before ),
				} ) )
			),
		[ registered ]
	);
	const [ current, setCurrent ] = useState(
		() =>
			[ data.step, data.draft.step ].find( ( name ) =>
				steps.some( ( step ) => step.name === name )
			) ?? steps[ 0 ].name
	);
	const starters = useStarters( 'start' === current );
	const [ shown, setShown ] = useState( true );
	// IDs of the pages by slug once the run is through; then the done page replaces the step.
	const [ ids, setIds ] = useState( null );
	const heading = useRef();
	const opened = useRef( false );

	const index = steps.findIndex( ( step ) => step.name === current );
	const step = registered.get( current ) ?? FREE()[ current ];
	// Short name of a step for the step bar and the Next button.
	const shortOf = ( name ) => {
		const info = registered.get( name ) ?? FREE()[ name ];
		return info?.short ?? info?.title;
	};
	const { number, total } = progressLabel( steps, current );
	const label = number
		? sprintf(
				/* translators: 1: number of the step, 2: number of steps, 3: title of the step. */
				__( 'Step %1$d of %2$d: %3$s', 'leitvia-studio' ),
				number,
				total,
				step.title
			)
		: step.title;

	useEffect( () => {
		// The first step opens with the page; only a change moves the focus and is announced.
		if ( ! opened.current ) {
			opened.current = true;
			return;
		}
		heading.current?.focus();
		speak( label );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- On a step change only.
	}, [ current ] );

	const go = ( to ) => {
		setCurrent( steps[ to ].name );
		setProView( false );
		update( { step: steps[ to ].name } );
		// A change made a moment ago does not wait for the 400 ms.
		flush();
	};

	const later = ( event ) => {
		event.preventDefault();
		flush()
			.then( () =>
				apiFetch( {
					path: '/leitvia-studio/v1/setup/state',
					method: 'POST',
					data: { state: 'skipped' },
				} )
			)
			.then(
				() => window.location.assign( data.adminUrl ),
				() =>
					notify(
						'error',
						__(
							'The setup could not be put off. Please try again.',
							'leitvia-studio'
						)
					)
			);
	};

	const patterns = data.patterns ?? {};
	const onSwap = ( section, direction, context ) => {
		const partial = swapOf( draft, patterns, {
			section,
			direction,
			...context,
		} );
		if ( partial ) {
			update( partial );
		}
	};
	// The preview takes the address of the logo from here, the draft holds only its ID.
	const previewDraft = {
		...draft,
		identity: {
			...obj( draft.identity ),
			logo:
				logo.id && logo.id === draft.identity?.logo
					? { url: logo.url, alt: logo.alt }
					: '',
		},
	};

	const recipe = data.recipes.find( ( item ) => item.name === draft.recipe );
	// Pages of a recipe of an add-on (a kit) with their titles, from its plan; Studio's own come with data.recipes.
	const [ planPages, setPlanPages ] = useState( {} );
	useEffect( () => {
		if ( ! draft.recipe || recipe || planPages[ draft.recipe ] ) {
			return;
		}
		apiFetch( {
			path: addQueryArgs( '/leitvia-studio/v1/recipes', {
				recipe: draft.recipe,
			} ),
		} ).then(
			( rows ) =>
				setPlanPages( ( before ) => ( {
					...before,
					[ draft.recipe ]: rows[ 0 ]?.plan?.pages ?? [],
				} ) ),
			() => {}
		);
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Once per recipe.
	}, [ draft.recipe, recipe ] );
	const recipePages = recipe?.pages ?? planPages[ draft.recipe ];
	const titles = Object.fromEntries(
		( recipePages ?? [] ).map( ( page ) => [ page.slug, page.title ] )
	);
	const labels = {
		previous: __( 'Previous pattern', 'leitvia-studio' ),
		next: __( 'Next pattern', 'leitvia-studio' ),
		site_name: __( 'Site name', 'leitvia-studio' ),
		site_tagline: __( 'Tagline', 'leitvia-studio' ),
		site_logo: __( 'Logo', 'leitvia-studio' ),
		...Object.fromEntries(
			data.fields.map( ( field ) => [ field.id, field.label ] )
		),
	};
	const Step = step.Component;

	return (
		<div className="leitvia-setup-wizard leitvia-studio">
			<div className="leitvia-setup__panel">
				<div className="leitvia-setup__head">
					<Brand brand={ data.brand } />
					<a
						className="leitvia-setup__later"
						href={ data.adminUrl }
						onClick={ later }
					>
						{ __( 'Set up later', 'leitvia-studio' ) }
					</a>
				</div>
				<nav aria-label={ __( 'Steps', 'leitvia-studio' ) }>
					<ol className="leitvia-setup__progress">
						{ steps.map( ( item, i ) => {
							if ( null === item.number ) {
								return null;
							}
							const name = shortOf( item.name );
							// Once the pages are made every step is done and none can be opened again.
							const now = ! ids && item.number === number;
							const done =
								Boolean( ids ) || item.number < ( number ?? 0 );
							const state =
								( now && 'is-current' ) ||
								( done && 'is-done' ) ||
								undefined;
							const mark = (
								<span
									className="leitvia-setup__mark"
									aria-hidden="true"
								>
									{ done ? '✓' : item.number }
								</span>
							);
							return (
								<li
									key={ item.name }
									className={ state }
									aria-current={ now ? 'step' : undefined }
								>
									{ done && ! ids ? (
										<button
											type="button"
											className="leitvia-setup__stepitem"
											onClick={ () => go( i ) }
										>
											{ mark }
											<span className="leitvia-setup__stepname">
												{ name }
											</span>
										</button>
									) : (
										<span className="leitvia-setup__stepitem">
											{ mark }
											<span className="leitvia-setup__stepname">
												{ name }
											</span>
										</span>
									) }
								</li>
							);
						} ) }
					</ol>
				</nav>
				<p className="leitvia-setup__step">{ label }</p>
				<div className="leitvia-setup__content">
					<Notices />
					<h2 ref={ heading } tabIndex={ -1 }>
						{ ids
							? __( 'Your pages are ready.', 'leitvia-studio' )
							: ( step.heading ?? step.title ) }
					</h2>
					{ ids && <Done data={ data } ids={ ids } /> }
					{ ! ids && (
						<HelpLink
							href={
								obj( data.docs )[ current ] ??
								`${ data.docsPage }#${ current }`
							}
						/>
					) }
					{ ! ids && Step && (
						<Step
							draft={ draft }
							update={ update }
							settings={ data.settings }
							next={ () =>
								index + 1 < steps.length && go( index + 1 )
							}
							data={ {
								...data,
								errors,
								starters,
								recipePages,
								proView,
								setProView,
								logo,
								setLogo,
								// data.fonts stays the answer of the server (pairs); the list grows with More fonts.
								fontList: fonts,
								setFontList: setFonts,
								onDone: setIds,
							} }
						/>
					) }
				</div>
				<div className="leitvia-setup__foot" hidden={ Boolean( ids ) }>
					{ index > 0 && (
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ () => go( index - 1 ) }
						>
							{ __( 'Back', 'leitvia-studio' ) }
						</Button>
					) }
					{ index + 1 < steps.length && (
						<Button
							__next40pxDefaultSize
							variant="primary"
							className="leitvia-setup__next"
							onClick={ () => go( index + 1 ) }
						>
							{ sprintf(
								/* translators: %s: short name of the next step. */
								__( 'Next: %s', 'leitvia-studio' ),
								shortOf( steps[ index + 1 ].name )
							) }
						</Button>
					) }
				</div>
			</div>
			<div className="leitvia-setup__side">
				<Button
					className="leitvia-setup__toggle"
					variant="secondary"
					aria-expanded={ shown }
					aria-controls="leitvia-setup-preview"
					onClick={ () => setShown( ! shown ) }
				>
					{ shown
						? __( 'Hide preview', 'leitvia-studio' )
						: __( 'Show preview', 'leitvia-studio' ) }
				</Button>
				<section
					id="leitvia-setup-preview"
					className={
						shown
							? 'leitvia-setup__preview'
							: 'leitvia-setup__preview is-hidden'
					}
					aria-label={ __( 'Preview', 'leitvia-studio' ) }
				>
					{ proView && (
						<ProPreview
							proUrl={ data.proUrl }
							kit={ data.proKits?.find(
								( kit ) => kit.slug === proView
							) }
							onClose={ () => setProView( false ) }
						/>
					) }
					<div className="leitvia-setup__slot" hidden={ proView }>
						<Preview
							draft={ previewDraft }
							previews={ previews }
							titles={ titles }
							labels={ labels }
							expert={ 'expert' === draft.mode }
							siteUrl={ data.siteUrl }
							fonts={ fonts }
							onSwap={ onSwap }
							saved={ !! ids }
						/>
					</div>
				</section>
			</div>
		</div>
	);
}
