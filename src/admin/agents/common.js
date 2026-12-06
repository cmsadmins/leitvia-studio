// Labels of the autonomy settings, shared by the Agents screen and the Inbox, and the helpers the parts of the Agents
// screen share: REST paths, the copy button, Basic credentials and saving one form of the gateway settings.
import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { useCopyToClipboard } from '@wordpress/compose';
import { Button } from '@wordpress/components';
import { errorText } from '../common';
import { notify } from '../notify';

export const LEVELS = {
	locked: __( 'Locked', 'leitvia-studio' ),
	suggest: __( 'Suggest', 'leitvia-studio' ),
	draft: __( 'Draft', 'leitvia-studio' ),
	autonomous: __( 'Autonomous', 'leitvia-studio' ),
};

export const AREAS = {
	content: __( 'Content', 'leitvia-studio' ),
	corrections: __( 'Corrections', 'leitvia-studio' ),
	structure: __( 'Structure', 'leitvia-studio' ),
	design: __( 'Design', 'leitvia-studio' ),
	admin: __( 'Administration', 'leitvia-studio' ),
	products: __( 'Products', 'leitvia-studio' ),
};

export const KINDS = {
	prices: __( 'Prices', 'leitvia-studio' ),
	legal: __( 'Legal texts', 'leitvia-studio' ),
	slugs: __( 'Slugs', 'leitvia-studio' ),
	organization: __( 'Organization data', 'leitvia-studio' ),
	tax: __( 'Taxes', 'leitvia-studio' ),
	shipping: __( 'Shipping', 'leitvia-studio' ),
};

export const ACCESS = '/leitvia-studio/v1/gateway/access';
export const SETTINGS = '/leitvia-studio/v1/gateway/settings';

export function CopyButton( { text, label, done, variant = 'secondary' } ) {
	const [ copied, setCopied ] = useState( false );
	const copy = useCopyToClipboard( text, () => {
		setCopied( true );
		notify( 'success', done );
	} );
	return (
		<Button __next40pxDefaultSize variant={ variant } ref={ copy }>
			{ copied ? __( 'Copied', 'leitvia-studio' ) : label }
		</Button>
	);
}

// Basic credentials of user:password; btoa takes only Latin-1, so the UTF-8 bytes go through as such.
export const basic = ( login, password ) =>
	window.btoa(
		String.fromCharCode(
			...new TextEncoder().encode( `${ login }:${ password }` )
		)
	);

// Saves only the keys of one form and hands the saved settings to the screen.
export function useSave( onSaved, success ) {
	const [ saving, setSaving ] = useState( false );
	const save = async ( data ) => {
		setSaving( true );
		try {
			onSaved(
				await apiFetch( { path: SETTINGS, method: 'POST', data } )
			);
			notify( 'success', success );
		} catch ( error ) {
			notify(
				'error',
				errorText(
					error,
					__( 'The settings could not be saved.', 'leitvia-studio' )
				)
			);
		} finally {
			setSaving( false );
		}
	};
	return [ saving, save ];
}

export const formOf = ( fields ) => ( {
	layout: { type: 'regular' },
	fields: fields.map( ( field ) => field.id ),
} );

export const pick = ( data, fields ) =>
	Object.fromEntries(
		fields.map( ( field ) => [ field.id, data[ field.id ] ] )
	);
