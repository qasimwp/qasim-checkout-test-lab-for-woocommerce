<?php
/**
 * The seven test results and what each one does to an order.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ordered list of results.
 */
class CTLab_Results {

	/**
	 * All results in display order.
	 *
	 * @return array[] Each item: slug, label, group, help.
	 */
	public static function all() {
		return array(
			array(
				'slug'  => 'processing',
				'label' => __( 'Processing', 'qasim-checkout-test-lab-for-woocommerce' ),
				'group' => 'works',
				'help'  => __( 'Paid, and waiting for you to send it. The most common result.', 'qasim-checkout-test-lab-for-woocommerce' ),
			),
			array(
				'slug'  => 'completed',
				'label' => __( 'Completed', 'qasim-checkout-test-lab-for-woocommerce' ),
				'group' => 'works',
				'help'  => __( 'Paid and sent. Use this to test the "order complete" email.', 'qasim-checkout-test-lab-for-woocommerce' ),
			),
			array(
				'slug'  => 'on-hold',
				'label' => __( 'On hold', 'qasim-checkout-test-lab-for-woocommerce' ),
				'group' => 'waits',
				'help'  => __( 'Waiting for payment, like a bank transfer.', 'qasim-checkout-test-lab-for-woocommerce' ),
			),
			array(
				'slug'  => 'pending',
				'label' => __( 'Pending payment', 'qasim-checkout-test-lab-for-woocommerce' ),
				'group' => 'waits',
				'help'  => __( 'The order is saved but not paid, like a customer who left during payment.', 'qasim-checkout-test-lab-for-woocommerce' ),
			),
			array(
				'slug'  => 'failed',
				'label' => __( 'Fails', 'qasim-checkout-test-lab-for-woocommerce' ),
				'group' => 'fails',
				'help'  => __( 'The payment is refused and the customer sees an error.', 'qasim-checkout-test-lab-for-woocommerce' ),
			),
			array(
				'slug'  => 'cancelled',
				'label' => __( 'Cancelled', 'qasim-checkout-test-lab-for-woocommerce' ),
				'group' => 'fails',
				'help'  => __( 'The order is cancelled straight away.', 'qasim-checkout-test-lab-for-woocommerce' ),
			),
			array(
				'slug'  => 'refunded',
				'label' => __( 'Refunded', 'qasim-checkout-test-lab-for-woocommerce' ),
				'group' => 'fails',
				'help'  => __( 'Paid, then fully refunded. Use this to test refund emails.', 'qasim-checkout-test-lab-for-woocommerce' ),
			),
		);
	}

	/**
	 * Group labels.
	 *
	 * @return array Group key => label.
	 */
	public static function groups() {
		return array(
			'works' => __( 'Payment works', 'qasim-checkout-test-lab-for-woocommerce' ),
			'waits' => __( 'Payment waits', 'qasim-checkout-test-lab-for-woocommerce' ),
			'fails' => __( 'Payment does not work', 'qasim-checkout-test-lab-for-woocommerce' ),
		);
	}

	/**
	 * Result slugs in order.
	 *
	 * @return string[]
	 */
	public static function slugs() {
		return wp_list_pluck( self::all(), 'slug' );
	}

	/**
	 * Whether a slug is a known result.
	 *
	 * @param string $slug Result slug.
	 * @return bool
	 */
	public static function exists( $slug ) {
		return in_array( $slug, self::slugs(), true );
	}

	/**
	 * Label of a result.
	 *
	 * @param string $slug Result slug.
	 * @return string
	 */
	public static function label( $slug ) {
		foreach ( self::all() as $result ) {
			if ( $result['slug'] === $slug ) {
				return $result['label'];
			}
		}
		return $slug;
	}

	/**
	 * Apply a result to a flagged order.
	 *
	 * The caller must have confirmed the order is a flagged test order.
	 *
	 * @param string   $slug  Result slug.
	 * @param WC_Order $order Order.
	 * @return bool False when the result is a payment failure.
	 */
	public static function apply( $slug, WC_Order $order ) {
		if ( ! CTLab_Orders::is_flagged( $order ) ) {
			return false;
		}

		$note = sprintf(
			/* translators: %s: result name, for example "Processing". */
			__( 'Checkout Test Lab: result %s applied.', 'qasim-checkout-test-lab-for-woocommerce' ),
			self::label( $slug )
		);
		// update_status() adds "Order status changed from X to Y.", which already names the result.
		$status_note = __( 'Checkout Test Lab: test result applied.', 'qasim-checkout-test-lab-for-woocommerce' );

		switch ( $slug ) {
			case 'completed':
				$order->payment_complete();
				$order->update_status( 'completed', $status_note );
				return true;

			case 'on-hold':
				$order->update_status( 'on-hold', $status_note );
				return true;

			case 'pending':
				$order->add_order_note( $note );
				return true;

			case 'failed':
				$order->update_status( 'failed', $status_note );
				return false;

			case 'cancelled':
				$order->update_status( 'cancelled', $status_note );
				return true;

			case 'refunded':
				$order->payment_complete();
				$refund = wc_create_refund(
					array(
						'amount'         => $order->get_remaining_refund_amount(),
						'reason'         => __( 'Checkout Test Lab: test refund.', 'qasim-checkout-test-lab-for-woocommerce' ),
						'order_id'       => $order->get_id(),
						'refund_payment' => false,
						'restock_items'  => false,
					)
				);
				if ( is_wp_error( $refund ) ) {
					$order->add_order_note(
						sprintf(
							/* translators: %s: error message from WooCommerce. */
							__( 'Checkout Test Lab: the test refund failed: %s', 'qasim-checkout-test-lab-for-woocommerce' ),
							$refund->get_error_message()
						)
					);
				}
				$order->add_order_note( $note );
				return true;

			case 'processing':
			default:
				$order->payment_complete();
				$order->add_order_note( $note );
				return true;
		}
	}
}
