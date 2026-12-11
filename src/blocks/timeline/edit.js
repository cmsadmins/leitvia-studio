import { useBlockProps, useInnerBlocksProps } from '@wordpress/block-editor';
import { innerTemplate } from '../../lib/inner-template';

export const TEMPLATE = [
	[ 'leitvia/timeline-item' ],
	[ 'leitvia/timeline-item' ],
];

export default function Edit() {
	return (
		<ol
			{ ...useInnerBlocksProps( useBlockProps(), {
				...innerTemplate( TEMPLATE ),
			} ) }
		/>
	);
}
