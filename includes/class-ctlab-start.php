<?php
/**
 * Start link, cart fill, customer prefill, and the end-test and delete-order actions.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles the one-time start link and the admin-post actions.
 */
class CTLab_Start {

	const QUERY_ARG = 'ctlab_start';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_handle_start' ), 5 );
		add_action( 'admin_post_ctlab_end', array( __CLASS__, 'handle_end' ) );
		add_action( 'admin_post_ctlab_delete_order', array( __CLASS__, 'handle_delete_order' ) );
	}

	/**
	 * Build the one-time start link.
	 *
	 * @param string $token Plain token.
	 * @return string
	 */
	public static function start_url( $token ) {
		return add_query_arg( self::QUERY_ARG, rawurlencode( $token ), home_url( '/' ) );
	}

	/**
	 * URL of the "End test" admin-post action.
	 *
	 * @return string
	 */
	public static function end_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=ctlab_end' ), 'ctlab_end' );
	}

	/**
	 * URL of the "Delete this test order" admin-post action.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	public static function delete_order_url( $order_id ) {
		$order_id = absint( $order_id );
		return wp_nonce_url( admin_url( 'admin-post.php?action=ctlab_delete_order&order_id=' . $order_id ), 'ctlab_delete_order_' . $order_id );
	}

	/**
	 * URL of the Test Lab screen, with an optional notice code.
	 *
	 * @param string $notice Notice code.
	 * @param string $tab    Tab hash without '#'.
	 * @return string
	 */
	public static function lab_url( $notice = '', $tab = '' ) {
		$url = admin_url( 'admin.php?page=ctlab' );
		if ( '' !== $notice ) {
			$url = add_query_arg( 'ctlab_notice', sanitize_key( $notice ), $url );
		}
		if ( '' !== $tab ) {
			$url .= '#' . sanitize_key( $tab );
		}
		return $url;
	}

	/**
	 * Handle a start link: check the token, fill the cart, prefill the customer, go to checkout.
	 *
	 * @return void
	 */
	public static function maybe_handle_start() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The single-use HMAC token below is the request check.
		if ( ! isset( $_GET[ self::QUERY_ARG ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above.
		$token = sanitize_text_field( wp_unslash( $_GET[ self::QUERY_ARG ] ) );

		if ( ! is_user_logged_in() || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}

		$status = preg_match( '/^[a-f0-9]{64}$/', $token ) ? CTLab_Session::check_token( $token ) : 'invalid';
		if ( 'ok' !== $status ) {
			wp_safe_redirect( self::lab_url( 'link_' . $status ) );
			exit;
		}

		CTLab_Session::mark_token_used();
		$session = CTLab_Session::get();

		if ( null === $session || ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->customer || ! WC()->session ) {
			wp_safe_redirect( self::lab_url( 'start_failed' ) );
			exit;
		}

		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}

		self::fill_cart( $session );
		self::prefill_customer( $session['customer'] );

		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	/**
	 * Replace the cart with the test items and coupon.
	 *
	 * @param array $session Live session.
	 * @return void
	 */
	private static function fill_cart( array $session ) {
		$cart = WC()->cart;
		$cart->empty_cart( true );
		$cart->remove_coupons();

		foreach ( $session['items'] as $item ) {
			$product_id   = absint( $item['product_id'] );
			$variation_id = absint( $item['variation_id'] );
			$variation    = $variation_id ? wc_get_product_variation_attributes( $variation_id ) : array();
			$cart->add_to_cart( $product_id, max( 1, absint( $item['qty'] ) ), $variation_id, $variation );
		}

		if ( '' !== $session['coupon'] ) {
			$cart->apply_coupon( $session['coupon'] );
		}

		$cart->calculate_totals();
	}

	/**
	 * Put the test customer into the WooCommerce session customer.
	 * WC()->customer is session-backed for this request, so the saved account is not changed.
	 *
	 * @param array $c Test customer.
	 * @return void
	 */
	private static function prefill_customer( array $c ) {
		$customer = WC()->customer;
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			foreach ( array( 'first_name', 'last_name', 'address_1', 'city', 'state', 'postcode', 'country' ) as $field ) {
				$setter = "set_{$type}_{$field}";
				$customer->{$setter}( (string) ( $c[ $field ] ?? '' ) );
			}
			$customer->{"set_{$type}_phone"}( (string) ( $c['phone'] ?? '' ) );
		}
		$customer->set_billing_email( (string) ( $c['email'] ?? '' ) );
		$customer->save();
	}

	/**
	 * End the test (admin-post).
	 *
	 * @return void
	 */
	public static function handle_end() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Only store managers can do this.', 'qasim-checkout-test-lab-for-woocommerce' ), 403 );
		}
		check_admin_referer( 'ctlab_end' );

		CTLab_Session::end( 'manual' );

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : self::lab_url( 'ended' ) );
		exit;
	}

	/**
	 * Delete one flagged test order (admin-post).
	 *
	 * @return void
	 */
	public static function handle_delete_order() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Only store managers can do this.', 'qasim-checkout-test-lab-for-woocommerce' ), 403 );
		}
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		check_admin_referer( 'ctlab_delete_order_' . $order_id );

		$order = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! CTLab_Orders::is_flagged( $order ) ) {
			wp_safe_redirect( self::lab_url( 'not_test_order', 'orders' ) );
			exit;
		}

		$order->delete( true );
		wp_safe_redirect( self::lab_url( 'order_deleted', 'orders' ) );
		exit;
	}
}
