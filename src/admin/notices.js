// Status messages of notify(): notices above the screen, snackbars at the bottom. Used by the Studio screens and the
// setup assistant.
import { NoticeList, SnackbarList } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';

export default function Notices() {
	const notices = useSelect(
		( select ) => select( noticesStore ).getNotices(),
		[]
	);
	const { removeNotice } = useDispatch( noticesStore );
	return (
		<>
			<NoticeList
				notices={ notices.filter(
					( notice ) => 'snackbar' !== notice.type
				) }
				onRemove={ removeNotice }
			/>
			<SnackbarList
				className="leitvia-studio__snackbars"
				notices={ notices.filter(
					( notice ) => 'snackbar' === notice.type
				) }
				onRemove={ removeNotice }
			/>
		</>
	);
}
