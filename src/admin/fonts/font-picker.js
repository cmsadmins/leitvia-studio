// Font picker of the setup wizard and the settings section Fonts, public as window.leitviaStudio.FontPicker: pairs as
// cards with a sample in the real fonts, in expert mode the fonts for headings and text apart, and the dialog More
// fonts, which adds a family of the WordPress font library (Tokens\Fonts::install()). The samples load the font files
// of this site through the FontFace API; the dialog shows preview images of s.w.org, in the admin only.
import apiFetch from '@wordpress/api-fetch';
import { speak } from '@wordpress/a11y';
import {
	Button,
	Modal,
	Notice,
	SearchControl,
	SelectControl,
	Spinner,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { CardGroup } from '../../setup/wizard-fields';
import { ownFaces, pairCards } from './model.mjs';

const added = new Set();

// Registers the faces of the fonts once per page; the browser loads a file only when a sample uses it.
function useFontFaces( fonts ) {
	useEffect( () => {
		if ( ! window.FontFace || ! document.fonts ) {
			return;
		}
		for ( const face of ownFaces( fonts, window.location.origin ) ) {
			if ( added.has( face.key ) ) {
				continue;
			}
			added.add( face.key );
			try {
				document.fonts.add(
					new window.FontFace(
						face.family,
						`url(${ JSON.stringify( face.src ) })`,
						face.descriptors
					)
				);
			} catch {
				// A face the browser cannot read stays out; the sample falls back to the next family of the stack.
			}
		}
	}, [ fonts ] );
}

/**
 * Two lines in the fonts of a pair: a heading and a line of text.
 *
 * @param {Object} props
 * @param {string} props.heading CSS family for the heading.
 * @param {string} props.body    CSS family for the text.
 */
export function FontSample( { heading, body } ) {
	return (
		<span className="leitvia-fonts__sample" aria-hidden="true">
			<span
				className="leitvia-fonts__sample-heading"
				style={ heading ? { fontFamily: heading } : undefined }
			>
				{ __( 'A clear heading', 'leitvia-studio' ) }
			</span>
			<span
				className="leitvia-fonts__sample-body"
				style={ body ? { fontFamily: body } : undefined }
			>
				{ __(
					'A line of text as your visitors will read it.',
					'leitvia-studio'
				) }
			</span>
		</span>
	);
}

// Dialog More fonts: search in the collection google-fonts and add a family.
function MoreFonts( { onClose, onInstalled } ) {
	const [ search, setSearch ] = useState( '' );
	const [ results, setResults ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );

	useEffect( () => {
		let current = true;
		const timer = window.setTimeout( () => {
			apiFetch( {
				path: `/leitvia-studio/v1/fonts/collection?search=${ encodeURIComponent(
					search
				) }`,
			} ).then(
				( found ) => {
					if ( current ) {
						setResults( found );
						setError( '' );
					}
				},
				( failed ) => current && setError( failed.message )
			);
		}, 300 );
		return () => {
			current = false;
			window.clearTimeout( timer );
		};
	}, [ search ] );

	const install = ( family ) => {
		setBusy( family.slug );
		setError( '' );
		apiFetch( {
			path: '/leitvia-studio/v1/fonts/install',
			method: 'POST',
			data: { slug: family.slug },
		} ).then(
			( response ) => {
				setBusy( '' );
				onInstalled( response.font, response.fonts, family.name );
			},
			( failed ) => {
				setBusy( '' );
				setError( failed.message );
			}
		);
	};

	return (
		<Modal
			title={ __( 'More fonts', 'leitvia-studio' ) }
			onRequestClose={ onClose }
			size="medium"
		>
			<p>
				{ __(
					'Names and previews come from the font library of WordPress.org. A font you add is downloaded by this site and served from it, so your visitors never contact Google.',
					'leitvia-studio'
				) }
			</p>
			<SearchControl
				__nextHasNoMarginBottom
				label={ __( 'Search fonts', 'leitvia-studio' ) }
				value={ search }
				onChange={ setSearch }
			/>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ null === results && ! error && <Spinner /> }
			{ results && ! results.length && (
				<p>{ __( 'No font matches.', 'leitvia-studio' ) }</p>
			) }
			{ results?.length > 0 && (
				<ul className="leitvia-fonts__results">
					{ results.map( ( family ) => (
						<li key={ family.slug }>
							<span className="leitvia-fonts__result-name">
								{ family.preview ? (
									<img
										src={ family.preview }
										alt=""
										loading="lazy"
										height="24"
									/>
								) : null }
								<span>
									{ family.name }
									{ family.category && (
										<span className="leitvia-fonts__result-category">
											{ family.category }
										</span>
									) }
								</span>
							</span>
							<Button
								variant="secondary"
								size="compact"
								isBusy={ busy === family.slug }
								disabled={ Boolean( busy ) }
								accessibleWhenDisabled
								aria-label={ sprintf(
									/* translators: %s: name of a font. */
									__( 'Add and use %s', 'leitvia-studio' ),
									family.name
								) }
								onClick={ () => install( family ) }
							>
								{ family.installed
									? __( 'Use', 'leitvia-studio' )
									: __( 'Add', 'leitvia-studio' ) }
							</Button>
						</li>
					) ) }
				</ul>
			) }
		</Modal>
	);
}

/**
 * The font picker.
 *
 * @param {Object}                                                           props
 * @param {Array<Object>}                                                    props.fonts    Fonts of the site (Fonts::client()).
 * @param {Array<{heading: string, body: string}>}                           props.pairs    Pairs of the theme fonts.
 * @param {string}                                                           props.heading  Slug of the font for headings, '' for the one of the style.
 * @param {string}                                                           props.body     Slug of the font for text, '' for the one of the style.
 * @param {string}                                                           [props.chosen] Value of the chosen card; heading/body by default.
 * @param {Array<Object>}                                                    [props.extra]  Cards before the pairs: value, label, hint, heading and body as CSS families.
 * @param {boolean}                                                          [props.expert] Shows the fonts for headings and text apart.
 * @param {(choice: {heading: string, body: string, card?: string}) => void} props.onChange A card (card is its value) or a font was chosen.
 * @param {(fonts: Array<Object>) => void}                                   props.onFonts  The fonts after a font was added.
 */
export default function FontPicker( {
	fonts,
	pairs,
	heading,
	body,
	chosen,
	extra = [],
	expert = false,
	onChange,
	onFonts,
} ) {
	const [ open, setOpen ] = useState( false );
	useFontFaces( fonts );
	const bySlug = Object.fromEntries(
		fonts.map( ( font ) => [ font.slug, font ] )
	);
	const name = ( slug ) => bySlug[ slug ]?.name ?? slug;
	const cards = pairCards( fonts, pairs );
	const value = chosen ?? ( heading || body ? `${ heading }/${ body }` : '' );
	const options = [
		{ value: '', label: __( 'From the style', 'leitvia-studio' ) },
		...fonts.map( ( font ) => ( { value: font.slug, label: font.name } ) ),
	];

	return (
		<div className="leitvia-fonts">
			<CardGroup
				label={ __( 'Font pair', 'leitvia-studio' ) }
				className="is-grid"
				value={ value }
				items={ [
					...extra.map( ( card ) => ( {
						...card,
						media: <FontSample { ...card } />,
					} ) ),
					...cards.map( ( card ) => ( {
						value: card.value,
						label: `${ name( card.heading ) } / ${ name(
							card.body
						) }`,
						media: (
							<FontSample
								heading={ bySlug[ card.heading ]?.family }
								body={ bySlug[ card.body ]?.family }
							/>
						),
					} ) ),
				] }
				onChange={ ( card ) => {
					const pair = cards.find( ( item ) => item.value === card );
					onChange( {
						heading: pair?.heading ?? '',
						body: pair?.body ?? '',
						card,
					} );
				} }
			/>
			{ expert && (
				<div className="leitvia-fonts__apart">
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Font for headings', 'leitvia-studio' ) }
						value={ heading }
						options={ options }
						onChange={ ( slug ) =>
							onChange( { heading: slug, body } )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Font for text', 'leitvia-studio' ) }
						value={ body }
						options={ options }
						onChange={ ( slug ) =>
							onChange( { heading, body: slug } )
						}
					/>
					<FontSample
						heading={ bySlug[ heading ]?.family }
						body={ bySlug[ body ]?.family }
					/>
				</div>
			) }
			<Button variant="secondary" onClick={ () => setOpen( true ) }>
				{ __( 'More fonts', 'leitvia-studio' ) }
			</Button>
			{ open && (
				<MoreFonts
					onClose={ () => setOpen( false ) }
					onInstalled={ ( slug, list, label ) => {
						setOpen( false );
						onFonts( list );
						// Without a text font of its own the new font pairs with the text font of the first pair, as its card does.
						onChange( {
							heading: slug,
							body:
								body ||
								pairCards( list, pairs )[ 0 ]?.body ||
								'',
						} );
						speak(
							sprintf(
								/* translators: %s: name of a font. */
								__(
									'%s is added and set for headings.',
									'leitvia-studio'
								),
								label
							)
						);
					} }
				/>
			) }
		</div>
	);
}
