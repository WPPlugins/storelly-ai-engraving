<?php
/**
 * Storelly Cloud 1-Click Consent & Connect
 *
 * Connects the WordPress store to Storelly Cloud upon explicit merchant consent.
 * Following WordPress.org guidelines: no network call on activation or passive page load.
 *
 * Registers the store with Storelly Cloud (/api/v1/register), obtains the unauth_token,
 * and seamlessly connects to Printcart Core API under the hood without requiring
 * the merchant to copy-paste tokens.
 *
 * @package Storelly_AI_Engraving
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'SLAI_Cloud_Connect' ) ) {

	/**
	 * Manages store registration and connection to Storelly Cloud.
	 */
	class SLAI_Cloud_Connect {

		const NONCE         = 'slai_cloud_connect_nonce';
		const OPTION_KEYS   = 'slai_connect_api_keys';
		const OPTION_UUID   = 'slai_store_uuid';
		const APP_SLUG      = 'storelly-ai-engraving';

		/**
		 * Register AJAX endpoints for connection management.
		 */
		public static function init() {
			add_action( 'wp_ajax_slai_cloud_connect', array( __CLASS__, 'ajax_connect' ) );
			add_action( 'wp_ajax_slai_cloud_disconnect', array( __CLASS__, 'ajax_disconnect' ) );
		}

		/**
		 * Retrieve the stable store UUID (generated once, persists across updates).
		 *
		 * @return string
		 */
		public static function get_store_uuid() {
			$uuid = get_option( self::OPTION_UUID, '' );
			if ( empty( $uuid ) ) {
				$uuid = wp_generate_uuid4();
				update_option( self::OPTION_UUID, $uuid );
			}
			return $uuid;
		}

		/**
		 * Retrieve the unauth_token stored from Cloud registration.
		 *
		 * @return string
		 */
		public static function get_unauth_token() {
			$keys = get_option( self::OPTION_KEYS, array() );
			if ( is_array( $keys ) && ! empty( $keys['unauth_token'] ) ) {
				return (string) $keys['unauth_token'];
			}
			return '';
		}

		/**
		 * Check whether the store is connected to Storelly Cloud.
		 *
		 * Checks only Cloud-provisioned credentials so a manually entered
		 * Printcart token in Settings does not falsely report Storelly Cloud
		 * as connected.
		 *
		 * @return bool
		 */
		public static function is_connected() {
			$keys = get_option( self::OPTION_KEYS, array() );
			return is_array( $keys ) && ! empty( $keys['unauth_token'] );
		}

		/**
		 * Security guard for AJAX actions.
		 */
		protected static function guard() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => __( 'Permission denied.', 'storelly-ai-engraving' ) ), 403 );
			}
			check_ajax_referer( self::NONCE, 'nonce' );
		}

		/**
		 * AJAX handler for 1-click Storelly Cloud connect.
		 */
		public static function ajax_connect() {
			self::guard();

			$result = self::connect();
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}

			wp_send_json_success(
				array(
					'connected' => true,
					'message'   => __( 'Successfully connected to Storelly Cloud!', 'storelly-ai-engraving' ),
				)
			);
		}

		/**
		 * AJAX handler for disconnect.
		 */
		public static function ajax_disconnect() {
			self::guard();
			self::disconnect();
			wp_send_json_success(
				array(
					'connected' => false,
					'message'   => __( 'Disconnected from Storelly Cloud.', 'storelly-ai-engraving' ),
				)
			);
		}

		/**
		 * Run store registration against Storelly Cloud API.
		 *
		 * Endpoint: POST /api/v1/register
		 * Passes store metadata, store_uuid, and app=storelly-ai-engraving.
		 *
		 * @return true|\WP_Error
		 */
		public static function connect() {
			if ( self::is_connected() ) {
				return true;
			}

			$current_user = wp_get_current_user();
			$username     = sanitize_user( $current_user->user_login ) . '_' . time();
			$password     = wp_generate_password( 32, true, false );

			$cloud_base = defined( 'SLAI_CLOUD_API_URL' ) ? SLAI_CLOUD_API_URL : 'https://app.storelly.com';

			$payload = array(
				'name'                     => sanitize_text_field( $current_user->display_name ? $current_user->display_name : get_bloginfo( 'name' ) ),
				'currency_id'              => 1,
				'country'                  => function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_base_country() : 'US',
				'state'                    => function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_base_state() : 'State',
				'city'                     => function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_base_city() : 'City',
				'zip_code'                 => function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_base_postcode() : '100000',
				'landmark'                 => 'Store Location',
				'time_zone'                => wp_timezone_string(),
				'surname'                  => 'Owner',
				'email'                    => sanitize_email( $current_user->user_email ? $current_user->user_email : get_option( 'admin_email' ) ),
				'first_name'               => sanitize_text_field( $current_user->first_name ? $current_user->first_name : 'Merchant' ),
				'username'                 => $username,
				'password'                 => $password,
				'send_password_link'       => 1,
				'fy_start_month'           => gmdate( 'n' ),
				'accounting_method'        => 'standard',
				'store_uuid'               => self::get_store_uuid(),
				'app'                      => self::APP_SLUG,
				'woocommerce_api_settings' => array(
					'woocommerce_app_url' => esc_url_raw( home_url() ),
				),
			);

			$url  = rtrim( $cloud_base, '/' ) . '/api/v1/register';
			$resp = SLAI_HTTP::post_without_auth( $url, $payload );

			if ( is_wp_error( $resp ) ) {
				return $resp;
			}

			if ( empty( $resp['success'] ) ) {
				return new WP_Error(
					'slai_registration_failed',
					isset( $resp['msg'] ) ? sanitize_text_field( $resp['msg'] ) : __( 'Storelly Cloud registration failed.', 'storelly-ai-engraving' )
				);
			}

			$keys = get_option( self::OPTION_KEYS, array() );
			if ( ! is_array( $keys ) ) {
				$keys = array();
			}

			if ( ! empty( $resp['unauth_token'] ) ) {
				$keys['unauth_token'] = sanitize_text_field( $resp['unauth_token'] );
				// Provision slai_printcart_unauth_token when not already manually configured, or keep in sync with cloud token.
				$existing_manual = (string) get_option( 'slai_printcart_unauth_token', '' );
				if ( '' === $existing_manual ) {
					update_option( 'slai_printcart_unauth_token', $keys['unauth_token'] );
					$keys['provisioned_printcart_token'] = true;
				}
			}
			if ( ! empty( $resp['username'] ) ) {
				$keys['username'] = sanitize_text_field( $resp['username'] );
			}
			if ( ! empty( $resp['store_id'] ) ) {
				$keys['store_id'] = sanitize_text_field( $resp['store_id'] );
			}

			$keys['connected_at'] = current_time( 'mysql' );
			update_option( self::OPTION_KEYS, $keys );

			return true;
		}

		/**
		 * Disconnect store from Storelly Cloud and clear stored connection keys.
		 */
		public static function disconnect() {
			$keys = get_option( self::OPTION_KEYS, array() );
			if ( is_array( $keys ) && ! empty( $keys['unauth_token'] ) ) {
				$current_printcart = (string) get_option( 'slai_printcart_unauth_token', '' );
				if ( ! empty( $keys['provisioned_printcart_token'] ) && $current_printcart === (string) $keys['unauth_token'] ) {
					delete_option( 'slai_printcart_unauth_token' );
				}
			}
			delete_option( self::OPTION_KEYS );
		}
	}

	SLAI_Cloud_Connect::init();
}
