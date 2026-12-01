// Agents screen: the status and access of agents and the autonomy settings of the gateway. Their changes wait on the
// Inbox screen.
import { __ } from '@wordpress/i18n';
import AgentsScreen from '../agents/screen';
// The styles of the Agents screen sit with those of the Inbox.
import '../inbox/style.scss';

export const title = __( 'Agents', 'leitvia-studio' );

export const intro = __(
	'Give AI agents access to this site and decide what they may change on their own. What they propose waits in the Inbox.',
	'leitvia-studio'
);

export default AgentsScreen;
