// Rows of a list setting, shared by the controls of consent providers, opening hours, people and redirects.
import { __, sprintf } from '@wordpress/i18n';
import { useRef } from '@wordpress/element';
import { speak } from '@wordpress/a11y';
import { Button, Flex } from '@wordpress/components';

/**
 * Rows of a list setting: each row a group with its fields and a remove button, below them a button that adds a row.
 * Adding and removing is announced; after removing, the focus goes to the add button.
 *
 * @param {Object}                                                                        props
 * @param {string}                                                                        props.label    Legend of the list.
 * @param {string}                                                                        props.help     Sentence below the legend.
 * @param {Object[]}                                                                      props.rows     Rows.
 * @param {Object}                                                                        props.blank    A new row.
 * @param {string}                                                                        props.name     Name of a row with %d for its number, such as "Provider %d".
 * @param {string}                                                                        props.add      Label of the add button.
 * @param {(rows: Object[]) => void}                                                      props.onChange Called with the rows.
 * @param {(row: Object, change: (changes: Object) => void) => import('react').ReactNode} props.children Fields of a row.
 */
export default function Rows( {
	label,
	help,
	rows,
	blank,
	name,
	add,
	onChange,
	children,
} ) {
	const addButton = useRef();
	const change = ( index ) => ( changes ) =>
		onChange(
			rows.map( ( row, i ) =>
				i === index ? { ...row, ...changes } : row
			)
		);
	return (
		<fieldset className="leitvia-studio-settings__rows">
			<legend>{ label }</legend>
			<p>{ help }</p>
			{ rows.map( ( row, index ) => {
				const rowName = sprintf( name, index + 1 );
				return (
					// The count in the key renews the rows after adding or removing one, so a text area never keeps
					// the text of the row that stood there before.
					<fieldset key={ `${ rows.length }-${ index }` }>
						<legend>{ rowName }</legend>
						{ children( row, change( index ) ) }
						<Flex justify="flex-start">
							<Button
								__next40pxDefaultSize
								variant="secondary"
								isDestructive
								onClick={ () => {
									onChange(
										rows.filter( ( _, i ) => i !== index )
									);
									speak(
										sprintf(
											/* translators: %s: name of a row, such as Provider 2. */
											__(
												'%s removed.',
												'leitvia-studio'
											),
											rowName
										)
									);
									addButton.current?.focus();
								} }
							>
								{ sprintf(
									/* translators: %s: name of a row, such as Provider 2. */
									__( 'Remove %s', 'leitvia-studio' ),
									rowName
								) }
							</Button>
						</Flex>
					</fieldset>
				);
			} ) }
			<Flex justify="flex-start">
				<Button
					ref={ addButton }
					__next40pxDefaultSize
					variant="secondary"
					onClick={ () => {
						onChange( [ ...rows, blank ] );
						speak(
							sprintf(
								/* translators: %s: name of a row, such as Provider 2. */
								__( '%s added.', 'leitvia-studio' ),
								sprintf( name, rows.length + 1 )
							)
						);
					} }
				>
					{ add }
				</Button>
			</Flex>
		</fieldset>
	);
}
