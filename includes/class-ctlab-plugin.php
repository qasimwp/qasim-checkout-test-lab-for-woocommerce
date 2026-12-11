<?php
/**
 * Plugin bootstrap: hooks, compatibility declarations and class loading.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
class CTLab_Plugin {

	/**
	 * Set up hooks. Runs on plugins_loaded, priority 20.
	 *
	 * WooCommerce fires woocommerce_loaded on plugins_loaded priority -1 and
	 * woocommerce_blocks_loaded on plugins_loaded priority 10, so both have
	 * already run by now. We check did_action() instead of hooking them.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) || ! did_action( 'woocommerce_loaded' ) ) {
			return;
		}

		// before_woocommerce_init fires inside WooCommerce::init() on init priority 0.
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_compatibility' ) );

		require_once CTLAB_DIR . 'includes/class-ctlab-settings.php';
		require_once CTLAB_DIR . 'includes/class-ctlab-session.php';
		require_once CTLAB_DIR . 'includes/class-ctlab-results.php';
		require_once CTLAB_DIR . 'includes/class-ctlab-orders.php';
		require_once CTLAB_DIR . 'includes/class-ctlab-cleanup.php';
		require_once CTLAB_DIR . 'includes/class-ctlab-gateway.php';
		require_once CTLAB_DIR . 'includes/class-ctlab-start.php';
		require_once CTLAB_DIR . 'includes/class-ctlab-front.php';
		require_once CTLAB_DIR . 'includes/class-ctlab-rest.php';
		require_once CTLAB_DIR . 'includes/class-ctlab-admin.php';

		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'register_gateway' ) );

		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			add_action( 'woocommerce_blocks_payment_method_type_registration', array( __CLASS__, 'register_blocks_gateway' ) );
		}

		CTLab_Orders::init();
		CTLab_Cleanup::init();
		CTLab_Start::init();
		CTLab_Front::init();
		CTLab_Rest::init();
		if ( is_admin() ) {
			CTLab_Admin::init();
			add_action( 'admin_init', array( __CLASS__, 'privacy_policy_content' ) );
		}
	}

	/**
	 * Suggested text for the site's privacy policy (Settings > Privacy).
	 *
	 * @return void
	 */
	public static function privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Qasim Checkout Test Lab – Test Orders for WooCommerce', 'qasim-checkout-test-lab-for-woocommerce' ),
			wp_kses_post( wpautop( __( 'Checkout Test Lab stores test-customer details you enter and test orders you create on your own site only. It sends no data anywhere.', 'qasim-checkout-test-lab-for-woocommerce' ) ) )
		);
	}

	/**
	 * Declare compatibility with HPOS and the cart and checkout blocks.
	 *
	 * @return void
	 */
	public static function declare_compatibility() {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CTLAB_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CTLAB_FILE, true );
	}

	/**
	 * Add the test payment method to WooCommerce.
	 *
	 * @param array $gateways Gateway class names or instances.
	 * @return array
	 */
	public static function register_gateway( $gateways ) {
		$gateways[] = 'CTLab_Gateway';
		return $gateways;
	}

	/**
	 * Register the block checkout integration for the test payment method.
	 *
	 * @param \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $registry Payment method registry.
	 * @return void
	 */
	public static function register_blocks_gateway( $registry ) {
		if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}
		require_once CTLAB_DIR . 'includes/class-ctlab-gateway-blocks.php';
		$registry->register( new CTLab_Gateway_Blocks() );
	}

	/**
	 * Version string for an asset: the plugin version plus the file's modified time, so browsers
	 * fetch a changed file instead of a cached copy. Falls back to the plugin version.
	 *
	 * @param string $file Path relative to the plugin folder, for example 'assets/admin.js'.
	 * @return string
	 */
	public static function asset_version( $file ) {
		$path = CTLAB_DIR . $file;
		$time = is_file( $path ) ? filemtime( $path ) : false;
		return $time ? CTLAB_VERSION . '.' . $time : CTLAB_VERSION;
	}
}
