// The settings controls of Studio, registered through the public API when the Settings screen loads, in the same
// register as those of add-ons. SettingsSection picks them by `control` or by type (controlOf()). The section Fonts is
// a component of its own.
import FontsSection from '../../fonts/section';
import Choices from './choices';
import ConsentProviders from './consent-providers';
import Lines from './lines';
import Media from './media';
import NewsCategories from './news-categories';
import OpeningHours from './opening-hours';
import Page from './pages';
import People from './people';
import Redirects from './redirects';
import Secret from './secret';
import SpecialHours from './special-hours';
import Textarea from './textarea';

Object.entries( {
	choices: Choices,
	'consent-providers': ConsentProviders,
	lines: Lines,
	media: Media,
	'news-categories': NewsCategories,
	'opening-hours': OpeningHours,
	page: Page,
	people: People,
	redirects: Redirects,
	secret: Secret,
	'special-hours': SpecialHours,
	textarea: Textarea,
} ).forEach( ( [ name, Control ] ) =>
	window.leitviaStudio.registerSettingsControl( name, Control )
);
window.leitviaStudio.registerSettingsComponent(
	'leitvia-studio/fonts',
	FontsSection
);
