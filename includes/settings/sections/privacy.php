<?php
/**
 * Settings section Privacy of the option leitvia_studio_settings, see Settings::register_sections().
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Admin\Settings;

defined( 'ABSPATH' ) || exit;

return array(
	'title'  => __( 'Privacy', 'leitvia-studio' ),
	'intro'  => __( 'Which outside services the browsers of your visitors may contact.', 'leitvia-studio' ),
	'option' => Settings::OPTION,
	'order'  => 20,
	'doc'    => 'settings/privacy',
	'fields' => array(
		'consent_embeds'    => array(
			'type'     => 'boolean',
			'default'  => Settings::DEFAULTS['consent_embeds'],
			'label'    => __( 'Ask visitors before loading embedded content from other sites', 'leitvia-studio' ),
			'help'     => __( 'Videos and posts from sites such as YouTube load only after the visitor agrees. A video from another site as the background of a cover is left out.', 'leitvia-studio' ),
			'level'    => 'basic',
			'wizard'   => 'pages',
			'sanitize' => Settings::sanitizer( 'consent_embeds' ),
		),
		'allow_gravatar'    => array(
			'type'     => 'boolean',
			'default'  => Settings::DEFAULTS['allow_gravatar'],
			'label'    => __( 'Allow Gravatar for users and commenters without a local picture', 'leitvia-studio' ),
			'help'     => __( 'When on, Gravatar, a service of Automattic Inc. in the USA, receives the IP address of every visitor, which under the GDPR usually needs their consent.', 'leitvia-studio' ),
			'doc'      => 'settings/privacy#allow-gravatar',
			'level'    => 'expert',
			'sanitize' => Settings::sanitizer( 'allow_gravatar' ),
		),
		'emoji_script'      => array(
			'type'     => 'boolean',
			'default'  => Settings::DEFAULTS['emoji_script'],
			'label'    => __( 'Load the emoji script of WordPress', 'leitvia-studio' ),
			'help'     => __( "When on, older browsers load emoji images from WordPress.org, which receives the visitor's IP address.", 'leitvia-studio' ),
			'doc'      => 'settings/privacy#emoji-script',
			'level'    => 'expert',
			'sanitize' => Settings::sanitizer( 'emoji_script' ),
		),
		'map_tile_url'      => array(
			'type'     => 'string',
			'schema'   => array( 'pattern' => Settings::TILE_URL_PATTERN ),
			'default'  => Settings::DEFAULTS['map_tile_url'],
			'label'    => __( 'Map tile server', 'leitvia-studio' ),
			'help'     => __( 'Where the Map block loads its map images from; maps appear only after the visitor agrees.', 'leitvia-studio' ),
			'doc'      => 'settings/privacy#map-tile-url',
			'level'    => 'expert',
			'sanitize' => Settings::sanitizer( 'map_tile_url' ),
		),
		'consent_providers' => array(
			'type'     => 'array',
			'items'    => Settings::LISTS['consent_providers'],
			'default'  => Settings::DEFAULTS['consent_providers'],
			'label'    => __( 'Providers of embedded content', 'leitvia-studio' ),
			'help'     => __( 'Providers whose content the block Embed behind consent loads, each with its own placeholder and its own "Always allow".', 'leitvia-studio' ),
			'doc'      => 'settings/privacy#consent-providers',
			'level'    => 'expert',
			'control'  => 'consent-providers',
			'sanitize' => Settings::sanitizer( 'consent_providers' ),
		),
	),
);
