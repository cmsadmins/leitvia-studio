// The status of the Agents screen in one line: "All set" with the last call when nothing needs a person, otherwise the
// problems as status rows (sign-in by password not available, the check after writing off or failed, the sign-in
// addresses of the site blocked by the server). The button opens the assistant Connect agent.
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Button, Dashicon, Flex, VisuallyHidden } from '@wordpress/components';
import { formatDate } from '../common';
import StatusList from '../status-list';
import { ACCESS, CopyButton } from './common';

const VERIFY_RESULTS = {
	ok: __( 'passed', 'leitvia-studio' ),
	failed: __( 'failed', 'leitvia-studio' ),
	unverifiable: __( 'could not be checked', 'leitvia-studio' ),
};

function checksRow( access, settings ) {
	const before = sprintf(
		/* translators: %d: number of checks. */
		_n(
			'%d check runs before every write.',
			'%d checks run before every write.',
			access.checks.length,
			'leitvia-studio'
		),
		access.checks.length
	);
	if ( ! settings.verify ) {
		return {
			state: 'warning',
			title: __( 'Only before writing', 'leitvia-studio' ),
			text: `${ before } ${ __(
				'The check after writing is off, so a broken page stays live.',
				'leitvia-studio'
			) }`,
		};
	}
	const last = access.verify.last;
	return {
		state: last && 'failed' === last.result ? 'error' : 'ok',
		title: __( 'Before and after writing', 'leitvia-studio' ),
		text: last
			? `${ before } ${ sprintf(
					/* translators: 1: result such as passed, 2: date and time. */
					__(
						'Last check after writing %1$s on %2$s.',
						'leitvia-studio'
					),
					VERIFY_RESULTS[ last.result ] ?? last.result,
					formatDate( last.created_at )
				) }${
					'rolled_back' === last.action
						? ` ${ __(
								'The change was rolled back.',
								'leitvia-studio'
							) }`
						: ''
				}`
			: before,
	};
}

// The latest call of an agent or a connected app, as one sentence.
function lastCall( access ) {
	const calls = [
		...access.agents.map( ( agent ) => [ agent.name, agent.last_used ] ),
		...access.connections.map( ( item ) => [
			item.client,
			item.last_used,
		] ),
	]
		.filter( ( [ , used ] ) => used )
		.sort( ( a, b ) => b[ 1 ].localeCompare( a[ 1 ] ) );
	return calls.length
		? sprintf(
				/* translators: 1: agent name, 2: date and time. */
				__( 'Last call by %1$s on %2$s.', 'leitvia-studio' ),
				calls[ 0 ][ 0 ],
				formatDate( calls[ 0 ][ 1 ] )
			)
		: __( 'No agent has called this site yet.', 'leitvia-studio' );
}

// Whether apps reach the sign-in addresses (/.well-known/) of the site, asked once; the server keeps the answer 12
// hours. Blocked: the answer with the nginx directives that let the paths through.
function useBlockedDiscovery( active ) {
	const [ discovery, setDiscovery ] = useState( null );
	useEffect( () => {
		if ( active ) {
			apiFetch( { path: `${ ACCESS }/discovery` } )
				.then( ( response ) => setDiscovery( response.discovery ) )
				.catch( () => {} );
		}
	}, [ active ] );
	return active && discovery && ! discovery.ok ? discovery : null;
}

export default function StatusLine( { access, settings, onConnect } ) {
	const blocked = useBlockedDiscovery( access.oauth.active );
	const checks = checksRow( access, settings );
	const problems = [
		! access.passwords && {
			name: __( 'Sign-in with a password', 'leitvia-studio' ),
			state: 'error',
			title: __( 'Not available', 'leitvia-studio' ),
			text: __(
				'It needs HTTPS, and no plugin may turn it off.',
				'leitvia-studio'
			),
		},
		'ok' !== checks.state && {
			name: __( 'Checks', 'leitvia-studio' ),
			...checks,
		},
		blocked && {
			name: __( 'Sign-in for apps', 'leitvia-studio' ),
			state: 'error',
			title: __( 'Blocked', 'leitvia-studio' ),
			text: sprintf(
				/* translators: %d: HTTP status code, 0 when the site did not answer. */
				__(
					'Clients find no sign-in: the site answers %d at /.well-known/. An nginx rule such as location ~ /\\. stops these paths before WordPress runs. Add the directives below to the nginx configuration of the site, wherever your host takes extra nginx directives (in ISPConfig, for example, under Website, Options).',
					'leitvia-studio'
				),
				blocked.status
			),
			link: blocked.help,
			linkText: __(
				'Troubleshooting in the documentation',
				'leitvia-studio'
			),
		},
	].filter( Boolean );
	const ok = ! problems.length;
	return (
		<section
			className="leitvia-studio-agents__status"
			aria-labelledby="leitvia-studio-status"
		>
			<VisuallyHidden as="h2" id="leitvia-studio-status">
				{ __( 'Status', 'leitvia-studio' ) }
			</VisuallyHidden>
			<Flex wrap justify="space-between" gap={ 4 }>
				<p
					className={ `leitvia-studio-agents__line is-${
						ok ? 'ok' : 'warning'
					}` }
				>
					<Dashicon icon={ ok ? 'yes-alt' : 'warning' } />
					<span>
						<strong>
							{ ok
								? __( 'All set', 'leitvia-studio' )
								: sprintf(
										/* translators: %d: number of problems. */
										_n(
											'%d thing needs your attention',
											'%d things need your attention',
											problems.length,
											'leitvia-studio'
										),
										problems.length
									) }
						</strong>{ ' ' }
						{ lastCall( access ) }
					</span>
				</p>
				<Flex wrap justify="flex-start" expanded={ false } gap={ 4 }>
					<Button
						__next40pxDefaultSize
						variant="primary"
						onClick={ onConnect }
					>
						{ __( 'Connect agent', 'leitvia-studio' ) }
					</Button>
				</Flex>
			</Flex>
			{ ! ok && <StatusList rows={ problems } /> }
			{ blocked && (
				<>
					<pre className="leitvia-studio-agents__directives">
						<code>{ blocked.directives }</code>
					</pre>
					<CopyButton
						text={ blocked.directives }
						label={ __( 'Copy directives', 'leitvia-studio' ) }
						done={ __( 'Directives copied.', 'leitvia-studio' ) }
					/>
				</>
			) }
		</section>
	);
}
