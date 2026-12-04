// TabPanel of @wordpress/components whose selected tab lives in ?tab= of the URL, so a reload or a link from another
// screen opens the same tab. The URL changes with history.replaceState, without a new history entry. A tab change keeps
// only page and tab, so a detail such as ?package= of the Inbox does not open again on the way back; the first tab put
// into a URL without one keeps the rest. Tabs inside a tab of a group page use their own argument (`param`, ?view=).
// With `overflow`, tabs that do not fit in one row move into a menu "More"; the selected tab always stays in the row.
import { __ } from '@wordpress/i18n';
import {
	createPortal,
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { DropdownMenu, TabPanel } from '@wordpress/components';
import { addQueryArgs, getQueryArg } from '@wordpress/url';

/**
 * Puts a tab into ?tab= of the URL; Tabs mounted afterwards open it.
 *
 * @param {string} name    Tab name.
 * @param {string} [param] Query argument of the tabs, view for tabs inside a tab of a group page.
 */
export function setTabInUrl( name, param = 'tab' ) {
	const { href, pathname } = window.location;
	window.history.replaceState(
		window.history.state,
		'',
		addQueryArgs( pathname, {
			page: getQueryArg( href, 'page' ),
			tab: getQueryArg( href, 'tab' ),
			[ param ]: name,
		} )
	);
}

// The first `count` tabs; when the selected one is not among them, it takes the place of the last.
function fit( tabs, count, current ) {
	const row = tabs.slice( 0, count );
	const selected = tabs.find( ( tab ) => tab.name === current );
	return ! selected || row.includes( selected )
		? row
		: [ ...tabs.slice( 0, count - 1 ), selected ];
}

/**
 * @param {Object}                                     props
 * @param {Array<{name: string, title: string}>}       props.tabs       Tabs as TabPanel takes them.
 * @param {string}                                     props.className  Class of the TabPanel.
 * @param {boolean}                                    [props.overflow] Tabs that do not fit go into "More".
 * @param {string}                                     [props.param]    Query argument of the selected tab.
 * @param {(tab: Object) => import('react').ReactNode} props.children   Content of the selected tab.
 */
export default function Tabs( {
	tabs,
	className,
	overflow = false,
	param = 'tab',
	children,
} ) {
	const ref = useRef();
	const [ count, setCount ] = useState( tabs.length );
	// A tab chosen in "More" mounts the TabPanel anew with that tab, then gets the focus.
	const [ chosen, setChosen ] = useState( 0 );
	const current = getQueryArg( window.location.href, param );
	const shown = overflow ? fit( tabs, count, current ) : tabs;
	const rest = tabs.filter( ( tab ) => ! shown.includes( tab ) );

	// Drops tabs until the row no longer wraps; runs before paint, so the wrapped row is never seen.
	useLayoutEffect( () => {
		const items = overflow
			? ref.current.querySelectorAll(
					'.components-tab-panel__tabs [role="tab"]'
				)
			: [];
		const wrapped = [ ...items ].findIndex(
			( item ) => item.offsetTop > items[ 0 ].offsetTop
		);
		if ( wrapped > 0 ) {
			setCount( wrapped );
		}
	}, [ overflow, count, tabs.length, chosen ] );

	// A wider or narrower screen measures again from all tabs.
	useEffect( () => {
		if ( ! overflow ) {
			return;
		}
		let width = ref.current.offsetWidth;
		const observer = new window.ResizeObserver( () => {
			if ( ref.current.offsetWidth !== width ) {
				width = ref.current.offsetWidth;
				setCount( tabs.length );
			}
		} );
		observer.observe( ref.current );
		return () => observer.disconnect();
	}, [ overflow, tabs.length ] );

	// The menu sits right after the tab list, before the content, so the keyboard reaches it with the tabs (WCAG
	// 2.4.3). TabPanel offers no slot there; a node of our own next to the list takes the menu.
	const [ slot, setSlot ] = useState( null );
	useLayoutEffect( () => {
		if ( ! overflow ) {
			return;
		}
		const node = document.createElement( 'div' );
		node.className = 'leitvia-studio-tabs__more';
		ref.current
			.querySelector( '.components-tab-panel__tabs' )
			?.after( node );
		setSlot( node );
		return () => node.remove();
	}, [ overflow, chosen ] );

	useEffect( () => {
		if ( chosen ) {
			ref.current
				.querySelector( '[role="tab"][aria-selected="true"]' )
				?.focus();
		}
	}, [ chosen ] );

	return (
		<div
			ref={ ref }
			className={ overflow ? 'leitvia-studio-tabs-overflow' : undefined }
		>
			<TabPanel
				key={ chosen }
				className={ [ 'leitvia-studio-tabs', className ]
					.filter( Boolean )
					.join( ' ' ) }
				tabs={ shown }
				initialTabName={
					shown.some( ( tab ) => tab.name === current )
						? current
						: undefined
				}
				onSelect={ ( name ) => {
					// TabPanel also calls this on mount; the URL of the open tab (with its ?package=) stays as it is.
					const { href } = window.location;
					if ( undefined === getQueryArg( href, param ) ) {
						window.history.replaceState(
							window.history.state,
							'',
							addQueryArgs( href, { [ param ]: name } )
						);
					} else if ( name !== getQueryArg( href, param ) ) {
						setTabInUrl( name, param );
					}
				} }
			>
				{ children }
			</TabPanel>
			{ slot &&
				rest.length > 0 &&
				createPortal(
					<DropdownMenu
						icon="ellipsis"
						label={ __( 'More', 'leitvia-studio' ) }
						controls={ rest.map( ( tab ) => ( {
							title: tab.title,
							onClick: () => {
								setTabInUrl( tab.name, param );
								setChosen( ( n ) => n + 1 );
							},
						} ) ) }
					/>,
					slot
				) }
		</div>
	);
}
