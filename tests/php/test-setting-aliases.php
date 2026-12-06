<?php
/**
 * Renamed site settings: aliases, migration, gallery fields and the organization fallback.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Extension\Studio;
use LeitviaStudio\Gateway\Abilities\Setup;
use LeitviaStudio\Gateway\Building_Blocks;
use LeitviaStudio\Gateway\Content_Checks;
use LeitviaStudio\Gateway\Normalize;
use LeitviaStudio\Model\Model;
use LeitviaStudio\Model\Registrar;
use LeitviaStudio\Model\Setting_Aliases;

/**
 * A setting declared with renamedFrom answers its old keys everywhere: bindings, content checks, writes; its value is
 * copied once from the old option, which stays.
 */
class Test_Setting_Aliases extends WP_UnitTestCase {

	/**
	 * Settings the tests register.
	 */
	private const KEYS = array( 'opening_hours', 'rest_hours', 'phone', 'salon_phone', 'rest_phone', 'email', 'address' );

	/**
	 * Model with the renamed settings, registered; renders as an anonymous visitor.
	 */
	public function set_up(): void {
		parent::set_up();
		self::model(
			array(
				'opening_hours' => array(
					'type'        => 'textarea',
					'label'       => 'Opening hours',
					'bindable'    => true,
					'renamedFrom' => array( 'rest_hours' ),
				),
				'phone'         => array(
					'type'        => 'text',
					'label'       => 'Phone',
					'bindable'    => true,
					'renamedFrom' => array( 'salon_phone', 'rest_phone' ),
				),
			)
		);
		wp_set_current_user( 0 );
	}

	/**
	 * Unregisters the settings, drops the cached model and the test blocks.
	 */
	public function tear_down(): void {
		foreach ( self::KEYS as $key ) {
			if ( isset( get_registered_settings()[ Registrar::SETTING_PREFIX . $key ] ) ) {
				unregister_setting( Registrar::SETTINGS_GROUP, Registrar::SETTING_PREFIX . $key );
			}
		}
		if ( post_type_exists( 'lv_listing' ) ) {
			unregister_post_type( 'lv_listing' );
		}
		remove_all_actions( 'leitvia_studio_init', 20 );
		remove_all_filters( 'leitvia_studio_setting_aliases' );
		Model::forget();
		parent::tear_down();
		leitvia_studio()->reset_for_tests();
	}

	/**
	 * Stores a model with the settings and registers it.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param array<string, mixed> $more     More sections.
	 */
	private static function model( array $settings, array $more = array() ): void {
		update_option( Model::OPTION, array( 'version' => 1 ) + $more + array( 'settings' => $settings ) );
		Model::forget();
		Registrar::register();
	}

	/**
	 * Renders a paragraph whose content is bound to a setting, with "Fallback" as saved content.
	 *
	 * @param string $key Setting key.
	 */
	private static function setting( string $key ): string {
		$markup = '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"leitvia/setting","args":{"key":"' . $key . '"}}}}} --><p>Fallback</p><!-- /wp:paragraph -->';
		$block  = new WP_Block( parse_blocks( $markup )[0] );
		return str_replace( '<p class="wp-block-paragraph">', '<p>', trim( $block->render() ) );
	}

	/**
	 * A page saved with the old key shows the value of the new setting, not its saved content.
	 */
	public function test_old_key_binding_returns_new_value(): void {
		update_option( Registrar::SETTING_PREFIX . 'opening_hours', 'Mo 9-18' );
		$this->assertSame( 'opening_hours', Setting_Aliases::resolve( 'rest_hours' ) );
		$this->assertSame( 'unknown_key', Setting_Aliases::resolve( 'unknown_key' ) );
		$this->assertSame( '<p>Mo 9-18</p>', self::setting( 'rest_hours' ) );
		$this->assertSame( '<p>Mo 9-18</p>', self::setting( 'opening_hours' ) );

		add_filter( 'leitvia_studio_setting_aliases', static fn( array $map ): array => $map + array( 'old_hours' => 'opening_hours' ) );
		$this->assertSame( '<p>Mo 9-18</p>', self::setting( 'old_hours' ), 'aliases of add-ons' );
	}

	/**
	 * The value of the old option is copied once; the version option keeps a second run from copying again.
	 */
	public function test_migrate_copies_option_once(): void {
		update_option( Registrar::SETTING_PREFIX . 'rest_hours', 'Mo 9-18' );
		$this->assertSame( 1, Setting_Aliases::migrate() );
		$this->assertSame( 'Mo 9-18', get_option( Registrar::SETTING_PREFIX . 'opening_hours' ) );
		$this->assertSame( 0, Setting_Aliases::migrate() );

		delete_option( Setting_Aliases::VERSION_OPTION );
		delete_option( Registrar::SETTING_PREFIX . 'opening_hours' );
		Setting_Aliases::maybe_migrate();
		$this->assertSame( 'Mo 9-18', get_option( Registrar::SETTING_PREFIX . 'opening_hours' ) );
		$this->assertNotSame( '', (string) get_option( Setting_Aliases::VERSION_OPTION ) );
		delete_option( Registrar::SETTING_PREFIX . 'opening_hours' );
		Setting_Aliases::maybe_migrate();
		$this->assertNull( get_option( Registrar::SETTING_PREFIX . 'opening_hours', null ), 'same aliases, no second run' );
	}

	/**
	 * Two kits set their own phone: the first copy wins, a value of the new setting is never overwritten.
	 */
	public function test_migrate_keeps_existing_new_value(): void {
		update_option( Registrar::SETTING_PREFIX . 'salon_phone', '+49 30 1' );
		update_option( Registrar::SETTING_PREFIX . 'rest_phone', '+49 30 2' );
		$this->assertSame( 1, Setting_Aliases::migrate() );
		$this->assertSame( '+49 30 1', get_option( Registrar::SETTING_PREFIX . 'phone' ) );

		update_option( Registrar::SETTING_PREFIX . 'phone', '+49 89 9' );
		$this->assertSame( 0, Setting_Aliases::migrate() );
		$this->assertSame( '+49 89 9', get_option( Registrar::SETTING_PREFIX . 'phone' ) );
	}

	/**
	 * The old option stays after the copy, so a rollback of the add-on still finds it.
	 */
	public function test_old_option_kept_after_migrate(): void {
		update_option( Registrar::SETTING_PREFIX . 'rest_hours', 'Mo 9-18' );
		Setting_Aliases::migrate();
		$this->assertSame( 'Mo 9-18', get_option( Registrar::SETTING_PREFIX . 'rest_hours' ) );
	}

	/**
	 * The content check accepts a binding with the old key of a bindable setting.
	 */
	public function test_content_check_accepts_old_key(): void {
		$markup = '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"leitvia/setting","args":{"key":"rest_hours"}}}}} --><p></p><!-- /wp:paragraph -->';
		$this->assertSame( array(), Content_Checks::bindings( $markup, array( 'post_type' => 'page' ) ) );
		$this->assertNotSame( array(), Content_Checks::bindings( str_replace( 'rest_hours', 'no_such_hours', $markup ), array( 'post_type' => 'page' ) ) );
	}

	/**
	 * A write with the old key stores the new one.
	 */
	public function test_normalize_rewrites_old_key_on_write(): void {
		$markup = '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"leitvia/setting","args":{"key":"rest_hours"}}}}} --><p></p><!-- /wp:paragraph -->';
		$this->assertSame( str_replace( 'rest_hours', 'opening_hours', $markup ), Normalize::markup( $markup ) );
		$this->assertSame( $markup, Normalize::markup( $markup, $markup ), 'a stored block stays as it is' );
		$current = str_replace( 'rest_hours', 'opening_hours', $markup );
		$this->assertSame( $current, Normalize::markup( $current ) );
	}

	/**
	 * A site that added a block before stores the settings the block declares now; a renamed setting replaces its old
	 * declaration, whose option stays.
	 */
	public function test_refresh_adds_new_setting_to_installed_block(): void {
		$type = array(
			'label'         => 'Listings',
			'singularLabel' => 'Listing',
		);
		self::model(
			array(
				'rest_hours' => array(
					'type'     => 'textarea',
					'label'    => 'Hours',
					'bindable' => true,
				),
			),
			array( 'postTypes' => array( 'lv_listing' => $type ) )
		);
		$block = array(
			'title'       => 'Listings',
			'description' => 'Listings with hours.',
			'model'       => array(
				'postTypes' => array( 'lv_listing' => $type ),
				'settings'  => array(
					'opening_hours' => array(
						'type'        => 'textarea',
						'label'       => 'Opening hours',
						'bindable'    => true,
						'renamedFrom' => array( 'rest_hours' ),
					),
				),
			),
		);
		add_action(
			'leitvia_studio_init',
			static function ( Studio $studio ) use ( $block ): void {
				$studio->registry( 'building_blocks' )->register( 'leitvia/listings', $block, 'leitvia-studio' );
				$other = array(
					'type'  => 'text',
					'label' => 'Note',
				);
				$studio->registry( 'building_blocks' )->register( 'leitvia/other', array( 'model' => array( 'settings' => array( 'other_note' => $other ) ) ) + $block, 'leitvia-studio' );
			},
			20
		);
		leitvia_studio()->reset_for_tests();
		Building_Blocks::refresh();
		$stored = Model::stored();
		$this->assertArrayHasKey( 'opening_hours', $stored['settings'] );
		$this->assertArrayNotHasKey( 'rest_hours', $stored['settings'] );
		$this->assertArrayNotHasKey( 'other_note', $stored['settings'], 'a block the site never added stays out' );
		$this->assertSame( 'opening_hours', Setting_Aliases::resolve( 'rest_hours' ) );
	}

	/**
	 * A gallery field stores attachment IDs of images; leitvia/meta binds one image of it by index.
	 */
	public function test_gallery_field_binding(): void {
		self::model(
			array(),
			array(
				'postTypes' => array(
					'lv_listing' => array(
						'label'         => 'Listings',
						'singularLabel' => 'Listing',
						'public'        => true,
						'fields'        => array(
							'listing_photos' => array(
								'type'  => 'gallery',
								'label' => 'Photos',
							),
						),
					),
				),
			)
		);
		$this->assertTrue( Model::validate( Model::current() ) );
		$first   = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$second  = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$text    = self::factory()->post->create();
		$listing = self::factory()->post->create(
			array(
				'post_type'   => 'lv_listing',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $listing, 'listing_photos', array( $first, (string) $second, $text ) );
		$this->assertSame( array( $first, $second ), get_post_meta( $listing, 'listing_photos', true ), 'only images stay' );

		$image = static fn( int $index ): string => trim(
			( new WP_Block(
				parse_blocks( '<!-- wp:image {"metadata":{"bindings":{"id":{"source":"leitvia/meta","args":{"key":"listing_photos","index":' . $index . '}},"url":{"source":"leitvia/meta","args":{"key":"listing_photos","index":' . $index . '}}}}} --><figure class="wp-block-image"><img src="" alt=""/></figure><!-- /wp:image -->' )[0],
				array(
					'postId'   => $listing,
					'postType' => 'lv_listing',
				)
			) )->render()
		);
		$this->assertStringContainsString( (string) wp_get_attachment_url( $second ), $image( 1 ) );
		$this->assertStringContainsString( (string) wp_get_attachment_url( $first ), $image( 0 ) );
	}

	/**
	 * Phone, email and address come from the business details of Studio first; the setting of the kit is the fallback.
	 */
	public function test_phone_reads_organization_first(): void {
		self::model(
			array(
				'phone'   => array(
					'type'     => 'text',
					'label'    => 'Phone',
					'bindable' => true,
				),
				'email'   => array(
					'type'     => 'email',
					'label'    => 'Email',
					'bindable' => true,
				),
				'address' => array(
					'type'     => 'textarea',
					'label'    => 'Address',
					'bindable' => true,
				),
			)
		);
		update_option( Registrar::SETTING_PREFIX . 'phone', '+49 30 1' );
		update_option( Registrar::SETTING_PREFIX . 'email', 'kit@example.com' );
		$this->assertSame( '<p><a href="tel:+49301">+49 30 1</a></p>', self::setting( 'phone' ), 'fallback without business details' );

		$settings = (array) get_option( \LeitviaStudio\Admin\Settings::OPTION, array() );
		update_option(
			\LeitviaStudio\Admin\Settings::OPTION,
			array(
				'organization_phone'       => '+49 89 2',
				'organization_email'       => 'hello@example.com',
				'organization_street'      => 'Hauptstraße 1',
				'organization_postal_code' => '85540',
				'organization_city'        => 'Haar',
			) + $settings
		);
		$this->assertSame( '<p><a href="tel:+49892">+49 89 2</a></p>', self::setting( 'phone' ) );
		$this->assertSame( '<p><a href="mailto:hello@example.com">hello@example.com</a></p>', self::setting( 'email' ) );
		$this->assertSame( "<p>Hauptstraße 1<br>\n85540 Haar</p>", self::setting( 'address' ) );
		update_option( \LeitviaStudio\Admin\Settings::OPTION, $settings );
	}
	/**
	 * Values of update-site-values by option, with the notices, from the operations it describes.
	 *
	 * @param array<string, mixed> $values Values by key.
	 * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
	 */
	private static function write( array $values ): array {
		$parts = Setup::describe_update_site_values(
			array(
				'values'    => $values,
				'base_hash' => Setup::settings_hash(),
			)
		);
		\PHPUnit\Framework\Assert::assertIsArray( $parts );
		$written = array();
		$notices = array();
		foreach ( $parts['batch'] as $item ) {
			\PHPUnit\Framework\Assert::assertIsArray( $item );
			$written[ $item['target']['option'] ] = ( $item['change'] )()['value'];
			$notices                              = array_merge( $notices, (array) ( $item['notices'] ?? array() ) );
		}
		return array( $written, $notices );
	}

	/**
	 * An agent that writes the old key of a renamed setting writes the new option; the old one is left alone.
	 */
	public function test_write_old_key_saves_new_option(): void {
		list( $written, $notices ) = self::write( array( 'rest_hours' => 'Mo 9-18' ) );
		$this->assertSame( array( Registrar::SETTING_PREFIX . 'opening_hours' => 'Mo 9-18' ), $written );
		$this->assertSame( array(), $notices );
	}

	/**
	 * Phone is stored even while the business details hold one, and the answer says that pages show those instead.
	 */
	public function test_write_phone_reports_shadowed_by_organization(): void {
		list( $written, $notices ) = self::write( array( 'phone' => '+49 30 1' ) );
		$this->assertSame( array( Registrar::SETTING_PREFIX . 'phone' => '+49 30 1' ), $written );
		$this->assertSame( array(), $notices, 'no notice without business details' );

		$settings = (array) get_option( \LeitviaStudio\Admin\Settings::OPTION, array() );
		update_option( \LeitviaStudio\Admin\Settings::OPTION, array( 'organization_phone' => '+49 89 2' ) + $settings );
		list( $written, $notices ) = self::write( array( 'salon_phone' => '+49 30 1' ) );
		$this->assertSame( array( Registrar::SETTING_PREFIX . 'phone' => '+49 30 1' ), $written, 'stored anyway, never in the business details' );
		$this->assertSame( '+49 89 2', leitvia_studio_setting( 'organization_phone' ) );
		$this->assertCount( 1, $notices );
		$this->assertSame( 'setting_shadowed_by_organization', $notices[0]['code'] );
		$this->assertSame( 'phone', $notices[0]['setting'] );
		$this->assertSame( array( 'organization_phone' ), $notices[0]['organization'] );
		$this->assertSame( 'leitvia/set-organization', $notices[0]['ability'] );
		update_option( \LeitviaStudio\Admin\Settings::OPTION, $settings );
	}
}
