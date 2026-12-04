// Pure logic of the setup wizard (no imports, runs in node tests). PHP sends empty objects as [], so every function
// that reads company or swaps.sections takes both.
const FREE = [ 'start', 'look', 'identity', 'company', 'pages' ];
const KEEP = [ 'header', 'footer', 'navigation', 'frontPage' ];
const obj = ( value ) =>
	value && 'object' === typeof value && ! Array.isArray( value ) ? value : {};

/**
 * Steps in order: added steps with `before` first (no number), then the Free and added steps, counted from 1.
 *
 * @param {Array<{name: string, order: number, before?: boolean}>} added Steps of add-ons.
 * @return {Array<{name: string, number: number|null}>} Steps.
 */
export function stepsOf( added = [] ) {
	const byOrder = ( a, b ) => a.order - b.order;
	const before = added.filter( ( s ) => s.before ).sort( byOrder );
	const counted = [
		...FREE.map( ( name, i ) => ( { name, order: ( i + 1 ) * 10 } ) ),
		...added.filter( ( s ) => ! s.before ),
	].sort( byOrder );
	return [
		...before.map( ( { name } ) => ( { name, number: null } ) ),
		...counted.map( ( { name }, i ) => ( { name, number: i + 1 } ) ),
	];
}

/**
 * @param {Array<{name: string, number: number|null}>} steps   Result of stepsOf().
 * @param {string}                                     current Name of the current step.
 * @return {{number: number|null, total: number}} Number of the step (null outside the count) and the count.
 */
export function progressLabel( steps, current ) {
	return {
		number: steps.find( ( s ) => s.name === current )?.number ?? null,
		total: steps.filter( ( s ) => null !== s.number ).length,
	};
}

/**
 * What the draft sends to leitvia/apply-recipe. An existing page and a part the dry run reports as replace (own
 * header, footer, navigation or front page) stay out unless the draft confirms it in `replace`.
 *
 * @param {Object} draft Draft.
 * @param {Object} plan  Answer of the dry run: { steps: [ { step, status, target, part } ], replaces: string[] }.
 * @return {{parts: string[], pages: string[], overrides: Object}} Selection.
 */
export function selectionOf( draft, plan ) {
	const steps = plan?.steps ?? [];
	const exists = new Set(
		steps
			.filter( ( s ) => 'pages' === s.step && 'exists' === s.status )
			.map( ( s ) => s.target?.slug )
	);
	// PHP names the parts a run would overwrite (own content) in replaces.
	const replaced = new Set( plan?.replaces ?? [] );
	const confirmed = new Set( draft.replace ?? [] );
	const pages = ( draft.pages ?? [] ).filter(
		( slug ) => ! exists.has( slug )
	);
	const overrides = {};
	const look = obj( draft.look );
	if ( look.variation ) {
		overrides.look = Object.fromEntries(
			[ 'variation', 'colors', 'typography', 'heading', 'body', 'accent' ]
				.filter( ( k ) => look[ k ] )
				.map( ( k ) => [ k, look[ k ] ] )
		);
	}
	const swaps = obj( draft.swaps );
	const templateParts = Object.fromEntries(
		[ 'header', 'footer' ]
			.filter( ( k ) => swaps[ k ] )
			.map( ( k ) => [ k, swaps[ k ] ] )
	);
	if ( Object.keys( templateParts ).length ) {
		overrides.templateParts = templateParts;
	}
	const sections = Object.fromEntries(
		Object.entries( obj( swaps.sections ) ).filter(
			( [ slug, s ] ) =>
				pages.includes( slug ) && Object.keys( map( s ) ).length
		)
	);
	if ( Object.keys( sections ).length ) {
		overrides.sections = sections;
	}
	return {
		parts: [
			'buildingBlocks',
			'samples',
			'design',
			...( pages.length ? [ 'pages' ] : [] ),
			...KEEP.filter(
				( p ) => ! replaced.has( p ) || confirmed.has( p )
			),
			'options',
		],
		pages,
		overrides,
	};
}

/**
 * Next or previous pattern of the category, around at the ends.
 *
 * @param {Object} patterns  { <category>: [ { slug, title } ] }.
 * @param {string} category  Category.
 * @param {string} current   Slug now in use.
 * @param {number} direction -1 or 1.
 * @return {string} Slug, '' without patterns.
 */
export function nextPattern( patterns, category, current, direction ) {
	// A pattern with a sample link is skipped, the current one stays in the round so the way back exists.
	const list = ( patterns?.[ category ] ?? [] )
		.filter( ( p ) => ! p.sample || p.slug === current )
		.map( ( p ) => p.slug ?? p );
	if ( ! list.length ) {
		return '';
	}
	// Unknown current: forward starts at the first, backward at the last.
	const at = list.includes( current )
		? list.indexOf( current )
		: -( direction > 0 ? 1 : 0 );
	return list[ ( at + direction + list.length ) % list.length ];
}

/**
 * Values for the message leitvia-setup:fields; the frame turns empty ones into [Label] with its labels.
 *
 * @param {Object} draft  Draft.
 * @param {Object} labels Labels by field name (alt text of the logo as fallback).
 * @return {Object} Fields.
 */
export function liveFields( draft, labels = {} ) {
	const identity = obj( draft.identity );
	const logo = identity.logo;
	const url = 'string' === typeof logo ? logo : ( logo?.url ?? '' );
	const company = obj( draft.company );
	return {
		site_name: identity.name ?? '',
		site_tagline: identity.tagline ?? '',
		site_logo: {
			url,
			alt: logo?.alt || identity.name || labels.site_logo || '',
		},
		...Object.fromEntries(
			Object.entries( company ).filter( ( [ k ] ) =>
				k.startsWith( 'organization_' )
			)
		),
	};
}

const stable = ( v ) =>
	JSON.stringify( v, ( k, x ) => {
		const o = Array.isArray( x ) && ! x.length ? {} : x;
		return o && 'object' === typeof o && ! Array.isArray( o )
			? Object.fromEntries(
					Object.entries( o ).sort( ( a, b ) =>
						a[ 0 ] < b[ 0 ] ? -1 : 1
					)
				)
			: o;
	} );

/**
 * Whether the preview must render anew (recipe, style, colors, typography, fonts, pages, swaps); accent, identity
 * and company data go over postMessage. A font goes over postMessage as well, but only the render brings its files.
 *
 * @param {Object} before Draft before.
 * @param {Object} after  Draft after.
 * @return {boolean} Whether to render.
 */
export function needsRender( before, after ) {
	const pick = ( d ) =>
		stable( [
			d.recipe,
			obj( d.look ).variation,
			obj( d.look ).colors,
			obj( d.look ).typography,
			obj( d.look ).heading,
			obj( d.look ).body,
			d.pages,
			d.swaps,
		] );
	return pick( before ) !== pick( after );
}

/**
 * Register fields of a step. Simple mode shows basic fields only and never a required one.
 *
 * @param {Array<Object>} fields Fields with wizard, level and required.
 * @param {string}        step   Step name.
 * @param {string}        mode   'simple' or 'expert'.
 * @return {Array<Object>} Fields.
 */
export function visibleWizardFields( fields, step, mode ) {
	return fields.filter(
		( f ) =>
			f.wizard === step &&
			( 'simple' !== mode || ( 'expert' !== f.level && ! f.required ) )
	);
}

const MERGED = [ 'look', 'identity', 'company', 'swaps' ];

/**
 * A partial draft laid over a draft, as Draft::update() does: look, identity, company and swaps one level deep, the
 * rest replaced.
 *
 * @param {Object} draft   Draft.
 * @param {Object} partial Partial draft.
 * @return {Object} New draft.
 */
export function mergeDraft( draft, partial ) {
	const out = { ...draft };
	for ( const [ key, value ] of Object.entries( partial ?? {} ) ) {
		out[ key ] =
			MERGED.includes( key ) && 'object' === typeof value
				? { ...obj( draft[ key ] ), ...obj( value ) }
				: value;
	}
	return out;
}

/**
 * A CSS font stack of family names only (letters, digits, spaces, commas, quotes, hyphens), else ''. No url(), no
 * semicolon, no escape: nothing that loads a file or leaves the value.
 *
 * @param {string} family Font stack, such as "Inter Tight", Arial, sans-serif.
 * @return {string} The stack or ''.
 */
export function fontStack( family ) {
	return 'string' === typeof family &&
		/^[A-Za-z0-9 ,"'-]{1,200}$/.test( family )
		? family
		: '';
}

/**
 * Entries of leitvia-setup:vars the preview frame may set: color presets with a hex or rgb() value and the font presets
 * heading and body with a font stack of fontStack(), '' to reset. Nothing that could load a URL or reach other
 * properties.
 *
 * @param {Object} vars { <custom property>: <value> }.
 * @return {Array<[string, string]>} Allowed entries.
 */
export function frameVars( vars ) {
	return Object.entries( obj( vars ) ).filter(
		( [ name, value ] ) =>
			'string' === typeof value &&
			( ( /^--wp--preset--color--[a-z0-9-]+$/.test( name ) &&
				/^(|#[0-9a-f]{3,8}|rgba?\(\s*[\d.%\s,/]+\))$/i.test(
					value
				) ) ||
				( /^--wp--preset--font-family--(heading|body)$/.test( name ) &&
					( '' === value || '' !== fontStack( value ) ) ) )
	);
}

/**
 * The address when it lies on the given origin, else ''.
 *
 * @param {string} url    Address, absolute or relative; anything else gives ''.
 * @param {string} origin Origin of the site.
 * @return {string} Absolute address or ''.
 */
export function ownOrigin( url, origin ) {
	try {
		const parsed = new URL( url, origin );
		return 'string' === typeof url && '' !== url && parsed.origin === origin
			? parsed.href
			: '';
	} catch {
		return '';
	}
}

const luminance = ( hex ) =>
	[ 1, 3, 5 ]
		.map( ( i ) => parseInt( hex.slice( i, i + 2 ), 16 ) / 255 )
		.map( ( c ) =>
			c <= 0.03928 ? c / 12.92 : ( ( c + 0.055 ) / 1.055 ) ** 2.4
		)
		.reduce(
			( sum, c, i ) => sum + c * [ 0.2126, 0.7152, 0.0722 ][ i ],
			0
		);

const ratio = ( a, b ) => {
	const [ hi, lo ] = [ luminance( a ), luminance( b ) ].sort(
		( x, y ) => y - x
	);
	return ( hi + 0.05 ) / ( lo + 0.05 );
};

/**
 * Text color on an accent color as Look::on_accent() chooses it: white or ink, the higher contrast, at least 4.5:1.
 *
 * @param {string} accent Accent, #rrggbb.
 * @param {string} ink    Ink of the palette, #rrggbb.
 * @return {string} '#ffffff', the ink, or '' when the accent is no color or too weak.
 */
export function onAccent( accent, ink ) {
	const hex = /^#[0-9a-f]{6}$/i;
	if ( ! hex.test( accent ) ) {
		return '';
	}
	const [ best ] = [ '#ffffff', ...( hex.test( ink ) ? [ ink ] : [] ) ]
		.map( ( text ) => [ text, ratio( text, accent ) ] )
		.sort( ( a, b ) => b[ 1 ] - a[ 1 ] );
	return best[ 1 ] >= 4.5 ? best[ 0 ] : '';
}

const map = ( value ) =>
	value && 'object' === typeof value ? { ...value } : {};

/**
 * The partial draft a swap button asks for: the next or previous pattern of the same first category for the header,
 * the footer or a section of a page. Null when there is none.
 *
 * @param {Object} draft          Draft.
 * @param {Object} patterns       { <category>: [ { slug, title } ] }.
 * @param {Object} swap           'header', 'footer' or the index of a section, with direction, page and pattern.
 * @param {string} swap.section   Section.
 * @param {number} swap.direction -1 or 1.
 * @param {string} swap.page      Slug of the page.
 * @param {string} swap.pattern   Slug of the pattern now in the section.
 * @return {Object|null} Partial draft with swaps.
 */
export function swapOf(
	draft,
	patterns,
	{ section, direction, page, pattern }
) {
	const swaps = obj( draft.swaps );
	// PHP sends a list for indexes 0..n and [] for none; map() takes both.
	const sections = map( swaps.sections );
	const part = 'header' === section || 'footer' === section;
	const current = part
		? ( swaps[ section ] ?? '' )
		: ( map( sections[ page ] )[ section ] ?? pattern );
	const category = part
		? section
		: Object.keys( obj( patterns ) ).find( ( name ) =>
				patterns[ name ].some( ( p ) => p.slug === current )
			);
	const next = category
		? nextPattern( patterns, category, current, direction )
		: '';
	if ( ! next ) {
		return null;
	}
	return {
		swaps: part
			? { [ section ]: next }
			: {
					sections: {
						...sections,
						[ page ]: {
							...map( sections[ page ] ),
							[ section ]: next,
						},
					},
				},
	};
}
