import { getBlockType } from '@wordpress/blocks';

/**
 * Options for useInnerBlocksProps with the template of a block. From WordPress 7.2 on the editor reads the template
 * from the block type settings and deprecates the prop; core/buttons declares its template there from 7.2 on, so the
 * prop is only passed to older editors. The block also needs the same template in its settings.
 *
 * @param {Array} template Template of the block, the same as in the settings of the block type.
 * @return {Object} { template } up to WordPress 7.1, an empty object from 7.2 on.
 */
export const innerTemplate = ( template ) =>
	getBlockType( 'core/buttons' )?.template ? {} : { template };
