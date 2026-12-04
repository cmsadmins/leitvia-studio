// Public JS API of Leitvia Studio, handle leitvia-studio-api, global window.leitviaStudio: the registers for Lab panels,
// settings controls and tabs of the page Content, and the building blocks of the Studio screens for add-ons (FontPicker:
// the font pairs, fonts apart and More fonts of the setup wizard and the section Fonts).
import { lazy, Suspense } from '@wordpress/element';
import ConfirmDialog from './admin/confirm-dialog';
import More from './admin/more';
import { notify } from './admin/notify';
import StatusList from './admin/status-list';
import FontPicker from './admin/fonts/font-picker';
import Tabs from './admin/tabs';
import HelpLink from './admin/settings/help-link';
import ModeSwitch from './admin/settings/mode-switch';
import SaveBar from './admin/settings/save-bar';
import {
	getContentTabs,
	getLabPanels,
	getSetupStarters,
	getSetupSteps,
	getSettingsComponents,
	getSettingsControls,
	registerContentTab,
	registerLabPanel,
	registerSetupStarter,
	registerSetupStep,
	registerSettingsComponent,
	registerSettingsControl,
} from './admin/registers';

// DataForm brings its own copy of the components; it loads only when an add-on renders a section.
const LazySection = lazy( () => import( './admin/settings/settings-section' ) );
const SettingsSection = ( props ) => (
	<Suspense fallback={ null }>
		<LazySection { ...props } />
	</Suspense>
);

window.leitviaStudio = Object.freeze( {
	registerLabPanel,
	getLabPanels,
	registerSettingsControl,
	getSettingsControls,
	registerSettingsComponent,
	getSettingsComponents,
	registerContentTab,
	getContentTabs,
	registerSetupStep,
	getSetupSteps,
	registerSetupStarter,
	getSetupStarters,
	ModeSwitch,
	HelpLink,
	SettingsSection,
	SaveBar,
	More,
	StatusList,
	Tabs,
	ConfirmDialog,
	FontPicker,
	notify,
} );
