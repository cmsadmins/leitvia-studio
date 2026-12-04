// Control "consent-providers": providers of the block Embed behind consent with name, hosts, purpose and privacy policy.
import { __ } from '@wordpress/i18n';
import { TextControl } from '@wordpress/components';
import { LinesControl } from './lines';
import Rows from './rows';

export default function ConsentProviders( { field, value, onChange } ) {
	return (
		<Rows
			label={ field.label }
			help={ field.help }
			rows={ value ?? [] }
			blank={ {
				key: '',
				label: '',
				hosts: [],
				purpose: '',
				privacy: '',
			} }
			/* translators: %d: number of the provider in the list. */
			name={ __( 'Provider %d', 'leitvia-studio' ) }
			add={ __( 'Add provider', 'leitvia-studio' ) }
			onChange={ onChange }
		>
			{ ( row, change ) => (
				<>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Name', 'leitvia-studio' ) }
						value={ row.label }
						onChange={ ( label ) => change( { label } ) }
					/>
					<LinesControl
						label={ __( 'Hosts', 'leitvia-studio' ) }
						help={ __(
							'One host name per line, such as planner.example.com; its subdomains count too.',
							'leitvia-studio'
						) }
						value={ row.hosts }
						onChange={ ( hosts ) => change( { hosts } ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Purpose', 'leitvia-studio' ) }
						help={ __(
							'One sentence for the placeholder, shown before the sentence on the data the provider receives.',
							'leitvia-studio'
						) }
						value={ row.purpose }
						onChange={ ( purpose ) => change( { purpose } ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="url"
						label={ __(
							'Privacy policy of the provider',
							'leitvia-studio'
						) }
						help={ __(
							'Address starting with https://.',
							'leitvia-studio'
						) }
						value={ row.privacy }
						onChange={ ( privacy ) => change( { privacy } ) }
					/>
				</>
			) }
		</Rows>
	);
}
