// Group page of the menu: its screens as tabs (Admin::tabs(), window.leitviaStudioAdmin.tabs), the open one in ?tab=.
// A tab shows the screen module of its earlier page with its intro, or the component an add-on registered for it
// (registerContentTab). The browser title names the open tab before the page, as Admin::load_group() set it.
import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import Intro from './intro';
import Loading from './loading';
import { loadScreen } from './routes';
import Tabs from './tabs';

// The browser title after the tab, from the first separator on; WordPress puts "‹" between its parts.
const REST = document.title.slice(
	Math.max( 0, document.title.indexOf( ' ‹ ' ) )
);

function Panel( { tab } ) {
	const [ module, setModule ] = useState();
	useEffect( () => {
		document.title = tab.title + REST;
		( tab.screen
			? loadScreen( tab.screen )
			: Promise.resolve( {
					default: window.leitviaStudio
						.getContentTabs()
						.get( tab.name ),
				} )
		).then( setModule );
	}, [ tab ] );
	if ( undefined === module ) {
		return <Loading />;
	}
	// An add-on tab whose script registered no component.
	if ( ! module?.default ) {
		return (
			<p>{ __( 'This tab could not be loaded.', 'leitvia-studio' ) }</p>
		);
	}
	const Screen = module.default;
	return (
		<>
			{ module.intro && (
				<Intro screen={ tab.screen }>{ module.intro }</Intro>
			) }
			<Screen />
		</>
	);
}

export default function Group() {
	const tabs = window.leitviaStudioAdmin?.tabs ?? [];
	return (
		<Tabs className="leitvia-studio-group" tabs={ tabs }>
			{ ( tab ) => <Panel key={ tab.name } tab={ tab } /> }
		</Tabs>
	);
}
