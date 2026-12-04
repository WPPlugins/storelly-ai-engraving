<?php
/**
 * Internationalization and RTL helper for Storelly AI Engraving.
 *
 * Provides 8 target languages (en, fr, de, es, it, pt, ar, he) with automatic
 * RTL detection (ar, he), zero raw-key fallback, and localized strings for
 * storefront, preset labels, and AI setup guidance.
 *
 * @package Storelly_AI_Engraving
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles locale resolution, RTL flags, and multilingual catalogs.
 */
final class SLAI_I18n {

	/**
	 * Supported language metadata.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_supported_languages() {
		return array(
			'en' => array(
				'label'             => 'English',
				'native'            => 'English',
				'rtl'               => false,
				'translation_state' => 'source',
				'published'         => true,
			),
			'fr' => array(
				'label'             => 'French',
				'native'            => 'Français',
				'rtl'               => false,
				'translation_state' => 'reviewed_storefront',
				'published'         => true,
			),
			'de' => array(
				'label'             => 'German',
				'native'            => 'Deutsch',
				'rtl'               => false,
				'translation_state' => 'ai_draft',
				'published'         => false,
			),
			'es' => array(
				'label'             => 'Spanish',
				'native'            => 'Español',
				'rtl'               => false,
				'translation_state' => 'ai_draft',
				'published'         => false,
			),
			'it' => array(
				'label'             => 'Italian',
				'native'            => 'Italiano',
				'rtl'               => false,
				'translation_state' => 'ai_draft',
				'published'         => false,
			),
			'pt' => array(
				'label'             => 'Portuguese',
				'native'            => 'Português',
				'rtl'               => false,
				'translation_state' => 'ai_draft',
				'published'         => false,
			),
			'ar' => array(
				'label'             => 'Arabic',
				'native'            => 'العربية',
				'rtl'               => true,
				'translation_state' => 'ai_draft',
				'published'         => false,
			),
			'he' => array(
				'label'             => 'Hebrew',
				'native'            => 'עברית',
				'rtl'               => true,
				'translation_state' => 'ai_draft',
				'published'         => false,
			),
		);
	}

	/**
	 * Check whether a language code is valid (excluding 'auto').
	 *
	 * @param string $lang Language code.
	 * @return bool
	 */
	public static function is_valid_language( $lang ) {
		$languages = self::get_supported_languages();
		return isset( $languages[ $lang ] );
	}

	/**
	 * Validate a locale setting value ('auto' or a supported language code).
	 *
	 * @param string $locale Requested locale setting.
	 * @return bool
	 */
	public static function is_valid_locale_setting( $locale ) {
		return 'auto' === $locale || self::is_valid_language( $locale );
	}

	/**
	 * Resolve the active two-letter language code.
	 *
	 * @param string $override Optional explicit override (e.g. shortcode attribute).
	 * @return string Supported two-letter language code, falling back to 'en'.
	 */
	public static function resolve_language( $override = '' ) {
		$candidate = is_string( $override ) ? strtolower( trim( $override ) ) : '';

		if ( '' === $candidate || 'auto' === $candidate ) {
			$setting = get_option( 'slai_storefront_locale', 'auto' );
			if ( is_string( $setting ) && 'auto' !== $setting && self::is_valid_language( $setting ) ) {
				return $setting;
			}
			$wp_locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
			$candidate = strtolower( substr( (string) $wp_locale, 0, 2 ) );
		} else {
			$candidate = strtolower( substr( $candidate, 0, 2 ) );
		}

		return self::is_valid_language( $candidate ) ? $candidate : 'en';
	}

	/**
	 * Return true if the resolved language uses right-to-left script.
	 *
	 * @param string $lang Optional language code.
	 * @return bool
	 */
	public static function is_rtl( $lang = '' ) {
		$resolved  = '' !== $lang ? self::resolve_language( $lang ) : self::resolve_language();
		$languages = self::get_supported_languages();
		if ( isset( $languages[ $resolved ]['rtl'] ) ) {
			return (bool) $languages[ $resolved ]['rtl'];
		}
		return function_exists( 'is_rtl' ) && is_rtl();
	}

	/**
	 * Resolve a multilingual fieldLabel map ({ en: '...', fr: '...', ... })
	 * with guaranteed fallback to English.
	 *
	 * @param array<string, string>|string $label_map Map of language code to label.
	 * @param string                       $lang      Target language code.
	 * @return string
	 */
	public static function resolve_label_map( $label_map, $lang = '' ) {
		if ( is_string( $label_map ) ) {
			return $label_map;
		}
		if ( ! is_array( $label_map ) || empty( $label_map ) ) {
			return '';
		}
		$resolved = '' !== $lang ? self::resolve_language( $lang ) : self::resolve_language();
		if ( ! empty( $label_map[ $resolved ] ) ) {
			return (string) $label_map[ $resolved ];
		}
		if ( ! empty( $label_map['en'] ) ) {
			return (string) $label_map['en'];
		}
		$first = reset( $label_map );
		return is_string( $first ) ? $first : '';
	}

	/**
	 * Fetch a localized string from the bundled catalog with fallback to English.
	 *
	 * @param string               $key          Translation key.
	 * @param string               $lang         Optional language code.
	 * @param array<string, mixed> $replacements Optional placeholder replacements ({name}).
	 * @return string
	 */
	public static function t( $key, $lang = '', $replacements = array() ) {
		$resolved = '' !== $lang ? self::resolve_language( $lang ) : self::resolve_language();
		$catalog  = self::get_catalog( $resolved );
		$fallback = self::get_catalog( 'en' );

		if ( isset( $catalog[ $key ] ) && '' !== $catalog[ $key ] ) {
			$text = $catalog[ $key ];
		} elseif ( isset( $fallback[ $key ] ) ) {
			$text = $fallback[ $key ];
		} else {
			$text = $key;
		}

		if ( ! empty( $replacements ) ) {
			foreach ( $replacements as $token => $value ) {
				$text = str_replace( '{' . $token . '}', (string) $value, $text );
			}
		}

		return $text;
	}

	/**
	 * Return all localized storefront strings for a language (merged onto English fallback).
	 *
	 * @param string $lang Optional language code.
	 * @return array<string, string>
	 */
	public static function get_storefront_strings( $lang = '' ) {
		$resolved = '' !== $lang ? self::resolve_language( $lang ) : self::resolve_language();
		return array_merge( self::get_catalog( 'en' ), self::get_catalog( $resolved ) );
	}

	/**
	 * Complete multilingual UI and AI rationale catalog.
	 *
	 * @param string $lang Language code.
	 * @return array<string, string>
	 */
	public static function get_catalog( $lang ) {
		$catalogs = array(
			'en' => array(
				'builder_title'            => 'Personalize your engraving',
				'preset_label'             => 'Product preset',
				'material_label'           => 'Material',
				'font_label'               => 'Engraving font',
				'preview_label'            => 'Live engraving preview',
				'preview_aria'             => 'Engraving preview',
				'zone_badge'               => 'Engraving zone: {w} × {h} mm',
				'curved_note'              => 'Curved surface: engraved flat in mm.',
				'single_line_tag'          => 'Single-line',
				'outline_tag'              => 'Outline',
				'chars_remaining'          => '{count} characters left',
				'required_tag'             => 'Required',
				'optional_tag'             => 'Optional',
				'shrunk_notice'            => 'Text automatically scaled to fit the engraving zone ({size} mm).',
				'min_height_warning'       => 'Warning: estimated text height ({actual} mm) is below the recommended minimum ({min} mm) for this preset. Shorten your text for clearer engraving.',
				'check_ok'                 => 'Engraving check passed ({actual} mm ≥ {min} mm minimum).',
				'required_error'           => 'Please enter text in the required engraving line before confirming.',
				'confirm_btn'              => 'Confirm engraving design',
				'confirmed_btn'            => 'Design confirmed ✓',
				'download_btn'             => 'Download SVG engraving file',
				'advanced_link'            => 'Advanced editing',
				'saving_status'            => 'Saving your engraving design…',
				'saved_status'             => 'Design saved! You can now add this product to your cart.',
				'saved_printcart_status'   => 'Design saved and synced to Printcart! You can now add this product to your cart.',
				'saved_fallback_status'    => 'Engraving SVG saved to your order. Printcart sync was unavailable, so your engraving text and SVG will stay attached to the order.',
				'confirm_before_cart'      => 'Please confirm your engraving design before adding this product to the cart.',
				'save_error'               => 'The engraving design could not be saved. Please try again.',
				'network_error'            => 'Could not reach the server. Check your connection and try again.',
				'printcart_token_missing'  => 'Printcart Store Unauth Token is not configured; using store SVG engraving storage.',
				'printcart_product_needed' => 'Printcart product ID is not set; using store SVG engraving storage.',
				'preview_disclaimer'       => 'Preview only. Confirm material, engraving zone dimensions (mm), and machine settings before production.',
				'empty_placeholder'        => 'Your engraving text',
				'mode_simple'              => 'Simple',
				'mode_guided'              => 'Guided',
				'mode_full'                => 'Full',
				'material_wood'            => 'Wood',
				'material_metal'           => 'Metal',
				'material_glass'           => 'Glass',
				'material_leather'         => 'Leather',
				'preset_wood_board'        => 'Wood board / cutting board',
				'preset_tumbler'           => 'Drinkware (tumbler)',
				'preset_pendant'           => 'Pendant / jewellery',
				'preset_wood_sign'         => 'Wood sign / plaque',
				'ai_paused_banner'         => 'AI is paused. You can still do this manually.',
				'ai_reason_preset'         => 'Matched "{preset}" from the product title, description, and engraving dimensions.',
				'ai_reason_zone'           => 'Recommended {w} × {h} mm engraving zone with {m} mm safe margin for balanced spacing.',
				'ai_reason_font'           => 'Selected "{font}" (Single-line) for clean, legible engraving at ≥ {min} mm height.',
				'ai_reason_material'       => 'Suggested "{material}" surface preview matching this item.',
			),
			'fr' => array(
				'builder_title'            => 'Personnalisez votre gravure',
				'preset_label'             => 'Modèle de produit',
				'material_label'           => 'Matériau',
				'font_label'               => 'Police de gravure',
				'preview_label'            => 'Aperçu de gravure en direct',
				'preview_aria'             => 'Aperçu de gravure',
				'zone_badge'               => 'Zone de gravure : {w} × {h} mm',
				'curved_note'              => 'Surface courbe : gravée à plat en mm.',
				'single_line_tag'          => 'Trait simple',
				'outline_tag'              => 'Contour',
				'chars_remaining'          => '{count} caractères restants',
				'required_tag'             => 'Obligatoire',
				'optional_tag'             => 'Facultatif',
				'shrunk_notice'            => 'Texte réduit automatiquement pour tenir dans la zone ({size} mm).',
				'min_height_warning'       => 'Attention : la hauteur estimée du texte ({actual} mm) est inférieure au minimum recommandé ({min} mm). Raccourcissez le texte pour une gravure nette.',
				'check_ok'                 => 'Vérification de gravure validée ({actual} mm ≥ {min} mm min.).',
				'required_error'           => 'Veuillez saisir le texte obligatoire avant de confirmer.',
				'confirm_btn'              => 'Confirmer la gravure',
				'confirmed_btn'            => 'Gravure confirmée ✓',
				'download_btn'             => 'Télécharger le fichier SVG',
				'advanced_link'            => 'Édition avancée',
				'saving_status'            => 'Enregistrement de votre gravure…',
				'saved_status'             => 'Gravure enregistrée ! Vous pouvez ajouter ce produit au panier.',
				'saved_printcart_status'   => 'Gravure enregistrée et synchronisée avec Printcart ! Ajoutez au panier.',
				'saved_fallback_status'    => 'Fichier SVG enregistré pour la commande (synchronisation Printcart indisponible).',
				'confirm_before_cart'      => 'Veuillez confirmer votre gravure avant d’ajouter ce produit au panier.',
				'save_error'               => 'Impossible d’enregistrer la gravure. Veuillez réessayer.',
				'network_error'            => 'Impossible de joindre le serveur. Vérifiez votre connexion.',
				'printcart_token_missing'  => 'Jeton Printcart non configuré ; stockage SVG local utilisé.',
				'printcart_product_needed' => 'ID produit Printcart absent ; stockage SVG local utilisé.',
				'preview_disclaimer'       => 'Aperçu uniquement. Vérifiez le matériau, les dimensions (mm) et les réglages avant gravure.',
				'empty_placeholder'        => 'Votre texte à graver',
				'mode_simple'              => 'Simple',
				'mode_guided'              => 'Guidé',
				'mode_full'                => 'Complet',
				'material_wood'            => 'Bois',
				'material_metal'           => 'Métal',
				'material_glass'           => 'Verre',
				'material_leather'         => 'Cuir',
				'preset_wood_board'        => 'Planche en bois / à découper',
				'preset_tumbler'           => 'Gobelet isotherme (tumbler)',
				'preset_pendant'           => 'Pendentif / bijou',
				'preset_wood_sign'         => 'Panneau / plaque en bois',
				'ai_paused_banner'         => 'L’IA est en pause. Vous pouvez continuer manuellement.',
				'ai_reason_preset'         => 'Modèle « {preset} » sélectionné d’après le titre et la description du produit.',
				'ai_reason_zone'           => 'Zone recommandée de {w} × {h} mm avec marge de sécurité de {m} mm.',
				'ai_reason_font'           => 'Police « {font} » (trait simple) choisie pour une gravure lisible ≥ {min} mm.',
				'ai_reason_material'       => 'Aperçu matériau « {material} » adapté à cet article.',
			),
			'de' => array(
				'builder_title'            => 'Gravur personalisieren',
				'preset_label'             => 'Produktvorlage',
				'material_label'           => 'Material',
				'font_label'               => 'Gravurschrift',
				'preview_label'            => 'Live-Gravurvorschau',
				'preview_aria'             => 'Gravurvorschau',
				'zone_badge'               => 'Gravurbereich: {w} × {h} mm',
				'curved_note'              => 'Gewölbte Fläche: flach in mm graviert.',
				'single_line_tag'          => 'Einlinig',
				'outline_tag'              => 'Kontur',
				'chars_remaining'          => 'Noch {count} Zeichen',
				'required_tag'             => 'Erforderlich',
				'optional_tag'             => 'Optional',
				'shrunk_notice'            => 'Text automatisch an den Gravurbereich angepasst ({size} mm).',
				'min_height_warning'       => 'Warnung: geschätzte Texthöhe ({actual} mm) liegt unter dem Minimum ({min} mm). Bitte Text kürzen.',
				'check_ok'                 => 'Gravurprüfung bestanden ({actual} mm ≥ {min} mm).',
				'required_error'           => 'Bitte geben Sie Text in die Pflichtzeile ein.',
				'confirm_btn'              => 'Gravur bestätigen',
				'confirmed_btn'            => 'Gravur bestätigt ✓',
				'download_btn'             => 'SVG-Gravurdatei herunterladen',
				'advanced_link'            => 'Erweiterte Bearbeitung',
				'saving_status'            => 'Gravur wird gespeichert…',
				'saved_status'             => 'Gravur gespeichert! Sie können das Produkt jetzt in den Warenkorb legen.',
				'saved_printcart_status'   => 'Gravur gespeichert und mit Printcart synchronisiert!',
				'saved_fallback_status'    => 'SVG-Gravurdatei lokal gespeichert (Printcart nicht erreichbar).',
				'confirm_before_cart'      => 'Bitte bestätigen Sie Ihre Gravur vor dem Hinzufügen zum Warenkorb.',
				'save_error'               => 'Gravur konnte nicht gespeichert werden. Bitte erneut versuchen.',
				'network_error'            => 'Server nicht erreichbar. Bitte Verbindung prüfen.',
				'preview_disclaimer'       => 'Nur Vorschau. Material und Maße (mm) vor der Fertigung prüfen.',
				'empty_placeholder'        => 'Ihr Gravurtext',
				'material_wood'            => 'Holz',
				'material_metal'           => 'Metall',
				'material_glass'           => 'Glas',
				'material_leather'         => 'Leder',
				'preset_wood_board'        => 'Holzbrett / Schneidebrett',
				'preset_tumbler'           => 'Trinkbecher (Tumbler)',
				'preset_pendant'           => 'Anhänger / Schmuck',
				'preset_wood_sign'         => 'Holzschild / Plakette',
				'ai_paused_banner'         => 'KI ist pausiert. Sie können dies manuell fortsetzen.',
				'ai_reason_preset'         => 'Vorlage „{preset}“ anhand von Produkttitel und Beschreibung gewählt.',
				'ai_reason_zone'           => 'Empfohlener Bereich {w} × {h} mm mit {m} mm Sicherheitsrand.',
				'ai_reason_font'           => 'Schrift „{font}“ (Einlinig) für klare Gravur ab {min} mm.',
				'ai_reason_material'       => 'Materialvorschau „{material}“ passend zum Produkt.',
			),
			'es' => array(
				'builder_title'            => 'Personaliza tu grabado',
				'preset_label'             => 'Preajuste de producto',
				'material_label'           => 'Material',
				'font_label'               => 'Fuente de grabado',
				'preview_label'            => 'Vista previa del grabado',
				'preview_aria'             => 'Vista previa del grabado',
				'zone_badge'               => 'Zona de grabado: {w} × {h} mm',
				'curved_note'              => 'Superficie curva: grabada en plano en mm.',
				'single_line_tag'          => 'Línea simple',
				'outline_tag'              => 'Contorno',
				'chars_remaining'          => 'Quedan {count} caracteres',
				'required_tag'             => 'Obligatorio',
				'optional_tag'             => 'Opcional',
				'shrunk_notice'            => 'Texto ajustado automáticamente a la zona ({size} mm).',
				'min_height_warning'       => 'Aviso: la altura estimada ({actual} mm) es menor que el mínimo recomendado ({min} mm). Acorta el texto.',
				'check_ok'                 => 'Revisión de grabado correcta ({actual} mm ≥ {min} mm).',
				'required_error'           => 'Introduce texto en la línea obligatoria antes de confirmar.',
				'confirm_btn'              => 'Confirmar diseño de grabado',
				'confirmed_btn'            => 'Diseño confirmado ✓',
				'download_btn'             => 'Descargar archivo SVG',
				'advanced_link'            => 'Edición avanzada',
				'saving_status'            => 'Guardando tu diseño de grabado…',
				'saved_status'             => '¡Diseño guardado! Ya puedes añadir el producto al carrito.',
				'saved_printcart_status'   => '¡Diseño guardado y sincronizado con Printcart!',
				'saved_fallback_status'    => 'Archivo SVG guardado en tu pedido (Printcart no disponible).',
				'confirm_before_cart'      => 'Confirma tu diseño de grabado antes de añadir al carrito.',
				'save_error'               => 'No se pudo guardar el diseño. Inténtalo de nuevo.',
				'network_error'            => 'No se pudo conectar con el servidor.',
				'preview_disclaimer'       => 'Solo vista previa. Confirma material y dimensiones (mm) antes de fabricar.',
				'empty_placeholder'        => 'Tu texto de grabado',
				'material_wood'            => 'Madera',
				'material_metal'           => 'Metal',
				'material_glass'           => 'Vidrio',
				'material_leather'         => 'Cuero',
				'preset_wood_board'        => 'Tabla de madera / de cortar',
				'preset_tumbler'           => 'Vaso térmico (tumbler)',
				'preset_pendant'           => 'Colgante / joyería',
				'preset_wood_sign'         => 'Letrero / placa de madera',
				'ai_paused_banner'         => 'La IA está en pausa. Puedes configurarlo manualmente.',
				'ai_reason_preset'         => 'Preajuste «{preset}» seleccionado según el título y la descripción.',
				'ai_reason_zone'           => 'Zona recomendada de {w} × {h} mm con margen seguro de {m} mm.',
				'ai_reason_font'           => 'Fuente «{font}» (línea simple) para grabado nítido ≥ {min} mm.',
				'ai_reason_material'       => 'Vista previa de material «{material}» acorde al producto.',
			),
			'it' => array(
				'builder_title'            => 'Personalizza la tua incisione',
				'preset_label'             => 'Preset prodotto',
				'material_label'           => 'Materiale',
				'font_label'               => 'Font per incisione',
				'preview_label'            => 'Anteprima incisione dal vivo',
				'preview_aria'             => 'Anteprima incisione',
				'zone_badge'               => 'Area di incisione: {w} × {h} mm',
				'curved_note'              => 'Superficie curva: incisa in piano in mm.',
				'single_line_tag'          => 'Linea singola',
				'outline_tag'              => 'Contorno',
				'chars_remaining'          => '{count} caratteri rimasti',
				'required_tag'             => 'Obbligatorio',
				'optional_tag'             => 'Opzionale',
				'shrunk_notice'            => 'Testo ridimensionato automaticamente per l’area ({size} mm).',
				'min_height_warning'       => 'Attenzione: altezza stimata ({actual} mm) sotto il minimo ({min} mm). Riduci il testo.',
				'check_ok'                 => 'Controllo incisione superato ({actual} mm ≥ {min} mm).',
				'required_error'           => 'Inserisci il testo nella riga obbligatoria prima di confermare.',
				'confirm_btn'              => 'Conferma incisione',
				'confirmed_btn'            => 'Incisione confermata ✓',
				'download_btn'             => 'Scarica file SVG',
				'advanced_link'            => 'Modifica avanzata',
				'saving_status'            => 'Salvataggio dell’incisione…',
				'saved_status'             => 'Incisione salvata! Ora puoi aggiungere il prodotto al carrello.',
				'saved_printcart_status'   => 'Incisione salvata e sincronizzata con Printcart!',
				'saved_fallback_status'    => 'File SVG salvato per l’ordine (Printcart non disponibile).',
				'confirm_before_cart'      => 'Conferma l’incisione prima di aggiungere al carrello.',
				'save_error'               => 'Impossibile salvare l’incisione. Riprova.',
				'network_error'            => 'Impossibile raggiungere il server.',
				'preview_disclaimer'       => 'Solo anteprima. Verifica materiale e dimensioni (mm) prima della produzione.',
				'empty_placeholder'        => 'Il tuo testo da incidere',
				'material_wood'            => 'Legno',
				'material_metal'           => 'Metallo',
				'material_glass'           => 'Vetro',
				'material_leather'         => 'Pelle',
				'preset_wood_board'        => 'Tagliere / tavola in legno',
				'preset_tumbler'           => 'Bicchiere termico (tumbler)',
				'preset_pendant'           => 'Ciondolo / gioiello',
				'preset_wood_sign'         => 'Insegna / targa in legno',
				'ai_paused_banner'         => 'L’IA è in pausa. Puoi continuare manualmente.',
				'ai_reason_preset'         => 'Preset «{preset}» abbinato da titolo e descrizione prodotto.',
				'ai_reason_zone'           => 'Area consigliata {w} × {h} mm con margine sicuro di {m} mm.',
				'ai_reason_font'           => 'Font «{font}» (linea singola) per leggibilità ≥ {min} mm.',
				'ai_reason_material'       => 'Anteprima materiale «{material}» adatta all’articolo.',
			),
			'pt' => array(
				'builder_title'            => 'Personalize sua gravação',
				'preset_label'             => 'Predefinição de produto',
				'material_label'           => 'Material',
				'font_label'               => 'Fonte de gravação',
				'preview_label'            => 'Pré-visualização ao vivo',
				'preview_aria'             => 'Pré-visualização da gravação',
				'zone_badge'               => 'Área de gravação: {w} × {h} mm',
				'curved_note'              => 'Superfície curva: gravada em plano em mm.',
				'single_line_tag'          => 'Linha única',
				'outline_tag'              => 'Contorno',
				'chars_remaining'          => '{count} caracteres restantes',
				'required_tag'             => 'Obrigatório',
				'optional_tag'             => 'Opcional',
				'shrunk_notice'            => 'Texto reduzido automaticamente para caber na área ({size} mm).',
				'min_height_warning'       => 'Aviso: altura estimada ({actual} mm) abaixo do mínimo recomendado ({min} mm). Encurte o texto.',
				'check_ok'                 => 'Verificação aprovada ({actual} mm ≥ {min} mm).',
				'required_error'           => 'Insira o texto na linha obrigatória antes de confirmar.',
				'confirm_btn'              => 'Confirmar gravação',
				'confirmed_btn'            => 'Gravação confirmada ✓',
				'download_btn'             => 'Baixar arquivo SVG',
				'advanced_link'            => 'Edição avançada',
				'saving_status'            => 'Salvando sua gravação…',
				'saved_status'             => 'Gravação salva! Agora você pode adicionar ao carrinho.',
				'saved_printcart_status'   => 'Gravação salva e sincronizada com a Printcart!',
				'saved_fallback_status'    => 'Arquivo SVG salvo no pedido (Printcart indisponível).',
				'confirm_before_cart'      => 'Confirme sua gravação antes de adicionar ao carrinho.',
				'save_error'               => 'Não foi possível salvar a gravação. Tente novamente.',
				'network_error'            => 'Não foi possível conectar ao servidor.',
				'preview_disclaimer'       => 'Apenas pré-visualização. Confirme material e medidas (mm) antes da produção.',
				'empty_placeholder'        => 'Seu texto de gravação',
				'material_wood'            => 'Madeira',
				'material_metal'           => 'Metal',
				'material_glass'           => 'Vidro',
				'material_leather'         => 'Couro',
				'preset_wood_board'        => 'Tábua de madeira / corte',
				'preset_tumbler'           => 'Copo térmico (tumbler)',
				'preset_pendant'           => 'Pingente / joia',
				'preset_wood_sign'         => 'Placa / letreiro de madeira',
				'ai_paused_banner'         => 'A IA está pausada. Você ainda pode configurar manualmente.',
				'ai_reason_preset'         => 'Predefinição «{preset}» selecionada pelo título e descrição.',
				'ai_reason_zone'           => 'Área recomendada de {w} × {h} mm com margem de {m} mm.',
				'ai_reason_font'           => 'Fonte «{font}» (linha única) para gravação nítida ≥ {min} mm.',
				'ai_reason_material'       => 'Prévia de material «{material}» compatível com o item.',
			),
			'ar' => array(
				'builder_title'            => 'خصّص نقش منتجك',
				'preset_label'             => 'قالب المنتج',
				'material_label'           => 'المادة',
				'font_label'               => 'خط النقش',
				'preview_label'            => 'معاينة النقش المباشرة',
				'preview_aria'             => 'معاينة النقش',
				'zone_badge'               => 'منطقة النقش: {w} × {h} مم',
				'curved_note'              => 'سطح منحنٍ: يُنقش بشكل مسطح بالمليمتر.',
				'single_line_tag'          => 'خط مفرد',
				'outline_tag'              => 'حدود خارجية',
				'chars_remaining'          => 'متبقي {count} حرفًا',
				'required_tag'             => 'مطلوب',
				'optional_tag'             => 'اختياري',
				'shrunk_notice'            => 'تم تصغير النص تلقائيًا ليناسب منطقة النقش ({size} مم).',
				'min_height_warning'       => 'تحذير: ارتفاع النص المقدر ({actual} مم) أقل من الحد الأدنى الموصى به ({min} مم). يرجى تقصير النص.',
				'check_ok'                 => 'نجح فحص النقش ({actual} مم ≥ {min} مم).',
				'required_error'           => 'يرجى إدخال النص في السطر المطلوب قبل التأكيد.',
				'confirm_btn'              => 'تأكيد تصميم النقش',
				'confirmed_btn'            => 'تم تأكيد التصميم ✓',
				'download_btn'             => 'تنزيل ملف النقش SVG',
				'advanced_link'            => 'تحرير متقدم',
				'saving_status'            => 'جارٍ حفظ تصميم النقش…',
				'saved_status'             => 'تم حفظ التصميم! يمكنك الآن إضافة المنتج إلى السلة.',
				'saved_printcart_status'   => 'تم حفظ التصميم ومزامنته مع Printcart!',
				'saved_fallback_status'    => 'تم حفظ ملف SVG للطلب محليًا (تعذرت مزامنة Printcart).',
				'confirm_before_cart'      => 'يرجى تأكيد تصميم النقش قبل إضافة المنتج إلى السلة.',
				'save_error'               => 'تعذر حفظ تصميم النقش. يرجى المحاولة مرة أخرى.',
				'network_error'            => 'تعذر الاتصال بالخادم. تحقق من اتصالك.',
				'preview_disclaimer'       => 'للمعاينة فقط. تأكد من المادة وأبعاد النقش (مم) قبل الإنتاج.',
				'empty_placeholder'        => 'نص النقش الخاص بك',
				'material_wood'            => 'خشب',
				'material_metal'           => 'معدن',
				'material_glass'           => 'زجاج',
				'material_leather'         => 'جلد',
				'preset_wood_board'        => 'لوح خشبي / لوح تقطيع',
				'preset_tumbler'           => 'كوب حراري (تمبلر)',
				'preset_pendant'           => 'قلادة / مجوهرات',
				'preset_wood_sign'         => 'لافتة / لوحة خشبية',
				'ai_paused_banner'         => 'الذكاء الاصطناعي متوقف مؤقتًا. يمكنك الإعداد يدويًا.',
				'ai_reason_preset'         => 'تم اختيار «{preset}» بناءً على عنوان المنتج ووصفه.',
				'ai_reason_zone'           => 'منطقة النقش المقترحة {w} × {h} مم مع هامش أمان {m} مم.',
				'ai_reason_font'           => 'تم اختيار خط «{font}» (خط مفرد) لنقش واضح بارتفاع ≥ {min} مم.',
				'ai_reason_material'       => 'معاينة مادة «{material}» مناسبة لهذا المنتج.',
			),
			'he' => array(
				'builder_title'            => 'התאמת חריטה אישית',
				'preset_label'             => 'תבנית מוצר',
				'material_label'           => 'חומר',
				'font_label'               => 'גופן חריטה',
				'preview_label'            => 'תצוגה מקדימה של החריטה',
				'preview_aria'             => 'תצוגה מקדימה של חריטה',
				'zone_badge'               => 'אזור חריטה: {w} × {h} מ״מ',
				'curved_note'              => 'משטח מעוגל: נחרט שטוח במ״מ.',
				'single_line_tag'          => 'קו יחיד',
				'outline_tag'              => 'קו מתאר',
				'chars_remaining'          => 'נותרו {count} תווים',
				'required_tag'             => 'חובה',
				'optional_tag'             => 'אופציונלי',
				'shrunk_notice'            => 'הטקסט הוקטן אוטומטית להתאמה לאזור ({size} מ״מ).',
				'min_height_warning'       => 'אזהרה: גובה הטקסט המשוער ({actual} מ״מ) נמוך מהמינימום המומלץ ({min} מ״מ). קצר את הטקסט.',
				'check_ok'                 => 'בדיקת חריטה עברה בהצלחה ({actual} מ״מ ≥ {min} מ״מ).',
				'required_error'           => 'נא להזין טקסט בשורה הנדרשת לפני האישור.',
				'confirm_btn'              => 'אישור עיצוב חריטה',
				'confirmed_btn'            => 'העיצוב אושר ✓',
				'download_btn'             => 'הורדת קובץ חריטה SVG',
				'advanced_link'            => 'עריכה מתקדמת',
				'saving_status'            => 'שומר את עיצוב החריטה…',
				'saved_status'             => 'העיצוב נשמר! ניתן להוסיף את המוצר לסל.',
				'saved_printcart_status'   => 'העיצוב נשמר וסונכרן עם Printcart!',
				'saved_fallback_status'    => 'קובץ ה-SVG נשמר להזמנה (סנכרון Printcart לא זמין).',
				'confirm_before_cart'      => 'נא לאשר את עיצוב החריטה לפני הוספה לסל.',
				'save_error'               => 'לא ניתן לשמור את עיצוב החריטה. נסו שוב.',
				'network_error'            => 'לא ניתן להתחבר לשרת.',
				'preview_disclaimer'       => 'לתצוגה מקדימה בלבד. אשרו חומר ומידות (מ״מ) לפני ייצור.',
				'empty_placeholder'        => 'טקסט לחריטה',
				'material_wood'            => 'עץ',
				'material_metal'           => 'מתכת',
				'material_glass'           => 'זכוכית',
				'material_leather'         => 'עור',
				'preset_wood_board'        => 'קרש חיתוך / לוח עץ',
				'preset_tumbler'           => 'כוס תרמית (טאמבלר)',
				'preset_pendant'           => 'תליון / תכשיט',
				'preset_wood_sign'         => 'שלט / לוחית עץ',
				'ai_paused_banner'         => 'הבינה המלאכותית מושהית. ניתן להגדיר ידנית.',
				'ai_reason_preset'         => 'תבנית "{preset}" הותאמה לפי שם המוצר והתיאור.',
				'ai_reason_zone'           => 'אזור חריטה מומלץ {w} × {h} מ״מ עם שוליים בטוחים של {m} מ״מ.',
				'ai_reason_font'           => 'גופן "{font}" (קו יחיד) נבחר לחריטה ברורה ≥ {min} מ״מ.',
				'ai_reason_material'       => 'תצוגת חומר "{material}" מותאמת לפריט.',
			),
		);

		return isset( $catalogs[ $lang ] ) ? $catalogs[ $lang ] : $catalogs['en'];
	}
}
