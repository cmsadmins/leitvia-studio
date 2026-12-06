// Gallery from a gallery field of the content model: core/gallery with leitviaField, kept when the editor saves
// (Model\Field_Gallery::block_args() and render() on the server). The inspector offers the gallery fields of the
// model (window.leitviaStudioBindings); with a field chosen the block shows a note instead of its own images, since
// the images come from the entry on the front end.
import { __, sprintf } from '@wordpress/i18n';
import { addFilter } from '@wordpress/hooks';
import { createHigherOrderComponent } from '@wordpress/compose';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, Placeholder, SelectControl } from '@wordpress/components';

addFilter(
	'blocks.registerBlockType',
	'leitvia-studio/field-gallery',
	( settings, name ) =>
		'core/gallery' === name
			? {
					...settings,
					attributes: {
						...settings.attributes,
						leitviaField: { type: 'string' },
					},
				}
			: settings
);

// Gallery fields of every type of the model, by key: "Photos (Listing)".
function galleryFields() {
	const fields = new Map();
	for ( const type of Object.values(
		window.leitviaStudioBindings?.postTypes ?? {}
	) ) {
		for ( const [ key, field ] of Object.entries( type.fields ?? {} ) ) {
			if ( 'gallery' === field.type && ! fields.has( key ) ) {
				fields.set(
					key,
					sprintf(
						/* translators: 1: field label, 2: singular name of a content type. */
						__( '%1$s (%2$s)', 'leitvia-studio' ),
						field.label ?? key,
						type.label
					)
				);
			}
		}
	}
	return fields;
}

function FieldNote( { label } ) {
	return (
		<div { ...useBlockProps() }>
			<Placeholder
				icon="format-gallery"
				label={ sprintf(
					/* translators: %s: name of a gallery field. */
					__( 'Gallery from the field %s', 'leitvia-studio' ),
					label
				) }
				instructions={ __(
					'Shows the images of this field of the current entry, with alt text, caption and lightbox. Nothing is shown while the field is empty.',
					'leitvia-studio'
				) }
			/>
		</div>
	);
}

addFilter(
	'editor.BlockEdit',
	'leitvia-studio/field-gallery',
	createHigherOrderComponent(
		( BlockEdit ) => ( props ) => {
			if ( 'core/gallery' !== props.name ) {
				return <BlockEdit { ...props } />;
			}
			const field = props.attributes.leitviaField;
			const fields = galleryFields();
			if ( ! fields.size && ! field ) {
				return <BlockEdit { ...props } />;
			}
			const label = fields.get( field ) ?? field;
			const panel = (
				<InspectorControls>
					<PanelBody
						title={ __( 'Content model', 'leitvia-studio' ) }
					>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Images from field',
								'leitvia-studio'
							) }
							help={ __(
								'For the single view of a type: the gallery shows the images of this field of the entry.',
								'leitvia-studio'
							) }
							value={ field ?? '' }
							options={ [
								{
									value: '',
									label: __(
										'None, own images',
										'leitvia-studio'
									),
								},
								...[ ...fields ].map( ( [ value, text ] ) => ( {
									value,
									label: text,
								} ) ),
								...( field && ! fields.has( field )
									? [ { value: field, label: field } ]
									: [] ),
							] }
							onChange={ ( value ) =>
								props.setAttributes( {
									leitviaField: value || undefined,
								} )
							}
						/>
					</PanelBody>
				</InspectorControls>
			);
			return (
				<>
					{ field ? (
						<FieldNote label={ label } />
					) : (
						<BlockEdit { ...props } />
					) }
					{ props.isSelected && panel }
				</>
			);
		},
		'withLeitviaFieldGallery'
	)
);
