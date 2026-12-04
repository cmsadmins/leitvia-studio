/**
 * Pure logic of the settings screen. No imports, so node can load it directly.
 */

/**
 * Fields of a section that are shown in the given mode.
 *
 * @param {Object}      section  Section with a fields array.
 * @param {string}      mode     'simple' or 'expert'.
 * @param {Set<string>} revealed Ids of expert fields the user revealed.
 * @return {Object[]} Visible fields.
 */
export function visibleFields( section, mode, revealed ) {
	return section.fields.filter(
		( f ) =>
			mode === 'expert' || f.level === 'basic' || revealed.has( f.id )
	);
}

/**
 * Number of fields hidden by the simple mode.
 *
 * @param {Object} section Section with a fields array.
 * @param {string} mode    'simple' or 'expert'.
 * @return {number} Count of hidden fields.
 */
export function autoCount( section, mode ) {
	return mode === 'expert'
		? 0
		: section.fields.filter( ( f ) => f.level !== 'basic' ).length;
}

const normalize = ( s ) =>
	String( s ?? '' )
		.toLowerCase()
		.replace( /ß/g, 'ss' )
		.normalize( 'NFD' )
		.replace( /[\u0300-\u036f]/g, '' );

/**
 * Search all fields of both levels by label, help and keywords.
 *
 * @param {Object[]} sections Sections with fields.
 * @param {string}   query    Search text, minimum two characters.
 * @return {Object[]} Hits as { sectionId, fieldId, label, level }.
 */
export function searchFields( sections, query ) {
	const q = normalize( query ).trim();
	if ( q.length < 2 ) {
		return [];
	}
	const hits = [];
	for ( const s of sections ) {
		for ( const f of s.fields ) {
			const hay = normalize(
				[ f.label, f.help, ...( f.keywords || [] ) ].join( ' ' )
			);
			if ( hay.includes( q ) ) {
				hits.push( {
					sectionId: s.id,
					fieldId: f.id,
					label: f.label,
					level: f.level,
				} );
			}
		}
	}
	return hits;
}

/**
 * Keys of edits that differ from the saved values; null means reset.
 *
 * @param {Object} saved Saved values.
 * @param {Object} edits Edited values.
 * @return {Object} Changed keys only.
 */
export function changes( saved, edits ) {
	const out = {};
	for ( const [ k, v ] of Object.entries( edits ) ) {
		if (
			v === null ||
			JSON.stringify( v ) !== JSON.stringify( saved[ k ] )
		) {
			out[ k ] = v;
		}
	}
	return out;
}

/**
 * @param {Object} edits Edited values.
 * @return {number} Number of edited keys.
 */
export function dirtyCount( edits ) {
	return Object.keys( edits ).length;
}
