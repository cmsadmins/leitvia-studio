// The technique behind the connection, folded under "Advanced": how agents sign in, application passwords, the
// built-in MCP server with its address, the MCP Adapter, and the OAuth settings with dynamic client registration.
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { DataForm } from '../../form-controls';
import { Button, Panel, PanelBody } from '@wordpress/components';
import StatusList from '../status-list';
import { CopyButton, formOf, pick, useSave } from './common';

export const OAUTH_FIELDS = [
	{
		id: 'oauth',
		label: __( 'Connect over OAuth', 'leitvia-studio' ),
		description: __(
			'Clients such as claude.ai, Claude Desktop or ChatGPT connect after you agree on the page "Connect agent". Needs HTTPS.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'oauth_dcr',
		label: __( 'Allow dynamic client registration', 'leitvia-studio' ),
		description: __(
			'Lets a client sign itself up on its first connection, without a client document. Only for older clients (RFC 7591, deprecated in MCP); new clients name themselves with a client document.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
];

function adapterRow( mcp ) {
	if ( mcp.compatible ) {
		return {
			state: 'ok',
			title: sprintf(
				/* translators: %s: installed version. */
				__( 'Active, version %s', 'leitvia-studio' ),
				mcp.version
			),
			text: __(
				'Its default server offers the same abilities with the same checks.',
				'leitvia-studio'
			),
		};
	}
	return {
		state: 'info',
		title: mcp.active
			? sprintf(
					/* translators: %s: installed version. */
					__( 'Version %s, not tested', 'leitvia-studio' ),
					mcp.version
				)
			: __( 'Not needed', 'leitvia-studio' ),
		text: __(
			'Optional. Agents use the built-in server; the plugin adds the default MCP server of WordPress.',
			'leitvia-studio'
		),
	};
}

export default function Advanced( { access, gateway, reload, onSaved } ) {
	const [ data, setData ] = useState( () =>
		pick( gateway.settings, OAUTH_FIELDS )
	);
	// The assistant may switch OAuth or dynamic registration on; the form follows the saved settings.
	useEffect(
		() => setData( pick( gateway.settings, OAUTH_FIELDS ) ),
		[ gateway.settings ]
	);
	const [ saving, save ] = useSave(
		( response ) => {
			onSaved( response );
			reload();
		},
		__( 'Connection settings saved.', 'leitvia-studio' )
	);
	const rows = [
		{
			name: __( 'Application passwords', 'leitvia-studio' ),
			...( access.passwords
				? {
						state: 'ok',
						title: __( 'Available', 'leitvia-studio' ),
						text: __(
							'Agents sign in with their own password.',
							'leitvia-studio'
						),
					}
				: {
						state: 'error',
						title: __( 'Not available', 'leitvia-studio' ),
						text: __(
							'They need HTTPS, and no plugin may turn them off.',
							'leitvia-studio'
						),
					} ),
		},
		{
			name: __( 'Direct connection for AI apps', 'leitvia-studio' ),
			state: 'ok',
			title: __( 'Built in', 'leitvia-studio' ),
			text: sprintf(
				/* translators: 1: address of the MCP server, 2: protocol revisions. */
				__(
					'AI apps connect directly at %1$s (MCP %2$s).',
					'leitvia-studio'
				),
				access.server.url,
				access.server.protocols.join( ', ' )
			),
			action: (
				<CopyButton
					text={ access.server.url }
					label={ __( 'Copy address', 'leitvia-studio' ) }
					done={ __( 'Address copied.', 'leitvia-studio' ) }
				/>
			),
		},
		{
			name: __( 'MCP Adapter', 'leitvia-studio' ),
			...adapterRow( access.mcp ),
			link: access.mcp.url,
			linkText: __( 'MCP Adapter on WordPress.org', 'leitvia-studio' ),
		},
	];
	return (
		<Panel className="leitvia-studio-agents__advanced">
			<PanelBody
				title={ __( 'Advanced', 'leitvia-studio' ) }
				initialOpen={ false }
			>
				<p>
					{ sprintf(
						/* translators: %s: address of the MCP server. */
						__(
							'Agents call the REST API of WordPress (/wp-json/) with their user name and an application password, and use the abilities of the Abilities API. MCP clients connect to the built-in server at %s. Every call is checked against the autonomy settings and written to the audit log.',
							'leitvia-studio'
						),
						access.server.url
					) }
				</p>
				<StatusList rows={ rows } />
				{ ! access.oauth.available && (
					<p>
						{ __(
							'OAuth needs HTTPS on this site. Until then agents connect with an application password.',
							'leitvia-studio'
						) }
					</p>
				) }
				<form
					className="leitvia-studio-agents__panel"
					aria-label={ __( 'OAuth settings', 'leitvia-studio' ) }
					onSubmit={ ( event ) => {
						event.preventDefault();
						save( data );
					} }
				>
					<DataForm
						data={ data }
						fields={ OAUTH_FIELDS }
						form={ formOf( OAUTH_FIELDS ) }
						onChange={ ( edits ) =>
							setData( ( current ) => ( {
								...current,
								...edits,
							} ) )
						}
					/>
					<Button
						__next40pxDefaultSize
						type="submit"
						variant="secondary"
						isBusy={ saving }
						disabled={ saving }
						accessibleWhenDisabled
					>
						{ __( 'Save connection settings', 'leitvia-studio' ) }
					</Button>
				</form>
			</PanelBody>
		</Panel>
	);
}
