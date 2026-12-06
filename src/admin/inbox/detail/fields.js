// What a step changes, in plain words: one row per changed field or block with its name ("Title", "Paragraph 2",
// "Written by AI"), before and after. The server names the fields and leaves out empty and unchanged ones
// (Diff::fields()); global styles show the colors and fonts that change instead.
import { __, sprintf } from '@wordpress/i18n';
import { changeLabel } from '../common';

/**
 * @param {Object} props
 * @param {Object} props.item Operation with fields.
 */
export function Fields( { item } ) {
	if ( item.diff_error ) {
		return (
			<p>
				{ __(
					'The changes of this step cannot be shown. Use the preview.',
					'leitvia-studio'
				) }
			</p>
		);
	}
	if ( ! item.diff?.length ) {
		return null;
	}
	if ( ! item.fields?.length ) {
		return (
			<p>
				{ __(
					'No text changes in this step, only layout or settings. The technical details list them.',
					'leitvia-studio'
				) }
			</p>
		);
	}
	return (
		<div className="leitvia-studio-inbox__diff">
			<table className="widefat striped">
				<caption>
					{ sprintf(
						/* translators: %d: step number. */
						__( 'What step %d changes', 'leitvia-studio' ),
						item.id
					) }
				</caption>
				<thead>
					<tr>
						<th scope="col">{ __( 'Field', 'leitvia-studio' ) }</th>
						<th scope="col">
							{ __( 'Before', 'leitvia-studio' ) }
						</th>
						<th scope="col">{ __( 'After', 'leitvia-studio' ) }</th>
					</tr>
				</thead>
				<tbody>
					{ item.fields.map( ( field ) => (
						<tr key={ field.key }>
							<th scope="row">
								{ field.label }
								{ 'changed' !== field.change && (
									<span className="leitvia-studio-inbox__change">
										{ changeLabel( field.change ) }
									</span>
								) }
							</th>
							<td>{ field.before }</td>
							<td>{ field.after }</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

/**
 * One side of a preset change: a swatch for colors, always with the value as text.
 *
 * @param {Object}  props       Props.
 * @param {string}  props.value Hex color or font family, '' when missing.
 * @param {boolean} props.color Whether the value is a color.
 */
function Value( { value, color } ) {
	if ( ! value ) {
		return __( 'none', 'leitvia-studio' );
	}
	return (
		<>
			{ color && (
				<span
					className="leitvia-studio-inbox__swatch"
					style={ { background: value } }
					aria-hidden="true"
				/>
			) }
			<code>{ value }</code>
		</>
	);
}

/**
 * Global styles in words: what the operation activates and the colors and fonts that change.
 *
 * @param {Object} props      Props.
 * @param {Object} props.item Operation with styles.
 */
export function StylesSummary( { item } ) {
	const { token_set: set, colors = [], fonts = [] } = item.styles;
	const tables = [
		[
			colors,
			true,
			/* translators: %d: step number. */
			__( 'Colors that change with step %d', 'leitvia-studio' ),
			__( 'Color', 'leitvia-studio' ),
		],
		[
			fonts,
			false,
			/* translators: %d: step number. */
			__( 'Fonts that change with step %d', 'leitvia-studio' ),
			__( 'Font', 'leitvia-studio' ),
		],
	];
	return (
		<>
			<p>
				{ set
					? sprintf(
							/* translators: %s: title of a token set. */
							__(
								'Activates the token set %s. Colors, fonts and spacing of the whole site change; check the preview before you apply.',
								'leitvia-studio'
							),
							set
						)
					: __(
							'Changes the global styles. Colors, fonts and spacing of the whole site can change; check the preview before you apply.',
							'leitvia-studio'
						) }
			</p>
			{ tables.map(
				( [ rows, color, caption, label ] ) =>
					rows.length > 0 && (
						<div
							className="leitvia-studio-inbox__diff"
							key={ label }
						>
							<table className="widefat striped">
								<caption>
									{ sprintf( caption, item.id ) }
								</caption>
								<thead>
									<tr>
										<th scope="col">{ label }</th>
										<th scope="col">
											{ __( 'Before', 'leitvia-studio' ) }
										</th>
										<th scope="col">
											{ __( 'After', 'leitvia-studio' ) }
										</th>
									</tr>
								</thead>
								<tbody>
									{ rows.map( ( row ) => (
										<tr key={ row.slug }>
											<th scope="row">{ row.name }</th>
											<td>
												<Value
													value={ row.before }
													color={ color }
												/>
											</td>
											<td>
												<Value
													value={ row.after }
													color={ color }
												/>
											</td>
										</tr>
									) ) }
								</tbody>
							</table>
						</div>
					)
			) }
		</>
	);
}
