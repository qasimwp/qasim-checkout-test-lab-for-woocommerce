<?php
/**
 * Block checkout integration for the test payment method.
 *
 * TEMP-SPIKE: Phase 0 stub. Phase 1 gates is_active() on a live session.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Registers ctlab_test with the block checkout.
 */
class CTLab_Gateway_Blocks extends AbstractPaymentMethodType {

	/**
	 * Payment method name. Must match the gateway id.
	 *
	 * @var string
	 */
	protected $name = 'ctlab_test';

	/**
	 * No settings to load.
	 *
	 * @return void
	 */
	public function initialize() {
		$this->settings = array();
	}

	/**
	 * TEMP-SPIKE: active for users who can manage WooCommerce.
	 *
	 * @return bool
	 */
	public function is_active() {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Register and return the front-end script handle.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			'ctlab-gateway-blocks',
			CTLAB_URL . 'assets/gateway-blocks.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-i18n', 'wp-html-entities' ),
			CTLAB_VERSION,
			true
		);
		wp_set_script_translations( 'ctlab-gateway-blocks', 'checkout-test-lab-for-woocommerce' );
		return array( 'ctlab-gateway-blocks' );
	}

	/**
	 * Data passed to the script through wc-settings.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		return array(
			'title'       => __( 'Test payment (no money moves)', 'checkout-test-lab-for-woocommerce' ),
			'description' => __( 'No real payment is taken. The result you chose will be applied.', 'checkout-test-lab-for-woocommerce' ),
			'supports'    => array( 'products' ),
		);
	}
}
