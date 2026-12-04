// Image from the media library for fields of the type media: an attachment ID, 0 for none. Uses the media modal of
// core (wp_enqueue_media() on the Settings screen, Admin::enqueue()).
import { __, sprintf } from '@wordpress/i18n';
import { useRef } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { Button, Flex } from '@wordpress/components';

/**
 * @param {Object}               props
 * @param {string}               props.label    Label.
 * @param {string}               [props.help]   Help text.
 * @param {number}               props.value    Attachment ID.
 * @param {(id: number) => void} props.onChange Called with the attachment ID.
 */
export function MediaControl( { label, help, value, onChange } ) {
	const id = Number( value ) || 0;
	const frame = useRef();
	// The modal outlives a render; its select handler calls the current onChange.
	const change = useRef();
	change.current = onChange;
	const image = useSelect(
		( select ) => ( id ? select( coreStore ).getMedia( id ) : null ),
		[ id ]
	);
	const open = ( event ) => {
		const button = event.currentTarget;
		if ( ! frame.current ) {
			frame.current = window.wp.media( {
				title: label,
				library: { type: 'image' },
				multiple: false,
			} );
			frame.current.on( 'select', () =>
				change.current(
					frame.current.state().get( 'selection' ).first().id
				)
			);
		}
		// Selection and Escape both close the modal; the focus goes back to the button either way.
		frame.current.off( 'close' ).on( 'close', () => button.focus() );
		frame.current.open();
	};
	return (
		<fieldset className="leitvia-studio-settings__choices">
			<legend>{ label }</legend>
			{ help && <p>{ help }</p> }
			{ image && (
				<img
					className="leitvia-studio-settings__image"
					src={
						image.media_details?.sizes?.thumbnail?.source_url ??
						image.source_url
					}
					alt={ image.alt_text }
				/>
			) }
			<Flex justify="flex-start" wrap>
				{ window.wp?.media && (
					<Button
						__next40pxDefaultSize
						variant="secondary"
						onClick={ open }
					>
						{ id
							? __( 'Replace image', 'leitvia-studio' )
							: __( 'Select image', 'leitvia-studio' ) }
					</Button>
				) }
				{ id > 0 && (
					<Button
						__next40pxDefaultSize
						variant="tertiary"
						isDestructive
						onClick={ () => onChange( 0 ) }
						aria-label={ sprintf(
							/* translators: %s: label of the image field, such as Logo for search engines. */
							__( 'Remove image: %s', 'leitvia-studio' ),
							label
						) }
					>
						{ __( 'Remove image', 'leitvia-studio' ) }
					</Button>
				) }
			</Flex>
		</fieldset>
	);
}

export default function Media( { field, value, onChange } ) {
	return (
		<MediaControl
			label={ field.label }
			help={ field.help }
			value={ value }
			onChange={ onChange }
		/>
	);
}
