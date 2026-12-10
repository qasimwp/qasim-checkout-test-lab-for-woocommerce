<?php
/**
 * Test-order flagging, stock and email filters, and profile protection.
 *
 * @package CheckoutTestLab
 */

defined( 'ABSPATH' ) || exit;

/**
 * Everything that marks or reads test orders.
 */
class CTLab_Orders {

	const CREATED_VIA = 'ctlab_test';
	const FLAG_META   = '_ctlab_test';
	const OPTS_META   = '_ctlab_opts';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'woocommerce_can_reduce_order_stock', array( __CLASS__, 'filter_can_reduce_stock' ), 10, 2 );
		add_filter( 'woocommerce_payment_complete_reduce_order_stock', array( __CLASS__, 'filter_payment_complete_reduce_stock' ), 10, 2 );

		// Fires in the WC_Emails constructor, so email filters are added only when emails load.
		add_action( 'woocommerce_email', array( __CLASS__, 'add_email_filters' ) );

		// Classic checkout: do not write the tester's profile while a test is live.
		add_filter( 'woocommerce_checkout_update_customer_data', array( __CLASS__, 'filter_update_customer_data' ) );

		// Orders that need no payment never reach the gateway, so flag them here.
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'on_classic_order_processed' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'on_store_api_order_processed' ) );

		// TEST label in WooCommerce > Orders: legacy list now, HPOS list once the screen is known.
		if ( is_admin() ) {
			add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'legacy_list_label' ), 20, 2 );
			add_action( 'current_screen', array( __CLASS__, 'hook_hpos_list_label' ) );
		}
	}

	/**
	 * Order statuses searched by listing and cleanup, including trashed orders.
	 *
	 * @return string[]
	 */
	public static function statuses() {
		return array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) );
	}

	/**
	 * Arguments for wc_get_orders() that match flagged test orders only (both marks).
	 * Works on HPOS and legacy storage (checked in Phase 0, spike P0-S3).
	 *
	 * @param array $extra  Extra query arguments.
	 * @param int   $before Only orders created before this Unix time; 0 for all.
	 * @return array
	 */
	public static function query_args( array $extra = array(), $before = 0 ) {
		$args = array_merge(
			array(
				'created_via' => self::CREATED_VIA,
				'meta_key'    => self::FLAG_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only the plugin's own screens and cleanup run this, never a customer page; both marks are required so a real order can never match.
				'meta_value'  => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- See above.
				'status'      => self::statuses(),
			),
			$extra
		);
		if ( $before > 0 ) {
			$args['date_created'] = '<' . (int) $before;
		}
		return $args;
	}

	/**
	 * Number of flagged test orders.
	 *
	 * @param int $before Only orders created before this Unix time; 0 for all.
	 * @return int
	 */
	public static function count( $before = 0 ) {
		$result = wc_get_orders(
			self::query_args(
				array(
					'limit'    => 1,
					'return'   => 'ids',
					'paginate' => true,
				),
				$before
			)
		);
		return is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
	}

	/**
	 * Legacy (posts) Orders list: label after the order number.
	 *
	 * @param string $column  Column ID.
	 * @param int    $post_id Order ID.
	 * @return void
	 */
	public static function legacy_list_label( $column, $post_id ) {
		if ( 'order_number' === $column ) {
			self::print_list_label( wc_get_order( $post_id ) );
		}
	}

	/**
	 * Hook the HPOS Orders list column action for the current screen only.
	 *
	 * @param WP_Screen $screen Current screen.
	 * @return void
	 */
	public static function hook_hpos_list_label( $screen ) {
		if ( ! function_exists( 'wc_get_page_screen_id' ) || ! is_object( $screen ) ) {
			return;
		}
		$orders_screen = wc_get_page_screen_id( 'shop-order' );
		if ( '' !== $orders_screen && 'shop_order' !== $orders_screen && $screen->id === $orders_screen ) {
			add_action( 'manage_' . $orders_screen . '_custom_column', array( __CLASS__, 'hpos_list_label' ), 20, 2 );
		}
	}

	/**
	 * HPOS Orders list: label after the order number.
	 *
	 * @param string   $column Column ID.
	 * @param WC_Order $order  Order.
	 * @return void
	 */
	public static function hpos_list_label( $column, $order ) {
		if ( 'order_number' === $column ) {
			self::print_list_label( $order );
		}
	}

	/**
	 * Print the TEST label for a flagged order.
	 *
	 * @param WC_Order|mixed $order Order.
	 * @return void
	 */
	private static function print_list_label( $order ) {
		if ( self::is_flagged( $order ) ) {
			printf(
				' <mark class="order-status ctlab-test-label" title="%1$s"><span>%2$s</span></mark>',
				esc_attr__( 'Test order created by Checkout Test Lab', 'qasim-checkout-test-lab-for-woocommerce' ),
				esc_html__( 'TEST', 'qasim-checkout-test-lab-for-woocommerce' )
			);
		}
	}

	/**
	 * Whether an order is a flagged test order. Both marks must be present.
	 *
	 * @param WC_Order|mixed $order Order.
	 * @return bool
	 */
	public static function is_flagged( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return false;
		}
		// created_via is already loaded on the object, so most real orders return here without a meta read.
		if ( self::CREATED_VIA !== $order->get_created_via() ) {
			return false;
		}
		return '1' === (string) $order->get_meta( self::FLAG_META, true );
	}

	/**
	 * Seconds an order may predate the session and still count as created during it. Both times come from
	 * the server clock in whole seconds (the session's time() and WooCommerce's date_created), so an order
	 * placed the same second the test starts can round to one second earlier. Five seconds covers that and
	 * is far too short to start a test and then reuse an older order.
	 */
	const SESSION_SLACK = 5;

	/**
	 * Whether the test session may flag this order. Server-side data only.
	 *
	 * True only for an order of the current tester, created during this session, from WooCommerce's own
	 * checkout ('checkout' for the classic checkout, 'store-api' for the block checkout) and not flagged
	 * yet, or already flagged by us (so a "Fails" result can be retried on the same order), and still
	 * unpaid (WooCommerce sets 'pending' before payment; a resumed classic order can be 'failed').
	 *
	 * @param WC_Order $order          Order.
	 * @param array    $session        Live session from CTLab_Session::get().
	 * @param string   $payment_method Required payment method, or '' when no payment is taken (zero total).
	 * @return bool
	 */
	public static function is_eligible_for_session( WC_Order $order, array $session, $payment_method = '' ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_woocommerce' ) || ! CTLab_Session::is_live() ) {
			return false;
		}
		if ( (int) $order->get_customer_id() !== get_current_user_id() ) {
			return false;
		}
		$created = $order->get_date_created();
		if ( ! $created || $created->getTimestamp() < (int) $session['created'] - self::SESSION_SLACK ) {
			return false;
		}
		$fresh = in_array( $order->get_created_via(), array( 'checkout', 'store-api' ), true ) && ! self::is_flagged( $order );
		if ( ! $fresh && ! self::is_flagged( $order ) ) {
			return false;
		}
		if ( ! $order->has_status( array( 'pending', 'failed' ) ) ) {
			return false;
		}
		return '' === $payment_method || $payment_method === $order->get_payment_method();
	}

	/**
	 * Flag an order as a test order and copy the session options to it. Saves the order.
	 *
	 * @param WC_Order $order   Order.
	 * @param array    $session Live session.
	 * @return void
	 */
	public static function flag( WC_Order $order, array $session ) {
		$order->set_created_via( self::CREATED_VIA );
		$order->update_meta_data( self::FLAG_META, 1 );
		$order->update_meta_data(
			self::OPTS_META,
			array(
				'result'      => (string) $session['result'],
				'keep_stock'  => (bool) $session['keep_stock'],
				'send_emails' => (bool) $session['send_emails'],
			)
		);
		$order->add_order_note( __( 'Checkout Test Lab: this is a test order.', 'qasim-checkout-test-lab-for-woocommerce' ) );
		$order->save();
	}

	/**
	 * Test options stored on a flagged order.
	 *
	 * @param WC_Order $order Order.
	 * @return array { result, keep_stock, send_emails }
	 */
	public static function get_opts( WC_Order $order ) {
		$opts = $order->get_meta( self::OPTS_META, true );
		$opts = is_array( $opts ) ? $opts : array();
		return array(
			'result'      => isset( $opts['result'] ) ? (string) $opts['result'] : '',
			'keep_stock'  => ! isset( $opts['keep_stock'] ) || (bool) $opts['keep_stock'],
			'send_emails' => ! isset( $opts['send_emails'] ) || (bool) $opts['send_emails'],
		);
	}

	/**
	 * Stop stock reduction for test orders with "Leave stock unchanged" on.
	 *
	 * @param bool     $can   Whether stock can be reduced.
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function filter_can_reduce_stock( $can, $order ) {
		if ( self::is_flagged( $order ) && self::get_opts( $order )['keep_stock'] ) {
			return false;
		}
		return $can;
	}

	/**
	 * Same as above for the payment-complete path, which passes an order ID.
	 *
	 * @param bool $reduce   Whether to reduce stock.
	 * @param int  $order_id Order ID.
	 * @return bool
	 */
	public static function filter_payment_complete_reduce_stock( $reduce, $order_id ) {
		if ( ! $reduce ) {
			return $reduce;
		}
		$order = wc_get_order( $order_id );
		if ( self::is_flagged( $order ) && self::get_opts( $order )['keep_stock'] ) {
			return false;
		}
		return $reduce;
	}

	/**
	 * Add an enabled filter for every registered email.
	 *
	 * @param WC_Emails $mailer Emails class.
	 * @return void
	 */
	public static function add_email_filters( $mailer ) {
		if ( ! is_object( $mailer ) || ! method_exists( $mailer, 'get_emails' ) ) {
			return;
		}
		foreach ( $mailer->get_emails() as $email ) {
			if ( is_object( $email ) && ! empty( $email->id ) ) {
				add_filter( 'woocommerce_email_enabled_' . $email->id, array( __CLASS__, 'filter_email_enabled' ), 10, 2 );
			}
		}
	}

	/**
	 * Turn off emails for test orders with "Send order emails" off.
	 *
	 * @param bool  $enabled Whether the email is enabled.
	 * @param mixed $email_object The email's object, usually an order.
	 * @return bool
	 */
	public static function filter_email_enabled( $enabled, $email_object = null ) {
		if ( $enabled && self::is_flagged( $email_object ) && ! self::get_opts( $email_object )['send_emails'] ) {
			return false;
		}
		return $enabled;
	}

	/**
	 * Classic checkout: skip writing checkout details to the tester's account during a test.
	 *
	 * @param bool $update Whether WooCommerce should update the customer.
	 * @return bool
	 */
	public static function filter_update_customer_data( $update ) {
		if ( is_user_logged_in() && CTLab_Session::is_live() ) {
			return false;
		}
		return $update;
	}

	/**
	 * Classic checkout order created.
	 *
	 * @param int      $order_id    Order ID.
	 * @param array    $posted_data Posted data.
	 * @param WC_Order $order       Order.
	 * @return void
	 */
	public static function on_classic_order_processed( $order_id, $posted_data, $order ) {
		self::maybe_flag_unpaid_order( $order );
	}

	/**
	 * Store API (block checkout) order created. The Store API has already saved the
	 * order address to the tester's account, so put the saved profile back first.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function on_store_api_order_processed( $order ) {
		if ( ! is_user_logged_in() || ! CTLab_Session::is_live() ) {
			return;
		}
		CTLab_Session::restore_profile();
		self::maybe_flag_unpaid_order( $order );
	}

	/**
	 * Flag an order that needs no payment (total zero) placed during a live test,
	 * then end the session. Paid orders are flagged by the gateway instead.
	 *
	 * @param WC_Order|mixed $order Order.
	 * @return void
	 */
	private static function maybe_flag_unpaid_order( $order ) {
		if ( ! $order instanceof WC_Order || ! is_user_logged_in() ) {
			return;
		}
		$session = CTLab_Session::get();
		if ( null === $session || $order->needs_payment() || ! self::is_eligible_for_session( $order, $session ) ) {
			return;
		}
		if ( 'ctlab_test' === $order->get_payment_method() ) {
			$order->set_payment_method_title( __( 'Test payment (Checkout Test Lab)', 'qasim-checkout-test-lab-for-woocommerce' ) );
		}
		self::flag( $order, $session );
		$order->add_order_note( __( 'Checkout Test Lab: the order total was zero, so there was no payment step.', 'qasim-checkout-test-lab-for-woocommerce' ) );
		CTLab_Session::set_order_id( $order->get_id() );
		CTLab_Session::end( 'order' );
		CTLab_Settings::update( array( 'success_count' => CTLab_Settings::get()['success_count'] + 1 ) );
	}
}
