// Script module @leitvia/video-loop (class-video-loop.php): a muted video in the style Loop or behind a cover starts by
// itself unless the visitor prefers reduced motion or motion is off (accessibility bar on html, site setting on body);
// the button pauses and plays it (WCAG 2.2.2). Its label says what it does next.
const still = () =>
	window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ||
	!! document.querySelector(
		':root.leitvia-motion-off, body.leitvia-motion-off'
	);
const videos = [];
let wasStill = still();

for ( const button of document.querySelectorAll(
	'.leitvia-video-loop__toggle'
) ) {
	const video = button.previousElementSibling;
	const sync = () => {
		button.textContent = video.paused
			? button.dataset.play
			: button.dataset.pause;
	};
	video.muted = true;
	video.controls = false;
	button.hidden = false;
	video.addEventListener( 'play', sync );
	video.addEventListener( 'pause', sync );
	button.addEventListener( 'click', () =>
		video.paused ? video.play().catch( sync ) : video.pause()
	);
	if ( ! wasStill ) {
		video.play().catch( sync );
	}
	sync();
	videos.push( video );
}

// Motion switched off in the accessibility bar stops the running videos too. Only at the switch: a video the visitor
// starts afterwards plays on.
new window.MutationObserver( () => {
	if ( still() && ! wasStill ) {
		videos.forEach( ( video ) => video.pause() );
	}
	wasStill = still();
} ).observe( document.documentElement, {
	attributes: true,
	attributeFilter: [ 'class' ],
} );
