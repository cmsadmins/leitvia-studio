// DataForm with the controls of wp.components. The build of DataForm for WordPress brings an own copy of the
// components, whose instance IDs start at 0 again: its first switch or input got the ID of one of ours, so the label of
// one named the other. Every field gets its control from here instead, so no field type falls back to that copy.
// The controls keep the contract of DataForm: label hidden when the layout shows it, "(Required)" / "(Optional)",
// the message of the validity of a field with aria-invalid, and the rules min, max, pattern and length.
import { DataForm as Base } from '@wordpress/dataviews/wp';
import {
	CheckboxControl,
	RadioControl,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
	VisuallyHidden,
} from '@wordpress/components';
import { dateI18n, getDate } from '@wordpress/date';
import { __ } from '@wordpress/i18n';

// DataForm hands fields over with getValue and setValue (post meta, or { id: value }).
const change = ( field, data, onChange ) => ( value ) =>
	onChange( field.setValue( { item: data, value } ) );

const valueOf = ( field, data ) => field.getValue( { item: data } );

// The one message of a field that DataForm shows, in its order of rules (get-custom-validity of DataForm).
function messageOf( field, validity ) {
	const rules = field.isValid ?? {};
	if ( rules.required && validity?.required ) {
		return validity.required.message;
	}
	for ( const rule of [
		'pattern',
		'min',
		'max',
		'minLength',
		'maxLength',
	] ) {
		if ( rules[ rule ] && validity?.[ rule ] ) {
			return validity[ rule ].message;
		}
	}
	if ( rules.elements && validity?.elements ) {
		return validity.elements.message;
	}
	return validity?.custom?.message;
}

// Props every control shares: label with its mark, help with the description and the message of the validity.
function common( { field, validity, hideLabelFromVision, markWhenOptional } ) {
	const required = !! field.isValid?.required;
	let label = field.label;
	if ( required && ! markWhenOptional ) {
		label = `${ label } (${ __( 'Required', 'leitvia-studio' ) })`;
	} else if ( ! required && markWhenOptional ) {
		label = `${ label } (${ __( 'Optional', 'leitvia-studio' ) })`;
	}
	const message = messageOf( field, validity );
	const help =
		field.description || message ? (
			<>
				{ field.description }
				{ field.description && message ? ' ' : null }
				{ message && (
					<span role="alert" style={ { color: '#cc1818' } }>
						{ message }
					</span>
				) }
			</>
		) : undefined;
	return {
		label,
		help,
		hideLabelFromVision,
		invalid: message ? true : undefined,
		required: required || undefined,
	};
}

// Controls without a hidden label: the label stays for assistive technology.
const hidden = ( { label, hideLabelFromVision } ) =>
	hideLabelFromVision ? <VisuallyHidden>{ label }</VisuallyHidden> : label;

function Toggle( props ) {
	const { data, field, onChange } = props;
	const shared = common( props );
	return (
		<ToggleControl
			__nextHasNoMarginBottom
			label={ hidden( shared ) }
			help={ shared.help }
			checked={ !! valueOf( field, data ) }
			onChange={ change( field, data, onChange ) }
		/>
	);
}

function Checkbox( props ) {
	const { data, field, onChange } = props;
	const shared = common( props );
	return (
		<CheckboxControl
			__nextHasNoMarginBottom
			label={ hidden( shared ) }
			help={ shared.help }
			checked={ !! valueOf( field, data ) }
			onChange={ change( field, data, onChange ) }
		/>
	);
}

function Radio( props ) {
	const { data, field, onChange } = props;
	const { label, help, hideLabelFromVision, invalid } = common( props );
	return (
		<RadioControl
			aria-invalid={ invalid }
			label={ label }
			help={ help }
			hideLabelFromVision={ hideLabelFromVision }
			selected={ valueOf( field, data ) }
			options={ field.elements }
			onChange={ change( field, data, onChange ) }
		/>
	);
}

function Select( props ) {
	const { data, field, onChange } = props;
	const { label, help, hideLabelFromVision, invalid, required } =
		common( props );
	const value = valueOf( field, data ) ?? '';
	const elements = field.elements ?? [];
	// An optional select (DataForm drops the elements rule then) or one without a valid value offers the empty choice.
	const options =
		! field.isValid?.elements ||
		! elements.some( ( element ) => element.value === value )
			? [ { value: '', label: '' }, ...elements ]
			: elements;
	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ label }
			help={ help }
			hideLabelFromVision={ hideLabelFromVision }
			aria-invalid={ invalid }
			aria-required={ required }
			value={ value }
			options={ options }
			onChange={ change( field, data, onChange ) }
		/>
	);
}

function Textarea( props ) {
	const { data, field, onChange } = props;
	const { label, help, hideLabelFromVision, invalid, required } =
		common( props );
	const rules = field.isValid ?? {};
	return (
		<TextareaControl
			__nextHasNoMarginBottom
			label={ label }
			help={ help }
			hideLabelFromVision={ hideLabelFromVision }
			aria-invalid={ invalid }
			aria-required={ required }
			minLength={ rules.minLength?.constraint }
			maxLength={ rules.maxLength?.constraint }
			value={ valueOf( field, data ) ?? '' }
			onChange={ change( field, data, onChange ) }
		/>
	);
}

// Single-line input of an HTML type. `toInput` shows the stored value, `fromInput` returns the value to store, or
// undefined to ignore an unfinished entry.
function input( type, { step, toInput = ( v ) => v, fromInput } = {} ) {
	return function Input( props ) {
		const { data, field, onChange } = props;
		const { label, help, hideLabelFromVision, invalid, required } =
			common( props );
		const rules = field.isValid ?? {};
		// Numbers and dates stay as they are; an ISO bound of a datetime is shown like the value.
		const bound = ( constraint ) =>
			constraint && 'datetime-local' === type
				? toInput( constraint )
				: constraint;
		return (
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				type={ type }
				label={ label }
				help={ help }
				hideLabelFromVision={ hideLabelFromVision }
				aria-invalid={ invalid }
				aria-required={ required }
				pattern={ rules.pattern?.constraint }
				minLength={ rules.minLength?.constraint }
				maxLength={ rules.maxLength?.constraint }
				min={ bound( rules.min?.constraint ) }
				max={ bound( rules.max?.constraint ) }
				step={ step }
				value={ toInput( valueOf( field, data ) ?? '' ) }
				onChange={ ( typed ) => {
					const value =
						fromInput && typed !== '' ? fromInput( typed ) : typed;
					if ( value !== undefined ) {
						change( field, data, onChange )( value );
					}
				} }
			/>
		);
	};
}

// A number goes out as a number, an emptied input as ''; an unfinished entry is ignored.
const numeric = ( parse ) => ( typed ) => {
	const number = parse( typed );
	return Number.isNaN( number ) ? undefined : number;
};

// The datetime goes out as an ISO string, the input shows it in the time zone of the site.
const SHOWN = 'Y-m-d\\TH:i';

const CONTROLS = {
	toggle: Toggle,
	boolean: Checkbox,
	radio: Radio,
	select: Select,
	textarea: Textarea,
	text: input( 'text' ),
	email: input( 'email' ),
	url: input( 'url' ),
	telephone: input( 'tel' ),
	integer: input( 'number', {
		step: 1,
		fromInput: numeric( ( typed ) => parseInt( typed, 10 ) ),
	} ),
	number: input( 'number', { step: 'any', fromInput: numeric( Number ) } ),
	date: input( 'date' ),
	time: input( 'time' ),
	datetime: input( 'datetime-local', {
		toInput: ( value ) =>
			value ? dateI18n( SHOWN, getDate( value ) ) : '',
		fromInput: ( typed ) => getDate( typed ).toISOString(),
	} ),
};

// A named control, else a choice for a field with elements, else the control of its type; components and types
// without one stay with DataForm.
const withControl = ( field ) => {
	let Edit = field.Edit;
	if ( 'string' === typeof Edit ) {
		Edit = CONTROLS[ Edit ] ?? Edit;
	} else if ( ! Edit ) {
		Edit = field.elements
			? CONTROLS[ field.elements.length > 3 ? 'select' : 'radio' ]
			: CONTROLS[ field.type ];
	}
	return Edit && Edit !== field.Edit ? { ...field, Edit } : field;
};

export function DataForm( { fields, ...props } ) {
	return <Base { ...props } fields={ fields.map( withControl ) } />;
}
