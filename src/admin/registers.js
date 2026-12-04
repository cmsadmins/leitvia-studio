// Registers of the public JS API (src/api.js): Lab panels, settings controls, section components and tabs of the page
// Content. Without JSX, so
// node can load it in tests/unit/studio-api.test.mjs.
import { applyFilters } from '@wordpress/hooks';

const panels = new Map();
const controls = new Map();
const components = new Map();
const contentTabs = new Map();
const setupSteps = new Map();
const setupStarters = new Map();

/**
 * Adds a component to a register, once per name.
 *
 * @param {Map}                           register  Register.
 * @param {string}                        kind      Kind for the error, such as Lab panel.
 * @param {string}                        name      Name.
 * @param {import('react').ComponentType} Component React component.
 */
function add( register, kind, name, Component ) {
	if ( register.has( name ) ) {
		throw new Error( `${ kind } "${ name }" is already registered` );
	}
	register.set( name, Component );
}

/**
 * Register a React component as a panel in the Lab detail view. The PHP lab_panels entry decides who sees it.
 *
 * @param {string}                                                 name      Name of the PHP lab_panels entry.
 * @param {import('react').ComponentType<Record<string, unknown>>} Component React component.
 */
export function registerLabPanel( name, Component ) {
	add( panels, 'Lab panel', name, Component );
}

/**
 * All registered Lab panels, filterable with leitvia-studio.labPanels.
 *
 * @return {Map<string, import('react').ComponentType<Record<string, unknown>>>} Panels by name.
 */
export function getLabPanels() {
	return applyFilters( 'leitvia-studio.labPanels', new Map( panels ) );
}

/**
 * Register the control of settings fields whose PHP field names it with `control`. It gets { field, value, onChange,
 * onDirty }; a control that saves on its own keeps its draft outside its state (the section mounts anew after every
 * save and change of tab) and calls onDirty( true ) while the draft differs from what is saved, onDirty( false )
 * afterwards, so the save bar names it and the browser asks before the page is left.
 *
 * @param {string}                                                 name      Name in the field's `control`.
 * @param {import('react').ComponentType<Record<string, unknown>>} Component React component.
 */
export function registerSettingsControl( name, Component ) {
	add( controls, 'Settings control', name, Component );
}

/**
 * Register a component that replaces the form of a settings section whose PHP section names it with `component`. It
 * gets { section, values, onChange, onValues, onDirty } (as for controls) and renders the buttons of the section's actions itself; an action
 * runs with POST /leitvia-studio/v1/settings/<section>/actions/<action> and its JSON body as input, and onValues takes
 * the values of its answer.
 *
 * @param {string}                                                 name      Name in the section's `component`.
 * @param {import('react').ComponentType<Record<string, unknown>>} Component React component.
 */
export function registerSettingsComponent( name, Component ) {
	add( components, 'Settings component', name, Component );
}

/**
 * Register the component of a tab of the page Content whose PHP entry of the filter leitvia_studio_content_tabs has
 * this name; the PHP entry decides who sees it.
 *
 * @param {string}                        name      Tab name.
 * @param {import('react').ComponentType} Component React component.
 */
export function registerContentTab( name, Component ) {
	add( contentTabs, 'Content tab', name, Component );
}

/** @return {Map<string, import('react').ComponentType>} Tabs of the page Content by name. */
export const getContentTabs = () => new Map( contentTabs );

/** @return {Map<string, import('react').ComponentType<Record<string, unknown>>>} Settings controls by name. */
export const getSettingsControls = () => new Map( controls );

/** @return {Map<string, import('react').ComponentType<Record<string, unknown>>>} Section components by name. */
export const getSettingsComponents = () => new Map( components );

/**
 * Register a step of the setup wizard. Component gets { draft, update( partial ), settings, next(), data }; `order`
 * places it among the Free steps (10 to 50), `before: true` puts it before step 1 outside the count, like the key
 * step of an add-on.
 *
 * @param {string}                                                                                     name Step name.
 * @param {{title: string, order: number, Component: import('react').ComponentType, before?: boolean}} step Step.
 */
export function registerSetupStep( name, step ) {
	add( setupSteps, 'Setup step', name, step );
}

/** @return {Map<string, Object>} Setup steps by name. */
export const getSetupSteps = () => new Map( setupSteps );

/**
 * Register a source of starting points of the wizard. `load` resolves to a list of
 * { recipe, title, description, image, locked, lockReason, actionUrl, actionLabel, look? }; look 'own' means the
 * starting point brings its own look.
 *
 * @param {string}                                      name    Name.
 * @param {{order: number, load: () => Promise<Array>}} starter Starter source.
 */
export function registerSetupStarter( name, starter ) {
	add( setupStarters, 'Setup starter', name, starter );
}

/** @return {Map<string, Object>} Starter sources by name. */
export const getSetupStarters = () => new Map( setupStarters );
