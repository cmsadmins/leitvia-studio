// What Studio's own sections show below their fields: background for experts and the privacy policy in closed details
// blocks, the add-on list and "Show product notes again" on General, the link to the site details on Business and SEO.
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { DataViews } from '@wordpress/dataviews/wp';
import { Button, Flex } from '@wordpress/components';
import { screenUrl } from '../common';
import More from '../more';
import { notify } from '../notify';
import { settings } from '../../lab/common';

// Product name from Admin::enqueue(), filter leitvia_studio_brand.
const BRAND = settings.brand ?? 'Leitvia Studio';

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

const General = () => (
	<>
		<ShowNotesAgain />
		<More summary={ __( 'What is deleted', 'leitvia-studio' ) }>
			<p>
				{ __(
					'Also deletes token sets with their revisions, the Lab details of patterns, the usage index, the content model saved here and profile picture assignments. Studio settings are deleted in any case. Never deleted: patterns, global styles, profile pictures in the media library, content created with the content model and site details.',
					'leitvia-studio'
				) }
			</p>
		</More>
		<More summary={ __( 'Extensions', 'leitvia-studio' ) }>
			<Extensions />
		</More>
	</>
);

const Privacy = () => (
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
			label={ __( 'Providers of embedded content:', 'leitvia-studio' ) }
			text={ __(
				'The block Embed behind consent shows a placeholder with the name, the purpose and the privacy policy of the provider until the visitor loads the content. Nothing is requested from the provider before that, not even a preview image, which comes from your media library. Name each provider in your privacy policy.',
				'leitvia-studio'
			) }
		/>
	</More>
);

const Business = () => (
	<>
		<p>
			{ __(
				'The site details of the Content Model fill the blocks of your pages and are kept apart: when your address or phone number changes, change it there too.',
				'leitvia-studio'
			) }{ ' ' }
			<a
				href={ screenUrl( 'leitvia-studio-model', {
					view: 'details',
				} ) }
			>
				{ __( 'Open the site details', 'leitvia-studio' ) }
			</a>
		</p>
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

const Effects = () => (
	<More>
		<Background
			label={ __( 'Motion on scroll:', 'leitvia-studio' ) }
			text={ __(
				'Subtle moves a block 2.5rem in 800 ms as it scrolls into view, bold twice the way in 1200 ms; a block can choose its own strength in the panel Animation. Visitors who reduce motion in their system or turn on "Motion off" in the accessibility bar never see motion. Off loads neither style nor script and also stops the hover motion of the theme.',
				'leitvia-studio'
			) }
		/>
	</More>
);

const EXTRAS = {
	general: General,
	privacy: Privacy,
	business: Business,
	effects: Effects,
};

/**
 * @param {Object} props
 * @param {string} props.section Section ID.
 */
export default function Extras( { section } ) {
	const Extra = EXTRAS[ section ];
	return Extra ? <Extra /> : null;
}
