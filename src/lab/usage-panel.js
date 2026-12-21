// Lab panel "Usage": where the pattern is used and which patterns it uses. Two linked lists in both directions are
// the dependency graph; they stay usable with a screen reader. Each page links to the section of the pattern as the
// active theme shows it and names the links and images its copy changed, before the pattern is approved.
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { Flex, Spinner, VisuallyHidden } from '@wordpress/components';
import { labUrl, statusLabel } from './common';
import { notify } from '../admin/notify';

// What the copy of the pattern on a page changed: links and images only there, and those of the pattern it lacks.
function Differences( { differs } ) {
	const rows = [
		[
			differs.links.page,
			/* translators: %s: link targets, separated by commas. */
			__( 'Links only on this page: %s', 'leitvia-studio' ),
		],
		[
			differs.links.pattern,
			/* translators: %s: link targets, separated by commas. */
			__( 'Links only in the pattern: %s', 'leitvia-studio' ),
		],
		[
			differs.images.page,
			/* translators: %s: image addresses, separated by commas. */
			__( 'Images only on this page: %s', 'leitvia-studio' ),
		],
		[
			differs.images.pattern,
			/* translators: %s: image addresses, separated by commas. */
			__( 'Images only in the pattern: %s', 'leitvia-studio' ),
		],
	].filter( ( [ values ] ) => values.length );
	if ( ! rows.length ) {
		return null;
	}
	return (
		<ul className="leitvia-studio-usage">
			{ rows.map( ( [ values, text ] ) => (
				<li key={ text }>{ sprintf( text, values.join( ', ' ) ) }</li>
			) ) }
		</ul>
	);
}

export default function UsagePanel( { pattern } ) {
	const [ data, setData ] = useState( null );

	useEffect( () => {
		apiFetch( {
			path: addQueryArgs( '/leitvia-studio/v1/usage', {
				ref: pattern.ref,
			} ),
		} )
			.then( setData )
			.catch( ( error ) =>
				notify(
					'error',
					error.message ??
						__( 'The usage could not be loaded.', 'leitvia-studio' )
				)
			);
	}, [ pattern.ref ] );

	if ( ! data ) {
		return <Spinner />;
	}

	return (
		<Flex direction="column" justify="flex-start" gap={ 4 } align="stretch">
			{ ! data.index_built && (
				<p>
					{ __(
						'The usage index lists which posts and pages use each pattern. It is not complete yet; build it in the pattern gallery to see every use.',
						'leitvia-studio'
					) }
				</p>
			) }
			<h4 className="leitvia-studio-usage__heading">
				{ __( 'Used in', 'leitvia-studio' ) }
			</h4>
			{ data.used_by.length ? (
				<ul className="leitvia-studio-usage">
					{ data.used_by.map( ( item ) => (
						<li key={ `${ item.type }:${ item.id }` }>
							{ item.edit_url ? (
								<a href={ item.edit_url }>
									{ item.title ||
										__( '(no title)', 'leitvia-studio' ) }
								</a>
							) : (
								item.title ||
								__( '(no title)', 'leitvia-studio' )
							) }{ ' ' }
							{ sprintf(
								/* translators: 1: content type, 2: publishing status. */
								__( '(%1$s, %2$s)', 'leitvia-studio' ),
								item.type_label,
								item.status_label
							) }
							{ item.url && (
								<>
									{ ' ' }
									<a href={ item.url }>
										{ __(
											'View the section',
											'leitvia-studio'
										) }
										<VisuallyHidden>
											{ ' ' }
											{ item.title }
										</VisuallyHidden>
									</a>
								</>
							) }
							{ item.differs && (
								<Differences differs={ item.differs } />
							) }
						</li>
					) ) }
				</ul>
			) : (
				<p>
					{ __(
						'This pattern is not used anywhere yet.',
						'leitvia-studio'
					) }
				</p>
			) }
			{ data.used_by_more && (
				<p>
					{ __(
						'More than 100 posts use this pattern; the list shows the first 100.',
						'leitvia-studio'
					) }
				</p>
			) }
			<h4 className="leitvia-studio-usage__heading">
				{ __( 'Uses', 'leitvia-studio' ) }
			</h4>
			{ data.uses.length ? (
				<ul className="leitvia-studio-usage">
					{ data.uses.map( ( item ) => (
						<li key={ item.ref }>
							<a href={ labUrl( item.ref ) }>{ item.title }</a>{ ' ' }
							{ sprintf(
								/* translators: %s: effective status. */
								__( '(%s)', 'leitvia-studio' ),
								statusLabel(
									item.effective_status,
									item.effective_status_label
								)
							) }
							{ item.replaced_by && (
								<>
									{ ' ' }
									{ __(
										'Replace with',
										'leitvia-studio'
									) }{ ' ' }
									<a href={ labUrl( item.replaced_by ) }>
										{ item.replaced_by_title }
									</a>
								</>
							) }
						</li>
					) ) }
				</ul>
			) : (
				<p>
					{ __(
						'This pattern uses no other patterns.',
						'leitvia-studio'
					) }
				</p>
			) }
		</Flex>
	);
}
