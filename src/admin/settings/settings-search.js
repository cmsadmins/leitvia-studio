// Search over the settings of both levels as a combobox: the results are a listbox below the field, arrow keys move
// through them, Enter opens one, Escape empties the field. Each result names its section and, for expert settings, the
// level; opening one never changes the mode.
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { speak } from '@wordpress/a11y';
import { useInstanceId } from '@wordpress/compose';
import { SearchControl } from '@wordpress/components';
import { searchFields } from './model.mjs';

/**
 * @param {Object}                                              props
 * @param {Object[]}                                            props.sections Sections of the settings data.
 * @param {(hit: {sectionId: string, fieldId: string}) => void} props.onPick   Opens a result.
 */
export default function SettingsSearch( { sections, onPick } ) {
	const [ query, setQuery ] = useState( '' );
	const [ active, setActive ] = useState( 0 );
	const id = useInstanceId( SettingsSearch, 'leitvia-settings-search' );
	const hits = searchFields( sections, query );
	const open = query.trim().length >= 2;
	const expert = hits.filter( ( hit ) => 'expert' === hit.level ).length;
	const titles = Object.fromEntries(
		sections.map( ( section ) => [ section.id, section.title ] )
	);

	let found = '';
	if ( open ) {
		found = hits.length
			? sprintf(
					/* translators: 1: number of results, 2: how many of them are expert settings. */
					_n(
						'%1$d result, %2$d of them in expert mode',
						'%1$d results, %2$d of them in expert mode',
						hits.length,
						'leitvia-studio'
					),
					hits.length,
					expert
				)
			: __( 'No settings found.', 'leitvia-studio' );
	}

	// Spoken through the live region of core, which is on the page before the first search; a region that appears with
	// its text stays silent. Half a second after the last key, so typing does not cut the announcement off.
	useEffect( () => {
		if ( ! found ) {
			return undefined;
		}
		const timer = setTimeout( () => speak( found ), 500 );
		return () => clearTimeout( timer );
	}, [ found ] );

	const pick = ( hit ) => {
		setQuery( '' );
		onPick( hit );
	};

	const onKeyDown = ( event ) => {
		if ( 'Escape' === event.key ) {
			setQuery( '' );
			return;
		}
		if ( ! hits.length ) {
			return;
		}
		const step = { ArrowDown: 1, ArrowUp: -1 }[ event.key ];
		if ( step ) {
			event.preventDefault();
			setActive( ( active + step + hits.length ) % hits.length );
		} else if ( 'Enter' === event.key ) {
			event.preventDefault();
			pick( hits[ active ] );
		}
	};

	return (
		<div className="leitvia-studio-search">
			<SearchControl
				__nextHasNoMarginBottom
				label={ __( 'Search settings', 'leitvia-studio' ) }
				placeholder={ __( 'Search settings', 'leitvia-studio' ) }
				value={ query }
				onChange={ ( next ) => {
					setQuery( next );
					setActive( 0 );
				} }
				onKeyDown={ onKeyDown }
				role="combobox"
				aria-autocomplete="list"
				aria-expanded={ open && hits.length > 0 }
				aria-controls={
					open && hits.length ? `${ id }-list` : undefined
				}
				aria-activedescendant={
					open && hits.length ? `${ id }-${ active }` : undefined
				}
			/>
			{ open && (
				<div className="leitvia-studio-search__results">
					{ hits.length > 0 && (
						<ul
							role="listbox"
							id={ `${ id }-list` }
							aria-label={ __(
								'Settings found',
								'leitvia-studio'
							) }
						>
							{ hits.map( ( hit, index ) => (
								// Keyboard use goes through the search field (aria-activedescendant); the click is for the mouse.
								// eslint-disable-next-line jsx-a11y/click-events-have-key-events
								<li
									key={ `${ hit.sectionId }.${ hit.fieldId }` }
									id={ `${ id }-${ index }` }
									role="option"
									aria-selected={ index === active }
									className={
										index === active
											? 'is-active'
											: undefined
									}
									// Keeps the focus in the search field until the click opens the result.
									onMouseDown={ ( event ) =>
										event.preventDefault()
									}
									onClick={ () => pick( hit ) }
								>
									<strong>{ hit.label }</strong>
									{ 'expert' === hit.level && (
										<span className="leitvia-studio-search__level">
											{ __( 'Expert', 'leitvia-studio' ) }
										</span>
									) }
									<small>{ titles[ hit.sectionId ] }</small>
								</li>
							) ) }
						</ul>
					) }
					<p>{ found }</p>
				</div>
			) }
		</div>
	);
}
