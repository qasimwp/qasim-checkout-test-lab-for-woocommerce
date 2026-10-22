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

		require_once CTLAB_DIR . 'includes/class-ctlab-gateway.php';
		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'register_gateway' ) );

		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			add_action( 'woocommerce_blocks_payment_method_type_registration', array( __CLASS__, 'register_blocks_gateway' ) );
		}

		// TEMP-SPIKE (P0-S5): stop classic checkout writing the tester's profile. Phase 1 keys this on a live session.
		add_filter( 'woocommerce_checkout_update_customer_data', array( __CLASS__, 'spike_block_profile_write' ), 10, 2 );
	}

	/**
	 * TEMP-SPIKE (P0-S5): return false when a manager pays with the test method on the classic checkout.
	 *
	 * @param bool        $update   Whether WooCommerce should update the customer.
	 * @param WC_Checkout $checkout Checkout object.
	 * @return bool
	 */
	public static function spike_block_profile_write( $update, $checkout ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce before this filter runs.
		$method = isset( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : '';
		if ( 'ctlab_test' === $method && current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		return $update;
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
}
