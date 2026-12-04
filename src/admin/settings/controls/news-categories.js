// Control "news-categories": empty means every post is news; "Only these categories" shows the category list.
import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { CheckboxControl, RadioControl } from '@wordpress/components';
import { useCollection } from './pages';

export default function NewsCategories( { field, value, onChange } ) {
	const ids = value ?? [];
	const [ only, setOnly ] = useState( ids.length > 0 );
	const categories = useCollection(
		'/wp/v2/categories?per_page=100&_fields=id,name&orderby=name'
	);
	return (
		<fieldset className="leitvia-studio-settings__choices">
			{ /* Own id: radio controls of DataForm count their ids apart from this one, so both started at
			inspector-radio-control-0 and the options took the labels of the other group. */ }
			<RadioControl
				id="leitvia-news-categories"
				label={ field.label }
				help={ field.help }
				selected={ only ? 'only' : 'all' }
				options={ [
					{
						label: __( 'All posts', 'leitvia-studio' ),
						value: 'all',
					},
					{
						label: __( 'Only these categories', 'leitvia-studio' ),
						value: 'only',
					},
				] }
				onChange={ ( choice ) => {
					setOnly( 'only' === choice );
					if ( 'all' === choice ) {
						onChange( [] );
					}
				} }
			/>
			{ only &&
				( categories ?? [] ).map( ( category ) => (
					<CheckboxControl
						key={ category.id }
						__nextHasNoMarginBottom
						label={ decodeEntities( category.name ) }
						checked={ ids.includes( category.id ) }
						onChange={ ( checked ) =>
							onChange(
								checked
									? [ ...ids, category.id ]
									: ids.filter( ( id ) => id !== category.id )
							)
						}
					/>
				) ) }
		</fieldset>
	);
}
