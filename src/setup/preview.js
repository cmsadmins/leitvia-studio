// Preview of the setup assistant: the draft saved 400 ms after the last change, the page of the recipe in the real
// theme, and three device widths. Two iframes take turns: a new render loads hidden and fades in once its page reports
// ready, so the old one stays visible meanwhile (no fade with prefers-reduced-motion, see style.scss). Accent, fonts,
// name, tagline, logo and company details go to the page at once over postMessage (setup-frame.js); only a change of
// recipe, style, colors, typography, fonts, pages or swaps renders anew (needsRender). Reloads are not announced.
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { Button, SelectControl } from '@wordpress/components';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { fontStack, liveFields, mergeDraft, needsRender } from './model.mjs';

const obj = ( value ) =>
	value && 'object' === typeof value && ! Array.isArray( value ) ? value : {};

/**
 * The draft of the assistant: local at once, saved through POST setup/draft 400 ms after the last change. The answer
 * brings new preview addresses, which replace the shown ones only when the change needs a render. A look the server
 * refuses (400 with its field) is kept locally with the message in `errors`; the rest of the change is saved.
 *
 * @param {Object} data window.leitviaSetup.
 *                      Nothing waits for the 400 ms when the person leaves: flush() saves at once (step change, "Set up later") and the page
 *                      does the same on pagehide; the requests are keepalive, so the browser finishes them while the page unloads.
 *
 * @return {{draft: Object, previews: Object, errors: Object, update: (partial: Object) => void, flush: () => Promise<void>}} Draft state.
 */
export function useDraft( data ) {
	const [ state, setState ] = useState( () => ( {
		draft: data.draft,
		previews: obj( data.previews ),
		rendered: data.draft,
	} ) );
	const [ errors, setErrors ] = useState( {} );
	const pending = useRef( {} );
	const timer = useRef();
	const sent = useRef( 0 );
	const answered = useRef( 0 );
	// One save after the other: the server merges each into the stored draft, and two at once lose one of them. A save
	// takes what waits when its turn comes, so changes made meanwhile stay over the answers before it.
	const queue = useRef( Promise.resolve() );

	const save = useCallback( () => {
		let body = {};
		const number = ++sent.current;
		const request = queue.current.then( () => {
			body = pending.current;
			pending.current = {};
			return Object.keys( body ).length
				? apiFetch( {
						path: '/leitvia-studio/v1/setup/draft',
						method: 'POST',
						data: body,
						keepalive: true,
					} )
				: null;
		} );
		queue.current = request.catch( () => {} );
		return request.then(
			( response ) => {
				// Nothing was left to send, or an older answer that arrives late knows less than the newer one.
				if ( ! response || number < answered.current ) {
					return;
				}
				answered.current = number;
				setErrors( ( before ) =>
					Object.fromEntries(
						Object.entries( before ).filter(
							( [ field ] ) => ! ( field in obj( body.look ) )
						)
					)
				);
				setState( ( before ) => {
					const render = needsRender(
						before.rendered,
						response.draft
					);
					return {
						// The server decides (a new recipe brings its pages); changes made since then stay on top.
						draft: mergeDraft( response.draft, pending.current ),
						previews: render
							? obj( response.previews )
							: before.previews,
						rendered: render ? response.draft : before.rendered,
					};
				} );
			},
			( error ) => {
				const field = error?.data?.field;
				const { look, ...rest } = body;
				const keep = { ...obj( look ) };
				if ( field ) {
					setErrors( ( before ) => ( {
						...before,
						[ field ]: error.message,
					} ) );
					delete keep[ field ];
				} else {
					window.leitviaStudio.notify(
						'error',
						__( 'The draft could not be saved.', 'leitvia-studio' )
					);
				}
				// Nothing was saved: the rest goes out again with the next change, the refused field stays out.
				pending.current = mergeDraft(
					Object.keys( keep ).length ? { ...rest, look: keep } : rest,
					pending.current
				);
			}
		);
	}, [] );

	const update = useCallback(
		( partial ) => {
			setState( ( before ) => ( {
				...before,
				draft: mergeDraft( before.draft, partial ),
			} ) );
			pending.current = mergeDraft( pending.current, partial );
			window.clearTimeout( timer.current );
			timer.current = window.setTimeout( save, 400 );
		},
		[ save ]
	);

	// Saves what is waiting now; resolves when the answer is in (also when it is an error), also of a save under way.
	const flush = useCallback( () => {
		window.clearTimeout( timer.current );
		return Object.keys( pending.current ).length ? save() : queue.current;
	}, [ save ] );

	useEffect( () => {
		const leave = () => flush();
		window.addEventListener( 'pagehide', leave );
		return () => {
			window.removeEventListener( 'pagehide', leave );
			window.clearTimeout( timer.current );
		};
	}, [ flush ] );

	return {
		draft: state.draft,
		previews: state.previews,
		errors,
		update,
		flush,
	};
}

const DEVICES = () => [
	[ 'desktop', __( 'Desktop', 'leitvia-studio' ), '' ],
	[ 'tablet', __( 'Tablet', 'leitvia-studio' ), '768px' ],
	[ 'phone', __( 'Phone', 'leitvia-studio' ), '390px' ],
];

/**
 * @param {Object}                                                                                 props
 * @param {Object}                                                                                 props.draft    Draft.
 * @param {Object<string, string>}                                                                 props.previews Preview addresses by page slug.
 * @param {Object<string, string>}                                                                 props.titles   Page titles by slug.
 * @param {Object<string, string>}                                                                 props.labels   Labels for the page (placeholders, swap buttons).
 * @param {boolean}                                                                                props.expert   Expert mode: the page shows swap buttons.
 * @param {string}                                                                                 props.siteUrl  Address of the site; its origin is the page's.
 * @param {Array<Object>}                                                                          [props.fonts]  Fonts of the site with slug and CSS family.
 * @param {(section: string, direction: number, context: {page: string, pattern: string}) => void} [props.onSwap] A swap button of the page was pressed; context names the page shown and the pattern of the section.
 * @param {boolean}                                                                                [props.saved]  The website is created: no note that nothing is saved.
 */
export default function Preview( {
	draft,
	previews,
	titles,
	labels,
	expert,
	siteUrl,
	fonts = [],
	onSwap,
	saved = false,
} ) {
	const slugs = Object.keys( previews );
	const [ page, setPage ] = useState( slugs[ 0 ] );
	const current = slugs.includes( page ) ? page : slugs[ 0 ];
	const url = previews[ current ] ?? '';
	const [ device, setDevice ] = useState( 'desktop' );
	const [ slots, setSlots ] = useState( [
		{ url, n: 0 },
		{ url: '', n: 0 },
	] );
	const [ active, setActive ] = useState( 0 );
	const frames = [ useRef(), useRef() ];
	const origin = new URL( siteUrl ).origin;

	// What a page gets when it reports ready, and whenever it changes.
	const look = obj( draft.look );
	const accent = look.accent ?? '';
	// A font of its own goes over at once; the render that follows brings its files. '' leaves the font of the render.
	const family = ( slug ) =>
		fontStack( fonts.find( ( font ) => font.slug === slug )?.family );
	const live = {
		init: { type: 'leitvia-setup:init', expert, labels },
		vars: {
			type: 'leitvia-setup:vars',
			vars: {
				'--wp--preset--color--accent': /^#[0-9a-f]{6}$/i.test( accent )
					? accent
					: '',
				'--wp--preset--font-family--heading': family( look.heading ),
				'--wp--preset--font-family--body': family( look.body ),
			},
		},
		fields: {
			type: 'leitvia-setup:fields',
			fields: liveFields( draft, labels ),
		},
	};
	const latest = useRef();
	latest.current = { live, active, onSwap, page: current };

	const post = ( index, message ) =>
		frames[ index ].current?.contentWindow?.postMessage( message, origin );

	// A new address loads into the hidden iframe; the shown one stays until the new page is ready.
	useEffect( () => {
		if ( url && url !== slots[ active ].url ) {
			setSlots( ( before ) =>
				before.map( ( slot, index ) =>
					index === active ? slot : { url, n: slot.n + 1 }
				)
			);
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Only a new address loads.
	}, [ url ] );

	useEffect( () => {
		const onMessage = ( event ) => {
			const index = frames.findIndex(
				( frame ) => frame.current?.contentWindow === event.source
			);
			if ( event.origin !== origin || index < 0 ) {
				return;
			}
			const type = event.data?.type;
			if ( 'leitvia-setup:ready' === type ) {
				Object.values( latest.current.live ).forEach( ( message ) =>
					post( index, message )
				);
				setActive( index );
			} else if (
				'leitvia-setup:swap' === type &&
				index === latest.current.active
			) {
				latest.current.onSwap?.(
					String( event.data.section ),
					event.data.direction > 0 ? 1 : -1,
					{
						page: latest.current.page,
						pattern: String( event.data.pattern ?? '' ),
					}
				);
			}
		};
		window.addEventListener( 'message', onMessage );
		return () => window.removeEventListener( 'message', onMessage );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Reads the latest values through the ref.
	}, [ origin ] );

	// Live changes reach both pages; the hidden one gets them again when it is ready.
	const messages = JSON.stringify( live );
	useEffect( () => {
		[ 0, 1 ].forEach( ( index ) =>
			Object.values( live ).forEach( ( message ) =>
				post( index, message )
			)
		);
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Sends when the content of the messages changes.
	}, [ messages ] );

	const width = DEVICES().find( ( [ name ] ) => name === device )[ 2 ];
	const title = sprintf(
		/* translators: %s: title of the page in the preview. */
		__( 'Preview: %s', 'leitvia-studio' ),
		titles[ current ] ?? current
	);

	return (
		<div className="leitvia-setup-preview">
			<div className="leitvia-setup-preview__bar">
				<SelectControl
					__next40pxDefaultSize={ false }
					__nextHasNoMarginBottom
					size="compact"
					hideLabelFromVision
					label={ __( 'Page in the preview', 'leitvia-studio' ) }
					value={ current }
					options={ slugs.map( ( slug ) => ( {
						value: slug,
						label: titles[ slug ] ?? slug,
					} ) ) }
					onChange={ setPage }
				/>
				<div
					className="leitvia-setup-preview__devices"
					role="group"
					aria-label={ __(
						'Width of the preview',
						'leitvia-studio'
					) }
				>
					{ DEVICES().map( ( [ name, label ] ) => (
						<Button
							key={ name }
							size="compact"
							isPressed={ device === name }
							onClick={ () => setDevice( name ) }
						>
							{ label }
						</Button>
					) ) }
				</div>
				{ ! saved && (
					<p className="leitvia-setup-preview__note">
						{ __( 'Preview, nothing saved yet', 'leitvia-studio' ) }
					</p>
				) }
			</div>
			<div className="leitvia-setup-preview__stage">
				<div
					className="leitvia-setup-preview__device"
					style={ width ? { width } : undefined }
				>
					{ slots.map( ( slot, index ) =>
						slot.url ? (
							<iframe
								key={ `${ index }-${ slot.n }` }
								ref={ frames[ index ] }
								className={
									index === active
										? 'leitvia-setup-preview__frame is-active'
										: 'leitvia-setup-preview__frame'
								}
								src={ slot.url }
								title={ title }
							/>
						) : null
					) }
				</div>
			</div>
		</div>
	);
}
