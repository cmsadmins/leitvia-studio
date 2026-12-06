// The agents of the site and the apps connected in the browser: agent users with their passwords (a new password is
// shown once), revoking their access, and closing a connection. Both lists come with /leitvia-studio/v1/gateway/access.
import { __, sprintf } from '@wordpress/i18n';
import {
	createInterpolateElement,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { useCopyToClipboard } from '@wordpress/compose';
import {
	Button,
	Flex,
	TextControl,
	VisuallyHidden,
} from '@wordpress/components';
import { RelativeTime, errorText } from '../common';
import ConfirmDialog from '../confirm-dialog';
import { notify } from '../notify';
import { ACCESS, CopyButton, basic } from './common';

const CONNECTIONS = `${ ACCESS }/connections`;

// Name of the agent role from Admin::enqueue(), filter leitvia_studio_brand.
const AGENT_ROLE = window.leitviaStudioAdmin?.agentRole ?? 'Leitvia Agent';

// The plain text of a new application password, shown once; the server keeps only its hash.
function OneTimePassword( { secret, server, onDone } ) {
	const heading = useRef();
	const [ copied, setCopied ] = useState( false );
	const copy = useCopyToClipboard( secret.password, () => {
		setCopied( true );
		notify( 'success', __( 'Password copied.', 'leitvia-studio' ) );
	} );
	const command = `claude mcp add --transport http leitvia ${ server } --header "Authorization: Basic ${ basic(
		secret.agent.login,
		secret.password
	) }"`;
	useEffect( () => heading.current?.focus(), [] );
	return (
		<section
			className="leitvia-studio-agents__secret"
			aria-labelledby="leitvia-studio-secret"
		>
			<h3 id="leitvia-studio-secret" tabIndex={ -1 } ref={ heading }>
				{ sprintf(
					/* translators: %s: agent name. */
					__( 'Password for %s', 'leitvia-studio' ),
					secret.agent.name
				) }
			</h3>
			<p>
				{ __(
					'Copy the password now. It is shown only once; afterwards only a new password helps.',
					'leitvia-studio'
				) }
			</p>
			<p>
				{ __( 'User name:', 'leitvia-studio' ) }{ ' ' }
				<code>{ secret.agent.login }</code>
			</p>
			<p>
				{ __( 'Password:', 'leitvia-studio' ) }{ ' ' }
				<code className="leitvia-studio-agents__password">
					{ secret.password }
				</code>
			</p>
			<p>{ __( 'Command for Claude Code:', 'leitvia-studio' ) }</p>
			<pre className="leitvia-studio-agents__directives">
				<code>{ command }</code>
			</pre>
			<p className="description">
				{ __(
					'The command holds the password. Your terminal keeps it in its history and Claude Code saves it in its settings, so run it only on your own computer. Codex and other tools read the password from an environment variable instead.',
					'leitvia-studio'
				) }
			</p>
			<Flex justify="flex-start" wrap>
				<Button __next40pxDefaultSize variant="primary" ref={ copy }>
					{ copied
						? __( 'Copied', 'leitvia-studio' )
						: __( 'Copy password', 'leitvia-studio' ) }
				</Button>
				<CopyButton
					text={ command }
					label={ __( 'Copy command', 'leitvia-studio' ) }
					done={ __( 'Command copied.', 'leitvia-studio' ) }
				/>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={ onDone }
				>
					{ __( 'Done', 'leitvia-studio' ) }
				</Button>
			</Flex>
		</section>
	);
}

export function Access( { access, reload } ) {
	const [ name, setName ] = useState( '' );
	const [ secret, setSecret ] = useState( null );
	const [ revoking, setRevoking ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	const create = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		try {
			const result = await apiFetch( {
				path: ACCESS,
				method: 'POST',
				data: { name },
			} );
			setName( '' );
			setSecret( result );
			notify(
				'success',
				sprintf(
					/* translators: %s: agent name. */
					__( 'Agent %s created.', 'leitvia-studio' ),
					result.agent.name
				)
			);
			reload();
		} catch ( error ) {
			notify(
				'error',
				errorText(
					error,
					__( 'The agent could not be created.', 'leitvia-studio' )
				)
			);
		} finally {
			setBusy( false );
		}
	};

	const newPassword = async ( agent ) => {
		try {
			setSecret(
				await apiFetch( {
					path: `${ ACCESS }/${ agent.id }/password`,
					method: 'POST',
				} )
			);
			reload();
		} catch ( error ) {
			notify(
				'error',
				errorText(
					error,
					__( 'The password could not be created.', 'leitvia-studio' )
				)
			);
		}
	};

	const revoke = async () => {
		setBusy( true );
		try {
			await apiFetch( {
				path: `${ ACCESS }/${ revoking.id }`,
				method: 'DELETE',
			} );
			notify(
				'success',
				sprintf(
					/* translators: %s: agent name. */
					__( 'Access of %s revoked.', 'leitvia-studio' ),
					revoking.name
				)
			);
			setRevoking( null );
			reload();
		} catch ( error ) {
			notify(
				'error',
				errorText(
					error,
					__( 'The access could not be revoked.', 'leitvia-studio' )
				)
			);
		} finally {
			setBusy( false );
		}
	};

	return (
		<section aria-labelledby="leitvia-studio-access">
			<h2 id="leitvia-studio-access">
				{ __( 'Agents', 'leitvia-studio' ) }
			</h2>
			<p>
				{ __(
					'An agent works on behalf of this site with its own password, which you can revoke at any time. It never changes plugins, themes or users, and its changes to settings always wait for a person in the Inbox.',
					'leitvia-studio'
				) }
			</p>
			{ secret && (
				<OneTimePassword
					secret={ secret }
					server={ access.server.url }
					onDone={ () => setSecret( null ) }
				/>
			) }
			{ access.agents.length ? (
				<div className="leitvia-studio-agents__table">
					<table className="widefat striped">
						<caption>
							<VisuallyHidden>
								{ __( 'Agent users', 'leitvia-studio' ) }
							</VisuallyHidden>
						</caption>
						<thead>
							<tr>
								<th scope="col">
									{ __( 'Agent', 'leitvia-studio' ) }
								</th>
								<th scope="col">
									{ __( 'Access', 'leitvia-studio' ) }
								</th>
								<th scope="col">
									{ __( 'Actions', 'leitvia-studio' ) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ access.agents.map( ( agent ) => (
								<tr key={ agent.id }>
									<th scope="row">{ agent.name }</th>
									<td>
										{ ! agent.passwords &&
											__(
												'No password, no access',
												'leitvia-studio'
											) }
										{ agent.passwords > 0 &&
											( agent.last_used
												? createInterpolateElement(
														sprintf(
															/* translators: %s: date and time. */
															__(
																'Last call %s',
																'leitvia-studio'
															),
															'<when />'
														),
														{
															when: (
																<RelativeTime
																	value={
																		agent.last_used
																	}
																/>
															),
														}
													)
												: __(
														'Password set, never used',
														'leitvia-studio'
													) ) }
									</td>
									<td>
										<Flex justify="flex-start" wrap>
											<Button
												__next40pxDefaultSize
												variant="secondary"
												onClick={ () =>
													newPassword( agent )
												}
												disabled={ ! access.passwords }
												accessibleWhenDisabled
											>
												{ __(
													'New password',
													'leitvia-studio'
												) }
												<VisuallyHidden>
													{ ' ' }
													{ agent.name }
												</VisuallyHidden>
											</Button>
											{ agent.passwords > 0 && (
												<Button
													__next40pxDefaultSize
													variant="tertiary"
													isDestructive
													onClick={ () =>
														setRevoking( agent )
													}
												>
													{ __(
														'Revoke access',
														'leitvia-studio'
													) }
													<VisuallyHidden>
														{ ' ' }
														{ agent.name }
													</VisuallyHidden>
												</Button>
											) }
										</Flex>
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			) : (
				<p>{ __( 'No agents yet.', 'leitvia-studio' ) }</p>
			) }
			<form className="leitvia-studio-agents__create" onSubmit={ create }>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'New agent', 'leitvia-studio' ) }
					help={ sprintf(
						/* translators: %s: name of the agent role. */
						__(
							'Name of the tool or person, for example Claude. Creates a user with the role %s and a password.',
							'leitvia-studio'
						),
						AGENT_ROLE
					) }
					value={ name }
					onChange={ setName }
					required
				/>
				<Button
					__next40pxDefaultSize
					type="submit"
					variant="primary"
					isBusy={ busy && ! revoking }
					disabled={ busy || ! access.passwords }
					accessibleWhenDisabled
				>
					{ __( 'Create agent', 'leitvia-studio' ) }
				</Button>
			</form>
			{ revoking && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: agent name. */
						__( 'Revoke access of %s?', 'leitvia-studio' ),
						revoking.name
					) }
					confirmLabel={ __( 'Revoke access', 'leitvia-studio' ) }
					isDestructive
					isBusy={ busy }
					onCancel={ () => setRevoking( null ) }
					onConfirm={ revoke }
				>
					<p>
						{ __(
							'All passwords of this agent stop working at once. The user and its content stay; a new password gives access again.',
							'leitvia-studio'
						) }
					</p>
				</ConfirmDialog>
			) }
		</section>
	);
}

const SCOPE_LABELS = {
	'leitvia:read': __( 'read', 'leitvia-studio' ),
	'leitvia:write': __( 'write', 'leitvia-studio' ),
	'leitvia:approve': __( 'approve changes', 'leitvia-studio' ),
};

export function Connections( { access, reload } ) {
	const [ closing, setClosing ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	const disconnect = async () => {
		setBusy( true );
		try {
			await apiFetch( {
				path: `${ CONNECTIONS }/${ closing.id }`,
				method: 'DELETE',
			} );
			notify(
				'success',
				sprintf(
					/* translators: %s: name of the client, for example Claude. */
					__( 'Connection of %s closed.', 'leitvia-studio' ),
					closing.client
				)
			);
			setClosing( null );
			reload();
		} catch ( error ) {
			notify(
				'error',
				errorText(
					error,
					__(
						'The connection could not be closed.',
						'leitvia-studio'
					)
				)
			);
		} finally {
			setBusy( false );
		}
	};

	return (
		<section aria-labelledby="leitvia-studio-connections">
			<h2 id="leitvia-studio-connections">
				{ __( 'Connections', 'leitvia-studio' ) }
			</h2>
			<p>
				{ __(
					'Apps you connected in the browser, such as Claude or ChatGPT. Each one works as the user shown, with the rights it was given; closing a connection stops it at once.',
					'leitvia-studio'
				) }
			</p>
			{ access.connections.length ? (
				<div className="leitvia-studio-agents__table">
					<table className="widefat striped">
						<caption>
							<VisuallyHidden>
								{ __( 'Connected apps', 'leitvia-studio' ) }
							</VisuallyHidden>
						</caption>
						<thead>
							<tr>
								<th scope="col">
									{ __( 'App', 'leitvia-studio' ) }
								</th>
								<th scope="col">
									{ __( 'Works as', 'leitvia-studio' ) }
								</th>
								<th scope="col">
									{ __( 'Last call', 'leitvia-studio' ) }
								</th>
								<th scope="col">
									{ __( 'Actions', 'leitvia-studio' ) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ access.connections.map( ( item ) => (
								<tr key={ item.id }>
									<th scope="row">
										{ item.client }
										{ item.host && (
											<>
												<br />
												<code>{ item.host }</code>
											</>
										) }
									</th>
									<td>
										{ item.user.name }
										<br />
										{ item.scopes
											.map(
												( scope ) =>
													SCOPE_LABELS[ scope ] ??
													scope
											)
											.join( ', ' ) }
									</td>
									<td>
										{ item.last_used
											? createInterpolateElement(
													sprintf(
														/* translators: 1: date and time, 2: shortened IP address. */
														__(
															'%1$s from %2$s',
															'leitvia-studio'
														),
														'<when />',
														item.ip
													),
													{
														when: (
															<RelativeTime
																value={
																	item.last_used
																}
															/>
														),
													}
												)
											: __(
													'Not used yet',
													'leitvia-studio'
												) }
									</td>
									<td>
										<Button
											__next40pxDefaultSize
											variant="tertiary"
											isDestructive
											onClick={ () => setClosing( item ) }
										>
											{ __(
												'Close connection',
												'leitvia-studio'
											) }
											<VisuallyHidden>
												{ ' ' }
												{ item.client }
											</VisuallyHidden>
										</Button>
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			) : (
				<p>{ __( 'No connections yet.', 'leitvia-studio' ) }</p>
			) }
			{ closing && (
				<ConfirmDialog
					title={ sprintf(
						/* translators: %s: name of the client. */
						__( 'Close the connection of %s?', 'leitvia-studio' ),
						closing.client
					) }
					confirmLabel={ __( 'Close connection', 'leitvia-studio' ) }
					isDestructive
					isBusy={ busy }
					onCancel={ () => setClosing( null ) }
					onConfirm={ disconnect }
				>
					<p>
						{ __(
							'The app loses its access at once. It can connect again only after you agree once more.',
							'leitvia-studio'
						) }
					</p>
				</ConfirmDialog>
			) }
		</section>
	);
}
