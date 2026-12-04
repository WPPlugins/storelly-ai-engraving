<?php
/**
 * WooCommerce integration and per-order SVG engraving file pipeline (F04, F09, F10, F11).
 *
 * Handles:
 * - HPOS compatibility declaration
 * - WooCommerce Product Data tab ("Storelly Engraving")
 * - Automatic storefront builder rendering on enabled products
 * - Nonce-verified AJAX design save with protected local SVG storage
 * - Cart validation, cart/checkout metadata, unique cart keys
 * - Order line item metadata & finalized per-order SVG file ({order}-{line}-{sku}.svg)
 * - Capability- & nonce-protected merchant SVG download (blocks guests and cancelled orders)
 *
 * @package Storelly_AI_Engraving
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Integrates Storelly AI Engraving with WooCommerce products, cart, checkout, and orders.
 */
final class SLAI_WooCommerce {

	/**
	 * Reference to main plugin instance for builder rendering.
	 *
	 * @var Storelly_AI_Engraving
	 */
	private $plugin;

	/**
	 * Constructor — registers AJAX, download, and WooCommerce hooks.
	 *
	 * @param Storelly_AI_Engraving $plugin Main plugin instance.
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;

		// Declare HPOS (Custom Order Tables) compatibility early.
		add_action( 'before_woocommerce_init', array( $this, 'declare_hpos_compatibility' ) );

		// AJAX endpoint to persist engraving SVG & specs before adding to cart.
		add_action( 'wp_ajax_slai_save_design', array( $this, 'handle_ajax_save_design' ) );
		add_action( 'wp_ajax_nopriv_slai_save_design', array( $this, 'handle_ajax_save_design' ) );

		// Authenticated merchant SVG download handler.
		add_action( 'admin_post_slai_download_order_svg', array( $this, 'handle_download_order_svg' ) );
		add_action( 'admin_post_nopriv_slai_download_order_svg', array( $this, 'deny_unauthenticated_download' ) );

		// Wire WooCommerce hooks once plugins are loaded.
		add_action( 'plugins_loaded', array( $this, 'init_woocommerce_hooks' ) );
	}

	/**
	 * Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
	 */
	public function declare_hpos_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SLAI_PLUGIN_FILE, true );
		}
	}

	/**
	 * Register WooCommerce product, cart, checkout, and order hooks when WooCommerce is active.
	 */
	public function init_woocommerce_hooks() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Product Data tab in wp-admin.
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_product_data_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_product_data_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_meta' ) );

		// Auto-render engraving builder on enabled WooCommerce single product pages.
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'render_product_builder' ), 20 );

		// Cart validation, persistence, uniqueness, and display.
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_add_to_cart' ), 10, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_cart_item_data' ), 10, 3 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( $this, 'get_cart_item_from_session' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'display_cart_item_data' ), 10, 2 );

		// Order line item metadata & order-scoped SVG finalization (Classic + Blocks + programmatic checkout).
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'save_order_item_meta' ), 10, 4 );
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'finalize_order_svg_files' ), 20, 1 );
		add_action( 'woocommerce_checkout_order_created', array( $this, 'finalize_order_svg_files' ), 20, 1 );
		add_action( 'woocommerce_order_status_processing', array( $this, 'finalize_order_svg_files' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'finalize_order_svg_files' ), 20, 1 );

		// Admin order line item display with download button & engraving specs.
		add_action( 'woocommerce_after_order_itemmeta', array( $this, 'display_order_item_meta' ), 10, 3 );
	}

	// -------------------------------------------------------------------------
	// Protected Upload Storage Helpers (WP_Filesystem)
	// -------------------------------------------------------------------------

	/**
	 * Ensure the protected engraving storage directory exists and return its path.
	 *
	 * @param string $subdir Subdirectory name ('designs' or 'orders').
	 * @return string|\WP_Error Absolute directory path with trailing slash.
	 */
	public static function ensure_storage_dir( $subdir ) {
		$subdir = sanitize_key( $subdir );
		if ( ! in_array( $subdir, array( 'designs', 'orders' ), true ) ) {
			$subdir = 'designs';
		}

		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return new WP_Error( 'slai_upload_dir_error', $uploads['error'] );
		}

		$base_dir = trailingslashit( $uploads['basedir'] ) . 'storelly-ai-engraving/';
		$target   = $base_dir . $subdir . '/';

		if ( ! wp_mkdir_p( $target ) ) {
			return new WP_Error(
				'slai_mkdir_failed',
				__( 'Could not create engraving storage directory.', 'storelly-ai-engraving' )
			);
		}

		$wp_filesystem = self::get_filesystem();
		if ( is_wp_error( $wp_filesystem ) ) {
			return $wp_filesystem;
		}

		// Protect directory from direct unauthenticated browsing (TC-F10-7).
		$htaccess = $base_dir . '.htaccess';
		if ( ! $wp_filesystem->exists( $htaccess ) ) {
			$wp_filesystem->put_contents( $htaccess, "Deny from all\n", FS_CHMOD_FILE );
		}

		foreach ( array( $base_dir, $target ) as $dir ) {
			$index_file = $dir . 'index.php';
			if ( ! $wp_filesystem->exists( $index_file ) ) {
				$wp_filesystem->put_contents( $index_file, "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
			}
		}

		return $target;
	}

	/**
	 * Initialize and return WP_Filesystem_Base.
	 *
	 * @return \WP_Filesystem_Base|\WP_Error
	 */
	public static function get_filesystem() {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! $wp_filesystem ) {
			WP_Filesystem();
		}

		if ( ! $wp_filesystem ) {
			return new WP_Error( 'slai_fs_unavailable', __( 'WordPress filesystem is unavailable.', 'storelly-ai-engraving' ) );
		}

		return $wp_filesystem;
	}

	// -------------------------------------------------------------------------
	// AJAX Design Save (Storefront → Local Protected SVG + Optional Printcart ID)
	// -------------------------------------------------------------------------

	/**
	 * Persist a customer's engraving design as a physical-mm SVG file + JSON payload.
	 */
	public function handle_ajax_save_design() {
		check_ajax_referer( 'slai_save_design', 'nonce' );

		$preset_key = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : 'wood_board';
		$preset     = SLAI_Presets::get_preset( $preset_key );
		$materials  = SLAI_Presets::get_materials();

		$material = isset( $_POST['material'] ) ? sanitize_key( wp_unslash( $_POST['material'] ) ) : $preset['default_material'];
		if ( ! isset( $materials[ $material ] ) ) {
			$material = $preset['default_material'];
		}

		$font   = isset( $_POST['font'] ) ? SLAI_Presets::normalize_font_key( sanitize_key( wp_unslash( $_POST['font'] ) ) ) : $preset['default_font'];
		$locale = isset( $_POST['locale'] ) ? SLAI_I18n::resolve_language( sanitize_text_field( wp_unslash( $_POST['locale'] ) ) ) : SLAI_I18n::resolve_language();

		$zone_w = isset( $_POST['zone_width_mm'] ) ? floatval( sanitize_text_field( wp_unslash( $_POST['zone_width_mm'] ) ) ) : (float) $preset['zone_width_mm'];
		$zone_h = isset( $_POST['zone_height_mm'] ) ? floatval( sanitize_text_field( wp_unslash( $_POST['zone_height_mm'] ) ) ) : (float) $preset['zone_height_mm'];
		$margin = isset( $_POST['margin_mm'] ) ? floatval( sanitize_text_field( wp_unslash( $_POST['margin_mm'] ) ) ) : (float) $preset['margin_mm'];

		$zone_w = max( 10.0, min( 1000.0, round( $zone_w, 2 ) ) );
		$zone_h = max( 10.0, min( 1000.0, round( $zone_h, 2 ) ) );
		$margin = max( 1.0, min( min( $zone_w, $zone_h ) * 0.35, round( $margin, 2 ) ) );

		$raw_lines = array();
		if ( isset( $_POST['lines'] ) && is_array( $_POST['lines'] ) ) {
			$posted_lines = array_map( 'sanitize_text_field', wp_unslash( $_POST['lines'] ) );
			foreach ( $preset['fields'] as $idx => $field ) {
				$val = isset( $posted_lines[ $idx ] ) ? trim( (string) $posted_lines[ $idx ] ) : '';
				if ( function_exists( 'mb_substr' ) ) {
					$val = mb_substr( $val, 0, (int) $field['max_chars'] );
				} else {
					$val = substr( $val, 0, (int) $field['max_chars'] );
				}
				$raw_lines[ $idx ] = $val;
			}
		}

		// Require line 1 to be non-empty (TC-F09-3).
		if ( empty( $raw_lines[0] ) ) {
			wp_send_json_error(
				array( 'message' => SLAI_I18n::t( 'required_error', $locale ) ),
				400
			);
		}

		$printcart_design_id = isset( $_POST['printcart_design_id'] ) ? sanitize_text_field( wp_unslash( $_POST['printcart_design_id'] ) ) : '';
		$printcart_svg_url   = isset( $_POST['printcart_svg_url'] ) ? esc_url_raw( wp_unslash( $_POST['printcart_svg_url'] ) ) : '';

		if ( strlen( $printcart_design_id ) > 191 ) {
			$printcart_design_id = substr( $printcart_design_id, 0, 191 );
		}

		$payload = array(
			'preset'              => $preset['id'],
			'material'            => $material,
			'font'                => $font,
			'zone_width_mm'       => $zone_w,
			'zone_height_mm'      => $zone_h,
			'margin_mm'           => $margin,
			'lines'               => $raw_lines,
			'locale'              => $locale,
			'printcart_design_id' => $printcart_design_id,
			'printcart_svg_url'   => $printcart_svg_url,
		);

		$saved = self::store_design_draft( $payload );
		if ( is_wp_error( $saved ) ) {
			wp_send_json_error( array( 'message' => $saved->get_error_message() ), 500 );
		}

		wp_send_json_success( $saved );
	}

	/**
	 * Save a validated engraving design SVG + JSON manifest in protected storage.
	 *
	 * @param array<string, mixed> $payload Validated design payload.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function store_design_draft( $payload ) {
		$dir = self::ensure_storage_dir( 'designs' );
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		$fs = self::get_filesystem();
		if ( is_wp_error( $fs ) ) {
			return $fs;
		}

		$layout          = SLAI_Presets::compute_layout( $payload );
		$svg             = SLAI_Presets::build_engraving_svg( $payload );
		$local_design_id = 'slai_' . wp_generate_uuid4();

		$manifest = array(
			'local_design_id'     => $local_design_id,
			'created_at'          => gmdate( 'c' ),
			'preset'              => $layout['preset_id'],
			'material'            => sanitize_key( (string) $payload['material'] ),
			'font'                => SLAI_Presets::normalize_font_key( (string) $payload['font'] ),
			'zone_width_mm'       => $layout['zone_width_mm'],
			'zone_height_mm'      => $layout['zone_height_mm'],
			'margin_mm'           => $layout['margin_mm'],
			'min_text_height_mm'  => $layout['min_text_height_mm'],
			'actual_min_mm'       => $layout['actual_min_mm'],
			'min_height_warning'  => $layout['min_height_warning'],
			'lines'               => array_values( array_filter( (array) $payload['lines'], 'strlen' ) ),
			'locale'              => isset( $payload['locale'] ) ? SLAI_I18n::resolve_language( (string) $payload['locale'] ) : 'en',
			'printcart_design_id' => isset( $payload['printcart_design_id'] ) ? sanitize_text_field( (string) $payload['printcart_design_id'] ) : '',
			'printcart_svg_url'   => isset( $payload['printcart_svg_url'] ) ? esc_url_raw( (string) $payload['printcart_svg_url'] ) : '',
		);

		$svg_written  = $fs->put_contents( $dir . $local_design_id . '.svg', $svg, FS_CHMOD_FILE );
		$json_written = $fs->put_contents( $dir . $local_design_id . '.json', wp_json_encode( $manifest ), FS_CHMOD_FILE );

		if ( ! $svg_written || ! $json_written ) {
			return new WP_Error(
				'slai_write_failed',
				__( 'Could not save the engraving SVG file to storage.', 'storelly-ai-engraving' )
			);
		}

		return array(
			'local_design_id' => $local_design_id,
			'design_id'       => '' !== $manifest['printcart_design_id'] ? $manifest['printcart_design_id'] : $local_design_id,
			'svg_url'         => $manifest['printcart_svg_url'],
			'layout'          => $layout,
			'manifest'        => $manifest,
		);
	}

	/**
	 * Load a saved draft design manifest by its local_design_id.
	 *
	 * @param string $local_design_id Design ID (`slai_<uuid>`).
	 * @return array<string, mixed>|null
	 */
	public static function load_design_manifest( $local_design_id ) {
		if ( ! preg_match( '/^slai_[a-f0-9\-]{36}$/', (string) $local_design_id ) ) {
			return null;
		}

		$dir = self::ensure_storage_dir( 'designs' );
		if ( is_wp_error( $dir ) ) {
			return null;
		}

		$fs   = self::get_filesystem();
		$file = $dir . $local_design_id . '.json';
		if ( is_wp_error( $fs ) || ! $fs->exists( $file ) ) {
			return null;
		}

		$raw  = $fs->get_contents( $file );
		$data = json_decode( (string) $raw, true );
		return is_array( $data ) ? $data : null;
	}

	// -------------------------------------------------------------------------
	// WooCommerce Product Data Panel & Storefront Auto-Rendering
	// -------------------------------------------------------------------------

	/**
	 * Add the "Storelly Engraving" tab to the WooCommerce Product Data metabox.
	 *
	 * @param array<string, mixed> $tabs Existing tabs.
	 * @return array<string, mixed>
	 */
	public function add_product_data_tab( $tabs ) {
		$tabs['slai_engraving'] = array(
			'label'    => __( 'Storelly Engraving', 'storelly-ai-engraving' ),
			'target'   => 'slai_engraving_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 65,
		);
		return $tabs;
	}

	/**
	 * Render product-level engraving fields inside the WooCommerce Product Data panel.
	 */
	public function render_product_data_panel() {
		global $post;
		if ( ! $post ) {
			return;
		}

		$product_id = $post->ID;
		$enabled    = get_post_meta( $product_id, '_slai_enabled', true );
		$required   = get_post_meta( $product_id, '_slai_required', true );
		$preset_key = get_post_meta( $product_id, '_slai_preset', true );
		$material   = get_post_meta( $product_id, '_slai_material', true );
		$font       = get_post_meta( $product_id, '_slai_font', true );
		$mode       = get_post_meta( $product_id, '_slai_mode', true );
		$zone_w     = get_post_meta( $product_id, '_slai_zone_width_mm', true );
		$zone_h     = get_post_meta( $product_id, '_slai_zone_height_mm', true );
		$margin     = get_post_meta( $product_id, '_slai_zone_margin_mm', true );
		$pc_id      = get_post_meta( $product_id, '_slai_printcart_product_id', true );

		$preset_key = SLAI_Presets::is_valid_preset( $preset_key ) ? $preset_key : 'wood_board';
		$preset     = SLAI_Presets::get_preset( $preset_key );

		if ( '' === $required ) {
			$required = 'yes';
		}

		$preset_options = array();
		foreach ( SLAI_Presets::get_presets() as $key => $item ) {
			$preset_options[ $key ] = SLAI_I18n::t( $item['label_key'] );
		}

		$material_options = array();
		foreach ( SLAI_Presets::get_materials() as $key => $item ) {
			$material_options[ $key ] = SLAI_I18n::t( 'material_' . $key );
		}

		$font_options = array();
		foreach ( SLAI_Presets::get_fonts() as $key => $item ) {
			$tag                  = 'single-line' === $item['stroke_type'] ? __( 'Single-line', 'storelly-ai-engraving' ) : __( 'Outline', 'storelly-ai-engraving' );
			$font_options[ $key ] = $item['label'] . ' (' . $tag . ')';
		}
		?>
		<div id="slai_engraving_product_data" class="panel woocommerce_options_panel">
			<div class="options_group">
				<?php
				wp_nonce_field( 'slai_save_product_meta', 'slai_product_meta_nonce' );

				woocommerce_wp_checkbox(
					array(
						'id'          => '_slai_enabled',
						'label'       => __( 'Enable engraving fields', 'storelly-ai-engraving' ),
						'description' => __( 'Display the live engraving customizer on this product page.', 'storelly-ai-engraving' ),
						'value'       => 'yes' === $enabled ? 'yes' : 'no',
					)
				);

				woocommerce_wp_checkbox(
					array(
						'id'          => '_slai_required',
						'label'       => __( 'Require confirmed design', 'storelly-ai-engraving' ),
						'description' => __( 'Require the buyer to confirm their engraving before adding to cart.', 'storelly-ai-engraving' ),
						'value'       => 'no' === $required ? 'no' : 'yes',
					)
				);

				woocommerce_wp_select(
					array(
						'id'      => '_slai_preset',
						'label'   => __( 'Engraving preset', 'storelly-ai-engraving' ),
						'options' => $preset_options,
						'value'   => $preset_key,
					)
				);

				woocommerce_wp_select(
					array(
						'id'      => '_slai_material',
						'label'   => __( 'Default material', 'storelly-ai-engraving' ),
						'options' => $material_options,
						'value'   => '' !== $material ? $material : $preset['default_material'],
					)
				);

				woocommerce_wp_select(
					array(
						'id'      => '_slai_font',
						'label'   => __( 'Default engraving font', 'storelly-ai-engraving' ),
						'options' => $font_options,
						'value'   => '' !== $font ? SLAI_Presets::normalize_font_key( $font ) : $preset['default_font'],
					)
				);

				woocommerce_wp_select(
					array(
						'id'      => '_slai_mode',
						'label'   => __( 'Experience mode', 'storelly-ai-engraving' ),
						'options' => array(
							'simple' => __( 'Simple (product page fields only)', 'storelly-ai-engraving' ),
							'guided' => __( 'Guided (fields + Advanced editing link)', 'storelly-ai-engraving' ),
							'full'   => __( 'Full (show all customization controls)', 'storelly-ai-engraving' ),
						),
						'value'   => '' !== $mode ? $mode : 'simple',
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'                => '_slai_zone_width_mm',
						'label'             => __( 'Engraving zone width (mm)', 'storelly-ai-engraving' ),
						'type'              => 'number',
						'custom_attributes' => array(
							'step' => '0.5',
							'min'  => '10',
							'max'  => '1000',
						),
						'value'             => '' !== $zone_w ? $zone_w : $preset['zone_width_mm'],
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'                => '_slai_zone_height_mm',
						'label'             => __( 'Engraving zone height (mm)', 'storelly-ai-engraving' ),
						'type'              => 'number',
						'custom_attributes' => array(
							'step' => '0.5',
							'min'  => '10',
							'max'  => '1000',
						),
						'value'             => '' !== $zone_h ? $zone_h : $preset['zone_height_mm'],
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'                => '_slai_zone_margin_mm',
						'label'             => __( 'Safe margin (mm)', 'storelly-ai-engraving' ),
						'type'              => 'number',
						'custom_attributes' => array(
							'step' => '0.5',
							'min'  => '1',
							'max'  => '100',
						),
						'value'             => '' !== $margin ? $margin : $preset['margin_mm'],
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'          => '_slai_printcart_product_id',
						'label'       => __( 'Printcart Product ID (optional)', 'storelly-ai-engraving' ),
						'description' => __( 'Optional matching Printcart Product ID for syncing designs to Printcart Core API.', 'storelly-ai-engraving' ),
						'desc_tip'    => true,
						'value'       => $pc_id,
					)
				);
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Save product-level engraving settings.
	 *
	 * @param int $product_id Product ID.
	 */
	public function save_product_meta( $product_id ) {
		if (
			! isset( $_POST['slai_product_meta_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['slai_product_meta_nonce'] ) ), 'slai_save_product_meta' )
		) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}

		$enabled  = isset( $_POST['_slai_enabled'] ) ? 'yes' : 'no';
		$required = isset( $_POST['_slai_required'] ) ? 'yes' : 'no';
		$preset   = isset( $_POST['_slai_preset'] ) ? sanitize_key( wp_unslash( $_POST['_slai_preset'] ) ) : 'wood_board';
		$preset   = SLAI_Presets::is_valid_preset( $preset ) ? $preset : 'wood_board';

		$materials = SLAI_Presets::get_materials();
		$material  = isset( $_POST['_slai_material'] ) ? sanitize_key( wp_unslash( $_POST['_slai_material'] ) ) : 'wood';
		$material  = isset( $materials[ $material ] ) ? $material : 'wood';

		$font  = isset( $_POST['_slai_font'] ) ? SLAI_Presets::normalize_font_key( sanitize_key( wp_unslash( $_POST['_slai_font'] ) ) ) : 'classic_single';
		$modes = array( 'simple', 'guided', 'full' );
		$mode  = isset( $_POST['_slai_mode'] ) ? sanitize_key( wp_unslash( $_POST['_slai_mode'] ) ) : 'simple';
		$mode  = in_array( $mode, $modes, true ) ? $mode : 'simple';

		$zone_w = isset( $_POST['_slai_zone_width_mm'] ) ? max( 10.0, min( 1000.0, round( floatval( sanitize_text_field( wp_unslash( $_POST['_slai_zone_width_mm'] ) ) ), 2 ) ) ) : 180.0;
		$zone_h = isset( $_POST['_slai_zone_height_mm'] ) ? max( 10.0, min( 1000.0, round( floatval( sanitize_text_field( wp_unslash( $_POST['_slai_zone_height_mm'] ) ) ), 2 ) ) ) : 110.0;
		$margin = isset( $_POST['_slai_zone_margin_mm'] ) ? max( 1.0, min( 100.0, round( floatval( sanitize_text_field( wp_unslash( $_POST['_slai_zone_margin_mm'] ) ) ), 2 ) ) ) : 10.0;
		$pc_id  = isset( $_POST['_slai_printcart_product_id'] ) ? sanitize_text_field( wp_unslash( $_POST['_slai_printcart_product_id'] ) ) : '';

		update_post_meta( $product_id, '_slai_enabled', $enabled );
		update_post_meta( $product_id, '_slai_required', $required );
		update_post_meta( $product_id, '_slai_preset', $preset );
		update_post_meta( $product_id, '_slai_material', $material );
		update_post_meta( $product_id, '_slai_font', $font );
		update_post_meta( $product_id, '_slai_mode', $mode );
		update_post_meta( $product_id, '_slai_zone_width_mm', $zone_w );
		update_post_meta( $product_id, '_slai_zone_height_mm', $zone_h );
		update_post_meta( $product_id, '_slai_zone_margin_mm', $margin );
		update_post_meta( $product_id, '_slai_printcart_product_id', $pc_id );
	}

	/**
	 * Auto-render the engraving builder inside the WooCommerce Add-to-Cart form on enabled products.
	 */
	public function render_product_builder() {
		global $product;

		if ( '1' !== (string) get_option( 'slai_storefront_enabled', '1' ) ) {
			return;
		}

		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return;
		}

		$product_id = $product->get_id();
		if ( 'yes' !== get_post_meta( $product_id, '_slai_enabled', true ) ) {
			return;
		}

		$atts = array(
			'product_id'     => (string) get_post_meta( $product_id, '_slai_printcart_product_id', true ),
			'wc_product_id'  => $product_id,
			'preset'         => (string) get_post_meta( $product_id, '_slai_preset', true ),
			'material'       => (string) get_post_meta( $product_id, '_slai_material', true ),
			'font'           => (string) get_post_meta( $product_id, '_slai_font', true ),
			'mode'           => (string) get_post_meta( $product_id, '_slai_mode', true ),
			'zone_width_mm'  => (string) get_post_meta( $product_id, '_slai_zone_width_mm', true ),
			'zone_height_mm' => (string) get_post_meta( $product_id, '_slai_zone_height_mm', true ),
			'margin_mm'      => (string) get_post_meta( $product_id, '_slai_zone_margin_mm', true ),
			'required'       => 'no' === get_post_meta( $product_id, '_slai_required', true ) ? '0' : '1',
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_builder escapes all HTML attributes and text internally.
		echo $this->plugin->render_builder( $atts );
	}

	// -------------------------------------------------------------------------
	// WooCommerce Cart & Checkout Hooks
	// -------------------------------------------------------------------------

	/**
	 * Prevent adding an engraving-required product to cart without a confirmed design.
	 *
	 * @param bool $passed     Existing validation status.
	 * @param int  $product_id WooCommerce product ID.
	 * @param int  $quantity   Requested quantity.
	 * @return bool
	 */
	public function validate_add_to_cart( $passed, $product_id, $quantity ) {
		if ( ! $passed ) {
			return $passed;
		}

		$product_requires = (
			'1' === (string) get_option( 'slai_storefront_enabled', '1' )
			&& 'yes' === get_post_meta( $product_id, '_slai_enabled', true )
			&& 'no' !== get_post_meta( $product_id, '_slai_required', true )
		);

		$post_requires = isset( $_POST['slai_required'] )
			&& is_string( $_POST['slai_required'] )
			&& '1' === sanitize_text_field( wp_unslash( $_POST['slai_required'] ) );

		if ( ! $product_requires && ! $post_requires ) {
			return $passed;
		}

		if (
			! isset( $_POST['slai_nonce'] )
			|| ! is_string( $_POST['slai_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['slai_nonce'] ) ), 'slai_save_design' )
		) {
			wc_add_notice(
				SLAI_I18n::t( 'confirm_before_cart' ),
				'error'
			);
			return false;
		}

		$local_id  = isset( $_POST['slai_local_design_id'] ) && is_string( $_POST['slai_local_design_id'] ) ? sanitize_text_field( wp_unslash( $_POST['slai_local_design_id'] ) ) : '';
		$design_id = isset( $_POST['slai_design_id'] ) && is_string( $_POST['slai_design_id'] ) ? sanitize_text_field( wp_unslash( $_POST['slai_design_id'] ) ) : '';

		if ( ( '' === $local_id && '' === $design_id ) || strlen( $design_id ) > 191 ) {
			wc_add_notice(
				SLAI_I18n::t( 'confirm_before_cart' ),
				'error'
			);
			return false;
		}

		// When a local design ID is supplied, verify its saved manifest exists.
		if ( '' !== $local_id && null === self::load_design_manifest( $local_id ) ) {
			wc_add_notice(
				SLAI_I18n::t( 'confirm_before_cart' ),
				'error'
			);
			return false;
		}

		return true;
	}

	/**
	 * Attach confirmed engraving metadata onto the WooCommerce cart item.
	 *
	 * @param array<string, mixed> $cart_item_data Existing cart item data.
	 * @param int                  $product_id     Product ID.
	 * @param int                  $variation_id   Variation ID.
	 * @return array<string, mixed>
	 */
	public function add_cart_item_data( $cart_item_data, $product_id, $variation_id ) {
		if (
			! isset( $_POST['slai_nonce'] )
			|| ! is_string( $_POST['slai_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['slai_nonce'] ) ), 'slai_save_design' )
		) {
			return $cart_item_data;
		}

		$local_id  = isset( $_POST['slai_local_design_id'] ) && is_string( $_POST['slai_local_design_id'] ) ? sanitize_text_field( wp_unslash( $_POST['slai_local_design_id'] ) ) : '';
		$design_id = isset( $_POST['slai_design_id'] ) && is_string( $_POST['slai_design_id'] ) ? sanitize_text_field( wp_unslash( $_POST['slai_design_id'] ) ) : '';
		$svg_url   = isset( $_POST['slai_svg_url'] ) && is_string( $_POST['slai_svg_url'] ) ? esc_url_raw( wp_unslash( $_POST['slai_svg_url'] ) ) : '';

		if ( '' === $local_id && '' === $design_id ) {
			return $cart_item_data;
		}
		if ( strlen( $design_id ) > 191 ) {
			return $cart_item_data;
		}

		$manifest = '' !== $local_id ? self::load_design_manifest( $local_id ) : null;
		if ( $manifest ) {
			$cart_item_data['slai_local_design_id'] = $local_id;
			$cart_item_data['slai_preset']          = $manifest['preset'];
			$cart_item_data['slai_material']        = $manifest['material'];
			$cart_item_data['slai_font']            = $manifest['font'];
			$cart_item_data['slai_zone_mm']         = $manifest['zone_width_mm'] . ' × ' . $manifest['zone_height_mm'] . ' mm';
			$cart_item_data['slai_lines']           = $manifest['lines'];
			$cart_item_data['slai_warning']         = ! empty( $manifest['min_height_warning'] ) ? '1' : '';

			if ( '' === $design_id ) {
				$design_id = '' !== $manifest['printcart_design_id'] ? $manifest['printcart_design_id'] : $local_id;
			}
			if ( '' === $svg_url && ! empty( $manifest['printcart_svg_url'] ) ) {
				$svg_url = $manifest['printcart_svg_url'];
			}
		}

		$cart_item_data['slai_design_id']  = $design_id;
		$cart_item_data['slai_svg_url']    = $svg_url;
		$cart_item_data['slai_unique_key'] = md5( $local_id . '|' . $design_id . '|' . wp_json_encode( isset( $cart_item_data['slai_lines'] ) ? $cart_item_data['slai_lines'] : array() ) );

		return $cart_item_data;
	}

	/**
	 * Restore engraving fields when WooCommerce loads cart items from session.
	 *
	 * @param array<string, mixed> $cart_item    Cart item.
	 * @param array<string, mixed> $session_data Session item data.
	 * @return array<string, mixed>
	 */
	public function get_cart_item_from_session( $cart_item, $session_data ) {
		$keys = array(
			'slai_local_design_id',
			'slai_design_id',
			'slai_svg_url',
			'slai_preset',
			'slai_material',
			'slai_font',
			'slai_zone_mm',
			'slai_lines',
			'slai_warning',
			'slai_unique_key',
		);

		foreach ( $keys as $key ) {
			if ( isset( $session_data[ $key ] ) ) {
				$cart_item[ $key ] = $session_data[ $key ];
			}
		}

		return $cart_item;
	}

	/**
	 * Display engraving specs in the WooCommerce cart and checkout table.
	 *
	 * @param array<int, array<string, string>> $item_data Existing display rows.
	 * @param array<string, mixed>              $cart_item Cart item array.
	 * @return array<int, array<string, string>>
	 */
	public function display_cart_item_data( $item_data, $cart_item ) {
		if ( ! empty( $cart_item['slai_preset'] ) ) {
			$preset      = SLAI_Presets::get_preset( $cart_item['slai_preset'] );
			$item_data[] = array(
				'key'   => __( 'Engraving Preset', 'storelly-ai-engraving' ),
				'value' => esc_html( SLAI_I18n::t( $preset['label_key'] ) ),
			);
		}

		if ( ! empty( $cart_item['slai_material'] ) ) {
			$item_data[] = array(
				'key'   => __( 'Engraving Material', 'storelly-ai-engraving' ),
				'value' => esc_html( SLAI_I18n::t( 'material_' . $cart_item['slai_material'] ) ),
			);
		}

		if ( ! empty( $cart_item['slai_zone_mm'] ) ) {
			$item_data[] = array(
				'key'   => __( 'Engraving Zone', 'storelly-ai-engraving' ),
				'value' => esc_html( $cart_item['slai_zone_mm'] ),
			);
		}

		if ( ! empty( $cart_item['slai_lines'] ) && is_array( $cart_item['slai_lines'] ) ) {
			$item_data[] = array(
				'key'   => __( 'Engraving Text', 'storelly-ai-engraving' ),
				'value' => esc_html( implode( ' / ', $cart_item['slai_lines'] ) ),
			);
		}

		if ( ! empty( $cart_item['slai_design_id'] ) ) {
			$item_data[] = array(
				'key'   => __( 'Engraving Design', 'storelly-ai-engraving' ),
				'value' => esc_html( $cart_item['slai_design_id'] ),
			);
		}

		if ( ! empty( $cart_item['slai_svg_url'] ) ) {
			$item_data[] = array(
				'key'   => __( 'Engraving SVG', 'storelly-ai-engraving' ),
				'value' => '<a href="' . esc_url( $cart_item['slai_svg_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View artwork', 'storelly-ai-engraving' ) . '</a>',
			);
		}

		return $item_data;
	}

	/**
	 * Copy engraving metadata from cart item onto the WooCommerce order line item.
	 *
	 * @param \WC_Order_Item_Product $item          Order line item.
	 * @param string                 $cart_item_key Cart item key.
	 * @param array<string, mixed>   $values        Cart item values.
	 * @param \WC_Order              $order         Order object.
	 */
	public function save_order_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( empty( $values['slai_design_id'] ) && empty( $values['slai_local_design_id'] ) ) {
			return;
		}

		if ( ! empty( $values['slai_local_design_id'] ) ) {
			$item->add_meta_data( '_slai_local_design_id', sanitize_text_field( (string) $values['slai_local_design_id'] ), true );
		}

		if ( ! empty( $values['slai_preset'] ) ) {
			$preset = SLAI_Presets::get_preset( $values['slai_preset'] );
			$item->add_meta_data( '_slai_preset', $preset['id'], true );
			$item->add_meta_data( __( 'Engraving Preset', 'storelly-ai-engraving' ), SLAI_I18n::t( $preset['label_key'] ), true );
		}

		if ( ! empty( $values['slai_material'] ) ) {
			$item->add_meta_data( '_slai_material', sanitize_key( (string) $values['slai_material'] ), true );
			$item->add_meta_data( __( 'Engraving Material', 'storelly-ai-engraving' ), SLAI_I18n::t( 'material_' . $values['slai_material'] ), true );
		}

		if ( ! empty( $values['slai_zone_mm'] ) ) {
			$item->add_meta_data( '_slai_zone_mm', sanitize_text_field( (string) $values['slai_zone_mm'] ), true );
			$item->add_meta_data( __( 'Engraving Zone', 'storelly-ai-engraving' ), sanitize_text_field( (string) $values['slai_zone_mm'] ), true );
		}

		if ( ! empty( $values['slai_font'] ) ) {
			$fonts = SLAI_Presets::get_fonts();
			$fk    = SLAI_Presets::normalize_font_key( (string) $values['slai_font'] );
			$item->add_meta_data( '_slai_font', $fk, true );
			$item->add_meta_data( __( 'Engraving Font', 'storelly-ai-engraving' ), $fonts[ $fk ]['label'] . ' (' . $fonts[ $fk ]['stroke_type'] . ')', true );
		}

		if ( ! empty( $values['slai_lines'] ) && is_array( $values['slai_lines'] ) ) {
			$clean_lines = array_values( array_map( 'sanitize_text_field', $values['slai_lines'] ) );
			$item->add_meta_data( '_slai_lines', wp_json_encode( $clean_lines ), true );
			$item->add_meta_data( __( 'Engraving Text', 'storelly-ai-engraving' ), implode( ' | ', $clean_lines ), true );
		}

		if ( ! empty( $values['slai_warning'] ) ) {
			$item->add_meta_data( '_slai_warning', '1', true );
		}

		if ( ! empty( $values['slai_design_id'] ) ) {
			$item->add_meta_data( __( 'Engraving Design ID', 'storelly-ai-engraving' ), sanitize_text_field( (string) $values['slai_design_id'] ), true );
		}

		if ( ! empty( $values['slai_svg_url'] ) ) {
			$item->add_meta_data( __( 'Engraving SVG URL', 'storelly-ai-engraving' ), esc_url_raw( (string) $values['slai_svg_url'] ), true );
		}
	}

	/**
	 * Finalize order-scoped SVG engraving files for every engraving line item in an order.
	 *
	 * Generates `{order_number}-{item_id}-{sku}.svg` in protected order storage so
	 * every order item has an immutable, exact-mm SVG file bound to that order (F10).
	 *
	 * @param \WC_Order|int $order Order object or ID.
	 */
	public function finalize_order_svg_files( $order ) {
		if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( (int) $order );
		}
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			self::ensure_order_item_svg_file( $order, $item );
		}
	}

	/**
	 * Ensure a finalized order-specific SVG file exists on disk for a line item.
	 *
	 * @param \WC_Order              $order Order object.
	 * @param \WC_Order_Item_Product $item  Line item object.
	 * @return string|\WP_Error Relative filename inside `orders/` directory, or WP_Error.
	 */
	public static function ensure_order_item_svg_file( $order, $item ) {
		$local_id = (string) $item->get_meta( '_slai_local_design_id', true );
		$existing = (string) $item->get_meta( '_slai_order_svg_file', true );

		$orders_dir = self::ensure_storage_dir( 'orders' );
		if ( is_wp_error( $orders_dir ) ) {
			return $orders_dir;
		}

		$fs = self::get_filesystem();
		if ( is_wp_error( $fs ) ) {
			return $fs;
		}

		if ( '' !== $existing && $fs->exists( $orders_dir . basename( $existing ) ) ) {
			return basename( $existing );
		}

		$manifest = '' !== $local_id ? self::load_design_manifest( $local_id ) : null;
		if ( ! $manifest ) {
			// Reconstruct from item meta if draft file was pruned.
			$raw_lines = json_decode( (string) $item->get_meta( '_slai_lines', true ), true );
			if ( ! is_array( $raw_lines ) || empty( $raw_lines ) ) {
				return new WP_Error( 'slai_no_engraving_data', __( 'No engraving data found for this order line item.', 'storelly-ai-engraving' ) );
			}
			$preset_key = (string) $item->get_meta( '_slai_preset', true );
			$preset     = SLAI_Presets::get_preset( $preset_key );
			$manifest   = array(
				'preset'         => $preset['id'],
				'material'       => (string) $item->get_meta( '_slai_material', true ) ?: $preset['default_material'],
				'font'           => (string) $item->get_meta( '_slai_font', true ) ?: $preset['default_font'],
				'zone_width_mm'  => (float) $preset['zone_width_mm'],
				'zone_height_mm' => (float) $preset['zone_height_mm'],
				'margin_mm'      => (float) $preset['margin_mm'],
				'lines'          => $raw_lines,
				'locale'         => 'en',
			);
		}

		$product      = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
		$sku          = $product && $product->get_sku() ? $product->get_sku() : 'product-' . $item->get_product_id();
		$order_number = $order->get_order_number();
		$item_id      = $item->get_id();

		$manifest['order_ref'] = (string) $order_number;
		$manifest['sku']       = (string) $sku;

		$svg_markup = SLAI_Presets::build_engraving_svg( $manifest );
		$filename   = sanitize_file_name( sprintf( '%s-%d-%s.svg', $order_number, $item_id, $sku ) );

		if ( ! $fs->put_contents( $orders_dir . $filename, $svg_markup, FS_CHMOD_FILE ) ) {
			return new WP_Error( 'slai_order_svg_write_failed', __( 'Could not write order SVG engraving file.', 'storelly-ai-engraving' ) );
		}

		$item->update_meta_data( '_slai_order_svg_file', $filename );
		$item->save();

		return $filename;
	}

	/**
	 * Build the authenticated merchant download URL for an order line item's SVG file.
	 *
	 * @param int $order_id Order ID.
	 * @param int $item_id  Line item ID.
	 * @return string
	 */
	public static function get_order_svg_download_url( $order_id, $item_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'slai_download_order_svg',
					'order_id' => absint( $order_id ),
					'item_id'  => absint( $item_id ),
				),
				admin_url( 'admin-post.php' )
			),
			'slai_download_svg_' . absint( $order_id ) . '_' . absint( $item_id )
		);
	}

	/**
	 * Deny unauthenticated requests to download merchant order engraving files (TC-F10-7).
	 */
	public function deny_unauthenticated_download() {
		wp_die(
			esc_html__( 'You do not have permission to download order engraving files.', 'storelly-ai-engraving' ),
			esc_html__( 'Access Denied', 'storelly-ai-engraving' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * Serve the exact per-order SVG engraving file `{order}-{line}-{sku}.svg` to authorized merchants.
	 */
	public function handle_download_order_svg() {
		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to download order engraving files.', 'storelly-ai-engraving' ),
				esc_html__( 'Access Denied', 'storelly-ai-engraving' ),
				array( 'response' => 403 )
			);
		}

		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		$item_id  = isset( $_GET['item_id'] ) ? absint( wp_unslash( $_GET['item_id'] ) ) : 0;
		$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! $order_id || ! $item_id || ! wp_verify_nonce( $nonce, 'slai_download_svg_' . $order_id . '_' . $item_id ) ) {
			wp_die(
				esc_html__( 'Invalid or expired download link.', 'storelly-ai-engraving' ),
				esc_html__( 'Forbidden', 'storelly-ai-engraving' ),
				array( 'response' => 403 )
			);
		}

		$result = self::prepare_order_svg_download( $order_id, $item_id );
		if ( is_wp_error( $result ) ) {
			$status = absint( $result->get_error_data() ? $result->get_error_data() : 400 );
			wp_die(
				esc_html( $result->get_error_message() ),
				esc_html__( 'Download Unavailable', 'storelly-ai-engraving' ),
				array( 'response' => absint( $status ) )
			);
		}

		nocache_headers();
		header( 'Content-Type: image/svg+xml; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $result['filename'] . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG markup is generated with esc_attr/esc_html on every node and served as an attachment.
		echo $result['svg'];
		exit;
	}

	/**
	 * Validate order state and read the finalized SVG content for download (testable helper).
	 *
	 * @param int $order_id Order ID.
	 * @param int $item_id  Order item ID.
	 * @return array<string, string>|\WP_Error
	 */
	public static function prepare_order_svg_download( $order_id, $item_id ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return new WP_Error( 'slai_wc_inactive', __( 'WooCommerce is not active.', 'storelly-ai-engraving' ), 400 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'slai_order_not_found', __( 'Order not found.', 'storelly-ai-engraving' ), 404 );
		}

		// Cancelled or trashed orders cannot export engraving files (TC-F10-6).
		if ( $order->has_status( array( 'cancelled', 'trash' ) ) ) {
			return new WP_Error(
				'slai_order_cancelled',
				__( 'Engraving files cannot be downloaded for cancelled orders.', 'storelly-ai-engraving' ),
				400
			);
		}

		$item = $order->get_item( $item_id );
		if ( ! $item || ! is_a( $item, 'WC_Order_Item_Product' ) ) {
			return new WP_Error( 'slai_item_not_found', __( 'Order line item not found.', 'storelly-ai-engraving' ), 404 );
		}

		$filename = self::ensure_order_item_svg_file( $order, $item );
		if ( is_wp_error( $filename ) ) {
			return new WP_Error( $filename->get_error_code(), $filename->get_error_message(), 404 );
		}

		$orders_dir = self::ensure_storage_dir( 'orders' );
		$fs         = self::get_filesystem();
		if ( is_wp_error( $orders_dir ) || is_wp_error( $fs ) ) {
			return new WP_Error( 'slai_fs_error', __( 'Unable to read engraving file storage.', 'storelly-ai-engraving' ), 500 );
		}

		$svg = $fs->get_contents( $orders_dir . basename( $filename ) );
		if ( ! is_string( $svg ) || '' === trim( $svg ) ) {
			return new WP_Error( 'slai_svg_missing', __( 'Engraving SVG file could not be read.', 'storelly-ai-engraving' ), 404 );
		}

		return array(
			'filename' => sanitize_file_name( basename( $filename ) ),
			'svg'      => $svg,
		);
	}

	/**
	 * Display engraving summary and SVG download button below each order line item in wp-admin.
	 *
	 * @param int               $item_id Order item ID.
	 * @param \WC_Order_Item    $item    Order item object.
	 * @param \WC_Product|false $product Product object or false.
	 */
	public function display_order_item_meta( $item_id, $item, $product ) {
		if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) {
			return;
		}

		$local_id  = (string) $item->get_meta( '_slai_local_design_id', true );
		$design_id = (string) $item->get_meta( __( 'Engraving Design ID', 'storelly-ai-engraving' ), true );
		$svg_url   = (string) $item->get_meta( __( 'Engraving SVG URL', 'storelly-ai-engraving' ), true );
		$order_id  = $item->get_order_id();
		$order     = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;

		if ( '' === $local_id && '' === $design_id && '' === $svg_url ) {
			return;
		}

		echo '<div class="slai-order-meta">';
		if ( '' !== $design_id ) {
			echo '<p><strong>' . esc_html__( 'Engraving Design ID', 'storelly-ai-engraving' ) . ':</strong> ' . esc_html( $design_id ) . '</p>';
		}

		if ( '' !== $item->get_meta( '_slai_warning', true ) ) {
			echo '<p class="slai-order-warning"><strong>' . esc_html__( 'Engraving Check', 'storelly-ai-engraving' ) . ':</strong> ' . esc_html__( 'Text height below preset minimum — review before engraving.', 'storelly-ai-engraving' ) . '</p>';
		}

		if ( $order && ! $order->has_status( array( 'cancelled', 'trash' ) ) && '' !== $local_id ) {
			$download_url = self::get_order_svg_download_url( $order_id, $item_id );
			echo '<p><a class="button button-secondary" href="' . esc_url( $download_url ) . '">' . esc_html__( 'Download engraving file (SVG)', 'storelly-ai-engraving' ) . '</a></p>';
		} elseif ( $order && $order->has_status( array( 'cancelled', 'trash' ) ) ) {
			echo '<p><em>' . esc_html__( 'Engraving file export disabled for cancelled orders.', 'storelly-ai-engraving' ) . '</em></p>';
		}

		if ( '' !== $svg_url ) {
			echo '<p><strong>' . esc_html__( 'Printcart SVG', 'storelly-ai-engraving' ) . ':</strong> <a href="' . esc_url( $svg_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View Printcart SVG', 'storelly-ai-engraving' ) . '</a></p>';
		}
		echo '</div>';
	}
}
