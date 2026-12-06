// Recipes screen: every registered recipe as a card; ?recipe=<name> opens the panel of that recipe.
import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { getQueryArg } from '@wordpress/url';
import { errorText } from '../common';
import { notify } from '../notify';
import RecipeList from '../recipes/list';
import '../recipes/style.scss';

export const title = __( 'Recipes', 'leitvia-studio' );

export const intro = __(
	'A recipe sets up pages, header, footer, navigation, style and the front page in one go.',
	'leitvia-studio'
);

export default function Recipes() {
	const [ items, setItems ] = useState( null );

	useEffect( () => {
		apiFetch( { path: '/leitvia-studio/v1/recipes' } )
			.then( setItems )
			.catch( ( error ) => {
				setItems( [] );
				notify(
					'error',
					errorText(
						error,
						__(
							'The recipes could not be loaded.',
							'leitvia-studio'
						)
					)
				);
			} );
	}, [] );

	return (
		<RecipeList
			items={ items }
			initial={ getQueryArg( window.location.href, 'recipe' ) ?? '' }
		/>
	);
}
