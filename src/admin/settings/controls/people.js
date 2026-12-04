// Control "people": people of the organization with name, job, description, picture, profiles, topics and own page,
// as Organization::clean_people() keeps them.
import { __ } from '@wordpress/i18n';
import { TextControl, TextareaControl } from '@wordpress/components';
import { LinesControl } from './lines';
import { MediaControl } from './media';
import { PageSelect } from './pages';
import Rows from './rows';

export default function People( { field, value, onChange } ) {
	return (
		<Rows
			label={ field.label }
			help={ field.help }
			rows={ value ?? [] }
			blank={ {
				name: '',
				job_title: '',
				description: '',
				image: 0,
				same_as: [],
				knows_about: [],
				page: 0,
			} }
			/* translators: %d: number of the person in the list. */
			name={ __( 'Person %d', 'leitvia-studio' ) }
			add={ __( 'Add person', 'leitvia-studio' ) }
			onChange={ onChange }
		>
			{ ( row, change ) => (
				<>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Name', 'leitvia-studio' ) }
						value={ row.name }
						onChange={ ( name ) => change( { name } ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Job title', 'leitvia-studio' ) }
						value={ row.job_title }
						onChange={ ( jobTitle ) =>
							change( { job_title: jobTitle } )
						}
					/>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Description', 'leitvia-studio' ) }
						rows={ 3 }
						value={ row.description }
						onChange={ ( description ) =>
							change( { description } )
						}
					/>
					<MediaControl
						label={ __( 'Picture', 'leitvia-studio' ) }
						value={ row.image }
						onChange={ ( image ) => change( { image } ) }
					/>
					<LinesControl
						label={ __(
							'Profiles on other sites',
							'leitvia-studio'
						) }
						help={ __(
							'One address per line, starting with https://.',
							'leitvia-studio'
						) }
						value={ row.same_as }
						onChange={ ( sameAs ) => change( { same_as: sameAs } ) }
					/>
					<LinesControl
						label={ __( 'Knows about', 'leitvia-studio' ) }
						help={ __( 'One topic per line.', 'leitvia-studio' ) }
						value={ row.knows_about }
						onChange={ ( knowsAbout ) =>
							change( { knows_about: knowsAbout } )
						}
					/>
					<PageSelect
						label={ __(
							'Page about the person',
							'leitvia-studio'
						) }
						value={ row.page }
						onChange={ ( page ) => change( { page } ) }
					/>
				</>
			) }
		</Rows>
	);
}
