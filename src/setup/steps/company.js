// Step 4: the register fields with wizard "company" (organization data for imprint, contact and structured data), on the
// controls of the settings screen, each with its help and doc link. Simple mode asks for the basic fields, expert mode
// for all; nothing is required.
import { __ } from '@wordpress/i18n';
import WizardFields from '../wizard-fields';

/**
 * @param {Object}                    props
 * @param {Object}                    props.draft  Draft.
 * @param {(partial: Object) => void} props.update Draft update.
 * @param {Object}                    props.data   Data of the wizard: fields.
 */
export default function Company( { draft, update, data } ) {
	return (
		<WizardFields
			step="company"
			title={ __( 'Company details', 'leitvia-studio' ) }
			draft={ draft }
			update={ update }
			fields={ data.fields }
		/>
	);
}
