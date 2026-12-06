// The one label style for states in lists (Inbox, Lab, Recipes): the word carries the state, the tint only repeats it
// (WCAG 1.4.1). The Badge of @wordpress/components is a private API, so this is a span with the classes of style.scss.

/**
 * @param {Object}                                        props
 * @param {'default'|'info'|'success'|'warning'|'error'}  props.intent   Tint.
 * @param {import('@wordpress/element').WPElement|string} props.children Text.
 */
export default function StatusBadge( { intent = 'default', children } ) {
	return (
		<span className={ `leitvia-studio-badge is-${ intent }` }>
			{ children }
		</span>
	);
}
