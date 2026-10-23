<?php
/**
 * DEV ONLY (not shipped in the ZIP). Test T22: Preview changes nothing.
 *
 * Makes 100 real HTTP calls to POST /ctlab/v1/preview as a logged-in administrator (the way the
 * browser calls it) and checks that the administrator's saved cart, their WooCommerce session,
 * their billing and shipping details, the number of rows in wp_woocommerce_sessions and the
 * number of orders are exactly the same before and after.
 *
 * It signs in by creating a login cookie for the first administrator, and removes that login
 * again at the end. Localhost only.
 *
 * Run from the plugin folder:
 *   D:\xampp\php\php.exe tests\preview-no-side-effects.php
 *
 * Note: when a command-line script loads WordPress and sets a user, WooCommerce saves one empty
 * guest session row as the script ends. That happens after the "after" count below and is not
 * caused by Preview.
 *
 * @package CheckoutTestLab
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 'Run this from the command line only.' );
}

$_SERVER['HTTP_HOST']   = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost';
$_SERVER['REQUEST_URI'] = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/';
require dirname( __DIR__, 4 ) . '/wp-load.php';

if ( 'localhost' !== strtolower( (string) wp_parse_url( get_option( 'home' ), PHP_URL_HOST ) ) ) {
	fwrite( STDERR, "Refusing to run: localhost only.\n" );
	exit( 1 );
}
require __DIR__ . '/ctlab-snapshot.php';

global $wpdb;
$ctlab_admin = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
$ctlab_admin = $ctlab_admin ? (int) $ctlab_admin[0] : 0;
if ( ! $ctlab_admin ) {
	fwrite( STDERR, "No administrator found.\n" );
	exit( 1 );
}

// Sign in as the administrator for HTTP requests (removed in finally).
$ctlab_expire    = time() + HOUR_IN_SECONDS;
$ctlab_logged_in = wp_generate_auth_cookie( $ctlab_admin, $ctlab_expire, 'logged_in' );
$ctlab_token     = wp_parse_auth_cookie( $ctlab_logged_in, 'logged_in' )['token'];
$_COOKIE[ LOGGED_IN_COOKIE ] = $ctlab_logged_in;
wp_set_current_user( $ctlab_admin );
$ctlab_nonce   = wp_create_nonce( 'wp_rest' );
$ctlab_cookies = array(
	new WP_Http_Cookie(
		array(
			'name'  => LOGGED_IN_COOKIE,
			'value' => $ctlab_logged_in,
		)
	),
);

/**
 * Everything Preview must not change.
 *
 * @param int $user_id Administrator.
 * @return array
 */
function ctlab_state( $user_id ) {
	global $wpdb;
	wp_cache_flush();
	$meta = array();
	foreach ( (array) get_user_meta( $user_id ) as $key => $values ) {
		if ( preg_match( '/^(billing_|shipping_|_woocommerce_persistent_cart)/', (string) $key ) ) {
			$meta[ $key ] = $values[0];
		}
	}
	ksort( $meta );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dev test measurement.
	return array(
		'sessions_rows'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_sessions" ),
		'admin_session_hash' => (string) $wpdb->get_var( $wpdb->prepare( "SELECT MD5(session_value) FROM {$wpdb->prefix}woocommerce_sessions WHERE session_key = %s", (string) $user_id ) ),
		'cart_and_profile'   => md5( wp_json_encode( $meta ) ),
		'cart_lines'         => count( (array) ( maybe_unserialize( $meta[ '_woocommerce_persistent_cart_' . get_current_blog_id() ] ?? '' )['cart'] ?? array() ) ),
		'orders'             => count( wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'checkout-draft', 'trash' ) ) ) ) ),
	);
	// phpcs:enable
}

$ctlab_product = 0;
foreach ( wc_get_products( array( 'status' => 'publish', 'type' => array( 'simple' ), 'limit' => 20 ) ) as $ctlab_p ) {
	if ( $ctlab_p->is_purchasable() && $ctlab_p->is_in_stock() ) {
		$ctlab_product = $ctlab_p->get_id();
		break;
	}
}

$ctlab_scenarios = array(
	array( 'US', 'NY', '10001', 1 ),
	array( 'US', 'CA', '90210', 9 ),
	array( 'GB', '', 'SW1A 1AA', 1 ),
	array( 'DE', '', '10115', 3 ),
	array( 'CA', 'ON', 'M5V 2T6', 2 ),
);

try {
	$before = ctlab_state( $ctlab_admin );
	$ok     = 0;
	$slow   = 0.0;
	$start  = microtime( true );
	for ( $i = 0; $i < 100; $i++ ) {
		$s        = $ctlab_scenarios[ $i % count( $ctlab_scenarios ) ];
		$t        = microtime( true );
		$response = wp_remote_post(
			rest_url( 'ctlab/v1/preview' ),
			array(
				'timeout' => 60,
				'cookies' => $ctlab_cookies,
				'headers' => array(
					'X-WP-Nonce'   => $ctlab_nonce,
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'items'   => array( array( 'product_id' => $ctlab_product, 'qty' => $s[3] ) ),
						'address' => array( 'country' => $s[0], 'state' => $s[1], 'postcode' => $s[2] ),
					)
				),
			)
		);
		$slow = max( $slow, microtime( true ) - $t );
		if ( 200 === wp_remote_retrieve_response_code( $response ) ) {
			++$ok;
		}
	}
	$elapsed = microtime( true ) - $start;
	$after   = ctlab_state( $ctlab_admin );

	printf( "100 Preview calls over HTTP: %d answered 200, %.1f s in total, slowest %.2f s\n", $ok, $elapsed, $slow );
	foreach ( $before as $key => $value ) {
		printf( "%s  %-20s before=%s  after=%s\n", $value === $after[ $key ] ? 'PASS' : 'FAIL', $key, $value, $after[ $key ] );
	}
	$all = 100 === $ok && $before === $after;
	echo $all ? "TOTAL: PASS (nothing changed)\n" : "TOTAL: FAIL\n";
} finally {
	WP_Session_Tokens::get_instance( $ctlab_admin )->destroy( $ctlab_token );
}
