<?php
/**
 * Plugin Name: Storelly AI Engraving
 * Description: Engraving preview, 4 product presets, AI setup assistant, multilingual/RTL support, and per-order SVG engraving files for WooCommerce with Printcart API integration.
 * Version: 0.4.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Storelly
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: storelly-ai-engraving
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SLAI_VERSION', '0.4.1' );
define( 'SLAI_PLUGIN_FILE', __FILE__ );
define( 'SLAI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SLAI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once SLAI_PLUGIN_DIR . 'includes/class-slai-i18n.php';
require_once SLAI_PLUGIN_DIR . 'includes/class-slai-presets.php';
require_once SLAI_PLUGIN_DIR . 'includes/class-slai-ai-setup.php';
require_once SLAI_PLUGIN_DIR . 'includes/class-slai-woocommerce.php';
require_once SLAI_PLUGIN_DIR . 'includes/class-slai-http.php';
require_once SLAI_PLUGIN_DIR . 'includes/class-slai-cloud-connect.php';
require_once SLAI_PLUGIN_DIR . 'includes/class-slai-admin.php';

/**
 * Main plugin class for Storelly AI Engraving.
 */
final class Storelly_AI_Engraving {

	/**
	 * WooCommerce module instance.
	 *
	 * @var SLAI_WooCommerce
	 */
	public $woocommerce;

	/**
	 * AI Setup Assistant instance.
	 *
	 * @var SLAI_AI_Setup
	 */
	public $ai_setup;

	/**
	 * Admin dashboard instance.
	 *
	 * @var SLAI_Admin
	 */
	public $admin;

	/**
	 * Constructor — wire up shortcode, assets, modules, and activation hook.
	 */
	public function __construct() {
		register_activation_hook( SLAI_PLUGIN_FILE, array( __CLASS__, 'activate' ) );

		add_shortcode( 'storelly_ai_engraving', array( $this, 'render_builder' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );

		$this->ai_setup    = new SLAI_AI_Setup();
		$this->woocommerce = new SLAI_WooCommerce( $this );
		$this->admin       = new SLAI_Admin();
	}

	/**
	 * Initialize default options upon plugin activation.
	 */
	public static function activate() {
		add_option( 'slai_storefront_enabled', '1' );
		add_option( 'slai_experience_mode', 'simple' );
		add_option( 'slai_storefront_locale', 'auto' );
		add_option( 'slai_theme_accent', '#1e8e3e' );
		add_option( 'slai_setup_completed', '0' );
		add_option( 'slai_welcome_dismissed', '0' );
	}

	/**
	 * Register frontend CSS and JS with localized configuration, presets, and i18n strings.
	 */
	public function register_assets() {
		wp_register_style(
			'storelly-ai-engraving',
			SLAI_PLUGIN_URL . 'assets/engraving.css',
			array(),
			SLAI_VERSION
		);

		wp_register_script(
			'storelly-ai-engraving',
			SLAI_PLUGIN_URL . 'assets/engraving.js',
			array(),
			SLAI_VERSION,
			true
		);

		$lang = SLAI_I18n::resolve_language();

		wp_localize_script(
			'storelly-ai-engraving',
			'SlaiConfig',
			array(
				'storeToken' => (string) get_option( 'slai_printcart_unauth_token', '' ),
				'apiBase'    => 'https://api.printcart.com/v1',
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'locale'     => $lang,
				'isRtl'      => SLAI_I18n::is_rtl( $lang ),
				'presets'    => SLAI_Presets::get_presets(),
				'materials'  => SLAI_Presets::get_materials(),
				'fonts'      => SLAI_Presets::get_fonts(),
				'i18n'       => SLAI_I18n::get_storefront_strings( $lang ),
				'catalogs'   => array(
					'en' => SLAI_I18n::get_storefront_strings( 'en' ),
					'fr' => SLAI_I18n::get_storefront_strings( 'fr' ),
					'de' => SLAI_I18n::get_storefront_strings( 'de' ),
					'es' => SLAI_I18n::get_storefront_strings( 'es' ),
					'it' => SLAI_I18n::get_storefront_strings( 'it' ),
					'pt' => SLAI_I18n::get_storefront_strings( 'pt' ),
					'ar' => SLAI_I18n::get_storefront_strings( 'ar' ),
					'he' => SLAI_I18n::get_storefront_strings( 'he' ),
				),
			)
		);
	}

	/**
	 * Render the interactive engraving builder (shortcode or WooCommerce product hook).
	 *
	 * Usage: [storelly_ai_engraving product_id="123" preset="wood_board" mode="simple" locale="auto"]
	 *
	 * @param array<string, mixed> $atts Builder attributes.
	 * @return string HTML output.
	 */
	public function render_builder( $atts ) {
		if ( '1' !== (string) get_option( 'slai_storefront_enabled', '1' ) ) {
			return '';
		}

		$atts = shortcode_atts(
			array(
				'product_id'     => '',
				'wc_product_id'  => 0,
				'preset'         => 'wood_board',
				'material'       => '',
				'font'           => '',
				'mode'           => (string) get_option( 'slai_experience_mode', 'simple' ),
				'zone_width_mm'  => '',
				'zone_height_mm' => '',
				'margin_mm'      => '',
				'locale'         => '',
				'required'       => '1',
			),
			$atts,
			'storelly_ai_engraving'
		);

		wp_enqueue_style( 'storelly-ai-engraving' );
		wp_enqueue_script( 'storelly-ai-engraving' );

		$lang    = SLAI_I18n::resolve_language( (string) $atts['locale'] );
		$is_rtl  = SLAI_I18n::is_rtl( $lang );
		$dir     = $is_rtl ? 'rtl' : 'ltr';
		$presets = SLAI_Presets::get_presets();

		$preset_key = sanitize_key( (string) $atts['preset'] );
		if ( ! isset( $presets[ $preset_key ] ) ) {
			$preset_key = 'wood_board';
		}
		$active_preset = $presets[ $preset_key ];

		$materials    = SLAI_Presets::get_materials();
		$material_key = sanitize_key( (string) $atts['material'] );
		if ( ! isset( $materials[ $material_key ] ) ) {
			$material_key = $active_preset['default_material'];
		}

		$fonts    = SLAI_Presets::get_fonts();
		$font_key = '' !== $atts['font'] ? SLAI_Presets::normalize_font_key( (string) $atts['font'] ) : $active_preset['default_font'];

		$mode = sanitize_key( (string) $atts['mode'] );
		if ( ! in_array( $mode, array( 'simple', 'guided', 'full' ), true ) ) {
			$mode = 'simple';
		}

		$zone_w = is_numeric( $atts['zone_width_mm'] ) && (float) $atts['zone_width_mm'] >= 10.0 ? round( (float) $atts['zone_width_mm'], 2 ) : (float) $active_preset['zone_width_mm'];
		$zone_h = is_numeric( $atts['zone_height_mm'] ) && (float) $atts['zone_height_mm'] >= 10.0 ? round( (float) $atts['zone_height_mm'], 2 ) : (float) $active_preset['zone_height_mm'];
		$margin = is_numeric( $atts['margin_mm'] ) && (float) $atts['margin_mm'] >= 1.0 ? round( (float) $atts['margin_mm'], 2 ) : (float) $active_preset['margin_mm'];

		$instance_id  = wp_unique_id( 'slai-builder-' );
		$product_id   = sanitize_text_field( (string) $atts['product_id'] );
		$wc_prod_id   = absint( $atts['wc_product_id'] );
		$is_required  = '0' === (string) $atts['required'] ? '0' : '1';
		$accent       = (string) get_option( 'slai_theme_accent', '#1e8e3e' );
		$label_font   = SLAI_Admin::normalize_font_family( get_option( 'slai_theme_font_family', '' ) );
		$show_adv     = ( 'guided' === $mode || '1' === (string) get_option( 'slai_show_advanced_link', '0' ) ) && 'simple' !== $mode;

		$inline_style = '--slai-accent:' . esc_attr( $accent ) . ';';
		if ( '' !== $label_font ) {
			$inline_style .= '--slai-label-font:' . esc_attr( $label_font ) . ';';
		}

		$show_preset_picker = ( 'full' === $mode || 0 === $wc_prod_id );

		ob_start();
		?>
		<section
			class="slai-builder slai-mode-<?php echo esc_attr( $mode ); ?>"
			id="<?php echo esc_attr( $instance_id ); ?>"
			dir="<?php echo esc_attr( $dir ); ?>"
			lang="<?php echo esc_attr( $lang ); ?>"
			style="<?php echo esc_attr( $inline_style ); ?>"
			data-slai-builder
			data-product-id="<?php echo esc_attr( $product_id ); ?>"
			data-wc-product-id="<?php echo esc_attr( (string) $wc_prod_id ); ?>"
			data-preset="<?php echo esc_attr( $preset_key ); ?>"
			data-material="<?php echo esc_attr( $material_key ); ?>"
			data-font="<?php echo esc_attr( $font_key ); ?>"
			data-mode="<?php echo esc_attr( $mode ); ?>"
			data-locale="<?php echo esc_attr( $lang ); ?>"
			data-zone-width-mm="<?php echo esc_attr( (string) $zone_w ); ?>"
			data-zone-height-mm="<?php echo esc_attr( (string) $zone_h ); ?>"
			data-margin-mm="<?php echo esc_attr( (string) $margin ); ?>"
			data-required="<?php echo esc_attr( $is_required ); ?>"
		>
			<div class="slai-header">
				<h2><?php echo esc_html( SLAI_I18n::t( 'builder_title', $lang ) ); ?></h2>
				<span class="slai-zone-badge" data-slai-zone-badge>
					<?php
					echo esc_html(
						SLAI_I18n::t(
							'zone_badge',
							$lang,
							array(
								'w' => $zone_w,
								'h' => $zone_h,
							)
						)
					);
					?>
				</span>
			</div>

			<div class="slai-controls">
				<?php if ( $show_preset_picker ) : ?>
					<label class="slai-field">
						<span><?php echo esc_html( SLAI_I18n::t( 'preset_label', $lang ) ); ?></span>
						<select data-slai-preset>
							<?php foreach ( $presets as $key => $preset ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $preset_key, $key ); ?>>
									<?php echo esc_html( SLAI_I18n::t( $preset['label_key'], $lang ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</label>
				<?php else : ?>
					<input type="hidden" value="<?php echo esc_attr( $preset_key ); ?>" data-slai-preset>
				<?php endif; ?>

				<label class="slai-field">
					<span><?php echo esc_html( SLAI_I18n::t( 'material_label', $lang ) ); ?></span>
					<select data-slai-material>
						<?php foreach ( $materials as $key => $mat ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $material_key, $key ); ?>>
								<?php echo esc_html( SLAI_I18n::t( 'material_' . $key, $lang ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</label>

				<label class="slai-field">
					<span><?php echo esc_html( SLAI_I18n::t( 'font_label', $lang ) ); ?></span>
					<select data-slai-font>
						<?php foreach ( $fonts as $key => $font ) : ?>
							<?php
							$stroke_label = 'single-line' === $font['stroke_type']
								? SLAI_I18n::t( 'single_line_tag', $lang )
								: SLAI_I18n::t( 'outline_tag', $lang );
							?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $font_key, $key ); ?>>
								<?php echo esc_html( $font['label'] . ' — ' . $stroke_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</label>
			</div>

			<div class="slai-text-lines" data-slai-lines-wrap>
				<?php foreach ( $active_preset['fields'] as $idx => $field ) : ?>
					<?php
					$field_label = SLAI_I18n::resolve_label_map( $field['field_label'], $lang );
					$tag_label   = ! empty( $field['required'] ) ? SLAI_I18n::t( 'required_tag', $lang ) : SLAI_I18n::t( 'optional_tag', $lang );
					$default_val = (string) $field['default'];
					$remaining   = max( 0, (int) $field['max_chars'] - ( function_exists( 'mb_strlen' ) ? mb_strlen( $default_val ) : strlen( $default_val ) ) );
					?>
					<label class="slai-field slai-line-field" data-slai-line-row="<?php echo esc_attr( (string) $idx ); ?>">
						<span class="slai-line-header">
							<span data-slai-line-label><?php echo esc_html( $field_label ); ?></span>
							<small class="slai-line-meta" data-slai-line-meta><?php echo esc_html( $tag_label ); ?></small>
						</span>
						<input
							type="text"
							maxlength="<?php echo esc_attr( (string) $field['max_chars'] ); ?>"
							value="<?php echo esc_attr( $default_val ); ?>"
							placeholder="<?php echo esc_attr( SLAI_I18n::t( 'empty_placeholder', $lang ) ); ?>"
							data-slai-line="<?php echo esc_attr( (string) $idx ); ?>"
							<?php echo ! empty( $field['required'] ) ? 'required' : ''; ?>
						>
						<small class="slai-char-count" data-slai-char-count>
							<?php echo esc_html( SLAI_I18n::t( 'chars_remaining', $lang, array( 'count' => $remaining ) ) ); ?>
						</small>
					</label>
				<?php endforeach; ?>
			</div>

			<p class="slai-curved-note" data-slai-curved-note <?php echo empty( $active_preset['curved_surface'] ) ? 'hidden' : ''; ?>>
				<?php echo esc_html( SLAI_I18n::t( 'curved_note', $lang ) ); ?>
			</p>

			<div class="slai-preview-wrap">
				<p class="slai-preview-label"><?php echo esc_html( SLAI_I18n::t( 'preview_label', $lang ) ); ?></p>
				<div class="slai-preview-stage" data-slai-preview-stage>
					<svg
						class="slai-preview"
						data-slai-preview
						viewBox="0 0 <?php echo esc_attr( (string) $zone_w ); ?> <?php echo esc_attr( (string) $zone_h ); ?>"
						role="img"
						aria-label="<?php echo esc_attr( SLAI_I18n::t( 'preview_aria', $lang ) ); ?>"
					></svg>
				</div>
			</div>

			<p class="slai-check-feedback" data-slai-check aria-live="polite"></p>

			<input type="hidden" name="slai_local_design_id" data-slai-local-design-id value="">
			<input type="hidden" name="slai_design_id" data-slai-design-id value="">
			<input type="hidden" name="slai_svg_url" data-slai-svg-url value="">
			<input type="hidden" name="slai_nonce" data-slai-nonce value="<?php echo esc_attr( wp_create_nonce( 'slai_save_design' ) ); ?>">
			<input type="hidden" name="slai_required" data-slai-required value="<?php echo esc_attr( $is_required ); ?>">

			<div class="slai-actions">
				<button class="slai-confirm button button-primary" type="button" data-slai-confirm>
					<?php echo esc_html( SLAI_I18n::t( 'confirm_btn', $lang ) ); ?>
				</button>
				<button class="slai-download" type="button" data-slai-download>
					<?php echo esc_html( SLAI_I18n::t( 'download_btn', $lang ) ); ?>
				</button>
				<?php if ( $show_adv ) : ?>
					<button class="slai-advanced-toggle" type="button" data-slai-advanced-toggle>
						<?php echo esc_html( SLAI_I18n::t( 'advanced_link', $lang ) ); ?>
					</button>
				<?php endif; ?>
			</div>

			<p class="slai-status" data-slai-status aria-live="polite"></p>
			<p class="slai-note"><?php echo esc_html( SLAI_I18n::t( 'preview_disclaimer', $lang ) ); ?></p>
		</section>
		<?php
		return (string) ob_get_clean();
	}
}

new Storelly_AI_Engraving();
