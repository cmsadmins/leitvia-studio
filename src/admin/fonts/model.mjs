// Pure logic of the font picker (runs in node tests): the pair cards and the faces the admin may load.
import { ownOrigin } from '../../setup/model.mjs';

/**
 * Cards of font pairs: the pairs of the theme fonts that exist, then up to two fonts of the library, the newest first,
 * as heading over the body font of the first pair.
 *
 * @param {Array<{slug: string, source: string}>}  fonts Fonts of the site, library newest first.
 * @param {Array<{heading: string, body: string}>} pairs Pairs of the server.
 * @return {Array<{value: string, heading: string, body: string}>} Cards, value heading/body.
 */
export function pairCards( fonts, pairs ) {
	const slugs = new Set( ( fonts ?? [] ).map( ( font ) => font.slug ) );
	const known = ( pairs ?? [] ).filter(
		( pair ) => slugs.has( pair.heading ) && slugs.has( pair.body )
	);
	const body =
		known[ 0 ]?.body ??
		fonts?.find( ( font ) => 'theme' === font.source )?.slug;
	const library = ( fonts ?? [] )
		.filter( ( font ) => 'library' === font.source && font.slug !== body )
		.slice( 0, 2 )
		.map( ( font ) => ( { heading: font.slug, body } ) );
	const cards = [ ...known, ...( body ? library : [] ) ].map( ( pair ) => ( {
		...pair,
		value: `${ pair.heading }/${ pair.body }`,
	} ) );
	return cards.filter(
		( card, index ) =>
			cards.findIndex( ( other ) => other.value === card.value ) === index
	);
}

/**
 * Faces the admin may register with the FontFace API: files on the own origin only, so a sample never loads anything
 * from another host.
 *
 * @param {Array<Object>} fonts  Fonts with faces { family, src, weight, style, unicodeRange }.
 * @param {string}        origin Origin of the admin.
 * @return {Array<{key: string, family: string, src: string, descriptors: Object}>} Faces.
 */
export function ownFaces( fonts, origin ) {
	return ( fonts ?? [] ).flatMap( ( font ) =>
		( font.faces ?? [] )
			.map( ( face ) => ( { face, src: ownOrigin( face.src, origin ) } ) )
			.filter( ( { src } ) => src )
			.map( ( { face, src } ) => ( {
				key: `${ face.family ?? font.name }|${ src }`,
				family: face.family ?? font.name,
				src,
				descriptors: {
					weight: face.weight || '400',
					style: face.style || 'normal',
					...( face.unicodeRange
						? { unicodeRange: face.unicodeRange }
						: {} ),
				},
			} ) )
	);
}
