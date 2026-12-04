// Entry point of the setup assistant (admin.php?page=leitvia-setup, Setup::enqueue()). Steps of add-ons register
// through window.leitviaStudio before the DOM is ready; their scripts load with this one.
import { createRoot } from '@wordpress/element';
import domReady from '@wordpress/dom-ready';
import Wizard from './setup/wizard';
import './setup/style.scss';

domReady( () => {
	const root = document.getElementById( 'leitvia-setup-root' );
	if ( root && window.leitviaSetup ) {
		createRoot( root ).render( <Wizard data={ window.leitviaSetup } /> );
	}
} );
