<?php
/**
 * Engraving presets, fonts, materials, JSON import/export, and physical-mm SVG builder.
 *
 * Implements the 4 engraving product presets from spec (F04, F05, F06, F10, F11):
 * - wood_board (Wood board / cutting board)
 * - tumbler    (Drinkware / tumbler)
 * - pendant    (Pendant / jewellery)
 * - wood_sign  (Wood sign / plaque)
 *
 * @package Storelly_AI_Engraving
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages engraving presets, typography styles, validation, and SVG artwork generation.
 */
final class SLAI_Presets {

	const SCHEMA_VERSION = '1.0';

	/**
	 * Built-in engraving fonts with explicit Single-line or Outline tags (F05).
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_fonts() {
		return array(
			'classic_single' => array(
				'id'          => 'classic_single',
				'label'       => 'Classic',
				'stroke_type' => 'single-line',
				'stack'       => 'Georgia, "Times New Roman", serif',
			),
			'modern_single'  => array(
				'id'          => 'modern_single',
				'label'       => 'Modern',
				'stroke_type' => 'single-line',
				'stack'       => '"Helvetica Neue", Arial, sans-serif',
			),
			'script_single'  => array(
				'id'          => 'script_single',
				'label'       => 'Signature',
				'stroke_type' => 'single-line',
				'stack'       => '"Brush Script MT", "Segoe Script", cursive',
			),
			'serif_outline'  => array(
				'id'          => 'serif_outline',
				'label'       => 'Heritage',
				'stroke_type' => 'outline',
				'stack'       => '"Palatino Linotype", Georgia, serif',
			),
			'sans_outline'   => array(
				'id'          => 'sans_outline',
				'label'       => 'Geometric',
				'stroke_type' => 'outline',
				'stack'       => 'Verdana, Tahoma, sans-serif',
			),
		);
	}

	/**
	 * Normalize legacy or custom font keys to a known font key.
	 *
	 * @param string $font_key Requested font key.
	 * @return string
	 */
	public static function normalize_font_key( $font_key ) {
		$legacy = array(
			'serif'  => 'classic_single',
			'sans'   => 'modern_single',
			'script' => 'script_single',
		);
		$key    = sanitize_key( (string) $font_key );
		if ( isset( $legacy[ $key ] ) ) {
			$key = $legacy[ $key ];
		}
		$fonts = self::get_fonts();
		return isset( $fonts[ $key ] ) ? $key : 'classic_single';
	}

	/**
	 * Supported engraving materials and preview palettes.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_materials() {
		return array(
			'wood'    => array(
				'id'      => 'wood',
				'surface' => '#d8b27a',
				'ink'     => '#4a2e16',
				'border'  => '#9e6f3a',
			),
			'metal'   => array(
				'id'      => 'metal',
				'surface' => '#333b42',
				'ink'     => '#e6ebef',
				'border'  => '#697580',
			),
			'glass'   => array(
				'id'      => 'glass',
				'surface' => '#dceef2',
				'ink'     => '#2d5368',
				'border'  => '#8eb5c3',
			),
			'leather' => array(
				'id'      => 'leather',
				'surface' => '#8f5d3e',
				'ink'     => '#f3e1c6',
				'border'  => '#643c24',
			),
		);
	}

	/**
	 * Default 4 engraving product presets per spec F06.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_default_presets() {
		return array(
			'wood_board' => array(
				'id'                 => 'wood_board',
				'label_key'          => 'preset_wood_board',
				'shape'              => 'board',
				'default_material'   => 'wood',
				'zone_width_mm'      => 180.0,
				'zone_height_mm'     => 110.0,
				'margin_mm'          => 10.0,
				'curved_surface'     => false,
				'default_font'       => 'classic_single',
				'fit_text'           => 'shrink',
				'mode'               => 'simple',
				'min_text_height_mm' => 3.0,
				'allowed_file_types' => array( 'svg' ),
				'fields'             => array(
					array(
						'id'          => 'line_1',
						'required'    => true,
						'max_chars'   => 32,
						'default'     => 'The Laurent Family',
						'weight'      => 1.0,
						'field_label' => array(
							'en' => 'Main title / Family name',
							'fr' => 'Titre principal / Nom de famille',
							'de' => 'Haupttitel / Familienname',
							'es' => 'Título principal / Apellido',
							'it' => 'Titolo principale / Cognome',
							'pt' => 'Título principal / Sobrenome',
							'ar' => 'العنوان الرئيسي / اسم العائلة',
							'he' => 'כותרת ראשית / שם משפחה',
						),
					),
					array(
						'id'          => 'line_2',
						'required'    => false,
						'max_chars'   => 36,
						'default'     => 'Est. 2026',
						'weight'      => 0.65,
						'field_label' => array(
							'en' => 'Subtitle / Date',
							'fr' => 'Sous-titre / Date',
							'de' => 'Untertitel / Datum',
							'es' => 'Subtítulo / Fecha',
							'it' => 'Sottotitolo / Data',
							'pt' => 'Subtítulo / Data',
							'ar' => 'العنوان الفرعي / التاريخ',
							'he' => 'כותרת משנה / תאריך',
						),
					),
					array(
						'id'          => 'line_3',
						'required'    => false,
						'max_chars'   => 40,
						'default'     => '',
						'weight'      => 0.55,
						'field_label' => array(
							'en' => 'Optional dedication',
							'fr' => 'Dédicace facultative',
							'de' => 'Optionale Widmung',
							'es' => 'Dedicatoria opcional',
							'it' => 'Dedica opzionale',
							'pt' => 'Dedicatória opcional',
							'ar' => 'إهداء اختياري',
							'he' => 'הקדשה אופציונלית',
						),
					),
				),
			),
			'tumbler'    => array(
				'id'                 => 'tumbler',
				'label_key'          => 'preset_tumbler',
				'shape'              => 'tumbler',
				'default_material'   => 'metal',
				'zone_width_mm'      => 75.0,
				'zone_height_mm'     => 110.0,
				'margin_mm'          => 6.0,
				'curved_surface'     => true,
				'default_font'       => 'modern_single',
				'fit_text'           => 'shrink',
				'mode'               => 'simple',
				'min_text_height_mm' => 2.5,
				'allowed_file_types' => array( 'svg' ),
				'fields'             => array(
					array(
						'id'          => 'line_1',
						'required'    => true,
						'max_chars'   => 20,
						'default'     => 'Elena',
						'weight'      => 1.0,
						'field_label' => array(
							'en' => 'Name or monogram',
							'fr' => 'Prénom ou monogramme',
							'de' => 'Name oder Monogramm',
							'es' => 'Nombre o monograma',
							'it' => 'Nome o monogramma',
							'pt' => 'Nome ou monograma',
							'ar' => 'الاسم أو الأحرف الأولى',
							'he' => 'שם או מונוגרמה',
						),
					),
					array(
						'id'          => 'line_2',
						'required'    => false,
						'max_chars'   => 24,
						'default'     => 'Daily Brew',
						'weight'      => 0.62,
						'field_label' => array(
							'en' => 'Subtitle or short quote',
							'fr' => 'Sous-titre ou courte citation',
							'de' => 'Untertitel oder kurzes Zitat',
							'es' => 'Subtítulo o frase corta',
							'it' => 'Sottotitolo o breve frase',
							'pt' => 'Subtítulo ou frase curta',
							'ar' => 'عنوان فرعي أو عبارة قصيرة',
							'he' => 'כותרת משנה או משפט קצר',
						),
					),
				),
			),
			'pendant'    => array(
				'id'                 => 'pendant',
				'label_key'          => 'preset_pendant',
				'shape'              => 'pendant',
				'default_material'   => 'metal',
				'zone_width_mm'      => 24.0,
				'zone_height_mm'     => 24.0,
				'margin_mm'          => 3.0,
				'curved_surface'     => false,
				'default_font'       => 'classic_single',
				'fit_text'           => 'shrink',
				'mode'               => 'simple',
				'min_text_height_mm' => 1.2,
				'allowed_file_types' => array( 'svg' ),
				'fields'             => array(
					array(
						'id'          => 'line_1',
						'required'    => true,
						'max_chars'   => 12,
						'default'     => 'A & M',
						'weight'      => 1.0,
						'field_label' => array(
							'en' => 'Initials or short name',
							'fr' => 'Initiales ou prénom court',
							'de' => 'Initialen oder kurzer Name',
							'es' => 'Iniciales o nombre corto',
							'it' => 'Iniziali o nome breve',
							'pt' => 'Iniciais ou nome curto',
							'ar' => 'الأحرف الأولى أو اسم قصير',
							'he' => 'ראשי תיבות או שם קצר',
						),
					),
					array(
						'id'          => 'line_2',
						'required'    => false,
						'max_chars'   => 14,
						'default'     => '21.11.2026',
						'weight'      => 0.65,
						'field_label' => array(
							'en' => 'Date or short inscription',
							'fr' => 'Date ou courte inscription',
							'de' => 'Datum oder kurze Gravur',
							'es' => 'Fecha o inscripción corta',
							'it' => 'Data o breve incisione',
							'pt' => 'Data ou inscrição curta',
							'ar' => 'التاريخ أو نقش قصير',
							'he' => 'תאריך או חריטה קצרה',
						),
					),
				),
			),
			'wood_sign'  => array(
				'id'                 => 'wood_sign',
				'label_key'          => 'preset_wood_sign',
				'shape'              => 'sign',
				'default_material'   => 'wood',
				'zone_width_mm'      => 300.0,
				'zone_height_mm'     => 140.0,
				'margin_mm'          => 14.0,
				'curved_surface'     => false,
				'default_font'       => 'classic_single',
				'fit_text'           => 'shrink',
				'mode'               => 'simple',
				'min_text_height_mm' => 4.0,
				'allowed_file_types' => array( 'svg' ),
				'fields'             => array(
					array(
						'id'          => 'line_1',
						'required'    => true,
						'max_chars'   => 36,
						'default'     => 'Welcome Home',
						'weight'      => 1.0,
						'field_label' => array(
							'en' => 'Sign headline',
							'fr' => 'Titre du panneau',
							'de' => 'Schild-Überschrift',
							'es' => 'Título del letrero',
							'it' => 'Intestazione insegna',
							'pt' => 'Título da placa',
							'ar' => 'عنوان اللافتة',
							'he' => 'כותרת השלט',
						),
					),
					array(
						'id'          => 'line_2',
						'required'    => false,
						'max_chars'   => 44,
						'default'     => 'Oak Ridge Workshop',
						'weight'      => 0.65,
						'field_label' => array(
							'en' => 'Subtitle / Place name',
							'fr' => 'Sous-titre / Nom du lieu',
							'de' => 'Untertitel / Ortsname',
							'es' => 'Subtítulo / Lugar',
							'it' => 'Sottotitolo / Luogo',
							'pt' => 'Subtítulo / Local',
							'ar' => 'عنوان فرعي / اسم المكان',
							'he' => 'כותרת משנה / שם מקום',
						),
					),
					array(
						'id'          => 'line_3',
						'required'    => false,
						'max_chars'   => 44,
						'default'     => 'Est. 2026',
						'weight'      => 0.52,
						'field_label' => array(
							'en' => 'Footer / Established line',
							'fr' => 'Pied de ligne / Année',
							'de' => 'Fußzeile / Gründungsjahr',
							'es' => 'Pie / Año de fundación',
							'it' => 'Riga inferiore / Anno',
							'pt' => 'Rodapé / Ano',
							'ar' => 'سطر سفلي / سنة التأسيس',
							'he' => 'שורה תחתונה / שנת הקמה',
						),
					),
				),
			),
		);
	}

	/**
	 * Return active presets (merging any validated JSON overrides stored in options).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_presets() {
		$defaults = self::get_default_presets();
		$custom   = get_option( 'slai_custom_presets', array() );

		if ( ! is_array( $custom ) || empty( $custom ) ) {
			return $defaults;
		}

		foreach ( $defaults as $key => $preset ) {
			if ( isset( $custom[ $key ] ) && is_array( $custom[ $key ] ) ) {
				$defaults[ $key ] = self::sanitize_preset_entry( $key, $custom[ $key ], $preset );
			}
		}

		return $defaults;
	}

	/**
	 * Retrieve a single preset by key, falling back to wood_board.
	 *
	 * @param string $preset_key Preset key.
	 * @return array<string, mixed>
	 */
	public static function get_preset( $preset_key ) {
		$presets = self::get_presets();
		$key     = sanitize_key( (string) $preset_key );
		return isset( $presets[ $key ] ) ? $presets[ $key ] : $presets['wood_board'];
	}

	/**
	 * Check whether a preset key is one of the 4 supported engraving presets.
	 *
	 * @param string $preset_key Preset key.
	 * @return bool
	 */
	public static function is_valid_preset( $preset_key ) {
		$presets = self::get_default_presets();
		return isset( $presets[ sanitize_key( (string) $preset_key ) ] );
	}

	/**
	 * Export presets as a versioned JSON string (F06 TC-F06-3).
	 *
	 * @return string
	 */
	public static function export_presets_json() {
		$payload = array(
			'schema_version' => self::SCHEMA_VERSION,
			'plugin_version' => SLAI_VERSION,
			'presets'        => self::get_presets(),
		);
		$encoded = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		return is_string( $encoded ) ? $encoded : '{}';
	}

	/**
	 * Validate and import presets from a versioned JSON string.
	 *
	 * @param string $json Raw JSON string.
	 * @return true|\WP_Error
	 */
	public static function import_presets_json( $json ) {
		$decoded = json_decode( (string) $json, true );
		if ( ! is_array( $decoded ) || empty( $decoded['presets'] ) || ! is_array( $decoded['presets'] ) ) {
			return new WP_Error(
				'slai_invalid_preset_json',
				__( 'Invalid preset JSON format. Provide a valid exported Storelly preset JSON file.', 'storelly-ai-engraving' )
			);
		}

		$defaults  = self::get_default_presets();
		$sanitized = array();

		foreach ( $defaults as $key => $base ) {
			if ( isset( $decoded['presets'][ $key ] ) && is_array( $decoded['presets'][ $key ] ) ) {
				$sanitized[ $key ] = self::sanitize_preset_entry( $key, $decoded['presets'][ $key ], $base );
			} else {
				$sanitized[ $key ] = $base;
			}
		}

		update_option( 'slai_custom_presets', $sanitized );
		return true;
	}

	/**
	 * Sanitize a single preset entry against its factory defaults.
	 *
	 * @param string               $key   Preset key.
	 * @param array<string, mixed> $input Candidate data.
	 * @param array<string, mixed> $base  Default preset definition.
	 * @return array<string, mixed>
	 */
	private static function sanitize_preset_entry( $key, $input, $base ) {
		$materials = self::get_materials();
		$modes     = array( 'simple', 'guided', 'full' );

		$zone_w = isset( $input['zone_width_mm'] ) ? (float) $input['zone_width_mm'] : (float) $base['zone_width_mm'];
		$zone_h = isset( $input['zone_height_mm'] ) ? (float) $input['zone_height_mm'] : (float) $base['zone_height_mm'];
		$margin = isset( $input['margin_mm'] ) ? (float) $input['margin_mm'] : (float) $base['margin_mm'];
		$min_h  = isset( $input['min_text_height_mm'] ) ? (float) $input['min_text_height_mm'] : (float) $base['min_text_height_mm'];

		$zone_w = max( 10.0, min( 1000.0, round( $zone_w, 2 ) ) );
		$zone_h = max( 10.0, min( 1000.0, round( $zone_h, 2 ) ) );
		$margin = max( 1.0, min( min( $zone_w, $zone_h ) * 0.35, round( $margin, 2 ) ) );
		$min_h  = max( 0.5, min( 50.0, round( $min_h, 2 ) ) );

		$mat  = isset( $input['default_material'] ) ? sanitize_key( (string) $input['default_material'] ) : $base['default_material'];
		$font = isset( $input['default_font'] ) ? self::normalize_font_key( (string) $input['default_font'] ) : $base['default_font'];
		$mode = isset( $input['mode'] ) ? sanitize_key( (string) $input['mode'] ) : $base['mode'];

		$fields = $base['fields'];
		if ( isset( $input['fields'] ) && is_array( $input['fields'] ) && count( $input['fields'] ) >= 1 && count( $input['fields'] ) <= 3 ) {
			$clean_fields = array();
			foreach ( array_values( $input['fields'] ) as $idx => $field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}
				$base_field = isset( $base['fields'][ $idx ] ) ? $base['fields'][ $idx ] : $base['fields'][0];
				$label_map  = $base_field['field_label'];
				if ( isset( $field['field_label'] ) && is_array( $field['field_label'] ) ) {
					foreach ( $field['field_label'] as $lang_code => $text ) {
						$lc = sanitize_key( (string) $lang_code );
						if ( SLAI_I18n::is_valid_language( $lc ) && is_string( $text ) && '' !== trim( $text ) ) {
							$label_map[ $lc ] = sanitize_text_field( $text );
						}
					}
				}
				$clean_fields[] = array(
					'id'          => 'line_' . ( $idx + 1 ),
					'required'    => 0 === $idx ? true : ! empty( $field['required'] ),
					'max_chars'   => max( 4, min( 80, isset( $field['max_chars'] ) ? absint( $field['max_chars'] ) : (int) $base_field['max_chars'] ) ),
					'default'     => isset( $field['default'] ) ? sanitize_text_field( (string) $field['default'] ) : (string) $base_field['default'],
					'weight'      => isset( $field['weight'] ) ? max( 0.3, min( 1.2, (float) $field['weight'] ) ) : (float) $base_field['weight'],
					'field_label' => $label_map,
				);
			}
			if ( ! empty( $clean_fields ) ) {
				$fields = $clean_fields;
			}
		}

		return array(
			'id'                 => $key,
			'label_key'          => $base['label_key'],
			'shape'              => $base['shape'],
			'default_material'   => isset( $materials[ $mat ] ) ? $mat : $base['default_material'],
			'zone_width_mm'      => $zone_w,
			'zone_height_mm'     => $zone_h,
			'margin_mm'          => $margin,
			'curved_surface'     => isset( $input['curved_surface'] ) ? (bool) $input['curved_surface'] : (bool) $base['curved_surface'],
			'default_font'       => $font,
			'fit_text'           => 'shrink',
			'mode'               => in_array( $mode, $modes, true ) ? $mode : $base['mode'],
			'min_text_height_mm' => $min_h,
			'allowed_file_types' => array( 'svg' ),
			'fields'             => $fields,
		);
	}

	/**
	 * Estimate engraved text layout (mm font sizes, positions, and F11 minimum height check).
	 *
	 * @param array<string, mixed> $params Normalized engraving parameters.
	 * @return array<string, mixed>
	 */
	public static function compute_layout( $params ) {
		$preset = self::get_preset( isset( $params['preset'] ) ? $params['preset'] : 'wood_board' );
		$zone_w = isset( $params['zone_width_mm'] ) && (float) $params['zone_width_mm'] > 0 ? (float) $params['zone_width_mm'] : (float) $preset['zone_width_mm'];
		$zone_h = isset( $params['zone_height_mm'] ) && (float) $params['zone_height_mm'] > 0 ? (float) $params['zone_height_mm'] : (float) $preset['zone_height_mm'];
		$margin = isset( $params['margin_mm'] ) && (float) $params['margin_mm'] > 0 ? (float) $params['margin_mm'] : (float) $preset['margin_mm'];

		$margin  = min( $margin, min( $zone_w, $zone_h ) * 0.35 );
		$inner_w = max( 4.0, $zone_w - ( 2.0 * $margin ) );
		$inner_h = max( 4.0, $zone_h - ( 2.0 * $margin ) );

		// Pendant circular safe zone narrows usable horizontal chord slightly.
		if ( 'pendant' === $preset['shape'] ) {
			$inner_w *= 0.84;
			$inner_h *= 0.84;
		}

		$raw_lines = isset( $params['lines'] ) && is_array( $params['lines'] ) ? $params['lines'] : array();
		$active    = array();

		foreach ( $preset['fields'] as $idx => $field ) {
			$text = isset( $raw_lines[ $idx ] ) ? trim( sanitize_text_field( (string) $raw_lines[ $idx ] ) ) : '';
			if ( '' === $text ) {
				continue;
			}
			$max_chars = (int) $field['max_chars'];
			if ( function_exists( 'mb_substr' ) ) {
				$text = mb_substr( $text, 0, $max_chars );
			} else {
				$text = substr( $text, 0, $max_chars );
			}
			$active[] = array(
				'index'  => $idx,
				'text'   => $text,
				'weight' => (float) $field['weight'],
			);
		}

		$line_count = count( $active );
		$base_size  = $line_count > 0 ? ( $inner_h / ( $line_count + 0.65 ) ) : ( $inner_h * 0.35 );
		$base_size  = min( $base_size, $zone_h * 0.28 );

		$computed_lines   = array();
		$min_actual_mm    = null;
		$shrunk           = false;
		$total_block_h    = 0.0;
		$line_gap_ratio   = 0.35;

		foreach ( $active as $entry ) {
			$target_size = $base_size * $entry['weight'];
			$char_len    = function_exists( 'mb_strlen' ) ? mb_strlen( $entry['text'] ) : strlen( $entry['text'] );
			$char_len    = max( 1, $char_len );

			// Conservative average glyph width ratio (0.62 em) so text always fits engraving zone.
			$width_fit_size = $inner_w / ( $char_len * 0.62 );
			$final_size     = min( $target_size, $width_fit_size );
			$final_size     = max( 0.5, round( $final_size, 2 ) );

			if ( $width_fit_size < $target_size * 0.96 ) {
				$shrunk = true;
			}

			// Cap height is roughly 0.72 of font em-size for typical engraving fonts.
			$cap_height_mm = round( $final_size * 0.72, 2 );
			if ( null === $min_actual_mm || $cap_height_mm < $min_actual_mm ) {
				$min_actual_mm = $cap_height_mm;
			}

			$computed_lines[] = array(
				'index'         => $entry['index'],
				'text'          => $entry['text'],
				'font_size_mm'  => $final_size,
				'cap_height_mm' => $cap_height_mm,
			);
			$total_block_h   += $final_size;
		}

		if ( $line_count > 1 ) {
			$total_block_h += ( $line_count - 1 ) * ( $base_size * $line_gap_ratio );
		}

		// Scale vertically if combined block exceeds inner_h.
		if ( $total_block_h > $inner_h && $total_block_h > 0 ) {
			$scale         = $inner_h / $total_block_h;
			$min_actual_mm = null;
			$shrunk        = true;
			foreach ( $computed_lines as &$line ) {
				$line['font_size_mm']  = max( 0.5, round( $line['font_size_mm'] * $scale, 2 ) );
				$line['cap_height_mm'] = round( $line['font_size_mm'] * 0.72, 2 );
				if ( null === $min_actual_mm || $line['cap_height_mm'] < $min_actual_mm ) {
					$min_actual_mm = $line['cap_height_mm'];
				}
			}
			unset( $line );
			$total_block_h = $inner_h;
		}

		// Compute vertical Y centers for each line inside viewBox 0..zone_h.
		$cursor_y = ( $zone_h - $total_block_h ) / 2.0;
		$gap      = $base_size * $line_gap_ratio;
		foreach ( $computed_lines as $i => &$line ) {
			$line['y_mm'] = round( $cursor_y + ( $line['font_size_mm'] * 0.5 ), 2 );
			$cursor_y    += $line['font_size_mm'] + ( $i < $line_count - 1 ? $gap : 0.0 );
		}
		unset( $line );

		$min_threshold      = (float) $preset['min_text_height_mm'];
		$min_height_warning = ( null !== $min_actual_mm && $min_actual_mm < $min_threshold );

		return array(
			'preset_id'          => $preset['id'],
			'shape'              => $preset['shape'],
			'zone_width_mm'      => round( $zone_w, 2 ),
			'zone_height_mm'     => round( $zone_h, 2 ),
			'margin_mm'          => round( $margin, 2 ),
			'min_text_height_mm' => $min_threshold,
			'actual_min_mm'      => null !== $min_actual_mm ? $min_actual_mm : 0.0,
			'min_height_warning' => $min_height_warning,
			'shrunk'             => $shrunk,
			'lines'              => $computed_lines,
		);
	}

	/**
	 * Build a clean, physical-mm SVG engraving file from validated parameters (F10).
	 *
	 * 1 SVG user unit = 1 mm so Inkscape / LightBurn open the file at exact mm size.
	 *
	 * @param array<string, mixed> $params Engraving payload.
	 * @return string Valid XML SVG markup.
	 */
	public static function build_engraving_svg( $params ) {
		$layout    = self::compute_layout( $params );
		$preset    = self::get_preset( $layout['preset_id'] );
		$fonts     = self::get_fonts();
		$materials = self::get_materials();

		$font_key = self::normalize_font_key( isset( $params['font'] ) ? $params['font'] : $preset['default_font'] );
		$font     = $fonts[ $font_key ];

		$material_key = isset( $params['material'] ) ? sanitize_key( (string) $params['material'] ) : $preset['default_material'];
		if ( ! isset( $materials[ $material_key ] ) ) {
			$material_key = $preset['default_material'];
		}
		$palette = $materials[ $material_key ];

		$w = $layout['zone_width_mm'];
		$h = $layout['zone_height_mm'];
		$m = $layout['margin_mm'];

		$order_ref = isset( $params['order_ref'] ) ? sanitize_text_field( (string) $params['order_ref'] ) : '';
		$sku       = isset( $params['sku'] ) ? sanitize_text_field( (string) $params['sku'] ) : '';
		$lang      = isset( $params['locale'] ) ? SLAI_I18n::resolve_language( (string) $params['locale'] ) : 'en';
		$dir       = SLAI_I18n::is_rtl( $lang ) ? 'rtl' : 'ltr';

		$line_texts = array();
		foreach ( $layout['lines'] as $l ) {
			$line_texts[] = $l['text'];
		}

		$desc_parts = array(
			'Preset: ' . $preset['id'],
			'Material: ' . $material_key,
			'Zone: ' . $w . 'x' . $h . ' mm (margin ' . $m . ' mm)',
			'Font: ' . $font['label'] . ' (' . $font['stroke_type'] . ')',
			'Text: ' . implode( ' | ', $line_texts ),
		);
		if ( '' !== $order_ref ) {
			$desc_parts[] = 'Order: ' . $order_ref;
		}
		if ( '' !== $sku ) {
			$desc_parts[] = 'SKU: ' . $sku;
		}

		$svg  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$svg .= sprintf(
			'<svg xmlns="http://www.w3.org/2000/svg" width="%1$smm" height="%2$smm" viewBox="0 0 %1$s %2$s" data-preset="%3$s" data-material="%4$s" data-zone-mm="%1$sx%2$s" data-font="%5$s" data-stroke-type="%6$s" data-order="%7$s" data-sku="%8$s">' . "\n",
			esc_attr( (string) $w ),
			esc_attr( (string) $h ),
			esc_attr( $preset['id'] ),
			esc_attr( $material_key ),
			esc_attr( $font_key ),
			esc_attr( $font['stroke_type'] ),
			esc_attr( $order_ref ),
			esc_attr( $sku )
		);
		$svg .= '  <title>' . esc_html( 'Storelly Engraving — ' . $preset['id'] ) . "</title>\n";
		$svg .= '  <desc>' . esc_html( implode( '; ', $desc_parts ) ) . "</desc>\n";

		// Surface and safe-margin engraving guide layer.
		$svg .= '  <g id="engraving-zone">' . "\n";
		if ( 'pendant' === $preset['shape'] ) {
			$cx = round( $w / 2.0, 2 );
			$cy = round( $h / 2.0, 2 );
			$r  = round( ( min( $w, $h ) / 2.0 ) - 0.5, 2 );
			$sr = max( 2.0, round( $r - $m, 2 ) );
			$svg .= sprintf(
				'    <circle cx="%1$s" cy="%2$s" r="%3$s" fill="%4$s" stroke="%5$s" stroke-width="0.4" />' . "\n",
				esc_attr( (string) $cx ),
				esc_attr( (string) $cy ),
				esc_attr( (string) $r ),
				esc_attr( $palette['surface'] ),
				esc_attr( $palette['border'] )
			);
			$svg .= sprintf(
				'    <circle cx="%1$s" cy="%2$s" r="%3$s" fill="none" stroke="%4$s" stroke-width="0.3" stroke-dasharray="1.2 1.2" />' . "\n",
				esc_attr( (string) $cx ),
				esc_attr( (string) $cy ),
				esc_attr( (string) $sr ),
				esc_attr( $palette['border'] )
			);
		} else {
			$rx     = 'board' === $preset['shape'] ? round( min( $w, $h ) * 0.08, 2 ) : ( 'tumbler' === $preset['shape'] ? 3 : 2 );
			$safe_w = round( max( 2.0, $w - ( 2.0 * $m ) ), 2 );
			$safe_h = round( max( 2.0, $h - ( 2.0 * $m ) ), 2 );
			$svg   .= sprintf(
				'    <rect x="0.5" y="0.5" width="%1$s" height="%2$s" rx="%3$s" fill="%4$s" stroke="%5$s" stroke-width="0.5" />' . "\n",
				esc_attr( (string) round( $w - 1.0, 2 ) ),
				esc_attr( (string) round( $h - 1.0, 2 ) ),
				esc_attr( (string) $rx ),
				esc_attr( $palette['surface'] ),
				esc_attr( $palette['border'] )
			);
			$svg   .= sprintf(
				'    <rect x="%1$s" y="%1$s" width="%2$s" height="%3$s" rx="%4$s" fill="none" stroke="%5$s" stroke-width="0.35" stroke-dasharray="2 1.5" />' . "\n",
				esc_attr( (string) $m ),
				esc_attr( (string) $safe_w ),
				esc_attr( (string) $safe_h ),
				esc_attr( (string) max( 1.0, round( $rx * 0.6, 2 ) ) ),
				esc_attr( $palette['border'] )
			);
		}
		$svg .= "  </g>\n";

		// Engraved vector text layer.
		$svg .= '  <g id="engraving-text" direction="' . esc_attr( $dir ) . '">' . "\n";
		$cx   = round( $w / 2.0, 2 );
		foreach ( $layout['lines'] as $line ) {
			$fill_attr   = 'outline' === $font['stroke_type'] ? 'none' : $palette['ink'];
			$stroke_attr = 'outline' === $font['stroke_type'] ? $palette['ink'] : 'none';
			$stroke_w    = 'outline' === $font['stroke_type'] ? '0.25' : '0';

			$svg .= sprintf(
				'    <text x="%1$s" y="%2$s" text-anchor="middle" dominant-baseline="central" font-family="%3$s" font-size="%4$s" fill="%5$s" stroke="%6$s" stroke-width="%7$s" unicode-bidi="plaintext">%8$s</text>' . "\n",
				esc_attr( (string) $cx ),
				esc_attr( (string) $line['y_mm'] ),
				esc_attr( $font['stack'] ),
				esc_attr( (string) $line['font_size_mm'] ),
				esc_attr( $fill_attr ),
				esc_attr( $stroke_attr ),
				esc_attr( $stroke_w ),
				esc_html( $line['text'] )
			);
		}
		$svg .= "  </g>\n";
		$svg .= "</svg>\n";

		return $svg;
	}

	/**
	 * Strict SVG allowlist for wp_kses sanitization on output/download.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function get_allowed_svg_tags() {
		return array(
			'svg'    => array(
				'xmlns'            => true,
				'width'            => true,
				'height'           => true,
				'viewbox'          => true,
				'role'             => true,
				'aria-label'       => true,
				'class'            => true,
				'data-preset'      => true,
				'data-material'    => true,
				'data-zone-mm'     => true,
				'data-font'        => true,
				'data-stroke-type' => true,
				'data-order'       => true,
				'data-sku'         => true,
			),
			'title'  => array(),
			'desc'   => array(),
			'g'      => array(
				'id'        => true,
				'class'     => true,
				'direction' => true,
				'transform' => true,
			),
			'rect'   => array(
				'x'                => true,
				'y'                => true,
				'width'            => true,
				'height'           => true,
				'rx'               => true,
				'ry'               => true,
				'fill'             => true,
				'stroke'           => true,
				'stroke-width'     => true,
				'stroke-dasharray' => true,
				'class'            => true,
			),
			'circle' => array(
				'cx'               => true,
				'cy'               => true,
				'r'                => true,
				'fill'             => true,
				'stroke'           => true,
				'stroke-width'     => true,
				'stroke-dasharray' => true,
				'class'            => true,
			),
			'path'   => array(
				'd'                => true,
				'fill'             => true,
				'stroke'           => true,
				'stroke-width'     => true,
				'stroke-dasharray' => true,
				'class'            => true,
			),
			'text'   => array(
				'x'                 => true,
				'y'                 => true,
				'text-anchor'       => true,
				'dominant-baseline' => true,
				'font-family'       => true,
				'font-size'         => true,
				'fill'              => true,
				'stroke'            => true,
				'stroke-width'      => true,
				'unicode-bidi'      => true,
				'direction'         => true,
				'class'             => true,
			),
		);
	}
}
