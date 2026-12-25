// Agents screen in two tabs: Overview (the status in one line with the assistant Connect agent, the agents and the
// connected apps, the technique folded under Advanced) and Autonomy and checks (the checks before and after every
// write and the autonomy of the gateway). The changes agents propose have their own Inbox screen. Access comes from
// /leitvia-studio/v1/gateway/access, settings are saved through /leitvia-studio/v1/gateway/settings; each form sends
// only its own keys, so one form never discards what the other is editing. The screen is the tab Agents of the page
// AI and agents and needs manage_options; its own tabs live in ?view=.
import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Flex } from '@wordpress/components';
import { errorText } from '../common';
import Loading from '../loading';
import { notify } from '../notify';
import Tabs from '../tabs';
import { ACCESS, SETTINGS } from './common';
import Advanced from './advanced';
import { Autonomy, Checks, PluginTools } from './autonomy';
import { Access, Connections } from './clients';
import ConnectWizard from './connect-wizard';
import StatusLine from './status-line';

const CAN_MANAGE = window.leitviaStudioAdmin?.canManage ?? true;

const TABS = [
	{
		name: 'overview',
		title: __( 'Overview', 'leitvia-studio' ),
	},
	{
		name: 'autonomy',
		title: __( 'Autonomy and checks', 'leitvia-studio' ),
	},
];

export default function AgentsScreen() {
	const [ access, setAccess ] = useState( null );
	const [ gateway, setGateway ] = useState( null );
	const [ connecting, setConnecting ] = useState( false );

	const reload = () =>
		apiFetch( { path: ACCESS } )
			.then( setAccess )
			.catch( ( error ) =>
				notify(
					'error',
					errorText(
						error,
						__(
							'The agents could not be loaded.',
							'leitvia-studio'
						)
					)
				)
			);
	useEffect( () => {
		if ( ! CAN_MANAGE ) {
			return;
		}
		reload();
		apiFetch( { path: SETTINGS } )
			.then( setGateway )
			.catch( ( error ) =>
				notify(
					'error',
					errorText(
						error,
						__(
							'The settings could not be loaded.',
							'leitvia-studio'
						)
					)
				)
			);
	}, [] );

	const content = ( name ) => {
		if ( ! access || ! gateway ) {
			return <Loading />;
		}
		return 'overview' === name ? (
			<>
				<StatusLine
					access={ access }
					settings={ gateway.settings }
					onConnect={ () => setConnecting( true ) }
				/>
				{ connecting && (
					<ConnectWizard
						access={ access }
						settings={ gateway.settings }
						onSaved={ setGateway }
						reload={ reload }
						onClose={ () => setConnecting( false ) }
					/>
				) }
				<Access access={ access } reload={ reload } />
				<Connections access={ access } reload={ reload } />
				<Advanced
					access={ access }
					gateway={ gateway }
					reload={ reload }
					onSaved={ setGateway }
				/>
			</>
		) : (
			<>
				<Checks
					access={ access }
					gateway={ gateway }
					onSaved={ setGateway }
				/>
				<Autonomy gateway={ gateway } onSaved={ setGateway } />
				<PluginTools gateway={ gateway } onSaved={ setGateway } />
			</>
		);
	};

	return (
		<Tabs tabs={ TABS } param="view">
			{ ( tab ) => (
				<Flex
					direction="column"
					justify="flex-start"
					gap={ 8 }
					align="stretch"
					className="leitvia-studio-agents"
				>
					{ content( tab.name ) }
				</Flex>
			) }
		</Tabs>
	);
}
