<?php
/**
 * DEV ONLY (not shipped in the ZIP). Order integrity (CTL-01, CTL-02): a test may flag only an
 * order placed at checkout during that test, by the tester.
 *
 * The tester is a temporary shop manager, so no real account is used. Every order and user is
 * created here and deleted at the end; existing orders are never read or changed. One HTTP request
 * uses WooCommerce's "Pay for order" form, the route an older unpaid order could take.
 *
 * Run from the plugin folder:
 *   D:\xampp\php\php.exe tests\order-integrity.php
 *
 * @package CheckoutTestLab
 */

require __DIR__ . '/ctlab-test-helpers.php';

$ctlab_before = ctlab_t_fingerprint();
ctlab_t_print_fingerprint( 'Fingerprint before:', $ctlab_before );
ctlab_t_track_sessions();
ctlab_t_protect_usermeta( '_ctlab_session' );
// Successful test orders raise the plugin's success counter; put the settings back afterwards.
ctlab_t_set_option( 'ctlab_settings', get_option( 'ctlab_settings', array() ) );

$ctlab_gw = WC()->payment_gateways()->payment_gateways()['ctlab_test'];

/**
 * Forget the plugin's per-request session cache.
 *
 * @return void
 */
function ctlab_oi_reset() {
	$prop = new ReflectionProperty( 'CTLab_Session', 'cache' );
	$prop->setAccessible( true );
	$prop->setValue( null, array() );
}

/**
 * Start a test for the current user.
 *
 * @param string $result Result.
 * @return array Session.
 */
function ctlab_oi_start( $result = 'processing' ) {
	ctlab_oi_reset();
	CTLab_Session::create(
		array(
			'result'      => $result,
			'keep_stock'  => true,
			'send_emails' => false,
			'items'       => array(),
			'coupon'      => '',
			'customer'    => CTLab_Settings::get_me(),
		)
	);
	ctlab_oi_reset();
	return CTLab_Session::get();
}

/**
 * Pay an order with the test method and return a short outcome.
 *
 * @param WC_Payment_Gateway $gw    Gateway.
 * @param WC_Order           $order Order.
 * @return array { result, notice, order }
 */
function ctlab_oi_pay( $gw, WC_Order $order ) {
	wc_clear_notices();
	$r       = $gw->process_payment( $order->get_id() );
	$notices = wc_get_notices( 'error' );
	wc_clear_notices();
	ctlab_oi_reset();
	return array(
		'result' => $r['result'],
		'notice' => $notices ? wp_strip_all_tags( is_array( $notices[0] ) ? $notices[0]['notice'] : $notices[0] ) : '',
		'order'  => wc_get_order( $order->get_id() ),
	);
}

/**
 * Whether an order is untouched: not flagged, created_via and status as given.
 *
 * @param WC_Order $order  Fresh order.
 * @param string   $via    Expected created_via.
 * @param string   $status Expected status.
 * @return bool
 */
function ctlab_oi_untouched( WC_Order $order, $via, $status ) {
	return ! CTLab_Orders::is_flagged( $order ) && '' === (string) $order->get_meta( CTLab_Orders::FLAG_META, true ) && $via === $order->get_created_via() && $order->has_status( $status );
}

$ctlab_left_alone = 'This order was not created by the current test, so it was left alone.';

try {
	$ctlab_tester   = ctlab_t_user( 'shop_manager' );
	$ctlab_customer = ctlab_t_user( 'customer' );
	wp_set_current_user( $ctlab_tester );

	echo "\n== Paid orders (process_payment)\n";
	// An older unpaid order of the tester, created an hour before the test starts.
	$ctlab_old = ctlab_t_checkout_order( $ctlab_tester );
	$ctlab_old->set_date_created( time() - HOUR_IN_SECONDS );
	$ctlab_old->save();
	ctlab_oi_start();
	$r = ctlab_oi_pay( $ctlab_gw, $ctlab_old );
	ctlab_t_check( "older pending order of the tester: refused (\"{$r['notice']}\"), not flagged, still pending, test still on", 'failure' === $r['result'] && $ctlab_left_alone === $r['notice'] && ctlab_oi_untouched( $r['order'], 'checkout', 'pending' ) && CTLab_Session::is_live() );

	$ctlab_other = ctlab_t_checkout_order( $ctlab_customer );
	$r           = ctlab_oi_pay( $ctlab_gw, $ctlab_other );
	ctlab_t_check( 'order of another customer: refused, not flagged, still pending', 'failure' === $r['result'] && ctlab_oi_untouched( $r['order'], 'checkout', 'pending' ) );

	$ctlab_admin_made = ctlab_t_checkout_order( $ctlab_tester, 'admin' );
	$r                = ctlab_oi_pay( $ctlab_gw, $ctlab_admin_made );
	ctlab_t_check( 'order created in wp-admin (created_via admin) during the test: refused', 'failure' === $r['result'] && $ctlab_left_alone === $r['notice'] && ctlab_oi_untouched( $r['order'], 'admin', 'pending' ) );

	$ctlab_other_method = ctlab_t_checkout_order( $ctlab_tester );
	$ctlab_other_method->set_payment_method( 'cod' );
	$ctlab_other_method->save();
	$r = ctlab_oi_pay( $ctlab_gw, $ctlab_other_method );
	ctlab_t_check( 'order whose payment method is not the test method: refused', 'failure' === $r['result'] && ctlab_oi_untouched( $r['order'], 'checkout', 'pending' ) );

	$ctlab_paid = ctlab_t_checkout_order( $ctlab_tester );
	$ctlab_paid->set_status( 'processing' );
	$ctlab_paid->save();
	$r = ctlab_oi_pay( $ctlab_gw, $ctlab_paid );
	ctlab_t_check( 'order already Processing: refused, status unchanged', 'failure' === $r['result'] && ctlab_oi_untouched( $r['order'], 'checkout', 'processing' ) );

	foreach ( array( 'checkout' => 'classic checkout', 'store-api' => 'block checkout (Store API)' ) as $ctlab_via => $ctlab_label ) {
		ctlab_oi_start();
		$r = ctlab_oi_pay( $ctlab_gw, ctlab_t_checkout_order( $ctlab_tester, $ctlab_via ) );
		ctlab_t_check( "fresh {$ctlab_label} order during the test: flagged and paid (" . $r['order']->get_status() . '), test ends (T1)', 'success' === $r['result'] && CTLab_Orders::is_flagged( $r['order'] ) && $r['order']->is_paid() && ! CTLab_Session::is_live() );
	}

	echo "\n== \"Fails\" result, then a retry on the same order\n";
	$ctlab_session = ctlab_oi_start( 'failed' );
	$ctlab_retry   = ctlab_t_checkout_order( $ctlab_tester );
	$r             = ctlab_oi_pay( $ctlab_gw, $ctlab_retry );
	ctlab_t_check( 'first attempt: refused with the Fails message, order flagged and Failed, test still on', 'failure' === $r['result'] && $ctlab_left_alone !== $r['notice'] && CTLab_Orders::is_flagged( $r['order'] ) && $r['order']->has_status( 'failed' ) && CTLab_Session::is_live() );
	// Classic retry: WooCommerce resumes the Failed order and sets created_via back to 'checkout'
	// (class-wc-checkout.php:414 resume, :451 set_created_via), keeping our meta.
	$ctlab_classic = wc_get_order( $ctlab_retry->get_id() );
	$ctlab_classic->set_created_via( 'checkout' );
	$ctlab_classic->save();
	$r = ctlab_oi_pay( $ctlab_gw, $ctlab_classic );
	ctlab_t_check( 'classic retry (resumed order, Failed): accepted and fails again as chosen, flagged again', 'failure' === $r['result'] && $ctlab_left_alone !== $r['notice'] && CTLab_Orders::is_flagged( $r['order'] ) && $r['order']->has_status( 'failed' ) );
	// Store API retry: the same draft order, still flagged by us, set to pending before payment (Checkout.php:671).
	$ctlab_block = wc_get_order( $ctlab_retry->get_id() );
	$ctlab_block->set_status( 'pending' );
	$ctlab_block->save();
	// Change the chosen result in place to show the retried order can then succeed.
	$ctlab_session['result'] = 'processing';
	update_user_meta( $ctlab_tester, CTLab_Session::META_KEY, $ctlab_session );
	ctlab_oi_reset();
	$r = ctlab_oi_pay( $ctlab_gw, $ctlab_block );
	ctlab_t_check( 'block retry on the same order with result Processing: paid (' . $r['order']->get_status() . '), test ends', 'success' === $r['result'] && CTLab_Orders::is_flagged( $r['order'] ) && $r['order']->is_paid() && ! CTLab_Session::is_live() );

	echo "\n== Zero-total orders (no payment step), classic and block hooks\n";
	foreach ( array( 'checkout' => 'classic', 'store-api' => 'block' ) as $ctlab_via => $ctlab_label ) {
		ctlab_oi_start();
		$ctlab_zero = ctlab_t_checkout_order( $ctlab_tester, $ctlab_via, true );
		if ( 'checkout' === $ctlab_via ) {
			do_action( 'woocommerce_checkout_order_processed', $ctlab_zero->get_id(), array(), $ctlab_zero );
		} else {
			do_action( 'woocommerce_store_api_checkout_order_processed', $ctlab_zero );
		}
		ctlab_oi_reset();
		$ctlab_fresh = wc_get_order( $ctlab_zero->get_id() );
		ctlab_t_check( "zero-total {$ctlab_label} order during the test: flagged, test ends", CTLab_Orders::is_flagged( $ctlab_fresh ) && ! CTLab_Session::is_live() );
	}

	$ctlab_cases = array(
		'created before the test' => function () use ( $ctlab_tester ) {
			$o = ctlab_t_checkout_order( $ctlab_tester, 'checkout', true );
			$o->set_date_created( time() - HOUR_IN_SECONDS );
			$o->save();
			return $o;
		},
		'of another customer'     => function () use ( $ctlab_customer ) {
			return ctlab_t_checkout_order( $ctlab_customer, 'checkout', true );
		},
		'of a guest'              => function () {
			return ctlab_t_checkout_order( 0, 'checkout', true );
		},
	);
	foreach ( $ctlab_cases as $ctlab_label => $ctlab_make ) {
		foreach ( array( 'classic', 'block' ) as $ctlab_path ) {
			ctlab_oi_start();
			$ctlab_zero = $ctlab_make();
			if ( 'classic' === $ctlab_path ) {
				do_action( 'woocommerce_checkout_order_processed', $ctlab_zero->get_id(), array(), $ctlab_zero );
			} else {
				do_action( 'woocommerce_store_api_checkout_order_processed', $ctlab_zero );
			}
			ctlab_oi_reset();
			ctlab_t_check( "zero-total order {$ctlab_label} ({$ctlab_path} hook): not flagged, still pending, test still on", ctlab_oi_untouched( wc_get_order( $ctlab_zero->get_id() ), 'checkout', 'pending' ) && CTLab_Session::is_live() );
			CTLab_Session::end( 'manual' );
		}
	}

	echo "\n== No test running: ordinary orders are untouched\n";
	ctlab_oi_reset();
	CTLab_Session::end( 'manual' );
	ctlab_oi_reset();
	$ctlab_real = ctlab_t_checkout_order( $ctlab_tester );
	$r          = ctlab_oi_pay( $ctlab_gw, $ctlab_real );
	ctlab_t_check( 'process_payment without a test: refused, not flagged, still pending', 'failure' === $r['result'] && ctlab_oi_untouched( $r['order'], 'checkout', 'pending' ) );
	$ctlab_real_zero = ctlab_t_checkout_order( $ctlab_tester, 'checkout', true );
	do_action( 'woocommerce_checkout_order_processed', $ctlab_real_zero->get_id(), array(), $ctlab_real_zero );
	do_action( 'woocommerce_store_api_checkout_order_processed', $ctlab_real_zero );
	ctlab_t_check( 'zero-total order without a test (both hooks): not flagged, still pending', ctlab_oi_untouched( wc_get_order( $ctlab_real_zero->get_id() ), 'checkout', 'pending' ) );

	echo "\n== Real HTTP: WooCommerce's \"Pay for order\" form with an older unpaid order (CTL-01)\n";
	$ctlab_pay_order = ctlab_t_checkout_order( $ctlab_tester );
	$ctlab_pay_order->set_date_created( time() - HOUR_IN_SECONDS );
	$ctlab_pay_order->set_payment_method( '' );
	$ctlab_pay_order->save();
	ctlab_oi_start();
	wp_set_current_user( 0 );
	$ctlab_login = ctlab_t_login( $ctlab_tester );
	$ctlab_res   = ctlab_t_http(
		'POST',
		$ctlab_pay_order->get_checkout_payment_url(),
		$ctlab_login,
		array(
			'body' => array(
				'woocommerce_pay'       => '1',
				'woocommerce-pay-nonce' => ctlab_t_nonce( $ctlab_login, 'woocommerce-pay' ),
				'payment_method'        => 'ctlab_test',
				'terms'                 => '1',
			),
		)
	);
	$ctlab_code  = wp_remote_retrieve_response_code( $ctlab_res );
	$ctlab_body  = wp_remote_retrieve_body( $ctlab_res );
	wp_set_current_user( $ctlab_tester );
	ctlab_oi_reset();
	$ctlab_fresh = wc_get_order( $ctlab_pay_order->get_id() );
	ctlab_t_check( "HTTP {$ctlab_code}: page shows \"{$ctlab_left_alone}\"", false !== strpos( $ctlab_body, $ctlab_left_alone ) );
	ctlab_t_check( 'the order is not flagged, still pending (WooCommerce itself records the chosen method: "' . $ctlab_fresh->get_payment_method() . '"), test still on', ! CTLab_Orders::is_flagged( $ctlab_fresh ) && '' === (string) $ctlab_fresh->get_meta( CTLab_Orders::FLAG_META, true ) && $ctlab_fresh->has_status( 'pending' ) && CTLab_Session::is_live() );
	CTLab_Session::end( 'manual' );

	echo "\n== Cleanup and delete still re-check the flag\n";
	ctlab_t_check( 'CTLab_Cleanup::delete_batch() deletes only flagged orders (cleanup.php: is_flagged before delete)', false !== strpos( (string) file_get_contents( CTLAB_DIR . 'includes/class-ctlab-cleanup.php' ), 'CTLab_Orders::is_flagged( $order ) && $order->delete( true )' ) );
	ctlab_t_check( 'Delete this test order re-checks the flag (start.php)', false !== strpos( (string) file_get_contents( CTLAB_DIR . 'includes/class-ctlab-start.php' ), 'if ( ! CTLab_Orders::is_flagged( $order ) ) {' ) );
} catch ( Throwable $e ) {
	ctlab_t_check( 'no unexpected error', false, $e->getMessage() . ' at ' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	wp_set_current_user( 0 );
	ctlab_t_cleanup();
}

echo "\n";
$ctlab_after = ctlab_t_fingerprint();
ctlab_t_print_fingerprint( 'Fingerprint after:', $ctlab_after );
ctlab_t_compare_fingerprints( $ctlab_before, $ctlab_after );
ctlab_t_total();
exit( $GLOBALS['ctlab_t']['fail'] ? 1 : 0 );
