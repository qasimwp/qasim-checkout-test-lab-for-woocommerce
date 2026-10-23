<?php
/**
 * DEV ONLY (not shipped in the ZIP). Creates N flagged test orders plus 5 real (not flagged)
 * control orders, for test T18. These orders are left on the site on purpose, for you to delete
 * with "Delete all test orders" (the 5 real ones you delete by hand afterwards).
 *
 * Run from the plugin folder:
 *   D:\xampp\php\php.exe tests\make-test-orders.php 500
 *
 * Orders are created with WooCommerce's order functions, so they go to whatever order storage
 * is active (HPOS or legacy). No email is sent. Localhost only.
 *
 * @package CheckoutTestLab
 */

// Loads WordPress and refuses to run unless the site host is localhost.
require __DIR__ . '/ctlab-test-helpers.php';

$ctlab_count = isset( $argv[1] ) ? (int) $argv[1] : 500;
if ( $ctlab_count < 1 || $ctlab_count > 5000 ) {
	fwrite( STDERR, "Usage: php tests/make-test-orders.php <number of test orders, 1 to 5000>\n" );
	exit( 1 );
}

$ctlab_customer = ctlab_t_admin_id();

// Use a product that does not manage stock, so no stock levels change. Otherwise use a fee line.
$ctlab_product = null;
foreach ( wc_get_products( array( 'status' => 'publish', 'type' => array( 'simple' ), 'limit' => 50, 'return' => 'objects' ) ) as $ctlab_candidate ) {
	if ( ! $ctlab_candidate->managing_stock() && $ctlab_candidate->is_purchasable() ) {
		$ctlab_product = $ctlab_candidate;
		break;
	}
}

/**
 * Create one order with a single line.
 *
 * @param int             $customer_id Customer user ID.
 * @param WC_Product|null $product     Product, or null for a fee line.
 * @param string          $first_name  Billing first name.
 * @return WC_Order
 */
function ctlab_dev_new_order( $customer_id, $product, $first_name ) {
	$order = wc_create_order( array( 'customer_id' => $customer_id ) );
	if ( $product ) {
		$order->add_product( $product, 1 );
	} else {
		$fee = new WC_Order_Item_Fee();
		$fee->set_name( 'Test line' );
		$fee->set_total( '10' );
		$order->add_item( $fee );
	}
	$order->set_billing_first_name( $first_name );
	$order->set_billing_email( 'ctlab-dev@example.com' );
	$order->calculate_totals();
	return $order;
}

/**
 * Compress a sorted list of IDs into ranges, for example "10-14, 20".
 *
 * @param int[] $ids IDs.
 * @return string
 */
function ctlab_dev_ranges( array $ids ) {
	sort( $ids );
	$out   = array();
	$start = null;
	$prev  = null;
	foreach ( $ids as $id ) {
		if ( null !== $prev && $id === $prev + 1 ) {
			$prev = $id;
			continue;
		}
		if ( null !== $start ) {
			$out[] = $start === $prev ? (string) $start : $start . '-' . $prev;
		}
		$start = $id;
		$prev  = $id;
	}
	if ( null !== $start ) {
		$out[] = $start === $prev ? (string) $start : $start . '-' . $prev;
	}
	return implode( ', ', $out );
}

$ctlab_results = array( 'processing', 'completed', 'on-hold', 'pending', 'cancelled' );
$ctlab_start   = microtime( true );
$ctlab_storage = Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'HPOS' : 'legacy (posts)';
$ctlab_flagged = array();

echo "Order storage: {$ctlab_storage}\n";
echo 'Line item: ' . ( $ctlab_product ? 'product #' . $ctlab_product->get_id() . ' "' . $ctlab_product->get_name() . '"' : 'fee line (no suitable product found)' ) . "\n";
echo "Creating {$ctlab_count} flagged test orders (billing name \"CTLab test\")...\n";

// Group writes in transactions of 25 orders. On a local MySQL that flushes every single
// write to disk, this is many times faster than one commit per query.
wc_transaction_query( 'start', true );
for ( $i = 1; $i <= $ctlab_count; $i++ ) {
	if ( 0 === $i % 25 ) {
		wc_transaction_query( 'commit', true );
		wc_transaction_query( 'start', true );
	}
	$ctlab_result = $ctlab_results[ ( $i - 1 ) % count( $ctlab_results ) ];
	$ctlab_order  = ctlab_dev_new_order( $ctlab_customer, $ctlab_product, 'CTLab test' );
	CTLab_Orders::flag(
		$ctlab_order,
		array(
			'result'      => $ctlab_result,
			'keep_stock'  => true,
			'send_emails' => false,
		)
	);
	$ctlab_order->set_payment_method( 'ctlab_test' );
	$ctlab_order->set_payment_method_title( 'Test payment (Checkout Test Lab)' );
	$ctlab_order->set_status( $ctlab_result );
	$ctlab_order->save();
	$ctlab_flagged[] = $ctlab_order->get_id();
	if ( 0 === $i % 50 ) {
		echo "  {$i} done\n";
	}
}
wc_transaction_query( 'commit', true );

echo "Creating 5 real (not flagged) control orders (billing name \"CTLab REAL control N\")...\n";
$ctlab_real_ids = array();
for ( $i = 1; $i <= 5; $i++ ) {
	$ctlab_order = ctlab_dev_new_order( $ctlab_customer, $ctlab_product, 'CTLab REAL control ' . $i );
	$ctlab_order->set_status( 'processing' );
	$ctlab_order->save();
	$ctlab_real_ids[] = $ctlab_order->get_id();
}

printf( "Done in %.1f s.\n", microtime( true ) - $ctlab_start );
echo 'Flagged test order IDs (' . count( $ctlab_flagged ) . '): ' . ctlab_dev_ranges( $ctlab_flagged ) . "\n";
echo 'Real control orders (must survive Delete all): ' . implode( ', ', $ctlab_real_ids ) . "\n";
echo 'Flagged test orders now on the site: ' . CTLab_Orders::count() . "\n";
