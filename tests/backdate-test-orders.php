<?php
/**
 * DEV ONLY (not shipped in the ZIP). Moves the creation date of some flagged test orders
 * into the past, for test T19 (auto-remove).
 *
 * Run from the plugin folder:
 *   D:\xampp\php\php.exe tests\backdate-test-orders.php 10 3
 * (backdates 10 flagged test orders to 3 days ago; the rest keep their dates)
 *
 * Only flagged test orders are touched.
 *
 * @package CheckoutTestLab
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 'Run this from the command line only.' );
}

$ctlab_count = isset( $argv[1] ) ? (int) $argv[1] : 10;
$ctlab_days  = isset( $argv[2] ) ? (int) $argv[2] : 3;
if ( $ctlab_count < 1 || $ctlab_days < 1 ) {
	fwrite( STDERR, "Usage: php tests/backdate-test-orders.php <how many orders> <days ago>\n" );
	exit( 1 );
}

$_SERVER['HTTP_HOST']   = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost';
$_SERVER['REQUEST_URI'] = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/';
require dirname( __DIR__, 4 ) . '/wp-load.php';

if ( ! class_exists( 'CTLab_Orders' ) ) {
	fwrite( STDERR, "Checkout Test Lab must be active.\n" );
	exit( 1 );
}

$ctlab_ids = wc_get_orders(
	CTLab_Orders::query_args(
		array(
			'limit'   => $ctlab_count,
			'return'  => 'ids',
			'orderby' => 'date',
			'order'   => 'DESC',
		)
	)
);

$ctlab_date = time() - $ctlab_days * DAY_IN_SECONDS;
$ctlab_done = array();
foreach ( $ctlab_ids as $ctlab_id ) {
	$ctlab_order = wc_get_order( $ctlab_id );
	if ( ! CTLab_Orders::is_flagged( $ctlab_order ) ) {
		continue;
	}
	$ctlab_order->set_date_created( $ctlab_date );
	$ctlab_order->save();
	$ctlab_done[] = $ctlab_id;
}

echo 'Backdated ' . count( $ctlab_done ) . " flagged test orders to {$ctlab_days} days ago: " . implode( ', ', $ctlab_done ) . "\n";
echo 'Flagged test orders in total: ' . CTLab_Orders::count() . "\n";
echo 'Flagged test orders older than 1 day: ' . CTLab_Orders::count( time() - DAY_IN_SECONDS ) . "\n";
