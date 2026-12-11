<?php
/**
 * Look tests: style, colors, typography and accent color as one piece of theme.json.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Tokens\Look;

/**
 * Choices and layering of Look on the variations of the Leitvia theme.
 */
class Test_Look extends WP_UnitTestCase {

	/**
	 * Leitvia theme.
	 */
	public function set_up(): void {
		parent::set_up();
		switch_theme( 'leitvia' );
		wp_clean_theme_json_cache();
		leitvia_studio()->reset_for_tests();
	}

	/**
	 * Palette colors of a theme.json piece by slug.
	 *
	 * @param array<string, mixed> $data Theme.json piece.
	 * @return array<string, string>
	 */
	private static function palette( array $data ): array {
		return array_column( Look::palette( $data ), 'color', 'slug' );
	}

	/**
	 * The theme ships 5 full, 3 colors and 2 typography variations.
	 */
	public function test_choices_lists_variations_by_kind(): void {
		$choices = Look::choices();
		$this->assertCount( 5, $choices['styles'] );
		$this->assertCount( 3, $choices['colors'] );
		$this->assertCount( 2, $choices['typography'] );
		$light = array_column( $choices['styles'], null, 'slug' )['corporate-light'];
		$this->assertSame( 'light', $light['scheme'] );
		$this->assertSame( array( '#ffffff', '#0f1f3a', '#2152c7' ), $light['swatches'] );
		$this->assertSame( '#a3432b', array_column( $choices['colors'], 'accent', 'slug' )['clay'] );
		$this->assertSame( 'Inter Tight', array_column( $choices['typography'], 'heading', 'slug' )['swiss'] );
		$this->assertSame( 'IBM Plex Sans', array_column( $choices['typography'], 'body', 'slug' )['corporate'] );
	}

	/**
	 * Colors and typography lie over the full variation, which keeps the rest.
	 */
	public function test_theme_json_layers_colors_over_full(): void {
		$full = Look::theme_json( array( 'variation' => 'corporate-light' ) );
		$data = Look::theme_json(
			array(
				'variation'  => 'corporate-light',
				'colors'     => 'clay',
				'typography' => 'swiss',
			)
		);
		$this->assertSame( '#a3432b', self::palette( $data )['accent'] );
		$this->assertNotSame( self::palette( $full )['ink'], self::palette( $data )['ink'] );
		$this->assertStringContainsString( 'Inter Tight', wp_json_encode( $data['settings']['typography'] ) );
		$this->assertSame( $full['styles']['spacing'] ?? null, $data['styles']['spacing'] ?? null );
		$this->assertWPError( Look::theme_json( array( 'variation' => 'neon' ) ) );
	}

	/**
	 * The key colors names a colors variation, typography a typography one; a full variation in their place is refused.
	 */
	public function test_theme_json_checks_the_kind(): void {
		foreach ( array(
			'colors'     => 'corporate-light',
			'typography' => 'clay',
		) as $key => $slug ) {
			$error = Look::theme_json(
				array(
					'variation' => 'corporate-light',
					$key        => $slug,
				)
			);
			$this->assertWPError( $error, $key );
			$this->assertSame( 'leitvia_look_kind', $error->get_error_code() );
			$this->assertSame( $key, $error->get_error_data()['field'] );
		}
	}

	/**
	 * An accent from a color picker in capitals counts as the same color; a value that is no color gets its own error.
	 */
	public function test_accent_format(): void {
		$data = Look::theme_json(
			array(
				'variation' => 'corporate-light',
				'accent'    => '#2F6B55',
			)
		);
		$this->assertSame( '#2f6b55', self::palette( $data )['accent'] );
		$this->assertSame( '#ffffff', Look::on_accent( '#2F6B55' ) );
		foreach ( array( 'red', '#12345', '#gggggg' ) as $wrong ) {
			$error = Look::on_accent( $wrong );
			$this->assertWPError( $error, $wrong );
			$this->assertSame( 'leitvia_accent_format', $error->get_error_code() );
		}
	}

	/**
	 * White on dark accents, ink on light ones (ratios computed with the WCAG formula).
	 */
	public function test_on_accent_picks_readable_text(): void {
		$this->assertSame( '#ffffff', Look::on_accent( '#2f6b55' ) ); // White 6.3:1.
		$this->assertSame( '#111111', Look::on_accent( '#ffff00' ) ); // Ink 17.6:1, white 1.1:1.
		$this->assertSame( '#0f1f3a', Look::on_accent( '#ffff00', '#0f1f3a' ) );
	}

	/**
	 * #777777: white 4.48:1, ink #111111 4.22:1, neither reaches 4.5:1. #767676 gives white 4.54:1.
	 */
	public function test_on_accent_refuses_unreadable(): void {
		$error = Look::on_accent( '#777777' );
		$this->assertWPError( $error );
		$this->assertSame( 'leitvia_accent_contrast', $error->get_error_code() );
		$this->assertSame( '#ffffff', Look::on_accent( '#767676' ) );
		$this->assertWPError( Look::on_accent( 'red' ) );
		$this->assertWPError(
			Look::theme_json(
				array(
					'variation' => 'corporate-light',
					'accent'    => '#777777',
				)
			)
		);
	}

	/**
	 * An accent that is weak as link color is named with the nearest readable tone; a strong one passes.
	 */
	public function test_weak_accent_names_a_readable_tone(): void {
		$look = static fn( string $accent ): ?array => Look::weak_accent(
			Look::palette(
				Look::theme_json(
					array(
						'variation' => 'corporate-light',
						'accent'    => $accent,
					)
				)
			)
		);
		$this->assertNull( $look( '#2f6b55' ) );
		$weak = $look( '#ff9900' );
		$this->assertStringContainsString( 'accent on ', $weak['message'] );
		$this->assertNotSame( '#ff9900', $weak['color'] );
		$this->assertNull( $look( $weak['color'] ) );
	}

	/**
	 * The accent lands in the palette next to its text color, once.
	 */
	public function test_accent_replaces_palette_entries(): void {
		$data  = Look::theme_json(
			array(
				'variation' => 'corporate-light',
				'accent'    => '#2f6b55',
			)
		);
		$slugs = array_column( Look::palette( $data ), 'slug' );
		$this->assertSame( 1, count( array_keys( $slugs, 'accent', true ) ) );
		$this->assertSame( '#2f6b55', self::palette( $data )['accent'] );
		$this->assertSame( '#ffffff', self::palette( $data )['on-accent'] );
	}
}
