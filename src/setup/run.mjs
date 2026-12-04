// Creates the website of the assistant in parts (no imports, runs in node tests): settings, mode, design with header and
// footer, the pages in groups of three, navigation with front page and options, and the end of the setup. A part that
// fails stops the run with the error (error.index is the part); runSetup( ..., { from: index } ) goes on there, what the
// earlier parts created stays.
import { selectionOf } from './model.mjs';

const CHUNK = 3;
const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );
const apply = ( input ) => ( {
	path: '/wp-abilities/v1/abilities/leitvia/apply-recipe/run',
	method: 'POST',
	data: { input: { settle: true, ...input } },
} );

/**
 * @param {Object} draft        Draft.
 * @param {Object} plan         Answer of the dry run, see selectionOf().
 * @param {Object} opts         { current: values of the settings by field, labels: names of the parts }.
 * @param {Object} opts.current
 * @param {Object} opts.labels
 * @return {Array<{label: string, run: (api: Object) => Promise<unknown>}>} Parts in order.
 */
export function partsOf( draft, plan, { current = {}, labels = {} } = {} ) {
	const { parts, pages, overrides } = selectionOf( draft, plan );
	const identity = draft.identity ?? {};
	const company =
		draft.company && ! Array.isArray( draft.company ) ? draft.company : {};
	const changed = ( values ) =>
		Object.fromEntries(
			Object.entries( values ).filter(
				( [ key, value ] ) =>
					! ( key in current ) || ! same( current[ key ], value )
			)
		);
	const recipe = ( input ) => ( api ) =>
		api(
			apply( {
				recipe: draft.recipe,
				pages: [],
				overrides: {},
				...input,
			} )
		);
	const has = ( names ) => names.filter( ( name ) => parts.includes( name ) );
	const list = [
		{
			label: labels.settings,
			run: ( api ) => {
				const data = {
					...( identity.name ? { title: identity.name } : {} ),
					...( identity.tagline
						? { description: identity.tagline }
						: {} ),
					...( Number( identity.logo ) > 0
						? { site_logo: Number( identity.logo ) }
						: {} ),
				};
				const own = changed( company );
				if ( Object.keys( own ).length ) {
					data.leitvia_studio_settings = own;
				}
				return Object.keys( data ).length
					? api( { path: '/wp/v2/settings', method: 'POST', data } )
					: null;
			},
		},
		{
			label: labels.mode,
			run: async ( api ) => {
				await api( {
					path: '/wp/v2/users/me',
					method: 'POST',
					data: { meta: { leitvia_studio_mode: draft.mode } },
				} );
				const own = changed( { default_mode: draft.mode } );
				if ( draft.mode && own.default_mode ) {
					await api( {
						path: '/wp/v2/settings',
						method: 'POST',
						data: { leitvia_studio_settings: own },
					} );
				}
			},
		},
		{
			label: labels.design,
			run: recipe( {
				parts: has( [
					'buildingBlocks',
					'samples',
					'design',
					'header',
					'footer',
				] ),
				overrides: Object.fromEntries(
					Object.entries( overrides ).filter(
						( [ key ] ) => 'sections' !== key
					)
				),
			} ),
		},
	];
	for ( let i = 0; i < pages.length; i += CHUNK ) {
		const slugs = pages.slice( i, i + CHUNK );
		list.push( {
			label: labels.pages,
			run: recipe( {
				parts: [ 'pages' ],
				pages: slugs,
				overrides: {
					sections: Object.fromEntries(
						Object.entries( overrides.sections ?? {} ).filter(
							( [ slug ] ) => slugs.includes( slug )
						)
					),
				},
			} ),
		} );
	}
	list.push(
		{
			label: labels.navigation,
			// Menu and front page look their pages up, new or old.
			run: recipe( {
				parts: has( [ 'navigation', 'frontPage', 'options' ] ),
				pages,
			} ),
		},
		{
			label: labels.finish,
			run: ( api ) =>
				api( {
					path: '/leitvia-studio/v1/setup/state',
					method: 'POST',
					data: { state: 'done' },
				} ),
		}
	);
	return list;
}

/**
 * Runs the parts one after the other and reports before and after each.
 *
 * @param {Object} draft Draft.
 * @param {Object} plan  Answer of the dry run.
 * @param {Object} api   Called with an apiFetch request, returns the answer.
 * @param {Object} opts  { current, labels, from: index of the part to start with }.
 * @yield {{label: string, done: number, total: number, result?: unknown}} Progress; result with the report after a part.
 */
export async function* runSetup( draft, plan, api, opts = {} ) {
	const list = partsOf( draft, plan, opts );
	for ( let i = opts.from ?? 0; i < list.length; i++ ) {
		yield { label: list[ i ].label, done: i, total: list.length };
		let result;
		try {
			result = await list[ i ].run( api );
		} catch ( error ) {
			error.index = i;
			throw error;
		}
		// A step the checks refused (a page with a sample link, for example) stops the run like a failed request.
		const rejected = ( result?.steps ?? [] ).find(
			( step ) => 'rejected' === step.status
		);
		if ( rejected ) {
			const error = new Error( rejected.message || rejected.code );
			error.index = i;
			throw error;
		}
		yield {
			label: list[ i ].label,
			done: i + 1,
			total: list.length,
			result,
		};
	}
}
