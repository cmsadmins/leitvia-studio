// After the run: the pages are ready, the checklist with links to what the run created, the site and Start.
import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import { checklistRows } from '../checklist';

/**
 * @param {Object} props
 * @param {Object} props.data Data of the wizard: adminUrl, siteUrl, startUrl, proUrl, showPro.
 * @param {Object} props.ids  Page IDs by slug of the pages of the run and of those that existed.
 */
export default function Done( { data, ids } ) {
	const { StatusList } = window.leitviaStudio;
	const edit = ( slug ) =>
		ids[ slug ]
			? `${ data.adminUrl }post.php?post=${ ids[ slug ] }&action=edit`
			: '';
	return (
		<>
			<StatusList
				rows={ checklistRows( {
					home: edit( 'home' ),
					imprint: edit( 'imprint' ),
					privacy: edit( 'privacy' ),
				} ) }
			/>
			{ data.showPro && (
				<p className="leitvia-setup__pro-hint">
					{ __(
						"With Leitvia Pro, these pages would arrive with texts and images for your client's trade.",
						'leitvia-studio'
					) }
				</p>
			) }
			<p>
				<a href={ data.siteUrl }>
					{ __( 'View website', 'leitvia-studio' ) }
				</a>
			</p>
			<Button
				__next40pxDefaultSize
				variant="primary"
				href={ data.startUrl }
			>
				{ __( 'Go to Start', 'leitvia-studio' ) }
			</Button>
		</>
	);
}
