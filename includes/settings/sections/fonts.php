<?php
/**
 * Settings section Fonts, see Settings::register_sections(): the component leitvia-studio/fonts (src/admin/fonts/) with
 * the font picker of the setup wizard. It stores in the global styles through the routes of Tokens\Fonts, so the
 * section has no option.
 *
 * @package LeitviaStudio
 */

defined( 'ABSPATH' ) || exit;

return array(
	'title'     => __( 'Fonts', 'leitvia-studio' ),
	'intro'     => __( 'Fonts for headings and text. They are saved in the global styles, so the Site Editor shows them too.', 'leitvia-studio' ),
	'order'     => 35,
	'cap'       => 'edit_theme_options',
	'doc'       => 'setup#look',
	'component' => 'leitvia-studio/fonts',
);
