// Control "redirects": old addresses of the site with their new address and status, as Redirects::sanitize() keeps
// them. 410 says the page is gone and needs no new address.
import { __ } from '@wordpress/i18n';
import { SelectControl, TextControl } from '@wordpress/components';
import Rows from './rows';

// Redirects::STATUSES with their labels.
const STATUSES = [
	{ value: '301', label: __( 'Moved for good (301)', 'leitvia-studio' ) },
	{ value: '302', label: __( 'Moved for now (302)', 'leitvia-studio' ) },
	{ value: '410', label: __( 'Gone (410)', 'leitvia-studio' ) },
];

export default function Redirects( { field, value, onChange } ) {
	return (
		<Rows
			label={ field.label }
			help={ field.help }
			rows={ value ?? [] }
			blank={ { from: '', to: '', status: 301 } }
			/* translators: %d: number of the redirect in the list. */
			name={ __( 'Redirect %d', 'leitvia-studio' ) }
			add={ __( 'Add redirect', 'leitvia-studio' ) }
			onChange={ onChange }
		>
			{ ( row, change ) => (
				<>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Old address', 'leitvia-studio' ) }
						help={ __(
							'A path of this site, such as /old-page/.',
							'leitvia-studio'
						) }
						value={ row.from }
						onChange={ ( from ) => change( { from } ) }
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Status', 'leitvia-studio' ) }
						value={ String( row.status ?? 301 ) }
						options={ STATUSES }
						onChange={ ( status ) =>
							// A gone page keeps no new address, else the row is not saved.
							change( {
								status: Number( status ),
								...( '410' === status ? { to: '' } : {} ),
							} )
						}
					/>
					{ 410 !== Number( row.status ) && (
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'New address', 'leitvia-studio' ) }
							help={ __(
								'A path of this site, or an address starting with https://.',
								'leitvia-studio'
							) }
							value={ row.to ?? '' }
							onChange={ ( to ) => change( { to } ) }
						/>
					) }
				</>
			) }
		</Rows>
	);
}
