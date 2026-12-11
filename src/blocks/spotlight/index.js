import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, useInnerBlocksProps } from '@wordpress/block-editor';
import metadata from './block.json';
import './style.scss';
import { innerTemplate } from '../../lib/inner-template';

const TEMPLATE = [
	[ 'core/image' ],
	[ 'leitvia/spotlight-hotspot', { x: 30, y: 40 } ],
	[ 'leitvia/spotlight-hotspot', { x: 65, y: 60 } ],
];

registerBlockType( metadata.name, {
	template: TEMPLATE,
	edit: function Edit() {
		return (
			<div
				{ ...useInnerBlocksProps( useBlockProps(), {
					...innerTemplate( TEMPLATE ),
				} ) }
			/>
		);
	},
	// The view module closes the other points when one opens and closes the open one on Escape.
	save: () => (
		<div
			{ ...useInnerBlocksProps.save(
				useBlockProps.save( {
					'data-wp-interactive': 'leitvia/spotlight',
					'data-wp-on--keydown': 'actions.keydown',
				} )
			) }
		/>
	),
} );
