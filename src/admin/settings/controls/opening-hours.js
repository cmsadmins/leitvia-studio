// Control "opening-hours": rows of days with the time the business opens and closes.
import { __ } from '@wordpress/i18n';
import { CheckboxControl, TextControl } from '@wordpress/components';
import Rows from './rows';

// Days of opening hours as schema.org names them (Organization::DAYS), with their labels.
export const DAYS = [
	[ 'Monday', __( 'Monday', 'leitvia-studio' ) ],
	[ 'Tuesday', __( 'Tuesday', 'leitvia-studio' ) ],
	[ 'Wednesday', __( 'Wednesday', 'leitvia-studio' ) ],
	[ 'Thursday', __( 'Thursday', 'leitvia-studio' ) ],
	[ 'Friday', __( 'Friday', 'leitvia-studio' ) ],
	[ 'Saturday', __( 'Saturday', 'leitvia-studio' ) ],
	[ 'Sunday', __( 'Sunday', 'leitvia-studio' ) ],
];

export default function OpeningHours( { field, value, onChange } ) {
	return (
		<Rows
			label={ field.label }
			help={ field.help }
			rows={ value ?? [] }
			blank={ { days: [], opens: '08:00', closes: '17:00' } }
			/* translators: %d: number of the row of opening hours. */
			name={ __( 'Opening hours %d', 'leitvia-studio' ) }
			add={ __( 'Add opening hours', 'leitvia-studio' ) }
			onChange={ onChange }
		>
			{ ( row, change ) => (
				<>
					<div className="leitvia-studio-settings__days">
						{ DAYS.map( ( [ day, label ] ) => (
							<CheckboxControl
								key={ day }
								__nextHasNoMarginBottom
								label={ label }
								checked={ row.days.includes( day ) }
								onChange={ ( checked ) =>
									change( {
										days: DAYS.map( ( [ d ] ) => d ).filter(
											( d ) =>
												d === day
													? checked
													: row.days.includes( d )
										),
									} )
								}
							/>
						) ) }
					</div>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="time"
						label={ __( 'Opens', 'leitvia-studio' ) }
						value={ row.opens }
						onChange={ ( opens ) => change( { opens } ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="time"
						label={ __( 'Closes', 'leitvia-studio' ) }
						value={ row.closes }
						onChange={ ( closes ) => change( { closes } ) }
					/>
				</>
			) }
		</Rows>
	);
}
