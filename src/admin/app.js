// App shell: page heading, the intro sentence of the screen (export `intro`, optional) with its help link, status
// messages and the screen of the current page.
import { useEffect, useState } from '@wordpress/element';
import Intro from './intro';
import Loading from './loading';
import Notices from './notices';
import { loadScreen } from './routes';

export default function App( { screen } ) {
	const [ module, setModule ] = useState();
	useEffect( () => {
		loadScreen( screen ).then( setModule );
	}, [ screen ] );
	if ( undefined === module ) {
		return <Loading />;
	}
	if ( ! module ) {
		return null;
	}
	const Screen = module.default;
	return (
		<>
			<h1 className="wp-heading-inline">{ module.title }</h1>
			<hr className="wp-header-end" />
			{ module.intro && (
				<Intro screen={ screen }>{ module.intro }</Intro>
			) }
			<Notices />
			<Screen />
		</>
	);
}
