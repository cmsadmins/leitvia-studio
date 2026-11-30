// Script module @leitvia/video-loop (class-video-loop.php): a muted video in the style Loop starts by itself unless
// the visitor prefers reduced motion; the button pauses and plays it (WCAG 2.2.2). Its label says what it does next.
const reduce = window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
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
	if ( ! reduce ) {
		video.play().catch( sync );
	}
	sync();
}
