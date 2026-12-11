<?php
/**
 * Test payment method.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * The ctlab_test payment method. Visible only to a user who can manage
 * WooCommerce and has a live test session. Always enabled; it has no settings.
 */
class CTLab_Gateway extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'ctlab_test';
		$this->method_title       = __( 'Checkout Test Lab', 'qasim-checkout-test-lab-for-woocommerce' );
		$this->method_description = __( 'Checkout Test Lab manages this payment method. Only you can see it, and only during a test.', 'qasim-checkout-test-lab-for-woocommerce' );
		$this->title              = __( 'Test payment (no money moves)', 'qasim-checkout-test-lab-for-woocommerce' );
		$this->description        = __( 'No real payment is taken. The result you chose will be applied.', 'qasim-checkout-test-lab-for-woocommerce' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );
		$this->form_fields        = array();
		$this->init_settings();
	}

	/**
	 * Never read the saved settings option: the method is always enabled.
	 *
	 * @return void
	 */
	public function init_settings() {
		$this->settings = array( 'enabled' => 'yes' );
		$this->enabled  = 'yes';
	}

	/**
	 * Never save a setting. This keeps WooCommerce's settings screens from
	 * switching the method off or sending the "payment gateway enabled" email.
	 *
	 * @param string $key   Option key.
	 * @param mixed  $value Value.
	 * @return bool Always false.
	 */
	public function update_option( $key, $value = '' ) {
		$this->init_settings();
		return false;
	}

	/**
	 * Never save the settings form.
	 *
	 * @return bool Always false.
	 */
	public function process_admin_options() {
		$this->init_settings();
		return false;
	}

	/**
	 * Settings page: explain that the method is managed automatically.
	 *
	 * @return void
	 */
	public function admin_options() {
		echo '<h2>' . esc_html( $this->get_method_title() ) . '</h2>';
		echo '<p><strong>' . esc_html__( 'Managed automatically.', 'qasim-checkout-test-lab-for-woocommerce' ) . '</strong> ' . esc_html( $this->get_method_description() ) . '</p>';
		printf(
			'<p><a class="button" href="%1$s">%2$s</a></p>',
			esc_url( admin_url( 'admin.php?page=ctlab' ) ),
			esc_html__( 'Open Test Checkout', 'qasim-checkout-test-lab-for-woocommerce' )
		);
		// Hide the Save button WooCommerce prints under gateway settings.
		$GLOBALS['hide_save_button'] = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's own global (html-admin-settings.php:180); the name cannot be prefixed.
	}

	/**
	 * Available only to a tester with a live session.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_woocommerce' ) || ! CTLab_Session::is_live() ) {
			return false;
		}
		return parent::is_available();
	}

	/**
	 * Apply the chosen result. Re-checks the tester and the session because the
	 * Store API can reach this without going through is_available() the same way.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order   = wc_get_order( $order_id );
		$session = CTLab_Session::get();

		if (
			! $order instanceof WC_Order
			|| ! is_user_logged_in()
			|| ! current_user_can( 'manage_woocommerce' )
			|| null === $session
			|| (int) $order->get_customer_id() !== get_current_user_id()
		) {
			wc_add_notice( __( 'This test payment only works during a test. Start one in WooCommerce > Test Checkout.', 'qasim-checkout-test-lab-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		// Only an order placed at checkout during this test may become a test order (for example, not an
		// older unpaid order sent here from its "Pay for order" page). Leave any other order exactly as it is.
		if ( ! CTLab_Orders::is_eligible_for_session( $order, $session, $this->id ) ) {
			wc_add_notice( __( 'This order was not created by the current test, so it was left alone.', 'qasim-checkout-test-lab-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		CTLab_Orders::flag( $order, $session );
		$order->set_payment_method_title( __( 'Test payment (Checkout Test Lab)', 'qasim-checkout-test-lab-for-woocommerce' ) );
		$order->save();
		CTLab_Session::set_order_id( $order->get_id() );

		$paid = CTLab_Results::apply( (string) $session['result'], $order );

		if ( ! $paid ) {
			// Failed result: the session stays live so the tester can try again or end the test.
			wc_add_notice( __( 'This test payment was refused because you chose the "Fails" result. No real money was involved.', 'qasim-checkout-test-lab-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		CTLab_Session::end( 'order' );
		CTLab_Settings::update( array( 'success_count' => CTLab_Settings::get()['success_count'] + 1 ) );

		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}
}
