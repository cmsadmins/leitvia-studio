// Script module @leitvia/search-shortcut (class-search-shortcut.php): / and Ctrl+K or Cmd+K focus the marked search
// field, outside of form fields only, and open the disclosures around it. The button of the hint turns the keys off and
// on for this browser (WCAG 2.1.4).
const STORE = 'leitvia-search-shortcut';
const input = document.querySelector( 'input[data-leitvia-shortcut]' );
const hint = document.querySelector( '.leitvia-search-shortcut' );

if ( input && hint ) {
	const keys = hint.querySelector( '.leitvia-search-shortcut__keys' );
	const toggle = hint.querySelector( '.leitvia-search-shortcut__toggle' );
	let on = true;
	try {
		on = 'off' !== window.localStorage.getItem( STORE );
	} catch {}
	const show = () => {
		keys.hidden = ! on;
		toggle.textContent = on ? toggle.dataset.off : toggle.dataset.on;
		if ( on ) {
			input.setAttribute(
				'aria-keyshortcuts',
				input.dataset.leitviaShortcut
			);
		} else {
			input.removeAttribute( 'aria-keyshortcuts' );
		}
	};
	toggle.addEventListener( 'click', () => {
		on = ! on;
		try {
			window.localStorage.setItem( STORE, on ? 'on' : 'off' );
		} catch {}
		show();
	} );
	show();
	hint.hidden = false;

	document.addEventListener( 'keydown', ( event ) => {
		const combo =
			( event.ctrlKey || event.metaKey ) &&
			! event.altKey &&
			! event.shiftKey &&
			'k' === event.key.toLowerCase();
		// Shift stays allowed: on many layouts / is Shift and a digit.
		const slash =
			'/' === event.key &&
			! event.ctrlKey &&
			! event.metaKey &&
			! event.altKey;
		const field = event.target.closest?.(
			'input, textarea, select, [contenteditable]:not([contenteditable="false"])'
		);
		if (
			! on ||
			! ( combo || slash ) ||
			field ||
			event.defaultPrevented ||
			event.isComposing
		) {
			return;
		}
		event.preventDefault();
		for (
			let details = input.closest( 'details' );
			details;
			details = details.parentElement?.closest( 'details' )
		) {
			details.open = true;
		}
		input.focus();
		input.select();
	} );
}
