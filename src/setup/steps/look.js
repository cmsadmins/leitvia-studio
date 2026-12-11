// Step 2: style, accent color and fonts (FontPicker: pairs, in expert mode the fonts for headings and text apart, and
// More fonts); in expert mode also the header and footer pattern and the look fields of the register. A starting point
// with a look of its own (starter.look === 'own') locks style, color and type. A weak accent or an unknown font comes
// back from POST setup/draft as an error with its field and shows here.
import { __ } from '@wordpress/i18n';
import { Button, ColorPicker, SelectControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import WizardFields, { CardGroup } from '../wizard-fields';

const obj = ( value ) =>
	value && 'object' === typeof value && ! Array.isArray( value ) ? value : {};

// CSS family of a font by its name, as Look::choices() names the fonts of a typography variation.
const familyOf = ( fonts, name ) =>
	fonts.find( ( font ) => font.name === name )?.family ?? '';

// The chosen font card: a font of its own over the variation shows as its pair, else the variation, else the style.
const chosenFonts = ( look ) => {
	if ( look.heading || look.body ) {
		return `${ look.heading ?? '' }/${ look.body ?? '' }`;
	}
	return look.typography ? `variation:${ look.typography }` : '';
};

const swatches = ( colors ) => (
	<span className="leitvia-setup-card__swatches" aria-hidden="true">
		{ colors.map( ( color, index ) => (
			<span key={ index } style={ { background: color } } />
		) ) }
	</span>
);

// Select of the patterns of a category without sample links (the checks would refuse them); '' leaves the pattern of
// the starting point.

function PatternSelect( { label, patterns, value, onChange } ) {
	if ( ! patterns?.length ) {
		return null;
	}
	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ label }
			value={ value }
			options={ [
				{
					value: '',
					label: __( 'From the starting point', 'leitvia-studio' ),
				},
				...patterns
					.filter( ( pattern ) => ! pattern.sample )
					.map( ( pattern ) => ( {
						value: pattern.slug,
						label: pattern.title,
					} ) ),
			] }
			onChange={ onChange }
		/>
	);
}

/**
 * @param {Object}                    props
 * @param {Object}                    props.draft  Draft.
 * @param {(partial: Object) => void} props.update Draft update.
 * @param {Object}                    props.data   Data of the wizard: look, fonts, fontList, patterns, fields, errors, starters.
 */
export default function Look( { draft, update, data } ) {
	const {
		look: choices,
		patterns,
		fields,
		errors,
		starters,
		fontList: fonts = [],
		setFontList: setFonts = () => {},
	} = data;
	const { FontPicker } = window.leitviaStudio;
	const look = obj( draft.look );
	const swaps = obj( draft.swaps );
	const accent = String( look.accent ?? '' ).toLowerCase();
	const set = ( partial ) => update( { look: partial } );
	const own = ( starters ?? [] ).some(
		( starter ) => starter.recipe === draft.recipe && 'own' === starter.look
	);
	const style = choices.styles.find(
		( item ) => item.slug === look.variation
	);
	const presets = choices.colors
		.filter( ( item ) => item.accent )
		.map( ( item ) => ( {
			value: item.accent.toLowerCase(),
			label: item.title,
			media: swatches( [ item.accent ] ),
		} ) );
	const preset = presets.some( ( item ) => item.value === accent );
	// A color that is no preset is the person's own; the picker opens with it.
	const [ custom, setCustom ] = useState( Boolean( accent ) && ! preset );

	if ( own ) {
		return (
			<>
				<p className="leitvia-setup__locked">
					{ __(
						'The colours and fonts come from this starting point. You can change them later under Design.',
						'leitvia-studio'
					) }
				</p>
				<Expert
					draft={ draft }
					update={ update }
					swaps={ swaps }
					patterns={ patterns }
					fields={ fields }
					title={ __( 'Look', 'leitvia-studio' ) }
				/>
			</>
		);
	}

	return (
		<>
			<h3 className="leitvia-setup__label">
				{ __( 'Style', 'leitvia-studio' ) }
			</h3>
			<CardGroup
				label={ __( 'Style', 'leitvia-studio' ) }
				className="is-grid"
				value={ look.variation ?? '' }
				items={ choices.styles.map( ( item ) => ( {
					value: item.slug,
					label: item.title,
					media: swatches( item.swatches ),
				} ) ) }
				onChange={ ( variation ) => set( { variation } ) }
			/>
			<h3 className="leitvia-setup__label">
				{ __( 'Accent color', 'leitvia-studio' ) }
			</h3>
			<CardGroup
				label={ __( 'Accent color', 'leitvia-studio' ) }
				className="is-dots"
				value={ accent }
				items={ [
					{
						value: '',
						label: __( 'From the style', 'leitvia-studio' ),
						media: swatches( style?.swatches?.slice( 2, 3 ) ?? [] ),
					},
					...presets,
				] }
				onChange={ ( value ) => {
					setCustom( false );
					set( { accent: value } );
				} }
			/>
			<Button
				variant="secondary"
				aria-expanded={ custom }
				onClick={ () => setCustom( ! custom ) }
			>
				{ __( 'Custom color', 'leitvia-studio' ) }
			</Button>
			{ custom && (
				<div className="leitvia-setup__picker">
					<ColorPicker
						color={ accent || style?.swatches?.[ 2 ] || '#000000' }
						enableAlpha={ false }
						onChange={ ( hex ) =>
							set( { accent: hex.toLowerCase() } )
						}
					/>
				</div>
			) }
			{ errors.accent && (
				<p className="leitvia-setup__error" role="alert">
					{ errors.accent }
				</p>
			) }
			<h3 className="leitvia-setup__label">
				{ __( 'Fonts', 'leitvia-studio' ) }
			</h3>
			<FontPicker
				fonts={ fonts }
				pairs={ data.fonts?.pairs ?? [] }
				heading={ look.heading ?? '' }
				body={ look.body ?? '' }
				chosen={ chosenFonts( look ) }
				extra={ [
					{
						value: '',
						label: __( 'From the style', 'leitvia-studio' ),
					},
					...choices.typography.map( ( item ) => ( {
						value: `variation:${ item.slug }`,
						label: item.title,
						hint: [ item.heading, item.body ]
							.filter( Boolean )
							.join( ' / ' ),
						heading: familyOf( fonts, item.heading ),
						body: familyOf( fonts, item.body ),
					} ) ),
				] }
				expert={ 'expert' === draft.mode }
				onChange={ ( { heading, body, card } ) =>
					set(
						card?.startsWith( 'variation:' )
							? {
									typography: card.slice( 10 ),
									heading: '',
									body: '',
								}
							: {
									// A pair card replaces the typography variation, a font chosen apart lies over it.
									...( undefined === card
										? {}
										: { typography: '' } ),
									heading,
									body,
								}
					)
				}
				onFonts={ setFonts }
			/>
			{ 'expert' === draft.mode && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Accent font', 'leitvia-studio' ) }
					help={ __(
						'For short lines only, such as a claim or the founding year; without it they take the font of the headings.',
						'leitvia-studio'
					) }
					value={ look.accent_font ?? '' }
					options={ [
						{
							value: '',
							label: __( 'Like the headings', 'leitvia-studio' ),
						},
						...fonts.map( ( font ) => ( {
							value: font.slug,
							label: font.name,
						} ) ),
					] }
					onChange={ ( accentFont ) =>
						set( { accent_font: accentFont } )
					}
				/>
			) }
			{ [ 'heading', 'body', 'accent_font' ].map(
				( key ) =>
					errors[ key ] && (
						<p
							key={ key }
							className="leitvia-setup__error"
							role="alert"
						>
							{ errors[ key ] }
						</p>
					)
			) }
			<Expert
				draft={ draft }
				update={ update }
				swaps={ swaps }
				patterns={ patterns }
				fields={ fields }
				title={ __( 'Look', 'leitvia-studio' ) }
			/>
		</>
	);
}

// Expert mode only: header and footer pattern, then the look fields of the register.

function Expert( { draft, update, swaps, patterns, fields, title } ) {
	if ( 'expert' !== draft.mode ) {
		return null;
	}
	return (
		<>
			<PatternSelect
				label={ __( 'Header', 'leitvia-studio' ) }
				patterns={ patterns?.header }
				value={ swaps.header ?? '' }
				onChange={ ( header ) => update( { swaps: { header } } ) }
			/>
			<PatternSelect
				label={ __( 'Footer', 'leitvia-studio' ) }
				patterns={ patterns?.footer }
				value={ swaps.footer ?? '' }
				onChange={ ( footer ) => update( { swaps: { footer } } ) }
			/>
			<WizardFields
				step="look"
				title={ title }
				draft={ draft }
				update={ update }
				fields={ fields }
			/>
		</>
	);
}
