<?php
/**
 * Display formats of the bindings sources leitvia/meta and leitvia/setting.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Content_Checks;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;

/**
 * The arguments format and unit give numbers, money, areas and dates in the site locale; machine attributes, values a
 * format cannot read and empty values stay as without a format; Content_Checks rejects an unknown format.
 */
class Test_Bindings_Format extends WP_UnitTestCase {

	/**
	 * Stores the fixture with a bindable number setting; renders as an anonymous visitor in en_US.
	 */
	public function set_up(): void {
		parent::set_up();
		$model                             = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/model/events.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		$model['settings']['company_rent'] = array(
			'type'     => 'number',
			'label'    => 'Rent',
			'bindable' => true,
		);
		update_option( Model::OPTION, $model );
		Model::forget();
		Registrar::register();
		update_option( 'date_format', 'd.m.Y' );
		wp_set_current_user( 0 );
	}

	/**
	 * Unregisters the settings and drops the cached model.
	 */
	public function tear_down(): void {
		foreach ( array( 'company_phone', 'company_email', 'company_rent' ) as $key ) {
			unregister_setting( Registrar::SETTINGS_GROUP, Registrar::SETTING_PREFIX . $key );
		}
		Model::forget();
		parent::tear_down();
	}

	/**
	 * Renders a paragraph whose content is bound, with "Fallback" as saved content.
	 *
	 * @param string               $source  Source name.
	 * @param array<string, mixed> $args    Source arguments.
	 * @param int                  $post_id Post of the block context.
	 */
	private function paragraph( string $source, array $args, int $post_id = 0 ): string {
		$attrs = array(
			'metadata' => array(
				'bindings' => array(
					'content' => array(
						'source' => $source,
						'args'   => $args,
					),
				),
			),
		);
		$block = new WP_Block(
			parse_blocks( '<!-- wp:paragraph ' . wp_json_encode( $attrs ) . ' --><p>Fallback</p><!-- /wp:paragraph -->' )[0],
			array(
				'postId'   => $post_id,
				'postType' => (string) get_post_type( $post_id ),
			)
		);
		return str_replace( '<p class="wp-block-paragraph">', '<p>', trim( $block->render() ) );
	}

	/**
	 * Creates a published event with meta.
	 *
	 * @param array<string, mixed> $meta Meta values.
	 */
	private function event( array $meta ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'event',
				'post_status' => 'publish',
				'meta_input'  => $meta,
			)
		);
	}

	/**
	 * Number keeps the decimals of the value, money has none when whole and two otherwise, area adds m², unit follows
	 * after a no-break space, prefix and suffix still go around.
	 */
	public function test_meta_number_money_area(): void {
		$nbsp  = "\u{00A0}";
		$price = fn( $value ): int => $this->event( array( 'event_price' => $value ) );
		$meta  = fn( int $event, array $args ): string => $this->paragraph( 'leitvia/meta', array( 'key' => 'event_price' ) + $args, $event );
		$this->assertSame( '<p>1,295,000</p>', $meta( $price( 1295000 ), array( 'format' => 'number' ) ) );
		$this->assertSame( '<p>12.5</p>', $meta( $price( 12.5 ), array( 'format' => 'number' ) ) );
		$this->assertSame(
			'<p>1,295,000' . $nbsp . '€</p>',
			$meta(
				$price( 1295000 ),
				array(
					'format' => 'money',
					'unit'   => '€',
				)
			)
		);
		$this->assertSame(
			'<p>12.50' . $nbsp . 'EUR</p>',
			$meta(
				$price( 12.5 ),
				array(
					'format' => 'money',
					'unit'   => 'EUR',
				)
			)
		);
		$this->assertSame( '<p>1,250' . $nbsp . 'm²</p>', $meta( $price( 1250 ), array( 'format' => 'area' ) ) );
		$this->assertSame(
			'<p>85.5' . $nbsp . 'sq ft</p>',
			$meta(
				$price( 85.5 ),
				array(
					'format' => 'area',
					'unit'   => 'sq ft',
				)
			)
		);
		$this->assertSame(
			'<p>from 1,200 per month</p>',
			$meta(
				$price( 1200 ),
				array(
					'format' => 'number',
					'prefix' => 'from ',
					'suffix' => ' per month',
				)
			)
		);
	}

	/**
	 * A unit is escaped; an empty value stays empty without unit; an unknown format and a value a number format cannot
	 * read show as stored.
	 */
	public function test_meta_unit_escaped_and_fallbacks(): void {
		$event = $this->event(
			array(
				'event_price' => 45,
				'event_venue' => 'Hall 2',
			)
		);
		$this->assertSame(
			"<p>45\u{00A0}&lt;b&gt;</p>",
			$this->paragraph(
				'leitvia/meta',
				array(
					'key'    => 'event_price',
					'format' => 'money',
					'unit'   => '<b>',
				),
				$event
			)
		);
		$this->assertSame(
			'<p>45</p>',
			$this->paragraph(
				'leitvia/meta',
				array(
					'key'    => 'event_price',
					'format' => 'price',
				),
				$event
			)
		);
		$this->assertSame(
			'<p>Hall 2</p>',
			$this->paragraph(
				'leitvia/meta',
				array(
					'key'    => 'event_venue',
					'format' => 'number',
				),
				$event
			)
		);
		$this->assertSame(
			'<p></p>',
			$this->paragraph(
				'leitvia/meta',
				array(
					'key'    => 'event_price',
					'format' => 'money',
					'unit'   => '€',
				),
				$this->event( array() )
			)
		);
	}

	/**
	 * Date gives a text value or a datetime field in the date format of the site; a machine attribute keeps ISO 8601.
	 */
	public function test_meta_date(): void {
		$event = $this->event(
			array(
				'event_venue' => '2026-12-24',
				'event_start' => '2026-11-05T18:30:00',
			)
		);
		$this->assertSame(
			'<p>24.12.2026</p>',
			$this->paragraph(
				'leitvia/meta',
				array(
					'key'    => 'event_venue',
					'format' => 'date',
				),
				$event
			)
		);
		$this->assertSame(
			'<p>05.11.2026</p>',
			$this->paragraph(
				'leitvia/meta',
				array(
					'key'    => 'event_start',
					'format' => 'date',
				),
				$event
			)
		);
		$date = new WP_Block( parse_blocks( '<!-- wp:post-date /-->' )[0], array( 'postId' => $event ) );
		$this->assertStringStartsWith(
			'2026-11-05T18:30:00',
			(string) LeitviaStudio\Model\Bindings::meta_value(
				array(
					'key'    => 'event_start',
					'format' => 'date',
				),
				$date,
				'datetime'
			)
		);
	}

	/**
	 * A bindable setting takes the same formats.
	 */
	public function test_setting_number(): void {
		update_option( Registrar::SETTING_PREFIX . 'company_rent', 1450 );
		$this->assertSame(
			"<p>1,450\u{00A0}€</p>",
			$this->paragraph(
				'leitvia/setting',
				array(
					'key'    => 'company_rent',
					'format' => 'money',
					'unit'   => '€',
				)
			)
		);
		$this->assertSame( '<p>1450</p>', $this->paragraph( 'leitvia/setting', array( 'key' => 'company_rent' ) ) );
	}

	/**
	 * Phone and email of the settings are tel: and mailto: links in a paragraph or heading, so a phone dials them; a
	 * button (a link already) and an attribute keep the text, a value without digits or a broken address stays text.
	 */
	public function test_setting_phone_and_email_are_links(): void {
		$model                      = get_option( Model::OPTION );
		$model['settings']['phone'] = array(
			'type'     => 'text',
			'label'    => 'Phone',
			'bindable' => true,
		);
		$model['settings']['email'] = array(
			'type'     => 'email',
			'label'    => 'Email',
			'bindable' => true,
		);
		update_option( Model::OPTION, $model );
		Model::forget();
		update_option( Registrar::SETTING_PREFIX . 'phone', '+44 (20) 7946-0412' );
		update_option( Registrar::SETTING_PREFIX . 'email', 'chair@example.org' );
		$this->assertSame( '<p><a href="tel:+442079460412">+44 (20) 7946-0412</a></p>', $this->paragraph( 'leitvia/setting', array( 'key' => 'phone' ) ) );
		$this->assertSame( '<p><a href="mailto:chair@example.org">chair@example.org</a></p>', $this->paragraph( 'leitvia/setting', array( 'key' => 'email' ) ) );
		$button = new WP_Block( parse_blocks( '<!-- wp:button {"metadata":{"bindings":{"text":{"source":"leitvia/setting","args":{"key":"phone"}}}}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="tel:1">Call</a></div><!-- /wp:button -->' )[0] );
		$this->assertStringNotContainsString( '<a href=', $button->render(), 'no link in a link' );
		foreach ( array(
			'+49 (0)89 12 34'  => 'tel:+49891234',
			'089 123 45'       => 'tel:08912345',
			'+41 44 668 18 00' => 'tel:+41446681800',
		) as $number => $href ) {
			update_option( Registrar::SETTING_PREFIX . 'phone', $number );
			$this->assertSame( '<p><a href="' . $href . '">' . $number . '</a></p>', $this->paragraph( 'leitvia/setting', array( 'key' => 'phone' ) ), $number );
		}
		update_option( Registrar::SETTING_PREFIX . 'phone', 'on request' );
		update_option( Registrar::SETTING_PREFIX . 'email', 'chair at example' );
		$this->assertSame( '<p>on request</p>', $this->paragraph( 'leitvia/setting', array( 'key' => 'phone' ) ) );
		$this->assertSame( '<p>chair at example</p>', $this->paragraph( 'leitvia/setting', array( 'key' => 'email' ) ) );
	}

	/**
	 * Content_Checks passes the known formats and a text unit, and rejects an unknown format and a unit that is no text.
	 */
	public function test_content_check_format(): void {
		$bound = static fn( string $source, string $args ): string => '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"' . $source . '","args":' . $args . '}}}} --><p></p><!-- /wp:paragraph -->';
		$check = static fn( string $markup ): array => Content_Checks::bindings( $markup, array( 'post_type' => 'event' ) );
		foreach ( array( 'number', 'money', 'area', 'date' ) as $format ) {
			$this->assertSame( array(), $check( $bound( 'leitvia/meta', '{"key":"event_price","format":"' . $format . '","unit":"€"}' ) ), $format );
		}
		$this->assertSame( array(), $check( $bound( 'leitvia/setting', '{"key":"company_rent","format":"money","unit":"€"}' ) ) );
		foreach ( array( '{"key":"event_price","format":"price"}', '{"key":"event_price","format":"money","unit":5}' ) as $args ) {
			$findings = $check( $bound( 'leitvia/meta', $args ) );
			$this->assertCount( 1, $findings, $args );
			$this->assertSame( array( 'leitvia/bindings', 'error' ), array( $findings[0]['check'], $findings[0]['severity'] ) );
			$this->assertStringContainsString( 'number, money, area, date', $findings[0]['fix'] );
		}
		$this->assertCount( 1, $check( $bound( 'leitvia/setting', '{"key":"company_rent","format":"euro"}' ) ) );
	}
}
