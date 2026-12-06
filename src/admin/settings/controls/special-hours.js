// Control "special-hours": rows of dates (from, to) with their own hours, or closed all day.
import { __ } from '@wordpress/i18n';
import { CheckboxControl, TextControl } from '@wordpress/components';
import Rows from './rows';

export default function SpecialHours( { field, value, onChange } ) {
	return (
		<Rows
			label={ field.label }
			help={ field.help }
			rows={ value ?? [] }
			blank={ {
				from: '',
				to: '',
				closed: true,
				opens: '',
				closes: '',
				label: '',
			} }
			/* translators: %d: number of the row of special hours. */
			name={ __( 'Special hours %d', 'leitvia-studio' ) }
			add={ __( 'Add special hours', 'leitvia-studio' ) }
			onChange={ onChange }
		>
			{ ( row, change ) => (
				<>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Name (for example Easter)',
							'leitvia-studio'
						) }
						value={ row.label }
						onChange={ ( label ) => change( { label } ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="date"
						label={ __( 'From', 'leitvia-studio' ) }
						value={ row.from }
						onChange={ ( from ) => change( { from } ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="date"
						label={ __(
							'To (empty: the same day)',
							'leitvia-studio'
						) }
						value={ row.to }
						onChange={ ( to ) => change( { to } ) }
					/>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __( 'Closed', 'leitvia-studio' ) }
						checked={ !! row.closed }
						onChange={ ( closed ) => change( { closed } ) }
					/>
					{ ! row.closed && (
						<>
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
				</>
			) }
		</Rows>
	);
}
