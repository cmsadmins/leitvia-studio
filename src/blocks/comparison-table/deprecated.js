import metadata from './block.json';
import save from './save';

// Up to Studio 1.3.69 a computed cell without a number saved an en dash; it migrates to an empty cell.
const v1 = {
	attributes: metadata.attributes,
	supports: metadata.supports,
	save: ( props ) => save( props, '\u2013' ),
};

export default [ v1 ];
