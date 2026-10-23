<?php
/**
 * DEV ONLY (not shipped in the ZIP). Tests T18 and T26: "Delete all test orders".
 *
 * Creates N flagged test orders and 5 real control orders, runs the same loop the browser runs
 * (POST /ctlab/v1/cleanup until nothing is left), and checks: every test order deleted, none
 * skipped, batches of at most 25, the 5 real orders untouched. Then deletes the 5 real orders it made.
 *
 * Run from the plugin folder:
 *   D:\xampp\php\php.exe tests\cleanup-delete-all.php 500          (uses the store's current order storage)
 *   D:\xampp\php\php.exe tests\cleanup-delete-all.php 500 hpos     (forces HPOS for this run only)
 *   D:\xampp\php\php.exe tests\cleanup-delete-all.php 500 legacy   (forces legacy storage for this run only)
 *
 * The forced modes change nothing stored: WooCommerce's storage option is overridden inside this
 * PHP process only. Refuses to run if flagged test orders already exist, so your own test orders
 * are never touched. Localhost only.
 *
 * @package CheckoutTestLab
 */

$ctlab_count = isset( $argv[1] ) ? (int) $argv[1] : 500;
$ctlab_mode  = isset( $argv[2] ) ? (string) $argv[2] : 'current';
if ( $ctlab_count < 1 || $ctlab_count > 5000 || ! in_array( $ctlab_mode, array( 'current', 'hpos', 'legacy' ), true ) ) {
	fwrite( STDERR, "Usage: php tests/cleanup-delete-all.php <1-5000> [current|hpos|legacy]\n" );
	exit( 1 );
}
if ( 'current' !== $ctlab_mode ) {
	// Override the storage option for this process only (set before WordPress loads; nothing is saved).
	$GLOBALS['wp_filter']['pre_option_woocommerce_custom_orders_table_enabled'][10][] = array(
		'function'      => function () use ( $ctlab_mode ) {
			return 'hpos' === $ctlab_mode ? 'yes' : 'no';
		},
		'accepted_args' => 1,
	);
}

require __DIR__ . '/ctlab-test-helpers.php';

$ctlab_before = ctlab_t_fingerprint();
ctlab_t_print_fingerprint( 'Fingerprint before:', $ctlab_before );
ctlab_t_track_sessions();

$ctlab_storage = Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'HPOS' : 'legacy (posts)';
echo "\nOrder storage for this run: {$ctlab_storage}" . ( 'current' === $ctlab_mode ? ' (the store\'s setting)' : ' (forced in this process only)' ) . "\n";

if ( CTLab_Orders::count() > 0 ) {
	fwrite( STDERR, 'Refusing to run: ' . CTLab_Orders::count() . " flagged test orders already exist. Delete them first (Test Lab > Test orders) so this script cannot touch them.\n" );
	exit( 1 );
}

try {
	ctlab_t_set_option( 'ctlab_settings', get_option( 'ctlab_settings', array() ) );
	$ctlab_admin = ctlab_t_admin_id();

	echo "Creating {$ctlab_count} flagged test orders and 5 real control orders...\n";
	$ctlab_t0 = microtime( true );
	wc_transaction_query( 'start', true );
	for ( $i = 1; $i <= $ctlab_count; $i++ ) {
		if ( 0 === $i % 25 ) {
			wc_transaction_query( 'commit', true );
			wc_transaction_query( 'start', true );
		}
		$ctlab_o = wc_create_order( array( 'customer_id' => $ctlab_admin ) );
		$ctlab_f = new WC_Order_Item_Fee();
		$ctlab_f->set_name( 'Test line' );
		$ctlab_f->set_total( '10' );
		$ctlab_o->add_item( $ctlab_f );
		$ctlab_o->set_billing_email( 'ctlab-test-script@example.com' );
		$ctlab_o->calculate_totals();
		CTLab_Orders::flag(
			$ctlab_o,
			array(
				'result'      => 'processing',
				'keep_stock'  => true,
				'send_emails' => false,
			)
		);
	}
	wc_transaction_query( 'commit', true );
	$ctlab_real = array();
	for ( $i = 1; $i <= 5; $i++ ) {
		$ctlab_real[] = ctlab_t_order( $ctlab_admin, false )->get_id();
	}
	printf( "Created in %.1f s. Flagged orders now: %d. Real control orders: %s\n", microtime( true ) - $ctlab_t0, CTLab_Orders::count(), implode( ', ', $ctlab_real ) );

	// The browser's loop: POST /ctlab/v1/cleanup until remaining is 0 or nothing was deleted.
	wp_set_current_user( $ctlab_admin );
	$ctlab_t0       = microtime( true );
	$ctlab_requests = 0;
	$ctlab_deleted  = 0;
	$ctlab_biggest  = 0;
	do {
		$ctlab_r = rest_do_request( new WP_REST_Request( 'POST', '/ctlab/v1/cleanup' ) )->get_data();
		++$ctlab_requests;
		$ctlab_deleted += (int) $ctlab_r['deleted'];
		$ctlab_biggest  = max( $ctlab_biggest, (int) $ctlab_r['deleted'] );
		if ( 0 === $ctlab_requests % 5 ) {
			echo "  request {$ctlab_requests}: deleted so far {$ctlab_deleted}, remaining {$ctlab_r['remaining']}\n";
		}
	} while ( $ctlab_r['remaining'] > 0 && $ctlab_r['deleted'] > 0 && $ctlab_requests < 1000 );
	wp_set_current_user( 0 );
	printf( "Delete loop: %d requests, %d deleted, %d remaining, %.1f s\n", $ctlab_requests, $ctlab_deleted, $ctlab_r['remaining'], microtime( true ) - $ctlab_t0 );

	ctlab_t_check( "all {$ctlab_count} test orders deleted, none skipped", $ctlab_count === $ctlab_deleted && 0 === (int) $ctlab_r['remaining'] && 0 === CTLab_Orders::count() );
	ctlab_t_check( "batches of 25 (largest batch {$ctlab_biggest}, " . ceil( $ctlab_count / 25 ) . " expected requests, {$ctlab_requests} made)", $ctlab_biggest <= 25 && (int) ceil( $ctlab_count / 25 ) === $ctlab_requests );
	$ctlab_alive = array_filter(
		$ctlab_real,
		function ( $id ) {
			$o = wc_get_order( $id );
			return $o && $o->has_status( 'pending' ) && ! CTLab_Orders::is_flagged( $o );
		}
	);
	ctlab_t_check( 'the 5 real orders are intact (' . implode( ', ', $ctlab_alive ) . ')', 5 === count( $ctlab_alive ) );
} catch ( Throwable $e ) {
	ctlab_t_check( 'no unexpected error', false, $e->getMessage() );
} finally {
	ctlab_t_cleanup();
}

echo "\n";
$ctlab_after = ctlab_t_fingerprint();
ctlab_t_print_fingerprint( 'Fingerprint after:', $ctlab_after );
ctlab_t_compare_fingerprints( $ctlab_before, $ctlab_after );
ctlab_t_total();
