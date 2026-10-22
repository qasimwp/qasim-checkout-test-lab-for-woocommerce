<?php
/**
 * Test payment method.
 *
 * TEMP-SPIKE: Phase 0 stub. Available to any user with manage_woocommerce and
 * always completes payment. Phase 1 replaces it with the session-gated gateway.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * The ctlab_test payment method.
 */
class CTLab_Gateway extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'ctlab_test';
		$this->method_title       = __( 'Checkout Test Lab', 'checkout-test-lab-for-woocommerce' );
		$this->method_description = __( 'Managed automatically by Checkout Test Lab. Only visible to store managers during a test.', 'checkout-test-lab-for-woocommerce' );
		$this->title              = __( 'Test payment (no money moves)', 'checkout-test-lab-for-woocommerce' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );
		$this->form_fields        = array();

		// The plugin never reads or writes this gateway's settings option.
		$this->enabled = 'yes';
	}

	/**
	 * TEMP-SPIKE: available to users who can manage WooCommerce.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		return parent::is_available();
	}

	/**
	 * TEMP-SPIKE: flag the order and complete payment.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order || ! current_user_can( 'manage_woocommerce' ) ) {
			wc_add_notice( __( 'The test payment method is not available.', 'checkout-test-lab-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$order->set_created_via( 'ctlab_test' );
		$order->update_meta_data( '_ctlab_test', 1 );
		$order->set_payment_method_title( __( 'Test payment (Checkout Test Lab)', 'checkout-test-lab-for-woocommerce' ) );
		$order->add_order_note( 'TEMP-SPIKE: Checkout Test Lab stub payment.' );
		$order->save();

		$order->payment_complete();

		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}
}
