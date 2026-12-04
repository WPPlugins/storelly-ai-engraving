<?php
/**
 * Uninstall Storelly AI Engraving.
 *
 * Removes plugin options and transients when the plugin is deleted from WordPress.
 *
 * @package Storelly_AI_Engraving
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$slai_options = array(
	'slai_storefront_enabled',
	'slai_experience_mode',
	'slai_show_advanced_link',
	'slai_storefront_locale',
	'slai_theme_accent',
	'slai_theme_font_family',
	'slai_printcart_unauth_token',
	'slai_ai_endpoint',
	'slai_ai_api_key',
	'slai_ai_model',
	'slai_ai_suggestion_log',
	'slai_setup_completed',
	'slai_welcome_dismissed',
	'slai_custom_presets',
	'slai_connect_api_keys',
	'slai_store_uuid',
);

foreach ( $slai_options as $slai_option ) {
	delete_option( $slai_option );
}
