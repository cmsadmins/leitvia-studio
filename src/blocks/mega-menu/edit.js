import { __ } from '@wordpress/i18n';
import {
	InspectorControls,
	MediaUpload,
	MediaUploadCheck,
	RichText,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	Button,
	ExternalLink,
	PanelBody,
	SelectControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { addQueryArgs } from '@wordpress/url';
import { IconPanel } from './menu-icon';
import { Svg } from '../icon/picker';

export default function Edit( {
	attributes: { label, url, slug, description, icon, imageId },
	setAttributes,
} ) {
	const parts = useSelect(
		( select ) =>
			(
				select( coreStore ).getEntityRecords(
					'postType',
					'wp_template_part',
					{ per_page: -1 }
				) ?? []
			).filter( ( part ) => 'mega-menu' === part.area ),
		[]
	);
	const part = parts.find( ( item ) => item.slug === slug );
	const image = useSelect(
		( select ) =>
			imageId ? select( coreStore ).getMedia( imageId ) : undefined,
		[ imageId ]
	);
	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'leitvia-studio' ) }>
					<TextControl
						__next40pxDefaultSize
						type="url"
						label={ __( 'Overview link', 'leitvia-studio' ) }
						help={ __(
							'Without JavaScript the item links here, so choose a page that lists what the panel shows.',
							'leitvia-studio'
						) }
						value={ url }
						onChange={ ( value ) =>
							setAttributes( { url: value } )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Panel', 'leitvia-studio' ) }
						help={ __(
							'A template part in the area Mega menu.',
							'leitvia-studio'
						) }
						value={ slug }
						options={ [
							{
								value: '',
								label: __( 'None', 'leitvia-studio' ),
							},
							...parts.map( ( item ) => ( {
								value: item.slug,
								label: item.title?.rendered || item.slug,
							} ) ),
						] }
						onChange={ ( value ) =>
							setAttributes( { slug: value } )
						}
					/>
					{ part && (
						<ExternalLink
							href={ addQueryArgs( 'site-editor.php', {
								p: `/wp_template_part/${ part.id }`,
								canvas: 'edit',
							} ) }
						>
							{ __( 'Edit panel', 'leitvia-studio' ) }
						</ExternalLink>
					) }
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Description', 'leitvia-studio' ) }
						value={ description }
						onChange={ ( value ) =>
							setAttributes( { description: value } )
						}
					/>
				</PanelBody>
				<IconPanel
					value={ icon }
					onChange={ ( next ) => setAttributes( { icon: next } ) }
				/>
				<PanelBody
					title={ __( 'Image', 'leitvia-studio' ) }
					initialOpen={ !! imageId }
				>
					<p>
						{ __(
							'A small image in place of the icon, such as a product word mark. Beside the text it is decorative; without a text its alt text names the link.',
							'leitvia-studio'
						) }
					</p>
					<MediaUploadCheck>
						<MediaUpload
							allowedTypes={ [ 'image' ] }
							value={ imageId }
							onSelect={ ( media ) =>
								setAttributes( { imageId: media.id } )
							}
							render={ ( { open } ) => (
								<Button
									__next40pxDefaultSize
									variant="secondary"
									onClick={ open }
								>
									{ imageId
										? __(
												'Replace image',
												'leitvia-studio'
											)
										: __(
												'Choose image',
												'leitvia-studio'
											) }
								</Button>
							) }
						/>
					</MediaUploadCheck>
					{ imageId > 0 && (
						<Button
							__next40pxDefaultSize
							variant="link"
							isDestructive
							onClick={ () => setAttributes( { imageId: 0 } ) }
						>
							{ __( 'Remove image', 'leitvia-studio' ) }
						</Button>
					) }
				</PanelBody>
			</InspectorControls>
			<li
				{ ...useBlockProps( {
					className: 'wp-block-navigation-item',
				} ) }
			>
				{ image?.source_url ? (
					<img
						className="leitvia-menu-image"
						src={ image.source_url }
						alt=""
					/>
				) : (
					icon && <Svg name={ icon } />
				) }
				<RichText
					tagName="span"
					className="wp-block-navigation-item__content wp-block-navigation-item__label"
					aria-label={ __( 'Menu item text', 'leitvia-studio' ) }
					placeholder={ __( 'Add text…', 'leitvia-studio' ) }
					value={ label }
					onChange={ ( value ) => setAttributes( { label: value } ) }
					allowedFormats={ [] }
					withoutInteractiveFormatting
				/>
			</li>
		</>
	);
}
