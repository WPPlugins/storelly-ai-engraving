<?php
/**
 * SLAI HTTP Client
 *
 * Lightweight HTTP utility for Storelly Cloud and Printcart API calls.
 *
 * @package Storelly_AI_Engraving
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'SLAI_HTTP' ) ) {

	/**
	 * Handles authenticated and unauthenticated HTTP requests to Storelly Cloud.
	 */
	class SLAI_HTTP {

		/**
		 * Get default headers for Storelly Cloud communication.
		 *
		 * @return array
		 */
		public static function get_cloud_headers() {
			$token = SLAI_Cloud_Connect::get_unauth_token();

			$headers = array(
				'Accept' => 'application/json',
			);

			if ( ! empty( $token ) ) {
				$headers['X-STORLY'] = $token;
			}

			return $headers;
		}

		/**
		 * Retrieve and parse JSON response body.
		 *
		 * @param array|\WP_Error $response Remote HTTP response.
		 * @return array|\WP_Error
		 */
		public static function parse_response( $response ) {
			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$code = wp_remote_retrieve_response_code( $response );
			$body = wp_remote_retrieve_body( $response );
			$data = json_decode( $body, true );

			if ( null === $data && ! empty( $body ) ) {
				return new WP_Error( 'slai_invalid_json', __( 'Invalid response format received from server.', 'storelly-ai-engraving' ) );
			}

			if ( $code >= 400 ) {
				if ( is_array( $data ) && ! empty( $data['error'] ) ) {
					$msg = sanitize_text_field( (string) $data['error'] );
				} elseif ( is_array( $data ) && ! empty( $data['msg'] ) ) {
					$msg = sanitize_text_field( (string) $data['msg'] );
				} else {
					/* translators: %d: HTTP status code */
					$msg = sprintf( __( 'HTTP Error %d', 'storelly-ai-engraving' ), (int) $code );
				}
				return new WP_Error(
					'slai_http_' . (int) $code,
					$msg,
					array(
						'status' => (int) $code,
						'data'   => $data,
					)
				);
			}

			return is_array( $data ) ? $data : array();
		}

		/**
		 * Perform a GET request to Storelly Cloud.
		 *
		 * @param string $url Full request URL.
		 * @param array  $query Query parameters.
		 * @return array|\WP_Error
		 */
		public static function get( $url, $query = array() ) {
			if ( ! empty( $query ) ) {
				$url = add_query_arg( $query, $url );
			}

			$response = wp_safe_remote_get(
				esc_url_raw( $url ),
				array(
					'headers' => self::get_cloud_headers(),
					'timeout' => 20,
				)
			);

			return self::parse_response( $response );
		}

		/**
		 * Perform a POST request to Storelly Cloud with authenticated headers.
		 *
		 * @param string $url Full request URL.
		 * @param array  $body Form or payload body.
		 * @return array|\WP_Error
		 */
		public static function post( $url, $body = array() ) {
			$response = wp_safe_remote_post(
				esc_url_raw( $url ),
				array(
					'headers' => self::get_cloud_headers(),
					'body'    => $body,
					'timeout' => 30,
				)
			);

			return self::parse_response( $response );
		}

		/**
		 * Perform a POST request without authentication headers.
		 *
		 * @param string $url Full request URL.
		 * @param array  $body Form or payload body.
		 * @return array|\WP_Error
		 */
		public static function post_without_auth( $url, $body = array() ) {
			$response = wp_safe_remote_post(
				esc_url_raw( $url ),
				array(
					'headers' => array(
						'Accept' => 'application/json',
					),
					'body'    => $body,
					'timeout' => 30,
				)
			);

			return self::parse_response( $response );
		}
	}
}
