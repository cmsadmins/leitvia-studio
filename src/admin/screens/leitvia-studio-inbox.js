// Inbox screen: the changes agents propose, or one of them with ?package=<id>. First entry of the Studio menu for
// everyone who may decide on changes; Agents with ?tab=inbox forwards here (Admin::redirect_inbox()).
import { __ } from '@wordpress/i18n';
import { getQueryArg } from '@wordpress/url';
import InboxDetail from '../inbox/detail';
import InboxList from '../inbox/list';
import '../inbox/style.scss';

export const title = __( 'Inbox', 'leitvia-studio' );

export default function InboxScreen() {
	const id = Number( getQueryArg( window.location.href, 'package' ) );
	return id > 0 ? <InboxDetail id={ id } /> : <InboxList />;
}
