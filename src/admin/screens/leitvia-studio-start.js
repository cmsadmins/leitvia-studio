// Page Start (Admin::groups()): opens the setup assistant, with a label that follows its state, and shows which basic
// pages the site has (Setup::start_data(), window.leitviaStudioAdmin.start), plus the rows of add-ons from the filter
// leitvia_studio_start_status.
import { __, _x } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import StatusList from '../status-list';
import { checklistRows } from '../../setup/checklist';

export const title = __( 'Start', 'leitvia-studio' );

export const intro = __(
	'Set up the look, name, company details and basic pages of the site in a few steps, with a live preview.',
	'leitvia-studio'
);

const DATA = window.leitviaStudioAdmin?.start ?? {
	state: '',
	setupUrl: '',
	status: [],
};

const LABELS = {
	'': __( 'Start setup', 'leitvia-studio' ),
	started: __( 'Continue setup', 'leitvia-studio' ),
	skipped: __( 'Continue setup', 'leitvia-studio' ),
	done: __( 'Open setup again', 'leitvia-studio' ),
};

export default function Start() {
	const rows = DATA.status.map( ( row ) => ( {
		name: row.label,
		state: 'ok' === row.status ? 'ok' : 'warning',
		title:
			'ok' === row.status
				? __( 'in place', 'leitvia-studio' )
				: __( 'missing', 'leitvia-studio' ),
		text: '',
		link: row.url,
		linkText:
			'ok' === row.status
				? _x( 'Open', 'link to a page', 'leitvia-studio' )
				: __( 'Set up', 'leitvia-studio' ),
	} ) );
	// The first three rows are home page, imprint and privacy policy; a link only where the page is there.
	const [ home, imprint, privacy ] = DATA.status.map( ( row ) =>
		'ok' === row.status ? row.url : ''
	);
	const links = { home, imprint, privacy };
	return (
		<>
			<p>
				<Button variant="primary" href={ DATA.setupUrl }>
					{ LABELS[ DATA.state ] ?? LABELS[ '' ] }
				</Button>
			</p>
			<StatusList rows={ rows } />
			{ 'done' === DATA.state && (
				<>
					<h2>{ __( 'Next steps', 'leitvia-studio' ) }</h2>
					<StatusList rows={ checklistRows( links ) } />
				</>
			) }
		</>
	);
}
