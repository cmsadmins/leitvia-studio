// Control "textarea": a text of several lines, such as the content of a file, for string fields that name it.
import { TextareaControl } from '@wordpress/components';

export default function Textarea( { field, value, onChange } ) {
	return (
		<TextareaControl
			__nextHasNoMarginBottom
			label={ field.label }
			help={ field.help }
			rows={ 6 }
			value={ value ?? '' }
			onChange={ onChange }
		/>
	);
}
