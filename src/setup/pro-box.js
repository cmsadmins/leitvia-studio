// The advertising cards of the Pro kits in step 1 (only without a starting point of an add-on) and their large view in
// the preview area. Free's own advertising text and a fixed list from Studio (window.leitviaSetup.proKits); no kit
// data and no kit functions. A card is greyed and cannot become the starting point: a click or Enter shows the kit
// large, the link opens Leitvia Pro.
import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import { Badge } from './wizard-fields';

const heading = () =>
	__(
		"Start with a website made for your client's trade.",
		'leitvia-studio'
	);
const body = () =>
	__(
		'Leitvia Pro adds ready-made kits for medical practices, trades, law firms, restaurants and more, with their own texts, images and colours. You pick one here, and the pages arrive filled in.',
		'leitvia-studio'
	);

// Link to Leitvia Pro in a new tab; the hint for screen readers is hidden for the eye.
function ProLink( { url } ) {
	return (
		<a
			className="components-button is-secondary leitvia-setup-pro__link"
			href={ url }
			target="_blank"
			rel="noopener noreferrer"
		>
			{ __( 'Unlock with Leitvia Pro', 'leitvia-studio' ) }
			<span className="screen-reader-text">
				{ ' ' + __( '(opens in a new tab)', 'leitvia-studio' ) }
			</span>
		</a>
	);
}

// Lock icon, decorative: the state is in the text and in aria-disabled.
const Lock = () => (
	<svg
		className="leitvia-setup-card__lock"
		width="16"
		height="16"
		viewBox="0 0 24 24"
		fill="none"
		stroke="currentColor"
		strokeWidth="2"
		strokeLinecap="round"
		strokeLinejoin="round"
		aria-hidden="true"
		focusable="false"
	>
		<rect x="4" y="11" width="16" height="10" />
		<path d="M8 11V7a4 4 0 0 1 8 0v4" />
	</svg>
);

/**
 * Intro line and the greyed cards of the kits, in the size of the starting points.
 *
 * @param {Object}                 props
 * @param {Array<Object>}          props.kits   { slug, title, description, image } per kit.
 * @param {string}                 props.proUrl Address of Leitvia Pro.
 * @param {string|false}           props.shown  Slug of the kit the preview area shows.
 * @param {(slug: string) => void} props.onShow Called by a click or Enter on a card.
 */
export function ProKits( { kits, proUrl, shown, onShow } ) {
	if ( ! kits?.length ) {
		return null;
	}
	return (
		<>
			<h3 className="leitvia-setup__label">{ heading() }</h3>
			<p>{ body() }</p>
			<div
				role="group"
				aria-label={ __( 'Kits of Leitvia Pro', 'leitvia-studio' ) }
				className="leitvia-setup-cards is-grid leitvia-setup-pro"
			>
				{ kits.map( ( kit ) => (
					<div
						key={ kit.slug }
						className="leitvia-setup-card is-locked"
					>
						<button
							type="button"
							aria-disabled="true"
							aria-pressed={ shown === kit.slug }
							className={
								shown === kit.slug
									? 'leitvia-setup-card__face is-chosen'
									: 'leitvia-setup-card__face'
							}
							onClick={ () => onShow( kit.slug ) }
						>
							<span
								className="leitvia-setup-card__media"
								aria-hidden="true"
							>
								{ kit.image && (
									<img src={ kit.image } alt="" />
								) }
							</span>
							<span className="leitvia-setup-card__title">
								<Lock /> { kit.title }
								<Badge edition="pro" />
							</span>
							<span className="leitvia-setup-card__hint">
								{ kit.description }
							</span>
							<span className="screen-reader-text">
								{ __(
									'Needs Leitvia Pro. Press to see the kit.',
									'leitvia-studio'
								) }
							</span>
						</button>
						<ProLink url={ proUrl } />
					</div>
				) ) }
			</div>
		</>
	);
}

/**
 * The preview area while a kit card is chosen: the image large, title, text and the link, no iframe.
 *
 * @param {Object}     props
 * @param {string}     props.proUrl  Address of Leitvia Pro.
 * @param {Object}     props.kit     { title, description, image } of the kit.
 * @param {() => void} props.onClose Back to the preview of the site.
 */
export function ProPreview( { proUrl, kit, onClose } ) {
	return (
		<div className="leitvia-setup-pro-preview">
			{ kit?.image && <img src={ kit.image } alt="" /> }
			<h3>{ kit?.title }</h3>
			<p>{ kit?.description }</p>
			<div className="leitvia-setup-pro-preview__actions">
				<ProLink url={ proUrl } />
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Back to the preview', 'leitvia-studio' ) }
				</Button>
			</div>
		</div>
	);
}
