// Preview of a change package: the live page and the page with the open steps applied, side by side from 1200 px,
// one at a time with a switch below. Both are the front end in an iframe; the server applies the package in memory
// only for a signed link and a person who may edit the page (Preview::links()), nothing is saved.
import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { useMediaQuery } from '@wordpress/compose';
import {
	ExternalLink,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalToggleGroupControl as ToggleGroupControl,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';

/**
 * @param {Object}      props
 * @param {Object|null} props.previews Live address (before, may be null) and preview address (after, may be '').
 * @param {boolean}     props.open     Whether steps wait for a decision; without a preview it says when to look.
 */
export default function PackagePreview( { previews, open } ) {
	const wide = useMediaQuery( '(min-width: 1200px)' );
	const [ side, setSide ] = useState( 'after' );
	if ( ! previews?.after ) {
		return open ? (
			<p>
				{ __(
					'There is no preview of this change yet. You see the result after you apply it.',
					'leitvia-studio'
				) }
			</p>
		) : null;
	}
	const frames = {
		before: [ previews.before, __( 'Before', 'leitvia-studio' ) ],
		after: [ previews.after, __( 'After', 'leitvia-studio' ) ],
	};
	let shown = [ side ];
	if ( ! previews.before ) {
		shown = [ 'after' ];
	} else if ( wide ) {
		shown = [ 'before', 'after' ];
	}
	return (
		<section
			className="leitvia-studio-inbox__preview"
			aria-labelledby="leitvia-studio-inbox-preview"
		>
			<h3 id="leitvia-studio-inbox-preview">
				{ __( 'Preview', 'leitvia-studio' ) }
			</h3>
			<p>
				<ExternalLink href={ previews.after }>
					{ __( 'Open preview', 'leitvia-studio' ) }
				</ExternalLink>
			</p>
			{ previews.before && ! wide && (
				<ToggleGroupControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					isBlock
					label={ __( 'Show the page', 'leitvia-studio' ) }
					value={ side }
					onChange={ setSide }
				>
					{ Object.entries( frames ).map(
						( [ value, [ , label ] ] ) => (
							<ToggleGroupControlOption
								key={ value }
								value={ value }
								label={ label }
							/>
						)
					) }
				</ToggleGroupControl>
			) }
			<div className="leitvia-studio-inbox__frames">
				{ shown.map( ( key ) => (
					<figure key={ key }>
						<figcaption>{ frames[ key ][ 1 ] }</figcaption>
						<iframe
							src={ frames[ key ][ 0 ] }
							title={
								'before' === key
									? __(
											'The page before the change',
											'leitvia-studio'
										)
									: __(
											'The page after the change',
											'leitvia-studio'
										)
							}
							// The page holds text of an agent: no script of it runs in the session of the person.
							sandbox="allow-same-origin"
						/>
					</figure>
				) ) }
			</div>
		</section>
	);
}
