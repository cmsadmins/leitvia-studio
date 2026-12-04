// Fields of the type secret: a password input that never shows the stored key. Empty leaves the stored key as it is
// (undefined drops the edit), Remove sends null. The saved mask { set, last4 } is field.value (Secrets::mask()).
import { __, sprintf } from '@wordpress/i18n';
import { Button, Flex, TextControl } from '@wordpress/components';

export default function Secret( { field, value, onChange } ) {
	const saved = field.value ?? {};
	const removing = null === value;
	let placeholder = '';
	if ( saved.set && saved.last4 ) {
		placeholder = sprintf(
			/* translators: %s: last four characters of the saved key. */
			__( 'Saved, ends in %s', 'leitvia-studio' ),
			saved.last4
		);
	} else if ( saved.set ) {
		placeholder = __( 'Saved', 'leitvia-studio' );
	}
	return (
		<>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				type="password"
				autoComplete="off"
				label={ field.label }
				help={
					removing
						? __(
								'The saved key is removed when you save.',
								'leitvia-studio'
							)
						: field.help
				}
				placeholder={ placeholder }
				value={ 'string' === typeof value ? value : '' }
				onChange={ ( text ) => onChange( text || undefined ) }
			/>
			{ saved.set && ! removing && (
				<Flex justify="flex-start">
					<Button
						__next40pxDefaultSize
						variant="secondary"
						isDestructive
						onClick={ () => onChange( null ) }
						aria-label={ sprintf(
							/* translators: %s: label of the key field. */
							__( 'Remove: %s', 'leitvia-studio' ),
							field.label
						) }
					>
						{ __( 'Remove', 'leitvia-studio' ) }
					</Button>
				</Flex>
			) }
		</>
	);
}
