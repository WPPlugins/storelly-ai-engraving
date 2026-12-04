<?php
/**
 * AI Setup Assistant for Storelly AI Engraving (F07).
 *
 * Guides merchants after installation through a 4-step setup flow and suggests
 * preset, engraving zone (mm), material, and single-line font from product data
 * without auto-saving. Supports an optional external OpenAI-compatible endpoint
 * and falls back cleanly to the built-in local advisor or manual setup when
 * the external AI is unavailable.
 *
 * @package Storelly_AI_Engraving
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides AI-assisted onboarding suggestions and explicit apply actions.
 */
final class SLAI_AI_Setup {

	/**
	 * System instruction shared by every AI provider call.
	 */
	const AI_SYSTEM_INSTRUCTION = 'You are an engraving setup assistant. Reply with valid JSON only.';

	/**
	 * Register AJAX handlers for the AI setup wizard.
	 */
	public function __construct() {
		add_action( 'wp_ajax_slai_ai_suggest', array( $this, 'handle_ajax_suggest' ) );
		add_action( 'wp_ajax_slai_ai_apply', array( $this, 'handle_ajax_apply' ) );
		add_action( 'wp_ajax_slai_dismiss_welcome', array( $this, 'handle_ajax_dismiss_welcome' ) );
	}

	/**
	 * Dismiss the post-activation welcome notice.
	 */
	public function handle_ajax_dismiss_welcome() {
		check_ajax_referer( 'slai_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'storelly-ai-engraving' ) ), 403 );
		}

		update_option( 'slai_welcome_dismissed', '1' );
		wp_send_json_success( array( 'dismissed' => true ) );
	}

	/**
	 * AJAX handler: generate an engraving suggestion for a WooCommerce product or custom input.
	 * Never auto-saves settings onto the product (TC-F07-4).
	 */
	public function handle_ajax_suggest() {
		check_ajax_referer( 'slai_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'storelly-ai-engraving' ) ), 403 );
		}

		$product_id  = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$title       = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$description = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';
		$locale      = isset( $_POST['locale'] ) ? sanitize_text_field( wp_unslash( $_POST['locale'] ) ) : '';

		$context = self::collect_product_context( $product_id, $title, $description );
		if ( '' === $context['title'] && '' === $context['description'] ) {
			wp_send_json_error(
				array(
					'message' => __( 'Select a product or enter a product title so AI can suggest an engraving setup.', 'storelly-ai-engraving' ),
				),
				400
			);
		}

		$lang       = SLAI_I18n::resolve_language( $locale );
		$suggestion = self::suggest_for_context( $context, $lang );

		wp_send_json_success( $suggestion );
	}

	/**
	 * AJAX handler: explicitly apply an approved AI or manual suggestion onto a WooCommerce product.
	 */
	public function handle_ajax_apply() {
		check_ajax_referer( 'slai_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'storelly-ai-engraving' ) ), 403 );
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$preset_key = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : 'wood_board';
		$material   = isset( $_POST['material'] ) ? sanitize_key( wp_unslash( $_POST['material'] ) ) : 'wood';
		$font       = isset( $_POST['font'] ) ? SLAI_Presets::normalize_font_key( sanitize_key( wp_unslash( $_POST['font'] ) ) ) : 'classic_single';
		$mode       = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'simple';
		$zone_w     = isset( $_POST['zone_width_mm'] ) ? floatval( sanitize_text_field( wp_unslash( $_POST['zone_width_mm'] ) ) ) : 0.0;
		$zone_h     = isset( $_POST['zone_height_mm'] ) ? floatval( sanitize_text_field( wp_unslash( $_POST['zone_height_mm'] ) ) ) : 0.0;
		$margin     = isset( $_POST['margin_mm'] ) ? floatval( sanitize_text_field( wp_unslash( $_POST['margin_mm'] ) ) ) : 0.0;
		$pc_id      = isset( $_POST['printcart_product_id'] ) ? sanitize_text_field( wp_unslash( $_POST['printcart_product_id'] ) ) : '';

		$result = self::apply_to_product(
			$product_id,
			array(
				'preset'               => $preset_key,
				'material'             => $material,
				'font'                 => $font,
				'mode'                 => $mode,
				'zone_width_mm'        => $zone_w,
				'zone_height_mm'       => $zone_h,
				'margin_mm'            => $margin,
				'printcart_product_id' => $pc_id,
			)
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Gather product metadata from WooCommerce (if product_id is valid) plus any manual text.
	 *
	 * @param int    $product_id  WooCommerce product ID.
	 * @param string $title       Optional manual title.
	 * @param string $description Optional manual description.
	 * @return array<string, mixed>
	 */
	public static function collect_product_context( $product_id, $title = '', $description = '' ) {
		$context = array(
			'product_id'  => $product_id,
			'title'       => trim( $title ),
			'description' => trim( $description ),
			'categories'  => array(),
			'tags'        => array(),
			'attributes'  => array(),
			'length_mm'   => 0.0,
			'width_mm'    => 0.0,
			'height_mm'   => 0.0,
		);

		if ( $product_id > 0 && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				if ( '' === $context['title'] ) {
					$context['title'] = $product->get_name();
				}
				if ( '' === $context['description'] ) {
					$desc                   = $product->get_short_description() . ' ' . $product->get_description();
					$context['description'] = trim( wp_strip_all_tags( $desc ) );
				}

				$cat_terms = get_the_terms( $product_id, 'product_cat' );
				if ( is_array( $cat_terms ) ) {
					foreach ( $cat_terms as $term ) {
						$context['categories'][] = $term->name;
					}
				}

				$tag_terms = get_the_terms( $product_id, 'product_tag' );
				if ( is_array( $tag_terms ) ) {
					foreach ( $tag_terms as $term ) {
						$context['tags'][] = $term->name;
					}
				}

				foreach ( $product->get_attributes() as $attr ) {
					if ( is_object( $attr ) && method_exists( $attr, 'get_name' ) ) {
						$context['attributes'][] = $attr->get_name();
					}
				}

				// Convert WooCommerce dimensions to millimeters when provided.
				$dim_unit = get_option( 'woocommerce_dimension_unit', 'cm' );
				$factor   = 'mm' === $dim_unit ? 1.0 : ( 'cm' === $dim_unit ? 10.0 : ( 'in' === $dim_unit ? 25.4 : ( 'm' === $dim_unit ? 1000.0 : 10.0 ) ) );

				$context['length_mm'] = is_numeric( $product->get_length() ) ? round( (float) $product->get_length() * $factor, 1 ) : 0.0;
				$context['width_mm']  = is_numeric( $product->get_width() ) ? round( (float) $product->get_width() * $factor, 1 ) : 0.0;
				$context['height_mm'] = is_numeric( $product->get_height() ) ? round( (float) $product->get_height() * $factor, 1 ) : 0.0;
			}
		}

		return $context;
	}

	/**
	 * Produce a structured suggestion for a product context in the requested language.
	 *
	 * Order of sources: the WordPress AI Client (WordPress 7.0+, provider configured by
	 * the site owner), then the merchant's own OpenAI-compatible endpoint when one is
	 * configured, then the built-in multilingual engraving advisor. If an AI call fails,
	 * returns ai_paused=true with the spec banner and the local fallback suggestion.
	 *
	 * @param array<string, mixed> $context Collected product metadata.
	 * @param string               $lang    Two-letter language code.
	 * @return array<string, mixed>
	 */
	public static function suggest_for_context( $context, $lang = '' ) {
		$resolved_lang = SLAI_I18n::resolve_language( $lang );
		$endpoint      = trim( (string) get_option( 'slai_ai_endpoint', '' ) );
		$api_key       = trim( (string) get_option( 'slai_ai_api_key', '' ) );

		$ai_paused     = false;
		$paused_banner = '';
		$source        = 'built_in_advisor';

		$external = null;
		if ( self::wp_ai_client_available() ) {
			$external = self::call_wp_ai_client( $context, $resolved_lang );
			$source   = 'wp_ai_client';
		}
		// Optional direct call when merchant configured an endpoint + API key.
		if ( ( null === $external || is_wp_error( $external ) ) && '' !== $endpoint && '' !== $api_key ) {
			$external = self::call_external_llm( $endpoint, $api_key, $context, $resolved_lang );
			$source   = 'external_ai';
		}

		if ( null !== $external ) {
			if ( ! is_wp_error( $external ) ) {
				$external['source']        = $source;
				$external['ai_paused']     = false;
				$external['paused_banner'] = '';
				$external['saved']         = false;
				self::record_suggestion_log( $context, $external );
				return $external;
			}
			// External AI failed: show paused banner, keep flow alive with the local advisor.
			$ai_paused     = true;
			$paused_banner = SLAI_I18n::t( 'ai_paused_banner', $resolved_lang );
		}

		// Built-in deterministic multilingual engraving classifier across the 4 presets.
		$suggestion                  = self::run_local_advisor( $context, $resolved_lang );
		$suggestion['source']        = 'built_in_advisor';
		$suggestion['ai_paused']     = $ai_paused;
		$suggestion['paused_banner'] = $paused_banner;
		$suggestion['saved']         = false;

		self::record_suggestion_log( $context, $suggestion );

		return $suggestion;
	}

	/**
	 * Built-in multilingual engraving product classifier (zero external cost, high accuracy).
	 *
	 * @param array<string, mixed> $context Product metadata.
	 * @param string               $lang    Target language code.
	 * @return array<string, mixed>
	 */
	public static function run_local_advisor( $context, $lang ) {
		$haystack = implode(
			' ',
			array(
				(string) $context['title'],
				(string) $context['description'],
				implode( ' ', (array) $context['categories'] ),
				implode( ' ', (array) $context['tags'] ),
				implode( ' ', (array) $context['attributes'] ),
			)
		);
		$haystack = function_exists( 'mb_strtolower' ) ? mb_strtolower( $haystack ) : strtolower( $haystack );

		$keyword_rules = array(
			'wood_board' => array(
				'cutting board' => 6,
				'chopping board' => 6,
				'cheese board' => 5,
				'charcuterie' => 5,
				'serving board' => 5,
				'wood board' => 6,
				'bamboo board' => 5,
				'planche à découper' => 6,
				'planche en bois' => 5,
				'schneidebrett' => 6,
				'tabla de cortar' => 6,
				'tagliere' => 6,
				'tábua de corte' => 6,
				'لوح تقطيع' => 6,
				'קרש חיתוך' => 6,
				'thớt' => 6,
				'board' => 2,
				'kitchen' => 1,
			),
			'tumbler'    => array(
				'tumbler' => 6,
				'drinkware' => 6,
				'travel mug' => 5,
				'insulated cup' => 5,
				'water bottle' => 5,
				'stainless flask' => 5,
				'thermos' => 5,
				'mug' => 4,
				'cup' => 3,
				'bottle' => 4,
				'flask' => 4,
				'gobelet' => 6,
				'gourde' => 5,
				'trinkbecher' => 6,
				'vaso térmico' => 6,
				'bicchiere termico' => 6,
				'copo térmico' => 6,
				'كوب حراري' => 6,
				'כוס תרמית' => 6,
				'cốc' => 5,
				'bình giữ nhiệt' => 6,
			),
			'pendant'    => array(
				'pendant' => 6,
				'necklace' => 6,
				'locket' => 6,
				'jewellery' => 5,
				'jewelry' => 5,
				'charm' => 5,
				'medallion' => 5,
				'bracelet' => 4,
				'dog tag' => 4,
				'pet tag' => 4,
				'keychain' => 4,
				'pendentif' => 6,
				'bijou' => 5,
				'anhänger' => 6,
				'colgante' => 6,
				'ciondolo' => 6,
				'pingente' => 6,
				'قلادة' => 6,
				'תליון' => 6,
				'mặt dây' => 6,
			),
			'wood_sign'  => array(
				'wood sign' => 6,
				'wooden sign' => 6,
				'plaque' => 6,
				'wall sign' => 5,
				'door sign' => 5,
				'nameplate' => 5,
				'house sign' => 5,
				'welcome sign' => 5,
				'wall art' => 4,
				'sign' => 4,
				'panneau en bois' => 6,
				'enseigne' => 5,
				'holzschild' => 6,
				'letrero' => 6,
				'insegna' => 6,
				'placa de madeira' => 6,
				'لافتة خشبية' => 6,
				'שלט עץ' => 6,
				'biển gỗ' => 6,
				'bảng gỗ' => 6,
			),
		);

		$scores = array(
			'wood_board' => 0,
			'tumbler'    => 0,
			'pendant'    => 0,
			'wood_sign'  => 0,
		);

		foreach ( $keyword_rules as $preset_key => $keywords ) {
			foreach ( $keywords as $term => $weight ) {
				if ( false !== strpos( $haystack, $term ) ) {
					$scores[ $preset_key ] += $weight;
				}
			}
		}

		// Use WooCommerce physical dimensions as tie-breaker / boost.
		$max_dim = max( (float) $context['length_mm'], (float) $context['width_mm'], (float) $context['height_mm'] );
		if ( $max_dim > 0 && $max_dim <= 60.0 ) {
			$scores['pendant'] += 3;
		} elseif ( $max_dim >= 260.0 ) {
			$scores['wood_sign'] += 1;
		}

		arsort( $scores );
		$best_preset_key = (string) array_key_first( $scores );
		$best_score      = (int) $scores[ $best_preset_key ];
		if ( $best_score <= 0 ) {
			$best_preset_key = 'wood_board';
		}

		$preset   = SLAI_Presets::get_preset( $best_preset_key );
		$material = self::detect_material( $haystack, $preset['default_material'] );

		// Adapt engraving zone mm to WooCommerce product dimensions when plausible.
		$zone_w = (float) $preset['zone_width_mm'];
		$zone_h = (float) $preset['zone_height_mm'];
		$margin = (float) $preset['margin_mm'];

		if ( $context['length_mm'] >= 15.0 && $context['width_mm'] >= 15.0 ) {
			$zone_w = round( max( 14.0, min( 600.0, (float) $context['length_mm'] * 0.72 ) ), 1 );
			$zone_h = round( max( 14.0, min( 600.0, (float) $context['width_mm'] * 0.72 ) ), 1 );
			$margin = round( max( 2.0, min( 20.0, min( $zone_w, $zone_h ) * 0.08 ) ), 1 );
		}

		$fonts = SLAI_Presets::get_fonts();
		$font  = $fonts[ $preset['default_font'] ];

		$preset_label   = SLAI_I18n::t( $preset['label_key'], $lang );
		$material_label = SLAI_I18n::t( 'material_' . $material, $lang );

		$confidence = $best_score >= 6 ? 'high' : ( $best_score >= 3 ? 'medium' : 'low' );

		return array(
			'preset'         => $preset['id'],
			'preset_label'   => $preset_label,
			'material'       => $material,
			'material_label' => $material_label,
			'zone_width_mm'  => $zone_w,
			'zone_height_mm' => $zone_h,
			'margin_mm'      => $margin,
			'font'           => $font['id'],
			'font_label'     => $font['label'],
			'mode'           => $preset['mode'],
			'confidence'     => $confidence,
			'locale'         => $lang,
			'rationales'     => array(
				'preset'   => SLAI_I18n::t( 'ai_reason_preset', $lang, array( 'preset' => $preset_label ) ),
				'zone'     => SLAI_I18n::t(
					'ai_reason_zone',
					$lang,
					array(
						'w' => $zone_w,
						'h' => $zone_h,
						'm' => $margin,
					)
				),
				'font'     => SLAI_I18n::t(
					'ai_reason_font',
					$lang,
					array(
						'font' => $font['label'],
						'min'  => $preset['min_text_height_mm'],
					)
				),
				'material' => SLAI_I18n::t( 'ai_reason_material', $lang, array( 'material' => $material_label ) ),
			),
		);
	}

	/**
	 * Detect engraving material from product keywords with preset default fallback.
	 *
	 * @param string $haystack Lowercase product text.
	 * @param string $fallback Preset default material.
	 * @return string
	 */
	private static function detect_material( $haystack, $fallback ) {
		$map = array(
			'glass'   => array( 'glass', 'crystal', 'verre', 'glas', 'vidrio', 'vetro', 'زجاج', 'זכוכית', 'thủy tinh' ),
			'leather' => array( 'leather', 'cuir', 'leder', 'cuero', 'pelle', 'couro', 'جلد', 'עור', 'da thật' ),
			'metal'   => array( 'steel', 'stainless', 'brass', 'gold', 'silver', 'aluminum', 'titanium', 'metal', 'métal', 'metall', 'معدن', 'מתכת', 'inox' ),
			'wood'    => array( 'wood', 'walnut', 'oak', 'maple', 'bamboo', 'acacia', 'pine', 'olivewood', 'bois', 'holz', 'madera', 'legno', 'madeira', 'خشب', 'עץ', 'gỗ' ),
		);

		foreach ( $map as $material => $terms ) {
			foreach ( $terms as $term ) {
				if ( false !== strpos( $haystack, $term ) ) {
					return $material;
				}
			}
		}

		return $fallback;
	}

	/**
	 * Optional call to an OpenAI-compatible chat completions endpoint.
	 *
	 * @param string               $endpoint Full API URL.
	 * @param string               $api_key  Bearer token.
	 * @param array<string, mixed> $context  Product metadata.
	 * @param string               $lang     Target language code.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function call_external_llm( $endpoint, $api_key, $context, $lang ) {
		$prompt = self::build_ai_prompt( $context, $lang );

		$response = wp_safe_remote_post(
			esc_url_raw( $endpoint ),
			array(
				'timeout' => 12,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $api_key,
				),
				'body'    => wp_json_encode(
					array(
						'model'    => sanitize_text_field( (string) get_option( 'slai_ai_model', 'gpt-4o-mini' ) ),
						'messages' => array(
							array(
								'role'    => 'system',
								'content' => self::AI_SYSTEM_INSTRUCTION,
							),
							array(
								'role'    => 'user',
								'content' => $prompt,
							),
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'slai_ai_http_error', 'External AI service returned HTTP ' . $code );
		}

		$body    = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$content = isset( $body['choices'][0]['message']['content'] ) ? (string) $body['choices'][0]['message']['content'] : '';

		return self::parse_ai_suggestion( $content, $lang );
	}

	/**
	 * Whether the WordPress AI Client (WordPress 7.0+) can generate text on this site.
	 *
	 * @return bool
	 */
	private static function wp_ai_client_available() {
		if ( ! function_exists( 'wp_ai_client_prompt' ) || ! function_exists( 'wp_supports_ai' ) || ! wp_supports_ai() ) {
			return false;
		}
		try {
			return (bool) wp_ai_client_prompt( 'ping' )->is_supported_for_text_generation();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Ask the WordPress AI Client (site-level provider) for an engraving suggestion.
	 *
	 * @param array<string, mixed> $context Product metadata.
	 * @param string               $lang    Target language code.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function call_wp_ai_client( $context, $lang ) {
		try {
			$text = wp_ai_client_prompt( self::build_ai_prompt( $context, $lang ) )
				->using_system_instruction( self::AI_SYSTEM_INSTRUCTION )
				->using_temperature( 0.2 )
				->as_json_response()
				->generate_text();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'slai_ai_client_error', $e->getMessage() );
		}

		if ( is_wp_error( $text ) ) {
			return $text;
		}

		return self::parse_ai_suggestion( (string) $text, $lang );
	}

	/**
	 * Build the user prompt sent to an AI provider.
	 *
	 * @param array<string, mixed> $context Product metadata.
	 * @param string               $lang    Target language code.
	 * @return string
	 */
	private static function build_ai_prompt( $context, $lang ) {
		return sprintf(
			'Choose the best engraving preset from [wood_board, tumbler, pendant, wood_sign] and material from [wood, metal, glass, leather] for this product. Respond ONLY as JSON with keys: preset, material, zone_width_mm, zone_height_mm, margin_mm, rationale_preset, rationale_zone, rationale_font, rationale_material. Write rationales in language "%s". Product: %s | %s',
			$lang,
			$context['title'],
			$context['description']
		);
	}

	/**
	 * Validate and normalize a JSON suggestion returned by an AI provider.
	 *
	 * @param string $content Raw model output (JSON, optionally wrapped in a code fence).
	 * @param string $lang    Target language code.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function parse_ai_suggestion( $content, $lang ) {
		$content = trim( preg_replace( '/^```(?:json)?\s*|\s*```$/', '', trim( $content ) ) );
		$parsed  = json_decode( $content, true );

		if ( ! is_array( $parsed ) || empty( $parsed['preset'] ) || ! SLAI_Presets::is_valid_preset( $parsed['preset'] ) ) {
			return new WP_Error( 'slai_ai_invalid_response', 'Invalid JSON from external AI endpoint.' );
		}

		$preset         = SLAI_Presets::get_preset( $parsed['preset'] );
		$materials      = SLAI_Presets::get_materials();
		$material       = isset( $parsed['material'] ) && isset( $materials[ sanitize_key( $parsed['material'] ) ] ) ? sanitize_key( $parsed['material'] ) : $preset['default_material'];
		$zone_w         = isset( $parsed['zone_width_mm'] ) ? max( 10.0, min( 600.0, round( (float) $parsed['zone_width_mm'], 1 ) ) ) : (float) $preset['zone_width_mm'];
		$zone_h         = isset( $parsed['zone_height_mm'] ) ? max( 10.0, min( 600.0, round( (float) $parsed['zone_height_mm'], 1 ) ) ) : (float) $preset['zone_height_mm'];
		$margin         = isset( $parsed['margin_mm'] ) ? max( 1.0, min( 30.0, round( (float) $parsed['margin_mm'], 1 ) ) ) : (float) $preset['margin_mm'];
		$fonts          = SLAI_Presets::get_fonts();
		$font           = $fonts[ $preset['default_font'] ];
		$preset_label   = SLAI_I18n::t( $preset['label_key'], $lang );
		$material_label = SLAI_I18n::t( 'material_' . $material, $lang );

		return array(
			'preset'         => $preset['id'],
			'preset_label'   => $preset_label,
			'material'       => $material,
			'material_label' => $material_label,
			'zone_width_mm'  => $zone_w,
			'zone_height_mm' => $zone_h,
			'margin_mm'      => $margin,
			'font'           => $font['id'],
			'font_label'     => $font['label'],
			'mode'           => $preset['mode'],
			'confidence'     => 'high',
			'locale'         => $lang,
			'rationales'     => array(
				'preset'   => ! empty( $parsed['rationale_preset'] ) ? sanitize_text_field( $parsed['rationale_preset'] ) : SLAI_I18n::t( 'ai_reason_preset', $lang, array( 'preset' => $preset_label ) ),
				'zone'     => ! empty( $parsed['rationale_zone'] ) ? sanitize_text_field( $parsed['rationale_zone'] ) : SLAI_I18n::t( 'ai_reason_zone', $lang, array( 'w' => $zone_w, 'h' => $zone_h, 'm' => $margin ) ),
				'font'     => ! empty( $parsed['rationale_font'] ) ? sanitize_text_field( $parsed['rationale_font'] ) : SLAI_I18n::t( 'ai_reason_font', $lang, array( 'font' => $font['label'], 'min' => $preset['min_text_height_mm'] ) ),
				'material' => ! empty( $parsed['rationale_material'] ) ? sanitize_text_field( $parsed['rationale_material'] ) : SLAI_I18n::t( 'ai_reason_material', $lang, array( 'material' => $material_label ) ),
			),
		);
	}

	/**
	 * Apply an approved engraving setup onto a WooCommerce product (or return shortcode if product_id=0).
	 *
	 * @param int                  $product_id WooCommerce product ID.
	 * @param array<string, mixed> $config     Engraving configuration.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function apply_to_product( $product_id, $config ) {
		$preset_key = isset( $config['preset'] ) && SLAI_Presets::is_valid_preset( $config['preset'] ) ? sanitize_key( $config['preset'] ) : 'wood_board';
		$preset     = SLAI_Presets::get_preset( $preset_key );
		$materials  = SLAI_Presets::get_materials();
		$modes      = array( 'simple', 'guided', 'full' );

		$material = isset( $config['material'] ) && isset( $materials[ sanitize_key( $config['material'] ) ] ) ? sanitize_key( $config['material'] ) : $preset['default_material'];
		$font     = SLAI_Presets::normalize_font_key( isset( $config['font'] ) ? $config['font'] : $preset['default_font'] );
		$mode     = isset( $config['mode'] ) && in_array( sanitize_key( $config['mode'] ), $modes, true ) ? sanitize_key( $config['mode'] ) : $preset['mode'];
		$zone_w   = isset( $config['zone_width_mm'] ) && (float) $config['zone_width_mm'] >= 10.0 ? round( (float) $config['zone_width_mm'], 1 ) : (float) $preset['zone_width_mm'];
		$zone_h   = isset( $config['zone_height_mm'] ) && (float) $config['zone_height_mm'] >= 10.0 ? round( (float) $config['zone_height_mm'], 1 ) : (float) $preset['zone_height_mm'];
		$margin   = isset( $config['margin_mm'] ) && (float) $config['margin_mm'] >= 1.0 ? round( (float) $config['margin_mm'], 1 ) : (float) $preset['margin_mm'];
		$pc_id    = isset( $config['printcart_product_id'] ) ? sanitize_text_field( (string) $config['printcart_product_id'] ) : '';

		$product_url = '';
		if ( $product_id > 0 ) {
			$post = get_post( $product_id );
			if ( ! $post || 'product' !== $post->post_type ) {
				return new WP_Error(
					'slai_invalid_product',
					__( 'Selected WooCommerce product was not found.', 'storelly-ai-engraving' )
				);
			}

			update_post_meta( $product_id, '_slai_enabled', 'yes' );
			update_post_meta( $product_id, '_slai_required', 'yes' );
			update_post_meta( $product_id, '_slai_preset', $preset_key );
			update_post_meta( $product_id, '_slai_material', $material );
			update_post_meta( $product_id, '_slai_font', $font );
			update_post_meta( $product_id, '_slai_mode', $mode );
			update_post_meta( $product_id, '_slai_zone_width_mm', $zone_w );
			update_post_meta( $product_id, '_slai_zone_height_mm', $zone_h );
			update_post_meta( $product_id, '_slai_zone_margin_mm', $margin );
			if ( '' !== $pc_id ) {
				update_post_meta( $product_id, '_slai_printcart_product_id', $pc_id );
			}

			$product_url = get_permalink( $product_id );
		}

		// Ensure storefront fields are enabled when merchant completes onboarding.
		update_option( 'slai_storefront_enabled', '1' );
		update_option( 'slai_setup_completed', '1' );

		$shortcode = sprintf(
			'[storelly_ai_engraving preset="%s" material="%s" mode="%s"%s]',
			esc_attr( $preset_key ),
			esc_attr( $material ),
			esc_attr( $mode ),
			'' !== $pc_id ? ' product_id="' . esc_attr( $pc_id ) . '"' : ''
		);

		return array(
			'saved'       => true,
			'product_id'  => $product_id,
			'product_url' => $product_url,
			'preset'      => $preset_key,
			'material'    => $material,
			'font'        => $font,
			'mode'        => $mode,
			'zone_mm'     => $zone_w . ' × ' . $zone_h . ' mm',
			'shortcode'   => $shortcode,
		);
	}

	/**
	 * Append a lightweight suggestion entry to the audit log (keeps latest 25 entries).
	 *
	 * @param array<string, mixed> $context    Product context.
	 * @param array<string, mixed> $suggestion Suggestion result.
	 */
	private static function record_suggestion_log( $context, $suggestion ) {
		$log = get_option( 'slai_ai_suggestion_log', array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		$log[] = array(
			'timestamp'  => gmdate( 'c' ),
			'product_id' => (int) $context['product_id'],
			'title'      => sanitize_text_field( (string) $context['title'] ),
			'preset'     => sanitize_key( (string) $suggestion['preset'] ),
			'source'     => sanitize_key( (string) $suggestion['source'] ),
			'locale'     => sanitize_key( (string) $suggestion['locale'] ),
		);

		if ( count( $log ) > 25 ) {
			$log = array_slice( $log, -25 );
		}

		update_option( 'slai_ai_suggestion_log', $log, false );
	}
}
