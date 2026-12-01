// Settings screen: the option leitvia_studio_settings on DataForm in four tabs (General, Privacy, Business and SEO,
// Effects), saved at once through /wp/v2/settings with one button, which also keeps what other tabs changed. Each field has one plain sentence; what an expert or the
// privacy policy needs sits in a closed details block below the fields of its tab. The add-on list is on General.
// Lists (consent providers, area served, opening hours, profiles) are rows or text areas with one entry per line; the
// server cleans them (Settings::sanitize()).
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { speak } from '@wordpress/a11y';
import { decodeEntities } from '@wordpress/html-entities';
import { DataForm, DataViews } from '@wordpress/dataviews/wp';
import {
	Button,
	CheckboxControl,
	Flex,
	RadioControl,
	SelectControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { addQueryArgs, getQueryArg } from '@wordpress/url';
import { errorText, screenUrl } from '../common';
import Loading from '../loading';
import More from '../more';
import { notify } from '../notify';
import Tabs from '../tabs';
import { settings } from '../../lab/common';

export const title = __( 'Settings', 'leitvia-studio' );

export const intro = __(
	'Choose how Studio works on this site and which outside services the browsers of your visitors may contact.',
	'leitvia-studio'
);

// Product name from Admin::enqueue(), filter leitvia_studio_brand.
const BRAND = settings.brand ?? 'Leitvia Studio';
const OPTION = 'leitvia_studio_settings';

/**
 * Loads a REST collection once: null while loading, then the items (empty on an error).
 *
 * @param {string} path REST path.
 * @return {Array|null} Items.
 */
function useCollection( path ) {
	const [ items, setItems ] = useState( null );
	useEffect( () => {
		apiFetch( { path } )
			.then( setItems )
			.catch( () => setItems( [] ) );
	}, [ path ] );
	return items;
}

// Setting news_categories: empty means every post is news; "Only these categories" shows the category list.
function NewsCategories( { data, field, onChange } ) {
	const value = data.news_categories ?? [];
	const [ only, setOnly ] = useState( value.length > 0 );
	const categories = useCollection(
		'/wp/v2/categories?per_page=100&_fields=id,name&orderby=name'
	);
	const set = ( ids ) => onChange( { news_categories: ids } );
	return (
		<fieldset>
			{ /* Own id: the radio control of DataForm (setting motion) counts its ids apart from this one, so both
			started at inspector-radio-control-0 and the options took the labels of the other group. */ }
			<RadioControl
				id="leitvia-news-categories"
				label={ field.label }
				help={ field.description }
				selected={ only ? 'only' : 'all' }
				options={ [
					{
						label: __( 'All posts', 'leitvia-studio' ),
						value: 'all',
					},
					{
						label: __( 'Only these categories', 'leitvia-studio' ),
						value: 'only',
					},
				] }
				onChange={ ( choice ) => {
					setOnly( 'only' === choice );
					if ( 'all' === choice ) {
						set( [] );
					}
				} }
			/>
			{ only &&
				( categories ?? [] ).map( ( category ) => (
					<CheckboxControl
						key={ category.id }
						__nextHasNoMarginBottom
						label={ decodeEntities( category.name ) }
						checked={ value.includes( category.id ) }
						onChange={ ( checked ) =>
							set(
								checked
									? [ ...value, category.id ]
									: value.filter(
											( id ) => id !== category.id
										)
							)
						}
					/>
				) ) }
		</fieldset>
	);
}

// Setting editorial_page: a published page, or none.
function EditorialPage( { data, field, onChange } ) {
	const pages = useCollection(
		'/wp/v2/pages?per_page=100&status=publish&_fields=id,title&orderby=title&order=asc'
	);
	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ field.label }
			help={ field.description }
			value={ String( data.editorial_page ?? 0 ) }
			options={ [
				{ label: __( 'None', 'leitvia-studio' ), value: '0' },
				...( pages ?? [] ).map( ( page ) => ( {
					label:
						decodeEntities( page.title.rendered ) ||
						`#${ page.id }`,
					value: String( page.id ),
				} ) ),
			] }
			onChange={ ( id ) => onChange( { editorial_page: Number( id ) } ) }
		/>
	);
}

/**
 * A list of texts as a text area with one entry per line. The text stays as typed while the list leaves out empty
 * lines, so a new line can be started.
 *
 * @param {Object}                    props
 * @param {string}                    props.label    Label.
 * @param {string}                    props.help     Help text.
 * @param {string[]}                  props.value    Entries.
 * @param {(value: string[]) => void} props.onChange Called with the entries.
 */
function LinesControl( { label, help, value, onChange } ) {
	const [ text, setText ] = useState( ( value ?? [] ).join( '\n' ) );
	return (
		<TextareaControl
			__nextHasNoMarginBottom
			label={ label }
			help={ help }
			rows={ 3 }
			value={ text }
			onChange={ ( next ) => {
				setText( next );
				onChange(
					next
						.split( '\n' )
						.map( ( line ) => line.trim() )
						.filter( Boolean )
				);
			} }
		/>
	);
}

// Settings organization_area_served and organization_same_as: one entry per line.
function Lines( { data, field, onChange } ) {
	return (
		<LinesControl
			label={ field.label }
			help={ field.description }
			value={ data[ field.id ] }
			onChange={ ( entries ) => onChange( { [ field.id ]: entries } ) }
		/>
	);
}

/**
 * Rows of a list setting: each row a group with its fields and a remove button, below them a button that adds a row.
 * Adding and removing is announced; after removing, the focus goes to the add button.
 *
 * @param {Object}                                                                        props
 * @param {string}                                                                        props.label    Legend of the list.
 * @param {string}                                                                        props.help     Sentence below the legend.
 * @param {Object[]}                                                                      props.rows     Rows.
 * @param {Object}                                                                        props.blank    A new row.
 * @param {string}                                                                        props.name     Name of a row with %d for its number, such as "Provider %d".
 * @param {string}                                                                        props.add      Label of the add button.
 * @param {(rows: Object[]) => void}                                                      props.onChange Called with the rows.
 * @param {(row: Object, change: (changes: Object) => void) => import('react').ReactNode} props.children Fields of a row.
 */
function Rows( { label, help, rows, blank, name, add, onChange, children } ) {
	const addButton = useRef();
	const change = ( index ) => ( changes ) =>
		onChange(
			rows.map( ( row, i ) =>
				i === index ? { ...row, ...changes } : row
			)
		);
	return (
		<fieldset className="leitvia-studio-settings__rows">
			<legend>{ label }</legend>
			<p>{ help }</p>
			{ rows.map( ( row, index ) => {
				const rowName = sprintf( name, index + 1 );
				return (
					// The count in the key renews the rows after adding or removing one, so a text area never keeps
					// the text of the row that stood there before.
					<fieldset key={ `${ rows.length }-${ index }` }>
						<legend>{ rowName }</legend>
						{ children( row, change( index ) ) }
						<Flex justify="flex-start">
							<Button
								__next40pxDefaultSize
								variant="secondary"
								isDestructive
								onClick={ () => {
									onChange(
										rows.filter( ( _, i ) => i !== index )
									);
									speak(
										sprintf(
											/* translators: %s: name of a row, such as Provider 2. */
											__(
												'%s removed.',
												'leitvia-studio'
											),
											rowName
										)
									);
									addButton.current?.focus();
								} }
							>
								{ sprintf(
									/* translators: %s: name of a row, such as Provider 2. */
									__( 'Remove %s', 'leitvia-studio' ),
									rowName
								) }
							</Button>
						</Flex>
					</fieldset>
				);
			} ) }
			<Flex justify="flex-start">
				<Button
					ref={ addButton }
					__next40pxDefaultSize
					variant="secondary"
					onClick={ () => {
						onChange( [ ...rows, blank ] );
						speak(
							sprintf(
								/* translators: %s: name of a row, such as Provider 2. */
								__( '%s added.', 'leitvia-studio' ),
								sprintf( name, rows.length + 1 )
							)
						);
					} }
				>
					{ add }
				</Button>
			</Flex>
		</fieldset>
	);
}

// Setting consent_providers: providers of the block Embed behind consent with name, hosts, purpose and privacy policy.
function Providers( { data, field, onChange } ) {
	return (
		<Rows
			label={ field.label }
			help={ field.description }
			rows={ data.consent_providers ?? [] }
			blank={ {
				key: '',
				label: '',
				hosts: [],
				purpose: '',
				privacy: '',
			} }
			/* translators: %d: number of the provider in the list. */
			name={ __( 'Provider %d', 'leitvia-studio' ) }
			add={ __( 'Add provider', 'leitvia-studio' ) }
			onChange={ ( rows ) => onChange( { consent_providers: rows } ) }
		>
			{ ( row, change ) => (
				<>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Name', 'leitvia-studio' ) }
						value={ row.label }
						onChange={ ( value ) => change( { label: value } ) }
					/>
					<LinesControl
						label={ __( 'Hosts', 'leitvia-studio' ) }
						help={ __(
							'One host name per line, such as planner.example.com; its subdomains count too.',
							'leitvia-studio'
						) }
						value={ row.hosts }
						onChange={ ( hosts ) => change( { hosts } ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Purpose', 'leitvia-studio' ) }
						help={ __(
							'One sentence for the placeholder, shown before the sentence on the data the provider receives.',
							'leitvia-studio'
						) }
						value={ row.purpose }
						onChange={ ( purpose ) => change( { purpose } ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="url"
						label={ __(
							'Privacy policy of the provider',
							'leitvia-studio'
						) }
						help={ __(
							'Address starting with https://.',
							'leitvia-studio'
						) }
						value={ row.privacy }
						onChange={ ( privacy ) => change( { privacy } ) }
					/>
				</>
			) }
		</Rows>
	);
}

// Days of opening hours as schema.org names them (Organization::DAYS), with their labels.
const DAYS = [
	[ 'Monday', __( 'Monday', 'leitvia-studio' ) ],
	[ 'Tuesday', __( 'Tuesday', 'leitvia-studio' ) ],
	[ 'Wednesday', __( 'Wednesday', 'leitvia-studio' ) ],
	[ 'Thursday', __( 'Thursday', 'leitvia-studio' ) ],
	[ 'Friday', __( 'Friday', 'leitvia-studio' ) ],
	[ 'Saturday', __( 'Saturday', 'leitvia-studio' ) ],
	[ 'Sunday', __( 'Sunday', 'leitvia-studio' ) ],
];

// Setting organization_opening_hours: rows of days with the time the business opens and closes.
function OpeningHours( { data, field, onChange } ) {
	return (
		<Rows
			label={ field.label }
			help={ field.description }
			rows={ data.organization_opening_hours ?? [] }
			blank={ { days: [], opens: '08:00', closes: '17:00' } }
			/* translators: %d: number of the row of opening hours. */
			name={ __( 'Opening hours %d', 'leitvia-studio' ) }
			add={ __( 'Add opening hours', 'leitvia-studio' ) }
			onChange={ ( rows ) =>
				onChange( { organization_opening_hours: rows } )
			}
		>
			{ ( row, change ) => (
				<>
					<div className="leitvia-studio-settings__days">
						{ DAYS.map( ( [ day, label ] ) => (
							<CheckboxControl
								key={ day }
								__nextHasNoMarginBottom
								label={ label }
								checked={ row.days.includes( day ) }
								onChange={ ( checked ) =>
									change( {
										days: DAYS.map( ( [ d ] ) => d ).filter(
											( d ) =>
												d === day
													? checked
													: row.days.includes( d )
										),
									} )
								}
							/>
						) ) }
					</div>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="time"
						label={ __( 'Opens', 'leitvia-studio' ) }
						value={ row.opens }
						onChange={ ( opens ) => change( { opens } ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="time"
						label={ __( 'Closes', 'leitvia-studio' ) }
						value={ row.closes }
						onChange={ ( closes ) => change( { closes } ) }
					/>
				</>
			) }
		</Rows>
	);
}

// Kinds of business of Organization::TYPES, in the same order.
const ORGANIZATION_TYPES = [
	{
		value: 'Organization',
		label: __( 'Organization, no local business', 'leitvia-studio' ),
	},
	{ value: 'LocalBusiness', label: __( 'Local business', 'leitvia-studio' ) },
	{
		value: 'HomeAndConstructionBusiness',
		label: __( 'Trade or construction business', 'leitvia-studio' ),
	},
	{
		value: 'GeneralContractor',
		label: __( 'General contractor', 'leitvia-studio' ),
	},
	{ value: 'Electrician', label: __( 'Electrician', 'leitvia-studio' ) },
	{ value: 'Plumber', label: __( 'Plumber', 'leitvia-studio' ) },
	{
		value: 'HVACBusiness',
		label: __( 'Heating and air conditioning', 'leitvia-studio' ),
	},
	{ value: 'RoofingContractor', label: __( 'Roofer', 'leitvia-studio' ) },
	{
		value: 'HousePainter',
		label: __( 'Painter and decorator', 'leitvia-studio' ),
	},
	{ value: 'AutoRepair', label: __( 'Car repair', 'leitvia-studio' ) },
	{ value: 'Restaurant', label: __( 'Restaurant', 'leitvia-studio' ) },
	{ value: 'Store', label: __( 'Shop', 'leitvia-studio' ) },
	{
		value: 'HealthAndBeautyBusiness',
		label: __( 'Health and beauty', 'leitvia-studio' ),
	},
	{
		value: 'LodgingBusiness',
		label: __( 'Hotel or holiday home', 'leitvia-studio' ),
	},
	{
		value: 'ProfessionalService',
		label: __(
			'Consulting or other professional service',
			'leitvia-studio'
		),
	},
	{
		value: 'LegalService',
		label: __( 'Law firm or notary', 'leitvia-studio' ),
	},
	{
		value: 'AccountingService',
		label: __( 'Tax advice or accounting', 'leitvia-studio' ),
	},
	{
		value: 'FinancialService',
		label: __( 'Financial service', 'leitvia-studio' ),
	},
	{
		value: 'RealEstateAgent',
		label: __( 'Estate agent', 'leitvia-studio' ),
	},
];

const FIELDS = [
	{
		id: 'hide_product_notes',
		label: __( 'Hide product notes on Studio screens', 'leitvia-studio' ),
		description: __(
			'Hides the notes for every user; each user can also dismiss them just for themselves.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'delete_data_on_uninstall',
		label: __(
			'Delete all Studio data when the plugin is deleted',
			'leitvia-studio'
		),
		description: __(
			'Removes token sets, the content model and other Studio data together with the plugin; your pages stay.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'allow_gravatar',
		label: __(
			'Allow Gravatar for users and commenters without a local picture',
			'leitvia-studio'
		),
		description: __(
			'Off by default. When on, Gravatar, a service of Automattic Inc. in the USA, receives the IP address of every visitor, which under the GDPR usually needs their consent.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'consent_embeds',
		label: __(
			'Ask visitors before loading embedded content from other sites',
			'leitvia-studio'
		),
		description: __(
			'Videos and posts from sites such as YouTube load only after the visitor agrees.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'emoji_script',
		label: __( 'Load the emoji script of WordPress', 'leitvia-studio' ),
		description: __(
			"Off by default. When on, older browsers load emoji images from WordPress.org, which receives the visitor's IP address.",
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'map_tile_url',
		label: __( 'Map tile server', 'leitvia-studio' ),
		description: __(
			'Where the Map block loads its map images from; maps appear only after the visitor agrees.',
			'leitvia-studio'
		),
		type: 'text',
	},
	{
		id: 'consent_providers',
		label: __( 'Providers of embedded content', 'leitvia-studio' ),
		description: __(
			'Providers whose content the block Embed behind consent loads, such as a configurator or a booking tool. Each gets its own placeholder and its own "Always allow".',
			'leitvia-studio'
		),
		type: 'array',
		Edit: Providers,
	},
	{
		id: 'guard_site_editor_contrast',
		label: __(
			'Block saving palettes that fail the contrast pairs in the Site Editor',
			'leitvia-studio'
		),
		description: __(
			'Stops saving colors in the Site Editor when text on them would be hard to read.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'motion',
		label: __( 'Motion on scroll', 'leitvia-studio' ),
		description: __(
			'How blocks with an animation move into view. Off loads no animation at all.',
			'leitvia-studio'
		),
		type: 'text',
		Edit: 'radio',
		elements: [
			{ value: 'off', label: __( 'Off', 'leitvia-studio' ) },
			{ value: 'subtle', label: __( 'Subtle', 'leitvia-studio' ) },
			{ value: 'bold', label: __( 'Bold', 'leitvia-studio' ) },
		],
	},
	{
		id: 'reading_progress',
		label: __( 'Reading progress', 'leitvia-studio' ),
		description: __(
			'Off by default. When on, a thin line in the accent color at the lower edge of the header grows as a post or an article page scrolls.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'page_transition',
		label: __( 'Page transition', 'leitvia-studio' ),
		description: __(
			'Off by default. When on, the content cross-fades from one page to the next while header and footer stand still, in browsers that support it.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'organization_street',
		label: __( 'Street and number', 'leitvia-studio' ),
		description: __(
			'Address, phone and email go into the structured data of the organization, unless an SEO plugin is active. Empty fields stay out.',
			'leitvia-studio'
		),
		type: 'text',
	},
	{
		id: 'organization_postal_code',
		label: __( 'Postal code', 'leitvia-studio' ),
		type: 'text',
	},
	{
		id: 'organization_city',
		label: __( 'City', 'leitvia-studio' ),
		type: 'text',
	},
	{
		id: 'organization_country',
		label: __( 'Country code', 'leitvia-studio' ),
		description: __(
			'Two letters, such as DE, AT or CH.',
			'leitvia-studio'
		),
		type: 'text',
	},
	{
		id: 'organization_phone',
		label: __( 'Phone', 'leitvia-studio' ),
		type: 'text',
	},
	{
		id: 'organization_email',
		label: __( 'Email', 'leitvia-studio' ),
		type: 'email',
	},
	{
		id: 'organization_type',
		label: __( 'Kind of business', 'leitvia-studio' ),
		description: __(
			'Organization, or the kind of local business search engines show for your site.',
			'leitvia-studio'
		),
		type: 'text',
		Edit: 'select',
		elements: ORGANIZATION_TYPES,
	},
	{
		id: 'organization_founding_date',
		label: __( 'Founded', 'leitvia-studio' ),
		// A date in ISO format, not a range.
		// eslint-disable-next-line @wordpress/i18n-hyphenated-range
		description: __(
			'The year, or year, month and day: 1962 or 1962-04-01.',
			'leitvia-studio'
		),
		type: 'text',
	},
	{
		id: 'organization_founder',
		label: __( 'Founder or owner', 'leitvia-studio' ),
		description: __(
			'The person who founded or owns the business, as search engines show it.',
			'leitvia-studio'
		),
		type: 'text',
	},
	{
		id: 'organization_copyright_since',
		label: __( 'Copyright since', 'leitvia-studio' ),
		description: __(
			'First year of the copyright line in the footer, such as 2009. Leave it empty for the current year only.',
			'leitvia-studio'
		),
		type: 'text',
	},
	{
		id: 'organization_copyright_holder',
		label: __( 'Copyright holder', 'leitvia-studio' ),
		description: __(
			'Name after the years in the copyright line of the footer.',
			'leitvia-studio'
		),
		type: 'text',
	},
	{
		id: 'organization_area_served',
		label: __( 'Area served', 'leitvia-studio' ),
		description: __( 'One town or region per line.', 'leitvia-studio' ),
		type: 'array',
		Edit: Lines,
	},
	{
		id: 'organization_opening_hours',
		label: __( 'Opening hours', 'leitvia-studio' ),
		description: __(
			'Only for a local business. One row per group of days with the same hours.',
			'leitvia-studio'
		),
		type: 'array',
		Edit: OpeningHours,
	},
	{
		id: 'organization_same_as',
		label: __( 'Profiles on other sites', 'leitvia-studio' ),
		description: __(
			'One address per line, starting with https://, such as your page in a business directory.',
			'leitvia-studio'
		),
		type: 'array',
		Edit: Lines,
	},
	{
		id: 'news_schema',
		label: __(
			'Add structured data to the front page, posts and author pages',
			'leitvia-studio'
		),
		description: __(
			'Helps search engines show the author and the date of your posts.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'author_website',
		label: __(
			'Name the website of the user profile for authors',
			'leitvia-studio'
		),
		description: __(
			'Only with the consent of your authors. Without it, structured data names an author with the profiles your site keeps for people, never with a private website.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'news_categories',
		label: __( 'Posts that are news', 'leitvia-studio' ),
		description: __(
			'News posts are marked as news articles and listed in the news sitemap.',
			'leitvia-studio'
		),
		type: 'array',
		Edit: NewsCategories,
	},
	{
		id: 'news_sitemap',
		label: __( 'Publish a news sitemap for Google News', 'leitvia-studio' ),
		description: __(
			'Lists the news of the last two days at /news.xml and names it in robots.txt.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'title_site_name',
		label: __(
			'Add the site name to titles where it fits',
			'leitvia-studio'
		),
		description: __(
			'Search results show "Title | Site name" while the whole stays within 60 characters and the title does not name the site yet. Without an SEO plugin.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'page_tags',
		label: __( 'Tags for pages', 'leitvia-studio' ),
		description: __(
			'Off by default. When on, pages take tags as posts do, and a tag archive lists the posts and pages with that tag.',
			'leitvia-studio'
		),
		type: 'boolean',
		Edit: 'toggle',
	},
	{
		id: 'editorial_page',
		label: __( 'Page with your editorial guidelines', 'leitvia-studio' ),
		description: __(
			'Linked in the structured data and in the author box of your posts.',
			'leitvia-studio'
		),
		type: 'integer',
		Edit: EditorialPage,
	},
];

const formOf = ( ids ) => ( { layout: { type: 'regular' }, fields: ids } );

const EXTENSION_FIELDS = [
	{
		id: 'label',
		label: __( 'Name', 'leitvia-studio' ),
		enableHiding: false,
	},
	{ id: 'version', label: __( 'Version', 'leitvia-studio' ) },
	{
		id: 'requires_studio',
		label: __( 'Requires Studio', 'leitvia-studio' ),
	},
	{
		id: 'status',
		label: __( 'Status', 'leitvia-studio' ),
		getValue: ( { item } ) => {
			if ( item.compatible ) {
				return __( 'Active', 'leitvia-studio' );
			}
			const reason =
				'requires_api' === item.reason
					? __(
							'needs a different Extension API version',
							'leitvia-studio'
						)
					: __( 'needs a newer Studio version', 'leitvia-studio' );
			/* translators: %s: reason why the add-on is not loaded. */
			return sprintf( __( 'Not loaded: %s', 'leitvia-studio' ), reason );
		},
	},
];

const EXTENSION_VIEW = {
	type: 'table',
	page: 1,
	perPage: 50,
	titleField: 'label',
	fields: [ 'version', 'requires_studio', 'status' ],
	layout: {},
};

function Extensions() {
	const [ items, setItems ] = useState( null );
	const [ view, setView ] = useState( EXTENSION_VIEW );

	useEffect( () => {
		apiFetch( { path: '/leitvia-studio/v1/extensions' } )
			.then( ( response ) => setItems( response.extensions ) )
			.catch( () => setItems( [] ) );
	}, [] );

	return (
		<section aria-label={ __( 'Extensions', 'leitvia-studio' ) }>
			<p>
				{ __(
					'Add-ons that extend Studio, and whether this Studio version loads them.',
					'leitvia-studio'
				) }
			</p>
			<DataViews
				data={ items ?? [] }
				fields={ EXTENSION_FIELDS }
				view={ view }
				onChangeView={ setView }
				getItemId={ ( item ) => item.slug }
				isLoading={ null === items }
				paginationInfo={ {
					totalItems: items?.length ?? 0,
					totalPages: 1,
				} }
				defaultLayouts={ { table: {} } }
				search={ false }
			>
				<DataViews.Layout />
			</DataViews>
		</section>
	);
}

// Dismissing is per user (Admin::render_slot()); this brings the notes back for the current user.
function ShowNotesAgain() {
	const [ dismissed, setDismissed ] = useState(
		Boolean( settings.notesDismissed )
	);
	if ( ! dismissed ) {
		return null;
	}
	const show = () =>
		apiFetch( {
			path: '/leitvia-studio/v1/notes/dismiss',
			method: 'DELETE',
		} )
			.then( () => {
				setDismissed( false );
				notify(
					'success',
					__(
						'Product notes are shown again on Studio screens.',
						'leitvia-studio'
					)
				);
			} )
			.catch( () =>
				notify(
					'error',
					__(
						'The product notes could not be shown again.',
						'leitvia-studio'
					)
				)
			);
	return (
		<Flex justify="flex-start">
			<Button __next40pxDefaultSize variant="secondary" onClick={ show }>
				{ __( 'Show product notes again', 'leitvia-studio' ) }
			</Button>
		</Flex>
	);
}

/**
 * Background of one setting in a details block: its name in bold, then the full text.
 *
 * @param {Object} props
 * @param {string} props.label Name of the setting.
 * @param {string} props.text  Text.
 */
function Background( { label, text } ) {
	return (
		<p>
			<strong>{ label }</strong> { text }
		</p>
	);
}

function General( { form } ) {
	return (
		<>
			{ form( [ 'hide_product_notes' ] ) }
			<ShowNotesAgain />
			{ form( [ 'delete_data_on_uninstall' ] ) }
			<More summary={ __( 'What is deleted', 'leitvia-studio' ) }>
				<p>
					{ __(
						'Also deletes token sets with their revisions, the Lab details of patterns, the usage index, the content model saved here and profile picture assignments. Studio settings are deleted in any case. Never deleted: patterns, global styles, profile pictures in the media library, content created with the content model and site details.',
						'leitvia-studio'
					) }
				</p>
			</More>
			<Group
				title={ __( 'Site Editor', 'leitvia-studio' ) }
				text={ __(
					'Uses the contrast pairs of the active theme. Token sets in Studio are always checked.',
					'leitvia-studio'
				) }
			>
				{ form( [ 'guard_site_editor_contrast' ] ) }
			</Group>
			<More summary={ __( 'Extensions', 'leitvia-studio' ) }>
				<Extensions />
			</More>
		</>
	);
}

function Privacy( { form } ) {
	return (
		<>
			{ form( [
				'allow_gravatar',
				'consent_embeds',
				'emoji_script',
				'map_tile_url',
				'consent_providers',
			] ) }
			<More
				summary={ __(
					'Who receives which data, for your privacy policy',
					'leitvia-studio'
				) }
			>
				<Background
					label={ __( 'Gravatar:', 'leitvia-studio' ) }
					text={ sprintf(
						/* translators: %s: product name. */
						__(
							"When on, every visitor's browser loads profile pictures from Gravatar, a service of Automattic Inc. in the USA, for everyone without a local picture, including people who leave comments. Gravatar receives the visitor's IP address and a hash of the author's email address on every page view. Under the GDPR you need a legal basis for this, usually consent, and an entry in your privacy policy. %s does not ask visitors for consent. Local pictures from the Media Library are always used first.",
							'leitvia-studio'
						),
						BRAND
					) }
				/>
				<Background
					label={ __( 'Embedded content:', 'leitvia-studio' ) }
					text={ __(
						'Videos, posts and other embeds from providers such as YouTube or X show a placeholder until the visitor loads them. Nothing is requested from the provider before that. Visitors can always allow a provider and revoke it again with the Consent settings block.',
						'leitvia-studio'
					) }
				/>
				<Background
					label={ __( 'Emoji script:', 'leitvia-studio' ) }
					text={ __(
						"When on, browsers without their own emoji font load emoji images from s.w.org, a server of WordPress.org, which receives the visitor's IP address. Feeds and emails then also link emoji images from there. Current browsers show emoji without it.",
						'leitvia-studio'
					) }
				/>
				<Background
					label={ __( 'Map tile server:', 'leitvia-studio' ) }
					text={ __(
						'Address of the map images for the Map block, starting with https:// and containing {z}, {x} and {y}. The default is the tile server of OpenStreetMap. Maps load only after the visitor agrees; check the terms of use and the privacy policy of the server you enter.',
						'leitvia-studio'
					) }
				/>
				<Background
					label={ __(
						'Providers of embedded content:',
						'leitvia-studio'
					) }
					text={ __(
						'The block Embed behind consent shows a placeholder with the name, the purpose and the privacy policy of the provider until the visitor loads the content. Nothing is requested from the provider before that, not even a preview image, which comes from your media library. Name each provider in your privacy policy.',
						'leitvia-studio'
					) }
				/>
			</More>
		</>
	);
}

// Heading of a group of fields within a long tab, with one sentence on what the group is for.
function Group( { title: heading, text, children } ) {
	return (
		<section className="leitvia-studio-settings__group">
			<h2>{ heading }</h2>
			{ text && <p>{ text }</p> }
			{ children }
		</section>
	);
}

function Business( { form } ) {
	return (
		<>
			<Group
				title={ __( 'Your business', 'leitvia-studio' ) }
				text={ __(
					'These facts go into the structured data that search engines show next to your site. The site details of the Content Model fill the blocks of your pages and are kept apart: when your address or phone number changes, change it there too.',
					'leitvia-studio'
				) }
			>
				<p>
					<a
						href={ screenUrl( 'leitvia-studio-model', {
							tab: 'details',
						} ) }
					>
						{ __( 'Open the site details', 'leitvia-studio' ) }
					</a>
				</p>
				{ form( [
					'organization_type',
					'organization_street',
					'organization_postal_code',
					'organization_city',
					'organization_country',
					'organization_phone',
					'organization_email',
					'organization_founding_date',
					'organization_founder',
					'organization_area_served',
					'organization_opening_hours',
					'organization_same_as',
					'organization_copyright_since',
					'organization_copyright_holder',
				] ) }
			</Group>
			<Group
				title={ __( 'Search engines', 'leitvia-studio' ) }
				text={ __(
					'What search engines learn about your pages, posts and authors.',
					'leitvia-studio'
				) }
			>
				{ form( [
					'news_schema',
					'author_website',
					'title_site_name',
					'editorial_page',
					'page_tags',
				] ) }
			</Group>
			<Group
				title={ __( 'News', 'leitvia-studio' ) }
				text={ __(
					'Which posts count as news, and the sitemap for Google News.',
					'leitvia-studio'
				) }
			>
				{ form( [ 'news_categories', 'news_sitemap' ] ) }
			</Group>
			<More>
				<Background
					label={ __( 'Structured data:', 'leitvia-studio' ) }
					text={ sprintf(
						/* translators: %s: product name. */
						__(
							'Prints JSON-LD for search engines: the organization on the front page, the article with author and publisher on posts, the author profile on author pages. %s skips it while an SEO plugin is active, so that plugin stays the only source.',
							'leitvia-studio'
						),
						BRAND
					) }
				/>
				<Background
					label={ __( 'Organization:', 'leitvia-studio' ) }
					text={ __(
						'Kind of business, address, founding date, area served, opening hours and profiles describe the organization on the front page, and posts name it as publisher. Opening hours appear only for a local business. Enter only facts that hold today: search engines show them next to your site.',
						'leitvia-studio'
					) }
				/>
				<Background
					label={ __( 'News sitemap:', 'leitvia-studio' ) }
					text={ sprintf(
						/* translators: %s: product name. */
						__(
							'Google News reads news posts of the last 48 hours from it, at most 1000. %s serves it only while the site is open to search engines and no other news sitemap plugin is active.',
							'leitvia-studio'
						),
						BRAND
					) }
				/>
			</More>
		</>
	);
}

function Effects( { form } ) {
	return (
		<>
			<p>
				{ __(
					'Motion and small effects for visitors. Visitors who reduce motion never see them move.',
					'leitvia-studio'
				) }
			</p>
			{ form( [ 'motion', 'reading_progress', 'page_transition' ] ) }
			<More>
				<Background
					label={ __( 'Motion on scroll:', 'leitvia-studio' ) }
					text={ __(
						'Subtle moves a block 2.5rem in 800 ms as it scrolls into view, bold twice the way in 1200 ms; a block can choose its own strength in the panel Animation. Visitors who reduce motion in their system or turn on "Motion off" in the accessibility bar never see motion. Off loads neither style nor script and also stops the hover motion of the theme.',
						'leitvia-studio'
					) }
				/>
			</More>
		</>
	);
}

const TABS = [
	{ name: 'general', title: __( 'General', 'leitvia-studio' ), Tab: General },
	{ name: 'privacy', title: __( 'Privacy', 'leitvia-studio' ), Tab: Privacy },
	{
		name: 'business',
		title: __( 'Business and SEO', 'leitvia-studio' ),
		Tab: Business,
	},
	{ name: 'effects', title: __( 'Effects', 'leitvia-studio' ), Tab: Effects },
];

// The earlier tab "Design and search" held what Business and SEO holds now; its links open that tab.
if ( 'design' === getQueryArg( window.location.href, 'tab' ) ) {
	window.history.replaceState(
		window.history.state,
		'',
		addQueryArgs( window.location.href, { tab: 'business' } )
	);
}

export default function Settings() {
	const [ data, setData ] = useState( null );
	const [ isSaving, setIsSaving ] = useState( false );
	// Counts the saves: the tab renders anew with the cleaned values, so text areas of lists drop what the server dropped.
	const [ saves, setSaves ] = useState( 0 );
	// Changes not saved yet, from any tab: the hint at the button says that saving keeps them all.
	const [ dirty, setDirty ] = useState( false );

	useEffect( () => {
		apiFetch( { path: `/wp/v2/settings?_fields=${ OPTION }` } )
			.then( ( response ) => setData( response[ OPTION ] ) )
			.catch( () =>
				notify(
					'error',
					__( 'The settings could not be loaded.', 'leitvia-studio' )
				)
			);
	}, [] );

	// One option for all tabs: every tab edits the same data, so the button saves what any tab changed.
	const save = async ( event ) => {
		event.preventDefault();
		setIsSaving( true );
		try {
			const response = await apiFetch( {
				path: '/wp/v2/settings',
				method: 'POST',
				data: { [ OPTION ]: data },
			} );
			setData( response[ OPTION ] );
			setSaves( ( count ) => count + 1 );
			setDirty( false );
			notify( 'success', __( 'Settings saved.', 'leitvia-studio' ) );
			// Providers without a name or a valid host are not saved (Consent::sanitize_providers()); say so.
			const dropped =
				( data.consent_providers ?? [] ).length -
				( response[ OPTION ].consent_providers ?? [] ).length;
			if ( dropped > 0 ) {
				notify(
					'warning',
					sprintf(
						/* translators: %d: number of providers. */
						_n(
							'%d provider was not saved: it needs a name and a valid host, and at most 20 providers are kept.',
							'%d providers were not saved: each needs a name and a valid host, and at most 20 providers are kept.',
							dropped,
							'leitvia-studio'
						),
						dropped
					)
				);
			}
		} catch ( error ) {
			notify(
				'error',
				errorText(
					error,
					__( 'The settings could not be saved.', 'leitvia-studio' )
				)
			);
		} finally {
			setIsSaving( false );
		}
	};

	const form = ( ids ) => (
		<DataForm
			data={ data }
			fields={ FIELDS }
			form={ formOf( ids ) }
			onChange={ ( edits ) => {
				setDirty( true );
				setData( ( current ) => ( { ...current, ...edits } ) );
			} }
		/>
	);

	if ( ! data ) {
		return <Loading />;
	}
	return (
		<form
			className="leitvia-studio-settings leitvia-studio-settings__form"
			onSubmit={ save }
		>
			<Flex
				direction="column"
				justify="flex-start"
				gap={ 6 }
				align="stretch"
			>
				<Tabs tabs={ TABS }>
					{ ( { Tab } ) => (
						<Flex
							direction="column"
							justify="flex-start"
							gap={ 6 }
							align="stretch"
						>
							<Tab key={ saves } form={ form } />
						</Flex>
					) }
				</Tabs>
				<Flex justify="flex-start">
					<Button
						__next40pxDefaultSize
						type="submit"
						variant="primary"
						isBusy={ isSaving }
						disabled={ isSaving }
						accessibleWhenDisabled
					>
						{ __( 'Save settings', 'leitvia-studio' ) }
					</Button>
					{ dirty && (
						<p className="leitvia-studio-settings__unsaved">
							{ __(
								'Unsaved changes. Saving keeps the changes of every tab.',
								'leitvia-studio'
							) }
						</p>
					) }
				</Flex>
			</Flex>
		</form>
	);
}
