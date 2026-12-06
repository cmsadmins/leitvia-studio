// Technical diff of one step: every entry with its ID, block type and changed attributes, folded by default under
// "Technical details"; the plain list in fields.js is what a person reads first.
import { __, sprintf } from '@wordpress/i18n';
import More from '../../more';
import { changeLabel } from '../common';

/**
 * An attribute of a diff entry with its value: before → after, or the one side there is.
 *
 * @param {string} name   Attribute name.
 * @param {Object} values Before and after as text, may be missing.
 * @return {string} Text.
 */
const attributeText = ( name, values ) => {
	const sides = [ values?.before, values?.after ].filter( Boolean );
	return sides.length ? `${ name }: ${ sides.join( ' → ' ) }` : name;
};

/**
 * @param {Object} props
 * @param {Object} props.item Operation with diff.
 */
export default function Technical( { item } ) {
	if ( ! item.diff?.length ) {
		return null;
	}
	return (
		// More (details and summary) instead of PanelBody: its title is always an h2, inside a step (h4) that skips levels.
		<div className="leitvia-studio-inbox__technical">
			<More summary={ __( 'Technical details', 'leitvia-studio' ) }>
				<div className="leitvia-studio-inbox__diff">
					<table className="widefat striped">
						<caption>
							{ sprintf(
								/* translators: %d: step number. */
								__( 'Changes of step %d', 'leitvia-studio' ),
								item.id
							) }
						</caption>
						<thead>
							<tr>
								<th scope="col">
									{ __( 'Change', 'leitvia-studio' ) }
								</th>
								<th scope="col">
									{ __( 'Block or field', 'leitvia-studio' ) }
								</th>
								<th scope="col">
									{ __( 'Before', 'leitvia-studio' ) }
								</th>
								<th scope="col">
									{ __( 'After', 'leitvia-studio' ) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ item.diff.map( ( change, index ) => (
								<tr key={ index }>
									<td>
										{ changeLabel( change.change ) }
										{ change.attrs_changed?.length > 0 && (
											<>
												<br />
												{ sprintf(
													/* translators: %s: list of attribute names. */
													__(
														'Attributes: %s',
														'leitvia-studio'
													),
													change.attrs_changed
														.map( ( name ) =>
															attributeText(
																name,
																change.attrs?.[
																	name
																]
															)
														)
														.join( ', ' )
												) }
											</>
										) }
									</td>
									<td>
										<code>{ change.id }</code>
										{ change.block && (
											<>
												<br />
												<code>{ change.block }</code>
											</>
										) }
									</td>
									<td>{ change.before_text }</td>
									<td>{ change.after_text }</td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			</More>
		</div>
	);
}
