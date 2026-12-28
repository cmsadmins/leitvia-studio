<?php
/**
 * Consent placeholder for third-party embeds.
 *
 * @package LeitviaStudio
 */

/**
 * Embeds from other hosts render a placeholder, the original waits in a <template>.
 */
class Test_Consent extends WP_UnitTestCase {

	/**
	 * The oEmbed HTML per URL, as the providers answer, so no test asks the network.
	 */
	private const OEMBED = array(
		'https://www.youtube.com/watch?v=abcdefghijk' => '<iframe title="Video" width="500" height="281" src="https://www.youtube.com/embed/abcdefghijk?feature=oembed" allowfullscreen></iframe>',
		'https://vimeo.com/123456'                    => '<iframe title="Film" src="https://player.vimeo.com/video/123456" width="500" height="281" style="background:url(https://i.vimeocdn.com/x.jpg)"></iframe>',
		'https://x.com/someone/status/123'            => '<blockquote class="twitter-tweet"><p>Post</p><img src="https://pbs.twimg.com/a.jpg" srcset="https://pbs.twimg.com/a.jpg 2x"><video poster="https://pbs.twimg.com/p.jpg"></video></blockquote><script async src="https://platform.twitter.com/widgets.js"></script>', // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Sample oEmbed HTML of X.
	);

	/**
	 * Answers oEmbed from OEMBED and enables the placeholder.
	 */
	public function set_up(): void {
		parent::set_up();
		delete_option( 'leitvia_studio_settings' );
		add_filter( 'pre_oembed_result', static fn( $result, $url ) => self::OEMBED[ $url ] ?? $result, 10, 2 );
		add_filter( 'pre_oembed_result', array( $this, 'own_site' ), 10, 2 );
	}

	/**
	 * The oEmbed HTML for an embed of the own site.
	 *
	 * @param mixed  $result Result so far.
	 * @param string $url    Embedded URL.
	 * @return mixed
	 */
	public function own_site( $result, $url ) {
		return str_starts_with( $url, home_url() ) ? '<iframe class="wp-embedded-content" src="' . esc_url( $url ) . 'embed/"></iframe>' : $result;
	}

	/**
	 * A saved core/embed block for `$url`, rendered like a post body.
	 *
	 * @param string $url Embedded URL.
	 */
	private static function render( string $url ): string {
		$markup = '<!-- wp:embed {"url":"' . esc_url_raw( $url ) . '","type":"video","responsive":true,"className":"wp-embed-aspect-16-9 wp-has-aspect-ratio"} -->'
			. "\n" . '<figure class="wp-block-embed is-type-video wp-block-embed wp-embed-aspect-16-9 wp-has-aspect-ratio"><div class="wp-block-embed__wrapper">' . "\n" . $url . "\n" . '</div><figcaption class="wp-element-caption">Caption</figcaption></figure>' . "\n<!-- /wp:embed -->";
		return apply_filters( 'the_content', $markup );
	}

	/**
	 * The page without the content of <template> elements.
	 *
	 * @param string $html Rendered HTML.
	 */
	private static function outside_templates( string $html ): string {
		return (string) preg_replace( '#<template\b.*?</template>#s', '', $html );
	}

	/**
	 * YouTube, Vimeo and X load nothing from their hosts: no iframe, no script, no foreign URL in src, srcset,
	 * poster or style outside the template.
	 */
	public function test_embeds_load_nothing_from_other_hosts(): void {
		foreach ( array( 'https://www.youtube.com/watch?v=abcdefghijk', 'https://vimeo.com/123456', 'https://x.com/someone/status/123' ) as $url ) {
			$html  = self::render( $url );
			$outer = self::outside_templates( $html );
			$this->assertStringContainsString( '<template data-leitvia-consent=', $html, $url );
			$this->assertMatchesRegularExpression( '#<template data-leitvia-consent="[a-z]+">\s*<(iframe|blockquote)#', $html, $url );
			$this->assertStringNotContainsString( '<iframe', $outer, $url );
			$this->assertDoesNotMatchRegularExpression( '#<script[^>]+src=#i', $outer, $url );
			$this->assertDoesNotMatchRegularExpression( '#(src|srcset|poster|style)="[^"]*(youtube|vimeo|twimg|twitter|x\.com)#i', $outer, $url );
		}
	}

	/**
	 * An embed block saved under an old name (core-embed/twitter, before WordPress 5.6) gets the placeholder as well;
	 * the script of X stays inside the template.
	 */
	public function test_legacy_embed_block_gets_the_placeholder(): void {
		$url    = 'https://x.com/someone/status/123';
		$markup = '<!-- wp:core-embed/twitter {"url":"' . $url . '","type":"rich","providerNameSlug":"twitter","responsive":true} -->'
			. "\n" . '<figure class="wp-block-embed-twitter wp-block-embed is-type-rich is-provider-twitter"><div class="wp-block-embed__wrapper">' . "\n" . $url . "\n" . '</div></figure>' . "\n<!-- /wp:core-embed/twitter -->";
		$html   = apply_filters( 'the_content', $markup );
		$outer  = self::outside_templates( $html );
		$this->assertStringContainsString( '<template data-leitvia-consent=', $html );
		$this->assertStringContainsString( 'has-leitvia-consent', $outer );
		$this->assertDoesNotMatchRegularExpression( '#<script[^>]+src=#i', $outer );
		$this->assertStringNotContainsString( 'twitter.com', $outer );
	}

	/**
	 * The placeholder names provider and purpose, links to the original and to the privacy policy, and hides the
	 * button until JavaScript runs.
	 */
	public function test_placeholder_content(): void {
		$html = self::outside_templates( self::render( 'https://www.youtube.com/watch?v=abcdefghijk' ) );
		$this->assertStringContainsString( 'Content from YouTube', $html );
		$this->assertStringContainsString( 'This content is hosted by YouTube.', $html );
		$this->assertStringContainsString( '<a href="https://www.youtube.com/watch?v=abcdefghijk">Open on YouTube</a>', $html );
		$this->assertStringContainsString( '<a href="https://policies.google.com/privacy">Privacy policy of YouTube</a>', $html );
		$this->assertMatchesRegularExpression( '#<p class="leitvia-consent__actions" hidden[^>]*><button type="button"[^>]*>Load content from YouTube</button>#', $html );
		$this->assertStringContainsString( 'Always allow YouTube on this site', $html );
		$this->assertStringContainsString( 'has-leitvia-consent', $html );
		$this->assertStringContainsString( 'Caption', $html );
		$this->assertContains( '@leitvia/consent', wp_script_modules()->get_queue() );
	}

	/**
	 * An embed of the own site stays as core renders it.
	 */
	public function test_own_site_unchanged(): void {
		$html = self::render( home_url( '/sample-page/' ) );
		$this->assertStringContainsString( '<iframe class="wp-embedded-content"', $html );
		$this->assertStringNotContainsString( 'leitvia-consent', $html );
	}

	/**
	 * With consent_embeds off, core output stays unchanged.
	 */
	public function test_setting_off_keeps_core_output(): void {
		update_option( 'leitvia_studio_settings', array( 'consent_embeds' => false ) );
		$html = self::render( 'https://www.youtube.com/watch?v=abcdefghijk' );
		$this->assertStringContainsString( 'src="https://www.youtube.com/embed/abcdefghijk?feature=oembed"', self::outside_templates( $html ) );
		$this->assertStringNotContainsString( 'leitvia-consent', $html );
	}

	/**
	 * The filter adds a service and changes texts of a known one; a host without an entry gets a placeholder too.
	 */
	public function test_filter_adds_services_and_changes_texts(): void {
		$filter = static function ( array $services ): array {
			$services['example']            = array(
				'label'   => 'Example Media',
				'hosts'   => array( 'example.org' ),
				'privacy' => 'https://example.org/privacy',
			);
			$services['youtube']['label']   = 'YT';
			$services['youtube']['purpose'] = 'Shows a video.';
			return $services;
		};
		add_filter( 'leitvia_studio_consent_services', $filter );
		$this->assertSame( 'example', LeitviaStudio\Consent\Consent::service_for( 'https://media.example.org/v/1' ) );
		$this->assertSame( 'unknown.test', LeitviaStudio\Consent\Consent::service_for( 'https://unknown.test/v/1' ) );
		$html = self::render( 'https://www.youtube.com/watch?v=abcdefghijk' );
		$this->assertStringContainsString( 'Load content from YT', $html );
		$this->assertStringContainsString( 'Shows a video.', $html );

		$html = leitvia_studio_consent_placeholder( 'example', '<iframe src="https://example.org/v/1"></iframe>', 'https://example.org/v/1' );
		$this->assertStringContainsString( 'Open on Example Media', $html );
		$this->assertStringContainsString( 'https://example.org/privacy', $html );
		remove_filter( 'leitvia_studio_consent_services', $filter );
	}

	/**
	 * Labels, URLs and service keys are escaped.
	 */
	public function test_output_is_escaped(): void {
		add_filter(
			'leitvia_studio_consent_services',
			static function ( array $services ): array {
				$services['youtube']['label']   = '<script>alert(1)</script>';
				$services['youtube']['privacy'] = 'javascript:alert(1)';
				return $services;
			}
		);
		$html = leitvia_studio_consent_placeholder( 'you"tube', '', 'javascript:alert(2)' );
		$this->assertStringNotContainsString( 'you"tube', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );

		$html = self::outside_templates( leitvia_studio_consent_placeholder( 'youtube', '<iframe></iframe>', 'https://www.youtube.com/watch?v="><b>' ) );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;', $html );
		$this->assertStringNotContainsString( '"><b>', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
	}

	/**
	 * Foreign iframes in classic content, also from autoembed, and in core/html wait behind the placeholder; iframes of
	 * the own site and other markup stay as they are.
	 */
	public function test_iframes_in_classic_content_and_custom_html(): void {
		$own     = '<iframe src="' . esc_url( home_url( '/map/' ) ) . '" title="Map"></iframe>';
		$classic = "<p>Watch this:</p>\n\n<iframe title=\"Shaping\" src=\"https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ\" allowfullscreen></iframe>\n\n{$own}\n\nhttps://vimeo.com/123456\n\n<p>Done</p>";
		$custom  = '<!-- wp:html --><div><iframe src="//player.vimeo.com/video/1"></iframe></div><!-- /wp:html -->';
		foreach ( array(
			'classic'   => $classic,
			'core/html' => $custom,
		) as $case => $markup ) {
			$html  = apply_filters( 'the_content', $markup );
			$outer = self::outside_templates( $html );
			$this->assertStringContainsString( '<template data-leitvia-consent=', $html, $case );
			$this->assertDoesNotMatchRegularExpression( '#src="[^"]*(youtube|vimeo)#', $outer, $case );
		}
		$html = apply_filters( 'the_content', $classic );
		$this->assertStringContainsString( '<template data-leitvia-consent="youtube"><iframe title="Shaping" src="https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ" allowfullscreen></iframe></template>', $html );
		$this->assertStringContainsString( 'data-leitvia-service="vimeo"', $html );
		$this->assertStringContainsString( $own, self::outside_templates( $html ) );
		$this->assertStringContainsString( '<p>Done</p>', $html );
		// wpautop ran before: the placeholder stands in place of the paragraph and keeps its markup whole.
		$this->assertStringNotContainsString( '<p><div class="leitvia-consent"', $html );
		$this->assertStringContainsString( 'role="status"></p><template data-leitvia-consent="youtube">', $html );
		$this->assertSame( 1, substr_count( apply_filters( 'the_content', '<!-- wp:html --><iframe src="https://www.youtube.com/embed/x"></iframe><!-- /wp:html -->' ), '<template' ), 'wrapped once' );

		update_option( 'leitvia_studio_settings', array( 'consent_embeds' => false ) );
		$this->assertStringNotContainsString( 'leitvia-consent', apply_filters( 'the_content', $classic ) );
	}

	/**
	 * A video or audio file of another host, as core/video, core/audio or in classic content, waits behind the
	 * placeholder with its sources and poster; one of the own site or of a host of leitvia_studio_own_hosts plays at once.
	 */
	public function test_videos_and_audio_of_other_hosts(): void {
		$video  = '<!-- wp:video --><figure class="wp-block-video"><video controls poster="https://media.example.com/still.jpg" src="https://media.example.com/clip.mp4"></video></figure><!-- /wp:video -->';
		$audio  = '<!-- wp:audio --><figure class="wp-block-audio"><audio controls src="https://cdn.example.net/talk.mp3"></audio></figure><!-- /wp:audio -->';
		$source = '<p>Listen:</p><audio controls><source src="https://cdn.example.net/talk.ogg" type="audio/ogg"></audio>';
		$own    = '<video controls src="' . esc_url( home_url( '/wp-content/uploads/own.mp4' ) ) . '"></video>';
		$still  = '<video controls poster="https://media.example.com/still.jpg" src="' . esc_url( home_url( '/wp-content/uploads/own.mp4' ) ) . '"></video>';
		foreach ( array( $video, $audio, $source, $still ) as $markup ) {
			$html  = apply_filters( 'the_content', $markup );
			$outer = self::outside_templates( $html );
			$this->assertStringContainsString( '<template data-leitvia-consent=', $html, $markup );
			$this->assertDoesNotMatchRegularExpression( '#(src|poster)="https://(media|cdn)\.example#', $outer, $markup );
			$this->assertDoesNotMatchRegularExpression( '#<(video|audio)\b#', $outer, $markup );
		}
		$this->assertStringContainsString( 'data-leitvia-service="media.example.com"', apply_filters( 'the_content', $video ) );
		$this->assertStringContainsString( $own, apply_filters( 'the_content', $own ) );
		$this->assertStringNotContainsString( 'leitvia-consent', apply_filters( 'the_content', $own ) );

		add_filter( 'leitvia_studio_own_hosts', static fn(): array => array( 'media.example.com' ) );
		$this->assertStringNotContainsString( 'leitvia-consent', apply_filters( 'the_content', $video ) );
	}

	/**
	 * Templates never pass the_content: a video or audio block with a file of another host waits there as well, the
	 * pause button of a loop with it.
	 */
	public function test_videos_and_audio_in_templates(): void {
		$video = '<!-- wp:video {"className":"is-style-loop"} --><figure class="wp-block-video is-style-loop"><video src="https://media.example.com/clip.mp4"></video></figure><!-- /wp:video -->';
		$audio = '<!-- wp:audio --><figure class="wp-block-audio"><audio controls src="https://cdn.example.net/talk.mp3"></audio></figure><!-- /wp:audio -->';
		foreach ( array( $video, $audio ) as $markup ) {
			$html  = do_blocks( $markup );
			$outer = self::outside_templates( $html );
			$this->assertSame( 1, substr_count( $html, '<template' ), $markup );
			$this->assertDoesNotMatchRegularExpression( '#<(video|audio)\b|leitvia-video-loop#', $outer, $markup );
			$this->assertSame( 1, substr_count( apply_filters( 'the_content', $markup ), '<template' ), 'wrapped once' );
		}
	}

	/**
	 * A cover with a background video of another host renders without the video, in templates and in content: no
	 * request, no placeholder below the overlay, the content stays. A video of the own site stays, and with the setting
	 * off so does everything.
	 */
	public function test_cover_background_of_other_hosts(): void {
		$embed = '<!-- wp:cover {"url":"https://www.youtube.com/watch?v=abcdefghijk","backgroundType":"embed-video","dimRatio":50} --><div class="wp-block-cover"><figure class="wp-block-cover__video-background wp-block-cover__embed-background wp-block-embed"><div class="wp-block-embed__wrapper">https://www.youtube.com/watch?v=abcdefghijk</div></figure><span aria-hidden="true" class="wp-block-cover__background has-background-dim"></span><div class="wp-block-cover__inner-container"><!-- wp:paragraph --><p>Text on the cover</p><!-- /wp:paragraph --></div></div><!-- /wp:cover -->';
		$file  = '<!-- wp:cover {"url":"%1$s","backgroundType":"video","dimRatio":50} --><div class="wp-block-cover"><video class="wp-block-cover__video-background intrinsic-ignore" autoplay muted loop playsinline src="%1$s"></video><span aria-hidden="true" class="wp-block-cover__background has-background-dim"></span><div class="wp-block-cover__inner-container"><!-- wp:paragraph --><p>Text on the cover</p><!-- /wp:paragraph --></div></div><!-- /wp:cover -->';
		foreach ( array( $embed, sprintf( $file, 'https://media.example.com/clip.mp4' ) ) as $markup ) {
			foreach ( array( do_blocks( $markup ), apply_filters( 'the_content', $markup ) ) as $html ) {
				$this->assertDoesNotMatchRegularExpression( '#<(iframe|video|figure|button|template)\b#', $html, $markup );
				$this->assertMatchesRegularExpression( '#<span[^>]*\bwp-block-cover__background has-background-dim has-background-dim-100"#', $html, 'light text needs the whole overlay' );
				$this->assertStringContainsString( 'Text on the cover', $html );
			}
		}
		// Another strength of the overlay goes with it; a cover for dark text keeps its overlay.
		$dim = str_replace( 'has-background-dim"', 'has-background-dim-20 has-background-dim"', sprintf( $file, 'https://media.example.com/clip.mp4' ) );
		$this->assertStringNotContainsString( 'has-background-dim-20', do_blocks( $dim ) );
		$this->assertStringContainsString( 'has-background-dim-20', do_blocks( str_replace( '<div class="wp-block-cover">', '<div class="wp-block-cover is-light">', $dim ) ) );
		$this->assertStringContainsString( '<video', do_blocks( sprintf( $file, home_url( '/clip.mp4' ) ) ) );

		update_option( 'leitvia_studio_settings', array( 'consent_embeds' => false ) );
		$this->assertStringContainsString( '<iframe', do_blocks( $embed ) );
		$this->assertStringContainsString( '<video', do_blocks( sprintf( $file, 'https://media.example.com/clip.mp4' ) ) );
	}

	/**
	 * The consent settings block saves English texts in every admin language (save.js) and renders them in the
	 * language of the site. On the server the directives see the state without JavaScript: the note shows, the list
	 * and its empty state stay hidden until the module runs.
	 */
	public function test_settings_block_follows_the_site_language_and_renders_without_javascript(): void {
		$markup = (string) json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/blocks/consent-settings/catalog.json' ), true )['example']; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$german = array(
			'Without JavaScript, this site stores no consent: content from other providers stays a link.' => 'Ohne JavaScript speichert diese Website keine Einwilligung.',
			'Revoke' => 'Widerrufen',
		);
		$filter = static fn( string $translation, string $text, string $domain ): string => 'leitvia-studio' === $domain ? ( $german[ $text ] ?? $translation ) : $translation;

		add_filter( 'gettext', $filter, 10, 3 );
		$html = do_blocks( $markup );
		remove_filter( 'gettext', $filter, 10 );
		$this->assertStringContainsString( 'Ohne JavaScript speichert diese Website keine Einwilligung.', $html );
		$this->assertStringContainsString( '>Widerrufen <', $html );
		$this->assertStringNotContainsString( 'Without JavaScript', $html );

		$hidden = array();
		$tags   = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$bind = $tags->get_attribute( 'data-wp-bind--hidden' );
			if ( is_string( $bind ) ) {
				$hidden[ $bind ] = null !== $tags->get_attribute( 'hidden' );
			}
		}
		$this->assertSame(
			array(
				'!state.noScript' => false,
				'state.noScript'  => true,
				'state.hasList'   => false,
				'!state.hasList'  => true,
			),
			$hidden
		);
	}
}
