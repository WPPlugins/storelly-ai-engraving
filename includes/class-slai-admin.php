<?php
/**
 * Merchant Admin Dashboard for Storelly AI Engraving.
 *
 * Provides:
 * - Post-install welcome notice pointing to the 4-step AI Setup Wizard
 * - Tab 1: Welcome & AI Setup (4 steps: Connect, Product, Let AI Suggest, Verify)
 * - Tab 2: Presets (4 engraving product presets + versioned JSON import/export)
 * - Tab 3: Settings (Storefront toggles, Experience mode, Locale/RTL, Accent/Font, Printcart API, optional External AI)
 * - Tab 4: Order Files (WooCommerce order engraving SVG downloads)
 *
 * @package Storelly_AI_Engraving
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and manages all wp-admin screens and settings for Storelly AI Engraving.
 */
final class SLAI_Admin {

	/**
	 * Constructor — registers admin menu, settings, assets, notices, and form actions.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_notices', array( $this, 'render_welcome_notice' ) );

		// Preset JSON export / import / reset handlers.
		add_action( 'admin_post_slai_export_presets', array( $this, 'handle_export_presets' ) );
		add_action( 'admin_post_slai_import_presets', array( $this, 'handle_import_presets' ) );
		add_action( 'admin_post_slai_reset_presets', array( $this, 'handle_reset_presets' ) );
		add_action( 'admin_post_slai_dismiss_welcome', array( $this, 'handle_dismiss_welcome' ) );
	}

	/**
	 * Persistently dismiss the post-install welcome notice.
	 */
	public function handle_dismiss_welcome() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'storelly-ai-engraving' ), 403 );
		}
		check_admin_referer( 'slai_dismiss_welcome' );

		update_option( 'slai_welcome_dismissed', '1' );

		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}

	/**
	 * Register the plugin page under Settings → Storelly Engraving.
	 */
	public function register_settings_page() {
		add_options_page(
			__( 'Storelly AI Engraving', 'storelly-ai-engraving' ),
			__( 'Storelly Engraving', 'storelly-ai-engraving' ),
			'manage_options',
			'storelly-ai-engraving',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Enqueue admin CSS and JS on the Storelly Engraving settings page (and welcome notice dismiss).
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		if ( 'settings_page_storelly-ai-engraving' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'storelly-ai-engraving-admin',
			SLAI_PLUGIN_URL . 'assets/admin.css',
			array(),
			SLAI_VERSION
		);

		wp_enqueue_script(
			'storelly-ai-engraving-admin',
			SLAI_PLUGIN_URL . 'assets/admin.js',
			array(),
			SLAI_VERSION,
			true
		);

		wp_localize_script(
			'storelly-ai-engraving-admin',
			'SlaiAdminConfig',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'slai_admin_nonce' ),
				'cloudNonce' => wp_create_nonce( SLAI_Cloud_Connect::NONCE ),
				'presets'    => SLAI_Presets::get_presets(),
				'i18n'       => array(
					'suggesting'             => __( 'Analyzing product and generating engraving suggestion…', 'storelly-ai-engraving' ),
					'suggestReady'           => __( 'Suggestion ready! Review the details below and click Apply to save — AI never auto-saves.', 'storelly-ai-engraving' ),
					'suggestError'           => __( 'Could not generate a suggestion. You can choose a preset manually below.', 'storelly-ai-engraving' ),
					'applying'               => __( 'Applying engraving configuration…', 'storelly-ai-engraving' ),
					'applied'                => __( 'Engraving setup saved! Proceed to Step 4 to preview and run a test order.', 'storelly-ai-engraving' ),
					'applyError'             => __( 'Could not apply configuration. Please try again.', 'storelly-ai-engraving' ),
					'copied'                 => __( 'Shortcode copied!', 'storelly-ai-engraving' ),
					'invalidHexColor'        => __( 'Enter a valid hex color in #RRGGBB format (for example, #145fc7).', 'storelly-ai-engraving' ),
					'cloudConnecting'        => __( 'Connecting to Storelly Cloud…', 'storelly-ai-engraving' ),
					'cloudDisconnecting'     => __( 'Disconnecting from Storelly Cloud…', 'storelly-ai-engraving' ),
					'cloudActionFailed'      => __( 'Could not complete Storelly Cloud action. Please try again.', 'storelly-ai-engraving' ),
					'cloudNetworkError'      => __( 'Network error while communicating with Storelly Cloud.', 'storelly-ai-engraving' ),
					'cloudDisconnectConfirm' => __( 'Are you sure you want to disconnect from Storelly Cloud? Cloud features will be disabled, while all local engraving features remain active.', 'storelly-ai-engraving' ),
				),
			)
		);
	}

	/**
	 * Show a post-install welcome notice on the Plugins screen only, until setup or dismissal.
	 */
	public function render_welcome_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( '1' === (string) get_option( 'slai_setup_completed', '0' ) || '1' === (string) get_option( 'slai_welcome_dismissed', '0' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}

		$wizard_url  = admin_url( 'options-general.php?page=storelly-ai-engraving&tab=welcome' );
		$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=slai_dismiss_welcome' ), 'slai_dismiss_welcome' );
		?>
		<div class="notice notice-info slai-welcome-notice">
			<p>
				<strong><?php esc_html_e( 'Storelly AI Engraving is ready!', 'storelly-ai-engraving' ); ?></strong>
				<?php esc_html_e( 'Run the 4-step AI Setup Assistant to choose one of the 4 engraving presets (wood board, tumbler, pendant, wood sign) and configure your first WooCommerce product.', 'storelly-ai-engraving' ); ?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $wizard_url ); ?>">
					<?php esc_html_e( 'Launch AI Setup Assistant', 'storelly-ai-engraving' ); ?>
				</a>
				<a class="button button-link" href="<?php echo esc_url( $dismiss_url ); ?>">
					<?php esc_html_e( 'Dismiss', 'storelly-ai-engraving' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Register all plugin settings with strict validation and sanitization (F01, F02, F12).
	 */
	public function register_settings() {
		register_setting(
			'slai_settings',
			'slai_storefront_enabled',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
				'default'           => '1',
			)
		);

		register_setting(
			'slai_settings',
			'slai_experience_mode',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_experience_mode' ),
				'default'           => 'simple',
			)
		);

		register_setting(
			'slai_settings',
			'slai_show_advanced_link',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
				'default'           => '0',
			)
		);

		register_setting(
			'slai_settings',
			'slai_storefront_locale',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_locale' ),
				'default'           => 'auto',
			)
		);

		register_setting(
			'slai_settings',
			'slai_theme_accent',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hex_color_strict' ),
				'default'           => '#1e8e3e',
			)
		);

		register_setting(
			'slai_settings',
			'slai_theme_font_family',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_font_family' ),
				'default'           => '',
			)
		);

		register_setting(
			'slai_settings',
			'slai_printcart_unauth_token',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'slai_settings',
			'slai_ai_endpoint',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
				'default'           => '',
			)
		);

		register_setting(
			'slai_settings',
			'slai_ai_api_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'slai_settings',
			'slai_ai_model',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => 'gpt-4o-mini',
			)
		);

		// Section 1: Storefront & Experience Mode (F01, F02, F12).
		add_settings_section(
			'slai_storefront_section',
			__( 'Storefront & Experience Mode', 'storelly-ai-engraving' ),
			function () {
				echo '<p>' . esc_html__( 'Control engraving fields on product pages, experience mode, language/RTL, and theme styling without editing JSON.', 'storelly-ai-engraving' ) . '</p>';
			},
			'storelly-ai-engraving'
		);

		add_settings_field(
			'slai_storefront_enabled',
			__( 'Personalisation fields on product pages', 'storelly-ai-engraving' ),
			array( $this, 'render_storefront_enabled_field' ),
			'storelly-ai-engraving',
			'slai_storefront_section'
		);

		add_settings_field(
			'slai_experience_mode',
			__( 'Default experience mode', 'storelly-ai-engraving' ),
			array( $this, 'render_experience_mode_field' ),
			'storelly-ai-engraving',
			'slai_storefront_section'
		);

		add_settings_field(
			'slai_show_advanced_link',
			__( 'Show Advanced editing link', 'storelly-ai-engraving' ),
			array( $this, 'render_advanced_link_field' ),
			'storelly-ai-engraving',
			'slai_storefront_section'
		);

		add_settings_field(
			'slai_storefront_locale',
			__( 'Storefront language & RTL', 'storelly-ai-engraving' ),
			array( $this, 'render_locale_field' ),
			'storelly-ai-engraving',
			'slai_storefront_section'
		);

		add_settings_field(
			'slai_theme_accent',
			__( 'Accent color (#RRGGBB)', 'storelly-ai-engraving' ),
			array( $this, 'render_accent_field' ),
			'storelly-ai-engraving',
			'slai_storefront_section'
		);

		add_settings_field(
			'slai_theme_font_family',
			__( 'Label font family', 'storelly-ai-engraving' ),
			array( $this, 'render_font_family_field' ),
			'storelly-ai-engraving',
			'slai_storefront_section'
		);

		// Section 2: Printcart API Connection.
		add_settings_section(
			'slai_printcart_section',
			__( 'Printcart API Connection', 'storelly-ai-engraving' ),
			function () {
				echo '<p>' . esc_html__( 'Optionally enter your Printcart Store Unauth Token to also sync finalized SVG designs to Printcart Core API. Local per-order SVG engraving files always work even without a Printcart token.', 'storelly-ai-engraving' ) . '</p>';
			},
			'storelly-ai-engraving'
		);

		add_settings_field(
			'slai_printcart_api_key',
			__( 'Store Unauth Token', 'storelly-ai-engraving' ),
			array( $this, 'render_api_key_field' ),
			'storelly-ai-engraving',
			'slai_printcart_section'
		);

		// Section 3: AI Setup Assistant (Optional External LLM).
		add_settings_section(
			'slai_ai_section',
			__( 'AI Setup Assistant (Optional External AI)', 'storelly-ai-engraving' ),
			function () {
				echo '<p>' . esc_html__( 'The built-in Engraving Advisor runs locally with zero setup. When an AI provider is configured for this site through the WordPress AI Client (WordPress 7.0 or later), it is used automatically. As a fallback, you may connect your own OpenAI-compatible chat completions endpoint.', 'storelly-ai-engraving' ) . '</p>';
			},
			'storelly-ai-engraving'
		);

		add_settings_field(
			'slai_ai_endpoint',
			__( 'External AI Endpoint URL', 'storelly-ai-engraving' ),
			array( $this, 'render_ai_endpoint_field' ),
			'storelly-ai-engraving',
			'slai_ai_section'
		);

		add_settings_field(
			'slai_ai_api_key',
			__( 'External AI API Key', 'storelly-ai-engraving' ),
			array( $this, 'render_ai_api_key_field' ),
			'storelly-ai-engraving',
			'slai_ai_section'
		);
	}

	// -------------------------------------------------------------------------
	// Settings Sanitization Callbacks (F01 N-G1 Validation)
	// -------------------------------------------------------------------------

	/**
	 * Sanitize checkbox value to '1' or '0'.
	 *
	 * @param mixed $value Raw option value.
	 * @return string
	 */
	public function sanitize_checkbox( $value ) {
		return ! empty( $value ) && '0' !== (string) $value ? '1' : '0';
	}

	/**
	 * Sanitize experience mode ('simple', 'guided', 'full').
	 *
	 * @param mixed $value Raw mode.
	 * @return string
	 */
	public function sanitize_experience_mode( $value ) {
		$mode = sanitize_key( (string) $value );
		return in_array( $mode, array( 'simple', 'guided', 'full' ), true ) ? $mode : 'simple';
	}

	/**
	 * Sanitize locale setting; reject unknown locales per F01 N-G1.
	 *
	 * @param mixed $value Raw locale.
	 * @return string
	 */
	public function sanitize_locale( $value ) {
		$locale = strtolower( sanitize_text_field( (string) $value ) );
		if ( ! SLAI_I18n::is_valid_locale_setting( $locale ) ) {
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error(
					'slai_storefront_locale',
					'slai_invalid_locale',
					__( 'Unsupported language selected. Reverted to previous valid language.', 'storelly-ai-engraving' ),
					'error'
				);
			}
			return (string) get_option( 'slai_storefront_locale', 'auto' );
		}
		return $locale;
	}

	/**
	 * Strictly validate #RRGGBB hex colors (rejects #xyz per F01 TC-F01-3).
	 *
	 * @param mixed $value Raw color string.
	 * @return string
	 */
	public function sanitize_hex_color_strict( $value ) {
		$color = trim( sanitize_text_field( (string) $value ) );
		if ( ! preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ) {
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error(
					'slai_theme_accent',
					'slai_invalid_accent',
					__( 'Accent color must be a 6-digit hex code in #RRGGBB format.', 'storelly-ai-engraving' ),
					'error'
				);
			}
			return (string) get_option( 'slai_theme_accent', '#1e8e3e' );
		}
		return strtolower( $color );
	}

	/**
	 * Normalize a label font-family value for safe use inside inline CSS.
	 *
	 * Allows only a comma-separated list of family names made of letters, digits,
	 * spaces, hyphens and underscores, each optionally wrapped in single or double
	 * quotes (e.g. `"Open Sans", Arial, sans-serif`). Anything else, including CSS
	 * delimiters such as ; { } : ( ) < > \ /, returns an empty string.
	 *
	 * @param mixed $value Raw font family.
	 * @return string Clean font family or '' when invalid.
	 */
	public static function normalize_font_family( $value ) {
		$font = trim( sanitize_text_field( (string) $value ) );
		if ( '' === $font || strlen( $font ) > 60 ) {
			return '';
		}

		$families = array();
		foreach ( explode( ',', $font ) as $family ) {
			$family = trim( $family );
			if ( ! preg_match( '/^(?:"[A-Za-z0-9 _-]+"|\'[A-Za-z0-9 _-]+\'|[A-Za-z0-9 _-]+)$/', $family ) ) {
				return '';
			}
			$families[] = $family;
		}

		return implode( ', ', $families );
	}

	/**
	 * Validate label font family (max 60 characters, safe font-family syntax only).
	 *
	 * @param mixed $value Raw font family.
	 * @return string
	 */
	public function sanitize_font_family( $value ) {
		$raw  = trim( sanitize_text_field( (string) $value ) );
		$font = self::normalize_font_family( $raw );
		if ( '' !== $raw && '' === $font ) {
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error(
					'slai_theme_font_family',
					'slai_invalid_font_family',
					__( 'Label font family must be a comma-separated list of font names (letters, digits, spaces, hyphens, optional quotes), max 60 characters.', 'storelly-ai-engraving' ),
					'error'
				);
			}
			return self::normalize_font_family( get_option( 'slai_theme_font_family', '' ) );
		}
		return $font;
	}

	// -------------------------------------------------------------------------
	// Settings Field Renderers
	// -------------------------------------------------------------------------

	/** Render storefront enabled toggle. */
	public function render_storefront_enabled_field() {
		$enabled = '1' === (string) get_option( 'slai_storefront_enabled', '1' );
		?>
		<label>
			<input type="checkbox" name="slai_storefront_enabled" value="1" <?php checked( $enabled ); ?>>
			<?php esc_html_e( 'Enable engraving personalization fields on WooCommerce product pages', 'storelly-ai-engraving' ); ?>
		</label>
		<?php
	}

	/** Render experience mode radio cards (F02). */
	public function render_experience_mode_field() {
		$mode  = (string) get_option( 'slai_experience_mode', 'simple' );
		$modes = array(
			'simple' => array(
				'title' => __( 'Simple (Default)', 'storelly-ai-engraving' ),
				'desc'  => __( 'Buyers type engraving text directly on the product page with live preview.', 'storelly-ai-engraving' ),
			),
			'guided' => array(
				'title' => __( 'Guided', 'storelly-ai-engraving' ),
				'desc'  => __( 'Product page fields plus an optional Advanced editing link.', 'storelly-ai-engraving' ),
			),
			'full'   => array(
				'title' => __( 'Full', 'storelly-ai-engraving' ),
				'desc'  => __( 'Show preset, material, lettering style, and engraving controls together.', 'storelly-ai-engraving' ),
			),
		);
		echo '<div class="slai-mode-grid">';
		foreach ( $modes as $key => $info ) {
			?>
			<label class="slai-mode-card">
				<input type="radio" name="slai_experience_mode" value="<?php echo esc_attr( $key ); ?>" <?php checked( $mode, $key ); ?>>
				<strong><?php echo esc_html( $info['title'] ); ?></strong>
				<span><?php echo esc_html( $info['desc'] ); ?></span>
			</label>
			<?php
		}
		echo '</div>';
	}

	/** Render show Advanced editing link checkbox. */
	public function render_advanced_link_field() {
		$show = '1' === (string) get_option( 'slai_show_advanced_link', '0' );
		?>
		<label>
			<input type="checkbox" name="slai_show_advanced_link" value="1" <?php checked( $show ); ?>>
			<?php esc_html_e( 'Display the "Advanced editing" control on Guided/Full product pages', 'storelly-ai-engraving' ); ?>
		</label>
		<?php
	}

	/** Render locale dropdown (Auto + 8 languages including RTL ar/he). */
	public function render_locale_field() {
		$current   = (string) get_option( 'slai_storefront_locale', 'auto' );
		$languages = SLAI_I18n::get_supported_languages();
		?>
		<select name="slai_storefront_locale" id="slai_storefront_locale">
			<option value="auto" <?php selected( $current, 'auto' ); ?>>
				<?php esc_html_e( 'Auto (detect from WordPress site locale)', 'storelly-ai-engraving' ); ?>
			</option>
			<?php foreach ( $languages as $code => $meta ) : ?>
				<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $current, $code ); ?>>
					<?php
					$rtl_tag = ! empty( $meta['rtl'] ) ? ' [RTL]' : '';
					echo esc_html( $meta['label'] . ' — ' . $meta['native'] . $rtl_tag );
					?>
				</option>
			<?php endforeach; ?>
		</select>
		<p class="description">
			<?php esc_html_e( 'Supports 8 languages (EN, FR, DE, ES, IT, PT, AR, HE). Arabic and Hebrew automatically enable RTL layout.', 'storelly-ai-engraving' ); ?>
		</p>
		<?php
	}

	/** Render accent hex color input + native color picker. */
	public function render_accent_field() {
		$accent = (string) get_option( 'slai_theme_accent', '#1e8e3e' );
		?>
		<div class="slai-color-row">
			<input type="color" value="<?php echo esc_attr( $accent ); ?>" data-slai-color-picker aria-label="<?php esc_attr_e( 'Pick accent color', 'storelly-ai-engraving' ); ?>">
			<input type="text" id="slai_theme_accent" name="slai_theme_accent" value="<?php echo esc_attr( $accent ); ?>" class="small-text" pattern="^#[0-9a-fA-F]{6}$" data-slai-color-hex>
		</div>
		<p class="description"><?php esc_html_e( 'Enter a 6-digit hex color (#RRGGBB). Invalid codes are rejected.', 'storelly-ai-engraving' ); ?></p>
		<?php
	}

	/** Render label font family input (max 60 chars). */
	public function render_font_family_field() {
		$font = (string) get_option( 'slai_theme_font_family', '' );
		?>
		<input type="text" id="slai_theme_font_family" name="slai_theme_font_family" value="<?php echo esc_attr( $font ); ?>" maxlength="60" class="regular-text" placeholder="<?php esc_attr_e( 'Inherit theme font (max 60 chars)', 'storelly-ai-engraving' ); ?>">
		<?php
	}

	/** Render Printcart Store Unauth Token field. */
	public function render_api_key_field() {
		$value = (string) get_option( 'slai_printcart_unauth_token', '' );
		?>
		<input
			type="password"
			id="slai_printcart_unauth_token"
			name="slai_printcart_unauth_token"
			value="<?php echo esc_attr( $value ); ?>"
			class="regular-text"
			autocomplete="off"
		>
		<p class="description">
			<?php esc_html_e( 'Find the Store Unauth Token under API & Keys in your Printcart Dashboard. This browser-safe token is designed for storefront use; do not enter a Secret or developer API key.', 'storelly-ai-engraving' ); ?>
			<a href="https://www.printcart.com/en/settings" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Printcart Dashboard → Settings → API & Keys', 'storelly-ai-engraving' ); ?></a>
		</p>
		<?php
	}

	/** Render optional external AI endpoint input. */
	public function render_ai_endpoint_field() {
		$value = (string) get_option( 'slai_ai_endpoint', '' );
		?>
		<input type="url" id="slai_ai_endpoint" name="slai_ai_endpoint" value="<?php echo esc_attr( $value ); ?>" class="regular-text" placeholder="https://api.openai.com/v1/chat/completions">
		<p class="description"><?php esc_html_e( 'Leave blank to use the built-in local Engraving Advisor.', 'storelly-ai-engraving' ); ?></p>
		<?php
	}

	/** Render optional external AI API key input. */
	public function render_ai_api_key_field() {
		$value = (string) get_option( 'slai_ai_api_key', '' );
		?>
		<input type="password" id="slai_ai_api_key" name="slai_ai_api_key" value="<?php echo esc_attr( $value ); ?>" class="regular-text" autocomplete="off">
		<?php
	}

	// -------------------------------------------------------------------------
	// Preset JSON Export / Import / Reset Handlers (F06 TC-F06-3)
	// -------------------------------------------------------------------------

	/** Export versioned presets JSON file. */
	public function handle_export_presets() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'storelly-ai-engraving' ), 403 );
		}
		check_admin_referer( 'slai_export_presets' );

		$json = SLAI_Presets::export_presets_json();

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="storelly-engraving-presets-v' . sanitize_file_name( SLAI_VERSION ) . '.json"' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment generated via wp_json_encode.
		echo $json;
		exit;
	}

	/** Import versioned presets JSON payload. */
	public function handle_import_presets() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'storelly-ai-engraving' ), 403 );
		}
		check_admin_referer( 'slai_import_presets' );

		$raw_json = isset( $_POST['slai_presets_json'] ) ? (string) wp_unslash( $_POST['slai_presets_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON parsed and every nested property sanitized inside SLAI_Presets::import_presets_json.
		$result   = SLAI_Presets::import_presets_json( $raw_json );

		$redirect = admin_url( 'options-general.php?page=storelly-ai-engraving&tab=presets' );
		if ( is_wp_error( $result ) ) {
			$redirect = add_query_arg( 'slai_msg', 'import_error', $redirect );
		} else {
			$redirect = add_query_arg( 'slai_msg', 'import_ok', $redirect );
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/** Reset presets back to factory defaults. */
	public function handle_reset_presets() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'storelly-ai-engraving' ), 403 );
		}
		check_admin_referer( 'slai_reset_presets' );

		delete_option( 'slai_custom_presets' );

		wp_safe_redirect( admin_url( 'options-general.php?page=storelly-ai-engraving&tab=presets&slai_msg=reset_ok' ) );
		exit;
	}

	// -------------------------------------------------------------------------
	// Tabbed Admin Page Renderer
	// -------------------------------------------------------------------------

	/** Render the main tabbed admin page. */
	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$allowed_tabs = array( 'welcome', 'presets', 'settings', 'orders', 'cloud' );
		$default_tab  = '1' === (string) get_option( 'slai_setup_completed', '0' ) ? 'settings' : 'welcome';
		$active_tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : $default_tab; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation tab selection.
		if ( ! in_array( $active_tab, $allowed_tabs, true ) ) {
			$active_tab = $default_tab;
		}

		$tabs = array(
			'welcome'  => __( 'Welcome & AI Setup', 'storelly-ai-engraving' ),
			'presets'  => __( 'Engraving Presets', 'storelly-ai-engraving' ),
			'settings' => __( 'Settings', 'storelly-ai-engraving' ),
			'orders'   => __( 'Order Engraving Files', 'storelly-ai-engraving' ),
			'cloud'    => __( 'Storelly Cloud', 'storelly-ai-engraving' ),
		);
		?>
		<div class="wrap slai-admin-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?> <span class="slai-version-pill">v<?php echo esc_html( SLAI_VERSION ); ?></span></h1>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Storelly Engraving sections', 'storelly-ai-engraving' ); ?>">
				<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
					<a
						href="<?php echo esc_url( admin_url( 'options-general.php?page=storelly-ai-engraving&tab=' . $tab_key ) ); ?>"
						class="nav-tab <?php echo $active_tab === $tab_key ? 'nav-tab-active' : ''; ?>"
					>
						<?php echo esc_html( $tab_label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<div class="slai-tab-content">
				<?php
				if ( 'welcome' === $active_tab ) {
					$this->render_welcome_tab();
				} elseif ( 'presets' === $active_tab ) {
					$this->render_presets_tab();
				} elseif ( 'orders' === $active_tab ) {
					$this->render_orders_tab();
				} elseif ( 'cloud' === $active_tab ) {
					$this->render_cloud_tab();
				} else {
					$this->render_settings_tab();
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Tab 1: 4-step Post-Install Welcome & AI Setup Wizard (F07).
	 */
	private function render_welcome_tab() {
		$wc_active     = class_exists( 'WooCommerce' );
		$token_set     = '' !== trim( (string) get_option( 'slai_printcart_unauth_token', '' ) );
		$active_locale = SLAI_I18n::resolve_language();
		$presets       = SLAI_Presets::get_presets();
		$materials     = SLAI_Presets::get_materials();
		$fonts         = SLAI_Presets::get_fonts();

		$products = array();
		if ( $wc_active && function_exists( 'wc_get_products' ) ) {
			$products = wc_get_products(
				array(
					'limit'  => 50,
					'status' => array( 'publish', 'draft' ),
					'return' => 'objects',
				)
			);
		}
		?>
		<div class="slai-wizard" data-slai-wizard>
			<div class="slai-card">
				<h2><?php esc_html_e( 'Step 1 — Connection & Store Readiness', 'storelly-ai-engraving' ); ?></h2>
				<ul class="slai-checklist">
					<li class="<?php echo $wc_active ? 'slai-ok' : 'slai-warn'; ?>">
						<?php
						echo $wc_active
							? esc_html__( 'WooCommerce is active — products, cart validation, and per-order SVG engraving files are ready.', 'storelly-ai-engraving' )
							: esc_html__( 'WooCommerce is not active — standalone shortcode and SVG preview still work; activate WooCommerce for order SVG files.', 'storelly-ai-engraving' );
						?>
					</li>
					<li class="slai-ok">
						<?php
						/* translators: %s: active two-letter language code */
						echo esc_html( sprintf( __( 'Active storefront language: %s (8 languages + RTL supported).', 'storelly-ai-engraving' ), strtoupper( $active_locale ) ) );
						?>
					</li>
					<li class="<?php echo $token_set ? 'slai-ok' : 'slai-info'; ?>">
						<?php
						echo $token_set
							? esc_html__( 'Printcart Store Unauth Token is configured — finalized designs sync to Printcart and store order storage.', 'storelly-ai-engraving' )
							: esc_html__( 'Printcart Store Unauth Token is optional — local per-order SVG files work immediately, or connect Printcart in the Settings tab.', 'storelly-ai-engraving' );
						?>
					</li>
				</ul>
			</div>

			<div class="slai-card">
				<h2><?php esc_html_e( 'Step 2 — Select a Product to Configure', 'storelly-ai-engraving' ); ?></h2>
				<div class="slai-form-grid">
					<?php if ( ! empty( $products ) ) : ?>
						<label>
							<span><?php esc_html_e( 'WooCommerce product', 'storelly-ai-engraving' ); ?></span>
							<select data-slai-wizard-product>
								<option value="0"><?php esc_html_e( '— Or describe a product manually below —', 'storelly-ai-engraving' ); ?></option>
								<?php foreach ( $products as $prod ) : ?>
									<option value="<?php echo esc_attr( (string) $prod->get_id() ); ?>">
										<?php echo esc_html( $prod->get_name() . ' (#' . $prod->get_id() . ')' ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</label>
					<?php else : ?>
						<input type="hidden" value="0" data-slai-wizard-product>
					<?php endif; ?>

					<label>
						<span><?php esc_html_e( 'Product title (optional if product selected)', 'storelly-ai-engraving' ); ?></span>
						<input type="text" data-slai-wizard-title placeholder="<?php esc_attr_e( 'e.g. Walnut Cutting Board, Insulated Stainless Tumbler, Gold Medallion Pendant, Oak Welcome Sign', 'storelly-ai-engraving' ); ?>">
					</label>

					<label>
						<span><?php esc_html_e( 'Product description / notes', 'storelly-ai-engraving' ); ?></span>
						<textarea rows="2" data-slai-wizard-desc placeholder="<?php esc_attr_e( 'Optional dimensions, material, or engraving notes…', 'storelly-ai-engraving' ); ?>"></textarea>
					</label>

					<label>
						<span><?php esc_html_e( 'Suggestion language', 'storelly-ai-engraving' ); ?></span>
						<select data-slai-wizard-locale>
							<?php foreach ( SLAI_I18n::get_supported_languages() as $code => $meta ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $active_locale, $code ); ?>>
									<?php echo esc_html( $meta['label'] . ' (' . $meta['native'] . ')' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</label>
				</div>

				<p class="slai-wizard-actions">
					<button type="button" class="button button-primary button-hero" data-slai-ai-suggest-btn>
						<?php esc_html_e( 'Let AI suggest', 'storelly-ai-engraving' ); ?>
					</button>
				</p>

				<div class="slai-banner slai-banner-warning" data-slai-ai-paused hidden></div>
				<p class="slai-wizard-status" data-slai-wizard-status aria-live="polite"></p>
			</div>

			<div class="slai-card">
				<h2><?php esc_html_e( 'Step 3 — Review Suggestion & Apply (AI Never Auto-Saves)', 'storelly-ai-engraving' ); ?></h2>
				<div class="slai-ai-reasons" data-slai-ai-reasons hidden></div>

				<div class="slai-form-grid">
					<label>
						<span><?php esc_html_e( 'Engraving preset', 'storelly-ai-engraving' ); ?></span>
						<select data-slai-apply-preset>
							<?php foreach ( $presets as $key => $preset ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>">
									<?php echo esc_html( SLAI_I18n::t( $preset['label_key'] ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</label>

					<label>
						<span><?php esc_html_e( 'Material', 'storelly-ai-engraving' ); ?></span>
						<select data-slai-apply-material>
							<?php foreach ( $materials as $key => $mat ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>">
									<?php echo esc_html( SLAI_I18n::t( 'material_' . $key ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</label>

					<label>
						<span><?php esc_html_e( 'Engraving font', 'storelly-ai-engraving' ); ?></span>
						<select data-slai-apply-font>
							<?php foreach ( $fonts as $key => $font ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>">
									<?php echo esc_html( $font['label'] . ' (' . $font['stroke_type'] . ')' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</label>

					<label>
						<span><?php esc_html_e( 'Experience mode', 'storelly-ai-engraving' ); ?></span>
						<select data-slai-apply-mode>
							<option value="simple"><?php esc_html_e( 'Simple (recommended)', 'storelly-ai-engraving' ); ?></option>
							<option value="guided"><?php esc_html_e( 'Guided', 'storelly-ai-engraving' ); ?></option>
							<option value="full"><?php esc_html_e( 'Full', 'storelly-ai-engraving' ); ?></option>
						</select>
					</label>

					<label>
						<span><?php esc_html_e( 'Zone width (mm)', 'storelly-ai-engraving' ); ?></span>
						<input type="number" step="0.5" min="10" max="1000" value="180" data-slai-apply-width>
					</label>

					<label>
						<span><?php esc_html_e( 'Zone height (mm)', 'storelly-ai-engraving' ); ?></span>
						<input type="number" step="0.5" min="10" max="1000" value="110" data-slai-apply-height>
					</label>

					<label>
						<span><?php esc_html_e( 'Safe margin (mm)', 'storelly-ai-engraving' ); ?></span>
						<input type="number" step="0.5" min="1" max="100" value="10" data-slai-apply-margin>
					</label>

					<label>
						<span><?php esc_html_e( 'Printcart Product ID (optional)', 'storelly-ai-engraving' ); ?></span>
						<input type="text" value="" data-slai-apply-pc-id placeholder="<?php esc_attr_e( 'Optional Printcart ID', 'storelly-ai-engraving' ); ?>">
					</label>
				</div>

				<p class="slai-wizard-actions">
					<button type="button" class="button button-primary" data-slai-apply-btn>
						<?php esc_html_e( 'Apply suggestion', 'storelly-ai-engraving' ); ?>
					</button>
				</p>
			</div>

			<div class="slai-card" data-slai-step-verify>
				<h2><?php esc_html_e( 'Step 4 — Test & Verify Engraving SVG', 'storelly-ai-engraving' ); ?></h2>
				<p><?php esc_html_e( 'After clicking Apply, open the product page, enter engraving text, confirm the design, place a test order, and download the order SVG from Order Engraving Files.', 'storelly-ai-engraving' ); ?></p>
				<div class="slai-verify-output" data-slai-verify-output hidden>
					<p>
						<strong><?php esc_html_e( 'Shortcode:', 'storelly-ai-engraving' ); ?></strong>
						<code data-slai-verify-shortcode></code>
					</p>
					<p>
						<a class="button button-primary" href="#" target="_blank" rel="noopener noreferrer" data-slai-verify-link hidden>
							<?php esc_html_e( 'Open product page to test', 'storelly-ai-engraving' ); ?>
						</a>
						<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'options-general.php?page=storelly-ai-engraving&tab=orders' ) ); ?>">
							<?php esc_html_e( 'View Order Engraving Files', 'storelly-ai-engraving' ); ?>
						</a>
					</p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Tab 2: 4 Engraving Product Presets + Versioned JSON Import/Export (F06).
	 */
	private function render_presets_tab() {
		$msg = isset( $_GET['slai_msg'] ) ? sanitize_key( wp_unslash( $_GET['slai_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status banner key.
		if ( 'import_ok' === $msg ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Preset JSON imported successfully.', 'storelly-ai-engraving' ) . '</p></div>';
		} elseif ( 'import_error' === $msg ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Preset JSON could not be imported. Check JSON syntax and schema.', 'storelly-ai-engraving' ) . '</p></div>';
		} elseif ( 'reset_ok' === $msg ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Presets reset to factory defaults.', 'storelly-ai-engraving' ) . '</p></div>';
		}

		$presets = SLAI_Presets::get_presets();
		$fonts   = SLAI_Presets::get_fonts();
		?>
		<div class="slai-preset-cards">
			<?php foreach ( $presets as $key => $preset ) : ?>
				<?php
				$preview_lines = array();
				foreach ( $preset['fields'] as $field ) {
					if ( '' !== $field['default'] ) {
						$preview_lines[] = $field['default'];
					}
				}
				$preview_svg = SLAI_Presets::build_engraving_svg(
					array(
						'preset'         => $key,
						'material'       => $preset['default_material'],
						'font'           => $preset['default_font'],
						'zone_width_mm'  => $preset['zone_width_mm'],
						'zone_height_mm' => $preset['zone_height_mm'],
						'margin_mm'      => $preset['margin_mm'],
						'lines'          => $preview_lines,
					)
				);
				$font_info   = isset( $fonts[ $preset['default_font'] ] ) ? $fonts[ $preset['default_font'] ] : reset( $fonts );
				?>
				<article class="slai-card slai-preset-card">
					<h3><?php echo esc_html( SLAI_I18n::t( $preset['label_key'] ) ); ?></h3>
					<div class="slai-preset-svg">
						<?php echo wp_kses( str_replace( 'viewBox=', 'viewbox=', $preview_svg ), SLAI_Presets::get_allowed_svg_tags() ); ?>
					</div>
					<dl class="slai-spec-list">
						<dt><?php esc_html_e( 'Preset ID', 'storelly-ai-engraving' ); ?></dt>
						<dd><code><?php echo esc_html( $key ); ?></code></dd>
						<dt><?php esc_html_e( 'Engraving zone', 'storelly-ai-engraving' ); ?></dt>
						<dd><?php echo esc_html( $preset['zone_width_mm'] . ' × ' . $preset['zone_height_mm'] . ' mm' ); ?></dd>
						<dt><?php esc_html_e( 'Default material', 'storelly-ai-engraving' ); ?></dt>
						<dd><?php echo esc_html( SLAI_I18n::t( 'material_' . $preset['default_material'] ) ); ?></dd>
						<dt><?php esc_html_e( 'Text lines', 'storelly-ai-engraving' ); ?></dt>
						<dd><?php echo esc_html( (string) count( $preset['fields'] ) ); ?></dd>
						<dt><?php esc_html_e( 'Min text height', 'storelly-ai-engraving' ); ?></dt>
						<dd><?php echo esc_html( $preset['min_text_height_mm'] . ' mm' ); ?></dd>
						<dt><?php esc_html_e( 'Default font', 'storelly-ai-engraving' ); ?></dt>
						<dd><?php echo esc_html( $font_info['label'] . ' (' . $font_info['stroke_type'] . ')' ); ?></dd>
					</dl>
					<p>
						<code>[storelly_ai_engraving preset="<?php echo esc_attr( $key ); ?>"]</code>
					</p>
				</article>
			<?php endforeach; ?>
		</div>

		<div class="slai-card">
			<h2><?php esc_html_e( 'Export / Import Presets JSON', 'storelly-ai-engraving' ); ?></h2>
			<p><?php esc_html_e( 'Export your 4 engraving presets as versioned JSON or import a customized preset bundle without needing AI.', 'storelly-ai-engraving' ); ?></p>
			<p class="slai-wizard-actions">
				<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=slai_export_presets' ), 'slai_export_presets' ) ); ?>">
					<?php esc_html_e( 'Export Presets JSON', 'storelly-ai-engraving' ); ?>
				</a>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=slai_reset_presets' ), 'slai_reset_presets' ) ); ?>">
					<?php esc_html_e( 'Reset to Factory Defaults', 'storelly-ai-engraving' ); ?>
				</a>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="slai_import_presets">
				<?php wp_nonce_field( 'slai_import_presets' ); ?>
				<label for="slai_presets_json"><strong><?php esc_html_e( 'Paste preset JSON to import:', 'storelly-ai-engraving' ); ?></strong></label>
				<textarea id="slai_presets_json" name="slai_presets_json" rows="6" class="large-text code" placeholder="<?php esc_attr_e( '{"schema_version":"1.0","presets":{...}}', 'storelly-ai-engraving' ); ?>"></textarea>
				<?php submit_button( __( 'Import Presets JSON', 'storelly-ai-engraving' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Tab 3: Storefront, Locale/RTL, Printcart API, and optional External AI settings.
	 */
	private function render_settings_tab() {
		?>
		<form method="post" action="options.php" class="slai-card">
			<?php
			settings_fields( 'slai_settings' );
			do_settings_sections( 'storelly-ai-engraving' );
			submit_button();
			?>
		</form>
		<?php
	}

	/**
	 * Tab 4: WooCommerce Order Engraving SVG Files (F10).
	 */
	private function render_orders_tab() {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_orders' ) ) {
			echo '<div class="slai-card"><p>' . esc_html__( 'Activate WooCommerce to manage and download per-order SVG engraving files.', 'storelly-ai-engraving' ) . '</p></div>';
			return;
		}

		$orders = wc_get_orders(
			array(
				'limit'   => 30,
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);

		$rows = array();
		foreach ( $orders as $order ) {
			foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
				$local_id  = (string) $item->get_meta( '_slai_local_design_id', true );
				$design_id = (string) $item->get_meta( __( 'Engraving Design ID', 'storelly-ai-engraving' ), true );
				if ( '' === $local_id && '' === $design_id ) {
					continue;
				}
				$rows[] = array(
					'order'   => $order,
					'item_id' => $item_id,
					'item'    => $item,
				);
			}
		}
		?>
		<div class="slai-card">
			<h2><?php esc_html_e( 'Order Engraving Files (SVG)', 'storelly-ai-engraving' ); ?></h2>
			<p><?php esc_html_e( 'Each confirmed WooCommerce order line item exports an exact millimeter-scaled SVG engraving file named {order}-{line}-{sku}.svg.', 'storelly-ai-engraving' ); ?></p>

			<?php if ( empty( $rows ) ) : ?>
				<p><em><?php esc_html_e( 'No WooCommerce orders with engraving files found yet. Place a test order on an enabled product to see its SVG here.', 'storelly-ai-engraving' ); ?></em></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Order', 'storelly-ai-engraving' ); ?></th>
							<th><?php esc_html_e( 'Product / SKU', 'storelly-ai-engraving' ); ?></th>
							<th><?php esc_html_e( 'Preset & Zone (mm)', 'storelly-ai-engraving' ); ?></th>
							<th><?php esc_html_e( 'Engraving Text', 'storelly-ai-engraving' ); ?></th>
							<th><?php esc_html_e( 'Status', 'storelly-ai-engraving' ); ?></th>
							<th><?php esc_html_e( 'Engraving File', 'storelly-ai-engraving' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<?php
							$order      = $row['order'];
							$item       = $row['item'];
							$item_id    = (int) $row['item_id'];
							$product    = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
							$sku        = $product && $product->get_sku() ? $product->get_sku() : '—';
							$preset_lbl = (string) $item->get_meta( __( 'Engraving Preset', 'storelly-ai-engraving' ), true );
							$zone_mm    = (string) $item->get_meta( __( 'Engraving Zone', 'storelly-ai-engraving' ), true );
							$text       = (string) $item->get_meta( __( 'Engraving Text', 'storelly-ai-engraving' ), true );
							$svg_url    = (string) $item->get_meta( __( 'Engraving SVG URL', 'storelly-ai-engraving' ), true );
							$local_id   = (string) $item->get_meta( '_slai_local_design_id', true );
							$cancelled  = $order->has_status( array( 'cancelled', 'trash' ) );
							?>
							<tr>
								<td>
									<strong>#<?php echo esc_html( $order->get_order_number() ); ?></strong>
								</td>
								<td>
									<?php echo esc_html( $item->get_name() ); ?><br>
									<small><?php echo esc_html( $sku ); ?></small>
								</td>
								<td>
									<?php echo esc_html( $preset_lbl ); ?><br>
									<small><?php echo esc_html( $zone_mm ); ?></small>
								</td>
								<td><?php echo esc_html( $text ); ?></td>
								<td><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></td>
								<td>
									<?php if ( $cancelled ) : ?>
										<em><?php esc_html_e( 'Disabled (cancelled)', 'storelly-ai-engraving' ); ?></em>
									<?php elseif ( '' !== $local_id ) : ?>
										<a class="button button-primary button-small" href="<?php echo esc_url( SLAI_WooCommerce::get_order_svg_download_url( $order->get_id(), $item_id ) ); ?>">
											<?php esc_html_e( 'Download SVG', 'storelly-ai-engraving' ); ?>
										</a>
									<?php endif; ?>
									<?php if ( '' !== $svg_url ) : ?>
										<a class="button button-small" href="<?php echo esc_url( $svg_url ); ?>" target="_blank" rel="noopener noreferrer">
											<?php esc_html_e( 'Printcart SVG', 'storelly-ai-engraving' ); ?>
										</a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Tab 5: Storelly Cloud connection (optional account pairing and Printcart token provisioning).
	 */
	private function render_cloud_tab() {
		$is_connected = SLAI_Cloud_Connect::is_connected();
		?>
		<div class="slai-card">
			<h2><?php esc_html_e( 'Storelly Cloud Connection', 'storelly-ai-engraving' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Connecting is optional. Every feature of this plugin works without a Storelly Cloud account. Connecting creates a Storelly store account and fills in your Printcart Store Unauth Token automatically.', 'storelly-ai-engraving' ); ?>
			</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Status', 'storelly-ai-engraving' ); ?></th>
					<td>
						<?php if ( $is_connected ) : ?>
							<span class="slai-badge slai-badge-ok"><?php esc_html_e( 'Connected', 'storelly-ai-engraving' ); ?></span>
							<p class="description">
								<?php
								/* translators: %s: store uuid prefix */
								printf( esc_html__( 'Connected to Storelly Cloud. (Store UUID: %s)', 'storelly-ai-engraving' ), esc_html( substr( SLAI_Cloud_Connect::get_store_uuid(), 0, 8 ) . '…' ) );
								?>
							</p>
							<p class="slai-cloud-actions">
								<button type="button" class="button button-link-delete" data-slai-cloud-disconnect>
									<?php esc_html_e( 'Disconnect Store', 'storelly-ai-engraving' ); ?>
								</button>
								<span class="spinner slai-cloud-spinner" data-slai-cloud-spinner></span>
							</p>
						<?php else : ?>
							<span class="slai-badge slai-badge-warn"><?php esc_html_e( 'Not connected', 'storelly-ai-engraving' ); ?></span>
							<p class="description"><?php esc_html_e( 'No data is sent until you click the button below.', 'storelly-ai-engraving' ); ?></p>
							<p class="slai-cloud-connect-row">
								<button type="button" class="button button-primary" data-slai-cloud-connect>
									<?php esc_html_e( 'Connect to Storelly Cloud', 'storelly-ai-engraving' ); ?>
								</button>
								<span class="spinner slai-cloud-spinner" data-slai-cloud-spinner></span>
							</p>
							<p class="description slai-cloud-consent">
								<?php
								printf(
									/* translators: 1: opening Terms link, 2: closing link, 3: opening Privacy link, 4: closing link */
									esc_html__( 'By clicking Connect, your site URL, store name, admin email, name, store base address, timezone, and store UUID are sent to Storelly Cloud (app.storelly.com) to create your store account. See the %1$sTerms of Service%2$s and %3$sPrivacy Policy%4$s.', 'storelly-ai-engraving' ),
									'<a href="https://storelly.com/terms" target="_blank" rel="noopener noreferrer">',
									'</a>',
									'<a href="https://storelly.com/privacy" target="_blank" rel="noopener noreferrer">',
									'</a>'
								);
								?>
							</p>
						<?php endif; ?>
						<p class="slai-wizard-status" data-slai-cloud-status aria-live="polite"></p>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}
}
