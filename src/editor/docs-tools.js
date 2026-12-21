// Documentation helpers on core blocks, kept when the editor saves: file name and language in the head of a code block
// (Code_Copy::block_args() and render() on the server) and the keys / and Ctrl+K of a search field
// (Search_Shortcut::block_args() and render()), and the language of a group in another language than its page
// (Seo\Content_Language::args() and section()).
import { __ } from '@wordpress/i18n';
import { addFilter } from '@wordpress/hooks';
import { createHigherOrderComponent } from '@wordpress/compose';
import { InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl, ToggleControl } from '@wordpress/components';

const ATTRIBUTES = {
	'core/code': {
		leitviaFile: { type: 'string' },
		leitviaLanguage: { type: 'string' },
	},
	'core/search': { leitviaShortcut: { type: 'boolean' } },
	'core/group': { leitviaLang: { type: 'string' } },
};

addFilter(
	'blocks.registerBlockType',
	'leitvia-studio/docs-tools',
	( settings, name ) =>
		ATTRIBUTES[ name ]
			? {
					...settings,
					attributes: {
						...settings.attributes,
						...ATTRIBUTES[ name ],
					},
				}
			: settings
);

function Panel( { name, attributes, setAttributes } ) {
	if ( 'core/group' === name ) {
		return (
			<PanelBody
				title={ __( 'Language', 'leitvia-studio' ) }
				initialOpen={ !! attributes.leitviaLang }
			>
				<TextControl
					__next40pxDefaultSize
					label={ __( 'Language of this section', 'leitvia-studio' ) }
					help={ __(
						'Only for a part in another language than the page, such as en or de-DE. Screen readers then read it in that language.',
						'leitvia-studio'
					) }
					value={ attributes.leitviaLang ?? '' }
					onChange={ ( value ) =>
						setAttributes( {
							leitviaLang: value.trim() || undefined,
						} )
					}
				/>
			</PanelBody>
		);
	}
	if ( 'core/search' === name ) {
		return (
			<PanelBody title={ __( 'Keyboard shortcut', 'leitvia-studio' ) }>
				<ToggleControl
					label={ __( 'Focus with / and Ctrl+K', 'leitvia-studio' ) }
					help={ __(
						'For the one main search of a page. Visitors can turn the keys off.',
						'leitvia-studio'
					) }
					checked={ !! attributes.leitviaShortcut }
					onChange={ ( on ) =>
						setAttributes( { leitviaShortcut: on || undefined } )
					}
				/>
			</PanelBody>
		);
	}
	return (
		<PanelBody title={ __( 'Code head', 'leitvia-studio' ) }>
			<TextControl
				__next40pxDefaultSize
				label={ __( 'File name', 'leitvia-studio' ) }
				value={ attributes.leitviaFile ?? '' }
				onChange={ ( value ) =>
					setAttributes( { leitviaFile: value || undefined } )
				}
			/>
			<TextControl
				__next40pxDefaultSize
				label={ __( 'Language', 'leitvia-studio' ) }
				value={ attributes.leitviaLanguage ?? '' }
				onChange={ ( value ) =>
					setAttributes( { leitviaLanguage: value || undefined } )
				}
			/>
		</PanelBody>
	);
}

addFilter(
	'editor.BlockEdit',
	'leitvia-studio/docs-tools',
	createHigherOrderComponent(
		( BlockEdit ) => ( props ) =>
			props.isSelected && ATTRIBUTES[ props.name ] ? (
				<>
					<BlockEdit { ...props } />
					<InspectorControls>
						<Panel { ...props } />
					</InspectorControls>
				</>
			) : (
				<BlockEdit { ...props } />
			),
		'withLeitviaDocsTools'
	)
);
