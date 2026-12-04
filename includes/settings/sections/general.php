<?php
/**
 * Settings section General of the option leitvia_studio_settings, see Settings::register_sections().
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Admin\Settings;

defined( 'ABSPATH' ) || exit;

return array(
	'title'  => __( 'General', 'leitvia-studio' ),
	'intro'  => __( 'Basics of Studio that apply to the whole site.', 'leitvia-studio' ),
	'option' => Settings::OPTION,
	'order'  => 10,
	'doc'    => 'settings/general',
	'fields' => array(
		'hide_product_notes'         => array(
			'type'     => 'boolean',
			'default'  => Settings::DEFAULTS['hide_product_notes'],
			'label'    => __( 'Hide product notes on Studio screens', 'leitvia-studio' ),
			'help'     => __( 'Hides the notes for every user; each user can also dismiss them just for themselves.', 'leitvia-studio' ),
			'level'    => 'basic',
			'sanitize' => Settings::sanitizer( 'hide_product_notes' ),
		),
		'formal_address'             => array(
			'type'     => 'boolean',
			'default'  => Settings::DEFAULTS['formal_address'],
			'label'    => __( 'Address visitors formally', 'leitvia-studio' ),
			'help'     => __( 'In languages such as German, forms and the privacy dialog speak to visitors formally instead of informally.', 'leitvia-studio' ),
			'level'    => 'basic',
			'sanitize' => Settings::sanitizer( 'formal_address' ),
		),
		'delete_data_on_uninstall'   => array(
			'type'     => 'boolean',
			'default'  => Settings::DEFAULTS['delete_data_on_uninstall'],
			'label'    => __( 'Delete all Studio data when the plugin is deleted', 'leitvia-studio' ),
			'help'     => __( 'Removes token sets, the content model and other Studio data together with the plugin; your pages stay.', 'leitvia-studio' ),
			'doc'      => 'settings/general#delete-data-on-uninstall',
			'level'    => 'expert',
			'sanitize' => Settings::sanitizer( 'delete_data_on_uninstall' ),
		),
		'guard_site_editor_contrast' => array(
			'type'     => 'boolean',
			'default'  => Settings::DEFAULTS['guard_site_editor_contrast'],
			'label'    => __( 'Block saving palettes that fail the contrast pairs in the Site Editor', 'leitvia-studio' ),
			'help'     => __( 'Stops saving colors in the Site Editor when text on them would be hard to read.', 'leitvia-studio' ),
			'doc'      => 'settings/general#guard-site-editor-contrast',
			'level'    => 'expert',
			'sanitize' => Settings::sanitizer( 'guard_site_editor_contrast' ),
		),
		'default_mode'               => array(
			'type'    => 'enum',
			'enum'    => array( 'simple', 'expert' ),
			'labels'  => array(
				'simple' => __( 'Simple', 'leitvia-studio' ),
				'expert' => __( 'Expert', 'leitvia-studio' ),
			),
			'default' => 'simple',
			'label'   => __( 'Default mode of the settings', 'leitvia-studio' ),
			'help'    => __( 'The mode the settings open in for users who have not chosen one yet.', 'leitvia-studio' ),
			'doc'     => 'settings/general#default-mode',
			'level'   => 'expert',
		),
	),
);
