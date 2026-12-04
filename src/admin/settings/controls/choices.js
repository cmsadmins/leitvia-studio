// Control "choices": a list of fixed values (an array field whose items name an enum) as one checkbox per value in a
// group named by the field's label. The default of such array fields; the labels come from the field's labels.
import { useInstanceId } from '@wordpress/compose';
import { CheckboxControl } from '@wordpress/components';

export default function Choices( { field, value, onChange } ) {
	const help = `${ useInstanceId( Choices, 'leitvia-choices' ) }-help`;
	const options = field.items?.enum ?? [];
	const chosen = Array.isArray( value ) ? value : [];
	return (
		<fieldset
			className="leitvia-studio-settings__choices"
			aria-describedby={ field.help ? help : undefined }
		>
			<legend>{ field.label }</legend>
			{ options.map( ( option ) => (
				<CheckboxControl
					__nextHasNoMarginBottom
					key={ option }
					label={ field.labels?.[ option ] ?? option }
					checked={ chosen.includes( option ) }
					// The values keep the order of the enum.
					onChange={ ( on ) =>
						onChange(
							options.filter( ( item ) =>
								item === option ? on : chosen.includes( item )
							)
						)
					}
				/>
			) ) }
			{ field.help && (
				<p id={ help } className="components-base-control__help">
					{ field.help }
				</p>
			) }
		</fieldset>
	);
}
