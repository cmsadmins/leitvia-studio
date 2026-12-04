// Control "lines": a list of texts as a text area with one entry per line. Also the default of array fields without a
// control of their own.
import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { TextareaControl } from '@wordpress/components';

// Entries as lines; null for a value that is no list of texts, which the control must not overwrite.
const linesOf = ( value ) => {
	if ( undefined === value || null === value ) {
		return [];
	}
	return Array.isArray( value ) &&
		value.every( ( line ) => 'string' === typeof line )
		? value
		: null;
};

/**
 * A list of texts as a text area with one entry per line. The text stays as typed while the list leaves out empty
 * lines, so a new line can be started.
 *
 * @param {Object}                    props
 * @param {string}                    props.label    Label.
 * @param {string}                    props.help     Help text.
 * @param {string[]}                  props.value    Entries.
 * @param {(value: string[]) => void} props.onChange Called with the entries.
 */
export function LinesControl( { label, help, value, onChange } ) {
	const lines = linesOf( value );
	const [ text, setText ] = useState( ( lines ?? [] ).join( '\n' ) );
	if ( null === lines ) {
		// Shown read-only, so a save never replaces a value the control cannot read.
		return (
			<TextareaControl
				__nextHasNoMarginBottom
				label={ label }
				help={ __(
					'This setting cannot be shown as lines here. It stays as it is.',
					'leitvia-studio'
				) }
				rows={ 3 }
				value=""
				readOnly
				onChange={ () => {} }
			/>
		);
	}
	return (
		<TextareaControl
			__nextHasNoMarginBottom
			label={ label }
			help={ help }
			rows={ 3 }
			value={ text }
			onChange={ ( next ) => {
				setText( next );
				onChange(
					next
						.split( '\n' )
						.map( ( line ) => line.trim() )
						.filter( Boolean )
				);
			} }
		/>
	);
}

export default function Lines( { field, value, onChange } ) {
	return (
		<LinesControl
			label={ field.label }
			help={ field.help }
			value={ value }
			onChange={ onChange }
		/>
	);
}
