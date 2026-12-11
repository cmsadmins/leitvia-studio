import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, useInnerBlocksProps } from '@wordpress/block-editor';
import metadata from './block.json';
import './style.scss';
import { innerTemplate } from '../../lib/inner-template';

const TEMPLATE = [
	[ 'leitvia/bento-item', { size: '2x2' } ],
	[ 'leitvia/bento-item', { size: '2x1' } ],
	[ 'leitvia/bento-item' ],
	[ 'leitvia/bento-item' ],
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
	save: () => <div { ...useInnerBlocksProps.save( useBlockProps.save() ) } />,
} );
