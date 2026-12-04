// Step 5: the pages as checkboxes (a page the site has stays as it is) and "Create website". The dry run says which
// parts of the site have own content; each needs a confirmation before it is replaced. The run goes in parts with a
// progress bar and stops at a failed part, "Try again" goes on there.
import apiFetch from '@wordpress/api-fetch';
import { speak } from '@wordpress/a11y';
import { __, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { useEffect, useRef, useState } from '@wordpress/element';
import { Button, CheckboxControl } from '@wordpress/components';
import { selectionOf } from '../model.mjs';
import { runSetup } from '../run.mjs';
import WizardFields from '../wizard-fields';

const names = () => ( {
	header: __( 'header', 'leitvia-studio' ),
	footer: __( 'footer', 'leitvia-studio' ),
	navigation: __( 'menu', 'leitvia-studio' ),
	frontPage: __( 'front page setting', 'leitvia-studio' ),
} );

const labels = () => ( {
	settings: __( 'Saving name and company details', 'leitvia-studio' ),
	mode: __( 'Saving the mode', 'leitvia-studio' ),
	design: __( 'Setting up the look, header and footer', 'leitvia-studio' ),
	pages: __( 'Creating pages', 'leitvia-studio' ),
	navigation: __( 'Setting up menu and front page', 'leitvia-studio' ),
	finish: __( 'Finishing', 'leitvia-studio' ),
} );

// Page IDs by slug from the answers of the runs and from the dry run (pages the site had).
function idsOf( steps ) {
	const ids = {};
	for ( const step of steps ) {
		const post = Number( step.target?.post );
		if ( 'pages' === step.step && step.target?.slug && post > 0 ) {
			ids[ step.target.slug ] = post;
		}
	}
	return ids;
}

/**
 * @param {Object}                    props
 * @param {Object}                    props.draft  Draft.
 * @param {(partial: Object) => void} props.update Draft update.
 * @param {Object}                    props.data   Data of the wizard: recipes, recipePages, fields, settings, showPro, onDone.
 */
export default function Pages( { draft, update, data } ) {
	const { ConfirmDialog } = window.leitviaStudio;
	const [ plan, setPlan ] = useState( undefined );
	const [ ask, setAsk ] = useState( null );
	const [ progress, setProgress ] = useState( null );
	const [ error, setError ] = useState( '' );
	const failed = useRef( null );
	const found = useRef( {} );
	const busy = null !== progress && ! error;
	// A locked starting point (Pro not active or without a key) cannot be built; the server refuses it as well.
	const starter = ( data.starters ?? [] ).find(
		( item ) => item.recipe === draft.recipe
	);
	const lock = starter?.locked ? starter.lockReason || '' : '';

	useEffect( () => {
		let live = true;
		setPlan( undefined );
		apiFetch( {
			path: addQueryArgs( '/leitvia-studio/v1/recipes', {
				recipe: draft.recipe,
				dryRun: 1,
			} ),
		} ).then(
			( rows ) => live && setPlan( rows[ 0 ]?.dryRun ?? null ),
			() => live && setPlan( null )
		);
		return () => {
			live = false;
		};
	}, [ draft.recipe ] );

	const recipe = data.recipes.find( ( item ) => item.name === draft.recipe );
	const exists = new Set(
		( plan?.steps ?? [] )
			.filter( ( s ) => 'pages' === s.step && 'exists' === s.status )
			.map( ( s ) => s.target?.slug )
	);
	const list =
		recipe?.pages ??
		data.recipePages ??
		( plan?.steps ?? [] )
			.filter( ( s ) => 'pages' === s.step )
			.map( ( s ) => ( {
				slug: s.target?.slug,
				title: s.target?.slug,
			} ) );
	const chosen = draft.pages ?? [];
	const current = Object.fromEntries(
		data.settings.sections.flatMap( ( section ) =>
			section.fields.map( ( field ) => [ field.id, field.value ] )
		)
	);

	const run = async ( work, from = 0 ) => {
		setError( '' );
		const text = labels();
		try {
			for await ( const step of runSetup( work, plan, apiFetch, {
				current,
				labels: text,
				from,
			} ) ) {
				setProgress( step );
				Object.assign(
					found.current,
					idsOf( step.result?.steps ?? [] )
				);
			}
		} catch ( failure ) {
			failed.current = { work, from: failure.index ?? from };
			setError(
				failure.message ||
					__( 'The website could not be created.', 'leitvia-studio' )
			);
			return;
		}
		speak( __( 'Your pages are ready.', 'leitvia-studio' ) );
		data.onDone( {
			...idsOf( plan?.steps ?? [] ),
			...found.current,
		} );
	};

	const start = ( replace ) => {
		setAsk( null );
		setProgress( { label: '', done: 0, total: 1 } );
		run( { ...draft, replace } );
	};
	const create = () => {
		const { parts } = selectionOf( { ...draft, replace: [] }, plan );
		const own = ( plan?.replaces ?? [] ).filter(
			( part ) => ! parts.includes( part ) && part in names()
		);
		if ( own.length ) {
			setAsk( { own, replace: [] } );
		} else {
			start( [] );
		}
	};

	return (
		<>
			<fieldset className="leitvia-setup__pages">
				<legend className="leitvia-setup__label">
					{ __( 'Pages to create', 'leitvia-studio' ) }
				</legend>
				{ list.map( ( page ) => {
					const there = exists.has( page.slug );
					return (
						<CheckboxControl
							key={ page.slug }
							__nextHasNoMarginBottom
							label={ page.title }
							help={
								there
									? __( 'exists, stays', 'leitvia-studio' )
									: undefined
							}
							checked={ ! there && chosen.includes( page.slug ) }
							disabled={ there || busy }
							onChange={ ( on ) =>
								update( {
									pages: on
										? [ ...chosen, page.slug ]
										: chosen.filter(
												( slug ) => slug !== page.slug
											),
								} )
							}
						/>
					);
				} ) }
			</fieldset>
			<WizardFields
				step="pages"
				title={ __( 'Pages', 'leitvia-studio' ) }
				draft={ draft }
				update={ update }
				fields={ data.fields }
			/>
			{ data.showPro && (
				<p className="leitvia-setup__pro-hint">
					{ __(
						"With Leitvia Pro, these pages would arrive with texts and images for your client's trade.",
						'leitvia-studio'
					) }
				</p>
			) }
			{ null === plan && ! error && (
				<p role="alert">
					{ __(
						'The check of the site failed. Please reload the page.',
						'leitvia-studio'
					) }
				</p>
			) }
			{ progress && (
				<p>
					<progress
						max={ progress.total }
						value={ progress.done }
						aria-label={ __( 'Progress', 'leitvia-studio' ) }
					/>{ ' ' }
					{ progress.label }
				</p>
			) }
			{ error && (
				<div role="alert">
					<p>
						{ sprintf(
							/* translators: %s: message of the error. */
							__( 'Stopped: %s', 'leitvia-studio' ),
							error
						) }
					</p>
					<p>
						{ __(
							'What was created stays. Try again continues with the part that failed.',
							'leitvia-studio'
						) }
					</p>
					<Button
						__next40pxDefaultSize
						variant="secondary"
						onClick={ () =>
							run( failed.current.work, failed.current.from )
						}
					>
						{ __( 'Try again', 'leitvia-studio' ) }
					</Button>
				</div>
			) }
			{ starter?.locked && (
				<p className="leitvia-setup__locked">{ lock }</p>
			) }
			{ ! error && (
				<Button
					__next40pxDefaultSize
					className="leitvia-setup__create"
					variant="primary"
					isBusy={ busy }
					disabled={ busy || ! plan || !! starter?.locked }
					accessibleWhenDisabled
					onClick={ create }
				>
					{ __( 'Create website', 'leitvia-studio' ) }
				</Button>
			) }
			{ ask && (
				<ConfirmDialog
					title={ __( 'Replace your own parts?', 'leitvia-studio' ) }
					confirmLabel={ __( 'Create website', 'leitvia-studio' ) }
					onCancel={ () => setAsk( null ) }
					onConfirm={ () => start( ask.replace ) }
				>
					<p>
						{ __(
							'The site has its own content in these parts. They stay as they are unless you tick them. A replaced template part stays in the Site Editor as a revision.',
							'leitvia-studio'
						) }
					</p>
					{ ask.own.map( ( part ) => (
						<CheckboxControl
							key={ part }
							__nextHasNoMarginBottom
							label={ sprintf(
								/* translators: %s: part of the site, such as header or menu. */
								__( 'Replace the %s', 'leitvia-studio' ),
								names()[ part ]
							) }
							checked={ ask.replace.includes( part ) }
							onChange={ ( on ) =>
								setAsk( {
									...ask,
									replace: on
										? [ ...ask.replace, part ]
										: ask.replace.filter(
												( p ) => p !== part
											),
								} )
							}
						/>
					) ) }
				</ConfirmDialog>
			) }
		</>
	);
}
