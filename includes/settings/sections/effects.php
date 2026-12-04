<?php
/**
 * Settings section Effects of the option leitvia_studio_settings, see Settings::register_sections().
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Admin\Settings;

defined( 'ABSPATH' ) || exit;

return array(
	'title'  => __( 'Effects', 'leitvia-studio' ),
	'intro'  => __( 'Motion and small effects for visitors. Visitors who reduce motion never see them move.', 'leitvia-studio' ),
	'option' => Settings::OPTION,
	'order'  => 40,
	'doc'    => 'settings/effects',
	'fields' => array(
		'motion'           => array(
			'type'     => 'enum',
			'enum'     => \LeitviaStudio\Blocks\Animation::SITE,
			'labels'   => array(
				'off'    => __( 'Off', 'leitvia-studio' ),
				'subtle' => __( 'Subtle', 'leitvia-studio' ),
				'bold'   => __( 'Bold', 'leitvia-studio' ),
			),
			'default'  => Settings::DEFAULTS['motion'],
			'label'    => __( 'Motion on scroll', 'leitvia-studio' ),
			'help'     => __( 'How blocks with an animation move into view; off loads no animation at all.', 'leitvia-studio' ),
			'level'    => 'basic',
			'wizard'   => 'look',
			'sanitize' => Settings::sanitizer( 'motion' ),
		),
		'reading_progress' => array(
			'type'     => 'boolean',
			'default'  => Settings::DEFAULTS['reading_progress'],
			'label'    => __( 'Reading progress', 'leitvia-studio' ),
			'help'     => __( 'When on, a thin line in the accent color at the lower edge of the header grows as a post or an article page scrolls.', 'leitvia-studio' ),
			'doc'      => 'settings/effects#reading-progress',
			'level'    => 'expert',
			'sanitize' => Settings::sanitizer( 'reading_progress' ),
		),
		'page_transition'  => array(
			'type'     => 'boolean',
			'default'  => Settings::DEFAULTS['page_transition'],
			'label'    => __( 'Page transition', 'leitvia-studio' ),
			'help'     => __( 'When on, the content cross-fades from one page to the next while header and footer stand still, in browsers that support it.', 'leitvia-studio' ),
			'doc'      => 'settings/effects#page-transition',
			'level'    => 'expert',
			'sanitize' => Settings::sanitizer( 'page_transition' ),
		),
	),
);
