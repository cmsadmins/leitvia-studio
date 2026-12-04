// Control "page": a published page for an integer field, or a list of them for an array field.
import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { decodeEntities } from '@wordpress/html-entities';
import { CheckboxControl, SelectControl } from '@wordpress/components';

/**
 * Loads a REST collection once: null while loading, then the items (empty on an error).
 *
 * @param {string} path REST path.
 * @return {Array|null} Items.
 */
export function useCollection( path ) {
	const [ items, setItems ] = useState( null );
	useEffect( () => {
		apiFetch( { path } )
			.then( setItems )
			.catch( () => setItems( [] ) );
	}, [ path ] );
	return items;
}

const usePages = () =>
	useCollection(
		'/wp/v2/pages?per_page=100&status=publish&_fields=id,title&orderby=title&order=asc'
	);

const titleOf = ( page ) =>
	decodeEntities( page.title.rendered ) || `#${ page.id }`;

/**
 * One published page, or none.
 *
 * @param {Object}               props
 * @param {string}               props.label    Label.
 * @param {string}               [props.help]   Help text.
 * @param {number}               props.value    Page ID, 0 for none.
 * @param {(id: number) => void} props.onChange Called with the page ID.
 */
export function PageSelect( { label, help, value, onChange } ) {
	const pages = usePages();
	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ label }
			help={ help }
			value={ String( value ?? 0 ) }
			options={ [
				{ label: __( 'None', 'leitvia-studio' ), value: '0' },
				...( pages ?? [] ).map( ( page ) => ( {
					label: titleOf( page ),
					value: String( page.id ),
				} ) ),
			] }
			onChange={ ( id ) => onChange( Number( id ) ) }
		/>
	);
}

function PageList( { field, value, onChange } ) {
	const pages = usePages();
	const ids = value ?? [];
	return (
		<fieldset className="leitvia-studio-settings__choices">
			<legend>{ field.label }</legend>
			<p>{ field.help }</p>
			{ ( pages ?? [] ).map( ( page ) => (
				<CheckboxControl
					key={ page.id }
					__nextHasNoMarginBottom
					label={ titleOf( page ) }
					checked={ ids.includes( page.id ) }
					onChange={ ( checked ) =>
						onChange(
							checked
								? [ ...ids, page.id ]
								: ids.filter( ( id ) => id !== page.id )
						)
					}
				/>
			) ) }
		</fieldset>
	);
}

export default function Page( { field, value, onChange } ) {
	return 'array' === field.type ? (
		<PageList field={ field } value={ value } onChange={ onChange } />
	) : (
		<PageSelect
			label={ field.label }
			help={ field.help }
			value={ value }
			onChange={ onChange }
		/>
	);
}
