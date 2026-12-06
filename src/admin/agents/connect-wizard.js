// Assistant "Connect agent" in three steps: choose the tool, copy the connection, test it. Claude and ChatGPT sign in
// in the browser (OAuth): the address is all they need, and step 2 switches OAuth on if it is off. ChatGPT may still
// register itself (dynamic client registration), so step 2 switches that on for ChatGPT alone, with a note; Claude
// names itself with a client document. Cursor and other tools get an agent user with a password and their settings to
// paste, shown once. The test asks /gateway/access every few seconds until an agent or app that did not exist when the
// assistant opened calls the site, so a running connection of another tool never counts. What for (step 1, optional)
// adds ?group= to the address, so the tool lists only the tools of that task (Mcp\Tools::groups()).
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import {
	Button,
	Flex,
	Modal,
	Notice,
	RadioControl,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { errorText } from '../common';
import { notify } from '../notify';
import { ACCESS, CopyButton, SETTINGS, basic } from './common';

// browser: signs in with OAuth; dcr: may need dynamic client registration. Unsure whether ChatGPT names itself with a
// client document, so it gets registration; Claude does.
const TOOLS = {
	claude: {
		label: 'Claude',
		help: __(
			'claude.ai, Claude Desktop or Claude Code',
			'leitvia-studio'
		),
		browser: true,
	},
	chatgpt: {
		label: 'ChatGPT',
		help: __( 'ChatGPT with its own connectors', 'leitvia-studio' ),
		browser: true,
		dcr: true,
	},
	cursor: {
		label: 'Cursor',
		help: __( 'The code editor on your computer', 'leitvia-studio' ),
	},
	other: {
		label: __( 'Other', 'leitvia-studio' ),
		help: __(
			'Any tool that takes the address of an MCP server',
			'leitvia-studio'
		),
	},
};

const POLL_MS = 3000;
const POLL_TRIES = 40;

// Last call per agent and per connected app, to tell a new call from an old one.
const calls = ( access ) =>
	Object.fromEntries( [
		...access.agents.map( ( item ) => [
			`agent-${ item.id }`,
			[ item.name, item.last_used ],
		] ),
		...access.connections.map( ( item ) => [
			`app-${ item.id }`,
			[ item.client, item.last_used ],
		] ),
	] );

function Address( { url } ) {
	return (
		<Flex wrap justify="flex-start" align="center">
			<code>{ url }</code>
			<CopyButton
				text={ url }
				label={ __( 'Copy address', 'leitvia-studio' ) }
				done={ __( 'Address copied.', 'leitvia-studio' ) }
			/>
		</Flex>
	);
}

// Switches on what a browser sign-in of this tool needs and says so.
function useBrowserSettings( tool, access, settings, onSaved, reload ) {
	const [ switched, setSwitched ] = useState( [] );
	useEffect( () => {
		if ( ! tool.browser || ! access.oauth.available ) {
			return;
		}
		const data = {
			...( ! settings.oauth && { oauth: true } ),
			...( tool.dcr && ! settings.oauth_dcr && { oauth_dcr: true } ),
		};
		if ( ! Object.keys( data ).length ) {
			return;
		}
		apiFetch( { path: SETTINGS, method: 'POST', data } )
			.then( ( response ) => {
				onSaved( response );
				reload();
				setSwitched( Object.keys( data ) );
			} )
			.catch( ( error ) =>
				notify(
					'error',
					errorText(
						error,
						__(
							'The settings could not be saved.',
							'leitvia-studio'
						)
					)
				)
			);
		// Once per chosen tool; the saved settings must not start it again.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ tool.id ] );
	return switched;
}

function BrowserStep( { tool, access, settings, onSaved, reload } ) {
	const switched = useBrowserSettings(
		tool,
		access,
		settings,
		onSaved,
		reload
	);
	if ( ! access.oauth.available ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ sprintf(
					/* translators: %s: name of the tool, for example Claude. */
					__(
						'%s signs in in the browser, which needs HTTPS on this site. Choose Other to connect with a password instead.',
						'leitvia-studio'
					),
					tool.label
				) }
			</Notice>
		);
	}
	const command = `claude mcp add --transport http leitvia ${ access.server.url }`;
	return (
		<>
			{ switched.length > 0 && (
				<Notice status="info" isDismissible={ false }>
					{ 2 === switched.length &&
						sprintf(
							/* translators: %s: name of the tool, for example ChatGPT. */
							__(
								'Sign-in in the browser and sign-up of new apps are now on, because %s needs both. You can turn them off again under Advanced.',
								'leitvia-studio'
							),
							tool.label
						) }
					{ 1 === switched.length &&
						( switched.includes( 'oauth_dcr' )
							? sprintf(
									/* translators: %s: name of the tool, for example ChatGPT. */
									__(
										'Sign-up of new apps is now on, because %s needs it. You can turn it off again under Advanced.',
										'leitvia-studio'
									),
									tool.label
								)
							: __(
									'Sign-in in the browser is now on. You can turn it off again under Advanced.',
									'leitvia-studio'
								) ) }
				</Notice>
			) }
			<p>
				{ 'claude' === tool.id
					? __(
							'Copy the address and add it in Claude as a custom connector: Settings, Connectors, Add custom connector.',
							'leitvia-studio'
						)
					: __(
							'Copy the address and add it in ChatGPT as a custom connector. Its menus change often; the help of ChatGPT names the current path.',
							'leitvia-studio'
						) }
			</p>
			<Address url={ access.server.url } />
			<p>
				{ sprintf(
					/* translators: 1: name of the tool, for example Claude. */
					__(
						'%1$s then opens the page Connect agent of this site. Sign in there, choose who %1$s works as, and agree.',
						'leitvia-studio'
					),
					tool.label
				) }
			</p>
			{ 'claude' === tool.id && (
				<>
					<p>
						{ __(
							'In Claude Code, run this command and then /mcp to sign in:',
							'leitvia-studio'
						) }
					</p>
					<pre className="leitvia-studio-agents__directives">
						<code>{ command }</code>
					</pre>
					<CopyButton
						text={ command }
						label={ __( 'Copy command', 'leitvia-studio' ) }
						done={ __( 'Command copied.', 'leitvia-studio' ) }
					/>
				</>
			) }
		</>
	);
}

function PasswordStep( { tool, access, secret, onSecret, reload } ) {
	const [ name, setName ] = useState( 'other' === tool.id ? '' : tool.label );
	const [ busy, setBusy ] = useState( false );
	if ( ! access.passwords ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ __(
					'Signing in with a password needs HTTPS on this site, and no plugin may turn it off.',
					'leitvia-studio'
				) }
			</Notice>
		);
	}
	if ( ! secret ) {
		const create = async ( event ) => {
			event.preventDefault();
			setBusy( true );
			try {
				onSecret(
					await apiFetch( {
						path: ACCESS,
						method: 'POST',
						data: { name },
					} )
				);
				reload();
			} catch ( error ) {
				notify(
					'error',
					errorText(
						error,
						__(
							'The agent could not be created.',
							'leitvia-studio'
						)
					)
				);
			} finally {
				setBusy( false );
			}
		};
		return (
			<form
				className="leitvia-studio-agents__wizard-form"
				onSubmit={ create }
			>
				<p>
					{ __(
						'The tool signs in with a password of its own. It is shown only once.',
						'leitvia-studio'
					) }
				</p>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Name of the agent', 'leitvia-studio' ) }
					value={ name }
					onChange={ setName }
					required
				/>
				<Button
					__next40pxDefaultSize
					type="submit"
					variant="primary"
					isBusy={ busy }
					disabled={ busy }
					accessibleWhenDisabled
				>
					{ __( 'Create password', 'leitvia-studio' ) }
				</Button>
			</form>
		);
	}
	const auth = `Basic ${ basic( secret.agent.login, secret.password ) }`;
	const header = `Authorization: ${ auth }`;
	const json = JSON.stringify(
		{
			mcpServers: {
				leitvia: {
					url: access.server.url,
					headers: { Authorization: auth },
				},
			},
		},
		null,
		2
	);
	return (
		<>
			<p>
				{ 'cursor' === tool.id
					? __(
							'Paste this into .cursor/mcp.json of your project or into ~/.cursor/mcp.json:',
							'leitvia-studio'
						)
					: __(
							'Add the address and this header to the MCP settings of your tool:',
							'leitvia-studio'
						) }
			</p>
			{ 'cursor' !== tool.id && <Address url={ access.server.url } /> }
			<pre className="leitvia-studio-agents__directives">
				<code>{ 'cursor' === tool.id ? json : header }</code>
			</pre>
			<CopyButton
				variant="primary"
				text={ 'cursor' === tool.id ? json : header }
				label={ __( 'Copy settings', 'leitvia-studio' ) }
				done={ __( 'Settings copied.', 'leitvia-studio' ) }
			/>
			<p className="description">
				{ __(
					'They hold the password and are shown only once, so keep them on your own computer.',
					'leitvia-studio'
				) }
			</p>
		</>
	);
}

function TestStep( { tool, before, onCalled } ) {
	const [ state, setState ] = useState( 'waiting' );
	const [ caller, setCaller ] = useState( '' );
	useEffect( () => {
		if ( 'waiting' !== state ) {
			return;
		}
		let tries = 0;
		let active = true;
		const timer = setInterval( async () => {
			tries++;
			const access = await apiFetch( { path: ACCESS } ).catch(
				() => null
			);
			if ( ! active ) {
				return;
			}
			const found =
				access &&
				Object.entries( calls( access ) ).find(
					( [ key, [ , used ] ] ) => used && ! before[ key ]
				);
			if ( found ) {
				setCaller( found[ 1 ][ 0 ] );
				setState( 'done' );
				onCalled();
			} else if ( tries >= POLL_TRIES ) {
				setState( 'failed' );
			}
		}, POLL_MS );
		return () => {
			active = false;
			clearInterval( timer );
		};
		// Polls while waiting; a new render of the parent must not restart it.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ state ] );

	if ( 'done' === state ) {
		return (
			<Notice status="success" isDismissible={ false }>
				{ sprintf(
					/* translators: %s: name of the agent or app. */
					__(
						'Connected. %s has called this site.',
						'leitvia-studio'
					),
					caller
				) }
			</Notice>
		);
	}
	if ( 'waiting' === state ) {
		return (
			<>
				<p className="leitvia-studio-agents__waiting">
					<Spinner />
					{ sprintf(
						/* translators: %s: name of the tool, for example Claude. */
						__(
							'Waiting for the first call from %s. Ask it something about this site, for example: What does this site offer?',
							'leitvia-studio'
						),
						tool.label
					) }
				</p>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={ () => setState( 'stopped' ) }
				>
					{ __( 'Stop test', 'leitvia-studio' ) }
				</Button>
			</>
		);
	}
	return (
		<>
			{ 'failed' === state && (
				<Notice status="error" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: name of the tool, for example Claude. */
						__(
							'No call from %s arrived in two minutes. Check the address in the tool, ask it something about this site and test again.',
							'leitvia-studio'
						),
						tool.label
					) }
				</Notice>
			) }
			<Button
				__next40pxDefaultSize
				variant="secondary"
				onClick={ () => setState( 'waiting' ) }
			>
				{ __( 'Test again', 'leitvia-studio' ) }
			</Button>
		</>
	);
}

// Groups of the MCP server per task; '' lists every tool.
const PURPOSES = [
	[ '', __( 'Everything', 'leitvia-studio' ) ],
	[ 'maintain', __( 'Maintain content', 'leitvia-studio' ) ],
	[ 'build', __( 'Build new pages', 'leitvia-studio' ) ],
	[ 'setup', __( 'Set up the site', 'leitvia-studio' ) ],
	[ 'read', __( 'Read only', 'leitvia-studio' ) ],
];

const STEPS = [
	__( 'Choose your tool', 'leitvia-studio' ),
	__( 'Copy the connection', 'leitvia-studio' ),
	__( 'Test the connection', 'leitvia-studio' ),
];

export default function ConnectWizard( {
	access,
	settings,
	onSaved,
	reload,
	onClose,
} ) {
	const [ step, setStep ] = useState( 0 );
	const [ id, setId ] = useState( '' );
	const [ group, setGroup ] = useState( '' );
	const shown = group
		? {
				...access,
				server: {
					...access.server,
					url: addQueryArgs( access.server.url, { group } ),
				},
			}
		: access;
	// One password per tool, so switching the tool never shows the settings of another.
	const [ secrets, setSecrets ] = useState( {} );
	const heading = useRef();
	useEffect( () => heading.current?.focus(), [ step ] );
	const [ called, setCalled ] = useState( false );
	const before = useRef( calls( access ) );
	const tool = id ? { id, ...TOOLS[ id ] } : null;
	const ready = [
		!! tool,
		tool?.browser ? access.oauth.available : !! secrets[ id ],
		true,
	][ step ];

	return (
		<Modal
			title={ __( 'Connect agent', 'leitvia-studio' ) }
			onRequestClose={ onClose }
			size="medium"
			className="leitvia-studio-agents__wizard"
		>
			<Flex direction="column" align="stretch" gap={ 4 }>
				<p className="leitvia-studio-agents__step">
					{ sprintf(
						/* translators: 1: number of the step, 2: number of steps. */
						__( 'Step %1$d of %2$d', 'leitvia-studio' ),
						step + 1,
						STEPS.length
					) }
				</p>
				<h2 tabIndex={ -1 } ref={ heading }>
					{ STEPS[ step ] }
				</h2>
				{ 0 === step && (
					<RadioControl
						label={ __(
							'Which tool do you use?',
							'leitvia-studio'
						) }
						hideLabelFromVision
						selected={ id }
						options={ Object.entries( TOOLS ).map(
							( [ value, item ] ) => ( {
								value,
								label: item.label,
								description: item.help,
							} )
						) }
						onChange={ ( value ) => {
							setId( value );
						} }
					/>
				) }
				{ 0 === step && (
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'What for?', 'leitvia-studio' ) }
						help={ __(
							'Optional. The tool then sees only the tools of this task, which keeps its context small.',
							'leitvia-studio'
						) }
						value={ group }
						options={ PURPOSES.map( ( [ value, label ] ) => ( {
							value,
							label,
						} ) ) }
						onChange={ setGroup }
					/>
				) }
				{ 1 === step &&
					( tool.browser ? (
						<BrowserStep
							tool={ tool }
							access={ shown }
							settings={ settings }
							onSaved={ onSaved }
							reload={ reload }
						/>
					) : (
						<PasswordStep
							tool={ tool }
							access={ shown }
							secret={ secrets[ id ] }
							onSecret={ ( result ) =>
								setSecrets( { ...secrets, [ id ]: result } )
							}
							reload={ reload }
						/>
					) ) }
				{ 2 === step && (
					<TestStep
						tool={ tool }
						before={ before.current }
						onCalled={ () => {
							setCalled( true );
							reload();
						} }
					/>
				) }
				<Flex justify="flex-end" wrap>
					{ step > 0 && ! called && (
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ () => setStep( step - 1 ) }
						>
							{ __( 'Back', 'leitvia-studio' ) }
						</Button>
					) }
					{ step < 2 ? (
						<Button
							__next40pxDefaultSize
							variant="primary"
							onClick={ () => setStep( step + 1 ) }
							disabled={ ! ready }
							accessibleWhenDisabled
						>
							{ __( 'Next', 'leitvia-studio' ) }
						</Button>
					) : (
						<Button
							__next40pxDefaultSize
							variant={ called ? 'primary' : 'secondary' }
							onClick={ onClose }
						>
							{ called
								? __( 'Done', 'leitvia-studio' )
								: __( 'Close', 'leitvia-studio' ) }
						</Button>
					) }
				</Flex>
			</Flex>
		</Modal>
	);
}
